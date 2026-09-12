<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_report_templates. Created now per the
 * Phase 1 brief - template_json is stored but not read by anything
 * until Phase 2's JSON-driven renderer exists (see
 * exammgmt_module.sql's note on this table).
 */
class ReportTemplateModel extends CI_Model
{
    private const SELECT_COLUMNS = 'id, fk_branch_id, name, exam_kind_target, template_json, created_at, updated_at';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function create(int $branchId, string $name, string $examKindTarget, ?string $templateJson = null): int
    {
        $this->db->insert('exammgmt_report_templates', [
            'fk_branch_id' => $branchId,
            'name' => $name,
            'exam_kind_target' => $examKindTarget,
            'template_json' => $templateJson
        ]);

        return (int) $this->db->insert_id();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForBranch(int $branchId): array
    {
        return $this->db
            ->select(self::SELECT_COLUMNS)
            ->from('exammgmt_report_templates')
            ->where('fk_branch_id', $branchId)
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }
}
