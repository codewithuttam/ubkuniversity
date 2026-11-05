<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';

/**
 * Per-session admission settings and the classes open for admission
 * (tenant database). Sessions, classes and sections are the existing
 * academy_years / classes / sections + class_sections rows - only their ids
 * are stored here.
 */
final class AdmissionSettingsService
{
    private const DUPLICATE_RULES = ['none', 'mobile_dob_class', 'aadhaar'];
    private const FLAG_FIELDS = [
        'require_payment_before_submit', 'allow_correction_edit', 'interview_enabled',
        'entrance_exam_enabled', 'notify_sms', 'notify_whatsapp', 'notify_email',
        // Phase 8: how parents may pay (admin switches each on / off).
        'payment_online_enabled', 'payment_offline_enabled',
    ];
    private const ALLOWED_TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'ul', 'ol', 'li', 'h3', 'h4', 'h5', 'a', 'span', 'div', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
    }

    public function isInstalled(): bool
    {
        /** @var CI_DB_driver $db */
        $db = $this->ci->db;
        return $db->query(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('admission_settings','admission_setting_classes')"
        )->row()->c == 2;
    }

    public function assertInstalled(): void
    {
        if (!$this->isInstalled()) {
            throw new AdmissionException(503, 'Online admission is not installed for this school yet. Please run docs/Online Admssion/school-online-admission.sql on this school database.');
        }
    }

    // ----------------------------------------------------------------
    // Admin reads
    // ----------------------------------------------------------------

    public function listSettings(int $branchID): array
    {
        $this->assertInstalled();
        $rows = $this->db()->select('s.*, ay.name AS session_name,
                (SELECT COUNT(*) FROM admission_setting_classes c WHERE c.setting_id = s.id AND c.is_open = 1) AS open_classes', false)
            ->from('admission_settings s')
            ->join('academy_years ay', 'ay.id = s.session_id', 'left')
            ->where('s.fk_branchID', $branchID)
            ->order_by('s.session_id', 'desc')
            ->get()->result_array();
        return array_map(fn (array $row) => $this->castSetting($row) + ['window_status' => $this->windowStatus($row)], $rows);
    }

    /** Setting + its classes + every class/section the school has (for the edit screen). */
    public function getForSession(int $branchID, int $sessionID): array
    {
        $this->assertInstalled();
        $session = $this->session($branchID, $sessionID);
        $setting = $this->settingRow($branchID, $sessionID);

        return [
            'session' => ['id' => (int) $session['id'], 'name' => $session['name'], 'start_date' => $session['start_date'], 'end_date' => $session['end_date']],
            'setting' => $setting ? $this->castSetting($setting + ['session_name' => $session['name']]) + ['window_status' => $this->windowStatus($setting)] : null,
            'classes' => $setting ? $this->settingClasses((int) $setting['id']) : [],
            'available_classes' => $this->availableClasses($branchID),
        ];
    }

    // ----------------------------------------------------------------
    // Admin writes
    // ----------------------------------------------------------------

    /** Create or update the session's settings (only the fields sent change). */
    public function save(int $branchID, int $userID, array $params): array
    {
        $this->assertInstalled();
        $sessionID = (int) ($params['session_id'] ?? 0);
        $this->session($branchID, $sessionID);
        $existing = $this->settingRow($branchID, $sessionID);

        $set = [];
        if (array_key_exists('title', $params)) {
            $set['title'] = $this->text($params['title'], 150);
        }
        foreach (['start_date', 'end_date'] as $field) {
            if (array_key_exists($field, $params)) {
                $value = trim((string) $params[$field]);
                if ($value !== '' && !$this->isValidDate($value)) {
                    throw new AdmissionException(400, "Invalid {$field}, expected YYYY-MM-DD");
                }
                $set[$field] = $value !== '' ? $value : null;
            }
        }
        $start = $set['start_date'] ?? ($existing['start_date'] ?? null);
        $end = $set['end_date'] ?? ($existing['end_date'] ?? null);
        if ($start !== null && $end !== null && $end < $start) {
            throw new AdmissionException(400, 'end_date cannot be before start_date');
        }
        if (array_key_exists('max_applications', $params)) {
            $set['max_applications'] = $this->optionalInt($params['max_applications'], 'max_applications');
        }
        if (array_key_exists('application_no_prefix', $params)) {
            $prefix = strtoupper(trim((string) $params['application_no_prefix']));
            if ($prefix !== '' && !preg_match('/^[A-Z0-9]{1,15}$/', $prefix)) {
                throw new AdmissionException(400, 'application_no_prefix must be 1-15 letters/numbers');
            }
            $set['application_no_prefix'] = $prefix !== '' ? $prefix : null;
        }
        if (array_key_exists('instructions', $params)) {
            $set['instructions'] = $this->sanitizeHtml((string) $params['instructions']);
        }
        if (array_key_exists('eligibility_text', $params)) {
            $set['eligibility_text'] = $this->sanitizeHtml((string) $params['eligibility_text']);
        }
        if (array_key_exists('terms_html', $params)) {
            $set['terms_html'] = $this->sanitizeHtml((string) $params['terms_html']);
        }
        if (array_key_exists('duplicate_rule', $params)) {
            if (!in_array($params['duplicate_rule'], self::DUPLICATE_RULES, true)) {
                throw new AdmissionException(400, 'duplicate_rule must be one of: ' . implode(', ', self::DUPLICATE_RULES));
            }
            $set['duplicate_rule'] = $params['duplicate_rule'];
        }
        foreach (self::FLAG_FIELDS as $flag) {
            if (array_key_exists($flag, $params)) {
                $set[$flag] = $this->flag($params[$flag]);
            }
        }
        if (array_key_exists('offline_payment_instructions', $params)) {
            $text = trim(strip_tags((string) $params['offline_payment_instructions']));
            if (mb_strlen($text) > 1000) {
                throw new AdmissionException(400, 'offline_payment_instructions can be at most 1000 characters');
            }
            $set['offline_payment_instructions'] = $text !== '' ? $text : null;
        }
        if (array_key_exists('is_enabled', $params)) {
            $set['is_enabled'] = $this->flag($params['is_enabled']);
        }

        if (!empty($set['is_enabled']) && ($start === null || $end === null)) {
            throw new AdmissionException(400, 'Set start_date and end_date before enabling admission');
        }

        if ($existing) {
            if (!$set) {
                throw new AdmissionException(400, 'Nothing to update');
            }
            $this->db()->update('admission_settings', $set + ['updated_by' => $userID], ['id' => (int) $existing['id']]);
        } else {
            $this->db()->insert('admission_settings', $set + [
                'fk_branchID' => $branchID,
                'session_id' => $sessionID,
                'created_by' => $userID,
            ]);
        }

        return $this->getForSession($branchID, $sessionID);
    }

    /**
     * Replaces the session's class list. Each item:
     * {class_id, section_id?, seats?, application_fee?, registration_fee?,
     *  admission_fee?, min_age?, max_age?, age_as_on_date?, is_open?}
     */
    public function saveClasses(int $branchID, int $userID, int $sessionID, array $classes): array
    {
        $this->assertInstalled();
        $this->session($branchID, $sessionID);
        $setting = $this->settingRow($branchID, $sessionID);
        if (!$setting) {
            throw new AdmissionException(400, 'Save the admission settings for this session first');
        }
        if (count($classes) > 200) {
            throw new AdmissionException(400, 'Too many classes');
        }

        $validClasses = $this->classSectionMap($branchID);
        $rows = [];
        foreach (array_values($classes) as $i => $item) {
            if (!is_array($item)) {
                throw new AdmissionException(400, 'classes[' . $i . '] is invalid');
            }
            $classID = (int) ($item['class_id'] ?? 0);
            $sectionID = (int) ($item['section_id'] ?? 0);
            $row = $i + 1;
            if (!isset($validClasses[$classID])) {
                throw new AdmissionException(400, "Row {$row}: invalid or inactive class");
            }
            if ($sectionID > 0 && !in_array($sectionID, $validClasses[$classID]['section_ids'], true)) {
                throw new AdmissionException(400, "Row {$row}: section does not belong to class {$validClasses[$classID]['class']}");
            }
            $key = $classID . ':' . $sectionID;
            if (isset($rows[$key])) {
                throw new AdmissionException(400, "Row {$row}: class/section listed twice");
            }
            $minAge = $this->optionalDecimal($item['min_age'] ?? null, "Row {$row}: min_age");
            $maxAge = $this->optionalDecimal($item['max_age'] ?? null, "Row {$row}: max_age");
            if ($minAge !== null && $maxAge !== null && $maxAge < $minAge) {
                throw new AdmissionException(400, "Row {$row}: max_age cannot be less than min_age");
            }
            $asOn = trim((string) ($item['age_as_on_date'] ?? ''));
            if ($asOn !== '' && !$this->isValidDate($asOn)) {
                throw new AdmissionException(400, "Row {$row}: invalid age_as_on_date, expected YYYY-MM-DD");
            }
            $rows[$key] = [
                'fk_branchID' => $branchID,
                'setting_id' => (int) $setting['id'],
                'class_id' => $classID,
                'section_id' => $sectionID,
                'seats' => $this->optionalInt($item['seats'] ?? null, "Row {$row}: seats"),
                'application_fee' => $this->money($item['application_fee'] ?? 0, "Row {$row}: application_fee"),
                'registration_fee' => $this->money($item['registration_fee'] ?? 0, "Row {$row}: registration_fee"),
                'admission_fee' => $this->money($item['admission_fee'] ?? 0, "Row {$row}: admission_fee"),
                'min_age' => $minAge,
                'max_age' => $maxAge,
                'age_as_on_date' => $asOn !== '' ? $asOn : null,
                'is_open' => array_key_exists('is_open', $item) ? $this->flag($item['is_open']) : 1,
            ];
        }

        $db = $this->db();
        $db->trans_begin();
        $db->delete('admission_setting_classes', ['setting_id' => (int) $setting['id'], 'fk_branchID' => $branchID]);
        if ($rows) {
            $db->insert_batch('admission_setting_classes', array_values($rows));
        }
        $db->update('admission_settings', ['updated_by' => $userID], ['id' => (int) $setting['id']]);
        if ($db->trans_status() === false) {
            $db->trans_rollback();
            throw new AdmissionException(500, PLEASE_TRY_AGAIN);
        }
        $db->trans_commit();

        return $this->getForSession($branchID, $sessionID);
    }

    public function toggle(int $branchID, int $userID, int $sessionID, bool $enabled): array
    {
        return $this->save($branchID, $userID, ['session_id' => $sessionID, 'is_enabled' => $enabled ? 1 : 0]);
    }

    // ----------------------------------------------------------------
    // Public payload (tenant already activated by AdmissionPortalService)
    // ----------------------------------------------------------------

    /**
     * Everything the public landing page shows. Only enabled sessions and
     * open classes are included; nothing internal (created_by, prefixes,
     * duplicate rules, ...) is returned.
     */
    public function publicInfo(int $branchID): array
    {
        $school = $this->schoolProfile($branchID);
        if (!$this->isInstalled()) {
            return ['school' => $school, 'admission_open' => false, 'sessions' => []];
        }

        $settings = $this->db()->select('s.*, ay.name AS session_name')
            ->from('admission_settings s')
            ->join('academy_years ay', 'ay.id = s.session_id', 'left')
            ->where('s.fk_branchID', $branchID)
            ->where('s.is_enabled', 1)
            ->order_by('s.start_date', 'asc')
            ->get()->result_array();

        $sessions = [];
        $anyOpen = false;
        foreach ($settings as $setting) {
            $classes = array_values(array_filter($this->settingClasses((int) $setting['id']), static fn (array $c) => $c['is_open']));
            $status = $this->windowStatus($setting);
            // Applicants can only apply once a form has been published for the session.
            $formReady = $setting['active_form_version_id'] !== null;
            $isOpen = $status === 'open' && $classes !== [] && $formReady;
            $anyOpen = $anyOpen || $isOpen;
            $sessions[] = [
                'session_id' => (int) $setting['session_id'],
                'session_name' => $setting['session_name'],
                'title' => $setting['title'] ?: ('Admission ' . $setting['session_name']),
                'start_date' => $setting['start_date'],
                'end_date' => $setting['end_date'],
                'status' => $isOpen ? 'open' : ($status === 'open' ? 'closed' : $status),
                'is_open' => $isOpen,
                'form_ready' => $formReady,
                'instructions' => $setting['instructions'],
                'eligibility_text' => $setting['eligibility_text'],
                'terms_html' => $setting['terms_html'],
                'interview_enabled' => (bool) $setting['interview_enabled'],
                'entrance_exam_enabled' => (bool) $setting['entrance_exam_enabled'],
                'payment_options' => [
                    'online' => (bool) ($setting['payment_online_enabled'] ?? true),
                    'offline' => (bool) ($setting['payment_offline_enabled'] ?? true),
                    'offline_instructions' => $setting['offline_payment_instructions'] ?? null,
                ],
                'classes' => array_map(static fn (array $c) => [
                    'class_id' => $c['class_id'],
                    'class_name' => $c['class_name'],
                    'section_id' => $c['section_id'] ?: null,
                    'section_name' => $c['section_name'],
                    'application_fee' => $c['application_fee'],
                    'registration_fee' => $c['registration_fee'],
                    'admission_fee' => $c['admission_fee'],
                    'min_age' => $c['min_age'],
                    'max_age' => $c['max_age'],
                    'age_as_on_date' => $c['age_as_on_date'],
                ], $classes),
            ];
        }

        return ['school' => $school, 'admission_open' => $anyOpen, 'sessions' => $sessions];
    }

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    /** 'not_configured' | 'disabled' | 'not_started' | 'open' | 'closed' */
    private function windowStatus(array $setting): string
    {
        if ((int) $setting['is_enabled'] !== 1) {
            return 'disabled';
        }
        if (empty($setting['start_date']) || empty($setting['end_date'])) {
            return 'not_configured';
        }
        $today = date('Y-m-d');
        if ($today < $setting['start_date']) {
            return 'not_started';
        }
        return $today > $setting['end_date'] ? 'closed' : 'open';
    }

    private function settingClasses(int $settingID): array
    {
        $rows = $this->db()->select('c.*, classes.class AS class_name, sections.section AS section_name')
            ->from('admission_setting_classes c')
            ->join('classes', 'classes.id = c.class_id', 'left')
            ->join('sections', 'sections.id = c.section_id', 'left')
            ->where('c.setting_id', $settingID)
            ->order_by('c.class_id', 'asc')->order_by('c.section_id', 'asc')
            ->get()->result_array();
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'class_id' => (int) $r['class_id'],
            'class_name' => $r['class_name'],
            'section_id' => (int) $r['section_id'],
            'section_name' => (int) $r['section_id'] > 0 ? $r['section_name'] : null,
            'seats' => $r['seats'] !== null ? (int) $r['seats'] : null,
            'application_fee' => (float) $r['application_fee'],
            'registration_fee' => (float) $r['registration_fee'],
            'admission_fee' => (float) $r['admission_fee'],
            'min_age' => $r['min_age'] !== null ? (float) $r['min_age'] : null,
            'max_age' => $r['max_age'] !== null ? (float) $r['max_age'] : null,
            'age_as_on_date' => $r['age_as_on_date'],
            'is_open' => (bool) $r['is_open'],
        ], $rows);
    }

    /** Active classes of the branch with their sections (class_sections). */
    private function availableClasses(int $branchID): array
    {
        $map = $this->classSectionMap($branchID);
        return array_values(array_map(static fn (array $c) => [
            'class_id' => $c['id'],
            'class_name' => $c['class'],
            'sections' => $c['sections'],
        ], $map));
    }

    /** @return array<int, array{id:int, class:string, section_ids:int[], sections:array}> */
    private function classSectionMap(int $branchID): array
    {
        $classes = $this->db()->select('id, class')->from('classes')
            ->where('fk_branchID', $branchID)->where('is_active', 'yes')
            ->order_by('id', 'asc')->get()->result_array();
        $map = [];
        foreach ($classes as $class) {
            $map[(int) $class['id']] = ['id' => (int) $class['id'], 'class' => $class['class'], 'section_ids' => [], 'sections' => []];
        }
        if (!$map) {
            return [];
        }
        $sections = $this->db()->select('cs.class_id, s.id, s.section')
            ->from('class_sections cs')
            ->join('sections s', 's.id = cs.section_id')
            ->where_in('cs.class_id', array_keys($map))
            ->where('cs.is_active', 'yes')
            ->order_by('s.id', 'asc')->get()->result_array();
        foreach ($sections as $section) {
            $classID = (int) $section['class_id'];
            $map[$classID]['section_ids'][] = (int) $section['id'];
            $map[$classID]['sections'][] = ['section_id' => (int) $section['id'], 'section_name' => $section['section']];
        }
        return $map;
    }

    private function session(int $branchID, int $sessionID): array
    {
        if ($sessionID <= 0) {
            throw new AdmissionException(400, 'session_id is required');
        }
        $row = $this->db()->select('id, name, start_date, end_date')->from('academy_years')
            ->where('id', $sessionID)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$row) {
            throw new AdmissionException(400, 'Invalid session for this school');
        }
        return $row;
    }

    private function settingRow(int $branchID, int $sessionID): ?array
    {
        $row = $this->db()->select('*')->from('admission_settings')
            ->where('fk_branchID', $branchID)->where('session_id', $sessionID)->limit(1)->get()->row_array();
        return $row ?: null;
    }

    private function schoolProfile(int $branchID): array
    {
        $settings = $this->db()->select('name, address, logo, about_us')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array() ?: [];
        $branch = $this->db()->select('branch_name, email, conatct_number')->from('branch')->where('branch_id', $branchID)->limit(1)->get()->row_array() ?: [];
        return [
            'name' => $settings['name'] ?? ($branch['branch_name'] ?? ''),
            'address' => $settings['address'] ?? '',
            'phone' => $branch['conatct_number'] ?? '',
            'email' => $branch['email'] ?? '',
            'logo' => !empty($settings['logo']) ? base_url('uploads/branch/logo/' . $settings['logo']) : '',
            'about' => $settings['about_us'] ?? '',
        ];
    }

    private function castSetting(array $row): array
    {
        $out = [
            'id' => (int) $row['id'],
            'session_id' => (int) $row['session_id'],
            'session_name' => $row['session_name'] ?? null,
            'title' => $row['title'],
            'is_enabled' => (bool) $row['is_enabled'],
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'max_applications' => $row['max_applications'] !== null ? (int) $row['max_applications'] : null,
            'application_no_prefix' => $row['application_no_prefix'],
            'instructions' => $row['instructions'],
            'eligibility_text' => $row['eligibility_text'],
            'terms_html' => $row['terms_html'],
            'duplicate_rule' => $row['duplicate_rule'],
            'active_form_version_id' => $row['active_form_version_id'] !== null ? (int) $row['active_form_version_id'] : null,
            'updated_at' => $row['updated_at'],
        ];
        foreach (self::FLAG_FIELDS as $flag) {
            // Payment flags exist once the Phase 8 SQL has run (default: on).
            $out[$flag] = (bool) ($row[$flag] ?? str_starts_with($flag, 'payment_'));
        }
        $out['offline_payment_instructions'] = $row['offline_payment_instructions'] ?? null;
        if (isset($row['open_classes'])) {
            $out['open_classes'] = (int) $row['open_classes'];
        }
        return $out;
    }

    /**
     * Allow-list HTML sanitiser for instructions/terms: keeps basic
     * formatting tags, drops every attribute except a safe href on <a>,
     * and removes script/style/iframe etc. together with their content.
     */
    private function sanitizeHtml(string $html): ?string
    {
        $html = trim($html);
        if ($html === '') {
            return null;
        }
        if (mb_strlen($html) > 100000) {
            throw new AdmissionException(400, 'Text is too long');
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('__root');
        if ($root === null) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }
        $this->cleanNode($root);

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }
        return trim($out) !== '' ? $out : null;
    }

    private function cleanNode(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'svg', 'math', 'template', 'link', 'meta'], true)) {
                    $node->removeChild($child);
                    continue;
                }
                $this->cleanNode($child);
                if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }
                $href = $tag === 'a' ? trim($child->getAttribute('href')) : '';
                foreach (iterator_to_array($child->attributes) as $attribute) {
                    $child->removeAttribute($attribute->nodeName);
                }
                if ($tag === 'a' && preg_match('#^(https?://|mailto:|tel:)#i', $href)) {
                    $child->setAttribute('href', $href);
                    $child->setAttribute('target', '_blank');
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            } elseif ($child instanceof DOMComment) {
                $node->removeChild($child);
            }
        }
    }

    private function text($value, int $max): ?string
    {
        $value = trim(strip_tags((string) $value));
        return $value !== '' ? mb_substr($value, 0, $max) : null;
    }

    private function flag($value): int
    {
        return in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true) ? 1 : 0;
    }

    private function optionalInt($value, string $label): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value) || (int) $value < 0 || (float) $value != (int) $value) {
            throw new AdmissionException(400, "{$label} must be a whole number >= 0");
        }
        return (int) $value;
    }

    private function optionalDecimal($value, string $label): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > 99) {
            throw new AdmissionException(400, "{$label} must be a number between 0 and 99");
        }
        return round((float) $value, 2);
    }

    private function money($value, string $label): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > 9999999) {
            throw new AdmissionException(400, "{$label} must be a number >= 0");
        }
        return round((float) $value, 2);
    }

    private function isValidDate(string $date): bool
    {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    /** @return CI_DB_query_builder */
    private function db()
    {
        return $this->ci->db;
    }
}
