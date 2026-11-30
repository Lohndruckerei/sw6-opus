<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Document;

/**
 * QR-Code als Data-URI für den Laufzettel (Inhalt: Job-ID, Vertrag 0.1 Punkt 6).
 * Nutzt chillerlan/php-qrcode, wenn installiert (Composer); sonst null – dann zeigt der Laufzettel nur die Jobnummer groß.
 */
final class QrCode
{
    private function __construct()
    {
    }

    public static function available(): bool
    {
        return class_exists(\chillerlan\QRCode\QRCode::class);
    }

    public static function dataUri(string $content): ?string
    {
        if (!self::available()) {
            return null;
        }
        // PNG über GD bevorzugt (sicher in dompdf), sonst SVG
        $types = \extension_loaded('gd') ? ['png', 'svg'] : ['svg'];
        foreach ($types as $type) {
            try {
                $options = new \chillerlan\QRCode\QROptions([
                    'outputType' => $type,
                    'outputBase64' => true,
                    'scale' => 6,
                    'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
                    'addQuietzone' => true,
                ]);
                $uri = (new \chillerlan\QRCode\QRCode($options))->render($content);
                if (\is_string($uri) && str_starts_with($uri, 'data:')) {
                    return $uri;
                }
            } catch (\Throwable) {
                // nächste Ausgabeart versuchen
            }
        }

        return null;
    }
}
