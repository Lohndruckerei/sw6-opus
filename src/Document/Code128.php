<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Document;

/**
 * Vertrag 0.29 (W2): Strichcode Code 128 (Zeichensatz B, ASCII 32–126) als SVG für den Laufzettel.
 * Inhalt = Jobnummer; für 1D-Handscanner, die keinen QR lesen. Ohne Bibliothek, nur die Normtabelle.
 */
final class Code128
{
    /** Balken/Lücken-Breiten je Symbolwert 0–105 (ISO/IEC 15417), Stop extra */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232',
    ];
    private const START_B = 104;
    private const STOP = '2331112';

    private function __construct()
    {
    }

    /**
     * Breiten der Module (abwechselnd Balken, Lücke, beginnend mit Balken) oder null, wenn ein Zeichen nicht in B passt.
     *
     * @return list<int>|null
     */
    public static function modules(string $text): ?array
    {
        if ($text === '' || preg_match('/^[\x20-\x7E]+$/', $text) !== 1) {
            return null;
        }
        $values = [self::START_B];
        $sum = self::START_B;
        foreach (str_split($text) as $i => $char) {
            $value = \ord($char) - 32;
            $values[] = $value;
            $sum += $value * ($i + 1);
        }
        $values[] = $sum % 103;
        $widths = [];
        foreach ($values as $value) {
            foreach (str_split(self::PATTERNS[$value]) as $w) {
                $widths[] = (int) $w;
            }
        }
        foreach (str_split(self::STOP) as $w) {
            $widths[] = (int) $w;
        }

        return $widths;
    }

    /**
     * SVG (ohne Klartext, den setzt die Vorlage), Ruhezone 10 Module je Seite; Höhe in Modulen.
     */
    public static function svg(string $text, int $height = 40): ?string
    {
        $widths = self::modules($text);
        if ($widths === null) {
            return null;
        }
        $quiet = 10;
        $x = $quiet;
        $rects = '';
        foreach ($widths as $i => $w) {
            if ($i % 2 === 0) {
                $rects .= sprintf('<rect x="%d" y="0" width="%d" height="%d"/>', $x, $w, $height);
            }
            $x += $w;
        }
        $total = $x + $quiet;

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" preserveAspectRatio="none" shape-rendering="crispEdges"><rect width="%d" height="%d" fill="#fff"/><g fill="#000">%s</g></svg>',
            $total, $height, $total, $height, $rects,
        );
    }

    /**
     * PNG über GD (wie der QR), sonst SVG. 3 Pixel je Modul, damit der Druck scharf bleibt.
     */
    public static function dataUri(string $text): ?string
    {
        $widths = self::modules($text);
        if ($widths === null) {
            return null;
        }
        if (\extension_loaded('gd')) {
            $scale = 3;
            $quiet = 10;
            $height = 120;
            $image = imagecreate((array_sum($widths) + 2 * $quiet) * $scale, $height);
            if ($image !== false) {
                imagecolorallocate($image, 255, 255, 255);
                $black = (int) imagecolorallocate($image, 0, 0, 0);
                $x = $quiet;
                foreach ($widths as $i => $w) {
                    if ($i % 2 === 0) {
                        imagefilledrectangle($image, $x * $scale, 0, ($x + $w) * $scale - 1, $height - 1, $black);
                    }
                    $x += $w;
                }
                ob_start();
                imagepng($image);
                $png = (string) ob_get_clean();
                imagedestroy($image);

                return 'data:image/png;base64,' . base64_encode($png);
            }
        }
        $svg = self::svg($text);

        return $svg !== null ? 'data:image/svg+xml;base64,' . base64_encode($svg) : null;
    }
}
