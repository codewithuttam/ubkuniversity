<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesModel.php';

/**
 * Tenant-DB access for university procurement part 3 (module M8c; tenant
 * migration 20261209_017): tenders, their lines, invitees, corrigenda,
 * committee members and signatures, criteria, bids with prices and technical
 * results, EMD and performance security, awards and tender files. Extends the
 * M8b model so requisitions, orders, settings, postings and vendors are read
 * in one place. The vendor, product and order tables are read only here.
 */
class UniversityTenderModel extends UniversityPayablesModel
{
    private const TENDERS = 'proc_tenders';
    private const LINES = 'proc_tender_lines';
    private const INVITEES = 'proc_tender_invitees';
    private const CORRIGENDA = 'proc_tender_corrigenda';
    private const MEMBERS = 'proc_tender_members';
    private const SIGNOFFS = 'proc_tender_signoffs';
    private const CRITERIA = 'proc_tender_criteria';
    private const BIDS = 'proc_bids';
    private const BID_LINES = 'proc_bid_lines';
    private const EVALUATIONS = 'proc_bid_evaluations';
    private const SECURITIES = 'proc_tender_securities';
    private const AWARDS = 'proc_tender_awards';
    private const AWARD_LINES = 'proc_tender_award_lines';
    private const FILES = 'proc_tender_files';

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::TENDERS, self::LINES, self::INVITEES, self::CORRIGENDA, self::MEMBERS, self::SIGNOFFS, self::CRITERIA, self::BIDS, self::BID_LINES, self::EVALUATIONS,
            self::SECURITIES, self::AWARDS, self::AWARD_LINES, self::FILES] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    /** Posting rule roles bank_... of a source / event in force on $date (receiving and refund accounts). */
    public function bankRoles(int $branchId, string $module, string $event, string $date): array
    {
        $rows = $this->db->select('r.line_role, r.ledger_id, r.effective_from, l.name AS ledger_name, l.code AS ledger_code, l.status AS ledger_status')->from('uni_fin_posting_rules r')
            ->join('account_ledgers l', 'l.id = r.ledger_id')->where('r.fk_branchID', $branchId)->where('r.source_module', $module)->where('r.event', $event)
            ->like('r.line_role', 'bank_', 'after')->where('r.status', 'active')->where('r.effective_from <=', $date)->order_by('r.line_role', 'ASC')->order_by('r.effective_from', 'DESC')->get()->result_array();
        $out = [];
        foreach ($rows as $r) {
            $out[$r['line_role']] ??= $r;
        }

        return array_values($out);
    }

    // ----------------------------------------------------------------- tenders

    /** Filters: ids, status, statuses, tender_kind, year_id, q. */
    public function tenders(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('t.*, m.code AS method_code, m.name AS method_name, y.code AS year_code, w.status AS approval_status, aw.status AS award_approval_status, p.tender_no AS previous_tender_no,
            (SELECT n.tender_no FROM ' . self::TENDERS . ' n WHERE n.previous_tender_id = t.id) AS retender_no', false)
            ->from(self::TENDERS . ' t')->join('proc_methods m', 'm.id = t.method_id')->join('uni_fin_years y', 'y.id = t.year_id')
            ->join('uni_workflow_instances w', 'w.id = t.workflow_instance_id', 'left')->join('uni_workflow_instances aw', 'aw.id = t.award_workflow_instance_id', 'left')
            ->join(self::TENDERS . ' p', 'p.id = t.previous_tender_id', 'left')->where('t.fk_branchID', $branchId);
        foreach (['status' => 't.status', 'tender_kind' => 't.tender_kind', 'year_id' => 't.year_id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach (['ids' => 't.id', 'statuses' => 't.status'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('t.tender_no', $filters['q'])->or_like('t.title', $filters['q'])->group_end();
        }

        return $this->db->order_by('t.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function tender(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::TENDERS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->tenders($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertTender(array $row): int
    {
        $this->db->insert(self::TENDERS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateTender(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::TENDERS, $row);
    }

    /** Tenders a staff member sits on (any stage). @return list<int> */
    public function tendersOfMember(int $staffId): array
    {
        return array_map('intval', array_column($this->db->select('DISTINCT tender_id', false)->where('staff_id', $staffId)->where('status', 'active')->get(self::MEMBERS)->result_array(), 'tender_id'));
    }

    // ------------------------------------------------------------------- lines

    public function tenderLines(int $tenderId): array
    {
        return $this->db->select('l.*, rl.requisition_id, rl.line_no AS requisition_line_no, rl.budget_head_id, rl.fund_id, r.req_no, r.org_unit_id, u.name AS org_unit_name')
            ->from(self::LINES . ' l')->join('proc_requisition_lines rl', 'rl.id = l.requisition_line_id')->join('proc_requisitions r', 'r.id = rl.requisition_id')
            ->join('uni_org_units u', 'u.id = r.org_unit_id')->where('l.tender_id', $tenderId)->order_by('l.line_no', 'ASC')->get()->result_array();
    }

    public function replaceTenderLines(int $tenderId, array $lines): void
    {
        $this->db->where('tender_id', $tenderId)->delete(self::LINES);
        if ($lines !== []) {
            $this->db->insert_batch(self::LINES, array_map(static fn ($l) => $l + ['tender_id' => $tenderId], $lines));
        }
    }

    // ---------------------------------------------------------------- invitees

    public function invitees(int $tenderId): array
    {
        return $this->db->select('i.*, v.name AS vendor_name, p.vendor_code, p.status AS profile_status')->from(self::INVITEES . ' i')->join('vendor v', 'v.id = i.vendor_id')
            ->join('uni_vendor_profiles p', 'p.vendor_id = v.id', 'left')->where('i.tender_id', $tenderId)->order_by('v.name', 'ASC')->get()->result_array();
    }

    public function replaceInvitees(int $tenderId, array $vendorIds, string $date): void
    {
        $this->db->where('tender_id', $tenderId);
        if ($vendorIds !== []) {
            $this->db->where_not_in('vendor_id', $vendorIds);
        }
        $this->db->delete(self::INVITEES);
        foreach ($vendorIds as $vendorId) {
            $this->db->query('INSERT IGNORE INTO ' . self::INVITEES . ' (tender_id, vendor_id, invited_on) VALUES (?, ?, ?)', [$tenderId, $vendorId, $date]);
        }
    }

    // -------------------------------------------------------------- corrigenda

    public function corrigenda(int $tenderId): array
    {
        return $this->db->where('tender_id', $tenderId)->order_by('corrigendum_no', 'ASC')->get(self::CORRIGENDA)->result_array();
    }

    public function insertCorrigendum(array $row): int
    {
        $row['corrigendum_no'] = 1 + (int) $this->db->select_max('corrigendum_no', 'n')->where('tender_id', $row['tender_id'])->get(self::CORRIGENDA)->row()->n;
        $this->db->insert(self::CORRIGENDA, $row);

        return (int) $this->db->insert_id();
    }

    public function corrigendum(int $tenderId, int $id): ?array
    {
        $row = $this->db->where('tender_id', $tenderId)->where('id', $id)->get(self::CORRIGENDA)->row_array();

        return $row ?: null;
    }

    // --------------------------------------------------------------- committee

    /** Members with their signature; $activeOnly leaves out replaced members. */
    public function members(int $tenderId, ?string $stage = null, bool $activeOnly = true): array
    {
        $this->db->select('m.*, s.signed_at')->from(self::MEMBERS . ' m')->join(self::SIGNOFFS . ' s', 's.member_id = m.id', 'left')->where('m.tender_id', $tenderId);
        if ($stage !== null) {
            $this->db->where('m.stage', $stage);
        }
        if ($activeOnly) {
            $this->db->where('m.status', 'active');
        }

        return $this->db->order_by('m.stage', 'ASC')->order_by("FIELD(m.member_role, 'chair', 'convener', 'member')", '', false)->order_by('m.id', 'ASC')->get()->result_array();
    }

    /** Replaces the active members of a stage: others become 'replaced' (with their signature gone), listed ones are added or re-activated. */
    public function saveMembers(int $tenderId, string $stage, array $members, int $by, string $at): void
    {
        $keep = array_map(static fn ($m) => (int) $m['staff_id'], $members);
        $this->db->where('tender_id', $tenderId)->where('stage', $stage)->where('status', 'active');
        if ($keep !== []) {
            $this->db->where_not_in('staff_id', $keep);
        }
        $gone = array_map('intval', array_column($this->db->select('id')->get(self::MEMBERS)->result_array(), 'id'));
        if ($gone !== []) {
            $this->db->where_in('member_id', $gone)->delete(self::SIGNOFFS);
            $this->db->where_in('id', $gone)->update(self::MEMBERS, ['status' => 'replaced', 'member_role' => 'member']);
        }
        // Roles are changed after every row is a plain member, so the one-convener / one-chair keys never clash in between.
        foreach ($members as $m) {
            $this->db->query('INSERT INTO ' . self::MEMBERS . ' (tender_id, stage, staff_id, member_role, status, added_by, added_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status), member_role = VALUES(member_role)', [$tenderId, $stage, (int) $m['staff_id'], 'member', 'active', $by, $at]);
        }
        foreach ($members as $m) {
            if ($m['member_role'] !== 'member') {
                $this->db->where('tender_id', $tenderId)->where('stage', $stage)->where('staff_id', (int) $m['staff_id'])->update(self::MEMBERS, ['member_role' => $m['member_role']]);
            }
        }
    }

    public function updateMember(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::MEMBERS, $row);
    }

    public function sign(int $memberId, string $at): void
    {
        $this->db->query('INSERT IGNORE INTO ' . self::SIGNOFFS . ' (member_id, signed_at) VALUES (?, ?)', [$memberId, $at]);
    }

    /** The stage record changed: every signature of the stage is cleared. */
    public function clearSignoffs(int $tenderId, string $stage): void
    {
        $ids = array_map('intval', array_column($this->db->select('id')->where('tender_id', $tenderId)->where('stage', $stage)->get(self::MEMBERS)->result_array(), 'id'));
        if ($ids !== []) {
            $this->db->where_in('member_id', $ids)->delete(self::SIGNOFFS);
        }
    }

    // ---------------------------------------------------------------- criteria

    public function criteria(int $tenderId): array
    {
        return $this->db->where('tender_id', $tenderId)->order_by('sort_order', 'ASC')->get(self::CRITERIA)->result_array();
    }

    public function replaceCriteria(int $tenderId, array $rows): void
    {
        $this->db->where('tender_id', $tenderId)->delete(self::CRITERIA);
        if ($rows !== []) {
            $this->db->insert_batch(self::CRITERIA, array_map(static fn ($r) => $r + ['tender_id' => $tenderId], $rows));
        }
    }

    // -------------------------------------------------------------------- bids

    public function bids(int $tenderId): array
    {
        return $this->db->select('b.*, v.name AS vendor_name, v.gst AS vendor_gstin, p.vendor_code, p.status AS profile_status, p.msme_category, p.msme_valid_till')
            ->from(self::BIDS . ' b')->join('vendor v', 'v.id = b.vendor_id')->join('uni_vendor_profiles p', 'p.vendor_id = v.id', 'left')
            ->where('b.tender_id', $tenderId)->order_by('b.bid_seq', 'ASC')->get()->result_array();
    }

    public function bid(int $tenderId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::BIDS . ' WHERE tender_id = ? AND id = ? FOR UPDATE', [$tenderId, $id]);
        }
        foreach ($this->bids($tenderId) as $b) {
            if ((int) $b['id'] === $id) {
                return $b;
            }
        }

        return null;
    }

    public function insertBid(array $row): int
    {
        $row['bid_seq'] = 1 + (int) $this->db->select_max('bid_seq', 'n')->where('tender_id', $row['tender_id'])->get(self::BIDS)->row()->n;
        $this->db->insert(self::BIDS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateBid(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::BIDS, $row);
    }

    public function deleteBid(int $id): void
    {
        $this->db->where('id', $id)->delete(self::BIDS);
    }

    public function vendorHasBid(int $tenderId, int $vendorId, int $exceptBidId = 0): bool
    {
        return $this->db->where('tender_id', $tenderId)->where('vendor_id', $vendorId)->where('id <>', $exceptBidId)->count_all_results(self::BIDS) > 0;
    }

    /** @return array<int, list<array>> bid id => lines (with the tender line number and GST credit) */
    public function bidLines(array $bidIds): array
    {
        $out = array_fill_keys($bidIds, []);
        if ($bidIds !== []) {
            $rows = $this->db->select('bl.*, tl.line_no, tl.gst_credit, tl.quantity AS tender_quantity, tl.description')->from(self::BID_LINES . ' bl')
                ->join(self::LINES . ' tl', 'tl.id = bl.tender_line_id')->where_in('bl.bid_id', $bidIds)->order_by('tl.line_no', 'ASC')->get()->result_array();
            foreach ($rows as $r) {
                $out[(int) $r['bid_id']][] = $r;
            }
        }

        return $out;
    }

    public function replaceBidLines(int $bidId, array $lines): void
    {
        $this->db->where('bid_id', $bidId)->delete(self::BID_LINES);
        if ($lines !== []) {
            $this->db->insert_batch(self::BID_LINES, array_map(static fn ($l) => $l + ['bid_id' => $bidId], $lines));
        }
    }

    public function updateBidLine(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::BID_LINES, $row);
    }

    public function bidLineOnAward(int $bidId): bool
    {
        return $this->db->from(self::AWARD_LINES . ' al')->join(self::BID_LINES . ' bl', 'bl.id = al.bid_line_id')->join(self::AWARDS . ' a', 'a.id = al.award_id')
            ->where('bl.bid_id', $bidId)->where_not_in('a.status', ['rejected', 'cancelled'])->count_all_results() > 0;
    }

    // ------------------------------------------------------------- evaluation

    /** @return array<int, array<int, array>> bid id => criterion id => result */
    public function evaluations(int $tenderId): array
    {
        $rows = $this->db->select('e.*')->from(self::EVALUATIONS . ' e')->join(self::BIDS . ' b', 'b.id = e.bid_id')->where('b.tender_id', $tenderId)->get()->result_array();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['bid_id']][(int) $r['criterion_id']] = $r;
        }

        return $out;
    }

    public function replaceEvaluations(int $bidId, array $rows): void
    {
        $this->db->where('bid_id', $bidId)->delete(self::EVALUATIONS);
        if ($rows !== []) {
            $this->db->insert_batch(self::EVALUATIONS, array_map(static fn ($r) => $r + ['bid_id' => $bidId], $rows));
        }
    }

    // -------------------------------------------------------------- securities

    /** Filters: ids, tender_id, bid_id, award_id, security_kind, statuses, instruments, valid_till_to. */
    public function securities(int $branchId, array $filters = [], int $limit = 1000): array
    {
        $this->db->select('s.*, t.tender_no, t.title AS tender_title, t.status AS tender_status, b.vendor_id, v.name AS vendor_name, b.receipt_status, b.technical_result')
            ->from(self::SECURITIES . ' s')->join(self::TENDERS . ' t', 't.id = s.tender_id')->join(self::BIDS . ' b', 'b.id = s.bid_id')->join('vendor v', 'v.id = b.vendor_id')
            ->where('s.fk_branchID', $branchId);
        foreach (['tender_id' => 's.tender_id', 'bid_id' => 's.bid_id', 'award_id' => 's.award_id', 'security_kind' => 's.security_kind'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach (['ids' => 's.id', 'statuses' => 's.status', 'instruments' => 's.instrument'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }
        if (!empty($filters['valid_till_to'])) {
            $this->db->where('s.valid_till <=', $filters['valid_till_to']);
        }

        return $this->db->order_by('s.id', 'ASC')->limit($limit)->get()->result_array();
    }

    public function security(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::SECURITIES . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->securities($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertSecurity(array $row): int
    {
        $this->db->insert(self::SECURITIES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateSecurity(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::SECURITIES, $row);
    }

    // ------------------------------------------------------------------ awards

    /** Awards of a tender with vendor names; $statuses filters. */
    public function awards(int $tenderId, array $statuses = []): array
    {
        $this->db->select('a.*, v.name AS vendor_name, b.bid_seq, o.po_no, o.status AS order_status')->from(self::AWARDS . ' a')->join('vendor v', 'v.id = a.vendor_id')
            ->join(self::BIDS . ' b', 'b.id = a.bid_id')->join('proc_orders o', 'o.id = a.order_id', 'left')->where('a.tender_id', $tenderId);
        if ($statuses !== []) {
            $this->db->where_in('a.status', $statuses);
        }

        return $this->db->order_by('a.award_seq', 'ASC')->get()->result_array();
    }

    public function award(int $tenderId, int $id): ?array
    {
        foreach ($this->awards($tenderId) as $a) {
            if ((int) $a['id'] === $id) {
                return $a;
            }
        }

        return null;
    }

    public function insertAward(array $row, array $lines): int
    {
        $row['award_seq'] = 1 + (int) $this->db->select_max('award_seq', 'n')->where('tender_id', $row['tender_id'])->get(self::AWARDS)->row()->n;
        $this->db->insert(self::AWARDS, $row);
        $id = (int) $this->db->insert_id();
        $this->db->insert_batch(self::AWARD_LINES, array_map(static fn ($l) => $l + ['award_id' => $id], $lines));

        return $id;
    }

    public function updateAwards(int $tenderId, array $statuses, array $row): void
    {
        $this->db->where('tender_id', $tenderId)->where_in('status', $statuses)->update(self::AWARDS, $row);
    }

    public function updateAward(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::AWARDS, $row);
    }

    /** @return array<int, list<array>> award id => lines (with tender line number, description, unit) */
    public function awardLines(array $awardIds): array
    {
        $out = array_fill_keys($awardIds, []);
        if ($awardIds !== []) {
            $rows = $this->db->select('al.*, tl.line_no, tl.description, tl.unit_name, tl.hsn_sac, tl.requisition_line_id, tl.gst_credit')->from(self::AWARD_LINES . ' al')
                ->join(self::LINES . ' tl', 'tl.id = al.tender_line_id')->where_in('al.award_id', $awardIds)->order_by('tl.line_no', 'ASC')->get()->result_array();
            foreach ($rows as $r) {
                $out[(int) $r['award_id']][] = $r;
            }
        }

        return $out;
    }

    /** Award orders of a tender that are still live (not cancelled / rejected). */
    public function liveAwardOrders(int $tenderId): array
    {
        return $this->db->select('o.id, o.po_no, o.status')->from(self::AWARDS . ' a')->join('proc_orders o', 'o.id = a.order_id')->where('a.tender_id', $tenderId)
            ->where_not_in('o.status', ['cancelled', 'rejected'])->get()->result_array();
    }

    // ------------------------------------------------------------------- files

    public function files(int $tenderId): array
    {
        return $this->db->where('tender_id', $tenderId)->order_by('id', 'ASC')->get(self::FILES)->result_array();
    }

    public function file(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::FILES)->row_array();

        return $row ?: null;
    }

    public function insertFile(array $row): int
    {
        $this->db->insert(self::FILES, $row);

        return (int) $this->db->insert_id();
    }
}
