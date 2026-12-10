<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityRecruitmentSupport.php';

/**
 * U11b setup: settings, reservation categories (with the central sample),
 * the sanctioned-post register (U11b-Q2), roster registers with their
 * opening entries (U11b-Q3), eligibility criteria sets (U11b-Q7, UGC 2018
 * samples) and screening schemes (U11b-Q8, UGC 2018 Table 3A sample), and
 * the setup check. HR office only, except reading posts and rosters.
 */
class UniversityRecruitmentSetupService
{
    use UniversityFacultySupport;
    use UniversityRecruitmentSupport;

    public const DOCUMENT_TYPES = ['uni_rec_requisition', 'uni_rec_advertisement', 'uni_rec_selection'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityRecruitment';
    }

    // ---------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertRecReady($actor);
        $s = $this->recSettingsRow($actor['branch_id']);

        return ['roster_unit' => $s['roster_unit'], 'objection_days' => (int) $s['objection_days'], 'waitlist_months' => (int) $s['waitlist_months'],
            'retention_years' => (int) $s['retention_years'], 'quorum' => (int) $s['quorum'], 'min_external_experts' => (int) $s['min_external_experts'],
            'online_account_role' => $s['online_account_role'], 'application_prefix' => $s['application_prefix']];
    }

    /** {roster_unit?, objection_days?, waitlist_months?, retention_years?, quorum?, min_external_experts?, online_account_role?, application_prefix?} */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $errors = [];
        $row = [];
        if (array_key_exists('roster_unit', $input)) {
            $row['roster_unit'] = $this->choice($input['roster_unit'], ['university', 'department'], 'roster_unit', $errors, null, 'Roster unit');
        }
        foreach (['objection_days' => [1, 60, 'Objection window (days)'], 'waitlist_months' => [1, 36, 'Wait list validity (months)'], 'retention_years' => [1, 30, 'Document retention (years)'],
            'quorum' => [1, 20, 'Quorum'], 'min_external_experts' => [0, 10, 'External experts needed']] as $k => [$min, $max, $label]) {
            if (array_key_exists($k, $input)) {
                $row[$k] = $this->intIn($input[$k], $min, $max, $k, $errors, $label);
            }
        }
        if (array_key_exists('online_account_role', $input)) {
            $role = is_string($input['online_account_role']) ? strtolower(trim($input['online_account_role'])) : '';
            preg_match('/^bank_[a-z0-9_]{1,30}$/', $role) ? $row['online_account_role'] = $role : $errors['online_account_role'] = 'Online fees: a bank role such as bank_online (as named in the M5 posting rules).';
        }
        if (array_key_exists('application_prefix', $input)) {
            $prefix = is_string($input['application_prefix']) ? strtoupper(trim($input['application_prefix'])) : '';
            preg_match('/^[A-Z][A-Z0-9]{0,9}$/', $prefix) ? $row['application_prefix'] = $prefix : $errors['application_prefix'] = 'Application number prefix: 1 to 10 letters or digits, starting with a letter.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $old = $this->settings($actor);
        if (isset($row['roster_unit']) && $row['roster_unit'] !== $old['roster_unit'] && $this->model->count(UniversityRecruitmentModel::ROSTERS, ['fk_branchID' => $actor['branch_id']]) > 0) {
            throw UniversityException::conflict('Rosters exist already: the roster unit cannot change any more.', 'ROSTERS_EXIST');
        }
        $this->model->transaction(function () use ($actor, $row) {
            $this->model->lockRecSettings($actor['branch_id']);
            if ($row !== []) {
                $this->model->update(UniversityRecruitmentModel::REC_SETTINGS, ['fk_branchID' => $actor['branch_id']], $row + ['updated_by' => (int) $actor['id']]);
            }
        });
        $this->log($actor, 'UPDATE', $actor['branch_id'], $old, $row, 'Recruitment settings saved');

        return $this->settings($actor);
    }

    /** What is missing before recruitment can run. */
    public function setupCheck(array $actor): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $items = [];
        $add = static function (string $key, bool $ok, string $text) use (&$items) {
            $items[] = ['key' => $key, 'ok' => $ok, 'text' => $text];
        };
        $cats = $this->model->rows(UniversityRecruitmentModel::CATEGORIES, ['fk_branchID' => $b, 'status' => 'active']);
        $vertical = array_filter($cats, static fn ($c) => $c['kind'] === 'vertical');
        $percent = array_sum(array_map(static fn ($c) => (int) $c['is_unreserved'] === 1 ? 0 : self::scaled((string) $c['percent'], 2), $vertical));
        $add('categories', count(array_filter($vertical, static fn ($c) => (int) $c['is_unreserved'] === 1)) === 1 && $percent < 10000,
            'Reservation categories: one open category (UR) and reserved shares below 100% (' . self::hundredths($percent) . '% reserved).');
        $add('posts', $this->model->count(UniversityRecruitmentModel::POSTS, ['fk_branchID' => $b, 'status' => 'active']) > 0, 'Sanctioned posts entered.');
        $rosters = $this->model->rows(UniversityRecruitmentModel::ROSTERS, ['fk_branchID' => $b]);
        $add('rosters', $rosters !== [] && count(array_filter($rosters, static fn ($r) => $r['status'] !== 'locked')) === 0,
            'Roster registers made and their opening entries completed (' . count($rosters) . ' rosters).');
        $add('criteria', $this->model->count(UniversityRecruitmentModel::CRITERIA_SETS, ['fk_branchID' => $b, 'status' => 'active']) > 0, 'Eligibility criteria sets.');
        $chains = $this->model->chainsFor($b, self::DOCUMENT_TYPES);
        foreach (self::DOCUMENT_TYPES as $t) {
            $add('chain_' . $t, isset($chains[$t]), 'Approval chain for ' . $t . ' (M4).');
        }
        $add('hr_officer', $this->model->positionHolders($b, 'hr_officer') > 0, 'Someone holds the position hr_officer (the administrator can also do HR work).');
        $add('faculty_live', $this->isFacLive($b), 'Faculty career (U11a) is live: needed for joining.');
        $s = $this->recSettingsRow($b);
        $date = ($this->today)();
        foreach ([$s['online_account_role'], 'rec_fee_income'] as $role) {
            $add('posting_' . $role, $this->ruleExists($b, 'fee_received', $role, $date), 'M5 posting rule uni_rec / fee_received / ' . $role . ' (needed when an advertisement has a fee; offline roles such as cash are checked when used; refunds reverse the receipt).');
        }

        return ['ready' => count(array_filter($items, static fn ($i) => !$i['ok'])) === 0, 'items' => $items];
    }

    private function ruleExists(int $branchId, string $event, string $role, string $date): bool
    {
        return $this->model->postingRule($branchId, 'uni_rec', $event, $role, $date) !== null;
    }

    /** Designations, units, pay levels, categories, criteria sets and schemes for forms. */
    public function options(array $actor): array
    {
        $this->assertRecReady($actor);
        $b = $actor['branch_id'];

        return ['designations' => array_map(static fn ($d) => ['id' => (int) $d['id'], 'name' => $d['designation']], $this->model->designations($b)),
            'pay_levels' => array_map(static fn ($l) => ['id' => (int) $l['id'], 'code' => $l['code'], 'name' => $l['name'], 'cadre' => $l['cadre']], $this->model->levels($b)),
            'categories' => array_values(array_map([$this, 'presentCategory'], $this->categoryMap($b))),
            'criteria_sets' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'status' => $c['status']],
                $this->model->rows(UniversityRecruitmentModel::CRITERIA_SETS, ['fk_branchID' => $b])),
            'screening_schemes' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'status' => $c['status']],
                $this->model->rows(UniversityRecruitmentModel::SCHEMES, ['fk_branchID' => $b])),
            'member_roles' => self::MEMBER_ROLES, 'represents' => self::REPRESENTS];
    }

    // -------------------------------------------------------------- categories

    public function categories(array $actor): array
    {
        $this->assertRecReady($actor);

        return array_values(array_map([$this, 'presentCategory'], $this->categoryMap($actor['branch_id'])));
    }

    /** {id?, code, name, kind, is_unreserved?, percent, age_relaxation_years?, marks_relaxation?, fee_exempt?, sort_order?, status?} */
    public function saveCategory(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $id = self::id($input['id'] ?? null);
        $old = $id === null ? null : $this->model->row(UniversityRecruitmentModel::CATEGORIES, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Category not found.');
        }
        $errors = [];
        $code = is_string($input['code'] ?? null) ? strtoupper(trim($input['code'])) : '';
        if (!preg_match('/^[A-Z][A-Z0-9_-]{0,19}$/', $code)) {
            $errors['code'] = 'Code: 1 to 20 capital letters, digits, - or _ (e.g. SC, OBC, PWD).';
        }
        $row = ['code' => $code, 'name' => $this->text($input['name'] ?? null, 100, 'name', $errors, true, 'Name'),
            'kind' => $this->choice($input['kind'] ?? null, ['vertical', 'horizontal'], 'kind', $errors, 'vertical', 'Kind'),
            'is_unreserved' => self::flag($input['is_unreserved'] ?? 0),
            'percent' => $this->decimal($input['percent'] ?? '0', 2, '100', 'percent', $errors, true, 'Percent'),
            'age_relaxation_years' => $this->intIn($input['age_relaxation_years'] ?? null, 0, 20, 'age_relaxation_years', $errors, 'Age relaxation', 0),
            'marks_relaxation' => $this->decimal($input['marks_relaxation'] ?? '0', 2, '100', 'marks_relaxation', $errors, true, 'Marks relaxation'),
            'fee_exempt' => self::flag($input['fee_exempt'] ?? 0), 'sort_order' => $this->intIn($input['sort_order'] ?? null, 0, 9999, 'sort_order', $errors, 'Sort order', 100),
            'status' => $this->choice($input['status'] ?? null, ['active', 'inactive'], 'status', $errors, 'active', 'Status')];
        if ($row['is_unreserved'] === 1 && $row['kind'] !== 'vertical') {
            $errors['is_unreserved'] = 'The open category is vertical.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $saved = $this->model->transaction(function () use ($actor, $b, $id, $old, $row) {
            $this->model->lockRecSettings($b);
            $dup = $this->model->row(UniversityRecruitmentModel::CATEGORIES, ['fk_branchID' => $b, 'code' => $row['code']]);
            if ($dup !== null && (int) $dup['id'] !== (int) $id) {
                throw UniversityException::validation(['code' => 'This code is used already.']);
            }
            if ($row['is_unreserved'] === 1) {
                $open = $this->unreservedCategory($b);
                if ($open !== null && (int) $open['id'] !== (int) $id) {
                    throw UniversityException::validation(['is_unreserved' => 'There is one open category already (' . $open['code'] . ').']);
                }
            }
            if ($old !== null && $this->categoryUsed((int) $old['id']) && ($old['kind'] !== $row['kind'] || (int) $old['is_unreserved'] !== $row['is_unreserved'] || $old['code'] !== $row['code'])) {
                throw UniversityException::conflict('The category is used on rosters or applications: its code and kind cannot change.', 'CATEGORY_IN_USE');
            }
            if ($old === null) {
                return $this->model->insert(UniversityRecruitmentModel::CATEGORIES, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            }
            $this->model->update(UniversityRecruitmentModel::CATEGORIES, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $saved, $old ?? [], $row, 'Recruitment category saved');

        return $this->presentCategory($this->model->row(UniversityRecruitmentModel::CATEGORIES, ['id' => $saved]));
    }

    /** Seeds UR, SC 15, ST 7.5, OBC-NCL 27, EWS 10 and PwD 4% (horizontal) when no category exists (U11b-Q3 sample; check against the state Act). */
    public function sampleCategories(array $actor): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $b) {
            $this->model->lockRecSettings($b);
            if ($this->model->count(UniversityRecruitmentModel::CATEGORIES, ['fk_branchID' => $b]) > 0) {
                throw UniversityException::conflict('Categories exist already; edit them instead.', 'CATEGORIES_EXIST');
            }
            foreach ([['UR', 'Unreserved', 'vertical', 1, '0.00', 0, '0.00', 0, 10], ['SC', 'Scheduled Castes', 'vertical', 0, '15.00', 5, '5.00', 1, 20],
                ['ST', 'Scheduled Tribes', 'vertical', 0, '7.50', 5, '5.00', 1, 30], ['OBC', 'Other Backward Classes (non-creamy layer)', 'vertical', 0, '27.00', 3, '5.00', 0, 40],
                ['EWS', 'Economically Weaker Sections', 'vertical', 0, '10.00', 0, '0.00', 0, 50], ['PWD', 'Persons with Benchmark Disabilities', 'horizontal', 0, '4.00', 10, '5.00', 1, 60]] as $c) {
                $this->model->insert(UniversityRecruitmentModel::CATEGORIES, ['fk_branchID' => $b, 'code' => $c[0], 'name' => $c[1], 'kind' => $c[2], 'is_unreserved' => $c[3], 'percent' => $c[4],
                    'age_relaxation_years' => $c[5], 'marks_relaxation' => $c[6], 'fee_exempt' => $c[7], 'sort_order' => $c[8], 'created_by' => (int) $actor['id']]);
            }
        });
        $this->log($actor, 'CREATE', $b, [], ['sample' => 'central'], 'Recruitment categories seeded');

        return $this->categories($actor);
    }

    private function categoryUsed(int $id): bool
    {
        return $this->model->count(UniversityRecruitmentModel::POINTS, ['category_id' => $id]) > 0 || $this->model->count(UniversityRecruitmentModel::APPLICATIONS, ['category_id' => $id]) > 0
            || $this->model->count(UniversityRecruitmentModel::SEATS, ['category_id' => $id]) > 0;
    }

    private function presentCategory(array $c): array
    {
        return ['id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'kind' => $c['kind'], 'is_unreserved' => (int) $c['is_unreserved'] === 1, 'percent' => $c['percent'],
            'age_relaxation_years' => (int) $c['age_relaxation_years'], 'marks_relaxation' => $c['marks_relaxation'], 'fee_exempt' => (int) $c['fee_exempt'] === 1,
            'sort_order' => (int) $c['sort_order'], 'status' => $c['status']];
    }

    // ------------------------------------------------------------ sanctioned posts

    /** Sanctioned posts with filled, in process and vacant (U11b-Q2). Filters: org_unit_id, designation_id, status. HR sees all; others their units. */
    public function posts(array $actor, array $filters = []): array
    {
        $this->assertRecReady($actor);
        $f = [];
        foreach (['org_unit_id', 'designation_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, ['active', 'inactive'], true)) {
            $f['status'] = $filters['status'];
        }
        if (!$this->isHr($actor)) {
            $f['unit_ids'] = $this->scopeUnits($actor);
        }

        return array_map(fn ($p) => $this->presentPost($actor['branch_id'], $p), $this->model->posts($actor['branch_id'], $f));
    }

    public function post(array $actor, int $id): array
    {
        $this->assertRecReady($actor);
        foreach ($this->model->posts($actor['branch_id'], $this->isHr($actor) ? [] : ['unit_ids' => $this->scopeUnits($actor)]) as $row) {
            if ((int) $row['id'] === $id) {
                return $this->presentPost($actor['branch_id'], $row) + ['changes' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'old_count' => (int) $c['old_count'],
                    'new_count' => (int) $c['new_count'], 'order_no' => $c['order_no'], 'order_date' => $c['order_date'], 'reason' => $c['reason'], 'created_by' => (int) $c['created_by'],
                    'created_at' => $c['created_at']], $this->model->rows(UniversityRecruitmentModel::POST_CHANGES, ['post_id' => $id]))];
            }
        }
        throw UniversityException::notFound('Sanctioned post not found.');
    }

    /** {org_unit_id, designation_id, level_id?, cadre, sanctioned, order_no, order_date, pwd_identified?} */
    public function createPost(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $unit = ($u = self::id($input['org_unit_id'] ?? null)) === null ? null : $this->model->orgUnit($b, $u);
        if ($unit === null) {
            $errors['org_unit_id'] = 'Choose an org unit of this university.';
        }
        $designation = ($d = self::id($input['designation_id'] ?? null)) === null ? null : $this->model->designation($b, $d);
        if ($designation === null) {
            $errors['designation_id'] = 'Choose a designation of this institution.';
        }
        $level = null;
        if (($l = self::id($input['level_id'] ?? null)) !== null && ($level = $this->levelRow($b, $l)) === null) {
            $errors['level_id'] = 'Choose a pay level of this university.';
        }
        $row = ['cadre' => $this->choice($input['cadre'] ?? null, ['teaching', 'non_teaching', 'other'], 'cadre', $errors, null, 'Cadre'),
            'sanctioned' => $this->intIn($input['sanctioned'] ?? null, 1, 5000, 'sanctioned', $errors, 'Sanctioned posts'),
            'order_no' => $this->text($input['order_no'] ?? null, 100, 'order_no', $errors, true, 'Sanction order number'),
            'order_date' => $this->date($input['order_date'] ?? null, 'order_date', $errors, true, 'Sanction order date'),
            'pwd_identified' => array_key_exists('pwd_identified', $input) ? self::flag($input['pwd_identified']) : 1];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $unit, $designation, $level, $row) {
            $this->model->lockRecSettings($b);
            if ($this->model->row(UniversityRecruitmentModel::POSTS, ['fk_branchID' => $b, 'org_unit_id' => (int) $unit['id'], 'designation_id' => (int) $designation['id']]) !== null) {
                throw UniversityException::conflict('This unit has a sanction for this designation already; change its count instead.', 'POST_EXISTS');
            }
            $id = $this->model->insert(UniversityRecruitmentModel::POSTS, $row + ['fk_branchID' => $b, 'org_unit_id' => (int) $unit['id'], 'designation_id' => (int) $designation['id'],
                'level_id' => $level === null ? null : (int) $level['id'], 'created_by' => (int) $actor['id']]);
            $this->model->insert(UniversityRecruitmentModel::POST_CHANGES, ['post_id' => $id, 'old_count' => 0, 'new_count' => $row['sanctioned'], 'order_no' => $row['order_no'],
                'order_date' => $row['order_date'], 'reason' => 'Sanction entered', 'created_by' => (int) $actor['id']]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Sanctioned post entered');

        return $this->post($actor, $id);
    }

    /** {sanctioned?, order_no, order_date, reason?, level_id?, pwd_identified?, status?} A count change needs its order; it cannot go below filled + in process. */
    public function updatePost(array $actor, int $id, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $old = $this->model->row(UniversityRecruitmentModel::POSTS, ['id' => $id, 'fk_branchID' => $b]);
        if ($old === null) {
            throw UniversityException::notFound('Sanctioned post not found.');
        }
        $errors = [];
        $row = [];
        $count = array_key_exists('sanctioned', $input) ? $this->intIn($input['sanctioned'], 0, 5000, 'sanctioned', $errors, 'Sanctioned posts') : null;
        $change = null;
        if ($count !== null && $count !== (int) $old['sanctioned']) {
            $change = ['order_no' => $this->text($input['order_no'] ?? null, 100, 'order_no', $errors, true, 'Order number'),
                'order_date' => $this->date($input['order_date'] ?? null, 'order_date', $errors, true, 'Order date'),
                'reason' => $this->text($input['reason'] ?? null, 500, 'reason', $errors, false, 'Reason')];
            $row['sanctioned'] = $count;
            $row['order_no'] = $change['order_no'];
            $row['order_date'] = $change['order_date'];
        }
        if (array_key_exists('level_id', $input)) {
            $l = self::id($input['level_id']);
            if ($input['level_id'] !== null && $input['level_id'] !== '' && ($l === null || $this->levelRow($b, $l) === null)) {
                $errors['level_id'] = 'Choose a pay level of this university.';
            }
            $row['level_id'] = $l;
        }
        if (array_key_exists('pwd_identified', $input)) {
            $row['pwd_identified'] = self::flag($input['pwd_identified']);
        }
        if (array_key_exists('status', $input)) {
            $row['status'] = $this->choice($input['status'], ['active', 'inactive'], 'status', $errors, null, 'Status');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $id, $old, $row, $change) {
            $this->model->lockRecSettings($b);
            if (isset($row['sanctioned'])) {
                $held = $this->model->filledCount($b, (int) $old['org_unit_id'], (int) $old['designation_id']) + $this->model->inProcessCount($id);
                if ($row['sanctioned'] < $held) {
                    throw UniversityException::conflict('The sanction cannot go below the posts filled or being recruited (' . $held . ').', 'BELOW_FILLED');
                }
                $this->model->insert(UniversityRecruitmentModel::POST_CHANGES, ['post_id' => $id, 'old_count' => (int) $old['sanctioned'], 'new_count' => $row['sanctioned']] + $change
                    + ['created_by' => (int) $actor['id']]);
            }
            if ($row !== []) {
                $this->model->update(UniversityRecruitmentModel::POSTS, ['id' => $id], $row);
            }
        });
        $this->log($actor, 'UPDATE', $id, array_intersect_key($old, $row), $row, 'Sanctioned post changed');

        return $this->post($actor, $id);
    }

    private function presentPost(int $branchId, array $p): array
    {
        $filled = $this->model->filledCount($branchId, (int) $p['org_unit_id'], (int) $p['designation_id']);
        $process = $this->model->inProcessCount((int) $p['id']);

        return ['id' => (int) $p['id'], 'org_unit_id' => (int) $p['org_unit_id'], 'unit_name' => $p['unit_name'], 'designation_id' => (int) $p['designation_id'],
            'designation_name' => $p['designation_name'], 'level_id' => $p['level_id'] === null ? null : (int) $p['level_id'], 'level_code' => $p['level_code'], 'cadre' => $p['cadre'],
            'sanctioned' => (int) $p['sanctioned'], 'filled' => $filled, 'in_process' => $process, 'vacant' => max(0, (int) $p['sanctioned'] - $filled - $process),
            'order_no' => $p['order_no'], 'order_date' => $p['order_date'], 'pwd_identified' => (int) $p['pwd_identified'] === 1, 'status' => $p['status']];
    }

    // ----------------------------------------------------------------- rosters

    public function rosters(array $actor): array
    {
        $this->assertRecReady($actor);

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'designation_id' => (int) $r['designation_id'], 'designation_name' => $r['designation_name'],
            'org_unit_id' => $r['org_unit_id'] === null ? null : (int) $r['org_unit_id'], 'unit_name' => $r['unit_name'], 'roster_kind' => $r['roster_kind'], 'name' => $r['name'],
            'point_count' => (int) $r['point_count'], 'status' => $r['status'], 'filled_points' => (int) $r['filled_points'], 'earmarked_points' => (int) $r['earmarked_points'],
            'backlog_points' => (int) $r['backlog_points'], 'opening_done_at' => $r['opening_done_at']], $this->model->rosters($actor['branch_id']));
    }

    public function roster(array $actor, int $id): array
    {
        $this->assertRecReady($actor);
        $r = $this->requireRoster($actor, $id);
        $points = $this->model->points($id);
        $counts = [];
        foreach ($points as $p) {
            $key = $p['category_code'] ?? 'none';
            $counts[$key] ??= ['category' => $key, 'points' => 0, 'filled' => 0, 'earmarked' => 0, 'backlog' => 0];
            $counts[$key]['points']++;
            if (isset($counts[$key][$p['status']])) {
                $counts[$key][$p['status']]++;
            }
        }

        return ['id' => (int) $r['id'], 'designation_id' => (int) $r['designation_id'], 'org_unit_id' => $r['org_unit_id'] === null ? null : (int) $r['org_unit_id'],
            'roster_kind' => $r['roster_kind'], 'name' => $r['name'], 'point_count' => (int) $r['point_count'], 'status' => $r['status'], 'opening_done_at' => $r['opening_done_at'],
            'summary' => array_values($counts), 'points' => array_map(static fn ($p) => ['id' => (int) $p['id'], 'point_no' => (int) $p['point_no'],
                'category_id' => $p['category_id'] === null ? null : (int) $p['category_id'], 'category_code' => $p['category_code'], 'status' => $p['status'],
                'line_id' => $p['line_id'] === null ? null : (int) $p['line_id'], 'staff_id' => $p['staff_id'] === null ? null : (int) $p['staff_id'],
                'staff_name' => $p['staff_id'] === null ? null : self::personName(['name' => $p['staff_name'], 'surname' => $p['staff_surname']]), 'employee_id' => $p['employee_id'],
                'filled_on' => $p['filled_on'], 'is_opening' => (int) $p['is_opening'] === 1, 'remarks' => $p['remarks']], $points)];
    }

    /**
     * {designation_id, org_unit_id? (department-wise only), roster_kind: vertical|pwd, point_count? (default 200 vertical, 100 PwD), name?}
     * Generates the points from the active categories (U11b-Q3). Status draft: points can still be edited.
     */
    public function createRoster(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $s = $this->recSettingsRow($b);
        $errors = [];
        $designation = ($d = self::id($input['designation_id'] ?? null)) === null ? null : $this->model->designation($b, $d);
        if ($designation === null) {
            $errors['designation_id'] = 'Choose a designation (the cadre).';
        }
        $unit = null;
        if ($s['roster_unit'] === 'department') {
            $unit = ($u = self::id($input['org_unit_id'] ?? null)) === null ? null : $this->model->orgUnit($b, $u);
            if ($unit === null) {
                $errors['org_unit_id'] = 'Rosters are department-wise (settings): choose the unit.';
            }
        } elseif (!empty($input['org_unit_id'])) {
            $errors['org_unit_id'] = 'Rosters are university-wide (settings): leave the unit out.';
        }
        $kind = $this->choice($input['roster_kind'] ?? null, ['vertical', 'pwd'], 'roster_kind', $errors, 'vertical', 'Roster kind');
        $count = $this->intIn($input['point_count'] ?? null, 1, 1000, 'point_count', $errors, 'Points', $kind === 'pwd' ? 100 : 200);
        $name = $this->text($input['name'] ?? null, 150, 'name', $errors, false, 'Name');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $cats = array_values(array_filter($this->categoryMap($b), static fn ($c) => $c['status'] === 'active'));
        $vertical = array_values(array_filter($cats, static fn ($c) => $c['kind'] === 'vertical'));
        $pwd = $this->pwdCategory($b);
        if ($kind === 'vertical' && count(array_filter($vertical, static fn ($c) => (int) $c['is_unreserved'] === 1)) !== 1) {
            throw UniversityException::conflict('Add the reservation categories first, with one open category (rec-categories).', 'NO_CATEGORIES');
        }
        if ($kind === 'pwd' && $pwd === null) {
            throw UniversityException::conflict('Add the horizontal category PWD first.', 'NO_PWD_CATEGORY');
        }
        $id = $this->model->transaction(function () use ($actor, $b, $designation, $unit, $kind, $count, $name, $vertical, $pwd) {
            $this->model->lockRecSettings($b);
            if ($this->model->rosterFor($b, (int) $designation['id'], $unit === null ? null : (int) $unit['id'], $kind) !== null) {
                throw UniversityException::conflict('This cadre has a ' . $kind . ' roster already.', 'ROSTER_EXISTS');
            }
            $id = $this->model->insert(UniversityRecruitmentModel::ROSTERS, ['fk_branchID' => $b, 'designation_id' => (int) $designation['id'], 'org_unit_id' => $unit === null ? null : (int) $unit['id'],
                'roster_kind' => $kind, 'name' => $name ?? ($designation['designation'] . ($unit !== null ? ' · ' . $unit['name'] : '') . ' · ' . ($kind === 'pwd' ? 'PwD' : 'vertical') . ' roster'),
                'point_count' => $count, 'created_by' => (int) $actor['id']]);
            $points = $kind === 'vertical' ? self::generateVerticalPoints($vertical, $count) : array_fill_keys(self::pwdPoints((string) $pwd['percent'], $count), (int) $pwd['id']);
            for ($n = 1; $n <= $count; $n++) {
                $this->model->insert(UniversityRecruitmentModel::POINTS, ['roster_id' => $id, 'point_no' => $n, 'category_id' => $points[$n] ?? null]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['designation_id' => (int) $designation['id'], 'kind' => $kind, 'points' => $count], 'Roster register made');

        return $this->roster($actor, $id);
    }

    /** {category_id|null} Draft rosters only (before the points are fixed). */
    public function updatePoint(array $actor, int $rosterId, int $pointNo, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $r = $this->requireRoster($actor, $rosterId);
        if ($r['status'] !== 'draft') {
            throw UniversityException::conflict('The points of this roster are fixed (status ' . $r['status'] . ').', 'ROSTER_FIXED');
        }
        $cat = null;
        if (($cid = self::id($input['category_id'] ?? null)) !== null) {
            $cat = $this->model->row(UniversityRecruitmentModel::CATEGORIES, ['id' => $cid, 'fk_branchID' => $b]);
        }
        if ($r['roster_kind'] === 'vertical' && ($cat === null || $cat['kind'] !== 'vertical')) {
            throw UniversityException::validation(['category_id' => 'Choose a vertical category.']);
        }
        if ($r['roster_kind'] === 'pwd' && $cat !== null && $cat['kind'] !== 'horizontal') {
            throw UniversityException::validation(['category_id' => 'PwD roster points are PwD (the horizontal category) or none.']);
        }
        $p = $this->model->row(UniversityRecruitmentModel::POINTS, ['roster_id' => $rosterId, 'point_no' => $pointNo]);
        if ($p === null) {
            throw UniversityException::notFound('Point not found.');
        }
        $this->model->transaction(function () use ($b, $p, $cat) {
            $this->model->lockRecSettings($b);
            $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $p['id']], ['category_id' => $cat === null ? null : (int) $cat['id']]);
        });
        $this->log($actor, 'UPDATE', (int) $p['id'], ['category_id' => $p['category_id']], ['category_id' => $cat['id'] ?? null], 'Roster point changed');

        return $this->roster($actor, $rosterId);
    }

    /** draft -> opening: points are fixed; HR now enters the points used by present staff. */
    public function startOpening(array $actor, int $rosterId): array
    {
        return $this->moveRoster($actor, $rosterId, 'draft', 'opening', 'Roster points fixed; opening entries can be made');
    }

    /** opening -> locked: the roster can be used by advertisements. */
    public function completeOpening(array $actor, int $rosterId): array
    {
        return $this->moveRoster($actor, $rosterId, 'opening', 'locked', 'Roster opening completed');
    }

    /** {point_no, staff_id?, filled_on, remarks?} Opening entry for a point used by present (or past) staff, while the roster is in opening. */
    public function openingEntry(array $actor, int $rosterId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $r = $this->requireRoster($actor, $rosterId);
        if ($r['status'] !== 'opening') {
            throw UniversityException::conflict('Opening entries are made while the roster is in opening (start-opening first; locked rosters change only by joining).', 'INVALID_STATUS');
        }
        $errors = [];
        $no = $this->intIn($input['point_no'] ?? null, 1, (int) $r['point_count'], 'point_no', $errors, 'Point');
        $staff = null;
        if (($sid = self::id($input['staff_id'] ?? null)) !== null && ($staff = $this->model->staff($b, $sid)) === null) {
            $errors['staff_id'] = 'Choose a staff member of this institution.';
        }
        $date = $this->date($input['filled_on'] ?? null, 'filled_on', $errors, true, 'Filled on');
        $remarks = $this->text($input['remarks'] ?? null, 255, 'remarks', $errors, $staff === null, 'Remarks (who held the point)');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($b, $rosterId, $no, $staff, $date, $remarks) {
            $this->model->lockRecSettings($b);
            $p = $this->model->row(UniversityRecruitmentModel::POINTS, ['roster_id' => $rosterId, 'point_no' => $no], true);
            if ($p['status'] !== 'open') {
                throw UniversityException::conflict('Point ' . $no . ' is ' . $p['status'] . ' already.', 'POINT_USED');
            }
            if ($staff !== null && $this->model->count(UniversityRecruitmentModel::POINTS, ['roster_id' => $rosterId, 'staff_id' => (int) $staff['id']]) > 0) {
                throw UniversityException::conflict('This staff member is on this roster already.', 'STAFF_ON_ROSTER');
            }
            $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $p['id']], ['status' => 'filled', 'staff_id' => $staff === null ? null : (int) $staff['id'],
                'filled_on' => $date, 'is_opening' => 1, 'remarks' => $remarks]);
        });
        $this->log($actor, 'UPDATE', $rosterId, [], ['point_no' => $no, 'staff_id' => $staff['id'] ?? null], 'Roster opening entry');

        return $this->roster($actor, $rosterId);
    }

    /** Removes an opening entry while the roster is in opening. */
    public function clearOpeningEntry(array $actor, int $rosterId, int $pointNo): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $r = $this->requireRoster($actor, $rosterId);
        if ($r['status'] !== 'opening') {
            throw UniversityException::conflict('Opening entries can be removed only while the roster is in opening.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($actor, $rosterId, $pointNo) {
            $this->model->lockRecSettings($actor['branch_id']);
            $p = $this->model->row(UniversityRecruitmentModel::POINTS, ['roster_id' => $rosterId, 'point_no' => $pointNo], true);
            if ($p === null || (int) $p['is_opening'] !== 1) {
                throw UniversityException::notFound('No opening entry on this point.');
            }
            $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $p['id']], ['status' => 'open', 'staff_id' => null, 'filled_on' => null, 'is_opening' => 0, 'remarks' => null]);
        });

        return $this->roster($actor, $rosterId);
    }

    private function moveRoster(array $actor, int $rosterId, string $from, string $to, string $message): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->model->transaction(function () use ($actor, $rosterId, $from, $to) {
            $this->model->lockRecSettings($actor['branch_id']);
            $r = $this->model->row(UniversityRecruitmentModel::ROSTERS, ['id' => $rosterId, 'fk_branchID' => $actor['branch_id']], true);
            if ($r === null) {
                throw UniversityException::notFound('Roster not found.');
            }
            if ($r['status'] !== $from) {
                throw UniversityException::conflict('The roster is ' . $r['status'] . ', not ' . $from . '.', 'INVALID_STATUS');
            }
            if ($r['roster_kind'] === 'vertical' && $this->model->count(UniversityRecruitmentModel::POINTS, ['roster_id' => $rosterId, 'category_id' => null]) > 0) {
                throw UniversityException::conflict('Every point of a vertical roster needs a category.', 'POINT_WITHOUT_CATEGORY');
            }
            $this->model->update(UniversityRecruitmentModel::ROSTERS, ['id' => $rosterId], ['status' => $to]
                + ($to === 'locked' ? ['opening_done_by' => (int) $actor['id'], 'opening_done_at' => ($this->now)()] : []));
        });
        $this->log($actor, 'UPDATE', $rosterId, ['status' => $from], ['status' => $to], $message);

        return $this->roster($actor, $rosterId);
    }

    private function requireRoster(array $actor, int $id): array
    {
        $r = $this->model->row(UniversityRecruitmentModel::ROSTERS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($r === null) {
            throw UniversityException::notFound('Roster not found.');
        }

        return $r;
    }

    // ---------------------------------------------------------------- criteria

    public function criteriaSets(array $actor): array
    {
        $this->assertRecReady($actor);

        return array_map(fn ($s) => $this->presentSet($s, $this->model->rows(UniversityRecruitmentModel::CRITERIA, ['set_id' => (int) $s['id']], 'sort_order ASC, id ASC')),
            $this->model->rows(UniversityRecruitmentModel::CRITERIA_SETS, ['fk_branchID' => $actor['branch_id']]));
    }

    /** {id?, code, name, cadre?, status?, criteria: [{kind, label, params}]} Replaces the conditions (lines copy them when published). */
    public function saveCriteriaSet(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $id = self::id($input['id'] ?? null);
        $old = $id === null ? null : $this->model->row(UniversityRecruitmentModel::CRITERIA_SETS, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Criteria set not found.');
        }
        $errors = [];
        $row = $this->templateRow($input, $errors);
        $row['cadre'] = $this->choice($input['cadre'] ?? null, ['teaching', 'non_teaching', 'other'], 'cadre', $errors, 'teaching', 'Cadre');
        $criteria = [];
        $list = is_array($input['criteria'] ?? null) ? array_values($input['criteria']) : null;
        if ($list === null || $list === [] || count($list) > 30) {
            $errors['criteria'] = 'Give 1 to 30 conditions.';
            $list = [];
        }
        foreach ($list as $i => $c) {
            $kind = $this->choice(is_array($c) ? ($c['kind'] ?? null) : null, ['degree_percent', 'one_of', 'phd', 'experience_years', 'publications', 'research_score', 'max_age', 'manual'], "criteria.$i.kind", $errors, null, 'Kind');
            $label = $this->text(is_array($c) ? ($c['label'] ?? null) : null, 255, "criteria.$i.label", $errors, true, 'Label');
            $params = $kind === null ? [] : $this->criterionParams($kind, is_array($c['params'] ?? null) ? $c['params'] : [], "criteria.$i.params", $errors);
            $criteria[] = ['sort_order' => ($i + 1) * 10, 'kind' => $kind, 'label' => $label, 'params' => json_encode($params)];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $saved = $this->saveTemplate($actor, UniversityRecruitmentModel::CRITERIA_SETS, UniversityRecruitmentModel::CRITERIA, 'set_id', $id, $row, $criteria);
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $saved, $old ?? [], $row + ['criteria' => count($criteria)], 'Eligibility criteria saved');

        return $this->presentSet($this->model->row(UniversityRecruitmentModel::CRITERIA_SETS, ['id' => $saved]), $this->model->rows(UniversityRecruitmentModel::CRITERIA, ['set_id' => $saved], 'sort_order ASC, id ASC'));
    }

    /** UGC 2018 samples: AP, ASSOC, PROF (check against the current regulations before use). */
    public function sampleCriteria(array $actor): array
    {
        $samples = [
            ['code' => 'UGC2018-AP', 'name' => 'Assistant Professor (UGC 2018)', 'criteria' => [
                ['kind' => 'degree_percent', 'label' => "Master's degree in the subject with at least 55% (50% for SC/ST/OBC-NCL/PwD)", 'params' => ['degree_level' => 'pg', 'min' => '55']],
                ['kind' => 'one_of', 'label' => 'NET / SET / SLET, or a PhD', 'params' => ['any' => ['net', 'set', 'phd']]]]],
            ['code' => 'UGC2018-ASSOC', 'name' => 'Associate Professor (UGC 2018)', 'criteria' => [
                ['kind' => 'phd', 'label' => 'PhD in the subject', 'params' => []],
                ['kind' => 'degree_percent', 'label' => "Master's degree with at least 55% (50% relaxed)", 'params' => ['degree_level' => 'pg', 'min' => '55']],
                ['kind' => 'experience_years', 'label' => 'At least 8 years of teaching or research at the level of Assistant Professor', 'params' => ['years' => '8', 'levels' => ['assistant_professor', 'research']]],
                ['kind' => 'publications', 'label' => 'At least 7 publications in peer-reviewed or UGC-listed journals', 'params' => ['count' => 7]],
                ['kind' => 'research_score', 'label' => 'Research score of at least 75 (Appendix II Table 2)', 'params' => ['min' => '75']]]],
            ['code' => 'UGC2018-PROF', 'name' => 'Professor (UGC 2018)', 'criteria' => [
                ['kind' => 'phd', 'label' => 'PhD in the subject', 'params' => []],
                ['kind' => 'experience_years', 'label' => 'At least 10 years of teaching or research', 'params' => ['years' => '10', 'levels' => ['assistant_professor', 'associate_professor', 'professor', 'research']]],
                ['kind' => 'publications', 'label' => 'At least 10 publications in peer-reviewed or UGC-listed journals', 'params' => ['count' => 10]],
                ['kind' => 'research_score', 'label' => 'Research score of at least 120 (Appendix II Table 2)', 'params' => ['min' => '120']]]],
        ];
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        foreach ($samples as $s) {
            if ($this->model->row(UniversityRecruitmentModel::CRITERIA_SETS, ['fk_branchID' => $actor['branch_id'], 'code' => $s['code']]) === null) {
                $this->saveCriteriaSet($actor, $s + ['cadre' => 'teaching']);
            }
        }

        return $this->criteriaSets($actor);
    }

    private function criterionParams(string $kind, array $p, string $field, array &$errors): array
    {
        switch ($kind) {
            case 'degree_percent':
                $level = $this->choice($p['degree_level'] ?? null, ['phd', 'mphil', 'pg', 'pg_professional', 'ug', 'diploma', 'school'], $field . '.degree_level', $errors, null, 'Degree level');
                $min = $this->decimal($p['min'] ?? null, 2, '100', $field . '.min', $errors, true, 'Minimum %');

                return ['degree_level' => $level, 'min' => $min];
            case 'one_of':
                $any = array_values(array_intersect(['net', 'jrf', 'set', 'slet', 'phd'], (array) ($p['any'] ?? [])));
                if ($any === []) {
                    $errors[$field . '.any'] = 'Choose from net, jrf, set, slet, phd.';
                }

                return ['any' => $any];
            case 'experience_years':
                return ['years' => $this->decimal($p['years'] ?? null, 2, '60', $field . '.years', $errors, true, 'Years'),
                    'levels' => array_values(array_intersect(['assistant_professor', 'associate_professor', 'professor', 'research', 'industry', 'other'], (array) ($p['levels'] ?? [])))];
            case 'publications':
                return ['count' => $this->intIn($p['count'] ?? null, 0, 1000, $field . '.count', $errors, 'Count')];
            case 'research_score':
                return ['min' => $this->decimal($p['min'] ?? null, 2, '10000', $field . '.min', $errors, true, 'Minimum score')];
            case 'max_age':
                return ['age' => $this->intIn($p['age'] ?? null, 18, 80, $field . '.age', $errors, 'Age')];
            default:
                return [];
        }
    }

    private function presentSet(array $s, array $criteria): array
    {
        return ['id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'cadre' => $s['cadre'], 'status' => $s['status'],
            'criteria' => array_map(static fn ($c) => ['kind' => $c['kind'], 'label' => $c['label'], 'params' => json_decode((string) $c['params'], true)], $criteria)];
    }

    // ------------------------------------------------------------------ schemes

    public function schemes(array $actor): array
    {
        $this->assertRecReady($actor);

        return array_map(fn ($s) => $this->presentScheme($s, $this->model->rows(UniversityRecruitmentModel::SCHEME_ITEMS, ['scheme_id' => (int) $s['id']], 'sort_order ASC, id ASC')),
            $this->model->rows(UniversityRecruitmentModel::SCHEMES, ['fk_branchID' => $actor['branch_id']]));
    }

    /** {id?, code, name, status?, items: [{code, label, max_points, source, params?}]} */
    public function saveScheme(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $id = self::id($input['id'] ?? null);
        $old = $id === null ? null : $this->model->row(UniversityRecruitmentModel::SCHEMES, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Screening scheme not found.');
        }
        $errors = [];
        $row = $this->templateRow($input, $errors);
        $items = [];
        $codes = [];
        $list = is_array($input['items'] ?? null) ? array_values($input['items']) : null;
        if ($list === null || $list === [] || count($list) > 40) {
            $errors['items'] = 'Give 1 to 40 items.';
            $list = [];
        }
        foreach ($list as $i => $it) {
            $it = is_array($it) ? $it : [];
            $code = is_string($it['code'] ?? null) ? strtolower(trim($it['code'])) : '';
            if (!preg_match('/^[a-z][a-z0-9_]{0,29}$/', $code) || isset($codes[$code])) {
                $errors["items.$i.code"] = 'Item code: lower-case letters, digits and _, unique in the scheme.';
            }
            $codes[$code] = true;
            $source = $this->choice($it['source'] ?? null, ['manual', 'degree_percent', 'phd', 'tests', 'publications', 'experience_years', 'awards'], "items.$i.source", $errors, 'manual', 'Source');
            $items[] = ['code' => $code, 'label' => $this->text($it['label'] ?? null, 255, "items.$i.label", $errors, true, 'Label'),
                'max_points' => $this->decimal($it['max_points'] ?? null, 2, '1000', "items.$i.max_points", $errors, true, 'Max points'),
                'source' => $source, 'params' => json_encode($this->itemParams((string) $source, is_array($it['params'] ?? null) ? $it['params'] : [], "items.$i.params", $errors)), 'sort_order' => ($i + 1) * 10];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $saved = $this->saveTemplate($actor, UniversityRecruitmentModel::SCHEMES, UniversityRecruitmentModel::SCHEME_ITEMS, 'scheme_id', $id, $row, $items);
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $saved, $old ?? [], $row + ['items' => count($items)], 'Screening scheme saved');

        return $this->presentScheme($this->model->row(UniversityRecruitmentModel::SCHEMES, ['id' => $saved]), $this->model->rows(UniversityRecruitmentModel::SCHEME_ITEMS, ['scheme_id' => $saved], 'sort_order ASC, id ASC'));
    }

    /** UGC 2018 Appendix II Table 3A academic score for Assistant Professor (sample; check against the notified table). */
    public function sampleScheme(array $actor): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        if ($this->model->row(UniversityRecruitmentModel::SCHEMES, ['fk_branchID' => $actor['branch_id'], 'code' => 'UGC2018-AP']) === null) {
            $this->saveScheme($actor, ['code' => 'UGC2018-AP', 'name' => 'Assistant Professor academic score (UGC 2018 Table 3A)', 'items' => [
                ['code' => 'graduation', 'label' => 'Graduation', 'max_points' => '21', 'source' => 'degree_percent', 'params' => ['degree_level' => 'ug', 'bands' => [['min' => '80', 'points' => '21'], ['min' => '60', 'points' => '19'], ['min' => '55', 'points' => '16'], ['min' => '45', 'points' => '10']]]],
                ['code' => 'post_graduation', 'label' => 'Post-graduation', 'max_points' => '25', 'source' => 'degree_percent', 'params' => ['degree_level' => 'pg', 'bands' => [['min' => '80', 'points' => '25'], ['min' => '60', 'points' => '23'], ['min' => '55', 'points' => '20']]]],
                ['code' => 'mphil_phd', 'label' => 'MPhil and PhD (together at most 30)', 'max_points' => '30', 'source' => 'phd', 'params' => ['phd' => '30', 'mphil_bands' => [['min' => '60', 'points' => '7'], ['min' => '55', 'points' => '5']]]],
                ['code' => 'net_set', 'label' => 'NET with JRF 7 / NET 5 / SET-SLET 3', 'max_points' => '7', 'source' => 'tests', 'params' => ['jrf' => '7', 'net' => '5', 'set' => '3']],
                ['code' => 'publications', 'label' => 'Research papers in peer-reviewed or UGC-listed journals (2 each)', 'max_points' => '10', 'source' => 'publications', 'params' => ['per_unit' => '2']],
                ['code' => 'awards', 'label' => 'Awards (international or national)', 'max_points' => '3', 'source' => 'awards', 'params' => ['per_unit' => '3']]]]);
        }

        return $this->schemes($actor);
    }

    private function itemParams(string $source, array $p, string $field, array &$errors): array
    {
        $bands = function ($list, string $f) use (&$errors): array {
            $out = [];
            foreach (is_array($list) ? array_values($list) : [] as $j => $b) {
                $out[] = ['min' => $this->decimal(is_array($b) ? ($b['min'] ?? null) : null, 2, '100', "$f.$j.min", $errors, true, 'Band minimum %'),
                    'points' => $this->decimal(is_array($b) ? ($b['points'] ?? null) : null, 2, '1000', "$f.$j.points", $errors, true, 'Band points')];
            }

            return $out;
        };
        switch ($source) {
            case 'degree_percent':
                $out = ['degree_level' => $this->choice($p['degree_level'] ?? null, ['phd', 'mphil', 'pg', 'pg_professional', 'ug', 'diploma', 'school'], $field . '.degree_level', $errors, null, 'Degree level'),
                    'bands' => $bands($p['bands'] ?? null, $field . '.bands')];
                if ($out['bands'] === []) {
                    $errors[$field . '.bands'] = 'Give the % bands and their points.';
                }

                return $out;
            case 'phd':
                return ['phd' => $this->decimal($p['phd'] ?? null, 2, '1000', $field . '.phd', $errors, true, 'PhD points'), 'mphil_bands' => $bands($p['mphil_bands'] ?? [], $field . '.mphil_bands')];
            case 'tests':
                return ['jrf' => $this->decimal($p['jrf'] ?? '0', 2, '1000', $field . '.jrf', $errors, true, 'JRF points'), 'net' => $this->decimal($p['net'] ?? '0', 2, '1000', $field . '.net', $errors, true, 'NET points'),
                    'set' => $this->decimal($p['set'] ?? '0', 2, '1000', $field . '.set', $errors, true, 'SET points')];
            case 'publications':
            case 'awards':
            case 'experience_years':
                return ['per_unit' => $this->decimal($p['per_unit'] ?? null, 2, '1000', $field . '.per_unit', $errors, true, 'Points per unit')]
                    + ($source === 'experience_years' ? ['levels' => array_values(array_intersect(['assistant_professor', 'associate_professor', 'professor', 'research', 'industry', 'other'], (array) ($p['levels'] ?? [])))] : []);
            default:
                return [];
        }
    }

    private function presentScheme(array $s, array $items): array
    {
        return ['id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'status' => $s['status'],
            'max_total' => self::hundredths(array_sum(array_map(static fn ($i) => self::scaled((string) $i['max_points'], 2), $items))),
            'items' => array_map(static fn ($i) => ['code' => $i['code'], 'label' => $i['label'], 'max_points' => $i['max_points'], 'source' => $i['source'],
                'params' => json_decode((string) $i['params'], true)], $items)];
    }

    // ----------------------------------------------------------------- helpers

    private function templateRow(array $input, array &$errors): array
    {
        $code = is_string($input['code'] ?? null) ? strtoupper(trim($input['code'])) : '';
        if (!preg_match('/^[A-Z0-9][A-Z0-9_.-]{0,29}$/', $code)) {
            $errors['code'] = 'Code: 1 to 30 capital letters, digits, ., - or _.';
        }

        return ['code' => $code, 'name' => $this->text($input['name'] ?? null, 200, 'name', $errors, true, 'Name'),
            'status' => $this->choice($input['status'] ?? null, ['active', 'inactive'], 'status', $errors, 'active', 'Status')];
    }

    /** Saves a template header and replaces its child rows (lines keep their own copies once published). */
    private function saveTemplate(array $actor, string $table, string $childTable, string $fk, ?int $id, array $row, array $children): int
    {
        $b = $actor['branch_id'];

        return $this->model->transaction(function () use ($actor, $b, $table, $childTable, $fk, $id, $row, $children) {
            $this->model->lockRecSettings($b);
            $dup = $this->model->row($table, ['fk_branchID' => $b, 'code' => $row['code']]);
            if ($dup !== null && (int) $dup['id'] !== (int) $id) {
                throw UniversityException::validation(['code' => 'This code is used already.']);
            }
            if ($id === null) {
                $id = $this->model->insert($table, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            } else {
                $this->model->update($table, ['id' => $id], $row);
                $this->model->delete($childTable, [$fk => $id]);
            }
            foreach ($children as $c) {
                $this->model->insert($childTable, $c + [$fk => $id]);
            }

            return $id;
        });
    }
}
