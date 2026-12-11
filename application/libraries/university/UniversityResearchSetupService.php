<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';

/**
 * M13 setup: settings and going live, the setup check, funding agencies /
 * clients, agency heads with the M5 budget heads they cover (M13-Q4),
 * fellowship rates (M13-Q6) and research centres (M13-Q10).
 */
class UniversityResearchSetupService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;

    public const AGENCY_TYPES = ['central_govt', 'state_govt', 'international', 'industry', 'foundation', 'internal', 'other'];
    public const HEAD_KINDS = ['manpower', 'equipment', 'consumables', 'travel', 'contingency', 'overhead', 'other'];
    public const POSTS = ['jrf', 'srf', 'ra', 'project_associate', 'project_assistant', 'field_worker', 'other'];
    public const DOC_TYPES = ['uni_rsh_proposal', 'uni_rsh_revision', 'uni_rsh_engagement', 'uni_rsh_pay_sheet', 'uni_rsh_utilisation', 'uni_rsh_consultancy', 'uni_rsh_distribution'];
    /** Posting rules (source module => event => roles) the finance office sets for M13 (M13-Q5, Q6, Q8, Q9). */
    public const POSTING_RULES = [
        'uni_rsh_receipt' => ['received' => ['bank', 'project_grant', 'interest_income'], 'overhead' => ['project_grant', 'overhead_income']],
        'uni_rsh_pay' => ['posted' => ['manpower', 'bank', 'tds_payable', 'other_deductions']],
        'uni_rsh_util' => ['posted' => ['project_grant', 'grant_income', 'capital_fund']],
        'uni_rsh_refund' => ['posted' => ['project_grant', 'bank']],
        'uni_rsh_cons_receipt' => ['received' => ['bank', 'tds_receivable', 'consultancy_income', 'gst_output']],
        'uni_rsh_distribution' => ['posted' => ['share_expense', 'staff_payable', 'tds_payable']],
        'uni_rsh_royalty' => ['received' => ['bank', 'royalty_income']],
    ];
    private const SAMPLE_HEADS = [['MAN', 'Manpower', 'manpower', 0], ['EQP', 'Equipment', 'equipment', 1], ['CON', 'Consumables', 'consumables', 0], ['TRV', 'Travel', 'travel', 0],
        ['CNT', 'Contingency', 'contingency', 0], ['OVH', 'Overhead', 'overhead', 0], ['OTH', 'Others', 'other', 0]];
    private const SAMPLE_RATES = [['jrf', '37000.00', '0.00'], ['srf', '42000.00', '0.00'], ['ra', '58000.00', '0.00'], ['project_associate', '31000.00', '0.00'],
        ['project_assistant', '20000.00', '0.00'], ['field_worker', '18000.00', '0.00']];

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
        $this->auditModule = 'UniversityResearch';
    }

    // ------------------------------------------------------------ settings

    public function settings(array $actor): array
    {
        $this->assertRshReady($actor);
        $s = $this->rshSettings($actor['branch_id']);

        return ['is_live' => (int) $s['is_live'] === 1, 'overhead_basis' => $s['overhead_basis'], 'available_basis' => $s['available_basis'],
            'consultancy_institution_pct' => $s['consultancy_institution_pct'], 'royalty_inventor_pct' => $s['royalty_inventor_pct'], 'reappropriation_free_pct' => $s['reappropriation_free_pct'],
            'late_equipment_months' => (int) $s['late_equipment_months'], 'uc_due_months' => (int) $s['uc_due_months'], 'ending_alert_days' => (int) $s['ending_alert_days'],
            'proposal_prefix' => $s['proposal_prefix'], 'engagement_prefix' => $s['engagement_prefix'], 'consultancy_prefix' => $s['consultancy_prefix'],
            'invoice_prefix' => $s['invoice_prefix'], 'uc_prefix' => $s['uc_prefix'], 'university_gstin' => $s['university_gstin'], 'live_by' => $s['live_by'] === null ? null : (int) $s['live_by'], 'live_at' => $s['live_at']];
    }

    /** Research cell. Any of the settings fields; is_live true needs a ready setup check, and M13 cannot be switched off once projects are kept. */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $old = $this->rshSettings($actor['branch_id']);
        $errors = [];
        $row = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : null;
        if ($pick('overhead_basis') !== null) {
            $row['overhead_basis'] = $this->choice($pick('overhead_basis'), ['receipt', 'sanction'], 'overhead_basis', $errors, null, 'Overhead basis');
        }
        if ($pick('available_basis') !== null) {
            $row['available_basis'] = $this->choice($pick('available_basis'), ['released', 'sanctioned'], 'available_basis', $errors, null, 'Available basis');
        }
        foreach (['consultancy_institution_pct' => 'Institution share', 'royalty_inventor_pct' => 'Inventors share', 'reappropriation_free_pct' => 'Free re-appropriation'] as $k => $label) {
            if ($pick($k) !== null) {
                $row[$k] = $this->decimal($pick($k), 2, '100', $k, $errors, true, $label);
            }
        }
        foreach ([['late_equipment_months', 0, 24, 'Late equipment months'], ['uc_due_months', 1, 24, 'UC due months'], ['ending_alert_days', 1, 730, 'Ending alert days']] as [$k, $min, $max, $label]) {
            if ($pick($k) !== null) {
                $row[$k] = $this->intIn($pick($k), $min, $max, $k, $errors, $label);
            }
        }
        foreach (['proposal_prefix', 'engagement_prefix', 'consultancy_prefix', 'invoice_prefix', 'uc_prefix'] as $k) {
            if ($pick($k) !== null) {
                $v = $this->text($pick($k), 10, $k, $errors, true, 'Prefix');
                if ($v !== null && !preg_match('/^[A-Z][A-Z0-9-]{0,9}$/', $v)) {
                    $errors[$k] = 'Prefix: capital letters, digits and -, starting with a letter.';
                }
                $row[$k] = $v;
            }
        }
        if (array_key_exists('university_gstin', $input)) {
            $g = $this->text($input['university_gstin'], 15, 'university_gstin', $errors, false, 'GSTIN');
            if ($g !== null && !preg_match('/^[0-9]{2}[A-Z0-9]{13}$/', strtoupper($g))) {
                $errors['university_gstin'] = 'GSTIN: 15 characters, starting with the 2-digit state code.';
            }
            $row['university_gstin'] = $g === null ? null : strtoupper($g);
        }
        $live = null;
        if ($pick('is_live') !== null) {
            $live = self::flag($pick('is_live'));
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($live === 1 && (int) $old['is_live'] === 0) {
            $check = $this->setupCheck($actor);
            if (!$check['ready']) {
                throw UniversityException::conflict('The setup check is not complete: ' . implode(' ', array_column(array_filter($check['items'], static fn ($i) => $i['required'] && !$i['ok']), 'message')), 'SETUP_INCOMPLETE');
            }
            $row += ['is_live' => 1, 'live_by' => (int) $actor['id'], 'live_at' => ($this->now)()];
        } elseif ($live === 0 && (int) $old['is_live'] === 1) {
            if ($this->model->count(UniversityResearchModel::PROJECTS, ['fk_branchID' => $actor['branch_id']]) > 0) {
                throw UniversityException::conflict('M13 keeps projects already; it cannot be switched off.', 'RESEARCH_IN_USE');
            }
            $row['is_live'] = 0;
        }
        $this->model->transaction(function () use ($actor, $row) {
            $this->model->lockRshSettings($actor['branch_id']);
            if ($row !== []) {
                $this->model->update(UniversityResearchModel::RSH_SETTINGS, ['fk_branchID' => $actor['branch_id']], $row + ['updated_by' => (int) $actor['id']]);
            }
        });
        $this->log($actor, 'UPDATE', 0, array_intersect_key($old, $row), $row, 'Research settings saved');

        return $this->settings($actor);
    }

    /** What is needed before going live (required) and before money can be posted (rules, chains). */
    public function setupCheck(array $actor): array
    {
        $this->assertRshReady($actor);
        $b = $actor['branch_id'];
        $items = [];
        $add = static function (string $code, bool $ok, bool $required, string $message) use (&$items): void {
            $items[] = ['code' => $code, 'ok' => $ok, 'required' => $required, 'message' => $message];
        };
        $add('org_units', $this->model->rootUnitId($b) !== null, true, 'Create the university org unit (approvals are routed by unit).');
        $types = $this->model->headTypes($b, true);
        $mapped = $this->model->headTypeBudgetHeads($b);
        $add('head_types', $types !== [], true, 'Add the agency heads (rsh-head-types/sample gives the usual seven).');
        $unmapped = array_values(array_filter($types, static fn ($t) => $t['kind'] !== 'overhead' && !isset($mapped[(int) $t['id']])));
        $add('head_mapping', $types !== [] && $unmapped === [], true, $unmapped === [] ? 'Every agency head covers M5 budget heads.'
            : 'Map these agency heads to M5 budget heads: ' . implode(', ', array_column($unmapped, 'code')) . '.');
        $add('manpower_head', array_filter($types, static fn ($t) => $t['kind'] === 'manpower') !== [], true, 'An agency head of kind manpower is needed for pay sheets.');
        $add('funds', $this->model->sponsoredFunds($b) !== [], true, 'The finance office creates at least one restricted M5 fund that requires a project (e.g. "Sponsored research").');
        $add('agencies', $this->model->count(UniversityResearchModel::AGENCIES, ['fk_branchID' => $b]) > 0, false, 'Add the funding agencies.');
        $add('fellowship_rates', $this->model->count(UniversityResearchModel::RATES, ['fk_branchID' => $b]) > 0, false, 'Enter the fellowship rates (rsh-fellowship-rates/sample).');
        $add('dean_research', $this->model->positionHolders($b, 'dean_research') > 0, false, 'Assign the Dean, Research and Development (M3 position dean_research).');
        $chains = $this->model->chainsFor($b, self::DOC_TYPES);
        foreach (self::DOC_TYPES as $t) {
            $add('chain_' . $t, isset($chains[$t]), false, 'Approval chain ' . $t . (isset($chains[$t]) ? ' is active.' : ' is missing.'));
        }
        foreach (self::POSTING_RULES as $module => $events) {
            $add('rules_' . $module, $this->model->postingRuleCount($b, $module) > 0, false, 'M5 posting rules for ' . $module . ': '
                . implode('; ', array_map(static fn ($e, $roles) => $e . ' (' . implode(', ', $roles) . ')', array_keys($events), $events)) . '.');
        }

        return ['ready' => array_filter($items, static fn ($i) => $i['required'] && !$i['ok']) === [], 'is_live' => $this->isRshLive($b), 'items' => $items];
    }

    public function options(array $actor): array
    {
        $this->assertRshReady($actor);
        $b = $actor['branch_id'];

        return ['agency_types' => self::AGENCY_TYPES, 'head_kinds' => self::HEAD_KINDS, 'posts' => self::POSTS, 'document_types' => self::DOC_TYPES, 'posting_rules' => self::POSTING_RULES,
            'agencies' => array_map(static fn ($a) => ['id' => (int) $a['id'], 'name' => $a['name'], 'short_name' => $a['short_name'], 'agency_type' => $a['agency_type']],
                $this->model->rows(UniversityResearchModel::AGENCIES, ['fk_branchID' => $b, 'status' => 'active'], 'name ASC')),
            'head_types' => array_map(static fn ($t) => ['id' => (int) $t['id'], 'code' => $t['code'], 'name' => $t['name'], 'kind' => $t['kind']], $this->model->headTypes($b, true)),
            'funds' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'code' => $f['code'], 'name' => $f['name'], 'fund_type' => $f['fund_type']], $this->model->sponsoredFunds($b))];
    }

    // ------------------------------------------------------------ agencies

    public function agencies(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $where = ['fk_branchID' => $actor['branch_id']];
        if (in_array($filters['agency_type'] ?? null, self::AGENCY_TYPES, true)) {
            $where['agency_type'] = $filters['agency_type'];
        }
        if (in_array($filters['status'] ?? null, ['active', 'inactive'], true)) {
            $where['status'] = $filters['status'];
        }

        return array_map([$this, 'presentAgency'], $this->model->rows(UniversityResearchModel::AGENCIES, $where, 'name ASC'));
    }

    /** {id?, name, short_name?, agency_type, gstin?, address?, email?, phone?, status?} Research cell or finance office. */
    public function saveAgency(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        if (!$this->isCell($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the research cell or the finance office can keep agencies.', 'FORBIDDEN');
        }
        $b = $actor['branch_id'];
        $id = self::id($input['id'] ?? null);
        $old = $id === null ? null : $this->model->row(UniversityResearchModel::AGENCIES, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Agency not found.');
        }
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($old[$k] ?? null);
        $row = ['name' => $this->text($pick('name'), 200, 'name', $errors, true, 'Name'), 'short_name' => $this->text($pick('short_name'), 30, 'short_name', $errors, false, 'Short name'),
            'agency_type' => $this->choice($pick('agency_type'), self::AGENCY_TYPES, 'agency_type', $errors, null, 'Type'),
            'gstin' => $this->text($pick('gstin'), 15, 'gstin', $errors, false, 'GSTIN'), 'address' => $this->text($pick('address'), 500, 'address', $errors, false, 'Address'),
            'email' => $this->text($pick('email'), 150, 'email', $errors, false, 'Email'), 'phone' => $this->text($pick('phone'), 20, 'phone', $errors, false, 'Phone'),
            'status' => $this->choice($pick('status'), ['active', 'inactive'], 'status', $errors, 'active', 'Status')];
        if ($row['gstin'] !== null) {
            $row['gstin'] = strtoupper($row['gstin']);
            if (!preg_match('/^[0-9]{2}[A-Z0-9]{13}$/', $row['gstin'])) {
                $errors['gstin'] = 'GSTIN: 15 characters, starting with the 2-digit state code.';
            }
        }
        if ($row['email'] !== null && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email is not valid.';
        }
        if ($row['name'] !== null && ($dup = $this->model->row(UniversityResearchModel::AGENCIES, ['fk_branchID' => $b, 'name' => $row['name']])) !== null && (int) $dup['id'] !== (int) $id) {
            $errors['name'] = 'An agency with this name exists.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $id, $row) {
            $this->model->lockRshSettings($b);
            if ($id === null) {
                return $this->model->insert(UniversityResearchModel::AGENCIES, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            }
            $this->model->update(UniversityResearchModel::AGENCIES, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row, 'Research agency saved');

        return $this->presentAgency($this->model->row(UniversityResearchModel::AGENCIES, ['id' => $id]));
    }

    private function presentAgency(array $a): array
    {
        return ['id' => (int) $a['id'], 'name' => $a['name'], 'short_name' => $a['short_name'], 'agency_type' => $a['agency_type'], 'gstin' => $a['gstin'], 'address' => $a['address'],
            'email' => $a['email'], 'phone' => $a['phone'], 'status' => $a['status']];
    }

    // ------------------------------------------------------------ head types

    public function headTypes(array $actor): array
    {
        $this->assertRshReady($actor);
        $map = $this->model->headTypeBudgetHeads($actor['branch_id']);

        return array_map(fn ($t) => $this->presentHeadType($t, $map[(int) $t['id']] ?? []), $this->model->headTypes($actor['branch_id']));
    }

    /** {id?, code, name, kind, is_capital?, sort_order?, status?, budget_head_ids?: [..]} Research cell. A budget head belongs to one agency head only. */
    public function saveHeadType(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $b = $actor['branch_id'];
        $id = self::id($input['id'] ?? null);
        $old = $id === null ? null : $this->model->row(UniversityResearchModel::HEAD_TYPES, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Agency head not found.');
        }
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($old[$k] ?? null);
        $row = ['code' => $this->text($pick('code'), 20, 'code', $errors, true, 'Code'), 'name' => $this->text($pick('name'), 100, 'name', $errors, true, 'Name'),
            'kind' => $this->choice($pick('kind'), self::HEAD_KINDS, 'kind', $errors, null, 'Kind'), 'is_capital' => self::flag($pick('is_capital') ?? 0),
            'sort_order' => $this->intIn($pick('sort_order'), 0, 65535, 'sort_order', $errors, 'Sort order', 100),
            'status' => $this->choice($pick('status'), ['active', 'inactive'], 'status', $errors, 'active', 'Status')];
        if ($row['code'] !== null) {
            $row['code'] = strtoupper($row['code']);
            if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,19}$/', $row['code'])) {
                $errors['code'] = 'Code: capital letters, digits, _ and -.';
            } elseif (($dup = $this->model->row(UniversityResearchModel::HEAD_TYPES, ['fk_branchID' => $b, 'code' => $row['code']])) !== null && (int) $dup['id'] !== (int) $id) {
                $errors['code'] = 'An agency head with this code exists.';
            }
        }
        if ($old !== null && $row['kind'] !== null && $row['kind'] !== $old['kind'] && $this->model->headTypeUsed((int) $id)) {
            $errors['kind'] = 'This head is used on proposals or projects; its kind cannot change.';
        }
        $budgetHeads = null;
        if (array_key_exists('budget_head_ids', $input)) {
            $budgetHeads = [];
            $list = is_array($input['budget_head_ids']) ? $input['budget_head_ids'] : [];
            if ($row['kind'] === 'overhead' && $list !== []) {
                $errors['budget_head_ids'] = 'The overhead head is posted only by M13; it covers no budget heads.';
            }
            foreach (array_values($list) as $n => $v) {
                $bh = self::id($v);
                $h = $bh === null ? null : $this->model->budgetHead($b, $bh);
                if ($h === null) {
                    $errors["budget_head_ids.$n"] = 'Budget head not found.';
                    continue;
                }
                if (($other = $this->model->budgetHeadMappedElsewhere($bh, (int) ($id ?? 0))) !== null) {
                    $errors["budget_head_ids.$n"] = 'Budget head ' . $h['code'] . ' already belongs to agency head ' . $other . '.';
                    continue;
                }
                $budgetHeads[$bh] = $bh;
            }
            $budgetHeads = array_values($budgetHeads);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $id, $row, $budgetHeads) {
            $this->model->lockRshSettings($b);
            if ($id === null) {
                $id = $this->model->insert(UniversityResearchModel::HEAD_TYPES, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            } else {
                $this->model->update(UniversityResearchModel::HEAD_TYPES, ['id' => $id], $row);
            }
            if ($budgetHeads !== null) {
                $this->model->replaceHeadTypeBudgetHeads($id, $budgetHeads);
            }

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row + ['budget_head_ids' => $budgetHeads], 'Agency head saved');
        $map = $this->model->headTypeBudgetHeads($b);

        return $this->presentHeadType($this->model->row(UniversityResearchModel::HEAD_TYPES, ['id' => $id]), $map[$id] ?? []);
    }

    /** Adds the usual seven agency heads that are missing (codes MAN, EQP, CON, TRV, CNT, OVH, OTH). */
    public function sampleHeadTypes(array $actor): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $b = $actor['branch_id'];
        $added = $this->model->transaction(function () use ($actor, $b) {
            $this->model->lockRshSettings($b);
            $n = 0;
            foreach (self::SAMPLE_HEADS as $i => [$code, $name, $kind, $capital]) {
                if ($this->model->row(UniversityResearchModel::HEAD_TYPES, ['fk_branchID' => $b, 'code' => $code]) === null) {
                    $this->model->insert(UniversityResearchModel::HEAD_TYPES, ['fk_branchID' => $b, 'code' => $code, 'name' => $name, 'kind' => $kind, 'is_capital' => $capital,
                        'sort_order' => 10 * ($i + 1), 'created_by' => (int) $actor['id']]);
                    $n++;
                }
            }

            return $n;
        });
        $this->log($actor, 'CREATE', 0, [], ['added' => $added], 'Sample agency heads added');

        return ['added' => $added, 'head_types' => $this->headTypes($actor)];
    }

    private function presentHeadType(array $t, array $budgetHeads): array
    {
        return ['id' => (int) $t['id'], 'code' => $t['code'], 'name' => $t['name'], 'kind' => $t['kind'], 'is_capital' => (int) $t['is_capital'] === 1, 'sort_order' => (int) $t['sort_order'],
            'status' => $t['status'], 'budget_heads' => array_map(static fn ($h) => ['id' => (int) $h['id'], 'code' => $h['code'], 'name' => $h['name'], 'head_type' => $h['head_type']], $budgetHeads)];
    }

    // ------------------------------------------------------------ fellowship rates

    public function rates(array $actor): array
    {
        $this->assertRshReady($actor);

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'post' => $r['post'], 'effective_from' => $r['effective_from'], 'monthly_amount' => $r['monthly_amount'],
            'hra_pct' => $r['hra_pct'], 'remarks' => $r['remarks']], $this->model->rows(UniversityResearchModel::RATES, ['fk_branchID' => $actor['branch_id']], 'post ASC, effective_from DESC'));
    }

    /** {post, effective_from, monthly_amount, hra_pct?, remarks?} Research cell. A rate is never changed; enter a new one from a later date. */
    public function saveRate(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $row = ['post' => $this->choice($input['post'] ?? null, self::POSTS, 'post', $errors, null, 'Post'),
            'effective_from' => $this->date($input['effective_from'] ?? null, 'effective_from', $errors, true, 'Effective from'),
            'hra_pct' => $this->pctIn($input['hra_pct'] ?? null, 'hra_pct', $errors, '0.00', 'HRA %'), 'remarks' => $this->text($input['remarks'] ?? null, 300, 'remarks', $errors, false, 'Remarks')];
        $amount = $this->amountIn($input['monthly_amount'] ?? null, 'monthly_amount', $errors, true, 'Monthly amount');
        if ($row['post'] !== null && $row['effective_from'] !== null && $this->model->row(UniversityResearchModel::RATES, ['fk_branchID' => $b, 'post' => $row['post'], 'effective_from' => $row['effective_from']]) !== null) {
            $errors['effective_from'] = 'A rate for this post from this date exists.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row['monthly_amount'] = self::rupees($amount);
        $id = $this->model->transaction(function () use ($actor, $b, $row) {
            $this->model->lockRshSettings($b);

            return $this->model->insert(UniversityResearchModel::RATES, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Fellowship rate entered');

        return $this->rates($actor);
    }

    /** Sample rates from 2023-01-01 for the posts without any rate (the university edits them to the agency letters). */
    public function sampleRates(array $actor): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $b = $actor['branch_id'];
        $added = $this->model->transaction(function () use ($actor, $b) {
            $this->model->lockRshSettings($b);
            $n = 0;
            foreach (self::SAMPLE_RATES as [$post, $amount, $hra]) {
                if ($this->model->count(UniversityResearchModel::RATES, ['fk_branchID' => $b, 'post' => $post]) === 0) {
                    $this->model->insert(UniversityResearchModel::RATES, ['fk_branchID' => $b, 'post' => $post, 'effective_from' => '2023-01-01', 'monthly_amount' => $amount, 'hra_pct' => $hra,
                        'remarks' => 'Sample; check against the agency letter', 'created_by' => (int) $actor['id']]);
                    $n++;
                }
            }

            return $n;
        });
        $this->log($actor, 'CREATE', 0, [], ['added' => $added], 'Sample fellowship rates added');

        return ['added' => $added, 'rates' => $this->rates($actor)];
    }

    // ------------------------------------------------------------ centres

    /** Org units of type centre with their profile (if any). */
    public function centres(array $actor): array
    {
        $this->assertRshReady($actor);
        $b = $actor['branch_id'];
        $profiles = array_column($this->model->rows(UniversityResearchModel::CENTRES, ['fk_branchID' => $b], 'org_unit_id ASC'), null, 'org_unit_id');
        $out = [];
        foreach ($this->model->db->select('id, code, name, status')->where('fk_branchID', $b)->where('unit_type', 'centre')->order_by('name', 'ASC')->get('uni_org_units')->result_array() as $u) {
            $out[] = $this->presentCentre($u, $profiles[$u['id']] ?? null, false);
        }

        return $out;
    }

    public function centre(array $actor, int $unitId): array
    {
        $this->assertRshReady($actor);
        $u = $this->requireCentreUnit($actor, $unitId);

        return $this->presentCentre($u, $this->model->row(UniversityResearchModel::CENTRES, ['org_unit_id' => $unitId]), true);
    }

    /** PUT {focus_areas?, coordinator_staff_id?, recognised_by?, recognition_no?, recognised_on?, valid_to?} Research cell. */
    public function saveCentre(array $actor, int $unitId, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $this->requireCentreUnit($actor, $unitId);
        $b = $actor['branch_id'];
        $old = $this->model->row(UniversityResearchModel::CENTRES, ['org_unit_id' => $unitId]);
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($old[$k] ?? null);
        $row = ['focus_areas' => $this->text($pick('focus_areas'), 1000, 'focus_areas', $errors, false, 'Focus areas'),
            'recognised_by' => $this->text($pick('recognised_by'), 200, 'recognised_by', $errors, false, 'Recognised by'),
            'recognition_no' => $this->text($pick('recognition_no'), 100, 'recognition_no', $errors, false, 'Recognition number'),
            'recognised_on' => $this->date($pick('recognised_on'), 'recognised_on', $errors, false, 'Recognised on'), 'valid_to' => $this->date($pick('valid_to'), 'valid_to', $errors, false, 'Valid to'),
            'coordinator_staff_id' => null];
        if ($pick('coordinator_staff_id') !== null) {
            $sid = self::id($pick('coordinator_staff_id'));
            if ($sid === null || $this->model->staff($b, $sid) === null) {
                $errors['coordinator_staff_id'] = 'Choose a staff member.';
            } else {
                $row['coordinator_staff_id'] = $sid;
            }
        }
        if ($row['recognised_on'] !== null && $row['valid_to'] !== null && $row['valid_to'] < $row['recognised_on']) {
            $errors['valid_to'] = 'Valid to must be on or after the recognition date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $unitId, $row, $old) {
            $this->model->lockRshSettings($b);
            if ($old === null) {
                $this->model->insert(UniversityResearchModel::CENTRES, $row + ['org_unit_id' => $unitId, 'fk_branchID' => $b, 'updated_by' => (int) $actor['id']]);
            } else {
                $this->model->update(UniversityResearchModel::CENTRES, ['org_unit_id' => $unitId], $row + ['updated_by' => (int) $actor['id']]);
            }
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $unitId, $old ?? [], $row, 'Research centre profile saved');

        return $this->centre($actor, $unitId);
    }

    /** POST {staff_id, role?, from_date?} adds a member; {member_id, to_date} ends one. Research cell. */
    public function centreMember(array $actor, int $unitId, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $this->requireCentreProfile($actor, $unitId);
        $b = $actor['branch_id'];
        $errors = [];
        if (($input['member_id'] ?? null) !== null) {
            $m = $this->model->row(UniversityResearchModel::CENTRE_MEMBERS, ['id' => (int) self::id($input['member_id']), 'org_unit_id' => $unitId]);
            $to = $this->date($input['to_date'] ?? ($this->today)(), 'to_date', $errors, true, 'To date');
            if ($m === null) {
                throw UniversityException::notFound('Member not found.');
            }
            if ($to !== null && $to < $m['from_date']) {
                $errors['to_date'] = 'To date must be on or after the from date.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->update(UniversityResearchModel::CENTRE_MEMBERS, ['id' => (int) $m['id']], ['to_date' => $to]);
            $this->log($actor, 'UPDATE', $unitId, $m, ['to_date' => $to], 'Research centre member ended');

            return $this->centre($actor, $unitId);
        }
        $sid = self::id($input['staff_id'] ?? null);
        if ($sid === null || $this->model->staff($b, $sid) === null) {
            $errors['staff_id'] = 'Choose a staff member.';
        }
        $row = ['role' => $this->choice($input['role'] ?? null, ['coordinator', 'member', 'associate'], 'role', $errors, 'member', 'Role'),
            'from_date' => $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From date')];
        if ($errors === [] && $this->model->row(UniversityResearchModel::CENTRE_MEMBERS, ['org_unit_id' => $unitId, 'staff_id' => $sid, 'to_date' => null]) !== null) {
            $errors['staff_id'] = 'This person is already a member.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->insert(UniversityResearchModel::CENTRE_MEMBERS, $row + ['org_unit_id' => $unitId, 'staff_id' => $sid]);
        $this->log($actor, 'CREATE', $unitId, [], $row + ['staff_id' => $sid], 'Research centre member added');

        return $this->centre($actor, $unitId);
    }

    /** POST {asset_id, remarks?} links a facility; {asset_id, remove: true} unlinks it. Research cell. */
    public function centreAsset(array $actor, int $unitId, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $this->requireCentreProfile($actor, $unitId);
        $aid = self::id($input['asset_id'] ?? null);
        if ($aid === null || $this->model->asset($actor['branch_id'], $aid) === null) {
            throw UniversityException::validation(['asset_id' => 'Choose an asset.']);
        }
        if (!empty($input['remove'])) {
            $this->model->delete(UniversityResearchModel::CENTRE_ASSETS, ['org_unit_id' => $unitId, 'asset_id' => $aid]);
            $this->log($actor, 'DELETE', $unitId, ['asset_id' => $aid], [], 'Research centre facility removed');
        } else {
            $errors = [];
            $remarks = $this->text($input['remarks'] ?? null, 300, 'remarks', $errors, false, 'Remarks');
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->db->query('INSERT IGNORE INTO ' . UniversityResearchModel::CENTRE_ASSETS . ' (org_unit_id, asset_id, remarks) VALUES (?, ?, ?)', [$unitId, $aid, $remarks]);
            $this->log($actor, 'CREATE', $unitId, [], ['asset_id' => $aid], 'Research centre facility added');
        }

        return $this->centre($actor, $unitId);
    }

    private function requireCentreUnit(array $actor, int $unitId): array
    {
        $u = $this->model->orgUnit($actor['branch_id'], $unitId);
        if ($u === null || $u['unit_type'] !== 'centre') {
            throw UniversityException::notFound('Research centre not found (the org unit must be of type centre).');
        }

        return $u;
    }

    private function requireCentreProfile(array $actor, int $unitId): void
    {
        $this->requireCentreUnit($actor, $unitId);
        if ($this->model->row(UniversityResearchModel::CENTRES, ['org_unit_id' => $unitId]) === null) {
            throw UniversityException::conflict('Save the centre profile first.', 'NO_CENTRE_PROFILE');
        }
    }

    private function presentCentre(array $u, ?array $c, bool $detail): array
    {
        $out = ['org_unit_id' => (int) $u['id'], 'code' => $u['code'], 'name' => $u['name'], 'unit_status' => $u['status'], 'has_profile' => $c !== null,
            'focus_areas' => $c['focus_areas'] ?? null, 'coordinator_staff_id' => isset($c['coordinator_staff_id']) ? (int) $c['coordinator_staff_id'] : null,
            'recognised_by' => $c['recognised_by'] ?? null, 'recognition_no' => $c['recognition_no'] ?? null, 'recognised_on' => $c['recognised_on'] ?? null, 'valid_to' => $c['valid_to'] ?? null,
            'recognition_valid' => $c !== null && $c['recognised_by'] !== null && ($c['valid_to'] === null || $c['valid_to'] >= ($this->today)())];
        if ($detail && $c !== null) {
            $members = $this->model->rows(UniversityResearchModel::CENTRE_MEMBERS, ['org_unit_id' => (int) $u['id']], 'from_date ASC, id ASC');
            $names = $this->model->staffNames(array_column($members, 'staff_id'));
            $out['members'] = array_map(static fn ($m) => ['id' => (int) $m['id'], 'staff_id' => (int) $m['staff_id'], 'name' => $names[(int) $m['staff_id']] ?? null, 'role' => $m['role'],
                'from_date' => $m['from_date'], 'to_date' => $m['to_date']], $members);
            $out['assets'] = array_map(static fn ($a) => ['asset_id' => (int) $a['asset_id'], 'asset_code' => $a['asset_code'], 'asset_name' => $a['asset_name'], 'remarks' => $a['remarks']],
                $this->model->db->select('ca.asset_id, ca.remarks, a.asset_code, a.asset_name')->from(UniversityResearchModel::CENTRE_ASSETS . ' ca')->join('assets a', 'a.id = ca.asset_id')
                    ->where('ca.org_unit_id', (int) $u['id'])->order_by('a.asset_code', 'ASC')->get()->result_array());
            $out['documents'] = array_map([self::class, 'presentDocument'], $this->model->projectDocuments('centre_id', (int) $u['id']));
        }

        return $out;
    }
}
