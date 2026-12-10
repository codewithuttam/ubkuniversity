<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultyModel.php';

/**
 * Tenant-DB access for university recruitment (module U11b; tenant migration
 * 20261210_023). Extends the U11a faculty model: joining a selected candidate
 * creates the staff row, the payroll row and the U11a profile in the same
 * transaction. uni_rec_corrigenda is append-only (triggers).
 */
class UniversityRecruitmentModel extends UniversityFacultyModel
{
    public const REC_SETTINGS = 'uni_rec_settings';
    public const CATEGORIES = 'uni_rec_categories';
    public const POSTS = 'uni_rec_sanctioned_posts';
    public const POST_CHANGES = 'uni_rec_post_changes';
    public const ROSTERS = 'uni_rec_rosters';
    public const POINTS = 'uni_rec_roster_points';
    public const REQUISITIONS = 'uni_rec_requisitions';
    public const CRITERIA_SETS = 'uni_rec_criteria_sets';
    public const CRITERIA = 'uni_rec_criteria';
    public const SCHEMES = 'uni_rec_screening_schemes';
    public const SCHEME_ITEMS = 'uni_rec_screening_items';
    public const ADVERTS = 'uni_rec_adverts';
    public const LINES = 'uni_rec_advert_lines';
    public const SEATS = 'uni_rec_line_seats';
    public const FEES = 'uni_rec_advert_fees';
    public const CORRIGENDA = 'uni_rec_corrigenda';
    public const CANDIDATES = 'uni_rec_candidates';
    public const OTPS = 'uni_rec_otps';
    public const TOKENS = 'uni_rec_tokens';
    public const CAND_QUALIFICATIONS = 'uni_rec_cand_qualifications';
    public const CAND_EXPERIENCE = 'uni_rec_cand_experience';
    public const CAND_OUTPUTS = 'uni_rec_cand_outputs';
    public const CAND_DOCUMENTS = 'uni_rec_cand_documents';
    public const APPLICATIONS = 'uni_rec_applications';
    public const CHECKS = 'uni_rec_app_checks';
    public const OBJECTIONS = 'uni_rec_objections';
    public const PAYMENTS = 'uni_rec_payments';
    public const SCREENING_SCORES = 'uni_rec_screening_scores';
    public const MEMBERS = 'uni_rec_committee_members';
    public const INTERVIEW_SCORES = 'uni_rec_interview_scores';
    public const SELECTIONS = 'uni_rec_selections';
    public const MERIT = 'uni_rec_merit_entries';
    public const OFFERS = 'uni_rec_offers';

    private const REC_ALL = [self::REC_SETTINGS, self::CATEGORIES, self::POSTS, self::POST_CHANGES, self::ROSTERS, self::POINTS, self::REQUISITIONS, self::CRITERIA_SETS,
        self::CRITERIA, self::SCHEMES, self::SCHEME_ITEMS, self::ADVERTS, self::LINES, self::SEATS, self::FEES, self::CORRIGENDA, self::CANDIDATES, self::OTPS, self::TOKENS,
        self::CAND_QUALIFICATIONS, self::CAND_EXPERIENCE, self::CAND_OUTPUTS, self::CAND_DOCUMENTS, self::APPLICATIONS, self::CHECKS, self::OBJECTIONS, self::PAYMENTS,
        self::SCREENING_SCORES, self::MEMBERS, self::INTERVIEW_SCORES, self::SELECTIONS, self::MERIT, self::OFFERS];

    public function isRecAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach (array_merge(self::REC_ALL, ['uni_fin_postings']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    /** Locks the branch's recruitment settings row (created when missing); every U11b write calls this first. */
    public function lockRecSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::REC_SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->db->query('SELECT * FROM ' . self::REC_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
    }

    public function recSettings(int $branchId): ?array
    {
        return $this->row(self::REC_SETTINGS, ['fk_branchID' => $branchId]);
    }

    public function rowsIn(string $table, string $column, array $values, string $order = 'id ASC'): array
    {
        if ($values === []) {
            return [];
        }

        return $this->db->where_in($column, $values)->order_by($order, '', false)->get($table)->result_array();
    }

    public function designationName(int $branchId, int $id): ?string
    {
        $row = $this->db->select('designation')->where('id', $id)->where('fk_branchID', $branchId)->get('staff_designation')->row_array();

        return $row ? (string) $row['designation'] : null;
    }

    public function roleExists(int $roleId): bool
    {
        return $this->db->table_exists('roles') && $this->db->where('id', $roleId)->count_all_results('roles') > 0;
    }

    /** Active M5 posting rule in force on $date (the same lookup as UniversityFinanceModel::ruleFor). */
    public function postingRule(int $branchId, string $module, string $event, string $role, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('source_module', $module)->where('event', $event)->where('line_role', $role)
            ->where('status', 'active')->where('effective_from <=', $date)->order_by('effective_from', 'DESC')->limit(1)->get('uni_fin_posting_rules')->row_array();

        return $row ?: null;
    }

    /** MAX(column) + 1 within $where. */
    public function nextNumber(string $table, string $column, array $where): int
    {
        $row = $this->db->select('COALESCE(MAX(' . $column . '), 0) + 1 AS n', false)->where($where)->get($table)->row_array();

        return (int) $row['n'];
    }

    public function liveLineCount(int $advertId): int
    {
        return $this->db->where('advert_id', $advertId)->where_not_in('stage', ['closed', 'cancelled'])->count_all_results(self::LINES);
    }

    // ------------------------------------------------------------------ posts

    /** Posts with unit, designation and level names. Filters: org_unit_id, designation_id, status, unit_ids. */
    public function posts(int $branchId, array $f = []): array
    {
        $this->db->select('p.*, u.name AS unit_name, u.code AS unit_code, d.designation AS designation_name, l.code AS level_code', false)
            ->from(self::POSTS . ' p')->join('uni_org_units u', 'u.id = p.org_unit_id', 'inner')->join('staff_designation d', 'd.id = p.designation_id', 'left')
            ->join(self::LEVELS . ' l', 'l.id = p.level_id', 'left')->where('p.fk_branchID', $branchId);
        foreach (['org_unit_id', 'designation_id', 'status'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('p.' . $k, $f[$k]);
            }
        }
        if (isset($f['unit_ids'])) {
            $f['unit_ids'] === [] ? $this->db->where('1 = 0', null, false) : $this->db->where_in('p.org_unit_id', $f['unit_ids']);
        }

        return $this->db->order_by('u.name', 'ASC')->order_by('d.designation', 'ASC')->get()->result_array();
    }

    /** Active regular U11a profiles in a unit whose staff designation is $designationId. */
    public function filledCount(int $branchId, int $unitId, int $designationId): int
    {
        return (int) $this->db->query("SELECT COUNT(*) AS c FROM " . self::PROFILES . " p JOIN staff s ON s.id = p.staff_id
            WHERE p.fk_branchID = ? AND p.status = 'active' AND p.employment_type = 'regular' AND p.org_unit_id = ? AND s.designation = ?",
            [$branchId, $unitId, (string) $designationId])->row()->c;
    }

    /**
     * Posts of a sanction being recruited: requisitions in approval or approved (not yet advertised), plus live regular lines
     * (not closed or cancelled, advertisement not cancelled or rejected) less those who joined through them. $exceptRequisition / $exceptLine leave one out.
     */
    public function inProcessCount(int $postId, ?int $exceptRequisition = null, ?int $exceptLine = null): int
    {
        $req = (int) $this->db->query("SELECT COALESCE(SUM(posts_count), 0) AS c FROM " . self::REQUISITIONS . " WHERE post_id = ? AND engagement = 'regular'
            AND status IN ('in_approval','approved') AND id <> ?
            AND id NOT IN (SELECT l.requisition_id FROM " . self::LINES . " l JOIN " . self::ADVERTS . " v ON v.id = l.advert_id
                WHERE l.requisition_id IS NOT NULL AND l.stage NOT IN ('closed','cancelled') AND v.status NOT IN ('cancelled','rejected'))", [$postId, (int) $exceptRequisition])->row()->c;
        $lines = (int) $this->db->query("SELECT COALESCE(SUM(l.posts_count - (SELECT COUNT(*) FROM " . self::OFFERS . " o JOIN " . self::APPLICATIONS . " a ON a.id = o.application_id
                WHERE a.line_id = l.id AND o.status = 'joined')), 0) AS c
            FROM " . self::LINES . " l JOIN " . self::ADVERTS . " v ON v.id = l.advert_id
            WHERE l.post_id = ? AND l.engagement = 'regular' AND l.stage NOT IN ('closed','cancelled') AND v.status NOT IN ('cancelled','rejected') AND l.id <> ?",
            [$postId, (int) $exceptLine])->row()->c;

        return $req + $lines;
    }

    // ----------------------------------------------------------------- rosters

    public function rosters(int $branchId): array
    {
        return $this->db->select("r.*, d.designation AS designation_name, u.name AS unit_name,
                (SELECT COUNT(*) FROM " . self::POINTS . " p WHERE p.roster_id = r.id AND p.status = 'filled') AS filled_points,
                (SELECT COUNT(*) FROM " . self::POINTS . " p WHERE p.roster_id = r.id AND p.status = 'earmarked') AS earmarked_points,
                (SELECT COUNT(*) FROM " . self::POINTS . " p WHERE p.roster_id = r.id AND p.status = 'backlog') AS backlog_points", false)
            ->from(self::ROSTERS . ' r')->join('staff_designation d', 'd.id = r.designation_id', 'left')->join('uni_org_units u', 'u.id = r.org_unit_id', 'left')
            ->where('r.fk_branchID', $branchId)->order_by('d.designation', 'ASC')->order_by('r.roster_kind', 'DESC')->get()->result_array();
    }

    public function points(int $rosterId): array
    {
        return $this->db->select('p.*, c.code AS category_code, s.name AS staff_name, s.surname AS staff_surname, s.employee_id', false)->from(self::POINTS . ' p')
            ->join(self::CATEGORIES . ' c', 'c.id = p.category_id', 'left')->join('staff s', 's.id = p.staff_id', 'left')
            ->where('p.roster_id', $rosterId)->order_by('p.point_no', 'ASC')->get()->result_array();
    }

    /** The next $n usable points (backlog first, then open, each by point number), locked. */
    public function nextPoints(int $rosterId, int $n): array
    {
        return $this->db->query("SELECT * FROM " . self::POINTS . " WHERE roster_id = ? AND status IN ('backlog','open')
            ORDER BY (status = 'backlog') DESC, point_no ASC LIMIT " . max(0, $n) . " FOR UPDATE", [$rosterId])->result_array();
    }

    public function rosterFor(int $branchId, int $designationId, ?int $unitId, string $kind, bool $lock = false): ?array
    {
        $this->db->from(self::ROSTERS)->where('fk_branchID', $branchId)->where('designation_id', $designationId)->where('roster_kind', $kind);
        $unitId === null ? $this->db->where('org_unit_id IS NULL', null, false) : $this->db->where('org_unit_id', $unitId);
        $sql = $this->db->limit(1)->get_compiled_select();
        $row = $this->db->query($sql . ($lock ? ' FOR UPDATE' : ''))->row_array();

        return $row ?: null;
    }

    // ---------------------------------------------------------- requisitions

    public function requisitions(int $branchId, array $f = []): array
    {
        $this->db->select('r.*, u.name AS unit_name, d.designation AS designation_name', false)->from(self::REQUISITIONS . ' r')
            ->join('uni_org_units u', 'u.id = r.org_unit_id', 'inner')->join('staff_designation d', 'd.id = r.designation_id', 'left')->where('r.fk_branchID', $branchId);
        foreach (['status', 'org_unit_id', 'designation_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('r.' . $k, $f[$k]);
            }
        }
        if (isset($f['unit_ids'])) {
            $f['unit_ids'] === [] ? $this->db->where('r.created_by', (int) ($f['created_by'] ?? 0)) : $this->db->group_start()->where_in('r.org_unit_id', $f['unit_ids'])
                ->or_where('r.created_by', (int) ($f['created_by'] ?? 0))->group_end();
        }

        return $this->db->order_by('r.id', 'DESC')->get()->result_array();
    }

    // --------------------------------------------------------------- adverts

    public function adverts(int $branchId, array $f = []): array
    {
        $this->db->select('a.*, (SELECT COUNT(*) FROM ' . self::LINES . ' l WHERE l.advert_id = a.id) AS line_count', false)->from(self::ADVERTS . ' a')->where('a.fk_branchID', $branchId);
        if (isset($f['status'])) {
            $this->db->where('a.status', $f['status']);
        }

        return $this->db->order_by('a.id', 'DESC')->get()->result_array();
    }

    /** Lines of advertisements with unit, designation and level names (and the number of submitted applications). */
    public function lines(array $advertIds): array
    {
        if ($advertIds === []) {
            return [];
        }

        return $this->db->select("l.*, u.name AS unit_name, d.designation AS designation_name, lv.code AS level_code,
                (SELECT COUNT(*) FROM " . self::APPLICATIONS . " x WHERE x.line_id = l.id AND x.status NOT IN ('draft','withdrawn')) AS applications", false)
            ->from(self::LINES . ' l')->join('uni_org_units u', 'u.id = l.org_unit_id', 'inner')->join('staff_designation d', 'd.id = l.designation_id', 'left')
            ->join(self::LEVELS . ' lv', 'lv.id = l.level_id', 'left')->where_in('l.advert_id', $advertIds)->order_by('l.advert_id', 'ASC')->order_by('l.line_no', 'ASC')->get()->result_array();
    }

    public function seats(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }

        return $this->db->select('s.*, c.code AS category_code, c.name AS category_name, c.is_unreserved', false)->from(self::SEATS . ' s')
            ->join(self::CATEGORIES . ' c', 'c.id = s.category_id', 'inner')->where_in('s.line_id', $lineIds)->order_by('c.sort_order', 'ASC')->order_by('c.id', 'ASC')->get()->result_array();
    }

    public function fees(int $advertId): array
    {
        return $this->db->select('f.*, c.code AS category_code', false)->from(self::FEES . ' f')->join(self::CATEGORIES . ' c', 'c.id = f.category_id', 'inner')
            ->where('f.advert_id', $advertId)->order_by('c.sort_order', 'ASC')->get()->result_array();
    }

    /** Published advertisements open for applications at $now. */
    public function openAdverts(int $branchId, string $now): array
    {
        return $this->db->from(self::ADVERTS)->where('fk_branchID', $branchId)->where('status', 'published')->where('opens_on <=', substr($now, 0, 10))
            ->where('closes_at >', $now)->order_by('closes_at', 'ASC')->get()->result_array();
    }

    // ------------------------------------------------------------ applications

    /** Applications with candidate, line and category. Filters: line_id, advert_id, status, statuses, candidate_id, category_id. */
    public function applications(int $branchId, array $f = []): array
    {
        $this->db->select('a.*, c.name AS candidate_name, c.mobile, c.email, c.dob, c.gender, cat.code AS category_code, l.advert_id, l.line_no, l.designation_id, l.org_unit_id,
                d.designation AS designation_name, u.name AS unit_name', false)
            ->from(self::APPLICATIONS . ' a')->join(self::CANDIDATES . ' c', 'c.id = a.candidate_id', 'inner')->join(self::CATEGORIES . ' cat', 'cat.id = a.category_id', 'inner')
            ->join(self::LINES . ' l', 'l.id = a.line_id', 'inner')->join('staff_designation d', 'd.id = l.designation_id', 'left')->join('uni_org_units u', 'u.id = l.org_unit_id', 'inner')
            ->where('a.fk_branchID', $branchId);
        foreach (['line_id' => 'a.line_id', 'advert_id' => 'l.advert_id', 'status' => 'a.status', 'candidate_id' => 'a.candidate_id', 'category_id' => 'a.category_id'] as $k => $col) {
            if (isset($f[$k])) {
                $this->db->where($col, $f[$k]);
            }
        }
        if (isset($f['statuses'])) {
            $this->db->where_in('a.status', $f['statuses']);
        }
        if (isset($f['line_ids'])) {
            $f['line_ids'] === [] ? $this->db->where('1 = 0', null, false) : $this->db->where_in('a.line_id', $f['line_ids']);
        }

        return $this->db->order_by('a.id', 'ASC')->get()->result_array();
    }

    public function scoresOf(array $applicationIds): array
    {
        $out = [];
        foreach ($this->rowsIn(self::SCREENING_SCORES, 'application_id', $applicationIds, 'application_id ASC, id ASC') as $s) {
            $out[(int) $s['application_id']][$s['item_code']] = $s;
        }

        return $out;
    }

    public function interviewMarks(array $applicationIds): array
    {
        $out = [];
        foreach ($this->rowsIn(self::INTERVIEW_SCORES, 'application_id', $applicationIds, 'application_id ASC, id ASC') as $s) {
            $out[(int) $s['application_id']][] = $s;
        }

        return $out;
    }

    /** Lines on whose committee the staff member sits. */
    public function memberLineIds(int $staffId): array
    {
        return array_map('intval', array_column($this->db->select('DISTINCT line_id', false)->where('member_kind', 'staff')->where('staff_id', $staffId)
            ->get(self::MEMBERS)->result_array(), 'line_id'));
    }

    public function documentUsed(int $candidateId, int $documentId): bool
    {
        foreach ($this->db->select('snapshot')->where('candidate_id', $candidateId)->where('status <>', 'draft')->get(self::APPLICATIONS)->result_array() as $a) {
            $s = json_decode((string) $a['snapshot'], true);
            if (is_array($s) && in_array($documentId, array_map('intval', array_column($s['documents'] ?? [], 'id')), true)) {
                return true;
            }
        }

        return false;
    }

    public function payments(int $branchId, array $f = []): array
    {
        $this->db->select('p.*, a.application_no, a.line_id, c.name AS candidate_name, c.mobile', false)->from(self::PAYMENTS . ' p')
            ->join(self::APPLICATIONS . ' a', 'a.id = p.application_id', 'inner')->join(self::CANDIDATES . ' c', 'c.id = a.candidate_id', 'inner')->where('p.fk_branchID', $branchId);
        foreach (['application_id' => 'p.application_id', 'status' => 'p.status', 'mode' => 'p.mode'] as $k => $col) {
            if (isset($f[$k])) {
                $this->db->where($col, $f[$k]);
            }
        }
        if (isset($f['from'])) {
            $this->db->where('p.paid_at >=', $f['from'] . ' 00:00:00');
        }
        if (isset($f['to'])) {
            $this->db->where('p.paid_at <=', $f['to'] . ' 23:59:59');
        }

        return $this->db->order_by('p.id', 'DESC')->get()->result_array();
    }

    public function recentOrders(int $applicationId): int
    {
        return (int) $this->db->query("SELECT COUNT(*) AS c FROM " . self::PAYMENTS . " WHERE application_id = ? AND mode = 'online' AND created_at >= (NOW() - INTERVAL 1 HOUR)", [$applicationId])->row()->c;
    }

    public function payment(string $orderId, bool $lock = false): ?array
    {
        return $this->row(self::PAYMENTS, ['order_id' => $orderId], $lock);
    }

    public function offers(int $branchId, array $f = []): array
    {
        $this->db->select('o.*, a.application_no, a.line_id, c.name AS candidate_name, c.mobile, m.list_kind, m.rank_no, cat.code AS category_code, lv.code AS level_code', false)
            ->from(self::OFFERS . ' o')->join(self::APPLICATIONS . ' a', 'a.id = o.application_id', 'inner')->join(self::CANDIDATES . ' c', 'c.id = a.candidate_id', 'inner')
            ->join(self::MERIT . ' m', 'm.id = o.merit_entry_id', 'inner')->join(self::CATEGORIES . ' cat', 'cat.id = m.category_id', 'inner')
            ->join(self::LEVELS . ' lv', 'lv.id = o.level_id', 'left')->where('o.fk_branchID', $branchId);
        foreach (['status' => 'o.status', 'line_id' => 'a.line_id', 'application_id' => 'o.application_id'] as $k => $col) {
            if (isset($f[$k])) {
                $this->db->where($col, $f[$k]);
            }
        }

        return $this->db->order_by('o.id', 'DESC')->get()->result_array();
    }

    // ------------------------------------------------------------------ portal

    public function otpStats(int $branchId, string $mobile, string $ip): array
    {
        $last = $this->db->query('SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM ' . self::OTPS . ' WHERE fk_branchID = ? AND mobile = ? ORDER BY id DESC LIMIT 1', [$branchId, $mobile])->row_array();
        $mobile15 = (int) $this->db->query('SELECT COUNT(*) AS c FROM ' . self::OTPS . ' WHERE fk_branchID = ? AND mobile = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)', [$branchId, $mobile])->row()->c;
        $ipHour = (int) $this->db->query('SELECT COUNT(*) AS c FROM ' . self::OTPS . ' WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)', [$ip])->row()->c;

        return ['last_age' => $last ? (int) $last['age'] : null, 'mobile_15min' => $mobile15, 'ip_hour' => $ipHour];
    }

    public function newOtp(int $branchId, string $mobile, string $salt, string $hash, int $ttlMinutes, string $ip): void
    {
        $this->db->query('UPDATE ' . self::OTPS . ' SET expires_at = NOW() WHERE fk_branchID = ? AND mobile = ? AND verified_at IS NULL AND expires_at > NOW()', [$branchId, $mobile]);
        $this->db->query('INSERT INTO ' . self::OTPS . ' (fk_branchID, mobile, salt, code_hash, expires_at, ip) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? MINUTE, ?)',
            [$branchId, $mobile, $salt, $hash, $ttlMinutes, $ip]);
    }

    public function liveOtp(int $branchId, string $mobile): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::OTPS . ' WHERE fk_branchID = ? AND mobile = ? AND verified_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1 FOR UPDATE', [$branchId, $mobile])->row_array();

        return $row ?: null;
    }

    public function otpUpdate(int $id, string $set): void
    {
        $this->db->query('UPDATE ' . self::OTPS . ' SET ' . $set . ' WHERE id = ?', [$id]);
    }

    public function newToken(int $branchId, int $candidateId, string $hash, int $ttlMinutes, string $ip, string $agent): string
    {
        $this->db->query('INSERT INTO ' . self::TOKENS . ' (fk_branchID, candidate_id, token_hash, expires_at, ip, user_agent) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE, ?, ?)',
            [$branchId, $candidateId, $hash, $ttlMinutes, $ip, mb_substr($agent, 0, 255)]);

        return (string) $this->db->query('SELECT expires_at FROM ' . self::TOKENS . ' WHERE token_hash = ?', [$hash])->row()->expires_at;
    }

    public function liveToken(int $branchId, string $hash): ?array
    {
        $row = $this->db->query('SELECT id, candidate_id FROM ' . self::TOKENS . ' WHERE token_hash = ? AND fk_branchID = ? AND revoked_at IS NULL AND expires_at > NOW() LIMIT 1', [$hash, $branchId])->row_array();
        if ($row) {
            $this->db->query('UPDATE ' . self::TOKENS . ' SET last_used_at = NOW() WHERE id = ?', [(int) $row['id']]);
        }

        return $row ?: null;
    }

    // ----------------------------------------------------------------- joining

    /** The same rule as StaffModel::add_staff: a contact number is used once per branch. */
    public function contactInUse(int $branchId, string $contact): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('contact_no', $contact)->count_all_results('staff') > 0;
    }

    public function employeeIdInUse(int $branchId, string $employeeId): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('employee_id', $employeeId)->count_all_results('staff') > 0;
    }

    public function addLegacyExperience(int $branchId, int $staffId, string $name, string $from, string $to): void
    {
        if ($this->db->table_exists('staff_experince')) {
            $this->db->insert('staff_experince', ['fk_staffID' => $staffId, 'fk_branchID' => $branchId, 'name' => $name, 'from_date' => $from, 'to_date' => $to, 'image' => '']);
        }
    }

    public function committeeMembers(int $lineId): array
    {
        return $this->db->select('m.*, s.name AS staff_name, s.surname AS staff_surname', false)->from(self::MEMBERS . ' m')
            ->join('staff s', 's.id = m.staff_id', 'left')->where('m.line_id', $lineId)->order_by('m.id', 'ASC')->get()->result_array();
    }

    /** Removes the consolidated marks sheet (member_id NULL) of an application. */
    public function deleteSheet(int $applicationId): void
    {
        $this->db->where('application_id', $applicationId)->where('member_id IS NULL', null, false)->delete(self::INTERVIEW_SCORES);
    }

    public function openObjections(int $lineId): int
    {
        return (int) $this->db->query('SELECT COUNT(*) AS c FROM ' . self::OBJECTIONS . ' o JOIN ' . self::APPLICATIONS . " a ON a.id = o.application_id
            WHERE a.line_id = ? AND o.status = 'open'", [$lineId])->row()->c;
    }

    public function insertShiftHistory(array $row): void
    {
        if ($this->db->table_exists('staff_shift_history')) {
            $this->db->insert('staff_shift_history', $row);
        }
    }
}
