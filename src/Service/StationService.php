<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Station\OpusStationCollection;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Core\Content\Station\StatusMark;
use Lohndruckerei\Opus\Routing\SettingCatalog;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Stationen pflegen (Admin-API 0.2): anlegen, ändern, löschen, sortieren. Ergebnisse in Vertragsform
 * (admin-station.schema.json#/$defs/station bzw. stationsResponse), jede Änderung im Änderungsprotokoll.
 *
 * - code (intern) erzeugt die Produktion: data_check für die Station der Datenprüfung, sonst aus shortName.
 * - Höchstens eine Station mit dataCheck; shortName eindeutig (ohne Groß/klein).
 * - Löschen nur ohne Arbeitsschritte und ohne Regel, die die Station nennt (409 OPUS__STATION_IN_USE).
 * - 0.7: Prozess, Fähigkeiten, Vorgaben, Vorlagen (README 0.7). Ohne processId (Aufrufer vor 0.7) bekommt die Station
 *   einen eigenen Prozess. Solange der Prozess nur diese Station hat, folgen ihm Name, Reihenfolge, aktiv und
 *   inDefaultRoute der Station – so laufen Routen und Pflege von vor 0.7 weiter. Mit processId oder bei einem
 *   gemeinsamen Prozess wird inDefaultRoute ignoriert (abgeleitet: Prozess Pflicht und Station seine Standardstation). Wird der Prozess durch Löschen oder
 *   Verschieben leer, wird er gelöscht (unbenutzt) bzw. deaktiviert.
 * Rechte (ld_opus.admin) prüft der Controller.
 */
class StationService
{
    private const FIELDS = ['name', 'shortName', 'position', 'color', 'icon', 'active', 'inDefaultRoute', 'capacity', 'dataCheck', 'shipping', 'gangs', 'statusOnStart', 'statusOnFinish', 'processId', 'capabilities', 'defaults', 'presets'];

    /**
     * @param EntityRepository<OpusStationCollection> $ldOpusStationRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusStationRepository,
        private readonly StationReader $stationReader,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
        private readonly Connection $connection,
        private readonly ProcessService $processService,
        private readonly SettingCatalog $settingCatalog,
        private readonly ShipmentGroupKeeper $shipmentGroupKeeper,
        private readonly EventDispatcherInterface $eventDispatcher,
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
        $data += ['active' => true, 'inDefaultRoute' => true, 'dataCheck' => false, 'shipping' => false, 'gangs' => false, 'color' => null, 'icon' => null, 'capacity' => null, 'statusOnStart' => null, 'statusOnFinish' => null,
            'capabilities' => [], 'defaults' => [], 'presets' => []];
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
            'inDefaultRoute' => (bool) $data['inDefaultRoute'], 'capacity' => $data['capacity'], 'dataCheck' => (bool) $data['dataCheck'], 'shipping' => (bool) $data['shipping'], 'gangs' => (bool) $data['gangs'],
            'statusOnStart' => StatusMark::normalize($data['statusOnStart']), 'statusOnFinish' => StatusMark::normalize($data['statusOnFinish']),
            'processId' => \is_string($data['processId'] ?? null) ? strtolower($data['processId']) : null,
            'capabilities' => $data['capabilities'], 'defaults' => $data['defaults'], 'presets' => self::presets($data['presets'], []),
        ];

        // inDefaultRoute wirkt nur ohne processId (Aufrufer vor 0.7, eigener Prozess); mit processId wird es ignoriert,
        // Pflicht und Standardstation stehen dann am Prozess
        $this->connection->transactional(function () use ($id, $values, $actor, $context): void {
            $own = $values['processId'] === null;
            if ($own) {
                $values['processId'] = $this->processService->createOwn($values['name'], $values['position'], (bool) $values['inDefaultRoute'], (bool) $values['active'], $actor);
            }
            $this->write([['id' => $id] + $this->entityFields($values) + ['code' => $this->code($values['shortName'], $values['dataCheck'], null, $values['shipping'])]], $context);
            $this->changeLog->record(ChangeLog::STATION, $id, 'created', null, $values, $actor);
            if ($own) {
                $this->processService->apply($values['processId'], ['defaultStationId' => $id], $actor);
            }
        });
        if ($values['shipping']) {
            $this->groupShipments($actor, $context);
        }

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
                    $field === 'processId' => strtolower((string) $data[$field]),
                    $field === 'presets' => self::presets($data[$field], $current['values']['presets']),
                    default => $data[$field],
                };
            }
        }
        [$old, $new] = ChangeLog::diff($current['values'], $after);
        if ($new !== []) {
            $this->connection->transactional(function () use ($current, $after, $old, $new, $data, $actor, $context): void {
                $this->write([['id' => $current['id']] + $this->entityFields($after) + ['code' => $this->code($after['shortName'], (bool) $after['dataCheck'], $current, (bool) $after['shipping'])]], $context);
                $this->changeLog->record(ChangeLog::STATION, $current['id'], 'updated', $old, $new, $actor);
                $before = $current['values']['processId'];
                if ($before !== null && $before !== $after['processId']) {
                    $this->leaveProcess($current['id'], $before, $actor);
                }
                $this->followOwnProcess($current['id'], $current['values'], $after, $actor);
                // inDefaultRoute nur für den eigenen Prozess der Station (nur sie darin, processId nicht im Patch);
                // bei einem gemeinsamen Prozess ohne Wirkung – dort gelten mode und defaultStationId des Prozesses
                if (\array_key_exists('inDefaultRoute', $data) && !\array_key_exists('processId', $data)
                    && $after['processId'] !== null && $this->ownProcess($current['id']) === $after['processId']) {
                    $this->legacyRoute($current['id'], $after['processId'], (bool) $after['inDefaultRoute'], $actor);
                }
            });
            if ($after['shipping'] && !$current['values']['shipping']) {
                $this->groupShipments($actor, $context);
            }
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
            if ($current['values']['processId'] !== null) {
                $this->leaveProcess($current['id'], $current['values']['processId'], $actor);
            }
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
                foreach ($updates as $update) {
                    $own = $this->ownProcess($update['id']);
                    if ($own !== null) {
                        $this->processService->apply($own, ['position' => $update['position']], $actor);
                    }
                }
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
        foreach (['active', 'inDefaultRoute', 'dataCheck', 'shipping', 'gangs'] as $flag) {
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
        $this->validateProcessFields($data, $add);
        if (($data['dataCheck'] ?? false) === true) {
            $other = $this->connection->fetchOne(
                'SELECT name FROM ld_opus_station WHERE code = :code' . ($ownId !== null ? ' AND id <> :id' : ''),
                ['code' => StationCode::DATA_CHECK] + ($ownId !== null ? ['id' => Uuid::fromHexToBytes($ownId)] : []),
            );
            if (\is_string($other)) {
                $add('dataCheck', \sprintf('Die Datenprüfung ist schon „%s“. Es kann nur eine geben.', $other), \sprintf('“%s” is already the data check station. There can only be one.', $other));
            }
        }
        // 0.12: höchstens eine Station „Versand“; nicht zugleich Datenprüfung; abwählen nur ohne offene Sendungsgruppen
        if (($data['shipping'] ?? false) === true) {
            $other = $this->connection->fetchOne(
                'SELECT name FROM ld_opus_station WHERE code = :code' . ($ownId !== null ? ' AND id <> :id' : ''),
                ['code' => StationCode::SHIPPING] + ($ownId !== null ? ['id' => Uuid::fromHexToBytes($ownId)] : []),
            );
            if (\is_string($other)) {
                $add('shipping', \sprintf('Die Versand-Station ist schon „%s“. Es kann nur eine geben.', $other), \sprintf('“%s” is already the shipping station. There can only be one.', $other));
            } elseif (($data['dataCheck'] ?? false) === true || ($ownId !== null && !\array_key_exists('dataCheck', $data) && $this->connection->fetchOne('SELECT code FROM ld_opus_station WHERE id = :id', ['id' => Uuid::fromHexToBytes($ownId)]) === StationCode::DATA_CHECK)) {
                $add('shipping', 'Eine Station ist entweder Datenprüfung oder Versand.', 'A station is either data check or shipping.');
            }
        } elseif (($data['shipping'] ?? null) === false && $ownId !== null && $this->connection->fetchOne(
            'SELECT 1 FROM ld_opus_shipment_group g WHERE g.status <> :done AND EXISTS (SELECT 1 FROM ld_opus_station s WHERE s.id = :id AND s.code = :code) LIMIT 1',
            ['done' => 'done', 'id' => Uuid::fromHexToBytes($ownId), 'code' => StationCode::SHIPPING],
        ) !== false) {
            $add('shipping', 'Es gibt noch offene Sendungen an „Versand“. Erst versenden oder auflösen, dann abwählen.', 'There are still open shipments at shipping. Ship or dissolve them first.');
        }
        // 0.26: Sammelformen nie an der Versand-Station (wirksame Werte nach dem Speichern)
        if (\array_key_exists('gangs', $data) || \array_key_exists('shipping', $data)) {
            $own = $ownId !== null ? $this->connection->fetchAssociative('SELECT code, gangs FROM ld_opus_station WHERE id = :id', ['id' => Uuid::fromHexToBytes($ownId)]) : false;
            $gangs = \array_key_exists('gangs', $data) ? $data['gangs'] === true : ($own !== false && (bool) $own['gangs']);
            $shipping = \array_key_exists('shipping', $data) ? $data['shipping'] === true : ($own !== false && $own['code'] === StationCode::SHIPPING);
            if ($gangs && $shipping) {
                $add('gangs', 'An der Versand-Station werden keine Sammelformen gebildet. Bitte „Sammelformen an dieser Station“ abwählen.', 'No gang forms are built at the shipping station. Please switch off “Gang forms at this station”.');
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
            'SELECT LOWER(HEX(id)) AS id, name, short_name, code, position, color, icon, active, in_default_route, gangs, capacity, status_on_start, status_on_finish,
                    LOWER(HEX(process_id)) AS process_id, capabilities, defaults, presets FROM ld_opus_station WHERE id = :id',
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
            'shipping' => $row['code'] === StationCode::SHIPPING,
            'gangs' => (bool) $row['gangs'],
            'statusOnStart' => StatusMark::normalize($row['status_on_start']), 'statusOnFinish' => StatusMark::normalize($row['status_on_finish']),
            'processId' => $row['process_id'] ?: null,
            'capabilities' => StationReader::jsonMap($row['capabilities']), 'defaults' => StationReader::jsonMap($row['defaults']),
            'presets' => StationReader::jsonList($row['presets']),
        ]];
    }

    /**
     * 0.7: processId, capabilities, defaults, presets prüfen.
     *
     * @param array<string, mixed>                   $data
     * @param callable(string, string, string): void $add
     */
    private function validateProcessFields(array $data, callable $add): void
    {
        if (\array_key_exists('processId', $data)) {
            $pid = $data['processId'];
            if (!\is_string($pid) || !Uuid::isValid($pid) || $this->connection->fetchOne('SELECT 1 FROM ld_opus_process WHERE id = :id', ['id' => Uuid::fromHexToBytes($pid)]) === false) {
                $add('processId', 'Arbeitsgang wählen, z. B. Druck.', 'Choose an operation, e.g. printing.');
            }
        }
        $types = null;
        if (\array_key_exists('capabilities', $data)) {
            $types ??= $this->settingCatalog->types();
            $caps = $data['capabilities'];
            if (!\is_array($caps) || (\count($caps) > 0 && array_is_list($caps)) || \count($caps) > 50) {
                $add('capabilities', 'Fähigkeiten je Einstellungsart (höchstens 50).', 'Capabilities per setting type (at most 50).');
            } else {
                foreach ($caps as $key => $cap) {
                    $type = $types[$key] ?? null;
                    if ($type === null) {
                        $add('capabilities/' . $key, 'Diese Einstellungsart gibt es nicht.', 'This setting type does not exist.');
                    } elseif ($type['kind'] === 'text') {
                        $add('capabilities/' . $key, 'Freier Text taugt nicht als Fähigkeit.', 'Free text cannot be a capability.');
                    } elseif (!SettingCatalog::validCapability($type, $cap)) {
                        $add('capabilities/' . $key, match ($type['kind']) {
                            'select' => 'Mögliche Werte wählen (mindestens einen).',
                            'number' => 'Von/bis als Zahl (mindestens eins, von ≤ bis).',
                            default => 'Kann „ja“: ja oder nein.',
                        }, match ($type['kind']) {
                            'select' => 'Choose the possible values (at least one).',
                            'number' => 'From/to as numbers (at least one, from ≤ to).',
                            default => 'Can do “yes”: yes or no.',
                        });
                    }
                }
            }
        }
        $checkValues = function (mixed $values, string $path) use (&$types, $add): void {
            $types ??= $this->settingCatalog->types();
            if (!\is_array($values) || (\count($values) > 0 && array_is_list($values)) || \count($values) > 50) {
                $add($path, 'Einstellungen je Einstellungsart (höchstens 50).', 'Settings per setting type (at most 50).');

                return;
            }
            foreach ($values as $key => $value) {
                $type = $types[$key] ?? null;
                if ($type === null) {
                    $add($path . '/' . $key, 'Diese Einstellungsart gibt es nicht.', 'This setting type does not exist.');
                } elseif (!SettingCatalog::validValue($type, $value)) {
                    $add($path . '/' . $key, \sprintf('Der Wert passt nicht zu „%s“.', $type['name']), \sprintf('The value does not fit “%s”.', $type['nameEn'] ?? $type['name']));
                }
            }
        };
        if (\array_key_exists('defaults', $data)) {
            $checkValues($data['defaults'], 'defaults');
        }
        if (\array_key_exists('presets', $data)) {
            $presets = $data['presets'];
            if (!\is_array($presets) || !array_is_list($presets) || \count($presets) > 50) {
                $add('presets', 'Vorlagen als Liste (höchstens 50).', 'Presets as a list (at most 50).');
            } else {
                foreach ($presets as $i => $preset) {
                    if (!\is_array($preset) || array_diff(array_keys($preset), ['id', 'name', 'settings']) !== []
                        || (isset($preset['id']) && (!\is_string($preset['id']) || !Uuid::isValid($preset['id'])))) {
                        $add('presets/' . $i, 'Vorlage mit Name und Einstellungen.', 'Preset with name and settings.');
                        continue;
                    }
                    if (!\is_string($preset['name'] ?? null) || trim($preset['name']) === '' || mb_strlen($preset['name']) > 255) {
                        $add('presets/' . $i . '/name', 'Name der Vorlage angeben, z. B. „Mimaki D – WS+4C – Folie transparent“.', 'Enter a preset name.');
                    }
                    $checkValues($preset['settings'] ?? null, 'presets/' . $i . '/settings');
                }
            }
        }
    }

    /**
     * Vorlagen normalisieren: neue bekommen eine ID, bestehende behalten ihre.
     *
     * @param list<array<string, mixed>> $presets
     * @param list<array<string, mixed>> $current
     *
     * @return list<array{id: string, name: string, settings: array<string, mixed>}>
     */
    private static function presets(array $presets, array $current): array
    {
        return array_map(static fn (array $p) => [
            'id' => \is_string($p['id'] ?? null) ? strtolower($p['id']) : Uuid::randomHex(),
            'name' => trim((string) $p['name']),
            'settings' => (array) $p['settings'],
        ], array_values($presets));
    }

    /**
     * Prozess, der nur diese Station hat (Migrationspfad 1:1), sonst null.
     */
    private function ownProcess(string $stationId): ?string
    {
        $pid = $this->connection->fetchOne('SELECT LOWER(HEX(process_id)) FROM ld_opus_station WHERE id = :id', ['id' => Uuid::fromHexToBytes($stationId)]);
        if (!\is_string($pid) || $pid === '') {
            return null;
        }
        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ld_opus_station WHERE process_id = :p', ['p' => Uuid::fromHexToBytes($pid)]);

        return $count === 1 ? $pid : null;
    }

    /**
     * Prozess mit nur dieser Station folgt Name (wenn er noch wie die Station hieß), Reihenfolge und aktiv.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function followOwnProcess(string $stationId, array $before, array $after, Actor $actor): void
    {
        $pid = $this->ownProcess($stationId);
        if ($pid === null) {
            return;
        }
        $changes = [];
        if ($before['position'] !== $after['position']) {
            $changes['position'] = (int) $after['position'];
        }
        if ($before['active'] !== $after['active']) {
            $changes['active'] = (bool) $after['active'];
        }
        if ($before['name'] !== $after['name'] && $this->connection->fetchOne('SELECT name FROM ld_opus_process WHERE id = :p', ['p' => Uuid::fromHexToBytes($pid)]) === $before['name']) {
            $taken = $this->connection->fetchOne('SELECT 1 FROM ld_opus_process WHERE LOWER(name) = :n AND id <> :p', ['n' => mb_strtolower($after['name']), 'p' => Uuid::fromHexToBytes($pid)]);
            if ($taken === false) {
                $changes['name'] = ['de-DE' => $after['name'], 'en-GB' => $this->connection->fetchOne('SELECT name_en FROM ld_opus_process WHERE id = :p', ['p' => Uuid::fromHexToBytes($pid)]) ?: null];
            }
        }
        $this->processService->apply($pid, $changes, $actor);
    }

    /**
     * inDefaultRoute wie vor 0.7 geschrieben, nur am eigenen Prozess der Station: true → Prozess Pflicht, Station
     * Standardstation; false → war sie Standardstation, ist der Prozess „nur per Regel“.
     */
    private function legacyRoute(string $stationId, string $processId, bool $inDefaultRoute, Actor $actor): void
    {
        $process = $this->connection->fetchAssociative(
            'SELECT mode, LOWER(HEX(default_station_id)) AS default_station_id FROM ld_opus_process WHERE id = :p',
            ['p' => Uuid::fromHexToBytes($processId)],
        );
        if ($process === false) {
            return;
        }
        if ($inDefaultRoute) {
            $this->processService->apply($processId, ['mode' => 'required', 'defaultStationId' => $stationId], $actor);

            return;
        }
        if ($process['default_station_id'] === $stationId) {
            $this->processService->apply($processId, ['mode' => 'rule'], $actor);
        }
    }

    /**
     * Station verlässt einen Prozess (verschoben oder gelöscht): war sie Standardstation, hat er keine mehr; ist er leer,
     * wird er gelöscht (unbenutzt) bzw. deaktiviert, damit neue Routen keinen Schritt ohne Maschine bekommen.
     */
    private function leaveProcess(string $stationId, string $processId, Actor $actor): void
    {
        $bytes = Uuid::fromHexToBytes($processId);
        $default = $this->connection->fetchOne('SELECT LOWER(HEX(default_station_id)) FROM ld_opus_process WHERE id = :p', ['p' => $bytes]);
        if ($default === false) {
            return;
        }
        if ($default === $stationId) {
            $this->processService->apply($processId, ['defaultStationId' => null], $actor);
        }
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ld_opus_station WHERE process_id = :p', ['p' => $bytes]) > 0) {
            return;
        }
        $usage = $this->processService->usage([$processId])[$processId];
        if ($usage['stepCount'] === 0 && $usage['rules'] === []) {
            $before = $this->connection->fetchAssociative('SELECT name, name_en, position, mode, active FROM ld_opus_process WHERE id = :p', ['p' => $bytes]);
            $this->connection->delete('ld_opus_process', ['id' => $bytes]);
            $this->changeLog->record(ChangeLog::PROCESS, $processId, 'deleted', $before ?: null, null, $actor);
        } else {
            $this->processService->apply($processId, ['active' => false], $actor);
        }
    }

    /**
     * Interner Schlüssel: data_check für die Datenprüfung, sonst aus dem Kürzel (eindeutig gemacht).
     * Ein bestehender Schlüssel bleibt, solange sich die Rolle nicht ändert.
     *
     * @param array{id: string, code: string}|null $current
     */
    private function code(string $shortName, bool $dataCheck, ?array $current, bool $shipping = false): string
    {
        if ($dataCheck) {
            return StationCode::DATA_CHECK;
        }
        if ($shipping) {
            return StationCode::SHIPPING;
        }
        if ($current !== null && !\in_array($current['code'], [StationCode::DATA_CHECK, StationCode::SHIPPING, ''], true)) {
            return $current['code'];
        }
        $base = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '_', strtr($shortName, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss'])), '_'));
        $base = $base === '' || \in_array($base, [StationCode::DATA_CHECK, StationCode::SHIPPING], true) ? 'station' : mb_substr($base, 0, 24);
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
        unset($values['dataCheck'], $values['shipping']);

        return $values;
    }

    /**
     * 0.12: Station ist „Versand“ geworden – offene Jobs mit Schritt dort in Sendungsgruppen einordnen.
     */
    private function groupShipments(Actor $actor, Context $context): void
    {
        foreach ($this->shipmentGroupKeeper->groupAll($actor, $context) as $event) {
            $this->eventDispatcher->dispatch($event, $event->getName());
        }
    }

    /**
     * @param list<array<string, mixed>> $payload
     */
    private function write(array $payload, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusStationRepository->upsert($payload, $c));
    }
}
