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
    public const STATION_NOT_ASSIGNED = 'OPUS__STATION_NOT_ASSIGNED';
    public const USER_NOT_FOUND = 'OPUS__USER_NOT_FOUND';
    public const ASSIGNMENT_CHANGED = 'OPUS__ASSIGNMENT_CHANGED';
    public const PROCESS_NOT_FOUND = 'OPUS__PROCESS_NOT_FOUND';
    public const PROCESS_IN_USE = 'OPUS__PROCESS_IN_USE';
    public const SETTING_TYPE_NOT_FOUND = 'OPUS__SETTING_TYPE_NOT_FOUND';
    public const SETTING_TYPE_IN_USE = 'OPUS__SETTING_TYPE_IN_USE';
    public const STEP_STATION_MISSING = 'OPUS__STEP_STATION_MISSING';
    /** 0.11: Pflicht-Prüfliste beim „Fertig“ nicht vollständig abgehakt (422) */
    public const CHECKLIST_INCOMPLETE = 'OPUS__CHECKLIST_INCOMPLETE';
    /** 0.12: Sammelversand (README 0.12) */
    public const SHIPMENT_GROUP_NOT_FOUND = 'OPUS__SHIPMENT_GROUP_NOT_FOUND';
    public const SHIPMENT_GROUP_CHANGED = 'OPUS__SHIPMENT_GROUP_CHANGED';
    public const SHIPMENT_GROUP_INCOMPLETE = 'OPUS__SHIPMENT_GROUP_INCOMPLETE';
    public const SHIPPING_VIA_GROUP = 'OPUS__SHIPPING_VIA_GROUP';
    public const SHIPMENT_REPORT_FAILED = 'OPUS__SHIPMENT_REPORT_FAILED';
    /** 0.14 */
    public const JOB_KIND_NOT_FOUND = 'OPUS__JOB_KIND_NOT_FOUND';
    public const JOB_KIND_IN_USE = 'OPUS__JOB_KIND_IN_USE';
    public const REPLACEMENT_NOT_ALLOWED = 'OPUS__REPLACEMENT_NOT_ALLOWED';
    // 0.21: Sammelformen
    public const GANG_NOT_FOUND = 'OPUS__GANG_NOT_FOUND';
    public const GANG_CHANGED = 'OPUS__GANG_CHANGED';
    public const GANG_MEMBER_BLOCKED = 'OPUS__GANG_MEMBER_BLOCKED';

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
     * 0.12: Sendungsgruppe gibt es nicht (mehr) (404).
     */
    public static function shipmentGroupNotFound(string $groupId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::SHIPMENT_GROUP_NOT_FOUND,
            $german ? 'Sendung nicht gefunden' : 'Shipment not found',
            $german ? 'Diese Sendung gibt es nicht mehr. Bitte die Versand-Ansicht neu laden.' : 'This shipment no longer exists. Please reload the shipping view.',
            ['groupId' => $groupId],
        );
    }

    /**
     * 0.12: expectedRevision veraltet bzw. Gruppe inzwischen done oder entfallen (409), aktuelle Versand-Ansicht in meta.shipping.
     *
     * @param array<string, mixed> $shipping shippingView
     */
    public static function shipmentGroupChanged(string $groupId, string $label, int $expected, int $current, array $shipping, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::SHIPMENT_GROUP_CHANGED,
            $german ? 'Sendung geändert' : 'Shipment changed',
            $german
                ? \sprintf('%s wurde inzwischen geändert. Die Ansicht ist aktualisiert – bitte prüfen und erneut versuchen.', $label)
                : \sprintf('%s has been changed in the meantime. The view is updated – please check and try again.', $label),
            ['groupId' => $groupId, 'expectedRevision' => $expected, 'currentRevision' => $current, 'shipping' => $shipping],
        );
    }

    /**
     * 0.12: „Versand fertig“/„Abholbereit“ bei unvollständiger oder angehaltener Gruppe, Freigeben ohne angekommenen Job (409).
     *
     * @param array<string, mixed> $shipping shippingView
     */
    public static function shipmentGroupIncomplete(string $groupId, string $detail, array $shipping, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::SHIPMENT_GROUP_INCOMPLETE,
            $german ? 'Sendung noch nicht vollständig' : 'Shipment not complete yet',
            $detail,
            ['groupId' => $groupId, 'shipping' => $shipping],
        );
    }

    /**
     * 0.12: „Fertig“ am Versand-Schritt einer Sendungsgruppe – geht nur je Gruppe (409).
     */
    public static function shippingViaGroup(string $stepId, string $groupId, bool $german, string $stationName = ''): self
    {
        // Probelauf 09.12.: Stationsname statt fest „Versand“ (die Station heißt im Test „Verpackung“)
        $station = $stationName !== '' ? $stationName : ($german ? 'Versand' : 'shipping');

        return new self(
            Response::HTTP_CONFLICT,
            self::SHIPPING_VIA_GROUP,
            $german ? 'Versand je Sendung' : 'Shipping per shipment',
            $german
                ? \sprintf('An „%s“ geht „Fertig“ nur für die ganze Sendung: bitte in der Versand-Ansicht „Versand fertig“ wählen.', $station)
                : \sprintf('At “%s”, “Done” only works for the whole shipment: please choose “Shipped” in the shipping view.', $station),
            ['stepId' => $stepId, 'groupId' => $groupId],
        );
    }

    /**
     * 0.12: Vectura hat die Versandmeldung abgelehnt, nichts geändert (422).
     *
     * @param list<array{code: string, detail: string}> $errors
     */
    public static function shipmentReportFailed(string $groupId, array $errors, bool $german): self
    {
        $details = implode('; ', array_map(static fn (array $e) => $e['detail'], $errors));

        return new self(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            self::SHIPMENT_REPORT_FAILED,
            $german ? 'Versandmeldung abgelehnt' : 'Shipment report rejected',
            $german
                ? \sprintf('Vectura hat die Sendung nicht angenommen: %s Nichts wurde geändert – bitte die Bestellung prüfen.', rtrim($details, '.') . '.')
                : \sprintf('Vectura did not accept the shipment: %s Nothing was changed – please check the order.', rtrim($details, '.') . '.'),
            ['groupId' => $groupId, 'vecturaErrors' => $errors],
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
                ? $label . ' ist dir nicht zugeordnet. Die Zuordnung pflegt der Planer – bitte dort melden.'
                : $label . ' is not assigned to you. The planner maintains the assignment – please contact them.',
            ['stationId' => $stationId],
        );
    }

    /**
     * 0.5: Benutzer unbekannt oder ohne Opus-Recht (404).
     */
    public static function userNotFound(string $userId, bool $german): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::USER_NOT_FOUND,
            $german ? 'Mitarbeiter nicht gefunden' : 'Employee not found',
            $german
                ? 'Diesen Benutzer gibt es nicht oder er hat kein Opus-Recht. Bitte die Liste neu laden.'
                : 'This user does not exist or has no Opus permission. Please reload the list.',
            ['userId' => $userId],
        );
    }

    /**
     * 0.5: Zuordnung inzwischen von jemand anderem geändert (409), aktueller Stand in meta.assignment.
     *
     * @param array<string, mixed> $assignment assignmentUser
     */
    public static function assignmentChanged(array $assignment, bool $german): self
    {
        $name = (string) ($assignment['name'] ?? '');

        return new self(
            Response::HTTP_CONFLICT,
            self::ASSIGNMENT_CHANGED,
            $german ? 'Zuordnung geändert' : 'Assignment changed',
            $german
                ? 'Die Stationen von ' . $name . ' wurden inzwischen von jemand anderem geändert. Bitte den aktuellen Stand prüfen und erneut speichern.'
                : 'The stations of ' . $name . ' have been changed by someone else in the meantime. Please check the current state and save again.',
            ['userId' => (string) ($assignment['userId'] ?? ''), 'assignment' => $assignment],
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
     * 0.13: Prüfliste unvollständig beim „Versand fertig“/„Abholbereit“ einer Gruppe (422, ohne meta.shipping).
     *
     * @param list<array{stepId: string, jobId: string, jobNumber: string, missing: list<string>}> $missingSteps
     * @param list<string>                                                                          $parts       „10070-2 (Kantenschutz)“
     */
    public static function groupChecklistIncomplete(string $groupId, array $missingSteps, array $parts, bool $german): self
    {
        return new self(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            self::CHECKLIST_INCOMPLETE,
            $german ? 'Prüfliste unvollständig' : 'Checklist incomplete',
            $german
                ? \sprintf('Bitte die Prüfliste abhaken: %s. Bei einer Abweichung „Problem melden“.', implode('; ', $parts))
                : \sprintf('Please tick the checklist: %s. If something differs, use “Report problem”.', implode('; ', $parts)),
            ['groupId' => $groupId, 'missingSteps' => $missingSteps],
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
     */
    public static function settingTypeInUse(string $settingTypeId, string $name, int $stationCount, int $stepCount, array $rules, bool $german): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::SETTING_TYPE_IN_USE,
            $german ? 'Einstellungsart wird noch gebraucht' : 'Setting type is still in use',
            self::usageSentence($german ? \sprintf('Die Einstellungsart „%s“', $name) : \sprintf('The setting type “%s”', $name), $stationCount, $stepCount, $rules, $german, true)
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
