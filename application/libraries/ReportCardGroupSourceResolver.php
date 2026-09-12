<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Bridges report_card_exam_group_mapping (Report Card Exam Management
 * module) into the frozen Report Card Generation engine
 * (ReportCardDataService::buildTable()). Where a report_card_exams row
 * has group-mapping rows for a given master-template group, this
 * synthesizes one "marks"-type column per selected source exam (in place
 * of that group's static template columns) and resolves each column's
 * raw value as that source exam's own aggregated obtained marks for the
 * subject in question (via ReportCardMarksEntryService::aggregateSubjectMarks()).
 *
 * A group with no mapping rows is untouched by this class -
 * ReportCardDataService falls back to today's single-exam,
 * report_card_column_sources-based path for it, so an exam that never
 * configured group mapping renders exactly as it always has.
 */
class ReportCardGroupSourceResolver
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
        $this->ci->load->library('reportcard/ReportCardMarksEntryService');
    }

    /**
     * @return array<int,string> distinct group_ids this report-card exam has at least one mapping row for.
     */
    public function mappedGroupIds(int $reportCardExamId): array
    {
        return $this->ci->ReportCardExamGroupMappingModel->groupIdsForExam($reportCardExamId);
    }

    /**
     * One synthetic "marks"-type column definition per source exam mapped
     * to this group, in configured sort order. Column ids are deterministic
     * (grp_{groupId}_src_{sourceExamId}) so rawMarksFor() can key its
     * results the same way.
     *
     * @return array<int,array{id:string,title:string,type:string,groupId:string,fullMarks:float,weightage:float,decimals:int}>
     */
    public function syntheticColumnsFor(int $reportCardExamId, string $groupId): array
    {
        $rows = $this->mappingRowsWithSourceInfo($reportCardExamId, $groupId);

        return array_map(static function (array $row): array {
            $title = $row['exam_code'] !== '' ? $row['exam_code'] : $row['exam_name'];

            return [
                'id' => self::columnId($row['group_id'], (int) $row['fk_source_exam_id']),
                'title' => $title,
                'type' => 'marks',
                'groupId' => $row['group_id'],
                'fullMarks' => (float) $row['full_marks'],
                'weightage' => (float) $row['weightage'],
                'decimals' => 0
            ];
        }, $rows);
    }

    /**
     * @return array<string,float> synthetic column_id => this source exam's aggregated obtained marks
     *         for this subject/student. A source exam with no active components/marks for the subject
     *         contributes 0.0 (ReportCardMarksEntryService::aggregateSubjectMarks()'s own no-op result),
     *         not an error - a report card should still render with the rest of the group intact.
     */
    public function rawMarksFor(
        int $reportCardExamId,
        string $groupId,
        int $branchId,
        int $classId,
        int $subjectId,
        int $studentId
    ): array {
        $rows = $this->mappingRowsWithSourceInfo($reportCardExamId, $groupId);

        $values = [];
        foreach ($rows as $row) {
            $sourceExamId = (int) $row['fk_source_exam_id'];
            $aggregate = $this->ci->reportcardmarksentryservice->aggregateSubjectMarks(
                $branchId,
                $sourceExamId,
                $classId,
                $subjectId,
                $studentId
            );

            $values[self::columnId($groupId, $sourceExamId)] = $aggregate['obtained'];
        }

        return $values;
    }

    private static function columnId(string $groupId, int $sourceExamId): string
    {
        return sprintf('grp_%s_src_%d', $groupId, $sourceExamId);
    }

    /**
     * @return array<int,array{group_id:string,fk_source_exam_id:int,full_marks:float,weightage:float,exam_name:string,exam_code:string}>
     */
    private function mappingRowsWithSourceInfo(int $reportCardExamId, string $groupId): array
    {
        return $this->db
            ->select('report_card_exam_group_mapping.group_id, report_card_exam_group_mapping.fk_source_exam_id, '
                . 'report_card_exam_group_mapping.full_marks, report_card_exam_group_mapping.weightage, '
                . 'report_card_exams.exam_name, report_card_exams.exam_code')
            ->from('report_card_exam_group_mapping')
            ->join('report_card_exams', 'report_card_exams.id = report_card_exam_group_mapping.fk_source_exam_id')
            ->where('report_card_exam_group_mapping.fk_report_card_exam_id', $reportCardExamId)
            ->where('report_card_exam_group_mapping.group_id', $groupId)
            ->order_by('report_card_exam_group_mapping.sort_order', 'ASC')
            ->order_by('report_card_exam_group_mapping.id', 'ASC')
            ->get()
            ->result_array();
    }
}
