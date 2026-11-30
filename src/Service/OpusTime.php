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
}
