<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Report Card Group Mapping - lets one report_card_exams row (the
 * "target" exam whose report card is being generated) source each
 * master-template group (periodic_test/half_yearly/annual) from one or
 * more OTHER report_card_exams rows ("source exams"), instead of always
 * from its own fk_exam_id (see ReportCardTemplateMappingService, which
 * remains the single-exam mapping path used when no group mapping is
 * configured). Consumed at render time by ReportCardGroupSourceResolver.
 */
class ReportCardExamGroupMappingService
{
    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver */
    private $db;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->database();
        $this->db = $this->ci->db;
        $this->ci->load->model('reportcard/ReportCardExamGroupMappingModel', 'ReportCardExamGroupMappingModel');
        $this->ci->load->model('reportcard/ReportCardExamClassModel', 'ReportCardExamClassModel');
        $this->ci->load->model('reportcard/ReportCardExamComponentModel', 'ReportCardExamComponentModel');
        $this->ci->load->library('reportcard/ReportCardExamService');
        $this->ci->load->library('reportcard/ReportCardExamValidationService');
    }

    /**
     * Other report_card_exams rows eligible to fill this $groupId slot for
     * $examId: same branch, same session, attached to at least one of
     * $examId's classes, not a bare draft, and classified as the exam_type
     * that group represents (a "half_yearly" slot can only be filled by a
     * half_yearly exam, etc.) - excludes the exam itself.
     *
     * @return array<int,array{id:int,exam_name:string,exam_code:string,exam_type:string,status:string,class_ids:array<int,int>}>
     */
    public function availableSourceExams(int $examId, int $branchId, string $groupId): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamvalidationservice->ensureGroupAllowedForExamType((string) $exam['exam_type'], $groupId);

        $classIds = $this->ci->ReportCardExamClassModel->classIdsForExam($examId);
        if ($classIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('report_card_exams.id, report_card_exams.exam_name, report_card_exams.exam_code, '
                . 'report_card_exams.exam_type, report_card_exams.status, report_card_exams.exam_date_start')
            ->distinct()
            ->from('report_card_exams')
            ->join(
                'report_card_exam_classes',
                'report_card_exam_classes.fk_report_card_exam_id = report_card_exams.id'
            )
            ->where('report_card_exams.fk_branch_id', $branchId)
            ->where('report_card_exams.session_id', (int) $exam['session_id'])
            ->where('report_card_exams.exam_type', $groupId)
            ->where('report_card_exams.id !=', $examId)
            ->where_in('report_card_exam_classes.class_id', $classIds)
            ->where_in('report_card_exams.status', ['configured', 'ready', 'published', 'locked'])
            ->order_by('report_card_exams.exam_date_start', 'ASC')
            ->order_by('report_card_exams.exam_name', 'ASC')
            ->get()
            ->result_array();

        $result = [];
        foreach ($rows as $row) {
            $sourceExamId = (int) $row['id'];
            $result[] = [
                'id' => $sourceExamId,
                'exam_name' => (string) $row['exam_name'],
                'exam_code' => (string) $row['exam_code'],
                'exam_type' => (string) $row['exam_type'],
                'status' => (string) $row['status'],
                'class_ids' => $this->ci->ReportCardExamClassModel->classIdsForExam($sourceExamId)
            ];
        }

        return $result;
    }

    /**
     * @return array<string,array<int,array{source_exam_id:int,exam_name:string,exam_code:string,full_marks:float,weightage:float,sort_order:int}>>
     */
    public function getGroupMapping(int $examId, int $branchId): array
    {
        $this->ci->reportcardexamservice->requireExam($examId, $branchId);

        $rows = $this->ci->ReportCardExamGroupMappingModel->listForExam($examId);
        if ($rows === []) {
            return [];
        }

        $sourceExamIds = array_map(static fn (array $row): int => (int) $row['fk_source_exam_id'], $rows);
        $namesById = $this->sourceExamNamesById($sourceExamIds);

        $result = [];
        foreach ($rows as $row) {
            $groupId = (string) $row['group_id'];
            $sourceExamId = (int) $row['fk_source_exam_id'];

            $result[$groupId] ??= [];
            $result[$groupId][] = [
                'source_exam_id' => $sourceExamId,
                'exam_name' => $namesById[$sourceExamId]['exam_name'] ?? '',
                'exam_code' => $namesById[$sourceExamId]['exam_code'] ?? '',
                'full_marks' => (float) $row['full_marks'],
                'weightage' => (float) $row['weightage'],
                'sort_order' => (int) $row['sort_order']
            ];
        }

        return $result;
    }

    /**
     * @param array<string,array<int,array{source_exam_id:int,full_marks?:float,weightage?:float}>> $groupsToSources
     *        group_id => list of {source_exam_id, full_marks?, weightage?}. A group key mapped to an
     *        empty array clears that group's mapping. Omitting a group entirely leaves its existing
     *        mapping untouched.
     * @return array<string,mixed> the saved mapping (same shape as getGroupMapping())
     */
    public function saveGroupMapping(int $examId, int $branchId, array $groupsToSources): array
    {
        $exam = $this->ci->reportcardexamservice->requireExam($examId, $branchId);
        $this->ci->reportcardexamservice->ensureEditable($exam);

        $existingByGroup = $this->getGroupMapping($examId, $branchId);
        $rowsByGroup = [];
        foreach ($existingByGroup as $groupId => $entries) {
            $rowsByGroup[$groupId] = array_map(static fn (array $entry): array => [
                'group_id' => $groupId,
                'source_exam_id' => $entry['source_exam_id'],
                'full_marks' => $entry['full_marks'],
                'weightage' => $entry['weightage'],
                'sort_order' => $entry['sort_order']
            ], $entries);
        }

        foreach ($groupsToSources as $groupId => $sources) {
            $groupId = (string) $groupId;
            $this->ci->reportcardexamvalidationservice->ensureGroupAllowedForExamType((string) $exam['exam_type'], $groupId);

            $available = $this->availableSourceExams($examId, $branchId, $groupId);
            $availableById = [];
            foreach ($available as $candidate) {
                $availableById[$candidate['id']] = $candidate;
            }

            $rows = [];
            $seen = [];
            $sortOrder = 0;
            foreach ((array) $sources as $source) {
                $sourceExamId = (int) ($source['source_exam_id'] ?? 0);

                if (isset($seen[$sourceExamId])) {
                    throw new InvalidArgumentException(sprintf(
                        'Source exam %d was selected more than once for group "%s".',
                        $sourceExamId,
                        $groupId
                    ));
                }
                $seen[$sourceExamId] = true;

                if (!isset($availableById[$sourceExamId])) {
                    throw new InvalidArgumentException(sprintf(
                        'Exam %d is not a valid source for group "%s" on exam %d '
                        . '(must be the same branch/session, share a class, be %s-classified, and not a draft).',
                        $sourceExamId,
                        $groupId,
                        $examId,
                        $groupId
                    ));
                }

                $fullMarks = isset($source['full_marks']) && is_numeric($source['full_marks'])
                    ? (float) $source['full_marks']
                    : $this->defaultFullMarks($sourceExamId);

                $rows[] = [
                    'group_id' => $groupId,
                    'source_exam_id' => $sourceExamId,
                    'full_marks' => $fullMarks,
                    'weightage' => isset($source['weightage']) && is_numeric($source['weightage']) ? (float) $source['weightage'] : 0.0,
                    'sort_order' => $sortOrder++
                ];
            }

            $rowsByGroup[$groupId] = $rows;
        }

        $allRows = [];
        foreach ($rowsByGroup as $rows) {
            foreach ($rows as $row) {
                $allRows[] = $row;
            }
        }

        $this->db->trans_start();
        $this->db->trans_strict(false);

        $this->ci->ReportCardExamGroupMappingModel->replaceForExam($examId, $allRows);

        $this->db->trans_complete();

        if ($this->db->trans_status() === false) {
            throw new RuntimeException('Unable to save report card group mapping.');
        }

        return $this->getGroupMapping($examId, $branchId);
    }

    /**
     * Convenience default for a mapping row's full_marks when the caller
     * doesn't supply one: the sum of the source exam's own active
     * components' full_marks - an editable starting point, not an
     * enforced value (the mapping row owns its own number once saved).
     */
    private function defaultFullMarks(int $sourceExamId): float
    {
        $total = 0.0;
        foreach ($this->ci->ReportCardExamComponentModel->listForExam($sourceExamId) as $component) {
            if (($component['status'] ?? 'active') === 'active') {
                $total += (float) $component['full_marks'];
            }
        }

        return $total;
    }

    /**
     * @param array<int,int> $sourceExamIds
     * @return array<int,array{exam_name:string,exam_code:string}>
     */
    private function sourceExamNamesById(array $sourceExamIds): array
    {
        if ($sourceExamIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('id, exam_name, exam_code')
            ->from('report_card_exams')
            ->where_in('id', array_unique($sourceExamIds))
            ->get()
            ->result_array();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['id']] = [
                'exam_name' => (string) $row['exam_name'],
                'exam_code' => (string) $row['exam_code']
            ];
        }

        return $result;
    }
}
