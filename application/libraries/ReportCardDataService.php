<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Assembles the normalized report-data object the renderer consumes:
 * student/school tokens plus, for every tableConfigs entry declared by
 * the template, one computed row per real class subject. tableConfig's
 * own subjects[] is a designer-preview placeholder only (the same
 * template is reused across many classes with different subject lists)
 * and is never used to decide which rows to render - the row list
 * always comes from the class's actual exam_schedules subjects.
 *
 * ONE master template JSON is shared across every exam_type
 * (periodic_test/half_yearly/annual) - tableConfigs.*.columns carries
 * all three groups' columns plus group-agnostic ones (groupId ""). The
 * caller-supplied $examType selects which group's columns are relevant
 * for THIS exam; buildTable() filters columns (via ReportCardGroupFilter)
 * before mark-column resolution, source lookup, and calculation, so a
 * periodic_test report never sees half_yearly/annual columns and never
 * calculates them - filtering happens before the render step, not as a
 * display-time hide.
 */
class ReportCardDataService
{
    private const VALID_EXAM_TYPES = ['periodic_test', 'half_yearly', 'annual'];

    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver */
    private $db;

    /** @var array<int,string> non-fatal warnings collected while building */
    private array $warnings = [];

    public function __construct()
    {
        // ReportCardCalculationService is instantiated directly (with a
        // constructor-injected grade-resolver closure) rather than via
        // $this->load->library(), which is what would normally pull its
        // file in - CI never autoloads application/libraries/*.php by
        // class name outside that mechanism.
        require_once APPPATH . 'libraries/ReportCardCalculationService.php';

        $this->ci = get_instance();
        $this->ci->load->database();
        $this->db = $this->ci->db;
        $this->ci->load->model('StudentModel');
        $this->ci->load->model('ExamModel');
        $this->ci->load->helper('exam_helper');
        $this->ci->load->library('ReportCardColumnSourceResolver');
        $this->ci->load->library('ReportCardGroupFilter');
        $this->ci->load->library('ReportCardGroupSourceResolver');
    }

    /**
     * @return array<int,string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * @param array{template_id:int,name:string,temp_json:array<string,mixed>} $template
     * @throws InvalidArgumentException when the student/exam/subjects/group cannot be resolved
     */
    public function buildForStudent(
        int $branchId,
        int $examId,
        int $classId,
        int $studentId,
        array $template,
        string $examType
    ): array {
        $this->warnings = [];

        if (!in_array($examType, self::VALID_EXAM_TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown exam_type "%s"; expected one of: %s.',
                $examType,
                implode(', ', self::VALID_EXAM_TYPES)
            ));
        }

        $student = $this->resolveStudent($studentId);
        $exam = $this->resolveExam($examId);
        $school = $this->resolveSchool($branchId, (int) $exam['session_id']);
        $realSubjects = $this->resolveClassSubjects($examId, $classId);
        $reportCardExamId = $this->resolveReportCardExamId($branchId, $examId);

        if ($realSubjects === []) {
            throw new InvalidArgumentException(sprintf(
                'No subjects are configured for exam %d / class %d; cannot generate report card from template demo subjects.',
                $examId,
                $classId
            ));
        }

        $calculationService = new ReportCardCalculationService(
            fn (float $percentage): string => (string) (calculateGrade($branchId, $percentage) ?? '')
        );

        $tableConfigs = (array) ($template['temp_json']['tableConfigs'] ?? []);
        $tables = [];
        $primaryOverall = null;

        foreach ($tableConfigs as $tableConfigKey => $tableConfig) {
            $tableConfigKey = (string) $tableConfigKey;
            $result = $this->buildTable(
                $template['template_id'],
                $tableConfigKey,
                (array) $tableConfig,
                $realSubjects,
                $studentId,
                $calculationService,
                $examType,
                $examId,
                $classId,
                $branchId,
                $reportCardExamId
            );

            $tables[$tableConfigKey] = $result;
            $primaryOverall ??= $result['overall'];
        }

        return [
            'student' => $student,
            'school' => $school,
            'exam' => ['name' => $exam['name'], 'examType' => $examType],
            'tables' => $tables,
            'coScholastic' => $this->resolveCoScholastic($branchId, $examId, $studentId),
            'gradingScale' => $this->resolveGradingScale($branchId),
            'overall' => $primaryOverall ?? ['obtained' => 0.0, 'fullMarks' => 0.0, 'percentage' => 0.0, 'grade' => '', 'result' => '']
        ];
    }

    /**
     * @return array{name:string,admissionNo:string,rollNo:string,motherName:string,fatherName:string,dob:string,class:string,section:string}
     */
    /**
     * $branchId is only needed for "photo" (the image server path is
     * per school); 0 leaves it blank.
     */
    public function resolveStudent(int $studentId, int $branchId = 0): array
    {
        $rows = $this->ci->StudentModel->studentDetailsMarksheet($studentId);
        $row = $rows[0] ?? null;

        if ($row === null) {
            throw new InvalidArgumentException(sprintf('Student %d not found.', $studentId));
        }

        $dob = !empty($row['dob']) && strtotime((string) $row['dob']) !== false ? strtotime((string) $row['dob']) : null;

        return [
            'name' => trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? '')),
            'admissionNo' => (string) ($row['admission_no'] ?? ''),
            'rollNo' => (string) ($row['roll_no'] ?? ''),
            'motherName' => (string) ($row['mother_name'] ?? ''),
            'fatherName' => (string) ($row['father_name'] ?? ''),
            'dob' => $dob !== null ? date('d-m-Y', $dob) : '',
            'dobYmd' => $dob !== null ? date('Y-m-d', $dob) : '',
            'dobSlash' => $dob !== null ? date('d/m/Y', $dob) : '',
            'class' => (string) ($row['Class_name'] ?? ''),
            'className' => (string) ($row['Class_name'] ?? ''),
            'section' => (string) ($row['section'] ?? ''),
            'classSection' => trim((string) ($row['Class_name'] ?? '') . (($row['section'] ?? '') !== '' ? '(' . $row['section'] . ')' : '')),
            'gender' => (string) ($row['gender'] ?? ''),
            'aadhaarNo' => (string) ($row['aadhaar_number'] ?? ''),
            'bloodGroup' => (string) ($row['blood_group'] ?? ''),
            'photo' => $branchId > 0 ? $this->studentPhotoUrl($branchId, (string) ($row['image'] ?? '')) : ''
        ];
    }

    /**
     * Same location rule as LibraryCardModel::photoUrl() - profile photos
     * live on the remote image server under the school's folder.
     */
    private function studentPhotoUrl(int $branchId, string $image): string
    {
        $image = trim($image);
        if ($image === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $image) === 1) {
            return $image;
        }

        return rtrim((string) $this->ci->config->item('image_base_url'), '/')
            . '/uploads/school_' . $branchId . '/student/profile/' . rawurlencode(basename($image));
    }

    /**
     * @return array{name:string,session_id:int}
     */
    private function resolveExam(int $examId): array
    {
        $row = $this->db
            ->select('id, name, session_id')
            ->from('exam_name')
            ->where('id', $examId)
            ->limit(1)
            ->get()
            ->row_array();

        if ($row === null) {
            throw new InvalidArgumentException(sprintf('Exam %d not found.', $examId));
        }

        return [
            'name' => (string) $row['name'],
            'session_id' => (int) $row['session_id']
        ];
    }

    /**
     * @return array{name:string,address:string,affiliationDescription:string,affiliationNo:string,academicYear:string,logo:string,signaturePrincipal:string,principalName:string,classTeacher:string,signatureTeacher:string,examController:string,signatureController:string}
     */
    public function resolveSchool(int $branchId, int $sessionId): array
    {
        $rows = $this->ci->ExamModel->getbranchData($branchId, $sessionId);
        $row = $rows[0] ?? [];

        // principalName / examController and the controller signature have
        // no source column anywhere in the schema - they render blank.
        // classTeacher / signatureTeacher depend on the student's section;
        // callers that know it fill them from resolveClassTeachers().
        return [
            'name' => (string) ($row['name'] ?? ''),
            'address' => (string) ($row['address'] ?? ''),
            'affiliationDescription' => (string) ($row['affliated_description'] ?? ''),
            'affiliationNo' => trim((string) ($row['affliated_number'] ?? '')),
            'academicYear' => (string) ($row['session'] ?? ''),
            'logo' => $this->resolveImageUrl($branchId, (string) ($row['fees_receipt_logo'] ?? ''), (string) ($row['branch_logo'] ?? '')),
            // Uploaded by General Settings into the same schoolFile folder as
            // fees_receipt_logo, so it resolves the same way.
            'signaturePrincipal' => $this->resolveImageUrl($branchId, trim((string) ($row['principal_signature'] ?? '')), ''),
            'principalName' => '',
            'classTeacher' => '',
            'signatureTeacher' => '',
            'examController' => '',
            'signatureController' => ''
        ];
    }

    /**
     * The class teacher of each section of a class (class_teacher, the
     * Academic > Class Teacher assignment) with their signature from the
     * staff profile - fills school.classTeacher / school.signatureTeacher.
     * Staff signatures are uploaded with the profile picture, so they live
     * at {image_base_url}/uploads/school_{branchId}/staff/Profile_picture/.
     * A section with no assigned teacher is simply absent.
     *
     * @param array<int,int> $sectionIds
     * @return array<int,array{classTeacher:string,signatureTeacher:string}> sectionId => teacher
     */
    public function resolveClassTeachers(int $branchId, int $classId, array $sectionIds): array
    {
        $sectionIds = array_values(array_unique(array_filter(array_map('intval', $sectionIds))));
        if ($sectionIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('class_teacher.section_id, staff.name, staff.signature')
            ->from('class_teacher')
            ->join('staff', 'staff.id = class_teacher.staff_id')
            ->where('class_teacher.fk_branchID', $branchId)
            ->where('class_teacher.class_id', $classId)
            ->where_in('class_teacher.section_id', $sectionIds)
            ->order_by('class_teacher.id', 'ASC')
            ->get()
            ->result_array();

        $imageBaseUrl = rtrim((string) $this->ci->config->item('image_base_url'), '/');
        $teachers = [];
        foreach ($rows as $row) {
            $sectionId = (int) $row['section_id'];
            if (isset($teachers[$sectionId])) {
                continue;
            }

            $signature = basename(str_replace('\\', '/', trim((string) ($row['signature'] ?? ''))));
            $teachers[$sectionId] = [
                'classTeacher' => trim((string) ($row['name'] ?? '')),
                'signatureTeacher' => $signature !== '' && $signature !== '.'
                    ? $imageBaseUrl . '/uploads/school_' . $branchId . '/staff/Profile_picture/' . rawurlencode($signature)
                    : ''
            ];
        }

        return $teachers;
    }

    /**
     * fee_receipt_info.fees_receipt_logo only ever stores a bare filename
     * (e.g. "1789375997_LOGO.webp") - the file itself is never written to
     * local disk (ImageUploadService uploads every image straight to the
     * remote image server), it lives at
     * {image_base_url}/uploads/school_{branchId}/schoolFile/{filename}.
     * branch_logo (the fallback when no fee-receipt logo is set) has no
     * confirmed convention of its own, so it's passed through as-is if
     * already absolute, otherwise prefixed with image_base_url.
     */
    private function resolveImageUrl(int $branchId, string $feesReceiptLogo, string $branchLogo): string
    {
        $imageBaseUrl = rtrim((string) $this->ci->config->item('image_base_url'), '/');

        if ($feesReceiptLogo !== '') {
            return $imageBaseUrl . '/uploads/school_' . $branchId . '/schoolFile/' . $feesReceiptLogo;
        }

        if ($branchLogo === '') {
            return '';
        }

        return preg_match('#^https?://#i', $branchLogo) === 1
            ? $branchLogo
            : $imageBaseUrl . '/' . ltrim($branchLogo, '/');
    }

    /**
     * @return array<int,array{id:int,name:string}>
     */
    private function resolveClassSubjects(int $examId, int $classId): array
    {
        $rows = $this->db
            ->distinct()
            ->select('subjects.id, subjects.name')
            ->from('exam_schedules')
            ->join('subjects', 'subjects.id = exam_schedules.subjects_id')
            ->where('exam_schedules.exam_id', $examId)
            ->where('exam_schedules.classes_id', $classId)
            ->get()
            ->result_array();

        $subjects = [];
        foreach ($rows as $row) {
            $subjects[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }

        return $subjects;
    }

    /**
     * Co-Scholastic Area marks (SUPW, Moral Science, Conduct, ...) live in
     * the older, pre-exammgmt schema fed by api/exam/exam/
     * assignCoscholasticMarks: coscholastic_marks.fk_co_scholasticarea_id
     * -> co_scholasticarea.skill (the area name) and
     * coscholastic_marks.marks_grade_id -> gradecoscholastic.grade_title
     * (the assigned grade, e.g. "A") - a school-configured grade lookup
     * entirely separate from the 9-point scholastic grading scale.
     * Deliberately independent of tableConfigs/tableSchemas (unlike
     * subjectMarksTable) since Co-Scholastic areas have no per-column
     * marks to resolve - each area is a flat (name, grade) pair - see the
     * "Co-Scholastic Area Grading" rule: a separate grading system from
     * scholastic subjects, with its own areas/scale, never mixed with
     * marks-based calculation.
     *
     * @return array<int,array{area:string,grade:string}>
     */
    private function resolveCoScholastic(int $branchId, int $examId, int $studentId): array
    {
        $rows = $this->db
            ->select('area.skill AS area, grade.grade_title AS grade, marks.status')
            ->from('coscholastic_marks AS marks')
            ->join('co_scholasticarea AS area', 'area.id = marks.fk_co_scholasticarea_id')
            ->join('gradecoscholastic AS grade', 'grade.id = marks.marks_grade_id', 'left')
            ->where('marks.fk_branchID', $branchId)
            ->where('marks.fk_exam_id', $examId)
            ->where('marks.fk_student_id', $studentId)
            ->group_start()
                ->where('grade.id IS NOT NULL', null, false)
                ->or_where('marks.status', 'Absent')
            ->group_end()
            ->order_by('area.id', 'ASC')
            ->get()
            ->result_array();

        // absent rows carry no grade (marks_grade_id NULL) - shown as "AB"
        return array_map(
            static fn (array $row): array => [
                'area' => (string) $row['area'],
                'grade' => $row['status'] === 'Absent' ? 'AB' : (string) $row['grade']
            ],
            $rows
        );
    }

    /**
     * The school's live 9-point grade legend (exam_grade: grade_title,
     * mark_from, mark_to) - used by ReportCardRenderer::renderGradeTable()
     * as the fallback source for a "gradeTable" element when the template
     * has no manually-authored tempJson['gradingScale']. Same rows the
     * api/exam/exam/getgradeTable endpoint and calculateGrade() read via
     * ExamModel::getgrade(), ordered highest band first for display.
     *
     * @return array<int,array{grade:string,min:string,max:string}>
     */
    private function resolveGradingScale(int $branchId): array
    {
        $rows = (array) ($this->ci->ExamModel->getgrade($branchId) ?: []);

        usort($rows, static fn (array $a, array $b): int => ((float) $b['mark_from']) <=> ((float) $a['mark_from']));

        return array_map(
            static fn (array $row): array => [
                'grade' => (string) ($row['grade_title'] ?? ''),
                'min' => (string) ($row['mark_from'] ?? ''),
                'max' => (string) ($row['mark_to'] ?? '')
            ],
            $rows
        );
    }

    /**
     * Reverse-lookup from the legacy exam_name.id this frozen engine has
     * always been called with, to the report_card_exams.id the Report
     * Card Exam Management module and its group mapping
     * (report_card_exam_group_mapping) are keyed by. Every legacy exam
     * created through that module is linked 1:1 by
     * LegacyExamRepository::createLinkedExam(), so this normally
     * resolves; a miss (an exam predating/outside that module) just means
     * no group mapping is possible - buildTable() falls back to today's
     * single-exam behavior, not an error.
     */
    private function resolveReportCardExamId(int $branchId, int $legacyExamId): ?int
    {
        $row = $this->db
            ->select('id')
            ->from('report_card_exams')
            ->where('fk_branch_id', $branchId)
            ->where('fk_exam_id', $legacyExamId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row !== null ? (int) $row['id'] : null;
    }

    /**
     * Two paths, chosen by whether $reportCardExamId has any
     * report_card_exam_group_mapping rows (ReportCardGroupSourceResolver):
     *
     * - No mapping rows (every exam before this feature existed, or one
     *   that never configured it): behaves EXACTLY as before - filters
     *   tableConfig's columns down to the current exam_type's group (plus
     *   group-agnostic columns) via ReportCardGroupFilter, resolves each
     *   marks column's source via report_card_column_sources
     *   (ReportCardColumnSourceResolver), one exam for the whole table.
     *
     * - One or more mapping rows: report_card_exam_group_mapping is the
     *   sole source of truth for which groups render (NOT $examType - a
     *   group with no mapping row is dropped even if it equals $examType).
     *   Each mapped group's static "marks" columns are replaced in place
     *   by one synthesized column per selected source exam
     *   (ReportCardGroupSourceResolver::syntheticColumnsFor()); the
     *   group's own computed_group_full/computed_group_grade columns are
     *   left untouched, since ReportCardCalculationService already
     *   aggregates those from groupTotals[$groupId] regardless of how
     *   many marks columns feed that group.
     *
     * Either way the resulting column list is handed to
     * ReportCardCalculationService::computeSubjectRow() unchanged - that
     * class and ReportCardRenderer have no awareness of where a column's
     * marks came from.
     *
     * @param array<int,array{id:int,name:string}> $realSubjects
     * @return array{columns:array<int,array<string,mixed>>,rows:array<int,array<string,mixed>>,overall:array<string,mixed>}
     * @throws InvalidArgumentException when the template has no group matching $examType (no-mapping path only)
     */
    private function buildTable(
        int $templateId,
        string $tableConfigKey,
        array $tableConfig,
        array $realSubjects,
        int $studentId,
        ReportCardCalculationService $calculationService,
        string $examType,
        int $examId,
        int $classId,
        int $branchId,
        ?int $reportCardExamId
    ): array {
        $allColumns = (array) ($tableConfig['columns'] ?? []);
        $groups = (array) ($tableConfig['groups'] ?? []);

        $mappedGroupIds = $reportCardExamId !== null
            ? $this->ci->reportcardgroupsourceresolver->mappedGroupIds($reportCardExamId)
            : [];

        if ($mappedGroupIds === []) {
            if (!$this->ci->reportcardgroupfilter->groupExists($groups, $examType)) {
                throw new InvalidArgumentException(sprintf(
                    'Template table "%s" has no group "%s" configured; cannot generate a %s report card.',
                    $tableConfigKey,
                    $examType,
                    $examType
                ));
            }

            $runtimeColumns = $this->ci->reportcardgroupfilter->filterColumnsByExamType($allColumns, $examType);
        } else {
            $runtimeColumns = [];
            $splicedGroups = [];

            foreach ($allColumns as $column) {
                $groupId = (string) ($column['groupId'] ?? '');

                if ($groupId === '') {
                    $runtimeColumns[] = $column;
                    continue;
                }

                if (!in_array($groupId, $mappedGroupIds, true)) {
                    continue;
                }

                if (($column['type'] ?? '') !== 'marks') {
                    $runtimeColumns[] = $column;
                    continue;
                }

                if (isset($splicedGroups[$groupId])) {
                    continue;
                }
                $splicedGroups[$groupId] = true;

                foreach ($this->ci->reportcardgroupsourceresolver->syntheticColumnsFor($reportCardExamId, $groupId) as $synthetic) {
                    $runtimeColumns[] = $synthetic;
                }
            }
        }

        // No-mapping path: every "marks" column still needs the old
        // report_card_column_sources lookup, same as before this feature
        // existed - a grouped column's own groupId (e.g. "periodic_test")
        // is not "global", but it was never spliced out here either.
        // Grouped path: mapped groups' marks columns were already replaced
        // by synthetic ones above (non-empty groupId, no
        // report_card_column_sources entry) - only a genuinely
        // group-agnostic marks column (groupId === '') would still need
        // this lookup, and the current master template has none.
        $staticMarkColumnIds = [];
        foreach ($runtimeColumns as $column) {
            if (($column['type'] ?? '') !== 'marks') {
                continue;
            }

            $groupId = (string) ($column['groupId'] ?? '');
            if ($mappedGroupIds === [] || $groupId === '') {
                $staticMarkColumnIds[] = (string) $column['id'];
            }
        }
        $sources = $staticMarkColumnIds !== []
            ? $this->ci->reportcardcolumnsourceresolver->resolveSources($templateId, $tableConfigKey, $staticMarkColumnIds)
            : [];

        $runtimeTableConfig = ['columns' => $runtimeColumns, 'passThreshold' => $tableConfig['passThreshold'] ?? 0];

        $rows = [];
        $computedRows = [];

        foreach ($realSubjects as $subject) {
            $rawMarks = $sources !== []
                ? $this->ci->reportcardcolumnsourceresolver->fetchRawMarks($studentId, $subject['id'], $sources)
                : [];

            foreach ($mappedGroupIds as $groupId) {
                $rawMarks += $this->ci->reportcardgroupsourceresolver->rawMarksFor(
                    $reportCardExamId,
                    $groupId,
                    $branchId,
                    $classId,
                    $subject['id'],
                    $studentId
                );
            }

            $computed = $calculationService->computeSubjectRow($runtimeTableConfig, $rawMarks);

            $rows[] = ['subject' => $subject['name'], 'columns' => $computed['columns']];
            $computedRows[] = $computed;
        }

        $overall = $calculationService->computeOverall($computedRows, (float) ($tableConfig['passThreshold'] ?? 0));

        log_message('debug', sprintf(
            "ReportCard table \"%s\": examId=%d classId=%d examType=%s reportCardExamId=%s mappedGroups=[%s]\n"
            . "templateDemoSubjects=%d actualSubjects=%d actualSubjectNames=[%s]\n"
            . "renderedColumns=[%s]\nexcludedColumns=[%s]",
            $tableConfigKey,
            $examId,
            $classId,
            $examType,
            $reportCardExamId !== null ? (string) $reportCardExamId : 'null',
            implode(', ', $mappedGroupIds),
            count((array) ($tableConfig['subjects'] ?? [])),
            count($realSubjects),
            implode(', ', array_map(static fn (array $s): string => $s['name'], $realSubjects)),
            implode(', ', array_map(static fn (array $c): string => (string) ($c['id'] ?? ''), $runtimeColumns)),
            implode(', ', array_diff(
                array_map(static fn (array $c): string => (string) ($c['id'] ?? ''), $allColumns),
                array_map(static fn (array $c): string => (string) ($c['id'] ?? ''), $runtimeColumns)
            ))
        ));

        return ['columns' => $runtimeColumns, 'rows' => $rows, 'overall' => $overall];
    }
}
