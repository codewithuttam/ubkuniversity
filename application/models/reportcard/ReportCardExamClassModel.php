<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over report_card_exam_classes.
 */
class ReportCardExamClassModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @param array<int,int> $classIds
     */
    public function attach(int $examId, array $classIds): void
    {
        $existing = $this->classIdsForExam($examId);

        foreach ($classIds as $classId) {
            $classId = (int) $classId;

            if (in_array($classId, $existing, true)) {
                continue;
            }

            $this->db->insert('report_card_exam_classes', [
                'fk_report_card_exam_id' => $examId,
                'class_id' => $classId
            ]);
        }
    }

    public function detach(int $examId, int $classId): bool
    {
        $this->db->delete('report_card_exam_classes', [
            'fk_report_card_exam_id' => $examId,
            'class_id' => $classId
        ]);

        return $this->db->affected_rows() > 0;
    }

    public function setResolvedTemplate(int $examId, int $classId, ?int $templateId): void
    {
        $this->db->update(
            'report_card_exam_classes',
            ['fk_template_id' => $templateId],
            ['fk_report_card_exam_id' => $examId, 'class_id' => $classId]
        );
    }

    /**
     * @return array<int,int>
     */
    public function classIdsForExam(int $examId): array
    {
        $rows = $this->db
            ->select('class_id')
            ->from('report_card_exam_classes')
            ->where('fk_report_card_exam_id', $examId)
            ->get()
            ->result_array();

        return array_map(static fn (array $row): int => (int) $row['class_id'], $rows);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForExam(int $examId): array
    {
        return $this->db
            ->select('report_card_exam_classes.class_id, report_card_exam_classes.fk_template_id, classes.class as class_name')
            ->from('report_card_exam_classes')
            ->join('classes', 'classes.id = report_card_exam_classes.class_id', 'left')
            ->where('report_card_exam_classes.fk_report_card_exam_id', $examId)
            ->order_by('classes.class', 'ASC')
            ->get()
            ->result_array();
    }

    public function classAttached(int $examId, int $classId): bool
    {
        return $this->db
            ->from('report_card_exam_classes')
            ->where('fk_report_card_exam_id', $examId)
            ->where('class_id', $classId)
            ->get()
            ->num_rows() > 0;
    }
}
