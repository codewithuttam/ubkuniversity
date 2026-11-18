<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/ReportCardDesignerException.php';

/**
 * Report Card Studio template storage (create / list / fetch / save /
 * delete / duplicate). Docs: docs/api/REPORT_CARD_DESIGNER_TEMPLATE_API.md
 *
 * The designer owns the template object's structure: it is stored whole in
 * layout_json and handed back unchanged. Only the fields that are copied
 * into real columns (name, page size, colours, font, status, ...) are
 * validated. Templates are kept as stdClass trees, not arrays, so empty
 * JSON objects ({}) survive the round trip instead of turning into [].
 */
class ReportCardDesignerTemplateService
{
    public const MIGRATION_FILE = 'database/report_card_designer_templates.sql';

    private const MAX_PAGE_PIXELS = 20000;
    private const ORIENTATIONS = ['portrait', 'landscape'];
    private const STATUSES = ['active', 'inactive'];
    private const COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    // A4 at 300 dpi, the designer's default page.
    private const A4_WIDTH = 2480;
    private const A4_HEIGHT = 3508;

    /**
     * Template-object path of each validated column, used as the error key
     * when the column came from a PUT body.
     */
    private const TEMPLATE_PATHS = [
        'template_name'  => 'name',
        'description'    => 'description',
        'grading_system' => 'gradingSystemLabel',
        'page_width'     => 'page.width',
        'page_height'    => 'page.height',
        'orientation'    => 'page.orientation',
        'primary_color'  => 'theme.primaryColor',
        'accent_color'   => 'theme.accentColor',
        'font_family'    => 'theme.fontFamily',
        'status'         => 'status',
    ];

    /** @var ReportCardDesignerTemplateModel */
    private $model;

    public function __construct()
    {
        $ci = get_instance();
        $ci->load->model('reportcard/ReportCardDesignerTemplateModel', 'ReportCardDesignerTemplateModel');
        $this->model = $ci->ReportCardDesignerTemplateModel;
    }

    public function assertInstalled(): void
    {
        if (!$this->model->isInstalled()) {
            throw new ReportCardDesignerException(503, 'Report card template designer is not set up for this school yet. Run ' . self::MIGRATION_FILE . ' on this school\'s database.', ['code' => 'NOT_INSTALLED']);
        }
    }

    /**
     * @param array{status?:string,search?:string} $filters
     * @return list<array<string,mixed>>
     */
    public function listTemplates(int $branchId, array $filters): array
    {
        if (isset($filters['status']) && !in_array($filters['status'], self::STATUSES, true)) {
            throw ReportCardDesignerException::validation(['status' => 'Status must be active or inactive.']);
        }

        return array_map(static fn (array $row): array => [
            'id'          => $row['template_uuid'],
            'name'        => $row['template_name'],
            'description' => (string) ($row['description'] ?? ''),
            'status'      => $row['status'],
            'page'        => [
                'width'       => (int) $row['page_width'],
                'height'      => (int) $row['page_height'],
                'orientation' => $row['orientation'],
            ],
            'version'     => (int) $row['version'],
            'updated_at'  => self::isoDate($row['updated_at']),
        ], $this->model->listSummaries($branchId, $filters));
    }

    /**
     * @return array{template:stdClass,updated_at:string,version:int}
     */
    public function getTemplate(int $branchId, string $uuid): array
    {
        return $this->present($this->findOrFail($branchId, $uuid));
    }

    /**
     * @param array{id:int,type:string,branch_id:int} $user
     * @param array<string,mixed>                      $input POST body (snake_case fields)
     */
    public function createTemplate(array $user, array $input): string
    {
        $columns = [
            'template_name'  => $input['template_name'] ?? null,
            'description'    => $input['description'] ?? null,
            'grading_system' => $input['grading_system'] ?? null,
            'page_width'     => $input['page_width'] ?? null,
            'page_height'    => $input['page_height'] ?? null,
            'orientation'    => $input['orientation'] ?? 'portrait',
            'primary_color'  => $input['primary_color'] ?? null,
            'accent_color'   => $input['accent_color'] ?? null,
            'font_family'    => $input['font_family'] ?? null,
            'status'         => $input['status'] ?? 'active',
        ];
        $errors = $this->validateColumns($columns);
        if ($errors !== []) {
            throw ReportCardDesignerException::validation($errors);
        }
        $columns = $this->normalizeColumns($columns);
        if ($this->model->nameExists($user['branch_id'], $columns['template_name'])) {
            throw ReportCardDesignerException::nameTaken();
        }

        $uuid = self::uuid4();
        $now = date('Y-m-d H:i:s');
        $this->model->create($columns + [
            'template_uuid'   => $uuid,
            'fk_branch_id'    => $user['branch_id'],
            'layout_json'     => self::encode($this->initialTemplate($uuid, $columns)),
            'version'         => 1,
            'created_by_id'   => $user['id'],
            'created_by_type' => $user['type'],
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        return $uuid;
    }

    /**
     * Saves the designer's full template object. Optional optimistic locking:
     * send "version" (exact match required) or "updated_at" (rejected when
     * the stored copy is newer) alongside the template fields.
     *
     * @param array{id:int,type:string,branch_id:int} $user
     * @param stdClass                                 $template the PUT body, decoded as objects
     * @return array{template:stdClass,updated_at:string,version:int}
     */
    public function updateTemplate(array $user, string $uuid, stdClass $template): array
    {
        $row = $this->findOrFail($user['branch_id'], $uuid);
        $expectedVersion = $this->expectedVersion($row, $template);

        $columns = $this->columnsFromTemplate($template);
        $errors = $this->validateColumns($columns, self::TEMPLATE_PATHS) + $this->validateStructure($template);
        if ($errors !== []) {
            throw ReportCardDesignerException::validation($errors);
        }
        $columns = $this->normalizeColumns($columns);
        if ($this->model->nameExists($user['branch_id'], $columns['template_name'], $uuid)) {
            throw ReportCardDesignerException::nameTaken();
        }

        // Concurrency hints are request metadata, not part of the template.
        unset($template->version, $template->updated_at);
        $template->id = $uuid;
        $template->templateId = $uuid;

        $saved = $this->model->update($uuid, $user['branch_id'], $columns + [
            'layout_json'     => self::encode($template),
            'updated_by_id'   => $user['id'],
            'updated_by_type' => $user['type'],
            'updated_at'      => date('Y-m-d H:i:s'),
        ], $expectedVersion);

        if (!$saved) {
            // Deleted or saved by someone else between the read and the write.
            throw $this->conflict($this->findOrFail($user['branch_id'], $uuid));
        }

        return $this->present($this->findOrFail($user['branch_id'], $uuid));
    }

    /**
     * @param array{id:int,type:string,branch_id:int} $user
     */
    public function deleteTemplate(array $user, string $uuid): void
    {
        if (!$this->model->softDelete($uuid, $user['branch_id'], $user['id'])) {
            throw ReportCardDesignerException::notFound();
        }
    }

    /**
     * @param array{id:int,type:string,branch_id:int} $user
     * @param array<string,mixed>                      $input {template_name?}
     */
    public function duplicateTemplate(array $user, string $uuid, array $input): string
    {
        $source = $this->findOrFail($user['branch_id'], $uuid);

        $name = $input['template_name'] ?? null;
        if ($name === null || (is_string($name) && trim($name) === '')) {
            $name = mb_substr($source['template_name'], 0, 143) . ' (Copy)';
        }
        $error = $this->nameError($name);
        if ($error !== null) {
            throw ReportCardDesignerException::validation(['template_name' => $error]);
        }
        $name = trim($name);
        if ($this->model->nameExists($user['branch_id'], $name)) {
            throw ReportCardDesignerException::nameTaken();
        }

        $newUuid = self::uuid4();
        $template = self::decode($source['layout_json']);
        $template->id = $newUuid;
        $template->templateId = $newUuid;
        $template->name = $name;

        $now = date('Y-m-d H:i:s');
        $this->model->create([
            'template_uuid'   => $newUuid,
            'fk_branch_id'    => $user['branch_id'],
            'template_name'   => $name,
            'description'     => $source['description'],
            'grading_system'  => $source['grading_system'],
            'page_width'      => (int) $source['page_width'],
            'page_height'     => (int) $source['page_height'],
            'orientation'     => $source['orientation'],
            'primary_color'   => $source['primary_color'],
            'accent_color'    => $source['accent_color'],
            'font_family'     => $source['font_family'],
            'status'          => $source['status'],
            'layout_json'     => self::encode($template),
            'version'         => 1,
            'created_by_id'   => $user['id'],
            'created_by_type' => $user['type'],
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        return $newUuid;
    }

    public static function isValidUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /**
     * @return array<string,mixed>
     */
    private function findOrFail(int $branchId, string $uuid): array
    {
        $row = self::isValidUuid($uuid) ? $this->model->find(strtolower($uuid), $branchId) : null;
        if ($row === null) {
            throw ReportCardDesignerException::notFound();
        }

        return $row;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{template:stdClass,updated_at:string,version:int}
     */
    private function present(array $row): array
    {
        return [
            'template'   => self::decode($row['layout_json']),
            'updated_at' => self::isoDate($row['updated_at']),
            'version'    => (int) $row['version'],
        ];
    }

    /**
     * @param array<string,mixed> $row
     */
    private function conflict(array $row): ReportCardDesignerException
    {
        return new ReportCardDesignerException(409, 'This template was changed by someone else. Reload it before saving.', [
            'code'       => 'VERSION_CONFLICT',
            'updated_at' => self::isoDate($row['updated_at']),
            'version'    => (int) $row['version'],
        ]);
    }

    /**
     * Version the stored row must still have for the save to succeed, or
     * null when the client sent no concurrency hint (last write wins).
     *
     * @param array<string,mixed> $row
     */
    private function expectedVersion(array $row, stdClass $template): ?int
    {
        $stored = (int) $row['version'];

        if (isset($template->version)) {
            if (!is_int($template->version) && !(is_string($template->version) && ctype_digit($template->version))) {
                throw ReportCardDesignerException::validation(['version' => 'Version must be a whole number.']);
            }
            if ((int) $template->version !== $stored) {
                throw $this->conflict($row);
            }

            return $stored;
        }

        if (isset($template->updated_at)) {
            $sent = is_string($template->updated_at) ? strtotime($template->updated_at) : false;
            if ($sent === false) {
                throw ReportCardDesignerException::validation(['updated_at' => 'updated_at must be an ISO-8601 date-time.']);
            }
            if (strtotime((string) $row['updated_at']) > $sent) {
                throw $this->conflict($row);
            }

            return $stored;
        }

        return null;
    }

    /**
     * @return array<string,mixed>
     */
    private function columnsFromTemplate(stdClass $template): array
    {
        $page = isset($template->page) && is_object($template->page) ? $template->page : new stdClass();
        $theme = isset($template->theme) && is_object($template->theme) ? $template->theme : new stdClass();

        return [
            'template_name'  => $template->name ?? null,
            'description'    => $template->description ?? null,
            'grading_system' => $template->gradingSystemLabel ?? null,
            'page_width'     => $page->width ?? null,
            'page_height'    => $page->height ?? null,
            'orientation'    => $page->orientation ?? 'portrait',
            'primary_color'  => $theme->primaryColor ?? null,
            'accent_color'   => $theme->accentColor ?? null,
            'font_family'    => $theme->fontFamily ?? null,
            'status'         => $template->status ?? 'active',
        ];
    }

    /**
     * Shape checks on the parts of the template object the server relies on.
     * Everything else (element types, table configs, ...) is the designer's.
     *
     * @return array<string,string>
     */
    private function validateStructure(stdClass $template): array
    {
        $errors = [];
        foreach (['page', 'theme'] as $key) {
            if (!isset($template->{$key}) || !is_object($template->{$key})) {
                $errors[$key] = ucfirst($key) . ' must be an object.';
            }
        }
        if (isset($template->elements) && !is_array($template->elements)) {
            $errors['elements'] = 'Elements must be an array.';
        }
        if (isset($template->signatures) && !is_array($template->signatures)) {
            $errors['signatures'] = 'Signatures must be an array.';
        }
        foreach (['tableConfigs', 'tableSchemas'] as $key) {
            if (isset($template->{$key}) && !is_object($template->{$key})) {
                $errors[$key] = $key . ' must be an object.';
            }
        }
        if (isset($template->pageCount) && (!is_int($template->pageCount) || $template->pageCount < 1)) {
            $errors['pageCount'] = 'Page count must be a whole number of at least 1.';
        }

        return $errors;
    }

    /**
     * @param array<string,mixed>   $c
     * @param array<string,string>  $keys error key per column (defaults to the column name)
     * @return array<string,string>
     */
    private function validateColumns(array $c, array $keys = []): array
    {
        $errors = [];
        $add = static function (string $column, string $message) use (&$errors, $keys): void {
            $errors[$keys[$column] ?? $column] = $message;
        };

        $nameError = $this->nameError($c['template_name']);
        if ($nameError !== null) {
            $add('template_name', $nameError);
        }
        if ($c['description'] !== null && !is_string($c['description'])) {
            $add('description', 'Description must be text.');
        } elseif (is_string($c['description']) && mb_strlen($c['description']) > 5000) {
            $add('description', 'Description must be at most 5000 characters.');
        }
        if ($c['grading_system'] !== null && (!is_string($c['grading_system']) || mb_strlen($c['grading_system']) > 100)) {
            $add('grading_system', 'Grading system must be text of at most 100 characters.');
        }
        foreach (['page_width' => 'Page width', 'page_height' => 'Page height'] as $column => $label) {
            $value = $c[$column];
            if (!(is_int($value) || is_float($value)) || $value <= 0 || $value > self::MAX_PAGE_PIXELS) {
                $add($column, $label . ' must be a positive number (at most ' . self::MAX_PAGE_PIXELS . ').');
            }
        }
        if (!in_array($c['orientation'], self::ORIENTATIONS, true)) {
            $add('orientation', 'Orientation must be portrait or landscape.');
        }
        if (!in_array($c['status'], self::STATUSES, true)) {
            $add('status', 'Status must be active or inactive.');
        }
        foreach (['primary_color' => 'Primary color', 'accent_color' => 'Accent color'] as $column => $label) {
            if (!is_string($c[$column]) || preg_match(self::COLOR_PATTERN, $c[$column]) !== 1) {
                $add($column, $label . ' must be a hex color like #1d4ed8.');
            }
        }
        if (!is_string($c['font_family']) || trim($c['font_family']) === '') {
            $add('font_family', 'Font is required.');
        } elseif (mb_strlen($c['font_family']) > 100) {
            $add('font_family', 'Font must be at most 100 characters.');
        }

        return $errors;
    }

    /**
     * @param mixed $name
     */
    private function nameError($name): ?string
    {
        if (!is_string($name) || trim($name) === '') {
            return 'Template name is required.';
        }
        if (mb_strlen(trim($name)) > 150) {
            return 'Template name must be at most 150 characters.';
        }

        return null;
    }

    /**
     * Column values ready for the database (call after validateColumns()).
     *
     * @param array<string,mixed> $c
     * @return array<string,mixed>
     */
    private function normalizeColumns(array $c): array
    {
        $c['template_name'] = trim($c['template_name']);
        $c['description'] = $c['description'] === null ? null : trim($c['description']);
        $c['grading_system'] = $c['grading_system'] === null || trim($c['grading_system']) === '' ? null : trim($c['grading_system']);
        $c['page_width'] = (int) round($c['page_width']);
        $c['page_height'] = (int) round($c['page_height']);
        $c['primary_color'] = strtolower($c['primary_color']);
        $c['accent_color'] = strtolower($c['accent_color']);
        $c['font_family'] = trim($c['font_family']);

        return $c;
    }

    /**
     * Template object for a freshly created (not yet designed) template, so
     * GET returns the full §5 shape before the first designer save.
     *
     * @param array<string,mixed> $c normalized columns
     */
    private function initialTemplate(string $uuid, array $c): stdClass
    {
        $grading = $c['grading_system'] ?? 'Custom';
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($grading)), '-');
        $isA4 = ($c['page_width'] === self::A4_WIDTH && $c['page_height'] === self::A4_HEIGHT)
            || ($c['page_width'] === self::A4_HEIGHT && $c['page_height'] === self::A4_WIDTH);

        return (object) [
            'id'                 => $uuid,
            'templateId'         => $uuid,
            'name'               => $c['template_name'],
            'description'        => (string) $c['description'],
            'status'             => $c['status'],
            'gradingSystemId'    => 'grading-' . ($slug !== '' ? $slug : 'custom'),
            'gradingSystemLabel' => $grading,
            'page'               => (object) [
                'width'       => $c['page_width'],
                'height'      => $c['page_height'],
                'orientation' => $c['orientation'],
                'reportSize'  => $isA4 ? 'A4' : 'Custom',
                'dpi'         => 300,
            ],
            'theme'              => (object) [
                'primaryColor'   => $c['primary_color'],
                'accentColor'    => $c['accent_color'],
                'textColor'      => '#1f2937',
                'mutedColor'     => '#6b7280',
                'borderColor'    => $c['primary_color'],
                'watermarkColor' => 'rgba(30,64,175,0.08)',
                'fontFamily'     => $c['font_family'],
                'borderStyle'    => 'solid',
            ],
            'tableSchemas'       => (object) [
                'subjectTable' => (object) ['rowHeight' => 58, 'headerHeight' => 68, 'fontSize' => 24],
            ],
            'tableConfigs'       => new stdClass(),
            'signatures'         => [],
            'pageCount'          => 1,
            'elements'           => [],
        ];
    }

    private static function encode(stdClass $template): string
    {
        return json_encode($template, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function decode(string $json): stdClass
    {
        $template = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!$template instanceof stdClass) {
            throw new UnexpectedValueException('Stored layout_json is not a JSON object.');
        }

        return $template;
    }

    private static function isoDate(string $mysqlDate): string
    {
        return date('c', (int) strtotime($mysqlDate));
    }

    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
