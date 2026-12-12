<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';

/**
 * M15 agenda items (M15-Q6, Q7, Q11): the pool of each body, proposals by
 * staff for units in their M3 scope that the body covers, acceptance or
 * return by the member secretary, withdrawal, papers, conflict-of-interest
 * declarations, and placing an open M4 task before a body (the task stays
 * open until the body's resolution acts on it). Confidential items are seen
 * only by members, the office and the proposer.
 */
class UniversityGovItemService
{
    use UniversityGovSupport;

    private const PROPOSAL_KINDS = ['approval', 'recommendation', 'information', 'other'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;
    private ?string $fileRoot;
    private $workflow = null;
    private $pdf = null;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->auditModule = 'UniversityGovernance';
    }

    // ---------------------------------------------------------------- reads

    /** Filters: body_id, status, mine (items I proposed). Only items the actor may see. */
    public function pool(array $actor, array $f): array
    {
        $this->assertGovReady($actor);
        $clean = [];
        if (self::id($f['body_id'] ?? null) !== null) {
            $clean['body_id'] = self::id($f['body_id']);
        }
        $statuses = ['proposed', 'accepted', 'returned', 'placed', 'deferred', 'decided', 'withdrawn'];
        $clean['status'] = isset($f['status']) && in_array($f['status'], $statuses, true) ? $f['status'] : ['proposed', 'accepted', 'returned', 'deferred'];
        if (self::flag($f['mine'] ?? null) === 1) {
            $clean['proposed_by'] = (int) $actor['id'];
            $clean['proposed_by_type'] = self::actorKind($actor);
        }
        if (isset($f['q']) && is_string($f['q'])) {
            $clean['q'] = mb_substr(trim($f['q']), 0, 100);
        }
        $out = [];
        foreach ($this->model->items($actor['branch_id'], $clean) as $i) {
            if ($this->canSeeItem($actor, $i)) {
                $out[] = $this->presentItem($i, false);
            }
        }

        return $out;
    }

    public function item(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $item = $this->requireItem($actor, $id);
        $b = $actor['branch_id'];
        $resolutions = $this->model->resolutions($b, ['item_id' => $id]);
        $from = $this->model->resolutionCreating($id);
        [$decisions] = $this->allowedDecisions($item);

        return $this->presentItem($item) + [
            'papers' => array_map(static fn ($p) => ['id' => (int) $p['id'], 'title' => $p['title'], 'file_name' => $p['file_name'], 'size_bytes' => (int) $p['size_bytes'],
                'uploaded_at' => $p['uploaded_at']], $this->model->papers([$id])),
            'interests' => array_map(static fn ($x) => ['id' => (int) $x['id'], 'member_id' => (int) $x['member_id'], 'nature' => $x['nature'], 'declared_at' => $x['declared_at']],
                $this->model->interests([$id])),
            'resolutions' => array_map([$this, 'presentResolution'], $resolutions),
            'recommended_by_resolution_id' => $from === null ? null : (int) $from['id'],
            'allowed_decisions' => $decisions,
            'can_manage' => $this->isSecretaryOf($actor, (int) $item['body_id']), 'is_proposer' => $this->isProposer($actor, $item)];
    }

    // ---------------------------------------------------------------- proposals

    /** True when the body's unit is the proposing unit or above it (the body covers the unit). */
    private function bodyCovers(int $branchId, array $body, int $unitId): bool
    {
        $unit = $this->model->unitRow($branchId, $unitId);
        $bodyUnit = $this->model->unitRow($branchId, (int) $body['org_unit_id']);

        return $unit !== null && $bodyUnit !== null && str_starts_with((string) $unit['path'], (string) $bodyUnit['path']);
    }

    private function inScope(array $actor, int $unitId): bool
    {
        return $this->scopes !== null && in_array($unitId, $this->scopes->unitIdsFor($actor['branch_id'], (int) $actor['id']), true);
    }

    /**
     * {body_id, kind?, matter_type_id?, title, background?, proposal?, proposing_unit_id, is_confidential?, document_type?, document_id?, document_ref?}.
     * The office and the body's secretary add items straight to the pool (accepted); other staff propose for a unit in their scope that the body covers.
     */
    public function propose(array $actor, array $input): array
    {
        $this->assertGovReady($actor);
        $body = $this->requireBody($actor, $input['body_id'] ?? null);
        self::assertBodyActive($body);
        $b = $actor['branch_id'];
        $secretary = $this->isSecretaryOf($actor, (int) $body['id']);
        $errors = [];
        $row = $this->itemFields($body, $input, null, $errors);
        $unitId = self::id($input['proposing_unit_id'] ?? null) ?? ($secretary ? (int) $body['org_unit_id'] : null);
        if ($unitId === null || $this->model->unitRow($b, $unitId) === null) {
            $errors['proposing_unit_id'] = 'Choose the unit proposing the item.';
        } elseif (!$secretary && (!$this->inScope($actor, $unitId) || !$this->bodyCovers($b, $body, $unitId))) {
            $errors['proposing_unit_id'] = 'You can propose items for units in your scope, to a body that covers that unit.';
        }
        foreach (['document_type' => 60, 'document_ref' => 60] as $k => $max) {
            $row[$k] = $this->text($input[$k] ?? null, $max, $k, $errors, false, ucfirst(str_replace('_', ' ', $k)));
        }
        $row['document_id'] = self::id($input['document_id'] ?? null);
        if ($row['document_id'] !== null && $row['document_type'] === null) {
            $errors['document_type'] = 'Give the document type with the document id.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $now = ($this->now)();
        $id = $this->model->insert(UniversityGovModel::ITEMS, $row + ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'proposing_unit_id' => $unitId,
            'source' => $secretary ? 'secretary' : 'proposal', 'status' => $secretary ? 'accepted' : 'proposed', 'proposed_by' => (int) $actor['id'],
            'proposed_by_type' => self::actorKind($actor), 'accepted_by' => $secretary ? (int) $actor['id'] : null, 'accepted_at' => $secretary ? $now : null, 'created_at' => $now]);
        $this->log($actor, 'CREATE', $id, [], $row, 'Governance item for ' . $body['code']);

        return $this->item($actor, $id);
    }

    private function itemFields(array $body, array $input, ?array $current, array &$errors): array
    {
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $row = ['kind' => $this->choice($pick('kind'), self::PROPOSAL_KINDS, 'kind', $errors, 'approval', 'Kind'),
            'title' => $this->text($pick('title'), 300, 'title', $errors, true, 'Title'),
            'background' => self::longText($pick('background'), 30000, 'background', $errors, false, 'Background'),
            'proposal' => self::longText($pick('proposal'), 30000, 'proposal', $errors, false, 'Proposed resolution')];
        $mt = $pick('matter_type_id');
        $row['matter_type_id'] = ($mt === null || $mt === '') ? null : self::id($mt);
        if ($mt !== null && $mt !== '' && ($row['matter_type_id'] === null
            || $this->model->row(UniversityGovModel::MATTER_TYPES, ['id' => $row['matter_type_id'], 'fk_branchID' => (int) $body['fk_branchID']]) === null)) {
            $errors['matter_type_id'] = 'Choose a matter type.';
        }
        $conf = $pick('is_confidential');
        $row['is_confidential'] = $conf === null ? (int) $body['confidential_default'] : self::flag($conf);

        return $row;
    }

    /** Proposer (while proposed or returned; a returned item goes back to proposed) or secretary (until decided). */
    public function update(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $item = $this->requireItem($actor, $id);
        $body = $this->model->body($actor['branch_id'], (int) $item['body_id']);
        $secretary = $this->isSecretaryOf($actor, (int) $body['id']);
        $proposerMay = $this->isProposer($actor, $item) && in_array($item['status'], ['proposed', 'returned'], true);
        if (!$proposerMay && !($secretary && in_array($item['status'], ['proposed', 'accepted', 'deferred', 'placed'], true))) {
            throw new UniversityException(403, 'This item cannot be changed now.', 'FORBIDDEN');
        }
        if (in_array($item['source'], ['system'], true)) {
            throw UniversityException::conflict('Automatic items cannot be edited.', 'SYSTEM_ITEM');
        }
        $errors = [];
        $row = $this->itemFields($body, $input + ['kind' => in_array($item['kind'], self::PROPOSAL_KINDS, true) ? $item['kind'] : 'other'], $item, $errors);
        if (!in_array($item['kind'], self::PROPOSAL_KINDS, true)) {
            unset($row['kind']);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($item['status'] === 'returned' && !$secretary) {
            $row += ['status' => 'proposed', 'return_reason' => null];
        }
        $this->model->update(UniversityGovModel::ITEMS, ['id' => $id], $row);
        $this->log($actor, 'UPDATE', $id, $item, $row, 'Governance item updated');

        return $this->item($actor, $id);
    }

    /** proposed -> accepted — secretary. */
    public function accept(array $actor, int $id): array
    {
        return $this->secretaryMove($actor, $id, ['proposed'], ['status' => 'accepted', 'accepted_by' => (int) $actor['id'], 'accepted_at' => ($this->now)()], 'accept');
    }

    /** {reason} proposed / accepted -> returned to the proposer — secretary. */
    public function returnItem(array $actor, int $id, array $input): array
    {
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $this->secretaryMove($actor, $id, ['proposed', 'accepted', 'deferred'], ['status' => 'returned', 'return_reason' => $reason], 'return');
    }

    private function secretaryMove(array $actor, int $id, array $from, array $change, string $what): array
    {
        $this->assertGovReady($actor);
        $item = $this->requireItem($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $item['body_id']));
        $this->model->transaction(function () use ($actor, $id, $from, $change) {
            $item = $this->model->item($actor['branch_id'], $id, true);
            if (!in_array($item['status'], $from, true)) {
                throw UniversityException::conflict('This item is ' . $item['status'] . '.', 'INVALID_STATUS');
            }
            if ($item['source'] === 'system') {
                throw UniversityException::conflict('Automatic items cannot be returned.', 'SYSTEM_ITEM');
            }
            if ($this->model->count(UniversityGovModel::CIRCULATIONS, ['item_id' => $id, 'status' => 'open']) > 0) {
                throw UniversityException::conflict('The item is out for a circulation vote.', 'IN_CIRCULATION');
            }
            $this->model->update(UniversityGovModel::ITEMS, ['id' => $id], $change);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, $item, $change, 'Governance item ' . $what);

        return $this->item($actor, $id);
    }

    /** Proposer or secretary, before a notice lists it (an item on a scheduled meeting comes off it). */
    public function withdraw(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $item = $this->requireItem($actor, $id);
        if (!$this->isProposer($actor, $item) && !$this->isSecretaryOf($actor, (int) $item['body_id'])) {
            throw new UniversityException(403, 'Only the proposer or the secretary can withdraw this item.', 'FORBIDDEN');
        }
        $this->model->transaction(function () use ($actor, $id) {
            $b = $actor['branch_id'];
            $item = $this->model->item($b, $id, true);
            $onMeeting = $item['meeting_id'] === null ? null : $this->model->meeting($b, (int) $item['meeting_id'], true);
            if (!in_array($item['status'], ['proposed', 'accepted', 'returned', 'deferred', 'placed'], true) || ($onMeeting !== null && $onMeeting['status'] !== 'scheduled')) {
                throw UniversityException::conflict('The item can no longer be withdrawn (it is on a noticed agenda or decided).', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityGovModel::CIRCULATIONS, ['item_id' => $id, 'status' => 'open']) > 0 || $item['source'] === 'emergency') {
                throw UniversityException::conflict('Items out for circulation and emergency ratification items cannot be withdrawn.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityGovModel::ITEMS, ['id' => $id], ['status' => 'withdrawn', 'meeting_id' => null, 'item_no' => null, 'sort_order' => 0]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], [], 'Governance item withdrawn');

        return $this->item($actor, $id);
    }

    // ---------------------------------------------------------------- papers and interests

    /** Multipart: title, file — proposer or secretary, until decided. */
    public function addPaper(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertGovReady($actor);
        $item = $this->requireItem($actor, $id);
        if (!$this->isProposer($actor, $item) && !$this->isSecretaryOf($actor, (int) $item['body_id'])) {
            throw new UniversityException(403, 'Only the proposer or the secretary can add papers.', 'FORBIDDEN');
        }
        if (in_array($item['status'], ['decided', 'withdrawn'], true)) {
            throw UniversityException::conflict('The item is ' . $item['status'] . '.', 'INVALID_STATUS');
        }
        $errors = [];
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, true, 'Title');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $u = $this->readUpload($file);
        $path = $this->storeFile($actor['branch_id'], 'papers', $u['content'], $u['ext']);
        $pid = $this->model->insert(UniversityGovModel::PAPERS, ['item_id' => $id, 'title' => $title, 'file_name' => $u['name'], 'file_path' => $path, 'mime' => $u['mime'],
            'size_bytes' => $u['size'], 'sha256' => hash('sha256', $u['content']), 'uploaded_by' => (int) $actor['id'], 'uploaded_by_type' => self::actorKind($actor),
            'uploaded_at' => ($this->now)()]);
        $this->log($actor, 'UPDATE', $pid, [], ['item_id' => $id, 'title' => $title], 'Governance agenda paper');

        return $this->item($actor, $id);
    }

    /** @return array{content: string, name: string, mime: string} — whoever may see the item. */
    public function paperFile(array $actor, int $paperId): array
    {
        $this->assertGovReady($actor);
        $p = $this->model->row(UniversityGovModel::PAPERS, ['id' => $paperId]);
        if ($p === null) {
            throw UniversityException::notFound('Paper not found.');
        }
        $this->requireItem($actor, (int) $p['item_id']);

        return ['content' => $this->readStored($p['file_path'], $p['sha256']), 'name' => $p['file_name'], 'mime' => $p['mime']];
    }

    /** Secretary or the uploader, until the item is decided. */
    public function removePaper(array $actor, int $paperId): array
    {
        $this->assertGovReady($actor);
        $p = $this->model->row(UniversityGovModel::PAPERS, ['id' => $paperId]);
        if ($p === null) {
            throw UniversityException::notFound('Paper not found.');
        }
        $item = $this->requireItem($actor, (int) $p['item_id']);
        $mine = (int) $p['uploaded_by'] === (int) $actor['id'] && $p['uploaded_by_type'] === self::actorKind($actor);
        if (!$mine && !$this->isSecretaryOf($actor, (int) $item['body_id'])) {
            throw new UniversityException(403, 'Only the secretary or the person who added the paper can remove it.', 'FORBIDDEN');
        }
        if (in_array($item['status'], ['decided', 'withdrawn'], true)) {
            throw UniversityException::conflict('Papers of a decided item stay with the record.', 'INVALID_STATUS');
        }
        $this->model->delete(UniversityGovModel::PAPERS, ['id' => $paperId]);

        return $this->item($actor, (int) $item['id']);
    }

    /** {nature, member_id? (secretary, for a member)} — a member declares an interest in an item before it is decided (M15-Q7). */
    public function declareInterest(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $item = $this->requireItem($actor, $id);
        if (in_array($item['status'], ['decided', 'withdrawn'], true)) {
            throw UniversityException::conflict('The item is ' . $item['status'] . '.', 'INVALID_STATUS');
        }
        $errors = [];
        $nature = $this->text($input['nature'] ?? null, 500, 'nature', $errors, true, 'Nature of the interest');
        $seatId = self::id($input['member_id'] ?? null);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($seatId !== null) {
            $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $item['body_id']));
            $seat = $this->model->seat($seatId);
            if ($seat === null || (int) $seat['body_id'] !== (int) $item['body_id']) {
                throw UniversityException::validation(['member_id' => 'Choose a seat of this body.']);
            }
        } else {
            $seat = $this->mySeats($actor, (int) $item['body_id'])[0] ?? null;
            if ($seat === null) {
                throw new UniversityException(403, 'Only a member of the body can declare an interest.', 'FORBIDDEN');
            }
        }
        if ($this->model->row(UniversityGovModel::INTERESTS, ['item_id' => $id, 'member_id' => (int) $seat['id']]) !== null) {
            throw UniversityException::conflict('An interest is already recorded for this member on this item.', 'ALREADY_DECLARED');
        }
        $this->model->insert(UniversityGovModel::INTERESTS, ['item_id' => $id, 'member_id' => (int) $seat['id'], 'nature' => $nature, 'declared_by' => (int) $actor['id'],
            'declared_by_type' => self::actorKind($actor), 'declared_at' => ($this->now)()]);
        $this->log($actor, 'UPDATE', $id, [], ['member_id' => (int) $seat['id'], 'nature' => $nature], 'Governance interest declared');

        return $this->item($actor, $id);
    }

    // ---------------------------------------------------------------- M4 link

    /**
     * {task_id, body_id, kind?, matter_type_id?, title?, background?, proposal?} — the assignee of an open M4 task places it before a body (M15-Q11).
     * The task stays open; when the minutes deciding it are approved, M15 acts on it quoting the resolution.
     */
    public function placeTask(array $actor, array $input): array
    {
        $this->assertGovReady($actor);
        $body = $this->requireBody($actor, $input['body_id'] ?? null);
        self::assertBodyActive($body);
        $b = $actor['branch_id'];
        $taskId = self::id($input['task_id'] ?? null);
        $task = $taskId === null ? null : $this->model->workflowTask($taskId);
        if ($task === null || (int) $task['fk_branchID'] !== $b || !empty($actor['is_admin']) || (int) $task['assignee_staff_id'] !== (int) $actor['id']) {
            throw UniversityException::notFound('Approval task not found in your inbox.');
        }
        if ($task['status'] !== 'open' || $task['instance_status'] !== 'pending' || (int) $task['current_step_no'] !== (int) $task['step_no']) {
            throw UniversityException::conflict('This approval task is no longer open.', 'TASK_CLOSED');
        }
        if ($this->model->liveItemForTask($taskId) !== null) {
            throw UniversityException::conflict('This task is already before a body.', 'ALREADY_PLACED');
        }
        $errors = [];
        $row = $this->itemFields($body, $input + ['title' => 'Approval of ' . str_replace('_', ' ', (string) $task['document_type']) . ' ' . ($task['document_ref'] ?? ('#' . $task['document_id']))],
            null, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insert(UniversityGovModel::ITEMS, $row + ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'proposing_unit_id' => (int) $task['org_unit_id'],
            'source' => 'm4_task', 'status' => 'proposed', 'workflow_task_id' => $taskId, 'workflow_instance_id' => (int) $task['instance_id'],
            'document_type' => $task['document_type'], 'document_id' => (int) $task['document_id'], 'document_ref' => $task['document_ref'],
            'proposed_by' => (int) $actor['id'], 'proposed_by_type' => 'staff', 'created_at' => ($this->now)()]);
        $this->log($actor, 'UPDATE', $id, [], ['task_id' => $taskId, 'body_id' => (int) $body['id']], 'Governance: M4 task placed before ' . $body['code']);

        return $this->item($actor, $id);
    }
}
