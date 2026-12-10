<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCurriculumSupport.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * University programmes, their class mapping, and regulations (module U2).
 *
 * Programme semester -> one existing classes row (E2-Q2), so attendance,
 * timetable, fees and exams keep working on classes / sections.
 * Regulations: typed rules + grade scale (E2-Q3), approved through the M4
 * engine as document type uni_regulation and frozen once approved (E2-Q4);
 * an amended regulation is a new version.
 *
 * Reads: admin and staff. Writes and submission: branch administrator.
 */
final class UniversityProgrammeService
{
    use UniversityCurriculumSupport;

    public const LEVELS = ['certificate', 'diploma', 'ug', 'pg', 'pg_diploma', 'integrated', 'mphil', 'phd'];
    public const MODES = ['regular', 'part_time', 'distance', 'online'];
    public const PROGRAMME_STATUSES = ['draft', 'active', 'closed'];
    public const CREDIT_SYSTEMS = ['cbcs', 'nep', 'annual', 'other'];
    public const GRADING_METHODS = ['absolute', 'relative'];
    private const MAX_SEMESTERS = 20;
    private const MAX_GRADES = 20;

    private $model;
    private ?UniversityWorkflowService $workflow;
    /** @var callable|null */
    private $audit;

    public function __construct($model, ?UniversityWorkflowService $workflow = null, ?callable $audit = null)
    {
        $this->model = $model;
        $this->workflow = $workflow;
        $this->audit = $audit;
    }

    // ------------------------------------------------------------ programmes

    public function programmes(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (isset($filters['status']) && in_array($filters['status'], self::PROGRAMME_STATUSES, true)) {
            $clean['status'] = $filters['status'];
        }
        if (isset($filters['level']) && in_array($filters['level'], self::LEVELS, true)) {
            $clean['level'] = $filters['level'];
        }
        if (($unit = $this->positiveInt($filters['org_unit_id'] ?? null)) !== null) {
            $clean['org_unit_id'] = $unit;
        }

        return array_map([$this, 'presentProgramme'], $this->model->programmes($actor['branch_id'], $clean));
    }

    public function programmeDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $programme = $this->requireProgramme($actor, $id);

        return $this->presentProgramme($programme) + [
            'classes' => array_map(static fn ($m) => ['semester_no' => (int) $m['semester_no'], 'class_id' => (int) $m['class_id'], 'class_name' => $m['class_name']], $this->model->classMap($id)),
            'schemes' => array_map(static fn ($s) => ['id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'status' => $s['status'], 'from_academy_year_name' => $s['from_academy_year_name']], $this->model->schemes($actor['branch_id'], ['programme_id' => $id])),
        ];
    }

    public function createProgramme(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $row = $this->validateProgramme($actor, $input, null);
        $id = (int) $this->model->transaction(fn () => $this->model->insertProgramme($row + ['fk_branchID' => $actor['branch_id'], 'created_by' => $actor['id'], 'updated_by' => $actor['id']]));
        $this->log($actor, 'CREATE', $id, [], $row, 'Programme created');

        return $this->programmeDetail($actor, $id);
    }

    public function updateProgramme(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireProgramme($actor, $id);
        $row = $this->validateProgramme($actor, $input, $current);
        $this->model->transaction(function () use ($id, $row, $actor) {
            $this->model->updateProgramme($id, $row + ['updated_by' => $actor['id']]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, $current, $row, 'Programme updated');

        return $this->programmeDetail($actor, $id);
    }

    /** Only a programme without schemes; its class mapping goes with it (the classes stay). */
    public function deleteProgramme(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireProgramme($actor, $id);
        if ($this->model->schemeCountForProgramme($id) > 0) {
            throw UniversityException::conflict('This programme has schemes. Close it instead (status closed).', 'IN_USE');
        }
        if ($this->model->calendarCountForProgramme($id) > 0) {
            throw UniversityException::conflict('This programme has its own term calendar, calendar events or exam sessions. Remove them first, or close the programme instead.', 'IN_USE');
        }
        $this->model->transaction(function () use ($id) {
            $this->model->deleteProgramme($id);

            return true;
        });
        $this->log($actor, 'DELETE', $id, $current, [], 'Programme deleted');

        return ['id' => $id, 'deleted' => true];
    }

    /**
     * Replaces the programme's semester -> class mapping.
     * {"semesters": [{"semester_no": 1, "class_id": 10}, {"semester_no": 2, "create": true}]}
     * "create" adds a class named "<short name or code> - Sem N" like the Academy screen does.
     */
    public function saveClassMap(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $programme = $this->requireProgramme($actor, $id);
        $list = $input['semesters'] ?? null;
        $errors = [];
        if (!is_array($list) || count($list) > (int) $programme['duration_semesters']) {
            throw UniversityException::validation(['semesters' => 'Send up to ' . (int) $programme['duration_semesters'] . ' semesters (the programme duration).']);
        }
        $rows = [];
        $seenSemesters = [];
        $seenClasses = [];
        foreach (array_values($list) as $i => $raw) {
            $f = 'semesters.' . $i . '.';
            $raw = is_array($raw) ? $raw : [];
            $no = $this->intIn($raw['semester_no'] ?? null, 1, (int) $programme['duration_semesters'], $f . 'semester_no', $errors, false, 'Semester');
            if ($no !== null && isset($seenSemesters[$no])) {
                $errors[$f . 'semester_no'] = 'Semester ' . $no . ' is listed twice.';
            }
            $seenSemesters[(int) $no] = true;
            $create = $this->flag($raw['create'] ?? null, false) === 1;
            $classId = $create ? null : $this->positiveInt($raw['class_id'] ?? null);
            if (!$create) {
                if ($classId === null || $this->model->findClass($actor['branch_id'], $classId) === null) {
                    $errors[$f . 'class_id'] = 'Choose a class, or send "create": true.';
                } elseif (isset($seenClasses[$classId])) {
                    $errors[$f . 'class_id'] = 'A class can be used for one semester only.';
                } elseif (($other = $this->model->classMappedElsewhere($classId, $id)) !== null) {
                    $errors[$f . 'class_id'] = 'This class is already used by programme ' . $other['code'] . ' (semester ' . $other['semester_no'] . ').';
                }
                $seenClasses[(int) $classId] = true;
            }
            $rows[] = ['semester_no' => $no, 'class_id' => $classId, 'create' => $create];
        }
        $old = $this->model->classMap($id);
        $registered = $this->model->registeredClassIds($id);
        foreach ($old as $was) {
            if (in_array((int) $was['class_id'], $registered, true)) {
                $kept = array_filter($rows, static fn ($r) => (int) $r['semester_no'] === (int) $was['semester_no'] && (int) $r['class_id'] === (int) $was['class_id']);
                if ($kept === []) {
                    $errors['semesters'] = 'Semester ' . (int) $was['semester_no'] . ' has registered students, so its class (' . $was['class_name'] . ') cannot be changed or removed.';
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $label = (string) ($programme['short_name'] ?: $programme['code']);
        $this->model->transaction(function () use ($actor, $id, &$rows, $label) {
            foreach ($rows as &$row) {
                if ($row['create']) {
                    $row['class_id'] = $this->model->insertClass($actor['branch_id'], mb_substr($label . ' - Sem ' . $row['semester_no'], 0, 60));
                }
            }
            unset($row);
            $this->model->replaceClassMap($id, $rows, $actor['id']);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['classes' => $old], ['classes' => $rows], 'Programme class mapping saved');

        return $this->programmeDetail($actor, $id);
    }

    // ----------------------------------------------------------- regulations

    public function regulations(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (isset($filters['status']) && in_array($filters['status'], ['draft', 'in_approval', 'approved', 'archived'], true)) {
            $clean['status'] = $filters['status'];
        }

        return array_map(fn ($r) => $this->presentRegulation($r, null), $this->model->regulations($actor['branch_id'], $clean));
    }

    public function regulationDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $regulation = $this->requireRegulation($actor, $id);

        $out = $this->presentRegulation($regulation, $this->model->grades($id)) + ['scheme_count' => $this->model->schemeCountForRegulation($id)];
        $divisions = $this->model->divisions($id);
        if ($divisions !== null) {
            $out['divisions'] = array_map(static fn ($d) => ['name' => $d['name'], 'min_cgpa' => $d['min_cgpa'], 'first_attempt_only' => (int) $d['first_attempt_only'] === 1], $divisions);
        }

        return $out;
    }

    public function createRegulation(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        [$row, $grades] = $this->validateRegulation($actor, $input, null);
        $divisions = $this->validateDivisions($input, $row['max_grade_point'], true);
        if ($this->model->nextRegulationVersion($actor['branch_id'], $row['code']) > 1) {
            throw UniversityException::conflict('Regulation ' . $row['code'] . ' already exists. Use "new version" on it instead.', 'CODE_TAKEN');
        }
        $id = (int) $this->model->transaction(function () use ($actor, $row, $grades, $divisions) {
            $id = $this->model->insertRegulation($row + ['fk_branchID' => $actor['branch_id'], 'version' => 1, 'status' => 'draft', 'created_by' => $actor['id'], 'updated_by' => $actor['id']]);
            $this->model->replaceGrades($id, $grades ?? []);
            $this->model->replaceDivisions($id, $divisions ?? []);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['grades' => $grades], 'Regulation created');

        return $this->regulationDetail($actor, $id);
    }

    public function updateRegulation(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireRegulation($actor, $id);
        $this->assertDraft($current['status'], 'regulation');
        if (array_key_exists('code', $input) && strtoupper(trim((string) $input['code'])) !== $current['code']) {
            throw UniversityException::validation(['code' => 'The code of a regulation cannot change.']);
        }
        [$row, $grades] = $this->validateRegulation($actor, $input + ['code' => $current['code']], $current);
        $divisions = $this->validateDivisions($input, $row['max_grade_point'], false);
        $this->model->transaction(function () use ($id, $row, $grades, $divisions, $actor) {
            $this->model->updateRegulation($id, $row + ['updated_by' => $actor['id']]);
            if ($grades !== null) {
                $this->model->replaceGrades($id, $grades);
            }
            if ($divisions !== null) {
                $this->model->replaceDivisions($id, $divisions);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, $current, $row + ['grades' => $grades], 'Regulation updated');

        return $this->regulationDetail($actor, $id);
    }

    public function deleteRegulation(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireRegulation($actor, $id);
        $this->assertDraft($current['status'], 'regulation');
        if ($this->model->schemeCountForRegulation($id) > 0) {
            throw UniversityException::conflict('Schemes use this regulation. Change those schemes first.', 'IN_USE');
        }
        $this->model->transaction(function () use ($id) {
            $this->model->deleteRegulation($id);

            return true;
        });
        $this->log($actor, 'DELETE', $id, $current, [], 'Regulation deleted');

        return ['id' => $id, 'deleted' => true];
    }

    /** Copies an approved / archived regulation (with grades) as the next draft version. */
    public function newRegulationVersion(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireRegulation($actor, $id);
        if (!in_array($current['status'], ['approved', 'archived'], true)) {
            throw UniversityException::conflict('Edit the draft directly; a new version is only needed once a regulation is approved.', 'INVALID_STATUS');
        }
        foreach ($this->model->regulations($actor['branch_id'], ['status' => 'draft']) as $other) {
            if ($other['code'] === $current['code']) {
                throw UniversityException::conflict('A draft version of ' . $current['code'] . ' already exists (version ' . $other['version'] . ').', 'DRAFT_EXISTS');
            }
        }
        $copy = array_diff_key($current, array_flip(['id', 'version', 'status', 'workflow_instance_id', 'approved_at', 'created_at', 'updated_at', 'from_academy_year_name', 'from_start', 'to_academy_year_name', 'to_start']));
        $grades = array_map(static fn ($g) => array_diff_key($g, array_flip(['id', 'regulation_id'])), $this->model->grades($id));
        $divisions = array_map(static fn ($d) => array_diff_key($d, array_flip(['id', 'regulation_id'])), $this->model->divisions($id) ?? []);
        $newId = (int) $this->model->transaction(function () use ($actor, $copy, $grades, $divisions) {
            $newId = $this->model->insertRegulation(['version' => $this->model->nextRegulationVersion($actor['branch_id'], $copy['code']), 'status' => 'draft', 'created_by' => $actor['id'], 'updated_by' => $actor['id']] + $copy);
            $this->model->replaceGrades($newId, $grades);
            $this->model->replaceDivisions($newId, $divisions);

            return $newId;
        });
        $this->log($actor, 'CREATE', $newId, [], ['copied_from' => $id], 'Regulation new version');

        return $this->regulationDetail($actor, $newId);
    }

    /** Sends a draft regulation into its approval chain (document type uni_regulation). */
    public function submitRegulation(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireRegulation($actor, $id);
        $this->assertDraft($current['status'], 'regulation');
        $issues = $this->regulationIssues($current, $this->model->grades($id));
        if ($issues !== []) {
            throw new UniversityException(422, 'The regulation is not complete.', 'NOT_READY', array_map(static fn ($m) => ['field' => 'grades', 'message' => $m, 'code' => 'NOT_READY'], $issues));
        }
        $root = $this->model->rootUnitId($actor['branch_id']);
        if ($root === null) {
            throw UniversityException::conflict('Create the university org unit first.', 'NO_ROOT_UNIT');
        }
        $this->workflowService()->submit($actor, ['document_type' => 'uni_regulation', 'document_id' => $id, 'org_unit_id' => $root, 'document_ref' => $current['code'] . ' v' . $current['version']]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'submitted'], 'Regulation submitted for approval');

        return $this->regulationDetail($actor, $id);
    }

    public function archiveRegulation(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireRegulation($actor, $id);
        if ($current['status'] !== 'approved') {
            throw UniversityException::conflict('Only an approved regulation can be archived.', 'INVALID_STATUS');
        }
        $this->model->updateRegulation($id, ['status' => 'archived', 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'approved'], ['status' => 'archived'], 'Regulation archived');

        return $this->regulationDetail($actor, $id);
    }

    /** Lists for dropdowns. */
    public function options(array $actor): array
    {
        $this->assertReady($actor);

        return [
            'levels' => self::LEVELS, 'modes' => self::MODES, 'programme_statuses' => self::PROGRAMME_STATUSES,
            'credit_systems' => self::CREDIT_SYSTEMS, 'grading_methods' => self::GRADING_METHODS,
            'course_types' => UniversityCurriculumService::COURSE_TYPES, 'assessments' => UniversityCurriculumService::ASSESSMENTS,
            'tracks' => UniversityCurriculumService::TRACKS, 'award_levels' => UniversityCurriculumService::AWARD_LEVELS,
            'prerequisite_kinds' => ['pass', 'corequisite'],
        ];
    }

    // ------------------------------------------------------------- internals

    private function validateProgramme(array $actor, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $row = [];
        $row['code'] = $this->code($pick('code'), 30, 'code', $errors);
        if ($row['code'] !== null && $this->model->codeTaken('uni_programmes', $actor['branch_id'], $row['code'], (int) ($current['id'] ?? 0))) {
            $errors['code'] = 'Another programme already uses this code.';
        }
        if ($current !== null && $row['code'] !== null && $row['code'] !== $current['code'] && $this->model->schemeCountForProgramme((int) $current['id']) > 0) {
            $errors['code'] = 'The code cannot change once the programme has schemes.';
        }
        $row['name'] = $this->text($pick('name'), 200, 'name', $errors, true, 'Name');
        $row['name_hi'] = $this->text($pick('name_hi'), 200, 'name_hi', $errors, false, 'Hindi name');
        $row['short_name'] = $this->text($pick('short_name'), 60, 'short_name', $errors, false, 'Short name');
        $row['degree_name'] = $this->text($pick('degree_name'), 100, 'degree_name', $errors, false, 'Degree name');
        $row['level'] = $this->choice($pick('level'), self::LEVELS, 'level', $errors);
        $row['discipline'] = $this->text($pick('discipline'), 100, 'discipline', $errors, false, 'Discipline');
        $unitId = $this->positiveInt($pick('org_unit_id'));
        $unit = $unitId === null ? null : $this->model->findUnit($actor['branch_id'], $unitId);
        if ($unit === null) {
            $errors['org_unit_id'] = 'Choose the owning department or school.';
        }
        $row['org_unit_id'] = $unitId;
        $row['duration_semesters'] = $this->intIn($pick('duration_semesters'), 1, self::MAX_SEMESTERS, 'duration_semesters', $errors, false, 'Duration');
        $row['max_duration_semesters'] = $this->intIn($pick('max_duration_semesters'), 1, 2 * self::MAX_SEMESTERS, 'max_duration_semesters', $errors, true, 'Maximum duration');
        if ($row['duration_semesters'] !== null && $row['max_duration_semesters'] !== null && $row['max_duration_semesters'] < $row['duration_semesters']) {
            $errors['max_duration_semesters'] = 'Maximum duration cannot be shorter than the duration.';
        }
        if ($current !== null && $row['duration_semesters'] !== null && $row['duration_semesters'] < $this->model->maxMappedSemester((int) $current['id'])) {
            $errors['duration_semesters'] = 'Classes are mapped up to semester ' . $this->model->maxMappedSemester((int) $current['id']) . '. Remove those first.';
        } elseif ($current !== null && $row['duration_semesters'] !== null && $row['duration_semesters'] < $this->model->maxSchemeSemester((int) $current['id'])) {
            $errors['duration_semesters'] = 'A scheme of this programme uses semester ' . $this->model->maxSchemeSemester((int) $current['id']) . '.';
        }
        $row['mode'] = $this->choice($pick('mode'), self::MODES, 'mode', $errors, 'regular');
        $row['intake'] = $this->intIn($pick('intake'), 1, 60000, 'intake', $errors, true, 'Intake');
        $row['approving_body'] = $this->text($pick('approving_body'), 30, 'approving_body', $errors, false, 'Approving body');
        $row['approval_ref'] = $this->text($pick('approval_ref'), 100, 'approval_ref', $errors, false, 'Approval reference');
        $row['is_nep'] = $this->flag($pick('is_nep'), false);
        $row['status'] = $this->choice($pick('status'), self::PROGRAMME_STATUSES, 'status', $errors, 'draft');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    /** @return array{0: array, 1: ?list<array>} regulation row and grades (null = grades not sent on update) */
    private function validateRegulation(array $actor, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $row = [];
        $row['code'] = $this->code($pick('code'), 30, 'code', $errors);
        $row['name'] = $this->text($pick('name'), 200, 'name', $errors, true, 'Name');
        $from = $this->academyYearOf($actor, $pick('from_academy_year_id'), 'from_academy_year_id', $errors, false);
        $to = $this->academyYearOf($actor, $pick('to_academy_year_id'), 'to_academy_year_id', $errors, true);
        if ($from !== null && $to !== null && $to['start_date'] < $from['start_date']) {
            $errors['to_academy_year_id'] = 'The last batch cannot be before the first batch.';
        }
        $row['from_academy_year_id'] = $from === null ? null : (int) $from['id'];
        $row['to_academy_year_id'] = $to === null ? null : (int) $to['id'];
        $row['credit_system'] = $this->choice($pick('credit_system'), self::CREDIT_SYSTEMS, 'credit_system', $errors, 'cbcs');
        $row['grading_method'] = $this->choice($pick('grading_method'), self::GRADING_METHODS, 'grading_method', $errors, 'absolute');
        $row['max_grade_point'] = $this->decimal($pick('max_grade_point') ?? '10', 2, 10, 'max_grade_point', $errors, false, 'Maximum grade point');
        foreach (['min_attendance_pct' => ['75', false], 'condonation_attendance_pct' => [null, true], 'internal_weight_pct' => ['30', false], 'min_internal_pass_pct' => [null, true], 'min_external_pass_pct' => [null, true], 'min_course_pass_pct' => ['40', false]] as $field => [$default, $nullable]) {
            $value = $pick($field);
            $row[$field] = $this->decimal($value === null && !$nullable ? $default : $value, 2, 100, $field, $errors, $nullable, 'Percentage');
        }
        if ($row['condonation_attendance_pct'] !== null && $row['min_attendance_pct'] !== null && self::scaled($row['condonation_attendance_pct'], 2) > self::scaled($row['min_attendance_pct'], 2)) {
            $errors['condonation_attendance_pct'] = 'Condonation limit cannot be above the minimum attendance.';
        }
        $row['min_sgpa_promotion'] = $this->decimal($pick('min_sgpa_promotion'), 2, 10, 'min_sgpa_promotion', $errors, true, 'Minimum SGPA');
        $row['max_backlogs_for_promotion'] = $this->intIn($pick('max_backlogs_for_promotion'), 0, 50, 'max_backlogs_for_promotion', $errors, true, 'Backlog limit');
        $row['cgpa_percent_factor'] = $this->decimal($pick('cgpa_percent_factor'), 2, 20, 'cgpa_percent_factor', $errors, true, 'CGPA factor');
        $row['grace_marks_max'] = $this->intIn($pick('grace_marks_max') ?? 0, 0, 50, 'grace_marks_max', $errors, false, 'Grace marks');
        $row['notes'] = $this->text($pick('notes'), 20000, 'notes', $errors, false, 'Notes');

        $grades = null;
        if ($current === null || array_key_exists('grades', $input)) {
            $grades = [];
            $list = $input['grades'] ?? [];
            if (!is_array($list) || count($list) > self::MAX_GRADES) {
                $errors['grades'] = 'Up to ' . self::MAX_GRADES . ' grades.';
                $list = [];
            }
            $seen = [];
            foreach (array_values($list) as $i => $g) {
                $f = 'grades.' . $i . '.';
                $g = is_array($g) ? $g : [];
                $grade = is_scalar($g['grade'] ?? null) ? trim((string) $g['grade']) : '';
                if (!preg_match('/^[A-Za-z][A-Za-z+\-]{0,4}$/', $grade)) {
                    $errors[$f . 'grade'] = 'Grade: 1-5 letters, + or -.';
                } elseif (isset($seen[strtoupper($grade)])) {
                    $errors[$f . 'grade'] = 'Grade ' . $grade . ' is listed twice.';
                }
                $seen[strtoupper($grade)] = true;
                $point = $this->decimal($g['grade_point'] ?? null, 2, 10, $f . 'grade_point', $errors, false, 'Grade point');
                if ($point !== null && $row['max_grade_point'] !== null && self::scaled($point, 2) > self::scaled($row['max_grade_point'], 2)) {
                    $errors[$f . 'grade_point'] = 'Grade point cannot be above the maximum grade point.';
                }
                $min = $this->decimal($g['min_pct'] ?? null, 2, 100, $f . 'min_pct', $errors, false, 'From %');
                $max = $this->decimal($g['max_pct'] ?? null, 2, 100, $f . 'max_pct', $errors, false, 'To %');
                if ($min !== null && $max !== null && self::scaled($min, 2) > self::scaled($max, 2)) {
                    $errors[$f . 'max_pct'] = 'To % cannot be below From %.';
                }
                $grades[] = [
                    'grade' => $grade, 'grade_point' => $point, 'min_pct' => $min, 'max_pct' => $max,
                    'description' => $this->text($g['description'] ?? null, 60, $f . 'description', $errors, false, 'Description'),
                    'is_pass' => $this->flag($g['is_pass'] ?? null, true), 'sort_order' => $i + 1,
                ];
            }
            if (!isset($errors['grades']) && ($overlap = $this->gradeOverlap($grades)) !== null) {
                $errors['grades'] = $overlap;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$row, $grades];
    }

    /**
     * Division bands {name, min_cgpa, first_attempt_only} (U5c). Null when not
     * sent on an update.
     */
    private function validateDivisions(array $input, ?string $maxGradePoint, bool $creating): ?array
    {
        if (!$creating && !array_key_exists('divisions', $input)) {
            return null;
        }
        $list = $input['divisions'] ?? [];
        $errors = [];
        if (!is_array($list) || !array_is_list($list) || count($list) > 10) {
            throw UniversityException::validation(['divisions' => 'Send a list of up to 10 divisions.']);
        }
        $out = [];
        $seen = [];
        foreach ($list as $i => $d) {
            $f = 'divisions.' . $i . '.';
            $d = is_array($d) ? $d : [];
            $name = $this->text($d['name'] ?? null, 60, $f . 'name', $errors, true, 'Name');
            if ($name !== null && isset($seen[mb_strtolower($name)])) {
                $errors[$f . 'name'] = 'Division ' . $name . ' is listed twice.';
            }
            $seen[mb_strtolower((string) $name)] = true;
            $min = $this->decimal($d['min_cgpa'] ?? null, 2, 10, $f . 'min_cgpa', $errors, false, 'Minimum CGPA');
            if ($min !== null && $maxGradePoint !== null && self::scaled($min, 2) > self::scaled($maxGradePoint, 2)) {
                $errors[$f . 'min_cgpa'] = 'Minimum CGPA cannot be above the maximum grade point.';
            }
            $out[] = ['name' => $name, 'min_cgpa' => $min, 'first_attempt_only' => $this->flag($d['first_attempt_only'] ?? null, false), 'sort_order' => $i + 1];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $out;
    }

    private function gradeOverlap(array $grades): ?string
    {
        $bands = array_values(array_filter($grades, static fn ($g) => $g['min_pct'] !== null && $g['max_pct'] !== null));
        usort($bands, static fn ($a, $b) => self::scaled($a['min_pct'], 2) <=> self::scaled($b['min_pct'], 2));
        for ($i = 1; $i < count($bands); $i++) {
            if (self::scaled($bands[$i]['min_pct'], 2) <= self::scaled($bands[$i - 1]['max_pct'], 2)) {
                return 'Grades ' . $bands[$i - 1]['grade'] . ' and ' . $bands[$i]['grade'] . ' overlap.';
            }
        }

        return null;
    }

    /** Problems that block submission: a grade scale covering 0-100 % without gaps, with a pass and a fail grade. */
    private function regulationIssues(array $regulation, array $grades): array
    {
        if ($grades === []) {
            return ['Add the grade scale.'];
        }
        $issues = [];
        if ($regulation['grading_method'] === 'absolute') {
            usort($grades, static fn ($a, $b) => self::scaled($a['min_pct'], 2) <=> self::scaled($b['min_pct'], 2));
            $expected = 0;
            foreach ($grades as $g) {
                if (self::scaled($g['min_pct'], 2) !== $expected) {
                    $issues[] = 'The grade scale has a gap or overlap at ' . self::unscale($expected, 2) . ' %.';
                    break;
                }
                $expected = self::scaled($g['max_pct'], 2) + 1;
            }
            if ($issues === [] && $expected !== 10001) {
                $issues[] = 'The grade scale must reach 100 %.';
            }
        }
        $pass = array_filter($grades, static fn ($g) => (int) $g['is_pass'] === 1);
        if ($pass === [] || count($pass) === count($grades)) {
            $issues[] = 'The scale needs at least one pass grade and one fail grade.';
        }

        return $issues;
    }

    private function assertDraft(string $status, string $what): void
    {
        if ($status === 'in_approval') {
            throw UniversityException::conflict('This ' . $what . ' is in approval. Wait until it is returned, or cancel the approval.', 'IN_APPROVAL');
        }
        if ($status !== 'draft') {
            throw UniversityException::conflict('This ' . $what . ' is ' . $status . ' and cannot change. Create a new version instead.', 'FROZEN');
        }
    }

    private function workflowService(): UniversityWorkflowService
    {
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow service not configured.');
        }

        return $this->workflow;
    }

    private function requireProgramme(array $actor, int $id): array
    {
        $programme = $id > 0 ? $this->model->findProgramme($actor['branch_id'], $id) : null;
        if ($programme === null) {
            throw UniversityException::notFound('Programme not found.');
        }

        return $programme;
    }

    private function requireRegulation(array $actor, int $id): array
    {
        $regulation = $id > 0 ? $this->model->findRegulation($actor['branch_id'], $id) : null;
        if ($regulation === null) {
            throw UniversityException::notFound('Regulation not found.');
        }

        return $regulation;
    }

    private function presentProgramme(array $p): array
    {
        return [
            'id' => (int) $p['id'], 'code' => $p['code'], 'name' => $p['name'], 'name_hi' => $p['name_hi'], 'short_name' => $p['short_name'],
            'degree_name' => $p['degree_name'], 'level' => $p['level'], 'discipline' => $p['discipline'],
            'org_unit_id' => (int) $p['org_unit_id'], 'org_unit_name' => $p['org_unit_name'] ?? null,
            'duration_semesters' => (int) $p['duration_semesters'], 'max_duration_semesters' => $p['max_duration_semesters'] === null ? null : (int) $p['max_duration_semesters'],
            'mode' => $p['mode'], 'intake' => $p['intake'] === null ? null : (int) $p['intake'], 'approving_body' => $p['approving_body'], 'approval_ref' => $p['approval_ref'],
            'is_nep' => (int) $p['is_nep'] === 1, 'status' => $p['status'],
            'scheme_count' => isset($p['scheme_count']) ? (int) $p['scheme_count'] : null,
        ];
    }

    private function presentRegulation(array $r, ?array $grades): array
    {
        $out = [
            'id' => (int) $r['id'], 'code' => $r['code'], 'version' => (int) $r['version'], 'name' => $r['name'],
            'from_academy_year_id' => (int) $r['from_academy_year_id'], 'from_academy_year_name' => $r['from_academy_year_name'] ?? null,
            'to_academy_year_id' => $r['to_academy_year_id'] === null ? null : (int) $r['to_academy_year_id'], 'to_academy_year_name' => $r['to_academy_year_name'] ?? null,
            'credit_system' => $r['credit_system'], 'grading_method' => $r['grading_method'], 'max_grade_point' => $r['max_grade_point'],
            'min_attendance_pct' => $r['min_attendance_pct'], 'condonation_attendance_pct' => $r['condonation_attendance_pct'],
            'internal_weight_pct' => $r['internal_weight_pct'], 'min_internal_pass_pct' => $r['min_internal_pass_pct'],
            'min_external_pass_pct' => $r['min_external_pass_pct'], 'min_course_pass_pct' => $r['min_course_pass_pct'],
            'min_sgpa_promotion' => $r['min_sgpa_promotion'], 'max_backlogs_for_promotion' => $r['max_backlogs_for_promotion'] === null ? null : (int) $r['max_backlogs_for_promotion'],
            'cgpa_percent_factor' => $r['cgpa_percent_factor'], 'grace_marks_max' => (int) $r['grace_marks_max'], 'notes' => $r['notes'],
            'status' => $r['status'], 'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'approved_at' => $r['approved_at'],
        ];
        if (isset($r['scheme_count'])) {
            $out['scheme_count'] = (int) $r['scheme_count'];
        }
        if ($grades !== null) {
            $out['grades'] = array_map(static fn ($g) => ['grade' => $g['grade'], 'grade_point' => $g['grade_point'], 'min_pct' => $g['min_pct'], 'max_pct' => $g['max_pct'], 'description' => $g['description'], 'is_pass' => (int) $g['is_pass'] === 1], $grades);
        }

        return $out;
    }
}
