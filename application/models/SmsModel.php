<?php

/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * CRUD over the sms_template table.
 *
 * Columns: id, name (max 45), template_body, status (Active|Deactive).
 * The table has no branch column, so templates are shared by every branch.
 */
class SmsModel extends CI_Model
{
    public const TABLE = 'sms_template';
    public const STATUS_ACTIVE = 'Active';
    public const STATUS_DEACTIVE = 'Deactive';

    private const COLUMNS = 'id, name, template_body, status';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Insert a template and return its new id (0 on failure).
     *
     * @param array{name:string,template_body:string,status?:string} $data
     */
    public function createTemplate(array $data): int
    {
        $this->db->insert(self::TABLE, [
            'name' => $data['name'],
            'template_body' => $data['template_body'],
            'status' => $data['status'] ?? self::STATUS_ACTIVE,
        ]);

        return (int) $this->db->insert_id();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findTemplate(int $id): ?array
    {
        $row = $this->db
            ->select(self::COLUMNS)
            ->from(self::TABLE)
            ->where('id', $id)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findTemplateByName(string $name): ?array
    {
        $row = $this->db
            ->select(self::COLUMNS)
            ->from(self::TABLE)
            ->where('name', $name)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * Whether a template name is already taken. Pass $excludeId when
     * editing so a template does not clash with itself.
     */
    public function templateNameExists(string $name, ?int $excludeId = null): bool
    {
        $this->db->from(self::TABLE)->where('name', $name);
        if ($excludeId !== null) {
            $this->db->where('id !=', $excludeId);
        }

        return $this->db->count_all_results() > 0;
    }

    /**
     * All templates, optionally filtered by status (for dropdowns).
     *
     * @return array<int,array<string,mixed>>
     */
    public function listTemplates(?string $status = null): array
    {
        if ($status !== null) {
            $this->db->where('status', $status);
        }

        return $this->db
            ->select(self::COLUMNS)
            ->from(self::TABLE)
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * One page of templates with an optional name search and status filter.
     *
     * @return array{data:array<int,array<string,mixed>>,total_rows:int,total_pages:int,current_page:int}
     */
    public function paginateTemplates(
        int $page,
        int $perPage,
        ?string $search = null,
        ?string $status = null
    ): array {
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        $totalRows = $this->applyFilters($search, $status)
            ->from(self::TABLE)
            ->count_all_results();

        $data = $this->applyFilters($search, $status)
            ->select(self::COLUMNS)
            ->from(self::TABLE)
            ->order_by('id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->result_array();

        return [
            'data' => $data,
            'total_rows' => $totalRows,
            'total_pages' => max(1, (int) ceil($totalRows / $perPage)),
            'current_page' => $page,
        ];
    }

    /**
     * Update the given fields. Only name, template_body and status are
     * writable. Returns true when the row exists, even if nothing changed.
     *
     * @param array<string,mixed> $data
     */
    public function updateTemplate(int $id, array $data): bool
    {
        $set = array_intersect_key($data, array_flip(['name', 'template_body', 'status']));
        if ($set === []) {
            return false;
        }

        $this->db->where('id', $id)->update(self::TABLE, $set);

        return $this->db->error()['code'] === 0 && $this->findTemplate($id) !== null;
    }

    public function updateStatus(int $id, string $status): bool
    {
        return $this->updateTemplate($id, ['status' => $status]);
    }

    public function deleteTemplate(int $id): bool
    {
        $this->db->where('id', $id)->delete(self::TABLE);

        return $this->db->affected_rows() > 0;
    }

    private function applyFilters(?string $search, ?string $status): CI_DB_query_builder
    {
        if ($search !== null && $search !== '') {
            $this->db->group_start()
                ->like('name', $search)
                ->or_like('template_body', $search)
                ->group_end();
        }
        if ($status !== null && $status !== '') {
            $this->db->where('status', $status);
        }

        return $this->db;
    }
}
