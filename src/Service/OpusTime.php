<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

/**
 * Zeiten der Produktion: gespeichert in UTC (Shopware), ausgegeben in der Zeitzone des Betriebs.
 * „Heute“ (Ampel, „heute fertig“) bezieht sich ebenfalls auf diese Zeitzone.
 */
final class OpusTime
{
    public const TIMEZONE = 'Europe/Berlin';

    private function __construct()
    {
    }

    public static function zone(): \DateTimeZone
    {
        return new \DateTimeZone(self::TIMEZONE);
    }

    public static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    /**
     * 0.8: Zeitpunkt einer neuen Aktion an einem Job, streng nach der letzten (Ordo: occurredAt steigt je Job).
     * Fällt jetzt in dieselbe Sekunde wie der letzte Protokolleintrag (oder davor), eine Sekunde nach dessen Sekunde.
     *
     * @param string|null $lastUtc letzter Protokolleintrag des Jobs (UTC, Speicherformat)
     */
    public static function after(?string $lastUtc): \DateTimeImmutable
    {
        $now = self::now();
        if ($lastUtc === null || $lastUtc === '') {
            return $now;
        }
        $last = new \DateTimeImmutable($lastUtc, new \DateTimeZone('UTC'));
        $lastSecond = (int) $last->format('U');
        if ((int) $now->format('U') > $lastSecond) {
            return $now;
        }

        return (new \DateTimeImmutable('@' . ($lastSecond + 1)))->setTimezone(new \DateTimeZone('UTC'));
    }

    public static function dateTime(?\DateTimeInterface $value): ?string
    {
        return $value === null ? null : \DateTimeImmutable::createFromInterface($value)->setTimezone(self::zone())->format(\DATE_ATOM);
    }

    public static function date(?\DateTimeInterface $value): ?string
    {
        return $value === null ? null : \DateTimeImmutable::createFromInterface($value)->setTimezone(self::zone())->format('Y-m-d');
    }

    public static function clock(?\DateTimeInterface $value): ?string
    {
        return $value === null ? null : \DateTimeImmutable::createFromInterface($value)->setTimezone(self::zone())->format('H:i');
    }

    public static function today(): string
    {
        return (new \DateTimeImmutable('now', self::zone()))->format('Y-m-d');
    }

    /**
     * Ampel aus dem Termin (Vertrag: urgency).
     */
    public static function urgency(?\DateTimeInterface $dueAt): string
    {
        $due = self::date($dueAt);
        if ($due === null) {
            return 'none';
        }
        $today = self::today();

        return match (true) {
            $due < $today => 'overdue',
            $due === $today => 'today',
            default => 'normal',
        };
    }

    /** Zeitpunkt in der Form, in der die Datenbank ihn speichert (UTC, Millisekunden) */
    public static function storage(\DateTimeInterface $at): string
    {
        return \DateTimeImmutable::createFromInterface($at)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }
}
