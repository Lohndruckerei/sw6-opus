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
            $german ? 'Job nicht gefunden' : 'Job not found',
            $german
                ? 'Diesen Job gibt es nicht (mehr). Bitte nach der Auftragsnummer suchen.'
                : 'This job does not exist (any more). Please search by order number.',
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
            $german ? 'Job abgebrochen' : 'Job cancelled',
            $german
                ? \sprintf('Job %s ist abgebrochen. Schritte lassen sich nicht mehr ändern – bitte beim Kundenservice nachfragen.', $jobNumber)
                : \sprintf('Job %s has been cancelled. Its steps can no longer be changed – please ask customer service.', $jobNumber),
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
}
