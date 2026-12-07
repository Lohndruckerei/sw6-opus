<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;

/**
 * Entfernt aus allowedActions (am Schritt, Listeneintrag und Job), was der Benutzer nach seinen Rechten nicht darf.
 * Die Produktion berechnet allowedActions ohne Rechte (docs/contract/README.md, Dienste).
 *
 * worker:  start, finish, block, unblock, ticket, 0.8 reroute (Zuordnung prüft der Kern) · planner: skip, move, addStep,
 * 0.7 assignStation (Maschine wählen), 0.14 replacement (Ersatz produzieren)
 */
final class AllowedActionsFilter
{
    public const WORKER = 'ld_opus.worker';
    public const PLANNER = 'ld_opus.planner';
    public const WORKER_ACTIONS = ['start', 'finish', 'block', 'unblock', 'ticket', 'reroute'];
    public const PLANNER_ACTIONS = ['skip', 'move', 'addStep', 'assignStation', 'replacement'];

    private function __construct()
    {
    }

    /**
     * @return list<string>
     */
    public static function forbidden(Context $context): array
    {
        $source = $context->getSource();
        $allowed = static fn (string $privilege): bool => $source instanceof AdminApiSource && $source->isAllowed($privilege);
        $forbidden = [];
        if (!$allowed(self::WORKER)) {
            $forbidden = array_merge($forbidden, self::WORKER_ACTIONS);
        }
        if (!$allowed(self::PLANNER)) {
            $forbidden = array_merge($forbidden, self::PLANNER_ACTIONS);
        }

        return $forbidden;
    }

    /**
     * @param array<string, mixed> $item queueItem, step oder job
     *
     * @return array<string, mixed>
     */
    public static function item(array $item, Context $context): array
    {
        $forbidden = self::forbidden($context);
        if ($forbidden === [] || !isset($item['allowedActions']) || !\is_array($item['allowedActions'])) {
            return $item;
        }
        $item['allowedActions'] = array_values(array_diff($item['allowedActions'], $forbidden));

        return $item;
    }

    /**
     * Akte: Schritte und Job selbst.
     *
     * @param array<string, mixed> $job
     *
     * @return array<string, mixed>
     */
    public static function job(array $job, Context $context): array
    {
        if (isset($job['steps']) && \is_array($job['steps'])) {
            $job['steps'] = array_map(static fn (array $step): array => self::item($step, $context), $job['steps']);
        }

        return self::item($job, $context);
    }
}
