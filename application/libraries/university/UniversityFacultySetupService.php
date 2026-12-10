<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';

/**
 * U11a setup: settings, the setup check and going live, the pay matrix
 * (levels and cells, with the UGC 7th CPC academic sample), DA rates and the
 * designation map (design docs/university/E6_U11_Faculty_Career_Design.html,
 * U11-Q2 / Q3 / Q4).
 */
class UniversityFacultySetupService
{
    use UniversityFacultySupport;

    public const DOCUMENT_TYPES = ['uni_fac_pay_change', 'uni_fac_increment_run', 'uni_fac_appraisal', 'uni_fac_cas', 'uni_fac_special_leave'];

    /** UGC 7th CPC academic levels (entry pay); sample only, checked by the owner against the notified matrix. */
    private const SAMPLE_LEVELS = [['10', 'Level 10 (Assistant Professor)', 5770000, 40], ['11', 'Level 11 (Assistant Professor, senior scale)', 6890000, 40],
        ['12', 'Level 12 (Assistant Professor, selection grade)', 7980000, 40], ['13A', 'Level 13A (Associate Professor)', 13140000, 30],
        ['14', 'Level 14 (Professor)', 14420000, 24], ['15', 'Level 15 (Senior Professor)', 18220000, 15]];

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
    }

    // --------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);

        return $this->presentSettings($this->facSettings($actor['branch_id']));
    }

    /** {increment_rule, single_increment_md, min_qualifying_months, superannuation_teaching, superannuation_other, cas_window_months, cas_reapply_months, sabbatical_min_years, sabbatical_gap_years, nps_employee_percent, nps_employer_percent, gpf_min_percent} */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $errors = [];
        $row = [];
        if (array_key_exists('increment_rule', $input)) {
            $row['increment_rule'] = $this->choice($input['increment_rule'], ['cpc7', 'single'], 'increment_rule', $errors, null, 'Increment rule');
        }
        if (array_key_exists('single_increment_md', $input)) {
            $md = is_string($input['single_increment_md']) ? trim($input['single_increment_md']) : '';
            if (!preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $md) || !checkdate((int) substr($md, 0, 2), (int) substr($md, 3, 2), 2025)) {
                $errors['single_increment_md'] = 'Single increment date: MM-DD, for example 07-01.';
            }
            $row['single_increment_md'] = $md;
        }
        foreach ([['min_qualifying_months', 0, 12, 'Qualifying months'], ['superannuation_teaching', 50, 75, 'Superannuation age (teaching)'],
            ['superannuation_other', 50, 75, 'Superannuation age (others)'], ['cas_window_months', 0, 24, 'CAS application window'],
            ['cas_reapply_months', 0, 60, 'CAS re-apply gap'], ['sabbatical_min_years', 0, 30, 'Sabbatical service'], ['sabbatical_gap_years', 0, 30, 'Sabbatical gap']] as [$k, $min, $max, $label]) {
            if (array_key_exists($k, $input)) {
                $row[$k] = $this->intIn($input[$k], $min, $max, $k, $errors, $label);
            }
        }
        foreach ([['nps_employee_percent', 'NPS employee %'], ['nps_employer_percent', 'NPS employer %'], ['gpf_min_percent', 'GPF minimum %']] as [$k, $label]) {
            if (array_key_exists($k, $input)) {
                $row[$k] = $this->decimal($input[$k], 2, '100', $k, $errors, true, $label);
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($row === []) {
            throw UniversityException::validation(['settings' => 'Send at least one setting.']);
        }
        $old = $this->facSettings($actor['branch_id']);
        if ((int) $old['is_live'] === 1 && isset($row['increment_rule']) && $row['increment_rule'] !== $old['increment_rule']) {
            throw UniversityException::conflict('The increment rule cannot change once faculty career is live: increment dates already depend on it.', 'LIVE_SETTING');
        }
        $this->model->transaction(function () use ($actor, $row) {
            $this->model->lockSettings($actor['branch_id']);
            $this->model->update(UniversityFacultyModel::SETTINGS, ['fk_branchID' => $actor['branch_id']], $row + ['updated_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'UPDATE', $actor['branch_id'], $old, $row, 'Faculty career settings saved');

        return $this->settings($actor);
    }

    /** What must be in place before going live; blocking items stop go-live. */
    public function setupCheck(array $actor): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $s = $this->facSettings($branch);
        $items = [];
        $add = static function (string $code, bool $ok, string $detail, bool $blocking, array $rows = []) use (&$items): void {
            $items[] = ['code' => $code, 'ok' => $ok, 'blocking' => $blocking, 'detail' => $detail] + ($rows === [] ? [] : ['rows' => $rows]);
        };
        $levels = $this->model->levels($branch, $s['matrix_version']);
        $cells = $this->model->cellsOf(array_map(static fn ($l) => (int) $l['id'], $levels));
        $empty = array_values(array_filter($levels, static fn ($l) => ($cells[(int) $l['id']] ?? []) === []));
        $add('pay_matrix', $levels !== [] && $empty === [], $levels === [] ? 'No pay levels for matrix version ' . $s['matrix_version'] . ' (POST pay-levels/sample adds the UGC academic levels).'
            : ($empty === [] ? count($levels) . ' levels in ' . $s['matrix_version'] . '.' : 'Levels without cells: ' . implode(', ', array_column($empty, 'code')) . '.'), true);
        $add('hr_officer', $this->model->positionHolders($branch, 'hr_officer') > 0, 'Someone holds the position hr_officer (M3 scopes).', false);
        $add('iqac_coordinator', $this->model->positionHolders($branch, 'iqac_coordinator') > 0, 'Someone holds the position iqac_coordinator (verifies research outputs).', false);
        $chains = $this->model->chainsFor($branch, self::DOCUMENT_TYPES);
        $missing = array_values(array_diff(self::DOCUMENT_TYPES, array_keys($chains)));
        $add('approval_chains', $missing === [], $missing === [] ? 'All five approval chains exist.' : 'Create the approval chains: ' . implode(', ', $missing) . '.', false);
        $add('da_rate', $this->model->daRateOn($branch, ($this->today)()) !== null, 'A DA rate is in force (used for arrears and pension statements).', false);
        $overview = $this->model->staffOverview($branch);
        $active = array_values(array_filter($overview, static fn ($r) => $r['status'] === 'Active'));
        $unmapped = [];
        foreach ($active as $r) {
            if ((int) $r['designation'] > 0 && $r['map_cadre'] === null) {
                $unmapped[(int) $r['designation']] = $r['designation_name'] ?? ('#' . $r['designation']);
            }
        }
        $add('designation_map', $unmapped === [], $unmapped === [] ? 'Every designation in use is mapped to a cadre.' : 'Map these designations to a cadre: ' . implode(', ', $unmapped) . '.', false);
        $noProfile = array_values(array_filter($active, static fn ($r) => $r['map_cadre'] === 'teaching' && $r['profile_id'] === null));
        $add('teaching_profiles', $noProfile === [], $noProfile === [] ? 'Every active teacher has a profile.' : count($noProfile) . ' active teachers have no profile (fac-profiles/missing).', false,
            array_map(static fn ($r) => ['staff_id' => (int) $r['id'], 'name' => trim($r['name'] . ' ' . $r['surname'])], array_slice($noProfile, 0, 50)));
        $mismatch = [];
        foreach ($overview as $r) {
            if ($r['profile_id'] !== null && $r['profile_status'] === 'active' && $r['payroll_basic'] !== null && self::dbPaise($r['payroll_basic']) !== self::dbPaise($r['basic_pay'])) {
                $mismatch[] = ['staff_id' => (int) $r['id'], 'name' => trim($r['name'] . ' ' . $r['surname']), 'profile_basic' => $r['basic_pay'], 'payroll_basic' => $r['payroll_basic']];
            }
        }
        $add('basic_pay_matches_payroll', $mismatch === [], $mismatch === [] ? 'Profile basic pay equals staff_payroll.basic_pay for everyone.' : count($mismatch) . ' profiles differ from the payroll basic pay: fix the profile (or the payroll) before going live.', true, $mismatch);
        $profiles = array_values(array_filter($overview, static fn ($r) => $r['profile_id'] !== null && $r['profile_status'] === 'active'));
        $add('profiles', $profiles !== [], count($profiles) . ' active profiles.', true);

        return ['is_live' => (int) $s['is_live'] === 1, 'ready' => !in_array(false, array_map(static fn ($i) => $i['ok'] || !$i['blocking'], $items), true), 'items' => $items];
    }

    /** {confirm: true} — switches U11 on and writes an opening service book entry for every profile without one. */
    public function goLive(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        if (($input['confirm'] ?? null) !== true) {
            throw UniversityException::validation(['confirm' => 'Send confirm: true. From then on basic pay and designation of staff with a profile change only through U11.']);
        }
        if ($this->isFacLive($actor['branch_id'])) {
            throw UniversityException::conflict('Faculty career is already live.', 'ALREADY_LIVE');
        }
        $check = $this->setupCheck($actor);
        if (!$check['ready']) {
            throw new UniversityException(409, 'The setup check has blocking items.', 'SETUP_INCOMPLETE', array_map(static fn ($i) => ['field' => $i['code'], 'message' => $i['detail'], 'code' => 'SETUP_INCOMPLETE'],
                array_values(array_filter($check['items'], static fn ($i) => $i['blocking'] && !$i['ok']))));
        }
        $opened = $this->model->transaction(function () use ($actor) {
            $this->model->lockSettings($actor['branch_id']);
            $n = 0;
            foreach ($this->model->rows(UniversityFacultyModel::PROFILES, ['fk_branchID' => $actor['branch_id']], 'staff_id ASC') as $p) {
                if ($this->model->count(UniversityFacultyModel::EVENTS, ['staff_id' => (int) $p['staff_id'], 'event_kind' => 'opening']) === 0) {
                    $this->openingEvent($actor, $p);
                    $n++;
                }
            }
            $this->model->update(UniversityFacultyModel::SETTINGS, ['fk_branchID' => $actor['branch_id']], ['is_live' => 1, 'live_by' => (int) $actor['id'], 'live_at' => ($this->now)()]);

            return $n;
        });
        $this->log($actor, 'UPDATE', $actor['branch_id'], ['is_live' => 0], ['is_live' => 1, 'opening_entries' => $opened], 'Faculty career switched on');

        return $this->settings($actor) + ['opening_entries' => $opened];
    }

    // ------------------------------------------------------------- pay matrix

    /** ?matrix_version= (default: the version in force) */
    public function levels(array $actor, array $filters): array
    {
        $this->assertFacReady($actor);
        $version = is_string($filters['matrix_version'] ?? null) && $filters['matrix_version'] !== '' ? $filters['matrix_version'] : $this->facSettings($actor['branch_id'])['matrix_version'];
        $levels = $this->model->levels($actor['branch_id'], $version);
        $cells = $this->model->cellsOf(array_map(static fn ($l) => (int) $l['id'], $levels));

        return ['matrix_version' => $version, 'levels' => array_map(fn ($l) => $this->presentLevel($l, $cells[(int) $l['id']] ?? []), $levels)];
    }

    /**
     * {matrix_version?, code, name, cadre?, sort_order?, status?, cells?: [amount, ...] | generate?: {entry, count, percent?}}
     * Cells in use keep their amount; generated cells are the previous one plus the percent (default 3), rounded to the nearest 100.
     */
    public function saveLevel(array $actor, ?int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $old = $id === null ? null : $this->levelRow($branch, $id);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Pay level not found.');
        }
        $errors = [];
        $row = [
            'matrix_version' => $this->text($input['matrix_version'] ?? ($old['matrix_version'] ?? $this->facSettings($branch)['matrix_version']), 20, 'matrix_version', $errors, true, 'Matrix version'),
            'code' => $this->text($input['code'] ?? ($old['code'] ?? null), 10, 'code', $errors, true, 'Level code'),
            'name' => $this->text($input['name'] ?? ($old['name'] ?? null), 150, 'name', $errors, true, 'Name'),
            'cadre' => $this->choice($input['cadre'] ?? null, ['teaching', 'non_teaching', 'any'], 'cadre', $errors, $old['cadre'] ?? 'any', 'Cadre'),
            'sort_order' => $this->intIn($input['sort_order'] ?? null, 0, 65535, 'sort_order', $errors, 'Sort order', (int) ($old['sort_order'] ?? 100)),
            'status' => $this->choice($input['status'] ?? null, ['active', 'inactive'], 'status', $errors, $old['status'] ?? 'active', 'Status'),
        ];
        if ($row['code'] !== null && !preg_match('/^[A-Za-z0-9-]{1,10}$/', $row['code'])) {
            $errors['code'] = 'Level code: letters, digits and dashes, e.g. 13A.';
        }
        $amounts = null;
        if (isset($input['generate'])) {
            $g = is_array($input['generate']) ? $input['generate'] : [];
            $entry = self::paise($g['entry'] ?? null);
            $count = $this->intIn($g['count'] ?? null, 1, 60, 'generate.count', $errors, 'Number of cells');
            $pct = $this->decimal($g['percent'] ?? '3', 2, '20', 'generate.percent', $errors, true, 'Step %');
            if ($entry === null || $entry === 0) {
                $errors['generate.entry'] = 'Entry pay must be more than 0.';
            } elseif ($count !== null && $pct !== null) {
                $amounts = self::generateCells($entry, $count, $pct);
            }
        } elseif (isset($input['cells'])) {
            if (!is_array($input['cells']) || !array_is_list($input['cells']) || count($input['cells']) > 60) {
                $errors['cells'] = 'Cells: a list of up to 60 amounts, cell 1 first.';
            } else {
                $amounts = [];
                $prev = 0;
                foreach ($input['cells'] as $i => $a) {
                    $p = self::paise($a);
                    if ($p === null || $p <= $prev) {
                        $errors['cells.' . $i] = 'Each cell must be more than the one before.';
                        break;
                    }
                    $amounts[$i + 1] = $p;
                    $prev = $p;
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $id, $row, $amounts) {
            $this->model->lockSettings($branch);
            $taken = $this->model->row(UniversityFacultyModel::LEVELS, ['fk_branchID' => $branch, 'matrix_version' => $row['matrix_version'], 'code' => $row['code']]);
            if ($taken !== null && (int) $taken['id'] !== (int) $id) {
                throw UniversityException::validation(['code' => 'Level ' . $row['code'] . ' already exists in ' . $row['matrix_version'] . '.']);
            }
            if ($id !== null && $this->model->levelUsed($id)) {
                $old = $this->levelRow($branch, $id);
                if ($old['matrix_version'] !== $row['matrix_version'] || $old['code'] !== $row['code']) {
                    throw UniversityException::conflict('The level is in use: its version and code cannot change.', 'LEVEL_IN_USE');
                }
            }
            if ($id === null) {
                $id = $this->model->insert(UniversityFacultyModel::LEVELS, $row + ['fk_branchID' => $branch, 'created_by' => (int) $actor['id']]);
            } else {
                $this->model->update(UniversityFacultyModel::LEVELS, ['id' => $id], $row);
            }
            if ($amounts !== null) {
                $used = $this->model->usedCellNos($id);
                $existing = [];
                foreach ($this->model->cellsOf([$id])[$id] ?? [] as $c) {
                    $existing[(int) $c['cell_no']] = self::dbPaise($c['amount']);
                }
                foreach ($used as $no) {
                    if (!isset($amounts[$no]) || $amounts[$no] !== ($existing[$no] ?? null)) {
                        throw UniversityException::conflict('Cell ' . $no . ' is used by a profile or pay change: it must stay with the same amount.', 'CELL_IN_USE');
                    }
                }
                $this->model->replaceCells($id, array_map([self::class, 'rupees'], $amounts), $used);
            }

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row + ['cells' => $amounts === null ? null : count($amounts)], 'Pay level saved');

        return $this->presentLevel($this->levelRow($branch, $id), $this->model->cellsOf([$id])[$id] ?? []);
    }

    public function deleteLevel(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $l = $this->levelRow($actor['branch_id'], $id);
        if ($l === null) {
            throw UniversityException::notFound('Pay level not found.');
        }
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockSettings($actor['branch_id']);
            if ($this->model->levelUsed($id)) {
                throw UniversityException::conflict('The level is used by a profile, pay change, CAS rule, designation map or service book entry; set it inactive instead.', 'LEVEL_IN_USE');
            }
            $this->model->delete(UniversityFacultyModel::LEVELS, ['id' => $id]);
        });
        $this->log($actor, 'DELETE', $id, $l, [], 'Pay level deleted');

        return ['id' => $id, 'deleted' => true];
    }

    /** Adds the UGC 7th CPC academic levels (10, 11, 12, 13A, 14, 15) to the version in force when it has none. Sample: check against the notified matrix. */
    public function sampleMatrix(array $actor): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $version = $this->facSettings($branch)['matrix_version'];
        $this->model->transaction(function () use ($actor, $branch, $version) {
            $this->model->lockSettings($branch);
            if ($this->model->levels($branch, $version) !== []) {
                throw UniversityException::conflict('Matrix version ' . $version . ' already has levels.', 'MATRIX_EXISTS');
            }
            foreach (self::SAMPLE_LEVELS as $i => [$code, $name, $entry, $count]) {
                $id = $this->model->insert(UniversityFacultyModel::LEVELS, ['fk_branchID' => $branch, 'matrix_version' => $version, 'code' => $code, 'name' => $name, 'cadre' => 'teaching',
                    'sort_order' => ($i + 1) * 10, 'created_by' => (int) $actor['id']]);
                $this->model->replaceCells($id, array_map([self::class, 'rupees'], self::generateCells($entry, $count, '3.00')), []);
            }
        });
        $this->log($actor, 'CREATE', $branch, [], ['matrix_version' => $version, 'levels' => array_column(self::SAMPLE_LEVELS, 0)], 'UGC academic pay levels added (sample)');

        return $this->levels($actor, ['matrix_version' => $version]);
    }

    /** @return array<int, int> cell no => paise; each cell = previous + percent, rounded to the nearest 100 rupees. */
    private static function generateCells(int $entry, int $count, string $percent): array
    {
        $out = [1 => $entry];
        for ($i = 2; $i <= $count; $i++) {
            $out[$i] = (int) (round($out[$i - 1] * (1 + (float) $percent / 100) / 10000) * 10000);
        }

        return $out;
    }

    // ---------------------------------------------------------------- DA rates

    public function daRates(array $actor): array
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'from_date' => $r['from_date'], 'percent' => $r['percent'], 'order_ref' => $r['order_ref']],
            $this->model->rows(UniversityFacultyModel::DA, ['fk_branchID' => $actor['branch_id']], 'from_date DESC'));
    }

    /** {from_date, percent, order_ref?} */
    public function addDaRate(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $errors = [];
        $row = ['from_date' => $this->date($input['from_date'] ?? null, 'from_date', $errors, true, 'From date'),
            'percent' => $this->decimal($input['percent'] ?? null, 2, '1000', 'percent', $errors, true, 'DA %'),
            'order_ref' => $this->text($input['order_ref'] ?? null, 100, 'order_ref', $errors, false, 'Order')];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $row) {
            $this->model->lockSettings($actor['branch_id']);
            if ($this->model->row(UniversityFacultyModel::DA, ['fk_branchID' => $actor['branch_id'], 'from_date' => $row['from_date']]) !== null) {
                throw UniversityException::validation(['from_date' => 'A DA rate from this date exists already.']);
            }

            return $this->model->insert(UniversityFacultyModel::DA, $row + ['fk_branchID' => $actor['branch_id'], 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'DA rate added');

        return $this->daRates($actor);
    }

    public function deleteDaRate(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $r = $this->model->row(UniversityFacultyModel::DA, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($r === null) {
            throw UniversityException::notFound('DA rate not found.');
        }
        $this->model->delete(UniversityFacultyModel::DA, ['id' => $id]);
        $this->log($actor, 'DELETE', $id, $r, [], 'DA rate deleted');

        return $this->daRates($actor);
    }

    // --------------------------------------------------------- designation map

    public function designationMap(array $actor): array
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);
        $map = [];
        foreach ($this->model->rows(UniversityFacultyModel::DESIGNATION_MAP, ['fk_branchID' => $actor['branch_id']], 'designation_id ASC') as $m) {
            $map[(int) $m['designation_id']] = $m;
        }

        return array_map(static fn ($d) => ['designation_id' => (int) $d['id'], 'designation' => $d['designation'],
            'cadre' => $map[(int) $d['id']]['cadre'] ?? null, 'academic_stage' => isset($map[(int) $d['id']]['academic_stage']) ? (int) $map[(int) $d['id']]['academic_stage'] : null,
            'default_level_id' => isset($map[(int) $d['id']]['default_level_id']) ? (int) $map[(int) $d['id']]['default_level_id'] : null], $this->model->designations($actor['branch_id']));
    }

    /** PUT {cadre, academic_stage?, default_level_id?}; cadre null removes the mapping. */
    public function saveDesignationMap(array $actor, int $designationId, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        if ($this->model->designation($branch, $designationId) === null) {
            throw UniversityException::notFound('Designation not found.');
        }
        $old = $this->model->row(UniversityFacultyModel::DESIGNATION_MAP, ['designation_id' => $designationId]) ?? [];
        if (($input['cadre'] ?? null) === null) {
            $this->model->delete(UniversityFacultyModel::DESIGNATION_MAP, ['designation_id' => $designationId, 'fk_branchID' => $branch]);
            $this->log($actor, 'DELETE', $designationId, $old, [], 'Designation mapping removed');

            return $this->designationMap($actor);
        }
        $errors = [];
        $row = ['cadre' => $this->choice($input['cadre'], ['teaching', 'non_teaching', 'other'], 'cadre', $errors, null, 'Cadre'),
            'academic_stage' => ($input['academic_stage'] ?? null) === null ? null : $this->intIn($input['academic_stage'], 1, 6, 'academic_stage', $errors, 'Academic stage'),
            'default_level_id' => null];
        if (($input['default_level_id'] ?? null) !== null) {
            $l = ($lid = self::id($input['default_level_id'])) === null ? null : $this->levelRow($branch, $lid);
            if ($l === null) {
                $errors['default_level_id'] = 'Choose a pay level.';
            } else {
                $row['default_level_id'] = (int) $l['id'];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $designationId, $row, $old) {
            $this->model->lockSettings($branch);
            if ($old === []) {
                $this->model->insert(UniversityFacultyModel::DESIGNATION_MAP, $row + ['designation_id' => $designationId, 'fk_branchID' => $branch, 'updated_by' => (int) $actor['id']]);
            } else {
                $this->model->update(UniversityFacultyModel::DESIGNATION_MAP, ['designation_id' => $designationId], $row + ['updated_by' => (int) $actor['id']]);
            }
        });
        $this->log($actor, $old === [] ? 'CREATE' : 'UPDATE', $designationId, $old, $row, 'Designation mapped');

        return $this->designationMap($actor);
    }

    /** Lists and choices for the screens. */
    public function options(array $actor): array
    {
        $this->assertFacReady($actor);
        $s = $this->facSettings($actor['branch_id']);
        $levels = $this->model->levels($actor['branch_id'], $s['matrix_version']);

        return [
            'is_live' => (int) $s['is_live'] === 1,
            'matrix_version' => $s['matrix_version'],
            'levels' => array_map(static fn ($l) => ['id' => (int) $l['id'], 'code' => $l['code'], 'name' => $l['name'], 'cadre' => $l['cadre']], $levels),
            'designations' => array_map(static fn ($d) => ['id' => (int) $d['id'], 'designation' => $d['designation']], $this->model->designations($actor['branch_id'])),
            'cadres' => ['teaching', 'non_teaching', 'other'],
            'employment_types' => ['regular', 'contract', 'guest', 'adhoc'],
            'qualifications' => ['phd', 'mphil', 'pg_professional', 'pg', 'ug', 'other'],
            'net_set' => ['none', 'net', 'set', 'slet', 'jrf'],
            'pension_schemes' => ['nps', 'ops_gpf', 'cpf', 'epf', 'none'],
            'service_event_kinds' => ['appointment', 'confirmation', 'designation_change', 'transfer', 'training', 'penalty', 'qualification', 'other', 'correction'],
            'training_kinds' => ['orientation', 'refresher', 'fdp', 'research_methodology', 'mooc', 'other'],
            'penalty_kinds' => ['withhold_increment', 'censure', 'recovery', 'other'],
            'pay_change_kinds' => ['manual', 'fixation', 'stepping_up'],
            'output_kinds' => ['journal_paper', 'book', 'chapter', 'edited_book', 'conference_paper', 'patent', 'e_content', 'phd_guided', 'mphil_guided', 'research_project', 'consultancy', 'award', 'invited_lecture', 'other'],
            'output_levels' => ['international', 'national', 'state', 'university'],
            'leave_kinds' => ['study', 'sabbatical', 'eol_mc', 'eol', 'deputation', 'lien'],
            'approval_document_types' => self::DOCUMENT_TYPES,
        ];
    }

    // ---------------------------------------------------------------- helpers

    /** Opening service book entry from the profile's current pay and the staff designation. */
    private function openingEvent(array $actor, array $p): void
    {
        $staff = $this->model->staff($actor['branch_id'], (int) $p['staff_id']);
        $cell = $p['cell_id'] === null ? null : $this->model->cell((int) $p['cell_id']);
        $designation = $staff !== null && ctype_digit((string) $staff['designation']) && (int) $staff['designation'] > 0 ? (int) $staff['designation'] : null;
        $this->addEvent($actor, $p, 'opening', ($this->today)(), ['to_level_id' => $p['level_id'], 'to_cell_no' => $cell['cell_no'] ?? null, 'to_basic' => $p['basic_pay'],
            'to_designation_id' => $designation !== null && $this->model->designation($actor['branch_id'], $designation) !== null ? $designation : null,
            'to_unit_id' => $p['org_unit_id'], 'detail' => 'Opening entry when faculty career went live.']);
    }

    private function presentSettings(array $s): array
    {
        $out = $s;
        $out['is_live'] = (int) $s['is_live'] === 1;
        foreach (['min_qualifying_months', 'superannuation_teaching', 'superannuation_other', 'cas_window_months', 'cas_reapply_months', 'sabbatical_min_years', 'sabbatical_gap_years'] as $k) {
            $out[$k] = (int) $s[$k];
        }
        $out['live_by'] = $s['live_by'] === null ? null : (int) $s['live_by'];

        return $out;
    }

    private function presentLevel(array $l, array $cells): array
    {
        return ['id' => (int) $l['id'], 'matrix_version' => $l['matrix_version'], 'code' => $l['code'], 'name' => $l['name'], 'cadre' => $l['cadre'],
            'sort_order' => (int) $l['sort_order'], 'status' => $l['status'], 'in_use' => $this->model->levelUsed((int) $l['id']),
            'cells' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'cell_no' => (int) $c['cell_no'], 'amount' => $c['amount']], $cells)];
    }
}
