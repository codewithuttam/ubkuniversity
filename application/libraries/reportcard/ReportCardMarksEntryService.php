<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/ReportCardMarksValidationException.php';

/**
 * Subject-wise marks entry for the Report Card Exam Management module -
 * completely independent from marksheet_template.temp_json. Subjects
 * come from ReportCardExamSubjectModel (backed by class_subjects, see
 * LegacyExamRepository::classSubjects()); components and their max
 * marks come from ReportCardExamSubjectModel::subjectComponents()
 * (report_card_exam_subject_components, joined to the exam's
 * report_card_exam_components). The template is never consulted here.
 *
 * Marks values are written into exam_type_marks - the same table the
 * frozen ReportCardColumnSourceResolver/ReportCardDataService already
 * read for PDF generation - through LegacyExamRepository, so a value
 * saved here is immediately what a generated report card reflects.
 * No new marks table is introduced: report_card_exam_subject_components
 * already carries per-subject component/max-marks configuration, and
 * exam_type_marks is already the only per-student/subject/component
 * marks store the generation engine understands.
 */
class ReportCardMarksEntryService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('reportcard/ReportCardExamService');
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->model('reportcard/ReportCardExamClassModel', 'ReportCardExamClassModel');
        $this->ci->load->model('reportcard/ReportCardExamSubjectModel', 'ReportCardExamSubjectModel');
        $this->ci->load->model('reportcard/ReportCardExamComponentModel', 'ReportCardExamComponentModel');
        $this->ci->load->model('ExamModel');
        $this->ci->load->helper('exam_helper');
    }

    /**
     * @return array<string,mixed>
     */
    public function getEntryStructure(int $examId, int $branchId, int $classId, int $sectionId, int $subjectId): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->requireClassAttached($examId, $classId);
        $subjectName = $this->requireApplicableSubjectName($examId, $branchId, $classId, $subjectId);
        $components = $this->requireSubjectComponents($examId, $classId, $subjectId);

        $students = $this->ci->legacyexamrepository->classSectionRoster($branchId, $classId, $sectionId, (int) $exam['session_id']);
        $studentIds = array_map(static fn (array $student): int => $student['id'], $students);

        $existingMarks = $this->ci->legacyexamrepository->fetchMarksForStudents(
            (int) $exam['fk_exam_id'],
            $subjectId,
            $studentIds
        );

        $studentRows = [];
        foreach ($students as $student) {
            $marksByComponentId = [];
            $row = $existingMarks[$student['id']] ?? null;

            foreach ($components as $component) {
                $raw = $row[$component['raw_field']] ?? null;
                $marksByComponentId[$component['component_id']] = ($raw === null || $raw === '') ? null : (float) $raw;
            }

            $summary = $this->summarize($branchId, $components, $marksByComponentId);

            $studentRows[] = [
                'student_id' => $student['id'],
                'name' => $student['name'],
                'roll_no' => $student['roll_no'],
                'admission_no' => $student['admission_no'],
                'marks' => $marksByComponentId,
                'total_obtained' => $summary['obtained'],
                'total_max' => $summary['max'],
                'percentage' => $summary['percentage'],
                'grade' => $summary['grade'],
                'result' => $summary['result']
            ];
        }

        return [
            'exam' => ['id' => $examId, 'name' => $exam['exam_name']],
            'class_id' => $classId,
            'section_id' => $sectionId,
            'subject' => ['id' => $subjectId, 'name' => $subjectName],
            'components' => array_map(static fn (array $component): array => [
                'id' => $component['component_id'],
                'name' => $component['component_name'],
                'max_marks' => $component['full_marks'],
                'weightage' => $component['weightage'],
                'pass_marks' => $component['pass_marks']
            ], $components),
            'students' => $studentRows
        ];
    }

    /**
     * @param array<int,array{student_id:int,marks:array<int,mixed>}> $entries
     * @return array{saved:int,students:array<int,array<string,mixed>>}
     */
    public function bulkSaveMarks(
        int $examId,
        int $branchId,
        int $classId,
        int $sectionId,
        int $subjectId,
        array $entries
    ): array {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamservice->ensureEditable($exam);
        $this->requireClassAttached($examId, $classId);
        $subjectName = $this->requireApplicableSubjectName($examId, $branchId, $classId, $subjectId);
        $components = $this->requireSubjectComponents($examId, $classId, $subjectId);
        $componentsById = [];
        foreach ($components as $component) {
            $componentsById[$component['component_id']] = $component;
        }

        $examLegacyId = (int) $exam['fk_exam_id'];
        $examScheduleId = $this->ci->legacyexamrepository->examScheduleId($examLegacyId, $classId, $subjectId);
        if ($examScheduleId === null) {
            throw new InvalidArgumentException(sprintf(
                'Subject %d has not been synced to this exam yet - save applicable subjects first.',
                $subjectId
            ));
        }

        $roster = $this->ci->legacyexamrepository->classSectionRoster($branchId, $classId, $sectionId, (int) $exam['session_id']);
        $rosterById = [];
        foreach ($roster as $student) {
            $rosterById[$student['id']] = $student;
        }

        $errors = $this->validateEntries($entries, $rosterById, $componentsById);
        if ($errors !== []) {
            throw new ReportCardMarksValidationException($errors);
        }

        $studentIds = array_map(static fn (array $entry): int => (int) $entry['student_id'], $entries);
        $existingMarks = $this->ci->legacyexamrepository->fetchMarksForStudents($examLegacyId, $subjectId, $studentIds);

        $rawValuesByStudent = [];
        foreach ($entries as $entry) {
            $studentId = (int) $entry['student_id'];
            $rawValuesByStudent[$studentId] = $this->mergeRawValues(
                $existingMarks[$studentId] ?? null,
                $componentsById,
                (array) $entry['marks']
            );
        }

        $saved = $this->ci->legacyexamrepository->bulkUpsertMarks(
            $branchId,
            $examLegacyId,
            $examScheduleId,
            $subjectId,
            $rawValuesByStudent
        );

        $studentSummaries = [];
        foreach ($entries as $entry) {
            $studentId = (int) $entry['student_id'];
            $marksByComponentId = [];
            foreach ($componentsById as $componentId => $component) {
                $raw = $rawValuesByStudent[$studentId][$component['raw_field']] ?? null;
                $marksByComponentId[$componentId] = ($raw === null || $raw === '') ? null : (float) $raw;
            }

            $summary = $this->summarize($branchId, $components, $marksByComponentId);
            $studentSummaries[] = array_merge(
                ['student_id' => $studentId, 'name' => $rosterById[$studentId]['name'] ?? '', 'marks' => $marksByComponentId],
                [
                    'total_obtained' => $summary['obtained'],
                    'total_max' => $summary['max'],
                    'percentage' => $summary['percentage'],
                    'grade' => $summary['grade'],
                    'result' => $summary['result']
                ]
            );
        }

        return [
            'exam_id' => $examId,
            'subject' => ['id' => $subjectId, 'name' => $subjectName],
            'saved' => $saved,
            'students' => $studentSummaries
        ];
    }

    /**
     * @param array<int,mixed> $marks component_id => value|null
     * @return array<string,mixed>
     */
    public function saveStudentMarks(
        int $examId,
        int $branchId,
        int $classId,
        int $sectionId,
        int $subjectId,
        int $studentId,
        array $marks
    ): array {
        $result = $this->bulkSaveMarks(
            $examId,
            $branchId,
            $classId,
            $sectionId,
            $subjectId,
            [['student_id' => $studentId, 'marks' => $marks]]
        );

        return $result['students'][0] ?? [];
    }

    /**
     * Overall result across every applicable subject for this class -
     * section 12 of the spec: total obtained, total max, percentage,
     * grade and pass/fail, computed purely from actually entered marks.
     *
     * @return array{student_id:int,subjects:array<int,array<string,mixed>>,total_obtained:float,total_max:float,percentage:float,grade:string,result:string}
     */
    public function calculateOverallResult(int $examId, int $branchId, int $classId, int $sectionId, int $studentId): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->requireClassAttached($examId, $classId);

        if (!$this->ci->legacyexamrepository->studentInClassSection($branchId, $studentId, $classId, $sectionId, (int) $exam['session_id'])) {
            throw new InvalidArgumentException(sprintf('Student %d does not belong to class %d.', $studentId, $classId));
        }

        $applicableSubjectIds = $this->ci->ReportCardExamSubjectModel->applicableSubjectIds($examId, $classId);
        $classSubjects = $this->ci->legacyexamrepository->classSubjects($branchId, $classId);
        $subjectNameById = [];
        foreach ($classSubjects as $subject) {
            $subjectNameById[$subject['id']] = $subject['name'];
        }

        $subjectResults = [];
        $totalObtained = 0.0;
        $totalMax = 0.0;
        $anyFail = false;

        foreach ($applicableSubjectIds as $subjectId) {
            $components = $this->ci->ReportCardExamSubjectModel->subjectComponents($examId, $classId, $subjectId);
            $components = $this->onlyActiveComponents($examId, $components);
            if ($components === []) {
                continue;
            }

            $row = $this->ci->legacyexamrepository->fetchMarksForStudents((int) $exam['fk_exam_id'], $subjectId, [$studentId])[$studentId] ?? null;

            $marksByComponentId = [];
            foreach ($components as $component) {
                $raw = $row[$component['raw_field']] ?? null;
                $marksByComponentId[$component['component_id']] = ($raw === null || $raw === '') ? null : (float) $raw;
            }

            $summary = $this->summarize($branchId, $components, $marksByComponentId);

            $subjectResults[] = [
                'subject_id' => $subjectId,
                'subject_name' => $subjectNameById[$subjectId] ?? '',
                'obtained' => $summary['obtained'],
                'max' => $summary['max'],
                'percentage' => $summary['percentage'],
                'grade' => $summary['grade'],
                'result' => $summary['result']
            ];

            $totalObtained += $summary['obtained'];
            $totalMax += $summary['max'];
            if ($summary['result'] === 'Fail') {
                $anyFail = true;
            }
        }

        $percentage = $totalMax > 0 ? round(($totalObtained / $totalMax) * 100, 2) : 0.0;

        return [
            'student_id' => $studentId,
            'subjects' => $subjectResults,
            'total_obtained' => $totalObtained,
            'total_max' => $totalMax,
            'percentage' => $percentage,
            'grade' => (string) (calculateGrade($branchId, $percentage) ?? ''),
            'result' => $anyFail ? 'Fail' : 'Pass'
        ];
    }

    /**
     * Collapses one report-card exam's marks for one student/subject into
     * a single {obtained, max} pair, summed across that exam's own active
     * components (report_card_exam_subject_components joined to
     * report_card_exam_components) - the same aggregation summarize()
     * already does for calculateOverallResult(), exposed standalone so
     * ReportCardGroupSourceResolver can pull one number per source exam
     * per group slot without duplicating the component/marks lookup.
     *
     * Returns {obtained: 0, max: 0} when the exam has no active,
     * configured components for this subject (nothing to aggregate) -
     * callers treat that as "no marks contributed", not an error.
     *
     * @return array{obtained:float,max:float}
     */
    public function aggregateSubjectMarks(int $branchId, int $reportCardExamId, int $classId, int $subjectId, int $studentId): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($reportCardExamId, $branchId);

        $components = $this->onlyActiveComponents(
            $reportCardExamId,
            $this->ci->ReportCardExamSubjectModel->subjectComponents($reportCardExamId, $classId, $subjectId)
        );

        if ($components === []) {
            return ['obtained' => 0.0, 'max' => 0.0];
        }

        $row = $this->ci->legacyexamrepository->fetchMarksForStudents(
            (int) $exam['fk_exam_id'],
            $subjectId,
            [$studentId]
        )[$studentId] ?? null;

        $marksByComponentId = [];
        foreach ($components as $component) {
            $raw = $row[$component['raw_field']] ?? null;
            $marksByComponentId[$component['component_id']] = ($raw === null || $raw === '') ? null : (float) $raw;
        }

        $summary = $this->summarize($branchId, $components, $marksByComponentId);

        return ['obtained' => $summary['obtained'], 'max' => $summary['max']];
    }

    private function requireClassAttached(int $examId, int $classId): void
    {
        if (!$this->ci->ReportCardExamClassModel->classAttached($examId, $classId)) {
            throw new InvalidArgumentException(sprintf('Class %d is not attached to exam %d.', $classId, $examId));
        }
    }

    private function requireApplicableSubjectName(int $examId, int $branchId, int $classId, int $subjectId): string
    {
        $applicable = $this->ci->ReportCardExamSubjectModel->applicableSubjectIds($examId, $classId);
        if (!in_array($subjectId, $applicable, true)) {
            throw new InvalidArgumentException(sprintf(
                'Subject %d is not an applicable subject for class %d on this exam.',
                $subjectId,
                $classId
            ));
        }

        foreach ($this->ci->legacyexamrepository->classSubjects($branchId, $classId) as $subject) {
            if ($subject['id'] === $subjectId) {
                return $subject['name'];
            }
        }

        throw new InvalidArgumentException(sprintf('Subject %d is not assigned to class %d.', $subjectId, $classId));
    }

    /**
     * @return array<int,array<string,mixed>> only components active on the exam, sorted by sort_order
     */
    private function requireSubjectComponents(int $examId, int $classId, int $subjectId): array
    {
        $components = $this->onlyActiveComponents(
            $examId,
            $this->ci->ReportCardExamSubjectModel->subjectComponents($examId, $classId, $subjectId)
        );

        if ($components === []) {
            throw new InvalidArgumentException(sprintf(
                'No components configured for subject %d in class %d - configure subject components first.',
                $subjectId,
                $classId
            ));
        }

        return $components;
    }

    /**
     * @param array<int,array<string,mixed>> $subjectComponents
     * @return array<int,array<string,mixed>>
     */
    private function onlyActiveComponents(int $examId, array $subjectComponents): array
    {
        $activeByRawField = [];
        foreach ($this->ci->ReportCardExamComponentModel->listForExam($examId) as $component) {
            if (($component['status'] ?? 'active') === 'active') {
                $activeByRawField[$component['raw_field']] = $component;
            }
        }

        $result = [];
        foreach ($subjectComponents as $component) {
            $rawField = $component['raw_field'] ?? '';
            if (!isset($activeByRawField[$rawField])) {
                continue;
            }

            $result[] = [
                'component_id' => (int) $component['component_id'],
                'component_name' => (string) $component['component_name'],
                'raw_field' => (string) $rawField,
                'full_marks' => (float) $component['full_marks'],
                'weightage' => (float) $component['weightage'],
                'pass_marks' => $component['pass_marks'] !== null ? (float) $component['pass_marks'] : null,
                'sort_order' => (int) ($activeByRawField[$rawField]['sort_order'] ?? 0)
            ];
        }

        usort($result, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);

        return $result;
    }

    /**
     * @param array<int,array{student_id:mixed,marks:mixed}> $entries
     * @param array<int,array<string,mixed>> $rosterById
     * @param array<int,array<string,mixed>> $componentsById
     * @return array<int,array{field:?string,message:string}>
     */
    private function validateEntries(array $entries, array $rosterById, array $componentsById): array
    {
        $errors = [];
        $seenStudents = [];

        if ($entries === []) {
            return [['field' => 'entries', 'message' => 'entries must not be empty.']];
        }

        foreach ($entries as $index => $entry) {
            $studentId = (int) ($entry['student_id'] ?? 0);

            if ($studentId <= 0) {
                $errors[] = ['field' => "entries[$index].student_id", 'message' => 'student_id is required.'];
                continue;
            }

            if (isset($seenStudents[$studentId])) {
                $errors[] = ['field' => "entries[$index].student_id", 'message' => "Student $studentId was supplied more than once."];
                continue;
            }
            $seenStudents[$studentId] = true;

            if (!isset($rosterById[$studentId])) {
                $errors[] = [
                    'field' => "entries[$index].student_id",
                    'message' => "Student $studentId does not belong to the selected class/section."
                ];
                continue;
            }

            $marks = $entry['marks'] ?? null;
            if (!is_array($marks)) {
                $errors[] = ['field' => "entries[$index].marks", 'message' => 'marks must be an object of component_id => value.'];
                continue;
            }

            foreach ($marks as $componentId => $value) {
                $componentId = (int) $componentId;

                if (!isset($componentsById[$componentId])) {
                    $errors[] = [
                        'field' => "entries[$index].marks.$componentId",
                        'message' => "Component $componentId is not configured for this subject."
                    ];
                    continue;
                }

                if ($value === null || $value === '') {
                    continue;
                }

                if (!is_numeric($value)) {
                    $errors[] = [
                        'field' => "entries[$index].marks.$componentId",
                        'message' => "Marks for component $componentId must be numeric or blank."
                    ];
                    continue;
                }

                $numericValue = (float) $value;
                $maxMarks = (float) $componentsById[$componentId]['full_marks'];

                if ($numericValue < 0) {
                    $errors[] = [
                        'field' => "entries[$index].marks.$componentId",
                        'message' => "Marks for component $componentId cannot be negative."
                    ];
                } elseif ($numericValue > $maxMarks) {
                    $errors[] = [
                        'field' => "entries[$index].marks.$componentId",
                        'message' => "Marks for component $componentId ($numericValue) cannot exceed max marks ($maxMarks)."
                    ];
                }
            }
        }

        return $errors;
    }

    /**
     * Builds the full six-raw_field row to hand to
     * LegacyExamRepository::bulkUpsertMarks(): starts from the student's
     * existing exam_type_marks row (so components not present in this
     * save keep their prior value) and overlays only the raw_fields this
     * subject's components own with the newly submitted values. Blank
     * (null) stays blank ('') rather than being coerced to zero.
     *
     * @param array<string,mixed>|null $existingRow
     * @param array<int,array<string,mixed>> $componentsById
     * @param array<int,mixed> $incomingMarks component_id => value|null
     * @return array<string,mixed>
     */
    private function mergeRawValues(?array $existingRow, array $componentsById, array $incomingMarks): array
    {
        $rawFields = ['exam_marks', 'practical_marks', 'PeriodicTest', 'Assessment', 'Enrichment', 'Portfolio'];
        $row = [];
        foreach ($rawFields as $rawField) {
            $existing = $existingRow[$rawField] ?? null;
            $row[$rawField] = ($existing === null) ? '' : $existing;
        }

        foreach ($componentsById as $componentId => $component) {
            if (!array_key_exists($componentId, $incomingMarks)) {
                continue;
            }

            $value = $incomingMarks[$componentId];
            $row[$component['raw_field']] = ($value === null || $value === '') ? '' : (float) $value;
        }

        return $row;
    }

    /**
     * @param array<int,array<string,mixed>> $components
     * @param array<int,float|null> $marksByComponentId
     * @return array{obtained:float,max:float,percentage:float,grade:string,result:string}
     */
    private function summarize(int $branchId, array $components, array $marksByComponentId): array
    {
        $obtained = 0.0;
        $max = 0.0;
        $result = 'Pass';
        $anyEntered = false;

        foreach ($components as $component) {
            $componentId = $component['component_id'];
            $value = $marksByComponentId[$componentId] ?? null;
            $fullMarks = (float) $component['full_marks'];
            $max += $fullMarks;

            if ($value === null) {
                continue;
            }

            $anyEntered = true;
            $obtained += $value;

            $passMarks = $component['pass_marks'];
            if ($passMarks !== null && $value < (float) $passMarks) {
                $result = 'Fail';
            }
        }

        $percentage = $max > 0 ? round(($obtained / $max) * 100, 2) : 0.0;

        if ($anyEntered && $result === 'Pass') {
            $hasAnyPassMarks = false;
            foreach ($components as $component) {
                if ($component['pass_marks'] !== null) {
                    $hasAnyPassMarks = true;
                    break;
                }
            }

            if (!$hasAnyPassMarks && $percentage < 33) {
                $result = 'Fail';
            }
        }

        return [
            'obtained' => $obtained,
            'max' => $max,
            'percentage' => $percentage,
            'grade' => $anyEntered ? (string) (calculateGrade($branchId, $percentage) ?? '') : '',
            'result' => $anyEntered ? $result : 'Pending'
        ];
    }
}
