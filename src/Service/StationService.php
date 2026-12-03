<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Station\OpusStationCollection;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Core\Content\Station\StatusMark;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stationen pflegen (Admin-API 0.2): anlegen, ändern, löschen, sortieren. Ergebnisse in Vertragsform
 * (admin-station.schema.json#/$defs/station bzw. stationsResponse), jede Änderung im Änderungsprotokoll.
 *
 * - code (intern) erzeugt die Produktion: data_check für die Station der Datenprüfung, sonst aus shortName.
 * - Höchstens eine Station mit dataCheck; shortName eindeutig (ohne Groß/klein).
 * - Löschen nur ohne Arbeitsschritte und ohne Regel, die die Station nennt (409 OPUS__STATION_IN_USE).
 * Rechte (ld_opus.admin) prüft der Controller.
 */
class StationService
{
    private const FIELDS = ['name', 'shortName', 'position', 'color', 'icon', 'active', 'inDefaultRoute', 'capacity', 'dataCheck', 'statusOnStart', 'statusOnFinish'];

    /**
     * @param EntityRepository<OpusStationCollection> $ldOpusStationRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusStationRepository,
        private readonly StationReader $stationReader,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
        private readonly Connection $connection,
    ) {
    }

    /**
     * @param array<string, mixed> $data stationWrite
     *
     * @return array<string, mixed> station
     */
    public function create(array $data, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $data += ['active' => true, 'inDefaultRoute' => true, 'dataCheck' => false, 'color' => null, 'icon' => null, 'capacity' => null, 'statusOnStart' => null, 'statusOnFinish' => null];
        $errors = $this->validate($data, null, true, $actor->german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $id = Uuid::randomHex();
        $position = isset($data['position']) ? (int) $data['position']
            : (int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), 0) + 10 FROM ld_opus_station');
        $values = [
            'name' => trim($data['name']), 'shortName' => trim($data['shortName']), 'position' => $position,
            'color' => $data['color'], 'icon' => $data['icon'], 'active' => (bool) $data['active'],
            'inDefaultRoute' => (bool) $data['inDefaultRoute'], 'capacity' => $data['capacity'], 'dataCheck' => (bool) $data['dataCheck'],
            'statusOnStart' => StatusMark::normalize($data['statusOnStart']), 'statusOnFinish' => StatusMark::normalize($data['statusOnFinish']),
        ];

        $this->connection->transactional(function () use ($id, $values, $actor, $context): void {
            $this->write([['id' => $id] + $this->entityFields($values) + ['code' => $this->code($values['shortName'], $values['dataCheck'], null)]], $context);
            $this->changeLog->record(ChangeLog::STATION, $id, 'created', null, $values, $actor);
        });

        return $this->stationReader->station($id, $context) ?? [];
    }

    /**
     * @param array<string, mixed> $data stationPatch (nur geänderte Felder)
     *
     * @return array<string, mixed> station
     */
    public function update(string $stationId, array $data, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $current = $this->current($stationId, $actor);
        $errors = $data === [] ? [['path' => '', 'message' => $actor->german ? 'Keine Änderung angegeben.' : 'No change given.']] : $this->validate($data, $current['id'], false, $actor->german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $after = $current['values'];
        foreach (self::FIELDS as $field) {
            if (\array_key_exists($field, $data)) {
                $after[$field] = match (true) {
                    \in_array($field, ['statusOnStart', 'statusOnFinish'], true) => StatusMark::normalize($data[$field]),
                    \is_string($data[$field]) && \in_array($field, ['name', 'shortName'], true) => trim($data[$field]),
                    default => $data[$field],
                };
            }
        }
        [$old, $new] = ChangeLog::diff($current['values'], $after);
        if ($new !== []) {
            $this->connection->transactional(function () use ($current, $after, $old, $new, $actor, $context): void {
                $this->write([['id' => $current['id']] + $this->entityFields($after) + ['code' => $this->code($after['shortName'], (bool) $after['dataCheck'], $current)]], $context);
                $this->changeLog->record(ChangeLog::STATION, $current['id'], 'updated', $old, $new, $actor);
            });
        }

        return $this->stationReader->station($current['id'], $context) ?? [];
    }

    public function delete(string $stationId, Context $context): void
    {
        $actor = $this->actorResolver->resolve($context);
        $current = $this->current($stationId, $actor);
        $usage = $this->stationReader->usage($current['id']);
        if ($usage['stepCount'] > 0 || $usage['rules'] !== []) {
            throw OpusException::stationInUse($current['id'], $current['values']['name'], $usage['stepCount'], $usage['rules'], $actor->german);
        }
        $this->connection->transactional(function () use ($current, $actor, $context): void {
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusStationRepository->delete([['id' => $current['id']]], $c));
            $this->changeLog->record(ChangeLog::STATION, $current['id'], 'deleted', $current['values'], null, $actor);
        });
    }

    /**
     * Neue Reihenfolge (Ziehen in der Liste): position 10, 20, 30 …. Alle Stationen (auch inaktive) müssen genannt sein,
     * fehlende oder unbekannte IDs → 422 (admin-api.yaml, POST stations/order).
     *
     * @param list<mixed> $stationIds
     *
     * @return array{stations: list<array<string, mixed>>} mit inaktiven
     */
    public function order(array $stationIds, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $all = $this->connection->fetchAllKeyValue('SELECT LOWER(HEX(id)), position FROM ld_opus_station ORDER BY position, name');
        $errors = [];
        $ids = [];
        foreach (array_values($stationIds) as $i => $id) {
            if (!\is_string($id) || !isset($all[strtolower($id)])) {
                $errors[] = ['path' => 'stationIds/' . $i, 'message' => $actor->german ? 'Station unbekannt.' : 'Unknown station.'];
                continue;
            }
            $ids[strtolower($id)] = true;
        }
        if ($stationIds === [] || \count($ids) !== \count($stationIds) && $errors === []) {
            $errors[] = ['path' => 'stationIds', 'message' => $actor->german ? 'Jede Station nur einmal, mindestens eine.' : 'Each station only once, at least one.'];
        }
        // Vertrag: alle Stationen (auch inaktive) in der neuen Reihenfolge; fehlende → 422
        $missing = array_values(array_diff(array_keys($all), array_keys($ids)));
        if ($errors === [] && $missing !== []) {
            $names = $this->connection->fetchFirstColumn(
                'SELECT name FROM ld_opus_station WHERE id IN (:ids) ORDER BY position, name',
                ['ids' => array_map(Uuid::fromHexToBytes(...), $missing)],
                ['ids' => \Doctrine\DBAL\ArrayParameterType::BINARY],
            );
            $errors[] = ['path' => 'stationIds', 'message' => $actor->german
                ? 'Bitte alle Stationen in der neuen Reihenfolge schicken; es fehlen: ' . implode(', ', $names) . '.'
                : 'Please send all stations in the new order; missing: ' . implode(', ', $names) . '.'];
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $ordered = array_keys($ids);

        $this->connection->transactional(function () use ($ordered, $all, $actor, $context): void {
            $updates = [];
            foreach ($ordered as $index => $id) {
                $position = ($index + 1) * 10;
                if ((int) $all[$id] !== $position) {
                    $updates[] = ['id' => $id, 'position' => $position];
                    $this->changeLog->record(ChangeLog::STATION, $id, 'reordered', ['position' => (int) $all[$id]], ['position' => $position], $actor);
                }
            }
            if ($updates !== []) {
                $this->write($updates, $context);
            }
        });

        return $this->stationReader->withCounts($context, true);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<array{path: string, message: string}>
     */
    private function validate(array $data, ?string $ownId, bool $create, bool $german): array
    {
        $errors = [];
        $add = static function (string $path, string $de, string $en) use (&$errors, $german): void {
            $errors[] = ['path' => $path, 'message' => $german ? $de : $en];
        };
        foreach (array_keys($data) as $field) {
            if (!\in_array($field, self::FIELDS, true)) {
                $add((string) $field, 'Unbekanntes Feld.', 'Unknown field.');
            }
        }
        if ($create || \array_key_exists('name', $data)) {
            if (!\is_string($data['name'] ?? null) || trim($data['name']) === '' || mb_strlen(trim($data['name'])) > 255) {
                $add('name', 'Name angeben (bis 255 Zeichen).', 'Enter a name (up to 255 characters).');
            }
        }
        if ($create || \array_key_exists('shortName', $data)) {
            $short = \is_string($data['shortName'] ?? null) ? trim($data['shortName']) : '';
            if ($short === '' || mb_strlen($short) > 8) {
                $add('shortName', 'Kürzel angeben (bis 8 Zeichen), z. B. „LA“.', 'Enter a short name (up to 8 characters), e.g. “LA”.');
            } elseif ($this->connection->fetchOne(
                'SELECT 1 FROM ld_opus_station WHERE LOWER(short_name) = :s' . ($ownId !== null ? ' AND id <> :id' : ''),
                ['s' => mb_strtolower($short)] + ($ownId !== null ? ['id' => Uuid::fromHexToBytes($ownId)] : []),
            ) !== false) {
                $add('shortName', \sprintf('Das Kürzel „%s“ hat schon eine andere Station.', $short), \sprintf('Another station already uses the short name “%s”.', $short));
            }
        }
        if (\array_key_exists('position', $data) && (!\is_int($data['position']) || $data['position'] < 0)) {
            $add('position', 'Reihenfolge: ganze Zahl ab 0.', 'Order: whole number from 0.');
        }
        if (\array_key_exists('color', $data) && $data['color'] !== null && !\in_array($data['color'], StationReader::COLORS, true)) {
            $add('color', 'Farbe: c1, c2, c3, c4 oder keine.', 'Colour: c1, c2, c3, c4 or none.');
        }
        if (\array_key_exists('icon', $data) && $data['icon'] !== null && StationReader::icon(\is_string($data['icon']) ? $data['icon'] : null) === null) {
            $add('icon', 'Icon aus dem Admin-Design, z. B. regular-printer.', 'Icon from the admin design, e.g. regular-printer.');
        }
        foreach (['active', 'inDefaultRoute', 'dataCheck'] as $flag) {
            if (\array_key_exists($flag, $data) && !\is_bool($data[$flag])) {
                $add($flag, 'Ja oder nein.', 'Yes or no.');
            }
        }
        if (\array_key_exists('capacity', $data) && $data['capacity'] !== null && (!\is_int($data['capacity']) || $data['capacity'] < 1)) {
            $add('capacity', 'Kapazität: leer oder ganze Zahl ab 1.', 'Capacity: empty or whole number from 1.');
        }
        foreach (['statusOnStart' => ['Start', 'start'], 'statusOnFinish' => ['Fertig', 'finish']] as $field => [$de, $en]) {
            if (\array_key_exists($field, $data) && !StatusMark::isValid($data[$field])) {
                $add($field, \sprintf('Stand bei „%s“: leer oder Schlüssel (klein, Ziffern, _ . -, bis 64 Zeichen) und Text (bis 255 Zeichen), z. B. lamination_started „Wird laminiert“.', $de), \sprintf('Status on %s: empty or key (lower case, digits, _ . -, up to 64 characters) and text (up to 255 characters), e.g. lamination_started “Being laminated”.', $en));
            }
        }
        if (($data['dataCheck'] ?? false) === true) {
            $other = $this->connection->fetchOne(
                'SELECT name FROM ld_opus_station WHERE code = :code' . ($ownId !== null ? ' AND id <> :id' : ''),
                ['code' => StationCode::DATA_CHECK] + ($ownId !== null ? ['id' => Uuid::fromHexToBytes($ownId)] : []),
            );
            if (\is_string($other)) {
                $add('dataCheck', \sprintf('Die Datenprüfung ist schon „%s“. Es kann nur eine geben.', $other), \sprintf('“%s” is already the data check station. There can only be one.', $other));
            }
        }

        return $errors;
    }

    /**
     * @return array{id: string, code: string, values: array<string, mixed>}
     */
    private function current(string $stationId, Actor $actor): array
    {
        $row = Uuid::isValid($stationId) ? $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, short_name, code, position, color, icon, active, in_default_route, capacity, status_on_start, status_on_finish FROM ld_opus_station WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($stationId)],
        ) : false;
        if ($row === false) {
            throw OpusException::stationNotFound($stationId, $actor->german);
        }

        return ['id' => $row['id'], 'code' => (string) $row['code'], 'values' => [
            'name' => (string) $row['name'], 'shortName' => (string) $row['short_name'], 'position' => (int) $row['position'],
            'color' => $row['color'], 'icon' => $row['icon'], 'active' => (bool) $row['active'],
            'inDefaultRoute' => (bool) $row['in_default_route'], 'capacity' => $row['capacity'] !== null ? (int) $row['capacity'] : null,
            'dataCheck' => $row['code'] === StationCode::DATA_CHECK,
            'statusOnStart' => StatusMark::normalize($row['status_on_start']), 'statusOnFinish' => StatusMark::normalize($row['status_on_finish']),
        ]];
    }

    /**
     * Interner Schlüssel: data_check für die Datenprüfung, sonst aus dem Kürzel (eindeutig gemacht).
     * Ein bestehender Schlüssel bleibt, solange sich die Rolle nicht ändert.
     *
     * @param array{id: string, code: string}|null $current
     */
    private function code(string $shortName, bool $dataCheck, ?array $current): string
    {
        if ($dataCheck) {
            return StationCode::DATA_CHECK;
        }
        if ($current !== null && $current['code'] !== StationCode::DATA_CHECK && $current['code'] !== '') {
            return $current['code'];
        }
        $base = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '_', strtr($shortName, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss'])), '_'));
        $base = $base === '' || $base === StationCode::DATA_CHECK ? 'station' : mb_substr($base, 0, 24);
        $code = $base;
        for ($i = 2; $this->connection->fetchOne(
            'SELECT 1 FROM ld_opus_station WHERE code = :c' . ($current !== null ? ' AND id <> :id' : ''),
            ['c' => $code] + ($current !== null ? ['id' => Uuid::fromHexToBytes($current['id'])] : []),
        ) !== false; ++$i) {
            $code = $base . '_' . $i;
        }

        return $code;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed> Felder der Entity (ohne dataCheck, das steckt im code)
     */
    private function entityFields(array $values): array
    {
        unset($values['dataCheck']);

        return $values;
    }

    /**
     * @param list<array<string, mixed>> $payload
     */
    private function write(array $payload, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusStationRepository->upsert($payload, $c));
    }
}
