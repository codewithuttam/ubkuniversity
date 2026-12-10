<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The words (Class / Branch, Section / Year, ...) and feature switches an
 * institution uses, by its type (branch.erp_type: school | class | college | university).
 *
 * Profile = school words <- the type's own words <- the school's overrides
 * (config/institution_profiles.php + InstitutionProfileModel). It is
 * returned at login and by api/InstitutionProfile/profile, and read on the
 * server through institution_term() / institution_feature().
 *
 * profileFor() never throws: any failure (missing tables, bad data, DB
 * error) falls back to the plain school profile, so a login can never fail
 * because of this service.
 */
class InstitutionProfileService
{
    public const DEFAULT_TYPE = 'school';
    public const MAX_WORD_LENGTH = 80;

    private $ci = null;
    private $model;
    private array $config;
    /** @var array<int, array> profiles already built in this request */
    private array $memo = array();

    public function __construct(array $params = array())
    {
        $this->model = $params['model'] ?? $this->loadModel();
        $this->config = $params['config'] ?? $this->loadConfig();
    }

    /** Full profile for the login response / profile endpoint. Never throws. */
    public function profileFor(int $branchId): array
    {
        if (isset($this->memo[$branchId])) {
            return $this->memo[$branchId];
        }

        $type = self::DEFAULT_TYPE;
        $termOverrides = array();
        $featureOverrides = array();
        try {
            $branch = $this->model->findBranch($branchId);
            if ($branch !== null) {
                $type = $this->normaliseType($branch['erp_type']);
                $termOverrides = $this->model->termOverrides($branch['branch_id']);
                $featureOverrides = $this->model->featureOverrides($branch['branch_id']);
            }
        } catch (Throwable $e) {
            log_message('error', 'InstitutionProfileService::profileFor(' . $branchId . '): ' . $e->getMessage());
            $type = self::DEFAULT_TYPE;
            $termOverrides = array();
            $featureOverrides = array();
        }

        return $this->memo[$branchId] = $this->buildProfile($type, $termOverrides, $featureOverrides);
    }

    /**
     * Pure merge of defaults and overrides; unknown keys and invalid
     * values in the overrides are ignored.
     */
    public function buildProfile(string $type, array $termOverrides, array $featureOverrides): array
    {
        $type = $this->normaliseType($type);

        $terms = array();
        foreach ($this->defaultTerms($type) as $key => $words) {
            $override = $termOverrides[$key] ?? null;
            if (is_array($override) && $this->isValidWord($override['singular'] ?? null) && $this->isValidWord($override['plural'] ?? null)) {
                $words = array((string) $override['singular'], (string) $override['plural']);
            }
            $terms[$key] = array('singular' => $words[0], 'plural' => $words[1]);
        }

        $features = array();
        foreach ($this->config['institution_features'] as $key => $definition) {
            $value = $this->defaultFeature($definition, $type);
            $override = $featureOverrides[$key] ?? null;
            if (!empty($definition['tenant_editable']) && is_string($override) && in_array($override, $definition['allowed'], true)) {
                $value = $override;
            }
            $features[$key] = $value;
        }

        $profile = array(
            'type'      => $type,
            'type_name' => $this->config['institution_type_names'][$type] ?? ucfirst($type),
            'terms'     => $terms,
            'features'  => $features,
        );

        // Changes whenever anything above changes; clients can compare it to
        // know whether a cached profile is stale.
        return array('version' => substr(sha1((string) json_encode($profile)), 0, 12)) + $profile;
    }

    /**
     * The school word straight from the config file, with no database or
     * CI dependency: the last-resort fallback for callers that must never fail.
     */
    public static function schoolTerm(string $key, bool $plural = false): string
    {
        $config = array();
        require APPPATH . 'config/institution_profiles.php';
        $words = $config['institution_terms'][self::DEFAULT_TYPE][$key] ?? null;
        if (!is_array($words)) {
            return ucwords(str_replace('_', ' ', $key));
        }

        return $words[$plural ? 1 : 0];
    }

    /** One word for server-side output (PDFs, Excel, messages). */
    public function term(int $branchId, string $key, bool $plural = false): string
    {
        $terms = $this->profileFor($branchId)['terms'];
        if (!isset($terms[$key])) {
            return ucwords(str_replace('_', ' ', $key));
        }

        return $terms[$key][$plural ? 'plural' : 'singular'];
    }

    public function feature(int $branchId, string $key): ?string
    {
        return $this->profileFor($branchId)['features'][$key] ?? null;
    }

    /**
     * Rows for the school admin's "Labels" settings screen.
     *
     * @return array{editable:bool, type:string, terms:array<int,array>, features:array<int,array>}
     */
    public function settingsFor(int $branchId): array
    {
        $profile = $this->profileFor($branchId);
        $type = $profile['type'];
        $termOverrides = array();
        $featureOverrides = array();
        $editable = false;
        try {
            $branch = $this->model->findBranch($branchId);
            $editable = $this->model->overrideTablesReady();
            if ($branch !== null && $editable) {
                $termOverrides = $this->model->termOverrides($branch['branch_id']);
                $featureOverrides = $this->model->featureOverrides($branch['branch_id']);
            }
        } catch (Throwable $e) {
            log_message('error', 'InstitutionProfileService::settingsFor(' . $branchId . '): ' . $e->getMessage());
            $editable = false;
        }

        $terms = array();
        foreach ($this->defaultTerms($type) as $key => $words) {
            $terms[] = array(
                'key'              => $key,
                'default_singular' => $words[0],
                'default_plural'   => $words[1],
                'singular'         => $profile['terms'][$key]['singular'],
                'plural'           => $profile['terms'][$key]['plural'],
                'overridden'       => isset($termOverrides[$key]),
            );
        }

        $features = array();
        foreach ($this->config['institution_features'] as $key => $definition) {
            if (empty($definition['tenant_editable'])) {
                continue;
            }
            $features[] = array(
                'key'        => $key,
                'allowed'    => array_values($definition['allowed']),
                'default'    => $this->defaultFeature($definition, $type),
                'value'      => $profile['features'][$key],
                'overridden' => isset($featureOverrides[$key]),
            );
        }

        return array('editable' => $editable, 'type' => $type, 'terms' => $terms, 'features' => $features);
    }

    /**
     * Validates {"terms": {key: {singular, plural}}, "reset": [key, ...]}.
     *
     * @return array{set:array, reset:array, errors:array<string,string>}
     */
    public function validateTermChanges(array $input): array
    {
        $known = $this->config['institution_terms'][self::DEFAULT_TYPE];
        $set = array();
        $errors = array();

        $terms = $input['terms'] ?? array();
        if (!is_array($terms)) {
            $errors['terms'] = 'terms must be an object of {key: {singular, plural}}';
            $terms = array();
        }
        foreach ($terms as $key => $words) {
            if (!is_string($key) || !isset($known[$key])) {
                $errors['terms.' . $key] = 'Unknown term';
                continue;
            }
            $singular = is_array($words) && is_string($words['singular'] ?? null) ? trim($words['singular']) : null;
            $plural = is_array($words) && is_string($words['plural'] ?? null) ? trim($words['plural']) : null;
            if (!$this->isValidWord($singular) || !$this->isValidWord($plural)) {
                $errors['terms.' . $key] = 'singular and plural are required, 1-' . self::MAX_WORD_LENGTH . ' characters, without < or >';
                continue;
            }
            $set[$key] = array('singular' => $singular, 'plural' => $plural);
        }

        $reset = $this->validateResetList($input['reset'] ?? array(), $known, $set, $errors);

        return array('set' => $set, 'reset' => $reset, 'errors' => $errors);
    }

    /**
     * Validates {"features": {key: value}, "reset": [key, ...]}; only
     * tenant_editable features with an allowed value are accepted.
     *
     * @return array{set:array, reset:array, errors:array<string,string>}
     */
    public function validateFeatureChanges(array $input): array
    {
        $editable = array_filter($this->config['institution_features'], static function ($d) {
            return !empty($d['tenant_editable']);
        });
        $set = array();
        $errors = array();

        $features = $input['features'] ?? array();
        if (!is_array($features)) {
            $errors['features'] = 'features must be an object of {key: value}';
            $features = array();
        }
        foreach ($features as $key => $value) {
            if (!is_string($key) || !isset($editable[$key])) {
                $errors['features.' . $key] = 'Unknown or not editable feature';
                continue;
            }
            if (!is_string($value) || !in_array($value, $editable[$key]['allowed'], true)) {
                $errors['features.' . $key] = 'Allowed values: ' . implode(', ', $editable[$key]['allowed']);
                continue;
            }
            $set[$key] = $value;
        }

        $reset = $this->validateResetList($input['reset'] ?? array(), $editable, $set, $errors);

        return array('set' => $set, 'reset' => $reset, 'errors' => $errors);
    }

    /**
     * @return array{status:string, errors?:array, profile?:array}
     *   status: saved | invalid | not_ready (tables missing) | failed
     */
    public function saveTerms(int $branchId, array $input, int $userId): array
    {
        $changes = $this->validateTermChanges($input);

        return $this->save($branchId, $changes, $userId, 'saveTermOverrides');
    }

    public function saveFeatures(int $branchId, array $input, int $userId): array
    {
        $changes = $this->validateFeatureChanges($input);

        return $this->save($branchId, $changes, $userId, 'saveFeatureOverrides');
    }

    private function save(int $branchId, array $changes, int $userId, string $modelMethod): array
    {
        if ($changes['errors'] !== array()) {
            return array('status' => 'invalid', 'errors' => $changes['errors']);
        }
        if ($changes['set'] === array() && $changes['reset'] === array()) {
            return array('status' => 'invalid', 'errors' => array('body' => 'Nothing to change'));
        }
        if (!$this->model->overrideTablesReady()) {
            return array('status' => 'not_ready');
        }
        $branch = $this->model->findBranch($branchId);
        if ($branch === null) {
            return array('status' => 'failed');
        }
        if (!$this->model->$modelMethod($branch['branch_id'], $changes['set'], $changes['reset'], $userId)) {
            return array('status' => 'failed');
        }
        unset($this->memo[$branchId]);

        return array('status' => 'saved', 'profile' => $this->profileFor($branchId));
    }

    private function validateResetList($reset, array $known, array $set, array &$errors): array
    {
        if (!is_array($reset)) {
            $errors['reset'] = 'reset must be a list of keys';
            return array();
        }
        $out = array();
        foreach ($reset as $key) {
            if (!is_string($key) || !isset($known[$key])) {
                $errors['reset.' . (is_scalar($key) ? $key : '?')] = 'Unknown key';
            } elseif (isset($set[$key])) {
                $errors['reset.' . $key] = 'Cannot set and reset the same key';
            } else {
                $out[$key] = $key;
            }
        }

        return array_values($out);
    }

    /** @return array<string, array{0:string, 1:string}> */
    private function defaultTerms(string $type): array
    {
        $packs = $this->config['institution_terms'];

        return array_merge($packs[self::DEFAULT_TYPE], array_intersect_key($packs[$type] ?? array(), $packs[self::DEFAULT_TYPE]));
    }

    private function defaultFeature(array $definition, string $type): string
    {
        return (string) ($definition['defaults'][$type] ?? $definition['defaults'][self::DEFAULT_TYPE]);
    }

    private function normaliseType($type): string
    {
        $type = is_string($type) ? strtolower(trim($type)) : '';

        return isset($this->config['institution_type_names'][$type]) ? $type : self::DEFAULT_TYPE;
    }

    private function isValidWord($word): bool
    {
        if (!is_string($word)) {
            return false;
        }
        $word = trim($word);
        $length = function_exists('mb_strlen') ? mb_strlen($word) : strlen($word);

        return $length >= 1 && $length <= self::MAX_WORD_LENGTH && !preg_match('/[<>\x00-\x1F\x7F]/u', $word);
    }

    private function ci()
    {
        if ($this->ci === null) {
            $this->ci = get_instance();
        }

        return $this->ci;
    }

    private function loadModel()
    {
        $this->ci()->load->model('InstitutionProfileModel');

        return $this->ci()->InstitutionProfileModel;
    }

    private function loadConfig(): array
    {
        $this->ci()->config->load('institution_profiles', true, true);
        $config = $this->ci()->config->item('institution_profiles');
        if (is_array($config) && isset($config['institution_terms'], $config['institution_features'], $config['institution_type_names'])) {
            return $config;
        }
        $config = array();
        require APPPATH . 'config/institution_profiles.php';

        return $config;
    }
}
