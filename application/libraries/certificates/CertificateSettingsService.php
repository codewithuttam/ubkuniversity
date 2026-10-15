<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/CertificateNumberFormatter.php';

/**
 * Branch certificate settings: defaults, strict validation of updates and
 * permission checks. Settings are stored as one JSON document per branch in
 * certificate_settings; anything missing falls back to DEFAULTS, so adding a
 * new option never needs a data migration.
 */
class CertificateSettingsService
{
    /** Permission actions. A branch admin (JWT role "school") always has all of them. */
    public const ACTIONS = ['view', 'generate', 'approve', 'issue', 'download', 'revoke', 'manage_templates', 'manage_settings', 'view_reports'];

    public const DEFAULTS = [
        'enabled'      => true,
        'date_format'  => 'd-m-Y',
        'numbering'    => [
            'format' => '{PREFIX}/{SESSION}/{SEQ:4}',
            'scope'  => 'type',
            'reset'  => 'academic_year',
        ],
        'approval'     => [
            'levels' => [
                ['level' => 1, 'name' => 'Principal', 'role_ids' => []],
            ],
        ],
        'types'        => [],
        'pdf'          => [
            'watermark_text'         => '',
            'reprint_watermark_text' => 'DUPLICATE COPY',
            'store_issued_pdf'       => true,
        ],
        'verification' => [
            'enabled'             => true,
            'base_url'            => '',
            'holder_name_mode'    => 'masked',
            'token_validity_days' => 0,
        ],
        'permissions'  => [
            'view'             => ['*'],
            'generate'         => ['*'],
            'download'         => ['*'],
            'approve'          => [],
            'issue'            => [],
            'revoke'           => [],
            'manage_templates' => [],
            'manage_settings'  => [],
            'view_reports'     => [],
        ],
        'bulk'         => [
            'max_entities' => 300,
        ],
    ];

    private const DATE_FORMATS = ['d-m-Y', 'd/m/Y', 'd.m.Y', 'Y-m-d', 'd M Y', 'd F Y', 'F j, Y', 'M d, Y'];

    /**
     * @param array<string,mixed>|null $stored decoded certificate_settings.settings
     * @return array<string,mixed>
     */
    public function merge(?array $stored): array
    {
        $settings = self::DEFAULTS;
        if ($stored === null) {
            return $settings;
        }
        foreach ($stored as $key => $value) {
            if (!array_key_exists($key, self::DEFAULTS)) {
                continue;
            }
            if (in_array($key, ['types'], true) || !is_array(self::DEFAULTS[$key])) {
                $settings[$key] = $value;
            } elseif ($key === 'approval') {
                $settings[$key] = ['levels' => array_values((array) ($value['levels'] ?? self::DEFAULTS['approval']['levels']))];
            } else {
                $settings[$key] = array_merge(self::DEFAULTS[$key], is_array($value) ? $value : []);
            }
        }

        return $settings;
    }

    /**
     * Validates a (partial) settings update. Returns the merged settings to
     * store, or throws with field errors.
     *
     * @param array<string,mixed>        $current merged current settings
     * @param array<string,mixed>        $update  request body
     * @param list<string>               $typeCodes codes of the certificate types visible to the branch
     * @param int                        $maxBulk server hard cap
     * @return array<string,mixed>
     */
    public function applyUpdate(array $current, array $update, array $typeCodes, int $maxBulk): array
    {
        $errors = [];
        foreach (array_keys($update) as $key) {
            if (!array_key_exists($key, self::DEFAULTS)) {
                $errors[] = ['field' => $key, 'message' => 'Unknown setting.'];
            }
        }

        $next = $current;

        if (array_key_exists('enabled', $update)) {
            is_bool($update['enabled']) ? $next['enabled'] = $update['enabled'] : $errors[] = ['field' => 'enabled', 'message' => 'must be true or false.'];
        }
        if (array_key_exists('date_format', $update)) {
            in_array($update['date_format'], self::DATE_FORMATS, true)
                ? $next['date_format'] = $update['date_format']
                : $errors[] = ['field' => 'date_format', 'message' => 'must be one of: ' . implode(', ', self::DATE_FORMATS) . '.'];
        }

        if (isset($update['numbering'])) {
            $numbering = array_merge($current['numbering'], is_array($update['numbering']) ? $update['numbering'] : []);
            if (!in_array($numbering['scope'], ['type', 'global'], true)) {
                $errors[] = ['field' => 'numbering.scope', 'message' => 'must be type or global.'];
            }
            if (!in_array($numbering['reset'], ['academic_year', 'never'], true)) {
                $errors[] = ['field' => 'numbering.reset', 'message' => 'must be academic_year or never.'];
            }
            foreach (CertificateNumberFormatter::validateFormat((string) $numbering['format'], (string) $numbering['reset'], (string) $numbering['scope']) as $message) {
                $errors[] = ['field' => 'numbering.format', 'message' => $message];
            }
            $next['numbering'] = array_intersect_key($numbering, self::DEFAULTS['numbering']);
        }

        if (isset($update['approval'])) {
            $levels = $update['approval']['levels'] ?? null;
            if (!is_array($levels) || !array_is_list($levels) || count($levels) > 5) {
                $errors[] = ['field' => 'approval.levels', 'message' => 'must be an array of at most 5 levels.'];
            } else {
                $clean = [];
                foreach ($levels as $index => $level) {
                    $name = is_array($level) ? trim((string) ($level['name'] ?? '')) : '';
                    $roles = is_array($level) ? ($level['role_ids'] ?? []) : null;
                    if ($name === '' || mb_strlen($name) > 100) {
                        $errors[] = ['field' => sprintf('approval.levels[%d].name', $index), 'message' => 'is required (max 100 characters).'];
                    }
                    if (!$this->isRoleList($roles, false)) {
                        $errors[] = ['field' => sprintf('approval.levels[%d].role_ids', $index), 'message' => 'must be an array of staff role ids.'];
                        $roles = [];
                    }
                    $clean[] = ['level' => $index + 1, 'name' => $name, 'role_ids' => array_values(array_map('intval', (array) $roles))];
                }
                $next['approval'] = ['levels' => $clean];
            }
        }

        if (isset($update['types'])) {
            if (!is_array($update['types']) || array_is_list($update['types']) && $update['types'] !== []) {
                $errors[] = ['field' => 'types', 'message' => 'must be an object keyed by certificate type code.'];
            } else {
                $types = $current['types'];
                foreach ($update['types'] as $code => $override) {
                    $path = 'types.' . $code;
                    if (!in_array($code, $typeCodes, true)) {
                        $errors[] = ['field' => $path, 'message' => 'Unknown certificate type code.'];
                        continue;
                    }
                    if (!is_array($override)) {
                        $errors[] = ['field' => $path, 'message' => 'must be an object.'];
                        continue;
                    }
                    $clean = [];
                    foreach ($override as $key => $value) {
                        if ($key === 'enabled' || $key === 'requires_approval') {
                            is_bool($value) ? $clean[$key] = $value : $errors[] = ['field' => $path . '.' . $key, 'message' => 'must be true or false.'];
                        } elseif ($key === 'prefix') {
                            is_string($value) && preg_match('/^[A-Za-z0-9\-\/]{1,20}$/', $value)
                                ? $clean[$key] = $value
                                : $errors[] = ['field' => $path . '.prefix', 'message' => 'may contain letters, digits, - and / (max 20).'];
                        } else {
                            $errors[] = ['field' => $path . '.' . $key, 'message' => 'Unknown property. Allowed: enabled, requires_approval, prefix.'];
                        }
                    }
                    $types[$code] = $clean;
                }
                $next['types'] = $types;
            }
        }

        if (isset($update['pdf'])) {
            $pdf = array_merge($current['pdf'], is_array($update['pdf']) ? $update['pdf'] : []);
            foreach (['watermark_text', 'reprint_watermark_text'] as $key) {
                if (!is_string($pdf[$key]) || mb_strlen($pdf[$key]) > 60 || preg_match('/[<>{}]/', $pdf[$key])) {
                    $errors[] = ['field' => 'pdf.' . $key, 'message' => 'must be plain text of at most 60 characters.'];
                }
            }
            if (!is_bool($pdf['store_issued_pdf'])) {
                $errors[] = ['field' => 'pdf.store_issued_pdf', 'message' => 'must be true or false.'];
            }
            $next['pdf'] = array_intersect_key($pdf, self::DEFAULTS['pdf']);
        }

        if (isset($update['verification'])) {
            $verification = array_merge($current['verification'], is_array($update['verification']) ? $update['verification'] : []);
            if (!is_bool($verification['enabled'])) {
                $errors[] = ['field' => 'verification.enabled', 'message' => 'must be true or false.'];
            }
            $baseUrl = (string) $verification['base_url'];
            if ($baseUrl !== '' && (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $baseUrl) || strlen($baseUrl) > 200 || strpbrk($baseUrl, '?#') !== false)) {
                $errors[] = ['field' => 'verification.base_url', 'message' => 'must be an http(s) URL without query string (max 200), or empty.'];
            }
            if (!in_array($verification['holder_name_mode'], ['full', 'masked', 'hidden'], true)) {
                $errors[] = ['field' => 'verification.holder_name_mode', 'message' => 'must be full, masked or hidden.'];
            }
            if (!is_int($verification['token_validity_days']) || $verification['token_validity_days'] < 0 || $verification['token_validity_days'] > 36500) {
                $errors[] = ['field' => 'verification.token_validity_days', 'message' => 'must be a whole number of days (0 = never expires).'];
            }
            $next['verification'] = array_intersect_key($verification, self::DEFAULTS['verification']);
        }

        if (isset($update['permissions'])) {
            if (!is_array($update['permissions'])) {
                $errors[] = ['field' => 'permissions', 'message' => 'must be an object.'];
            } else {
                foreach ($update['permissions'] as $action => $roles) {
                    if (!in_array($action, self::ACTIONS, true)) {
                        $errors[] = ['field' => 'permissions.' . $action, 'message' => 'Unknown action. Allowed: ' . implode(', ', self::ACTIONS) . '.'];
                    } elseif (!$this->isRoleList($roles, true)) {
                        $errors[] = ['field' => 'permissions.' . $action, 'message' => 'must be an array of staff role ids, or ["*"] for every staff role.'];
                    } else {
                        $next['permissions'][$action] = in_array('*', $roles, true) ? ['*'] : array_values(array_map('intval', $roles));
                    }
                }
            }
        }

        if (isset($update['bulk'])) {
            $max = $update['bulk']['max_entities'] ?? null;
            if (!is_int($max) || $max < 1 || $max > $maxBulk) {
                $errors[] = ['field' => 'bulk.max_entities', 'message' => sprintf('must be between 1 and %d.', $maxBulk)];
            } else {
                $next['bulk'] = ['max_entities' => $max];
            }
        }

        if ($errors !== []) {
            throw CertificateException::validation($errors);
        }

        return $next;
    }

    /**
     * @param array<string,mixed> $settings merged
     * @param array{type:string,role_id:?int} $user
     */
    public function can(array $settings, array $user, string $action): bool
    {
        if ($user['type'] === 'admin') {
            return true;
        }
        $roles = (array) ($settings['permissions'][$action] ?? []);

        return in_array('*', $roles, true) || ($user['role_id'] !== null && in_array($user['role_id'], array_map('intval', $roles), true));
    }

    /**
     * Approval levels a user may decide.
     *
     * @param array<string,mixed> $settings
     * @param array{type:string,role_id:?int} $user
     */
    public function canApproveLevel(array $settings, array $user, int $level): bool
    {
        if ($user['type'] === 'admin') {
            return true;
        }
        if (!$this->can($settings, $user, 'approve')) {
            return false;
        }
        foreach ((array) $settings['approval']['levels'] as $definition) {
            if ((int) $definition['level'] === $level) {
                $roles = array_map('intval', (array) $definition['role_ids']);

                // A level without roles is decided by anyone holding the approve permission.
                return $roles === [] || ($user['role_id'] !== null && in_array($user['role_id'], $roles, true));
            }
        }

        return false;
    }

    /**
     * Effective per-branch values for one certificate type row.
     *
     * @param array<string,mixed> $settings
     * @param array<string,mixed> $type certificate_types row
     * @return array{enabled:bool,requires_approval:bool,prefix:string}
     */
    public function typeOptions(array $settings, array $type): array
    {
        $override = (array) ($settings['types'][$type['code']] ?? []);

        return [
            'enabled'           => (bool) ($override['enabled'] ?? ($type['status'] === 'active')),
            'requires_approval' => (bool) ($override['requires_approval'] ?? (bool) $type['requires_approval']),
            'prefix'            => (string) ($override['prefix'] ?? $type['number_prefix']),
        ];
    }

    /**
     * @param mixed $roles
     */
    private function isRoleList($roles, bool $allowWildcard): bool
    {
        if (!is_array($roles) || !array_is_list($roles) || count($roles) > 100) {
            return false;
        }
        foreach ($roles as $role) {
            if (!(is_int($role) && $role > 0) && !($allowWildcard && $role === '*')) {
                return false;
            }
        }

        return true;
    }
}
