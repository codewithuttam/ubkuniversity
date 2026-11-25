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

    /** @var array<string,string> per-table cell border rules, class => color */
    private array $gridRules = [];

    public function renderHtml(array $template, array $reportData): string
    {
        $tempJson = (array) ($template['temp_json'] ?? []);
        $page = (array) ($tempJson['page'] ?? []);
        $theme = (array) ($tempJson['theme'] ?? []);
        $dpi = (float) ($page['dpi'] ?? 300);
        $this->gridRules = [];
        $widthMm = $this->pxToMm((float) ($page['width'] ?? 2480), $dpi);
        $heightMm = $this->pxToMm((float) ($page['height'] ?? 3508), $dpi);

        $pagesHtml = '';
        foreach ($this->pageElements($tempJson) as $index => $elements) {
            $elementsHtml = '';
            foreach ($elements as $element) {
                if (($element['visible'] ?? true) === false) {
                    continue;
                }

                $elementsHtml .= $this->renderElement((array) $element, $tempJson, $reportData, $dpi);
            }

            // Page 1 keeps the exact markup single-page templates always had.
            $pagesHtml .= $index === 0
                ? '<div class="rc-page">' . $elementsHtml . '</div>'
                : '<div class="rc-page" style="page-break-before:always;">' . $elementsHtml . '</div>';
        }

        $borderColor = $this->cssColor($theme['borderColor'] ?? '#444444');
        // Table headers get no color of their own: theme.primaryColor /
        // accentColor are the designer's UI theme, not header colors. A
        // header is colored only when the template says so explicitly
        // (tableSchemas headerFill / headerTextColor, or the same keys in
        // an inline-styled table's element.style).
        $fontFamily = (string) ($theme['fontFamily'] ?? 'DejaVu Sans') . ', Arial, Helvetica, sans-serif';

        return '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<style>@page { size: ' . $widthMm . 'mm ' . $heightMm . 'mm; margin: 0; }'
            . ' * { box-sizing: border-box; font-family: ' . $fontFamily . '; }'
            . ' body { margin: 0; padding: 0; }'
            . ' .rc-page { position: relative; width: ' . $widthMm . 'mm; height: ' . $heightMm . 'mm; overflow: hidden; }'
            . ' .rc-el { position: absolute; overflow: hidden; }'
            . ' table.rc-table { border-collapse: collapse; width: 100%; height: 100%; table-layout: fixed; }'
            . ' table.rc-table th, table.rc-table td { border: 0.3mm solid ' . $borderColor . '; padding: 1mm; text-align: center;'
            . ' font-size: 7pt; word-wrap: break-word; overflow-wrap: break-word; }'
            . $this->gridCss()
            . '</style></head><body>'
            . $pagesHtml
            . '</body></html>';
    }

    /**
     * tableConfigs keyed by the key a dynamicTable element's tableConfigKey
     * names. The designer saves its marks tables as a list -
     * tableConfigs.subjectMarksTables = [{id: "marks-table-...", ...}] -
     * and an element points at one entry's id, so each list entry is also
     * reachable under its own id. Keyed entries are returned unchanged.
     *
     * @param array<string,mixed> $tempJson
     * @return array<string,array<string,mixed>>
     */
    public static function tableConfigs(array $tempJson): array
    {
        $configs = [];

        foreach ((array) ($tempJson['tableConfigs'] ?? []) as $key => $config) {
            $config = (array) $config;

            if ($config !== [] && array_is_list($config)) {
                foreach ($config as $entry) {
                    if (is_array($entry) && (string) ($entry['id'] ?? '') !== '') {
                        $configs[(string) $entry['id']] = $entry;
                    }
                }
                continue;
            }

            $configs[(string) $key] = $config;
        }

        return $configs;
    }

    /**
     * Splits a template into pages. Two authoring shapes, combinable:
     *
     *  - tempJson.pages = [{elements: [...]}, ...]  one entry per page
     *  - an element's own "page": 2 (1-based) on the top-level elements
     *    list, or "page": "all" to repeat it on every page (border,
     *    watermark, header strip)
     *  - the designer's own "pageIndex": 1 (0-based), used when "page"
     *    is not set
     *
     * A top-level element with neither is on page 1, so every existing
     * single-page template renders exactly as before.
     *
     * @param array<string,mixed> $tempJson
     * @return array<int,array<int,array<string,mixed>>> zero-based page => elements
     */
    private function pageElements(array $tempJson): array
    {
        $pages = [];
        foreach (array_values((array) ($tempJson['pages'] ?? [])) as $index => $page) {
            $pages[$index] = array_values((array) (((array) $page)['elements'] ?? []));
        }

        $repeated = [];
        foreach ((array) ($tempJson['elements'] ?? []) as $element) {
            $element = (array) $element;
            $page = $element['page'] ?? (isset($element['pageIndex']) ? (int) $element['pageIndex'] + 1 : 1);

            if ($page === 'all') {
                $repeated[] = $element;
                continue;
            }

            $pageIndex = max(1, (int) $page) - 1;
            $pages[$pageIndex][] = $element;
        }

        if ($pages === []) {
            $pages[0] = [];
        }

        $count = max(array_keys($pages)) + 1;
        $result = [];
        for ($i = 0; $i < $count; $i++) {
            $result[$i] = array_merge($repeated, $pages[$i] ?? []);
        }

        return $result;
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
            'studentPhoto' => $this->renderStudentPhoto($element, $reportData, $dpi),
            'signature' => $this->renderSignature($element, $reportData, $dpi),
            'subjectComponentsTable' => $this->renderSubjectComponentsTable($element, $tempJson, $reportData, $dpi),
            'subjectAssessmentTable' => $this->renderSubjectAssessmentTable($element, $tempJson, $reportData, $dpi),
            'dataListTable' => $this->renderDataListTable($element, $tempJson, $reportData, $dpi),
            'dynamicTable' => $this->renderDynamicTable($element, $tempJson, $reportData, $dpi),
            'gradeTable', 'gradingScaleTable', 'gradeSubjectTable' => $this->renderGradingTable($element, $tempJson, $reportData, $dpi),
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
        // A filled bar centred on the line's coordinate, the way the designer
        // canvas strokes it - not a CSS border, which browsers round down to
        // whole CSS pixels (a 6px rule at 300dpi printed as 3px).
        $lineWidthPx = max((float) ($style['lineWidth'] ?? 1), 1.2);
        $thickness = $this->pxToMm($lineWidthPx, $dpi);
        $color = $this->cssColor($style['stroke'] ?? '#000000');

        if (abs($y2 - $y) < 0.001) {
            $left = $this->pxToMm(min($x, $x2), $dpi);
            $top = $this->pxToMm($y - $lineWidthPx / 2, $dpi);
            $width = $this->pxToMm(abs($x2 - $x), $dpi);

            return '<div class="rc-el" style="left:' . $left . 'mm;top:' . $top . 'mm;width:' . $width . 'mm;'
                . 'height:' . $thickness . 'mm;background:' . $color . ';"></div>';
        }

        $left = $this->pxToMm($x - $lineWidthPx / 2, $dpi);
        $top = $this->pxToMm(min($y, $y2), $dpi);
        $height = $this->pxToMm(abs($y2 - $y), $dpi);

        return '<div class="rc-el" style="left:' . $left . 'mm;top:' . $top . 'mm;width:' . $thickness . 'mm;'
            . 'height:' . $height . 'mm;background:' . $color . ';"></div>';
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
        // .rc-el clips its overflow, so a box drawn shorter than one line of
        // its own text (e.g. height 20 for fontSize 40) would cut the text in
        // the browser and drop it entirely in Dompdf - never go below one line.
        $fontSizePx = (float) ($style['fontSize'] ?? 16);
        $lineHeightPx = $fontSizePx * (float) ($style['lineHeight'] ?? 1.2);
        $element['height'] = max((float) ($element['height'] ?? 0), $lineHeightPx);
        // The designer puts the first line's em box at the element's y; CSS
        // adds the line-height's half-leading above it, so lift the box by
        // that much or every label prints 7-15px low.
        $halfLeading = max(0.0, ($lineHeightPx - $fontSizePx) / 2);
        $element['y'] = (float) ($element['y'] ?? 0) - $halfLeading;
        $position = $this->positionStyle($element, $dpi);
        $fontSize = $this->pxToPt((float) ($style['fontSize'] ?? 16), $dpi);

        return '<div class="rc-el" style="' . $position
            . 'font-size:' . $fontSize . 'pt;'
            . 'font-weight:' . $this->cssFontWeight($style['fontWeight'] ?? '400') . ';'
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
     * The student's profile photo (reportData.student.photo, a full URL
     * or a path under FCPATH). Blank box when the student has none, so
     * the frame the designer drew around it still prints.
     */
    private function renderStudentPhoto(array $element, array $reportData, float $dpi): string
    {
        $position = $this->positionStyle($element, $dpi);
        $dataUri = $this->imageToDataUri((string) ($reportData['student']['photo'] ?? ''));
        $fit = in_array($element['fit'] ?? 'cover', ['cover', 'contain', 'fill'], true) ? (string) ($element['fit'] ?? 'cover') : 'cover';

        if ($dataUri === null) {
            return '<div class="rc-el" style="' . $position . '"></div>';
        }

        return '<div class="rc-el" style="' . $position . '">'
            . '<img src="' . $dataUri . '" style="width:100%;height:100%;object-fit:' . $fit . ';">'
            . '</div>';
    }

    /**
     * A signature slot: the image at "valuePath" (e.g. school.signaturePrincipal)
     * fitted into the box, over the signing line the designer draws 11px
     * under it. The designer's dashed "Signature" placeholder is canvas-only
     * and never printed; with no image only the line prints.
     */
    private function renderSignature(array $element, array $reportData, float $dpi): string
    {
        $value = $reportData;
        foreach (explode('.', (string) ($element['valuePath'] ?? '')) as $segment) {
            $value = is_array($value) && $segment !== '' && array_key_exists($segment, $value) ? $value[$segment] : '';
        }
        $dataUri = is_string($value) ? $this->imageToDataUri(trim($value)) : null;

        $boxWidth = (float) ($element['width'] ?? 0);
        $imageHeight = (float) ($element['height'] ?? 0);
        $element['height'] = $imageHeight + 13;
        $image = '';
        if ($dataUri !== null) {
            // Dompdf ignores object-fit, so the "contain" box is computed
            // here from the image's own size, bottom-centred on the line.
            [$fitWidth, $fitHeight] = $this->containSize($dataUri, $boxWidth, $imageHeight);
            $image = '<img src="' . $dataUri . '" style="display:block;'
                . 'width:' . $this->pxToMm($fitWidth, $dpi) . 'mm;height:' . $this->pxToMm($fitHeight, $dpi) . 'mm;'
                . 'margin:' . $this->pxToMm($imageHeight - $fitHeight, $dpi) . 'mm 0 0 ' . $this->pxToMm(($boxWidth - $fitWidth) / 2, $dpi) . 'mm;">';
        }

        return '<div class="rc-el" style="' . $this->positionStyle($element, $dpi)
            . 'border-bottom:' . $this->pxToMm(2, $dpi) . 'mm solid #334155;">' . $image . '</div>';
    }

    /**
     * The largest size an image keeps its aspect ratio at inside a box -
     * the whole box when the size cannot be read.
     *
     * @return array{0:float,1:float} width, height in px
     */
    private function containSize(string $dataUri, float $boxWidth, float $boxHeight): array
    {
        $comma = strpos($dataUri, ',');
        $size = $comma === false ? false : @getimagesizefromstring((string) base64_decode(substr($dataUri, $comma + 1)));
        if ($size === false || $size[0] <= 0 || $size[1] <= 0 || $boxWidth <= 0 || $boxHeight <= 0) {
            return [$boxWidth, $boxHeight];
        }

        $scale = min($boxWidth / $size[0], $boxHeight / $size[1]);

        return [$size[0] * $scale, $size[1] * $scale];
    }

    /**
     * One subject's component marks as a small vertical table - CBSE
     * "Details of Internal Assessment": the subject name as a caption, one
     * row per skill ("Listening Skill (5) | 5"), then "Total ( 30 ) | 29".
     * Data: reportData.componentTables[nodeCode] (ExamReportDataProvider).
     *
     * Element keys:
     *   nodeCode        entry exam code, e.g. "IA1"; when omitted, the first
     *                   entry exam that splits the named subject into more
     *                   than one component
     *   subjectIndex    0-based position among that exam's subjects, or
     *   subject         the subject's name (case-insensitive)
     *   subjectType     "Main" | "Additional" | "skill_based" | ...: count subjectIndex
     *                   within that type only (legacy "major"/"minor" accepted)
     *   title           caption; {{subject}} is the subject name (default "{{subject}}"),
     *                   "" hides the caption
     *   componentLabel / marksLabel   header titles
     *   showMax         append " (5)" to each skill name (default true)
     *   showTotal       print the total row (default true)
     *   componentWidth / marksWidth   relative column widths (default: equal)
     *   totalLabel      default "Total ( {{max}} )"; {{obtained}} also works
     */
    private function renderSubjectComponentsTable(array $element, array $tempJson, array $reportData, float $dpi): string
    {
        $nodeCode = (string) ($element['nodeCode'] ?? '');
        if ($nodeCode === '' && trim((string) ($element['subject'] ?? '')) !== '') {
            $nodeCode = $this->componentNodeFor(
                (string) $element['subject'],
                (array) ($reportData['componentTables'] ?? [])
            );
        }
        $subjects = array_values((array) ($reportData['componentTables'][$nodeCode] ?? []));

        $subjectType = (string) ($element['subjectType'] ?? '');
        if ($subjectType !== '') {
            require_once APPPATH . 'libraries/exammgmt/ExamSubjectType.php';
            $subjectType = ExamSubjectType::orDefault($subjectType);
            $subjects = array_values(array_filter(
                $subjects,
                static fn (array $s): bool => ExamSubjectType::orDefault($s['subjectType'] ?? null) === $subjectType
            ));
        }

        $subject = null;
        if (isset($element['subject']) && trim((string) $element['subject']) !== '') {
            $wanted = mb_strtolower(trim((string) $element['subject']));
            foreach ($subjects as $candidate) {
                if (mb_strtolower(trim((string) $candidate['subject'])) === $wanted) {
                    $subject = $candidate;
                    break;
                }
            }
        } else {
            $subject = $subjects[(int) ($element['subjectIndex'] ?? 0)] ?? null;
        }

        if ($subject === null) {
            return '<div class="rc-el" style="' . $this->positionStyle($element, $dpi) . '"></div>';
        }

        $vars = ['subject' => (string) $subject['subject'], 'max' => (string) $subject['max'], 'obtained' => (string) $subject['obtained']];
        $title = array_key_exists('title', $element) ? (string) $element['title'] : '{{subject}}';
        $title = trim($this->substituteTokens($title, $vars));
        $showMax = ($element['showMax'] ?? true) !== false;

        $columns = [
            [
                'id' => 'name',
                'title' => (string) ($element['componentLabel'] ?? 'SKILL/COMPETENCIES'),
                'widthWeight' => (float) ($element['componentWidth'] ?? 0)
            ],
            [
                'id' => 'marks',
                'title' => (string) ($element['marksLabel'] ?? 'MARKS'),
                'widthWeight' => (float) ($element['marksWidth'] ?? 0)
            ]
        ];
        $rows = array_map(static fn (array $row): array => [
            'name' => $row['name'] . ($showMax ? ' (' . $row['max'] . ')' : ''),
            'marks' => $row['obtained']
        ], (array) $subject['rows']);

        $footer = [];
        if (($element['showTotal'] ?? true) !== false) {
            $footer[] = [
                'name' => $this->substituteTokens((string) ($element['totalLabel'] ?? 'Total ( {{max}} )'), $vars),
                'marks' => (string) $subject['obtained']
            ];
        }

        return $this->renderListElement($element, $tempJson, $dpi, $columns, $rows, $title, $footer);
    }

    /**
     * The designer's "Subject Wise Assessment Table": one subject's skill
     * marks. Its rows[] are designer-preview placeholders and are never
     * read; real rows come from reportData.componentTables exactly as for
     * subjectComponentsTable. The subject is "subject" or, failing that,
     * the element's "title" (e.g. "SCIENCE", matched case-insensitively),
     * and the title is printed as the caption as authored. columns[0] and
     * columns[1] give the two header titles; "totalLabel" may use
     * {{max}} / {{obtained}}. "nodeCode" is optional (see
     * renderSubjectComponentsTable()).
     */
    private function renderSubjectAssessmentTable(array $element, array $tempJson, array $reportData, float $dpi): string
    {
        $columns = array_values((array) ($element['columns'] ?? []));
        $title = (string) ($element['title'] ?? '');

        $element['subject'] = trim((string) ($element['subject'] ?? '')) !== '' ? $element['subject'] : $title;
        $element['componentLabel'] = (string) ($columns[0]['label'] ?? $columns[0]['title'] ?? 'SKILL/COMPETENCIES');
        $element['marksLabel'] = (string) ($columns[1]['label'] ?? $columns[1]['title'] ?? 'MARKS');
        $element['title'] = $title;
        // The skill names are long and the marks are one or two digits, so
        // the skill column gets two thirds unless the columns say otherwise.
        $element['componentWidth'] = (float) ($columns[0]['width'] ?? 2);
        $element['marksWidth'] = (float) ($columns[1]['width'] ?? 1);

        return $this->renderSubjectComponentsTable($element, $tempJson, $reportData, $dpi);
    }

    /**
     * @param array<string,mixed> $componentTables nodeCode => subjects
     */
    private function componentNodeFor(string $subject, array $componentTables): string
    {
        $wanted = mb_strtolower(trim($subject));

        foreach ($componentTables as $code => $subjects) {
            foreach ((array) $subjects as $candidate) {
                $name = mb_strtolower(trim((string) ($candidate['subject'] ?? '')));
                if ($name === $wanted && count((array) ($candidate['rows'] ?? [])) > 1) {
                    return (string) $code;
                }
            }
        }

        return '';
    }

    /**
     * A plain list table bound to any list in the report data - e.g. the
     * parent-teacher meeting record:
     *   {"type": "dataListTable", "dataKey": "ptm",
     *    "columns": [{"key": "date", "label": "DATE"}, {"key": "attended", "label": "Attended (YES/NO)"}]}
     * dataKey is a dotted path into reportData; each list item is an
     * object read by column key. "minRows" pads with blank rows so a
     * fixed-size box still prints its grid when there is less data.
     */
    private function renderDataListTable(array $element, array $tempJson, array $reportData, float $dpi): string
    {
        $items = $reportData;
        foreach (explode('.', (string) ($element['dataKey'] ?? '')) as $segment) {
            $items = is_array($items) && $segment !== '' && array_key_exists($segment, $items) ? $items[$segment] : [];
        }

        $columns = array_values(array_map(static fn (array $c): array => [
            'id' => (string) ($c['key'] ?? $c['id'] ?? ''),
            'title' => (string) ($c['label'] ?? $c['title'] ?? '')
        ], (array) ($element['columns'] ?? [])));

        $rows = [];
        foreach (is_array($items) ? array_values($items) : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $row = [];
            foreach ($columns as $column) {
                $value = $item[$column['id']] ?? '';
                $row[$column['id']] = is_scalar($value) ? (string) $value : '';
            }
            $rows[] = $row;
        }

        for ($i = count($rows); $i < (int) ($element['minRows'] ?? 0); $i++) {
            $rows[] = [];
        }

        return $this->renderListElement($element, $tempJson, $dpi, $columns, $rows, trim((string) ($element['title'] ?? '')));
    }

    /**
     * Shared box/caption/header/body/footer rendering for the inline-styled
     * list elements above, sized like gradeSubjectTable: grows to fit the
     * real rows, never shrinks below the box the designer drew.
     *
     * @param array<int,array{id:string,title:string}> $columns
     * @param array<int,array<string,string>> $rows
     * @param array<int,array<string,string>> $footer bold rows after the body
     */
    private function renderListElement(array $element, array $tempJson, float $dpi, array $columns, array $rows, string $title, array $footer = []): string
    {
        $schema = $this->resolveTableSchema($tempJson, $element);
        if ($schema === []) {
            $schema = $this->styleAsSchema((array) ($element['style'] ?? []));
        }

        $sizingSchema = $schema;
        $sizingSchema['headerHeight'] ??= isset($element['headerHeight']) ? (float) $element['headerHeight'] : $this->mmToPx(5.5, $dpi);
        $sizingSchema['rowHeight'] ??= isset($element['rowHeight']) ? (float) $element['rowHeight'] : $this->mmToPx(5.5, $dpi);

        $originalHeight = (float) ($element['height'] ?? 0);
        $element = $this->autoSizeHeight($element, $sizingSchema, count($rows) + count($footer), $columns, $title !== '' ? 1 : 0);
        $element['height'] = max($originalHeight, (float) $element['height']);

        $style = (array) ($element['style'] ?? []);
        $containerStyle = $this->positionStyle($element, $dpi)
            . 'border:' . $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi) . 'mm solid ' . $this->cssColor($style['gridColor'] ?? $style['stroke'] ?? '#000000') . ';'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';'
            . 'border-radius:' . (float) ($style['radius'] ?? 0) . 'px;';

        $captionRow = '';
        if ($title !== '') {
            $captionRow = '<tr><th colspan="' . max(count($columns), 1) . '"' . $this->headerCellStyleAttr($schema, $dpi) . '>'
                . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</th></tr>';
        }

        $body = $this->renderStaticTableBody($columns, $rows, $schema, $dpi);
        if ($footer !== []) {
            $footerHtml = '';
            foreach ($footer as $row) {
                $footerHtml .= '<tr>';
                foreach ($columns as $column) {
                    $footerHtml .= '<td' . $this->bodyCellStyleAttr($schema, $dpi, 0, true) . '>'
                        . htmlspecialchars((string) ($row[$column['id']] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $footerHtml .= '</tr>';
            }
            $body = substr($body, 0, -strlen('</tbody>')) . $footerHtml . '</tbody>';
        }

        return '<div class="rc-el" style="' . $containerStyle . '">'
            . '<table class="rc-table' . $this->gridClass($style) . '">'
            . $this->renderTableHeader($columns, [], $schema, $dpi, $captionRow)
            . $body
            . '</table></div>';
    }

    /**
     * @param array<string,mixed> $tempJson
     * @param array<string,mixed> $reportData
     */
    private function renderDynamicTable(array $element, array $tempJson, array $reportData, float $dpi): string
    {
        $tableConfigKey = (string) ($element['tableConfigKey'] ?? '');
        $schema = $this->resolveTableSchema($tempJson, $element);

        if ($tableConfigKey !== '') {
            return $this->renderDataDrivenTable($element, $tempJson, $reportData, $dpi, $tableConfigKey, $schema);
        }

        // No tableConfigKey means this element isn't backed by real
        // per-subject/marks data at all - a fixed-content reference table
        // (e.g. a grading-scale legend) authored directly on the canvas.
        // Only trigger this for an element that actually carries its own
        // rows: every existing, working template always sets
        // tableConfigKey on a real marks table, so this can never divert
        // one of those (which would otherwise still correctly render '').
        if (isset($element['rows']) && is_array($element['rows'])) {
            return $this->renderStaticTable($element, $dpi, $schema);
        }

        return '';
    }

    /**
     * A tableSchemas entry is a pure visual preset (header/row colors,
     * borders, font size, padding) keyed by name - independent of
     * tableConfigs, which describes a table's actual columns/groups/data.
     * An element can reference one by either "tableConfigKey" (the same
     * key its data comes from, e.g. "subjectMarksTable") or "tableKey" (a
     * designer-assigned name with no other meaning, e.g. "attendanceTable"
     * for a static table that has no tableConfigKey at all) - tried in
     * that order since tableConfigKey is the more reliable, backend-
     * meaningful key when both are present. No match (a template that
     * predates tableSchemas, or whose key doesn't line up with either
     * property) falls back to [] so the caller keeps today's global
     * plain header look - this is additive, not a breaking change.
     *
     * @param array<string,mixed> $tempJson
     * @param array<string,mixed> $element
     * @return array<string,mixed>
     */
    private function resolveTableSchema(array $tempJson, array $element): array
    {
        $schemas = (array) ($tempJson['tableSchemas'] ?? []);
        $tableConfigKey = (string) ($element['tableConfigKey'] ?? '');
        $tableKey = (string) ($element['tableKey'] ?? '');

        if ($tableConfigKey !== '' && isset($schemas[$tableConfigKey])) {
            return (array) $schemas[$tableConfigKey];
        }

        if ($tableKey !== '' && isset($schemas[$tableKey])) {
            return (array) $schemas[$tableKey];
        }

        return [];
    }

    /**
     * A static, designer-drawn element.height can never be correct for a
     * table whose row count depends on real data (how many Co-Scholastic
     * areas a class has, how many students, how many grade bands a scale
     * has, ...) - this recomputes the box's actual content height from
     * tableSchemas' headerHeight/rowHeight and the real row count, instead
     * of trusting the canvas number. Only overrides height when the
     * schema defines both dimensions - a table with no matching schema (or
     * from before this existed) keeps its own element.height untouched,
     * so this is additive, not a breaking change.
     *
     * A two-row grouped header (a dynamicTable whose columns carry a
     * groupId, e.g. subjectMarksTable's "Half-Yearly" column group) adds
     * the element's own groupHeaderHeight (falling back to headerHeight
     * when unset) on top of the base headerHeight - gradeTable and a
     * plain ungrouped dynamicTable never have a second header row.
     *
     * $extraHeaderRows generalizes that same idea for a grading table's
     * optional title caption row (e.g. gradingScaleTable's "title"),
     * which also consumes one headerHeight-tall row above the real
     * header but isn't a column grouping - keeping it a separate,
     * additive parameter (default 0) rather than folding it into
     * $hasGroupedHeader means no existing caller's math changes.
     *
     * @param array<string,mixed> $element
     * @param array<string,mixed> $schema
     * @param array<int,array<string,mixed>> $columns
     * @return array<string,mixed> $element with height replaced, or unchanged
     */
    private function autoSizeHeight(array $element, array $schema, int $rowCount, array $columns = [], int $extraHeaderRows = 0): array
    {
        if (!isset($schema['headerHeight'], $schema['rowHeight'])) {
            return $element;
        }

        $headerHeight = (float) $schema['headerHeight'];
        $hasGroupedHeader = false;
        foreach ($columns as $column) {
            if ((string) ($column['groupId'] ?? '') !== '') {
                $hasGroupedHeader = true;
                break;
            }
        }

        $headerRowsHeight = $hasGroupedHeader
            ? (float) ($element['groupHeaderHeight'] ?? $headerHeight) + $headerHeight
            : $headerHeight;
        $headerRowsHeight += $extraHeaderRows * $headerHeight;

        $element['height'] = $headerRowsHeight + $rowCount * (float) $schema['rowHeight'];

        return $element;
    }

    /**
     * @param array<string,mixed> $tempJson
     * @param array<string,mixed> $reportData
     * @param array<string,mixed> $schema
     */
    private function renderDataDrivenTable(array $element, array $tempJson, array $reportData, float $dpi, string $tableConfigKey, array $schema): string
    {
        $tableConfig = (array) (self::tableConfigs($tempJson)[$tableConfigKey] ?? []);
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
        // itself - tableConfigs marks that with "visible": false (never
        // "hidden" - every column in every template here sets "visible",
        // so defaulting true only covers a column that omits it entirely).
        // Calculation already ran on the unfiltered list upstream, so
        // this filter only affects what's printed, never what's computed.
        $visibleColumns = array_values(array_filter(
            $columns,
            static fn (array $column): bool => ($column['visible'] ?? true) !== false
        ));
        // A table whose columns are generated from live data (exam-tree
        // reports: a column per exam/component) can't know its group
        // headers when the template is authored, so reportData may carry
        // its own - otherwise the template's static groups apply as before.
        $groups = (array) ($tableData['groups'] ?? $tableConfig['groups'] ?? []);
        $groupTitleById = [];
        foreach ($groups as $group) {
            $groupTitleById[(string) ($group['id'] ?? '')] = (string) ($group['title'] ?? '');
        }

        $rows = (array) ($tableData['rows'] ?? []);
        $footerRows = array_values(array_filter((array) ($tableConfig['footerRows'] ?? []), 'is_array'));
        $style = (array) ($element['style'] ?? []);

        if ($schema === [] && isset($style['rowHeight'], $style['headerHeight'])) {
            return $this->renderDesignerMarksTable($element, $visibleColumns, $groupTitleById, $rows, $footerRows, $reportData, $dpi);
        }

        $element = $this->autoSizeHeight($element, $schema, count($rows) + count($footerRows), $visibleColumns);

        $position = $this->positionStyle($element, $dpi);
        $border = $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi);

        $containerStyle = $position
            . 'border:' . $border . 'mm solid ' . $this->cssColor($style['gridColor'] ?? $style['stroke'] ?? '#000000') . ';'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';'
            . 'border-radius:' . (float) ($style['radius'] ?? 0) . 'px;';

        return '<div class="rc-el" style="' . $containerStyle . '">'
            . '<table class="rc-table' . $this->gridClass($style) . '">'
            . $this->renderTableHeader($visibleColumns, $groupTitleById, $schema, $dpi)
            . $this->renderTableBody($visibleColumns, $rows, $schema, $dpi, $this->renderFooterRows($visibleColumns, $footerRows, $reportData, $schema, $dpi))
            . '</table></div>';
    }

    /**
     * A marks table styled the way the designer canvas draws it, for a
     * designer-native element (its look lives in element.style, there is
     * no tableSchemas entry):
     *
     *  - style.headerHeight is the WHOLE header; with a group row,
     *    groupHeaderHeight of it is the group row and the rest the column row
     *  - a column outside any group gets a blank group-row cell and its title
     *    in the column row (no rowspan), as on the canvas
     *  - element.tableLines {"id": "v-grp-<columnKey>", "visible": false}
     *    hides the group-row divider after that column
     *  - element.columns[].width / align give each column's relative width and
     *    alignment, matched by key; the per-exam columns the data provider
     *    expands from the template's marks column take that column's
     *  - odd body rows are striped #f8fafc; grid lines are style.gridColor at
     *    style.lineWidth, and the table draws its own outer edge
     *
     * @param array<int,array<string,mixed>> $columns visible columns
     * @param array<string,string> $groupTitleById
     * @param array<int,array<string,mixed>> $rows
     * @param array<int,array<string,mixed>> $footerRows
     * @param array<string,mixed> $reportData
     */
    private function renderDesignerMarksTable(array $element, array $columns, array $groupTitleById, array $rows, array $footerRows, array $reportData, float $dpi): string
    {
        $style = (array) ($element['style'] ?? []);
        $schema = $this->styleAsSchema($style);
        unset($schema['align']);
        $schema['rowHeight'] = (float) $style['rowHeight'];
        $schema['paddingY'] = 0;
        $schema['stripeRows'] = ($style['stripeRows'] ?? true) !== false;
        $schema['rowFillEven'] = $style['rowFillEven'] ?? '#ffffff';
        $schema['rowFillOdd'] = $style['rowFillOdd'] ?? '#f8fafc';

        // The canvas always draws the group row when the element carries
        // headerGroups - at least 24px tall, a blank strip when no column is
        // grouped - and takes it out of headerHeight.
        $hasGroups = !empty($element['headerGroups']);
        foreach ($columns as $column) {
            if ((string) ($column['groupId'] ?? '') !== '') {
                $hasGroups = true;
                break;
            }
        }

        $headerHeight = (float) $style['headerHeight'];
        $groupHeight = 0.0;
        if ($hasGroups) {
            $groupHeight = max((float) ($element['groupHeaderHeight'] ?? 0), 24.0);
            if ($groupHeight >= $headerHeight) {
                $groupHeight = $headerHeight / 2;
            }
        }
        $schema['headerHeight'] = $headerHeight - $groupHeight;
        $schema['rowHeight'] = $this->fittedRowHeight($element, $headerHeight, count($rows) + count($footerRows), (float) $schema['rowHeight'], (float) ($style['fontSize'] ?? 24));

        $designColumns = array_values(array_filter((array) ($element['columns'] ?? []), 'is_array'));
        $byKey = [];
        $marksColumn = null;
        foreach ($designColumns as $designColumn) {
            $byKey[(string) ($designColumn['key'] ?? '')] = $designColumn;
            if ($marksColumn === null && ($designColumn['type'] ?? '') === 'marks') {
                $marksColumn = $designColumn;
            }
        }

        $aligns = [];
        foreach ($columns as $index => $column) {
            $designColumn = $byKey[(string) ($column['id'] ?? '')] ?? ($column['type'] === 'subject' ? null : $marksColumn);
            $columns[$index]['widthWeight'] = (float) ($designColumn['width'] ?? 0);
            $aligns[$index] = (string) ($designColumn['align'] ?? ($column['type'] === 'subject' ? 'left' : 'center'));
        }

        $layout = [
            'split' => $hasGroups,
            'groupHeight' => $groupHeight,
            'groupFontSize' => $style['groupHeaderFontSize'] ?? null,
            'aligns' => $aligns,
            'hideAfter' => $this->hiddenGroupLines($element, $designColumns)
        ];

        $element['height'] = $headerHeight + (count($rows) + count($footerRows)) * $schema['rowHeight'];
        $gridWidth = $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi);
        $containerStyle = $this->positionStyle($element, $dpi) . 'overflow:visible;'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';';

        return '<div class="rc-el" style="' . $containerStyle . '">'
            . '<table class="rc-table' . $this->gridClass(['gridColor' => $style['gridColor'] ?? $style['stroke'] ?? '#000000'], $gridWidth) . '">'
            . $this->renderTableHeader($columns, $groupTitleById, $schema, $dpi, '', $layout)
            . $this->renderTableBody($columns, $rows, $schema, $dpi, $this->renderFooterRows($columns, $footerRows, $reportData, $schema, $dpi), $aligns)
            . '</table></div>';
    }

    /**
     * The template is drawn around placeholder rows (say 4 subjects); a
     * class with more real rows would push the table over whatever the
     * designer placed under it. Rows then shrink to fit the box the designer
     * drew - never below one line of text plus a little air - instead of
     * overlapping; with no more rows than fit, the designed row height stays.
     */
    private function fittedRowHeight(array $element, float $headerHeight, int $rowCount, float $rowHeight, float $fontSize): float
    {
        $boxHeight = (float) ($element['height'] ?? 0);
        if ($rowCount <= 0 || $boxHeight <= $headerHeight || $headerHeight + $rowCount * $rowHeight <= $boxHeight + 1) {
            return $rowHeight;
        }

        return max(($boxHeight - $headerHeight) / $rowCount, $fontSize * 1.5);
    }

    /**
     * Group-row cell indexes whose right-hand divider the designer hid
     * (element.tableLines "v-grp-<columnKey>", visible false), counted over
     * the designer's own columns: a run of one groupId is one cell, every
     * ungrouped column its own cell.
     *
     * @param array<int,array<string,mixed>> $designColumns
     * @return array<int,true>
     */
    private function hiddenGroupLines(array $element, array $designColumns): array
    {
        $hiddenKeys = [];
        foreach ((array) ($element['tableLines'] ?? []) as $line) {
            $id = (string) ($line['id'] ?? '');
            if (is_array($line) && ($line['visible'] ?? true) === false && str_starts_with($id, 'v-grp-')) {
                $hiddenKeys[substr($id, 6)] = true;
            }
        }

        $lastKeyOfCell = [];
        $cell = -1;
        $previousGroup = null;
        foreach ($designColumns as $designColumn) {
            $groupId = (string) ($designColumn['groupId'] ?? '');
            if ($groupId === '' || $groupId !== $previousGroup) {
                $cell++;
            }
            $previousGroup = $groupId;
            $lastKeyOfCell[$cell] = (string) ($designColumn['key'] ?? '');
        }

        $hideAfter = [];
        foreach ($lastKeyOfCell as $index => $key) {
            if (isset($hiddenKeys[$key])) {
                $hideAfter[$index] = true;
            }
        }

        return $hideAfter;
    }

    /**
     * tableConfigs[key].footerRows - bold summary rows printed inside the
     * marks table, under the subjects. Each row:
     *
     *   {"label": "TOTAL MARKS", "cells": {"total": "{{overall.obtained}}"}}
     *       label goes in the first column, cells are keyed by column id
     *       (give the column an explicit "id" in the template)
     *   {"label": "TOTAL : {{overall.obtained}} ({{overall.percentage}} %)", "labelSpan": 6,
     *    "cells": {"grade": "{{overall.grade}}"}}
     *       the label spans the first N columns
     *   {"label": "MARKS", "cells": {"ut1": {"text": "TOTAL : {{nodes.hy.obtained}}", "span": 5}}}
     *       a cell given as {"text", "span"} spans N columns from its own
     *       column (an annual card's per-term TOTAL under that term's marks)
     *   {"text": "..."}    one cell across the whole row
     *
     * Every string may use the same {{tokens}} as text elements.
     *
     * @param array<int,array<string,mixed>> $columns visible columns
     * @param array<int,array<string,mixed>> $footerRows
     * @param array<string,mixed> $reportData
     * @param array<string,mixed> $schema
     */
    private function renderFooterRows(array $columns, array $footerRows, array $reportData, array $schema, float $dpi): string
    {
        $html = '';
        $count = count($columns);

        foreach ($footerRows as $footer) {
            $cellStyle = $this->bodyCellStyleAttr($schema, $dpi, 0, ($footer['bold'] ?? true) !== false);

            if (isset($footer['text']) && !isset($footer['cells'])) {
                $html .= '<tr><td colspan="' . max($count, 1) . '"' . $cellStyle . '>'
                    . htmlspecialchars($this->substituteTokens((string) $footer['text'], $reportData), ENT_QUOTES, 'UTF-8') . '</td></tr>';
                continue;
            }

            $cells = (array) ($footer['cells'] ?? []);
            $span = max(1, min($count, (int) ($footer['labelSpan'] ?? 1)));
            $html .= '<tr>';
            $i = 0;
            while ($i < $count) {
                if ($i === 0) {
                    $html .= '<td' . ($span > 1 ? ' colspan="' . $span . '"' : '') . $cellStyle . '>'
                        . htmlspecialchars($this->substituteTokens((string) ($footer['label'] ?? ''), $reportData), ENT_QUOTES, 'UTF-8') . '</td>';
                    $i += $span;
                    continue;
                }

                $cell = $cells[(string) ($columns[$i]['id'] ?? '')] ?? '';
                $cellSpan = is_array($cell) ? max(1, min($count - $i, (int) ($cell['span'] ?? 1))) : 1;
                $value = is_array($cell) ? (string) ($cell['text'] ?? '') : (string) $cell;
                $html .= '<td' . ($cellSpan > 1 ? ' colspan="' . $cellSpan . '"' : '') . $cellStyle . '>'
                    . htmlspecialchars($this->substituteTokens($value, $reportData), ENT_QUOTES, 'UTF-8') . '</td>';
                $i += $cellSpan;
            }
            $html .= '</tr>';
        }

        return $html;
    }

    /**
     * Shared renderer for both grading-table element types - "gradeTable"
     * and "gradingScaleTable" are two template authoring shapes for the
     * same concept (a grade/range legend, or a Co-Scholastic area/grade
     * list) and are normalized here into one common {columns, rows,
     * title} shape before rendering, rather than duplicating the
     * layout/sizing/HTML logic per type. Picked apart by type:
     *
     *  - type "gradeTable" + tableKey "gradeSubjectTable" (the same
     *    tableKey lookup resolveTableSchema() already uses for styling,
     *    so a template author sets one property and gets both the right
     *    data and the right look): reportData['coScholastic'], one row
     *    per Co-Scholastic Area (ReportCardDataService::resolveCoScholastic()).
     *
     *  - type "gradeTable" with any other/no tableKey (every gradeTable
     *    element authored before Co-Scholastic existed): the grade+
     *    min-max legend. A template author can still bake a static list
     *    into tempJson['gradingScale'] (pre-existing behavior, takes
     *    priority when non-empty).
     *
     *  - type "gradingScaleTable": the grade+range legend, authored
     *    per-element as element['columns'] (its own JSON shape -
     *    [{grade,range}], not [{grade,min,max}]) plus an optional
     *    element['title'] caption rendered as an extra header row. Its UI
     *    is transposed from gradeTable's: one COLUMN per grade band
     *    (header cell = grade, the single body row's cell below it =
     *    range) rather than one row per band under fixed Grade/Range
     *    columns - gradeTable's own shape is untouched by this.
     *
     *  - type "gradeSubjectTable": the current template-editor's own
     *    top-level type for the Co-Scholastic list (NOT "gradeTable" with
     *    tableKey "gradeSubjectTable" above - that older convention is
     *    kept only for templates that still use it; every template the
     *    editor produces today emits this type directly instead). Its
     *    element['columns'] is [{key,label}] - author-chosen column
     *    ids/titles (e.g. "subject" naming what the API calls "area") -
     *    and its element['rows'] is designer-preview placeholder data
     *    (the same "identical literal every row" pattern documented on
     *    renderDynamicTable()'s tableConfigKey case), never a real
     *    per-student source, so it's never read here: real rows always
     *    come from reportData['coScholastic'], mapped onto the authored
     *    columns POSITIONALLY (resolveCoScholastic() always returns
     *    ['area'=>...,'grade'=>...] in that fixed order) rather than by
     *    key, since the author is free to rename the column id/title.
     *
     *  Both "gradingScaleTable" and "gradeSubjectTable" style themselves
     *  inline (element.style) rather than via a tableSchemas entry, so
     *  (when the element has no tableSchemas entry - the common case)
     *  that style block is read as a schema so headerFontSize/
     *  headerFontWeight/cellPadding actually take effect - previously
     *  dead JSON, since neither type had a renderer case at all and both
     *  rendered nothing.
     *
     * The grade/range legend branch falls back to reportData['gradingScale'],
     * the branch's live exam_grade rows (ReportCardDataService::
     * resolveGradingScale()), when it has no authored rows of its own -
     * so a template with no manually-authored legend still shows the
     * school's actual grade bands instead of an empty table, and a
     * branch-wide scale change is reflected without touching any
     * template.
     *
     * @param array<string,mixed> $tempJson
     * @param array<string,mixed> $reportData
     */
    private function renderGradingTable(array $element, array $tempJson, array $reportData, float $dpi): string
    {
        $type = (string) ($element['type'] ?? '');
        $tableKey = (string) ($element['tableKey'] ?? '');
        $schema = $this->resolveTableSchema($tempJson, $element);
        $title = '';
        $isInlineStyledType = $type === 'gradingScaleTable' || $type === 'gradeSubjectTable';

        if ($type === 'gradeTable' && $tableKey === 'gradeSubjectTable') {
            $columns = [
                ['id' => 'area', 'title' => 'Area'],
                ['id' => 'grade', 'title' => 'Grade']
            ];
            $rows = (array) ($reportData['coScholastic'] ?? []);
        } elseif ($type === 'gradeSubjectTable') {
            $authoredColumns = (array) ($element['columns'] ?? []);
            $columns = $authoredColumns !== []
                ? array_values(array_map(
                    static fn (array $c): array => [
                        'id' => (string) ($c['key'] ?? $c['id'] ?? ''),
                        'title' => (string) ($c['label'] ?? $c['title'] ?? ''),
                        'widthWeight' => (float) ($c['widthWeight'] ?? 0)
                    ],
                    $authoredColumns
                ))
                : [['id' => 'area', 'title' => 'Area'], ['id' => 'grade', 'title' => 'Grade']];

            // "category" (a name) or "categoryIndex" (0-based, in the
            // order of reportData.coScholasticCategories) keeps only that
            // category's areas - one box per CBSE heading.
            $coScholastic = (array) ($reportData['coScholastic'] ?? []);
            $category = isset($element['category']) ? trim((string) $element['category']) : null;
            if (($category === null || $category === '') && isset($element['categoryIndex'])) {
                $category = (string) (((array) ($reportData['coScholasticCategories'] ?? []))[(int) $element['categoryIndex']] ?? "\0");
            }
            // "uncategorized": true keeps only the areas with no category -
            // the plain "Grade Subject" box beside a categorised one.
            if ($category !== null && $category !== '') {
                $coScholastic = array_values(array_filter(
                    $coScholastic,
                    static fn (array $row): bool => mb_strtolower(trim((string) ($row['category'] ?? ''))) === mb_strtolower($category)
                ));
            } elseif (!empty($element['uncategorized'])) {
                $coScholastic = array_values(array_filter(
                    $coScholastic,
                    static fn (array $row): bool => trim((string) ($row['category'] ?? '')) === ''
                ));
            }

            // A column whose key names a row key - "grade", or an exam code
            // such as "TERM1" (exammgmt rows carry one grade per exam in
            // the reported exam's tree) - reads that value; any other key
            // keeps the positional area/grade mapping described above.
            // On an annual card (reportData.coScholasticTerms lists the
            // terms) a box with one grade column per term reads the terms
            // by position - Subject | First Term | Second Term - unless a
            // column's key already names an exam code.
            $terms = array_map('strtolower', array_map('strval', (array) ($reportData['coScholasticTerms'] ?? [])));
            $termColumns = $terms !== [] && count($columns) === count($terms) + 1;
            $rows = array_map(static function (array $band) use ($columns, $terms, $termColumns): array {
                $byKey = array_change_key_case($band, CASE_LOWER);
                $positional = [(string) ($band['area'] ?? array_values($band)[0] ?? ''), (string) ($band['grade'] ?? array_values($band)[1] ?? '')];
                $row = [];
                foreach ($columns as $index => $column) {
                    $key = strtolower($column['id']);
                    if ($termColumns && $index > 0 && !in_array($key, $terms, true)) {
                        $row[$column['id']] = (string) ($byKey[$terms[$index - 1]] ?? '');
                        continue;
                    }
                    $row[$column['id']] = $key !== '' && array_key_exists($key, $byKey)
                        ? (string) $byKey[$key]
                        : ($positional[$index] ?? '');
                }
                return $row;
            }, $coScholastic);
        } elseif ($type === 'gradingScaleTable') {
            // Unlike legacy gradeTable's vertical (Grade, Range) row-per-
            // band list below, this type's own UI is transposed: one
            // COLUMN per grade band (header cell = grade, the single body
            // row's cell under it = range) - see the "9 POINTS GRADING
            // SCALE" screenshot this shape was specified from. Column
            // count is never fixed at 9: it's however many bands
            // normalizeGradeBands() returns, so a 5/7/10/12-band scale (or
            // an API-driven scale swapped in without touching the
            // template) reflows into that many columns automatically -
            // table-layout:fixed + width:100% (see renderHtml()) divides
            // the element's own configured width evenly across whatever
            // column count results.
            $authoredBands = (array) ($element['columns'] ?? []);
            $bands = $this->normalizeGradeBands($authoredBands);
            if ($bands === []) {
                $bands = $this->normalizeGradeBands((array) ($reportData['gradingScale'] ?? []));
            }

            $columns = [];
            $rowValues = [];
            foreach ($bands as $index => $band) {
                $columnId = 'grade' . $index;
                $columns[] = ['id' => $columnId, 'title' => $band['grade']];
                $rowValues[$columnId] = $band['range'];
            }
            $rows = $bands !== [] ? [$rowValues] : [];
        } else {
            // Legacy gradeTable's own vertical (Grade, Range) list -
            // unchanged from before gradingScaleTable/gradeSubjectTable
            // existed: one row per band under two fixed columns, never
            // transposed like gradingScaleTable above.
            $columns = [
                ['id' => 'grade', 'title' => 'Grade'],
                ['id' => 'range', 'title' => 'Marks Range']
            ];

            $authoredBands = (array) ($tempJson['gradingScale'] ?? []);
            $rows = $this->normalizeGradeBands($authoredBands);
            if ($rows === []) {
                $rows = $this->normalizeGradeBands((array) ($reportData['gradingScale'] ?? []));
            }
        }

        if ($isInlineStyledType) {
            $title = trim((string) ($element['title'] ?? ''));
            if ($schema === []) {
                return $this->renderDesignerGradingTable($element, $type, $columns, $rows, $title, $dpi);
            }
        }

        // A grading table's row count is only known at render time
        // (however many grade bands/Co-Scholastic areas the branch
        // actually has), yet this element almost never has a matching
        // tableSchemas entry (a designer styles the canvas-drawn
        // rectangle, not a schema key for a table with no fixed row
        // count) - so autoSizeHeight's schema-gated resize never fired
        // here, leaving the designer's static element.height in place and
        // letting real rows overflow past that fixed box into whatever's
        // drawn below it. Falls back to the same 7pt font + 1mm
        // top/bottom padding table.rc-table's global CSS renders every
        // cell at when $schema is empty (see renderHtml()), so the
        // synthesized height actually matches the real row height instead
        // of guessing; a schema that DOES define its own headerHeight/
        // rowHeight is left untouched. gradingScaleTable/gradeSubjectTable
        // author their own headerHeight/rowHeight directly on the element
        // (their JSON shape), so that's preferred over the 5.5mm guess
        // when present - gradeTable has no such fields and is unaffected.
        $sizingSchema = $schema;
        if (!isset($sizingSchema['headerHeight'])) {
            $sizingSchema['headerHeight'] = isset($element['headerHeight'])
                ? (float) $element['headerHeight']
                : $this->mmToPx(5.5, $dpi);
        }
        if (!isset($sizingSchema['rowHeight'])) {
            $sizingSchema['rowHeight'] = isset($element['rowHeight'])
                ? (float) $element['rowHeight']
                : $this->mmToPx(5.5, $dpi);
        }
        $originalHeight = (float) ($element['height'] ?? 0);
        $element = $this->autoSizeHeight($element, $sizingSchema, count($rows), $columns, $title !== '' ? 1 : 0);

        // Unlike subjectMarksTable (a real, unpredictable-at-design-time
        // roster size, where autoSizeHeight() overriding the canvas height
        // in EITHER direction is correct), gradingScaleTable/
        // gradeSubjectTable's row/column count is effectively known to
        // the template author when they size the box (a school's grading
        // scale or a class's Co-Scholastic areas rarely change), and the
        // pixel headerHeight/rowHeight they authored reflects THEIR OWN
        // canvas editor's line-height/padding convention, not this
        // backend's (global .rc-table td/th padding:1mm on top of the
        // authored row height). Recomputing from those same pixel values
        // here therefore tends to come out SMALLER than the box the
        // author actually sized and previewed - shrinking it, not fixing
        // an undersized one, and clipping real rows against .rc-el's
        // overflow:hidden. Clamping to whichever is taller keeps
        // autoSizeHeight's original purpose (grow to fit a future 10/12-
        // band scale that would genuinely overflow the authored box)
        // while never shrinking below what the author already verified.
        if ($isInlineStyledType) {
            $element['height'] = max($originalHeight, (float) $element['height']);
        }

        $style = (array) ($element['style'] ?? []);
        $position = $this->positionStyle($element, $dpi);
        $border = $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi);

        $containerStyle = $position
            . 'border:' . $border . 'mm solid ' . $this->cssColor($style['gridColor'] ?? $style['stroke'] ?? '#000000') . ';'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';'
            . 'border-radius:' . (float) ($style['radius'] ?? 0) . 'px;';

        $captionRow = '';
        if ($title !== '') {
            $captionRow = '<tr><th colspan="' . max(count($columns), 1) . '"' . $this->headerCellStyleAttr($schema, $dpi) . '>'
                . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</th></tr>';
        }

        return '<div class="rc-el" style="' . $containerStyle . '">'
            . '<table class="rc-table' . $this->gridClass($style) . '">'
            . $this->renderTableHeader($columns, [], $schema, $dpi, $captionRow)
            . $this->renderStaticTableBody($columns, $rows, $schema, $dpi)
            . '</table></div>';
    }

    /**
     * gradingScaleTable / gradeSubjectTable drawn the way the designer canvas
     * draws them (inline element.style, no tableSchemas entry): caption and
     * header rows exactly element.headerHeight, body rows element.rowHeight -
     * sized to the real rows, not stretched to the placeholder rows the box
     * was drawn around - grid lines in style.stroke at style.lineWidth, and a
     * gradeSubjectTable's first (subject) column left-aligned.
     *
     * @param array<int,array<string,mixed>> $columns
     * @param array<int,array<string,string>> $rows
     */
    private function renderDesignerGradingTable(array $element, string $type, array $columns, array $rows, string $title, float $dpi): string
    {
        $style = (array) ($element['style'] ?? []);
        $schema = $this->styleAsSchema($style);
        unset($schema['align']);
        $schema['paddingY'] = 0;
        $schema['headerHeight'] = (float) ($element['headerHeight'] ?? $this->mmToPx(5.5, $dpi));
        $schema['rowHeight'] = (float) ($element['rowHeight'] ?? $this->mmToPx(5.5, $dpi));

        $element = $this->autoSizeHeight($element, $schema, count($rows), $columns, $title !== '' ? 1 : 0);
        $gridWidth = $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi);
        $containerStyle = $this->positionStyle($element, $dpi) . 'overflow:visible;'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';';

        $captionRow = '';
        if ($title !== '') {
            $captionRow = '<tr><th colspan="' . max(count($columns), 1) . '"' . $this->headerCellStyleAttr($schema, $dpi, ['text-align:center', 'padding-left:0', 'padding-right:0']) . '>'
                . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</th></tr>';
        }

        $header = '';
        foreach ($columns as $column) {
            $header .= '<th' . $this->headerCellStyleAttr($schema, $dpi, ['text-align:center', 'padding-left:0', 'padding-right:0']) . '>'
                . htmlspecialchars((string) ($column['title'] ?? ''), ENT_QUOTES, 'UTF-8') . '</th>';
        }

        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($columns as $index => $column) {
                $align = $type === 'gradeSubjectTable' && $index === 0 ? 'left' : 'center';
                $body .= '<td' . $this->bodyCellStyleAttr($schema, $dpi, 0, false, ['text-align:' . $align]) . '>'
                    . htmlspecialchars((string) ($row[(string) ($column['id'] ?? '')] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
            }
            $body .= '</tr>';
        }

        return '<div class="rc-el" style="' . $containerStyle . '">'
            . '<table class="rc-table' . $this->gridClass(['gridColor' => $style['gridColor'] ?? $style['stroke'] ?? '#000000'], $gridWidth) . '">'
            . $this->colgroup($columns)
            . '<thead>' . $captionRow . '<tr>' . $header . '</tr></thead>'
            . '<tbody>' . $body . '</tbody>'
            . '</table></div>';
    }

    /**
     * Normalizes a grade-band list into the common {grade,range} row
     * shape regardless of which JSON shape authored it: a legacy
     * gradeTable/API row ({grade,min,max}, built into a "min-max" string)
     * or a gradingScaleTable row ({grade,range}, already a display
     * string). array_filter is not a plain emptiness check: a
     * designer-scaffolded template can carry a non-empty list that is
     * really just N blank placeholder rows (grade unset) - that would
     * satisfy `!== []` yet still render an empty table, so rows with no
     * grade value are discarded before the caller decides whether to
     * fall back to the DB.
     *
     * @param array<int,mixed> $bands
     * @return array<int,array{grade:string,range:string}>
     */
    private function normalizeGradeBands(array $bands): array
    {
        $rows = [];
        foreach ($bands as $band) {
            if (!is_array($band)) {
                continue;
            }
            $grade = trim((string) ($band['grade'] ?? ''));
            if ($grade === '') {
                continue;
            }
            $range = isset($band['range'])
                ? (string) $band['range']
                : ((string) ($band['min'] ?? '')) . '-' . ((string) ($band['max'] ?? ''));

            $rows[] = ['grade' => $grade, 'range' => $range];
        }

        return $rows;
    }

    /**
     * gradingScaleTable styles itself inline (element.style) rather than
     * via a tableSchemas entry, so header/cell rendering would otherwise
     * see an empty $schema and fall all the way back to the document-wide
     * default look. Maps the subset of its style keys that have a
     * schema-key equivalent already understood by headerCellStyleAttr()/
     * bodyCellStyleAttr() - anything not mapped here (stroke/fill/
     * lineWidth/radius) is already applied at the container level via
     * $style directly, same as every other element type, so isn't
     * duplicated onto every cell.
     *
     * @param array<string,mixed> $style
     * @return array<string,mixed>
     */
    private function styleAsSchema(array $style): array
    {
        $schema = [];

        foreach (['fontSize', 'headerFontSize', 'fontWeight', 'headerFontWeight', 'align', 'headerFill', 'headerTextColor'] as $key) {
            if (isset($style[$key])) {
                $schema[$key] = $style[$key];
            }
        }
        if (isset($style['cellPadding'])) {
            $schema['textPaddingX'] = $style['cellPadding'];
        }

        return $schema;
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
     * @param array<string,mixed> $schema
     */
    private function renderStaticTable(array $element, float $dpi, array $schema = []): string
    {
        $columns = (array) ($element['columns'] ?? []);
        $rows = (array) ($element['rows'] ?? []);
        $element = $this->autoSizeHeight($element, $schema, count($rows), $columns);

        $style = (array) ($element['style'] ?? []);
        $position = $this->positionStyle($element, $dpi);
        $border = $this->pxToMm((float) ($style['lineWidth'] ?? 1), $dpi);

        $containerStyle = $position
            . 'border:' . $border . 'mm solid ' . $this->cssColor($style['gridColor'] ?? $style['stroke'] ?? '#000000') . ';'
            . 'background:' . $this->cssColor($style['fill'] ?? 'transparent') . ';'
            . 'border-radius:' . (float) ($style['radius'] ?? 0) . 'px;';

        return '<div class="rc-el" style="' . $containerStyle . '">'
            . '<table class="rc-table' . $this->gridClass($style) . '">'
            . $this->renderTableHeader($columns, [], $schema, $dpi)
            . $this->renderStaticTableBody($columns, $rows, $schema, $dpi)
            . '</table></div>';
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,mixed> $schema
     */
    private function renderStaticTableBody(array $columns, array $rows, array $schema = [], float $dpi = 300): string
    {
        $body = '';
        $rowIndex = 0;

        foreach ($rows as $row) {
            $cellStyle = $this->bodyCellStyleAttr($schema, $dpi, $rowIndex);
            $body .= '<tr>';
            foreach ($columns as $column) {
                $columnId = (string) ($column['id'] ?? $column['key'] ?? '');
                $value = (string) ($row[$columnId] ?? '');
                $body .= '<td' . $cellStyle . '>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>';
            }
            $body .= '</tr>';
            $rowIndex++;
        }

        return '<tbody>' . $body . '</tbody>';
    }

    /**
     * $captionRow is a pre-built "<tr>...</tr>" (a grading table's
     * optional title, see renderGradingTable()) inserted as the thead's
     * first row - kept as one <thead> rather than two, since Dompdf's
     * rowspan/height redistribution (see the rowspan="2" note below) has
     * already shown it doesn't handle a table's structure being split
     * across sibling theads reliably.
     *
     * $layout (designer-native marks tables, see renderDesignerMarksTable()):
     * split, groupHeight, groupFontSize, aligns (column index => align),
     * hideAfter (group-row cell index => true).
     *
     * @param array<int,array<string,mixed>> $columns
     * @param array<string,string> $groupTitleById
     * @param array<string,mixed> $schema
     * @param array<string,mixed> $layout
     */
    private function renderTableHeader(array $columns, array $groupTitleById, array $schema = [], float $dpi = 300, string $captionRow = '', array $layout = []): string
    {
        if (!empty($layout['split'])) {
            return $this->renderSplitTableHeader($columns, $groupTitleById, $schema, $dpi, $layout);
        }

        $thStyle = $this->headerCellStyleAttr($schema, $dpi);
        // rowspan="2" is only valid when a second header <tr> actually
        // exists (i.e. at least one column carries a groupId, so row2
        // gets populated below) - a gradeTable's columns are always flat/
        // ungrouped, so without this check every header cell got
        // rowspan="2" pointing at a row that was never emitted. Dompdf
        // resolves that by borrowing height from the first <tbody> row to
        // satisfy the span, crushing it to near-zero and wrapping its
        // text character-by-character - the "first row squeezed into a
        // vertical sliver" bug, unrelated to the row-height/auto-sizing
        // work despite looking similar.
        $hasGroupedColumn = false;
        foreach ($columns as $column) {
            if ((string) ($column['groupId'] ?? '') !== '') {
                $hasGroupedColumn = true;
                break;
            }
        }

        $row1 = '';
        $row2 = '';
        $i = 0;
        $count = count($columns);

        while ($i < $count) {
            $column = $columns[$i];
            $groupId = (string) ($column['groupId'] ?? '');

            if ($groupId === '') {
                $rowspan = $hasGroupedColumn ? ' rowspan="2"' : '';
                // A cell spanning both header rows must not carry a single-row
                // height: Dompdf applies it to each spanned row and inflates the
                // header past the box autoSizeHeight() computed.
                $row1 .= '<th' . $rowspan . $thStyle . '>' . htmlspecialchars((string) ($column['title'] ?? ''), ENT_QUOTES, 'UTF-8') . '</th>';
                $i++;
                continue;
            }

            $span = 0;
            while ($i + $span < $count && (string) ($columns[$i + $span]['groupId'] ?? '') === $groupId) {
                $span++;
            }

            $row1 .= '<th colspan="' . $span . '"' . $thStyle . '>' . htmlspecialchars($groupTitleById[$groupId] ?? '', ENT_QUOTES, 'UTF-8') . '</th>';

            for ($j = 0; $j < $span; $j++) {
                $row2 .= '<th' . $thStyle . '>' . htmlspecialchars((string) ($columns[$i + $j]['title'] ?? ''), ENT_QUOTES, 'UTF-8') . '</th>';
            }

            $i += $span;
        }

        return $this->colgroup($columns)
            . '<thead>' . $captionRow . '<tr>' . $row1 . '</tr>' . ($row2 !== '' ? '<tr>' . $row2 . '</tr>' : '') . '</thead>';
    }

    /**
     * The designer canvas's two-row header: every column has its own cell in
     * the column row, a group's title spans its run in the group row, and a
     * column outside any group sits under a blank group-row cell.
     *
     * @param array<int,array<string,mixed>> $columns
     * @param array<string,string> $groupTitleById
     * @param array<string,mixed> $schema
     * @param array<string,mixed> $layout
     */
    private function renderSplitTableHeader(array $columns, array $groupTitleById, array $schema, float $dpi, array $layout): string
    {
        $groupSchema = $schema;
        $groupSchema['headerHeight'] = (float) $layout['groupHeight'];
        if ($layout['groupFontSize'] !== null) {
            $groupSchema['headerFontSize'] = $layout['groupFontSize'];
        }

        $aligns = (array) ($layout['aligns'] ?? []);
        $hideAfter = (array) ($layout['hideAfter'] ?? []);
        // Dompdf's fixed layout sizes columns from the first row's cells and
        // ignores <col> widths once that row has colspans, so every header
        // cell also carries its own share.
        $weights = array_map(static fn (array $column): float => (float) ($column['widthWeight'] ?? 0), $columns);
        $totalWeight = $weights !== [] && min($weights) > 0 ? array_sum($weights) : 0.0;
        $widthOf = static fn (int $from, int $span): array => $totalWeight > 0
            ? ['width:' . round(array_sum(array_slice($weights, $from, $span)) / $totalWeight * 100, 2) . '%']
            : [];
        $row1 = '';
        $row2 = '';
        $cell = 0;
        $i = 0;
        $count = count($columns);

        while ($i < $count) {
            $groupId = (string) ($columns[$i]['groupId'] ?? '');
            $span = 1;
            while ($groupId !== '' && $i + $span < $count && (string) ($columns[$i + $span]['groupId'] ?? '') === $groupId) {
                $span++;
            }

            $extra = array_merge(['text-align:center', 'padding-left:0', 'padding-right:0'], $widthOf($i, $span));
            if (isset($hideAfter[$cell])) {
                $extra[] = 'border-right:none';
            }
            if (isset($hideAfter[$cell - 1])) {
                $extra[] = 'border-left:none';
            }
            $row1 .= '<th' . ($span > 1 ? ' colspan="' . $span . '"' : '') . $this->headerCellStyleAttr($groupSchema, $dpi, $extra) . '>'
                . htmlspecialchars($groupId !== '' ? ($groupTitleById[$groupId] ?? '') : '', ENT_QUOTES, 'UTF-8') . '</th>';

            for ($j = $i; $j < $i + $span; $j++) {
                $align = $aligns[$j] ?? 'center';
                // A centred title may use the padding (the canvas lets it), so
                // "Obtained" / "Half-Yearly" do not wrap in a narrow column.
                $row2 .= '<th' . $this->headerCellStyleAttr($schema, $dpi, array_merge($align === 'center' ? ['text-align:center', 'padding-left:0', 'padding-right:0'] : ['text-align:' . $align], $widthOf($j, 1))) . '>'
                    . htmlspecialchars((string) ($columns[$j]['title'] ?? ''), ENT_QUOTES, 'UTF-8') . '</th>';
            }

            $i += $span;
            $cell++;
        }

        return $this->colgroup($columns) . '<thead><tr>' . $row1 . '</tr><tr>' . $row2 . '</tr></thead>';
    }

    /**
     * Relative column widths, only when every column carries a
     * "widthWeight" (> 0) - otherwise table-layout:fixed keeps splitting
     * the width evenly, as every existing table does.
     *
     * @param array<int,array<string,mixed>> $columns
     */
    private function colgroup(array $columns): string
    {
        $weights = array_map(static fn (array $column): float => (float) ($column['widthWeight'] ?? 0), $columns);

        if ($weights === [] || min($weights) <= 0) {
            return '';
        }

        $total = array_sum($weights);
        $html = '<colgroup>';
        foreach ($weights as $weight) {
            $html .= '<col style="width:' . round($weight / $total * 100, 2) . '%;">';
        }

        return $html . '</colgroup>';
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<int,array{subject:string,columns:array<string,mixed>}> $rows
     * @param array<string,mixed> $schema
     */
    private function renderTableBody(array $columns, array $rows, array $schema = [], float $dpi = 300, string $footerHtml = '', array $aligns = []): string
    {
        $body = '';
        $rowIndex = 0;

        foreach ($rows as $row) {
            $cellStyle = $this->bodyCellStyleAttr($schema, $dpi, $rowIndex);
            $body .= '<tr>';
            foreach ($columns as $index => $column) {
                $columnId = (string) ($column['id'] ?? '');
                $value = ((string) ($column['type'] ?? '')) === 'subject'
                    ? (string) ($row['subject'] ?? '')
                    : (string) ($row['columns'][$columnId] ?? '');
                $attr = isset($aligns[$index])
                    ? $this->bodyCellStyleAttr($schema, $dpi, $rowIndex, false, ['text-align:' . $aligns[$index]])
                    : $cellStyle;

                $body .= '<td' . $attr . '>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>';
            }
            $body .= '</tr>';
            $rowIndex++;
        }

        return '<tbody>' . $body . $footerHtml . '</tbody>';
    }

    /**
     * A table element's style.gridColor is the color the designer draws
     * its grid lines in. Cell borders otherwise come from the global
     * theme.borderColor rule, so a table that sets gridColor gets its own
     * class whose rule (emitted by gridCss()) overrides that color.
     *
     * @param array<string,mixed> $style
     */
    private function gridClass(array $style, ?float $widthMm = null): string
    {
        if (!isset($style['gridColor']) || trim((string) $style['gridColor']) === '') {
            return '';
        }

        $class = 'rc-grid-' . count($this->gridRules);
        $this->gridRules[$class] = 'border-color: ' . $this->cssColor($style['gridColor']) . ';'
            . ($widthMm !== null ? ' border-width: ' . max($widthMm, 0.08) . 'mm;' : '');

        return ' ' . $class;
    }

    private function gridCss(): string
    {
        $css = '';
        foreach ($this->gridRules as $class => $rule) {
            $css .= ' table.' . $class . ' th, table.' . $class . ' td { ' . $rule . ' }';
        }

        return $css;
    }

    /**
     * Builds a "th"'s inline style from tableSchemas' header* properties -
     * empty when the table has no matching schema, so the header keeps
     * the plain document-wide look (no background, body text color).
     *
     * Sets an explicit height (not just relying on table.rc-table's global
     * height:100%): Dompdf's table-layout:fixed + percentage-height table
     * distributes any gap between the table's declared height and rows'
     * natural content height unpredictably - observed as the row right
     * after <thead> being squeezed to near-zero and its text wrapping
     * character-by-character into a vertical sliver, while every other
     * row renders fine. Giving every row (header and body) its own
     * explicit height equal to what autoSizeHeight() summed the
     * container's height FROM makes the table's natural content height
     * already equal 100%, so Dompdf has nothing left to redistribute.
     *
     * @param array<string,mixed> $schema
     */
    private function headerCellStyleAttr(array $schema, float $dpi, array $extra = []): string
    {
        if ($schema === []) {
            return $extra === [] ? '' : ' style="' . implode(';', $extra) . ';"';
        }

        $declarations = [];

        if (isset($schema['headerFill'])) {
            $declarations[] = 'background:' . $this->cssColor($schema['headerFill']);
        }
        if (isset($schema['headerTextColor'])) {
            $declarations[] = 'color:' . $this->cssColor($schema['headerTextColor']);
        }
        if (isset($schema['headerStroke']) || isset($schema['headerLineWidth'])) {
            $width = $this->pxToMm((float) ($schema['headerLineWidth'] ?? 1), $dpi);
            $declarations[] = 'border:' . max($width, 0.1) . 'mm solid ' . $this->cssColor($schema['headerStroke'] ?? '#000000');
        }
        // headerFontSize/headerFontWeight let a grading table's header row
        // (or title caption) look distinct from its body without every
        // existing tableSchemas entry (none of which define these keys
        // today) changing - falls back to the plain fontSize/fontWeight
        // keys the body cells already share when unset.
        if (isset($schema['headerFontSize']) || isset($schema['fontSize'])) {
            $fontSize = (float) ($schema['headerFontSize'] ?? $schema['fontSize']);
            $declarations[] = 'font-size:' . $this->pxToPt($fontSize, $dpi) . 'pt';
        }
        if (isset($schema['headerFontWeight']) || isset($schema['fontWeight'])) {
            $declarations[] = 'font-weight:' . $this->cssFontWeight($schema['headerFontWeight'] ?? $schema['fontWeight']);
        }
        if (isset($schema['align'])) {
            $declarations[] = 'text-align:' . (string) $schema['align'];
        }
        if (isset($schema['headerHeight'])) {
            $declarations[] = 'height:' . $this->pxToMm((float) $schema['headerHeight'], $dpi) . 'mm';
        }
        array_push($declarations, ...$this->cellPadding($schema, $dpi), ...$extra);

        return $declarations === [] ? '' : ' style="' . implode(';', $declarations) . ';"';
    }

    /**
     * Padding for a schema that sets "paddingY" (designer-native tables):
     * vertical padding is then exact, so a cell's height is the row height
     * the designer drew, and the header gets the same horizontal padding as
     * the body. Schemas without it keep the global 1mm padding untouched.
     *
     * @param array<string,mixed> $schema
     * @return array<int,string>
     */
    private function cellPadding(array $schema, float $dpi): array
    {
        if (!isset($schema['paddingY'])) {
            return [];
        }

        $paddingX = isset($schema['textPaddingX']) ? $this->pxToMm((float) $schema['textPaddingX'], $dpi) : 1;

        return [
            'padding:' . $this->pxToMm((float) $schema['paddingY'], $dpi) . 'mm ' . $paddingX . 'mm',
            'vertical-align:middle',
            'line-height:1.2'
        ];
    }

    /**
     * Builds a "td"'s inline style from tableSchemas' row/cell properties.
     * stripeRows picks rowFillOdd/rowFillEven by row index; without it,
     * every row uses rowFillEven (matching every current template, where
     * both are set to the same color anyway).
     *
     * @param array<string,mixed> $schema
     */
    private function bodyCellStyleAttr(array $schema, float $dpi, int $rowIndex, bool $bold = false, array $extra = []): string
    {
        if ($schema === []) {
            $declarations = array_merge($bold ? ['font-weight:bold'] : [], $extra);

            return $declarations === [] ? '' : ' style="' . implode(';', $declarations) . ';"';
        }

        $declarations = [];

        $stripe = (bool) ($schema['stripeRows'] ?? false);
        $fillKey = $stripe && $rowIndex % 2 === 1 ? 'rowFillOdd' : 'rowFillEven';
        if (isset($schema[$fillKey])) {
            $declarations[] = 'background:' . $this->cssColor($schema[$fillKey]);
        }
        if (isset($schema['rowTextColor'])) {
            $declarations[] = 'color:' . $this->cssColor($schema['rowTextColor']);
        }
        if (isset($schema['cellStroke']) || isset($schema['cellLineWidth'])) {
            $width = $this->pxToMm((float) ($schema['cellLineWidth'] ?? 1), $dpi);
            $declarations[] = 'border:' . max($width, 0.1) . 'mm solid ' . $this->cssColor($schema['cellStroke'] ?? '#000000');
        }
        if (isset($schema['fontSize'])) {
            $declarations[] = 'font-size:' . $this->pxToPt((float) $schema['fontSize'], $dpi) . 'pt';
        }
        if ($bold) {
            $declarations[] = 'font-weight:bold';
        } elseif (isset($schema['fontWeight'])) {
            $declarations[] = 'font-weight:' . $this->cssFontWeight($schema['fontWeight']);
        }
        if (isset($schema['align'])) {
            $declarations[] = 'text-align:' . (string) $schema['align'];
        }
        if (isset($schema['textPaddingX'])) {
            $paddingX = $this->pxToMm((float) $schema['textPaddingX'], $dpi);
            $declarations[] = 'padding-left:' . $paddingX . 'mm';
            $declarations[] = 'padding-right:' . $paddingX . 'mm';
        }
        if (isset($schema['rowHeight'])) {
            $declarations[] = 'height:' . $this->pxToMm((float) $schema['rowHeight'], $dpi) . 'mm';
        }
        if (isset($schema['paddingY'])) {
            // Replaces the separate left/right padding set above.
            $declarations = array_values(array_filter($declarations, static fn (string $d): bool => !str_starts_with($d, 'padding-')));
            array_push($declarations, ...$this->cellPadding($schema, $dpi));
        }
        array_push($declarations, ...$extra);

        return $declarations === [] ? '' : ' style="' . implode(';', $declarations) . ';"';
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

    private function mmToPx(float $mm, float $dpi): float
    {
        return round($mm * $dpi / self::MM_PER_INCH, 3);
    }

    private function pxToPt(float $px, float $dpi): float
    {
        return round($px * self::PT_PER_INCH / $dpi, 2);
    }

    /**
     * Report fonts (Arial in the browser, its metric twin Helvetica in
     * Dompdf) have only regular and bold faces. Dompdf finds no face for a
     * designer weight such as 600 and silently falls back to the much wider
     * DejaVu Sans, so weights are snapped to normal/bold - which is also
     * what a browser draws for Arial 600.
     */
    private function cssFontWeight(mixed $weight): string
    {
        $weight = strtolower(trim((string) $weight));

        if ($weight === 'bold' || $weight === 'bolder' || (is_numeric($weight) && (int) $weight >= 600)) {
            return 'bold';
        }

        return 'normal';
    }

    private function cssColor(mixed $color): string
    {
        $color = (string) $color;

        return $color === '' ? 'transparent' : $color;
    }

    private function imageToDataUri(string $path): ?string
    {
        if ($path === '') {
            return null;
        }

        return preg_match('#^https?://#i', $path) === 1
            ? $this->remoteImageToDataUri($path)
            : $this->localImageToDataUri($path);
    }

    private function localImageToDataUri(string $relativePath): ?string
    {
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

    /**
     * fee_receipt_info.fees_receipt_logo (school.logo) is never stored on
     * local disk - every upload goes straight to the remote image server
     * (see ImageUploadService) - so ReportCardDataService hands this
     * renderer a full https:// URL and this fetches the bytes directly, the
     * same way it already does for a local file, rather than emitting a
     * plain <img src> and hoping Dompdf's remote fetch succeeds mid-render.
     */
    private function remoteImageToDataUri(string $url): ?string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true
        ]);

        $contents = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($contents) || $contents === '' || $httpCode !== 200) {
            return null;
        }

        $mimeType = 'image/png';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_buffer($finfo, $contents);
                if (is_string($detected) && $detected !== '') {
                    $mimeType = $detected;
                }
                finfo_close($finfo);
            }
        }

        return 'data:' . $mimeType . ';base64,' . base64_encode($contents);
    }
}
