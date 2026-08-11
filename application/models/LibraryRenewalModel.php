<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Data-access layer for the library book-renewal feature.
 *
 * Contains only queries - no business rules. LibraryRenewalService is the
 * only consumer and owns every decision about whether a renewal is allowed.
 */
class LibraryRenewalModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * The single source of truth for "does this member own this still-issued
     * book issue in this branch". No caller should trust a client-supplied
     * book_id/member_id without going through this lookup first.
     */
    public function findActiveIssueForMember(int $bookIssueId, int $memberId, int $branchId): ?array
    {
        $row = $this->db
            ->where('id', $bookIssueId)
            ->where('member_id', $memberId)
            ->where('fk_branchID', $branchId)
            ->where('is_returned', 0)
            ->get('book_issues')
            ->row_array();

        return $row ?: null;
    }

    public function getSettings(int $branchId): ?array
    {
        $row = $this->db->get_where('library_settings', ['fk_branch_id' => $branchId])->row_array();

        return $row ?: null;
    }

    public function getGlobalSettings(): ?array
    {
        $row = $this->db->where('fk_branch_id', null)->get('library_settings')->row_array();

        return $row ?: null;
    }

    /**
     * Placeholder for a future book-reservation feature - no reservation
     * table exists yet, so a book is never considered reserved.
     */
    public function isBookReserved(int $bookId, int $branchId): bool
    {
        return false;
    }

    public function hasUnpaidFine(int $bookIssueId, int $branchId): bool
    {
        $row = $this->db
            ->select('id')
            ->where('fk_bookIssed_id', $bookIssueId)
            ->where('fk_branch_id', $branchId)
            ->where('payment_status !=', 'paid')
            ->limit(1)
            ->get('libary_fine')
            ->row_array();

        return $row !== null;
    }

    public function updateIssueAfterRenewal(int $bookIssueId, string $newDueDate, int $newRenewalCount): bool
    {
        $this->db->where('id', $bookIssueId)->update('book_issues', [
            'return_date' => $newDueDate,
            'renewal_count' => $newRenewalCount,
        ]);

        return $this->db->affected_rows() > 0;
    }

    public function insertRenewalHistory(array $data): int
    {
        $this->db->insert('library_book_renewals', $data);

        return (int) $this->db->insert_id();
    }
}
