<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';

/**
 * U11a research outputs (shared with M13 later), appraisal proformas and the
 * annual appraisal (M4 uni_fac_appraisal) — U11-Q6, Q7.
 */
class UniversityFacultyAppraisalService
{
    use UniversityFacultySupport;

    public const OUTPUT_KINDS = ['journal_paper', 'book', 'chapter', 'edited_book', 'conference_paper', 'patent', 'e_content', 'phd_guided', 'mphil_guided', 'research_project',
        'consultancy', 'award', 'invited_lecture', 'other'];
    private const LEVELS = ['international', 'national', 'state', 'university'];

    /** UGC Regulations 2018, Appendix II (sample; the IQAC checks the points before activating). */
    private const UGC_ITEMS = [
        ['teaching', 'teaching_percent', 'Classes taught as a percentage of classes assigned (Table 1)', null, null, 'none', null, null, 1],
        ['teaching', 'teaching_hours', 'Weekly timetable hours (information, from the timetable)', null, null, 'teaching_hours', null, null, 0],
        ['student_activities', 'activities', 'Number of student-related and university activities (administration, co-curricular, extension, examination duties, NSS/NCC)', null, null, 'none', null, null, 1],
        ['research', 'r_journal', 'Research papers in peer-reviewed or UGC-listed journals', null, '8.00', 'research_outputs', 'journal_paper', null, 0],
        ['research', 'r_book_intl', 'Books by international publishers', null, '12.00', 'research_outputs', 'book', 'international', 0],
        ['research', 'r_book_natl', 'Books by national publishers / central and state government', null, '10.00', 'research_outputs', 'book', 'national,state,university', 0],
        ['research', 'r_chapter', 'Chapters in edited books', null, '5.00', 'research_outputs', 'chapter', null, 0],
        ['research', 'r_edited_intl', 'Editor of a book by an international publisher', null, '10.00', 'research_outputs', 'edited_book', 'international', 0],
        ['research', 'r_edited_natl', 'Editor of a book by a national publisher', null, '8.00', 'research_outputs', 'edited_book', 'national,state,university', 0],
        ['research', 'r_econtent', 'E-content / MOOC modules developed', null, '5.00', 'research_outputs', 'e_content', null, 0],
        ['research', 'r_phd', 'PhD degrees awarded under guidance', null, '10.00', 'research_outputs', 'phd_guided', null, 0],
        ['research', 'r_mphil', 'MPhil degrees awarded under guidance', null, '2.00', 'research_outputs', 'mphil_guided', null, 0],
        ['research', 'r_project', 'Research projects (completed or ongoing)', null, '10.00', 'research_outputs', 'research_project', null, 0],
        ['research', 'r_consultancy', 'Consultancy', null, '3.00', 'research_outputs', 'consultancy', null, 0],
        ['research', 'r_patent_intl', 'Patents (international)', null, '10.00', 'research_outputs', 'patent', 'international', 0],
        ['research', 'r_patent_natl', 'Patents (national)', null, '7.00', 'research_outputs', 'patent', 'national,state,university', 0],
        ['research', 'r_award_intl', 'Awards and fellowships (international)', null, '7.00', 'research_outputs', 'award', 'international', 0],
        ['research', 'r_award_natl', 'Awards and fellowships (national / state)', null, '5.00', 'research_outputs', 'award', 'national,state', 0],
        ['research', 'r_lecture_intl', 'Invited lectures and papers presented (international)', null, '7.00', 'research_outputs', 'invited_lecture,conference_paper', 'international', 0],
        ['research', 'r_lecture_natl', 'Invited lectures and papers presented (national)', null, '3.00', 'research_outputs', 'invited_lecture,conference_paper', 'national', 0],
        ['research', 'r_lecture_state', 'Invited lectures and papers presented (state / university)', null, '2.00', 'research_outputs', 'invited_lecture,conference_paper', 'state,university', 0],
    ];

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
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_fac_appraisal' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideAppraisal($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ------------------------------------------------------- research outputs

    /** Filters: staff_id, status, output_kind, from, to. IQAC / HR see all; others need staff_id in their scope (or mine=true for their own). */
    public function outputs(array $actor, array $filters, bool $mine = false): array
    {
        $this->assertFacReady($actor);
        $where = [];
        if ($mine) {
            $where['staff_id'] = (int) $this->ownProfile($actor)['staff_id'];
        } elseif (($sid = self::id($filters['staff_id'] ?? null)) !== null) {
            $this->requireProfile($actor, $sid);
            $where['staff_id'] = $sid;
        } elseif (!$this->isIqac($actor)) {
            $units = $this->scopeUnits($actor);
            if ($units === []) {
                throw new UniversityException(403, 'You have no access to research outputs (my-research-outputs shows yours).', 'FORBIDDEN');
            }
            $where['unit_ids'] = $units;
        }
        if (in_array($filters['status'] ?? null, ['draft', 'submitted', 'verified', 'rejected'], true)) {
            $where['status'] = $filters['status'];
        }
        if (in_array($filters['output_kind'] ?? null, self::OUTPUT_KINDS, true)) {
            $where['output_kind'] = $filters['output_kind'];
        }
        $errors = [];
        foreach (['from', 'to'] as $k) {
            if (($d = $this->date($filters[$k] ?? null, $k, $errors, false, $k)) !== null) {
                $where[$k] = $d;
            }
        }
        $rows = $this->model->outputs($actor['branch_id'], $where);
        $authors = $this->model->authorsOf(array_map(static fn ($o) => (int) $o['id'], $rows));

        return array_map(fn ($o) => $this->presentOutput($o, $authors[(int) $o['id']] ?? []), $rows);
    }

    public function output(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        [$o, $authors] = $this->requireOutput($actor, $id);

        return $this->presentOutput($o, $authors);
    }

    /**
     * {output_kind, title, venue?, published_on, output_level?, doi?, isbn?, issn?, is_ugc_care?, is_scopus?, is_wos?, impact_factor?, amount?, document_id?,
     *  authors: [{staff_id | external_name, author_role?}] in author order}. A staff member must be one of the authors; HR / IQAC may enter for anyone. Saved as a draft.
     */
    public function createOutput(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        [$row, $authors] = $this->validateOutput($actor, $input, null);
        $id = $this->model->transaction(function () use ($actor, $row, $authors) {
            $this->model->lockSettings($actor['branch_id']);
            $id = $this->model->insert(UniversityFacultyModel::OUTPUTS, $row + ['fk_branchID' => $actor['branch_id'], 'status' => 'draft', 'created_by' => (int) $actor['id']]);
            $this->model->replaceAuthors($id, $authors);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['authors' => count($authors)], 'Research output added');

        return $this->output($actor, $id);
    }

    /** Same fields; only a draft or rejected output, by its creator, an author or HR / IQAC. */
    public function updateOutput(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        [$o, $oldAuthors] = $this->requireOutput($actor, $id);
        $this->assertCanEditOutput($actor, $o, $oldAuthors);
        [$row, $authors] = $this->validateOutput($actor, $input + ['authors' => array_map(static fn ($a) => ['staff_id' => $a['staff_id'] === null ? null : (int) $a['staff_id'],
            'external_name' => $a['external_name'], 'author_role' => $a['author_role']], $oldAuthors)], $id);
        $this->model->transaction(function () use ($actor, $id, $row, $authors) {
            $this->model->lockSettings($actor['branch_id']);
            $this->model->update(UniversityFacultyModel::OUTPUTS, ['id' => $id], $row + ['status' => 'draft']);
            $this->model->replaceAuthors($id, $authors);
        });
        $this->log($actor, 'UPDATE', $id, $o, $row, 'Research output updated');

        return $this->output($actor, $id);
    }

    public function deleteOutput(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        [$o, $authors] = $this->requireOutput($actor, $id);
        $this->assertCanEditOutput($actor, $o, $authors);
        $this->model->delete(UniversityFacultyModel::OUTPUTS, ['id' => $id]);
        $this->log($actor, 'DELETE', $id, $o, [], 'Research output deleted');

        return ['id' => $id, 'deleted' => true];
    }

    /** Draft / rejected -> submitted for verification. */
    public function submitOutput(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        [$o, $authors] = $this->requireOutput($actor, $id);
        $this->assertCanEditOutput($actor, $o, $authors);
        $this->model->update(UniversityFacultyModel::OUTPUTS, ['id' => $id], ['status' => 'submitted']);
        $this->log($actor, 'UPDATE', $id, ['status' => $o['status']], ['status' => 'submitted'], 'Research output sent for verification');

        return $this->output($actor, $id);
    }

    /** {decision: verified | rejected, remarks?} — IQAC / HR; not for one's own output. Only verified outputs count in appraisal and CAS. */
    public function verifyOutput(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);
        [$o, $authors] = $this->requireOutput($actor, $id);
        $errors = [];
        $decision = $this->choice($input['decision'] ?? null, ['verified', 'rejected'], 'decision', $errors, null, 'Decision');
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, $decision === 'rejected', 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($o['status'] !== 'submitted') {
            throw UniversityException::conflict('Only a submitted output can be verified or rejected.', 'INVALID_STATUS');
        }
        if (empty($actor['is_admin']) && in_array((int) $actor['id'], array_map(static fn ($a) => (int) $a['staff_id'], $authors), true)) {
            throw new UniversityException(403, 'You cannot verify your own research output.', 'OWN_OUTPUT');
        }
        $this->model->update(UniversityFacultyModel::OUTPUTS, ['id' => $id], ['status' => $decision, 'verified_by' => (int) $actor['id'], 'verified_at' => ($this->now)(), 'verify_remarks' => $remarks]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'submitted'], ['status' => $decision, 'remarks' => $remarks], 'Research output ' . $decision);

        return $this->output($actor, $id);
    }

    // ------------------------------------------------------------------ forms

    public function forms(array $actor): array
    {
        $this->assertFacReady($actor);

        return array_map(fn ($f) => $this->presentForm($f, false), $this->model->rows(UniversityFacultyModel::FORMS, ['fk_branchID' => $actor['branch_id']], 'code ASC, version DESC'));
    }

    public function form(array $actor, int $id): array
    {
        $this->assertFacReady($actor);

        return $this->presentForm($this->requireForm($actor, $id), true);
    }

    /**
     * {code, name, cadre?, method (ugc2018 | points), grade_bands? [{grade, min_points}], items: [{section, code, label, max_points?, unit_points?, auto_source?,
     *  output_kinds?, output_levels?, evidence_required?, sort_order?}]} — IQAC; a new draft (next version of the code).
     */
    public function createForm(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);
        [$row, $items] = $this->validateForm($input);
        $id = $this->model->transaction(function () use ($actor, $row, $items) {
            $this->model->lockSettings($actor['branch_id']);
            $version = 1 + (int) ($this->model->rows(UniversityFacultyModel::FORMS, ['fk_branchID' => $actor['branch_id'], 'code' => $row['code']], 'version DESC')[0]['version'] ?? 0);
            $id = $this->model->insert(UniversityFacultyModel::FORMS, $row + ['fk_branchID' => $actor['branch_id'], 'version' => $version, 'status' => 'draft', 'created_by' => (int) $actor['id']]);
            foreach ($items as $i) {
                $this->model->insert(UniversityFacultyModel::ITEMS, $i + ['form_id' => $id]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['items' => count($items)], 'Appraisal proforma drafted');

        return $this->form($actor, $id);
    }

    /** Same fields (code fixed); a draft only — items are replaced. */
    public function updateForm(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);
        $f = $this->requireForm($actor, $id);
        if ($f['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft proforma can be edited; make a new version of an active one.', 'FORM_LOCKED');
        }
        [$row, $items] = $this->validateForm(['code' => $f['code']] + $input);
        $this->model->transaction(function () use ($actor, $id, $row, $items) {
            $this->model->lockSettings($actor['branch_id']);
            $this->model->update(UniversityFacultyModel::FORMS, ['id' => $id], $row);
            $this->model->delete(UniversityFacultyModel::ITEMS, ['form_id' => $id]);
            foreach ($items as $i) {
                $this->model->insert(UniversityFacultyModel::ITEMS, $i + ['form_id' => $id]);
            }
        });
        $this->log($actor, 'UPDATE', $id, $f, $row + ['items' => count($items)], 'Appraisal proforma updated');

        return $this->form($actor, $id);
    }

    /** Draft -> active; the active proforma of the same cadre is retired (appraisals already opened keep theirs). */
    public function activateForm(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockSettings($actor['branch_id']);
            $f = $this->requireForm($actor, $id);
            if ($f['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft proforma can be activated.', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityFacultyModel::ITEMS, ['form_id' => $id]) === 0) {
                throw UniversityException::conflict('The proforma has no items.', 'NO_ITEMS');
            }
            $this->model->update(UniversityFacultyModel::FORMS, ['fk_branchID' => $actor['branch_id'], 'cadre' => $f['cadre'], 'status' => 'active'], ['status' => 'retired']);
            $this->model->update(UniversityFacultyModel::FORMS, ['id' => $id], ['status' => 'active', 'activated_by' => (int) $actor['id'], 'activated_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'active'], 'Appraisal proforma activated');

        return $this->form($actor, $id);
    }

    /** Copies a proforma into a new draft version. */
    public function newVersion(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);
        $f = $this->requireForm($actor, $id);
        $items = $this->model->rows(UniversityFacultyModel::ITEMS, ['form_id' => $id], 'sort_order ASC, id ASC');

        return $this->createForm($actor, ['code' => $f['code'], 'name' => $f['name'], 'cadre' => $f['cadre'], 'method' => $f['method'],
            'grade_bands' => $f['grade_bands'] === null ? null : json_decode($f['grade_bands'], true),
            'items' => array_map(static fn ($i) => array_intersect_key($i, array_flip(['section', 'code', 'label', 'max_points', 'unit_points', 'auto_source', 'output_kinds', 'output_levels', 'evidence_required', 'sort_order'])), $items)]);
    }

    /** Adds the UGC 2018 sample proforma (code UGC2018) as a draft for the IQAC to check and activate. */
    public function sampleForm(array $actor): array
    {
        $items = [];
        foreach (self::UGC_ITEMS as $n => [$section, $code, $label, $max, $unit, $auto, $kinds, $levels, $evidence]) {
            $items[] = ['section' => $section, 'code' => $code, 'label' => $label, 'max_points' => $max, 'unit_points' => $unit, 'auto_source' => $auto, 'output_kinds' => $kinds,
                'output_levels' => $levels, 'evidence_required' => $evidence, 'sort_order' => ($n + 1) * 10];
        }

        return $this->createForm($actor, ['code' => 'UGC2018', 'name' => 'Annual assessment (UGC Regulations 2018, Appendix II)', 'cadre' => 'teaching', 'method' => 'ugc2018', 'items' => $items]);
    }

    // ------------------------------------------------------------- appraisals

    /** Filters: staff_id, academic_year, status. */
    public function appraisals(array $actor, array $filters, bool $mine = false): array
    {
        $this->assertFacReady($actor);
        $where = [];
        if ($mine) {
            $where['staff_id'] = (int) $this->ownProfile($actor)['staff_id'];
        } elseif (($sid = self::id($filters['staff_id'] ?? null)) !== null) {
            $this->requireProfile($actor, $sid);
            $where['staff_id'] = $sid;
        } elseif (!$this->isIqac($actor)) {
            $units = $this->scopeUnits($actor);
            if ($units === []) {
                throw new UniversityException(403, 'You have no access to appraisals (my-appraisals shows yours).', 'FORBIDDEN');
            }
            $where['unit_ids'] = $units;
        }
        if (is_string($filters['academic_year'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $filters['academic_year'])) {
            $where['academic_year'] = $filters['academic_year'];
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'approved', 'rejected'], true)) {
            $where['status'] = $filters['status'];
        }

        return array_map(fn ($a) => $this->presentAppraisal($a), $this->model->appraisals($actor['branch_id'], $where));
    }

    public function appraisal(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $a = $this->requireAppraisal($actor, $id);

        return $this->detail($actor, $a);
    }

    /** {staff_id? (HR; default yourself), academic_year (e.g. 2025-26), period_from?, period_to?} — opens the year on the active proforma of the person's cadre. */
    public function open(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $branch = $actor['branch_id'];
        $p = ($input['staff_id'] ?? null) === null ? $this->ownProfile($actor) : $this->requireProfile($actor, $input['staff_id']);
        if (!$this->isHr($actor) && !$this->isSelf($actor, (int) $p['staff_id'])) {
            throw new UniversityException(403, 'Only HR or the staff member can open an appraisal.', 'FORBIDDEN');
        }
        $errors = [];
        $year = is_string($input['academic_year'] ?? null) ? trim($input['academic_year']) : '';
        if (!preg_match('/^(\d{4})-(\d{2})$/', $year, $m) || (int) $m[2] !== ((int) $m[1] + 1) % 100) {
            $errors['academic_year'] = 'Academic year: e.g. 2025-26.';
        }
        $from = $this->date($input['period_from'] ?? ($m[1] ?? '0000') . '-07-01', 'period_from', $errors, true, 'Period from');
        $to = $this->date($input['period_to'] ?? (((int) ($m[1] ?? 0)) + 1) . '-06-30', 'period_to', $errors, true, 'Period to');
        if ($errors === [] && $to < $from) {
            $errors['period_to'] = 'The period ends before it starts.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $p, $year, $from, $to) {
            $this->model->lockSettings($branch);
            $form = $this->model->row(UniversityFacultyModel::FORMS, ['fk_branchID' => $branch, 'cadre' => $p['cadre'], 'status' => 'active']);
            if ($form === null) {
                throw UniversityException::conflict('There is no active appraisal proforma for the ' . $p['cadre'] . ' cadre. The IQAC activates one first.', 'NO_ACTIVE_FORM');
            }
            if ($this->model->row(UniversityFacultyModel::APPRAISALS, ['staff_id' => (int) $p['staff_id'], 'academic_year' => $year]) !== null) {
                throw UniversityException::conflict('An appraisal for ' . $year . ' already exists.', 'APPRAISAL_EXISTS');
            }
            $id = $this->model->insert(UniversityFacultyModel::APPRAISALS, ['fk_branchID' => $branch, 'staff_id' => (int) $p['staff_id'], 'academic_year' => $year, 'period_from' => $from,
                'period_to' => $to, 'form_id' => (int) $form['id'], 'created_by' => (int) $actor['id']]);
            foreach ($this->model->rows(UniversityFacultyModel::ITEMS, ['form_id' => (int) $form['id']], 'sort_order ASC, id ASC') as $i) {
                $this->model->insert(UniversityFacultyModel::SCORES, ['appraisal_id' => $id, 'item_id' => (int) $i['id']]);
            }
            $this->refreshAuto($branch, $id);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['staff_id' => (int) $p['staff_id'], 'academic_year' => $year], 'Appraisal opened');

        return $this->appraisal($actor, $id);
    }

    /** {scores: [{item_id, claimed, remarks?, document_id?}]} — a draft, by the staff member or HR; automatic items are refreshed, not typed. */
    public function saveScores(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $a = $this->requireAppraisal($actor, $id);
        if (!$this->isHr($actor) && !$this->isSelf($actor, (int) $a['staff_id'])) {
            throw new UniversityException(403, 'Only the staff member or HR can fill the self-appraisal.', 'FORBIDDEN');
        }
        $updates = $this->scoreInput($a, $input, 'claimed');
        $this->model->transaction(function () use ($actor, $id, $updates) {
            $this->model->lockSettings($actor['branch_id']);
            $a = $this->model->row(UniversityFacultyModel::APPRAISALS, ['id' => $id], true);
            if ($a['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft appraisal can be filled.', 'INVALID_STATUS');
            }
            foreach ($updates as $itemId => $row) {
                $this->model->update(UniversityFacultyModel::SCORES, ['appraisal_id' => $id, 'item_id' => $itemId], $row);
            }
            $this->refreshAuto($actor['branch_id'], $id);
        });
        $this->log($actor, 'UPDATE', $id, [], ['scores' => count($updates)], 'Self-appraisal saved');

        return $this->appraisal($actor, $id);
    }

    /** Draft -> M4 uni_fac_appraisal (HoD, IQAC …). Items that need evidence must have a document. */
    public function submit(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
        $branch = $actor['branch_id'];
        $a = $this->requireAppraisal($actor, $id);
        if (!$this->isHr($actor) && !$this->isSelf($actor, (int) $a['staff_id'])) {
            throw new UniversityException(403, 'Only the staff member or HR can send the appraisal.', 'FORBIDDEN');
        }
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockSettings($branch);
            $a = $this->model->row(UniversityFacultyModel::APPRAISALS, ['id' => $id], true);
            if ($a['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft appraisal can be sent.', 'INVALID_STATUS');
            }
            $this->refreshAuto($branch, $id);
            $missing = [];
            foreach ($this->model->scores($id) as $s) {
                if ((int) $s['evidence_required'] === 1 && self::scaled((string) $s['claimed'], 2) > 0 && $s['document_id'] === null) {
                    $missing[] = $s['code'];
                }
            }
            if ($missing !== []) {
                throw UniversityException::validation(['scores' => 'Attach evidence for: ' . implode(', ', $missing) . '.']);
            }
            $p = $this->model->profile($branch, (int) $a['staff_id']);
            $staff = $this->model->staff($branch, (int) $a['staff_id']);
            $unit = $this->approvalUnit($branch, $p);
            $ref = mb_substr(self::personName($staff ?? []) . ' ' . $a['academic_year'], 0, 60);
            if ($a['workflow_instance_id'] !== null && ($this->workflow->instanceDetail($actor, (int) $a['workflow_instance_id'])['status'] ?? null) === 'returned') {
                $this->workflow->resubmit($actor, (int) $a['workflow_instance_id'], []);
                $this->model->update(UniversityFacultyModel::APPRAISALS, ['id' => $id], ['status' => 'in_approval', 'submitted_at' => ($this->now)()]);

                return;
            }
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_fac_appraisal', 'document_id' => $id, 'org_unit_id' => $unit, 'document_ref' => $ref], true);
            $this->model->update(UniversityFacultyModel::APPRAISALS, ['id' => $id], ['status' => 'in_approval', 'workflow_instance_id' => (int) $i['id'], 'submitted_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Appraisal sent for approval');

        return $this->appraisal($actor, $id);
    }

    /** {scores: [{item_id, reviewed, remarks?}]} — while in approval: IQAC / HR, or staff whose scope covers the person's unit (never the person). */
    public function review(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $a = $this->requireAppraisal($actor, $id);
        if ($this->isSelf($actor, (int) $a['staff_id'])) {
            throw new UniversityException(403, 'You cannot review your own appraisal.', 'FORBIDDEN');
        }
        $p = $this->model->profile($actor['branch_id'], (int) $a['staff_id']);
        if (!$this->isIqac($actor) && !($p['org_unit_id'] !== null && in_array((int) $p['org_unit_id'], $this->scopeUnits($actor), true))) {
            throw new UniversityException(403, 'Only the IQAC, HR or the person\'s HoD / dean can review.', 'FORBIDDEN');
        }
        $updates = $this->scoreInput($a, $input, 'reviewed');
        $this->model->transaction(function () use ($actor, $id, $updates) {
            $this->model->lockSettings($actor['branch_id']);
            $a = $this->model->row(UniversityFacultyModel::APPRAISALS, ['id' => $id], true);
            if ($a['status'] !== 'in_approval') {
                throw UniversityException::conflict('Scores are reviewed while the appraisal is in approval.', 'INVALID_STATUS');
            }
            foreach ($updates as $itemId => $row) {
                $this->model->update(UniversityFacultyModel::SCORES, ['appraisal_id' => $id, 'item_id' => $itemId], $row);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['reviewed' => count($updates)], 'Appraisal scores reviewed');

        return $this->appraisal($actor, $id);
    }

    public function decideAppraisal(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockSettings($branchId);
        $a = $this->model->row(UniversityFacultyModel::APPRAISALS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($a === null || $a['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityFacultyModel::APPRAISALS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $form = $this->model->row(UniversityFacultyModel::FORMS, ['id' => (int) $a['form_id']]);
        $scores = $this->model->scores($id);
        foreach ($scores as &$s) {
            if ($s['reviewed'] === null) {
                $this->model->update(UniversityFacultyModel::SCORES, ['appraisal_id' => $id, 'item_id' => (int) $s['item_id']], ['reviewed' => $s['claimed']]);
                $s['reviewed'] = $s['claimed'];
            }
        }
        unset($s);
        [$total, $research, $grade] = self::grade($form, $scores, 'reviewed');
        $this->model->update(UniversityFacultyModel::APPRAISALS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'approved_at' => ($this->now)(),
            'reviewed_total' => self::hundredths($total), 'research_score' => self::hundredths($research), 'grade' => $grade]);
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Totals and grade from the scores' $field. ugc2018: teaching % (>= 80 Good, >= 70 Satisfactory) and activities (>= 3 Good, >= 1 Satisfactory) give the grade
     * (Good: teaching Good and activities at least Satisfactory; Satisfactory: both at least Satisfactory); the total is the research score.
     * points: the total of all scored items against the grade bands.
     *
     * @return array{0:int, 1:int, 2:?string} total, research (hundredths), grade
     */
    private static function grade(array $form, array $scores, string $field): array
    {
        $research = 0;
        $all = 0;
        $value = [];
        foreach ($scores as $s) {
            $v = $s[$field] === null ? 0 : self::scaled((string) $s[$field], 2);
            $value[$s['code']] = $v;
            if ($s['section'] === 'research') {
                $research += $v;
            }
            if ($s['auto_source'] !== 'teaching_hours') {
                $all += $v;
            }
        }
        if ($form['method'] === 'ugc2018') {
            $t = $value['teaching_percent'] ?? 0;
            $act = $value['activities'] ?? 0;
            $tg = $t >= 8000 ? 2 : ($t >= 7000 ? 1 : 0);
            $ag = $act >= 300 ? 2 : ($act >= 100 ? 1 : 0);
            $grade = $tg === 2 && $ag >= 1 ? 'Good' : ($tg >= 1 && $ag >= 1 ? 'Satisfactory' : 'Not satisfactory');

            return [$research, $research, $grade];
        }
        $grade = null;
        foreach ((array) json_decode((string) $form['grade_bands'], true) as $band) {
            if ($all >= self::scaled((string) $band['min_points'], 2)) {
                $grade = (string) $band['grade'];
                break;
            }
        }

        return [$all, $research, $grade];
    }

    /** Recomputes automatic items (teaching hours, research points) and the self total of a draft. */
    private function refreshAuto(int $branchId, int $id): void
    {
        $a = $this->model->row(UniversityFacultyModel::APPRAISALS, ['id' => $id]);
        $scores = $this->model->scores($id);
        $research = null;
        foreach ($scores as &$s) {
            if ($s['auto_source'] === 'none') {
                continue;
            }
            if ($s['auto_source'] === 'teaching_hours') {
                $value = $this->weeklyHours($branchId, (int) $a['staff_id']);
            } else {
                $research ??= $this->researchScore($branchId, (int) $a['staff_id'], $a['period_from'], $a['period_to'],
                    array_values(array_filter($scores, static fn ($x) => $x['auto_source'] === 'research_outputs')));
                $value = $research['by_item'][$s['code']] ?? 0;
            }
            $text = self::hundredths($value);
            $this->model->update(UniversityFacultyModel::SCORES, ['appraisal_id' => $id, 'item_id' => (int) $s['item_id']], ['auto_value' => $text, 'claimed' => $text]);
            $s['claimed'] = $text;
        }
        unset($s);
        $form = $this->model->row(UniversityFacultyModel::FORMS, ['id' => (int) $a['form_id']]);
        [$total, , ] = self::grade($form, $scores, 'claimed');
        $this->model->update(UniversityFacultyModel::APPRAISALS, ['id' => $id], ['self_total' => self::hundredths($total)]);
    }

    /** Weekly timetable hours of a teacher (hundredths); a combined period counts once. */
    private function weeklyHours(int $branchId, int $staffId): int
    {
        $slots = [];
        foreach ($this->model->teacherPeriods($branchId, $staffId) as $p) {
            $slots[$p['day_name'] . '|' . $p['time_from'] . '|' . $p['time_to']] = [(string) $p['time_from'], (string) $p['time_to']];
        }
        $minutes = 0;
        foreach ($slots as [$from, $to]) {
            $minutes += max(0, intdiv(strtotime('1970-01-01 ' . $to . ' UTC') - strtotime('1970-01-01 ' . $from . ' UTC'), 60));
        }

        return intdiv($minutes * 100 + 30, 60);
    }

    /** @return array<int, array> item id => columns to write */
    private function scoreInput(array $a, array $input, string $field): array
    {
        $list = $input['scores'] ?? null;
        if (!is_array($list) || !array_is_list($list) || $list === []) {
            throw UniversityException::validation(['scores' => 'Scores: a list of {item_id, ' . $field . '}.']);
        }
        $items = [];
        foreach ($this->model->scores((int) $a['id']) as $s) {
            $items[(int) $s['item_id']] = $s;
        }
        $errors = [];
        $out = [];
        $p = $this->model->profile((int) $a['fk_branchID'], (int) $a['staff_id']);
        foreach ($list as $n => $r) {
            $r = is_array($r) ? $r : [];
            $item = ($iid = self::id($r['item_id'] ?? null)) === null ? null : ($items[$iid] ?? null);
            if ($item === null) {
                $errors["scores.$n.item_id"] = 'Choose an item of this appraisal.';
                continue;
            }
            if ($field === 'claimed' && $item['auto_source'] !== 'none') {
                $errors["scores.$n.item_id"] = $item['code'] . ' is filled automatically.';
                continue;
            }
            $max = $item['max_points'] !== null ? (string) $item['max_points'] : ($item['code'] === 'teaching_percent' ? '100' : '9999999');
            $value = $this->decimal($r[$field] ?? null, 2, $max, "scores.$n.$field", $errors, true, $item['code']);
            $row = [$field => $value, 'remarks' => $this->text($r['remarks'] ?? null, 500, "scores.$n.remarks", $errors, false, 'Remarks')];
            if ($field === 'claimed' && array_key_exists('document_id', $r)) {
                $doc = $r['document_id'] === null ? null : self::id($r['document_id']);
                if ($r['document_id'] !== null && ($doc === null || $this->model->row(UniversityFacultyModel::DOCUMENTS, ['id' => $doc, 'staff_id' => (int) $p['staff_id']]) === null)) {
                    $errors["scores.$n.document_id"] = 'Choose a document of this profile.';
                }
                $row['document_id'] = $doc;
            }
            $out[(int) $item['item_id']] = $row;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $out;
    }

    private function detail(array $actor, array $a): array
    {
        $scores = $this->model->scores((int) $a['id']);
        $form = $this->model->row(UniversityFacultyModel::FORMS, ['id' => (int) $a['form_id']]);
        $research = $this->researchScore($actor['branch_id'], (int) $a['staff_id'], $a['period_from'], $a['period_to'],
            array_values(array_filter($scores, static fn ($x) => $x['auto_source'] === 'research_outputs')));
        [, , $selfGrade] = self::grade($form, $scores, 'claimed');
        $joined = $this->model->appraisals($actor['branch_id'], ['staff_id' => (int) $a['staff_id'], 'academic_year' => $a['academic_year']])[0] ?? $a;

        return $this->presentAppraisal($joined) + ['method' => $form['method'], 'self_grade' => $selfGrade,
            'scores' => array_map(static fn ($s) => ['item_id' => (int) $s['item_id'], 'section' => $s['section'], 'code' => $s['code'], 'label' => $s['label'],
                'max_points' => $s['max_points'], 'unit_points' => $s['unit_points'], 'auto_source' => $s['auto_source'], 'evidence_required' => (int) $s['evidence_required'] === 1,
                'claimed' => $s['claimed'], 'reviewed' => $s['reviewed'], 'auto_value' => $s['auto_value'], 'remarks' => $s['remarks'],
                'document_id' => $s['document_id'] === null ? null : (int) $s['document_id']], $scores),
            'research_outputs' => $research['outputs']];
    }

    private function requireAppraisal(array $actor, int $id): array
    {
        $a = $this->model->row(UniversityFacultyModel::APPRAISALS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($a === null) {
            throw UniversityException::notFound('Appraisal not found.');
        }
        $this->requireProfile($actor, (int) $a['staff_id']);

        return $a;
    }

    private function requireForm(array $actor, int $id): array
    {
        $f = $this->model->row(UniversityFacultyModel::FORMS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($f === null) {
            throw UniversityException::notFound('Appraisal proforma not found.');
        }

        return $f;
    }

    /** @return array{0: array, 1: list<array>} output and its authors */
    private function requireOutput(array $actor, int $id): array
    {
        $o = $this->model->row(UniversityFacultyModel::OUTPUTS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($o === null) {
            throw UniversityException::notFound('Research output not found.');
        }
        $authors = $this->model->authorsOf([$id])[$id] ?? [];
        if (!$this->isIqac($actor) && (int) $o['created_by'] !== (int) $actor['id']) {
            $ok = false;
            foreach ($authors as $a) {
                if ($a['staff_id'] !== null && ($p = $this->model->profile($actor['branch_id'], (int) $a['staff_id'])) !== null && $this->canSeeProfile($actor, $p)) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                throw UniversityException::notFound('Research output not found.');
            }
        }

        return [$o, $authors];
    }

    private function assertCanEditOutput(array $actor, array $o, array $authors): void
    {
        if (!in_array($o['status'], ['draft', 'rejected'], true)) {
            throw UniversityException::conflict('Only a draft or rejected output can be changed (a verified one is fixed).', 'INVALID_STATUS');
        }
        $isAuthor = empty($actor['is_admin']) && in_array((int) $actor['id'], array_map(static fn ($a) => (int) $a['staff_id'], $authors), true);
        if (!$this->isIqac($actor) && !$isAuthor && (int) $o['created_by'] !== (int) $actor['id']) {
            throw new UniversityException(403, 'Only an author, HR or the IQAC can change this output.', 'FORBIDDEN');
        }
    }

    private function phdLive(int $branchId): bool
    {
        $db = $this->model->db;
        if (!$db->table_exists('uni_phd_settings')) {
            return false;
        }
        $row = $db->select('is_live')->where('fk_branchID', $branchId)->get('uni_phd_settings')->row_array();

        return $row !== null && (int) $row['is_live'] === 1;
    }

    /** @return array{0: array, 1: list<array>} */
    private function validateOutput(array $actor, array $input, ?int $id): array
    {
        $branch = $actor['branch_id'];
        $errors = [];
        $kind = $input['output_kind'] ?? null;
        if (in_array($kind, ['research_project', 'consultancy', 'patent'], true)) {
            // M13 keeps these outputs itself once it is live (M13-Q10).
            require_once __DIR__ . '/UniversityResearchControl.php';
            if ((new UniversityResearchControl())->isLive($branch)) {
                throw UniversityException::conflict('Projects, consultancy and patents are recorded in the research module (M13), which keeps their outputs for you.', 'MANAGED_BY_M13');
            }
        }
        if ($kind === 'phd_guided' && $this->phdLive($branch)) {
            // U8 makes a verified phd_guided output for each supervisor on the award (U8-Q9).
            throw UniversityException::conflict('PhDs guided are recorded by the PhD module (U8) when the degree is awarded.', 'MANAGED_BY_U8');
        }
        $row = ['output_kind' => $this->choice($input['output_kind'] ?? null, self::OUTPUT_KINDS, 'output_kind', $errors, null, 'Kind'),
            'title' => $this->text($input['title'] ?? null, 500, 'title', $errors, true, 'Title'),
            'venue' => $this->text($input['venue'] ?? null, 300, 'venue', $errors, false, 'Venue'),
            'published_on' => $this->date($input['published_on'] ?? null, 'published_on', $errors, true, 'Date'),
            'output_level' => ($input['output_level'] ?? null) === null ? null : $this->choice($input['output_level'], self::LEVELS, 'output_level', $errors, null, 'Level'),
            'doi' => $this->text($input['doi'] ?? null, 150, 'doi', $errors, false, 'DOI'),
            'isbn' => $this->text($input['isbn'] ?? null, 20, 'isbn', $errors, false, 'ISBN'),
            'issn' => $this->text($input['issn'] ?? null, 20, 'issn', $errors, false, 'ISSN'),
            'is_ugc_care' => self::flag($input['is_ugc_care'] ?? 0), 'is_scopus' => self::flag($input['is_scopus'] ?? 0), 'is_wos' => self::flag($input['is_wos'] ?? 0),
            'impact_factor' => $this->decimal($input['impact_factor'] ?? null, 3, '999', 'impact_factor', $errors, false, 'Impact factor'),
            'amount' => ($input['amount'] ?? null) === null || $input['amount'] === '' ? null : (($p = self::paise($input['amount'])) === null ? null : self::rupees($p)),
            'document_id' => null];
        if (($input['amount'] ?? null) !== null && $input['amount'] !== '' && $row['amount'] === null) {
            $errors['amount'] = 'Amount: up to 2 decimals.';
        }
        if ($row['doi'] !== null) {
            $row['doi'] = strtolower(preg_replace('#^https?://(dx\.)?doi\.org/#i', '', $row['doi']));
            if (!preg_match('#^10\.\d{4,9}/\S+$#', $row['doi'])) {
                $errors['doi'] = 'DOI: e.g. 10.1000/xyz123.';
            } elseif ($this->model->doiTaken($branch, $row['doi'], $id ?? 0)) {
                $errors['doi'] = 'An output with this DOI is already recorded.';
            }
        }
        if ($row['published_on'] !== null && $row['published_on'] > ($this->today)()) {
            $errors['published_on'] = 'The date cannot be in the future.';
        }
        $list = $input['authors'] ?? null;
        $authors = [];
        $staffIds = [];
        if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > 50) {
            $errors['authors'] = 'Authors: a list of 1 to 50, in author order.';
        } else {
            foreach ($list as $n => $a) {
                $a = is_array($a) ? $a : [];
                $role = $this->choice($a['author_role'] ?? null, ['sole', 'first', 'corresponding', 'co', 'supervisor'], "authors.$n.author_role", $errors, $n === 0 ? 'first' : 'co', 'Role');
                if (($a['staff_id'] ?? null) !== null) {
                    $sid = self::id($a['staff_id']);
                    if ($sid === null || $this->model->staff($branch, $sid) === null) {
                        $errors["authors.$n.staff_id"] = 'Choose a staff member.';
                        continue;
                    }
                    if (in_array($sid, $staffIds, true)) {
                        $errors["authors.$n.staff_id"] = 'The same person is listed twice.';
                        continue;
                    }
                    $staffIds[] = $sid;
                    $authors[] = ['staff_id' => $sid, 'external_name' => null, 'author_order' => $n + 1, 'author_role' => $role];
                } else {
                    $name = $this->text($a['external_name'] ?? null, 200, "authors.$n.external_name", $errors, true, 'Author name');
                    $authors[] = ['staff_id' => null, 'external_name' => $name, 'author_order' => $n + 1, 'author_role' => $role];
                }
            }
            if ($staffIds === []) {
                $errors['authors'] = 'At least one author must be a staff member of the university.';
            } elseif (!$this->isIqac($actor) && !in_array((int) $actor['id'], $staffIds, true)) {
                $errors['authors'] = 'You must be one of the authors (HR or the IQAC can enter outputs for others).';
            }
        }
        if (($input['document_id'] ?? null) !== null) {
            $doc = self::id($input['document_id']);
            $d = $doc === null ? null : $this->model->row(UniversityFacultyModel::DOCUMENTS, ['id' => $doc, 'fk_branchID' => $branch]);
            if ($d === null || !in_array((int) $d['staff_id'], $staffIds, true)) {
                $errors['document_id'] = 'Choose a document of one of the staff authors.';
            } else {
                $row['document_id'] = $doc;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$row, $authors];
    }

    /** @return array{0: array, 1: list<array>} */
    private function validateForm(array $input): array
    {
        $errors = [];
        $row = ['code' => $this->text($input['code'] ?? null, 30, 'code', $errors, true, 'Code'),
            'name' => $this->text($input['name'] ?? null, 200, 'name', $errors, true, 'Name'),
            'cadre' => $this->choice($input['cadre'] ?? null, ['teaching', 'non_teaching', 'other'], 'cadre', $errors, 'teaching', 'Cadre'),
            'method' => $this->choice($input['method'] ?? null, ['ugc2018', 'points'], 'method', $errors, 'ugc2018', 'Method'), 'grade_bands' => null];
        if ($row['code'] !== null && !preg_match('/^[A-Za-z0-9_-]{1,30}$/', $row['code'])) {
            $errors['code'] = 'Code: letters, digits, dash and underscore.';
        }
        if ($row['method'] === 'points') {
            $bands = $input['grade_bands'] ?? null;
            if (!is_array($bands) || !array_is_list($bands) || $bands === []) {
                $errors['grade_bands'] = 'Points method: grade bands [{grade, min_points}], highest first.';
            } else {
                $clean = [];
                $prev = null;
                foreach ($bands as $n => $b) {
                    $grade = $this->text($b['grade'] ?? null, 30, "grade_bands.$n.grade", $errors, true, 'Grade');
                    $min = $this->decimal($b['min_points'] ?? null, 2, '9999999', "grade_bands.$n.min_points", $errors, true, 'Minimum points');
                    if ($min !== null && $prev !== null && self::scaled($min, 2) >= $prev) {
                        $errors["grade_bands.$n.min_points"] = 'Bands go from the highest minimum down.';
                    }
                    $prev = $min === null ? $prev : self::scaled($min, 2);
                    $clean[] = ['grade' => $grade, 'min_points' => $min];
                }
                $row['grade_bands'] = json_encode($clean);
            }
        }
        $items = [];
        $codes = [];
        $list = $input['items'] ?? null;
        if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > 100) {
            $errors['items'] = 'Items: a list of 1 to 100.';
        } else {
            foreach ($list as $n => $i) {
                $i = is_array($i) ? $i : [];
                $auto = $this->choice($i['auto_source'] ?? null, ['none', 'teaching_hours', 'research_outputs'], "items.$n.auto_source", $errors, 'none', 'Automatic source');
                $item = ['section' => $this->choice($i['section'] ?? null, ['teaching', 'student_activities', 'research', 'other'], "items.$n.section", $errors, null, 'Section'),
                    'code' => $this->text($i['code'] ?? null, 40, "items.$n.code", $errors, true, 'Item code'),
                    'label' => $this->text($i['label'] ?? null, 300, "items.$n.label", $errors, true, 'Label'),
                    'max_points' => $this->decimal($i['max_points'] ?? null, 2, '999999', "items.$n.max_points", $errors, false, 'Maximum points'),
                    'unit_points' => $this->decimal($i['unit_points'] ?? null, 2, '99999', "items.$n.unit_points", $errors, $auto === 'research_outputs', 'Points per output'),
                    'auto_source' => $auto, 'output_kinds' => null, 'output_levels' => null, 'evidence_required' => self::flag($i['evidence_required'] ?? 0),
                    'sort_order' => $this->intIn($i['sort_order'] ?? null, 0, 65535, "items.$n.sort_order", $errors, 'Sort order', ($n + 1) * 10)];
                if ($item['code'] !== null) {
                    if (in_array($item['code'], $codes, true)) {
                        $errors["items.$n.code"] = 'Item codes must be unique.';
                    }
                    $codes[] = $item['code'];
                }
                if ($auto === 'research_outputs') {
                    $kinds = is_string($i['output_kinds'] ?? null) ? array_filter(array_map('trim', explode(',', $i['output_kinds']))) : [];
                    $levels = is_string($i['output_levels'] ?? null) ? array_filter(array_map('trim', explode(',', $i['output_levels']))) : [];
                    if ($kinds === [] || array_diff($kinds, self::OUTPUT_KINDS) !== []) {
                        $errors["items.$n.output_kinds"] = 'Output kinds: a comma list of ' . implode(', ', self::OUTPUT_KINDS) . '.';
                    }
                    if (array_diff($levels, self::LEVELS) !== []) {
                        $errors["items.$n.output_levels"] = 'Levels: a comma list of ' . implode(', ', self::LEVELS) . ', or empty.';
                    }
                    $item['output_kinds'] = implode(',', $kinds);
                    $item['output_levels'] = $levels === [] ? null : implode(',', $levels);
                }
                $items[] = $item;
            }
            if ($row['method'] === 'ugc2018' && (!in_array('teaching_percent', $codes, true) || !in_array('activities', $codes, true))) {
                $errors['items'] = 'The ugc2018 method needs the items teaching_percent and activities.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$row, $items];
    }

    private function presentOutput(array $o, array $authors): array
    {
        return ['id' => (int) $o['id'], 'output_kind' => $o['output_kind'], 'title' => $o['title'], 'venue' => $o['venue'], 'published_on' => $o['published_on'], 'output_level' => $o['output_level'],
            'doi' => $o['doi'], 'isbn' => $o['isbn'], 'issn' => $o['issn'], 'is_ugc_care' => (int) $o['is_ugc_care'] === 1, 'is_scopus' => (int) $o['is_scopus'] === 1, 'is_wos' => (int) $o['is_wos'] === 1,
            'impact_factor' => $o['impact_factor'], 'amount' => $o['amount'], 'status' => $o['status'], 'document_id' => $o['document_id'] === null ? null : (int) $o['document_id'],
            'verified_by' => $o['verified_by'] === null ? null : (int) $o['verified_by'], 'verified_at' => $o['verified_at'], 'verify_remarks' => $o['verify_remarks'],
            'authors' => array_map(static fn ($a) => ['author_order' => (int) $a['author_order'], 'staff_id' => $a['staff_id'] === null ? null : (int) $a['staff_id'],
                'name' => $a['staff_id'] === null ? $a['external_name'] : trim((string) $a['staff_name']), 'author_role' => $a['author_role']], $authors),
            'created_by' => (int) $o['created_by'], 'created_at' => $o['created_at']];
    }

    private function presentForm(array $f, bool $withItems): array
    {
        $out = ['id' => (int) $f['id'], 'code' => $f['code'], 'version' => (int) $f['version'], 'name' => $f['name'], 'cadre' => $f['cadre'], 'method' => $f['method'],
            'grade_bands' => $f['grade_bands'] === null ? null : json_decode($f['grade_bands'], true), 'status' => $f['status'], 'activated_at' => $f['activated_at']];
        if ($withItems) {
            $out['items'] = array_map(static fn ($i) => ['id' => (int) $i['id'], 'section' => $i['section'], 'code' => $i['code'], 'label' => $i['label'], 'max_points' => $i['max_points'],
                'unit_points' => $i['unit_points'], 'auto_source' => $i['auto_source'], 'output_kinds' => $i['output_kinds'], 'output_levels' => $i['output_levels'],
                'evidence_required' => (int) $i['evidence_required'] === 1, 'sort_order' => (int) $i['sort_order']], $this->model->rows(UniversityFacultyModel::ITEMS, ['form_id' => (int) $f['id']], 'sort_order ASC, id ASC'));
        }

        return $out;
    }

    private function presentAppraisal(array $a): array
    {
        return ['id' => (int) $a['id'], 'staff_id' => (int) $a['staff_id'], 'name' => isset($a['name']) ? self::personName($a) : null, 'employee_id' => $a['employee_id'] ?? null,
            'academic_year' => $a['academic_year'], 'period_from' => $a['period_from'], 'period_to' => $a['period_to'], 'form_id' => (int) $a['form_id'],
            'form_code' => $a['form_code'] ?? null, 'status' => $a['status'], 'self_total' => $a['self_total'], 'reviewed_total' => $a['reviewed_total'], 'research_score' => $a['research_score'],
            'grade' => $a['grade'], 'workflow_instance_id' => $a['workflow_instance_id'] === null ? null : (int) $a['workflow_instance_id'], 'submitted_at' => $a['submitted_at'], 'approved_at' => $a['approved_at']];
    }
}
