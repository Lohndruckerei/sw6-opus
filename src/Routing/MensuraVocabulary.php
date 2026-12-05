<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;

/**
 * Vokabular aus Mensura (Kern 0.10.1, ausgelagert in 0.12.1): Kalkulationen, Materialien und Optionen mit technischem Namen
 * und Namen in der Sprache des Benutzers – nur lesend, ohne Preise und ohne Fremdschlüssel; läuft ohne Mensura (null).
 * Genutzt von RoutingConditionCatalog (Auswahlhilfe) und RoutingEngine (Namen in Begründungen).
 * Wird umgestellt auf Mensuras VocabularyProvider, sobald der auf Mensura main ist (R18-2).
 */
class MensuraVocabulary
{
    /** Präfix der Mensura-Tabellen (im Shop-Test umgestellt, um fehlende Tabellen zu simulieren) */
    private string $tables = 'ld_mensura_';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Nur lesend aus den Mensura-Tabellen; null, wenn Mensura nicht aktiv ist, Tabellen fehlen oder die Abfrage scheitert.
     *
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array<string, array{label: string, values: array<string, string>}>}|null
     */
    public function read(bool $german): ?array
    {
        try {
            if ((int) $this->connection->fetchOne("SELECT active FROM plugin WHERE name = 'LdMensura'") !== 1) {
                return null;
            }
            $t = $this->tables;
            $system = (string) hex2bin(Defaults::LANGUAGE_SYSTEM);
            $lang = $this->connection->fetchOne(
                'SELECT l.id FROM language l JOIN locale lo ON lo.id = l.locale_id WHERE lo.code = ? LIMIT 1',
                [$german ? 'de-DE' : 'en-GB'],
            );
            $params = ['lang' => \is_string($lang) ? $lang : $system, 'sys' => $system];
            $name = static fn (string $a) => "COALESCE(NULLIF(TRIM({$a}u.name), ''), NULLIF(TRIM({$a}s.name), ''), {$a}.technical_name)";
            $join = static fn (string $table, string $a) => " LEFT JOIN `{$t}{$table}_translation` {$a}u ON {$a}u.`{$t}{$table}_id` = {$a}.id AND {$a}u.language_id = :lang"
                . " LEFT JOIN `{$t}{$table}_translation` {$a}s ON {$a}s.`{$t}{$table}_id` = {$a}.id AND {$a}s.language_id = :sys";

            $calc = [];
            foreach ($this->connection->fetchAllAssociative(
                "SELECT technical_name AS k, COALESCE(NULLIF(TRIM(name), ''), technical_name) AS label FROM `{$t}calculation` WHERE active = 1 OR active IS NULL"
            ) as $row) {
                $calc[(string) $row['k']] ??= (string) $row['label'];
            }
            $material = [];
            foreach ($this->connection->fetchAllAssociative(
                "SELECT m.technical_name AS k, {$name('m')} AS label FROM `{$t}material` m" . $join('material', 'm') . ' WHERE m.active = 1 OR m.active IS NULL',
                $params,
            ) as $row) {
                $material[(string) $row['k']] ??= (string) $row['label'];
            }
            $groups = [];
            foreach ($this->connection->fetchAllAssociative(
                "SELECT g.technical_name AS g, {$name('g')} AS glabel, v.technical_name AS k, {$name('v')} AS label FROM `{$t}option_value` v JOIN `{$t}option_group` g ON g.id = v.option_group_id"
                . $join('option_group', 'g') . $join('option_value', 'v') . ' ORDER BY g.position, v.position',
                $params,
            ) as $row) {
                $g = (string) $row['g'];
                $groups[$g]['label'] ??= (string) $row['glabel'];
                $groups[$g]['values'][(string) $row['k']] ??= (string) $row['label'];
            }

            return [$calc, $material, $groups];
        } catch (\Throwable) {
            return null;
        }
    }
}
