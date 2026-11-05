<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';
require_once __DIR__ . '/AdmissionFormSchema.php';

/**
 * Admission form builder storage (school database).
 *
 * - One editable DRAFT per school (admission_forms). Saving the draft never
 *   affects applicants.
 * - PUBLISH copies the draft into admission_form_versions as an immutable,
 *   numbered version and points the chosen sessions'
 *   admission_settings.active_form_version_id at it. Publishing an
 *   unchanged draft reuses the latest version instead of creating a copy.
 * - Applications (Phase 4) store the version id they were filled with, so
 *   a later form change never breaks an old application.
 */
final class AdmissionFormService
{
    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
    }

    public function assertInstalled(): void
    {
        $count = (int) $this->db()->query(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('admission_forms','admission_form_versions','admission_settings')"
        )->row()->c;
        if ($count !== 3) {
            throw new AdmissionException(503, 'Online admission form builder is not installed for this school yet. Please run docs/Online Admssion/school-online-admission.sql on this school database.');
        }
    }

    // ----------------------------------------------------------------
    // Draft
    // ----------------------------------------------------------------

    public function getDraft(int $branchID, int $userID): array
    {
        $this->assertInstalled();
        $form = $this->formRow($branchID) ?? $this->createDefault($branchID, $userID);
        return $this->draftPayload($branchID, $form);
    }

    public function saveDraft(int $branchID, int $userID, $schema): array
    {
        $this->assertInstalled();
        $normalized = AdmissionFormSchema::normalize($schema);
        $form = $this->formRow($branchID) ?? $this->createDefault($branchID, $userID);
        $this->db()->update('admission_forms', [
            'schema_json' => $this->encode($normalized),
            'checksum' => AdmissionFormSchema::checksum($normalized),
            'updated_by' => $userID,
        ], ['id' => (int) $form['id']]);
        return $this->draftPayload($branchID, $this->formRow($branchID));
    }

    /** Puts the draft back to the default template (published versions are untouched). */
    public function resetDraft(int $branchID, int $userID): array
    {
        return $this->saveDraft($branchID, $userID, AdmissionFormSchema::defaultSchema());
    }

    // ----------------------------------------------------------------
    // Publish / versions
    // ----------------------------------------------------------------

    /**
     * @param int[]|null $sessionIDs sessions to switch to the new version;
     *                               null = every session that has admission settings
     */
    public function publish(int $branchID, int $userID, ?array $sessionIDs, ?string $note): array
    {
        $this->assertInstalled();
        $db = $this->db();
        $db->trans_begin();
        try {
            $form = $db->query('SELECT * FROM admission_forms WHERE fk_branchID = ? LIMIT 1 FOR UPDATE', [$branchID])->row_array();
            if (!$form) {
                throw new AdmissionException(400, 'Open and save the form first');
            }
            // Re-validate: the catalog may have changed since the draft was saved.
            $schema = AdmissionFormSchema::normalize(json_decode((string) $form['schema_json'], true));
            $checksum = AdmissionFormSchema::checksum($schema);

            $latest = $this->latestVersion((int) $form['id']);
            $created = false;
            if ($latest && $latest['checksum'] === $checksum) {
                $version = $latest;
            } else {
                $versionNo = $latest ? (int) $latest['version_no'] + 1 : 1;
                $db->insert('admission_form_versions', [
                    'fk_branchID' => $branchID,
                    'form_id' => (int) $form['id'],
                    'version_no' => $versionNo,
                    'schema_json' => $this->encode($schema),
                    'checksum' => $checksum,
                    'note' => $note !== null && trim($note) !== '' ? mb_substr(trim(strip_tags($note)), 0, 255) : null,
                    'published_by' => $userID,
                ]);
                $version = $this->versionRow($branchID, (int) $db->insert_id());
                $created = true;
            }

            $assigned = $this->assignVersion($branchID, (int) $version['id'], $sessionIDs);
            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }

        return [
            'created_new_version' => $created,
            'version' => $this->versionSummary($version),
            'assigned_sessions' => $assigned,
        ];
    }

    public function listVersions(int $branchID): array
    {
        $this->assertInstalled();
        $rows = $this->db()->select('v.id, v.version_no, v.note, v.published_by, v.published_at, v.checksum,
                JSON_LENGTH(v.schema_json, "$.sections") AS section_count', false)
            ->from('admission_form_versions v')
            ->where('v.fk_branchID', $branchID)
            ->order_by('v.version_no', 'desc')
            ->get()->result_array();
        $usage = $this->versionUsage($branchID);
        return array_map(fn (array $row) => $this->versionSummary($row) + ['used_by_sessions' => $usage[(int) $row['id']] ?? []], $rows);
    }

    public function getVersion(int $branchID, int $versionID): array
    {
        $this->assertInstalled();
        $row = $this->versionRow($branchID, $versionID);
        if (!$row) {
            throw new AdmissionException(404, 'Form version not found');
        }
        return $this->versionSummary($row) + [
            'used_by_sessions' => $this->versionUsage($branchID)[(int) $row['id']] ?? [],
            'schema' => json_decode((string) $row['schema_json'], true),
        ];
    }

    /** Point one session at a published version (e.g. roll back to an earlier one). */
    public function assign(int $branchID, int $userID, int $sessionID, int $versionID): array
    {
        $this->assertInstalled();
        if (!$this->versionRow($branchID, $versionID)) {
            throw new AdmissionException(404, 'Form version not found');
        }
        if ($sessionID <= 0) {
            throw new AdmissionException(400, 'session_id is required');
        }
        $assigned = $this->assignVersion($branchID, $versionID, [$sessionID]);
        $this->db()->update('admission_settings', ['updated_by' => $userID], ['fk_branchID' => $branchID, 'session_id' => $sessionID]);
        return ['version_id' => $versionID, 'assigned_sessions' => $assigned];
    }

    // ----------------------------------------------------------------
    // Preview / public form
    // ----------------------------------------------------------------

    /**
     * What an applicant will see. $versionID null = the current draft.
     * $classID null = every field (no class filter).
     */
    public function preview(int $branchID, int $userID, ?int $versionID, ?int $classID): array
    {
        $this->assertInstalled();
        if ($versionID !== null) {
            $row = $this->versionRow($branchID, $versionID);
            if (!$row) {
                throw new AdmissionException(404, 'Form version not found');
            }
            $schema = json_decode((string) $row['schema_json'], true);
        } else {
            $form = $this->formRow($branchID) ?? $this->createDefault($branchID, $userID);
            $schema = json_decode((string) $form['schema_json'], true);
        }
        $schema = AdmissionFormSchema::forClass($this->resolveOptions($branchID, $schema), $classID);
        return [
            'source' => $versionID !== null ? 'version' : 'draft',
            'class_id' => $classID,
            'schema' => AdmissionFormSchema::publicView($schema),
            'documents' => AdmissionFormSchema::fileFields($schema, null),
        ];
    }

    /**
     * Public form for one session + class (tenant already activated from
     * the school code). Only for an enabled session with a published form
     * and an open class.
     */
    public function publicForm(int $branchID, int $sessionID, int $classID): array
    {
        $this->assertInstalled();
        $setting = $this->db()->select('id, session_id, is_enabled, active_form_version_id')->from('admission_settings')
            ->where('fk_branchID', $branchID)->where('session_id', $sessionID)->limit(1)->get()->row_array();
        if (!$setting || (int) $setting['is_enabled'] !== 1) {
            throw new AdmissionException(404, 'Admission is not available for this session');
        }
        if ($setting['active_form_version_id'] === null) {
            throw new AdmissionException(404, 'The admission form for this session is not published yet');
        }
        $classOpen = $this->db()->select('id')->from('admission_setting_classes')
            ->where('setting_id', (int) $setting['id'])->where('class_id', $classID)->where('is_open', 1)
            ->limit(1)->get()->num_rows() > 0;
        if (!$classOpen) {
            throw new AdmissionException(404, 'Admission is not open for this class');
        }
        $row = $this->versionRow($branchID, (int) $setting['active_form_version_id']);
        if (!$row) {
            throw new AdmissionException(404, 'The admission form for this session is not published yet');
        }
        $schema = AdmissionFormSchema::forClass($this->resolveOptions($branchID, json_decode((string) $row['schema_json'], true)), $classID);
        return [
            'form_version_id' => (int) $row['id'],
            'version_no' => (int) $row['version_no'],
            'session_id' => $sessionID,
            'class_id' => $classID,
            'schema' => AdmissionFormSchema::publicView($schema),
            'documents' => AdmissionFormSchema::fileFields($schema, null),
        ];
    }

    /** Fills options that come from school masters (category -> categories table). */
    public function resolveOptions(int $branchID, array $schema): array
    {
        $categories = null;
        foreach ($schema['sections'] as &$section) {
            foreach ($section['fields'] as &$field) {
                if (($field['options_source'] ?? null) === 'categories') {
                    if ($categories === null) {
                        $rows = $this->db()->select('id, category')->from('categories')
                            ->where('fk_branchID', $branchID)->where('is_active', 'yes')
                            ->order_by('category', 'asc')->get()->result_array();
                        $categories = array_map(static fn (array $r) => ['value' => (string) $r['id'], 'label' => $r['category']], $rows);
                    }
                    $field['options'] = $categories;
                }
            }
            unset($field);
        }
        unset($section);
        return $schema;
    }

    // ----------------------------------------------------------------
    // Internals
    // ----------------------------------------------------------------

    private function draftPayload(int $branchID, array $form): array
    {
        $schema = json_decode((string) $form['schema_json'], true);
        $latest = $this->latestVersion((int) $form['id']);
        return [
            'form_id' => (int) $form['id'],
            'schema' => $this->resolveOptions($branchID, $schema),
            'checksum' => $form['checksum'],
            'updated_at' => $form['updated_at'],
            'latest_version' => $latest ? $this->versionSummary($latest) : null,
            'has_unpublished_changes' => !$latest || $latest['checksum'] !== $form['checksum'],
            'meta' => $this->meta(),
        ];
    }

    /** Builder catalog for the UI: types, presets, file rules, system fields. */
    private function meta(): array
    {
        $presets = [];
        foreach (AdmissionFormSchema::PRESETS as $key => [$pattern, $message]) {
            $presets[] = ['key' => $key, 'description' => 'Value ' . $message];
        }
        return [
            'field_types' => AdmissionFormSchema::TYPES,
            'option_types' => ['select', 'radio', 'checkbox'],
            'text_presets' => $presets,
            'file_types' => AdmissionFormSchema::FILE_TYPES,
            'max_file_kb' => AdmissionFormSchema::MAX_FILE_KB,
            'system_sections' => array_keys(AdmissionFormSchema::systemSections()),
            'mandatory_fields' => ['first_name', 'dob', 'gender', 'guardian_phone'],
        ];
    }

    private function createDefault(int $branchID, int $userID): array
    {
        $schema = AdmissionFormSchema::defaultSchema();
        $this->db()->query(
            'INSERT IGNORE INTO admission_forms (fk_branchID, schema_json, checksum, updated_by) VALUES (?, ?, ?, ?)',
            [$branchID, $this->encode($schema), AdmissionFormSchema::checksum($schema), $userID]
        );
        return $this->formRow($branchID);
    }

    /** @param int[]|null $sessionIDs */
    private function assignVersion(int $branchID, int $versionID, ?array $sessionIDs): array
    {
        $query = $this->db()->select('s.id, s.session_id, ay.name AS session_name')
            ->from('admission_settings s')
            ->join('academy_years ay', 'ay.id = s.session_id', 'left')
            ->where('s.fk_branchID', $branchID);
        if ($sessionIDs !== null) {
            $sessionIDs = array_values(array_unique(array_filter(array_map('intval', $sessionIDs), static fn (int $id) => $id > 0)));
            if (!$sessionIDs) {
                return [];
            }
            $query->where_in('s.session_id', $sessionIDs);
        }
        $rows = $query->get()->result_array();
        if ($sessionIDs !== null && count($rows) !== count($sessionIDs)) {
            throw new AdmissionException(400, 'Save the admission settings for every chosen session first');
        }
        foreach ($rows as $row) {
            $this->db()->update('admission_settings', ['active_form_version_id' => $versionID], ['id' => (int) $row['id']]);
        }
        return array_map(static fn (array $r) => ['session_id' => (int) $r['session_id'], 'session_name' => $r['session_name']], $rows);
    }

    /** @return array<int, array<int, array{session_id:int, session_name:?string}>> */
    private function versionUsage(int $branchID): array
    {
        $rows = $this->db()->select('s.active_form_version_id, s.session_id, ay.name AS session_name')
            ->from('admission_settings s')
            ->join('academy_years ay', 'ay.id = s.session_id', 'left')
            ->where('s.fk_branchID', $branchID)
            ->where('s.active_form_version_id IS NOT NULL', null, false)
            ->get()->result_array();
        $usage = [];
        foreach ($rows as $row) {
            $usage[(int) $row['active_form_version_id']][] = ['session_id' => (int) $row['session_id'], 'session_name' => $row['session_name']];
        }
        return $usage;
    }

    private function versionSummary(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'version_no' => (int) $row['version_no'],
            'note' => $row['note'],
            'published_by' => $row['published_by'] !== null ? (int) $row['published_by'] : null,
            'published_at' => $row['published_at'],
        ];
    }

    private function latestVersion(int $formID): ?array
    {
        $row = $this->db()->select('*')->from('admission_form_versions')
            ->where('form_id', $formID)->order_by('version_no', 'desc')->limit(1)->get()->row_array();
        return $row ?: null;
    }

    private function versionRow(int $branchID, int $versionID): ?array
    {
        $row = $this->db()->select('*')->from('admission_form_versions')
            ->where('id', $versionID)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        return $row ?: null;
    }

    private function formRow(int $branchID): ?array
    {
        $row = $this->db()->select('*')->from('admission_forms')->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        return $row ?: null;
    }

    private function encode(array $schema): string
    {
        return json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return CI_DB_query_builder */
    private function db()
    {
        return $this->ci->db;
    }
}
