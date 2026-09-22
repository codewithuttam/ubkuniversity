<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_marks. One row per (component, student),
 * guaranteed by the table's UNIQUE key, so writes are a single atomic
 * INSERT ... ON DUPLICATE KEY UPDATE - no select-then-insert race.
 */
class ExamMgmtMarksModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function upsert(int $componentId, int $studentId, ?float $marksValue, string $status, ?string $enteredBy): void
    {
        $this->db->query(
            'INSERT INTO exammgmt_marks (fk_component_id, student_id, marks_value, status, entered_by) '
            . 'VALUES (?, ?, ?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE marks_value = VALUES(marks_value), status = VALUES(status), entered_by = VALUES(entered_by)',
            [$componentId, $studentId, $marksValue, $status, $enteredBy]
        );
    }

    /**
     * @param array<int,int> $componentIds
     * @param array<int,int>|null $studentIds null = every student
     * @return array<int,array<int,array{value:?float,status:string}>> studentId => componentId => mark
     */
    public function forComponents(array $componentIds, ?array $studentIds = null): array
    {
        if ($componentIds === [] || ($studentIds !== null && $studentIds === [])) {
            return [];
        }

        $this->db->select('fk_component_id, student_id, marks_value, status')->from('exammgmt_marks')->where_in('fk_component_id', $componentIds);

        if ($studentIds !== null) {
            $this->db->where_in('student_id', $studentIds);
        }

        $marks = [];
        foreach ($this->db->get()->result_array() as $row) {
            $marks[(int) $row['student_id']][(int) $row['fk_component_id']] = [
                'value' => $row['marks_value'] !== null ? (float) $row['marks_value'] : null,
                'status' => (string) $row['status']
            ];
        }

        return $marks;
    }

    /**
     * @param array<int,int> $componentIds
     */
    public function anyForComponents(array $componentIds): bool
    {
        if ($componentIds === []) {
            return false;
        }

        return $this->db->from('exammgmt_marks')->where_in('fk_component_id', $componentIds)->count_all_results() > 0;
    }

    /**
     * How many students have a mark row per component - readiness uses this
     * to report "marks missing for N of M students".
     *
     * @param array<int,int> $componentIds
     * @param array<int,int> $studentIds
     * @return array<int,int> componentId => filled count
     */
    public function filledCounts(array $componentIds, array $studentIds): array
    {
        if ($componentIds === [] || $studentIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('fk_component_id, COUNT(*) AS filled', false)
            ->from('exammgmt_marks')
            ->where_in('fk_component_id', $componentIds)
            ->where_in('student_id', $studentIds)
            ->where('(marks_value IS NOT NULL OR status <> \'present\')', null, false)
            ->group_by('fk_component_id')
            ->get()
            ->result_array();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['fk_component_id']] = (int) $row['filled'];
        }

        return $counts;
    }
}
