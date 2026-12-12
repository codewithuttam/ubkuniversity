<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * University approval engine (module M4, decision D5).
 *
 * Definitions: a versioned chain of steps per document type. A definition
 * that has been used by a document is frozen; changes ship as a new version
 * (POST with the same code), so running documents keep their chain. One
 * active definition per document type.
 *
 * Each step names its approver:
 *   position  holders of a position (uni_user_scopes) at the document's
 *             unit, else the nearest unit above it; or at the university root
 *   staff     one named staff member
 *   role      every active staff member with that ERP role
 * and may apply only inside an amount band (DECIMAL; a document without an
 * amount skips banded steps). Approvers are resolved when the step starts and
 * written to uni_workflow_tasks, so the inbox is one indexed query. A step
 * with nobody to approve stops the submission (409 NO_APPROVER) instead of
 * creating a document nobody can move.
 *
 * approval_rule any_one: the first approval completes the step (the other
 * tasks are skipped); all: every assignee must approve. Reject ends the
 * document; return sends it back to the submitter, who resubmits (the chain
 * restarts at the first step). Every event is an insert into
 * uni_workflow_actions, which triggers keep append-only.
 *
 * Definitions: admin only. Submit: admin, or staff for a unit inside their
 * scope. Approve / reject / return: the staff member holding the open task.
 *
 * Modules that own a document type (e.g. uni_regulation, uni_scheme) pass a
 * listener per type; it is called inside the same transaction every time a
 * document of that type changes status (pending, returned, approved,
 * rejected, cancelled), so the document and its approval never disagree.
 */
final class UniversityWorkflowService
{
    public const APPROVER_TYPES = ['position', 'staff', 'role', 'project_pi'];
    public const ACTIONS = ['approve', 'reject', 'return', 'comment'];
    private const CODE_PATTERN = '/^[A-Z][A-Z0-9_]{1,39}$/';
    private const DOC_TYPE_PATTERN = '/^[a-z][a-z0-9_.]{1,59}$/';
    private const MAX_STEPS = 20;
    private const MAX_AMOUNT = 9999999999999.99;

    private $model;
    private UniversityScopeService $scopes;
    /** @var callable fn(): string  now as Y-m-d H:i:s */
    private $now;
    /** @var array<string, callable> document_type => fn(int $branchId, int $documentId, string $status, int $instanceId): void */
    private array $listeners;
    /**
     * @var array<string, callable> document_type => fn(int $branchId, int $documentId): ?list<int> - the PIs of the projects on the
     *      document, for steps of type project_pi (M9-Q10); null = the document names no project, so the step is skipped.
     */
    private array $piResolvers;

    public function __construct($model, UniversityScopeService $scopes, ?callable $now = null, array $listeners = [], array $piResolvers = [])
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->listeners = $listeners;
        $this->piResolvers = $piResolvers;
    }

    // ---------------------------------------------------------- definitions

    public function definitions(array $actor): array
    {
        $this->assertReady($actor);

        return array_map(fn ($row) => $this->presentDefinition($row, null), $this->model->definitions($actor['branch_id']));
    }

    public function definitionDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $definition = $this->requireDefinition($actor, $id);

        return $this->presentDefinition($definition, $this->model->steps($id)) + ['in_use' => $this->model->definitionHasInstances($id)];
    }

    /** New definition, or a new version when the code already exists. Starts inactive. */
    public function createDefinition(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $branch = $actor['branch_id'];
        [$head, $steps] = $this->validateDefinition($actor, $input, null);

        $row = $head + ['fk_branchID' => $branch, 'version' => $this->model->nextVersion($branch, $head['code']), 'is_active' => 0, 'created_by' => $actor['id'], 'updated_by' => $actor['id']];
        $id = (int) $this->model->transaction(function () use ($row, $steps) {
            $id = $this->model->insertDefinition($row);
            $this->model->replaceSteps($id, $steps);

            return $id;
        });

        return $this->definitionDetail($actor, $id);
    }

    public function updateDefinition(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireDefinition($actor, $id);
        if ($this->model->definitionHasInstances($id)) {
            throw UniversityException::conflict('Documents already use this version. Create a new version (POST with the same code) instead.', 'DEFINITION_IN_USE');
        }
        if (array_key_exists('code', $input) && strtoupper((string) $input['code']) !== $current['code']) {
            throw UniversityException::validation(['code' => 'The code of a definition cannot change.']);
        }
        [$head, $steps] = $this->validateDefinition($actor, $input + ['code' => $current['code']], $current);
        $this->model->transaction(function () use ($id, $head, $steps, $actor, $current) {
            $this->model->updateDefinition($id, $head + ['updated_by' => $actor['id']]);
            if ($steps !== null) {
                $this->model->replaceSteps($id, $steps);
            }
            if ((int) $current['is_active'] === 1 && $head['document_type'] !== $current['document_type']) {
                $this->model->deactivateOthers($actor['branch_id'], $head['document_type'], $id);
            }

            return true;
        });

        return $this->definitionDetail($actor, $id);
    }

    /** Makes this version the one used for new documents of its type. */
    public function setActive(array $actor, int $id, bool $active): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $definition = $this->requireDefinition($actor, $id);
        if ($active && $this->model->steps($id) === []) {
            throw UniversityException::conflict('Add at least one step before activating.', 'NO_STEPS');
        }
        $this->model->transaction(function () use ($actor, $definition, $id, $active) {
            if ($active) {
                $this->model->deactivateOthers($actor['branch_id'], $definition['document_type'], $id);
            }
            $this->model->updateDefinition($id, ['is_active' => $active ? 1 : 0, 'updated_by' => $actor['id']]);

            return true;
        });

        return $this->definitionDetail($actor, $id);
    }

    // ---------------------------------------------------------------- engine

    /**
     * {document_type, document_id, org_unit_id, amount?, document_ref?}
     * $scopeChecked: the calling module has already decided the actor may
     * raise this document for the unit (e.g. the teacher of an internal-marks
     * sheet, who holds no unit scope). Never set from request input.
     */
    public function submit(array $actor, array $input, bool $scopeChecked = false): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $docType = is_string($input['document_type'] ?? null) ? strtolower(trim($input['document_type'])) : '';
        if (!preg_match(self::DOC_TYPE_PATTERN, $docType)) {
            $errors['document_type'] = 'Document type is required.';
        }
        $docId = $this->positiveInt($input['document_id'] ?? null);
        if ($docId === null) {
            $errors['document_id'] = 'Document id is required.';
        }
        $unitId = $this->positiveInt($input['org_unit_id'] ?? null);
        if ($unitId === null || $this->model->findUnit($branch, $unitId) === null) {
            $errors['org_unit_id'] = 'Choose the org unit raising the document.';
        } elseif (empty($actor['is_admin']) && !$scopeChecked && !in_array($unitId, $this->scopes->unitIdsFor($branch, $actor['id']), true)) {
            $errors['org_unit_id'] = 'You can only submit documents for units in your scope.';
        }
        $amount = $this->amount($input['amount'] ?? null, 'amount', $errors);
        $ref = isset($input['document_ref']) && is_scalar($input['document_ref']) ? mb_substr(trim((string) $input['document_ref']), 0, 60) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($this->model->openInstanceFor($branch, $docType, $docId) !== null) {
            throw UniversityException::conflict('This document is already in approval.', 'ALREADY_IN_APPROVAL');
        }
        $definition = $this->model->activeDefinition($branch, $docType);
        if ($definition === null) {
            throw UniversityException::conflict('No active approval chain for ' . $docType . '. Ask the administrator to set one up.', 'NO_WORKFLOW');
        }

        $now = ($this->now)();
        $id = (int) $this->model->transaction(function () use ($actor, $branch, $definition, $docType, $docId, $ref, $unitId, $amount, $now) {
            $id = $this->model->insertInstance([
                'fk_branchID' => $branch, 'definition_id' => $definition['id'], 'document_type' => $docType, 'document_id' => $docId,
                'document_ref' => $ref ?: null, 'org_unit_id' => $unitId, 'amount' => $amount, 'current_step_no' => null, 'status' => 'pending',
                'submitted_by' => $actor['id'], 'submitted_by_type' => $this->actorType($actor), 'submitted_at' => $now,
            ]);
            $this->record($id, null, 'submit', $actor, null);
            $instance = $this->model->lockInstance($branch, $id);
            $this->notify($instance, 'pending');
            $this->startFrom($instance, 0);

            return $id;
        });

        return $this->instanceDetail($actor, $id);
    }

    /** approve | reject | return | comment by the staff member holding the open task. */
    public function act(array $actor, int $instanceId, string $action, array $input): array
    {
        $this->assertReady($actor);
        if (!in_array($action, self::ACTIONS, true)) {
            throw UniversityException::notFound('Unknown action.');
        }
        $comment = isset($input['comment']) && is_scalar($input['comment']) ? trim((string) $input['comment']) : '';
        if (in_array($action, ['reject', 'return', 'comment'], true) && $comment === '') {
            throw UniversityException::validation(['comment' => 'Please give a reason.']);
        }
        if (mb_strlen($comment) > 2000) {
            throw UniversityException::validation(['comment' => 'Up to 2000 characters.']);
        }
        $branch = $actor['branch_id'];
        $this->requireInstance($actor, $instanceId);

        $this->model->transaction(function () use ($actor, $branch, $instanceId, $action, $comment) {
            $instance = $this->model->lockInstance($branch, $instanceId);
            if ($action === 'comment') {
                if (!$this->canSee($actor, $instance)) {
                    throw UniversityException::notFound('Document not found.');
                }
                $this->record($instanceId, $instance['current_step_no'] === null ? null : (int) $instance['current_step_no'], 'comment', $actor, $comment);

                return true;
            }
            if ($instance['status'] !== 'pending') {
                throw UniversityException::conflict('This document is ' . $instance['status'] . '.', 'INVALID_STATUS');
            }
            $stepNo = (int) $instance['current_step_no'];
            $task = !empty($actor['is_admin']) ? null : $this->model->openTaskFor($instanceId, $stepNo, $actor['id']);
            if ($task === null) {
                throw new UniversityException(403, 'This document is not waiting for your approval.', 'NOT_YOUR_TASK');
            }
            $step = $this->model->step((int) $instance['definition_id'], $stepNo);
            $now = ($this->now)();
            $this->model->closeTask((int) $task['id'], 'done', $now);
            $this->record($instanceId, $stepNo, $action, $actor, $comment === '' ? null : $comment);

            if ($action === 'approve') {
                if ($step['approval_rule'] === 'any_one') {
                    $this->model->closeOpenTasks($instanceId, 'skipped', $now);
                }
                if ($this->model->openTaskCount($instanceId) === 0) {
                    $this->startFrom($instance, $stepNo);
                }

                return true;
            }
            if ($action === 'return' && (int) $step['can_return'] !== 1) {
                throw UniversityException::conflict('This step does not allow sending the document back.', 'RETURN_NOT_ALLOWED');
            }
            $this->model->closeOpenTasks($instanceId, 'cancelled', $now);
            $this->model->updateInstance($instanceId, $action === 'reject'
                ? ['status' => 'rejected', 'current_step_no' => null, 'completed_at' => $now]
                : ['status' => 'returned', 'current_step_no' => null]);
            $this->notify($instance, $action === 'reject' ? 'rejected' : 'returned');

            return true;
        });

        return $this->instanceDetail($actor, $instanceId);
    }

    /** The submitter sends a returned document again (amount may change). The chain restarts. */
    public function resubmit(array $actor, int $instanceId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireInstance($actor, $instanceId);
        $errors = [];
        $amount = array_key_exists('amount', $input) ? $this->amount($input['amount'], 'amount', $errors) : false;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $instanceId, $amount, $input) {
            $instance = $this->model->lockInstance($branch, $instanceId);
            if (!$this->isSubmitter($actor, $instance)) {
                throw new UniversityException(403, 'Only the person who submitted the document can resubmit it.', 'FORBIDDEN');
            }
            if ($instance['status'] !== 'returned') {
                throw UniversityException::conflict('Only a returned document can be resubmitted.', 'INVALID_STATUS');
            }
            $change = ['status' => 'pending'];
            if ($amount !== false) {
                $change['amount'] = $amount;
                $instance['amount'] = $amount;
            }
            $this->model->updateInstance($instanceId, $change);
            $comment = isset($input['comment']) && is_scalar($input['comment']) ? mb_substr(trim((string) $input['comment']), 0, 2000) : null;
            $this->record($instanceId, null, 'resubmit', $actor, $comment ?: null);
            $this->notify($instance, 'pending');
            $this->startFrom(['status' => 'pending'] + $instance, 0);

            return true;
        });

        return $this->instanceDetail($actor, $instanceId);
    }

    /** The submitter or the administrator withdraws a pending / returned document. */
    public function cancel(array $actor, int $instanceId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireInstance($actor, $instanceId);
        $this->model->transaction(function () use ($actor, $branch, $instanceId, $input) {
            $instance = $this->model->lockInstance($branch, $instanceId);
            if (empty($actor['is_admin']) && !$this->isSubmitter($actor, $instance)) {
                throw new UniversityException(403, 'Only the submitter or the administrator can cancel this document.', 'FORBIDDEN');
            }
            if (!in_array($instance['status'], ['pending', 'returned'], true)) {
                throw UniversityException::conflict('This document is ' . $instance['status'] . '.', 'INVALID_STATUS');
            }
            $now = ($this->now)();
            $this->model->closeOpenTasks($instanceId, 'cancelled', $now);
            $this->model->updateInstance($instanceId, ['status' => 'cancelled', 'current_step_no' => null, 'completed_at' => $now]);
            $this->notify($instance, 'cancelled');
            $comment = isset($input['comment']) && is_scalar($input['comment']) ? mb_substr(trim((string) $input['comment']), 0, 2000) : null;
            $this->record($instanceId, null, 'cancel', $actor, $comment ?: null);

            return true;
        });

        return $this->instanceDetail($actor, $instanceId);
    }

    /**
     * M15 only (M15-Q11): a body decided a document whose open task its
     * assignee had placed before it. Acts on the task as that assignee with
     * approve | reject | return and the resolution quoted in $comment, through
     * act(). Runs inside the caller's transaction. A task that is no longer
     * open on the current step (reassigned, closed, document moved on), or a
     * return on a step that does not allow it, is left alone.
     *
     * @return array{done: bool, note: string, status: ?string}
     */
    public function actAsAssignee(int $branchId, int $taskId, string $action, string $comment): array
    {
        if (!in_array($action, ['approve', 'reject', 'return'], true)) {
            throw UniversityException::notFound('Unknown action.');
        }
        $task = $this->model->findTask($taskId);
        $instance = $task === null ? null : $this->model->findInstance($branchId, (int) $task['instance_id']);
        if ($task === null || $instance === null) {
            return ['done' => false, 'note' => 'The approval task no longer exists.', 'status' => null];
        }
        if ($task['status'] !== 'open' || $instance['status'] !== 'pending' || (int) $instance['current_step_no'] !== (int) $task['step_no']) {
            return ['done' => false, 'note' => 'The approval task was closed or moved on before the decision; it was left as it is.', 'status' => $instance['status']];
        }
        if ($action === 'return' && (int) ($this->model->step((int) $instance['definition_id'], (int) $task['step_no'])['can_return'] ?? 0) !== 1) {
            return ['done' => false, 'note' => 'This approval step does not allow sending the document back; the task is still open.', 'status' => $instance['status']];
        }
        $actor = ['id' => (int) $task['assignee_staff_id'], 'branch_id' => $branchId, 'is_admin' => false, 'ip' => null];
        $detail = $this->act($actor, (int) $instance['id'], $action, ['comment' => mb_substr($comment, 0, 2000)]);

        return ['done' => true, 'note' => ucfirst($action === 'approve' ? 'approved' : ($action === 'reject' ? 'rejected' : 'returned')) . ' in the approval chain.',
            'status' => $detail['status']];
    }

    // ---------------------------------------------------------------- reads

    /** Open tasks of the signed-in staff member, oldest deadline first. */
    public function inbox(array $actor): array
    {
        $this->assertReady($actor);
        if (!empty($actor['is_admin'])) {
            return [];
        }
        $now = ($this->now)();
        $out = [];
        foreach ($this->model->inbox($actor['branch_id'], $actor['id']) as $row) {
            $out[] = [
                'task_id' => (int) $row['id'], 'instance_id' => (int) $row['instance_id'], 'step_no' => (int) $row['step_no'], 'step_name' => $row['step_name'],
                'document_type' => $row['document_type'], 'document_id' => (int) $row['document_id'], 'document_ref' => $row['document_ref'],
                'org_unit_name' => $row['org_unit_name'], 'amount' => $row['amount'], 'submitted_at' => $row['submitted_at'],
                'due_at' => $row['due_at'], 'overdue' => $row['due_at'] !== null && $row['due_at'] < $now,
            ];
        }

        return $out;
    }

    /** Filters: status, document_type. Admin sees all; staff see what they submitted or were asked to approve. */
    public function instances(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (isset($filters['status']) && in_array($filters['status'], ['pending', 'returned', 'approved', 'rejected', 'cancelled'], true)) {
            $clean['status'] = $filters['status'];
        }
        if (isset($filters['document_type']) && is_string($filters['document_type']) && preg_match(self::DOC_TYPE_PATTERN, $filters['document_type'])) {
            $clean['document_type'] = $filters['document_type'];
        }
        $staffId = empty($actor['is_admin']) ? $actor['id'] : null;

        return array_map([$this, 'presentInstance'], $this->model->instances($actor['branch_id'], $clean, $staffId));
    }

    public function instanceDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $instance = $this->requireInstance($actor, $id);
        $steps = $this->applicableSteps((int) $instance['definition_id'], $instance['amount']);

        return $this->presentInstance($instance) + [
            'steps' => array_map(fn ($s) => ['step_no' => (int) $s['step_no'], 'name' => $s['name'], 'approver_type' => $s['approver_type'], 'position_code' => $s['position_code'], 'approval_rule' => $s['approval_rule']], $steps),
            'tasks' => array_map(fn ($t) => ['id' => (int) $t['id'], 'step_no' => (int) $t['step_no'], 'assignee_staff_id' => (int) $t['assignee_staff_id'], 'assignee_name' => $t['assignee_name'] ?? null, 'status' => $t['status'], 'due_at' => $t['due_at'], 'completed_at' => $t['completed_at']], $this->model->tasks($id)),
            'actions' => array_map(fn ($a) => ['step_no' => $a['step_no'] === null ? null : (int) $a['step_no'], 'action' => $a['action'], 'actor_id' => (int) $a['actor_id'], 'actor_type' => $a['actor_type'], 'actor_name' => $a['actor_name'] ?? null, 'comment' => $a['comment'], 'acted_at' => $a['acted_at']], $this->model->actions($id)),
            'my_task_open' => empty($actor['is_admin']) && $instance['current_step_no'] !== null && $this->model->openTaskFor($id, (int) $instance['current_step_no'], $actor['id']) !== null,
        ];
    }

    // ------------------------------------------------------------- internals

    /**
     * Starts the first applicable step after $afterStepNo, or approves the
     * document when none is left. Runs inside the caller's transaction.
     */
    private function startFrom(array $instance, int $afterStepNo): void
    {
        $id = (int) $instance['id'];
        $now = ($this->now)();
        foreach ($this->applicableSteps((int) $instance['definition_id'], $instance['amount']) as $step) {
            if ((int) $step['step_no'] <= $afterStepNo) {
                continue;
            }
            $assignees = $this->resolve($instance, $step);
            if ($assignees === null) {
                continue;
            }
            if ($assignees === []) {
                throw UniversityException::conflict('Nobody can approve step ' . $step['step_no'] . ' (' . $step['name'] . ') for this unit. Assign the position or approver first.', 'NO_APPROVER');
            }
            $due = $step['sla_hours'] === null ? null : date('Y-m-d H:i:s', strtotime($now) + 3600 * (int) $step['sla_hours']);
            foreach ($assignees as $staffId) {
                $this->model->insertTask(['instance_id' => $id, 'step_no' => (int) $step['step_no'], 'assignee_staff_id' => $staffId, 'status' => 'open', 'due_at' => $due]);
            }
            $this->model->updateInstance($id, ['current_step_no' => (int) $step['step_no']]);

            return;
        }
        $this->model->updateInstance($id, ['status' => 'approved', 'current_step_no' => null, 'completed_at' => $now]);
        $this->record($id, null, 'approve', ['id' => 0, 'is_admin' => false, 'system' => true], 'All approval steps are complete.');
        $this->notify($instance, 'approved');
    }

    /** Tells the module that owns the document about its new status (same transaction). */
    private function notify(array $instance, string $status): void
    {
        $listener = $this->listeners[$instance['document_type']] ?? null;
        if ($listener !== null) {
            $listener((int) $instance['fk_branchID'], (int) $instance['document_id'], $status, (int) $instance['id']);
        }
    }

    /** Steps whose amount band contains $amount (banded steps are skipped without an amount). */
    private function applicableSteps(int $definitionId, $amount): array
    {
        $out = [];
        foreach ($this->model->steps($definitionId) as $step) {
            $banded = $step['min_amount'] !== null || $step['max_amount'] !== null;
            if ($banded && ($amount === null
                || ($step['min_amount'] !== null && self::paise($amount) < self::paise($step['min_amount']))
                || ($step['max_amount'] !== null && self::paise($amount) > self::paise($step['max_amount'])))) {
                continue;
            }
            $out[] = $step;
        }

        return $out;
    }

    /**
     * @return list<int>|null staff ids, without the submitter unless self-approval is allowed; null = skip the step (project_pi on a
     *         document without a project, or the only PI is the submitter, who raised it)
     */
    private function resolve(array $instance, array $step): ?array
    {
        $branch = (int) $instance['fk_branchID'];
        switch ($step['approver_type']) {
            case 'position':
                $ids = $this->scopes->holdersFor($branch, (int) $instance['org_unit_id'], (string) $step['position_code'], $step['position_search'] !== 'university');
                break;
            case 'staff':
                $ids = $this->model->staffActive($branch, (int) $step['staff_id']) ? [(int) $step['staff_id']] : [];
                break;
            case 'project_pi':
                $resolver = $this->piResolvers[$instance['document_type']] ?? null;
                $pis = $resolver === null ? null : $resolver($branch, (int) $instance['document_id']);
                if ($pis === null) {
                    return null;
                }
                $ids = array_values(array_filter(array_unique(array_map('intval', $pis)), fn (int $id) => $this->model->staffActive($branch, $id)));
                if ($instance['submitted_by_type'] === 'staff' && $ids === [(int) $instance['submitted_by']] && (int) $step['allow_self_approval'] !== 1) {
                    return null;
                }
                break;
            default:
                $ids = $this->model->roleHolders($branch, (int) $step['role_id']);
        }
        if ((int) $step['allow_self_approval'] !== 1 && $instance['submitted_by_type'] === 'staff') {
            $ids = array_values(array_diff($ids, [(int) $instance['submitted_by']]));
        }

        return $ids;
    }

    /** @return array{0: array, 1: ?list<array>} head row and steps (null = steps not sent on update) */
    private function validateDefinition(array $actor, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $code = strtoupper(trim((string) $pick('code')));
        if (!preg_match(self::CODE_PATTERN, $code)) {
            $errors['code'] = 'Code: 2-40 capital letters, digits or underscore, starting with a letter.';
        }
        $name = trim((string) $pick('name'));
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Name is required (up to 150 characters).';
        }
        $docType = strtolower(trim((string) $pick('document_type')));
        if (!preg_match(self::DOC_TYPE_PATTERN, $docType)) {
            $errors['document_type'] = 'Document type: lower-case letters, digits, underscore or dot (e.g. proc_purchase_request).';
        }
        $description = $pick('description') === null ? null : trim((string) $pick('description'));
        if ($description !== null && mb_strlen($description) > 500) {
            $errors['description'] = 'Up to 500 characters.';
        }

        $steps = null;
        if ($current === null || array_key_exists('steps', $input)) {
            $steps = [];
            $list = $input['steps'] ?? null;
            if (!is_array($list) || $list === [] || count($list) > self::MAX_STEPS) {
                $errors['steps'] = 'Add 1 to ' . self::MAX_STEPS . ' steps.';
            } else {
                foreach (array_values($list) as $i => $raw) {
                    $steps[] = $this->validateStep($actor, is_array($raw) ? $raw : [], $i + 1, $errors);
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [['code' => $code, 'name' => $name, 'document_type' => $docType, 'description' => $description ?: null], $steps];
    }

    private function validateStep(array $actor, array $s, int $no, array &$errors): array
    {
        $f = 'steps.' . ($no - 1) . '.';
        $name = trim((string) ($s['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            $errors[$f . 'name'] = 'Step name is required (up to 150 characters).';
        }
        $type = (string) ($s['approver_type'] ?? '');
        $row = ['step_no' => $no, 'name' => $name, 'approver_type' => $type, 'position_code' => null, 'position_search' => 'unit_then_ancestors', 'staff_id' => null, 'role_id' => null];
        if ($type === 'position') {
            $position = $this->model->position((string) ($s['position_code'] ?? ''));
            if ($position === null || $position['status'] !== 'active') {
                $errors[$f . 'position_code'] = 'Choose an active position.';
            }
            $row['position_code'] = (string) ($s['position_code'] ?? '');
            $row['position_search'] = ($s['position_search'] ?? 'unit_then_ancestors') === 'university' ? 'university' : 'unit_then_ancestors';
        } elseif ($type === 'staff') {
            $row['staff_id'] = $this->positiveInt($s['staff_id'] ?? null);
            if ($row['staff_id'] === null || !$this->model->staffActive($actor['branch_id'], $row['staff_id'])) {
                $errors[$f . 'staff_id'] = 'Choose an active staff member.';
            }
        } elseif ($type === 'role') {
            $row['role_id'] = $this->positiveInt($s['role_id'] ?? null);
            if ($row['role_id'] === null || !$this->model->roleExists($row['role_id'])) {
                $errors[$f . 'role_id'] = 'Choose an ERP role.';
            }
        } elseif ($type === 'project_pi' && $this->model->approverTypeAllowed('project_pi')) {
            // The PI of the project(s) on the document (M9-Q10); the step is skipped when it names no project.
        } else {
            $errors[$f . 'approver_type'] = 'Approver type must be position, staff, role' . ($this->model->approverTypeAllowed('project_pi') ? ' or project_pi' : '') . '.';
        }
        $row['min_amount'] = $this->amount($s['min_amount'] ?? null, $f . 'min_amount', $errors);
        $row['max_amount'] = $this->amount($s['max_amount'] ?? null, $f . 'max_amount', $errors);
        if ($row['min_amount'] !== null && $row['max_amount'] !== null && self::paise($row['min_amount']) > self::paise($row['max_amount'])) {
            $errors[$f . 'max_amount'] = 'Maximum cannot be below minimum.';
        }
        $row['approval_rule'] = ($s['approval_rule'] ?? 'any_one') === 'all' ? 'all' : 'any_one';
        $sla = $s['sla_hours'] ?? null;
        $row['sla_hours'] = ($sla === null || $sla === '') ? null : (is_numeric($sla) ? (int) $sla : -1);
        if ($row['sla_hours'] !== null && ($row['sla_hours'] < 1 || $row['sla_hours'] > 8760)) {
            $errors[$f . 'sla_hours'] = 'Deadline must be 1 to 8760 hours.';
        }
        $row['allow_self_approval'] = in_array($s['allow_self_approval'] ?? false, [true, 1, '1'], true) ? 1 : 0;
        $row['can_return'] = in_array($s['can_return'] ?? true, [false, 0, '0'], true) ? 0 : 1;

        return $row;
    }

    /** DECIMAL string with 2 places, or null. */
    private function amount($value, string $field, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = is_string($value) ? trim($value) : (is_int($value) || is_float($value) ? (string) $value : '');
        if (!preg_match('/^\d{1,13}(\.\d{1,2})?$/', $text) || (float) $text > self::MAX_AMOUNT) {
            $errors[$field] = 'Amount must be a positive number with up to 2 decimals.';

            return null;
        }

        $paise = self::paise($text);

        return intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Exact amount in paise from a validated DECIMAL string (no float rounding, no bcmath needed). */
    private static function paise($amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function record(int $instanceId, ?int $stepNo, string $action, array $actor, ?string $comment): void
    {
        $this->model->insertAction([
            'instance_id' => $instanceId, 'step_no' => $stepNo, 'action' => $action,
            'actor_id' => (int) $actor['id'], 'actor_type' => !empty($actor['system']) ? 'system' : $this->actorType($actor),
            'comment' => $comment, 'ip_address' => $actor['ip'] ?? null, 'acted_at' => ($this->now)(),
        ]);
    }

    private function actorType(array $actor): string
    {
        return !empty($actor['is_admin']) ? 'admin' : 'staff';
    }

    private function isSubmitter(array $actor, array $instance): bool
    {
        return (int) $instance['submitted_by'] === (int) $actor['id'] && $instance['submitted_by_type'] === $this->actorType($actor);
    }

    private function canSee(array $actor, array $instance): bool
    {
        return !empty($actor['is_admin']) || $this->isSubmitter($actor, $instance) || $this->model->hasTaskOn((int) $instance['id'], $actor['id']);
    }

    private function requireInstance(array $actor, int $id): array
    {
        $instance = $id > 0 ? $this->model->findInstance($actor['branch_id'], $id) : null;
        if ($instance === null || !$this->canSee($actor, $instance)) {
            throw UniversityException::notFound('Document not found.');
        }

        return $instance;
    }

    private function requireDefinition(array $actor, int $id): array
    {
        $definition = $id > 0 ? $this->model->findDefinition($actor['branch_id'], $id) : null;
        if ($definition === null) {
            throw UniversityException::notFound('Approval chain not found.');
        }

        return $definition;
    }

    private function assertReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'Approvals are not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Approvals are only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function assertAdmin(array $actor): void
    {
        if (empty($actor['is_admin'])) {
            throw new UniversityException(403, 'Only the university administrator can set up approval chains.', 'FORBIDDEN');
        }
    }

    private function positiveInt($value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function presentDefinition(array $row, ?array $steps): array
    {
        $out = [
            'id' => (int) $row['id'], 'code' => $row['code'], 'version' => (int) $row['version'], 'name' => $row['name'],
            'document_type' => $row['document_type'], 'description' => $row['description'] ?? null, 'is_active' => (int) $row['is_active'] === 1,
            'step_count' => isset($row['step_count']) ? (int) $row['step_count'] : ($steps === null ? null : count($steps)),
        ];
        if ($steps !== null) {
            $out['steps'] = array_map(static fn ($s) => [
                'step_no' => (int) $s['step_no'], 'name' => $s['name'], 'approver_type' => $s['approver_type'],
                'position_code' => $s['position_code'], 'position_search' => $s['position_search'],
                'staff_id' => $s['staff_id'] === null ? null : (int) $s['staff_id'], 'role_id' => $s['role_id'] === null ? null : (int) $s['role_id'],
                'min_amount' => $s['min_amount'], 'max_amount' => $s['max_amount'], 'approval_rule' => $s['approval_rule'],
                'sla_hours' => $s['sla_hours'] === null ? null : (int) $s['sla_hours'],
                'allow_self_approval' => (int) $s['allow_self_approval'] === 1, 'can_return' => (int) $s['can_return'] === 1,
            ], $steps);
        }

        return $out;
    }

    private function presentInstance(array $row): array
    {
        return [
            'id' => (int) $row['id'], 'definition_id' => (int) $row['definition_id'], 'definition_name' => $row['definition_name'] ?? null,
            'document_type' => $row['document_type'], 'document_id' => (int) $row['document_id'], 'document_ref' => $row['document_ref'],
            'org_unit_id' => (int) $row['org_unit_id'], 'org_unit_name' => $row['org_unit_name'] ?? null,
            'amount' => $row['amount'], 'current_step_no' => $row['current_step_no'] === null ? null : (int) $row['current_step_no'],
            'status' => $row['status'], 'submitted_by' => (int) $row['submitted_by'], 'submitted_by_type' => $row['submitted_by_type'],
            'submitted_at' => $row['submitted_at'], 'completed_at' => $row['completed_at'] ?? null,
        ];
    }
}
