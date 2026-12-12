<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';

/**
 * M15 bodies (M15-Q2, Q3, Q4): matter types, bodies and the standard-bodies
 * template, constitutions and reconstitution, seats with terms (ex officio
 * seats resolved from M3 on a date), powers per matter type, and the
 * "members of a body on a date" read API for other modules. The governance
 * office writes; everyone reads.
 */
class UniversityGovBodyService
{
    use UniversityGovSupport;

    /** Standard bodies (M15-Q2). unit: root | faculty | department; reports: template key (faculty_board for a Board of Studies = its faculty's board). */
    public const TEMPLATE = [
        'court' => ['code' => 'COURT', 'name' => 'Court', 'kind' => 'statutory', 'unit' => 'root', 'reports' => null, 'min' => 1, 'confidential' => 0],
        'bom' => ['code' => 'BOM', 'name' => 'Board of Management', 'kind' => 'statutory', 'unit' => 'root', 'reports' => null, 'min' => 4, 'confidential' => 0],
        'ac' => ['code' => 'AC', 'name' => 'Academic Council', 'kind' => 'statutory', 'unit' => 'root', 'reports' => 'bom', 'min' => 2, 'confidential' => 0],
        'fc' => ['code' => 'FC', 'name' => 'Finance Committee', 'kind' => 'statutory', 'unit' => 'root', 'reports' => 'bom', 'min' => 2, 'confidential' => 0],
        'pmb' => ['code' => 'PMB', 'name' => 'Planning and Monitoring Board', 'kind' => 'statutory', 'unit' => 'root', 'reports' => 'bom', 'min' => 1, 'confidential' => 0],
        'faculty_board' => ['code' => 'FB-{UNIT}', 'name' => 'Faculty Board, {UNIT_NAME}', 'kind' => 'statutory', 'unit' => 'faculty', 'reports' => 'ac', 'min' => 2, 'confidential' => 0],
        'bos' => ['code' => 'BOS-{UNIT}', 'name' => 'Board of Studies, {UNIT_NAME}', 'kind' => 'statutory', 'unit' => 'department', 'reports' => 'faculty_board', 'min' => 1, 'confidential' => 0],
        'iqac' => ['code' => 'IQAC', 'name' => 'Internal Quality Assurance Cell', 'kind' => 'cell', 'unit' => 'root', 'reports' => 'bom', 'min' => 4, 'confidential' => 0],
        'sgrc' => ['code' => 'SGRC', 'name' => 'Student Grievance Redressal Committee', 'kind' => 'cell', 'unit' => 'root', 'reports' => null, 'min' => 2, 'confidential' => 1],
        'icc' => ['code' => 'ICC', 'name' => 'Internal Complaints Committee', 'kind' => 'cell', 'unit' => 'root', 'reports' => null, 'min' => 2, 'confidential' => 1],
        'anti_ragging' => ['code' => 'ARC', 'name' => 'Anti-Ragging Committee', 'kind' => 'cell', 'unit' => 'root', 'reports' => null, 'min' => 2, 'confidential' => 1],
        'anti_ragging_squad' => ['code' => 'ARS', 'name' => 'Anti-Ragging Squad', 'kind' => 'cell', 'unit' => 'root', 'reports' => 'anti_ragging', 'min' => 0, 'confidential' => 1],
        'scst_cell' => ['code' => 'SCST', 'name' => 'SC/ST Cell', 'kind' => 'cell', 'unit' => 'root', 'reports' => null, 'min' => 1, 'confidential' => 1],
        'eoc' => ['code' => 'EOC', 'name' => 'Equal Opportunity Cell', 'kind' => 'cell', 'unit' => 'root', 'reports' => null, 'min' => 1, 'confidential' => 0],
        'ombudsperson' => ['code' => 'OMB', 'name' => 'Ombudsperson', 'kind' => 'cell', 'unit' => 'root', 'reports' => null, 'min' => 0, 'confidential' => 1],
        'disciplinary' => ['code' => 'SDC', 'name' => 'Student Disciplinary Committee', 'kind' => 'standing', 'unit' => 'root', 'reports' => null, 'min' => 2, 'confidential' => 1],
    ];

    /** Powers set when the template creates the bodies: matter => [[body, power, next]]. */
    private const TEMPLATE_POWERS = [
        'syllabus' => [['bos', 'recommend', 'faculty_board'], ['faculty_board', 'recommend', 'ac'], ['ac', 'approve', null]],
        'scheme' => [['bos', 'recommend', 'faculty_board'], ['faculty_board', 'recommend', 'ac'], ['ac', 'approve', null]],
        'regulation' => [['bos', 'recommend', 'faculty_board'], ['faculty_board', 'recommend', 'ac'], ['ac', 'approve', null]],
        'programme' => [['ac', 'recommend', 'bom'], ['bom', 'approve', null]],
        'budget' => [['fc', 'recommend', 'bom'], ['bom', 'approve', null]],
        'accounts' => [['fc', 'recommend', 'bom'], ['bom', 'approve', null]],
        'fee' => [['fc', 'recommend', 'bom'], ['bom', 'approve', null]],
        'appointment' => [['bom', 'approve', null]],
        'rules' => [['bom', 'approve', null]],
    ];

    private $model;
    private $audit;
    private $today;
    private $now;
    private ?string $fileRoot;
    private $workflow = null;
    private $pdf = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->auditModule = 'UniversityGovernance';
    }

    // ---------------------------------------------------------------- options and matter types

    public function options(array $actor): array
    {
        $this->assertGovReady($actor);
        $this->ensureMatterTypes($actor);

        return ['body_kinds' => self::BODY_KINDS, 'roles' => self::ROLES, 'seat_kinds' => self::SEAT_KINDS, 'end_reasons' => self::END_REASONS, 'item_kinds' => self::ITEM_KINDS,
            'decisions' => self::DECISIONS, 'circulation_rules' => ['majority', 'two_thirds', 'all'], 'meeting_kinds' => ['ordinary', 'special', 'emergency'],
            'modes' => ['in_person', 'online', 'hybrid'], 'pattern_tokens' => ['{CODE}', '{MEETING}', '{ITEM}', '{YYYY}', '{YY}', '{SEQ3}', '{SEQ4}', '{SEQ5}', '{SEQ6}'],
            'matter_types' => array_map([$this, 'presentMatterType'], $this->model->matterTypes($actor['branch_id'])),
            'template' => array_map(static fn ($k, $t) => ['key' => $k, 'code' => $t['code'], 'name' => $t['name'], 'kind' => $t['kind'], 'unit' => $t['unit']], array_keys(self::TEMPLATE), self::TEMPLATE),
            'is_office' => $this->isGovOffice($actor)];
    }

    /** Adds the default matter types once for the branch (M15-Q4). */
    private function ensureMatterTypes(array $actor): void
    {
        $b = $actor['branch_id'];
        if ($this->model->count(UniversityGovModel::MATTER_TYPES, ['fk_branchID' => $b]) > 0) {
            return;
        }
        $order = 0;
        foreach (self::DEFAULT_MATTER_TYPES as $code => $name) {
            $order += 10;
            $this->model->db->query('INSERT IGNORE INTO ' . UniversityGovModel::MATTER_TYPES . ' (fk_branchID, code, name, sort_order, created_by) VALUES (?, ?, ?, ?, ?)',
                [$b, $code, $name, $order, (int) $actor['id']]);
        }
    }

    private function presentMatterType(array $t): array
    {
        return ['id' => (int) $t['id'], 'code' => $t['code'], 'name' => $t['name'], 'is_active' => (int) $t['is_active'] === 1, 'sort_order' => (int) $t['sort_order']];
    }

    public function matterTypes(array $actor): array
    {
        $this->assertGovReady($actor);
        $this->ensureMatterTypes($actor);

        return array_map([$this, 'presentMatterType'], $this->model->matterTypes($actor['branch_id']));
    }

    /** {id?, code, name, is_active?, sort_order?} — office. */
    public function saveMatterType(array $actor, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $this->ensureMatterTypes($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $id = self::id($input['id'] ?? null);
        $current = $id === null ? null : $this->model->row(UniversityGovModel::MATTER_TYPES, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $current === null) {
            throw UniversityException::notFound('Matter type not found.');
        }
        $code = strtolower(trim((string) ($input['code'] ?? $current['code'] ?? '')));
        if (!preg_match('/^[a-z][a-z0-9_]{1,29}$/', $code)) {
            $errors['code'] = 'Code: 2-30 lower-case letters, digits or underscore.';
        }
        $name = $this->text($input['name'] ?? $current['name'] ?? null, 150, 'name', $errors, true, 'Name');
        $sort = $this->intIn($input['sort_order'] ?? null, 0, 9999, 'sort_order', $errors, 'Sort order', (int) ($current['sort_order'] ?? 500));
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $other = $this->model->row(UniversityGovModel::MATTER_TYPES, ['fk_branchID' => $b, 'code' => $code]);
        if ($other !== null && (int) $other['id'] !== $id) {
            throw UniversityException::validation(['code' => 'This code is already used.']);
        }
        $row = ['code' => $code, 'name' => $name, 'sort_order' => $sort, 'is_active' => array_key_exists('is_active', $input) ? self::flag($input['is_active']) : (int) ($current['is_active'] ?? 1)];
        if ($current === null) {
            $id = $this->model->insert(UniversityGovModel::MATTER_TYPES, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
        } else {
            $this->model->update(UniversityGovModel::MATTER_TYPES, ['id' => $id], $row);
        }
        $this->log($actor, $current === null ? 'CREATE' : 'UPDATE', $id, $current ?? [], $row, 'Governance matter type ' . $code);

        return $this->presentMatterType($this->model->row(UniversityGovModel::MATTER_TYPES, ['id' => $id]));
    }

    // ---------------------------------------------------------------- bodies

    /** Filters: kind, status, unit_id, template_key, q. Everyone. */
    public function bodies(array $actor, array $f): array
    {
        $this->assertGovReady($actor);
        $clean = [];
        foreach (['kind' => self::BODY_KINDS, 'status' => ['active', 'dissolved']] as $k => $allowed) {
            if (isset($f[$k]) && in_array($f[$k], $allowed, true)) {
                $clean[$k] = $f[$k];
            }
        }
        if (self::id($f['unit_id'] ?? null) !== null) {
            $clean['unit_id'] = self::id($f['unit_id']);
        }
        if (isset($f['template_key']) && is_string($f['template_key']) && isset(self::TEMPLATE[$f['template_key']])) {
            $clean['template_key'] = $f['template_key'];
        }
        if (isset($f['q']) && is_string($f['q'])) {
            $clean['q'] = mb_substr(trim($f['q']), 0, 100);
        }

        return array_map([$this, 'presentBody'], $this->model->bodies($actor['branch_id'], $clean));
    }

    public function body(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $body = $this->requireBody($actor, $id);
        $today = ($this->today)();

        return $this->presentBody($body) + [
            'seats' => array_map(fn ($s) => $this->presentSeat($s, $today), $this->model->seats($id, $today)),
            'powers' => array_map([$this, 'presentPower'], $this->model->powers($id)),
            'constitutions' => array_map([$this, 'presentConstitution'], $this->model->constitutions($id)),
            'my_roles' => array_values(array_unique(array_column($this->mySeats($actor, $id), 'role'))),
            'can_manage' => $this->isSecretaryOf($actor, $id), 'is_office' => $this->isGovOffice($actor),
            'meeting_count' => $this->model->meetingCount($id)];
    }

    /**
     * {code, name, name_hi?, kind, org_unit_id, reports_to_body_id?, statute_ref?, purpose?, quorum_kind?, quorum_number?, quorum_fraction?, adjourned_needs_quorum?,
     *  notice_days?, min_meetings_per_year?, term_months?, comment_days?, confidential_default?, allows_circulation?, circulation_rule?, resolution_pattern?,
     *  circulation_pattern?, ends_on?, first_meeting_no?, constitution?: {order_no?, order_date?, effective_from?, notes?}} — office. Update: same fields with id.
     */
    public function saveBody(array $actor, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $b = $actor['branch_id'];
        $id = self::id($input['id'] ?? null);
        $current = $id === null ? null : $this->requireBody($actor, $id);
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $row = [];
        $row['code'] = strtoupper(trim((string) $pick('code')));
        if (!preg_match('/^[A-Z][A-Z0-9-]{1,19}$/', $row['code'])) {
            $errors['code'] = 'Code: 2-20 capital letters, digits or hyphen, starting with a letter.';
        }
        $row['name'] = $this->text($pick('name'), 200, 'name', $errors, true, 'Name');
        $row['name_hi'] = $this->text($pick('name_hi'), 200, 'name_hi', $errors, false, 'Hindi name');
        $row['kind'] = $this->choice($pick('kind'), self::BODY_KINDS, 'kind', $errors, null, 'Kind');
        $unitId = self::id($pick('org_unit_id'));
        if ($unitId === null || $this->model->unitRow($b, $unitId) === null) {
            $errors['org_unit_id'] = 'Choose the org unit the body belongs to.';
        }
        $row['org_unit_id'] = $unitId;
        $reports = $pick('reports_to_body_id');
        $row['reports_to_body_id'] = ($reports === null || $reports === '') ? null : self::id($reports);
        if ($reports !== null && $reports !== '' && ($row['reports_to_body_id'] === null || $this->model->body($b, $row['reports_to_body_id']) === null)) {
            $errors['reports_to_body_id'] = 'Choose an existing body.';
        } elseif ($row['reports_to_body_id'] !== null && $id !== null && ($row['reports_to_body_id'] === $id || in_array($id, $this->model->bodiesAbove($b, $row['reports_to_body_id']), true))) {
            $errors['reports_to_body_id'] = 'A body cannot report to itself or to a body below it.';
        }
        $row['statute_ref'] = $this->text($pick('statute_ref'), 300, 'statute_ref', $errors, false, 'Statute reference');
        $row['purpose'] = $this->text($pick('purpose'), 1000, 'purpose', $errors, false, 'Purpose');
        $row['quorum_kind'] = $this->choice($pick('quorum_kind'), ['number', 'fraction'], 'quorum_kind', $errors, 'fraction', 'Quorum kind');
        if ($row['quorum_kind'] === 'number') {
            $row['quorum_number'] = $this->intIn($pick('quorum_number'), 1, 999, 'quorum_number', $errors, 'Quorum');
            $row['quorum_fraction'] = null;
        } else {
            $fraction = $this->decimal($pick('quorum_fraction') ?? '0.333', 3, '1', 'quorum_fraction', $errors, true, 'Quorum fraction');
            if ($fraction !== null && (float) $fraction <= 0) {
                $errors['quorum_fraction'] = 'Quorum fraction must be above 0 (e.g. 0.333 for one third).';
            }
            $row['quorum_fraction'] = $fraction;
            $row['quorum_number'] = null;
        }
        foreach (['adjourned_needs_quorum' => 0, 'confidential_default' => 0, 'allows_circulation' => 1] as $k => $default) {
            $row[$k] = $pick($k) === null ? $default : self::flag($pick($k));
        }
        $row['notice_days'] = $this->intIn($pick('notice_days'), 0, 90, 'notice_days', $errors, 'Notice period (days)', 7);
        $row['min_meetings_per_year'] = $this->intIn($pick('min_meetings_per_year'), 0, 52, 'min_meetings_per_year', $errors, 'Minimum meetings per year', 0);
        $term = $pick('term_months');
        $row['term_months'] = ($term === null || $term === '') ? null : $this->intIn($term, 1, 120, 'term_months', $errors, 'Term (months)');
        $row['comment_days'] = $this->intIn($pick('comment_days'), 0, 60, 'comment_days', $errors, 'Days for comments on minutes', 7);
        $row['circulation_rule'] = $this->choice($pick('circulation_rule'), ['majority', 'two_thirds', 'all'], 'circulation_rule', $errors, 'majority', 'Circulation pass rule');
        foreach (['resolution_pattern' => ['{CODE}/{MEETING}.{ITEM}', false], 'circulation_pattern' => ['{CODE}/C/{YYYY}/{SEQ3}', true]] as $k => [$default, $circ]) {
            $row[$k] = trim((string) ($pick($k) ?? $default));
            if (($e = self::patternError($row[$k], $circ)) !== null) {
                $errors[$k] = $e;
            }
        }
        $row['ends_on'] = $this->date($pick('ends_on'), 'ends_on', $errors, $row['kind'] === 'ad_hoc', 'End date of the ad hoc committee');
        if ($row['kind'] !== 'ad_hoc' && $pick('ends_on') === null) {
            $row['ends_on'] = null;
        }
        $constitution = null;
        if ($current === null) {
            $c = is_array($input['constitution'] ?? null) ? $input['constitution'] : [];
            $constitution = ['order_no' => $this->text($c['order_no'] ?? null, 100, 'constitution.order_no', $errors, false, 'Order number'),
                'order_date' => $this->date($c['order_date'] ?? null, 'constitution.order_date', $errors, false, 'Order date'),
                'effective_from' => $this->date($c['effective_from'] ?? ($this->today)(), 'constitution.effective_from', $errors, true, 'Constituted from'),
                'notes' => $this->text($c['notes'] ?? null, 1000, 'constitution.notes', $errors, false, 'Notes')];
            $first = $input['first_meeting_no'] ?? null;
            $row['next_meeting_no'] = ($first === null || $first === '') ? 1 : $this->intIn($first, 1, 99999, 'first_meeting_no', $errors, 'Number of the first meeting');
        } elseif (array_key_exists('first_meeting_no', $input)) {
            if ($this->model->meetingCount($id) > 0) {
                $errors['first_meeting_no'] = 'The numbering can only be set before the first meeting.';
            } else {
                $row['next_meeting_no'] = $this->intIn($input['first_meeting_no'], 1, 99999, 'first_meeting_no', $errors, 'Number of the first meeting');
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $other = $this->model->row(UniversityGovModel::BODIES, ['fk_branchID' => $b, 'code' => $row['code']]);
        if ($other !== null && (int) $other['id'] !== $id) {
            throw UniversityException::validation(['code' => 'Another body uses this code.']);
        }
        if ($current !== null && $current['status'] === 'dissolved') {
            throw UniversityException::conflict('A dissolved body cannot be changed.', 'BODY_DISSOLVED');
        }
        $id = (int) $this->model->transaction(function () use ($actor, $b, $id, $row, $current, $constitution) {
            if ($current === null) {
                $id = $this->model->insert(UniversityGovModel::BODIES, $row + ['fk_branchID' => $b, 'template_key' => null, 'created_by' => (int) $actor['id']]);
                $this->model->insert(UniversityGovModel::CONSTITUTIONS, $constitution + ['body_id' => $id, 'created_by' => (int) $actor['id']]);

                return $id;
            }
            $this->model->body($b, $id, true);
            $this->model->update(UniversityGovModel::BODIES, ['id' => $id], $row + ['updated_by' => (int) $actor['id']]);

            return $id;
        });
        $this->log($actor, $current === null ? 'CREATE' : 'UPDATE', $id, $current ?? [], $row, 'Governance body ' . $row['code']);

        return $this->body($actor, $id);
    }

    /** {dissolved_on?, reason} — office. Seats still open end that day; records stay. */
    public function dissolve(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $body = $this->requireBody($actor, $id);
        self::assertBodyActive($body);
        $errors = [];
        $date = $this->date($input['dissolved_on'] ?? ($this->today)(), 'dissolved_on', $errors, true, 'Dissolved on');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $body, $date, $reason) {
            $b = (int) $body['fk_branchID'];
            $this->model->body($b, (int) $body['id'], true);
            if ($this->model->count(UniversityGovModel::MEETINGS, ['body_id' => (int) $body['id'], 'status' => 'noticed']) > 0
                || $this->model->count(UniversityGovModel::CIRCULATIONS, ['body_id' => (int) $body['id'], 'status' => 'open']) > 0) {
                throw UniversityException::conflict('Cancel the noticed meetings and close the open circulations of this body first.', 'BODY_BUSY');
            }
            if ($this->model->openCasesOfBody((int) $body['id']) > 0) {
                throw UniversityException::conflict('This body handles open grievance cases (M18). Move or finish them first.', 'BODY_BUSY');
            }
            foreach ($this->model->seats((int) $body['id']) as $s) {
                if ($s['ended_on'] === null) {
                    $this->model->update(UniversityGovModel::MEMBERS, ['id' => (int) $s['id']], ['ended_on' => max($date, $s['term_from']), 'end_reason' => 'reconstituted',
                        'end_note' => 'Body dissolved', 'updated_by' => (int) $actor['id']]);
                }
            }
            $c = $this->model->currentConstitution((int) $body['id']);
            if ($c !== null) {
                $this->model->update(UniversityGovModel::CONSTITUTIONS, ['id' => (int) $c['id']], ['effective_to' => max($date, $c['effective_from'])]);
            }
            $this->model->update(UniversityGovModel::BODIES, ['id' => (int) $body['id']], ['status' => 'dissolved', 'dissolved_on' => $date, 'dissolved_reason' => $reason,
                'updated_by' => (int) $actor['id']]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['dissolved_on' => $date, 'reason' => $reason], 'Governance body dissolved');

        return $this->body($actor, $id);
    }

    // ---------------------------------------------------------------- template

    /** What the template would create: one row per body (Faculty Boards per faculty, Boards of Studies per department), with exists flags. */
    public function template(array $actor): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);

        return array_map(static fn ($p) => ['key' => $p['key'], 'code' => $p['code'], 'name' => $p['name'], 'kind' => $p['kind'], 'org_unit_id' => $p['org_unit_id'],
            'exists' => $p['existing_id'] !== null, 'code_taken' => $p['code_taken']], $this->templatePlan($actor['branch_id'], array_keys(self::TEMPLATE)));
    }

    private function templatePlan(int $b, array $keys): array
    {
        $root = $this->model->rootUnitId($b);
        if ($root === null) {
            throw UniversityException::conflict('Create the university org unit tree first (bodies belong to a unit).', 'NO_ORG_UNIT');
        }
        $existing = [];
        foreach ($this->model->bodies($b) as $row) {
            if ($row['template_key'] !== null) {
                $existing[$row['template_key'] . ':' . $row['org_unit_id']] = (int) $row['id'];
            }
        }
        $plan = [];
        foreach ($keys as $key) {
            $t = self::TEMPLATE[$key];
            $units = $t['unit'] === 'root' ? [$this->model->unitRow($b, $root)] : $this->model->unitsOfType($b, $t['unit']);
            foreach ($units as $u) {
                $code = str_replace('{UNIT}', strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $u['code'])), $t['code']);
                $code = mb_substr($code, 0, 20);
                $codeRow = $this->model->row(UniversityGovModel::BODIES, ['fk_branchID' => $b, 'code' => $code]);
                $existingId = $existing[$key . ':' . $u['id']] ?? null;
                $plan[] = ['key' => $key, 'code' => $code, 'name' => mb_substr(str_replace('{UNIT_NAME}', (string) $u['name'], $t['name']), 0, 200), 'kind' => $t['kind'],
                    'org_unit_id' => (int) $u['id'], 'unit_path' => (string) ($u['path'] ?? ''), 'parent_id' => isset($u['parent_id']) ? self::intOrNull($u['parent_id']) : null,
                    'existing_id' => $existingId, 'code_taken' => $existingId === null && $codeRow !== null, 'min' => $t['min'], 'confidential' => $t['confidential'], 'reports' => $t['reports']];
            }
        }

        return $plan;
    }

    /** {keys: [template keys]} — office. Creates the missing bodies (each with an empty constitution from today) and their standard powers. */
    public function createFromTemplate(array $actor, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $this->ensureMatterTypes($actor);
        $b = $actor['branch_id'];
        $keys = $input['keys'] ?? null;
        if (!is_array($keys) || $keys === [] || array_diff($keys, array_keys(self::TEMPLATE)) !== []) {
            throw UniversityException::validation(['keys' => 'Choose bodies from the template: ' . implode(', ', array_keys(self::TEMPLATE)) . '.']);
        }
        $created = [];
        $skipped = [];
        $this->model->transaction(function () use ($actor, $b, $keys, &$created, &$skipped) {
            $today = ($this->today)();
            foreach ($this->templatePlan($b, array_values(array_unique($keys))) as $p) {
                if ($p['existing_id'] !== null || $p['code_taken']) {
                    $skipped[] = ['code' => $p['code'], 'reason' => $p['existing_id'] !== null ? 'already created' : 'code used by another body'];
                    continue;
                }
                $id = $this->model->insert(UniversityGovModel::BODIES, ['fk_branchID' => $b, 'code' => $p['code'], 'name' => $p['name'], 'kind' => $p['kind'],
                    'template_key' => $p['key'], 'org_unit_id' => $p['org_unit_id'], 'min_meetings_per_year' => $p['min'], 'confidential_default' => $p['confidential'],
                    'created_by' => (int) $actor['id']]);
                $this->model->insert(UniversityGovModel::CONSTITUTIONS, ['body_id' => $id, 'effective_from' => $today, 'notes' => 'Created from the standard bodies template',
                    'created_by' => (int) $actor['id']]);
                $created[] = ['id' => $id, 'code' => $p['code'], 'name' => $p['name']];
            }
            $this->linkTemplate($actor, $b);

            return true;
        });
        $this->log($actor, 'CREATE', 0, [], ['created' => array_column($created, 'code')], 'Governance bodies from the template');

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** Fills reports-to and the standard powers between template bodies where they are not set yet. */
    private function linkTemplate(array $actor, int $b): void
    {
        $byKey = [];
        $byKeyUnit = [];
        foreach ($this->model->bodies($b, ['status' => 'active']) as $row) {
            if ($row['template_key'] !== null) {
                $byKey[$row['template_key']][] = $row;
                $byKeyUnit[$row['template_key'] . ':' . $row['org_unit_id']] = (int) $row['id'];
            }
        }
        // The body a template body reports to (a Board of Studies to its faculty's board when there is one, else the Academic Council).
        $target = function (array $row, ?string $key) use ($b, $byKey, $byKeyUnit): ?int {
            if ($key === null) {
                return null;
            }
            if ($key === 'faculty_board') {
                $unit = $this->model->unitRow($b, (int) $row['org_unit_id']);
                $parent = $unit === null || $unit['parent_id'] === null ? null : (int) $unit['parent_id'];

                return $parent !== null && isset($byKeyUnit['faculty_board:' . $parent]) ? $byKeyUnit['faculty_board:' . $parent] : (isset($byKey['ac']) ? (int) $byKey['ac'][0]['id'] : null);
            }

            return isset($byKey[$key]) ? (int) $byKey[$key][0]['id'] : null;
        };
        foreach ($byKey as $key => $rows) {
            foreach ($rows as $row) {
                $to = $target($row, self::TEMPLATE[$key]['reports']);
                if ($row['reports_to_body_id'] === null && $to !== null) {
                    $this->model->update(UniversityGovModel::BODIES, ['id' => (int) $row['id']], ['reports_to_body_id' => $to]);
                }
            }
        }
        $types = array_column($this->model->matterTypes($b), 'id', 'code');
        foreach (self::TEMPLATE_POWERS as $matter => $chain) {
            if (!isset($types[$matter])) {
                continue;
            }
            foreach ($chain as [$key, $power, $nextKey]) {
                foreach ($byKey[$key] ?? [] as $row) {
                    $next = $nextKey === null ? null : $target($row, $nextKey);
                    if (($power === 'recommend' && $next === null) || $this->model->power((int) $row['id'], (int) $types[$matter]) !== null) {
                        continue;
                    }
                    $this->model->insert(UniversityGovModel::POWERS, ['body_id' => (int) $row['id'], 'matter_type_id' => (int) $types[$matter], 'power' => $power,
                        'next_body_id' => $next, 'updated_by' => (int) $actor['id']]);
                }
            }
        }
    }

    // ---------------------------------------------------------------- constitutions

    private function presentConstitution(array $c): array
    {
        return ['id' => (int) $c['id'], 'order_no' => $c['order_no'], 'order_date' => $c['order_date'], 'effective_from' => $c['effective_from'], 'effective_to' => $c['effective_to'],
            'notes' => $c['notes'], 'has_file' => $c['file_path'] !== null, 'file_name' => $c['file_name'], 'is_current' => $c['effective_to'] === null];
    }

    /**
     * {effective_from, order_no?, order_date?, notes?} — office (M15-Q3). Ends every open seat on that date (reason reconstituted) and copies them into
     * a new constitution: nominated seats get a new term from the body's term length, ex officio seats stay open. The office then edits the new set.
     */
    public function reconstitute(array $actor, int $bodyId, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $body = $this->requireBody($actor, $bodyId);
        self::assertBodyActive($body);
        $errors = [];
        $from = $this->date($input['effective_from'] ?? null, 'effective_from', $errors, true, 'Reconstituted from');
        $orderNo = $this->text($input['order_no'] ?? null, 100, 'order_no', $errors, false, 'Order number');
        $orderDate = $this->date($input['order_date'] ?? null, 'order_date', $errors, false, 'Order date');
        $notes = $this->text($input['notes'] ?? null, 1000, 'notes', $errors, false, 'Notes');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $newId = (int) $this->model->transaction(function () use ($actor, $body, $from, $orderNo, $orderDate, $notes) {
            $b = (int) $body['fk_branchID'];
            $body = $this->model->body($b, (int) $body['id'], true);
            $current = $this->model->currentConstitution((int) $body['id']);
            if ($current !== null && $from <= $current['effective_from']) {
                throw UniversityException::validation(['effective_from' => 'The new constitution must start after ' . $current['effective_from'] . '.']);
            }
            $open = array_values(array_filter($this->model->seats((int) $body['id']), static fn ($s) => $s['ended_on'] === null && ($s['term_to'] === null || $s['term_to'] >= $from)));
            foreach ($open as $s) {
                if ($s['term_from'] > $from) {
                    throw UniversityException::validation(['effective_from' => 'A seat starts on ' . $s['term_from'] . ', after this date.']);
                }
            }
            if ($current !== null) {
                $this->model->update(UniversityGovModel::CONSTITUTIONS, ['id' => (int) $current['id']], ['effective_to' => self::addDays($from, -1)]);
            }
            $newId = $this->model->insert(UniversityGovModel::CONSTITUTIONS, ['body_id' => (int) $body['id'], 'order_no' => $orderNo, 'order_date' => $orderDate,
                'effective_from' => $from, 'notes' => $notes, 'created_by' => (int) $actor['id']]);
            $termTo = $body['term_months'] === null ? null : self::addDays(self::addMonths($from, (int) $body['term_months']), -1);
            foreach ($open as $s) {
                $this->model->update(UniversityGovModel::MEMBERS, ['id' => (int) $s['id']], ['ended_on' => $from, 'end_reason' => 'reconstituted', 'updated_by' => (int) $actor['id']]);
                $copy = array_intersect_key($s, array_flip(['body_id', 'seat_kind', 'position_code', 'org_unit_id', 'staff_id', 'student_id', 'ext_name', 'ext_designation',
                    'ext_organisation', 'ext_email', 'ext_mobile', 'role', 'category', 'is_voting', 'nomination_ref', 'sort_order']));
                $this->model->insert(UniversityGovModel::MEMBERS, $copy + ['constitution_id' => $newId, 'term_from' => $from,
                    'term_to' => $s['seat_kind'] === 'ex_officio' ? null : $termTo, 'created_by' => (int) $actor['id']]);
            }

            return $newId;
        });
        $this->log($actor, 'UPDATE', $bodyId, [], ['constitution_id' => $newId, 'effective_from' => $from], 'Governance body reconstituted');

        return $this->body($actor, $bodyId);
    }

    /** Multipart: file — office. The constitution / reconstitution order. */
    public function uploadOrder(array $actor, int $constitutionId, ?array $file): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $c = $this->model->row(UniversityGovModel::CONSTITUTIONS, ['id' => $constitutionId]);
        $body = $c === null ? null : $this->model->body($actor['branch_id'], (int) $c['body_id']);
        if ($body === null) {
            throw UniversityException::notFound('Constitution not found.');
        }
        $u = $this->readUpload($file);
        $path = $this->storeFile($actor['branch_id'], 'orders', $u['content'], $u['ext']);
        $this->model->update(UniversityGovModel::CONSTITUTIONS, ['id' => $constitutionId], ['file_name' => $u['name'], 'file_path' => $path, 'sha256' => hash('sha256', $u['content'])]);

        return $this->presentConstitution($this->model->row(UniversityGovModel::CONSTITUTIONS, ['id' => $constitutionId]));
    }

    /** @return array{content: string, name: string} — everyone (orders are public records). */
    public function orderFile(array $actor, int $constitutionId): array
    {
        $this->assertGovReady($actor);
        $c = $this->model->row(UniversityGovModel::CONSTITUTIONS, ['id' => $constitutionId]);
        if ($c === null || $c['file_path'] === null || $this->model->body($actor['branch_id'], (int) $c['body_id']) === null) {
            throw UniversityException::notFound('Order not found.');
        }

        return ['content' => $this->readStored($c['file_path'], $c['sha256']), 'name' => $c['file_name']];
    }

    // ---------------------------------------------------------------- seats

    /** All seats with history (?all=1) or the seats on a date. Everyone. */
    public function seats(array $actor, int $bodyId, array $f): array
    {
        $this->assertGovReady($actor);
        $this->requireBody($actor, $bodyId);
        $errors = [];
        $date = $this->date($f['date'] ?? null, 'date', $errors, false, 'Date') ?? ($this->today)();
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $all = self::flag($f['all'] ?? null) === 1;

        return array_map(fn ($s) => $this->presentSeat($s, $date), $this->model->seats($bodyId, $all ? null : $date));
    }

    /**
     * Read API for other modules (M15-Q11): the members of a body on a date, with the person resolved in each seat.
     * @return list<array{seat_id: int, role: string, is_voting: bool, seat_kind: string, staff_id: ?int, student_id: ?int, name: string, label: string}>
     */
    public function membersOn(array $actor, int $bodyId, string $date): array
    {
        $this->assertGovReady($actor);
        $this->requireBody($actor, $bodyId);
        $out = [];
        foreach ($this->model->seats($bodyId, $date) as $s) {
            $h = $this->holderOf($s, $date);
            if ($h['vacant']) {
                continue;
            }
            $out[] = ['seat_id' => (int) $s['id'], 'role' => $s['role'], 'is_voting' => (int) $s['is_voting'] === 1, 'seat_kind' => $s['seat_kind'], 'staff_id' => $h['staff_id'],
                'student_id' => $h['student_id'], 'name' => $h['name'], 'label' => self::seatLabel($s)];
        }

        return $out;
    }

    /**
     * {seat_kind, position_code + org_unit_id | staff_id | student_id | external: {name, designation?, organisation?, email?, mobile?}, role?, category?, is_voting?,
     *  nomination_ref?, term_from?, term_to?, sort_order?} — office.
     */
    public function addSeat(array $actor, int $bodyId, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $body = $this->requireBody($actor, $bodyId);
        self::assertBodyActive($body);
        $b = $actor['branch_id'];
        $errors = [];
        $row = ['seat_kind' => $this->choice($input['seat_kind'] ?? null, self::SEAT_KINDS, 'seat_kind', $errors, null, 'Seat kind'), 'position_code' => null, 'org_unit_id' => null,
            'staff_id' => null, 'student_id' => null, 'ext_name' => null, 'ext_designation' => null, 'ext_organisation' => null, 'ext_email' => null, 'ext_mobile' => null];
        switch ($row['seat_kind']) {
            case 'ex_officio':
                $code = is_string($input['position_code'] ?? null) ? $input['position_code'] : '';
                $pos = $code === '' ? null : $this->model->position($code);
                if ($pos === null || $pos['status'] !== 'active') {
                    $errors['position_code'] = 'Choose an active position.';
                }
                $unit = self::id($input['org_unit_id'] ?? null);
                if ($unit === null || $this->model->unitRow($b, $unit) === null) {
                    $errors['org_unit_id'] = 'Choose the unit of the position (e.g. the faculty for a Dean).';
                }
                $row['position_code'] = $code;
                $row['org_unit_id'] = $unit;
                break;
            case 'staff':
                $row['staff_id'] = self::id($input['staff_id'] ?? null);
                $staff = $row['staff_id'] === null ? null : $this->model->staffRow($b, $row['staff_id']);
                if ($staff === null || $staff['status'] !== 'Active') {
                    $errors['staff_id'] = 'Choose an active staff member.';
                }
                break;
            case 'student':
                $row['student_id'] = self::id($input['student_id'] ?? null);
                if ($row['student_id'] === null || $this->model->studentRow($row['student_id']) === null) {
                    $errors['student_id'] = 'Choose the student.';
                }
                break;
            case 'external':
                $x = is_array($input['external'] ?? null) ? $input['external'] : [];
                $row['ext_name'] = $this->text($x['name'] ?? null, 150, 'external.name', $errors, true, 'Name');
                $row['ext_designation'] = $this->text($x['designation'] ?? null, 150, 'external.designation', $errors, false, 'Designation');
                $row['ext_organisation'] = $this->text($x['organisation'] ?? null, 200, 'external.organisation', $errors, false, 'Organisation');
                $row['ext_email'] = $this->text($x['email'] ?? null, 150, 'external.email', $errors, false, 'Email');
                if ($row['ext_email'] !== null && !filter_var($row['ext_email'], FILTER_VALIDATE_EMAIL)) {
                    $errors['external.email'] = 'Enter a valid email address.';
                }
                $row['ext_mobile'] = $this->text($x['mobile'] ?? null, 20, 'external.mobile', $errors, false, 'Mobile');
                break;
        }
        $row += $this->seatTerms($body, $input, null, $errors);
        if ($row['seat_kind'] !== null && in_array($row['seat_kind'], ['student', 'external'], true) && in_array($row['role'], ['chair', 'vice_chair', 'member_secretary'], true)) {
            $errors['role'] = 'A student or external member cannot be chair, vice-chair or member secretary.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = (int) $this->model->transaction(function () use ($actor, $body, $row) {
            $this->model->body((int) $body['fk_branchID'], (int) $body['id'], true);
            $c = $this->model->currentConstitution((int) $body['id']);
            if ($c === null) {
                throw UniversityException::conflict('The body has no current constitution.', 'NO_CONSTITUTION');
            }
            if ($row['term_from'] < $c['effective_from']) {
                throw UniversityException::validation(['term_from' => 'The current constitution starts on ' . $c['effective_from'] . '.']);
            }
            foreach ($this->model->seats((int) $body['id'], $row['term_from']) as $s) {
                if ($s['seat_kind'] === $row['seat_kind'] && $s['position_code'] === $row['position_code'] && (int) $s['org_unit_id'] === (int) $row['org_unit_id']
                    && (int) $s['staff_id'] === (int) $row['staff_id'] && (int) $s['student_id'] === (int) $row['student_id'] && $row['seat_kind'] !== 'external') {
                    throw UniversityException::conflict('This person or position already has a seat on the body.', 'SEAT_EXISTS');
                }
            }

            return $this->model->insert(UniversityGovModel::MEMBERS, $row + ['body_id' => (int) $body['id'], 'constitution_id' => (int) $c['id'], 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Governance seat on ' . $body['code']);

        return $this->presentSeat($this->model->seat($id));
    }

    /** Role, voting, category, nomination, term and order of a seat (as for addSeat); used by add and update. */
    private function seatTerms(array $body, array $input, ?array $current, array &$errors): array
    {
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $out = ['role' => $this->choice($pick('role'), self::ROLES, 'role', $errors, 'member', 'Role')];
        $out['category'] = $this->text($pick('category'), 100, 'category', $errors, false, 'Category');
        $voting = $pick('is_voting');
        $out['is_voting'] = $out['role'] === 'special_invitee' ? 0 : ($voting === null ? 1 : self::flag($voting));
        $out['nomination_ref'] = $this->text($pick('nomination_ref'), 150, 'nomination_ref', $errors, false, 'Nomination order');
        $out['term_from'] = $this->date($pick('term_from') ?? ($this->today)(), 'term_from', $errors, true, 'Term from');
        $kind = $current['seat_kind'] ?? ($input['seat_kind'] ?? null);
        if (array_key_exists('term_to', $input) || $current !== null) {
            $out['term_to'] = $this->date($pick('term_to'), 'term_to', $errors, false, 'Term to');
        } else {
            $out['term_to'] = $kind === 'ex_officio' || $body['term_months'] === null || $out['term_from'] === null ? null
                : self::addDays(self::addMonths($out['term_from'], (int) $body['term_months']), -1);
        }
        if ($out['term_to'] !== null && $out['term_from'] !== null && $out['term_to'] < $out['term_from']) {
            $errors['term_to'] = 'The term cannot end before it starts.';
        }
        $out['sort_order'] = $this->intIn($pick('sort_order'), 0, 9999, 'sort_order', $errors, 'Order', 0);

        return $out;
    }

    /** {role?, category?, is_voting?, nomination_ref?, term_from?, term_to?, sort_order?, external?} — office. Open seats only. */
    public function updateSeat(array $actor, int $seatId, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        [$seat, $body] = $this->requireSeat($actor, $seatId);
        if ($seat['ended_on'] !== null) {
            throw UniversityException::conflict('An ended seat cannot be changed.', 'SEAT_ENDED');
        }
        $errors = [];
        $row = $this->seatTerms($body, $input, $seat, $errors);
        if (in_array($seat['seat_kind'], ['student', 'external'], true) && in_array($row['role'], ['chair', 'vice_chair', 'member_secretary'], true)) {
            $errors['role'] = 'A student or external member cannot be chair, vice-chair or member secretary.';
        }
        if ($seat['seat_kind'] === 'external' && is_array($input['external'] ?? null)) {
            $x = $input['external'];
            foreach (['name' => 150, 'designation' => 150, 'organisation' => 200, 'email' => 150, 'mobile' => 20] as $k => $max) {
                if (array_key_exists($k, $x)) {
                    $row['ext_' . $k] = $this->text($x[$k], $max, 'external.' . $k, $errors, $k === 'name', ucfirst($k));
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityGovModel::MEMBERS, ['id' => $seatId], $row + ['updated_by' => (int) $actor['id']]);
        $this->log($actor, 'UPDATE', $seatId, $seat, $row, 'Governance seat on ' . $body['code']);

        return $this->presentSeat($this->model->seat($seatId));
    }

    /** {ended_on, end_reason, note?} — office. Nothing is deleted. */
    public function endSeat(array $actor, int $seatId, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        [$seat, $body] = $this->requireSeat($actor, $seatId);
        if ($seat['ended_on'] !== null) {
            throw UniversityException::conflict('This seat has already ended.', 'SEAT_ENDED');
        }
        $errors = [];
        $date = $this->date($input['ended_on'] ?? null, 'ended_on', $errors, true, 'Ended on');
        $reason = $this->choice($input['end_reason'] ?? null, self::END_REASONS, 'end_reason', $errors, null, 'Reason');
        $note = $this->text($input['note'] ?? null, 500, 'note', $errors, false, 'Note');
        if ($date !== null && $date < $seat['term_from']) {
            $errors['ended_on'] = 'The seat started on ' . $seat['term_from'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityGovModel::MEMBERS, ['id' => $seatId], ['ended_on' => $date, 'end_reason' => $reason, 'end_note' => $note, 'updated_by' => (int) $actor['id']]);
        $this->log($actor, 'UPDATE', $seatId, $seat, ['ended_on' => $date, 'end_reason' => $reason], 'Governance seat ended on ' . $body['code']);

        return $this->presentSeat($this->model->seat($seatId));
    }

    private function requireSeat(array $actor, int $seatId): array
    {
        $seat = $this->model->seat($seatId);
        $body = $seat === null ? null : $this->model->body($actor['branch_id'], (int) $seat['body_id']);
        if ($body === null) {
            throw UniversityException::notFound('Seat not found.');
        }
        self::assertBodyActive($body);

        return [$seat, $body];
    }

    // ---------------------------------------------------------------- powers

    private function presentPower(array $p): array
    {
        return ['matter_type_id' => (int) $p['matter_type_id'], 'matter_code' => $p['matter_code'], 'matter_name' => $p['matter_name'], 'power' => $p['power'],
            'next_body_id' => self::intOrNull($p['next_body_id']), 'next_body_code' => $p['next_body_code'], 'next_body_name' => $p['next_body_name']];
    }

    public function powers(array $actor, int $bodyId): array
    {
        $this->assertGovReady($actor);
        $this->requireBody($actor, $bodyId);

        return array_map([$this, 'presentPower'], $this->model->powers($bodyId));
    }

    /** {powers: [{matter_type_id, power: recommend|approve|note, next_body_id?}]} replaces the list — office. */
    public function savePowers(array $actor, int $bodyId, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $body = $this->requireBody($actor, $bodyId);
        self::assertBodyActive($body);
        $b = $actor['branch_id'];
        $list = $input['powers'] ?? null;
        if (!is_array($list) || !array_is_list($list) || count($list) > 100) {
            throw UniversityException::validation(['powers' => 'Send a list of up to 100 powers.']);
        }
        $errors = [];
        $rows = [];
        foreach ($list as $i => $p) {
            $p = is_array($p) ? $p : [];
            $f = 'powers.' . $i . '.';
            $mt = self::id($p['matter_type_id'] ?? null);
            if ($mt === null || $this->model->row(UniversityGovModel::MATTER_TYPES, ['id' => $mt, 'fk_branchID' => $b]) === null) {
                $errors[$f . 'matter_type_id'] = 'Choose a matter type.';
            } elseif (isset($rows[$mt])) {
                $errors[$f . 'matter_type_id'] = 'Each matter type once.';
            }
            $power = $this->choice($p['power'] ?? null, ['recommend', 'approve', 'note'], $f . 'power', $errors, null, 'Power');
            $next = null;
            if ($power === 'recommend') {
                $next = self::id($p['next_body_id'] ?? null);
                $nb = $next === null ? null : $this->model->body($b, $next);
                if ($nb === null || $nb['status'] !== 'active' || $next === $bodyId) {
                    $errors[$f . 'next_body_id'] = 'Choose the active body the recommendation goes to.';
                } elseif ($mt !== null && $this->recommendLoop($bodyId, $next, $mt)) {
                    $errors[$f . 'next_body_id'] = 'This would send recommendations round in a circle.';
                }
            }
            if ($mt !== null) {
                $rows[$mt] = ['body_id' => $bodyId, 'matter_type_id' => $mt, 'power' => $power, 'next_body_id' => $next, 'updated_by' => (int) $actor['id']];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($b, $bodyId, $rows) {
            $this->model->body($b, $bodyId, true);
            $this->model->delete(UniversityGovModel::POWERS, ['body_id' => $bodyId]);
            foreach ($rows as $row) {
                $this->model->insert(UniversityGovModel::POWERS, $row);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $bodyId, [], ['powers' => array_values($rows)], 'Governance powers of ' . $body['code']);

        return $this->powers($actor, $bodyId);
    }

    /** True when following the recommend chain of the matter type from $next comes back to $bodyId. */
    private function recommendLoop(int $bodyId, int $next, int $matterTypeId): bool
    {
        $seen = [];
        $current = $next;
        while (!isset($seen[$current])) {
            if ($current === $bodyId) {
                return true;
            }
            $seen[$current] = true;
            $p = $this->model->power($current, $matterTypeId);
            if ($p === null || $p['power'] !== 'recommend') {
                return false;
            }
            $current = (int) $p['next_body_id'];
        }

        return false;
    }
}
