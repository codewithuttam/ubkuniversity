<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamMarksSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Internal marks (module U5b, E5b-Q9).
 *
 * One sheet per course, class section and term, for courses with
 * max_internal > 0. The teacher defaults from the timetable (the exam office
 * or the department can change it). A sheet has components (default one,
 * "Internal") whose maximums add up to max_internal; each student is marked,
 * absent or exempt per component, on screen or by CSV. The teacher (or the
 * department / exam office) submits the sheet to the M4 chain
 * uni_internal_marks (default: the HOD); approval locks it and feeds the
 * marks rows. The exam office can unlock an approved sheet with a reason; it
 * then needs approval again. Pulling marks from the LMS is a later step.
 *
 * Access: exam office everything; staff with the course's department in
 * their scope; the sheet's teacher for their own sheets.
 */
final class UniversityExamInternalService
{
    use UniversityExamMarksSupport;

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private $vault = null;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /**
     * Listener for UniversityWorkflowService: the sheet follows its approval
     * run; an approval (re)builds the marks rows of its students.
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');

        return [
            'uni_internal_marks' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                $map = ['pending' => ['status' => 'in_approval'], 'approved' => ['status' => 'approved', 'approved_at' => $now()]];
                $model->setSheetStatus($branchId, $id, ($map[$status] ?? ['status' => 'draft']) + ['workflow_instance_id' => $instanceId]);
                if ($status === 'approved') {
                    UniversityExamMarksBuilder::rebuild($model, $model->formCoursesOfRegistrations($model->sheetCourseRegistrations($id)));
                }
            },
        ];
    }

    private function isTeacher(array $actor, array $sheet): bool
    {
        return empty($actor['is_admin']) && $sheet['teacher_staff_id'] !== null && (int) $sheet['teacher_staff_id'] === $actor['id'];
    }

    private function inScope(array $actor, array $sheet): bool
    {
        $units = $this->unitScope($actor);

        return $units === null || in_array((int) $sheet['org_unit_id'], $units, true);
    }

    private function requireSheet(array $actor, int $id): array
    {
        $sheet = $id > 0 ? $this->model->findSheet($actor['branch_id'], $id) : null;
        if ($sheet === null) {
            throw UniversityException::notFound('Internal-marks sheet not found.');
        }
        if (!$this->inScope($actor, $sheet) && !$this->isTeacher($actor, $sheet)) {
            throw new UniversityException(403, 'This sheet belongs to a course outside your scope.', 'FORBIDDEN');
        }

        return $sheet;
    }

    private function assertDraft(array $sheet): void
    {
        if ($sheet['status'] !== 'draft') {
            throw UniversityException::conflict('This sheet is ' . str_replace('_', ' ', $sheet['status']) . ' and cannot be changed.', 'INVALID_STATUS');
        }
    }

    private function presentSheet(array $s): array
    {
        return ['id' => (int) $s['id'], 'course_id' => (int) $s['course_id'], 'course_code' => $s['course_code'], 'course_title' => $s['course_title'],
            'academy_year_id' => (int) $s['academy_year_id'], 'academy_year_name' => $s['academy_year_name'], 'term' => $s['term'],
            'class_id' => (int) $s['class_id'], 'class_name' => $s['class_name'], 'section_id' => $s['section_id'] === null ? null : (int) $s['section_id'], 'section_name' => $s['section_name'],
            'teacher_staff_id' => $s['teacher_staff_id'] === null ? null : (int) $s['teacher_staff_id'], 'teacher_name' => trim((string) $s['teacher_name']) ?: null,
            'max_total' => $s['max_total'], 'status' => $s['status'], 'workflow_instance_id' => $s['workflow_instance_id'] === null ? null : (int) $s['workflow_instance_id'],
            'approved_at' => $s['approved_at'], 'unlock_reason' => $s['unlock_reason']];
    }

    /** Filters: academy_year_id, term, course_id, status, mine=1. */
    public function sheets(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        foreach (['academy_year_id', 'course_id', 'class_id'] as $key) {
            if (($id = $this->idOf($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        if (in_array($filters['term'] ?? null, ['odd', 'even'], true)) {
            $clean['term'] = $filters['term'];
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'approved'], true)) {
            $clean['status'] = $filters['status'];
        }
        $clean['mine'] = ($filters['mine'] ?? null) === '1';
        $teacher = empty($actor['is_admin']) ? $actor['id'] : null;

        return array_map(fn ($s) => $this->presentSheet($s), $this->model->sheets($actor['branch_id'], $clean, $this->unitScope($actor), $teacher));
    }

    /** {academy_year_id, term, course_id?, programme_id?} — exam office or the course's department. */
    public function generate(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $input['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $term = $this->choice($input['term'] ?? null, ['odd', 'even'], 'term', $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $units = $this->unitScope($actor);
        if ($units === []) {
            throw new UniversityException(403, 'Only the exam office or a department can make internal-marks sheets.', 'FORBIDDEN');
        }
        $created = 0;
        $now = ($this->now)();
        foreach ($this->model->sheetCandidates($actor['branch_id'], (int) $year['id'], $term, $this->idOf($input['course_id'] ?? null), $this->idOf($input['programme_id'] ?? null)) as $c) {
            if ($units !== null && !in_array((int) $c['org_unit_id'], $units, true)) {
                continue;
            }
            $section = $c['section_id'] === null ? null : (int) $c['section_id'];
            $this->model->transaction(function () use ($actor, $c, $year, $term, $section, $now) {
                $id = $this->model->insert('univexam_internal_sheets', [
                    'fk_branchID' => $actor['branch_id'], 'course_id' => (int) $c['course_id'], 'academy_year_id' => (int) $year['id'], 'term' => $term,
                    'class_id' => (int) $c['class_id'], 'section_id' => $section, 'max_total' => $c['max_internal'] . '.00',
                    'teacher_staff_id' => $this->model->timetableTeacher((int) $c['class_id'], $section, $c['subject_id'] === null ? null : (int) $c['subject_id']),
                    'created_by' => $actor['id'], 'created_at' => $now,
                ]);
                $this->model->insert('univexam_internal_components', ['sheet_id' => $id, 'name' => 'Internal', 'max_marks' => $c['max_internal'] . '.00', 'sort_order' => 1]);

                return $id;
            });
            $created++;
        }
        $this->log($actor, 'CREATE', (int) $year['id'], [], ['term' => $term, 'sheets' => $created], 'Internal-marks sheets made');

        return ['created' => $created];
    }

    /** Sheet with components, students, marks and totals. */
    public function sheetDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $sheet = $this->requireSheet($actor, $id);
        $components = $this->model->components($id);
        $marks = [];
        foreach ($this->model->internalMarks($id) as $m) {
            $marks[(int) $m['course_registration_id']][(int) $m['component_id']] = $m;
        }
        $students = [];
        $complete = true;
        foreach ($this->model->sheetStudents($sheet) as $st) {
            $cr = (int) $st['course_registration_id'];
            $total = 0;
            $cells = [];
            foreach ($components as $c) {
                $m = $marks[$cr][(int) $c['id']] ?? null;
                $complete = $complete && $m !== null;
                $cells[] = ['component_id' => (int) $c['id'], 'status' => $m['status'] ?? null, 'marks' => $m['marks'] ?? null];
                $total += $m !== null && $m['status'] === 'marked' ? UniversityExamMarksBuilder::toHundredths($m['marks']) : 0;
            }
            $students[] = ['course_registration_id' => $cr, 'enrolment_no' => $st['enrolment_no'], 'name' => $this->name($st), 'marks' => $cells, 'total' => UniversityExamMarksBuilder::fromHundredths($total)];
        }

        return $this->presentSheet($sheet) + [
            'components' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'max_marks' => $c['max_marks'], 'sort_order' => (int) $c['sort_order']], $components),
            'students' => $students, 'complete' => $complete && $students !== [],
            'can_edit' => $sheet['status'] === 'draft', 'is_teacher' => $this->isTeacher($actor, $sheet),
        ];
    }

    /** {teacher_staff_id} — exam office or the department, while draft. */
    public function updateSheet(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $sheet = $this->requireSheet($actor, $id);
        if (!$this->inScope($actor, $sheet)) {
            throw new UniversityException(403, 'Only the exam office or the department can change the teacher.', 'FORBIDDEN');
        }
        $this->assertDraft($sheet);
        $teacher = ($tid = $this->idOf($input['teacher_staff_id'] ?? null)) === null ? null : $this->model->staffMember($actor['branch_id'], $tid);
        if ($teacher === null) {
            throw UniversityException::validation(['teacher_staff_id' => 'Choose a staff member of this institution.']);
        }
        $this->model->update('univexam_internal_sheets', $id, ['teacher_staff_id' => $tid, 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, ['teacher_staff_id' => $sheet['teacher_staff_id']], ['teacher_staff_id' => $tid], 'Internal-marks teacher changed');

        return $this->sheetDetail($actor, $id);
    }

    /** {components: [{id?, name, max_marks}]} — maximums must add up to the sheet total. Removed components lose their marks. */
    public function saveComponents(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $sheet = $this->requireSheet($actor, $id);
        $this->assertDraft($sheet);
        $rows = $input['components'] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || $rows === [] || count($rows) > 10) {
            throw UniversityException::validation(['components' => 'Send 1 to 10 components.']);
        }
        $existing = [];
        foreach ($this->model->components($id) as $c) {
            $existing[(int) $c['id']] = $c;
        }
        $highest = [];
        foreach ($this->model->internalMarks($id) as $m) {
            if ($m['status'] === 'marked') {
                $highest[(int) $m['component_id']] = max($highest[(int) $m['component_id']] ?? 0, UniversityExamMarksBuilder::toHundredths($m['marks']));
            }
        }
        $errors = [];
        $clean = [];
        $names = [];
        $sum = 0;
        foreach ($rows as $i => $row) {
            $cid = is_array($row) ? $this->idOf($row['id'] ?? null) : null;
            if ($cid !== null && !isset($existing[$cid])) {
                $errors["components.$i.id"] = 'Not a component of this sheet.';
            }
            $name = $this->text(is_array($row) ? ($row['name'] ?? null) : null, 60, "components.$i.name", $errors, true, 'Name');
            $max = $this->marksValue(is_array($row) ? ($row['max_marks'] ?? null) : null, (string) $sheet['max_total'], "components.$i.max_marks", $errors, 'Maximum');
            if ($name !== null && isset($names[mb_strtolower($name)])) {
                $errors["components.$i.name"] = 'Component names must be different.';
            }
            $names[mb_strtolower((string) $name)] = true;
            if ($max !== null) {
                $sum += UniversityExamMarksBuilder::toHundredths($max);
                if (UniversityExamMarksBuilder::toHundredths($max) === 0) {
                    $errors["components.$i.max_marks"] = 'Maximum must be more than 0.';
                } elseif ($cid !== null && ($highest[$cid] ?? 0) > UniversityExamMarksBuilder::toHundredths($max)) {
                    $errors["components.$i.max_marks"] = 'A student already has ' . UniversityExamMarksBuilder::fromHundredths($highest[$cid]) . ' in this component.';
                }
            }
            $clean[] = [$cid, $name, $max, $i + 1];
        }
        if ($errors === [] && $sum !== UniversityExamMarksBuilder::toHundredths($sheet['max_total'])) {
            $errors['components'] = 'The maximums add up to ' . UniversityExamMarksBuilder::fromHundredths($sum) . '; they must add up to ' . $sheet['max_total'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($id, $clean, $existing) {
            $kept = array_filter(array_map(static fn ($c) => $c[0], $clean));
            foreach (array_keys($existing) as $cid) {
                if (!in_array($cid, $kept, true)) {
                    $this->model->deleteComponent($id, $cid);
                }
            }
            foreach ($clean as [$cid, $name, $max, $order]) {
                // Temporary name first, so renaming A->B and B->A in one save never hits the unique key.
                if ($cid !== null) {
                    $this->model->update('univexam_internal_components', $cid, ['name' => '~' . $cid]);
                }
            }
            foreach ($clean as [$cid, $name, $max, $order]) {
                $cid === null ? $this->model->insert('univexam_internal_components', ['sheet_id' => $id, 'name' => $name, 'max_marks' => $max, 'sort_order' => $order])
                    : $this->model->update('univexam_internal_components', $cid, ['name' => $name, 'max_marks' => $max, 'sort_order' => $order]);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['components' => array_column($existing, 'name')], ['components' => array_map(static fn ($c) => $c[1] . ' ' . $c[2], $clean)], 'Internal-marks components saved');

        return $this->sheetDetail($actor, $id);
    }

    /** {rows: [{course_registration_id, component_id, status?: marked|absent|exempt, marks?}]} */
    public function saveMarks(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $sheet = $this->requireSheet($actor, $id);
        $this->assertDraft($sheet);
        $rows = $input['rows'] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || $rows === [] || count($rows) > 5000) {
            throw UniversityException::validation(['rows' => 'Send the marks to save.']);
        }
        $clean = $this->cleanMarks($sheet, $rows);
        $this->storeMarks($actor, $id, $clean);
        $this->log($actor, 'UPDATE', $id, [], ['marks' => count($clean)], 'Internal marks entered');

        return $this->sheetDetail($actor, $id);
    }

    /** @return list<array{int,int,?string,string}> [course registration, component, marks, status] */
    private function cleanMarks(array $sheet, array $rows): array
    {
        $students = array_flip(array_map(static fn ($s) => (int) $s['course_registration_id'], $this->model->sheetStudents($sheet)));
        $components = [];
        foreach ($this->model->components((int) $sheet['id']) as $c) {
            $components[(int) $c['id']] = $c;
        }
        $errors = [];
        $clean = [];
        foreach ($rows as $i => $row) {
            $cr = is_array($row) ? $this->idOf($row['course_registration_id'] ?? null) : null;
            $cid = is_array($row) ? $this->idOf($row['component_id'] ?? null) : null;
            if ($cr === null || !isset($students[$cr])) {
                $errors["rows.$i.course_registration_id"] = 'Choose a student on this sheet.';
                continue;
            }
            if ($cid === null || !isset($components[$cid])) {
                $errors["rows.$i.component_id"] = 'Choose a component of this sheet.';
                continue;
            }
            $status = $this->choice($row['status'] ?? null, ['marked', 'absent', 'exempt'], "rows.$i.status", $errors, 'marked');
            $marks = $status === 'marked' ? $this->marksValue($row['marks'] ?? null, (string) $components[$cid]['max_marks'], "rows.$i.marks", $errors) : null;
            $clean[] = [$cr, $cid, $marks, (string) $status];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $clean;
    }

    private function storeMarks(array $actor, int $id, array $clean): void
    {
        $this->model->transaction(function () use ($actor, $id, $clean) {
            foreach ($clean as [$cr, $cid, $marks, $status]) {
                $this->model->upsertInternalMark($id, $cid, $cr, $marks, $status, $actor['id']);
            }

            return true;
        });
    }

    /** CSV with enrolment_no and one column per component (existing marks filled in; AB = absent, EX = exempt). */
    public function template(array $actor, int $id): array
    {
        $detail = $this->sheetDetail($actor, $id);
        $lines = [array_merge(['enrolment_no', 'name'], array_column($detail['components'], 'name'))];
        foreach ($detail['students'] as $s) {
            $lines[] = array_merge([$s['enrolment_no'], $s['name']], array_map(static fn ($m) => $m['status'] === 'absent' ? 'AB' : ($m['status'] === 'exempt' ? 'EX' : ($m['marks'] ?? '')), $s['marks']));
        }

        return ['sheet_id' => $id, 'filename' => 'internal-' . $detail['course_code'] . '-' . $id . '.csv', 'csv' => self::csvLines($lines)];
    }

    /** {csv}: header enrolment_no, [name], component names; cells number / AB / EX / empty (skipped). All rows or none. */
    public function import(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $sheet = $this->requireSheet($actor, $id);
        $this->assertDraft($sheet);
        $text = is_string($input['csv'] ?? null) ? $input['csv'] : '';
        if (trim($text) === '' || strlen($text) > 2000000) {
            throw UniversityException::validation(['csv' => 'Send the CSV text (up to 2 MB).']);
        }
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', $text), static fn ($l) => trim($l) !== ''));
        $header = array_map(static fn ($h) => mb_strtolower(trim((string) $h, " \t\"\xEF\xBB\xBF")), str_getcsv(array_shift($lines)));
        if (($header[0] ?? '') !== 'enrolment_no') {
            throw UniversityException::validation(['csv' => 'The first column must be enrolment_no.']);
        }
        $components = [];
        foreach ($this->model->components($id) as $c) {
            $components[mb_strtolower($c['name'])] = (int) $c['id'];
        }
        $columns = [];
        foreach ($header as $i => $h) {
            if ($i > 0 && $h !== 'name') {
                if (!isset($components[$h])) {
                    throw UniversityException::validation(['csv' => 'Unknown component column "' . $h . '".']);
                }
                $columns[$i] = $components[$h];
            }
        }
        $byEnrolment = [];
        foreach ($this->model->sheetStudents($sheet) as $s) {
            $byEnrolment[mb_strtolower($s['enrolment_no'])] = (int) $s['course_registration_id'];
        }
        $rows = [];
        $errors = [];
        foreach ($lines as $n => $line) {
            $cells = str_getcsv($line);
            $cr = $byEnrolment[mb_strtolower(trim((string) ($cells[0] ?? '')))] ?? null;
            if ($cr === null) {
                $errors['line_' . ($n + 2)] = 'Enrolment number ' . trim((string) ($cells[0] ?? '')) . ' is not on this sheet.';
                continue;
            }
            foreach ($columns as $i => $cid) {
                $cell = strtoupper(trim((string) ($cells[$i] ?? '')));
                if ($cell === '') {
                    continue;
                }
                $rows[] = ['course_registration_id' => $cr, 'component_id' => $cid] + ($cell === 'AB' ? ['status' => 'absent'] : ($cell === 'EX' ? ['status' => 'exempt'] : ['status' => 'marked', 'marks' => $cell]));
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($rows === []) {
            throw UniversityException::validation(['csv' => 'The file has no marks.']);
        }
        try {
            $clean = $this->cleanMarks($sheet, $rows);
        } catch (UniversityException $e) {
            throw UniversityException::validation(['csv' => 'Some marks are not valid: ' . implode(' ', array_column($e->getErrors(), 'message'))]);
        }
        $this->storeMarks($actor, $id, $clean);
        $this->log($actor, 'UPDATE', $id, [], ['imported' => count($clean)], 'Internal marks imported');

        return ['imported' => count($clean)] + $this->sheetDetail($actor, $id);
    }

    /** Sends a complete sheet to the approval chain uni_internal_marks. */
    public function submit(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $sheet = $this->requireSheet($actor, $id);
        $this->assertDraft($sheet);
        $detail = $this->sheetDetail($actor, $id);
        if ($detail['students'] === []) {
            throw UniversityException::conflict('No students are registered for this course in this section.', 'NO_STUDENTS');
        }
        if (!$detail['complete']) {
            throw UniversityException::conflict('Every student needs marks (or absent / exempt) in every component first.', 'INCOMPLETE');
        }
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->workflow->submit($actor, ['document_type' => 'uni_internal_marks', 'document_id' => $id, 'org_unit_id' => (int) $sheet['org_unit_id'],
            'document_ref' => $sheet['course_code'] . ' ' . $sheet['class_name'] . ($sheet['section_name'] ? '-' . $sheet['section_name'] : '') . ' ' . $sheet['term']], $this->isTeacher($actor, $sheet) || $this->inScope($actor, $sheet));
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Internal marks submitted for approval');

        return $this->sheetDetail($actor, $id);
    }

    /** {reason} — exam office; an approved sheet goes back to draft and needs approval again. */
    public function unlock(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $sheet = $this->requireSheet($actor, $id);
        $reason = $this->reason($input);
        if ($sheet['status'] !== 'approved') {
            throw UniversityException::conflict('Only an approved sheet can be unlocked.', 'INVALID_STATUS');
        }
        $courseRegIds = $this->model->sheetCourseRegistrations($id);
        $this->assertResultsOpen($this->model->formCoursesOfRegistrations($courseRegIds), $courseRegIds);
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $this->model->update('univexam_internal_sheets', $id, ['status' => 'draft', 'approved_at' => null, 'unlock_reason' => $reason, 'updated_by' => $actor['id']]);
            $this->rebuildMarks($actor, $this->model->formCoursesOfRegistrations($this->model->sheetCourseRegistrations($id)), $reason);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'approved'], ['status' => 'draft', 'reason' => $reason], 'Internal-marks sheet unlocked');

        return $this->sheetDetail($actor, $id);
    }
}
