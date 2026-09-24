<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_marks - scholastic marks entry, unified
 * across both exam types (see exammgmt_module.sql's note on this
 * table for the component_id NULL = flat-mark convention).
 */
class MarksModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Upserts one student's one mark (component_id may be null for a
     * flat subject mark). Keyed on (exam, subject, student, component)
     * - component_id NULL is matched with a real IS NULL check since
     * MySQL's unique-key semantics would otherwise let duplicate NULL
     * rows accumulate.
     */
    public function upsert(
        int $examId,
        int $subjectId,
        ?int $componentId,
        int $studentId,
        ?float $marksValue,
        string $status = 'present'
    ): void {
        $this->db
            ->where('fk_exam_id', $examId)
            ->where('subject_id', $subjectId)
            ->where('student_id', $studentId);

        if ($componentId === null) {
            $this->db->where('component_id IS NULL', null, false);
        } else {
            $this->db->where('component_id', $componentId);
        }

        $existing = $this->db->select('id')->from('exammgmt_marks')->limit(1)->get()->row_array();

        if ($existing !== null) {
            $this->db->where('id', $existing['id'])->update('exammgmt_marks', [
                'marks_value' => $marksValue,
                'status' => $status
            ]);

            return;
        }

        $this->db->insert('exammgmt_marks', [
            'fk_exam_id' => $examId,
            'subject_id' => $subjectId,
            'component_id' => $componentId,
            'student_id' => $studentId,
            'marks_value' => $marksValue,
            'status' => $status
        ]);
    }

    /**
     * @return array<int,array<string,mixed>> every mark row for one exam+subject+student (one row if flat, one per component otherwise)
     */
    public function listForExamSubjectStudent(int $examId, int $subjectId, int $studentId): array
    {
        return $this->db
            ->select('id, component_id, marks_value, status')
            ->from('exammgmt_marks')
            ->where('fk_exam_id', $examId)
            ->where('subject_id', $subjectId)
            ->where('student_id', $studentId)
            ->get()
            ->result_array();
    }

    /**
     * @param array<int,int> $studentIds
     * @return array<int,array<string,mixed>> every mark row for one exam+subject across the given students
     */
    public function listForExamSubjectStudents(int $examId, int $subjectId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        return $this->db
            ->select('id, student_id, component_id, marks_value, status')
            ->from('exammgmt_marks')
            ->where('fk_exam_id', $examId)
            ->where('subject_id', $subjectId)
            ->where_in('student_id', $studentIds)
            ->get()
            ->result_array();
    }
}
