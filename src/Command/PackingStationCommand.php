<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Command;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Vertrag 0.13 (N6c), Umstellung „Verpackung und Versand an einer Station“ (Entscheidung 5 des Benutzers, 06.12.2026):
 * - Abbruch mit Liste, solange an der bisherigen Versand-Station (VERS) eine offene Gruppe Ware hat (angekommen > 0);
 * - wartende VERS-Schritte offener Jobs überspringen (Automatik, mit Grund) – Gruppen ohne angekommene Ware lösen sich dabei auf;
 * - VERS ist nicht mehr Versand-Station und nicht mehr in der Standard-Route;
 * - PACK wird Sammelstation (shipping) mit Namen „Verpackung“; offene Jobs dort werden in Gruppen eingeordnet.
 * Idempotent: schon umgestellt → nur noch übrige wartende VERS-Schritte überspringen.
 */
#[AsCommand(name: 'ld-opus:packing-station', description: 'N6c: Verpackung wird Sammelstation, Versand-Schritte offener Jobs werden übersprungen')]
class PackingStationCommand extends Command
{
    public const REASON = 'Versand jetzt an „Verpackung“ (N6c)';

    public function __construct(
        private readonly Connection $connection,
        private readonly StationService $stationService,
        private readonly StepService $stepService,
        private readonly ShipmentGroupReader $reader,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('pack', null, InputOption::VALUE_REQUIRED, 'Kurzname der Station „Verpacken“', 'PACK')
            ->addOption('vers', null, InputOption::VALUE_REQUIRED, 'Kurzname der bisherigen Station „Versand“', 'VERS')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'neuer Name der Sammelstation', 'Verpackung')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'nur prüfen und anzeigen, nichts ändern');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $context = Context::createDefaultContext(); // Akteur „Automatik“
        $dry = (bool) $input->getOption('dry-run');
        $pack = $this->station((string) $input->getOption('pack'));
        $vers = $this->station((string) $input->getOption('vers'));
        if ($pack === null) {
            $output->writeln('<error>Station ' . $input->getOption('pack') . ' fehlt.</error>');

            return self::FAILURE;
        }

        // 1. Ware an VERS? Dann erst versenden bzw. auflösen.
        if ($vers !== null && $vers['code'] === StationCode::SHIPPING) {
            $open = $this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE status <> :done', ['done' => ShipmentGroupReader::DONE]);
            $blocking = array_values(array_filter($this->reader->groups($open), static fn (array $g) => $g['arrived'] > 0));
            if ($blocking !== []) {
                $output->writeln('<error>Abbruch: an „' . $vers['name'] . '“ liegt noch Ware in offenen Sendungen. Erst versenden bzw. auflösen:</error>');
                foreach ($blocking as $g) {
                    $number = (string) $this->connection->fetchOne('SELECT order_number FROM `order` WHERE id = :id LIMIT 1', ['id' => Uuid::fromHexToBytes($g['orderId'])]);
                    $output->writeln(\sprintf('  Bestellung %s · %s · %s · %d von %d da', $number, $g['label'], $g['status'], $g['arrived'], $g['total']));
                }

                return self::FAILURE;
            }
        }

        // 2. wartende VERS-Schritte offener Jobs überspringen
        $skipped = 0;
        $left = [];
        if ($vers !== null) {
            $steps = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(s.id)) AS id, s.status, j.job_number FROM ld_opus_job_step s JOIN ld_opus_job j ON j.id = s.job_id
                 WHERE s.station_id = :station AND s.status IN (:open) AND j.status NOT IN (:closed) ORDER BY j.job_number',
                ['station' => Uuid::fromHexToBytes($vers['id']), 'open' => [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED], 'closed' => [JobStatus::DONE, JobStatus::CANCELLED]],
                ['open' => \Doctrine\DBAL\ArrayParameterType::STRING, 'closed' => \Doctrine\DBAL\ArrayParameterType::STRING],
            );
            foreach ($steps as $step) {
                if ($step['status'] !== StepStatus::WAITING) {
                    $left[] = $step['job_number'] . ' (' . $step['status'] . ')';
                    continue;
                }
                if (!$dry) {
                    $this->stepService->skip($step['id'], StepStatus::WAITING, self::REASON, $context);
                }
                ++$skipped;
            }
        }
        $output->writeln(\sprintf('%s VERS-Schritte übersprungen: %d', $dry ? '[Probe]' : '', $skipped));
        if ($left !== []) {
            $output->writeln('<comment>Nicht übersprungen (in Arbeit bzw. angehalten), bitte von Hand: ' . implode(', ', $left) . '</comment>');
        }

        // 3. Stationen umstellen
        if ($vers !== null && ($vers['code'] === StationCode::SHIPPING || $vers['in_default_route'])) {
            $patch = ['inDefaultRoute' => false] + ($vers['code'] === StationCode::SHIPPING ? ['shipping' => false] : []);
            if (!$dry) {
                $this->stationService->update($vers['id'], $patch, $context);
            }
            $output->writeln(($dry ? '[Probe] ' : '') . $vers['short_name'] . ': ' . json_encode($patch));
        }
        $name = (string) $input->getOption('name');
        $patch = [];
        if ($pack['code'] !== StationCode::SHIPPING) {
            $patch['shipping'] = true;
        }
        if ($pack['name'] !== $name) {
            $patch['name'] = $name;
        }
        if ($pack['icon'] === null || $pack['icon'] === '') {
            $patch['icon'] = 'regular-package';
        }
        if ($patch !== []) {
            if (!$dry) {
                $this->stationService->update($pack['id'], $patch, $context);
            }
            $output->writeln(($dry ? '[Probe] ' : '') . $pack['short_name'] . ': ' . json_encode($patch, \JSON_UNESCAPED_UNICODE));
        } else {
            $output->writeln($pack['short_name'] . ' ist schon Sammelstation „' . $pack['name'] . '“.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array{id: string, name: string, short_name: string, code: ?string, icon: ?string, in_default_route: bool}|null
     */
    private function station(string $shortName): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, short_name, code, icon, in_default_route FROM ld_opus_station WHERE short_name = :s',
            ['s' => $shortName],
        );

        return $row === false ? null : ['id' => $row['id'], 'name' => (string) $row['name'], 'short_name' => (string) $row['short_name'], 'code' => $row['code'], 'icon' => $row['icon'], 'in_default_route' => (bool) $row['in_default_route']];
    }
}
