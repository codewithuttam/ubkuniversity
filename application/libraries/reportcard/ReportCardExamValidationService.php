<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Field-level validation and branch-ownership checks shared across the
 * Report Card Exam Management controllers/services. Field validators
 * return a {field, message}[] list (the convention
 * ReportCardGenerate::validateParams already uses); ownership checks
 * throw InvalidArgumentException, caught by controllers the same way
 * ReportCardTemplateResolver's failures already are.
 */
class ReportCardExamValidationService
{
    private const VALID_RAW_FIELDS = [
        'exam_marks', 'practical_marks', 'PeriodicTest', 'Assessment', 'Enrichment', 'Portfolio'
    ];

    /**
     * Single source of truth for the exam_type enum - classification only
     * (see report_card_exams.exam_type's schema comment). Never compare
     * against ad-hoc casings/aliases (e.g. "Half_yearly") anywhere else in
     * this module; add new values here only.
     */
    public const VALID_EXAM_TYPES = ['periodic_test', 'half_yearly', 'annual'];

    /**
     * Which master-template report-card groups a report_card_exams row of
     * a given exam_type is allowed to source (see
     * ReportCardExamGroupMappingService::saveGroupMapping()). A
     * periodic_test exam's report card can only ever be Class-Test-only;
     * a half_yearly exam's report card can carry Class Test + Half-Yearly
     * but never Annual; an annual exam's report card can carry all three.
     * Never allow the reverse (e.g. half_yearly -> annual).
     */
    public const ALLOWED_GROUPS_BY_EXAM_TYPE = [
        'periodic_test' => ['periodic_test'],
        'half_yearly' => ['periodic_test', 'half_yearly'],
        'annual' => ['periodic_test', 'half_yearly', 'annual']
    ];

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('reportcard/LegacyExamRepository');
    }

    /**
     * @param array<string,mixed> $params
     * @param bool $requireExamType exam_type is set once at creation and never
     *        changed afterwards (see report_card_exams.exam_type's schema
     *        comment) - callers validating an update payload pass false so an
     *        update request that omits it (the normal case) isn't rejected.
     * @return array<int,array{field:string,message:string}>
     */
    public function validateExamPayload(array $params, bool $requireExamType = true): array
    {
        $errors = [];

        if (trim((string) ($params['exam_name'] ?? '')) === '') {
            $errors[] = ['field' => 'exam_name', 'message' => 'exam_name is required.'];
        }

        if (trim((string) ($params['exam_code'] ?? '')) === '') {
            $errors[] = ['field' => 'exam_code', 'message' => 'exam_code is required.'];
        }

        if (empty($params['session_id'])) {
            $errors[] = ['field' => 'session_id', 'message' => 'session_id is required.'];
        }

        if ($requireExamType) {
            $examType = $params['exam_type'] ?? null;
            if (!in_array($examType, self::VALID_EXAM_TYPES, true)) {
                $errors[] = [
                    'field' => 'exam_type',
                    'message' => 'exam_type is required and must be one of: ' . implode(', ', self::VALID_EXAM_TYPES) . '.'
                ];
            }
        }

        foreach (['exam_date_start', 'exam_date_end'] as $field) {
            if (!empty($params[$field]) && strtotime((string) $params[$field]) === false) {
                $errors[] = ['field' => $field, 'message' => $field . ' is not a valid date.'];
            }
        }

        if (
            !empty($params['exam_date_start']) && !empty($params['exam_date_end'])
            && strtotime((string) $params['exam_date_start']) !== false
            && strtotime((string) $params['exam_date_end']) !== false
            && strtotime((string) $params['exam_date_end']) < strtotime((string) $params['exam_date_start'])
        ) {
            $errors[] = ['field' => 'exam_date_end', 'message' => 'exam_date_end cannot be before exam_date_start.'];
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $params
     * @return array<int,array{field:string,message:string}>
     */
    public function validateComponentPayload(array $params): array
    {
        $errors = [];

        if (trim((string) ($params['name'] ?? '')) === '') {
            $errors[] = ['field' => 'name', 'message' => 'name is required.'];
        }

        if (trim((string) ($params['code'] ?? '')) === '') {
            $errors[] = ['field' => 'code', 'message' => 'code is required.'];
        }

        if (!in_array($params['raw_field'] ?? null, self::VALID_RAW_FIELDS, true)) {
            $errors[] = [
                'field' => 'raw_field',
                'message' => 'raw_field must be one of: ' . implode(', ', self::VALID_RAW_FIELDS) . '.'
            ];
        }

        if (!isset($params['full_marks']) || !is_numeric($params['full_marks']) || (float) $params['full_marks'] <= 0) {
            $errors[] = ['field' => 'full_marks', 'message' => 'full_marks must be a number greater than 0.'];
        }

        if (!isset($params['weightage']) || !is_numeric($params['weightage']) || (float) $params['weightage'] < 0) {
            $errors[] = ['field' => 'weightage', 'message' => 'weightage must be a number greater than or equal to 0.'];
        }

        if (isset($params['pass_marks']) && $params['pass_marks'] !== null && $params['pass_marks'] !== '') {
            if (!is_numeric($params['pass_marks']) || (float) $params['pass_marks'] < 0) {
                $errors[] = ['field' => 'pass_marks', 'message' => 'pass_marks must be a number greater than or equal to 0.'];
            } elseif (isset($params['full_marks']) && is_numeric($params['full_marks']) && (float) $params['pass_marks'] > (float) $params['full_marks']) {
                $errors[] = ['field' => 'pass_marks', 'message' => 'pass_marks cannot exceed full_marks.'];
            }
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $component one entry of the subject-components payload
     * @return array<int,array{field:string,message:string}>
     */
    public function validateSubjectComponentPayload(array $component): array
    {
        $errors = [];

        if (empty($component['component_id'])) {
            $errors[] = ['field' => 'component_id', 'message' => 'component_id is required.'];
        }

        if (!isset($component['full_marks']) || !is_numeric($component['full_marks']) || (float) $component['full_marks'] <= 0) {
            $errors[] = ['field' => 'full_marks', 'message' => 'full_marks must be a number greater than 0.'];
        }

        if (!isset($component['weightage']) || !is_numeric($component['weightage']) || (float) $component['weightage'] < 0) {
            $errors[] = ['field' => 'weightage', 'message' => 'weightage must be a number greater than or equal to 0.'];
        }

        return $errors;
    }

    public function ensureSessionBelongsToBranch(int $branchId, int $sessionId): void
    {
        if (!$this->ci->legacyexamrepository->sessionBelongsToBranch($branchId, $sessionId)) {
            throw new InvalidArgumentException(sprintf('Session %d does not belong to this branch.', $sessionId));
        }
    }

    public function ensureClassBelongsToBranch(int $branchId, int $classId): void
    {
        if (!$this->ci->legacyexamrepository->classBelongsToBranch($branchId, $classId)) {
            throw new InvalidArgumentException(sprintf('Class %d does not belong to this branch.', $classId));
        }
    }

    /**
     * Enforces the report-card group hierarchy: a periodic_test exam may
     * only map "periodic_test"; a half_yearly exam may map "periodic_test"
     * or "half_yearly"; an annual exam may map any of the three. Rejects
     * the reverse (e.g. mapping "annual" while configuring a half_yearly
     * exam) and any unknown group id.
     */
    public function ensureGroupAllowedForExamType(string $examType, string $groupId): void
    {
        $allowed = self::ALLOWED_GROUPS_BY_EXAM_TYPE[$examType] ?? null;

        if ($allowed === null) {
            throw new InvalidArgumentException(sprintf('Unknown exam_type "%s".', $examType));
        }

        if (!in_array($groupId, $allowed, true)) {
            throw new InvalidArgumentException(sprintf(
                'Report-card group "%s" is not allowed for a "%s" exam; allowed groups are: %s.',
                $groupId,
                $examType,
                implode(', ', $allowed)
            ));
        }
    }
}
