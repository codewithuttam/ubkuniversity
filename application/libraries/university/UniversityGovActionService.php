<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';

/**
 * M15 action taken (M15-Q10): actions on a resolution with an owner (a staff
 * member, or a position in a unit) and a due date. The secretary adds,
 * changes and drops them; the owner or the secretary marks them done with
 * the action taken. Open actions and those closed since the last report are
 * listed on the next meeting's action taken report automatically.
 */
class UniversityGovActionService
{
    use UniversityGovSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $workflow = null;
    private $pdf = null;
    private ?string $fileRoot = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityGovernance';
    }

    private function presentAction(array $a): array
    {
        return ['id' => (int) $a['id'], 'body_id' => (int) $a['body_id'], 'body_code' => $a['body_code'] ?? null, 'resolution_id' => (int) $a['resolution_id'],
            'resolution_no' => $a['resolution_no'] ?? null, 'description' => $a['description'], 'owner_kind' => $a['owner_kind'],
            'owner_staff_id' => self::intOrNull($a['owner_staff_id']), 'owner_staff_name' => $a['owner_staff_id'] === null ? null : ($this->model->staffNames([(int) $a['owner_staff_id']])[(int) $a['owner_staff_id']] ?? null),
            'owner_position_code' => $a['owner_position_code'], 'owner_position_name' => $a['owner_position_name'] ?? null, 'owner_unit_id' => self::intOrNull($a['owner_unit_id']),
            'owner_unit_name' => $a['owner_unit_name'] ?? null, 'due_date' => $a['due_date'], 'status' => $a['status'],
            'overdue' => $a['status'] === 'open' && $a['due_date'] !== null && $a['due_date'] < ($this->today)(), 'action_taken' => $a['action_taken'], 'drop_reason' => $a['drop_reason'],
            'closed_at' => $a['closed_at'], 'reported_meeting_id' => self::intOrNull($a['reported_meeting_id'])];
    }

    /** Filters: body_id, status, overdue (1), mine (1). The office sees all; secretaries their bodies'; others their own. */
    public function actions(array $actor, array $f): array
    {
        $this->assertGovReady($actor);
        $clean = [];
        if (self::id($f['body_id'] ?? null) !== null) {
            $clean['body_id'] = self::id($f['body_id']);
        }
        if (isset($f['status']) && in_array($f['status'], ['open', 'done', 'dropped'], true)) {
            $clean['status'] = $f['status'];
        }
        if (self::flag($f['overdue'] ?? null) === 1) {
            $clean['overdue_on'] = ($this->today)();
        }
        $mine = self::flag($f['mine'] ?? null) === 1 || (!$this->isGovOffice($actor) && (!isset($clean['body_id']) || !$this->isSecretaryOf($actor, $clean['body_id'])));
        if ($mine) {
            if (!empty($actor['is_admin'])) {
                return [];
            }
            $clean['owner_staff_id'] = (int) $actor['id'];
            $clean['owner_pairs'] = $this->model->positionsOfStaff($actor['branch_id'], (int) $actor['id'], ($this->today)());
        }

        return array_map([$this, 'presentAction'], $this->model->actions($actor['branch_id'], $clean));
    }

    private function isOwner(array $actor, array $a): bool
    {
        if (!empty($actor['is_admin'])) {
            return false;
        }
        if ($a['owner_kind'] === 'staff') {
            return (int) $a['owner_staff_id'] === (int) $actor['id'];
        }

        return in_array((int) $actor['id'], $this->model->holdersOn((int) $a['owner_unit_id'], (string) $a['owner_position_code'], ($this->today)()), true);
    }

    private function requireAction(array $actor, int $id, bool $lock = false): array
    {
        $a = $id > 0 ? $this->model->action($actor['branch_id'], $id, $lock) : null;
        if ($a === null || (!$this->isSecretaryOf($actor, (int) $a['body_id']) && !$this->isOwner($actor, $a) && !$this->isMemberOf($actor, (int) $a['body_id']))) {
            throw UniversityException::notFound('Action not found.');
        }

        return $a;
    }

    /** {description, owner_kind: staff|position, owner_staff_id | owner_position_code + owner_unit_id, due_date?} — secretary, on a passed resolution. */
    public function add(array $actor, int $resolutionId, array $input): array
    {
        $this->assertGovReady($actor);
        $b = $actor['branch_id'];
        $r = $resolutionId > 0 ? $this->model->resolution($b, $resolutionId) : null;
        if ($r === null) {
            throw UniversityException::notFound('Resolution not found.');
        }
        $this->assertSecretary($actor, $this->model->body($b, (int) $r['body_id']));
        if (in_array($r['decision'], ['deferred', 'not_approved', 'not_ratified'], true) || $r['status'] === 'rescinded') {
            throw UniversityException::conflict('Actions are added to resolutions that were passed and are not rescinded.', 'INVALID_STATUS');
        }
        $errors = [];
        $row = $this->actionFields($b, $input, null, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insert(UniversityGovModel::ACTIONS, $row + ['fk_branchID' => $b, 'body_id' => (int) $r['body_id'], 'resolution_id' => $resolutionId, 'status' => 'open',
            'created_by' => (int) $actor['id'], 'created_at' => ($this->now)()]);
        $this->log($actor, 'CREATE', $id, [], $row, 'Governance action on resolution ' . ($r['resolution_no'] ?? $resolutionId));

        return $this->presentAction($this->model->action($b, $id));
    }

    private function actionFields(int $b, array $input, ?array $current, array &$errors): array
    {
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $row = ['description' => $this->text($pick('description'), 1000, 'description', $errors, true, 'Description'),
            'owner_kind' => $this->choice($pick('owner_kind'), ['staff', 'position'], 'owner_kind', $errors, null, 'Owner kind'),
            'due_date' => $this->date($pick('due_date'), 'due_date', $errors, false, 'Due date'), 'owner_staff_id' => null, 'owner_position_code' => null, 'owner_unit_id' => null];
        if ($row['owner_kind'] === 'staff') {
            $row['owner_staff_id'] = self::id($pick('owner_staff_id'));
            $s = $row['owner_staff_id'] === null ? null : $this->model->staffRow($b, $row['owner_staff_id']);
            if ($s === null || $s['status'] !== 'Active') {
                $errors['owner_staff_id'] = 'Choose an active staff member.';
            }
        } elseif ($row['owner_kind'] === 'position') {
            $row['owner_position_code'] = is_string($pick('owner_position_code')) ? $pick('owner_position_code') : null;
            $row['owner_unit_id'] = self::id($pick('owner_unit_id'));
            if ($row['owner_position_code'] === null || $this->model->position($row['owner_position_code']) === null) {
                $errors['owner_position_code'] = 'Choose a position.';
            }
            if ($row['owner_unit_id'] === null || $this->model->unitRow($b, $row['owner_unit_id']) === null) {
                $errors['owner_unit_id'] = 'Choose the unit of the position.';
            }
        }

        return $row;
    }

    /** Same fields as add — secretary, while open. */
    public function update(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $a = $this->requireAction($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $a['body_id']));
        if ($a['status'] !== 'open') {
            throw UniversityException::conflict('Only an open action can be changed.', 'INVALID_STATUS');
        }
        $errors = [];
        $row = $this->actionFields($actor['branch_id'], $input, $a, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityGovModel::ACTIONS, ['id' => $id], $row);

        return $this->presentAction($this->model->action($actor['branch_id'], $id));
    }

    /** {action_taken} — the owner or the secretary. */
    public function complete(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $a = $this->requireAction($actor, $id);
        if (!$this->isOwner($actor, $a) && !$this->isSecretaryOf($actor, (int) $a['body_id'])) {
            throw new UniversityException(403, 'Only the owner of the action or the secretary can close it.', 'FORBIDDEN');
        }
        $errors = [];
        $text = self::longText($input['action_taken'] ?? null, 5000, 'action_taken', $errors, true, 'Action taken');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $this->close($actor, $a, ['status' => 'done', 'action_taken' => $text]);
    }

    /** {reason} — secretary. */
    public function drop(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $a = $this->requireAction($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $a['body_id']));
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $this->close($actor, $a, ['status' => 'dropped', 'drop_reason' => $reason]);
    }

    private function close(array $actor, array $a, array $change): array
    {
        $this->model->transaction(function () use ($actor, $a, $change) {
            $a = $this->model->action($actor['branch_id'], (int) $a['id'], true);
            if ($a['status'] !== 'open') {
                throw UniversityException::conflict('This action is already ' . $a['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityGovModel::ACTIONS, ['id' => (int) $a['id']], $change + ['closed_by' => (int) $actor['id'], 'closed_at' => ($this->now)()]);

            return true;
        });
        $this->log($actor, 'UPDATE', (int) $a['id'], [], $change, 'Governance action ' . $change['status']);

        return $this->presentAction($this->model->action($actor['branch_id'], (int) $a['id']));
    }
}
