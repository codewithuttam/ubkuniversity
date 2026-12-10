<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Academic terms (semesters): named date ranges inside one academic
 * session. Table from database/academic_terms_migration.sql.
 */
class AcademicTermModel extends CI_Model
{
    public const TABLE = 'academic_terms';

    private ?bool $available = null;

    public function isAvailable(): bool
    {
        if ($this->available === null) {
            $this->available = $this->db->table_exists(self::TABLE);
        }

        return $this->available;
    }

    /**
     * @return list<array<string,mixed>> ordered by sort_order, start_date
     */
    public function forSession(int $branchId, int $sessionId): array
    {
        $query = $this->db
            ->from(self::TABLE)
            ->where('fk_branchID', $branchId)
            ->where('session_id', $sessionId)
            ->order_by('sort_order', 'ASC')
            ->order_by('start_date', 'ASC')
            ->get();

        return $query ? array_map([$this, 'cast'], $query->result_array()) : [];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $branchId, int $termId): ?array
    {
        $query = $this->db
            ->from(self::TABLE)
            ->where('id', $termId)
            ->where('fk_branchID', $branchId)
            ->limit(1)
            ->get();
        $row = $query ? $query->row_array() : null;

        return $row ? $this->cast($row) : null;
    }

    /**
     * @return array{start_date:string,end_date:string}|null
     */
    public function sessionDates(int $branchId, int $sessionId): ?array
    {
        $query = $this->db
            ->select('start_date, end_date')
            ->from('academy_years')
            ->where('id', $sessionId)
            ->where('fk_branchID', $branchId)
            ->limit(1)
            ->get();
        $row = $query ? $query->row_array() : null;

        return $row ? ['start_date' => (string) $row['start_date'], 'end_date' => (string) $row['end_date']] : null;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function insert(array $data): int
    {
        if ($this->db->insert(self::TABLE, $data) === false) {
            throw new RuntimeException('Failed to insert academic term: ' . ($this->db->error()['message'] ?? ''));
        }

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $termId, array $data): void
    {
        if ($this->db->where('id', $termId)->update(self::TABLE, $data) === false) {
            throw new RuntimeException('Failed to update academic term: ' . ($this->db->error()['message'] ?? ''));
        }
    }

    /** The term is kept in step with a published university term calendar (U4, tenant migration 20261206_008). */
    public function usedByUniversityCalendar(int $termId): bool
    {
        $this->load->helper('university_usage');

        return university_uses_academic_term($this->db, $termId);
    }

    public function delete(int $termId): void
    {
        if ($this->db->where('id', $termId)->delete(self::TABLE) === false) {
            throw new RuntimeException('Failed to delete academic term: ' . ($this->db->error()['message'] ?? ''));
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function cast(array $row): array
    {
        return [
            'id'         => (int) $row['id'],
            'session_id' => (int) $row['session_id'],
            'name'       => (string) $row['name'],
            'start_date' => (string) $row['start_date'],
            'end_date'   => (string) $row['end_date'],
            'sort_order' => (int) $row['sort_order'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
