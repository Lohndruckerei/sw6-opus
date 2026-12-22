<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.14: Einstellung „Job-Arten“ (admin-job-kind.schema.json): Präfix der Jobnummer.
 *
 * - ND und REKLA sind vorbelegt (system): Kürzel fest, nicht löschbar, Name und Farbe änderbar; REKLA bleibt aktiv.
 * - Kürzel 2–6 Großbuchstaben, eindeutig, nach dem Anlegen nicht änderbar (steht in Jobnummern).
 * - Löschen nur eigene ohne Jobs (auch abgebrochene zählen), sonst 409 OPUS__JOB_KIND_IN_USE.
 * - Änderungen im Änderungsprotokoll (subject job_kind, subject_id aus dem Kürzel abgeleitet).
 */
class JobKindService
{
    private const NAME_LENGTH = 60;

    public function __construct(
        private readonly Connection $connection,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, pattern: string}
     */
    public function list(Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $counts = array_map('intval', $this->connection->fetchAllKeyValue('SELECT kind, COUNT(*) FROM ld_opus_job WHERE kind IS NOT NULL GROUP BY kind'));
        $rows = $this->connection->fetchAllAssociative(
            "SELECT code, name, color, `system`, active FROM ld_opus_job_kind ORDER BY FIELD(code, 'ND', 'REKLA') = 0, FIELD(code, 'ND', 'REKLA'), code",
        );

        return [
            'items' => array_map(fn (array $r) => $this->format($r, $counts[$r['code']] ?? 0, $german), $rows),
            'pattern' => JobNumber::PREFIX_PATTERN,
        ];
    }

    /**
     * @return array<string, mixed>|null aktive Art (für „Ersatz produzieren“)
     */
    public function get(string $code): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT code, name, color, `system`, active FROM ld_opus_job_kind WHERE code = :code', ['code' => $code]);

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $body jobKindWrite
     *
     * @return array<string, mixed>
     */
    public function create(array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $errors = [];
        $code = $body['code'] ?? null;
        if (!\is_string($code) || preg_match(JobNumber::KIND_PATTERN, $code) !== 1) {
            $errors[] = ['path' => 'code', 'message' => $actor->german ? 'Kürzel: 2 bis 6 Großbuchstaben (A–Z), z. B. MUSTER.' : 'Code: 2 to 6 capital letters (A–Z), e.g. SAMPLE.'];
        } elseif ($this->get($code) !== null) {
            $errors[] = ['path' => 'code', 'message' => $actor->german ? \sprintf('Das Kürzel %s gibt es schon.', $code) : \sprintf('The code %s already exists.', $code)];
        }
        $name = $this->name($body['name'] ?? null, $actor->german, $errors);
        $color = $this->color($body['color'] ?? null, $actor->german, $errors);
        $active = $body['active'] ?? true;
        if (!\is_bool($active)) {
            $errors[] = ['path' => 'active', 'message' => $actor->german ? 'Aktiv: ja oder nein.' : 'Active: yes or no.'];
        }
        $this->unknown($body, ['code', 'name', 'color', 'active'], $actor->german, $errors);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }

        $this->connection->insert('ld_opus_job_kind', [
            'code' => $code,
            'name' => json_encode($name, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
            'color' => $color,
            '`system`' => 0, // reserviertes Wort in MySQL 8, DBAL quotet Spaltennamen nicht
            'active' => $active ? 1 : 0,
            'created_at' => self::now(),
        ]);
        $this->changeLog->record(ChangeLog::JOB_KIND, self::subjectId($code), 'created', null, ['code' => $code, 'name' => $name, 'color' => $color, 'active' => $active], $actor);

        return $this->format((array) $this->get($code), 0, $actor->german);
    }

    /**
     * @param array<string, mixed> $body jobKindPatch
     *
     * @return array<string, mixed>
     */
    public function update(string $code, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $row = $this->get($code);
        if ($row === null) {
            throw OpusException::jobKindNotFound($code, $actor->german);
        }
        $errors = [];
        $this->unknown($body, ['name', 'color', 'active'], $actor->german, $errors);
        if ($body === []) {
            $errors[] = ['path' => '', 'message' => $actor->german ? 'Nichts zu ändern.' : 'Nothing to change.'];
        }
        $before = ['name' => json_decode((string) $row['name'], true), 'color' => (string) $row['color'], 'active' => (bool) $row['active']];
        $after = $before;
        if (\array_key_exists('name', $body)) {
            $after['name'] = $this->name($body['name'], $actor->german, $errors);
        }
        if (\array_key_exists('color', $body)) {
            $after['color'] = $this->color($body['color'], $actor->german, $errors);
        }
        if (\array_key_exists('active', $body)) {
            if (!\is_bool($body['active'])) {
                $errors[] = ['path' => 'active', 'message' => $actor->german ? 'Aktiv: ja oder nein.' : 'Active: yes or no.'];
            } elseif ($code === JobNumber::REKLA && $body['active'] === false) {
                $errors[] = ['path' => 'active', 'message' => $actor->german ? 'REKLA bleibt aktiv: Ordo legt Reklamations-Arbeitsaufträge damit an.' : 'REKLA stays active: Ordo creates complaint work orders with it.'];
            } else {
                $after['active'] = $body['active'];
            }
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        [$old, $new] = ChangeLog::diff($before, $after);
        if ($new !== []) {
            $this->connection->update('ld_opus_job_kind', [
                'name' => json_encode($after['name'], \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
                'color' => $after['color'],
                'active' => $after['active'] ? 1 : 0,
                'updated_at' => self::now(),
            ], ['code' => $code]);
            $this->changeLog->record(ChangeLog::JOB_KIND, self::subjectId($code), 'updated', $old, $new, $actor);
        }
        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE kind = :code', ['code' => $code]);

        return $this->format((array) $this->get($code), $count, $actor->german);
    }

    public function delete(string $code, Context $context): void
    {
        $actor = $this->actorResolver->resolve($context);
        $row = $this->get($code);
        if ($row === null) {
            throw OpusException::jobKindNotFound($code, $actor->german);
        }
        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE kind = :code', ['code' => $code]);
        $name = $this->label($row, $actor->german);
        if ((bool) $row['system'] || $count > 0) {
            throw OpusException::jobKindInUse($code, $name, $count, (bool) $row['system'], $actor->german);
        }
        $this->connection->delete('ld_opus_job_kind', ['code' => $code]);
        $this->changeLog->record(ChangeLog::JOB_KIND, self::subjectId($code), 'deleted', ['code' => $code, 'name' => json_decode((string) $row['name'], true)], null, $actor);
    }

    /**
     * Änderungsprotokoll einer Art (subject_id aus dem Kürzel).
     */
    public static function subjectId(string $code): string
    {
        return Uuid::fromStringToHex('ld_opus_job_kind.' . $code);
    }

    /**
     * @param array<string, mixed> $row
     */
    public function label(array $row, bool $german): string
    {
        $name = json_decode((string) $row['name'], true) ?: [];

        return (string) ((!$german && \is_string($name['en-GB'] ?? null) && $name['en-GB'] !== '' ? $name['en-GB'] : null) ?? $name['de-DE'] ?? $row['code']);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function format(array $row, int $count, bool $german): array
    {
        $name = json_decode((string) $row['name'], true) ?: [];

        return [
            'code' => (string) $row['code'],
            'name' => ['de-DE' => (string) ($name['de-DE'] ?? $row['code']), 'en-GB' => \is_string($name['en-GB'] ?? null) && $name['en-GB'] !== '' ? $name['en-GB'] : null],
            'label' => $this->label($row, $german),
            'color' => (string) $row['color'],
            'system' => (bool) $row['system'],
            'active' => (bool) $row['active'],
            'jobCount' => $count,
        ];
    }

    /**
     * @param list<array{path: string, message: string}> $errors
     *
     * @return array{de-DE: string, en-GB: ?string}
     */
    private function name(mixed $value, bool $german, array &$errors): array
    {
        $de = \is_array($value) && \is_string($value['de-DE'] ?? null) ? trim($value['de-DE']) : '';
        $en = \is_array($value) && \is_string($value['en-GB'] ?? null) ? trim($value['en-GB']) : '';
        if ($de === '' || mb_strlen($de) > self::NAME_LENGTH) {
            $errors[] = ['path' => 'name.de-DE', 'message' => $german ? 'Name (Deutsch): 1 bis 60 Zeichen.' : 'Name (German): 1 to 60 characters.'];
        }
        if (mb_strlen($en) > self::NAME_LENGTH) {
            $errors[] = ['path' => 'name.en-GB', 'message' => $german ? 'Name (Englisch): höchstens 60 Zeichen.' : 'Name (English): at most 60 characters.'];
        }

        return ['de-DE' => $de, 'en-GB' => $en !== '' ? $en : null];
    }

    /**
     * @param list<array{path: string, message: string}> $errors
     */
    private function color(mixed $value, bool $german, array &$errors): string
    {
        if (!\is_string($value) || preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
            $errors[] = ['path' => 'color', 'message' => $german ? 'Farbe als #rrggbb, z. B. #2563eb.' : 'Colour as #rrggbb, e.g. #2563eb.'];

            return '';
        }

        return strtolower($value);
    }

    /**
     * @param array<string, mixed>                       $body
     * @param list<string>                               $known
     * @param list<array{path: string, message: string}> $errors
     */
    private function unknown(array $body, array $known, bool $german, array &$errors): void
    {
        foreach (array_diff(array_keys($body), $known) as $key) {
            $errors[] = ['path' => (string) $key, 'message' => $german
                ? ($key === 'code' ? 'Das Kürzel lässt sich nicht ändern (steht schon in Arbeitsauftragsnummern).' : 'Unbekanntes Feld.')
                : ($key === 'code' ? 'The code cannot be changed (it is already part of work order numbers).' : 'Unknown field.')];
        }
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
