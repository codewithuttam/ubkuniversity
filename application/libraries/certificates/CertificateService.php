<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/CertificateException.php';
require_once __DIR__ . '/CertificatePlaceholderCatalog.php';
require_once __DIR__ . '/CertificateTemplateValidator.php';
require_once __DIR__ . '/CertificateValueFormatter.php';
require_once __DIR__ . '/CertificateTemplateRenderer.php';
require_once __DIR__ . '/CertificateNumberFormatter.php';
require_once __DIR__ . '/CertificateWorkflow.php';
require_once __DIR__ . '/CertificateSettingsService.php';
require_once __DIR__ . '/CertificateDataProvider.php';
require_once __DIR__ . '/CertificatePdfService.php';

/**
 * The one certificate engine shared by every certificate type. Type
 * specific behaviour comes only from data: the certificate_types row
 * (data sources, field definitions, validation rules, prefix, approval) and
 * the branch settings - there is no per-type code path.
 *
 * $user (built by CertificateBaseController from the validated JWT):
 *   ['id' => int, 'type' => 'admin'|'staff', 'role_id' => ?int, 'branch_id' => int,
 *    'session_id' => int, 'ip' => ?string, 'user_agent' => ?string]
 */
class CertificateService
{
    public const MIGRATION_DIR = 'database/migrations/certificates';

    private CertificateModel $model;
    private CertificateDataProvider $provider;
    private CertificatePdfService $pdf;
    private CertificateSettingsService $settingsService;
    private CertificateTemplateValidator $validator;
    private CertificateTemplateRenderer $renderer;
    /** @var array<string,mixed> */
    private array $config;
    private string $schema;
    /** @var array<int,array<string,mixed>> */
    private array $settingsCache = [];

    /**
     * @param array<string,mixed> $config application/config/certificates.php items + 'public_root', 'api_base_url'
     */
    public function __construct(CertificateModel $model, CertificateDataProvider $provider, CertificatePdfService $pdf, array $config, string $schema)
    {
        $this->model = $model;
        $this->provider = $provider;
        $this->pdf = $pdf;
        $this->config = $config;
        $this->schema = $schema;
        $this->settingsService = new CertificateSettingsService();
        $this->validator = new CertificateTemplateValidator();
        $this->renderer = new CertificateTemplateRenderer();
    }

    // ==================================================================
    // Installation / status / permissions
    // ==================================================================

    /**
     * @return array{installed:bool,applied_versions:list<string>,missing_versions:list<string>}
     */
    public function installation(string $migrationDir): array
    {
        $expected = [];
        foreach (glob(rtrim($migrationDir, '/\\') . '/[0-9][0-9][0-9]_*.php') ?: [] as $file) {
            $expected[] = substr(basename($file), 0, 3);
        }
        $applied = $this->model->appliedMigrationVersions();
        $missing = array_values(array_diff($expected, $applied));

        return ['installed' => $expected !== [] && $missing === [], 'applied_versions' => $applied, 'missing_versions' => $missing];
    }

    public function assertInstalled(string $migrationDir): void
    {
        $state = $this->installation($migrationDir);
        if (!$state['installed']) {
            throw new CertificateException(
                503,
                'Certificate Management is not installed for this school yet. An administrator must run the certificate database migration.',
                'CERTIFICATE_MODULE_NOT_INSTALLED',
                [['field' => null, 'message' => 'Pending migration versions: ' . (implode(', ', $state['missing_versions']) ?: 'all')]]
            );
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function settings(int $branchID): array
    {
        if (!isset($this->settingsCache[$branchID])) {
            $row = $this->model->getSettings($branchID);
            $this->settingsCache[$branchID] = $this->settingsService->merge($row !== null ? $this->json($row['settings']) : null);
        }

        return $this->settingsCache[$branchID];
    }

    public function authorize(array $user, string $action): void
    {
        if (!$this->settingsService->can($this->settings($user['branch_id']), $user, $action)) {
            throw CertificateException::forbidden(sprintf('You do not have the "%s" certificate permission.', $action));
        }
    }

    public function assertEnabled(array $user): void
    {
        if (!$this->settings($user['branch_id'])['enabled']) {
            throw new CertificateException(423, 'Certificate Management is disabled for this school. Enable it in certificate settings.', 'CERTIFICATE_MODULE_DISABLED');
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function status(array $user, string $migrationDir): array
    {
        $installation = $this->installation($migrationDir);
        $permissions = [];
        $enabled = false;
        if ($installation['installed']) {
            $settings = $this->settings($user['branch_id']);
            $enabled = (bool) $settings['enabled'];
            foreach (CertificateSettingsService::ACTIONS as $action) {
                $permissions[$action] = $this->settingsService->can($settings, $user, $action);
            }
        }

        return [
            'installed'        => $installation['installed'],
            'enabled'          => $enabled,
            'missing_versions' => $installation['missing_versions'],
            'user'             => ['id' => $user['id'], 'type' => $user['type'], 'role_id' => $user['role_id']],
            'permissions'      => $permissions,
        ];
    }

    // ==================================================================
    // Certificate types
    // ==================================================================

    /**
     * @return list<array<string,mixed>>
     */
    public function listTypes(array $user, array $filters): array
    {
        $settings = $this->settings($user['branch_id']);
        $out = [];
        foreach ($this->model->listTypes($user['branch_id'], array_intersect_key($filters, array_flip(['category', 'entity_type']))) as $row) {
            $type = $this->presentType($row, $settings);
            if (isset($filters['enabled']) && $filters['enabled'] !== '' && $type['enabled'] !== filter_var($filters['enabled'], FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            $out[] = $type;
        }

        return $out;
    }

    /**
     * @return array<string,mixed>
     */
    public function getType(array $user, int $id): array
    {
        $type = $this->presentType($this->requireType($user['branch_id'], $id), $this->settings($user['branch_id']));
        $type['placeholders'] = CertificatePlaceholderCatalog::describe($type['placeholder_groups'], $type['field_definitions'], $this->institutionLabels($user['branch_id']));

        return $type;
    }

    /**
     * Custom (branch-owned) certificate type.
     *
     * @return array<string,mixed>
     */
    public function createType(array $user, array $input): array
    {
        $row = $this->validateTypeInput($input, null, $user['branch_id']);
        $row += ['fk_branchID' => $user['branch_id'], 'is_system' => 0, 'created_by' => $user['id']];
        $id = $this->model->insertType($row);
        if ($id === false) {
            throw CertificateException::conflict('A certificate type with this code already exists.', 'DUPLICATE_TYPE_CODE');
        }
        $this->audit($user, 'type', $id, null, 'type_created', ['code' => $row['code']]);

        return $this->getType($user, $id);
    }

    /**
     * @return array<string,mixed>
     */
    public function updateType(array $user, int $id, array $input): array
    {
        $type = $this->requireType($user['branch_id'], $id);
        if ((int) $type['is_system'] === 1 || (int) $type['fk_branchID'] !== $user['branch_id']) {
            throw new CertificateException(403, 'System certificate types cannot be edited. Use settings.types to enable/disable them or change their prefix and approval.', 'SYSTEM_TYPE_READ_ONLY');
        }
        $row = $this->validateTypeInput($input, $type, $user['branch_id']);
        $this->model->updateType($user['branch_id'], $id, $row);
        $this->audit($user, 'type', $id, null, 'type_updated', ['fields' => array_keys($row)]);

        return $this->getType($user, $id);
    }

    /**
     * @param array<string,mixed>      $input
     * @param array<string,mixed>|null $existing
     * @return array<string,mixed>
     */
    private function validateTypeInput(array $input, ?array $existing, int $branchID): array
    {
        $errors = [];
        $allowed = ['code', 'name', 'category', 'entity_type', 'description', 'data_sources', 'field_definitions', 'validation_rules', 'number_prefix', 'requires_approval', 'sort_order', 'status'];
        foreach (array_keys($input) as $key) {
            if (!in_array($key, $allowed, true)) {
                $errors[] = ['field' => $key, 'message' => 'Unknown property.'];
            }
        }
        $value = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($existing === null ? null : $existing[$key]);

        $code = (string) $value('code');
        if (!preg_match('/^[A-Z][A-Z0-9_]{1,49}$/', $code)) {
            $errors[] = ['field' => 'code', 'message' => 'code must be 2-50 upper-case letters, digits or _ and start with a letter.'];
        } elseif ($this->model->typeCodeExists($branchID, $code, $existing === null ? null : (int) $existing['id'])) {
            $errors[] = ['field' => 'code', 'message' => 'code is already used by another certificate type.'];
        }
        $name = trim((string) $value('name'));
        if ($name === '' || mb_strlen($name) > 150) {
            $errors[] = ['field' => 'name', 'message' => 'name is required (max 150 characters).'];
        }
        $category = (string) $value('category');
        if (!in_array($category, ['student', 'fee', 'academic', 'staff'], true)) {
            $errors[] = ['field' => 'category', 'message' => 'category must be student, fee, academic or staff.'];
        }
        $entityType = (string) $value('entity_type');
        if (!in_array($entityType, ['student', 'staff'], true)) {
            $errors[] = ['field' => 'entity_type', 'message' => 'entity_type must be student or staff.'];
        }
        $description = $value('description');
        if ($description !== null && (!is_string($description) || mb_strlen($description) > 500)) {
            $errors[] = ['field' => 'description', 'message' => 'description must be text of at most 500 characters.'];
        }

        $sources = $this->arrayValue($value('data_sources'));
        $validSources = $entityType === 'staff' ? ['school', 'certificate', 'session', 'staff'] : ['school', 'certificate', 'session', 'student', 'attendance', 'fees', 'library'];
        if (!is_array($sources) || !array_is_list($sources) || array_diff($sources, $validSources) !== []) {
            $errors[] = ['field' => 'data_sources', 'message' => 'data_sources must be a list from: ' . implode(', ', $validSources) . '.'];
            $sources = [];
        }

        $fields = $this->arrayValue($value('field_definitions')) ?? [];
        foreach ($this->validateFieldDefinitions($fields) as $error) {
            $errors[] = $error;
        }

        $rules = $this->arrayValue($value('validation_rules')) ?? ['dues_check' => 'none', 'single_active_per_entity' => false];
        if (!is_array($rules) || array_diff(array_keys($rules), ['dues_check', 'single_active_per_entity']) !== []
            || !in_array($rules['dues_check'] ?? 'none', ['none', 'fees', 'fees_and_library'], true)
            || !is_bool($rules['single_active_per_entity'] ?? false)) {
            $errors[] = ['field' => 'validation_rules', 'message' => 'validation_rules allows {"dues_check": "none|fees|fees_and_library", "single_active_per_entity": true|false}.'];
        }
        if ($entityType === 'staff' && ($rules['dues_check'] ?? 'none') !== 'none') {
            $errors[] = ['field' => 'validation_rules.dues_check', 'message' => 'dues checks apply to student certificates only.'];
        }

        $prefix = (string) $value('number_prefix');
        if (!preg_match('/^[A-Za-z0-9\-\/]{1,20}$/', $prefix)) {
            $errors[] = ['field' => 'number_prefix', 'message' => 'number_prefix may contain letters, digits, - and / (max 20).'];
        }
        $requiresApproval = $value('requires_approval') ?? true;
        if (!is_bool($requiresApproval) && !in_array($requiresApproval, [0, 1, '0', '1'], true)) {
            $errors[] = ['field' => 'requires_approval', 'message' => 'requires_approval must be true or false.'];
        }
        $sortOrder = $value('sort_order') ?? 500;
        if (!is_numeric($sortOrder) || (int) $sortOrder < 0 || (int) $sortOrder > 65535) {
            $errors[] = ['field' => 'sort_order', 'message' => 'sort_order must be 0-65535.'];
        }
        $status = $value('status') ?? 'active';
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors[] = ['field' => 'status', 'message' => 'status must be active or inactive.'];
        }

        if ($errors !== []) {
            throw CertificateException::validation($errors);
        }

        return [
            'code'              => $code,
            'name'              => $name,
            'category'          => $category,
            'entity_type'       => $entityType,
            'description'       => $description,
            'data_sources'      => json_encode(array_values(array_unique($sources))),
            'field_definitions' => json_encode(array_values($fields)),
            'validation_rules'  => json_encode(['dues_check' => $rules['dues_check'] ?? 'none', 'single_active_per_entity' => (bool) ($rules['single_active_per_entity'] ?? false)]),
            'number_prefix'     => $prefix,
            'requires_approval' => (int) (bool) $requiresApproval,
            'sort_order'        => (int) $sortOrder,
            'status'            => $status,
        ];
    }

    /**
     * @param mixed $fields
     * @return list<array{field:string,message:string}>
     */
    private function validateFieldDefinitions($fields): array
    {
        if (!is_array($fields) || !array_is_list($fields) || count($fields) > 40) {
            return [['field' => 'field_definitions', 'message' => 'field_definitions must be a list of at most 40 fields.']];
        }
        $errors = [];
        $keys = [];
        foreach ($fields as $index => $field) {
            $path = sprintf('field_definitions[%d]', $index);
            if (!is_array($field)) {
                $errors[] = ['field' => $path, 'message' => 'must be an object.'];
                continue;
            }
            foreach (array_keys($field) as $key) {
                if (!in_array($key, ['key', 'label', 'type', 'required', 'max_length', 'min', 'max', 'options', 'default'], true)) {
                    $errors[] = ['field' => $path . '.' . $key, 'message' => 'Unknown property.'];
                }
            }
            $key = $field['key'] ?? null;
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) || in_array($key, $keys, true)) {
                $errors[] = ['field' => $path . '.key', 'message' => 'key must be unique snake_case (max 40).'];
            }
            $keys[] = $key;
            if (!is_string($field['label'] ?? null) || trim($field['label']) === '' || mb_strlen($field['label']) > 100) {
                $errors[] = ['field' => $path . '.label', 'message' => 'label is required (max 100).'];
            }
            $type = $field['type'] ?? null;
            if (!in_array($type, ['text', 'textarea', 'date', 'number', 'select', 'boolean'], true)) {
                $errors[] = ['field' => $path . '.type', 'message' => 'type must be text, textarea, date, number, select or boolean.'];
            }
            if (isset($field['required']) && !is_bool($field['required'])) {
                $errors[] = ['field' => $path . '.required', 'message' => 'required must be true or false.'];
            }
            if (isset($field['max_length']) && (!is_int($field['max_length']) || $field['max_length'] < 1 || $field['max_length'] > 2000)) {
                $errors[] = ['field' => $path . '.max_length', 'message' => 'max_length must be 1-2000.'];
            }
            foreach (['min', 'max'] as $bound) {
                if (isset($field[$bound]) && !is_int($field[$bound]) && !is_float($field[$bound])) {
                    $errors[] = ['field' => $path . '.' . $bound, 'message' => $bound . ' must be a number.'];
                }
            }
            if ($type === 'select') {
                $options = $field['options'] ?? null;
                if (!is_array($options) || !array_is_list($options) || $options === [] || count($options) > 50
                    || array_filter($options, static fn ($option) => !is_string($option) || $option === '' || mb_strlen($option) > 100) !== []) {
                    $errors[] = ['field' => $path . '.options', 'message' => 'select fields need 1-50 text options (max 100 characters each).'];
                }
            }
            if (isset($field['default']) && !is_scalar($field['default'])) {
                $errors[] = ['field' => $path . '.default', 'message' => 'default must be a single value.'];
            }
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $settings
     * @return array<string,mixed>
     */
    private function presentType(array $row, array $settings): array
    {
        $options = $this->settingsService->typeOptions($settings, $row);
        $sources = (array) $this->json($row['data_sources']);

        return [
            'id'                => (int) $row['id'],
            'code'              => $row['code'],
            'name'              => $row['name'],
            'category'          => $row['category'],
            'entity_type'       => $row['entity_type'],
            'description'       => $row['description'],
            'is_system'         => (bool) $row['is_system'],
            'status'            => $row['status'],
            'enabled'           => $options['enabled'],
            'requires_approval' => $options['requires_approval'],
            'number_prefix'     => $options['prefix'],
            'data_sources'      => $sources,
            'placeholder_groups' => CertificatePlaceholderCatalog::allowedGroups($sources, $row['entity_type']),
            'field_definitions' => (array) $this->json($row['field_definitions']),
            'validation_rules'  => (array) $this->json($row['validation_rules']),
            'sort_order'        => (int) $row['sort_order'],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function requireType(int $branchID, int $id): array
    {
        $type = $this->model->getType($branchID, $id);
        if ($type === null) {
            throw CertificateException::notFound('Certificate type');
        }

        return $type;
    }

    /**
     * @return array<string,string>
     */
    private function placeholderTypesFor(array $type): array
    {
        $groups = CertificatePlaceholderCatalog::allowedGroups((array) $this->json($type['data_sources']), $type['entity_type']);

        return CertificatePlaceholderCatalog::placeholderTypes($groups, (array) $this->json($type['field_definitions']));
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function placeholders(array $user, int $typeId): array
    {
        $type = $this->presentType($this->requireType($user['branch_id'], $typeId), $this->settings($user['branch_id']));

        return CertificatePlaceholderCatalog::describe($type['placeholder_groups'], $type['field_definitions'], $this->institutionLabels($user['branch_id']));
    }

    /**
     * Placeholder labels in the institution's own words (unchanged for a
     * school: School, Class, Section, Class & section).
     *
     * @return array<string,string>
     */
    private function institutionLabels(int $branchID): array
    {
        $ci =& get_instance();
        $ci->load->helper('institution');
        $class = institution_term($branchID, 'class');
        $section = institution_term($branchID, 'section');

        return [
            'school'                => institution_term($branchID, 'institution'),
            'student.class'         => $class,
            'student.section'       => $section,
            'student.class_section' => $class . ' & ' . strtolower($section),
        ];
    }

    // ==================================================================
    // Templates
    // ==================================================================

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listTemplates(array $user, array $filters, int $offset, int $limit): array
    {
        $result = $this->model->listTemplates($user['branch_id'], $filters, $offset, $limit);
        $result['rows'] = array_map(fn (array $row): array => $this->castTemplateRow($row), $result['rows']);

        return $result;
    }

    /**
     * @return array<string,mixed>
     */
    public function getTemplate(array $user, int $id): array
    {
        $template = $this->requireTemplate($user['branch_id'], $id);
        $out = $this->castTemplateRow($template);
        $out['config'] = $this->json($template['config']);
        $out['versions'] = $this->model->listTemplateVersions($user['branch_id'], $id);

        return $out;
    }

    /**
     * @return array<string,mixed>
     */
    public function createTemplate(array $user, array $input): array
    {
        $this->rejectUnknown($input, ['certificate_type_id', 'name', 'description', 'config']);
        $type = $this->requireType($user['branch_id'], (int) ($input['certificate_type_id'] ?? 0));
        [$name, $description] = $this->templateMeta($input, null);
        if ($this->model->templateNameExists($user['branch_id'], (int) $type['id'], $name)) {
            throw CertificateException::validation([['field' => 'name', 'message' => 'A template with this name already exists for this certificate type.']]);
        }
        $config = $this->validateTemplateConfig($user['branch_id'], $type, $input['config'] ?? null);

        $id = $this->model->insertTemplate([
            'fk_branchID'             => $user['branch_id'],
            'certificate_type_id'     => (int) $type['id'],
            'name'                    => $name,
            'description'             => $description,
            'config'                  => json_encode($config),
            'page_size'               => strtoupper((string) $config['page']['size']),
            'orientation'             => $config['page']['orientation'],
            'status'                  => 'draft',
            'has_unpublished_changes' => 1,
            'created_by'              => $user['id'],
            'created_by_type'         => $user['type'],
            'updated_by'              => $user['id'],
        ]);
        if ($id === false) {
            throw CertificateException::conflict('A template with this name already exists for this certificate type.', 'DUPLICATE_TEMPLATE_NAME');
        }
        $this->audit($user, 'template', $id, null, 'template_created', ['name' => $name, 'certificate_type' => $type['code']]);

        return $this->getTemplate($user, $id);
    }

    /**
     * @return array<string,mixed>
     */
    public function updateTemplate(array $user, int $id, array $input): array
    {
        $this->rejectUnknown($input, ['name', 'description', 'config', 'is_default', 'status']);
        $template = $this->requireTemplate($user['branch_id'], $id);
        $type = $this->requireType($user['branch_id'], (int) $template['certificate_type_id']);
        $row = [];
        $changes = [];

        if (array_key_exists('name', $input) || array_key_exists('description', $input)) {
            [$name, $description] = $this->templateMeta($input, $template);
            if ($name !== $template['name'] && $this->model->templateNameExists($user['branch_id'], (int) $type['id'], $name, $id)) {
                throw CertificateException::validation([['field' => 'name', 'message' => 'A template with this name already exists for this certificate type.']]);
            }
            $row['name'] = $name;
            $row['description'] = $description;
            $changes[] = 'meta';
        }
        if (array_key_exists('config', $input)) {
            if ($template['status'] === 'archived') {
                throw CertificateException::conflict('Restore the template (status "draft") before editing an archived template.', 'TEMPLATE_ARCHIVED');
            }
            $config = $this->validateTemplateConfig($user['branch_id'], $type, $input['config']);
            $row['config'] = json_encode($config);
            $row['page_size'] = strtoupper((string) $config['page']['size']);
            $row['orientation'] = $config['page']['orientation'];
            $row['has_unpublished_changes'] = 1;
            $changes[] = 'config';
        }
        if (array_key_exists('status', $input)) {
            $status = $input['status'];
            if (!in_array($status, ['archived', 'draft'], true)) {
                throw CertificateException::validation([['field' => 'status', 'message' => 'status can only be set to archived or draft here; use the publish endpoint to publish.']]);
            }
            if ($status === 'draft' && $template['status'] !== 'archived') {
                throw CertificateException::validation([['field' => 'status', 'message' => 'Only an archived template can be restored to draft.']]);
            }
            // A restored template returns to "published" if it has a published version.
            $row['status'] = $status === 'draft' && (int) $template['current_version_no'] > 0 ? 'published' : $status;
            if ($status === 'archived') {
                $row['is_default'] = 0;
            }
            $changes[] = 'status:' . $row['status'];
        }
        if (array_key_exists('is_default', $input)) {
            if (!is_bool($input['is_default'])) {
                throw CertificateException::validation([['field' => 'is_default', 'message' => 'is_default must be true or false.']]);
            }
            if ($input['is_default'] && ($row['status'] ?? $template['status']) !== 'published') {
                throw CertificateException::validation([['field' => 'is_default', 'message' => 'Only a published template can be the default.']]);
            }
            $changes[] = 'default:' . ($input['is_default'] ? 'yes' : 'no');
        }

        $this->model->begin();
        try {
            if (($input['is_default'] ?? null) === true) {
                $this->model->clearDefaultTemplate($user['branch_id'], (int) $type['id']);
                $row['is_default'] = 1;
            } elseif (($input['is_default'] ?? null) === false) {
                $row['is_default'] = 0;
            }
            $row['updated_by'] = $user['id'];
            $this->model->updateTemplate($user['branch_id'], $id, $row);
            $this->model->commit();
        } catch (Throwable $throwable) {
            $this->model->rollback();
            throw $throwable;
        }

        $this->audit($user, 'template', $id, null, 'template_updated', ['changes' => $changes]);

        return $this->getTemplate($user, $id);
    }

    /**
     * @return array<string,mixed>
     */
    public function duplicateTemplate(array $user, int $id, array $input): array
    {
        $this->rejectUnknown($input, ['name']);
        $template = $this->requireTemplate($user['branch_id'], $id);
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            $base = mb_substr($template['name'], 0, 140) . ' (copy)';
            $name = $base;
            for ($i = 2; $this->model->templateNameExists($user['branch_id'], (int) $template['certificate_type_id'], $name) && $i < 100; $i++) {
                $name = $base . ' ' . $i;
            }
        }

        return $this->createTemplate($user, [
            'certificate_type_id' => (int) $template['certificate_type_id'],
            'name'                => $name,
            'description'         => $template['description'],
            'config'              => $this->json($template['config']),
        ]);
    }

    /**
     * Freezes the current draft config as a new immutable version.
     *
     * @return array<string,mixed>
     */
    public function publishTemplate(array $user, int $id, array $input): array
    {
        $this->rejectUnknown($input, ['change_note', 'make_default']);
        $note = isset($input['change_note']) ? mb_substr(trim((string) $input['change_note']), 0, 255) : null;

        $this->model->begin();
        try {
            $template = $this->model->getTemplate($user['branch_id'], $id, true);
            if ($template === null) {
                throw CertificateException::notFound('Template');
            }
            if ($template['status'] === 'archived') {
                throw CertificateException::conflict('An archived template cannot be published. Restore it first.', 'TEMPLATE_ARCHIVED');
            }
            $type = $this->requireType($user['branch_id'], (int) $template['certificate_type_id']);
            // Re-validate: the type's fields or the assets may have changed since the draft was saved.
            $config = $this->validateTemplateConfig($user['branch_id'], $type, $this->json($template['config']));
            $latest = $this->model->latestTemplateVersion($user['branch_id'], $id);
            $canonical = json_encode($config);
            $checksum = hash('sha256', (string) $canonical);
            if ($latest !== null && $latest['checksum'] === $checksum) {
                throw CertificateException::conflict('No changes since version ' . $latest['version_no'] . ' - nothing to publish.', 'NO_CHANGES');
            }
            $versionNo = (int) ($latest['version_no'] ?? 0) + 1;

            $this->model->insertTemplateVersion([
                'template_id'       => $id,
                'fk_branchID'       => $user['branch_id'],
                'version_no'        => $versionNo,
                'config'            => $canonical,
                'page_size'         => strtoupper((string) $config['page']['size']),
                'orientation'       => $config['page']['orientation'],
                'checksum'          => $checksum,
                'change_note'       => $note,
                'published_by'      => $user['id'],
                'published_by_type' => $user['type'],
            ]);

            $makeDefault = ($input['make_default'] ?? false) === true || $this->model->defaultPublishedTemplate($user['branch_id'], (int) $type['id']) === null;
            if ($makeDefault) {
                $this->model->clearDefaultTemplate($user['branch_id'], (int) $type['id']);
            }
            $this->model->updateTemplate($user['branch_id'], $id, array_filter([
                'status'                  => 'published',
                'current_version_no'      => $versionNo,
                'has_unpublished_changes' => 0,
                'is_default'              => $makeDefault ? 1 : null,
                'updated_by'              => $user['id'],
            ], static fn ($value) => $value !== null));
            $this->model->commit();
        } catch (Throwable $throwable) {
            $this->model->rollback();
            throw $throwable;
        }

        $this->audit($user, 'template', $id, null, 'template_published', ['version_no' => $versionNo, 'checksum' => $checksum, 'note' => $note]);

        return $this->getTemplate($user, $id);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function templateVersions(array $user, int $id): array
    {
        $this->requireTemplate($user['branch_id'], $id);

        return array_map(static function (array $row): array {
            foreach (['id', 'template_id', 'version_no', 'published_by', 'issued_count'] as $key) {
                $row[$key] = $row[$key] === null ? null : (int) $row[$key];
            }

            return $row;
        }, $this->model->listTemplateVersions($user['branch_id'], $id));
    }

    /**
     * @param mixed $config
     * @return array<string,mixed>
     */
    private function validateTemplateConfig(int $branchID, array $type, $config): array
    {
        $result = $this->validator->validate($config, $this->placeholderTypesFor($type), $type['entity_type']);
        if (!$result['valid']) {
            throw CertificateException::validation($result['errors'], 'The template configuration is invalid.');
        }
        if ($result['asset_ids'] !== []) {
            $found = array_map('intval', array_column($this->model->getAssets($branchID, $result['asset_ids']), 'id'));
            $missing = array_diff($result['asset_ids'], $found);
            if ($missing !== []) {
                throw CertificateException::validation([['field' => 'config', 'message' => 'Unknown or deleted asset id(s): ' . implode(', ', $missing) . '.']]);
            }
        }

        return $config;
    }

    /**
     * @return array{0:string,1:?string}
     */
    private function templateMeta(array $input, ?array $existing): array
    {
        $name = trim((string) ($input['name'] ?? ($existing['name'] ?? '')));
        if ($name === '' || mb_strlen($name) > 150) {
            throw CertificateException::validation([['field' => 'name', 'message' => 'name is required (max 150 characters).']]);
        }
        $description = array_key_exists('description', $input) ? $input['description'] : ($existing['description'] ?? null);
        if ($description !== null && (!is_string($description) || mb_strlen($description) > 500)) {
            throw CertificateException::validation([['field' => 'description', 'message' => 'description must be text of at most 500 characters.']]);
        }

        return [$name, $description === null || trim($description) === '' ? null : trim($description)];
    }

    /**
     * @return array<string,mixed>
     */
    private function requireTemplate(int $branchID, int $id): array
    {
        $template = $this->model->getTemplate($branchID, $id);
        if ($template === null) {
            throw CertificateException::notFound('Template');
        }

        return $template;
    }

    /**
     * @return array<string,mixed>
     */
    private function castTemplateRow(array $row): array
    {
        return [
            'id'                      => (int) $row['id'],
            'certificate_type_id'     => (int) $row['certificate_type_id'],
            'certificate_type_code'   => $row['certificate_type_code'],
            'certificate_type_name'   => $row['certificate_type_name'],
            'name'                    => $row['name'],
            'description'             => $row['description'],
            'page_size'               => $row['page_size'],
            'orientation'             => $row['orientation'],
            'status'                  => $row['status'],
            'has_unpublished_changes' => (bool) $row['has_unpublished_changes'],
            'current_version_no'      => (int) $row['current_version_no'],
            'is_default'              => (bool) $row['is_default'],
            'created_at'              => $row['created_at'],
            'updated_at'              => $row['updated_at'],
        ];
    }

    // ==================================================================
    // Preview
    // ==================================================================

    /**
     * Renders a preview PDF without saving anything.
     *
     * Sources (exactly one): request_id | template_version_id | template_id | config (+ certificate_type_id).
     * Data: entity_id (+ request_data) for real data, otherwise sample data.
     *
     * @return array{pdf:string,warnings:list<string>}
     */
    public function preview(array $user, array $input): array
    {
        $this->rejectUnknown($input, ['request_id', 'template_id', 'template_version_id', 'config', 'certificate_type_id', 'entity_id', 'academic_session_id', 'request_data']);
        $branchID = $user['branch_id'];

        if (!empty($input['request_id'])) {
            $request = $this->model->getRequest($branchID, (int) $input['request_id']);
            if ($request === null) {
                throw CertificateException::notFound('Certificate request');
            }
            $type = $this->requireType($branchID, (int) $request['certificate_type_id']);
            $version = $this->model->getTemplateVersion($branchID, (int) $request['template_version_id']);
            $snapshot = (array) $this->json($request['data_snapshot']);
            $snapshot['certificate'] = $this->previewCertificateGroup($type, $branchID);
            $html = $this->renderer->renderDocument([$this->buildPage($branchID, $type, (array) $this->json($version['config']), $snapshot, 'PREVIEW', null, null)]);

            return ['pdf' => $this->pdf->render($html), 'warnings' => $this->missingRequired((array) $this->json($version['config']), $snapshot)];
        }

        $sources = array_filter([!empty($input['template_version_id']), !empty($input['template_id']), isset($input['config'])]);
        if (count($sources) !== 1) {
            throw CertificateException::validation([['field' => 'template_id', 'message' => 'Provide exactly one of request_id, template_version_id, template_id or config.']]);
        }

        if (!empty($input['template_version_id'])) {
            $version = $this->model->getTemplateVersion($branchID, (int) $input['template_version_id']);
            if ($version === null) {
                throw CertificateException::notFound('Template version');
            }
            $template = $this->requireTemplate($branchID, (int) $version['template_id']);
            $type = $this->requireType($branchID, (int) $template['certificate_type_id']);
            $config = (array) $this->json($version['config']);
        } elseif (!empty($input['template_id'])) {
            $template = $this->requireTemplate($branchID, (int) $input['template_id']);
            $type = $this->requireType($branchID, (int) $template['certificate_type_id']);
            $config = $this->validateTemplateConfig($branchID, $type, $this->json($template['config']));
        } else {
            $type = $this->requireType($branchID, (int) ($input['certificate_type_id'] ?? 0));
            $config = $this->validateTemplateConfig($branchID, $type, $input['config']);
        }

        $fields = (array) $this->json($type['field_definitions']);
        $groups = CertificatePlaceholderCatalog::allowedGroups((array) $this->json($type['data_sources']), $type['entity_type']);
        $images = null;
        if (!empty($input['entity_id'])) {
            $sessionId = $this->sessionFor($user, $input['academic_session_id'] ?? null);
            $collected = $this->provider->collect($branchID, $type['entity_type'], (int) $input['entity_id'], $sessionId, $groups);
            $snapshot = $collected['data'];
            $snapshot['fields'] = $this->validateRequestData($fields, (array) ($input['request_data'] ?? []), false);
            $images = $collected['images'];
        } else {
            $snapshot = CertificatePlaceholderCatalog::sampleData($groups, $fields);
            $snapshot['school'] = array_merge($snapshot['school'], array_filter($this->provider->school($branchID), static fn ($value, $key) => $key !== '_logo_file' && $value !== '', ARRAY_FILTER_USE_BOTH));
            $images = ['school_logo' => $this->schoolLogoPath($branchID)];
        }
        $snapshot['certificate'] = $this->previewCertificateGroup($type, $branchID);

        $html = $this->renderer->renderDocument([$this->buildPage($branchID, $type, $config, $snapshot, 'PREVIEW', null, $images)]);

        return ['pdf' => $this->pdf->render($html), 'warnings' => $this->missingRequired($config, $snapshot)];
    }

    /**
     * @return array<string,string>
     */
    private function previewCertificateGroup(array $type, int $branchID): array
    {
        $options = $this->settingsService->typeOptions($this->settings($branchID), $type);

        return [
            'number'           => $options['prefix'] . '/PREVIEW',
            'issue_date'       => date('Y-m-d'),
            'type_name'        => $type['name'],
            'type_code'        => $type['code'],
            'verification_url' => $this->verificationUrl($branchID, 'preview'),
        ];
    }

    // ==================================================================
    // Generation (single + bulk)
    // ==================================================================

    /**
     * Creates a draft request with a resolved data snapshot.
     *
     * @return array<string,mixed> request detail
     */
    public function generate(array $user, array $input): array
    {
        $this->rejectUnknown($input, ['certificate_type_id', 'template_id', 'entity_id', 'academic_session_id', 'request_data', 'remarks', 'submit']);
        $context = $this->generationContext($user, $input);
        $requestId = $this->createRequest($user, $context, (int) ($input['entity_id'] ?? 0), (array) ($input['request_data'] ?? []), $input['remarks'] ?? null, null);

        if (($input['submit'] ?? false) === true) {
            return $this->submit($user, $requestId, []);
        }

        return $this->getRequest($user, $requestId);
    }

    /**
     * Synchronous bulk generation (bounded by settings.bulk.max_entities and
     * the server hard cap). Each entity succeeds or fails on its own; all
     * created requests share one batch_ref.
     *
     * @return array<string,mixed>
     */
    public function bulkGenerate(array $user, array $input): array
    {
        $this->rejectUnknown($input, ['certificate_type_id', 'template_id', 'entity_ids', 'filters', 'academic_session_id', 'request_data', 'per_entity_data', 'remarks', 'submit', 'skip_existing']);
        $context = $this->generationContext($user, $input);
        $max = min((int) $this->settings($user['branch_id'])['bulk']['max_entities'], (int) $this->config['certificate_max_bulk_entities']);

        if (isset($input['entity_ids'])) {
            $ids = $input['entity_ids'];
            if (!is_array($ids) || !array_is_list($ids) || $ids === [] || array_filter($ids, static fn ($id) => !is_int($id) || $id <= 0) !== []) {
                throw CertificateException::validation([['field' => 'entity_ids', 'message' => 'entity_ids must be a non-empty list of positive integers.']]);
            }
            $ids = array_values(array_unique($ids));
        } elseif (isset($input['filters']) && is_array($input['filters'])) {
            $filters = array_intersect_key($input['filters'], array_flip(['class_id', 'section_id', 'status', 'search']));
            $filters['session_id'] = $context['session_id'];
            $found = $this->provider->searchEntities($user['branch_id'], $context['type']['entity_type'], $filters, 0, $max + 1);
            $ids = array_column($found['rows'], 'entity_id');
            if ($found['total'] > $max) {
                throw CertificateException::validation([['field' => 'filters', 'message' => sprintf('The filters match %d %s records; narrow them to at most %d.', $found['total'], $context['type']['entity_type'], $max)]]);
            }
        } else {
            throw CertificateException::validation([['field' => 'entity_ids', 'message' => 'Provide entity_ids or filters.']]);
        }
        if ($ids === []) {
            throw CertificateException::validation([['field' => 'filters', 'message' => 'No matching records.']]);
        }
        if (count($ids) > $max) {
            throw CertificateException::validation([['field' => 'entity_ids', 'message' => sprintf('At most %d certificates per bulk request.', $max)]]);
        }

        $perEntity = is_array($input['per_entity_data'] ?? null) ? $input['per_entity_data'] : [];
        $common = (array) ($input['request_data'] ?? []);
        $batchRef = bin2hex(random_bytes(16));
        $submit = ($input['submit'] ?? false) === true;
        $skipExisting = ($input['skip_existing'] ?? true) === true;
        $created = [];
        $skipped = [];
        $failed = [];

        foreach ($ids as $entityId) {
            try {
                if ($skipExisting && $this->model->openRequestExists($user['branch_id'], (int) $context['type']['id'], $context['type']['entity_type'], (int) $entityId)) {
                    $skipped[] = ['entity_id' => (int) $entityId, 'reason' => 'An open or issued request already exists.'];
                    continue;
                }
                $data = array_merge($common, (array) ($perEntity[(string) $entityId] ?? []));
                $requestId = $this->createRequest($user, $context, (int) $entityId, $data, $input['remarks'] ?? null, $batchRef);
                $status = 'draft';
                if ($submit) {
                    $status = $this->submit($user, $requestId, [])['status'];
                }
                $created[] = ['entity_id' => (int) $entityId, 'request_id' => $requestId, 'status' => $status];
            } catch (CertificateException $exception) {
                $failed[] = ['entity_id' => (int) $entityId, 'code' => $exception->getErrorCode(), 'message' => $exception->getMessage(), 'errors' => $exception->getErrors()];
            }
        }

        $this->audit($user, 'request', 0, null, 'bulk_generated', ['batch_ref' => $batchRef, 'type' => $context['type']['code'], 'created' => count($created), 'skipped' => count($skipped), 'failed' => count($failed)]);

        return [
            'batch_ref' => $batchRef,
            'mode'      => 'synchronous',
            'summary'   => ['requested' => count($ids), 'created' => count($created), 'skipped' => count($skipped), 'failed' => count($failed)],
            'created'   => $created,
            'skipped'   => $skipped,
            'failed'    => $failed,
        ];
    }

    /**
     * @return array{type:array<string,mixed>,template:array<string,mixed>,version:array<string,mixed>,session_id:int}
     */
    private function generationContext(array $user, array $input): array
    {
        $branchID = $user['branch_id'];
        $type = $this->requireType($branchID, (int) ($input['certificate_type_id'] ?? 0));
        $options = $this->settingsService->typeOptions($this->settings($branchID), $type);
        if (!$options['enabled']) {
            throw CertificateException::conflict(sprintf('%s is disabled for this school.', $type['name']), 'TYPE_DISABLED');
        }

        if (!empty($input['template_id'])) {
            $template = $this->requireTemplate($branchID, (int) $input['template_id']);
            if ((int) $template['certificate_type_id'] !== (int) $type['id']) {
                throw CertificateException::validation([['field' => 'template_id', 'message' => 'The template belongs to a different certificate type.']]);
            }
        } else {
            $template = $this->model->defaultPublishedTemplate($branchID, (int) $type['id']);
            if ($template === null) {
                throw CertificateException::conflict(sprintf('No published template exists for %s. Create and publish one first.', $type['name']), 'NO_PUBLISHED_TEMPLATE');
            }
        }
        if ($template['status'] !== 'published') {
            throw CertificateException::conflict('The template is not published.', 'TEMPLATE_NOT_PUBLISHED');
        }
        $version = $this->model->latestTemplateVersion($branchID, (int) $template['id']);
        if ($version === null) {
            throw CertificateException::conflict('The template has no published version.', 'TEMPLATE_NOT_PUBLISHED');
        }

        return ['type' => $type, 'template' => $template, 'version' => $version, 'session_id' => $this->sessionFor($user, $input['academic_session_id'] ?? null)];
    }

    /**
     * @param array<string,mixed> $context
     * @param array<string,mixed> $requestData
     */
    private function createRequest(array $user, array $context, int $entityId, array $requestData, $remarks, ?string $batchRef): int
    {
        if ($entityId <= 0) {
            throw CertificateException::validation([['field' => 'entity_id', 'message' => 'entity_id is required.']]);
        }
        $type = $context['type'];
        $rules = (array) $this->json($type['validation_rules']);
        if (!empty($rules['single_active_per_entity']) && $this->model->openRequestExists($user['branch_id'], (int) $type['id'], $type['entity_type'], $entityId)) {
            throw CertificateException::conflict(sprintf('A %s request or certificate already exists for this %s. Revoke or cancel it first.', $type['name'], $type['entity_type']), 'DUPLICATE_ACTIVE_CERTIFICATE');
        }

        [$snapshot, $entityName, $sessionId] = $this->resolveSnapshot($user['branch_id'], $type, (array) $this->json($context['version']['config']), $entityId, $context['session_id'], $requestData);

        $id = $this->model->insertRequest([
            'fk_branchID'         => $user['branch_id'],
            'certificate_type_id' => (int) $type['id'],
            'template_id'         => (int) $context['template']['id'],
            'template_version_id' => (int) $context['version']['id'],
            'entity_type'         => $type['entity_type'],
            'entity_id'           => $entityId,
            'entity_name'         => mb_substr($entityName, 0, 200),
            'academic_session_id' => $sessionId,
            'batch_ref'           => $batchRef,
            'request_data'        => json_encode($snapshot['fields'] ?: new stdClass()),
            'data_snapshot'       => json_encode($snapshot),
            'status'              => 'draft',
            'remarks'             => $this->remarks($remarks, false),
            'requested_by'        => $user['id'],
            'requested_by_type'   => $user['type'],
        ]);
        $this->audit($user, 'request', (int) $id, (int) $id, 'request_created', ['type' => $type['code'], 'entity_type' => $type['entity_type'], 'entity_id' => $entityId, 'batch_ref' => $batchRef]);

        return (int) $id;
    }

    /**
     * Collects ERP data, validates the type's input fields, applies the
     * type's business rules and the template's required placeholders.
     *
     * @return array{0:array<string,mixed>,1:string,2:int} [snapshot, entity name, session id]
     */
    private function resolveSnapshot(int $branchID, array $type, array $config, int $entityId, int $sessionId, array $requestData): array
    {
        $rules = (array) $this->json($type['validation_rules']);
        $groups = CertificatePlaceholderCatalog::allowedGroups((array) $this->json($type['data_sources']), $type['entity_type']);
        $dues = (string) ($rules['dues_check'] ?? 'none');
        $collectGroups = array_values(array_unique(array_merge($groups, $dues === 'fees' ? ['fees'] : ($dues === 'fees_and_library' ? ['fees', 'library'] : []))));

        $fields = $this->validateRequestData((array) $this->json($type['field_definitions']), $requestData, true);
        $collected = $this->provider->collect($branchID, $type['entity_type'], $entityId, $sessionId, $collectGroups);
        $data = $collected['data'];

        $errors = [];
        if ($dues !== 'none' && ($data['fees']['status'] ?? 'Clear') === 'Due') {
            $errors[] = ['field' => 'fees', 'message' => sprintf('Outstanding fee due of %s on the latest receipt (%s).', $data['fees']['recorded_due_amount'], $data['fees']['last_receipt_no'] ?: '-')];
        }
        if ($dues === 'fees_and_library' && ($data['library']['status'] ?? 'Clear') === 'Due') {
            $errors[] = ['field' => 'library', 'message' => sprintf('Library dues: unpaid fine %s, books not returned %s.', $data['library']['unpaid_fine_amount'], $data['library']['books_not_returned'])];
        }
        if ($errors !== []) {
            throw new CertificateException(422, 'Dues are outstanding - this certificate cannot be generated until they are cleared.', 'DUES_OUTSTANDING', $errors);
        }

        // Keep only the groups the template may print.
        $snapshot = array_intersect_key($data, array_flip($groups));
        $snapshot['fields'] = $fields;

        $missing = $this->missingRequired($config, $snapshot);
        if ($missing !== []) {
            throw new CertificateException(422, 'Required certificate data is missing.', 'REQUIRED_DATA_MISSING', array_map(static fn (string $key): array => ['field' => $key, 'message' => sprintf('%s is empty for this %s.', $key, $type['entity_type'])], $missing));
        }

        return [$snapshot, $collected['entity_name'], $collected['session_id']];
    }

    /**
     * Validates and normalises values for a type's field definitions.
     *
     * @param list<array<string,mixed>> $definitions
     * @param array<string,mixed>       $input
     * @return array<string,string>
     */
    public function validateRequestData(array $definitions, array $input, bool $enforceRequired): array
    {
        $errors = [];
        $known = array_column($definitions, 'key');
        foreach (array_keys($input) as $key) {
            if (!in_array($key, $known, true)) {
                $errors[] = ['field' => 'request_data.' . $key, 'message' => 'Unknown field for this certificate type.'];
            }
        }

        $clean = [];
        foreach ($definitions as $definition) {
            $key = $definition['key'];
            $path = 'request_data.' . $key;
            $raw = array_key_exists($key, $input) ? $input[$key] : ($definition['default'] ?? null);
            if (is_string($raw)) {
                $raw = trim($raw);
            }
            if ($raw === null || $raw === '') {
                if ($enforceRequired && !empty($definition['required'])) {
                    $errors[] = ['field' => $path, 'message' => $definition['label'] . ' is required.'];
                }
                $clean[$key] = '';
                continue;
            }

            switch ($definition['type']) {
                case 'date':
                    $date = is_string($raw) ? DateTime::createFromFormat('!Y-m-d', $raw) : false;
                    if ($date === false || $date->format('Y-m-d') !== $raw) {
                        $errors[] = ['field' => $path, 'message' => $definition['label'] . ' must be a date (YYYY-MM-DD).'];
                    }
                    break;
                case 'number':
                    if (!is_numeric($raw)) {
                        $errors[] = ['field' => $path, 'message' => $definition['label'] . ' must be a number.'];
                    } elseif ((isset($definition['min']) && $raw < $definition['min']) || (isset($definition['max']) && $raw > $definition['max'])) {
                        $errors[] = ['field' => $path, 'message' => sprintf('%s must be between %s and %s.', $definition['label'], $definition['min'] ?? '-', $definition['max'] ?? '-')];
                    }
                    break;
                case 'select':
                    if (!in_array((string) $raw, (array) $definition['options'], true)) {
                        $errors[] = ['field' => $path, 'message' => $definition['label'] . ' must be one of: ' . implode(', ', (array) $definition['options']) . '.'];
                    }
                    break;
                case 'boolean':
                    $raw = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($raw === null) {
                        $errors[] = ['field' => $path, 'message' => $definition['label'] . ' must be true or false.'];
                    }
                    $raw = $raw ? 'Yes' : 'No';
                    break;
                default:
                    if (!is_scalar($raw)) {
                        $errors[] = ['field' => $path, 'message' => $definition['label'] . ' must be text.'];
                        break;
                    }
                    $max = (int) ($definition['max_length'] ?? ($definition['type'] === 'textarea' ? 1000 : 255));
                    if (mb_strlen((string) $raw) > $max) {
                        $errors[] = ['field' => $path, 'message' => sprintf('%s must be at most %d characters.', $definition['label'], $max)];
                    }
            }
            $clean[$key] = is_scalar($raw) ? (string) $raw : '';
        }

        if ($errors !== []) {
            throw CertificateException::validation($errors);
        }

        return $clean;
    }

    /**
     * @return list<string> "group.key" entries listed in required_placeholders that are empty
     */
    private function missingRequired(array $config, array $snapshot): array
    {
        $missing = [];
        foreach ((array) ($config['required_placeholders'] ?? []) as $key) {
            [$group, $name] = array_pad(explode('.', (string) $key, 2), 2, '');
            if ($group === 'certificate') {
                continue;
            }
            $value = $snapshot[$group][$name] ?? null;
            if ($value === null || trim((string) $value) === '') {
                $missing[] = (string) $key;
            }
        }

        return $missing;
    }

    // ==================================================================
    // Requests + workflow
    // ==================================================================

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listRequests(array $user, array $filters, int $offset, int $limit, string $sort, string $order): array
    {
        $result = $this->model->listRequests($user['branch_id'], $filters, $offset, $limit, $sort, $order);
        $result['rows'] = array_map(static function (array $row): array {
            foreach (['id', 'certificate_type_id', 'template_id', 'template_version_id', 'entity_id', 'academic_session_id', 'approval_cycle', 'current_level', 'required_levels', 'requested_by', 'issued_id'] as $key) {
                $row[$key] = $row[$key] === null ? null : (int) $row[$key];
            }

            return $row;
        }, $result['rows']);

        return $result;
    }

    /**
     * @return array<string,mixed>
     */
    public function getRequest(array $user, int $id): array
    {
        $request = $this->model->getRequest($user['branch_id'], $id);
        if ($request === null) {
            throw CertificateException::notFound('Certificate request');
        }
        $settings = $this->settings($user['branch_id']);
        $type = $this->requireType($user['branch_id'], (int) $request['certificate_type_id']);

        $actions = [];
        foreach (CertificateWorkflow::availableActions($request['status']) as $action) {
            $allowed = match ($action) {
                'update', 'submit', 'cancel' => $this->settingsService->can($settings, $user, 'generate'),
                'approve', 'reject', 'return' => $this->settingsService->canApproveLevel($settings, $user, (int) $request['current_level']),
                'issue'  => $this->settingsService->can($settings, $user, 'issue'),
                'revoke' => $this->settingsService->can($settings, $user, 'revoke'),
                default  => false,
            };
            if ($allowed) {
                $actions[] = $action;
            }
        }

        $levels = array_column((array) $settings['approval']['levels'], 'name', 'level');
        $issuedRow = $this->model->issuedForRequest($user['branch_id'], $id);
        $issued = $issuedRow === null ? null : ['id' => (int) $issuedRow['id'], 'certificate_no' => $issuedRow['certificate_no'], 'issue_date' => $issuedRow['issue_date'], 'status' => $issuedRow['status']];

        return [
            'id'                    => (int) $request['id'],
            'certificate_type_id'   => (int) $request['certificate_type_id'],
            'certificate_type_code' => $request['certificate_type_code'],
            'certificate_type_name' => $request['certificate_type_name'],
            'template_id'           => (int) $request['template_id'],
            'template_name'         => $request['template_name'],
            'template_version_id'   => (int) $request['template_version_id'],
            'template_version_no'   => (int) $request['template_version_no'],
            'entity_type'           => $request['entity_type'],
            'entity_id'             => (int) $request['entity_id'],
            'entity_name'           => $request['entity_name'],
            'academic_session_id'   => (int) $request['academic_session_id'],
            'batch_ref'             => $request['batch_ref'],
            'status'                => $request['status'],
            'approval_cycle'        => (int) $request['approval_cycle'],
            'current_level'         => (int) $request['current_level'],
            'current_level_name'    => $request['status'] === 'pending_approval' ? ($levels[(int) $request['current_level']] ?? null) : null,
            'required_levels'       => (int) $request['required_levels'],
            'remarks'               => $request['remarks'],
            'request_data'          => $this->json($request['request_data']),
            'data_snapshot'         => $this->json($request['data_snapshot']),
            'field_definitions'     => (array) $this->json($type['field_definitions']),
            'requested_by'          => $request['requested_by'] === null ? null : (int) $request['requested_by'],
            'requested_by_type'     => $request['requested_by_type'],
            'submitted_at'          => $request['submitted_at'],
            'decided_at'            => $request['decided_at'],
            'issued_at'             => $request['issued_at'],
            'created_at'            => $request['created_at'],
            'updated_at'            => $request['updated_at'],
            'approvals'             => $this->castApprovals($this->model->listApprovals($user['branch_id'], $id)),
            'issued'                => $issued,
            'available_actions'     => $actions,
        ];
    }

    /**
     * Edits request data of a draft/returned request and refreshes its snapshot
     * from the current ERP records (that is how a returned request is corrected).
     *
     * @return array<string,mixed>
     */
    public function updateRequest(array $user, int $id, array $input): array
    {
        $this->rejectUnknown($input, ['request_data', 'remarks']);
        $request = $this->requireRequest($user['branch_id'], $id);
        CertificateWorkflow::assert($request['status'], 'update');
        $type = $this->requireType($user['branch_id'], (int) $request['certificate_type_id']);
        $version = $this->model->getTemplateVersion($user['branch_id'], (int) $request['template_version_id']);
        $data = array_key_exists('request_data', $input) ? (array) $input['request_data'] : (array) $this->json($request['request_data']);

        [$snapshot, $entityName] = $this->resolveSnapshot($user['branch_id'], $type, (array) $this->json($version['config']), (int) $request['entity_id'], (int) $request['academic_session_id'], $data);
        $row = [
            'request_data'  => json_encode($snapshot['fields'] ?: new stdClass()),
            'data_snapshot' => json_encode($snapshot),
            'entity_name'   => mb_substr($entityName, 0, 200),
        ];
        if (array_key_exists('remarks', $input)) {
            $row['remarks'] = $this->remarks($input['remarks'], false);
        }
        if (!$this->model->updateRequestIfStatus($user['branch_id'], $id, $request['status'], $row)) {
            throw CertificateException::conflict('The request was changed by someone else. Reload and try again.', 'STALE_REQUEST');
        }
        $this->audit($user, 'request', $id, $id, 'request_updated', ['fields' => array_keys($snapshot['fields'])]);

        return $this->getRequest($user, $id);
    }

    /**
     * @return array<string,mixed>
     */
    public function submit(array $user, int $id, array $input): array
    {
        $this->rejectUnknown($input, ['remarks']);
        $request = $this->requireRequest($user['branch_id'], $id);
        CertificateWorkflow::assert($request['status'], 'submit');
        $type = $this->requireType($user['branch_id'], (int) $request['certificate_type_id']);
        $settings = $this->settings($user['branch_id']);
        $options = $this->settingsService->typeOptions($settings, $type);
        $levels = (array) $settings['approval']['levels'];
        $next = CertificateWorkflow::afterSubmit($options['requires_approval'], count($levels));
        $cycle = (int) $request['approval_cycle'] + 1;
        $remarks = $this->remarks($input['remarks'] ?? null, false);

        $this->model->begin();
        try {
            $updated = $this->model->updateRequestIfStatus($user['branch_id'], $id, $request['status'], [
                'status'          => $next['status'],
                'approval_cycle'  => $cycle,
                'current_level'   => $next['current_level'],
                'required_levels' => $next['required_levels'],
                'submitted_at'    => date('Y-m-d H:i:s'),
                'decided_at'      => $next['status'] === 'approved' ? date('Y-m-d H:i:s') : null,
            ]);
            if (!$updated) {
                throw CertificateException::conflict('The request was changed by someone else. Reload and try again.', 'STALE_REQUEST');
            }
            $this->insertApprovalRow($user, $id, $cycle, 0, null, $next['status'] === 'approved' ? 'auto_approved' : 'submitted', $remarks);
            $this->model->commit();
        } catch (Throwable $throwable) {
            $this->model->rollback();
            throw $throwable;
        }
        $this->audit($user, 'request', $id, $id, $next['status'] === 'approved' ? 'request_auto_approved' : 'request_submitted', ['cycle' => $cycle]);

        return $this->getRequest($user, $id);
    }

    /**
     * approve | reject | return at the request's current level.
     *
     * @return array<string,mixed>
     */
    public function decide(array $user, int $id, string $action, array $input): array
    {
        $this->rejectUnknown($input, ['remarks']);
        $request = $this->requireRequest($user['branch_id'], $id);
        CertificateWorkflow::assert($request['status'], $action);
        $settings = $this->settings($user['branch_id']);
        $level = (int) $request['current_level'];
        if (!$this->settingsService->canApproveLevel($settings, $user, $level)) {
            throw CertificateException::forbidden(sprintf('You are not an approver for approval level %d.', $level));
        }
        $remarks = $this->remarks($input['remarks'] ?? null, $action !== 'approve');
        $levelName = array_column((array) $settings['approval']['levels'], 'name', 'level')[$level] ?? null;

        if ($action === 'approve') {
            $next = CertificateWorkflow::afterApprove($level, (int) $request['required_levels']);
            $row = ['status' => $next['status'], 'current_level' => $next['current_level']];
            if ($next['status'] === 'approved') {
                $row['decided_at'] = date('Y-m-d H:i:s');
            }
        } else {
            $row = ['status' => $action === 'reject' ? 'rejected' : 'returned', 'decided_at' => date('Y-m-d H:i:s')];
            if ($remarks !== null) {
                $row['remarks'] = $remarks;
            }
        }

        $this->model->begin();
        try {
            // The unique (request, cycle, level) key makes concurrent decisions on
            // the same level fail here instead of double-approving.
            $this->insertApprovalRow($user, $id, (int) $request['approval_cycle'], $level, $levelName, $action === 'approve' ? 'approved' : ($action === 'reject' ? 'rejected' : 'returned'), $remarks);
            if (!$this->model->updateRequestIfStatus($user['branch_id'], $id, 'pending_approval', $row)) {
                throw CertificateException::conflict('The request was changed by someone else. Reload and try again.', 'STALE_REQUEST');
            }
            $this->model->commit();
        } catch (Throwable $throwable) {
            $this->model->rollback();
            throw $throwable;
        }
        $this->audit($user, 'request', $id, $id, 'request_' . ($action === 'approve' ? 'approved' : ($action === 'reject' ? 'rejected' : 'returned')), ['level' => $level, 'remarks' => $remarks]);

        return $this->getRequest($user, $id);
    }

    /**
     * @return array<string,mixed>
     */
    public function cancel(array $user, int $id, array $input): array
    {
        $this->rejectUnknown($input, ['remarks']);
        $request = $this->requireRequest($user['branch_id'], $id);
        CertificateWorkflow::assert($request['status'], 'cancel');
        $remarks = $this->remarks($input['remarks'] ?? null, false);
        $row = ['status' => 'cancelled', 'decided_at' => date('Y-m-d H:i:s')];
        if ($remarks !== null) {
            $row['remarks'] = $remarks;
        }
        if (!$this->model->updateRequestIfStatus($user['branch_id'], $id, $request['status'], $row)) {
            throw CertificateException::conflict('The request was changed by someone else. Reload and try again.', 'STALE_REQUEST');
        }
        $this->audit($user, 'request', $id, $id, 'request_cancelled', ['remarks' => $remarks]);

        return $this->getRequest($user, $id);
    }

    /**
     * Issues an approved request: allocates the number, freezes the final
     * snapshot, creates the verification token, then renders and stores the PDF.
     *
     * @return array<string,mixed> issued certificate detail
     */
    public function issue(array $user, int $id, array $input, bool $renderPdfNow = true): array
    {
        $this->rejectUnknown($input, ['issue_date', 'remarks']);
        $branchID = $user['branch_id'];
        $issueDate = (string) ($input['issue_date'] ?? date('Y-m-d'));
        $parsed = DateTime::createFromFormat('!Y-m-d', $issueDate);
        if ($parsed === false || $parsed->format('Y-m-d') !== $issueDate || $issueDate > date('Y-m-d') || $issueDate < '2000-01-01') {
            throw CertificateException::validation([['field' => 'issue_date', 'message' => 'issue_date must be a date (YYYY-MM-DD) that is not in the future.']]);
        }
        $settings = $this->settings($branchID);

        $this->model->begin();
        try {
            $request = $this->model->getRequest($branchID, $id, true);
            if ($request === null) {
                throw CertificateException::notFound('Certificate request');
            }
            CertificateWorkflow::assert($request['status'], 'issue');
            $type = $this->requireType($branchID, (int) $request['certificate_type_id']);
            $options = $this->settingsService->typeOptions($settings, $type);
            $rules = (array) $this->json($type['validation_rules']);
            $sessionId = (int) $request['academic_session_id'];
            $numbering = $settings['numbering'];

            $sequence = $this->model->nextSequence(
                $branchID,
                $numbering['scope'] === 'global' ? 'ALL' : $type['code'],
                $numbering['reset'] === 'academic_year' ? $sessionId : 0
            );
            $sessionName = $sessionId > 0 ? (string) ($this->provider->session($branchID, $sessionId)['name'] ?? '') : '';
            $number = CertificateNumberFormatter::format((string) $numbering['format'], $sequence, [
                'prefix'  => $options['prefix'],
                'type'    => $type['code'],
                'session' => $sessionName,
                'branch'  => $branchID,
                'date'    => $issueDate,
            ]);

            $token = $branchID . '-' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $snapshot = (array) $this->json($request['data_snapshot']);
            $snapshot['certificate'] = [
                'number'           => $number,
                'issue_date'       => $issueDate,
                'type_name'        => $type['name'],
                'type_code'        => $type['code'],
                'verification_url' => $this->verificationUrl($branchID, $token),
            ];
            $snapshot['_images'] = $this->freezeImages($branchID, $request['entity_type'], (int) $request['entity_id']);
            $version = $this->model->getTemplateVersion($branchID, (int) $request['template_version_id']);

            $issuedId = $this->model->insertIssued([
                'fk_branchID'         => $branchID,
                'request_id'          => $id,
                'certificate_type_id' => (int) $type['id'],
                'certificate_no'      => $number,
                'entity_type'         => $request['entity_type'],
                'entity_id'           => (int) $request['entity_id'],
                'entity_name'         => $request['entity_name'],
                'academic_session_id' => $sessionId,
                'template_id'         => (int) $request['template_id'],
                'template_version_id' => (int) $request['template_version_id'],
                'data_snapshot'       => json_encode($snapshot),
                'snapshot_hash'       => hash('sha256', json_encode($snapshot) . '|' . $version['checksum']),
                'issue_date'          => $issueDate,
                'status'              => 'issued',
                'is_single_instance'  => !empty($rules['single_active_per_entity']) ? 1 : 0,
                'issued_by'           => $user['id'],
                'issued_by_type'      => $user['type'],
            ]);
            if ($issuedId === false) {
                $error = $this->model->lastInsertError();
                $message = (string) ($error['message'] ?? '');
                if (strpos($message, 'uk_cert_issued_single') !== false) {
                    throw CertificateException::conflict(sprintf('An active %s already exists for this %s. Revoke it before issuing another.', $type['name'], $request['entity_type']), 'DUPLICATE_ACTIVE_CERTIFICATE');
                }
                if (strpos($message, 'uk_cert_issued_number') !== false) {
                    throw CertificateException::conflict(sprintf('Certificate number %s already exists. Check the numbering format in settings (it must include {SESSION} when it resets yearly).', $number), 'DUPLICATE_CERTIFICATE_NUMBER');
                }
                throw CertificateException::conflict('This request has already been issued.', 'ALREADY_ISSUED');
            }

            $validity = (int) $settings['verification']['token_validity_days'];
            $this->model->insertToken([
                'fk_branchID' => $branchID,
                'issued_id'   => $issuedId,
                'token_hash'  => hash('sha256', $token),
                'status'      => 'active',
                'expires_at'  => $validity > 0 ? date('Y-m-d H:i:s', strtotime($issueDate . ' +' . $validity . ' days')) : null,
            ]);

            if (!$this->model->updateRequestIfStatus($branchID, $id, 'approved', ['status' => 'issued', 'issued_at' => date('Y-m-d H:i:s')])) {
                throw CertificateException::conflict('The request was changed by someone else. Reload and try again.', 'STALE_REQUEST');
            }
            $this->model->commit();
        } catch (Throwable $throwable) {
            $this->model->rollback();
            throw $throwable;
        }

        $this->audit($user, 'issued', $issuedId, $id, 'certificate_issued', ['certificate_no' => $number, 'issue_date' => $issueDate]);

        // Bulk issue skips this: rendering costs ~1s per certificate, and the PDF is
        // built from the frozen snapshot (and stored) on its first download anyway.
        if ($renderPdfNow && $settings['pdf']['store_issued_pdf']) {
            try {
                $this->storeIssuedPdf($branchID, $issuedId);
            } catch (Throwable $throwable) {
                // The certificate is issued; the PDF is rebuilt from the snapshot on first download.
                log_message('error', 'Certificate PDF generation failed for issued #' . $issuedId . ': ' . $throwable->getMessage());
            }
        }

        return $this->getIssued($user, $issuedId);
    }

    /**
     * Applies one workflow action to many requests (e.g. a bulk batch).
     *
     * @return array<string,mixed>
     */
    public function bulkAction(array $user, array $input): array
    {
        $this->rejectUnknown($input, ['action', 'request_ids', 'batch_ref', 'remarks', 'issue_date']);
        $action = (string) ($input['action'] ?? '');
        if (!in_array($action, ['submit', 'approve', 'issue', 'cancel'], true)) {
            throw CertificateException::validation([['field' => 'action', 'message' => 'action must be submit, approve, issue or cancel.']]);
        }
        $this->authorize($user, ['submit' => 'generate', 'cancel' => 'generate', 'approve' => 'approve', 'issue' => 'issue'][$action]);

        if (!empty($input['batch_ref'])) {
            if (!is_string($input['batch_ref']) || !preg_match('/^[a-f0-9]{32}$/', $input['batch_ref'])) {
                throw CertificateException::validation([['field' => 'batch_ref', 'message' => 'Invalid batch_ref.']]);
            }
            $ids = array_column($this->model->listRequests($user['branch_id'], ['batch_ref' => $input['batch_ref']], 0, 1000, 'id', 'ASC')['rows'], 'id');
        } else {
            $ids = $input['request_ids'] ?? null;
            if (!is_array($ids) || !array_is_list($ids) || $ids === [] || array_filter($ids, static fn ($id) => !is_int($id) || $id <= 0) !== []) {
                throw CertificateException::validation([['field' => 'request_ids', 'message' => 'request_ids must be a non-empty list of ids (or pass batch_ref).']]);
            }
        }
        $max = (int) $this->config['certificate_max_bulk_entities'];
        if (count($ids) > $max) {
            throw CertificateException::validation([['field' => 'request_ids', 'message' => sprintf('At most %d requests per bulk action.', $max)]]);
        }

        $payload = array_filter(['remarks' => $input['remarks'] ?? null, 'issue_date' => $input['issue_date'] ?? null], static fn ($value) => $value !== null);
        $succeeded = [];
        $failed = [];
        foreach (array_map('intval', $ids) as $requestId) {
            try {
                $result = match ($action) {
                    'submit'  => $this->submit($user, $requestId, array_intersect_key($payload, ['remarks' => 1])),
                    'approve' => $this->decide($user, $requestId, 'approve', array_intersect_key($payload, ['remarks' => 1])),
                    'cancel'  => $this->cancel($user, $requestId, array_intersect_key($payload, ['remarks' => 1])),
                    'issue'   => $this->issue($user, $requestId, array_intersect_key($payload, ['issue_date' => 1]), false),
                };
                $succeeded[] = ['request_id' => $requestId, 'status' => $result['status'], 'certificate_no' => $result['certificate_no'] ?? null, 'issued_id' => $action === 'issue' ? $result['id'] : null];
            } catch (CertificateException $exception) {
                $failed[] = ['request_id' => $requestId, 'code' => $exception->getErrorCode(), 'message' => $exception->getMessage()];
            }
        }

        return ['action' => $action, 'summary' => ['requested' => count($ids), 'succeeded' => count($succeeded), 'failed' => count($failed)], 'succeeded' => $succeeded, 'failed' => $failed];
    }

    private function insertApprovalRow(array $user, int $requestId, int $cycle, int $level, ?string $levelName, string $action, ?string $remarks): void
    {
        $inserted = $this->model->insertApproval([
            'fk_branchID'   => $user['branch_id'],
            'request_id'    => $requestId,
            'cycle_no'      => $cycle,
            'level_no'      => $level,
            'level_name'    => $levelName,
            'action'        => $action,
            'actor_id'      => $user['id'],
            'actor_type'    => $user['type'],
            'actor_role_id' => $user['role_id'],
            'remarks'       => $remarks,
        ]);
        if ($inserted === false) {
            throw CertificateException::conflict('This approval level has already been decided. Reload the request.', 'ALREADY_DECIDED');
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function requireRequest(int $branchID, int $id): array
    {
        $request = $this->model->getRequest($branchID, $id);
        if ($request === null) {
            throw CertificateException::notFound('Certificate request');
        }

        return $request;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function castApprovals(array $rows): array
    {
        return array_map(static function (array $row): array {
            foreach (['id', 'cycle_no', 'level_no', 'actor_id', 'actor_role_id'] as $key) {
                $row[$key] = $row[$key] === null ? null : (int) $row[$key];
            }

            return $row;
        }, $rows);
    }

    // ==================================================================
    // Issued certificates
    // ==================================================================

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listIssued(array $user, array $filters, int $offset, int $limit, string $sort, string $order): array
    {
        $result = $this->model->listIssued($user['branch_id'], $filters, $offset, $limit, $sort, $order);
        $result['rows'] = array_map(static function (array $row): array {
            foreach (['id', 'request_id', 'certificate_type_id', 'entity_id', 'academic_session_id', 'template_id', 'template_version_id', 'download_count', 'print_count', 'issued_by'] as $key) {
                $row[$key] = $row[$key] === null ? null : (int) $row[$key];
            }

            return $row;
        }, $result['rows']);

        return $result;
    }

    /**
     * @return array<string,mixed>
     */
    public function getIssued(array $user, int $id): array
    {
        $issued = $this->requireIssued($user['branch_id'], $id);
        $snapshot = (array) $this->json($issued['data_snapshot']);
        unset($snapshot['_images']);

        return [
            'id'                    => (int) $issued['id'],
            'request_id'            => (int) $issued['request_id'],
            'certificate_type_id'   => (int) $issued['certificate_type_id'],
            'certificate_type_code' => $issued['certificate_type_code'],
            'certificate_type_name' => $issued['certificate_type_name'],
            'certificate_no'        => $issued['certificate_no'],
            'entity_type'           => $issued['entity_type'],
            'entity_id'             => (int) $issued['entity_id'],
            'entity_name'           => $issued['entity_name'],
            'academic_session_id'   => (int) $issued['academic_session_id'],
            'template_id'           => (int) $issued['template_id'],
            'template_version_id'   => (int) $issued['template_version_id'],
            'template_version_no'   => (int) $issued['template_version_no'],
            'issue_date'            => $issued['issue_date'],
            'status'                => $issued['status'],
            'data_snapshot'         => $snapshot,
            'verification_url'      => $snapshot['certificate']['verification_url'] ?? null,
            'pdf_available'         => $issued['pdf_path'] !== null,
            'download_count'        => (int) $issued['download_count'],
            'print_count'           => (int) $issued['print_count'],
            'last_printed_at'       => $issued['last_printed_at'],
            'issued_by'             => $issued['issued_by'] === null ? null : (int) $issued['issued_by'],
            'issued_by_type'        => $issued['issued_by_type'],
            'revoked_at'            => $issued['revoked_at'],
            'revoked_by'            => $issued['revoked_by'] === null ? null : (int) $issued['revoked_by'],
            'revoke_reason'         => $issued['revoke_reason'],
            'created_at'            => $issued['created_at'],
        ];
    }

    /**
     * Original PDF (stored copy, rebuilt from the snapshot if missing or altered).
     *
     * @return array{pdf:string,file_name:string}
     */
    public function download(array $user, int $id): array
    {
        $issued = $this->requireIssued($user['branch_id'], $id);
        if ($issued['status'] === 'revoked') {
            throw CertificateException::conflict('This certificate has been revoked and can no longer be downloaded.', 'CERTIFICATE_REVOKED');
        }
        $bytes = $this->pdf->read($issued['pdf_path']);
        if ($bytes === null || $issued['pdf_sha256'] === null || !hash_equals((string) $issued['pdf_sha256'], hash('sha256', $bytes))) {
            if ($bytes !== null) {
                log_message('error', 'Stored certificate PDF hash mismatch for issued #' . $id . ' - regenerating from snapshot.');
            }
            $bytes = $this->storeIssuedPdf($user['branch_id'], $id);
        }
        $this->model->incrementIssuedCounter($user['branch_id'], $id, 'download_count');
        $this->audit($user, 'issued', $id, (int) $issued['request_id'], 'certificate_downloaded', []);

        return ['pdf' => $bytes, 'file_name' => $this->fileName($issued['certificate_no'])];
    }

    /**
     * Duplicate copy marked with the reprint watermark.
     *
     * @return array{pdf:string,file_name:string}
     */
    public function reprint(array $user, int $id, array $input): array
    {
        $this->rejectUnknown($input, ['reason']);
        $issued = $this->requireIssued($user['branch_id'], $id);
        if ($issued['status'] === 'revoked') {
            throw CertificateException::conflict('This certificate has been revoked and cannot be reprinted.', 'CERTIFICATE_REVOKED');
        }
        $reason = $this->remarks($input['reason'] ?? null, false);
        $watermark = (string) $this->settings($user['branch_id'])['pdf']['reprint_watermark_text'];
        $bytes = $this->pdf->render($this->renderer->renderDocument([$this->issuedPage($user['branch_id'], $issued, $watermark)]));
        $this->model->incrementIssuedCounter($user['branch_id'], $id, 'print_count');
        $this->audit($user, 'issued', $id, (int) $issued['request_id'], 'certificate_reprinted', ['reason' => $reason, 'print_no' => (int) $issued['print_count'] + 1]);

        return ['pdf' => $bytes, 'file_name' => $this->fileName($issued['certificate_no'] . '-duplicate')];
    }

    /**
     * Several issued certificates in one PDF (one page each) for printing.
     *
     * @return array{pdf:string,file_name:string,count:int}
     */
    public function bulkDownload(array $user, array $input): array
    {
        $this->rejectUnknown($input, ['issued_ids', 'batch_ref']);
        $max = (int) $this->config['certificate_max_bulk_download'];
        if (!empty($input['batch_ref'])) {
            if (!is_string($input['batch_ref']) || !preg_match('/^[a-f0-9]{32}$/', $input['batch_ref'])) {
                throw CertificateException::validation([['field' => 'batch_ref', 'message' => 'Invalid batch_ref.']]);
            }
            $ids = array_column($this->model->listIssued($user['branch_id'], ['batch_ref' => $input['batch_ref'], 'status' => 'issued'], 0, $max + 1, 'id', 'ASC')['rows'], 'id');
        } else {
            $ids = $input['issued_ids'] ?? null;
            if (!is_array($ids) || !array_is_list($ids) || $ids === [] || array_filter($ids, static fn ($id) => !is_int($id) || $id <= 0) !== []) {
                throw CertificateException::validation([['field' => 'issued_ids', 'message' => 'issued_ids must be a non-empty list of ids (or pass batch_ref).']]);
            }
        }
        if ($ids === []) {
            throw CertificateException::notFound('Issued certificates for this batch');
        }
        if (count($ids) > $max) {
            throw CertificateException::validation([['field' => 'issued_ids', 'message' => sprintf('At most %d certificates per combined PDF.', $max)]]);
        }

        $pages = [];
        $pageKey = null;
        foreach (array_map('intval', $ids) as $issuedId) {
            $issued = $this->requireIssued($user['branch_id'], $issuedId);
            if ($issued['status'] === 'revoked') {
                throw CertificateException::conflict(sprintf('Certificate %s is revoked - remove it from the selection.', $issued['certificate_no']), 'CERTIFICATE_REVOKED');
            }
            $key = $issued['page_size'] . '/' . $issued['orientation'];
            if ($pageKey !== null && $key !== $pageKey) {
                throw CertificateException::validation([['field' => 'issued_ids', 'message' => 'All selected certificates must use the same page size and orientation.']]);
            }
            $pageKey = $key;
            $pages[] = $this->issuedPage($user['branch_id'], $issued, '');
            $this->model->incrementIssuedCounter($user['branch_id'], $issuedId, 'download_count');
        }
        $this->audit($user, 'issued', 0, null, 'certificates_bulk_downloaded', ['issued_ids' => array_map('intval', $ids)]);

        return ['pdf' => $this->pdf->render($this->renderer->renderDocument($pages)), 'file_name' => 'certificates-' . date('Ymd-His') . '.pdf', 'count' => count($pages)];
    }

    /**
     * @return array<string,mixed>
     */
    public function revoke(array $user, int $id, array $input): array
    {
        $this->rejectUnknown($input, ['reason']);
        $reason = $this->remarks($input['reason'] ?? null, true);

        $this->model->begin();
        try {
            $issued = $this->model->getIssued($user['branch_id'], $id, true);
            if ($issued === null) {
                throw CertificateException::notFound('Issued certificate');
            }
            if ($issued['status'] === 'revoked') {
                throw CertificateException::conflict('This certificate is already revoked.', 'ALREADY_REVOKED');
            }
            $this->model->updateIssued($user['branch_id'], $id, [
                'status'          => 'revoked',
                'revoked_at'      => date('Y-m-d H:i:s'),
                'revoked_by'      => $user['id'],
                'revoked_by_type' => $user['type'],
                'revoke_reason'   => $reason,
            ]);
            $this->model->revokeTokens($user['branch_id'], $id, (string) $reason);
            $this->model->updateRequestIfStatus($user['branch_id'], (int) $issued['request_id'], 'issued', ['status' => 'revoked']);
            $this->model->commit();
        } catch (Throwable $throwable) {
            $this->model->rollback();
            throw $throwable;
        }
        $this->audit($user, 'issued', $id, (int) $issued['request_id'], 'certificate_revoked', ['reason' => $reason, 'certificate_no' => $issued['certificate_no']]);

        return $this->getIssued($user, $id);
    }

    /**
     * @return array<string,mixed>
     */
    public function history(array $user, int $issuedId): array
    {
        $issued = $this->requireIssued($user['branch_id'], $issuedId);
        $logs = $this->model->listAudit($user['branch_id'], ['request_id' => (int) $issued['request_id']], 0, 500);

        return [
            'certificate_no' => $issued['certificate_no'],
            'request_id'     => (int) $issued['request_id'],
            'approvals'      => $this->castApprovals($this->model->listApprovals($user['branch_id'], (int) $issued['request_id'])),
            'events'         => $this->castAudit($logs['rows']),
        ];
    }

    /**
     * Renders, stores and records the original PDF of an issued certificate.
     */
    private function storeIssuedPdf(int $branchID, int $issuedId): string
    {
        $issued = $this->requireIssued($branchID, $issuedId);
        $watermark = (string) $this->settings($branchID)['pdf']['watermark_text'];
        $bytes = $this->pdf->render($this->renderer->renderDocument([$this->issuedPage($branchID, $issued, $watermark)]));
        $relative = $this->pdf->store($bytes, $this->schema, $branchID, 'issued', 'pdf');
        $this->model->updateIssued($branchID, $issuedId, ['pdf_path' => $relative, 'pdf_sha256' => hash('sha256', $bytes)]);

        return $bytes;
    }

    /**
     * @return array<string,mixed>
     */
    private function issuedPage(int $branchID, array $issued, string $watermark): array
    {
        $type = $this->requireType($branchID, (int) $issued['certificate_type_id']);
        $snapshot = (array) $this->json($issued['data_snapshot']);
        $images = [];
        foreach ((array) ($snapshot['_images'] ?? []) as $key => $relative) {
            $images[$key] = $this->pdf->resolve((string) $relative);
        }
        unset($snapshot['_images']);

        return $this->buildPage($branchID, $type, (array) $this->json($issued['template_config']), $snapshot, $watermark, (string) ($snapshot['certificate']['verification_url'] ?? ''), $images);
    }

    /**
     * Copies the ERP images a certificate may print (logo, photo) into secure
     * storage so the issued certificate never depends on live upload files.
     *
     * @return array<string,string> image key => relative storage path
     */
    private function freezeImages(int $branchID, string $entityType, int $entityId): array
    {
        $frozen = [];
        $sources = ['school_logo' => $this->schoolLogoPath($branchID)];
        if ($entityType === 'student') {
            $student = $this->provider->student($branchID, $entityId, 0);
            $sources['student_photo'] = $student !== null && $student['_photo_file'] !== '' ? $this->provider->imagePath('student_photo', $student['_photo_file']) : null;
        } else {
            $staff = $this->provider->staff($branchID, $entityId);
            $sources['staff_photo'] = $staff !== null && $staff['_photo_file'] !== '' ? $this->provider->imagePath('staff_photo', $staff['_photo_file']) : null;
        }
        foreach ($sources as $key => $path) {
            $dataUri = CertificateDataProvider::imageDataUri($path);
            if ($dataUri === null) {
                continue;
            }
            [$meta, $payload] = explode(',', $dataUri, 2);
            $extension = strpos($meta, 'png') !== false ? 'png' : (strpos($meta, 'gif') !== false ? 'gif' : 'jpg');
            $frozen[$key] = $this->pdf->store((string) base64_decode($payload), $this->schema, $branchID, 'issued', $extension);
        }

        return $frozen;
    }

    /**
     * @param array<string,?string>|null $imagePaths image key => absolute path (null = resolve live ERP images)
     * @return array<string,mixed>
     */
    private function buildPage(int $branchID, array $type, array $config, array $snapshot, string $watermark, ?string $qrText, ?array $imagePaths): array
    {
        $images = [];
        foreach ((array) $imagePaths as $key => $path) {
            $images[$key] = CertificateDataProvider::imageDataUri($path);
        }
        $result = $this->validator->validate($config, $this->placeholderTypesFor($type), $type['entity_type']);
        foreach ($this->model->getAssets($branchID, $result['asset_ids'], true) as $asset) {
            $images['asset:' . $asset['id']] = CertificateDataProvider::imageDataUri($this->pdf->resolve($asset['stored_path']));
        }
        $qrText ??= (string) ($snapshot['certificate']['verification_url'] ?? 'PREVIEW');

        return [
            'config'            => $config,
            'data'              => $snapshot,
            'placeholder_types' => $this->placeholderTypesFor($type),
            'context'           => [
                'images'         => $images,
                'qr_data_uri'    => $qrText !== '' ? $this->pdf->qrDataUri($qrText) : null,
                'date_format'    => (string) $this->settings($branchID)['date_format'],
                'watermark_text' => $watermark,
            ],
        ];
    }

    private function requireIssued(int $branchID, int $id): array
    {
        $issued = $this->model->getIssued($branchID, $id);
        if ($issued === null) {
            throw CertificateException::notFound('Issued certificate');
        }

        return $issued;
    }

    // ==================================================================
    // Public verification
    // ==================================================================

    /**
     * @return array<string,mixed>
     */
    public function verify(int $branchID, string $token): array
    {
        $invalid = new CertificateException(404, 'This certificate could not be verified. Check the link or contact the issuing school.', 'VERIFICATION_FAILED');
        $settings = $this->settings($branchID);
        if (!$settings['verification']['enabled']) {
            throw $invalid;
        }
        $row = $this->model->findToken(hash('sha256', $token));
        if ($row === null || (int) $row['fk_branchID'] !== $branchID) {
            throw $invalid;
        }
        $issued = $this->model->getIssuedByIdOnly((int) $row['issued_id']);
        if ($issued === null || (int) $issued['fk_branchID'] !== $branchID) {
            throw $invalid;
        }
        $this->model->touchToken((int) $row['id']);

        $status = 'valid';
        if ($issued['status'] === 'revoked' || $row['status'] === 'revoked') {
            $status = 'revoked';
        } elseif ($row['expires_at'] !== null && strtotime((string) $row['expires_at']) < time()) {
            $status = 'expired';
        }

        $name = (string) $issued['entity_name'];
        $holder = match ($settings['verification']['holder_name_mode']) {
            'full'   => $name,
            'hidden' => null,
            default  => $this->maskName($name),
        };

        return [
            'valid'            => $status === 'valid',
            'status'           => $status,
            'certificate_no'   => $issued['certificate_no'],
            'certificate_type' => $issued['certificate_type_name'],
            'issue_date'       => $issued['issue_date'],
            'holder_name'      => $holder,
            'institution'      => $this->provider->school($branchID)['name'],
            'revoked_on'       => $status === 'revoked' ? substr((string) $issued['revoked_at'], 0, 10) : null,
        ];
    }

    public function maskName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $masked = [];
        foreach ($parts as $index => $part) {
            if ($part === '') {
                continue;
            }
            $masked[] = $index === 0 ? $part : mb_substr($part, 0, 1) . '.';
        }

        return implode(' ', $masked);
    }

    private function verificationUrl(int $branchID, string $token): string
    {
        $base = (string) $this->settings($branchID)['verification']['base_url'];
        if ($base === '') {
            $base = (string) ($this->config['certificate_verification_base_url'] ?? '');
        }
        if ($base === '') {
            $base = rtrim((string) $this->config['api_base_url'], '/') . '/api/certificates/verify';
        }

        return rtrim($base, '/') . '/' . rawurlencode($token);
    }

    // ==================================================================
    // Settings, reports, audit, assets, entities
    // ==================================================================

    /**
     * @return array<string,mixed>
     */
    public function getSettings(array $user, array $roles): array
    {
        // settings.types is an object keyed by type code - keep it "{}" (not "[]") in JSON when empty.
        $settings = $this->settings($user['branch_id']);
        $settings['types'] = (object) $settings['types'];
        $defaults = CertificateSettingsService::DEFAULTS;
        $defaults['types'] = new stdClass();

        return ['settings' => $settings, 'available_roles' => $roles, 'defaults' => $defaults];
    }

    /**
     * @return array<string,mixed>
     */
    public function updateSettings(array $user, array $input, array $roles): array
    {
        $current = $this->settings($user['branch_id']);
        $codes = array_column($this->model->listTypes($user['branch_id']), 'code');
        $next = $this->settingsService->applyUpdate($current, $input, $codes, (int) $this->config['certificate_max_bulk_entities']);
        $this->model->saveSettings($user['branch_id'], (string) json_encode($next), $user['id'], $user['type']);
        unset($this->settingsCache[$user['branch_id']]);

        $changed = [];
        foreach ($next as $key => $value) {
            if ($value !== ($current[$key] ?? null)) {
                $changed[$key] = ['from' => $current[$key] ?? null, 'to' => $value];
            }
        }
        $this->audit($user, 'settings', (int) $user['branch_id'], null, 'settings_updated', ['changed' => $changed]);

        return $this->getSettings($user, $roles);
    }

    /**
     * @return array<string,mixed>
     */
    public function report(array $user, array $input): array
    {
        $from = (string) ($input['from_date'] ?? date('Y-m-01', strtotime('-11 months')));
        $to = (string) ($input['to_date'] ?? date('Y-m-d'));
        foreach (['from_date' => $from, 'to_date' => $to] as $field => $date) {
            $parsed = DateTime::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                throw CertificateException::validation([['field' => $field, 'message' => $field . ' must be YYYY-MM-DD.']]);
            }
        }
        if ($from > $to) {
            throw CertificateException::validation([['field' => 'from_date', 'message' => 'from_date must not be after to_date.']]);
        }
        $typeId = !empty($input['certificate_type_id']) ? (int) $input['certificate_type_id'] : null;
        $raw = $this->model->report($user['branch_id'], $from, $to, $typeId);

        $byType = [];
        foreach ($this->model->listTypes($user['branch_id']) as $type) {
            if ($typeId !== null && (int) $type['id'] !== $typeId) {
                continue;
            }
            $byType[(int) $type['id']] = [
                'certificate_type_id' => (int) $type['id'], 'code' => $type['code'], 'name' => $type['name'],
                'requests' => array_fill_keys(CertificateWorkflow::STATUSES, 0), 'issued' => 0, 'revoked' => 0, 'reprints' => 0, 'downloads' => 0,
            ];
        }
        foreach ($raw['requests'] as $row) {
            if (isset($byType[(int) $row['certificate_type_id']])) {
                $byType[(int) $row['certificate_type_id']]['requests'][$row['status']] = (int) $row['c'];
            }
        }
        $totals = ['issued' => 0, 'revoked' => 0, 'reprints' => 0, 'downloads' => 0];
        foreach ($raw['issued'] as $row) {
            $id = (int) $row['certificate_type_id'];
            if (!isset($byType[$id])) {
                continue;
            }
            $byType[$id][$row['status']] += (int) $row['c'];
            $byType[$id]['reprints'] += (int) $row['reprints'];
            $byType[$id]['downloads'] += (int) $row['downloads'];
            $totals[$row['status']] += (int) $row['c'];
            $totals['reprints'] += (int) $row['reprints'];
            $totals['downloads'] += (int) $row['downloads'];
        }

        return [
            'from_date'        => $from,
            'to_date'          => $to,
            'totals'           => $totals,
            'by_type'          => array_values($byType),
            'by_month'         => array_map(static fn (array $row): array => ['month' => $row['month'], 'issued' => (int) $row['issued'], 'revoked' => (int) $row['revoked']], $raw['monthly']),
            'pending_by_level' => array_map(static fn (array $row): array => ['level' => (int) $row['current_level'], 'count' => (int) $row['c']], $raw['pending_by_level']),
        ];
    }

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function auditLogs(array $user, array $filters, int $offset, int $limit): array
    {
        $result = $this->model->listAudit($user['branch_id'], $filters, $offset, $limit);
        $result['rows'] = $this->castAudit($result['rows']);

        return $result;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function castAudit(array $rows): array
    {
        return array_map(function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['object_id'] = (int) $row['object_id'];
            $row['request_id'] = $row['request_id'] === null ? null : (int) $row['request_id'];
            $row['actor_id'] = $row['actor_id'] === null ? null : (int) $row['actor_id'];
            $row['details'] = $this->json($row['details']);

            return $row;
        }, $rows);
    }

    /**
     * Validates, re-encodes (strips metadata/payloads) and stores a template image.
     *
     * @param array{tmp_name:string,name:string,size:int,error:int} $file
     * @return array<string,mixed>
     */
    public function uploadAsset(array $user, array $file, string $kind, ?string $label): array
    {
        if (!in_array($kind, ['logo', 'signature', 'seal', 'background', 'image'], true)) {
            throw CertificateException::validation([['field' => 'kind', 'message' => 'kind must be logo, signature, seal, background or image.']]);
        }
        if ($label !== null && mb_strlen($label) > 150) {
            throw CertificateException::validation([['field' => 'label', 'message' => 'label must be at most 150 characters.']]);
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw CertificateException::validation([['field' => 'file', 'message' => 'Upload an image file in the "file" field.']]);
        }
        $maxBytes = (int) $this->config['certificate_asset_max_bytes'];
        if ((int) $file['size'] > $maxBytes) {
            throw CertificateException::validation([['field' => 'file', 'message' => sprintf('The image must be smaller than %d KB.', $maxBytes / 1024)]]);
        }
        $info = @getimagesize((string) $file['tmp_name']);
        $mime = is_array($info) ? (string) $info['mime'] : '';
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw CertificateException::validation([['field' => 'file', 'message' => 'Only PNG, JPEG and WebP images are allowed.']]);
        }
        [$width, $height] = $info;
        $maxDimension = (int) $this->config['certificate_asset_max_dimension'];
        if ($width < 1 || $height < 1 || $width > $maxDimension || $height > $maxDimension) {
            throw CertificateException::validation([['field' => 'file', 'message' => sprintf('Image dimensions must be at most %dx%d pixels.', $maxDimension, $maxDimension)]]);
        }

        $image = match ($mime) {
            'image/png'  => @imagecreatefrompng((string) $file['tmp_name']),
            'image/jpeg' => @imagecreatefromjpeg((string) $file['tmp_name']),
            default      => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp((string) $file['tmp_name']) : false,
        };
        if ($image === false) {
            throw CertificateException::validation([['field' => 'file', 'message' => 'The image could not be read.']]);
        }
        // Re-encode: keeps transparency for PNG/WebP sources, drops EXIF and anything appended to the file.
        imagesavealpha($image, true);
        ob_start();
        $mime === 'image/jpeg' ? imagejpeg($image, null, 90) : imagepng($image, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        $storedMime = $mime === 'image/jpeg' ? 'image/jpeg' : 'image/png';

        try {
            $relative = $this->pdf->storeRemoteAsset($bytes, (int) $user['branch_id'], $storedMime === 'image/png' ? 'png' : 'jpg', $storedMime);
        } catch (RuntimeException $e) {
            log_message('error', 'Certificate asset upload: ' . $e->getMessage());
            throw CertificateException::validation([['field' => 'file', 'message' => 'The image could not be uploaded to the image server. Please try again.']]);
        }
        $id = $this->model->insertAsset([
            'fk_branchID'     => $user['branch_id'],
            'kind'            => $kind,
            'label'           => $label,
            'original_name'   => mb_substr(basename((string) $file['name']), 0, 255),
            'stored_path'     => $relative,
            'mime_type'       => $storedMime,
            'size_bytes'      => strlen($bytes),
            'width_px'        => $width,
            'height_px'       => $height,
            'sha256'          => hash('sha256', $bytes),
            'created_by'      => $user['id'],
            'created_by_type' => $user['type'],
        ]);
        $this->audit($user, 'asset', (int) $id, null, 'asset_uploaded', ['kind' => $kind, 'size' => strlen($bytes)]);

        return ['id' => (int) $id, 'kind' => $kind, 'label' => $label, 'mime_type' => $storedMime, 'size_bytes' => strlen($bytes), 'width_px' => $width, 'height_px' => $height];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listAssets(array $user, ?string $kind): array
    {
        return array_map(static function (array $row): array {
            foreach (['id', 'size_bytes', 'width_px', 'height_px'] as $key) {
                $row[$key] = (int) $row[$key];
            }

            return $row;
        }, $this->model->listAssets($user['branch_id'], $kind));
    }

    /**
     * @return array{bytes:string,mime:string}
     */
    public function assetContent(array $user, int $id): array
    {
        $asset = $this->model->getAsset($user['branch_id'], $id);
        $bytes = $asset === null ? null : $this->pdf->read($asset['stored_path']);
        if ($bytes === null) {
            throw CertificateException::notFound('Asset');
        }

        // Trust the bytes over the stored column - the image server may re-encode.
        $info = @getimagesizefromstring($bytes);

        return ['bytes' => $bytes, 'mime' => is_array($info) ? (string) $info['mime'] : (string) $asset['mime_type']];
    }

    public function deleteAsset(array $user, int $id): void
    {
        if (!$this->model->softDeleteAsset($user['branch_id'], $id)) {
            throw CertificateException::notFound('Asset');
        }
        $this->audit($user, 'asset', $id, null, 'asset_deleted', []);
    }

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function searchEntities(array $user, array $input, int $offset, int $limit): array
    {
        $entityType = (string) ($input['entity_type'] ?? '');
        if (!in_array($entityType, ['student', 'staff'], true)) {
            throw CertificateException::validation([['field' => 'entity_type', 'message' => 'entity_type must be student or staff.']]);
        }
        $filters = array_intersect_key($input, array_flip(['search', 'class_id', 'section_id', 'status']));
        if ($entityType === 'student') {
            $filters['session_id'] = $this->sessionFor($user, $input['academic_session_id'] ?? null);
        }

        return $this->provider->searchEntities($user['branch_id'], $entityType, $filters, $offset, $limit);
    }

    // ==================================================================
    // Helpers
    // ==================================================================

    private function sessionFor(array $user, $requested): int
    {
        if ($requested !== null && $requested !== '') {
            $sessionId = (int) $requested;
            if ($sessionId <= 0 || !$this->provider->sessionExists($user['branch_id'], $sessionId)) {
                throw CertificateException::validation([['field' => 'academic_session_id', 'message' => 'Unknown academic session for this school.']]);
            }

            return $sessionId;
        }

        return $user['session_id'] > 0 ? $user['session_id'] : $this->provider->activeSessionId($user['branch_id']);
    }

    private function schoolLogoPath(int $branchID): ?string
    {
        $logo = (string) ($this->provider->school($branchID)['_logo_file'] ?? '');

        return $logo === '' ? null : $this->provider->imagePath('school_logo', $logo);
    }

    /**
     * @param mixed $value
     */
    private function remarks($value, bool $required): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ($required && $text === '') {
            throw CertificateException::validation([['field' => 'remarks', 'message' => 'Remarks are required for this action.']]);
        }
        if (mb_strlen($text) > 500) {
            throw CertificateException::validation([['field' => 'remarks', 'message' => 'Remarks must be at most 500 characters.']]);
        }

        return $text === '' ? null : $text;
    }

    /**
     * @param array<string,mixed> $input
     * @param list<string>        $allowed
     */
    private function rejectUnknown(array $input, array $allowed): void
    {
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw CertificateException::validation(array_map(static fn ($key): array => ['field' => (string) $key, 'message' => 'Unknown property.'], array_values($unknown)));
        }
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function arrayValue($value)
    {
        return is_string($value) ? json_decode($value, true) : $value;
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function json($value)
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) ? json_decode($value, true) : $value;
    }

    private function fileName(string $certificateNo): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9_\-]+/', '_', $certificateNo), '_') . '.pdf';
    }

    private function audit(array $user, string $objectType, int $objectId, ?int $requestId, string $action, array $details): void
    {
        $this->model->audit([
            'fk_branchID' => $user['branch_id'],
            'object_type' => $objectType,
            'object_id'   => $objectId,
            'request_id'  => $requestId,
            'action'      => $action,
            'actor_id'    => $user['id'] ?? null,
            'actor_type'  => $user['type'] ?? null,
            'ip_address'  => isset($user['ip']) ? mb_substr((string) $user['ip'], 0, 45) : null,
            'user_agent'  => isset($user['user_agent']) ? mb_substr((string) $user['user_agent'], 0, 255) : null,
            'details'     => $details === [] ? null : json_encode($details),
        ]);
    }
}
