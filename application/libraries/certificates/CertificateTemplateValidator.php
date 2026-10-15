<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Strict validator for the template configuration JSON produced by the
 * React template editor (schema_version 1, documented in
 * docs/api/CERTIFICATE_MANAGEMENT_API.md).
 *
 * Strict means: unknown properties, unknown placeholders, unknown filters,
 * HTML tags, out-of-range numbers and non-whitelisted fonts/colours are all
 * rejected with a field path. Images can only reference uploaded asset ids or
 * the fixed ERP image sources - never a URL or a server path - so a template
 * cannot make the PDF renderer read arbitrary files or fetch remote content.
 */
class CertificateTemplateValidator
{
    public const SCHEMA_VERSION = 1;
    public const MAX_CONFIG_BYTES = 200000;
    public const MAX_ELEMENTS = 300;
    public const PAGE_SIZES = ['A4', 'A5', 'A3', 'LETTER', 'LEGAL'];
    public const FONTS = ['DejaVu Sans', 'DejaVu Serif', 'DejaVu Sans Mono', 'Helvetica', 'Times-Roman', 'Courier'];
    public const IMAGE_SOURCES = ['school_logo', 'student_photo', 'staff_photo', 'asset'];
    public const FILTERS = ['upper', 'lower', 'title', 'date', 'date_words', 'number_words', 'money', 'default'];

    /** Matches one placeholder: {{ group.key | filter:arg | filter }} */
    public const PLACEHOLDER_PATTERN = '/\{\{\s*([a-z_]+)\.([a-z0-9_]+)\s*((?:\|\s*[a-z_]+(?::[^|{}]*)?\s*)*)\}\}/';

    private const STYLE_RULES = [
        'font_family'       => ['enum', self::FONTS],
        'font_size_pt'      => ['number', 6, 72],
        'bold'              => ['bool'],
        'italic'            => ['bool'],
        'underline'         => ['bool'],
        'uppercase'         => ['bool'],
        'align'             => ['enum', ['left', 'center', 'right', 'justify']],
        'color'             => ['color'],
        'background_color'  => ['color'],
        'line_height'       => ['number', 1, 3],
        'letter_spacing_pt' => ['number', 0, 10],
        'margin_top_mm'     => ['number', 0, 100],
        'margin_bottom_mm'  => ['number', 0, 100],
        'padding_mm'        => ['number', 0, 20],
        'border'            => ['border'],
    ];

    /** @var list<array{field:string,message:string}> */
    private array $errors = [];
    /** @var array<string,string> "group.key" => value type */
    private array $placeholderTypes = [];
    /** @var list<int> */
    private array $assetIds = [];
    /** @var list<string> */
    private array $placeholders = [];
    private int $elementCount = 0;
    private string $entityType = 'student';

    /**
     * @param mixed                $config            decoded JSON
     * @param array<string,string> $placeholderTypes  from CertificatePlaceholderCatalog::placeholderTypes()
     * @return array{valid:bool,errors:list<array{field:string,message:string}>,asset_ids:list<int>,placeholders:list<string>}
     */
    public function validate($config, array $placeholderTypes, string $entityType = 'student'): array
    {
        $this->errors = [];
        $this->assetIds = [];
        $this->placeholders = [];
        $this->elementCount = 0;
        $this->placeholderTypes = $placeholderTypes;
        $this->entityType = $entityType;

        if (!is_array($config) || $config === [] || array_is_list($config)) {
            $this->error('config', 'config must be a JSON object.');

            return $this->result();
        }
        if (strlen((string) json_encode($config)) > self::MAX_CONFIG_BYTES) {
            $this->error('config', sprintf('config must be smaller than %d KB.', self::MAX_CONFIG_BYTES / 1000));

            return $this->result();
        }

        $this->allowKeys($config, 'config', ['schema_version', 'page', 'styles', 'sections', 'required_placeholders']);

        if (($config['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            $this->error('config.schema_version', 'schema_version must be ' . self::SCHEMA_VERSION . '.');
        }

        $this->validatePage($config['page'] ?? null);

        if (isset($config['styles'])) {
            $this->validateStyle($config['styles'], 'config.styles', ['font_family', 'font_size_pt', 'color', 'line_height']);
        }

        $sections = $config['sections'] ?? null;
        if (!is_array($sections) || array_is_list($sections) && $sections !== []) {
            $this->error('config.sections', 'sections must be an object with header, body and footer arrays.');
        } else {
            $this->allowKeys($sections, 'config.sections', ['header', 'body', 'footer']);
            foreach (['header', 'body', 'footer'] as $section) {
                $elements = $sections[$section] ?? [];
                if (!is_array($elements) || !array_is_list($elements)) {
                    $this->error('config.sections.' . $section, $section . ' must be an array of elements.');
                    continue;
                }
                foreach ($elements as $index => $element) {
                    $this->validateElement($element, sprintf('config.sections.%s[%d]', $section, $index), true);
                }
            }
            if (empty($sections['body'])) {
                $this->error('config.sections.body', 'body must contain at least one element.');
            }
        }

        if ($this->elementCount > self::MAX_ELEMENTS) {
            $this->error('config.sections', sprintf('A template may contain at most %d elements.', self::MAX_ELEMENTS));
        }

        if (isset($config['required_placeholders'])) {
            $required = $config['required_placeholders'];
            if (!is_array($required) || !array_is_list($required)) {
                $this->error('config.required_placeholders', 'required_placeholders must be an array of "group.key" strings.');
            } else {
                foreach ($required as $index => $key) {
                    if (!is_string($key) || !isset($this->placeholderTypes[$key]) || $this->placeholderTypes[$key] === 'image') {
                        $this->error(sprintf('config.required_placeholders[%d]', $index), sprintf('"%s" is not a text placeholder available for this certificate type.', is_scalar($key) ? (string) $key : 'value'));
                    }
                }
            }
        }

        return $this->result();
    }

    /**
     * @return array{valid:bool,errors:list<array{field:string,message:string}>,asset_ids:list<int>,placeholders:list<string>}
     */
    private function result(): array
    {
        return [
            'valid'        => $this->errors === [],
            'errors'       => $this->errors,
            'asset_ids'    => array_values(array_unique($this->assetIds)),
            'placeholders' => array_values(array_unique($this->placeholders)),
        ];
    }

    /**
     * @param mixed $page
     */
    private function validatePage($page): void
    {
        if (!is_array($page) || array_is_list($page)) {
            $this->error('config.page', 'page is required.');

            return;
        }
        $this->allowKeys($page, 'config.page', ['size', 'orientation', 'margins_mm', 'footer_height_mm', 'border', 'background', 'watermark']);

        if (!in_array(strtoupper((string) ($page['size'] ?? '')), self::PAGE_SIZES, true)) {
            $this->error('config.page.size', 'size must be one of: ' . implode(', ', self::PAGE_SIZES) . '.');
        }
        isset($page['footer_height_mm']) && $this->number($page['footer_height_mm'], 'config.page.footer_height_mm', 0, 150);
        if (!in_array($page['orientation'] ?? null, ['portrait', 'landscape'], true)) {
            $this->error('config.page.orientation', 'orientation must be portrait or landscape.');
        }
        if (isset($page['margins_mm'])) {
            $margins = $page['margins_mm'];
            if (!is_array($margins)) {
                $this->error('config.page.margins_mm', 'margins_mm must be an object.');
            } else {
                $this->allowKeys($margins, 'config.page.margins_mm', ['top', 'right', 'bottom', 'left']);
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    if (isset($margins[$side])) {
                        $this->number($margins[$side], 'config.page.margins_mm.' . $side, 0, 60);
                    }
                }
            }
        }
        if (isset($page['border'])) {
            $border = $page['border'];
            if (!is_array($border)) {
                $this->error('config.page.border', 'border must be an object.');
            } else {
                $this->allowKeys($border, 'config.page.border', ['style', 'width_px', 'color', 'inset_mm']);
                $this->enum($border['style'] ?? 'solid', 'config.page.border.style', ['none', 'solid', 'double', 'dashed', 'dotted']);
                isset($border['width_px']) && $this->number($border['width_px'], 'config.page.border.width_px', 0, 20);
                isset($border['color']) && $this->color($border['color'], 'config.page.border.color');
                isset($border['inset_mm']) && $this->number($border['inset_mm'], 'config.page.border.inset_mm', 0, 40);
            }
        }
        if (isset($page['background'])) {
            $background = $page['background'];
            if (!is_array($background)) {
                $this->error('config.page.background', 'background must be an object.');
            } else {
                $this->allowKeys($background, 'config.page.background', ['color', 'asset_id', 'opacity']);
                isset($background['color']) && $this->color($background['color'], 'config.page.background.color');
                isset($background['asset_id']) && $this->assetId($background['asset_id'], 'config.page.background.asset_id');
                isset($background['opacity']) && $this->number($background['opacity'], 'config.page.background.opacity', 0, 1);
            }
        }
        if (isset($page['watermark'])) {
            $watermark = $page['watermark'];
            if (!is_array($watermark)) {
                $this->error('config.page.watermark', 'watermark must be an object.');
            } else {
                $this->allowKeys($watermark, 'config.page.watermark', ['text', 'opacity', 'font_size_pt', 'color']);
                $this->text($watermark['text'] ?? '', 'config.page.watermark.text', 100, false);
                isset($watermark['opacity']) && $this->number($watermark['opacity'], 'config.page.watermark.opacity', 0, 0.6);
                isset($watermark['font_size_pt']) && $this->number($watermark['font_size_pt'], 'config.page.watermark.font_size_pt', 10, 150);
                isset($watermark['color']) && $this->color($watermark['color'], 'config.page.watermark.color');
            }
        }
    }

    /**
     * @param mixed $element
     */
    private function validateElement($element, string $path, bool $topLevel): void
    {
        $this->elementCount++;
        if (!is_array($element) || array_is_list($element)) {
            $this->error($path, 'element must be an object.');

            return;
        }

        $type = $element['type'] ?? null;
        $common = ['type', 'id', 'style', 'position'];
        $specific = [
            'text'      => ['content'],
            'image'     => ['source', 'asset_id', 'width_mm', 'height_mm'],
            'table'     => ['columns', 'rows', 'show_header', 'border', 'numbered', 'cell_padding_mm'],
            'qr_code'   => ['size_mm', 'caption'],
            'spacer'    => ['height_mm'],
            'divider'   => ['thickness_px', 'color', 'line_style', 'width_pct'],
            'columns'   => ['columns'],
            'signature' => ['label', 'name', 'asset_id', 'width_mm', 'show_line'],
        ];
        if (!is_string($type) || !isset($specific[$type])) {
            $this->error($path . '.type', 'type must be one of: ' . implode(', ', array_keys($specific)) . '.');

            return;
        }
        $this->allowKeys($element, $path, array_merge($common, $specific[$type]));

        if (isset($element['id']) && (!is_string($element['id']) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $element['id']))) {
            $this->error($path . '.id', 'id may contain only letters, digits, - and _ (max 40).');
        }
        if (isset($element['style'])) {
            $this->validateStyle($element['style'], $path . '.style', array_keys(self::STYLE_RULES));
        }
        if (isset($element['position'])) {
            if (!$topLevel) {
                $this->error($path . '.position', 'position is only allowed on top-level elements.');
            } else {
                $this->validatePosition($element['position'], $path . '.position');
            }
        }

        switch ($type) {
            case 'text':
                $this->text($element['content'] ?? null, $path . '.content', 5000, true, true);
                break;
            case 'image':
                $source = $element['source'] ?? null;
                if (!in_array($source, self::IMAGE_SOURCES, true)) {
                    $this->error($path . '.source', 'source must be one of: ' . implode(', ', self::IMAGE_SOURCES) . '.');
                } elseif ($source === 'asset') {
                    $this->assetId($element['asset_id'] ?? null, $path . '.asset_id');
                } elseif (isset($element['asset_id'])) {
                    $this->error($path . '.asset_id', 'asset_id is only used with source "asset".');
                } elseif ($source === 'student_photo' && $this->entityType !== 'student' || $source === 'staff_photo' && $this->entityType !== 'staff') {
                    $this->error($path . '.source', sprintf('%s is not available for %s certificates.', $source, $this->entityType));
                }
                $this->number($element['width_mm'] ?? null, $path . '.width_mm', 3, 400);
                isset($element['height_mm']) && $this->number($element['height_mm'], $path . '.height_mm', 3, 400);
                break;
            case 'table':
                $this->validateTable($element, $path);
                break;
            case 'qr_code':
                $this->number($element['size_mm'] ?? 25, $path . '.size_mm', 15, 80);
                isset($element['caption']) && $this->text($element['caption'], $path . '.caption', 200, false, true);
                break;
            case 'spacer':
                $this->number($element['height_mm'] ?? null, $path . '.height_mm', 1, 250);
                break;
            case 'divider':
                isset($element['thickness_px']) && $this->number($element['thickness_px'], $path . '.thickness_px', 1, 10);
                isset($element['color']) && $this->color($element['color'], $path . '.color');
                isset($element['line_style']) && $this->enum($element['line_style'], $path . '.line_style', ['solid', 'dashed', 'dotted', 'double']);
                isset($element['width_pct']) && $this->number($element['width_pct'], $path . '.width_pct', 5, 100);
                break;
            case 'columns':
                $this->validateColumns($element, $path, $topLevel);
                break;
            case 'signature':
                $this->text($element['label'] ?? null, $path . '.label', 100, true, true);
                isset($element['name']) && $this->text($element['name'], $path . '.name', 150, false, true);
                isset($element['asset_id']) && $this->assetId($element['asset_id'], $path . '.asset_id');
                isset($element['width_mm']) && $this->number($element['width_mm'], $path . '.width_mm', 20, 120);
                isset($element['show_line']) && $this->bool($element['show_line'], $path . '.show_line');
                break;
        }
    }

    /**
     * @param array<string,mixed> $element
     */
    private function validateTable(array $element, string $path): void
    {
        $columns = $element['columns'] ?? null;
        if (!is_array($columns) || !array_is_list($columns) || count($columns) < 1 || count($columns) > 8) {
            $this->error($path . '.columns', 'columns must be an array of 1 to 8 column objects.');

            return;
        }
        foreach ($columns as $index => $column) {
            $columnPath = sprintf('%s.columns[%d]', $path, $index);
            if (!is_array($column) || array_is_list($column)) {
                $this->error($columnPath, 'column must be an object.');
                continue;
            }
            $this->allowKeys($column, $columnPath, ['label', 'width_pct', 'align', 'bold']);
            $this->text($column['label'] ?? '', $columnPath . '.label', 200, false, true);
            isset($column['width_pct']) && $this->number($column['width_pct'], $columnPath . '.width_pct', 1, 100);
            isset($column['align']) && $this->enum($column['align'], $columnPath . '.align', ['left', 'center', 'right']);
            isset($column['bold']) && $this->bool($column['bold'], $columnPath . '.bold');
        }

        $rows = $element['rows'] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || $rows === [] || count($rows) > 100) {
            $this->error($path . '.rows', 'rows must be an array of 1 to 100 rows.');

            return;
        }
        foreach ($rows as $rowIndex => $row) {
            $rowPath = sprintf('%s.rows[%d]', $path, $rowIndex);
            if (!is_array($row) || !array_is_list($row) || count($row) !== count($columns)) {
                $this->error($rowPath, sprintf('each row must be an array with exactly %d cell(s).', count($columns)));
                continue;
            }
            foreach ($row as $cellIndex => $cell) {
                $this->text($cell, sprintf('%s[%d]', $rowPath, $cellIndex), 1000, false, true);
            }
        }
        foreach (['show_header', 'border', 'numbered'] as $flag) {
            isset($element[$flag]) && $this->bool($element[$flag], $path . '.' . $flag);
        }
        isset($element['cell_padding_mm']) && $this->number($element['cell_padding_mm'], $path . '.cell_padding_mm', 0, 10);
    }

    /**
     * @param array<string,mixed> $element
     */
    private function validateColumns(array $element, string $path, bool $topLevel): void
    {
        if (!$topLevel) {
            $this->error($path, 'columns cannot be nested inside columns.');

            return;
        }
        $columns = $element['columns'] ?? null;
        if (!is_array($columns) || !array_is_list($columns) || count($columns) < 2 || count($columns) > 4) {
            $this->error($path . '.columns', 'columns must be an array of 2 to 4 column objects.');

            return;
        }
        $total = 0.0;
        foreach ($columns as $index => $column) {
            $columnPath = sprintf('%s.columns[%d]', $path, $index);
            if (!is_array($column) || array_is_list($column)) {
                $this->error($columnPath, 'column must be an object.');
                continue;
            }
            $this->allowKeys($column, $columnPath, ['width_pct', 'elements']);
            if ($this->number($column['width_pct'] ?? null, $columnPath . '.width_pct', 5, 100)) {
                $total += (float) $column['width_pct'];
            }
            $elements = $column['elements'] ?? null;
            if (!is_array($elements) || !array_is_list($elements)) {
                $this->error($columnPath . '.elements', 'elements must be an array.');
                continue;
            }
            foreach ($elements as $childIndex => $child) {
                $this->validateElement($child, sprintf('%s.elements[%d]', $columnPath, $childIndex), false);
            }
        }
        if ($total > 100.01) {
            $this->error($path . '.columns', 'column widths must add up to 100 or less.');
        }
    }

    /**
     * @param mixed $position
     */
    private function validatePosition($position, string $path): void
    {
        if (!is_array($position) || array_is_list($position)) {
            $this->error($path, 'position must be an object {x_mm, y_mm, width_mm}.');

            return;
        }
        $this->allowKeys($position, $path, ['x_mm', 'y_mm', 'width_mm']);
        $this->number($position['x_mm'] ?? null, $path . '.x_mm', 0, 450);
        $this->number($position['y_mm'] ?? null, $path . '.y_mm', 0, 450);
        isset($position['width_mm']) && $this->number($position['width_mm'], $path . '.width_mm', 5, 450);
    }

    /**
     * @param mixed        $style
     * @param list<string> $allowed
     */
    private function validateStyle($style, string $path, array $allowed): void
    {
        if (!is_array($style) || (array_is_list($style) && $style !== [])) {
            $this->error($path, 'style must be an object.');

            return;
        }
        $this->allowKeys($style, $path, $allowed);
        foreach ($style as $key => $value) {
            $rule = self::STYLE_RULES[$key] ?? null;
            if ($rule === null || !in_array($key, $allowed, true)) {
                continue;
            }
            $field = $path . '.' . $key;
            switch ($rule[0]) {
                case 'enum':
                    $this->enum($value, $field, $rule[1]);
                    break;
                case 'number':
                    $this->number($value, $field, $rule[1], $rule[2]);
                    break;
                case 'bool':
                    $this->bool($value, $field);
                    break;
                case 'color':
                    $this->color($value, $field);
                    break;
                case 'border':
                    if (!is_array($value)) {
                        $this->error($field, 'border must be an object.');
                        break;
                    }
                    $this->allowKeys($value, $field, ['width_px', 'color', 'style']);
                    isset($value['width_px']) && $this->number($value['width_px'], $field . '.width_px', 0, 10);
                    isset($value['color']) && $this->color($value['color'], $field . '.color');
                    isset($value['style']) && $this->enum($value['style'], $field . '.style', ['solid', 'dashed', 'dotted', 'double']);
                    break;
            }
        }
    }

    // ------------------------------------------------------------------
    // Primitive checks
    // ------------------------------------------------------------------

    /**
     * Text that may contain placeholders and the inline markers **bold** and
     * __underline__. HTML is never allowed (it would be escaped anyway; this
     * gives the editor a clear message instead of a surprising output).
     *
     * @param mixed $value
     */
    private function text($value, string $field, int $maxLength, bool $required, bool $allowPlaceholders = false): void
    {
        if (!is_string($value)) {
            if ($required || $value !== null) {
                $this->error($field, 'must be a string.');
            }

            return;
        }
        if ($required && trim($value) === '') {
            $this->error($field, 'is required.');

            return;
        }
        if (mb_strlen($value) > $maxLength) {
            $this->error($field, sprintf('must be at most %d characters.', $maxLength));
        }
        if (preg_match('/<\s*[A-Za-z!\/?]/', $value) || stripos($value, 'javascript:') !== false) {
            $this->error($field, 'HTML tags and scripts are not allowed. Use plain text, **bold** and __underline__.');
        }

        $withoutPlaceholders = preg_replace(self::PLACEHOLDER_PATTERN, '', $value);
        if (strpos((string) $withoutPlaceholders, '{{') !== false || strpos((string) $withoutPlaceholders, '}}') !== false) {
            $this->error($field, 'contains a malformed placeholder. Use {{group.key}} or {{group.key|filter}}.');
        }

        if (!preg_match_all(self::PLACEHOLDER_PATTERN, $value, $matches, PREG_SET_ORDER)) {
            return;
        }
        if (!$allowPlaceholders) {
            $this->error($field, 'placeholders are not allowed here.');

            return;
        }
        foreach ($matches as $match) {
            $key = $match[1] . '.' . $match[2];
            $type = $this->placeholderTypes[$key] ?? null;
            if ($type === null) {
                $this->error($field, sprintf('{{%s}} is not available for this certificate type.', $key));
                continue;
            }
            if ($type === 'image') {
                $this->error($field, sprintf('{{%s}} is an image - use an image element instead.', $key));
                continue;
            }
            $this->placeholders[] = $key;
            $this->validateFilters(trim($match[3]), $field, $key);
        }
    }

    private function validateFilters(string $chain, string $field, string $key): void
    {
        if ($chain === '') {
            return;
        }
        foreach (array_filter(array_map('trim', explode('|', $chain))) as $filter) {
            [$name, $argument] = array_pad(explode(':', $filter, 2), 2, null);
            if (!in_array($name, self::FILTERS, true)) {
                $this->error($field, sprintf('Unknown filter "%s" on {{%s}}. Allowed: %s.', $name, $key, implode(', ', self::FILTERS)));
                continue;
            }
            if ($name === 'date' && $argument !== null && !preg_match('#^[dDjlSFMmnYy/\-., ]{1,20}$#', $argument)) {
                $this->error($field, sprintf('Invalid date format "%s" on {{%s}}. Use d, j, D, l, S, F, M, m, n, Y, y and / - . , space.', $argument, $key));
            }
            if ($name === 'default' && ($argument === null || mb_strlen($argument) > 60)) {
                $this->error($field, sprintf('default filter on {{%s}} needs a text of at most 60 characters.', $key));
            }
        }
    }

    /**
     * @param mixed $value
     */
    private function number($value, string $field, float $min, float $max): bool
    {
        if (!is_int($value) && !is_float($value)) {
            $this->error($field, sprintf('must be a number between %s and %s.', $min, $max));

            return false;
        }
        if ($value < $min || $value > $max) {
            $this->error($field, sprintf('must be between %s and %s.', $min, $max));

            return false;
        }

        return true;
    }

    /**
     * @param mixed        $value
     * @param list<string> $allowed
     */
    private function enum($value, string $field, array $allowed): void
    {
        if (!in_array($value, $allowed, true)) {
            $this->error($field, 'must be one of: ' . implode(', ', $allowed) . '.');
        }
    }

    /**
     * @param mixed $value
     */
    private function bool($value, string $field): void
    {
        if (!is_bool($value)) {
            $this->error($field, 'must be true or false.');
        }
    }

    /**
     * @param mixed $value
     */
    private function color($value, string $field): void
    {
        if (!is_string($value) || !preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
            $this->error($field, 'must be a hex colour like #1f3a68.');
        }
    }

    /**
     * @param mixed $value
     */
    private function assetId($value, string $field): void
    {
        if (!is_int($value) || $value <= 0) {
            $this->error($field, 'must be the id of an uploaded certificate asset.');

            return;
        }
        $this->assetIds[] = $value;
    }

    /**
     * @param array<string,mixed> $data
     * @param list<string>        $allowed
     */
    private function allowKeys(array $data, string $path, array $allowed): void
    {
        foreach (array_keys($data) as $key) {
            if (!in_array($key, $allowed, true)) {
                $this->error($path . '.' . $key, 'Unknown property.');
            }
        }
    }

    private function error(string $field, string $message): void
    {
        $this->errors[] = ['field' => $field, 'message' => $message];
    }
}
