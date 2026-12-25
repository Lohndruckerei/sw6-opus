<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fehler der Produktion mit den Codes aus dem Vertrag (admin-action.schema.json#/$defs/errors).
 * getErrors() liefert die Einträge genau in Vertragsform: title und detail in der Sprache des Benutzers,
 * meta ohne Shopware-Hülle. Status laut admin-api.yaml: 404 (NotFound) und 409 (Conflict, immer mit der aktuellen
 * Akte in meta.job); 422 kommt in 0.1 nicht vor.
 */
class OpusException extends HttpException
{
    public const STEP_STATUS_CHANGED = 'OPUS__STEP_STATUS_CHANGED';
    public const STEP_NOT_READY = 'OPUS__STEP_NOT_READY';
    public const STEP_NOT_FOUND = 'OPUS__STEP_NOT_FOUND';
    public const JOB_NOT_FOUND = 'OPUS__JOB_NOT_FOUND';
    public const JOB_CANCELLED = 'OPUS__JOB_CANCELLED';
    public const STATION_NOT_FOUND = 'OPUS__STATION_NOT_FOUND';
    public const VALIDATION_FAILED = 'OPUS__VALIDATION_FAILED';
    public const RULE_NOT_FOUND = 'OPUS__RULE_NOT_FOUND';
    public const RULE_CHANGED = 'OPUS__RULE_CHANGED';
    public const STATION_IN_USE = 'OPUS__STATION_IN_USE';
    public const STEP_BLOCKED_BY_EXCHANGE = 'OPUS__STEP_BLOCKED_BY_EXCHANGE';
    /** 0.18 */
    public const STEP_BLOCKED_BY_ORDO = 'OPUS__STEP_BLOCKED_BY_ORDO';
    public const JOB_CHANGED = 'OPUS__JOB_CHANGED';
    /** 0.32: Karte zeigt einen alten Stand der Konfiguration */
    public const CONFIGURATION_CHANGED = 'OPUS__CONFIGURATION_CHANGED';
    public const STATION_NOT_ASSIGNED = 'OPUS__STATION_NOT_ASSIGNED';
    public const PROCESS_NOT_FOUND = 'OPUS__PROCESS_NOT_FOUND';
    public const PROCESS_IN_USE = 'OPUS__PROCESS_IN_USE';
    public const SETTING_TYPE_NOT_FOUND = 'OPUS__SETTING_TYPE_NOT_FOUND';
    public const SETTING_TYPE_IN_USE = 'OPUS__SETTING_TYPE_IN_USE';
    public const STEP_STATION_MISSING = 'OPUS__STEP_STATION_MISSING';
    /** 0.11: Pflicht-Prüfliste beim „Fertig“ nicht vollständig abgehakt (422) */
    public const CHECKLIST_INCOMPLETE = 'OPUS__CHECKLIST_INCOMPLETE';
    /** 0.14 */
    public const JOB_KIND_NOT_FOUND = 'OPUS__JOB_KIND_NOT_FOUND';
    public const JOB_KIND_IN_USE = 'OPUS__JOB_KIND_IN_USE';
    public const REPLACEMENT_NOT_ALLOWED = 'OPUS__REPLACEMENT_NOT_ALLOWED';
    // 0.21: Sammelformen
    public const GANG_NOT_FOUND = 'OPUS__GANG_NOT_FOUND';
    public const GANG_CHANGED = 'OPUS__GANG_CHANGED';
    public const GANG_MEMBER_BLOCKED = 'OPUS__GANG_MEMBER_BLOCKED';
    /** 0.31: Produktionsweg */
    public const ROUTE_NOT_ALLOWED = 'OPUS__ROUTE_NOT_ALLOWED';
    public const ROUTE_CONFIRMATION_REQUIRED = 'OPUS__ROUTE_CONFIRMATION_REQUIRED';
    public const GANG_DECISION_REQUIRED = 'OPUS__GANG_DECISION_REQUIRED';
    public const STATION_HAS_WORK = 'OPUS__STATION_HAS_WORK';
    public const MOVE_NOT_POSSIBLE = 'OPUS__MOVE_NOT_POSSIBLE';
    public const MOVE_WARNING = 'OPUS__MOVE_WARNING';

    /**
     * 409 (0.31.2): „Verschieben“ bzw. Rückgängig eines Ersatz-Auftrags geht nicht (mehr); der Satz steht in `detail`.
     */
    public static function moveNotPossible(string $jobId, string $detail, bool $german): self
    {
        return new self(Response::HTTP_CONFLICT, self::MOVE_NOT_POSSIBLE, $german ? 'Verschieben nicht möglich' : 'Move not possible', $detail, ['jobId' => $jobId]);
    }

    /**
     * 409 (0.31.2): Ziel mit Warnung ohne confirmWarnings.
     */
    public static function moveWarning(string $jobId, string $detail, bool $german): self
    {
        return new self(Response::HTTP_CONFLICT, self::MOVE_WARNING, $german ? 'Bitte bestätigen' : 'Please confirm', $detail, ['jobId' => $jobId]);
    }

    /**
     * 403 (0.31): Stufe reicht nicht.
     *
     * @param array{level: string, stationName: ?string, reason: ?string} $access
     */
    public static function routeNotAllowed(string $jobId, ?string $stepId, array $access, string $detail, bool $german): self
    {
        return new self(
            Response::HTTP_FORBIDDEN,
            self::ROUTE_NOT_ALLOWED,
            $german ? 'Produktionsweg hier nicht änderbar' : 'Production route cannot be changed here',
            $detail,
            ['jobId' => $jobId] + ($stepId !== null ? ['stepId' => $stepId] : []) + ['access' => $access],
        );
    }

    /**
     * 409 (0.31): Warnungen mit confirm, die dieses Speichern neu auslöst, sind nicht bestätigt.
     *
     * @param list<array<string, mixed>> $warnings alle Warnungen
     */
    public static function routeConfirmationRequired(string $jobId, array $warnings, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::ROUTE_CONFIRMATION_REQUIRED,
            $german ? 'Bitte bestätigen' : 'Please confirm',
            $german ? 'Bitte die Warnungen prüfen und bestätigen.' : 'Please check and confirm the warnings.',
            ['jobId' => $jobId, 'warnings' => $warnings],
        );
    }

    /**
     * 409 (0.31): gemeinsamer Schritt einer Sammelform geändert, ohne zu sagen, für wen.
     *
     * @param array<string, mixed> $gang gangForm
     */
    public static function gangDecisionRequired(string $jobId, string $stepId, string $gangNumber, array $gang, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::GANG_DECISION_REQUIRED,
            $german ? 'Sammelform: für wen ändern?' : 'Gang form: change for whom?',
            $german
                ? \sprintf('Dieser Schritt läuft gemeinsam als Sammelform %s. Für alle ändern oder den Auftrag vorher lösen?', $gangNumber)
                : \sprintf('This step runs together as gang form %s. Change it for all or take the work order out first?', $gangNumber),
            ['jobId' => $jobId, 'stepId' => $stepId, 'gang' => $gang],
        );
    }

    /**
     * 409 (0.31): Station mit offenen Schritten abschalten.
     *
     * @param array{waiting: int, upcoming: int, inProgress: int, blocked: int} $openWork
     */
    public static function stationHasWork(string $stationId, string $stationName, array $openWork, bool $german): self
    {
        $n = array_sum($openWork);

        return new self(
            Response::HTTP_CONFLICT,
            self::STATION_HAS_WORK,
            $german ? 'Station hat noch Arbeit' : 'Station still has work',
            $german
                ? \sprintf('An „%s“ %s noch %d %s. Bitte zuerst auf eine andere Maschine verlegen.', $stationName, $n === 1 ? 'liegt' : 'liegen', $n, $n === 1 ? 'Arbeitsgang' : 'Arbeitsgänge')
                : \sprintf('“%s” still has %d open %s. Please move the work to another machine first.', $stationName, $n, $n === 1 ? 'step' : 'steps'),
            ['stationId' => $stationId, 'openWork' => $openWork],
        );
    }

    public static function gangNotFound(string $gangId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::GANG_NOT_FOUND,
            $german ? 'Sammelform nicht gefunden' : 'Gang form not found',
            $german ? 'Diese Sammelform gibt es nicht. Bitte die Ansicht neu laden.' : 'This gang form does not exist. Please reload the view.',
            ['gangId' => $gangId],
        );
    }

    /**
     * 0.21: expectedRevision veraltet, Sammelform nicht mehr offen oder nichts zu tun (409), aktuelle Sammelform in meta.gang.
     *
     * @param array<string, mixed> $gang
     */
    public static function gangChanged(string $detail, array $gang, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::GANG_CHANGED,
            $german ? 'Sammelform geändert' : 'Gang form changed',
            $detail,
            ['gangId' => $gang['id'] ?? null, 'gang' => $gang],
        );
    }

    /**
     * 0.21: ein Mitglied an der Maschine ist angehalten (409).
     *
     * @param list<string>         $jobIds
     * @param list<string>         $jobNumbers
     * @param array<string, mixed> $gang
     */
    public static function gangMemberBlocked(array $jobIds, array $jobNumbers, string $stationName, array $gang, bool $german): self
    {
        $list = implode(', ', $jobNumbers);

        return new self(
            Response::HTTP_CONFLICT,
            self::GANG_MEMBER_BLOCKED,
            $german ? 'Mitglied angehalten' : 'Member on hold',
            $german
                ? \sprintf('%s ist an „%s“ angehalten. Erst den Halt lösen oder den Arbeitsauftrag aus der Sammelform lösen.', $list, $stationName)
                : \sprintf('%s is on hold at “%s”. Release the hold first or remove the work order from the gang form.', $list, $stationName),
            ['jobIds' => $jobIds, 'gang' => $gang],
        );
    }

    public static function jobKindNotFound(string $code, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::JOB_KIND_NOT_FOUND,
            $german ? 'Arbeitsauftrags-Art nicht gefunden' : 'Work order kind not found',
            $german ? \sprintf('Die Arbeitsauftrags-Art %s gibt es nicht (mehr). Bitte die Liste neu laden.', $code) : \sprintf('The work order kind %s does not exist (any more). Please reload the list.', $code),
            ['code' => $code],
        );
    }

    /**
     * 409: vorbelegte Art bzw. Art mit Jobs → deaktivieren statt löschen.
     */
    public static function jobKindInUse(string $code, string $name, int $jobCount, bool $system, bool $german): self
    {
        $detail = match (true) {
            $system && $german => \sprintf('„%s“ ist vorbelegt und kann nicht gelöscht werden. Name und Farbe lassen sich ändern.', $name),
            $system => \sprintf('“%s” is predefined and cannot be deleted. Name and colour can be changed.', $name),
            $german => \sprintf('„%s“ steht an %d Arbeitsaufträgen und kann nicht gelöscht werden. Stattdessen deaktivieren.', $name, $jobCount),
            default => \sprintf('“%s” is used by %d work orders and cannot be deleted. Please deactivate it instead.', $name, $jobCount),
        };

        return new self(
            Response::HTTP_CONFLICT,
            self::JOB_KIND_IN_USE,
            $german ? 'Arbeitsauftrags-Art wird benutzt' : 'Work order kind in use',
            $detail,
            ['code' => $code, 'jobCount' => $jobCount],
        );
    }

    public static function replacementNotAllowed(string $jobId, string $jobNumber, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::REPLACEMENT_NOT_ALLOWED,
            $german ? 'Ersatz nicht möglich' : 'Replacement not possible',
            $german
                ? \sprintf('%s ist abgebrochen. Ersatz geht nur von einem laufenden oder fertigen Arbeitsauftrag – bitte den Arbeitsauftrag der Position wählen.', $jobNumber)
                : \sprintf('%s has been cancelled. A replacement can only be made from a running or finished work order – please choose the work order of the line item.', $jobNumber),
            ['jobId' => $jobId],
        );
    }

    /**
     * 0.5: Station dem Benutzer nicht zugeordnet (403).
     */
    public static function stationNotAssigned(string $stationId, string $stationName, bool $german): self
    {
        $label = $stationName !== '' ? '„' . $stationName . '“' : ($german ? 'Diese Station' : 'This station');

        return new self(
            Response::HTTP_FORBIDDEN,
            self::STATION_NOT_ASSIGNED,
            $german ? 'Nicht zugeordnet' : 'Not assigned',
            $german
                ? $label . ' ist dir nicht zugeordnet. Die Zuordnung kommt aus den Arbeitsplätzen in Ordo – bitte an die Einrichtung wenden.'
                : $label . ' is not assigned to you. The assignment comes from the workspaces in Ordo – please contact the setup team.',
            ['stationId' => $stationId],
        );
    }

    /**
     * 409 (0.3): von Hand freigeben geht nicht, solange der Datentausch mit Proba läuft.
     *
     * @param array<string, mixed> $job aktuelle Akte
     */
    /**
     * 409 (0.18): in Ordo angehalten (blockReasonCode ordo_hold) – nur Ordo setzt fort.
     *
     * @param array<string, mixed> $job
     */
    public static function stepBlockedByOrdo(string $stepId, string $stationName, string $jobNumber, array $job, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::STEP_BLOCKED_BY_ORDO,
            $german ? 'In Ordo angehalten' : 'On hold in Ordo',
            $german
                ? \sprintf('„%s“ für %s ist in Ordo angehalten. Fortsetzen geht in der Seitenleiste „Auftrag“ (Ordo).', $stationName, $jobNumber)
                : \sprintf('“%s” for %s is on hold in Ordo. Resume it in the “Order” side panel (Ordo).', $stationName, $jobNumber),
            ['stepId' => $stepId, 'currentStatus' => 'blocked', 'job' => $job],
        );
    }

    public static function stepBlockedByExchange(string $stepId, string $stationName, string $jobNumber, array $job, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::STEP_BLOCKED_BY_EXCHANGE,
            $german ? 'Angehalten durch Datentausch' : 'Blocked by artwork exchange',
            $german
                ? \sprintf('„%s“ für %s ist wegen eines Datentauschs angehalten. Freigeben kann nur die Datenprüfung in Proba, sobald der Datentausch entschieden ist.', $stationName, $jobNumber)
                : \sprintf('“%s” for %s is blocked by an artwork exchange. Only the artwork check in Proba can release it once the exchange is decided.', $stationName, $jobNumber),
            ['stepId' => $stepId, 'currentStatus' => 'blocked', 'job' => $job],
        );
    }

    /**
     * 409 (0.3): Stand der Route weicht ab (add/move mit expectedRevision).
     *
     * @param array<string, mixed> $job aktuelle Akte
     */
    public static function jobChanged(int $expected, int $current, string $jobNumber, ?string $byName, ?string $atTime, array $job, bool $german): self
    {
        $who = $byName !== null
            ? ' (' . $byName . ($atTime !== null ? ', ' . $atTime . ($german ? ' Uhr' : '') : '') . ')'
            : '';

        return new self(
            Response::HTTP_CONFLICT,
            self::JOB_CHANGED,
            $german ? 'Arbeitsauftrag wurde inzwischen geändert' : 'Work order was changed in the meantime',
            $german
                ? \sprintf('An %s hat inzwischen jemand anderes Schritte geändert%s. Die Akte ist jetzt aktuell – bitte die Änderung prüfen und noch einmal ausführen.', $jobNumber, $who)
                : \sprintf('Someone else changed steps of %s in the meantime%s. The job file is now up to date – please check and try again.', $jobNumber, $who),
            ['expectedRevision' => $expected, 'currentRevision' => $current, 'job' => $job],
        );
    }

    /**
     * 409 (0.32): Konfiguration, Einstellungen oder Anweisung haben sich geändert, seit die Karte geladen wurde.
     *
     * @param array<string, mixed> $job aktuelle Akte
     */
    public static function configurationChanged(string $stepId, string $jobNumber, array $job, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::CONFIGURATION_CHANGED,
            $german ? 'Konfiguration wurde geändert' : 'Configuration was changed',
            $german
                ? \sprintf('Die Konfiguration von %s wurde geändert. Es ist nichts gestartet. Bitte die neuen Werte prüfen und noch einmal starten.', $jobNumber)
                : \sprintf('The configuration of %s was changed. Nothing was started. Please check the new values and start again.', $jobNumber),
            ['stepId' => $stepId, 'job' => $job],
        );
    }

    /**
     * 422 (0.11): Pflicht-Prüfliste nicht vollständig abgehakt.
     *
     * @param list<string>         $missing Schlüssel (items[].key)
     * @param list<string>         $labels  Anzeige der fehlenden Punkte
     * @param array<string, mixed> $job     aktuelle Akte
     */
    public static function checklistIncomplete(string $stepId, array $missing, array $labels, array $job, bool $german): self
    {
        return new self(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            self::CHECKLIST_INCOMPLETE,
            $german ? 'Prüfliste unvollständig' : 'Checklist incomplete',
            $german
                ? \sprintf('Bitte alle Punkte der Prüfliste abhaken: %s. Bei einer Abweichung „Problem melden“ → „Abweichung in der Prüfung“.', implode(', ', $labels))
                : \sprintf('Please tick all checklist items: %s. If something differs, use “Report problem” → “Check failed”.', implode(', ', $labels)),
            ['stepId' => $stepId, 'missing' => $missing, 'job' => $job],
        );
    }

    /**
     * 422 mit Fehlern je Feld (Admin-API 0.2).
     *
     * @param list<array{path: string, message: string}> $errors
     */
    public static function validationFailed(array $errors, bool $german): self
    {
        return new self(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            self::VALIDATION_FAILED,
            $german ? 'Eingaben prüfen' : 'Please check your input',
            $german
                ? (\count($errors) === 1 ? 'Ein Feld ist nicht in Ordnung.' : \sprintf('%d Felder sind nicht in Ordnung.', \count($errors)))
                : (\count($errors) === 1 ? 'One field is not valid.' : \sprintf('%d fields are not valid.', \count($errors))),
            ['errors' => $errors],
        );
    }

    public static function ruleNotFound(string $ruleId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::RULE_NOT_FOUND,
            $german ? 'Regel nicht gefunden' : 'Rule not found',
            $german ? 'Diese Regel gibt es nicht (mehr). Bitte die Liste neu laden.' : 'This rule does not exist (any more). Please reload the list.',
            ['ruleId' => $ruleId],
        );
    }

    /**
     * 409: Regel wurde inzwischen von jemand anderem geändert; aktuelle Regel in meta.rule.
     *
     * @param array<string, mixed> $rule aktuelle Regel in Vertragsform
     */
    public static function ruleChanged(array $rule, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::RULE_CHANGED,
            $german ? 'Regel wurde inzwischen geändert' : 'Rule was changed in the meantime',
            $german
                ? \sprintf('„%s“ wurde zwischendurch geändert. Bitte den neuen Stand ansehen und die eigene Änderung noch einmal machen.', $rule['name'])
                : \sprintf('“%s” was changed in the meantime. Please look at the new version and make your change again.', $rule['name']),
            ['ruleId' => $rule['id'], 'rule' => $rule],
        );
    }

    /**
     * 409: Station hat Arbeitsschritte oder wird in Regeln genannt → deaktivieren statt löschen.
     *
     * @param list<array{id: string, name: string}> $rules
     */
    public static function stationInUse(string $stationId, string $stationName, int $stepCount, array $rules, bool $german): self
    {
        $parts = [];
        if ($stepCount > 0) {
            $parts[] = $german
                ? \sprintf('An „%s“ hängen %d Arbeitsschritte', $stationName, $stepCount)
                : \sprintf('%d work steps belong to “%s”', $stepCount, $stationName);
        }
        if ($rules !== []) {
            $names = implode(', ', array_map(static fn (array $r) => ($german ? '„' : '“') . $r['name'] . ($german ? '“' : '”'), $rules));
            $parts[] = $german
                ? (\count($rules) === 1 ? 'die Regel ' . $names . ' nennt die Station' : 'die Regeln ' . $names . ' nennen die Station')
                : (\count($rules) === 1 ? 'the rule ' . $names . ' uses the station' : 'the rules ' . $names . ' use the station');
        }
        $sentence = ucfirst(implode($german ? ', und ' : ', and ', $parts)) . '.';
        $hint = $german
            ? ' Statt zu löschen bitte deaktivieren – dann bekommen neue Arbeitsaufträge diese Station nicht mehr.'
            : ' Please deactivate it instead of deleting – new work orders will then no longer get this station.';

        return new self(
            Response::HTTP_CONFLICT,
            self::STATION_IN_USE,
            $german ? 'Station wird noch gebraucht' : 'Station is still in use',
            $sentence . $hint,
            ['stationId' => $stationId, 'stepCount' => $stepCount, 'rules' => $rules],
        );
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(
        int $statusCode,
        string $errorCode,
        private readonly string $title,
        string $detail,
        private readonly array $meta = [],
    ) {
        parent::__construct($statusCode, $errorCode, $detail);
    }

    public static function stepNotFound(string $stepId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::STEP_NOT_FOUND,
            $german ? 'Arbeitsschritt nicht gefunden' : 'Work step not found',
            $german
                ? 'Diesen Arbeitsschritt gibt es nicht mehr. Bitte die Liste neu laden.'
                : 'This work step no longer exists. Please reload the list.',
            ['stepId' => $stepId],
        );
    }

    /**
     * Station unbekannt (Liste einer Station). Code noch nicht im Vertrag 0.1, Erweiterung vorgeschlagen.
     */
    public static function stationNotFound(string $stationId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::STATION_NOT_FOUND,
            $german ? 'Station nicht gefunden' : 'Station not found',
            $german
                ? 'Diese Station gibt es nicht (mehr). Bitte eine Station aus der Liste wählen.'
                : 'This station does not exist (any more). Please choose a station from the list.',
        );
    }

    public static function jobNotFound(string $jobId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::JOB_NOT_FOUND,
            $german ? 'Arbeitsauftrag nicht gefunden' : 'Work order not found',
            $german
                ? 'Diesen Arbeitsauftrag gibt es nicht (mehr). Bitte nach der Bestellnummer suchen.'
                : 'This work order does not exist (any more). Please search by order number.',
        );
    }

    /**
     * @param array<string, mixed> $job aktuelle Akte in Vertragsform
     */
    public static function jobCancelled(string $jobNumber, string $stepId, string $currentStatus, array $job, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::JOB_CANCELLED,
            $german ? 'Arbeitsauftrag abgebrochen' : 'Work order cancelled',
            $german
                ? \sprintf('Arbeitsauftrag %s ist abgebrochen. Schritte lassen sich nicht mehr ändern – bitte beim Kundenservice nachfragen.', $jobNumber)
                : \sprintf('Work order %s has been cancelled. Its steps can no longer be changed – please ask customer service.', $jobNumber),
            ['stepId' => $stepId, 'currentStatus' => $currentStatus, 'job' => $job],
        );
    }

    /**
     * @param array<string, mixed> $job aktuelle Akte in Vertragsform
     */
    public static function stepNotReady(string $stepId, string $currentStatus, string $stationName, string $jobNumber, ?string $previousStationName, array $job, bool $german): self
    {
        $previous = $previousStationName ?? ($german ? 'der vorige Schritt' : 'the previous step');

        return new self(
            Response::HTTP_CONFLICT,
            self::STEP_NOT_READY,
            $german ? 'Schritt ist noch nicht dran' : 'Step is not ready yet',
            $german
                ? \sprintf('„%s“ ist für %s noch nicht dran: zuerst muss „%s“ fertig sein.', $stationName, $jobNumber, $previous)
                : \sprintf('“%s” is not ready yet for %s: “%s” has to be finished first.', $stationName, $jobNumber, $previous),
            ['stepId' => $stepId, 'currentStatus' => $currentStatus, 'job' => $job],
        );
    }

    /**
     * @param array<string, mixed> $job aktuelle Akte in Vertragsform
     */
    public static function stepStatusChanged(
        string $stepId,
        string $expectedStatus,
        string $currentStatus,
        string $stationName,
        string $jobNumber,
        ?string $byName,
        ?string $atTime,
        array $job,
        bool $german,
    ): self {
        $who = $byName ?? ($german ? 'Jemand' : 'Someone');
        $at = $atTime !== null ? ($german ? ' um ' . $atTime . ' Uhr' : ' at ' . $atTime) : '';
        $hint = $german
            ? ' Die Liste wurde aktualisiert – bitte prüfen, ob noch etwas zu tun ist.'
            : ' The list has been refreshed – please check whether anything is left to do.';

        $detail = match ($currentStatus) {
            'in_progress' => $german
                ? \sprintf('%s hat „%s“ für %s%s gestartet.', $who, $stationName, $jobNumber, $at)
                : \sprintf('%s started “%s” for %s%s.', $who, $stationName, $jobNumber, $at),
            'done' => $german
                ? \sprintf('%s hat „%s“ für %s%s fertig gemeldet.', $who, $stationName, $jobNumber, $at)
                : \sprintf('%s finished “%s” for %s%s.', $who, $stationName, $jobNumber, $at),
            default => $german
                ? \sprintf('„%s“ für %s hat inzwischen den Status „%s“.', $stationName, $jobNumber, $currentStatus)
                : \sprintf('“%s” for %s now has the status “%s”.', $stationName, $jobNumber, $currentStatus),
        };

        return new self(
            Response::HTTP_CONFLICT,
            self::STEP_STATUS_CHANGED,
            $german ? 'Schritt wurde inzwischen geändert' : 'Step was changed in the meantime',
            $detail . $hint,
            ['stepId' => $stepId, 'expectedStatus' => $expectedStatus, 'currentStatus' => $currentStatus, 'job' => $job],
        );
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * @return array<string, mixed>
     */
    public function getMeta(): array
    {
        return $this->meta;
    }

    public function getErrors(bool $withTrace = false): \Generator
    {
        $error = [
            'status' => (string) $this->getStatusCode(),
            'code' => $this->getErrorCode(),
            'title' => $this->title,
            'detail' => $this->getMessage(),
        ];
        if ($this->meta !== []) {
            $error['meta'] = $this->meta;
        }

        yield $error;
    }

    /**
     * 0.7: Prozess unbekannt (404).
     */
    public static function processNotFound(string $processId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::PROCESS_NOT_FOUND,
            $german ? 'Arbeitsgang nicht gefunden' : 'Operation not found',
            $german ? 'Diesen Arbeitsgang gibt es nicht (mehr). Bitte die Liste neu laden.' : 'This operation does not exist (any more). Please reload the list.',
            ['processId' => $processId],
        );
    }

    /**
     * 0.7: Einstellungsart unbekannt (404).
     */
    public static function settingTypeNotFound(string $settingTypeId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::SETTING_TYPE_NOT_FOUND,
            $german ? 'Einstellungsart nicht gefunden' : 'Setting type not found',
            $german ? 'Diese Einstellungsart gibt es nicht (mehr). Bitte die Liste neu laden.' : 'This setting type does not exist (any more). Please reload the list.',
            ['settingTypeId' => $settingTypeId],
        );
    }

    /**
     * 0.7: Prozess wird benutzt (409) – Stationen, Schritte, Regeln.
     *
     * @param list<array{id: string, name: string}> $rules
     */
    public static function processInUse(string $processId, string $name, int $stationCount, int $stepCount, array $rules, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::PROCESS_IN_USE,
            $german ? 'Arbeitsgang wird noch gebraucht' : 'Operation is still in use',
            self::usageSentence($german ? \sprintf('Zum Arbeitsgang „%s“', $name) : \sprintf('The operation “%s”', $name), $stationCount, $stepCount, $rules, $german)
                . ($german ? ' Statt zu löschen bitte deaktivieren – dann kommt er in neue Routen nicht mehr.' : ' Please deactivate it instead of deleting – it will then no longer be added to new routes.'),
            ['processId' => $processId, 'stationCount' => $stationCount, 'stepCount' => $stepCount, 'rules' => $rules],
        );
    }

    /**
     * 0.7: Einstellungsart wird benutzt (409).
     *
     * @param list<array{id: string, name: string}> $rules
     * @param list<string>                          $processes 0.31: Arbeitsgänge, die sie als Feld im Produktionsweg zeigen
     */
    public static function settingTypeInUse(string $settingTypeId, string $name, int $stationCount, int $stepCount, array $rules, bool $german, array $processes = []): self
    {
        $field = $processes === [] ? '' : ($german
            ? \sprintf('„%s“ ist ein Feld im Produktionsweg bei: %s.', $name, implode(', ', $processes))
            : \sprintf('“%s” is a field of the production route for: %s.', $name, implode(', ', $processes)));
        $other = $stationCount > 0 || $stepCount > 0 || $rules !== [];

        return new self(
            Response::HTTP_CONFLICT,
            self::SETTING_TYPE_IN_USE,
            $german ? 'Einstellungsart wird noch gebraucht' : 'Setting type is still in use',
            ($other ? self::usageSentence($german ? \sprintf('Die Einstellungsart „%s“', $name) : \sprintf('The setting type “%s”', $name), $stationCount, $stepCount, $rules, $german, true) : '')
                . ($field !== '' && $other ? ' ' : '') . $field
                . ($german ? ' Statt zu löschen bitte deaktivieren.' : ' Please deactivate it instead of deleting.'),
            ['settingTypeId' => $settingTypeId, 'stationCount' => $stationCount, 'stepCount' => $stepCount, 'rules' => $rules],
        );
    }

    /**
     * 0.7: Schritt ohne Maschine lässt sich nicht starten, fertig melden oder anhalten (409).
     *
     * @param array<string, mixed> $job aktuelle Akte
     */
    public static function stepStationMissing(string $stepId, string $currentStatus, string $processName, string $jobNumber, array $job, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::STEP_STATION_MISSING,
            $german ? 'Keine Maschine gewählt' : 'No machine chosen',
            $german
                ? \sprintf('Für „%s“ von %s ist noch keine Maschine gewählt. Bitte zuerst eine Maschine wählen (Planer).', $processName, $jobNumber)
                : \sprintf('No machine has been chosen yet for “%s” of %s. Please choose a machine first (planner).', $processName, $jobNumber),
            ['stepId' => $stepId, 'currentStatus' => $currentStatus, 'job' => $job],
        );
    }

    /**
     * @param list<array{id: string, name: string}> $rules
     */
    private static function usageSentence(string $subject, int $stationCount, int $stepCount, array $rules, bool $german, bool $uses = false): string
    {
        $parts = [];
        if ($stationCount > 0) {
            $parts[] = $german ? \sprintf('%d Stationen', $stationCount) : \sprintf('%d stations', $stationCount);
        }
        if ($stepCount > 0) {
            $parts[] = $german ? \sprintf('%d Arbeitsschritte', $stepCount) : \sprintf('%d work steps', $stepCount);
        }
        $names = implode(', ', array_map(static fn (array $r) => ($german ? '„' : '“') . $r['name'] . ($german ? '“' : '”'), $rules));
        $sentence = $german
            ? $subject . ($uses ? ' nutzen ' : ' gehören ') . ($parts !== [] ? implode(' und ', $parts) : 'keine Stationen')
            : $subject . ' is used by ' . ($parts !== [] ? implode(' and ', $parts) : 'no stations');
        if ($rules !== []) {
            $sentence .= $german
                ? (\count($rules) === 1 ? ', und die Regel ' . $names . ' nennt ' . ($uses ? 'sie' : 'ihn') : ', und die Regeln ' . $names . ' nennen ' . ($uses ? 'sie' : 'ihn'))
                : ', and ' . (\count($rules) === 1 ? 'the rule ' : 'the rules ') . $names . ' ' . (\count($rules) === 1 ? 'uses' : 'use') . ' it';
        }

        return $sentence . '.';
    }
}
