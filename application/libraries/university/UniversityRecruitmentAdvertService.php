<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityRecruitmentSupport.php';

/**
 * U11b requisitions and advertisements (U11b-Q2, Q3, Q4).
 *
 * - Requisition (HoD or HR) -> M4 uni_rec_requisition. Regular posts cannot
 *   exceed the vacant sanctioned posts (409 NO_VACANT_POST).
 * - Advertisement (HR): lines, fees by category -> M4 uni_rec_advertisement.
 *   Sending it for approval earmarks the next roster points of each regular
 *   line (backlog first) and turns them into category seats; a return or a
 *   rejection gives the points back. HR publishes an approved advertisement;
 *   the lines then keep their own copy of the criteria and screening scheme.
 * - Corrigenda (append-only): extend the closing date, cancel a line, or a
 *   notice. Cancelling makes the line's paid fees refundable.
 */
class UniversityRecruitmentAdvertService
{
    use UniversityFacultySupport;
    use UniversityRecruitmentSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityRecruitment';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_rec_requisition' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideRequisition($branchId, $id, $status, $instanceId);
            },
            'uni_rec_advertisement' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideAdvert($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ------------------------------------------------------------ requisitions

    /** Filters: status, org_unit_id, designation_id. HR sees all; others the units in their scope and their own. */
    public function requisitions(array $actor, array $filters = []): array
    {
        $this->assertRecReady($actor);
        $f = [];
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'approved', 'rejected', 'cancelled', 'advertised'], true)) {
            $f['status'] = $filters['status'];
        }
        foreach (['org_unit_id', 'designation_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (!$this->isHr($actor)) {
            $f['unit_ids'] = $this->scopeUnits($actor);
            $f['created_by'] = (int) $actor['id'];
        }

        return array_map([$this, 'presentRequisition'], $this->model->requisitions($actor['branch_id'], $f));
    }

    public function requisition(array $actor, int $id): array
    {
        $this->assertRecReady($actor);

        return $this->presentRequisition($this->requireRequisition($actor, $id));
    }

    /** {org_unit_id, designation_id, engagement?, posts_count, specialisation?, justification} HR, or staff whose scope covers the unit. */
    public function createRequisition(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $row = $this->validateRequisition($actor, $input);
        $id = $this->model->transaction(function () use ($actor, $row) {
            $this->model->lockRecSettings($actor['branch_id']);
            $this->assertVacant($actor['branch_id'], $row['post_id'], $row['posts_count'], null, null);

            return $this->model->insert(UniversityRecruitmentModel::REQUISITIONS, $row + ['fk_branchID' => $actor['branch_id'], 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Recruitment requisition drafted');

        return $this->requisition($actor, $id);
    }

    public function updateRequisition(array $actor, int $id, array $input): array
    {
        $this->assertRecReady($actor);
        $old = $this->requireRequisition($actor, $id);
        if ($old['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft requisition can be changed.', 'INVALID_STATUS');
        }
        $row = $this->validateRequisition($actor, $input + array_intersect_key($old, array_flip(['org_unit_id', 'designation_id', 'engagement', 'posts_count', 'specialisation', 'justification'])));
        $this->model->transaction(function () use ($actor, $id, $row) {
            $this->model->lockRecSettings($actor['branch_id']);
            $this->assertVacant($actor['branch_id'], $row['post_id'], $row['posts_count'], $id, null);
            $this->model->update(UniversityRecruitmentModel::REQUISITIONS, ['id' => $id], $row);
        });
        $this->log($actor, 'UPDATE', $id, array_intersect_key($old, $row), $row, 'Recruitment requisition changed');

        return $this->requisition($actor, $id);
    }

    public function submitRequisition(array $actor, int $id): array
    {
        $this->assertRecReady($actor);
        $this->needWorkflow();
        $this->requireRequisition($actor, $id);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockRecSettings($actor['branch_id']);
            $r = $this->model->row(UniversityRecruitmentModel::REQUISITIONS, ['id' => $id], true);
            if ($r['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft requisition can be sent for approval.', 'INVALID_STATUS');
            }
            $this->assertVacant($actor['branch_id'], $r['post_id'] === null ? null : (int) $r['post_id'], (int) $r['posts_count'], $id, null);
            if ($r['workflow_instance_id'] !== null && ($this->workflow->instanceDetail($actor, (int) $r['workflow_instance_id'])['status'] ?? null) === 'returned') {
                $this->workflow->resubmit($actor, (int) $r['workflow_instance_id'], []);
                $this->model->update(UniversityRecruitmentModel::REQUISITIONS, ['id' => $id], ['status' => 'in_approval']);

                return;
            }
            $designation = $this->model->designationName($actor['branch_id'], (int) $r['designation_id']) ?? '';
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_rec_requisition', 'document_id' => $id, 'org_unit_id' => (int) $r['org_unit_id'],
                'document_ref' => mb_substr($r['posts_count'] . ' x ' . $designation, 0, 60)], true);
            $this->model->update(UniversityRecruitmentModel::REQUISITIONS, ['id' => $id], ['status' => 'in_approval', 'workflow_instance_id' => (int) $i['id']]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Recruitment requisition sent for approval');

        return $this->requisition($actor, $id);
    }

    public function cancelRequisition(array $actor, int $id): array
    {
        $this->assertRecReady($actor);
        $r = $this->requireRequisition($actor, $id);
        if (!in_array($r['status'], ['draft', 'approved'], true) || ($r['status'] === 'approved' && !$this->isHr($actor))) {
            throw UniversityException::conflict('A draft can be cancelled by its maker or HR; an approved requisition by HR (withdraw one in approval first).', 'INVALID_STATUS');
        }
        if ($this->model->count(UniversityRecruitmentModel::LINES, ['requisition_id' => $id]) > 0) {
            throw UniversityException::conflict('The requisition is on an advertisement line.', 'REQUISITION_ADVERTISED');
        }
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockRecSettings($actor['branch_id']);
            $this->model->update(UniversityRecruitmentModel::REQUISITIONS, ['id' => $id], ['status' => 'cancelled']);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $r['status']], ['status' => 'cancelled'], 'Recruitment requisition cancelled');

        return $this->requisition($actor, $id);
    }

    public function decideRequisition(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockRecSettings($branchId);
        $r = $this->model->row(UniversityRecruitmentModel::REQUISITIONS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($r === null || $r['status'] !== 'in_approval') {
            return;
        }
        $this->model->update(UniversityRecruitmentModel::REQUISITIONS, ['id' => $id], ['status' => $status === 'approved' ? 'approved' : ($status === 'rejected' ? 'rejected' : 'draft'),
            'workflow_instance_id' => $instanceId, 'decided_at' => in_array($status, ['approved', 'rejected'], true) ? ($this->now)() : null]);
    }

    private function validateRequisition(array $actor, array $input): array
    {
        $b = $actor['branch_id'];
        $errors = [];
        $unit = ($u = self::id($input['org_unit_id'] ?? null)) === null ? null : $this->model->orgUnit($b, $u);
        if ($unit === null || !$this->canSeeUnit($actor, (int) $unit['id'])) {
            $errors['org_unit_id'] = 'Choose a unit you are responsible for.';
        }
        $designation = ($d = self::id($input['designation_id'] ?? null)) === null ? null : $this->model->designation($b, $d);
        if ($designation === null) {
            $errors['designation_id'] = 'Choose a designation of this institution.';
        }
        $row = ['engagement' => $this->choice($input['engagement'] ?? null, ['regular', 'contract', 'guest'], 'engagement', $errors, 'regular', 'Engagement'),
            'posts_count' => $this->intIn($input['posts_count'] ?? null, 1, 500, 'posts_count', $errors, 'Number of posts'),
            'specialisation' => $this->text($input['specialisation'] ?? null, 200, 'specialisation', $errors, false, 'Specialisation'),
            'justification' => $this->text($input['justification'] ?? null, 2000, 'justification', $errors, true, 'Justification')];
        $row['post_id'] = null;
        if ($errors === [] && $row['engagement'] === 'regular') {
            $post = $this->model->row(UniversityRecruitmentModel::POSTS, ['fk_branchID' => $b, 'org_unit_id' => (int) $unit['id'], 'designation_id' => (int) $designation['id'], 'status' => 'active']);
            if ($post === null) {
                $errors['designation_id'] = 'This unit has no active sanctioned post of this designation (sanctioned-posts).';
            } else {
                $row['post_id'] = (int) $post['id'];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row + ['org_unit_id' => (int) $unit['id'], 'designation_id' => (int) $designation['id']];
    }

    /** Regular recruitment cannot exceed vacant posts (caller holds the settings lock). */
    private function assertVacant(int $branchId, ?int $postId, int $count, ?int $exceptRequisition, ?int $exceptLine): void
    {
        if ($postId === null) {
            return;
        }
        $post = $this->model->row(UniversityRecruitmentModel::POSTS, ['id' => $postId]);
        $vacant = (int) $post['sanctioned'] - $this->model->filledCount($branchId, (int) $post['org_unit_id'], (int) $post['designation_id'])
            - $this->model->inProcessCount($postId, $exceptRequisition, $exceptLine);
        if ($count > $vacant) {
            throw UniversityException::conflict('Only ' . max(0, $vacant) . ' sanctioned post(s) of this designation are vacant in the unit (sanctioned ' . $post['sanctioned']
                . ', less filled and those being recruited).', 'NO_VACANT_POST');
        }
    }

    private function requireRequisition(array $actor, int $id): array
    {
        foreach ($this->model->requisitions($actor['branch_id']) as $r) {
            if ((int) $r['id'] === $id) {
                if (!$this->canSeeUnit($actor, (int) $r['org_unit_id']) && (int) $r['created_by'] !== (int) $actor['id']) {
                    break;
                }

                return $r;
            }
        }
        throw UniversityException::notFound('Requisition not found.');
    }

    private function presentRequisition(array $r): array
    {
        return ['id' => (int) $r['id'], 'org_unit_id' => (int) $r['org_unit_id'], 'unit_name' => $r['unit_name'], 'designation_id' => (int) $r['designation_id'],
            'designation_name' => $r['designation_name'], 'post_id' => $r['post_id'] === null ? null : (int) $r['post_id'], 'engagement' => $r['engagement'],
            'posts_count' => (int) $r['posts_count'], 'specialisation' => $r['specialisation'], 'justification' => $r['justification'], 'status' => $r['status'],
            'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'created_by' => (int) $r['created_by'],
            'created_at' => $r['created_at'], 'decided_at' => $r['decided_at']];
    }

    // ---------------------------------------------------------------- adverts

    /** Filters: status. HR sees all; other staff the published and closed ones. */
    public function adverts(array $actor, array $filters = []): array
    {
        $this->assertRecReady($actor);
        $f = in_array($filters['status'] ?? null, ['draft', 'in_approval', 'approved', 'rejected', 'published', 'closed', 'cancelled'], true) ? ['status' => $filters['status']] : [];
        $rows = $this->model->adverts($actor['branch_id'], $f);
        if (!$this->isHr($actor)) {
            $rows = array_values(array_filter($rows, static fn ($a) => in_array($a['status'], ['published', 'closed'], true)));
        }

        return array_map(fn ($a) => $this->presentAdvert($a) + ['line_count' => (int) $a['line_count']], $rows);
    }

    public function advert(array $actor, int $id): array
    {
        $this->assertRecReady($actor);
        $a = $this->requireAdvert($actor, $id);
        if (!$this->isHr($actor) && !in_array($a['status'], ['published', 'closed'], true)) {
            throw UniversityException::notFound('Advertisement not found.');
        }

        return $this->advertDetail($a);
    }

    /** {advert_no, title, description?, opens_on, closes_at (YYYY-MM-DD HH:MM[:SS]), hardcopy_by?, org_unit_id?} HR. */
    public function createAdvert(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $row = $this->validateAdvert($actor, $input);
        $id = $this->model->transaction(function () use ($actor, $row) {
            $this->model->lockRecSettings($actor['branch_id']);
            if ($this->model->row(UniversityRecruitmentModel::ADVERTS, ['fk_branchID' => $actor['branch_id'], 'advert_no' => $row['advert_no']]) !== null) {
                throw UniversityException::validation(['advert_no' => 'This advertisement number is used already.']);
            }

            return $this->model->insert(UniversityRecruitmentModel::ADVERTS, $row + ['fk_branchID' => $actor['branch_id'], 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Recruitment advertisement drafted');

        return $this->advert($actor, $id);
    }

    public function updateAdvert(array $actor, int $id, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $old = $this->requireDraft($actor, $id);
        $row = $this->validateAdvert($actor, $input + array_intersect_key($old, array_flip(['advert_no', 'title', 'description', 'opens_on', 'closes_at', 'hardcopy_by', 'org_unit_id'])));
        $this->model->transaction(function () use ($actor, $id, $row) {
            $this->model->lockRecSettings($actor['branch_id']);
            $dup = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['fk_branchID' => $actor['branch_id'], 'advert_no' => $row['advert_no']]);
            if ($dup !== null && (int) $dup['id'] !== $id) {
                throw UniversityException::validation(['advert_no' => 'This advertisement number is used already.']);
            }
            $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $id], $row);
        });
        $this->log($actor, 'UPDATE', $id, array_intersect_key($old, $row), $row, 'Recruitment advertisement changed');

        return $this->advert($actor, $id);
    }

    /**
     * {id?, requisition_id?, org_unit_id, designation_id, engagement?, specialisation?, posts_count, level_id?, pwd_identified?, criteria_set_id?, scheme_id?,
     *  screening_weight?, interview_weight?, shortlist_rule?, shortlist_value?, seats? (contract / guest: [{category_id, seats, pwd_seats?}])} Draft advertisements only.
     */
    public function saveLine(array $actor, int $advertId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->requireDraft($actor, $advertId);
        $b = $actor['branch_id'];
        $lineId = self::id($input['id'] ?? null);
        $old = $lineId === null ? null : $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $lineId, 'advert_id' => $advertId]);
        if ($lineId !== null && $old === null) {
            throw UniversityException::notFound('Line not found.');
        }
        if ($old !== null) {
            $input += array_intersect_key($old, array_flip(['requisition_id', 'org_unit_id', 'designation_id', 'engagement', 'specialisation', 'posts_count', 'level_id', 'pwd_identified',
                'criteria_set_id', 'scheme_id', 'screening_weight', 'interview_weight', 'shortlist_rule', 'shortlist_value']));
        }
        $errors = [];
        $req = null;
        if (($rid = self::id($input['requisition_id'] ?? null)) !== null) {
            $req = $this->model->row(UniversityRecruitmentModel::REQUISITIONS, ['id' => $rid, 'fk_branchID' => $b]);
            if ($req === null || $req['status'] !== 'approved') {
                $errors['requisition_id'] = 'Choose an approved requisition.';
                $req = null;
            } else {
                $input['org_unit_id'] = $req['org_unit_id'];
                $input['designation_id'] = $req['designation_id'];
                $input['engagement'] = $req['engagement'];
                $input['specialisation'] ??= $req['specialisation'];
                $input['posts_count'] ??= $req['posts_count'];
            }
        }
        $unit = ($u = self::id($input['org_unit_id'] ?? null)) === null ? null : $this->model->orgUnit($b, $u);
        if ($unit === null) {
            $errors['org_unit_id'] = 'Choose an org unit.';
        }
        $designation = ($d = self::id($input['designation_id'] ?? null)) === null ? null : $this->model->designation($b, $d);
        if ($designation === null) {
            $errors['designation_id'] = 'Choose a designation.';
        }
        $row = ['engagement' => $this->choice($input['engagement'] ?? null, ['regular', 'contract', 'guest'], 'engagement', $errors, 'regular', 'Engagement'),
            'specialisation' => $this->text($input['specialisation'] ?? null, 200, 'specialisation', $errors, false, 'Specialisation'),
            'posts_count' => $this->intIn($input['posts_count'] ?? null, 1, 500, 'posts_count', $errors, 'Posts'),
            'pwd_identified' => array_key_exists('pwd_identified', $input) ? self::flag($input['pwd_identified']) : 1,
            'screening_weight' => $this->decimal($input['screening_weight'] ?? '0', 2, '100', 'screening_weight', $errors, true, 'Screening weight'),
            'interview_weight' => $this->decimal($input['interview_weight'] ?? '100', 2, '100', 'interview_weight', $errors, true, 'Interview weight'),
            'shortlist_rule' => $this->choice($input['shortlist_rule'] ?? null, ['all', 'cutoff', 'ratio'], 'shortlist_rule', $errors, 'all', 'Shortlist rule')];
        $row['shortlist_value'] = $row['shortlist_rule'] === 'all' ? null : $this->decimal($input['shortlist_value'] ?? null, 2, '10000', 'shortlist_value', $errors, true, 'Shortlist value');
        if ($row['screening_weight'] !== null && $row['interview_weight'] !== null && self::scaled($row['screening_weight'], 2) + self::scaled($row['interview_weight'], 2) !== 10000) {
            $errors['interview_weight'] = 'Screening and interview weights must total 100.';
        }
        $row['level_id'] = null;
        if (($l = self::id($input['level_id'] ?? null)) !== null) {
            $this->levelRow($b, $l) === null ? $errors['level_id'] = 'Choose a pay level.' : $row['level_id'] = $l;
        }
        $row['criteria_set_id'] = null;
        if (($c = self::id($input['criteria_set_id'] ?? null)) !== null) {
            $this->model->row(UniversityRecruitmentModel::CRITERIA_SETS, ['id' => $c, 'fk_branchID' => $b, 'status' => 'active']) === null
                ? $errors['criteria_set_id'] = 'Choose an active criteria set.' : $row['criteria_set_id'] = $c;
        }
        $row['scheme_id'] = null;
        if (($s = self::id($input['scheme_id'] ?? null)) !== null) {
            $this->model->row(UniversityRecruitmentModel::SCHEMES, ['id' => $s, 'fk_branchID' => $b, 'status' => 'active']) === null
                ? $errors['scheme_id'] = 'Choose an active screening scheme.' : $row['scheme_id'] = $s;
        }
        if (in_array($row['shortlist_rule'], ['cutoff'], true) && $row['scheme_id'] === null) {
            $errors['scheme_id'] = 'A cut-off needs a screening scheme.';
        }
        $row['post_id'] = null;
        if ($errors === [] && $row['engagement'] === 'regular') {
            $post = $this->model->row(UniversityRecruitmentModel::POSTS, ['fk_branchID' => $b, 'org_unit_id' => (int) $unit['id'], 'designation_id' => (int) $designation['id'], 'status' => 'active']);
            if ($post === null) {
                $errors['designation_id'] = 'Regular posts need an active sanctioned post of this designation in the unit.';
            } else {
                $row['post_id'] = (int) $post['id'];
                $row['level_id'] ??= $post['level_id'] === null ? null : (int) $post['level_id'];
                $row['pwd_identified'] = (int) $post['pwd_identified'] === 1 ? $row['pwd_identified'] : 0;
            }
        }
        if ($req !== null && $row['posts_count'] !== null && $row['posts_count'] > (int) $req['posts_count']) {
            $errors['posts_count'] = 'The requisition is for ' . $req['posts_count'] . ' post(s).';
        }
        $seats = null;
        if ($row['engagement'] !== 'regular' && array_key_exists('seats', $input)) {
            $seats = $this->manualSeats($b, $input['seats'], (int) ($row['posts_count'] ?? 0), $errors);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row += ['org_unit_id' => (int) $unit['id'], 'designation_id' => (int) $designation['id'], 'requisition_id' => $req === null ? null : (int) $req['id']];
        $saved = $this->model->transaction(function () use ($actor, $b, $advertId, $lineId, $row, $seats) {
            $this->model->lockRecSettings($b);
            if ($row['requisition_id'] !== null) {
                $other = $this->model->row(UniversityRecruitmentModel::LINES, ['requisition_id' => $row['requisition_id']]);
                if ($other !== null && (int) $other['id'] !== (int) $lineId) {
                    throw UniversityException::conflict('This requisition is on another advertisement line.', 'REQUISITION_ADVERTISED');
                }
            }
            $this->assertVacant($b, $row['post_id'], (int) $row['posts_count'], $row['requisition_id'], $lineId);
            if ($lineId === null) {
                $next = $this->model->nextNumber(UniversityRecruitmentModel::LINES, 'line_no', ['advert_id' => $advertId]);
                $lineId = $this->model->insert(UniversityRecruitmentModel::LINES, $row + ['advert_id' => $advertId, 'line_no' => $next]);
            } else {
                $this->model->update(UniversityRecruitmentModel::LINES, ['id' => $lineId], $row);
            }
            if ($seats !== null || $row['engagement'] === 'regular') {
                $this->model->delete(UniversityRecruitmentModel::SEATS, ['line_id' => $lineId]);
                foreach ($seats ?? [] as $s) {
                    $this->model->insert(UniversityRecruitmentModel::SEATS, $s + ['line_id' => $lineId]);
                }
            }

            return $lineId;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $saved, $old ?? [], $row, 'Advertisement line saved');

        return $this->advert($actor, $advertId);
    }

    public function deleteLine(array $actor, int $advertId, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->requireDraft($actor, $advertId);
        $this->model->transaction(function () use ($actor, $advertId, $lineId) {
            $this->model->lockRecSettings($actor['branch_id']);
            if ($this->model->delete(UniversityRecruitmentModel::LINES, ['id' => $lineId, 'advert_id' => $advertId]) === 0) {
                throw UniversityException::notFound('Line not found.');
            }
        });
        $this->log($actor, 'DELETE', $lineId, ['advert_id' => $advertId], [], 'Advertisement line removed');

        return $this->advert($actor, $advertId);
    }

    /** {fees: [{category_id, amount}]} Replaces the fee table of a draft advertisement. */
    public function saveFees(array $actor, int $advertId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->requireDraft($actor, $advertId);
        $cats = $this->categoryMap($actor['branch_id']);
        $errors = [];
        $rows = [];
        foreach (is_array($input['fees'] ?? null) ? array_values($input['fees']) : [] as $i => $f) {
            $cid = self::id(is_array($f) ? ($f['category_id'] ?? null) : null);
            if ($cid === null || !isset($cats[$cid]) || isset($rows[$cid])) {
                $errors["fees.$i.category_id"] = 'Choose each category once.';
                continue;
            }
            $amount = self::paise($f['amount'] ?? null);
            if ($amount === null) {
                $errors["fees.$i.amount"] = 'Amount: 0 or more, up to 2 decimals.';
                continue;
            }
            $rows[$cid] = ['category_id' => $cid, 'amount' => self::rupees((int) $cats[$cid]['fee_exempt'] === 1 ? 0 : $amount)];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $advertId, $rows) {
            $this->model->lockRecSettings($actor['branch_id']);
            $this->model->delete(UniversityRecruitmentModel::FEES, ['advert_id' => $advertId]);
            foreach ($rows as $r) {
                $this->model->insert(UniversityRecruitmentModel::FEES, $r + ['advert_id' => $advertId]);
            }
        });
        $this->log($actor, 'UPDATE', $advertId, [], ['fees' => array_values($rows)], 'Advertisement fees saved');

        return $this->advert($actor, $advertId);
    }

    /** Draft -> in approval: earmarks the roster points of regular lines and fixes their seats (U11b-Q3). */
    public function submitAdvert(array $actor, int $id): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->needWorkflow();
        $this->requireAdvert($actor, $id);
        $b = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $b, $id) {
            $this->model->lockRecSettings($b);
            $a = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => $id], true);
            if ($a['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft advertisement can be sent for approval.', 'INVALID_STATUS');
            }
            $lines = $this->model->rows(UniversityRecruitmentModel::LINES, ['advert_id' => $id], 'line_no ASC');
            if ($lines === []) {
                throw UniversityException::conflict('Add at least one line.', 'NO_LINES');
            }
            if ($a['closes_at'] <= ($this->now)()) {
                throw UniversityException::validation(['closes_at' => 'The closing time has passed.']);
            }
            if ($this->hasFees($id)) {
                $this->assertFeeRules($b);
            }
            foreach ($lines as $l) {
                if ($l['engagement'] === 'regular') {
                    $this->assertVacant($b, (int) $l['post_id'], (int) $l['posts_count'], $l['requisition_id'] === null ? null : (int) $l['requisition_id'], (int) $l['id']);
                    $this->earmark($b, $l);
                } elseif ($this->model->count(UniversityRecruitmentModel::SEATS, ['line_id' => (int) $l['id']]) === 0) {
                    $open = $this->unreservedCategory($b);
                    if ($open === null) {
                        throw UniversityException::conflict('Add the reservation categories first (rec-categories).', 'NO_CATEGORIES');
                    }
                    $this->model->insert(UniversityRecruitmentModel::SEATS, ['line_id' => (int) $l['id'], 'category_id' => (int) $open['id'], 'seats' => (int) $l['posts_count'], 'pwd_seats' => 0]);
                }
            }
            if ($a['workflow_instance_id'] !== null && ($this->workflow->instanceDetail($actor, (int) $a['workflow_instance_id'])['status'] ?? null) === 'returned') {
                $this->workflow->resubmit($actor, (int) $a['workflow_instance_id'], []);
                $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $id], ['status' => 'in_approval']);

                return;
            }
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_rec_advertisement', 'document_id' => $id,
                'org_unit_id' => $this->approvalUnitOf($b, $a['org_unit_id'] === null ? null : (int) $a['org_unit_id']), 'document_ref' => mb_substr($a['advert_no'] . ' ' . $a['title'], 0, 60)], true);
            $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $id], ['status' => 'in_approval', 'workflow_instance_id' => (int) $i['id']]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Recruitment advertisement sent for approval');

        return $this->advert($actor, $id);
    }

    public function decideAdvert(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockRecSettings($branchId);
        $a = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($a === null || $a['status'] !== 'in_approval') {
            return;
        }
        if ($status === 'approved') {
            $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId]);

            return;
        }
        foreach ($this->model->rows(UniversityRecruitmentModel::LINES, ['advert_id' => $id]) as $l) {
            $this->releasePoints((int) $l['id'], false);
            if ($l['engagement'] === 'regular') {
                $this->model->delete(UniversityRecruitmentModel::SEATS, ['line_id' => (int) $l['id']]);
            }
        }
        $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);
    }

    /** Approved -> published (on the portal from opens_on): the lines copy their criteria and screening scheme. */
    public function publishAdvert(array $actor, int $id): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->requireAdvert($actor, $id);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockRecSettings($actor['branch_id']);
            $a = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => $id], true);
            if ($a['status'] !== 'approved') {
                throw UniversityException::conflict('Only an approved advertisement can be published.', 'INVALID_STATUS');
            }
            if ($a['closes_at'] <= ($this->now)()) {
                throw UniversityException::conflict('The closing time has passed; cancel this advertisement and advertise again.', 'CLOSED');
            }
            foreach ($this->model->rows(UniversityRecruitmentModel::LINES, ['advert_id' => $id]) as $l) {
                $criteria = $l['criteria_set_id'] === null ? [] : array_map(static fn ($c) => ['kind' => $c['kind'], 'label' => $c['label'], 'params' => json_decode((string) $c['params'], true)],
                    $this->model->rows(UniversityRecruitmentModel::CRITERIA, ['set_id' => (int) $l['criteria_set_id']], 'sort_order ASC, id ASC'));
                $items = $l['scheme_id'] === null ? null : array_map(static fn ($i) => ['code' => $i['code'], 'label' => $i['label'], 'max_points' => $i['max_points'], 'source' => $i['source'],
                    'params' => json_decode((string) $i['params'], true)], $this->model->rows(UniversityRecruitmentModel::SCHEME_ITEMS, ['scheme_id' => (int) $l['scheme_id']], 'sort_order ASC, id ASC'));
                $this->model->update(UniversityRecruitmentModel::LINES, ['id' => (int) $l['id']], ['criteria_snapshot' => json_encode($criteria), 'scheme_snapshot' => $items === null ? null : json_encode($items)]);
                if ($l['requisition_id'] !== null) {
                    $this->model->update(UniversityRecruitmentModel::REQUISITIONS, ['id' => (int) $l['requisition_id']], ['status' => 'advertised']);
                }
            }
            $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $id], ['status' => 'published', 'published_by' => (int) $actor['id'], 'published_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'approved'], ['status' => 'published'], 'Recruitment advertisement published');

        return $this->advert($actor, $id);
    }

    /**
     * {text, closes_at? (later only), cancel_line_id?, cancel_reason?} A corrigendum to a published advertisement (append-only, U11b-Q4).
     * A cancelled line's applications are cancelled and their paid fees become refundable; its reserved points go to backlog.
     */
    public function corrigendum(array $actor, int $id, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->requireAdvert($actor, $id);
        $errors = [];
        $text = $this->text($input['text'] ?? null, 4000, 'text', $errors, true, 'Text');
        $closes = array_key_exists('closes_at', $input) && $input['closes_at'] !== null && $input['closes_at'] !== '' ? $this->dateTime($input['closes_at'], 'closes_at', $errors, 'New closing time') : null;
        $cancelLine = self::id($input['cancel_line_id'] ?? null);
        $reason = $cancelLine === null ? null : $this->text($input['cancel_reason'] ?? null, 500, 'cancel_reason', $errors, true, 'Reason for cancelling the line');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $text, $closes, $cancelLine, $reason) {
            $this->model->lockRecSettings($actor['branch_id']);
            $a = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => $id], true);
            if ($a['status'] !== 'published') {
                throw UniversityException::conflict('Corrigenda are issued for published advertisements.', 'INVALID_STATUS');
            }
            $changes = [];
            if ($closes !== null) {
                if ($closes <= $a['closes_at']) {
                    throw UniversityException::validation(['closes_at' => 'A corrigendum can only extend the closing time (now ' . $a['closes_at'] . ').']);
                }
                $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $id], ['closes_at' => $closes]);
                $changes['closes_at'] = ['from' => $a['closes_at'], 'to' => $closes];
            }
            if ($cancelLine !== null) {
                $l = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $cancelLine, 'advert_id' => $id], true);
                if ($l === null || in_array($l['stage'], ['cancelled', 'closed', 'selection'], true)) {
                    throw UniversityException::validation(['cancel_line_id' => 'Choose a live line of this advertisement (not yet at selection).']);
                }
                $this->cancelLineRows($l, $reason);
                $changes['cancelled_line'] = ['line_id' => $cancelLine, 'line_no' => (int) $l['line_no'], 'reason' => $reason];
            }
            $no = $this->model->nextNumber(UniversityRecruitmentModel::CORRIGENDA, 'corrigendum_no', ['advert_id' => $id]);
            $this->model->insert(UniversityRecruitmentModel::CORRIGENDA, ['advert_id' => $id, 'corrigendum_no' => $no, 'issued_on' => ($this->today)(), 'text' => $text,
                'changes' => $changes === [] ? null : json_encode($changes), 'created_by' => (int) $actor['id']]);
            $this->closeAdvertIfDone($id);
        });
        $this->log($actor, 'CREATE', $id, [], ['text' => $text, 'closes_at' => $closes, 'cancel_line_id' => $cancelLine], 'Recruitment corrigendum issued');

        return $this->advert($actor, $id);
    }

    /** {reason} Cancels a draft, approved or published advertisement: lines cancelled, points released, paid fees refundable. */
    public function cancelAdvert(array $actor, int $id, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->requireAdvert($actor, $id);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $this->model->lockRecSettings($actor['branch_id']);
            $a = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => $id], true);
            if (!in_array($a['status'], ['draft', 'approved', 'published'], true)) {
                throw UniversityException::conflict('Only a draft, approved or published advertisement can be cancelled (withdraw one in approval first).', 'INVALID_STATUS');
            }
            foreach ($this->model->rows(UniversityRecruitmentModel::LINES, ['advert_id' => $id]) as $l) {
                if ($l['stage'] === 'selection' || $this->model->count(UniversityRecruitmentModel::SELECTIONS, ['line_id' => (int) $l['id']]) > 0) {
                    throw UniversityException::conflict('Line ' . $l['line_no'] . ' has a merit list; cancel lines one by one instead.', 'LINE_AT_SELECTION');
                }
                if (!in_array($l['stage'], ['cancelled', 'closed'], true)) {
                    $a['status'] === 'published' ? $this->cancelLineRows($l, $reason) : $this->releasePoints((int) $l['id'], false);
                }
            }
            $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $id], ['status' => 'cancelled', 'cancel_reason' => $reason, 'closed_at' => ($this->now)()]);
            foreach ($this->model->rows(UniversityRecruitmentModel::LINES, ['advert_id' => $id]) as $l) {
                if ($l['requisition_id'] !== null) {
                    $this->model->update(UniversityRecruitmentModel::REQUISITIONS, ['id' => (int) $l['requisition_id'], 'status' => 'advertised'], ['status' => 'approved']);
                }
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Recruitment advertisement cancelled');

        return $this->advert($actor, $id);
    }

    // ----------------------------------------------------------------- helpers

    /** Earmarks the next roster points (backlog first) for a regular line and writes its seats (caller holds the lock). */
    private function earmark(int $branchId, array $line): void
    {
        $s = $this->recSettingsRow($branchId);
        $unitId = $s['roster_unit'] === 'department' ? (int) $line['org_unit_id'] : null;
        $roster = $this->model->rosterFor($branchId, (int) $line['designation_id'], $unitId, 'vertical', true);
        if ($roster === null || $roster['status'] !== 'locked') {
            throw UniversityException::conflict('Line ' . $line['line_no'] . ': the roster of this cadre is missing or its opening is not complete (rec-rosters).', 'ROSTER_NOT_READY');
        }
        $n = (int) $line['posts_count'];
        $points = $this->model->nextPoints((int) $roster['id'], $n);
        if (count($points) < $n) {
            throw UniversityException::conflict('Line ' . $line['line_no'] . ': the roster has only ' . count($points) . ' usable point(s) left; extend it with a new cycle.', 'ROSTER_FULL');
        }
        $pwdPoints = [];
        if ((int) $line['pwd_identified'] === 1) {
            $pwdRoster = $this->model->rosterFor($branchId, (int) $line['designation_id'], $unitId, 'pwd', true);
            if ($pwdRoster !== null) {
                if ($pwdRoster['status'] !== 'locked') {
                    throw UniversityException::conflict('Line ' . $line['line_no'] . ': the PwD roster opening is not complete.', 'ROSTER_NOT_READY');
                }
                $pwdPoints = $this->model->nextPoints((int) $pwdRoster['id'], $n);
            }
        }
        $seats = [];
        foreach ($points as $i => $p) {
            $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $p['id']], ['status' => 'earmarked', 'line_id' => (int) $line['id'], 'prior_status' => $p['status']]);
            $cid = (int) $p['category_id'];
            $seats[$cid] ??= ['seats' => 0, 'pwd_seats' => 0];
            $seats[$cid]['seats']++;
            if (isset($pwdPoints[$i])) {
                $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $pwdPoints[$i]['id']], ['status' => 'earmarked', 'line_id' => (int) $line['id'], 'prior_status' => $pwdPoints[$i]['status']]);
                if ($pwdPoints[$i]['category_id'] !== null) {
                    $seats[$cid]['pwd_seats']++;
                }
            }
        }
        $this->model->delete(UniversityRecruitmentModel::SEATS, ['line_id' => (int) $line['id']]);
        foreach ($seats as $cid => $s) {
            $this->model->insert(UniversityRecruitmentModel::SEATS, ['line_id' => (int) $line['id'], 'category_id' => $cid] + $s);
        }
    }

    /** Gives a line's earmarked points back: before publishing to their prior status; after (unfilled), reserved points become backlog. */
    private function releasePoints(int $lineId, bool $advertised): void
    {
        foreach ($this->model->rows(UniversityRecruitmentModel::POINTS, ['line_id' => $lineId, 'status' => 'earmarked']) as $p) {
            $cat = $p['category_id'] === null ? null : $this->model->row(UniversityRecruitmentModel::CATEGORIES, ['id' => (int) $p['category_id']]);
            $reserved = $cat !== null && (int) $cat['is_unreserved'] !== 1;
            $status = $advertised ? ($reserved ? 'backlog' : 'open') : ($p['prior_status'] ?? 'open');
            $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $p['id']], ['status' => $status, 'line_id' => null, 'prior_status' => null]);
        }
    }

    /** Cancels a published line: applications cancelled (paid fees refundable), points to backlog / open. */
    private function cancelLineRows(array $line, string $reason): void
    {
        $this->model->update(UniversityRecruitmentModel::LINES, ['id' => (int) $line['id']], ['stage' => 'cancelled', 'cancel_reason' => $reason]);
        $this->releasePoints((int) $line['id'], true);
        foreach ($this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => (int) $line['id']]) as $app) {
            if (!in_array($app['status'], ['withdrawn', 'cancelled'], true)) {
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $app['id']], ['status' => 'cancelled']);
            }
        }
    }

    private function closeAdvertIfDone(int $advertId): void
    {
        if ($this->model->liveLineCount($advertId) === 0) {
            $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => $advertId], ['status' => 'closed', 'closed_at' => ($this->now)()]);
        }
    }

    private function manualSeats(int $branchId, $value, int $posts, array &$errors): array
    {
        $cats = $this->categoryMap($branchId);
        $out = [];
        $total = 0;
        foreach (is_array($value) ? array_values($value) : [] as $i => $s) {
            $cid = self::id(is_array($s) ? ($s['category_id'] ?? null) : null);
            if ($cid === null || !isset($cats[$cid]) || $cats[$cid]['kind'] !== 'vertical' || isset($out[$cid])) {
                $errors["seats.$i.category_id"] = 'Choose each vertical category once.';
                continue;
            }
            $n = $this->intIn($s['seats'] ?? null, 0, 500, "seats.$i.seats", $errors, 'Seats');
            $pwd = $this->intIn($s['pwd_seats'] ?? null, 0, 500, "seats.$i.pwd_seats", $errors, 'PwD seats', 0);
            if ($n !== null && $pwd !== null && $pwd > $n) {
                $errors["seats.$i.pwd_seats"] = 'PwD seats are within the category seats.';
            }
            $total += (int) $n;
            $out[$cid] = ['category_id' => $cid, 'seats' => (int) $n, 'pwd_seats' => (int) $pwd];
        }
        if ($out !== [] && $total !== $posts) {
            $errors['seats'] = 'Seats must total the number of posts (' . $posts . ').';
        }

        return array_values(array_filter($out, static fn ($s) => $s['seats'] > 0));
    }

    private function hasFees(int $advertId): bool
    {
        foreach ($this->model->fees($advertId) as $f) {
            if (self::dbPaise($f['amount']) > 0) {
                return true;
            }
        }

        return false;
    }

    private function assertFeeRules(int $branchId): void
    {
        $s = $this->recSettingsRow($branchId);
        $date = ($this->today)();
        $missing = [];
        foreach ([$s['online_account_role'], 'rec_fee_income'] as $role) {
            if ($this->model->postingRule($branchId, 'uni_rec', 'fee_received', $role, $date) === null) {
                $missing[] = 'fee_received / ' . $role;
            }
        }
        if ($missing !== []) {
            throw UniversityException::conflict('Application fees need M5 posting rules for uni_rec: ' . implode(', ', $missing) . ' (finance office).', 'POSTING_RULES_MISSING');
        }
    }

    private function validateAdvert(array $actor, array $input): array
    {
        $errors = [];
        $no = $this->text($input['advert_no'] ?? null, 40, 'advert_no', $errors, true, 'Advertisement number');
        $row = ['advert_no' => $no, 'title' => $this->text($input['title'] ?? null, 255, 'title', $errors, true, 'Title'),
            'description' => $this->text($input['description'] ?? null, 20000, 'description', $errors, false, 'Description'),
            'opens_on' => $this->date($input['opens_on'] ?? null, 'opens_on', $errors, true, 'Opens on'),
            'closes_at' => $this->dateTime($input['closes_at'] ?? null, 'closes_at', $errors, 'Closes at'),
            'hardcopy_by' => $this->date($input['hardcopy_by'] ?? null, 'hardcopy_by', $errors, false, 'Hard copy by')];
        $row['org_unit_id'] = null;
        if (($u = self::id($input['org_unit_id'] ?? null)) !== null) {
            $this->model->orgUnit($actor['branch_id'], $u) === null ? $errors['org_unit_id'] = 'Choose an org unit.' : $row['org_unit_id'] = $u;
        }
        if ($row['opens_on'] !== null && $row['closes_at'] !== null && substr($row['closes_at'], 0, 10) < $row['opens_on']) {
            $errors['closes_at'] = 'The closing time is before the opening date.';
        }
        if ($row['hardcopy_by'] !== null && $row['closes_at'] !== null && $row['hardcopy_by'] < substr($row['closes_at'], 0, 10)) {
            $errors['hardcopy_by'] = 'The hard copy date is on or after the closing date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function dateTime($value, string $field, array &$errors, string $label): ?string
    {
        $text = is_string($value) ? trim($value) : '';
        foreach (['!Y-m-d H:i:s', '!Y-m-d H:i'] as $format) {
            $d = DateTime::createFromFormat($format, $text);
            if ($d && $d->format(substr($format, 1)) === $text) {
                return $d->format('Y-m-d H:i:s');
            }
        }
        $errors[$field] = $label . ' must be a date and time (YYYY-MM-DD HH:MM).';

        return null;
    }

    private function needWorkflow(): void
    {
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
    }

    private function requireAdvert(array $actor, int $id): array
    {
        $a = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($a === null) {
            throw UniversityException::notFound('Advertisement not found.');
        }

        return $a;
    }

    private function requireDraft(array $actor, int $id): array
    {
        $a = $this->requireAdvert($actor, $id);
        if ($a['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft advertisement can be changed (use a corrigendum once published).', 'INVALID_STATUS');
        }

        return $a;
    }

    private function advertDetail(array $a): array
    {
        $lines = $this->model->lines([(int) $a['id']]);
        $seats = [];
        foreach ($this->model->seats(array_map(static fn ($l) => (int) $l['id'], $lines)) as $s) {
            $seats[(int) $s['line_id']][] = ['category_id' => (int) $s['category_id'], 'category_code' => $s['category_code'], 'seats' => (int) $s['seats'], 'pwd_seats' => (int) $s['pwd_seats']];
        }

        return $this->presentAdvert($a) + [
            'lines' => array_map(static fn ($l) => self::presentLine($l) + ['seats' => $seats[(int) $l['id']] ?? []], $lines),
            'fees' => array_map(static fn ($f) => ['category_id' => (int) $f['category_id'], 'category_code' => $f['category_code'], 'amount' => $f['amount']], $this->model->fees((int) $a['id'])),
            'corrigenda' => array_map(static fn ($c) => ['corrigendum_no' => (int) $c['corrigendum_no'], 'issued_on' => $c['issued_on'], 'text' => $c['text'],
                'changes' => $c['changes'] === null ? null : json_decode((string) $c['changes'], true)], $this->model->rows(UniversityRecruitmentModel::CORRIGENDA, ['advert_id' => (int) $a['id']], 'corrigendum_no ASC'))];
    }

    private function presentAdvert(array $a): array
    {
        return ['id' => (int) $a['id'], 'advert_no' => $a['advert_no'], 'title' => $a['title'], 'description' => $a['description'], 'opens_on' => $a['opens_on'], 'closes_at' => $a['closes_at'],
            'hardcopy_by' => $a['hardcopy_by'], 'status' => $a['status'], 'org_unit_id' => $a['org_unit_id'] === null ? null : (int) $a['org_unit_id'],
            'workflow_instance_id' => $a['workflow_instance_id'] === null ? null : (int) $a['workflow_instance_id'], 'published_at' => $a['published_at'], 'closed_at' => $a['closed_at'],
            'cancel_reason' => $a['cancel_reason'], 'created_at' => $a['created_at']];
    }

    public static function presentLine(array $l): array
    {
        return ['id' => (int) $l['id'], 'line_no' => (int) $l['line_no'], 'requisition_id' => $l['requisition_id'] === null ? null : (int) $l['requisition_id'],
            'org_unit_id' => (int) $l['org_unit_id'], 'unit_name' => $l['unit_name'] ?? null, 'designation_id' => (int) $l['designation_id'], 'designation_name' => $l['designation_name'] ?? null,
            'post_id' => $l['post_id'] === null ? null : (int) $l['post_id'], 'level_id' => $l['level_id'] === null ? null : (int) $l['level_id'], 'level_code' => $l['level_code'] ?? null,
            'engagement' => $l['engagement'], 'specialisation' => $l['specialisation'], 'posts_count' => (int) $l['posts_count'], 'pwd_identified' => (int) $l['pwd_identified'] === 1,
            'criteria_set_id' => $l['criteria_set_id'] === null ? null : (int) $l['criteria_set_id'], 'scheme_id' => $l['scheme_id'] === null ? null : (int) $l['scheme_id'],
            'criteria' => $l['criteria_snapshot'] === null ? null : json_decode((string) $l['criteria_snapshot'], true),
            'screening_items' => $l['scheme_snapshot'] === null ? null : json_decode((string) $l['scheme_snapshot'], true),
            'screening_weight' => $l['screening_weight'], 'interview_weight' => $l['interview_weight'], 'shortlist_rule' => $l['shortlist_rule'], 'shortlist_value' => $l['shortlist_value'],
            'stage' => $l['stage'], 'objections_until' => $l['objections_until'], 'provisional_at' => $l['provisional_at'], 'final_at' => $l['final_at'], 'shortlisted_at' => $l['shortlisted_at'],
            'cancel_reason' => $l['cancel_reason'], 'applications' => isset($l['applications']) ? (int) $l['applications'] : null];
    }
}
