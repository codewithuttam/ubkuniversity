<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseSupport.php';

/**
 * M18 case types (M18-Q2, Q3, Q10): the template with the UGC 2023 and POSH
 * defaults, type settings, routing of units to campus or faculty cells,
 * categories, and awareness programmes for the annual reports. The grievance
 * office writes types; the office or a cell's chair / member secretary
 * records its awareness programmes.
 */
class UniversityCaseTypeService
{
    use UniversityCaseSupport;

    /** Defaults to be checked against the university's own ordinance (design section B). body / appellate: M15 template keys. */
    public const TEMPLATE = [
        'sgrc' => ['code' => 'SGRC', 'name' => 'Student grievance (SGRC)', 'body' => 'sgrc', 'appellate' => 'ombudsperson', 'competent' => null,
            'complainants' => 'student', 'respondents' => 'student,staff,external,unit', 'confidentiality' => 'standard', 'mode' => 'decides', 'conciliation' => 0,
            'filing' => null, 'filing_ext' => 0, 'ack' => 3, 'notice' => 3, 'reply' => 5, 'decision' => 15, 'report' => 3, 'action' => 30, 'appeal' => 15, 'appeal_decision' => 30],
        'icc' => ['code' => 'ICC', 'name' => 'Sexual harassment (ICC)', 'body' => 'icc', 'appellate' => null, 'competent' => 'registrar',
            'complainants' => 'student,staff,external', 'respondents' => 'student,staff,external', 'confidentiality' => 'strict', 'mode' => 'recommends', 'conciliation' => 1,
            'filing' => 90, 'filing_ext' => 90, 'ack' => 3, 'notice' => 7, 'reply' => 10, 'decision' => 90, 'report' => 10, 'action' => 60, 'appeal' => 90, 'appeal_decision' => 90],
        'scst' => ['code' => 'SCST', 'name' => 'Caste discrimination (SC/ST Cell)', 'body' => 'scst_cell', 'appellate' => null, 'competent' => 'registrar',
            'complainants' => 'student,staff', 'respondents' => 'student,staff,external,unit', 'confidentiality' => 'strict', 'mode' => 'recommends', 'conciliation' => 0,
            'filing' => null, 'filing_ext' => 0, 'ack' => 3, 'notice' => 7, 'reply' => 10, 'decision' => 30, 'report' => 10, 'action' => 30, 'appeal' => 30, 'appeal_decision' => 30],
        'equal_opportunity' => ['code' => 'EOC', 'name' => 'Equal opportunity', 'body' => 'eoc', 'appellate' => null, 'competent' => null,
            'complainants' => 'student,staff', 'respondents' => 'student,staff,unit', 'confidentiality' => 'standard', 'mode' => 'decides', 'conciliation' => 0,
            'filing' => null, 'filing_ext' => 0, 'ack' => 3, 'notice' => 7, 'reply' => 10, 'decision' => 30, 'report' => 7, 'action' => 30, 'appeal' => 30, 'appeal_decision' => 30],
        'general' => ['code' => 'GEN', 'name' => 'General complaint', 'body' => null, 'appellate' => null, 'competent' => null,
            'complainants' => 'student,staff,external', 'respondents' => 'student,staff,external,unit', 'confidentiality' => 'standard', 'mode' => 'decides', 'conciliation' => 0,
            'filing' => null, 'filing_ext' => 0, 'ack' => 7, 'notice' => 7, 'reply' => 10, 'decision' => 30, 'report' => 7, 'action' => 30, 'appeal' => 30, 'appeal_decision' => 30],
        // U12 (student discipline): penalties are imposed through the U12 penalty endpoint, not the plain M18 action.
        'ragging' => ['code' => 'RAG', 'name' => 'Ragging (Anti-Ragging Committee)', 'body' => 'anti_ragging', 'appellate' => null, 'competent' => 'vc',
            'complainants' => 'student,staff,external', 'respondents' => 'student', 'confidentiality' => 'strict', 'mode' => 'recommends', 'conciliation' => 0,
            'filing' => null, 'filing_ext' => 0, 'ack' => 1, 'notice' => 2, 'reply' => 3, 'decision' => 7, 'report' => 2, 'action' => 7, 'appeal' => 15, 'appeal_decision' => 30],
        'discipline' => ['code' => 'DISC', 'name' => 'Student misconduct (Disciplinary Committee)', 'body' => 'disciplinary', 'appellate' => null, 'competent' => 'dean_students',
            'complainants' => 'student,staff', 'respondents' => 'student', 'confidentiality' => 'standard', 'mode' => 'recommends', 'conciliation' => 0,
            'filing' => null, 'filing_ext' => 0, 'ack' => 3, 'notice' => 7, 'reply' => 7, 'decision' => 30, 'report' => 7, 'action' => 15, 'appeal' => 15, 'appeal_decision' => 30],
    ];

    /** Categories from the template (SGRC: based on the UGC 2023 list). */
    public const TEMPLATE_CATEGORIES = [
        'sgrc' => ['admission' => 'Admission contrary to merit or the declared policy', 'prospectus' => 'Prospectus not published or false information in it',
            'documents_withheld' => 'Original documents withheld, or money demanded for their return', 'excess_fee' => 'Fees in excess of the declared fee',
            'reservation' => 'Reservation policy not followed', 'scholarship' => 'Scholarship or fellowship not paid or delayed', 'exams' => 'Delay in examinations or results',
            'evaluation' => 'Unfair evaluation', 'refund' => 'Fee refund on withdrawal', 'harassment' => 'Harassment or victimisation (other than sexual harassment and ragging)',
            'facilities' => 'Facilities promised in the prospectus not provided', 'discrimination' => 'Discrimination (caste, gender, religion, disability, region)', 'other' => 'Other'],
        'icc' => ['sexual_harassment' => 'Sexual harassment', 'hostile_environment' => 'Hostile or intimidating environment', 'quid_pro_quo' => 'Promise or threat linked to studies or work',
            'other' => 'Other'],
        'scst' => ['caste_discrimination' => 'Caste-based discrimination', 'abuse' => 'Caste-based abuse or humiliation', 'reservation' => 'Reservation not followed',
            'scholarship' => 'SC/ST scholarship or fellowship', 'other' => 'Other'],
        'equal_opportunity' => ['disability_access' => 'Access for persons with disabilities', 'discrimination' => 'Discrimination', 'other' => 'Other'],
        'general' => ['other' => 'Other'],
        'ragging' => ['physical' => 'Physical abuse or assault', 'verbal' => 'Verbal abuse, teasing or insults', 'forced_acts' => 'Forced or embarrassing acts',
            'financial' => 'Extortion or forced expenses', 'online' => 'Ragging online or through social media', 'other' => 'Other'],
        'discipline' => ['attendance_fraud' => 'Proxy attendance or false documents', 'violence' => 'Violence or threat', 'property' => 'Damage to property',
            'substance' => 'Alcohol, drugs or tobacco on campus', 'misbehaviour' => 'Misbehaviour with staff or students', 'it_misuse' => 'Misuse of computers or networks',
            'other' => 'Other'],
    ];

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault;
    private ?string $fileRoot = null;
    private $workflow = null;
    private $pdf = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?UniversityCaseVault $vault = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->vault = $vault;
        $this->auditModule = 'UniversityCases';
    }

    // ---------------------------------------------------------------- options

    /** Choices for the screens; students and staff get the active types they may file under. */
    public function options(array $actor): array
    {
        $this->assertCaseReady($actor, true);
        $kind = self::isStudent($actor) ? 'student' : 'staff';
        $types = [];
        foreach ($this->model->types($actor['branch_id'], ['active' => 1]) as $t) {
            $canFile = (int) $t['allows_self_filing'] === 1 && in_array($kind, explode(',', (string) $t['complainant_kinds']), true) && empty($actor['is_admin']);
            if (!$canFile && !$this->isCaseOffice($actor)) {
                continue;
            }
            $types[] = ['id' => (int) $t['id'], 'code' => $t['code'], 'name' => $t['name'], 'confidentiality' => $t['confidentiality'], 'can_self_file' => $canFile,
                'respondent_kinds' => explode(',', (string) $t['respondent_kinds']), 'filing_days' => self::intOrNull($t['filing_days']),
                'allows_conciliation' => (int) $t['allows_conciliation'] === 1,
                'categories' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name']], $this->model->categories((int) $t['id'], true))];
        }
        $out = ['types' => $types, 'channels' => self::CHANNELS, 'respondent_kinds' => self::RESPONDENT_KINDS, 'key_configured' => $this->vault !== null && $this->vault->configured()];
        if (!self::isStudent($actor)) {
            $out += ['statuses' => self::CASE_STATUSES, 'outcomes' => self::DECIDE_OUTCOMES, 'action_kinds' => self::ACTION_KINDS, 'complainant_kinds' => self::COMPLAINANT_KINDS,
                'statement_kinds' => self::STATEMENT_KINDS, 'pattern_tokens' => ['{CODE}', '{YYYY}', '{YY}', '{SEQ3}', '{SEQ4}', '{SEQ5}', '{SEQ6}'],
                'template' => array_map(static fn ($k, $t) => ['key' => $k, 'code' => $t['code'], 'name' => $t['name'], 'confidentiality' => $t['confidentiality'],
                    'outcome_mode' => $t['mode'], 'cell_template' => $t['body'], 'appellate_template' => $t['appellate']], array_keys(self::TEMPLATE), self::TEMPLATE),
                'is_office' => $this->isCaseOffice($actor)];
        }

        return $out;
    }

    // ---------------------------------------------------------------- types

    private function presentType(array $t, bool $full = true): array
    {
        $out = ['id' => (int) $t['id'], 'code' => $t['code'], 'name' => $t['name'], 'template_key' => $t['template_key'],
            'body' => ['id' => (int) $t['body_id'], 'code' => $t['body_code'], 'name' => $t['body_name'], 'status' => $t['body_status']],
            'appellate_body' => $t['appellate_body_id'] === null ? null : ['id' => (int) $t['appellate_body_id'], 'code' => $t['appellate_code'], 'name' => $t['appellate_name']],
            'competent_position' => $t['competent_position_code'] === null ? null : ['code' => $t['competent_position_code'], 'name' => $t['competent_position_name']],
            'complainant_kinds' => explode(',', (string) $t['complainant_kinds']), 'respondent_kinds' => explode(',', (string) $t['respondent_kinds']),
            'confidentiality' => $t['confidentiality'], 'outcome_mode' => $t['outcome_mode'], 'allows_conciliation' => (int) $t['allows_conciliation'] === 1,
            'allows_self_filing' => (int) $t['allows_self_filing'] === 1,
            'days' => ['filing' => self::intOrNull($t['filing_days']), 'filing_extension' => (int) $t['filing_extension_days'], 'acknowledge' => (int) $t['ack_days'],
                'notice' => (int) $t['notice_days'], 'reply' => (int) $t['reply_days'], 'decision' => (int) $t['decision_days'], 'report' => (int) $t['report_days'],
                'action' => (int) $t['action_days'], 'appeal' => self::intOrNull($t['appeal_days']), 'appeal_decision' => self::intOrNull($t['appeal_decision_days'])],
            'number_pattern' => $t['number_pattern'], 'is_active' => (int) $t['is_active'] === 1];
        if ($full) {
            $out['routes'] = array_map(static fn ($r) => ['id' => (int) $r['id'], 'org_unit_id' => (int) $r['org_unit_id'], 'unit_code' => $r['unit_code'], 'unit_name' => $r['unit_name'],
                'body_id' => (int) $r['body_id'], 'body_code' => $r['body_code'], 'body_name' => $r['body_name']], $this->model->typeBodies((int) $t['id']));
            $out['categories'] = array_map(static fn ($c) => ['id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'sort_order' => (int) $c['sort_order'],
                'is_active' => (int) $c['is_active'] === 1], $this->model->categories((int) $t['id']));
            $out['open_cases'] = $this->model->count(UniversityCaseModel::CASES, ['type_id' => (int) $t['id'], 'closed_on' => null]);
        }

        return $out;
    }

    public function types(array $actor): array
    {
        $this->assertCaseReady($actor);

        return array_map(fn ($t) => $this->presentType($t, false), $this->model->types($actor['branch_id']));
    }

    public function type(array $actor, int $id): array
    {
        $this->assertCaseReady($actor);

        return $this->presentType($this->requireType($actor, $id));
    }

    private function requireType(array $actor, $id, bool $lock = false): array
    {
        $tid = self::id($id);
        $t = $tid === null ? null : $this->model->type($actor['branch_id'], $tid, $lock);
        if ($t === null) {
            throw UniversityException::notFound('Case type not found.');
        }

        return $t;
    }

    /** Body of the branch by id (any status for reading; the caller checks active). */
    private function bodyOrError(array $actor, $id, string $field, array &$errors, string $label): ?array
    {
        $bid = self::id($id);
        $b = $bid === null ? null : $this->model->body($actor['branch_id'], $bid);
        if ($b === null) {
            $errors[$field] = $label . ': choose a committee or cell from M15.';

            return null;
        }
        if ($b['status'] !== 'active') {
            $errors[$field] = $label . ': ' . $b['name'] . ' is dissolved.';

            return null;
        }

        return $b;
    }

    private static function kindSet($value, array $allowed, string $field, array &$errors, ?string $current, string $label): ?string
    {
        if ($value === null) {
            return $current;
        }
        $list = is_array($value) ? $value : explode(',', (string) $value);
        $list = array_values(array_unique(array_filter(array_map(static fn ($v) => trim((string) $v), $list), 'strlen')));
        if ($list === [] || array_diff($list, $allowed) !== []) {
            $errors[$field] = $label . ': one or more of ' . implode(', ', $allowed) . '.';

            return null;
        }

        return implode(',', array_values(array_intersect($allowed, $list)));
    }

    /** {id?, code, name, body_id, appellate_body_id?, competent_position_code?, complainant_kinds, respondent_kinds, confidentiality, outcome_mode, allows_conciliation,
     *  allows_self_filing, filing_days, filing_extension_days, ack_days, notice_days, reply_days, decision_days, report_days, action_days, appeal_days, appeal_decision_days,
     *  number_pattern, is_active} — office. */
    public function saveType(array $actor, array $input, ?int $id = null): array
    {
        $this->assertCaseReady($actor);
        $this->assertCaseOffice($actor);
        $b = $actor['branch_id'];
        $cur = $id === null ? null : $this->requireType($actor, $id);
        $errors = [];
        $code = strtoupper(trim((string) ($input['code'] ?? $cur['code'] ?? '')));
        if (!preg_match('/^[A-Z][A-Z0-9-]{1,19}$/', $code)) {
            $errors['code'] = 'Code: 2-20 capital letters, digits or hyphen, starting with a letter.';
        }
        $name = $this->text($input['name'] ?? $cur['name'] ?? null, 150, 'name', $errors, true, 'Name');
        $body = $this->bodyOrError($actor, $input['body_id'] ?? $cur['body_id'] ?? null, 'body_id', $errors, 'Handling body');
        $appellateId = array_key_exists('appellate_body_id', $input) ? $input['appellate_body_id'] : ($cur['appellate_body_id'] ?? null);
        $appellate = $appellateId === null || $appellateId === '' ? null : $this->bodyOrError($actor, $appellateId, 'appellate_body_id', $errors, 'Appellate body');
        if ($appellate !== null && $body !== null && (int) $appellate['id'] === (int) $body['id']) {
            $errors['appellate_body_id'] = 'The appellate body must be different from the handling body.';
        }
        $position = array_key_exists('competent_position_code', $input) ? $input['competent_position_code'] : ($cur['competent_position_code'] ?? null);
        $position = $position === null || $position === '' ? null : (string) $position;
        if ($position !== null && $this->model->position($position) === null) {
            $errors['competent_position_code'] = 'Unknown position.';
        }
        $complainants = self::kindSet($input['complainant_kinds'] ?? null, self::COMPLAINANT_KINDS, 'complainant_kinds', $errors, $cur['complainant_kinds'] ?? 'student', 'Who may complain');
        $respondents = self::kindSet($input['respondent_kinds'] ?? null, self::RESPONDENT_KINDS, 'respondent_kinds', $errors, $cur['respondent_kinds'] ?? 'staff,unit', 'Respondents');
        $conf = $this->choice($input['confidentiality'] ?? null, ['standard', 'strict'], 'confidentiality', $errors, $cur['confidentiality'] ?? 'standard', 'Confidentiality');
        $mode = $this->choice($input['outcome_mode'] ?? null, ['decides', 'recommends'], 'outcome_mode', $errors, $cur['outcome_mode'] ?? 'decides', 'Outcome mode');
        if ($mode === 'recommends' && $position === null) {
            $errors['competent_position_code'] = 'A cell that only recommends needs the competent authority position.';
        }
        $day = function (string $k, int $min, int $max, int $default) use ($input, $cur, &$errors): ?int {
            return $this->intIn($input[$k] ?? null, $min, $max, $k, $errors, ucfirst(str_replace('_', ' ', $k)), (int) ($cur[$k] ?? $default));
        };
        $filing = array_key_exists('filing_days', $input) ? ($input['filing_days'] === null || $input['filing_days'] === '' ? null
            : $this->intIn($input['filing_days'], 1, 3650, 'filing_days', $errors, 'Filing days')) : self::intOrNull($cur['filing_days'] ?? null);
        $row = ['code' => $code, 'name' => $name, 'body_id' => $body === null ? null : (int) $body['id'], 'appellate_body_id' => $appellate === null ? null : (int) $appellate['id'],
            'competent_position_code' => $position, 'complainant_kinds' => $complainants, 'respondent_kinds' => $respondents, 'confidentiality' => $conf, 'outcome_mode' => $mode,
            'allows_conciliation' => array_key_exists('allows_conciliation', $input) ? self::flag($input['allows_conciliation']) : (int) ($cur['allows_conciliation'] ?? 0),
            'allows_self_filing' => array_key_exists('allows_self_filing', $input) ? self::flag($input['allows_self_filing']) : (int) ($cur['allows_self_filing'] ?? 1),
            'filing_days' => $filing, 'filing_extension_days' => $day('filing_extension_days', 0, 3650, 0), 'ack_days' => $day('ack_days', 0, 365, 3),
            'notice_days' => $day('notice_days', 0, 365, 7), 'reply_days' => $day('reply_days', 0, 365, 10), 'decision_days' => $day('decision_days', 1, 730, 15),
            'report_days' => $day('report_days', 0, 365, 10), 'action_days' => $day('action_days', 0, 365, 60),
            'is_active' => array_key_exists('is_active', $input) ? self::flag($input['is_active']) : (int) ($cur['is_active'] ?? 1)];
        if ($appellate !== null) {
            $row['appeal_days'] = $day('appeal_days', 1, 365, 30);
            $row['appeal_decision_days'] = $day('appeal_decision_days', 1, 730, 30);
        } else {
            $row['appeal_days'] = null;
            $row['appeal_decision_days'] = null;
        }
        $pattern = trim((string) ($input['number_pattern'] ?? $cur['number_pattern'] ?? '{CODE}/{YYYY}/{SEQ4}'));
        $pErr = self::patternError($pattern, true);
        if ($pErr !== null) {
            $errors['number_pattern'] = str_replace('A circulation pattern', 'A case number pattern', $pErr);
        }
        $row['number_pattern'] = $pattern;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $other = $this->model->row(UniversityCaseModel::TYPES, ['fk_branchID' => $b, 'code' => $code]);
        if ($other !== null && (int) $other['id'] !== $id) {
            throw UniversityException::validation(['code' => 'This code is already used.']);
        }
        if ($cur !== null && $conf !== $cur['confidentiality'] && $this->model->count(UniversityCaseModel::CASES, ['type_id' => (int) $cur['id']]) > 0) {
            throw UniversityException::conflict('The confidentiality of a case type cannot change once it has cases. Create a new type instead.', 'TYPE_IN_USE');
        }
        if ($conf === 'strict') {
            $this->assertKeyFor(['confidentiality' => 'strict']);
        }
        if ($cur === null) {
            $id = $this->model->insert(UniversityCaseModel::TYPES, $row + ['fk_branchID' => $b, 'template_key' => isset($input['template_key']) && is_string($input['template_key'])
                ? mb_substr($input['template_key'], 0, 30) : null, 'created_by' => (int) $actor['id']]);
            $this->log($actor, 'CREATE', $id, [], $row, 'Case type created');
        } else {
            $this->model->update(UniversityCaseModel::TYPES, ['id' => $id], $row + ['updated_by' => (int) $actor['id']]);
            $this->log($actor, 'UPDATE', $id, $cur, $row, 'Case type updated');
        }
        $this->typeCache = [];

        return $this->presentType($this->model->type($b, $id));
    }

    /** {template_key, body_id?, appellate_body_id?, code?, name?} — creates a type from the template with its categories (office). */
    public function fromTemplate(array $actor, array $input): array
    {
        $this->assertCaseReady($actor);
        $this->assertCaseOffice($actor);
        $key = is_string($input['template_key'] ?? null) ? $input['template_key'] : '';
        if (!isset(self::TEMPLATE[$key])) {
            throw UniversityException::validation(['template_key' => 'One of ' . implode(', ', array_keys(self::TEMPLATE)) . '.']);
        }
        $t = self::TEMPLATE[$key];
        $b = $actor['branch_id'];
        $findCell = function (?string $template) use ($b): ?int {
            if ($template === null) {
                return null;
            }
            foreach ($this->model->bodies($b, ['template_key' => $template, 'status' => 'active']) as $row) {
                if ((int) $row['org_unit_id'] === (int) $this->model->rootUnitId($b)) {
                    return (int) $row['id'];
                }
            }
            $rows = $this->model->bodies($b, ['template_key' => $template, 'status' => 'active']);

            return $rows === [] ? null : (int) $rows[0]['id'];
        };
        $bodyId = $input['body_id'] ?? $findCell($t['body']);
        if ($bodyId === null) {
            throw UniversityException::validation(['body_id' => $t['body'] === null ? 'Choose the committee or cell that handles these complaints.'
                : 'Create the ' . $t['name'] . ' cell first (M15 standard bodies) or choose a body.']);
        }
        $appellateId = array_key_exists('appellate_body_id', $input) ? $input['appellate_body_id'] : $findCell($t['appellate']);
        $row = ['template_key' => $key, 'code' => $input['code'] ?? $t['code'], 'name' => $input['name'] ?? $t['name'], 'body_id' => $bodyId, 'appellate_body_id' => $appellateId,
            'competent_position_code' => $t['competent'], 'complainant_kinds' => $t['complainants'], 'respondent_kinds' => $t['respondents'],
            'confidentiality' => $t['confidentiality'], 'outcome_mode' => $t['mode'], 'allows_conciliation' => $t['conciliation'], 'filing_days' => $t['filing'],
            'filing_extension_days' => $t['filing_ext'], 'ack_days' => $t['ack'], 'notice_days' => $t['notice'], 'reply_days' => $t['reply'], 'decision_days' => $t['decision'],
            'report_days' => $t['report'], 'action_days' => $t['action'], 'appeal_days' => $t['appeal'], 'appeal_decision_days' => $t['appeal_decision']];
        $type = $this->model->transaction(function () use ($actor, $row, $key) {
            $type = $this->saveType($actor, $row);
            $order = 0;
            foreach (self::TEMPLATE_CATEGORIES[$key] as $code => $name) {
                $order += 10;
                $this->model->insert(UniversityCaseModel::CATEGORIES, ['type_id' => $type['id'], 'code' => $code, 'name' => $name, 'sort_order' => $order]);
            }

            return $type;
        });

        return $this->presentType($this->model->type($b, (int) $type['id']));
    }

    /** {routes: [{org_unit_id, body_id}]} replaces the routing of the type (office). */
    public function saveRoutes(array $actor, int $typeId, array $input): array
    {
        $this->assertCaseReady($actor);
        $this->assertCaseOffice($actor);
        $type = $this->requireType($actor, $typeId);
        $routes = $input['routes'] ?? null;
        if (!is_array($routes)) {
            throw UniversityException::validation(['routes' => 'Give a list of {org_unit_id, body_id}.']);
        }
        $errors = [];
        $clean = [];
        foreach (array_values($routes) as $i => $r) {
            $uid = self::id($r['org_unit_id'] ?? null);
            if ($uid === null || $this->model->unitRow($actor['branch_id'], $uid) === null) {
                $errors["routes.$i.org_unit_id"] = 'Unknown unit.';
                continue;
            }
            $body = $this->bodyOrError($actor, $r['body_id'] ?? null, "routes.$i.body_id", $errors, 'Body');
            if ($body === null) {
                continue;
            }
            if (isset($clean[$uid])) {
                $errors["routes.$i.org_unit_id"] = 'This unit is listed twice.';
            }
            $clean[$uid] = (int) $body['id'];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $type, $clean) {
            $this->model->type($actor['branch_id'], (int) $type['id'], true);
            $this->model->delete(UniversityCaseModel::TYPE_BODIES, ['type_id' => (int) $type['id']]);
            foreach ($clean as $uid => $bid) {
                $this->model->insert(UniversityCaseModel::TYPE_BODIES, ['type_id' => (int) $type['id'], 'org_unit_id' => $uid, 'body_id' => $bid, 'created_by' => (int) $actor['id']]);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', (int) $type['id'], [], ['routes' => $clean], 'Case routing saved');

        return $this->presentType($this->model->type($actor['branch_id'], (int) $type['id']));
    }

    /** {id?, code, name, sort_order?, is_active?} (office). */
    public function saveCategory(array $actor, int $typeId, array $input): array
    {
        $this->assertCaseReady($actor);
        $this->assertCaseOffice($actor);
        $type = $this->requireType($actor, $typeId);
        $errors = [];
        $id = self::id($input['id'] ?? null);
        $cur = $id === null ? null : $this->model->row(UniversityCaseModel::CATEGORIES, ['id' => $id, 'type_id' => (int) $type['id']]);
        if ($id !== null && $cur === null) {
            throw UniversityException::notFound('Category not found.');
        }
        $code = strtolower(trim((string) ($input['code'] ?? $cur['code'] ?? '')));
        if (!preg_match('/^[a-z][a-z0-9_]{1,29}$/', $code)) {
            $errors['code'] = 'Code: 2-30 lower-case letters, digits or underscore.';
        }
        $name = $this->text($input['name'] ?? $cur['name'] ?? null, 150, 'name', $errors, true, 'Name');
        $sort = $this->intIn($input['sort_order'] ?? null, 0, 9999, 'sort_order', $errors, 'Sort order', (int) ($cur['sort_order'] ?? 500));
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $other = $this->model->row(UniversityCaseModel::CATEGORIES, ['type_id' => (int) $type['id'], 'code' => $code]);
        if ($other !== null && (int) $other['id'] !== $id) {
            throw UniversityException::validation(['code' => 'This code is already used.']);
        }
        $row = ['code' => $code, 'name' => $name, 'sort_order' => $sort,
            'is_active' => array_key_exists('is_active', $input) ? self::flag($input['is_active']) : (int) ($cur['is_active'] ?? 1)];
        if ($cur === null) {
            $this->model->insert(UniversityCaseModel::CATEGORIES, $row + ['type_id' => (int) $type['id']]);
        } else {
            $this->model->update(UniversityCaseModel::CATEGORIES, ['id' => $id], $row);
        }

        return $this->presentType($this->model->type($actor['branch_id'], (int) $type['id']));
    }

    // ---------------------------------------------------------------- awareness programmes

    /** {body_id, held_on, title, audience?, participants?} — office or the cell's chair / member secretary / convener. */
    public function addAwareness(array $actor, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $body = $this->bodyOrError($actor, $input['body_id'] ?? null, 'body_id', $errors, 'Cell');
        $held = $this->date($input['held_on'] ?? null, 'held_on', $errors, true, 'Held on');
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, true, 'Title');
        $audience = $this->text($input['audience'] ?? null, 200, 'audience', $errors, false, 'Audience');
        $participants = $this->intIn($input['participants'] ?? null, 0, 1000000, 'participants', $errors, 'Participants', 0);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!$this->isCaseOffice($actor) && !$this->hasRole($actor, (int) $body['id'], self::MANAGER_ROLES)) {
            throw new UniversityException(403, 'Only the grievance office or the chair / member secretary of ' . $body['name'] . ' can record its programmes.', 'FORBIDDEN');
        }
        $id = $this->model->insert(UniversityCaseModel::AWARENESS, ['fk_branchID' => $actor['branch_id'], 'body_id' => (int) $body['id'], 'held_on' => $held, 'title' => $title,
            'audience' => $audience, 'participants' => $participants, 'created_by' => (int) $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], ['body_id' => (int) $body['id'], 'held_on' => $held, 'title' => $title], 'Awareness programme recorded');

        return $this->awareness($actor, ['body_id' => (int) $body['id']]);
    }

    /** (?body_id, from, to) — any staff login. */
    public function awareness(array $actor, array $f): array
    {
        $this->assertCaseReady($actor);
        $filters = [];
        if (self::id($f['body_id'] ?? null) !== null) {
            $filters['body_id'] = self::id($f['body_id']);
        }
        $errors = [];
        foreach (['from', 'to'] as $k) {
            if (!empty($f[$k])) {
                $filters[$k] = $this->date($f[$k], $k, $errors, false, ucfirst($k));
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return array_map(static fn ($w) => ['id' => (int) $w['id'], 'body_id' => (int) $w['body_id'], 'body_code' => $w['body_code'], 'body_name' => $w['body_name'],
            'held_on' => $w['held_on'], 'title' => $w['title'], 'audience' => $w['audience'], 'participants' => (int) $w['participants']], $this->model->awareness($actor['branch_id'], $filters));
    }
}
