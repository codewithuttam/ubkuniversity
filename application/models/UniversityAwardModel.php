<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultyModel.php';

/**
 * Tenant-DB access for degrees, transcripts and convocation (module U6;
 * tenant migration 20261211_026). Reads U3 academic records, U5c results
 * and semester standing, U2 schemes and exit awards, U8 PhD awards, U7 fee
 * demands and the legacy library tables; writes only uni_awd_* rows and the
 * document number series (uni_number_series / uni_number_counters).
 * uni_awd_events is append-only (triggers).
 */
class UniversityAwardModel extends UniversityFacultyModel
{
    public const AWD_SETTINGS = 'uni_awd_settings';
    public const SECTIONS = 'uni_awd_clearance_sections';
    public const CLEARANCES = 'uni_awd_clearances';
    public const CLEARANCE_ITEMS = 'uni_awd_clearance_items';
    public const LISTS = 'uni_awd_lists';
    public const AWARDS = 'uni_awd_awards';
    public const DOCS = 'uni_awd_documents';
    public const REQUESTS = 'uni_awd_requests';
    public const REQUEST_FILES = 'uni_awd_request_files';
    public const WITHDRAWALS = 'uni_awd_withdrawals';
    public const CONVOCATIONS = 'uni_awd_convocations';
    public const CONVOCATION_LISTS = 'uni_awd_convocation_lists';
    public const REGISTRATIONS = 'uni_awd_registrations';
    public const MEDALS = 'uni_awd_medals';
    public const MEDAL_LISTS = 'uni_awd_medal_lists';
    public const MEDAL_WINNERS = 'uni_awd_medal_winners';
    public const NAD_BATCHES = 'uni_awd_nad_batches';
    public const NAD_ITEMS = 'uni_awd_nad_items';
    public const AWD_EVENTS = 'uni_awd_events';

    private const AWD_ALL = [self::AWD_SETTINGS, self::SECTIONS, self::CLEARANCES, self::CLEARANCE_ITEMS, self::LISTS, self::AWARDS, self::DOCS, self::REQUESTS, self::REQUEST_FILES,
        self::WITHDRAWALS, self::CONVOCATIONS, self::CONVOCATION_LISTS, self::REGISTRATIONS, self::MEDALS, self::MEDAL_LISTS, self::MEDAL_WINNERS, self::NAD_BATCHES, self::NAD_ITEMS,
        self::AWD_EVENTS];

    public function isAwardAvailable(): bool
    {
        foreach (array_merge(self::AWD_ALL, ['uni_org_units', 'uni_workflow_instances', 'uni_student_academic', 'univexam_semester_standing', 'uni_number_series']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    /** Locks the branch's U6 settings row (created when missing); every U6 write calls this first. */
    public function lockAwdSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::AWD_SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->db->query('SELECT * FROM ' . self::AWD_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
    }

    public function awdSettings(int $branchId): ?array
    {
        return $this->row(self::AWD_SETTINGS, ['fk_branchID' => $branchId]);
    }

    /** Takes the next number of a sequence column (next_list_no ...) of the U6 settings row. */
    public function takeAwdNumber(int $branchId, string $column): int
    {
        $this->db->query('INSERT IGNORE INTO ' . self::AWD_SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);
        $row = $this->db->query('SELECT ' . $column . ' AS n FROM ' . self::AWD_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
        $this->db->query('UPDATE ' . self::AWD_SETTINGS . ' SET ' . $column . ' = ' . $column . ' + 1 WHERE fk_branchID = ?', [$branchId]);

        return (int) $row['n'];
    }

    public function branchHeader(int $branchId): array
    {
        $row = $this->db->select('branch_name, location_name')->where('branch_id', $branchId)->limit(1)->get('branch')->row_array();

        return ['name' => (string) ($row['branch_name'] ?? ''), 'address' => (string) ($row['location_name'] ?? '')];
    }

    public function feetype(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, type, code')->where('id', $id)->group_start()->where('fk_branchID', $branchId)->or_where('fk_branchID IS NULL', null, false)->group_end()
            ->get('feetype')->row_array();

        return $row ?: null;
    }

    public function positionExists(string $code): bool
    {
        return $this->db->where('code', $code)->count_all_results('uni_positions') > 0;
    }

    // ---------------------------------------------------------------- number series (shared with U3 / U5c)

    public function numberSeries(int $branchId, string $key): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->get('uni_number_series')->row_array();

        return $row ?: null;
    }

    public function saveNumberSeries(int $branchId, string $key, array $data): void
    {
        if ($this->numberSeries($branchId, $key) === null) {
            $this->db->insert('uni_number_series', $data + ['fk_branchID' => $branchId, 'series_key' => $key]);

            return;
        }
        $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->update('uni_number_series', $data);
    }

    /** Next counter value for the scope; the row stays locked until commit. */
    public function nextCounter(int $seriesId, string $scopeKey): int
    {
        $this->db->query('INSERT IGNORE INTO uni_number_counters (series_id, scope_key, last_number) VALUES (?, ?, 0)', [$seriesId, $scopeKey]);
        $row = $this->db->query('SELECT last_number FROM uni_number_counters WHERE series_id = ? AND scope_key = ? FOR UPDATE', [$seriesId, $scopeKey])->row_array();
        $next = (int) ($row['last_number'] ?? 0) + 1;
        $this->db->query('UPDATE uni_number_counters SET last_number = ? WHERE series_id = ? AND scope_key = ?', [$next, $seriesId, $scopeKey]);

        return $next;
    }

    public function serialTaken(int $branchId, string $serial): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('serial_no', $serial)->count_all_results(self::DOCS) > 0;
    }

    // ---------------------------------------------------------------- U3 academic records

    private const ACADEMIC_SELECT = "a.id, a.fk_branchID, a.student_id, a.enrolment_no, a.abc_id, a.apaar_id, a.programme_id, a.scheme_id, a.batch_academy_year_id, a.entry_type,
        a.entry_semester_no, a.current_semester_no, a.nep_track, a.status, a.status_date, a.created_at, p.code AS programme_code, p.name AS programme_name, p.short_name AS programme_short_name,
        p.degree_name, p.level AS programme_level, p.org_unit_id, p.duration_semesters, p.max_duration_semesters, p.is_nep, sc.code AS scheme_code, sc.specialization,
        sc.min_credits_award, sc.regulation_id, u.name AS unit_name, ay.name AS batch_name, ay.start_date AS batch_start,
        st.firstname, st.lastname, st.father_name, st.mother_name, st.dob, st.gender, st.image AS photo, st.email, st.mobileno, st.admission_no";

    private function academicQuery(int $branchId): void
    {
        $this->db->select(self::ACADEMIC_SELECT, false)->from('uni_student_academic a')->join('uni_programmes p', 'p.id = a.programme_id')->join('uni_schemes sc', 'sc.id = a.scheme_id')
            ->join('uni_org_units u', 'u.id = p.org_unit_id')->join('students st', 'st.id = a.student_id')->join('academy_years ay', 'ay.id = a.batch_academy_year_id', 'left')
            ->where('a.fk_branchID', $branchId);
    }

    public function academic(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM uni_student_academic WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->academicQuery($branchId);
        $row = $this->db->where('a.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Every U3 record of the student (a student can have several over time), newest first. */
    public function academicsOfStudent(int $branchId, int $studentId): array
    {
        $this->academicQuery($branchId);

        return $this->db->where('a.student_id', $studentId)->order_by('a.id', 'DESC')->get()->result_array();
    }

    /** Filters: programme_id, status, ids, q (name / enrolment no). */
    public function academics(int $branchId, array $f, int $limit = 500): array
    {
        $this->academicQuery($branchId);
        foreach (['programme_id', 'status'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('a.' . $k, $f[$k]);
            }
        }
        if (isset($f['ids'])) {
            if ($f['ids'] === []) {
                return [];
            }
            $this->db->where_in('a.id', $f['ids']);
        }
        if (isset($f['unit_ids'])) {
            if ($f['unit_ids'] === []) {
                return [];
            }
            $this->db->where_in('p.org_unit_id', $f['unit_ids']);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('a.enrolment_no', $f['q'])->or_like("CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))", $f['q'], 'both', false)->group_end();
        }

        return $this->db->order_by('a.enrolment_no', 'ASC')->limit($limit)->get()->result_array();
    }

    public function exitAwards(int $schemeId): array
    {
        return $this->db->where('scheme_id', $schemeId)->order_by('after_semester_no', 'ASC')->get('uni_scheme_exit_awards')->result_array();
    }

    public function exitAward(int $id): ?array
    {
        return $this->row('uni_scheme_exit_awards', ['id' => $id]);
    }

    // ---------------------------------------------------------------- U5c results

    /** Semester standing rows of a record, with the current result's CGPA, percentage, division and publication date. */
    public function standings(int $academicId): array
    {
        return $this->db->select('ss.*, r.cgpa, r.percentage, r.division_id, r.published_at, r.version, r.regulation_id, d.name AS division_name', false)
            ->from('univexam_semester_standing ss')->join('univexam_results r', 'r.id = ss.result_id')->join('uni_regulation_divisions d', 'd.id = r.division_id', 'left')
            ->where('ss.student_academic_id', $academicId)->order_by('ss.semester_no', 'ASC')->get()->result_array();
    }

    /** Course entries of result versions with course code and title. */
    public function resultCourses(array $resultIds): array
    {
        if ($resultIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('rc.*, c.code AS course_code, c.title AS course_title', false)->from('univexam_result_courses rc')->join('uni_courses c', 'c.id = rc.course_id')
            ->where_in('rc.result_id', $resultIds)->order_by('rc.result_id', 'ASC')->order_by('c.code', 'ASC')->get()->result_array() as $row) {
            $out[(int) $row['result_id']][] = $row;
        }

        return $out;
    }

    public function creditTransfers(int $academicId): array
    {
        return $this->db->where('student_academic_id', $academicId)->where('status', 'approved')->order_by('id', 'ASC')->get('uni_credit_transfers')->result_array();
    }

    /** Withheld current results, open UFM cases and open revaluation / re-totalling items of the record. */
    public function pendingExamMatters(int $academicId): array
    {
        $withheld = (int) $this->db->where('student_academic_id', $academicId)->where('result', 'withheld')->count_all_results('univexam_semester_standing');
        $ufm = (int) $this->db->from('univexam_ufm_cases u')->join('univexam_form_courses fc', 'fc.id = u.form_course_id')->join('univexam_forms f', 'f.id = fc.form_id')
            ->where('f.student_academic_id', $academicId)->where_in('u.status', ['reported', 'hearing', 'in_approval'])->count_all_results();
        $recheck = (int) $this->db->from('univexam_recheck_items i')->join('univexam_recheck_applications ap', 'ap.id = i.application_id')->join('univexam_forms f', 'f.id = ap.form_id')
            ->where('f.student_academic_id', $academicId)->where_in('i.type', ['retotal', 'revaluation'])->where_in('i.status', ['pending', 'assigned', 'marked'])->count_all_results();

        return ['withheld' => $withheld, 'ufm' => $ufm, 'recheck' => $recheck];
    }

    public function gradeScale(int $regulationId): array
    {
        if (!$this->db->table_exists('uni_regulation_grades')) {
            return [];
        }

        return $this->db->where('regulation_id', $regulationId)->order_by('grade_point', 'DESC')->get('uni_regulation_grades')->result_array();
    }

    public function division(int $id): ?array
    {
        return $this->row('uni_regulation_divisions', ['id' => $id]);
    }

    // ---------------------------------------------------------------- dues

    /** Books not returned and library fines due of a student (legacy library). */
    public function libraryDues(int $studentId): array
    {
        if (!$this->db->table_exists('book_issues') || !$this->db->table_exists('libarary_members')) {
            return ['books' => 0, 'fine' => '0.00', 'available' => false];
        }
        $books = (int) $this->db->from('book_issues b')->join('libarary_members m', 'm.id = b.member_id')->where('m.member_type', 'student')->where('m.member_id', $studentId)
            ->where('b.is_returned', 0)->where('b.is_active', 'yes')->count_all_results();
        $fine = '0.00';
        if ($this->db->table_exists('libary_fine')) {
            $row = $this->db->select('COALESCE(SUM(f.due_amount), 0) AS due', false)->from('libary_fine f')->join('book_issues b', 'b.id = f.fk_bookIssed_id')
                ->join('libarary_members m', 'm.id = b.member_id')->where('m.member_type', 'student')->where('m.member_id', $studentId)->where('f.due_amount >', 0)->get()->row_array();
            $fine = number_format((float) ($row['due'] ?? 0), 2, '.', '');
        }

        return ['books' => $books, 'fine' => $fine, 'available' => true];
    }

    public function demand(int $id): ?array
    {
        return $this->row('uni_fee_demands', ['id' => $id]);
    }

    // ---------------------------------------------------------------- clearance

    public function sections(int $branchId, bool $activeOnly = false): array
    {
        $this->db->select('s.*, u.name AS unit_name, p.name AS position_name', false)->from(self::SECTIONS . ' s')->join('uni_org_units u', 'u.id = s.org_unit_id', 'left')
            ->join('uni_positions p', 'p.code = s.position_code', 'left')->where('s.fk_branchID', $branchId);
        if ($activeOnly) {
            $this->db->where('s.is_active', 1);
        }

        return $this->db->order_by('s.sort_order', 'ASC')->order_by('s.id', 'ASC')->get()->result_array();
    }

    public function clearanceItems(int $clearanceId): array
    {
        return $this->db->select('i.*, s.code AS section_code, s.name AS section_name, s.check_kind, s.position_code, s.sort_order, u.name AS unit_name', false)
            ->from(self::CLEARANCE_ITEMS . ' i')->join(self::SECTIONS . ' s', 's.id = i.section_id')->join('uni_org_units u', 'u.id = i.org_unit_id', 'left')
            ->where('i.clearance_id', $clearanceId)->order_by('s.sort_order', 'ASC')->order_by('s.id', 'ASC')->get()->result_array();
    }

    /** Filters: purpose, status, ids (academic), programme_id, unit_ids. */
    public function clearances(int $branchId, array $f, int $limit = 500): array
    {
        $this->db->select("c.*, a.enrolment_no, a.programme_id, p.code AS programme_code, p.org_unit_id, TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name,
            (SELECT COUNT(*) FROM " . self::CLEARANCE_ITEMS . " i WHERE i.clearance_id = c.id AND i.status <> 'cleared') AS open_items", false)
            ->from(self::CLEARANCES . ' c')->join('uni_student_academic a', 'a.id = c.student_academic_id')->join('uni_programmes p', 'p.id = a.programme_id')
            ->join('students st', 'st.id = a.student_id')->where('c.fk_branchID', $branchId);
        foreach (['purpose', 'status'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('c.' . $k, $f[$k]);
            }
        }
        if (isset($f['programme_id'])) {
            $this->db->where('a.programme_id', $f['programme_id']);
        }
        if (isset($f['ids'])) {
            if ($f['ids'] === []) {
                return [];
            }
            $this->db->where_in('c.student_academic_id', $f['ids']);
        }
        if (isset($f['unit_ids'])) {
            if ($f['unit_ids'] === []) {
                return [];
            }
            $this->db->where_in('p.org_unit_id', $f['unit_ids']);
        }

        return $this->db->order_by('c.id', 'DESC')->limit($limit)->get()->result_array();
    }

    /** Distinct (section, unit, position) of manual items in a status, to work out which a signer may act on. */
    public function manualItemPairs(int $branchId, string $status): array
    {
        return $this->db->select('DISTINCT i.section_id, i.org_unit_id, s.position_code', false)->from(self::CLEARANCE_ITEMS . ' i')->join(self::SECTIONS . ' s', 's.id = i.section_id')
            ->join(self::CLEARANCES . ' c', 'c.id = i.clearance_id')->where('c.fk_branchID', $branchId)->where('s.check_kind', 'manual')->where('i.status', $status)
            ->get()->result_array();
    }

    /** Pending manual items whose unit is one of the units (the signer's), with the student. */
    public function signerItems(int $branchId, array $pairs, string $status = 'pending'): array
    {
        if ($pairs === []) {
            return [];
        }
        $this->db->select("i.*, c.student_academic_id, c.purpose, s.code AS section_code, s.name AS section_name, s.position_code, a.enrolment_no, p.code AS programme_code,
            TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name", false)
            ->from(self::CLEARANCE_ITEMS . ' i')->join(self::CLEARANCES . ' c', 'c.id = i.clearance_id')->join(self::SECTIONS . ' s', 's.id = i.section_id')
            ->join('uni_student_academic a', 'a.id = c.student_academic_id')->join('uni_programmes p', 'p.id = a.programme_id')->join('students st', 'st.id = a.student_id')
            ->where('c.fk_branchID', $branchId)->where('s.check_kind', 'manual')->where('i.status', $status)->group_start();
        foreach ($pairs as [$sectionId, $unitId]) {
            $this->db->or_group_start()->where('i.section_id', $sectionId)->where('i.org_unit_id', $unitId)->group_end();
        }

        return $this->db->group_end()->order_by('a.enrolment_no', 'ASC')->limit(1000)->get()->result_array();
    }

    // ---------------------------------------------------------------- lists and awards

    public function lists(int $branchId, array $f): array
    {
        $this->db->select('l.*, (SELECT COUNT(*) FROM ' . self::AWARDS . ' w WHERE w.list_id = l.id) AS awards', false)->from(self::LISTS . ' l')->where('l.fk_branchID', $branchId);
        foreach (['status', 'kind'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('l.' . $k, $f[$k]);
            }
        }

        return $this->db->order_by('l.id', 'DESC')->limit(500)->get()->result_array();
    }

    private const AWARD_SELECT = "w.*, l.list_no, l.title AS list_title, l.kind AS list_kind, l.status AS list_status, l.notification_no, l.notification_date, a.enrolment_no, a.abc_id,
        a.apaar_id, a.status AS academic_status, a.batch_academy_year_id, p.code AS programme_code, p.name AS programme_name, p.level AS programme_level, p.org_unit_id, u.name AS unit_name,
        TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name, st.gender, st.dob, st.image AS photo";

    private function awardQuery(int $branchId): void
    {
        $this->db->select(self::AWARD_SELECT, false)->from(self::AWARDS . ' w')->join(self::LISTS . ' l', 'l.id = w.list_id')->join('uni_student_academic a', 'a.id = w.student_academic_id')
            ->join('uni_programmes p', 'p.id = w.programme_id')->join('uni_org_units u', 'u.id = p.org_unit_id')->join('students st', 'st.id = w.student_id')
            ->where('w.fk_branchID', $branchId);
    }

    public function award(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::AWARDS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->awardQuery($branchId);
        $row = $this->db->where('w.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: list_id, list_ids, status, student_academic_id, programme_id, award_level, result_changed, unit_ids, q, ids. */
    public function awards(int $branchId, array $f, int $limit = 1000): array
    {
        $this->awardQuery($branchId);
        foreach (['list_id', 'status', 'student_academic_id', 'programme_id', 'award_level', 'result_changed'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('w.' . $k, $f[$k]);
            }
        }
        foreach (['list_ids' => 'w.list_id', 'unit_ids' => 'p.org_unit_id', 'ids' => 'w.id'] as $k => $col) {
            if (isset($f[$k])) {
                if ($f[$k] === []) {
                    return [];
                }
                $this->db->where_in($col, $f[$k]);
            }
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('a.enrolment_no', $f['q'])->or_like('w.name_printed', $f['q'])->group_end();
        }

        return $this->db->order_by('p.code', 'ASC')->order_by('w.award_level', 'ASC')->order_by('w.name_printed', 'ASC')->limit($limit)->get()->result_array();
    }

    // ---------------------------------------------------------------- documents and requests

    public function documents(int $branchId, array $f, int $limit = 500): array
    {
        $this->db->select("d.id, d.fk_branchID, d.kind, d.student_academic_id, d.award_id, d.serial_no, d.paper_serial, d.copies, d.is_duplicate, d.replaces_id, d.superseded_by, d.status,
            d.prints, d.digital_copies, d.last_printed_at, d.issued_by, d.issued_at, d.status_changed_at, d.cancel_reason, a.enrolment_no, p.code AS programme_code, p.org_unit_id,
            TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name", false)
            ->from(self::DOCS . ' d')->join('uni_student_academic a', 'a.id = d.student_academic_id')->join('uni_programmes p', 'p.id = a.programme_id')
            ->join('students st', 'st.id = a.student_id')->where('d.fk_branchID', $branchId);
        foreach (['kind', 'status', 'student_academic_id', 'award_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('d.' . $k, $f[$k]);
            }
        }
        if (isset($f['ids'])) {
            if ($f['ids'] === []) {
                return [];
            }
            $this->db->where_in('d.id', $f['ids']);
        }

        return $this->db->order_by('d.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function document(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        return $this->row(self::DOCS, ['id' => $id, 'fk_branchID' => $branchId], $forUpdate);
    }

    public function validDocument(int $academicId, ?int $awardId, string $kind): ?array
    {
        $this->db->where('student_academic_id', $academicId)->where('kind', $kind)->where('status', 'valid');
        $awardId === null ? $this->db->where('award_id IS NULL', null, false) : $this->db->where('award_id', $awardId);
        $row = $this->db->order_by('id', 'DESC')->limit(1)->get(self::DOCS)->row_array();

        return $row ?: null;
    }

    public function documentByHash(string $hash): ?array
    {
        $row = $this->db->where('token_hash', $hash)->get(self::DOCS)->row_array();

        return $row ?: null;
    }

    public function requests(int $branchId, array $f, int $limit = 500): array
    {
        $this->db->select("r.*, a.enrolment_no, p.code AS programme_code, p.org_unit_id, TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name", false)
            ->from(self::REQUESTS . ' r')->join('uni_student_academic a', 'a.id = r.student_academic_id')->join('uni_programmes p', 'p.id = a.programme_id')
            ->join('students st', 'st.id = a.student_id')->where('r.fk_branchID', $branchId);
        foreach (['kind', 'status', 'student_academic_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('r.' . $k, $f[$k]);
            }
        }
        if (isset($f['ids'])) {
            if ($f['ids'] === []) {
                return [];
            }
            $this->db->where_in('r.student_academic_id', $f['ids']);
        }

        return $this->db->order_by('r.id', 'DESC')->limit($limit)->get()->result_array();
    }

    // ---------------------------------------------------------------- convocation and medals

    public function convocationListIds(int $convocationId): array
    {
        return array_map('intval', array_column($this->db->select('list_id')->where('convocation_id', $convocationId)->get(self::CONVOCATION_LISTS)->result_array(), 'list_id'));
    }

    /** Award ids that already received the degree through an earlier convocation or an absentia request. */
    public function degreeReceivedAwardIds(array $awardIds, int $exceptConvocationId): array
    {
        if ($awardIds === []) {
            return [];
        }
        $a = array_column($this->db->select('award_id')->where_in('award_id', $awardIds)->where('convocation_id <>', $exceptConvocationId)->where('status <>', 'cancelled')
            ->where('degree_status <>', 'pending')->get(self::REGISTRATIONS)->result_array(), 'award_id');
        $b = array_column($this->db->select('award_id')->where_in('award_id', $awardIds)->where('kind', 'absentia_degree')->where('status', 'issued')->get(self::REQUESTS)->result_array(), 'award_id');

        return array_values(array_unique(array_map('intval', array_merge($a, $b))));
    }

    public function registrations(int $convocationId, array $f = []): array
    {
        $this->db->select("g.*, w.name_printed, w.award_name, w.award_level, w.specialization, w.programme_id, w.cgpa, w.division_name, w.student_academic_id, a.enrolment_no,
            p.code AS programme_code, p.name AS programme_name, p.org_unit_id, u.name AS unit_name, u.parent_id AS unit_parent_id", false)
            ->from(self::REGISTRATIONS . ' g')->join(self::AWARDS . ' w', 'w.id = g.award_id')->join('uni_student_academic a', 'a.id = w.student_academic_id')
            ->join('uni_programmes p', 'p.id = w.programme_id')->join('uni_org_units u', 'u.id = p.org_unit_id')->where('g.convocation_id', $convocationId);
        foreach (['status', 'mode', 'award_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('g.' . $k, $f[$k]);
            }
        }
        if (!empty($f['live'])) {
            $this->db->where('g.status <>', 'cancelled');
        }

        return $this->db->order_by('u.name', 'ASC')->order_by('p.code', 'ASC')->order_by('w.award_level', 'ASC')->order_by('w.name_printed', 'ASC')->get()->result_array();
    }

    public function medalWinners(int $listId): array
    {
        return $this->db->select('mw.*, w.name_printed, w.programme_id, w.cgpa, w.student_academic_id, a.enrolment_no, p.code AS programme_code', false)->from(self::MEDAL_WINNERS . ' mw')
            ->join(self::AWARDS . ' w', 'w.id = mw.award_id')->join('uni_student_academic a', 'a.id = w.student_academic_id')->join('uni_programmes p', 'p.id = w.programme_id')
            ->where('mw.medal_list_id', $listId)->order_by('mw.removed', 'ASC')->order_by('mw.rank_no', 'ASC')->get()->result_array();
    }

    /** Best result of one course for each award's academic record (percentage, then grade point), for course medals. */
    public function courseScores(array $academicIds, int $courseId): array
    {
        if ($academicIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('ss.student_academic_id, MAX(rc.percentage) AS pct', false)->from('univexam_semester_standing ss')
            ->join('univexam_result_courses rc', 'rc.result_id = ss.result_id')->where_in('ss.student_academic_id', $academicIds)->where('rc.course_id', $courseId)->where('rc.passed', 1)
            ->group_by('ss.student_academic_id')->get()->result_array() as $r) {
            $out[(int) $r['student_academic_id']] = $r['pct'];
        }

        return $out;
    }

    public function nadItems(int $batchId): array
    {
        return $this->db->select('i.*, w.name_printed, w.award_name, w.award_level, w.cgpa, w.percentage, w.division_name, w.awarded_on, w.completed_on, w.specialization, w.student_academic_id,
            w.student_id, a.enrolment_no, a.abc_id, a.apaar_id, p.name AS programme_name, p.code AS programme_code, st.gender, st.dob, st.father_name, st.mother_name, d.serial_no', false)
            ->from(self::NAD_ITEMS . ' i')->join(self::AWARDS . ' w', 'w.id = i.award_id')->join('uni_student_academic a', 'a.id = w.student_academic_id')
            ->join('uni_programmes p', 'p.id = w.programme_id')->join('students st', 'st.id = w.student_id')->join(self::DOCS . ' d', 'd.id = i.document_id', 'left')
            ->where('i.batch_id', $batchId)->order_by('a.enrolment_no', 'ASC')->get()->result_array();
    }

    /** Award ids with a confirmed NAD item. */
    public function nadConfirmed(array $awardIds): array
    {
        if ($awardIds === []) {
            return [];
        }

        return array_map('intval', array_column($this->db->select('DISTINCT award_id', false)->where_in('award_id', $awardIds)->where('status', 'confirmed')->get(self::NAD_ITEMS)->result_array(), 'award_id'));
    }

    public function events(int $academicId, int $limit = 200): array
    {
        return $this->db->where('student_academic_id', $academicId)->order_by('id', 'DESC')->limit($limit)->get(self::AWD_EVENTS)->result_array();
    }
}
