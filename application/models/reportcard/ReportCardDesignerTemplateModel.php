<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over report_card_designer_templates. Every read and write is
 * scoped by fk_branch_id and ignores soft-deleted rows (deleted_at set).
 */
class ReportCardDesignerTemplateModel extends CI_Model
{
    public const TABLE = 'report_card_designer_templates';

    private const SUMMARY_COLUMNS = 'template_uuid, template_name, description, status, '
        . 'page_width, page_height, orientation, version, updated_at';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function isInstalled(): bool
    {
        return $this->db->table_exists(self::TABLE);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $this->db->insert(self::TABLE, $data);

        return (int) $this->db->insert_id();
    }

    /**
     * Updates the template. When $expectedVersion is given the write only
     * happens if the stored version still matches (optimistic locking).
     *
     * @param array<string,mixed> $data
     * @return bool false when no row matched (missing, deleted or stale version)
     */
    public function update(string $uuid, int $branchId, array $data, ?int $expectedVersion): bool
    {
        $this->db->set($data);
        $this->db->set('version', 'version + 1', false);
        $this->db->where('template_uuid', $uuid)
            ->where('fk_branch_id', $branchId)
            ->where('deleted_at IS NULL', null, false);
        if ($expectedVersion !== null) {
            $this->db->where('version', $expectedVersion);
        }
        $this->db->update(self::TABLE);

        return $this->db->affected_rows() > 0;
    }

    public function softDelete(string $uuid, int $branchId, int $deletedBy): bool
    {
        $this->db->where('template_uuid', $uuid)
            ->where('fk_branch_id', $branchId)
            ->where('deleted_at IS NULL', null, false)
            ->update(self::TABLE, ['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by_id' => $deletedBy]);

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(string $uuid, int $branchId): ?array
    {
        $row = $this->db->from(self::TABLE)
            ->where('template_uuid', $uuid)
            ->where('fk_branch_id', $branchId)
            ->where('deleted_at IS NULL', null, false)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * Case-insensitive (column collation) name clash among live templates.
     */
    public function nameExists(int $branchId, string $name, ?string $exceptUuid = null): bool
    {
        $this->db->from(self::TABLE)
            ->where('fk_branch_id', $branchId)
            ->where('template_name', $name)
            ->where('deleted_at IS NULL', null, false);
        if ($exceptUuid !== null) {
            $this->db->where('template_uuid !=', $exceptUuid);
        }

        return $this->db->count_all_results() > 0;
    }

    /**
     * @param array{status?:string,search?:string} $filters
     * @return list<array<string,mixed>>
     */
    public function listSummaries(int $branchId, array $filters): array
    {
        $this->db->select(self::SUMMARY_COLUMNS)
            ->from(self::TABLE)
            ->where('fk_branch_id', $branchId)
            ->where('deleted_at IS NULL', null, false);
        if (isset($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }
        if (isset($filters['search'])) {
            $this->db->group_start()
                ->like('template_name', $filters['search'])
                ->or_like('description', $filters['search'])
                ->group_end();
        }

        return $this->db->order_by('updated_at', 'DESC')
            ->order_by('id', 'DESC')
            ->get()
            ->result_array();
    }
}
