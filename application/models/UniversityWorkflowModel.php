<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for UniversityWorkflowService (uni_workflow_* tables,
 * tenant migration 20261205_004_uni_workflow). Every instance / definition
 * query is limited to the caller's branch.
 */
class UniversityWorkflowModel extends CI_Model
{
    private const DEFS = 'uni_workflow_definitions';
    private const STEPS = 'uni_workflow_steps';
    private const INSTANCES = 'uni_workflow_instances';
    private const TASKS = 'uni_workflow_tasks';
    private const ACTIONS = 'uni_workflow_actions';

    public function isAvailable(): bool
    {
        foreach ([self::DEFS, self::STEPS, self::INSTANCES, self::TASKS, self::ACTIONS, 'uni_user_scopes'] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    public function institutionType(int $branchId): string
    {
        $row = $this->db->select('erp_type')->where('branch_id', $branchId)->limit(1)->get('branch')->row_array();

        return $row ? (string) $row['erp_type'] : '';
    }

    // ---------------------------------------------------------- lookups

    public function findUnit(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, path')->where('fk_branchID', $branchId)->where('id', $id)->get('uni_org_units')->row_array();

        return $row ?: null;
    }

    public function position(string $code): ?array
    {
        $row = $this->db->where('code', $code)->get('uni_positions')->row_array();

        return $row ?: null;
    }

    public function staffActive(int $branchId, int $staffId): bool
    {
        return $this->db->where('id', $staffId)->where('fk_branchID', $branchId)->where('status', 'Active')->count_all_results('staff') > 0;
    }

    public function roleExists(int $roleId): bool
    {
        return $this->db->where('id', $roleId)->count_all_results('roles') > 0;
    }

    /** @return list<int> active staff of the branch with this ERP role */
    public function roleHolders(int $branchId, int $roleId): array
    {
        $rows = $this->db->select('id')->where('fk_branchID', $branchId)->where('fk_roleid', $roleId)->where('status', 'Active')->order_by('id', 'ASC')->get('staff')->result_array();

        return array_map('intval', array_column($rows, 'id'));
    }

    // ------------------------------------------------------- definitions

    public function definitions(int $branchId): array
    {
        return $this->db->select('d.*, (SELECT COUNT(*) FROM ' . self::STEPS . ' s WHERE s.definition_id = d.id) AS step_count', false)
            ->from(self::DEFS . ' d')->where('d.fk_branchID', $branchId)
            ->order_by('d.code', 'ASC')->order_by('d.version', 'DESC')->get()->result_array();
    }

    public function findDefinition(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::DEFS)->row_array();

        return $row ?: null;
    }

    public function activeDefinition(int $branchId, string $documentType): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('document_type', $documentType)->where('is_active', 1)
            ->order_by('version', 'DESC')->limit(1)->get(self::DEFS)->row_array();

        return $row ?: null;
    }

    public function nextVersion(int $branchId, string $code): int
    {
        $row = $this->db->select_max('version', 'v')->where('fk_branchID', $branchId)->where('code', $code)->get(self::DEFS)->row_array();

        return (int) ($row['v'] ?? 0) + 1;
    }

    public function definitionHasInstances(int $id): bool
    {
        return $this->db->where('definition_id', $id)->count_all_results(self::INSTANCES) > 0;
    }

    public function insertDefinition(array $row): int
    {
        $this->db->insert(self::DEFS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateDefinition(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::DEFS, $row);
    }

    /** Other active definitions of the same document type are switched off. */
    public function deactivateOthers(int $branchId, string $documentType, int $exceptId): void
    {
        $this->db->where('fk_branchID', $branchId)->where('document_type', $documentType)->where('id !=', $exceptId)->update(self::DEFS, ['is_active' => 0]);
    }

    /** Whether uni_workflow_steps.approver_type takes the value (project_pi comes with tenant migration 018). */
    public function approverTypeAllowed(string $type): bool
    {
        $row = $this->db->query("SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'uni_workflow_steps' AND COLUMN_NAME = 'approver_type'")->row_array();

        return $row !== null && str_contains((string) $row['t'], "'" . $type . "'");
    }

    public function steps(int $definitionId): array
    {
        return $this->db->where('definition_id', $definitionId)->order_by('step_no', 'ASC')->get(self::STEPS)->result_array();
    }

    public function step(int $definitionId, int $stepNo): ?array
    {
        $row = $this->db->where('definition_id', $definitionId)->where('step_no', $stepNo)->get(self::STEPS)->row_array();

        return $row ?: null;
    }

    /** Only called for definitions without instances. */
    public function replaceSteps(int $definitionId, array $steps): void
    {
        $this->db->where('definition_id', $definitionId)->delete(self::STEPS);
        foreach ($steps as $step) {
            $this->db->insert(self::STEPS, $step + ['definition_id' => $definitionId]);
        }
    }

    // --------------------------------------------------------- instances

    private function instanceQuery(): void
    {
        $this->db->select('i.*, d.name AS definition_name, u.name AS org_unit_name')
            ->from(self::INSTANCES . ' i')
            ->join(self::DEFS . ' d', 'd.id = i.definition_id', 'inner')
            ->join('uni_org_units u', 'u.id = i.org_unit_id', 'left');
    }

    public function findInstance(int $branchId, int $id): ?array
    {
        $this->instanceQuery();
        $row = $this->db->where('i.fk_branchID', $branchId)->where('i.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Row-locks the instance for the rest of the transaction (two approvers cannot both advance it). */
    public function lockInstance(int $branchId, int $id): array
    {
        $row = $this->db->query('SELECT * FROM ' . self::INSTANCES . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();
        if (!$row) {
            throw new RuntimeException('Approval document ' . $id . ' disappeared.');
        }

        return $row;
    }

    public function openInstanceFor(int $branchId, string $documentType, int $documentId): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('document_type', $documentType)->where('document_id', $documentId)
            ->where_in('status', ['pending', 'returned'])->limit(1)->get(self::INSTANCES)->row_array();

        return $row ?: null;
    }

    /** $staffId set: only documents the staff member submitted or has a task on. */
    public function instances(int $branchId, array $filters, ?int $staffId): array
    {
        $this->instanceQuery();
        $this->db->where('i.fk_branchID', $branchId);
        foreach (['status', 'document_type'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('i.' . $key, $filters[$key]);
            }
        }
        if ($staffId !== null) {
            $this->db->group_start()
                ->group_start()->where('i.submitted_by_type', 'staff')->where('i.submitted_by', $staffId)->group_end()
                ->or_where('EXISTS (SELECT 1 FROM ' . self::TASKS . ' t WHERE t.instance_id = i.id AND t.assignee_staff_id = ' . (int) $staffId . ')', null, false)
                ->group_end();
        }

        return $this->db->order_by('i.submitted_at', 'DESC')->limit(500)->get()->result_array();
    }

    public function insertInstance(array $row): int
    {
        $this->db->insert(self::INSTANCES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateInstance(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::INSTANCES, $row);
    }

    // ------------------------------------------------------------- tasks

    /** A restarted chain (resubmit) reopens the person's earlier task row for the step. */
    public function insertTask(array $row): void
    {
        $this->db->query(
            'INSERT INTO ' . self::TASKS . ' (instance_id, step_no, assignee_staff_id, status, due_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), due_at = VALUES(due_at), completed_at = NULL',
            [$row['instance_id'], $row['step_no'], $row['assignee_staff_id'], $row['status'], $row['due_at']]
        );
    }

    public function openTaskFor(int $instanceId, int $stepNo, int $staffId): ?array
    {
        $row = $this->db->where(['instance_id' => $instanceId, 'step_no' => $stepNo, 'assignee_staff_id' => $staffId, 'status' => 'open'])->get(self::TASKS)->row_array();

        return $row ?: null;
    }

    /** One task by id (M15 acts on a task placed before a body). */
    public function findTask(int $taskId): ?array
    {
        $row = $this->db->where('id', $taskId)->get(self::TASKS)->row_array();

        return $row ?: null;
    }

    public function hasTaskOn(int $instanceId, int $staffId): bool
    {
        return $this->db->where('instance_id', $instanceId)->where('assignee_staff_id', $staffId)->count_all_results(self::TASKS) > 0;
    }

    public function openTaskCount(int $instanceId): int
    {
        return (int) $this->db->where('instance_id', $instanceId)->where('status', 'open')->count_all_results(self::TASKS);
    }

    public function closeTask(int $taskId, string $status, string $now): void
    {
        $this->db->where('id', $taskId)->update(self::TASKS, ['status' => $status, 'completed_at' => $now]);
    }

    public function closeOpenTasks(int $instanceId, string $status, string $now): void
    {
        $this->db->where('instance_id', $instanceId)->where('status', 'open')->update(self::TASKS, ['status' => $status, 'completed_at' => $now]);
    }

    public function tasks(int $instanceId): array
    {
        return $this->db->select('t.*, CONCAT_WS(\' \', s.name, s.surname) AS assignee_name', false)
            ->from(self::TASKS . ' t')->join('staff s', 's.id = t.assignee_staff_id', 'left')
            ->where('t.instance_id', $instanceId)->order_by('t.step_no', 'ASC')->order_by('t.id', 'ASC')->get()->result_array();
    }

    /** Open tasks of one staff member, oldest deadline first (index idx_uwt_inbox). */
    public function inbox(int $branchId, int $staffId): array
    {
        return $this->db->select('t.id, t.instance_id, t.step_no, t.due_at, st.name AS step_name, i.document_type, i.document_id, i.document_ref, i.amount, i.submitted_at, u.name AS org_unit_name')
            ->from(self::TASKS . ' t')
            ->join(self::INSTANCES . ' i', 'i.id = t.instance_id', 'inner')
            ->join(self::STEPS . ' st', 'st.definition_id = i.definition_id AND st.step_no = t.step_no', 'left')
            ->join('uni_org_units u', 'u.id = i.org_unit_id', 'left')
            ->where('t.assignee_staff_id', $staffId)->where('t.status', 'open')->where('i.fk_branchID', $branchId)
            ->order_by('t.due_at IS NULL', 'ASC', false)->order_by('t.due_at', 'ASC')->order_by('t.id', 'ASC')
            ->get()->result_array();
    }

    // ----------------------------------------------------------- actions

    public function insertAction(array $row): void
    {
        $this->db->insert(self::ACTIONS, $row);
    }

    public function actions(int $instanceId): array
    {
        return $this->db->select('a.*, CASE WHEN a.actor_type = \'staff\' THEN CONCAT_WS(\' \', s.name, s.surname) END AS actor_name', false)
            ->from(self::ACTIONS . ' a')->join('staff s', 's.id = a.actor_id', 'left')
            ->where('a.instance_id', $instanceId)->order_by('a.id', 'ASC')->get()->result_array();
    }

    /** @return mixed what $work returns */
    public function transaction(callable $work)
    {
        $this->db->trans_begin();
        try {
            $result = $work();
            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving the approval.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }
}
