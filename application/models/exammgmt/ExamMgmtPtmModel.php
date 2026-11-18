<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin CRUD over exammgmt_ptm_meetings / exammgmt_ptm_attendance - the
 * "Record of Parent Teachers Meeting" box. Meetings belong to the exam
 * node a report is generated for, the same ownership as remarks.
 */
class ExamMgmtPtmModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<int,array{id:int,meeting_date:string,title:?string,sort_order:int}>
     */
    public function meetingsForExam(int $examId, int $branchId): array
    {
        $rows = $this->db
            ->select('id, meeting_date, title, sort_order')
            ->from('exammgmt_ptm_meetings')
            ->where('fk_exam_id', $examId)
            ->where('fk_branch_id', $branchId)
            ->order_by('sort_order', 'ASC')
            ->order_by('meeting_date', 'ASC')
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'meeting_date' => (string) $row['meeting_date'],
            'title' => $row['title'] !== null ? (string) $row['title'] : null,
            'sort_order' => (int) $row['sort_order']
        ], $rows);
    }

    /**
     * Rows with an "id" are updated in place (keeping their attendance),
     * rows without one are inserted, omitted meetings are deleted along
     * with their attendance (FK cascade).
     *
     * @param array<int,array{id?:int,meeting_date:string,title:?string}> $rows
     */
    public function syncMeetings(int $examId, int $branchId, array $rows): void
    {
        $existing = array_column($this->meetingsForExam($examId, $branchId), 'id');
        $keep = [];

        foreach (array_values($rows) as $index => $row) {
            $data = [
                'meeting_date' => $row['meeting_date'],
                'title' => $row['title'],
                'sort_order' => $index
            ];

            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $this->db->where('id', $id)->where('fk_exam_id', $examId)->update('exammgmt_ptm_meetings', $data);
                $keep[] = $id;
                continue;
            }

            $this->db->insert('exammgmt_ptm_meetings', $data + ['fk_branch_id' => $branchId, 'fk_exam_id' => $examId]);
            $keep[] = (int) $this->db->insert_id();
        }

        $remove = array_values(array_diff($existing, $keep));
        if ($remove !== []) {
            $this->db->where('fk_exam_id', $examId)->where_in('id', $remove)->delete('exammgmt_ptm_meetings');
        }
    }

    /**
     * @param array<int,int> $meetingIds
     * @param array<int,int> $studentIds
     * @return array<int,array<int,bool>> studentId => meetingId => attended
     */
    public function attendance(array $meetingIds, array $studentIds): array
    {
        if ($meetingIds === [] || $studentIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('fk_meeting_id, student_id, attended')
            ->from('exammgmt_ptm_attendance')
            ->where_in('fk_meeting_id', $meetingIds)
            ->where_in('student_id', $studentIds)
            ->get()
            ->result_array();

        $byStudent = [];
        foreach ($rows as $row) {
            $byStudent[(int) $row['student_id']][(int) $row['fk_meeting_id']] = (bool) $row['attended'];
        }

        return $byStudent;
    }

    public function upsertAttendance(int $meetingId, int $studentId, bool $attended): void
    {
        $this->db->query(
            'INSERT INTO exammgmt_ptm_attendance (fk_meeting_id, student_id, attended) VALUES (?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE attended = VALUES(attended)',
            [$meetingId, $studentId, $attended ? 1 : 0]
        );
    }

    public function clearAttendance(int $meetingId, int $studentId): void
    {
        $this->db->where('fk_meeting_id', $meetingId)->where('student_id', $studentId)->delete('exammgmt_ptm_attendance');
    }
}
