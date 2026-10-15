<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/CertificateTemplateValidator.php';
require_once __DIR__ . '/CertificateValueFormatter.php';

/**
 * Renders a validated template config + a data snapshot into the HTML that
 * Dompdf turns into the certificate PDF.
 *
 * Every certificate is exactly one page: a fixed-size, position:relative box
 * holding the background, border, watermark, a content area (header + body
 * in normal flow) and a footer pinned to the bottom. Several certificates can
 * be rendered into one document (bulk printing) - each box ends with a page
 * break, and nothing uses position:fixed, so one certificate's footer can
 * never repeat on another certificate's page.
 *
 * Safety: all template text and all data values are HTML-escaped. Data values
 * are substituted after the inline markup (**bold**, __underline__) has been
 * applied to the template text, so a student's name can never inject markup.
 * Images come only from pre-resolved data URIs passed in $context.
 */
class CertificateTemplateRenderer
{
    /** Page sizes in mm (portrait). */
    public const PAGE_DIMENSIONS = [
        'A3'     => [297, 420],
        'A4'     => [210, 297],
        'A5'     => [148, 210],
        'LETTER' => [215.9, 279.4],
        'LEGAL'  => [215.9, 355.6],
    ];

    private const DEFAULT_MARGIN_MM = 15;
    private const DEFAULT_FOOTER_MM = 35;
    private const PX_PER_MM = 3.7795;

    /** @var array<string,string> */
    private array $placeholderTypes = [];
    /** @var array<string,mixed> */
    private array $data = [];
    /** @var array<string,mixed> */
    private array $context = [];
    private CertificateValueFormatter $formatter;

    public function __construct()
    {
        $this->formatter = new CertificateValueFormatter();
    }

    /**
     * Full HTML document for one or more certificates.
     *
     * @param list<array{config:array<string,mixed>,data:array<string,mixed>,context:array<string,mixed>,placeholder_types:array<string,string>}> $pages
     */
    public function renderDocument(array $pages): string
    {
        if ($pages === []) {
            throw new InvalidArgumentException('Nothing to render.');
        }

        [$width, $height] = self::pageDimensions($pages[0]['config']['page'] ?? []);
        $body = '';
        $last = count($pages) - 1;
        foreach ($pages as $index => $page) {
            $body .= $this->renderPage($page['config'], $page['data'], $page['context'], $page['placeholder_types'], $index === $last);
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            . sprintf('@page { size: %smm %smm; margin: 0; }', $this->num($width), $this->num($height))
            . 'html, body { margin: 0; padding: 0; }'
            . '.cert-page { position: relative; overflow: hidden; page-break-inside: avoid; }'
            . '.cert-break { page-break-after: always; }'
            . '.cert-abs { position: absolute; }'
            . 'p { margin: 0; }'
            . 'table.cert-table { border-collapse: collapse; width: 100%; }'
            . 'table.cert-cols { border-collapse: collapse; width: 100%; }'
            . 'table.cert-cols td { vertical-align: top; padding: 0; }'
            . '</style></head><body>' . $body . '</body></html>';
    }

    /**
     * @param array<string,mixed>  $config
     * @return array{0:float,1:float} [width_mm, height_mm]
     */
    public static function pageDimensions(array $page): array
    {
        $size = strtoupper((string) ($page['size'] ?? 'A4'));
        [$width, $height] = self::PAGE_DIMENSIONS[$size] ?? self::PAGE_DIMENSIONS['A4'];

        return ($page['orientation'] ?? 'portrait') === 'landscape' ? [$height, $width] : [$width, $height];
    }

    /**
     * @param array<string,mixed>  $config
     * @param array<string,mixed>  $data
     * @param array<string,mixed>  $context
     * @param array<string,string> $placeholderTypes
     */
    private function renderPage(array $config, array $data, array $context, array $placeholderTypes, bool $isLast): string
    {
        $this->data = $data;
        $this->context = $context;
        $this->placeholderTypes = $placeholderTypes;
        $this->formatter = new CertificateValueFormatter((string) ($context['date_format'] ?? 'd-m-Y'));

        $page = (array) ($config['page'] ?? []);
        [$width, $height] = self::pageDimensions($page);
        $margins = array_merge(
            ['top' => self::DEFAULT_MARGIN_MM, 'right' => self::DEFAULT_MARGIN_MM, 'bottom' => self::DEFAULT_MARGIN_MM, 'left' => self::DEFAULT_MARGIN_MM],
            (array) ($page['margins_mm'] ?? [])
        );
        $footerHeight = (float) ($page['footer_height_mm'] ?? self::DEFAULT_FOOTER_MM);
        $styles = (array) ($config['styles'] ?? []);
        $sections = (array) ($config['sections'] ?? []);

        $baseStyle = $this->css([
            'font-family' => $this->fontStack((string) ($styles['font_family'] ?? 'DejaVu Serif')),
            'font-size'   => $this->num((float) ($styles['font_size_pt'] ?? 12)) . 'pt',
            'color'       => (string) ($styles['color'] ?? '#000000'),
            'line-height' => $this->num((float) ($styles['line_height'] ?? 1.5)),
            'width'       => $this->num($width) . 'mm',
            'height'      => $this->num($height) . 'mm',
        ]);

        $html = '<div class="cert-page' . ($isLast ? '' : ' cert-break') . '" style="' . $baseStyle . '">';
        $html .= $this->renderBackground($page, $width, $height);
        $html .= $this->renderBorder($page, $width, $height);
        $html .= $this->renderWatermark((array) ($page['watermark'] ?? []), $width, $height, (string) ($context['watermark_text'] ?? ''));

        $contentWidth = $width - $margins['left'] - $margins['right'];
        $flow = '';
        $positioned = '';
        foreach (['header', 'body'] as $section) {
            foreach ((array) ($sections[$section] ?? []) as $element) {
                if (isset($element['position'])) {
                    $positioned .= $this->renderPositioned($element);
                } else {
                    $flow .= $this->renderElement($element, $contentWidth);
                }
            }
        }
        $footer = '';
        foreach ((array) ($sections['footer'] ?? []) as $element) {
            if (isset($element['position'])) {
                $positioned .= $this->renderPositioned($element);
            } else {
                $footer .= $this->renderElement($element, $contentWidth);
            }
        }

        $html .= '<div class="cert-abs" style="' . $this->css([
            'left'     => $this->num($margins['left']) . 'mm',
            'top'      => $this->num($margins['top']) . 'mm',
            'width'    => $this->num($contentWidth) . 'mm',
            'height'   => $this->num(max(10, $height - $margins['top'] - $margins['bottom'] - $footerHeight)) . 'mm',
            'overflow' => 'hidden',
        ]) . '">' . $flow . '</div>';

        if ($footer !== '') {
            $html .= '<div class="cert-abs" style="' . $this->css([
                'left'   => $this->num($margins['left']) . 'mm',
                'top'    => $this->num($height - $margins['bottom'] - $footerHeight) . 'mm',
                'width'  => $this->num($contentWidth) . 'mm',
                'height' => $this->num($footerHeight) . 'mm',
            ]) . '">' . $footer . '</div>';
        }

        return $html . $positioned . '</div>';
    }

    // ------------------------------------------------------------------
    // Page decorations
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $page
     */
    private function renderBackground(array $page, float $width, float $height): string
    {
        $background = (array) ($page['background'] ?? []);
        $html = '';
        if (!empty($background['color'])) {
            $html .= '<div class="cert-abs" style="left:0;top:0;width:' . $this->num($width) . 'mm;height:' . $this->num($height) . 'mm;background-color:' . $this->e($background['color']) . ';"></div>';
        }
        if (!empty($background['asset_id'])) {
            $src = $this->context['images']['asset:' . (int) $background['asset_id']] ?? null;
            if ($src !== null) {
                $opacity = isset($background['opacity']) ? (float) $background['opacity'] : 1.0;
                $html .= '<img class="cert-abs" src="' . $this->e($src) . '" style="left:0;top:0;width:' . $this->num($width) . 'mm;height:' . $this->num($height) . 'mm;opacity:' . $this->num($opacity) . ';">';
            }
        }

        return $html;
    }

    /**
     * @param array<string,mixed> $page
     */
    private function renderBorder(array $page, float $width, float $height): string
    {
        $border = (array) ($page['border'] ?? []);
        $style = (string) ($border['style'] ?? 'none');
        $borderWidth = (float) ($border['width_px'] ?? 0);
        if ($border === [] || $style === 'none' || $borderWidth <= 0) {
            return '';
        }
        $inset = (float) ($border['inset_mm'] ?? 6);
        $widthMm = $borderWidth / self::PX_PER_MM;

        return '<div class="cert-abs" style="' . $this->css([
            'left'   => $this->num($inset) . 'mm',
            'top'    => $this->num($inset) . 'mm',
            'width'  => $this->num(max(1, $width - 2 * $inset - 2 * $widthMm)) . 'mm',
            'height' => $this->num(max(1, $height - 2 * $inset - 2 * $widthMm)) . 'mm',
            'border' => $this->num($borderWidth) . 'px ' . $style . ' ' . ($border['color'] ?? '#000000'),
        ]) . '"></div>';
    }

    /**
     * @param array<string,mixed> $watermark
     */
    private function renderWatermark(array $watermark, float $width, float $height, string $extraText): string
    {
        $html = '';
        $texts = [];
        if (!empty($watermark['text'])) {
            $texts[] = [
                (string) $watermark['text'],
                (float) ($watermark['opacity'] ?? 0.08),
                (float) ($watermark['font_size_pt'] ?? 60),
                (string) ($watermark['color'] ?? '#000000'),
            ];
        }
        if ($extraText !== '') {
            $texts[] = [$extraText, 0.18, 54.0, '#b00020'];
        }
        foreach ($texts as $index => [$text, $opacity, $size, $color]) {
            $top = $height / 2 - 15 + ($index * 25);
            $html .= '<div class="cert-abs" style="' . $this->css([
                'left'        => '0',
                'top'         => $this->num($top) . 'mm',
                'width'       => $this->num($width) . 'mm',
                'text-align'  => 'center',
                'font-size'   => $this->num($size) . 'pt',
                'font-weight' => 'bold',
                'color'       => $color,
                'opacity'     => $this->num($opacity),
                'transform'   => 'rotate(-30deg)',
            ]) . '">' . $this->e($text) . '</div>';
        }

        return $html;
    }

    // ------------------------------------------------------------------
    // Elements
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $element
     */
    private function renderPositioned(array $element): string
    {
        $position = (array) $element['position'];
        $css = [
            'left' => $this->num((float) $position['x_mm']) . 'mm',
            'top'  => $this->num((float) $position['y_mm']) . 'mm',
        ];
        if (isset($position['width_mm'])) {
            $css['width'] = $this->num((float) $position['width_mm']) . 'mm';
        }

        return '<div class="cert-abs" style="' . $this->css($css) . '">'
            . $this->renderElement($element, (float) ($position['width_mm'] ?? 100)) . '</div>';
    }

    /**
     * @param array<string,mixed> $element
     */
    private function renderElement(array $element, float $availableWidthMm): string
    {
        $style = (array) ($element['style'] ?? []);

        switch ($element['type'] ?? '') {
            case 'text':
                return '<div style="' . $this->styleCss($style) . '">' . $this->renderText((string) ($element['content'] ?? '')) . '</div>';

            case 'image':
                $key = ($element['source'] ?? '') === 'asset' ? 'asset:' . (int) ($element['asset_id'] ?? 0) : (string) ($element['source'] ?? '');
                $src = $this->context['images'][$key] ?? null;
                $size = 'width:' . $this->num((float) ($element['width_mm'] ?? 20)) . 'mm;'
                    . (isset($element['height_mm']) ? 'height:' . $this->num((float) $element['height_mm']) . 'mm;' : '');
                $image = $src === null
                    ? '<div style="display:inline-block;' . $size . (isset($element['height_mm']) ? '' : 'height:' . $this->num((float) ($element['width_mm'] ?? 20)) . 'mm;') . '"></div>'
                    : '<img src="' . $this->e($src) . '" style="' . $size . '">';

                return '<div style="' . $this->styleCss($style + ['align' => $style['align'] ?? 'center']) . '">' . $image . '</div>';

            case 'qr_code':
                $src = $this->context['qr_data_uri'] ?? null;
                $sizeMm = $this->num((float) ($element['size_mm'] ?? 25));
                $qr = $src === null
                    ? '<div style="display:inline-block;width:' . $sizeMm . 'mm;height:' . $sizeMm . 'mm;border:1px dashed #999999;font-size:7pt;color:#777777;text-align:center;">QR</div>'
                    : '<img src="' . $this->e($src) . '" style="width:' . $sizeMm . 'mm;height:' . $sizeMm . 'mm;">';
                $caption = isset($element['caption']) && $element['caption'] !== ''
                    ? '<div style="font-size:7pt;line-height:1.2;">' . $this->renderText((string) $element['caption']) . '</div>'
                    : '';

                return '<div style="' . $this->styleCss($style + ['align' => $style['align'] ?? 'right']) . '">' . $qr . $caption . '</div>';

            case 'spacer':
                return '<div style="height:' . $this->num((float) ($element['height_mm'] ?? 5)) . 'mm;"></div>';

            case 'divider':
                $widthPct = $this->num((float) ($element['width_pct'] ?? 100));

                return '<div style="' . $this->styleCss($style) . '"><div style="margin:0 auto;width:' . $widthPct . '%;border-top:'
                    . $this->num((float) ($element['thickness_px'] ?? 1)) . 'px ' . $this->e((string) ($element['line_style'] ?? 'solid')) . ' '
                    . $this->e((string) ($element['color'] ?? '#000000')) . ';"></div></div>';

            case 'table':
                return $this->renderTable($element, $style);

            case 'columns':
                $cells = '';
                foreach ((array) ($element['columns'] ?? []) as $column) {
                    $inner = '';
                    $columnWidth = $availableWidthMm * (float) ($column['width_pct'] ?? 50) / 100;
                    foreach ((array) ($column['elements'] ?? []) as $child) {
                        $inner .= $this->renderElement($child, $columnWidth);
                    }
                    $cells .= '<td style="width:' . $this->num((float) ($column['width_pct'] ?? 50)) . '%;">' . $inner . '</td>';
                }

                return '<div style="' . $this->styleCss($style) . '"><table class="cert-cols"><tr>' . $cells . '</tr></table></div>';

            case 'signature':
                return $this->renderSignature($element, $style);
        }

        return '';
    }

    /**
     * @param array<string,mixed> $element
     * @param array<string,mixed> $style
     */
    private function renderTable(array $element, array $style): string
    {
        $bordered = ($element['border'] ?? true) === true;
        $padding = $this->num((float) ($element['cell_padding_mm'] ?? 1.5));
        $borderColor = (string) ($style['border']['color'] ?? '#000000');
        $cellBorder = $bordered ? 'border:1px solid ' . $this->e($borderColor) . ';' : '';
        $numbered = ($element['numbered'] ?? false) === true;
        $columns = (array) ($element['columns'] ?? []);

        $html = '<div style="' . $this->styleCss(array_diff_key($style, ['border' => true])) . '"><table class="cert-table">';
        if (($element['show_header'] ?? false) === true) {
            $html .= '<tr>' . ($numbered ? '<th style="' . $cellBorder . 'padding:' . $padding . 'mm;width:8%;">#</th>' : '');
            foreach ($columns as $column) {
                $html .= '<th style="' . $cellBorder . 'padding:' . $padding . 'mm;' . $this->columnCss($column) . '">' . $this->renderText((string) ($column['label'] ?? '')) . '</th>';
            }
            $html .= '</tr>';
        }
        foreach ((array) ($element['rows'] ?? []) as $rowIndex => $row) {
            $html .= '<tr>' . ($numbered ? '<td style="' . $cellBorder . 'padding:' . $padding . 'mm;width:8%;vertical-align:top;">' . ($rowIndex + 1) . '.</td>' : '');
            foreach (array_values((array) $row) as $cellIndex => $cell) {
                $html .= '<td style="' . $cellBorder . 'padding:' . $padding . 'mm;vertical-align:top;' . $this->columnCss($columns[$cellIndex] ?? []) . '">' . $this->renderText((string) $cell) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</table></div>';
    }

    /**
     * @param array<string,mixed> $column
     */
    private function columnCss(array $column): string
    {
        $css = '';
        if (isset($column['width_pct'])) {
            $css .= 'width:' . $this->num((float) $column['width_pct']) . '%;';
        }
        if (isset($column['align'])) {
            $css .= 'text-align:' . $this->e((string) $column['align']) . ';';
        }
        if (!empty($column['bold'])) {
            $css .= 'font-weight:bold;';
        }

        return $css;
    }

    /**
     * @param array<string,mixed> $element
     * @param array<string,mixed> $style
     */
    private function renderSignature(array $element, array $style): string
    {
        $width = $this->num((float) ($element['width_mm'] ?? 50));
        $inner = '';
        if (!empty($element['asset_id'])) {
            $src = $this->context['images']['asset:' . (int) $element['asset_id']] ?? null;
            $inner .= $src === null
                ? '<div style="height:12mm;"></div>'
                : '<img src="' . $this->e($src) . '" style="max-width:' . $width . 'mm;height:12mm;">';
        } else {
            $inner .= '<div style="height:12mm;"></div>';
        }
        if (($element['show_line'] ?? true) === true) {
            $inner .= '<div style="border-top:1px solid #000000;width:' . $width . 'mm;margin:0 auto;"></div>';
        }
        if (!empty($element['name'])) {
            $inner .= '<div style="font-weight:bold;">' . $this->renderText((string) $element['name']) . '</div>';
        }
        $inner .= '<div>' . $this->renderText((string) ($element['label'] ?? '')) . '</div>';

        $align = (string) ($style['align'] ?? 'center');
        $margin = $align === 'left' ? '0' : ($align === 'right' ? '0 0 0 auto' : '0 auto');

        return '<div style="' . $this->styleCss($style) . '"><div style="width:' . $width . 'mm;margin:' . $margin . ';text-align:center;">' . $inner . '</div></div>';
    }

    // ------------------------------------------------------------------
    // Text + placeholders
    // ------------------------------------------------------------------

    /**
     * Template text -> safe HTML. Placeholders are swapped for sentinels,
     * the template text is escaped and its inline markup converted, then the
     * (escaped) values are put back - values never pass through the markup step.
     */
    public function renderText(string $text): string
    {
        $values = [];
        $withSentinels = preg_replace_callback(CertificateTemplateValidator::PLACEHOLDER_PATTERN, function (array $match) use (&$values): string {
            $key = $match[1] . '.' . $match[2];
            $raw = $this->data[$match[1]][$match[2]] ?? null;
            $values[] = $this->formatter->format($raw, $this->placeholderTypes[$key] ?? 'text', trim($match[3]));

            return "\x01" . (count($values) - 1) . "\x02";
        }, $text);

        $html = $this->e((string) $withSentinels);
        $html = (string) preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
        $html = (string) preg_replace('/__(.+?)__/s', '<u>$1</u>', $html);
        $html = nl2br($html, false);

        return (string) preg_replace_callback('/\x01(\d+)\x02/', fn (array $match): string => $this->e($values[(int) $match[1]] ?? ''), $html);
    }

    /**
     * @param array<string,mixed> $style
     */
    private function styleCss(array $style): string
    {
        $css = [];
        if (isset($style['font_family'])) {
            $css['font-family'] = $this->fontStack((string) $style['font_family']);
        }
        if (isset($style['font_size_pt'])) {
            $css['font-size'] = $this->num((float) $style['font_size_pt']) . 'pt';
        }
        if (!empty($style['bold'])) {
            $css['font-weight'] = 'bold';
        }
        if (!empty($style['italic'])) {
            $css['font-style'] = 'italic';
        }
        if (!empty($style['underline'])) {
            $css['text-decoration'] = 'underline';
        }
        if (!empty($style['uppercase'])) {
            $css['text-transform'] = 'uppercase';
        }
        if (isset($style['align'])) {
            $css['text-align'] = (string) $style['align'];
        }
        if (isset($style['color'])) {
            $css['color'] = (string) $style['color'];
        }
        if (isset($style['background_color'])) {
            $css['background-color'] = (string) $style['background_color'];
        }
        if (isset($style['line_height'])) {
            $css['line-height'] = $this->num((float) $style['line_height']);
        }
        if (isset($style['letter_spacing_pt'])) {
            $css['letter-spacing'] = $this->num((float) $style['letter_spacing_pt']) . 'pt';
        }
        if (isset($style['margin_top_mm'])) {
            $css['margin-top'] = $this->num((float) $style['margin_top_mm']) . 'mm';
        }
        if (isset($style['margin_bottom_mm'])) {
            $css['margin-bottom'] = $this->num((float) $style['margin_bottom_mm']) . 'mm';
        }
        if (isset($style['padding_mm'])) {
            $css['padding'] = $this->num((float) $style['padding_mm']) . 'mm';
        }
        if (isset($style['border']) && is_array($style['border'])) {
            $css['border'] = $this->num((float) ($style['border']['width_px'] ?? 1)) . 'px ' . ($style['border']['style'] ?? 'solid') . ' ' . ($style['border']['color'] ?? '#000000');
        }

        return $this->css($css);
    }

    private function fontStack(string $font): string
    {
        return in_array($font, CertificateTemplateValidator::FONTS, true) ? "'" . $font . "'" : "'DejaVu Serif'";
    }

    /**
     * @param array<string,string> $properties values are already validated (enums, numbers, hex colours)
     */
    private function css(array $properties): string
    {
        $out = '';
        foreach ($properties as $property => $value) {
            $out .= $property . ':' . str_replace(['"', '<', '>', ';', '{', '}'], '', (string) $value) . ';';
        }

        return $this->e($out);
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
