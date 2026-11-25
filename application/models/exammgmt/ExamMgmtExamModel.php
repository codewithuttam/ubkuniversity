<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_exams (the exam tree's nodes). Reads that a
 * controller/service exposes to a tenant are scoped by fk_branch_id;
 * findById() is the unscoped variant for engine-internal walks where the
 * caller already validated ownership of the node that pointed here.
 */
class ExamMgmtExamModel extends CI_Model
{
    private const COLUMNS = 'id, fk_branch_id, session_id, class_id, name, code, node_type, combine_rule, best_n, '
        . 'fk_grading_scale_id, pass_percentage, fail_on_subject_fail, rounding_decimals, is_reportable, '
        . 'fk_template_id, exam_date_start, exam_date_end, attendance_mode, attendance_from, attendance_to, '
        . 'report_issue_date, status, created_by, created_at, updated_at';

    private const UPDATABLE = [
        'name', 'code', 'combine_rule', 'best_n', 'fk_grading_scale_id', 'pass_percentage',
        'fail_on_subject_fail', 'rounding_decimals', 'is_reportable', 'fk_template_id',
        'exam_date_start', 'exam_date_end', 'attendance_mode', 'attendance_from', 'attendance_to',
        'report_issue_date', 'report_working_days'
    ];

    /** @var bool|null whether this tenant ran database/exammgmt_report_working_days.sql */
    private ?bool $hasWorkingDays = null;

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $this->db->insert('exammgmt_exams', [
            'fk_branch_id' => (int) $data['fk_branch_id'],
            'session_id' => (int) $data['session_id'],
            'class_id' => (int) $data['class_id'],
            'name' => (string) $data['name'],
            'code' => (string) $data['code'],
            'node_type' => (string) $data['node_type'],
            'combine_rule' => $data['combine_rule'] ?? null,
            'best_n' => $data['best_n'] ?? null,
            'fk_grading_scale_id' => $data['fk_grading_scale_id'] ?? null,
            'pass_percentage' => $data['pass_percentage'] ?? null,
            'fail_on_subject_fail' => !empty($data['fail_on_subject_fail']) ? 1 : 0,
            'rounding_decimals' => (int) ($data['rounding_decimals'] ?? 2),
            'is_reportable' => !empty($data['is_reportable']) ? 1 : 0,
            'fk_template_id' => $data['fk_template_id'] ?? null,
            'exam_date_start' => $data['exam_date_start'] ?? null,
            'exam_date_end' => $data['exam_date_end'] ?? null,
            'attendance_mode' => $data['attendance_mode'] ?? 'none',
            'attendance_from' => $data['attendance_from'] ?? null,
            'attendance_to' => $data['attendance_to'] ?? null,
            'report_issue_date' => $data['report_issue_date'] ?? null,
            'created_by' => $data['created_by'] ?? null
        ]);

        return (int) $this->db->insert_id();
    }

    /**
     * report_working_days is an optional column (database/exammgmt_report_working_days.sql):
     * a tenant that has not run it reads the exam without it (null) instead
     * of failing every exam query.
     */
    public function hasReportWorkingDays(): bool
    {
        return $this->hasWorkingDays ??= $this->db->field_exists('report_working_days', 'exammgmt_exams');
    }

    private function columns(): string
    {
        return self::COLUMNS . ($this->hasReportWorkingDays() ? ', report_working_days' : '');
    }

    /**
     * @param array<string,mixed> $fields only keys in UPDATABLE are written
     */
    public function updateFields(int $examId, int $branchId, array $fields): void
    {
        $set = array_intersect_key($fields, array_flip(self::UPDATABLE));

        if ($set === []) {
            return;
        }

        $this->db->where('id', $examId)->where('fk_branch_id', $branchId)->update('exammgmt_exams', $set);
    }

    public function setStatus(int $examId, int $branchId, string $status): void
    {
        $this->db->where('id', $examId)->where('fk_branch_id', $branchId)->update('exammgmt_exams', ['status' => $status]);
    }

    public function delete(int $examId, int $branchId): bool
    {
        $this->db->where('id', $examId)->where('fk_branch_id', $branchId)->delete('exammgmt_exams');

        return $this->db->affected_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $examId, int $branchId): ?array
    {
        $row = $this->db
            ->select($this->columns())
            ->from('exammgmt_exams')
            ->where('id', $examId)
            ->where('fk_branch_id', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById(int $examId): ?array
    {
        $row = $this->db->select($this->columns())->from('exammgmt_exams')->where('id', $examId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * @param array<int,int> $ids
     * @return array<int,array<string,mixed>> keyed by id
     */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->select($this->columns())->from('exammgmt_exams')->where_in('id', $ids)->get()->result_array();

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }

        return $byId;
    }

    public function codeExists(int $branchId, int $sessionId, int $classId, string $code, ?int $excludeId = null): bool
    {
        $this->db
            ->from('exammgmt_exams')
            ->where('fk_branch_id', $branchId)
            ->where('session_id', $sessionId)
            ->where('class_id', $classId)
            ->where('code', $code);

        if ($excludeId !== null) {
            $this->db->where('id !=', $excludeId);
        }

        return $this->db->count_all_results() > 0;
    }

    /**
     * @param array{session_id?:mixed,class_id?:mixed,status?:mixed,node_type?:mixed,is_reportable?:mixed} $filters
     * @return array{data:array<int,array<string,mixed>>,total:int}
     */
    public function listForBranch(int $branchId, array $filters, int $page, int $limit): array
    {
        $apply = function () use ($branchId, $filters): void {
            $this->db->from('exammgmt_exams')->where('fk_branch_id', $branchId);
            foreach (['session_id', 'class_id', 'status', 'node_type'] as $field) {
                if (isset($filters[$field]) && $filters[$field] !== '' && $filters[$field] !== null) {
                    $this->db->where($field, $filters[$field]);
                }
            }
            if (isset($filters['is_reportable']) && $filters['is_reportable'] !== '' && $filters['is_reportable'] !== null) {
                $this->db->where('is_reportable', (int) (bool) $filters['is_reportable']);
            }
        };

        $apply();
        $total = $this->db->count_all_results();

        $apply();
        $data = $this->db
            ->select($this->columns())
            ->order_by('id', 'DESC')
            ->limit($limit, ($page - 1) * $limit)
            ->get()
            ->result_array();

        return ['data' => $this->withTemplateNames($data), 'total' => $total];
    }

    /**
     * Adds template_name (marksheet_template.name, null when unset or the
     * template was deleted) to each exam row - one query for the batch.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    public function withTemplateNames(array $rows): array
    {
        $templateIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['fk_template_id'] ?? 0),
            $rows
        ))));

        $names = [];
        if ($templateIds !== []) {
            $templates = $this->db
                ->select('id, name')
                ->from('marksheet_template')
                ->where_in('id', $templateIds)
                ->get()
                ->result_array();
            foreach ($templates as $template) {
                $names[(int) $template['id']] = $template['name'];
            }
        }

        foreach ($rows as &$row) {
            $row['template_name'] = $names[(int) ($row['fk_template_id'] ?? 0)] ?? null;
        }
        unset($row);

        return $rows;
    }

    public function templateExists(int $templateId): bool
    {
        return $this->db->from('marksheet_template')->where('id', $templateId)->count_all_results() > 0;
    }

    /**
     * Every node for a branch+session+class - what the tree loader and
     * cycle checks walk.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listForClass(int $branchId, int $sessionId, int $classId): array
    {
        return $this->db
            ->select($this->columns())
            ->from('exammgmt_exams')
            ->where('fk_branch_id', $branchId)
            ->where('session_id', $sessionId)
            ->where('class_id', $classId)
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();
    }
}
