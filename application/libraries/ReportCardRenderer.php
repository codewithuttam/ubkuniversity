<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Renders a resolved template (temp_json) plus normalized report data into
 * an HTML string for Generate_pdf_helper (Dompdf) - no templating engine
 * is introduced, matching the codebase's existing convention of building
 * HTML via plain PHP string concatenation (see main_helper.php::send_invoice()).
 *
 * temp_json positions every element in pixels at a fixed DPI (2480x3508px
 * @300dpi = A4 in the real template) - these are converted to millimetres
 * for absolute CSS positioning, which Dompdf handles more reliably than
 * raw high-DPI pixel values.
 *
 * tableConfigs[element.tableConfigKey] is authoritative for a dynamicTable
 * element's groups/subjects - the element's own columns[]/rows[]/
 * headerGroups[] are static designer-preview placeholders (confirmed:
 * every subject's "full" value is an identical literal in the real
 * template) and are never read here. The column LIST rendered for a
 * dynamicTable, though, comes from reportData['tables'][key]['columns']
 * rather than tableConfig directly: ReportCardDataService already
 * filtered the template's columns down to the exam's exam_type group
 * (plus group-agnostic ones) before calculating anything, and this
 * renders exactly that filtered set - one master template JSON serves
 * periodic_test/half_yearly/annual, and only the current exam's group
 * ever reaches the PDF.
 *
 * A dynamicTable element with no tableConfigKey at all is a different
 * case, not the placeholder-preview one above: it has no real/mark data
 * behind it by design (e.g. a grading-scale legend), so its own inline
 * columns[]/rows[] ARE read verbatim, unfiltered and uncalculated - see
 * renderStaticTable(). A "marks"-type tableConfigs column may also set
 * "hidden": true to feed a computed_* column (e.g. an overall grade)
 * without being printed itself - see the visibleColumns filter in
 * renderDataDrivenTable().
 */
class ReportCardRenderer
{
    private const MM_PER_INCH = 25.4;
    private const PT_PER_INCH = 72.0;

    public function renderHtml(array $template, array $reportData): string
    {
        $tempJson = (array) ($template['temp_json'] ?? []);
        $page = (array) ($tempJson['page'] ?? []);
        $theme = (array) ($tempJson['theme'] ?? []);
        $dpi = (float) ($page['dpi'] ?? 300);
        $widthMm = $this->pxToMm((float) ($page['width'] ?? 2480), $dpi);
        $heightMm = $this->pxToMm((float) ($page['height'] ?? 3508), $dpi);

        $elementsHtml = '';
        foreach ((array) ($tempJson['elements'] ?? []) as $element) {
            if (($element['visible'] ?? true) === false) {
                continue;
            }

            $elementsHtml .= $this->renderElement((array) $element, $tempJson, $reportData, $dpi);
        }

        $borderColor = $this->cssColor($theme['borderColor'] ?? '#444444');
        $headerBg = $this->cssColor($theme['primaryColor'] ?? '#f0f0f0');
        $headerFg = $this->cssColor($theme['accentColor'] ?? $theme['textColor'] ?? '#000000');
        $fontFamily = (string) ($theme['fontFamily'] ?? 'DejaVu Sans') . ', Arial, sans-serif';

        return '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<style>@page { size: ' . $widthMm . 'mm ' . $heightMm . 'mm; margin: 0; }'
            . ' * { box-sizing: border-box; font-family: ' . $fontFamily . '; }'
            . ' body { margin: 0; padding: 0; }'
            . ' .rc-page { position: relative; width: ' . $widthMm . 'mm; height: ' . $heightMm . 'mm; }'
            . ' .rc-el { position: absolute; overflow: hidden; }'
            . ' table.rc-table { border-collapse: collapse; width: 100%; height: 100%; table-layout: fixed; }'
            . ' table.rc-table th, table.rc-table td { border: 0.3mm solid ' . $borderColor . '; padding: 1mm; text-align: center;'
            . ' font-size: 7pt; word-wrap: break-word; overflow-wrap: break-word; }'
            . ' table.rc-table thead th { background: ' . $headerBg . '; color: ' . $headerFg . '; }'
            . '</style></head><body>'
            . '<div class="rc-page">' . $elementsHtml . '</div>'
            . '</body></html>';
    }

    /**
     * @param array<string,mixed> $element
     * @param array<string,mixed> $tempJson
     * @param array<string,mixed> $reportData
     */
    private function renderElement(array $element, array $tempJson, array $reportData, float $dpi): string
    {
        return match ((string) ($element['type'] ?? '')) {
            'rectangle' => $this->renderRectangle($element, $dpi),
            'line' => $this->renderLine($element, $dpi),
            'text' => $this->renderStaticText($element, $reportData, $dpi),
            'dynamicField' => $this->renderDynamicField($element, $reportData, $dpi),
            'schoolLogo' => $this->renderSchoolLogo($element, $reportData, $dpi),
            'dynamicTable' => $this->renderDynamicTable($element, $tempJson, $reportData, $dpi),
            default => ''
        };
    }

    private function renderRectangle(array $element, float $dpi): string
    {
        $style = (array) ($element['style'] ?? []);
        $position = $this->positionStyle($element, $dpi);
        $border = $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi);

        return '<div class="rc-el" style="' . $position
            . 'border:' . $border . 'mm solid ' . $this->cssColor($style['stroke'] ?? '#000000') . ';'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';'
            . 'border-radius:' . (float) ($style['radius'] ?? 0) . 'px;"></div>';
    }

    private function renderLine(array $element, float $dpi): string
    {
        $style = (array) ($element['style'] ?? []);
        $x = (float) ($element['x'] ?? 0);
        $y = (float) ($element['y'] ?? 0);
        $x2 = (float) ($element['x2'] ?? $x);
        $y2 = (float) ($element['y2'] ?? $y);
        $borderWidth = max($this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi), 0.1);
        $color = $this->cssColor($style['stroke'] ?? '#000000');

        $left = $this->pxToMm(min($x, $x2), $dpi);
        $top = $this->pxToMm(min($y, $y2), $dpi);

        if (abs($y2 - $y) < 0.001) {
            $width = $this->pxToMm(abs($x2 - $x), $dpi);

            return '<div class="rc-el" style="left:' . $left . 'mm;top:' . $top . 'mm;width:' . $width . 'mm;'
                . 'border-top:' . $borderWidth . 'mm solid ' . $color . ';"></div>';
        }

        $height = $this->pxToMm(abs($y2 - $y), $dpi);

        return '<div class="rc-el" style="left:' . $left . 'mm;top:' . $top . 'mm;height:' . $height . 'mm;'
            . 'border-left:' . $borderWidth . 'mm solid ' . $color . ';"></div>';
    }

    private function renderStaticText(array $element, array $reportData, float $dpi): string
    {
        // Some "text" elements mix literal copy with {{tokens}} (e.g.
        // "PERFORMANCE APPRAISAL {{school.academicYear}}") rather than
        // being purely static or purely a dynamicField - substitution is
        // applied here too, not just for dynamicField elements.
        $resolved = $this->substituteTokens((string) ($element['text'] ?? ''), $reportData);

        return $this->renderTextBox($element, $resolved, $dpi);
    }

    private function renderDynamicField(array $element, array $reportData, float $dpi): string
    {
        $raw = (string) ($element['value'] ?? $element['text'] ?? '');
        $resolved = $this->substituteTokens($raw, $reportData);

        return $this->renderTextBox($element, $resolved, $dpi);
    }

    private function renderTextBox(array $element, string $text, float $dpi): string
    {
        $style = (array) ($element['style'] ?? []);
        $position = $this->positionStyle($element, $dpi);
        $fontSize = $this->pxToPt((float) ($style['fontSize'] ?? 16), $dpi);

        return '<div class="rc-el" style="' . $position
            . 'font-size:' . $fontSize . 'pt;'
            . 'font-weight:' . (string) ($style['fontWeight'] ?? '400') . ';'
            . 'color:' . $this->cssColor($style['color'] ?? '#000000') . ';'
            . 'text-align:' . (string) ($style['align'] ?? 'left') . ';'
            . 'line-height:' . (float) ($style['lineHeight'] ?? 1.2) . ';">'
            . htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
            . '</div>';
    }

    private function renderSchoolLogo(array $element, array $reportData, float $dpi): string
    {
        $position = $this->positionStyle($element, $dpi);
        $relativePath = (string) ($reportData['school']['logo'] ?? '');
        $dataUri = $this->imageToDataUri($relativePath);

        if ($dataUri === null) {
            return '<div class="rc-el" style="' . $position . '"></div>';
        }

        return '<div class="rc-el" style="' . $position . '">'
            . '<img src="' . $dataUri . '" style="width:100%;height:100%;object-fit:contain;">'
            . '</div>';
    }

    /**
     * @param array<string,mixed> $tempJson
     * @param array<string,mixed> $reportData
     */
    private function renderDynamicTable(array $element, array $tempJson, array $reportData, float $dpi): string
    {
        $tableConfigKey = (string) ($element['tableConfigKey'] ?? '');

        if ($tableConfigKey !== '') {
            return $this->renderDataDrivenTable($element, $tempJson, $reportData, $dpi, $tableConfigKey);
        }

        // No tableConfigKey means this element isn't backed by real
        // per-subject/marks data at all - a fixed-content reference table
        // (e.g. a grading-scale legend) authored directly on the canvas.
        // Only trigger this for an element that actually carries its own
        // rows: every existing, working template always sets
        // tableConfigKey on a real marks table, so this can never divert
        // one of those (which would otherwise still correctly render '').
        if (isset($element['rows']) && is_array($element['rows'])) {
            return $this->renderStaticTable($element, $dpi);
        }

        return '';
    }

    /**
     * @param array<string,mixed> $tempJson
     * @param array<string,mixed> $reportData
     */
    private function renderDataDrivenTable(array $element, array $tempJson, array $reportData, float $dpi, string $tableConfigKey): string
    {
        $tableConfig = (array) ($tempJson['tableConfigs'][$tableConfigKey] ?? []);
        $tableData = (array) ($reportData['tables'][$tableConfigKey] ?? ['rows' => []]);

        if ($tableConfig === []) {
            return '';
        }

        // reportData['tables'][key]['columns'] is the exam_type-filtered
        // column list ReportCardDataService already computed (one master
        // template covers periodic_test/half_yearly/annual; only the
        // current exam's group + group-agnostic columns survive) - falls
        // back to the template's full column list only if reportData
        // wasn't built through that filtering path.
        $columns = (array) ($tableData['columns'] ?? $tableConfig['columns'] ?? []);
        // A column can carry fullMarks/weightage purely to feed a
        // computed_* column (e.g. an overall grade) without being printed
        // itself - "hidden" filters it out of the printed table only,
        // calculation already ran on the unfiltered list upstream.
        $visibleColumns = array_values(array_filter(
            $columns,
            static fn (array $column): bool => ($column['hidden'] ?? false) !== true
        ));
        $groups = (array) ($tableConfig['groups'] ?? []);
        $groupTitleById = [];
        foreach ($groups as $group) {
            $groupTitleById[(string) ($group['id'] ?? '')] = (string) ($group['title'] ?? '');
        }

        $style = (array) ($element['style'] ?? []);
        $position = $this->positionStyle($element, $dpi);
        $border = $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi);

        $containerStyle = $position
            . 'border:' . $border . 'mm solid ' . $this->cssColor($style['stroke'] ?? '#000000') . ';'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';'
            . 'border-radius:' . (float) ($style['radius'] ?? 0) . 'px;';

        return '<div class="rc-el" style="' . $containerStyle . '">'
            . '<table class="rc-table">'
            . $this->renderTableHeader($visibleColumns, $groupTitleById)
            . $this->renderTableBody($visibleColumns, (array) ($tableData['rows'] ?? []))
            . '</table></div>';
    }

    /**
     * Renders an element's own inline columns[]/rows[] verbatim - no
     * real-subject enumeration, no marks lookup, no calculation. For a
     * fixed reference table (grading-scale legend, attendance-summary
     * labels) whose content never varies per student. Accepts either
     * "id" or "key" as the column identifier so an existing
     * designer-authored element (which uses "key") needs no edits.
     *
     * @param array<string,mixed> $element
     */
    private function renderStaticTable(array $element, float $dpi): string
    {
        $columns = (array) ($element['columns'] ?? []);
        $rows = (array) ($element['rows'] ?? []);

        $style = (array) ($element['style'] ?? []);
        $position = $this->positionStyle($element, $dpi);
        $border = $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi);

        $containerStyle = $position
            . 'border:' . $border . 'mm solid ' . $this->cssColor($style['stroke'] ?? '#000000') . ';'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';'
            . 'border-radius:' . (float) ($style['radius'] ?? 0) . 'px;';

        return '<div class="rc-el" style="' . $containerStyle . '">'
            . '<table class="rc-table">'
            . $this->renderTableHeader($columns, [])
            . $this->renderStaticTableBody($columns, $rows)
            . '</table></div>';
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<int,array<string,mixed>> $rows
     */
    private function renderStaticTableBody(array $columns, array $rows): string
    {
        $body = '';

        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($columns as $column) {
                $columnId = (string) ($column['id'] ?? $column['key'] ?? '');
                $value = (string) ($row[$columnId] ?? '');
                $body .= '<td>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>';
            }
            $body .= '</tr>';
        }

        return '<tbody>' . $body . '</tbody>';
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<string,string> $groupTitleById
     */
    private function renderTableHeader(array $columns, array $groupTitleById): string
    {
        $row1 = '';
        $row2 = '';
        $i = 0;
        $count = count($columns);

        while ($i < $count) {
            $column = $columns[$i];
            $groupId = (string) ($column['groupId'] ?? '');

            if ($groupId === '') {
                $row1 .= '<th rowspan="2">' . htmlspecialchars((string) ($column['title'] ?? ''), ENT_QUOTES, 'UTF-8') . '</th>';
                $i++;
                continue;
            }

            $span = 0;
            while ($i + $span < $count && (string) ($columns[$i + $span]['groupId'] ?? '') === $groupId) {
                $span++;
            }

            $row1 .= '<th colspan="' . $span . '">' . htmlspecialchars($groupTitleById[$groupId] ?? '', ENT_QUOTES, 'UTF-8') . '</th>';

            for ($j = 0; $j < $span; $j++) {
                $row2 .= '<th>' . htmlspecialchars((string) ($columns[$i + $j]['title'] ?? ''), ENT_QUOTES, 'UTF-8') . '</th>';
            }

            $i += $span;
        }

        return '<thead><tr>' . $row1 . '</tr>' . ($row2 !== '' ? '<tr>' . $row2 . '</tr>' : '') . '</thead>';
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<int,array{subject:string,columns:array<string,mixed>}> $rows
     */
    private function renderTableBody(array $columns, array $rows): string
    {
        $body = '';

        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($columns as $column) {
                $columnId = (string) ($column['id'] ?? '');
                $value = ((string) ($column['type'] ?? '')) === 'subject'
                    ? (string) ($row['subject'] ?? '')
                    : (string) ($row['columns'][$columnId] ?? '');

                $body .= '<td>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>';
            }
            $body .= '</tr>';
        }

        return '<tbody>' . $body . '</tbody>';
    }

    /**
     * Generic dotted-path token substitution: every {{a.b.c}} occurrence in
     * $raw is replaced by walking $data['a']['b']['c']. Templates mix pure
     * tokens (dynamicField's value, e.g. "{{student.name}}") with tokens
     * embedded in otherwise-literal "text" elements (e.g. "PERFORMANCE
     * APPRAISAL {{school.academicYear}}"), so this replaces every match
     * anywhere in the string rather than requiring a full-string match.
     * The token vocabulary is open-ended per template, so this is
     * deliberately not a hardcoded switch over known tokens.
     */
    private function substituteTokens(string $raw, array $data): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/',
            function (array $matches) use ($data): string {
                $value = $data;
                foreach (explode('.', $matches[1]) as $segment) {
                    if (!is_array($value) || !array_key_exists($segment, $value)) {
                        return '';
                    }
                    $value = $value[$segment];
                }

                return is_scalar($value) ? (string) $value : '';
            },
            $raw
        );
    }

    /**
     * @param array<string,mixed> $element
     */
    private function positionStyle(array $element, float $dpi): string
    {
        $left = $this->pxToMm((float) ($element['x'] ?? 0), $dpi);
        $top = $this->pxToMm((float) ($element['y'] ?? 0), $dpi);
        $width = $this->pxToMm((float) ($element['width'] ?? 0), $dpi);
        $height = $this->pxToMm((float) ($element['height'] ?? 0), $dpi);

        return "left:{$left}mm;top:{$top}mm;width:{$width}mm;height:{$height}mm;";
    }

    private function pxToMm(float $px, float $dpi): float
    {
        return round($px * self::MM_PER_INCH / $dpi, 3);
    }

    private function pxToPt(float $px, float $dpi): float
    {
        return round($px * self::PT_PER_INCH / $dpi, 2);
    }

    private function cssColor(mixed $color): string
    {
        $color = (string) $color;

        return $color === '' ? 'transparent' : $color;
    }

    private function imageToDataUri(string $relativePath): ?string
    {
        if ($relativePath === '') {
            return null;
        }

        $fullPath = FCPATH . ltrim($relativePath, '/');

        if (!is_file($fullPath)) {
            return null;
        }

        $mimeType = (string) (mime_content_type($fullPath) ?: 'image/png');
        $contents = file_get_contents($fullPath);

        if ($contents === false) {
            return null;
        }

        return 'data:' . $mimeType . ';base64,' . base64_encode($contents);
    }
}
