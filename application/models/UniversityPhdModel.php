<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchModel.php';

/**
 * Tenant-DB access for PhD and research scholars (module U8; tenant
 * migration 20261211_025). Extends the M13 research model: fellowships paid
 * by the university run as M13 engagements, and the award writes U11a
 * outputs (uni_research_outputs). A scholar is 1:1 with a U3 academic record
 * (uni_student_academic) in a programme of level phd. uni_phd_events is
 * append-only (triggers).
 */
class UniversityPhdModel extends UniversityResearchModel
{
    public const PHD_SETTINGS = 'uni_phd_settings';
    public const SUPERVISORS = 'uni_phd_supervisors';
    public const SUPERVISOR_AREAS = 'uni_phd_supervisor_areas';
    public const DRCS = 'uni_phd_drcs';
    public const DRC_MEMBERS = 'uni_phd_drc_members';
    public const SCHOLARS = 'uni_phd_scholars';
    public const SUPERVISIONS = 'uni_phd_supervisions';
    public const RAC = 'uni_phd_rac_members';
    public const MEETINGS = 'uni_phd_meetings';
    public const MEETING_ITEMS = 'uni_phd_meeting_items';
    public const PHD_DOCS = 'uni_phd_documents';
    public const PHD_PROPOSALS = 'uni_phd_proposals';
    public const PROGRESS = 'uni_phd_progress_reports';
    public const REQUESTS = 'uni_phd_requests';
    public const SEMINARS = 'uni_phd_seminars';
    public const PLAGIARISM = 'uni_phd_plagiarism_checks';
    public const THESES = 'uni_phd_theses';
    public const EXAMINERS = 'uni_phd_examiners';
    public const PANEL = 'uni_phd_panel';
    public const VIVAS = 'uni_phd_vivas';
    public const AWARDS = 'uni_phd_awards';
    public const SCHEMES = 'uni_phd_fellowship_schemes';
    public const SCHEME_RATES = 'uni_phd_scheme_rates';
    public const FELLOWSHIPS = 'uni_phd_fellowships';
    public const FELLOWSHIP_EVENTS = 'uni_phd_fellowship_events';
    public const CONTINUATIONS = 'uni_phd_continuations';
    public const CLAIMS = 'uni_phd_contingency_claims';
    public const CLAIM_LINES = 'uni_phd_contingency_lines';
    public const EXAMINER_PAYS = 'uni_phd_examiner_pays';
    public const PHD_EVENTS = 'uni_phd_events';

    private const PHD_ALL = [self::PHD_SETTINGS, self::SUPERVISORS, self::SUPERVISOR_AREAS, self::DRCS, self::DRC_MEMBERS, self::SCHOLARS, self::SUPERVISIONS, self::RAC,
        self::MEETINGS, self::MEETING_ITEMS, self::PHD_DOCS, self::PHD_PROPOSALS, self::PROGRESS, self::REQUESTS, self::SEMINARS, self::PLAGIARISM, self::THESES, self::EXAMINERS,
        self::PANEL, self::VIVAS, self::AWARDS, self::SCHEMES, self::SCHEME_RATES, self::FELLOWSHIPS, self::FELLOWSHIP_EVENTS, self::CONTINUATIONS, self::CLAIMS, self::CLAIM_LINES,
        self::EXAMINER_PAYS, self::PHD_EVENTS];

    public function isPhdAvailable(): bool
    {
        if (!$this->isRshAvailable()) {
            return false;
        }
        foreach (array_merge(self::PHD_ALL, ['uni_student_academic', 'uni_programmes', 'univexam_results']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    /** Locks the branch's U8 settings row (created when missing); every U8 write calls this first. */
    public function lockPhdSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::PHD_SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->db->query('SELECT * FROM ' . self::PHD_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
    }

    public function phdSettings(int $branchId): ?array
    {
        return $this->row(self::PHD_SETTINGS, ['fk_branchID' => $branchId]);
    }

    /** Takes the next number of a sequence column (next_scholar_no ...) of the locked U8 settings row. */
    public function takePhdNumber(int $branchId, string $column): int
    {
        $row = $this->db->query('SELECT ' . $column . ' AS n FROM ' . self::PHD_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
        $this->db->query('UPDATE ' . self::PHD_SETTINGS . ' SET ' . $column . ' = ' . $column . ' + 1 WHERE fk_branchID = ?', [$branchId]);

        return (int) $row['n'];
    }

    // ---------------------------------------------------------------- U3 records

    private const ACADEMIC_SELECT = "a.id, a.fk_branchID, a.student_id, a.enrolment_no, a.programme_id, a.scheme_id, a.batch_academy_year_id, a.current_semester_no, a.status, a.created_at,
        p.code AS programme_code, p.name AS programme_name, p.level AS programme_level, p.mode AS programme_mode, p.org_unit_id AS programme_unit_id,
        st.admission_no, st.gender, TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name";

    public function academic(int $branchId, int $id): ?array
    {
        $row = $this->db->select(self::ACADEMIC_SELECT, false)->from('uni_student_academic a')->join('uni_programmes p', 'p.id = a.programme_id')->join('students st', 'st.id = a.student_id')
            ->where('a.fk_branchID', $branchId)->where('a.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function academicOfStudent(int $branchId, int $studentId): ?array
    {
        $row = $this->db->select(self::ACADEMIC_SELECT, false)->from('uni_student_academic a')->join('uni_programmes p', 'p.id = a.programme_id')->join('students st', 'st.id = a.student_id')
            ->where('a.fk_branchID', $branchId)->where('a.student_id', $studentId)->where('p.level', 'phd')->order_by('a.id', 'DESC')->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /** U3 records in PhD programmes that have no U8 scholar row yet. */
    public function notRegistered(int $branchId): array
    {
        return $this->db->select(self::ACADEMIC_SELECT, false)->from('uni_student_academic a')->join('uni_programmes p', 'p.id = a.programme_id')->join('students st', 'st.id = a.student_id')
            ->join(self::SCHOLARS . ' s', 's.student_academic_id = a.id', 'left')->where('a.fk_branchID', $branchId)->where('p.level', 'phd')->where('s.id IS NULL', null, false)
            ->where('a.status', 'active')->order_by('a.id', 'ASC')->limit(500)->get()->result_array();
    }

    /** Admission application converted into this student, when the Online Admission module made it. */
    public function admissionOfStudent(int $branchId, int $studentId): ?array
    {
        if (!$this->db->table_exists('admission_applications')) {
            return null;
        }
        $row = $this->db->select('id, application_no, merit_rank, converted_at')->where('fk_branchID', $branchId)->where('converted_student_id', $studentId)
            ->order_by('id', 'DESC')->limit(1)->get('admission_applications')->row_array();

        return $row ?: null;
    }

    public function admission(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, application_no, converted_student_id')->where('fk_branchID', $branchId)->where('id', $id)->get('admission_applications')->row_array();

        return $row ?: null;
    }

    /** Published, current U5c results of the record, by semester. */
    public function publishedResults(int $academicId): array
    {
        return $this->db->select('id, semester_no, result, percentage, cgpa, sgpa, published_at')->where('student_academic_id', $academicId)->where('status', 'published')
            ->where('current_flag', 1)->order_by('semester_no', 'ASC')->get('univexam_results')->result_array();
    }

    // ---------------------------------------------------------------- scholars

    private const SCHOLAR_SELECT = "s.*, TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name, st.admission_no, st.gender, a.enrolment_no, a.status AS academic_status,
        a.current_semester_no, p.code AS programme_code, p.name AS programme_name, u.name AS unit_name, u.code AS unit_code";

    private function scholarQuery(int $branchId): void
    {
        $this->db->select(self::SCHOLAR_SELECT, false)->from(self::SCHOLARS . ' s')->join('students st', 'st.id = s.student_id')->join('uni_student_academic a', 'a.id = s.student_academic_id')
            ->join('uni_programmes p', 'p.id = s.programme_id')->join('uni_org_units u', 'u.id = s.org_unit_id')->where('s.fk_branchID', $branchId);
    }

    public function scholar(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::SCHOLARS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->scholarQuery($branchId);
        $row = $this->db->where('s.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function scholarOfStudent(int $branchId, int $studentId): ?array
    {
        $this->scholarQuery($branchId);
        $row = $this->db->where('s.student_id', $studentId)->order_by('s.id', 'DESC')->limit(1)->get()->row_array();

        return $row ?: null;
    }

    public function scholarOfAcademic(int $academicId): ?array
    {
        return $this->row(self::SCHOLARS, ['student_academic_id' => $academicId]);
    }

    /**
     * Filters: stage, org_unit_id, mode, route, flagged, q, supervisor_id, ids (list), admitted_from / admitted_to;
     * unit_ids + staff_id (scope: units, or scholars the staff member supervises or sits on the RAC of).
     */
    public function scholars(int $branchId, array $f, string $today): array
    {
        // Run before the main query is started: the query builder holds one query at a time.
        $staffIds = array_key_exists('unit_ids', $f) && (int) ($f['staff_id'] ?? 0) > 0 ? $this->scholarIdsOfStaff($branchId, (int) $f['staff_id'], $today) : [];
        $this->scholarQuery($branchId);
        foreach (['stage', 'org_unit_id', 'mode', 'route'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('s.' . $k, $f[$k]);
            }
        }
        if (isset($f['flagged'])) {
            $this->db->where('s.flagged', (int) $f['flagged']);
        }
        if (isset($f['admitted_from'])) {
            $this->db->where('s.admission_date >=', $f['admitted_from']);
        }
        if (isset($f['admitted_to'])) {
            $this->db->where('s.admission_date <=', $f['admitted_to']);
        }
        if (isset($f['ids'])) {
            $ids = array_map('intval', $f['ids']);
            $this->db->where($ids === [] ? '1 = 0' : 's.id IN (' . implode(',', $ids) . ')', null, false);
        }
        if (isset($f['supervisor_id'])) {
            $this->db->where('EXISTS (SELECT 1 FROM ' . self::SUPERVISIONS . " v WHERE v.scholar_id = s.id AND v.status = 'active' AND v.supervisor_id = " . (int) $f['supervisor_id'] . ')', null, false);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('s.scholar_no', $f['q'])->or_like('st.firstname', $f['q'])->or_like('st.lastname', $f['q'])->or_like('a.enrolment_no', $f['q'])->or_like('s.title', $f['q'])->group_end();
        }
        if (array_key_exists('unit_ids', $f)) {
            $units = array_map('intval', $f['unit_ids']);
            $parts = [];
            if ($units !== []) {
                $parts[] = 's.org_unit_id IN (' . implode(',', $units) . ')';
            }
            if ($staffIds !== []) {
                $parts[] = 's.id IN (' . implode(',', $staffIds) . ')';
            }
            $this->db->where($parts === [] ? '1 = 0' : '(' . implode(' OR ', $parts) . ')', null, false);
        }

        return $this->db->order_by('s.id', 'DESC')->limit(1000)->get()->result_array();
    }

    /** Scholars the staff member supervises (active or proposed) or sits on the RAC of today. @return list<int> */
    public function scholarIdsOfStaff(int $branchId, int $staffId, string $today, bool $supervisorsOnly = false): array
    {
        $ids = array_column($this->db->select('v.scholar_id')->from(self::SUPERVISIONS . ' v')->join(self::SUPERVISORS . ' p', 'p.id = v.supervisor_id')
            ->where('p.staff_id', $staffId)->where('v.fk_branchID', $branchId)->where_in('v.status', ['active', 'in_approval'])->get()->result_array(), 'scholar_id');
        if (!$supervisorsOnly) {
            $ids = array_merge($ids, array_column($this->db->select('r.scholar_id')->from(self::RAC . ' r')->join(self::SCHOLARS . ' s', 's.id = r.scholar_id')
                ->where('s.fk_branchID', $branchId)->where('r.staff_id', $staffId)->where('r.from_date <=', $today)
                ->group_start()->where('r.to_date IS NULL', null, false)->or_where('r.to_date >=', $today)->group_end()->get()->result_array(), 'scholar_id'));
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Active supervisions of a scholar with the supervisor's name, staff id and kind. */
    public function supervisionsOf(int $scholarId, array $statuses = ['active']): array
    {
        return $this->db->select("v.*, p.kind, p.staff_id, p.org_unit_id AS supervisor_unit_id, IF(p.kind = 'staff', TRIM(CONCAT(IFNULL(sf.name,''), ' ', IFNULL(sf.surname,''))), p.name) AS supervisor_name,
            p.institution", false)->from(self::SUPERVISIONS . ' v')->join(self::SUPERVISORS . ' p', 'p.id = v.supervisor_id')->join('staff sf', 'sf.id = p.staff_id', 'left')
            ->where('v.scholar_id', $scholarId)->where_in('v.status', $statuses)->order_by("FIELD(v.role, 'supervisor', 'co_supervisor')", '', false)->order_by('v.id', 'ASC')->get()->result_array();
    }

    /** Staff ids of the current supervisor and co-supervisors (staff only) of the scholars; for approver type project_pi. @return list<int> */
    public function supervisorStaffIds(array $scholarIds): array
    {
        if ($scholarIds === []) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_column($this->db->select('p.staff_id')->from(self::SUPERVISIONS . ' v')->join(self::SUPERVISORS . ' p', 'p.id = v.supervisor_id')
            ->where_in('v.scholar_id', $scholarIds)->where('v.status', 'active')->where('p.staff_id IS NOT NULL', null, false)->get()->result_array(), 'staff_id'))));
    }

    public function supervisionList(int $branchId, array $f): array
    {
        $this->db->select("v.*, s.scholar_no, p.kind, p.staff_id, IF(p.kind = 'staff', TRIM(CONCAT(IFNULL(sf.name,''), ' ', IFNULL(sf.surname,''))), p.name) AS supervisor_name", false)
            ->from(self::SUPERVISIONS . ' v')->join(self::SCHOLARS . ' s', 's.id = v.scholar_id')->join(self::SUPERVISORS . ' p', 'p.id = v.supervisor_id')->join('staff sf', 'sf.id = p.staff_id', 'left')
            ->where('v.fk_branchID', $branchId);
        foreach (['scholar_id', 'supervisor_id', 'status', 'role'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('v.' . $k, $f[$k]);
            }
        }
        if (isset($f['scholar_ids'])) {
            $ids = array_map('intval', $f['scholar_ids']);
            $this->db->where($ids === [] ? '1 = 0' : 'v.scholar_id IN (' . implode(',', $ids) . ')', null, false);
        }

        return $this->db->order_by('v.id', 'DESC')->limit(1000)->get()->result_array();
    }

    // ---------------------------------------------------------------- supervisors

    private const SUPERVISOR_SELECT = "p.*, IF(p.kind = 'staff', TRIM(CONCAT(IFNULL(sf.name,''), ' ', IFNULL(sf.surname,''))), p.name) AS display_name, fp.academic_stage,
        fp.highest_qualification, fp.phd_awarded_on, fp.status AS profile_status, fp.retirement_date, u.name AS unit_name,
        (SELECT COUNT(*) FROM uni_phd_supervisions v WHERE v.supervisor_id = p.id AND v.role = 'supervisor' AND v.status IN ('active','in_approval')) AS main_load,
        (SELECT COUNT(*) FROM uni_phd_supervisions v WHERE v.supervisor_id = p.id AND v.role = 'co_supervisor' AND v.status IN ('active','in_approval')) AS co_load";

    private function supervisorQuery(int $branchId): void
    {
        $this->db->select(self::SUPERVISOR_SELECT, false)->from(self::SUPERVISORS . ' p')->join('staff sf', 'sf.id = p.staff_id', 'left')
            ->join('uni_fac_profiles fp', 'fp.staff_id = p.staff_id', 'left')->join('uni_org_units u', 'u.id = p.org_unit_id', 'left')->where('p.fk_branchID', $branchId);
    }

    public function supervisor(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::SUPERVISORS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->supervisorQuery($branchId);
        $row = $this->db->where('p.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: status, kind, org_unit_id, staff_id, q. */
    public function supervisors(int $branchId, array $f): array
    {
        $this->supervisorQuery($branchId);
        foreach (['status', 'kind', 'org_unit_id', 'staff_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('p.' . $k, $f[$k]);
            }
        }
        if (isset($f['org_unit_ids'])) {
            $ids = array_map('intval', $f['org_unit_ids']);
            $this->db->where($ids === [] ? '1 = 0' : 'p.org_unit_id IN (' . implode(',', $ids) . ')', null, false);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('p.name', $f['q'])->or_like('sf.name', $f['q'])->or_like('sf.surname', $f['q'])->group_end();
        }

        return $this->db->order_by('p.id', 'ASC')->get()->result_array();
    }

    public function areasOf(array $supervisorIds): array
    {
        $out = [];
        foreach ($this->rowsIn(self::SUPERVISOR_AREAS, 'supervisor_id', $supervisorIds, 'area ASC') as $r) {
            $out[(int) $r['supervisor_id']][] = $r['area'];
        }

        return $out;
    }

    public function replaceAreas(int $supervisorId, array $areas): void
    {
        $this->db->where('supervisor_id', $supervisorId)->delete(self::SUPERVISOR_AREAS);
        foreach ($areas as $a) {
            $this->db->insert(self::SUPERVISOR_AREAS, ['supervisor_id' => $supervisorId, 'area' => $a]);
        }
    }

    /** Verified U11a / M13 journal papers of a staff member (UGC supervisor eligibility shown, not enforced). */
    public function verifiedPaperCount(int $staffId): int
    {
        return (int) $this->db->from(self::OUTPUTS . ' o')->join(self::AUTHORS . ' x', 'x.output_id = o.id')->where('x.staff_id', $staffId)->where('o.output_kind', 'journal_paper')
            ->where('o.status', 'verified')->count_all_results();
    }

    public function staffRow(int $branchId, int $staffId): ?array
    {
        $row = $this->db->select("s.id, TRIM(CONCAT(IFNULL(s.name,''), ' ', IFNULL(s.surname,''))) AS name, s.dob, fp.academic_stage, fp.org_unit_id, fp.status AS profile_status, fp.retirement_date", false)
            ->from('staff s')->join('uni_fac_profiles fp', 'fp.staff_id = s.id', 'left')->where('s.fk_branchID', $branchId)->where('s.id', $staffId)->get()->row_array();

        return $row ?: null;
    }

    // ---------------------------------------------------------------- committees

    public function drcs(int $branchId, array $f): array
    {
        $this->db->select('d.*, u.name AS unit_name, u.code AS unit_code')->from(self::DRCS . ' d')->join('uni_org_units u', 'u.id = d.org_unit_id')->where('d.fk_branchID', $branchId);
        foreach (['status', 'org_unit_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('d.' . $k, $f[$k]);
            }
        }

        return $this->db->order_by('d.id', 'DESC')->get()->result_array();
    }

    public function drcMembers(int $drcId, bool $currentOnly, string $today): array
    {
        $this->db->select("m.*, TRIM(CONCAT(IFNULL(sf.name,''), ' ', IFNULL(sf.surname,''))) AS staff_name", false)->from(self::DRC_MEMBERS . ' m')->join('staff sf', 'sf.id = m.staff_id', 'left')
            ->where('m.drc_id', $drcId);
        if ($currentOnly) {
            $this->db->group_start()->where('m.to_date IS NULL', null, false)->or_where('m.to_date >=', $today)->group_end();
        }

        return $this->db->order_by("FIELD(m.role, 'convener', 'member', 'external')", '', false)->order_by('m.id', 'ASC')->get()->result_array();
    }

    /** Staff ids of the current members (convener only when asked) of the department's active DRC. @return list<int> */
    public function drcStaff(int $branchId, int $unitId, string $today, bool $convenerOnly = false): array
    {
        $this->db->select('m.staff_id')->from(self::DRC_MEMBERS . ' m')->join(self::DRCS . ' d', 'd.id = m.drc_id')->where('d.fk_branchID', $branchId)->where('d.org_unit_id', $unitId)
            ->where('d.status', 'active')->where('m.staff_id IS NOT NULL', null, false)->where('m.from_date <=', $today)
            ->group_start()->where('m.to_date IS NULL', null, false)->or_where('m.to_date >=', $today)->group_end();
        if ($convenerOnly) {
            $this->db->where('m.role', 'convener');
        }

        return array_values(array_unique(array_map('intval', array_column($this->db->get()->result_array(), 'staff_id'))));
    }

    public function racMembers(int $scholarId, bool $currentOnly, string $today): array
    {
        $this->db->select("r.*, TRIM(CONCAT(IFNULL(sf.name,''), ' ', IFNULL(sf.surname,''))) AS staff_name", false)->from(self::RAC . ' r')->join('staff sf', 'sf.id = r.staff_id', 'left')
            ->where('r.scholar_id', $scholarId);
        if ($currentOnly) {
            $this->db->where('r.from_date <=', $today)->group_start()->where('r.to_date IS NULL', null, false)->or_where('r.to_date >=', $today)->group_end();
        }

        return $this->db->order_by("FIELD(r.role, 'chair', 'member', 'external')", '', false)->order_by('r.id', 'ASC')->get()->result_array();
    }

    public function meetings(int $branchId, array $f): array
    {
        $this->db->select('m.*, s.scholar_no, u.name AS unit_name')->from(self::MEETINGS . ' m')->join(self::SCHOLARS . ' s', 's.id = m.scholar_id', 'left')
            ->join(self::DRCS . ' d', 'd.id = m.drc_id', 'left')->join('uni_org_units u', 'u.id = d.org_unit_id', 'left')->where('m.fk_branchID', $branchId);
        foreach (['body', 'drc_id', 'scholar_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('m.' . $k, $f[$k]);
            }
        }
        if (isset($f['scholar_ids'])) {
            $ids = array_map('intval', $f['scholar_ids']);
            $this->db->where($ids === [] ? '1 = 0' : 'm.scholar_id IN (' . implode(',', $ids) . ')', null, false);
        }

        return $this->db->order_by('m.meeting_date', 'DESC')->order_by('m.id', 'DESC')->limit(500)->get()->result_array();
    }

    // ---------------------------------------------------------------- documents and history

    public function phdDocuments(string $ownerColumn, int $ownerId, bool $withConfidential): array
    {
        $this->db->where($ownerColumn, $ownerId);
        if (!$withConfidential) {
            $this->db->where('confidential', 0);
        }

        return $this->db->order_by('id', 'ASC')->get(self::PHD_DOCS)->result_array();
    }

    public function phdEvents(int $scholarId): array
    {
        return $this->db->where('scholar_id', $scholarId)->order_by('id', 'ASC')->get(self::PHD_EVENTS)->result_array();
    }

    // ---------------------------------------------------------------- work lists

    public function proposalList(int $branchId, array $f): array
    {
        return $this->listOf(self::PHD_PROPOSALS, $branchId, $f, ['scholar_id', 'status']);
    }

    public function progressList(int $branchId, array $f): array
    {
        return $this->listOf(self::PROGRESS, $branchId, $f, ['scholar_id', 'status', 'rating']);
    }

    public function requestList(int $branchId, array $f): array
    {
        return $this->listOf(self::REQUESTS, $branchId, $f, ['scholar_id', 'status', 'kind']);
    }

    public function thesisList(int $branchId, array $f): array
    {
        return $this->listOf(self::THESES, $branchId, $f, ['scholar_id', 'status', 'panel_status']);
    }

    public function claimList(int $branchId, array $f): array
    {
        return $this->listOf(self::CLAIMS, $branchId, $f, ['scholar_id', 'status', 'fellowship_id', 'fin_year']);
    }

    public function fellowshipList(int $branchId, array $f): array
    {
        $this->db->select('x.*, s.scholar_no, sc.code AS scheme_code, sc.name AS scheme_name, sc.payer, sc.project_id AS scheme_project_id, ' . self::NAME_OF_STUDENT, false)
            ->from(self::FELLOWSHIPS . ' x')->join(self::SCHOLARS . ' s', 's.id = x.scholar_id')->join('students st', 'st.id = s.student_id')
            ->join(self::SCHEMES . ' sc', 'sc.id = x.scheme_id')->where('x.fk_branchID', $branchId);
        foreach (['scholar_id', 'status', 'scheme_id', 'level'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('x.' . $k, $f[$k]);
            }
        }
        $this->scholarIdsFilter($f, 'x.scholar_id');

        return $this->db->order_by('x.id', 'DESC')->limit(1000)->get()->result_array();
    }

    private const NAME_OF_STUDENT = "TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name";

    private function listOf(string $table, int $branchId, array $f, array $keys): array
    {
        $this->db->select('x.*, s.scholar_no, ' . self::NAME_OF_STUDENT, false)->from($table . ' x')->join(self::SCHOLARS . ' s', 's.id = x.scholar_id')
            ->join('students st', 'st.id = s.student_id')->where('x.fk_branchID', $branchId);
        foreach ($keys as $k) {
            if (isset($f[$k])) {
                $this->db->where('x.' . $k, $f[$k]);
            }
        }
        $this->scholarIdsFilter($f, 'x.scholar_id');

        return $this->db->order_by('x.id', 'DESC')->limit(1000)->get()->result_array();
    }

    private function scholarIdsFilter(array $f, string $column): void
    {
        if (isset($f['scholar_ids'])) {
            $ids = array_map('intval', $f['scholar_ids']);
            $this->db->where($ids === [] ? '1 = 0' : $column . ' IN (' . implode(',', $ids) . ')', null, false);
        }
    }

    public function panelOf(int $thesisId): array
    {
        return $this->db->select('pn.*, e.name, e.designation, e.institution, e.country, e.is_foreign, e.email')->from(self::PANEL . ' pn')->join(self::EXAMINERS . ' e', 'e.id = pn.examiner_id')
            ->where('pn.thesis_id', $thesisId)->order_by("FIELD(pn.role, 'appointed', 'reserve', 'suggested', 'dropped')", '', false)->order_by('pn.preference', 'ASC')->order_by('pn.id', 'ASC')
            ->get()->result_array();
    }

    public function rateOfScheme(int $schemeId, string $date): ?array
    {
        $row = $this->db->where('scheme_id', $schemeId)->where('effective_from <=', $date)->order_by('effective_from', 'DESC')->limit(1)->get(self::SCHEME_RATES)->row_array();

        return $row ?: null;
    }

    /** Contingency already claimed (live claims) by the fellowship in a financial year, in rupees text. */
    public function contingencyClaimed(int $fellowshipId, string $finYear, int $exceptClaim = 0): string
    {
        $row = $this->db->select('COALESCE(SUM(total), 0) AS t', false)->where('fellowship_id', $fellowshipId)->where('fin_year', $finYear)->where('id <>', $exceptClaim)
            ->where_in('status', ['draft', 'submitted', 'in_approval', 'posted'])->get(self::CLAIMS)->row_array();

        return (string) $row['t'];
    }

    /** Examiner payments posted or in approval for the examiner in a financial year (TDS threshold, U8-Q11). */
    public function examinerPaidInYear(int $examinerId, string $from, string $to, int $exceptPay = 0): string
    {
        $row = $this->db->select('COALESCE(SUM(honorarium_thesis + honorarium_viva), 0) AS t', false)->where('examiner_id', $examinerId)->where('id <>', $exceptPay)
            ->where_in('status', ['in_approval', 'posted'])->where('created_at >=', $from . ' 00:00:00')->where('created_at <=', $to . ' 23:59:59')->get(self::EXAMINER_PAYS)->row_array();

        return (string) $row['t'];
    }

    public function engagement(int $id): ?array
    {
        return $this->row(self::ENGAGEMENTS, ['id' => $id]);
    }

    // ---------------------------------------------------------------- reports

    /** Main-supervisor load per supervisor (active and proposed). */
    public function supervisorLoads(int $branchId): array
    {
        $this->supervisorQuery($branchId);

        return $this->db->where('p.status', 'active')->order_by('p.org_unit_id', 'ASC')->order_by('p.id', 'ASC')->get()->result_array();
    }

    /** Scholars whose latest two rated progress reports are both not satisfactory. @return list<int> */
    public function twoUnsatisfactory(int $scholarId): bool
    {
        $rows = $this->db->select('rating')->where('scholar_id', $scholarId)->where('status', 'rated')->order_by('period_from', 'DESC')->limit(2)->get(self::PROGRESS)->result_array();

        return count($rows) === 2 && $rows[0]['rating'] === 'not_satisfactory' && $rows[1]['rating'] === 'not_satisfactory';
    }

    public function lastProgressTo(int $scholarId): ?string
    {
        $row = $this->db->select('MAX(period_to) AS d', false)->where('scholar_id', $scholarId)->where_in('status', ['submitted', 'reviewed', 'rated'])->get(self::PROGRESS)->row_array();

        return $row && $row['d'] !== null ? (string) $row['d'] : null;
    }

    /** Counts of awards and scholars for the NAAC / NIRF / AISHE figures. */
    public function awardsBetween(int $branchId, string $from, string $to): array
    {
        return $this->db->select('w.*, s.scholar_no, s.mode, s.org_unit_id, s.student_id, st.gender, st.category_id, ' . self::NAME_OF_STUDENT, false)->from(self::AWARDS . ' w')
            ->join(self::SCHOLARS . ' s', 's.id = w.scholar_id')->join('students st', 'st.id = s.student_id')->where('w.fk_branchID', $branchId)->where('w.status', 'approved')
            ->where('w.notification_date >=', $from)->where('w.notification_date <=', $to)->order_by('w.notification_date', 'ASC')->get()->result_array();
    }

    public function scholarsForFigures(int $branchId, string $from, string $to): array
    {
        return $this->db->select('s.id, s.scholar_no, s.mode, s.stage, s.admission_date, s.org_unit_id, st.gender, st.category_id, ' . self::NAME_OF_STUDENT, false)->from(self::SCHOLARS . ' s')
            ->join('students st', 'st.id = s.student_id')->where('s.fk_branchID', $branchId)->where('s.admission_date <=', $to)
            ->group_start()->where_not_in('s.stage', ['withdrawn', 'cancelled', 'awarded'])->or_where('s.stage_date >=', $from)->group_end()->order_by('s.id', 'ASC')->get()->result_array();
    }

    public function staffUsedByPhd(int $staffId): bool
    {
        foreach ([[self::SUPERVISORS, 'staff_id'], [self::DRC_MEMBERS, 'staff_id'], [self::RAC, 'staff_id']] as [$t, $c]) {
            if ($this->db->where($c, $staffId)->count_all_results($t) > 0) {
                return true;
            }
        }

        return false;
    }
}
