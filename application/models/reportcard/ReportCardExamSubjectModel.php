<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over report_card_exam_subjects and
 * report_card_exam_subject_components. The two are owned together
 * because a subject's component rows have no meaning without their
 * parent subject row.
 */
class ReportCardExamSubjectModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @param array<int,array{subject_id:int,is_applicable:bool}> $subjects
     */
    public function saveSubjects(int $examId, int $classId, array $subjects): void
    {
        $existing = $this->listSubjects($examId, $classId);
        $existingBySubject = [];
        foreach ($existing as $row) {
            $existingBySubject[(int) $row['subject_id']] = true;
        }

        foreach ($subjects as $subject) {
            $subjectId = (int) $subject['subject_id'];
            $row = [
                'fk_report_card_exam_id' => $examId,
                'class_id' => $classId,
                'subject_id' => $subjectId,
                'is_applicable' => !empty($subject['is_applicable']) ? 1 : 0
            ];

            if (isset($existingBySubject[$subjectId])) {
                unset($row['fk_report_card_exam_id'], $row['class_id'], $row['subject_id']);
                $this->db->update('report_card_exam_subjects', $row, [
                    'fk_report_card_exam_id' => $examId,
                    'class_id' => $classId,
                    'subject_id' => $subjectId
                ]);
                continue;
            }

            $this->db->insert('report_card_exam_subjects', $row);
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listSubjects(int $examId, int $classId): array
    {
        return $this->db
            ->select('report_card_exam_subjects.subject_id, report_card_exam_subjects.is_applicable, subjects.name as subject_name')
            ->from('report_card_exam_subjects')
            ->join('subjects', 'subjects.id = report_card_exam_subjects.subject_id', 'left')
            ->where('report_card_exam_subjects.fk_report_card_exam_id', $examId)
            ->where('report_card_exam_subjects.class_id', $classId)
            ->order_by('subjects.name', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * @return array<int,int> subject ids marked applicable for this class
     */
    public function applicableSubjectIds(int $examId, int $classId): array
    {
        $rows = $this->db
            ->select('subject_id')
            ->from('report_card_exam_subjects')
            ->where('fk_report_card_exam_id', $examId)
            ->where('class_id', $classId)
            ->where('is_applicable', 1)
            ->get()
            ->result_array();

        return array_map(static fn (array $row): int => (int) $row['subject_id'], $rows);
    }

    /**
     * Replaces every subject-component row for one (exam, class, subject)
     * with the given set - simpler and safer than diffing individual
     * rows for a config table this small.
     *
     * @param array<int,array{component_id:int,full_marks:float,weightage:float,pass_marks:?float}> $components
     */
    public function replaceSubjectComponents(int $examId, int $classId, int $subjectId, array $components): void
    {
        $this->db->delete('report_card_exam_subject_components', [
            'fk_report_card_exam_id' => $examId,
            'class_id' => $classId,
            'subject_id' => $subjectId
        ]);

        foreach ($components as $component) {
            $this->db->insert('report_card_exam_subject_components', [
                'fk_report_card_exam_id' => $examId,
                'class_id' => $classId,
                'subject_id' => $subjectId,
                'component_id' => (int) $component['component_id'],
                'full_marks' => (float) $component['full_marks'],
                'weightage' => (float) $component['weightage'],
                'pass_marks' => $component['pass_marks'] ?? null
            ]);
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function subjectComponents(int $examId, int $classId, int $subjectId): array
    {
        return $this->db
            ->select(
                'report_card_exam_subject_components.component_id, report_card_exam_subject_components.full_marks, '
                . 'report_card_exam_subject_components.weightage, report_card_exam_subject_components.pass_marks, '
                . 'report_card_exam_components.name as component_name, report_card_exam_components.raw_field'
            )
            ->from('report_card_exam_subject_components')
            ->join(
                'report_card_exam_components',
                'report_card_exam_components.id = report_card_exam_subject_components.component_id',
                'left'
            )
            ->where('report_card_exam_subject_components.fk_report_card_exam_id', $examId)
            ->where('report_card_exam_subject_components.class_id', $classId)
            ->where('report_card_exam_subject_components.subject_id', $subjectId)
            ->get()
            ->result_array();
    }

    /**
     * True when every applicable subject for this class has at least one
     * subject-component row configured - part of the "configured" status
     * auto-check.
     */
    public function everyApplicableSubjectHasComponents(int $examId, int $classId): bool
    {
        $applicable = $this->applicableSubjectIds($examId, $classId);

        if ($applicable === []) {
            return false;
        }

        foreach ($applicable as $subjectId) {
            if ($this->subjectComponents($examId, $classId, $subjectId) === []) {
                return false;
            }
        }

        return true;
    }
}
