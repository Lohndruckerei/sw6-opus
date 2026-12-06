<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Job;

/**
 * Vertrag 0.6: warum ein Job abgebrochen wurde (opus.job.cancelled, cancelReasonCode).
 */
final class CancelReason
{
    /** Ordo hat die Position von INTERN weg umgeleitet (ordo.position.target_changed) */
    public const TARGET_CHANGED = 'target_changed';
    /** Position in Ordo storniert (ordo.position.state_changed, to cancelled) */
    public const POSITION_CANCELLED = 'position_cancelled';
    /** 0.14: Ordo hat den Ersatz einer Reklamation zurückgenommen (ordo.complaint.replacement_cancelled) */
    public const COMPLAINT_CANCELLED = 'complaint_cancelled';

    private function __construct()
    {
    }
}
