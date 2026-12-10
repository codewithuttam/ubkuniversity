<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCurriculumSupport.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * University course catalogue and programme schemes (module U2).
 *
 * Course -> one existing subjects row (E2-Q1), so attendance / timetable /
 * marks keep working. Prerequisite cycles ("pass" kind) are refused.
 * A course used by an approved or in-approval scheme keeps its credits,
 * L-T-P, type and marks; title, subject, syllabus and status can change.
 *
 * Scheme = programme x regulation x admission-batch range. Its structure
 * (semesters, slots, elective baskets, NEP exit awards) is saved as a whole
 * while the scheme is a draft, approved through the M4 engine as document
 * type uni_scheme, and frozen once approved (E2-Q4); later batches get a
 * copy. A basket slot means "pick choose_count courses from this basket".
 *
 * Reads: admin and staff. Writes and submission: branch administrator.
 */
final class UniversityCurriculumService
{
    use UniversityCurriculumSupport;

    public const COURSE_TYPES = ['core', 'dse', 'ge', 'mdc', 'aec', 'sec', 'vac', 'minor', 'project', 'internship', 'seminar', 'audit'];
    public const ASSESSMENTS = ['theory', 'practical', 'theory_practical', 'project', 'viva', 'none'];
    public const TRACKS = ['common', 'honours', 'research', 'minor', 'major'];
    public const AWARD_LEVELS = ['certificate', 'diploma', 'degree', 'honours', 'honours_research'];
    /** Course fields an approved / in-approval scheme depends on. */
    private const LOCKED_COURSE_FIELDS = ['course_type', 'lecture_hours', 'tutorial_hours', 'practical_hours', 'credits', 'assessment', 'max_internal', 'max_external', 'is_credit_bearing'];
    private const MAX_PREREQUISITES = 20;
    private const MAX_SLOTS = 40;
    private const MAX_BASKETS = 40;
    private const MAX_BASKET_COURSES = 100;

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

    // --------------------------------------------------------------- courses

    public function courses(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (isset($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true)) {
            $clean['status'] = $filters['status'];
        }
        if (isset($filters['course_type']) && in_array($filters['course_type'], self::COURSE_TYPES, true)) {
            $clean['course_type'] = $filters['course_type'];
        }
        if (($unit = $this->positiveInt($filters['org_unit_id'] ?? null)) !== null) {
            $clean['org_unit_id'] = $unit;
        }
        if (isset($filters['q']) && is_string($filters['q']) && trim($filters['q']) !== '') {
            $clean['q'] = mb_substr(trim($filters['q']), 0, 60);
        }

        return array_map([$this, 'presentCourse'], $this->model->courses($actor['branch_id'], $clean));
    }

    public function courseDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $course = $this->requireCourse($actor, $id);
        $usage = $this->model->courseUsage($id);

        return $this->presentCourse($course) + [
            'prerequisites' => array_map(static fn ($p) => ['course_id' => (int) $p['course_id'], 'code' => $p['code'], 'title' => $p['title'], 'kind' => $p['kind']], $this->model->prerequisites($id)),
            'used_in_schemes' => $usage['schemes'],
            'required_by_count' => $usage['required_by'],
            'locked' => $this->isLocked($usage),
        ];
    }

    /** Body as presentCourse, plus "prerequisites": [{course_id, kind}] and "create_subject": true. */
    public function createCourse(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        [$row, $prerequisites, $createSubject] = $this->validateCourse($actor, $input, null);
        $id = (int) $this->model->transaction(function () use ($actor, $row, $prerequisites, $createSubject) {
            if ($createSubject) {
                $row['subject_id'] = $this->model->insertSubject($actor['branch_id'], mb_substr($row['title'], 0, 100), $row['code'], $row['assessment'] !== 'practical', in_array($row['assessment'], ['practical', 'theory_practical'], true));
            }
            $id = $this->model->insertCourse($row + ['fk_branchID' => $actor['branch_id'], 'created_by' => $actor['id'], 'updated_by' => $actor['id']]);
            $this->model->replacePrerequisites($id, $prerequisites ?? []);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['prerequisites' => $prerequisites], 'Course created');

        return $this->courseDetail($actor, $id);
    }

    public function updateCourse(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireCourse($actor, $id);
        [$row, $prerequisites, $createSubject] = $this->validateCourse($actor, $input, $current);
        if ($this->isLocked($this->model->courseUsage($id))) {
            foreach (self::LOCKED_COURSE_FIELDS as $field) {
                if ((string) $row[$field] !== (string) $current[$field] && self::sameNumber($row[$field], $current[$field]) === false) {
                    throw UniversityException::conflict('An approved scheme uses this course, so its credits, hours, type and marks cannot change. Create a new course code instead.', 'COURSE_LOCKED');
                }
            }
        }
        $this->model->transaction(function () use ($actor, $id, $row, $prerequisites, $createSubject) {
            if ($createSubject) {
                $row['subject_id'] = $this->model->insertSubject($actor['branch_id'], mb_substr($row['title'], 0, 100), $row['code'], $row['assessment'] !== 'practical', in_array($row['assessment'], ['practical', 'theory_practical'], true));
            }
            $this->model->updateCourse($id, $row + ['updated_by' => $actor['id']]);
            if ($prerequisites !== null) {
                $this->model->replacePrerequisites($id, $prerequisites);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, $current, $row + ['prerequisites' => $prerequisites], 'Course updated');

        return $this->courseDetail($actor, $id);
    }

    /** Only an unused course. The linked subject stays. */
    public function deleteCourse(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireCourse($actor, $id);
        $usage = $this->model->courseUsage($id);
        if ($usage['schemes'] !== [] || $usage['required_by'] > 0 || ($usage['exams'] ?? 0) > 0) {
            throw UniversityException::conflict('This course is used by ' . count($usage['schemes']) . ' scheme(s), is a prerequisite of ' . $usage['required_by'] . ' course(s) and appears ' . ($usage['exams'] ?? 0) . ' time(s) in exams. Make it inactive instead.', 'IN_USE');
        }
        $this->model->transaction(function () use ($id) {
            $this->model->deleteCourse($id);

            return true;
        });
        $this->log($actor, 'DELETE', $id, $current, [], 'Course deleted');

        return ['id' => $id, 'deleted' => true];
    }

    // --------------------------------------------------------------- schemes

    public function schemes(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (isset($filters['status']) && in_array($filters['status'], ['draft', 'in_approval', 'approved', 'archived'], true)) {
            $clean['status'] = $filters['status'];
        }
        foreach (['programme_id', 'regulation_id'] as $key) {
            if (($value = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $value;
            }
        }

        return array_map([$this, 'presentScheme'], $this->model->schemes($actor['branch_id'], $clean));
    }

    /** Head, full structure, and a summary with credits per semester and the issues that block submission. */
    public function schemeDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $scheme = $this->requireScheme($actor, $id);
        $semesters = $this->model->semesters($id);
        $slots = $this->model->slots($id);
        $baskets = $this->model->baskets($id);
        $basketCourses = $this->model->basketCourses($id);
        $exits = $this->model->exitAwards($id);

        $coursesByBasket = [];
        foreach ($basketCourses as $bc) {
            $coursesByBasket[(int) $bc['basket_id']][] = $bc;
        }
        $slotsBySemester = [];
        foreach ($slots as $slot) {
            $slotsBySemester[(int) $slot['semester_no']][] = $slot;
        }

        return $this->presentScheme($scheme) + [
            'semesters' => array_map(fn ($s) => [
                'semester_no' => (int) $s['semester_no'], 'min_credits' => $s['min_credits'], 'max_credits' => $s['max_credits'],
                'slots' => array_map(static fn ($sl) => [
                    'slot_no' => (int) $sl['slot_no'], 'course_id' => $sl['course_id'] === null ? null : (int) $sl['course_id'],
                    'course_code' => $sl['course_code'], 'course_title' => $sl['course_title'], 'credits' => $sl['course_credits'], 'course_type' => $sl['course_type'],
                    'basket_code' => $sl['basket_code'], 'track' => $sl['track'], 'is_mandatory' => (int) $sl['is_mandatory'] === 1,
                ], $slotsBySemester[(int) $s['semester_no']] ?? []),
            ], $semesters),
            'baskets' => array_map(static fn ($b) => [
                'code' => $b['code'], 'name' => $b['name'], 'choose_count' => (int) $b['choose_count'],
                'courses' => array_map(static fn ($c) => ['course_id' => (int) $c['course_id'], 'code' => $c['code'], 'title' => $c['title'], 'credits' => $c['credits'], 'course_type' => $c['course_type'], 'capacity' => $c['capacity'] === null ? null : (int) $c['capacity']], $coursesByBasket[(int) $b['id']] ?? []),
            ], $baskets),
            'exit_awards' => array_map(static fn ($e) => ['after_semester_no' => (int) $e['after_semester_no'], 'award_level' => $e['award_level'], 'award_name' => $e['award_name'], 'min_credits' => $e['min_credits'], 'extra_requirement' => $e['extra_requirement']], $exits),
            'summary' => $this->summary($actor, $scheme, $semesters, $slots, $baskets, $coursesByBasket),
        ];
    }

    /** Head fields, plus optionally the structure (semesters, baskets, exit_awards). */
    public function createScheme(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $head = $this->validateSchemeHead($actor, $input, null);
        $structure = $this->hasStructure($input) ? $this->validateStructure($actor, $input, $head['programme']) : null;
        $row = $head['row'];
        $id = (int) $this->model->transaction(function () use ($actor, $row, $structure) {
            $id = $this->model->insertScheme($row + ['fk_branchID' => $actor['branch_id'], 'status' => 'draft', 'created_by' => $actor['id'], 'updated_by' => $actor['id']]);
            if ($structure !== null) {
                $this->model->replaceStructure($id, ...$structure);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['structure' => $structure], 'Scheme created');

        return $this->schemeDetail($actor, $id);
    }

    /** Draft only. Structure keys that are sent replace the whole structure. */
    public function updateScheme(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireScheme($actor, $id);
        $this->assertDraft($current['status']);
        $head = $this->validateSchemeHead($actor, $input, $current);
        $structure = $this->hasStructure($input) ? $this->validateStructure($actor, $input + $this->currentStructureInput($id), $head['programme']) : null;
        $row = $head['row'];
        $this->model->transaction(function () use ($actor, $id, $row, $structure) {
            $this->model->updateScheme($id, $row + ['updated_by' => $actor['id']]);
            if ($structure !== null) {
                $this->model->replaceStructure($id, ...$structure);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, $current, $row + ['structure' => $structure], 'Scheme updated');

        return $this->schemeDetail($actor, $id);
    }

    public function deleteScheme(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireScheme($actor, $id);
        $this->assertDraft($current['status']);
        $this->model->transaction(function () use ($id) {
            $this->model->deleteScheme($id);

            return true;
        });
        $this->log($actor, 'DELETE', $id, $current, [], 'Scheme deleted');

        return ['id' => $id, 'deleted' => true];
    }

    /** New draft with the same structure, for later batches: {code, name, from_academy_year_id, to_academy_year_id?, regulation_id?}. */
    public function copyScheme(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $source = $this->requireScheme($actor, $id);
        $structure = $this->currentStructureInput($id);
        $headInput = $input + [
            'programme_id' => (int) $source['programme_id'], 'regulation_id' => (int) $source['regulation_id'],
            'specialization' => $source['specialization'], 'min_credits_award' => $source['min_credits_award'], 'to_academy_year_id' => null,
        ];
        $headInput['programme_id'] = (int) $source['programme_id'];

        return $this->createScheme($actor, $headInput + $structure);
    }

    public function submitScheme(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $detail = $this->schemeDetail($actor, $id);
        $this->assertDraft($detail['status']);
        $errors = array_values(array_filter($detail['summary']['issues'], static fn ($i) => $i['level'] === 'error'));
        if ($errors !== []) {
            throw new UniversityException(422, 'The scheme is not complete.', 'NOT_READY', array_map(static fn ($i) => ['field' => $i['field'], 'message' => $i['message'], 'code' => $i['code']], $errors));
        }
        $programme = $this->model->findProgramme($actor['branch_id'], $detail['programme_id']);
        $this->workflowService()->submit($actor, ['document_type' => 'uni_scheme', 'document_id' => $id, 'org_unit_id' => (int) $programme['org_unit_id'], 'document_ref' => $detail['code']]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'submitted'], 'Scheme submitted for approval');

        return $this->schemeDetail($actor, $id);
    }

    /**
     * Sets the last admission batch of an approved scheme (its curriculum stays
     * frozen), so a newer scheme can take the following batches.
     * {"to_academy_year_id": 12}
     */
    public function closeSchemeBatches(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireScheme($actor, $id);
        if ($current['status'] !== 'approved') {
            throw UniversityException::conflict('Only an approved scheme can be closed to new batches; edit a draft directly.', 'INVALID_STATUS');
        }
        $errors = [];
        $to = $this->academyYearOf($actor, $input['to_academy_year_id'] ?? null, 'to_academy_year_id', $errors, false);
        $from = $this->model->academyYear($actor['branch_id'], (int) $current['from_academy_year_id']);
        if ($to !== null && $from !== null && $to['start_date'] < $from['start_date']) {
            $errors['to_academy_year_id'] = 'The last batch cannot be before the first batch.';
        }
        if ($to !== null && $current['to_academy_year_id'] !== null) {
            $old = $this->model->academyYear($actor['branch_id'], (int) $current['to_academy_year_id']);
            if ($old !== null && $to['start_date'] > $old['start_date']) {
                $errors['to_academy_year_id'] = 'An approved scheme can only end earlier, not later.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateScheme($id, ['to_academy_year_id' => (int) $to['id'], 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, ['to_academy_year_id' => $current['to_academy_year_id']], ['to_academy_year_id' => (int) $to['id']], 'Scheme closed to later batches');

        return $this->schemeDetail($actor, $id);
    }

    public function archiveScheme(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireScheme($actor, $id);
        if ($current['status'] !== 'approved') {
            throw UniversityException::conflict('Only an approved scheme can be archived.', 'INVALID_STATUS');
        }
        $this->model->updateScheme($id, ['status' => 'archived', 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'approved'], ['status' => 'archived'], 'Scheme archived');

        return $this->schemeDetail($actor, $id);
    }

    // ------------------------------------------------------- course internals

    /** @return array{0: array, 1: ?list<array>, 2: bool} row, prerequisites (null = not sent on update), create subject */
    private function validateCourse(array $actor, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $id = (int) ($current['id'] ?? 0);
        $row = [];
        $row['code'] = $this->code($pick('code'), 30, 'code', $errors);
        if ($row['code'] !== null && $this->model->codeTaken('uni_courses', $actor['branch_id'], $row['code'], $id)) {
            $errors['code'] = 'Another course already uses this code.';
        }
        if ($current !== null && $row['code'] !== null && $row['code'] !== $current['code'] && $this->model->courseUsage($id)['schemes'] !== []) {
            $errors['code'] = 'The code cannot change once a scheme uses the course.';
        }
        $row['title'] = $this->text($pick('title'), 200, 'title', $errors, true, 'Title');
        $row['title_hi'] = $this->text($pick('title_hi'), 200, 'title_hi', $errors, false, 'Hindi title');
        $unitId = $this->positiveInt($pick('org_unit_id'));
        if ($unitId === null || $this->model->findUnit($actor['branch_id'], $unitId) === null) {
            $errors['org_unit_id'] = 'Choose the offering department.';
        }
        $row['org_unit_id'] = $unitId;
        $row['course_type'] = $this->choice($pick('course_type'), self::COURSE_TYPES, 'course_type', $errors);
        foreach (['lecture_hours' => 'Lecture hours', 'tutorial_hours' => 'Tutorial hours', 'practical_hours' => 'Practical hours'] as $field => $label) {
            $row[$field] = $this->intIn($pick($field) ?? 0, 0, 40, $field, $errors, false, $label);
        }
        $row['credits'] = $this->decimal($pick('credits'), 1, 99, 'credits', $errors, false, 'Credits');
        $row['assessment'] = $this->choice($pick('assessment'), self::ASSESSMENTS, 'assessment', $errors, 'theory');
        $row['max_internal'] = $this->intIn($pick('max_internal') ?? 0, 0, 1000, 'max_internal', $errors, false, 'Internal marks');
        $row['max_external'] = $this->intIn($pick('max_external') ?? 0, 0, 1000, 'max_external', $errors, false, 'External marks');
        if ($row['assessment'] !== null && $row['assessment'] !== 'none' && $row['max_internal'] === 0 && $row['max_external'] === 0) {
            $errors['max_external'] = 'Give the internal and / or external maximum marks.';
        }
        $row['is_credit_bearing'] = $this->flag($pick('is_credit_bearing'), true);
        $url = $this->text($pick('syllabus_url'), 500, 'syllabus_url', $errors, false, 'Syllabus link');
        if ($url !== null && !preg_match('#^https?://#i', $url)) {
            $errors['syllabus_url'] = 'Syllabus link must start with http:// or https://.';
        }
        $row['syllabus_url'] = $url;
        $row['status'] = $this->choice($pick('status'), ['active', 'inactive'], 'status', $errors, 'active');

        $createSubject = $this->flag($input['create_subject'] ?? null, false) === 1;
        $subjectValue = array_key_exists('subject_id', $input) ? $input['subject_id'] : ($current['subject_id'] ?? null);
        $row['subject_id'] = null;
        if ($createSubject) {
            if ($row['code'] !== null && mb_strlen($row['code']) > 100) {
                $errors['code'] = 'Code too long for a subject.';
            }
        } elseif ($subjectValue !== null && $subjectValue !== '') {
            $subjectId = $this->positiveInt($subjectValue);
            if ($subjectId === null || $this->model->findSubject($actor['branch_id'], $subjectId) === null) {
                $errors['subject_id'] = 'Choose an existing subject, or send "create_subject": true.';
            } elseif (($other = $this->model->subjectLinkedCourse($subjectId, $id)) !== null) {
                $errors['subject_id'] = 'This subject is already linked to course ' . $other['code'] . '.';
            } else {
                $row['subject_id'] = $subjectId;
            }
        }

        $prerequisites = null;
        if ($current === null || array_key_exists('prerequisites', $input)) {
            $prerequisites = $this->validatePrerequisites($actor, $id, $input['prerequisites'] ?? [], $errors);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$row, $prerequisites, $createSubject];
    }

    private function validatePrerequisites(array $actor, int $courseId, $list, array &$errors): array
    {
        if (!is_array($list) || count($list) > self::MAX_PREREQUISITES) {
            $errors['prerequisites'] = 'Up to ' . self::MAX_PREREQUISITES . ' prerequisites.';

            return [];
        }
        $rows = [];
        $ids = [];
        foreach (array_values($list) as $i => $raw) {
            $raw = is_array($raw) ? $raw : [];
            $pid = $this->positiveInt($raw['course_id'] ?? null);
            $kind = $this->choice($raw['kind'] ?? null, ['pass', 'corequisite'], 'prerequisites.' . $i . '.kind', $errors, 'pass');
            if ($pid === null || ($courseId > 0 && $pid === $courseId)) {
                $errors['prerequisites.' . $i . '.course_id'] = 'Choose another course.';
                continue;
            }
            if (isset($ids[$pid])) {
                $errors['prerequisites.' . $i . '.course_id'] = 'Listed twice.';
                continue;
            }
            $ids[$pid] = true;
            $rows[] = ['course_id' => $pid, 'kind' => $kind];
        }
        $found = $this->model->coursesByIds($actor['branch_id'], array_keys($ids));
        foreach ($rows as $i => $row) {
            if (!isset($found[$row['course_id']])) {
                $errors['prerequisites.' . $i . '.course_id'] = 'Course not found.';
            }
        }
        if ($courseId > 0 && !isset($errors['prerequisites'])) {
            $graph = $this->model->passPrerequisiteGraph($actor['branch_id']);
            $graph[$courseId] = array_column(array_filter($rows, static fn ($r) => $r['kind'] === 'pass'), 'course_id');
            if ($this->reaches($graph, $graph[$courseId], $courseId)) {
                $errors['prerequisites'] = 'These prerequisites would form a loop (a course would need itself).';
            }
        }

        return $rows;
    }

    /** True when $target is reachable from any of $start in $graph. */
    private function reaches(array $graph, array $start, int $target): bool
    {
        $stack = $start;
        $seen = [];
        while ($stack !== []) {
            $node = array_pop($stack);
            if ($node === $target) {
                return true;
            }
            if (isset($seen[$node])) {
                continue;
            }
            $seen[$node] = true;
            foreach ($graph[$node] ?? [] as $next) {
                $stack[] = $next;
            }
        }

        return false;
    }

    private function isLocked(array $usage): bool
    {
        foreach ($usage['schemes'] as $scheme) {
            if (in_array($scheme['status'], ['in_approval', 'approved', 'archived'], true)) {
                return true;
            }
        }

        return false;
    }

    private static function sameNumber($a, $b): bool
    {
        return is_numeric($a) && is_numeric($b) && (string) (0 + $a) === (string) (0 + $b);
    }

    // ------------------------------------------------------- scheme internals

    /** @return array{row: array, programme: array} */
    private function validateSchemeHead(array $actor, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $row = [];
        $programmeId = $this->positiveInt($pick('programme_id'));
        if ($current !== null && $programmeId !== (int) $current['programme_id']) {
            $errors['programme_id'] = 'The programme of a scheme cannot change.';
        }
        $programme = $programmeId === null ? null : $this->model->findProgramme($actor['branch_id'], $programmeId);
        if ($programme === null) {
            $errors['programme_id'] = 'Choose a programme.';
        } elseif ($programme['status'] === 'closed') {
            $errors['programme_id'] = 'This programme is closed.';
        }
        $row['programme_id'] = $programmeId;
        $regulationId = $this->positiveInt($pick('regulation_id'));
        $regulation = $regulationId === null ? null : $this->model->findRegulation($actor['branch_id'], $regulationId);
        if ($regulation === null || $regulation['status'] === 'archived') {
            $errors['regulation_id'] = 'Choose a regulation that is not archived.';
        }
        $row['regulation_id'] = $regulationId;
        $row['code'] = $this->code($pick('code'), 40, 'code', $errors);
        if ($row['code'] !== null && $this->model->codeTaken('uni_schemes', $actor['branch_id'], $row['code'], (int) ($current['id'] ?? 0))) {
            $errors['code'] = 'Another scheme already uses this code.';
        }
        $row['name'] = $this->text($pick('name'), 200, 'name', $errors, true, 'Name');
        $row['specialization'] = $this->text($pick('specialization'), 150, 'specialization', $errors, false, 'Specialisation');
        $from = $this->academyYearOf($actor, $pick('from_academy_year_id'), 'from_academy_year_id', $errors, false);
        $to = $this->academyYearOf($actor, $pick('to_academy_year_id'), 'to_academy_year_id', $errors, true);
        if ($from !== null && $to !== null && $to['start_date'] < $from['start_date']) {
            $errors['to_academy_year_id'] = 'The last batch cannot be before the first batch.';
        }
        if ($from !== null && $regulation !== null) {
            if ($from['start_date'] < $regulation['from_start'] || ($regulation['to_start'] !== null && $from['start_date'] > $regulation['to_start'])
                || ($to !== null && $regulation['to_start'] !== null && $to['start_date'] > $regulation['to_start'])) {
                $errors['from_academy_year_id'] = 'The batches must fall inside the regulation\'s batches (' . $regulation['from_academy_year_name'] . ($regulation['to_academy_year_name'] ? ' to ' . $regulation['to_academy_year_name'] : ' onwards') . ').';
            }
        }
        $row['from_academy_year_id'] = $from === null ? null : (int) $from['id'];
        $row['to_academy_year_id'] = $to === null ? null : (int) $to['id'];
        $row['min_credits_award'] = $this->decimal($pick('min_credits_award'), 1, 9999, 'min_credits_award', $errors, true, 'Credits for the award');
        if ($errors === [] && ($clash = $this->overlappingScheme($actor, $row, $from, $to, (int) ($current['id'] ?? 0))) !== null) {
            $errors['from_academy_year_id'] = 'Scheme ' . $clash . ' already covers some of these batches for this programme' . ($row['specialization'] ? ' and specialisation' : '') . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return ['row' => $row, 'programme' => $programme];
    }

    /** Another non-archived scheme of the same programme + specialisation whose batch range overlaps. */
    private function overlappingScheme(array $actor, array $row, array $from, ?array $to, int $excludeId): ?string
    {
        $end = $to === null ? '9999-12-31' : $to['start_date'];
        foreach ($this->model->schemes($actor['branch_id'], ['programme_id' => $row['programme_id']]) as $other) {
            if ((int) $other['id'] === $excludeId || $other['status'] === 'archived' || (string) $other['specialization'] !== (string) $row['specialization']) {
                continue;
            }
            $otherFrom = $this->model->academyYear($actor['branch_id'], (int) $other['from_academy_year_id']);
            $otherTo = $other['to_academy_year_id'] === null ? null : $this->model->academyYear($actor['branch_id'], (int) $other['to_academy_year_id']);
            $otherEnd = $otherTo === null ? '9999-12-31' : $otherTo['start_date'];
            if ($otherFrom !== null && $from['start_date'] <= $otherEnd && $otherFrom['start_date'] <= $end) {
                return $other['code'];
            }
        }

        return null;
    }

    private function hasStructure(array $input): bool
    {
        return array_key_exists('semesters', $input) || array_key_exists('baskets', $input) || array_key_exists('exit_awards', $input);
    }

    /** The saved structure in request shape (used for copy and for partial updates). */
    private function currentStructureInput(int $schemeId): array
    {
        $baskets = [];
        $courses = [];
        foreach ($this->model->basketCourses($schemeId) as $bc) {
            $courses[(int) $bc['basket_id']][] = ['course_id' => (int) $bc['course_id'], 'capacity' => $bc['capacity']];
        }
        foreach ($this->model->baskets($schemeId) as $b) {
            $baskets[] = ['code' => $b['code'], 'name' => $b['name'], 'choose_count' => (int) $b['choose_count'], 'courses' => $courses[(int) $b['id']] ?? []];
        }
        $slots = [];
        foreach ($this->model->slots($schemeId) as $sl) {
            $slots[(int) $sl['semester_no']][] = ['course_id' => $sl['course_id'] === null ? null : (int) $sl['course_id'], 'basket_code' => $sl['basket_code'], 'track' => $sl['track'], 'is_mandatory' => (int) $sl['is_mandatory']];
        }
        $semesters = [];
        foreach ($this->model->semesters($schemeId) as $s) {
            $semesters[] = ['semester_no' => (int) $s['semester_no'], 'min_credits' => $s['min_credits'], 'max_credits' => $s['max_credits'], 'slots' => $slots[(int) $s['semester_no']] ?? []];
        }
        $exits = array_map(static fn ($e) => ['after_semester_no' => (int) $e['after_semester_no'], 'award_level' => $e['award_level'], 'award_name' => $e['award_name'], 'min_credits' => $e['min_credits'], 'extra_requirement' => $e['extra_requirement']], $this->model->exitAwards($schemeId));

        return ['semesters' => $semesters, 'baskets' => $baskets, 'exit_awards' => $exits];
    }

    /** @return array{0: list<array>, 1: list<array>, 2: list<array>} semesters (with slots), baskets (with courses), exit awards */
    private function validateStructure(array $actor, array $input, array $programme): array
    {
        $errors = [];
        $duration = (int) $programme['duration_semesters'];
        $branch = $actor['branch_id'];

        $basketsIn = $input['baskets'] ?? [];
        $baskets = [];
        $basketCodes = [];
        $courseIds = [];
        if (!is_array($basketsIn) || count($basketsIn) > self::MAX_BASKETS) {
            $errors['baskets'] = 'Up to ' . self::MAX_BASKETS . ' baskets.';
            $basketsIn = [];
        }
        foreach (array_values($basketsIn) as $i => $raw) {
            $f = 'baskets.' . $i . '.';
            $raw = is_array($raw) ? $raw : [];
            $code = $this->code($raw['code'] ?? null, 30, $f . 'code', $errors);
            if ($code !== null && isset($basketCodes[$code])) {
                $errors[$f . 'code'] = 'Basket ' . $code . ' is listed twice.';
            }
            $basketCodes[(string) $code] = true;
            $list = $raw['courses'] ?? [];
            $courses = [];
            $seen = [];
            if (!is_array($list) || count($list) > self::MAX_BASKET_COURSES) {
                $errors[$f . 'courses'] = 'Up to ' . self::MAX_BASKET_COURSES . ' courses per basket.';
                $list = [];
            }
            foreach (array_values($list) as $j => $c) {
                $c = is_array($c) ? $c : [];
                $cid = $this->positiveInt($c['course_id'] ?? null);
                if ($cid === null || isset($seen[$cid])) {
                    $errors[$f . 'courses.' . $j . '.course_id'] = $cid === null ? 'Choose a course.' : 'Listed twice.';
                    continue;
                }
                $seen[$cid] = true;
                $courseIds[$cid] = $f . 'courses.' . $j . '.course_id';
                $courses[] = ['course_id' => $cid, 'capacity' => $this->intIn($c['capacity'] ?? null, 1, 10000, $f . 'courses.' . $j . '.capacity', $errors, true, 'Capacity')];
            }
            $baskets[] = [
                'code' => $code, 'name' => $this->text($raw['name'] ?? null, 150, $f . 'name', $errors, true, 'Basket name'),
                'choose_count' => $this->intIn($raw['choose_count'] ?? 1, 1, 10, $f . 'choose_count', $errors, false, 'Choose count'),
                'courses' => $courses,
            ];
        }

        $semestersIn = $input['semesters'] ?? [];
        $semesters = [];
        $seenSemesters = [];
        $fixedCourses = [];
        if (!is_array($semestersIn) || count($semestersIn) > $duration) {
            $errors['semesters'] = 'Up to ' . $duration . ' semesters (the programme duration).';
            $semestersIn = [];
        }
        foreach (array_values($semestersIn) as $i => $raw) {
            $f = 'semesters.' . $i . '.';
            $raw = is_array($raw) ? $raw : [];
            $no = $this->intIn($raw['semester_no'] ?? null, 1, $duration, $f . 'semester_no', $errors, false, 'Semester');
            if ($no !== null && isset($seenSemesters[$no])) {
                $errors[$f . 'semester_no'] = 'Semester ' . $no . ' is listed twice.';
            }
            $seenSemesters[(int) $no] = true;
            $min = $this->decimal($raw['min_credits'] ?? null, 1, 99, $f . 'min_credits', $errors, true, 'Minimum credits');
            $max = $this->decimal($raw['max_credits'] ?? null, 1, 99, $f . 'max_credits', $errors, true, 'Maximum credits');
            if ($min !== null && $max !== null && self::scaled($min, 1) > self::scaled($max, 1)) {
                $errors[$f . 'max_credits'] = 'Maximum credits cannot be below minimum.';
            }
            $slotsIn = $raw['slots'] ?? [];
            $slots = [];
            if (!is_array($slotsIn) || count($slotsIn) > self::MAX_SLOTS) {
                $errors[$f . 'slots'] = 'Up to ' . self::MAX_SLOTS . ' slots per semester.';
                $slotsIn = [];
            }
            foreach (array_values($slotsIn) as $j => $s) {
                $g = $f . 'slots.' . $j . '.';
                $s = is_array($s) ? $s : [];
                $cid = $this->positiveInt($s['course_id'] ?? null);
                $basket = isset($s['basket_code']) && is_scalar($s['basket_code']) && trim((string) $s['basket_code']) !== '' ? strtoupper(trim((string) $s['basket_code'])) : null;
                if (($cid === null) === ($basket === null)) {
                    $errors[$g . 'course_id'] = 'A slot has either a course or a basket_code.';
                } elseif ($basket !== null && !isset($basketCodes[$basket])) {
                    $errors[$g . 'basket_code'] = 'Basket ' . $basket . ' is not in "baskets".';
                } elseif ($cid !== null) {
                    if (isset($fixedCourses[$cid])) {
                        $errors[$g . 'course_id'] = 'This course is already in semester ' . $fixedCourses[$cid] . '.';
                    }
                    $fixedCourses[$cid] = (int) $no;
                    $courseIds[$cid] = $g . 'course_id';
                }
                $slots[] = [
                    'slot_no' => $j + 1, 'course_id' => $cid, 'basket_code' => $basket,
                    'track' => $this->choice($s['track'] ?? null, self::TRACKS, $g . 'track', $errors, 'common'),
                    'is_mandatory' => $this->flag($s['is_mandatory'] ?? null, true),
                ];
            }
            $semesters[] = ['semester_no' => $no, 'min_credits' => $min, 'max_credits' => $max, 'slots' => $slots];
        }

        $found = $this->model->coursesByIds($branch, array_keys($courseIds));
        foreach ($courseIds as $cid => $field) {
            if (!isset($found[$cid])) {
                $errors[$field] = 'Course not found.';
            }
        }

        $exitsIn = $input['exit_awards'] ?? [];
        $exits = [];
        $seenLevels = [];
        if (!is_array($exitsIn) || count($exitsIn) > count(self::AWARD_LEVELS)) {
            $errors['exit_awards'] = 'Up to ' . count(self::AWARD_LEVELS) . ' exit awards.';
            $exitsIn = [];
        }
        foreach (array_values($exitsIn) as $i => $raw) {
            $f = 'exit_awards.' . $i . '.';
            $raw = is_array($raw) ? $raw : [];
            $level = $this->choice($raw['award_level'] ?? null, self::AWARD_LEVELS, $f . 'award_level', $errors);
            if ($level !== null && isset($seenLevels[$level])) {
                $errors[$f . 'award_level'] = 'Listed twice.';
            }
            $seenLevels[(string) $level] = true;
            $exits[] = [
                'after_semester_no' => $this->intIn($raw['after_semester_no'] ?? null, 1, $duration, $f . 'after_semester_no', $errors, false, 'After semester'),
                'award_level' => $level,
                'award_name' => $this->text($raw['award_name'] ?? null, 150, $f . 'award_name', $errors, true, 'Award name'),
                'min_credits' => $this->decimal($raw['min_credits'] ?? null, 1, 9999, $f . 'min_credits', $errors, false, 'Minimum credits'),
                'extra_requirement' => $this->text($raw['extra_requirement'] ?? null, 255, $f . 'extra_requirement', $errors, false, 'Extra requirement'),
            ];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        usort($semesters, static fn ($a, $b) => $a['semester_no'] <=> $b['semester_no']);

        return [$semesters, $baskets, $exits];
    }

    /**
     * Credits per semester (a basket slot adds the cheapest..dearest choose_count
     * courses), and the issues that block submission (level error) or are
     * worth a look (level warning).
     */
    private function summary(array $actor, array $scheme, array $semesters, array $slots, array $baskets, array $coursesByBasket): array
    {
        $issues = [];
        $add = static function (string $level, string $code, ?string $field, string $message) use (&$issues): void {
            $issues[] = ['level' => $level, 'code' => $code, 'field' => $field, 'message' => $message];
        };
        $programme = $this->model->findProgramme($actor['branch_id'], (int) $scheme['programme_id']);
        $regulation = $this->model->findRegulation($actor['branch_id'], (int) $scheme['regulation_id']);
        if ($regulation === null || $regulation['status'] !== 'approved') {
            $add('error', 'REGULATION_NOT_APPROVED', 'regulation_id', 'The regulation must be approved first.');
        }
        if ($programme !== null && $programme['status'] === 'closed') {
            $add('error', 'PROGRAMME_CLOSED', 'programme_id', 'The programme is closed.');
        }
        if ($semesters === []) {
            $add('error', 'NO_SEMESTERS', 'semesters', 'Add the semesters and their courses.');
        }

        $basketRange = [];
        $usedBaskets = [];
        foreach ($baskets as $b) {
            $list = $coursesByBasket[(int) $b['id']] ?? [];
            $credits = array_map(static fn ($c) => (int) $c['is_credit_bearing'] === 1 ? self::scaled($c['credits'], 1) : 0, $list);
            sort($credits);
            $n = (int) $b['choose_count'];
            if (count($list) < $n) {
                $add('error', 'BASKET_TOO_SMALL', 'baskets', 'Basket ' . $b['code'] . ' offers ' . count($list) . ' course(s) but students choose ' . $n . '.');
            }
            foreach ($list as $c) {
                if ($c['course_status'] !== 'active') {
                    $add('error', 'INACTIVE_COURSE', 'baskets', 'Course ' . $c['code'] . ' in basket ' . $b['code'] . ' is inactive.');
                }
            }
            $basketRange[$b['code']] = [array_sum(array_slice($credits, 0, $n)), array_sum(array_slice(array_reverse($credits), 0, $n))];
        }

        $perSemester = [];
        $totalFrom = 0;
        $totalTo = 0;
        $bySemester = [];
        foreach ($slots as $sl) {
            $bySemester[(int) $sl['semester_no']][] = $sl;
        }
        foreach ($semesters as $s) {
            $no = (int) $s['semester_no'];
            $from = 0;
            $to = 0;
            foreach ($bySemester[$no] ?? [] as $sl) {
                if ($sl['course_id'] !== null) {
                    $c = (int) $sl['is_credit_bearing'] === 1 ? self::scaled($sl['course_credits'], 1) : 0;
                    $from += $c;
                    $to += $c;
                    if ($sl['course_status'] !== 'active') {
                        $add('error', 'INACTIVE_COURSE', 'semesters', 'Course ' . $sl['course_code'] . ' in semester ' . $no . ' is inactive.');
                    }
                } else {
                    $usedBaskets[$sl['basket_code']] = true;
                    [$bFrom, $bTo] = $basketRange[$sl['basket_code']] ?? [0, 0];
                    $from += $bFrom;
                    $to += $bTo;
                }
            }
            if (($bySemester[$no] ?? []) === []) {
                $add('error', 'EMPTY_SEMESTER', 'semesters', 'Semester ' . $no . ' has no courses.');
            }
            if ($s['min_credits'] !== null && $to < self::scaled($s['min_credits'], 1)) {
                $add('error', 'CREDITS_TOO_LOW', 'semesters', 'Semester ' . $no . ' can reach at most ' . self::unscale($to, 1) . ' credits; the minimum is ' . $s['min_credits'] . '.');
            }
            if ($s['max_credits'] !== null && $from > self::scaled($s['max_credits'], 1)) {
                $add('error', 'CREDITS_TOO_HIGH', 'semesters', 'Semester ' . $no . ' needs at least ' . self::unscale($from, 1) . ' credits; the maximum is ' . $s['max_credits'] . '.');
            }
            $perSemester[] = ['semester_no' => $no, 'credits_from' => self::unscale($from, 1), 'credits_to' => self::unscale($to, 1), 'min_credits' => $s['min_credits'], 'max_credits' => $s['max_credits']];
            $totalFrom += $from;
            $totalTo += $to;
        }
        foreach ($baskets as $b) {
            if (!isset($usedBaskets[$b['code']])) {
                $add('error', 'BASKET_NOT_USED', 'baskets', 'Basket ' . $b['code'] . ' is not used in any semester.');
            }
        }
        if ($scheme['min_credits_award'] !== null && $semesters !== [] && $totalTo < self::scaled($scheme['min_credits_award'], 1)) {
            $add('error', 'AWARD_CREDITS_UNREACHABLE', 'min_credits_award', 'The scheme offers at most ' . self::unscale($totalTo, 1) . ' credits; the award needs ' . $scheme['min_credits_award'] . '.');
        }
        if ($programme !== null && $semesters !== [] && count($semesters) < (int) $programme['duration_semesters']) {
            $add('warning', 'SEMESTERS_MISSING', 'semesters', 'The programme has ' . (int) $programme['duration_semesters'] . ' semesters; this scheme defines ' . count($semesters) . '.');
        }

        return ['semesters' => $perSemester, 'total_credits_from' => self::unscale($totalFrom, 1), 'total_credits_to' => self::unscale($totalTo, 1), 'issues' => $issues, 'ready_to_submit' => array_filter($issues, static fn ($i) => $i['level'] === 'error') === []];
    }

    private function assertDraft(string $status): void
    {
        if ($status === 'in_approval') {
            throw UniversityException::conflict('This scheme is in approval. Wait until it is returned, or cancel the approval.', 'IN_APPROVAL');
        }
        if ($status !== 'draft') {
            throw UniversityException::conflict('This scheme is ' . $status . ' and cannot change. Copy it for later batches instead.', 'FROZEN');
        }
    }

    private function workflowService(): UniversityWorkflowService
    {
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow service not configured.');
        }

        return $this->workflow;
    }

    private function requireCourse(array $actor, int $id): array
    {
        $course = $id > 0 ? $this->model->findCourse($actor['branch_id'], $id) : null;
        if ($course === null) {
            throw UniversityException::notFound('Course not found.');
        }

        return $course;
    }

    private function requireScheme(array $actor, int $id): array
    {
        $scheme = $id > 0 ? $this->model->findScheme($actor['branch_id'], $id) : null;
        if ($scheme === null) {
            throw UniversityException::notFound('Scheme not found.');
        }

        return $scheme;
    }

    private function presentCourse(array $c): array
    {
        return [
            'id' => (int) $c['id'], 'code' => $c['code'], 'title' => $c['title'], 'title_hi' => $c['title_hi'],
            'org_unit_id' => (int) $c['org_unit_id'], 'org_unit_name' => $c['org_unit_name'] ?? null,
            'subject_id' => $c['subject_id'] === null ? null : (int) $c['subject_id'], 'subject_name' => $c['subject_name'] ?? null,
            'course_type' => $c['course_type'], 'lecture_hours' => (int) $c['lecture_hours'], 'tutorial_hours' => (int) $c['tutorial_hours'], 'practical_hours' => (int) $c['practical_hours'],
            'credits' => $c['credits'], 'assessment' => $c['assessment'], 'max_internal' => (int) $c['max_internal'], 'max_external' => (int) $c['max_external'],
            'is_credit_bearing' => (int) $c['is_credit_bearing'] === 1, 'syllabus_url' => $c['syllabus_url'], 'status' => $c['status'],
        ];
    }

    private function presentScheme(array $s): array
    {
        return [
            'id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'specialization' => $s['specialization'],
            'programme_id' => (int) $s['programme_id'], 'programme_code' => $s['programme_code'], 'programme_name' => $s['programme_name'],
            'regulation_id' => (int) $s['regulation_id'], 'regulation_code' => $s['regulation_code'], 'regulation_version' => (int) $s['regulation_version'],
            'from_academy_year_id' => (int) $s['from_academy_year_id'], 'from_academy_year_name' => $s['from_academy_year_name'],
            'to_academy_year_id' => $s['to_academy_year_id'] === null ? null : (int) $s['to_academy_year_id'], 'to_academy_year_name' => $s['to_academy_year_name'],
            'min_credits_award' => $s['min_credits_award'], 'status' => $s['status'],
            'workflow_instance_id' => $s['workflow_instance_id'] === null ? null : (int) $s['workflow_instance_id'], 'approved_at' => $s['approved_at'],
        ];
    }
}
