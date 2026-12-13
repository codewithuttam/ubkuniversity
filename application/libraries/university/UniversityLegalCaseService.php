<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityLegalSupport.php';

/**
 * U13a case register (U13-Q3, Q7, Q11): cases with their parties and links,
 * disposal with the judgment and a final order, the competent authority's
 * appeal / accept decision (an appeal opens a linked case in the higher
 * court), withdrawal and transfer (a transfer opens the case again in the new
 * court and moves its open tasks and advocates), files (sensitive cases in the
 * M18 vault), and the case summary PDF. The legal office writes; the nodal
 * officer and the competent authority read (legalAccess).
 */
class UniversityLegalCaseService
{
    use UniversityLegalSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault;
    private ?string $fileRoot;
    private $workflow = null;
    private $pdf;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, $vault = null, ?string $fileRoot = null, $pdf = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->vault = $vault;
        $this->fileRoot = $fileRoot;
        $this->pdf = $pdf;
    }

    // ------------------------------------------------------------------ reading

    /** Cases the actor may see. Filters: status, court_id, subject, org_unit_id, nodal_staff_id, sensitive, q, contempt (1). */
    public function list(array $actor, array $f): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $filters = [];
        if (!empty($f['status'])) {
            $filters['status'] = $this->choice($f['status'], self::CASE_STATUSES_L, 'status', $errors, null, 'Status');
        }
        if (!empty($f['subject'])) {
            $filters['subject'] = $this->choice($f['subject'], self::SUBJECTS, 'subject', $errors, null, 'Subject');
        }
        foreach (['court_id', 'org_unit_id', 'nodal_staff_id'] as $k) {
            if (isset($f[$k]) && $f[$k] !== '') {
                $filters[$k] = self::id($f[$k]) ?? 0;
            }
        }
        if (isset($f['sensitive']) && $f['sensitive'] !== '') {
            $filters['sensitive'] = self::flag($f['sensitive']);
        }
        if (isset($f['q']) && is_string($f['q']) && trim($f['q']) !== '') {
            $filters['q'] = mb_substr(trim($f['q']), 0, 60);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $rows = $this->visible($actor, $this->model->legalCases($b, $filters));
        $ids = array_map(static fn ($c) => (int) $c['id'], $rows);
        $today = ($this->today)();
        $contempt = array_flip($this->model->contemptCaseIds($b, $today, $ids));
        $next = $this->model->nextHearingDates($ids, $today);
        $out = [];
        foreach ($rows as $c) {
            $line = $this->presentCaseLine($c) + ['next_hearing' => $next[(int) $c['id']] ?? null, 'contempt_risk' => isset($contempt[(int) $c['id']])];
            if (!empty($f['contempt']) && !$line['contempt_risk']) {
                continue;
            }
            $out[] = $line;
        }

        return $out;
    }

    /** Keeps the cases the actor may see (legalAccess), with the cheap rules first. */
    private function visible(array $actor, array $rows): array
    {
        if (!empty($actor['is_admin'])) {
            return $rows;
        }
        $staffId = (int) $actor['id'];
        $mine = array_flip($this->model->caseIdsWithStaff($staffId));
        $rows = array_values(array_filter($rows, static fn ($c) => !isset($mine[(int) $c['id']])));
        if ($this->isLegalOffice($actor)) {
            return $rows;
        }
        $s = $this->settingsOf($actor['branch_id']);
        $today = ($this->today)();
        $mayDecide = $this->model->holdsPosition($actor['branch_id'], $staffId, (string) $s['competent_position_code'], $today)
            || $this->model->holdsPosition($actor['branch_id'], $staffId, (string) $s['alternate_position_code'], $today);

        return array_values(array_filter($rows, function ($c) use ($actor, $staffId, $mayDecide) {
            if ((int) $c['is_sensitive'] === 0 && $c['nodal_staff_id'] !== null && (int) $c['nodal_staff_id'] === $staffId) {
                return true;
            }

            return $mayDecide && $this->legalAccess($actor, $c)['level'] === 'full';
        }));
    }

    public function get(array $actor, int $id): array
    {
        $this->assertLegalReady($actor);
        [$case, $access] = $this->requireLegalCase($actor, $id);

        return $this->presentFull($actor, $case, $access);
    }

    private function presentFull(array $actor, array $c, array $access): array
    {
        $id = (int) $c['id'];
        $today = ($this->today)();
        $hearings = $this->model->legalHearings($id);
        $next = null;
        foreach ($hearings as $h) {
            if ($h['hearing_date'] >= $today && ($next === null || $h['hearing_date'] < $next)) {
                $next = $h['hearing_date'];
            }
        }
        $tasks = $this->model->caseTasks($id);
        $contempt = false;
        foreach ($tasks as $t) {
            if ($t['kind'] === 'compliance' && $t['order_id'] !== null && $t['status'] === 'open' && $t['due_on'] < $today) {
                $contempt = true;
            }
        }
        $seeMoney = $access['office'] || $access['competent'];
        $out = $this->presentCaseLine($c) + [
            'relief_claimed' => $c['relief_claimed'], 'judgment_summary' => $c['judgment_summary'], 'costs_awarded' => $c['costs_awarded'], 'costs_direction' => $c['costs_direction'],
            'closed_reason' => $c['closed_reason'], 'limitation_date' => $c['limitation_date'], 'appeal_decision' => $c['appeal_decision'], 'appeal_reason' => $c['appeal_reason'],
            'appeal_decided_at' => $c['appeal_decided_at'], 'next_hearing' => $next, 'contempt_risk' => $contempt,
            'parties' => array_map(static fn ($p) => ['id' => (int) $p['id'], 'side' => $p['side'], 'name' => $p['name'], 'party_kind' => $p['party_kind'],
                'student_id' => self::intOrNull($p['student_id']), 'staff_id' => self::intOrNull($p['staff_id']), 'address' => $p['address']], $this->model->legalParties($id)),
            'links' => array_map(static fn ($l) => ['id' => (int) $l['id'], 'link_kind' => $l['link_kind'], 'student_id' => self::intOrNull($l['student_id']),
                'staff_id' => self::intOrNull($l['staff_id']), 'grievance_case_id' => self::intOrNull($l['grievance_case_id']),
                'label' => $l['link_kind'] === 'student' ? trim($l['firstname'] . ' ' . $l['lastname']) : ($l['link_kind'] === 'staff' ? trim($l['staff_first'] . ' ' . $l['staff_last'])
                    : $l['grievance_case_no'] . ' (' . str_replace('_', ' ', (string) $l['grievance_status']) . ')'), 'note' => $l['note']], $this->model->legalLinks($id)),
            'engagements' => array_map(static fn ($e) => ['id' => (int) $e['id'], 'advocate_id' => (int) $e['advocate_id'], 'advocate_name' => $e['advocate_name'],
                'enrolment_no' => $e['enrolment_no'], 'role' => $e['role'], 'from_date' => $e['from_date'], 'to_date' => $e['to_date'], 'end_note' => $e['end_note'],
                'current' => $e['to_date'] === null], $this->model->engagements($id)),
            'hearings' => array_map(static fn ($h) => ['id' => (int) $h['id'], 'hearing_date' => $h['hearing_date'], 'stage' => $h['stage'], 'purpose' => $h['purpose'],
                'outcome' => $h['outcome'], 'proceedings' => $h['proceedings'], 'advocate_id' => self::intOrNull($h['advocate_id']), 'advocate_name' => $h['advocate_name'],
                'next_date' => $h['next_date'], 'next_hearing_id' => self::intOrNull($h['next_hearing_id']), 'recorded_at' => $h['recorded_at'],
                'needs_recording' => $h['outcome'] === null && $h['hearing_date'] < $today], $hearings),
            'orders' => array_map(static fn ($o) => ['id' => (int) $o['id'], 'order_date' => $o['order_date'], 'kind' => $o['kind'], 'summary' => $o['summary'],
                'hearing_id' => self::intOrNull($o['hearing_id']), 'compliance_due' => $o['compliance_due']], $this->model->orders($id)),
            'tasks' => array_map(fn ($t) => $this->presentTaskRow($t), $tasks),
            'files' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'kind' => $f['kind'], 'title' => $f['title'], 'file_name' => $f['file_name'], 'mime_type' => $f['mime_type'],
                'size_bytes' => (int) $f['size_bytes'], 'order_id' => self::intOrNull($f['order_id']), 'hearing_id' => self::intOrNull($f['hearing_id']),
                'encrypted' => (int) $f['is_encrypted'] === 1, 'uploaded_at' => $f['created_at']], $this->model->legalFiles($id)),
            'related_cases' => array_map(fn ($r) => $this->presentCaseLine($r), $this->visible($actor, $this->model->legalCases((int) $c['fk_branchID'], ['parent_case_id' => $id]))),
            'competent_position' => $this->competentCode($c),
            'access' => ['office' => $access['office'], 'competent' => $access['competent'], 'nodal' => $access['nodal'], 'write' => $access['write'],
                'may_decide_appeal' => $access['competent'] && $c['status'] === 'disposed' && $c['appeal_decision'] === null],
        ];
        if ($seeMoney) {
            $out['fees'] = array_map(fn ($f) => $this->presentFeeRow($f), $this->model->caseFees($id));
            $out['history'] = array_map(static fn ($e) => ['event' => $e['event'], 'note' => $e['note'], 'actor_type' => $e['actor_type'], 'actor_id' => self::intOrNull($e['actor_id']),
                'at' => $e['created_at']], $this->model->legalEvents($id));
        }

        return $out;
    }

    private function presentTaskRow(array $t): array
    {
        return ['id' => (int) $t['id'], 'case_id' => (int) $t['case_id'], 'case_no' => $t['case_no'], 'kind' => $t['kind'], 'title' => $t['title'], 'due_on' => $t['due_on'],
            'order_id' => self::intOrNull($t['order_id']), 'responsible_staff_id' => (int) $t['responsible_staff_id'], 'responsible_name' => trim($t['staff_first'] . ' ' . $t['staff_last']),
            'status' => $t['status'], 'closed_on' => $t['closed_on'], 'note' => $t['note'], 'overdue' => $t['status'] === 'open' && $t['due_on'] < ($this->today)()];
    }

    private function presentFeeRow(array $f): array
    {
        return ['id' => (int) $f['id'], 'advocate_id' => (int) $f['advocate_id'], 'advocate_name' => $f['advocate_name'], 'fee_date' => $f['fee_date'], 'kind' => $f['kind'],
            'amount' => $f['amount'], 'hearing_id' => self::intOrNull($f['hearing_id']), 'note' => $f['note'], 'bill_id' => self::intOrNull($f['bill_id']), 'bill_no' => $f['bill_no'],
            'bill_status' => $f['bill_status'], 'payment_status' => $f['payment_status']];
    }

    // ------------------------------------------------------------------ writing the case

    /**
     * Validates the case fields. @return array{0: array, 1: ?list<array>, 2: ?list<array>} row, parties and links (null when not given on an update)
     */
    private function caseFields(array $actor, array $in, ?array $cur): array
    {
        $b = $actor['branch_id'];
        $today = ($this->today)();
        $errors = [];
        $has = static fn (string $k) => $cur === null || array_key_exists($k, $in);
        $val = static fn (string $k) => $in[$k] ?? ($cur === null ? null : null);
        $row = [];
        if ($has('court_id')) {
            $courtId = self::id($in['court_id'] ?? null);
            $court = $courtId === null ? null : $this->model->court($b, $courtId);
            if ($court === null || ((int) $court['is_active'] !== 1 && ($cur === null || (int) $cur['court_id'] !== $courtId))) {
                $errors['court_id'] = 'Choose an active court from the list.';
            } else {
                $row['court_id'] = $courtId;
            }
        }
        if ($has('case_type')) {
            $row['case_type'] = $this->text($val('case_type'), 80, 'case_type', $errors, true, 'Case type');
        }
        if ($has('court_case_no')) {
            $row['court_case_no'] = $this->text($val('court_case_no'), 60, 'court_case_no', $errors, false, 'Court case number');
        }
        if ($has('case_year')) {
            $row['case_year'] = $this->intIn($val('case_year'), 1950, 2100, 'case_year', $errors, 'Case year', 0);
            $row['case_year'] = $row['case_year'] === 0 ? null : $row['case_year'];
        }
        if ($has('title')) {
            $row['title'] = $this->text($val('title'), 300, 'title', $errors, true, 'Cause title');
        }
        foreach (['filed_on' => 'Filing date', 'notice_on' => 'Notice date'] as $k => $label) {
            if ($has($k)) {
                $row[$k] = $this->date($val($k), $k, $errors, false, $label);
                if ($row[$k] !== null && $row[$k] > $today) {
                    $errors[$k] = $label . ' cannot be in the future.';
                }
            }
        }
        if ($has('university_role')) {
            $row['university_role'] = $this->choice($val('university_role'), self::ROLES_IN_CASE, 'university_role', $errors, null, 'University\'s role');
        }
        if ($has('subject')) {
            $row['subject'] = $this->choice($val('subject'), self::SUBJECTS, 'subject', $errors, null, 'Subject');
        }
        if ($has('relief_claimed')) {
            $row['relief_claimed'] = self::longText($val('relief_claimed'), 5000, 'relief_claimed', $errors, false, 'Relief claimed');
        }
        if ($has('claim_amount') || $has('costs_claimed') || $has('claim_direction')) {
            $claim = $this->money(array_key_exists('claim_amount', $in) ? $in['claim_amount'] : ($cur['claim_amount'] ?? null), 'claim_amount', $errors, false, 'Amount claimed');
            $costs = $this->money(array_key_exists('costs_claimed', $in) ? $in['costs_claimed'] : ($cur['costs_claimed'] ?? null), 'costs_claimed', $errors, false, 'Costs claimed');
            $dirIn = array_key_exists('claim_direction', $in) ? $in['claim_direction'] : ($cur['claim_direction'] ?? null);
            $dir = null;
            if ($claim !== null || $costs !== null) {
                $dir = $this->choice($dirIn, ['payable', 'receivable'], 'claim_direction', $errors, null, 'Who would pay (payable / receivable)');
            }
            $row += ['claim_amount' => $claim, 'costs_claimed' => $costs, 'claim_direction' => $dir];
        }
        if ($has('org_unit_id')) {
            $unitId = self::id($val('org_unit_id'));
            $unit = $unitId === null ? null : $this->model->unitRow($b, $unitId);
            if ($unit === null || ($unit['status'] !== 'active' && ($cur === null || (int) $cur['org_unit_id'] !== $unitId))) {
                $errors['org_unit_id'] = 'Choose the department in charge.';
            } else {
                $row['org_unit_id'] = $unitId;
            }
        }
        if ($has('nodal_staff_id')) {
            $row['nodal_staff_id'] = $this->activeStaff($b, $val('nodal_staff_id'), 'nodal_staff_id', $errors, false, 'nodal officer');
        }
        if ($has('is_sensitive')) {
            $row['is_sensitive'] = self::flag($val('is_sensitive'));
        }
        if ($cur === null) {
            $parentId = null;
            if (($in['parent_case_id'] ?? null) !== null && ($in['parent_case_id'] ?? '') !== '') {
                $parentId = self::id($in['parent_case_id']);
                if ($parentId === null || $this->model->legalCase($b, $parentId) === null) {
                    $errors['parent_case_id'] = 'Choose the earlier case.';
                }
                $row['parent_relation'] = $this->choice($in['parent_relation'] ?? null, self::RELATIONS, 'parent_relation', $errors, null, 'Relation to the earlier case');
            }
            $row['parent_case_id'] = $parentId;
        }
        $parties = null;
        if ($cur === null || array_key_exists('parties', $in)) {
            $parties = $this->partiesFrom($b, $in['parties'] ?? [], $errors);
        }
        $links = null;
        if ($cur === null || array_key_exists('links', $in)) {
            $links = $this->linksFrom($b, $in['links'] ?? [], $errors);
        }
        // The nodal officer cannot be the other side (U13-Q2).
        $nodal = array_key_exists('nodal_staff_id', $row) ? $row['nodal_staff_id'] : ($cur === null ? null : self::intOrNull($cur['nodal_staff_id']));
        if ($nodal !== null && !isset($errors['nodal_staff_id'])) {
            $onCase = $cur === null ? [] : $this->model->staffOnCase((int) $cur['id']);
            if ($parties !== null || $links !== null) {
                $onCase = array_merge($parties !== null ? array_filter(array_column($parties, 'staff_id')) : ($cur === null ? [] : array_column($this->model->legalParties((int) $cur['id']), 'staff_id')),
                    $links !== null ? array_filter(array_column($links, 'staff_id')) : ($cur === null ? [] : array_column($this->model->legalLinks((int) $cur['id']), 'staff_id')));
            }
            if (in_array($nodal, array_map('intval', array_filter($onCase)), true)) {
                $errors['nodal_staff_id'] = 'The nodal officer cannot be a party to or linked with the case.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$row, $parties, $links];
    }

    private function partiesFrom(int $b, $list, array &$errors): array
    {
        if (!is_array($list) || ($list !== [] && !array_is_list($list)) || count($list) > 50) {
            $errors['parties'] = 'Parties: a list of up to 50.';

            return [];
        }
        $out = [];
        foreach ($list as $i => $p) {
            $e = [];
            $p = is_array($p) ? $p : [];
            $side = $this->choice($p['side'] ?? null, self::SIDES, 'side', $e, null, 'Side');
            $name = $this->text($p['name'] ?? null, 200, 'name', $e, true, 'Name');
            $kind = $this->choice($p['party_kind'] ?? null, self::PARTY_KINDS, 'party_kind', $e, 'person', 'Kind');
            $student = null;
            $staff = null;
            if (($p['student_id'] ?? null) !== null && ($p['student_id'] ?? '') !== '') {
                $student = self::id($p['student_id']);
                if ($student === null || $this->model->studentRow($student) === null) {
                    $e['student_id'] = 'Unknown student.';
                }
            }
            if (($p['staff_id'] ?? null) !== null && ($p['staff_id'] ?? '') !== '') {
                $staff = self::id($p['staff_id']);
                if ($staff === null || $this->model->staffRow($b, $staff) === null) {
                    $e['staff_id'] = 'Unknown staff member.';
                }
            }
            if ($student !== null && $staff !== null) {
                $e['staff_id'] = 'A party is a student or a staff member, not both.';
            }
            $address = $this->text($p['address'] ?? null, 500, 'address', $e, false, 'Address');
            foreach ($e as $k => $m) {
                $errors['parties.' . $i . '.' . $k] = $m;
            }
            $out[] = ['side' => $side, 'name' => $name, 'party_kind' => $kind, 'student_id' => $student, 'staff_id' => $staff, 'address' => $address, 'sort_order' => $i];
        }

        return $out;
    }

    private function linksFrom(int $b, $list, array &$errors): array
    {
        if (!is_array($list) || ($list !== [] && !array_is_list($list)) || count($list) > 50) {
            $errors['links'] = 'Links: a list of up to 50.';

            return [];
        }
        $out = [];
        $seen = [];
        foreach ($list as $i => $l) {
            $e = [];
            $l = is_array($l) ? $l : [];
            $kind = $this->choice($l['link_kind'] ?? null, self::LINK_KINDS, 'link_kind', $e, null, 'Link kind');
            $row = ['link_kind' => $kind, 'student_id' => null, 'staff_id' => null, 'grievance_case_id' => null, 'note' => $this->text($l['note'] ?? null, 300, 'note', $e, false, 'Note')];
            if ($kind === 'student') {
                $row['student_id'] = self::id($l['student_id'] ?? null);
                if ($row['student_id'] === null || $this->model->studentRow($row['student_id']) === null) {
                    $e['student_id'] = 'Choose the student.';
                }
            } elseif ($kind === 'staff') {
                $row['staff_id'] = self::id($l['staff_id'] ?? null);
                if ($row['staff_id'] === null || $this->model->staffRow($b, $row['staff_id']) === null) {
                    $e['staff_id'] = 'Choose the staff member.';
                }
            } elseif ($kind === 'grievance_case') {
                $row['grievance_case_id'] = self::id($l['grievance_case_id'] ?? null);
                if ($row['grievance_case_id'] === null || $this->model->row('uni_cases', ['id' => $row['grievance_case_id'], 'fk_branchID' => $b]) === null) {
                    $e['grievance_case_id'] = 'Choose the grievance or discipline case.';
                }
            }
            $key = $kind . ':' . ($row['student_id'] ?? $row['staff_id'] ?? $row['grievance_case_id']);
            if ($e === [] && isset($seen[$key])) {
                $e['link_kind'] = 'This record is linked twice.';
            }
            $seen[$key] = true;
            foreach ($e as $k => $m) {
                $errors['links.' . $i . '.' . $k] = $m;
            }
            $out[] = $row;
        }

        return $out;
    }

    private function replaceParties(int $caseId, array $parties): void
    {
        $this->model->delete(UniversityLegalModel::L_PARTIES, ['case_id' => $caseId]);
        foreach ($parties as $p) {
            $this->model->insert(UniversityLegalModel::L_PARTIES, $p + ['case_id' => $caseId]);
        }
    }

    private function replaceLinks(int $caseId, array $links): void
    {
        $this->model->delete(UniversityLegalModel::LINKS, ['case_id' => $caseId]);
        foreach ($links as $l) {
            $this->model->insert(UniversityLegalModel::LINKS, $l + ['case_id' => $caseId]);
        }
    }

    private function assertCourtNumberFree(array $row, int $exceptId): void
    {
        if (($row['court_case_no'] ?? null) === null) {
            return;
        }
        $dup = $this->model->courtNumberTaken((int) $row['court_id'], (string) $row['case_type'], (string) $row['court_case_no'], $row['case_year'] ?? null, $exceptId);
        if ($dup !== null) {
            throw UniversityException::conflict('This court case is already registered as ' . $dup['case_no'] . '.', 'DUPLICATE_COURT_NUMBER');
        }
    }

    /** See caseFields — legal office. */
    public function create(array $actor, array $input): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        [$row, $parties, $links] = $this->caseFields($actor, $input, null);
        $b = $actor['branch_id'];
        $id = $this->model->transaction(function () use ($actor, $b, $row, $parties, $links) {
            $settings = $this->model->lockLegalSettings($b);
            $this->assertCourtNumberFree($row, 0);
            $id = $this->model->insert(UniversityLegalModel::L_CASES, $row + ['fk_branchID' => $b, 'case_no' => $this->takeLegalNo($b, $settings), 'status' => 'pending',
                'created_by' => (int) $actor['id'], 'created_by_type' => self::legalActorType($actor)]);
            $this->replaceParties($id, $parties);
            $this->replaceLinks($id, $links);
            $this->legalEvent($actor, $id, 'created', $row['title']);
            if ($row['parent_case_id'] !== null) {
                $this->legalEvent($actor, (int) $row['parent_case_id'], 'continued', 'Continued as a new case (' . $row['parent_relation'] . ').');
            }

            return $id;
        });
        $case = $this->model->legalCase($b, $id);
        $this->log($actor, 'CREATE', $id, [], ['case_no' => $case['case_no'], 'title' => $row['title']], 'Legal case registered');

        return $this->presentFull($actor, $case, $this->legalAccess($actor, $case));
    }

    /** Any of the caseFields (parties / links replace the lists) — legal office, any status. */
    public function update(array $actor, int $id, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $b, $id, $input) {
            $this->model->lockLegalSettings($b);
            [$cur] = $this->requireOfficeCase($actor, $id);
            [$row, $parties, $links] = $this->caseFields($actor, $input, $cur);
            if (array_key_exists('limitation_date', $input)) {
                $errors = [];
                $row['limitation_date'] = $this->date($input['limitation_date'], 'limitation_date', $errors, false, 'Limitation date');
                if ($errors !== []) {
                    throw UniversityException::validation($errors);
                }
            }
            $this->assertCourtNumberFree($row + $cur, $id);
            if ($row !== []) {
                $this->model->update(UniversityLegalModel::L_CASES, ['id' => $id], $row);
            }
            if ($parties !== null) {
                $this->replaceParties($id, $parties);
            }
            if ($links !== null) {
                $this->replaceLinks($id, $links);
            }
            $this->legalEvent($actor, $id, 'updated', implode(', ', array_keys($row + ($parties !== null ? ['parties' => 1] : []) + ($links !== null ? ['links' => 1] : []))));

            return true;
        });
        $this->staffOnCaseCache = [];
        $this->log($actor, 'UPDATE', $id, [], array_keys($input), 'Legal case updated');
        $case = $this->model->legalCase($b, $id);
        $access = $this->legalAccess($actor, $case);
        if ($access['level'] === 'none') {
            return ['id' => $id, 'case_no' => $case['case_no'], 'visible' => false];
        }

        return $this->presentFull($actor, $case, $access);
    }

    // ------------------------------------------------------------------ disposal and after

    /**
     * {disposed_on, result, judgment_summary, costs_awarded?, costs_direction?, limitation_date?, compliance_due?, responsible_staff_id?}
     * — legal office; a settlement needs the competent authority. Records the final order; a compliance date adds a compliance task.
     */
    public function dispose(array $actor, int $id, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $today = ($this->today)();
        $errors = [];
        $on = $this->date($input['disposed_on'] ?? null, 'disposed_on', $errors, true, 'Judgment date');
        if ($on !== null && $on > $today) {
            $errors['disposed_on'] = 'Judgment date cannot be in the future.';
        }
        $result = $this->choice($input['result'] ?? null, self::RESULTS, 'result', $errors, null, 'Result');
        $summary = self::longText($input['judgment_summary'] ?? null, 5000, 'judgment_summary', $errors, true, 'Judgment summary');
        $costs = $this->money($input['costs_awarded'] ?? null, 'costs_awarded', $errors, false, 'Costs awarded', true);
        $costsDir = $costs === null ? null : $this->choice($input['costs_direction'] ?? null, ['for', 'against'], 'costs_direction', $errors, null, 'Costs for or against the university');
        $limit = $this->date($input['limitation_date'] ?? null, 'limitation_date', $errors, false, 'Limitation date');
        $due = $this->date($input['compliance_due'] ?? null, 'compliance_due', $errors, false, 'Compliance due');
        if ($due !== null && $on !== null && $due < $on) {
            $errors['compliance_due'] = 'Compliance cannot be due before the judgment.';
        }
        $resp = $due === null ? null : $this->activeStaff($b, $input['responsible_staff_id'] ?? null, 'responsible_staff_id', $errors, false, 'person responsible');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $id, $on, $result, $summary, $costs, $costsDir, $limit, $due, $resp) {
            $this->model->lockLegalSettings($b);
            [$case, $access] = $this->requireOfficeCase($actor, $id);
            self::assertPending($case, 'dispose it');
            if ($result === 'settled' && !$access['competent']) {
                throw new UniversityException(403, 'A settlement is recorded by the competent authority (' . $this->competentCode($case) . ').', 'FORBIDDEN');
            }
            if ($due !== null) {
                $resp ??= self::intOrNull($case['nodal_staff_id']);
                if ($resp === null) {
                    throw UniversityException::validation(['responsible_staff_id' => 'Choose who will comply (the case has no nodal officer).']);
                }
            }
            $this->model->update(UniversityLegalModel::L_CASES, ['id' => $id], ['status' => 'disposed', 'disposed_on' => $on, 'result' => $result, 'judgment_summary' => $summary,
                'costs_awarded' => $costs, 'costs_direction' => $costsDir, 'limitation_date' => $limit]);
            $orderId = $this->model->insert(UniversityLegalModel::ORDERS, ['case_id' => $id, 'order_date' => $on, 'kind' => 'final', 'summary' => $summary, 'compliance_due' => $due,
                'created_by' => (int) $actor['id'], 'created_at' => ($this->now)()]);
            if ($due !== null) {
                $this->model->insert(UniversityLegalModel::TASKS, ['case_id' => $id, 'order_id' => $orderId, 'kind' => 'compliance', 'title' => 'Comply with the judgment of ' . $on,
                    'due_on' => $due, 'responsible_staff_id' => $resp, 'status' => 'open', 'created_by' => (int) $actor['id'], 'created_by_type' => self::legalActorType($actor)]);
            }
            $this->legalEvent($actor, $id, 'disposed', self::RESULT_WORDS[$result] . ' on ' . $on);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'disposed', 'result' => $result], 'Legal case disposed');

        return $this->get($actor, $id);
    }

    /**
     * {decision: appeal|accept, reason, court_id (appeal), case_type (appeal), title?, court_case_no?, case_year?, filed_on?} — competent authority, on a disposed case.
     * An appeal opens a linked case in the higher court with the same department, nodal officer, sensitivity, parties and links.
     */
    public function decideAppeal(array $actor, int $id, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $decision = $this->choice($input['decision'] ?? null, ['appeal', 'accept'], 'decision', $errors, null, 'Decision');
        $reason = $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $newId = $this->model->transaction(function () use ($actor, $b, $id, $decision, $reason, $input) {
            $settings = $this->model->lockLegalSettings($b);
            [$case, $access] = $this->requireLegalCase($actor, $id, true);
            if (!$access['competent']) {
                throw new UniversityException(403, 'Only the competent authority (' . $this->competentCode($case) . ') decides whether to appeal.', 'FORBIDDEN');
            }
            if ($case['status'] !== 'disposed') {
                throw UniversityException::conflict('Record the judgment before deciding on an appeal.', 'WRONG_STATUS');
            }
            if ($case['appeal_decision'] !== null) {
                throw UniversityException::conflict('The decision on this judgment was already recorded (' . $case['appeal_decision'] . ').', 'ALREADY_DECIDED');
            }
            if ($decision === 'appeal' && in_array($case['result'], ['in_favour', 'settled', 'withdrawn'], true)) {
                throw UniversityException::conflict('There is nothing to appeal: the result is "' . self::RESULT_WORDS[$case['result']] . '".', 'NOT_ADVERSE');
            }
            $newId = null;
            if ($decision === 'appeal') {
                $fields = ['court_id' => $input['court_id'] ?? null, 'case_type' => $input['case_type'] ?? null, 'court_case_no' => $input['court_case_no'] ?? null,
                    'case_year' => $input['case_year'] ?? null, 'filed_on' => $input['filed_on'] ?? null, 'title' => ($input['title'] ?? '') !== '' ? $input['title'] : $case['title'],
                    'university_role' => 'appellant', 'subject' => $case['subject'], 'org_unit_id' => (string) $case['org_unit_id'],
                    'nodal_staff_id' => $case['nodal_staff_id'] === null ? null : (string) $case['nodal_staff_id'], 'is_sensitive' => (int) $case['is_sensitive'],
                    'claim_amount' => $case['claim_amount'], 'costs_claimed' => $case['costs_claimed'], 'claim_direction' => $case['claim_direction'],
                    'relief_claimed' => $case['relief_claimed'], 'parties' => [], 'links' => []];
                [$row] = $this->caseFields($actor, $fields, null);
                if ((int) $row['court_id'] === (int) $case['court_id']) {
                    throw UniversityException::validation(['court_id' => 'Choose the higher court the appeal goes to.']);
                }
                $this->assertCourtNumberFree($row, 0);
                $newId = $this->continueCase($actor, $b, $settings, $case, $row, 'appeal');
            }
            $this->model->update(UniversityLegalModel::L_CASES, ['id' => $id], ['appeal_decision' => $decision, 'appeal_reason' => $reason, 'appeal_decided_by' => (int) $actor['id'],
                'appeal_decided_by_type' => self::legalActorType($actor), 'appeal_decided_at' => ($this->now)()]);
            $this->legalEvent($actor, $id, $decision === 'appeal' ? 'appeal_decided' : 'judgment_accepted', $reason);

            return $newId;
        });
        $this->log($actor, 'UPDATE', $id, [], ['appeal_decision' => $decision, 'appeal_case_id' => $newId], 'Appeal decision recorded');
        $case = $this->model->legalCase($b, $id);
        $out = $this->presentFull($actor, $case, $this->legalAccess($actor, $case));
        $out['appeal_case_id'] = $newId;

        return $out;
    }

    /** Opens the continuing case (appeal or transfer) with the parties and links of the old one. */
    private function continueCase(array $actor, int $b, array $settings, array $old, array $row, string $relation): int
    {
        $newId = $this->model->insert(UniversityLegalModel::L_CASES, array_merge($row, ['fk_branchID' => $b, 'case_no' => $this->takeLegalNo($b, $settings), 'status' => 'pending',
            'parent_case_id' => (int) $old['id'], 'parent_relation' => $relation, 'created_by' => (int) $actor['id'], 'created_by_type' => self::legalActorType($actor)]));
        foreach ($this->model->legalParties((int) $old['id']) as $p) {
            unset($p['id']);
            $p['case_id'] = $newId;
            $this->model->insert(UniversityLegalModel::L_PARTIES, $p);
        }
        foreach ($this->model->legalLinks((int) $old['id']) as $l) {
            $this->model->insert(UniversityLegalModel::LINKS, ['case_id' => $newId, 'link_kind' => $l['link_kind'], 'student_id' => $l['student_id'], 'staff_id' => $l['staff_id'],
                'grievance_case_id' => $l['grievance_case_id'], 'note' => $l['note']]);
        }
        $this->legalEvent($actor, $newId, 'created', 'Opened as the ' . $relation . ' of ' . $old['case_no'] . '.');

        return $newId;
    }

    /**
     * {status: withdrawn|transferred, date, reason; transfer also court_id, case_type?, court_case_no?, case_year?} — legal office, on a pending case.
     * A transfer opens the case in the new court and moves its open tasks and current advocates there.
     */
    public function close(array $actor, int $id, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $status = $this->choice($input['status'] ?? null, ['withdrawn', 'transferred'], 'status', $errors, null, 'Status');
        $date = $this->date($input['date'] ?? null, 'date', $errors, true, 'Date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['date'] = 'Date cannot be in the future.';
        }
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $newId = $this->model->transaction(function () use ($actor, $b, $id, $status, $date, $reason, $input) {
            $settings = $this->model->lockLegalSettings($b);
            [$case] = $this->requireOfficeCase($actor, $id);
            self::assertPending($case, 'close it');
            $newId = null;
            if ($status === 'transferred') {
                $fields = ['court_id' => $input['court_id'] ?? null, 'case_type' => ($input['case_type'] ?? '') !== '' ? $input['case_type'] : $case['case_type'],
                    'court_case_no' => $input['court_case_no'] ?? null, 'case_year' => $input['case_year'] ?? null, 'title' => $case['title'], 'filed_on' => $case['filed_on'],
                    'notice_on' => $case['notice_on'], 'university_role' => $case['university_role'], 'subject' => $case['subject'], 'org_unit_id' => (string) $case['org_unit_id'],
                    'nodal_staff_id' => $case['nodal_staff_id'] === null ? null : (string) $case['nodal_staff_id'], 'is_sensitive' => (int) $case['is_sensitive'],
                    'claim_amount' => $case['claim_amount'], 'costs_claimed' => $case['costs_claimed'], 'claim_direction' => $case['claim_direction'],
                    'relief_claimed' => $case['relief_claimed'], 'parties' => [], 'links' => []];
                [$row] = $this->caseFields($actor, $fields, null);
                if ((int) $row['court_id'] === (int) $case['court_id']) {
                    throw UniversityException::validation(['court_id' => 'Choose the court the case is transferred to.']);
                }
                $this->assertCourtNumberFree($row, 0);
                $newId = $this->continueCase($actor, $b, $settings, $case, $row, 'transfer');
                $moved = 0;
                foreach ($this->model->caseTasks($id) as $t) {
                    if ($t['status'] === 'open') {
                        // The order stays linked (it was made in the old court), so contempt risk still shows on the new case.
                        $this->model->update(UniversityLegalModel::TASKS, ['id' => (int) $t['id']], ['case_id' => $newId]);
                        $moved++;
                    }
                }
                foreach ($this->model->engagements($id) as $e) {
                    if ($e['to_date'] === null) {
                        $this->model->update(UniversityLegalModel::ENGAGEMENTS, ['id' => (int) $e['id']], ['to_date' => max($date, $e['from_date']), 'end_note' => 'Case transferred']);
                        $this->model->insert(UniversityLegalModel::ENGAGEMENTS, ['case_id' => $newId, 'advocate_id' => (int) $e['advocate_id'], 'role' => $e['role'],
                            'from_date' => max($date, $e['from_date']), 'created_by' => (int) $actor['id']]);
                    }
                }
                if ($moved > 0) {
                    $this->legalEvent($actor, $newId, 'tasks_moved', $moved . ' open task(s) moved from ' . $case['case_no'] . '.');
                }
            }
            $this->model->update(UniversityLegalModel::L_CASES, ['id' => $id], ['status' => $status, 'disposed_on' => $date, 'closed_reason' => $reason]);
            $this->legalEvent($actor, $id, $status, $reason);

            return $newId;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => $status, 'new_case_id' => $newId], 'Legal case ' . $status);
        $out = $this->get($actor, $id);
        $out['new_case_id'] = $newId;

        return $out;
    }

    // ------------------------------------------------------------------ files and PDF

    /** Multipart: file + {kind, title, order_id?, hearing_id?} — legal office or nodal officer. */
    public function upload(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertLegalReady($actor);
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, self::FILE_KINDS, 'kind', $errors, null, 'Kind');
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, true, 'Title');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $up = $this->readUpload($file);
        $fid = $this->model->transaction(function () use ($actor, $id, $input, $kind, $title, $up) {
            $this->model->lockLegalSettings($actor['branch_id']);
            [$case] = $this->requireWriterCase($actor, $id);
            $orderId = null;
            $hearingId = null;
            $errors = [];
            if (($input['order_id'] ?? '') !== '' && ($input['order_id'] ?? null) !== null) {
                $orderId = self::id($input['order_id']);
                if ($orderId === null || $this->model->row(UniversityLegalModel::ORDERS, ['id' => $orderId, 'case_id' => $id]) === null) {
                    $errors['order_id'] = 'Choose an order of this case.';
                }
            }
            if (($input['hearing_id'] ?? '') !== '' && ($input['hearing_id'] ?? null) !== null) {
                $hearingId = self::id($input['hearing_id']);
                if ($hearingId === null || $this->model->row(UniversityLegalModel::L_HEARINGS, ['id' => $hearingId, 'case_id' => $id]) === null) {
                    $errors['hearing_id'] = 'Choose a hearing of this case.';
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            [$path, $enc] = $this->storeLegalFile($case, $up['content'], $up['ext']);
            $fid = $this->model->insert(UniversityLegalModel::L_FILES, ['case_id' => $id, 'order_id' => $orderId, 'hearing_id' => $hearingId, 'kind' => $kind, 'title' => $title,
                'file_path' => $path, 'file_name' => $up['name'], 'mime_type' => $up['mime'], 'size_bytes' => $up['size'], 'sha256' => hash('sha256', $up['content']),
                'is_encrypted' => $enc, 'uploaded_by' => (int) $actor['id'], 'uploaded_by_type' => self::legalActorType($actor), 'created_at' => ($this->now)()]);
            $this->legalEvent($actor, $id, 'file_added', $title);

            return $fid;
        });
        $this->log($actor, 'CREATE', $fid, [], ['case_id' => $id, 'title' => $title], 'Legal case file uploaded');

        return $this->get($actor, $id);
    }

    public function file(array $actor, int $id, int $fileId): array
    {
        $this->assertLegalReady($actor);
        $this->requireLegalCase($actor, $id);
        $f = $this->model->row(UniversityLegalModel::L_FILES, ['id' => $fileId, 'case_id' => $id]);
        if ($f === null) {
            throw UniversityException::notFound('File not found.');
        }

        return ['content' => $this->readLegalFile($f), 'name' => $f['file_name'], 'mime' => $f['mime_type']];
    }

    /** Case summary PDF — anyone who sees the case (fees only for the office and the competent authority). */
    public function summaryPdf(array $actor, int $id): array
    {
        $d = $this->get($actor, $id);
        $h = static fn ($v) => self::h($v);
        $html = '<table><tr><th style="width:28%">Internal number</th><td>' . $h($d['case_no']) . '</td></tr><tr><th>Court</th><td>' . $h($d['court']) . '</td></tr>'
            . '<tr><th>Case</th><td>' . $h($d['court_number'] ?? $d['case_type'] . ' (number awaited)') . '</td></tr><tr><th>Cause title</th><td>' . $h($d['title']) . '</td></tr>'
            . '<tr><th>University is</th><td>' . $h(str_replace('_', ' ', $d['university_role'])) . '</td></tr><tr><th>Subject</th><td>' . $h($d['subject']) . '</td></tr>'
            . '<tr><th>Department / nodal officer</th><td>' . $h($d['unit_name']) . ' / ' . $h($d['nodal_name'] ?? '-') . '</td></tr>'
            . '<tr><th>Status</th><td>' . $h($d['status']) . ($d['result_words'] ? ' (' . $h($d['result_words']) . ', ' . $h($d['disposed_on']) . ')' : '') . '</td></tr>'
            . '<tr><th>Next hearing</th><td>' . $h($d['next_hearing'] ?? '-') . '</td></tr>';
        if ($d['claim_amount'] !== null || $d['costs_claimed'] !== null) {
            $html .= '<tr><th>Money at stake</th><td>Claim ' . $h($d['claim_amount'] ?? '0.00') . ', costs ' . $h($d['costs_claimed'] ?? '0.00') . ' (' . $h($d['claim_direction']) . ')</td></tr>';
        }
        $html .= '</table>';
        if ($d['relief_claimed']) {
            $html .= '<h3>Relief claimed</h3><p>' . self::nl($d['relief_claimed']) . '</p>';
        }
        $html .= '<h3>Parties</h3><table><tr><th>Side</th><th>Name</th></tr>';
        foreach ($d['parties'] as $p) {
            $html .= '<tr><td>' . $h($p['side']) . '</td><td>' . $h($p['name']) . '</td></tr>';
        }
        $html .= '</table><h3>Hearings</h3><table><tr><th>Date</th><th>Stage</th><th>Outcome</th><th>Proceedings</th><th>Next date</th></tr>';
        foreach ($d['hearings'] as $x) {
            $html .= '<tr><td>' . $h($x['hearing_date']) . '</td><td>' . $h($x['stage']) . '</td><td>' . $h($x['outcome'] ?? 'listed') . '</td><td>' . self::nl($x['proceedings']) . '</td><td>'
                . $h($x['next_date']) . '</td></tr>';
        }
        $html .= '</table><h3>Orders</h3><table><tr><th>Date</th><th>Kind</th><th>Summary</th><th>Comply by</th></tr>';
        foreach ($d['orders'] as $o) {
            $html .= '<tr><td>' . $h($o['order_date']) . '</td><td>' . $h($o['kind']) . '</td><td>' . self::nl($o['summary']) . '</td><td>' . $h($o['compliance_due']) . '</td></tr>';
        }
        $html .= '</table><h3>Tasks</h3><table><tr><th>Due</th><th>Task</th><th>Responsible</th><th>Status</th></tr>';
        foreach ($d['tasks'] as $t) {
            $html .= '<tr><td>' . $h($t['due_on']) . '</td><td>' . $h($t['title']) . '</td><td>' . $h($t['responsible_name']) . '</td><td>' . $h($t['status'] . ($t['overdue'] ? ' (overdue)' : ''))
                . '</td></tr>';
        }
        $html .= '</table>';
        if (isset($d['fees'])) {
            $html .= '<h3>Advocate fees</h3><table><tr><th>Date</th><th>Advocate</th><th>Kind</th><th class="right">Amount</th><th>Bill</th></tr>';
            foreach ($d['fees'] as $f) {
                $html .= '<tr><td>' . $h($f['fee_date']) . '</td><td>' . $h($f['advocate_name']) . '</td><td>' . $h($f['kind']) . '</td><td class="right">' . $h($f['amount']) . '</td><td>'
                    . $h($f['bill_no'] === null ? '-' : $f['bill_no'] . ' (' . $f['bill_status'] . ', ' . $f['payment_status'] . ')') . '</td></tr>';
            }
            $html .= '</table>';
        }
        $html .= '<p class="muted">Generated on ' . $h(($this->now)()) . '.' . ($d['is_sensitive'] ? ' Sensitive case: do not circulate.' : '') . '</p>';

        return $this->renderPdf($actor['branch_id'], 'legal-case-' . $d['case_no'], 'Legal case summary', $html);
    }
}
