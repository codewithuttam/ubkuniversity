<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Resolves which real exam_type_marks row/field feeds each "marks"-type
 * column in a template's tableConfigs entry. temp_json has no field
 * linking a column (e.g. "CT-1") to a real tenant exam_id/raw field - the
 * top-level examColumns[] array is a disconnected leftover from the
 * template-designer tool - so report_card_column_sources supplies that
 * missing link, populated once per template.
 */
class ReportCardColumnSourceResolver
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
    }

    /**
     * @param array<int,string> $markColumnIds every "marks"-type column id declared by the tableConfig
     * @return array<string,array{fk_exam_id:int,raw_field:string}> column_id => source
     * @throws InvalidArgumentException when a declared column has no mapping row
     */
    public function resolveSources(int $templateId, string $tableConfigKey, array $markColumnIds): array
    {
        if ($markColumnIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('column_id, fk_exam_id, raw_field')
            ->from('report_card_column_sources')
            ->where('fk_template_id', $templateId)
            ->where('table_config_key', $tableConfigKey)
            ->where_in('column_id', $markColumnIds)
            ->get()
            ->result_array();

        $sources = [];
        foreach ($rows as $row) {
            $sources[(string) $row['column_id']] = [
                'fk_exam_id' => (int) $row['fk_exam_id'],
                'raw_field' => (string) $row['raw_field']
            ];
        }

        $missing = array_diff($markColumnIds, array_keys($sources));

        if ($missing !== []) {
            throw new InvalidArgumentException(sprintf(
                'No report_card_column_sources mapping for template %d, table "%s", column(s): %s.',
                $templateId,
                $tableConfigKey,
                implode(', ', $missing)
            ));
        }

        return $sources;
    }

    /**
     * @param array<string,array{fk_exam_id:int,raw_field:string}> $sources from resolveSources()
     * @return array<string,float> column_id => raw obtained marks for this student/subject
     */
    public function fetchRawMarks(int $studentId, int $subjectId, array $sources): array
    {
        $values = [];

        foreach ($sources as $columnId => $source) {
            $row = $this->db
                ->select($source['raw_field'])
                ->from('exam_type_marks')
                ->where('fk_exam_id', $source['fk_exam_id'])
                ->where('student_id', $studentId)
                ->where('subject_id', $subjectId)
                ->limit(1)
                ->get()
                ->row_array();

            $values[$columnId] = $row !== null ? (float) $row[$source['raw_field']] : 0.0;
        }

        return $values;
    }
}
