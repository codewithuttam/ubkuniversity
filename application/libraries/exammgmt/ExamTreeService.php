<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Exam node CRUD, the draft -> ready -> published -> locked lifecycle, and
 * composite <-> child link management (including the cycle and
 * same-class rules MySQL cannot enforce). Every mutating method first
 * confirms the node belongs to the caller's branch and is editable.
 */
class ExamTreeService
{
    public const COMBINE_RULES = ['sum', 'average', 'best_n'];
    // lecture = subject-wise attendance (needs database/subject_wise_attendance_migration.sql)
    public const ATTENDANCE_MODES = ['none', 'auto', 'manual', 'lecture'];

    /** Keys updateReportSettings() accepts - print-only, editable at any status. */
    private const REPORT_SETTINGS = [
        'report_issue_date', 'report_working_days', 'fk_template_id', 'attendance_mode', 'attendance_from', 'attendance_to'
    ];

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->model('exammgmt/ExamMgmtExamModel', 'ExamMgmtExamModel');
        $this->ci->load->model('exammgmt/ExamMgmtLinkModel', 'ExamMgmtLinkModel');
        $this->ci->load->model('exammgmt/ExamMgmtStructureModel', 'ExamMgmtStructureModel');
        $this->ci->load->model('exammgmt/ExamMgmtMarksModel', 'ExamMgmtMarksModel');
        $this->ci->load->model('exammgmt/ExamMgmtGradingModel', 'ExamMgmtGradingModel');
    }

    /**
     * @param array<string,mixed> $params
     * @return array<int,array{field:string,message:string}>
     */
    public function validate(array $params, bool $isCreate): array
    {
        $errors = [];

        if (trim((string) ($params['name'] ?? '')) === '') {
            $errors[] = ['field' => 'name', 'message' => 'name is required.'];
        }

        if (!preg_match('/^[A-Za-z0-9_\-]{1,50}$/', (string) ($params['code'] ?? ''))) {
            $errors[] = ['field' => 'code', 'message' => 'code is required: 1-50 letters, digits, "-" or "_" (no spaces) - templates refer to an exam by this code.'];
        }

        if ($isCreate) {
            if (!in_array($params['node_type'] ?? null, ['entry', 'composite'], true)) {
                $errors[] = ['field' => 'node_type', 'message' => 'node_type must be "entry" or "composite".'];
            }
            foreach (['session_id', 'class_id'] as $field) {
                if (empty($params[$field])) {
                    $errors[] = ['field' => $field, 'message' => $field . ' is required.'];
                }
            }
        }

        $isComposite = ($params['node_type'] ?? null) === 'composite';
        if ($isCreate && $isComposite) {
            if (!in_array($params['combine_rule'] ?? null, self::COMBINE_RULES, true)) {
                $errors[] = ['field' => 'combine_rule', 'message' => 'combine_rule is required for a composite: ' . implode(', ', self::COMBINE_RULES) . '.'];
            } elseif ($params['combine_rule'] === 'best_n' && (!isset($params['best_n']) || (int) $params['best_n'] < 1)) {
                $errors[] = ['field' => 'best_n', 'message' => 'best_n must be at least 1 when combine_rule is best_n.'];
            }
        }

        if (isset($params['pass_percentage']) && $params['pass_percentage'] !== '' && $params['pass_percentage'] !== null) {
            if (!is_numeric($params['pass_percentage']) || $params['pass_percentage'] < 0 || $params['pass_percentage'] > 100) {
                $errors[] = ['field' => 'pass_percentage', 'message' => 'pass_percentage must be between 0 and 100.'];
            }
        }

        if (isset($params['rounding_decimals']) && (!is_numeric($params['rounding_decimals']) || $params['rounding_decimals'] < 0 || $params['rounding_decimals'] > 4)) {
            $errors[] = ['field' => 'rounding_decimals', 'message' => 'rounding_decimals must be between 0 and 4.'];
        }

        foreach (['exam_date_start', 'exam_date_end', 'attendance_from', 'attendance_to', 'report_issue_date'] as $field) {
            if (!empty($params[$field]) && strtotime((string) $params[$field]) === false) {
                $errors[] = ['field' => $field, 'message' => $field . ' is not a valid date.'];
            }
        }

        if (
            !empty($params['exam_date_start']) && !empty($params['exam_date_end'])
            && strtotime((string) $params['exam_date_start']) !== false && strtotime((string) $params['exam_date_end']) !== false
            && strtotime((string) $params['exam_date_end']) < strtotime((string) $params['exam_date_start'])
        ) {
            $errors[] = ['field' => 'exam_date_end', 'message' => 'exam_date_end cannot be before exam_date_start.'];
        }

        if (isset($params['attendance_mode']) && !in_array($params['attendance_mode'], self::ATTENDANCE_MODES, true)) {
            $errors[] = ['field' => 'attendance_mode', 'message' => 'attendance_mode must be one of: ' . implode(', ', self::ATTENDANCE_MODES) . '.'];
        }

        if (
            !empty($params['attendance_from']) && !empty($params['attendance_to'])
            && strtotime((string) $params['attendance_from']) !== false && strtotime((string) $params['attendance_to']) !== false
            && strtotime((string) $params['attendance_to']) < strtotime((string) $params['attendance_from'])
        ) {
            $errors[] = ['field' => 'attendance_to', 'message' => 'attendance_to cannot be before attendance_from.'];
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function create(int $branchId, string $createdBy, array $params): array
    {
        $sessionId = (int) $params['session_id'];
        $classId = (int) $params['class_id'];

        if (!$this->ci->legacyexamrepository->sessionBelongsToBranch($branchId, $sessionId)) {
            throw new InvalidArgumentException(sprintf('Session %d does not belong to this branch.', $sessionId));
        }
        if (!$this->ci->legacyexamrepository->classBelongsToBranch($branchId, $classId)) {
            throw new InvalidArgumentException(sprintf('Class %d does not belong to this branch.', $classId));
        }

        $code = (string) $params['code'];
        if ($this->ci->ExamMgmtExamModel->codeExists($branchId, $sessionId, $classId, $code)) {
            throw new InvalidArgumentException(sprintf('Exam code "%s" already exists for this class and session.', $code));
        }

        $this->assertScaleUsable($branchId, $params['fk_grading_scale_id'] ?? null);
        $this->assertTemplateExists($params['fk_template_id'] ?? null);

        $examId = $this->ci->ExamMgmtExamModel->create([
            'fk_branch_id' => $branchId,
            'session_id' => $sessionId,
            'class_id' => $classId,
            'name' => trim((string) $params['name']),
            'code' => $code,
            'node_type' => $params['node_type'],
            'combine_rule' => $params['node_type'] === 'composite' ? $params['combine_rule'] : null,
            'best_n' => $params['node_type'] === 'composite' && $params['combine_rule'] === 'best_n' ? (int) $params['best_n'] : null,
            'fk_grading_scale_id' => $this->nullableInt($params['fk_grading_scale_id'] ?? null),
            'pass_percentage' => $this->nullableFloat($params['pass_percentage'] ?? null),
            'fail_on_subject_fail' => !empty($params['fail_on_subject_fail']),
            'rounding_decimals' => (int) ($params['rounding_decimals'] ?? 2),
            'is_reportable' => !empty($params['is_reportable']),
            'fk_template_id' => $this->nullableInt($params['fk_template_id'] ?? null),
            'exam_date_start' => $params['exam_date_start'] ?? null,
            'exam_date_end' => $params['exam_date_end'] ?? null,
            'attendance_mode' => $params['attendance_mode'] ?? 'none',
            'attendance_from' => $this->nullableString($params['attendance_from'] ?? null),
            'attendance_to' => $this->nullableString($params['attendance_to'] ?? null),
            'report_issue_date' => $this->nullableString($params['report_issue_date'] ?? null),
            'created_by' => $createdBy
        ]);

        return $this->detail($examId, $branchId);
    }

    /**
     * node_type and class/session are immutable; combine_rule only applies
     * to a composite.
     *
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function update(int $examId, int $branchId, array $params): array
    {
        $exam = $this->requireEditable($examId, $branchId);

        if (isset($params['code']) && $params['code'] !== $exam['code']
            && $this->ci->ExamMgmtExamModel->codeExists($branchId, (int) $exam['session_id'], (int) $exam['class_id'], (string) $params['code'], $examId)) {
            throw new InvalidArgumentException(sprintf('Exam code "%s" already exists for this class and session.', $params['code']));
        }

        $this->assertScaleUsable($branchId, $params['fk_grading_scale_id'] ?? null);
        $this->assertTemplateExists($params['fk_template_id'] ?? null);

        $fields = array_intersect_key($params, array_flip([
            'name', 'code', 'fk_grading_scale_id', 'pass_percentage', 'fail_on_subject_fail',
            'rounding_decimals', 'is_reportable', 'fk_template_id', 'exam_date_start', 'exam_date_end',
            'attendance_mode', 'attendance_from', 'attendance_to', 'report_issue_date'
        ]));

        if ($exam['node_type'] === 'composite') {
            if (isset($params['combine_rule'])) {
                if (!in_array($params['combine_rule'], self::COMBINE_RULES, true)) {
                    throw new InvalidArgumentException('combine_rule must be one of: ' . implode(', ', self::COMBINE_RULES) . '.');
                }
                $fields['combine_rule'] = $params['combine_rule'];
                $fields['best_n'] = $params['combine_rule'] === 'best_n' ? (int) ($params['best_n'] ?? 0) : null;
                if ($params['combine_rule'] === 'best_n' && $fields['best_n'] < 1) {
                    throw new InvalidArgumentException('best_n must be at least 1 when combine_rule is best_n.');
                }
            } elseif (isset($params['best_n']) && $exam['combine_rule'] === 'best_n') {
                if ((int) $params['best_n'] < 1) {
                    throw new InvalidArgumentException('best_n must be at least 1.');
                }
                $fields['best_n'] = (int) $params['best_n'];
            }
        }

        foreach (['fk_grading_scale_id', 'fk_template_id'] as $nullable) {
            if (array_key_exists($nullable, $fields)) {
                $fields[$nullable] = $this->nullableInt($fields[$nullable]);
            }
        }
        if (array_key_exists('pass_percentage', $fields)) {
            $fields['pass_percentage'] = $this->nullableFloat($fields['pass_percentage']);
        }
        foreach (['attendance_from', 'attendance_to', 'report_issue_date'] as $date) {
            if (array_key_exists($date, $fields)) {
                $fields[$date] = $this->nullableString($fields[$date]);
            }
        }
        foreach (['fail_on_subject_fail', 'is_reportable'] as $flag) {
            if (array_key_exists($flag, $fields)) {
                $fields[$flag] = !empty($fields[$flag]) ? 1 : 0;
            }
        }

        $this->ci->ExamMgmtExamModel->updateFields($examId, $branchId, $fields);
        $this->demoteIfReady($examId, $branchId);

        return $this->detail($examId, $branchId);
    }

    /**
     * Print-only settings that do not change any result, so unlike
     * update() they can be changed at any status - a school usually fixes
     * the issue date or swaps the report-card template after publishing,
     * just before printing. Already generated PDFs keep the old layout
     * until they are generated again.
     *
     * report_working_days is the "No of working days" printed for every
     * student of the exam - attendance falls back to it when a student has
     * no working days of their own (see ExamReportDataProvider::attendance()).
     *
     * attendance_mode / attendance_from / attendance_to only decide what the
     * attendance lines print, so they are settable here too.
     *
     * @param array<string,mixed> $params any of: report_issue_date (Y-m-d, null/"" clears),
     *                                    report_working_days (0-999, null/"" clears), fk_template_id,
     *                                    attendance_mode, attendance_from / attendance_to (Y-m-d, null/"" clears)
     * @return array<string,mixed>
     */
    public function updateReportSettings(int $examId, int $branchId, array $params): array
    {
        $exam = $this->requireExam($examId, $branchId);

        if (array_intersect_key($params, array_flip(self::REPORT_SETTINGS)) === []) {
            throw new InvalidArgumentException('Nothing to update: send any of ' . implode(', ', self::REPORT_SETTINGS) . '.');
        }

        $fields = [];

        if (array_key_exists('attendance_mode', $params)) {
            if (!in_array($params['attendance_mode'], self::ATTENDANCE_MODES, true)) {
                throw new InvalidArgumentException('attendance_mode must be one of: ' . implode(', ', self::ATTENDANCE_MODES) . '.');
            }
            $fields['attendance_mode'] = $params['attendance_mode'];
        }

        foreach (['attendance_from', 'attendance_to', 'report_issue_date'] as $dateField) {
            if (!array_key_exists($dateField, $params)) {
                continue;
            }
            $date = $this->nullableString($params[$dateField]);
            if ($date !== null) {
                $parsed = DateTime::createFromFormat('!Y-m-d', $date);
                if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                    throw new InvalidArgumentException($dateField . ' must be a date in YYYY-MM-DD format.');
                }
            }
            $fields[$dateField] = $date;
        }

        $from = array_key_exists('attendance_from', $fields) ? $fields['attendance_from'] : $exam['attendance_from'];
        $to = array_key_exists('attendance_to', $fields) ? $fields['attendance_to'] : $exam['attendance_to'];
        if (!empty($from) && !empty($to) && $to < $from) {
            throw new InvalidArgumentException('attendance_to cannot be before attendance_from.');
        }

        if (array_key_exists('report_working_days', $params)) {
            if (!$this->ci->ExamMgmtExamModel->hasReportWorkingDays()) {
                throw new InvalidArgumentException('Working days cannot be saved yet: run database/exammgmt_report_working_days.sql on this school\'s database.');
            }
            $days = $params['report_working_days'];
            if ($days === null || $days === '') {
                $fields['report_working_days'] = null;
            } elseif (!is_numeric($days) || (float) $days < 0 || (float) $days > 999) {
                throw new InvalidArgumentException('report_working_days must be a number between 0 and 999.');
            } else {
                $fields['report_working_days'] = round((float) $days, 1);
            }
        }

        if (array_key_exists('fk_template_id', $params)) {
            $templateId = $this->nullableInt($params['fk_template_id']);
            if ($templateId === null) {
                throw new InvalidArgumentException('fk_template_id is required - pick a report-card template.');
            }
            $this->assertTemplateExists($templateId);
            $fields['fk_template_id'] = $templateId;
        }

        $this->ci->ExamMgmtExamModel->updateFields($examId, $branchId, $fields);

        return $this->detail($examId, $branchId);
    }

    public function delete(int $examId, int $branchId): void
    {
        $exam = $this->requireEditable($examId, $branchId);

        if ($this->ci->ExamMgmtLinkModel->parentIdsOf($examId) !== []) {
            throw new InvalidArgumentException('This exam is used inside another exam group. Remove it from there first.');
        }

        $componentIds = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->ci->ExamMgmtStructureModel->componentsForExam($examId)
        );
        if ($this->ci->ExamMgmtMarksModel->anyForComponents($componentIds)) {
            throw new InvalidArgumentException('Marks have already been entered for this exam and it cannot be deleted.');
        }

        $this->ci->ExamMgmtExamModel->delete((int) $exam['id'], $branchId);
    }

    /**
     * @return array<string,mixed> the exam row plus its children (composite) or subject count (entry)
     */
    public function detail(int $examId, int $branchId): array
    {
        $exam = $this->ci->ExamMgmtExamModel->withTemplateNames([$this->requireExam($examId, $branchId)])[0];

        if ($exam['node_type'] === 'composite') {
            $exam['children'] = $this->children($examId, $branchId);
        } else {
            $exam['subject_count'] = count($this->ci->ExamMgmtStructureModel->subjectsForExam($examId));
        }

        $exam['parent_ids'] = $this->ci->ExamMgmtLinkModel->parentIdsOf($examId);

        return $exam;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function children(int $examId, int $branchId): array
    {
        $this->requireExam($examId, $branchId);

        $edges = $this->ci->ExamMgmtLinkModel->childrenOf($examId);
        $exams = $this->ci->ExamMgmtExamModel->findByIds(array_map(static fn (array $edge): int => (int) $edge['fk_child_id'], $edges));

        return array_map(static function (array $edge) use ($exams): array {
            $child = $exams[(int) $edge['fk_child_id']] ?? [];

            return [
                'link_id' => (int) $edge['id'],
                'child_id' => (int) $edge['fk_child_id'],
                'name' => $child['name'] ?? null,
                'code' => $child['code'] ?? null,
                'node_type' => $child['node_type'] ?? null,
                'scale_to' => $edge['scale_to'] !== null ? (float) $edge['scale_to'] : null,
                'label' => $edge['label'],
                'sort_order' => (int) $edge['sort_order']
            ];
        }, $edges);
    }

    /**
     * @param array<string,mixed> $params child_id, scale_to?, label?, sort_order?
     * @return array<int,array<string,mixed>> the parent's children after the change
     */
    public function addChild(int $parentId, int $branchId, array $params): array
    {
        $parent = $this->requireEditable($parentId, $branchId);

        if ($parent['node_type'] !== 'composite') {
            throw new InvalidArgumentException('Only a composite exam can have child exams.');
        }

        $childId = (int) ($params['child_id'] ?? 0);
        $child = $this->requireExam($childId, $branchId);

        if ($childId === $parentId) {
            throw new InvalidArgumentException('An exam cannot be a child of itself.');
        }
        if ((int) $child['class_id'] !== (int) $parent['class_id'] || (int) $child['session_id'] !== (int) $parent['session_id']) {
            throw new InvalidArgumentException('A child exam must belong to the same class and session as its parent.');
        }
        if ($this->ci->ExamMgmtLinkModel->edgeExists($parentId, $childId)) {
            throw new InvalidArgumentException('This exam is already a child of that group.');
        }
        if ($this->reaches($childId, $parentId)) {
            throw new InvalidArgumentException('This would create a circular exam group (the group is already inside the exam you are adding).');
        }

        $scaleTo = $this->validScaleTo($params['scale_to'] ?? null);
        $sortOrder = isset($params['sort_order']) ? (int) $params['sort_order'] : $this->ci->ExamMgmtLinkModel->nextSortOrder($parentId);

        $this->ci->ExamMgmtLinkModel->add($parentId, $childId, $scaleTo, $this->nullableString($params['label'] ?? null), $sortOrder);
        $this->demoteIfReady($parentId, $branchId);

        return $this->children($parentId, $branchId);
    }

    /**
     * @param array<string,mixed> $params scale_to?, label?, sort_order?
     * @return array<int,array<string,mixed>>
     */
    public function updateChild(int $parentId, int $branchId, int $linkId, array $params): array
    {
        $this->requireEditable($parentId, $branchId);

        $link = $this->ci->ExamMgmtLinkModel->find($linkId, $parentId);
        if ($link === null) {
            throw new InvalidArgumentException(sprintf('Link %d does not belong to exam %d.', $linkId, $parentId));
        }

        $this->ci->ExamMgmtLinkModel->update(
            $linkId,
            $parentId,
            array_key_exists('scale_to', $params) ? $this->validScaleTo($params['scale_to']) : ($link['scale_to'] !== null ? (float) $link['scale_to'] : null),
            array_key_exists('label', $params) ? $this->nullableString($params['label']) : $link['label'],
            isset($params['sort_order']) ? (int) $params['sort_order'] : (int) $link['sort_order']
        );
        $this->demoteIfReady($parentId, $branchId);

        return $this->children($parentId, $branchId);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function removeChild(int $parentId, int $branchId, int $linkId): array
    {
        $this->requireEditable($parentId, $branchId);

        if (!$this->ci->ExamMgmtLinkModel->remove($linkId, $parentId)) {
            throw new InvalidArgumentException(sprintf('Link %d does not belong to exam %d.', $linkId, $parentId));
        }
        $this->demoteIfReady($parentId, $branchId);

        return $this->children($parentId, $branchId);
    }

    /**
     * True when $targetId is reachable from $fromId by following child edges
     * (i.e. $fromId's subtree contains $targetId).
     */
    public function reaches(int $fromId, int $targetId): bool
    {
        $seen = [$fromId => true];
        $stack = [$fromId];

        while ($stack !== []) {
            $current = array_pop($stack);
            if ($current === $targetId) {
                return true;
            }
            foreach ($this->ci->ExamMgmtLinkModel->childrenOf($current) as $edge) {
                $childId = (int) $edge['fk_child_id'];
                if (!isset($seen[$childId])) {
                    $seen[$childId] = true;
                    $stack[] = $childId;
                }
            }
        }

        return false;
    }

    /**
     * @return array<string,mixed>
     */
    public function requireExam(int $examId, int $branchId): array
    {
        $exam = $this->ci->ExamMgmtExamModel->find($examId, $branchId);

        if ($exam === null) {
            throw new InvalidArgumentException(sprintf('Exam %d not found.', $examId));
        }

        return $exam;
    }

    /**
     * Structure (subjects, components, links, exam fields) is editable until
     * the exam is published; marks entry has its own, looser rule
     * (MarksEntryService: editable until locked).
     *
     * @return array<string,mixed>
     */
    public function requireEditable(int $examId, int $branchId): array
    {
        $exam = $this->requireExam($examId, $branchId);

        if (in_array($exam['status'], ['published', 'locked'], true)) {
            throw new InvalidArgumentException(sprintf('Exam "%s" is %s and can no longer be modified.', $exam['name'], $exam['status']));
        }

        return $exam;
    }

    public function demoteIfReady(int $examId, int $branchId): void
    {
        $exam = $this->ci->ExamMgmtExamModel->find($examId, $branchId);

        if ($exam !== null && $exam['status'] === 'ready') {
            $this->ci->ExamMgmtExamModel->setStatus($examId, $branchId, 'draft');
        }
    }

    public function publish(int $examId, int $branchId): array
    {
        $exam = $this->requireExam($examId, $branchId);

        if ($exam['status'] !== 'ready') {
            throw new InvalidArgumentException('Only a "ready" exam can be published. Run the readiness check first.');
        }

        $this->ci->ExamMgmtExamModel->setStatus($examId, $branchId, 'published');

        return $this->detail($examId, $branchId);
    }

    public function lock(int $examId, int $branchId): array
    {
        $exam = $this->requireExam($examId, $branchId);

        if (!in_array($exam['status'], ['ready', 'published'], true)) {
            throw new InvalidArgumentException('Only a "ready" or "published" exam can be locked.');
        }

        $this->ci->ExamMgmtExamModel->setStatus($examId, $branchId, 'locked');

        return $this->detail($examId, $branchId);
    }

    /**
     * @param mixed $scaleId
     */
    private function assertScaleUsable(int $branchId, $scaleId): void
    {
        if ($scaleId === null || $scaleId === '') {
            return;
        }

        $scale = $this->ci->ExamMgmtGradingModel->findScale((int) $scaleId, $branchId);
        if ($scale === null || $scale['scale_type'] !== 'scholastic') {
            throw new InvalidArgumentException(sprintf('Grading scale %d is not a scholastic scale of this branch.', (int) $scaleId));
        }
    }

    /**
     * @param mixed $value
     */
    private function validScaleTo($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_numeric($value) || (float) $value <= 0) {
            throw new InvalidArgumentException('scale_to must be a number greater than 0.');
        }

        return (float) $value;
    }

    /**
     * @param mixed $templateId marksheet_template.id; null/"" = no template
     */
    private function assertTemplateExists($templateId): void
    {
        $templateId = $this->nullableInt($templateId);

        if ($templateId !== null && !$this->ci->ExamMgmtExamModel->templateExists($templateId)) {
            throw new InvalidArgumentException(sprintf('Report-card template %d does not exist.', $templateId));
        }
    }

    /**
     * @param mixed $value
     */
    private function nullableInt($value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * @param mixed $value
     */
    private function nullableFloat($value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }

    /**
     * @param mixed $value
     */
    private function nullableString($value): ?string
    {
        $value = $value === null ? '' : trim((string) $value);

        return $value === '' ? null : $value;
    }
}
