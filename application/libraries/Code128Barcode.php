<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Minimal Code 128 (code set B) barcode generator - SVG output, no
 * dependencies. Code set B covers printable ASCII (space .. DEL), which is
 * everything a library card number may contain. Standard USB scanners read
 * it back as the exact text.
 */
final class Code128Barcode
{
    /** Bar/space module widths for symbol values 0-106 (106 = stop). */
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
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const START_B = 104;
    private const STOP = 106;
    private const QUIET_ZONE_MODULES = 10;

    public function __construct(array $params = [])
    {
    }

    public static function canEncode(string $text): bool
    {
        return $text !== '' && preg_match('/^[\x20-\x7E]+$/', $text) === 1;
    }

    /**
     * Symbol values for $text: start B, data, checksum, stop.
     *
     * @return int[]
     */
    public static function encode(string $text): array
    {
        if (!self::canEncode($text)) {
            throw new InvalidArgumentException('Code 128 B supports printable ASCII only');
        }

        $values = [self::START_B];
        $checksum = self::START_B;
        foreach (str_split($text) as $i => $char) {
            $value = ord($char) - 32;
            $values[] = $value;
            $checksum += ($i + 1) * $value;
        }
        $values[] = $checksum % 103;
        $values[] = self::STOP;

        return $values;
    }

    /**
     * Bar/space widths in modules, starting with a bar.
     *
     * @return int[]
     */
    public static function moduleWidths(string $text): array
    {
        $widths = [];
        foreach (self::encode($text) as $value) {
            foreach (str_split(self::PATTERNS[$value]) as $w) {
                $widths[] = (int) $w;
            }
        }

        return $widths;
    }

    /**
     * Scalable SVG of the barcode with the human-readable text underneath.
     */
    public function svg(string $text, int $moduleWidth = 2, int $barHeight = 60, bool $showText = true): string
    {
        $moduleWidth = max(1, $moduleWidth);
        $barHeight = max(10, $barHeight);
        $quiet = self::QUIET_ZONE_MODULES * $moduleWidth;

        $rects = '';
        $x = $quiet;
        $isBar = true;
        foreach (self::moduleWidths($text) as $w) {
            $width = $w * $moduleWidth;
            if ($isBar) {
                $rects .= '<rect x="' . $x . '" y="0" width="' . $width . '" height="' . $barHeight . '"/>';
            }
            $x += $width;
            $isBar = !$isBar;
        }

        $totalWidth = $x + $quiet;
        $fontSize = 14;
        $totalHeight = $showText ? $barHeight + $fontSize + 6 : $barHeight;
        $label = htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $totalWidth . '" height="' . $totalHeight
            . '" viewBox="0 0 ' . $totalWidth . ' ' . $totalHeight . '" role="img" aria-label="' . $label . '">'
            . '<rect width="100%" height="100%" fill="#fff"/>'
            . '<g fill="#000">' . $rects . '</g>';
        if ($showText) {
            $svg .= '<text x="' . ($totalWidth / 2) . '" y="' . ($barHeight + $fontSize + 2)
                . '" text-anchor="middle" font-family="monospace" font-size="' . $fontSize . '" fill="#000">'
                . $label . '</text>';
        }

        return $svg . '</svg>';
    }
}
