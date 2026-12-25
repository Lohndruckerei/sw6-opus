<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

/**
 * 0.31: Ein Job bzw. eine Sammelform lässt sich nicht verlegen; die Transaktion rollt zurück, der Satz steht im Ergebnis.
 */
final class RelocateRefused extends \RuntimeException
{
    public function __construct(
        public readonly string $result,
        string $message,
    ) {
        parent::__construct($message);
    }
}
