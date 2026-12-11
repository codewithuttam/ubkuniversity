<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';
require_once __DIR__ . '/UniversityResearchGrantService.php';

/**
 * M13 reports (design section F) and the NAAC criterion 3 figures with the
 * records behind each one (M13-Q10). Read-only. The research cell and the
 * finance office see everything; others see the projects of their units and
 * their own.
 */
class UniversityResearchReportService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit = null;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityResearch';
    }

    /** Counts for the research cell's dashboard. */
    public function dashboard(array $actor): array
    {
        $this->assertRshReady($actor);
        $b = $actor['branch_id'];
        $s = $this->rshSettings($b);
        $scope = $this->listScope($actor);
        $projects = $this->model->projects($b, $scope);
        $active = array_filter($projects, static fn ($p) => $p['status'] === 'active');
        $ending = (new DateTime(($this->today)()))->modify('+' . (int) $s['ending_alert_days'] . ' days')->format('Y-m-d');

        return ['is_live' => (int) $s['is_live'] === 1, 'projects_active' => count($active), 'projects_closed' => count($projects) - count($active),
            'projects_ending' => count(array_filter($active, static fn ($p) => $p['end_date'] <= $ending)), 'ucs_due' => count($this->ucDue($actor)),
            'proposals_in_pipeline' => count(array_filter($this->model->proposals($b, $scope), static fn ($p) => in_array($p['status'], ['draft', 'in_approval', 'forwarded'], true))),
            'engagements_ending' => count($this->engagementsEnding($actor, ['days' => 30])), 'ipr_renewals_due' => count($this->model->iprs($b, $scope + ['renewal_before' => $ending]))];
    }

    /** Project register with money totals. Filters: status, agency_id, org_unit_id. */
    public function register(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $f = $this->listScope($actor);
        if (in_array($filters['status'] ?? null, ['active', 'closed'], true)) {
            $f['status'] = $filters['status'];
        }
        foreach (['agency_id', 'org_unit_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        $control = $this->control();

        return array_map(static function ($p) use ($control, $actor) {
            $t = $control->position($actor['branch_id'], (int) $p['id'])['totals'];

            return ['id' => (int) $p['id'], 'code' => $p['code'], 'title' => $p['title'], 'agency_name' => $p['agency_name'], 'agency_type' => $p['agency_type'], 'unit_name' => $p['unit_name'],
                'pi_name' => $p['pi_name'], 'start_date' => $p['start_date'], 'end_date' => $p['end_date'], 'status' => $p['status'], 'sanctioned' => $p['sanctioned_amount'],
                'received' => self::rupees($t['received']), 'overhead' => self::rupees($t['overhead']), 'spent' => self::rupees($t['spent']), 'committed' => self::rupees($t['committed']),
                'funds_available' => self::rupees($t['funds_available'])];
        }, $this->model->projects($actor['branch_id'], $f));
    }

    /** Active projects whose UC for an ended financial year (April-March) is not approved: the year end and the date it is due. */
    public function ucDue(array $actor): array
    {
        $this->assertRshReady($actor);
        $b = $actor['branch_id'];
        $months = (int) $this->rshSettings($b)['uc_due_months'];
        $today = ($this->today)();
        $out = [];
        foreach ($this->model->projects($b, $this->listScope($actor) + ['status' => 'active']) as $p) {
            $approved = $this->model->rows(UniversityResearchModel::UCS, ['project_id' => (int) $p['id'], 'status' => 'approved']);
            $covered = $approved === [] ? null : max(array_column($approved, 'period_to'));
            $y = (int) substr((string) $p['start_date'], 0, 4) + ((int) substr((string) $p['start_date'], 5, 2) >= 4 ? 1 : 0);
            for (; ; $y++) {
                $yearEnd = $y . '-03-31';
                if ($yearEnd >= $today) {
                    break;
                }
                if ($covered !== null && $covered >= $yearEnd) {
                    continue;
                }
                $due = (new DateTime($yearEnd))->modify('+' . $months . ' months')->format('Y-m-d');
                $out[] = ['project_id' => (int) $p['id'], 'code' => $p['code'], 'title' => $p['title'], 'pi_name' => $p['pi_name'], 'year_end' => $yearEnd, 'due_on' => $due, 'overdue' => $due < $today];
            }
        }

        return $out;
    }

    /** {days?} active projects ending within the days (default the setting). */
    public function endingProjects(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $days = self::id($filters['days'] ?? null) ?? (int) $this->rshSettings($actor['branch_id'])['ending_alert_days'];
        $before = (new DateTime(($this->today)()))->modify('+' . min($days, 3650) . ' days')->format('Y-m-d');

        return array_map(static fn ($p) => ['id' => (int) $p['id'], 'code' => $p['code'], 'title' => $p['title'], 'pi_name' => $p['pi_name'], 'end_date' => $p['end_date']],
            $this->model->projects($actor['branch_id'], $this->listScope($actor) + ['ending_before' => $before]));
    }

    /** {days?: 30} active engagements ending within the days. */
    public function engagementsEnding(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $days = self::id($filters['days'] ?? null) ?? 30;
        $before = (new DateTime(($this->today)()))->modify('+' . min($days, 3650) . ' days')->format('Y-m-d');
        $f = ['ending_before' => $before];
        if (!$this->isCell($actor) && !$this->isFinance($actor)) {
            $f['project_ids'] = array_map(static fn ($p) => (int) $p['id'], $this->model->projects($actor['branch_id'], $this->listScope($actor)));
        }

        return array_map(static fn ($e) => ['id' => (int) $e['id'], 'engagement_no' => $e['engagement_no'], 'project_code' => $e['project_code'], 'person_name' => $e['person_name'], 'post' => $e['post'],
            'to_date' => $e['to_date']], $this->model->engagements($actor['branch_id'], $f));
    }

    /** {from, to} overhead and money received by project. Research cell or finance office. */
    public function overhead(array $actor, array $filters): array
    {
        $this->assertRshReady($actor);
        $this->assertOffice($actor);
        [$from, $to] = $this->period($filters);

        return ['from' => $from, 'to' => $to, 'projects' => array_map(static fn ($r) => ['project_id' => (int) $r['id'], 'code' => $r['code'], 'title' => $r['title'], 'received' => $r['received'],
            'overhead' => $r['overhead']], $this->model->overheadByProject($actor['branch_id'], $from, $to))];
    }

    /** {from, to} instalments received by agency type and unit. Research cell or finance office. */
    public function grants(array $actor, array $filters): array
    {
        $this->assertRshReady($actor);
        $this->assertOffice($actor);
        [$from, $to] = $this->period($filters);

        return ['from' => $from, 'to' => $to, 'rows' => array_map(static fn ($r) => ['agency_type' => $r['agency_type'], 'org_unit_id' => (int) $r['org_unit_id'], 'unit_name' => $r['unit_name'],
            'projects' => (int) $r['projects'], 'amount' => $r['amount']], $this->model->grantsByYear($actor['branch_id'], $from, $to))];
    }

    /** {from, to} consultancy revenue (GST excluded) by assignment. Research cell or finance office. */
    public function consultancyRevenue(array $actor, array $filters): array
    {
        $this->assertRshReady($actor);
        $this->assertOffice($actor);
        [$from, $to] = $this->period($filters);

        return ['from' => $from, 'to' => $to, 'rows' => array_map(static fn ($r) => ['consultancy_id' => (int) $r['id'], 'consultancy_no' => $r['consultancy_no'], 'title' => $r['title'],
            'client_name' => $r['client_name'], 'revenue' => $r['revenue']], $this->model->consultancyRevenue($actor['branch_id'], $from, $to))];
    }

    /** {from, to} verified outputs with their IDs, quartile and citations. Research cell. */
    public function publications(array $actor, array $filters): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        [$from, $to] = $this->period($filters);
        $rows = $this->model->verifiedOutputs($actor['branch_id'], $from, $to);
        $authors = $this->model->authorsOf(array_map(static fn ($o) => (int) $o['id'], $rows));

        return ['from' => $from, 'to' => $to, 'outputs' => array_map(static fn ($o) => ['id' => (int) $o['id'], 'output_kind' => $o['output_kind'], 'title' => $o['title'], 'venue' => $o['venue'],
            'published_on' => $o['published_on'], 'doi' => $o['doi'], 'is_ugc_care' => (int) $o['is_ugc_care'] === 1, 'is_scopus' => (int) $o['is_scopus'] === 1 || $o['scopus_eid'] !== null,
            'is_wos' => (int) $o['is_wos'] === 1 || $o['wos_id'] !== null, 'scopus_eid' => $o['scopus_eid'], 'wos_id' => $o['wos_id'], 'quartile' => $o['quartile'],
            'citations' => $o['citations'] === null ? null : (int) $o['citations'], 'staff_authors' => array_values(array_filter(array_map(static fn ($a) => $a['staff_id'] === null ? null : trim((string) $a['staff_name']),
                $authors[(int) $o['id']] ?? [])))], $rows)];
    }

    /**
     * NAAC criterion 3 figures for {from, to} with the records behind each (M13-Q10): grants received (government / non-government), projects sanctioned,
     * publications per teacher (journal papers, UGC-CARE, Scopus, WoS), books and chapters, conference papers, patents published and granted, consultancy
     * revenue, recognised research centres. Research cell.
     */
    public function naac(array $actor, array $filters): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $b = $actor['branch_id'];
        [$from, $to] = $this->period($filters);
        $govt = ['central_govt', 'state_govt'];
        $grants = ['government' => 0, 'non_government' => 0];
        $grantRecords = [];
        foreach ($this->model->db->select('rc.id, rc.project_id, fp.code, rc.amount, rc.received_on, a.agency_type, a.name AS agency_name')->from(UniversityResearchModel::RECEIPTS . ' rc')
            ->join(UniversityResearchModel::PROJECTS . ' r', 'r.project_id = rc.project_id')->join(UniversityResearchModel::FIN_PROJECTS . ' fp', 'fp.id = rc.project_id')
            ->join(UniversityResearchModel::AGENCIES . ' a', 'a.id = r.agency_id')->where('fp.fk_branchID', $b)->where('rc.status', 'posted')->where('rc.receipt_kind', 'instalment')
            ->where('rc.received_on >=', $from)->where('rc.received_on <=', $to)->order_by('rc.received_on', 'ASC')->get()->result_array() as $r) {
            $k = in_array($r['agency_type'], $govt, true) ? 'government' : 'non_government';
            $grants[$k] += self::dbPaise($r['amount']);
            $grantRecords[] = ['receipt_id' => (int) $r['id'], 'project_id' => (int) $r['project_id'], 'code' => $r['code'], 'agency_name' => $r['agency_name'], 'class' => $k,
                'received_on' => $r['received_on'], 'amount' => $r['amount']];
        }
        $sanctioned = array_values(array_map(static fn ($p) => ['project_id' => (int) $p['id'], 'code' => $p['code'], 'title' => $p['title'], 'agency_name' => $p['agency_name'],
            'sanction_date' => $p['sanction_date'], 'sanctioned_amount' => $p['sanctioned_amount']], array_filter($this->model->projects($b, []),
            static fn ($p) => $p['sanction_date'] !== null && $p['sanction_date'] >= $from && $p['sanction_date'] <= $to)));
        $outputs = $this->model->verifiedOutputs($b, $from, $to);
        $pick = static fn (callable $test) => array_values(array_map(static fn ($o) => ['id' => (int) $o['id'], 'title' => $o['title'], 'venue' => $o['venue'], 'published_on' => $o['published_on'],
            'doi' => $o['doi']], array_filter($outputs, $test)));
        $journal = $pick(static fn ($o) => $o['output_kind'] === 'journal_paper');
        $care = $pick(static fn ($o) => $o['output_kind'] === 'journal_paper' && ((int) $o['is_ugc_care'] === 1 || $o['care_group'] !== null));
        $scopus = $pick(static fn ($o) => $o['output_kind'] === 'journal_paper' && ((int) $o['is_scopus'] === 1 || $o['scopus_eid'] !== null));
        $wos = $pick(static fn ($o) => $o['output_kind'] === 'journal_paper' && ((int) $o['is_wos'] === 1 || $o['wos_id'] !== null));
        $books = $pick(static fn ($o) => in_array($o['output_kind'], ['book', 'chapter', 'edited_book'], true));
        $conference = $pick(static fn ($o) => $o['output_kind'] === 'conference_paper');
        $iprs = $this->model->iprs($b, []);
        $published = array_values(array_map(static fn ($i) => ['ipr_id' => (int) $i['id'], 'title' => $i['title'], 'application_no' => $i['application_no'], 'date' => $i['publication_date']],
            array_filter($iprs, static fn ($i) => $i['kind'] === 'patent' && $i['publication_date'] !== null && $i['publication_date'] >= $from && $i['publication_date'] <= $to)));
        $granted = array_values(array_map(static fn ($i) => ['ipr_id' => (int) $i['id'], 'title' => $i['title'], 'grant_no' => $i['grant_no'], 'date' => $i['grant_date']],
            array_filter($iprs, static fn ($i) => $i['kind'] === 'patent' && $i['grant_date'] !== null && $i['grant_date'] >= $from && $i['grant_date'] <= $to)));
        $consultancy = $this->model->consultancyRevenue($b, $from, $to);
        $teachers = $this->model->teachingStaffCount($b);
        $centres = array_values(array_filter($this->model->db->select('c.org_unit_id, u.name, c.recognised_by, c.recognition_no, c.valid_to')->from(UniversityResearchModel::CENTRES . ' c')
            ->join('uni_org_units u', 'u.id = c.org_unit_id')->where('c.fk_branchID', $b)->get()->result_array(),
            static fn ($c) => $c['recognised_by'] !== null && ($c['valid_to'] === null || $c['valid_to'] >= $from)));
        $per = static fn (int $n) => $teachers > 0 ? round($n / $teachers, 2) : null;

        return ['from' => $from, 'to' => $to, 'teachers' => $teachers,
            'metrics' => [
                'grants_government' => self::rupees($grants['government']), 'grants_non_government' => self::rupees($grants['non_government']), 'projects_sanctioned' => count($sanctioned),
                'journal_papers' => count($journal), 'journal_papers_per_teacher' => $per(count($journal)), 'ugc_care_papers' => count($care), 'scopus_papers' => count($scopus), 'wos_papers' => count($wos),
                'books_and_chapters' => count($books), 'books_and_chapters_per_teacher' => $per(count($books)), 'conference_papers' => count($conference),
                'patents_published' => count($published), 'patents_granted' => count($granted),
                'consultancy_revenue' => self::rupees(array_sum(array_map(static fn ($r) => self::dbPaise($r['revenue']), $consultancy))), 'research_centres_recognised' => count($centres)],
            'records' => ['grants' => $grantRecords, 'projects_sanctioned' => $sanctioned, 'journal_papers' => $journal, 'ugc_care_papers' => $care, 'scopus_papers' => $scopus, 'wos_papers' => $wos,
                'books_and_chapters' => $books, 'conference_papers' => $conference, 'patents_published' => $published, 'patents_granted' => $granted,
                'consultancy' => array_map(static fn ($r) => ['consultancy_id' => (int) $r['id'], 'consultancy_no' => $r['consultancy_no'], 'title' => $r['title'], 'revenue' => $r['revenue']], $consultancy),
                'research_centres' => array_map(static fn ($c) => ['org_unit_id' => (int) $c['org_unit_id'], 'name' => $c['name'], 'recognised_by' => $c['recognised_by'], 'recognition_no' => $c['recognition_no'],
                    'valid_to' => $c['valid_to']], $centres)]];
    }

    /** A person's research record (U11 profile, M13-Q10): projects, consultancy, IPR and verified outputs. The person, the research cell, or their unit's scope. */
    public function staffResearch(array $actor, int $staffId): array
    {
        $this->assertRshReady($actor);
        $b = $actor['branch_id'];
        $self = empty($actor['is_admin']) && (int) $actor['id'] === $staffId;
        $profile = $this->model->profile($b, $staffId);
        if (!$self && !$this->isCell($actor) && !$this->isFinance($actor) && ($profile === null || $profile['org_unit_id'] === null || !in_array((int) $profile['org_unit_id'], $this->rshUnits($actor), true))) {
            throw UniversityException::notFound('Staff member not found.');
        }
        $projects = [];
        foreach ($this->model->db->select('pp.role, pp.from_date, pp.to_date, fp.id, fp.code, fp.title, fp.status, fp.sanctioned_amount, fp.start_date, fp.end_date')
            ->from(UniversityResearchModel::PEOPLE . ' pp')->join(UniversityResearchModel::FIN_PROJECTS . ' fp', 'fp.id = pp.project_id')->where('pp.staff_id', $staffId)
            ->order_by('fp.start_date', 'DESC')->get()->result_array() as $r) {
            $projects[] = ['project_id' => (int) $r['id'], 'code' => $r['code'], 'title' => $r['title'], 'role' => $r['role'], 'status' => $r['status'], 'sanctioned_amount' => $r['sanctioned_amount'],
                'start_date' => $r['start_date'], 'end_date' => $r['end_date'], 'from_date' => $r['from_date'], 'to_date' => $r['to_date']];
        }
        $consultancy = array_map(static fn ($r) => ['consultancy_id' => (int) $r['id'], 'consultancy_no' => $r['consultancy_no'], 'title' => $r['title'], 'status' => $r['status'], 'share_pct' => $r['share_pct']],
            $this->model->db->select('c.id, c.consultancy_no, c.title, c.status, m.share_pct')->from(UniversityResearchModel::CONSULTANTS . ' m')
                ->join(UniversityResearchModel::CONSULTANCIES . ' c', 'c.id = m.consultancy_id')->where('m.staff_id', $staffId)->order_by('c.id', 'DESC')->get()->result_array());
        $iprs = array_map(static fn ($r) => ['ipr_id' => (int) $r['id'], 'kind' => $r['kind'], 'title' => $r['title'], 'status' => $r['status'], 'application_no' => $r['application_no'], 'share_pct' => $r['share_pct']],
            $this->model->db->select('i.id, i.kind, i.title, i.status, i.application_no, v.share_pct')->from(UniversityResearchModel::INVENTORS . ' v')
                ->join(UniversityResearchModel::IPRS . ' i', 'i.id = v.ipr_id')->where('v.staff_id', $staffId)->order_by('i.id', 'DESC')->get()->result_array());
        $outputs = array_map(static fn ($o) => ['id' => (int) $o['id'], 'output_kind' => $o['output_kind'], 'title' => $o['title'], 'published_on' => $o['published_on'], 'status' => $o['status']],
            $this->model->outputs($b, ['staff_id' => $staffId, 'status' => 'verified']));

        return ['staff_id' => $staffId, 'projects' => $projects, 'consultancy' => $consultancy, 'iprs' => $iprs, 'verified_outputs' => $outputs];
    }

    private function assertOffice(array $actor): void
    {
        if (!$this->isCell($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the research cell or the finance office can see this report.', 'FORBIDDEN');
        }
    }

    /** {from, to} (default: the current financial year, April to March). */
    private function period(array $filters): array
    {
        $today = ($this->today)();
        $y = (int) substr($today, 0, 4) - ((int) substr($today, 5, 2) < 4 ? 1 : 0);
        $errors = [];
        $from = $this->date($filters['from'] ?? ($y . '-04-01'), 'from', $errors, true, 'From');
        $to = $this->date($filters['to'] ?? (($y + 1) . '-03-31'), 'to', $errors, true, 'To');
        if ($from !== null && $to !== null && $to < $from) {
            $errors['to'] = 'To must be on or after from.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$from, $to];
    }
}
