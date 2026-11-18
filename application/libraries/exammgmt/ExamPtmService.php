<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Parent-teacher meeting record for a report card: the meeting dates are
 * set once per reportable exam, then a YES/NO is entered per student.
 * Printed through {{ptm.*}} / a dataListTable bound to "ptm".
 */
class ExamPtmService
{
    private const MAX_MEETINGS = 12;

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->library('reportcard/LegacyExamRepository');
        $this->ci->load->library('exammgmt/ExamTreeService');
        $this->ci->load->model('exammgmt/ExamMgmtPtmModel', 'ExamMgmtPtmModel');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function meetings(int $examId, int $branchId): array
    {
        $this->ci->examtreeservice->requireExam($examId, $branchId);

        return $this->ci->ExamMgmtPtmModel->meetingsForExam($examId, $branchId);
    }

    /**
     * Replaces the exam's meeting list. Rows with an "id" keep their
     * attendance; omitted meetings are deleted with theirs.
     *
     * @param array<int,array<string,mixed>> $rows each {id?, meeting_date (Y-m-d), title?}
     * @return array<int,array<string,mixed>>
     */
    public function saveMeetings(int $examId, int $branchId, array $rows): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);
        $this->assertNotLocked($exam);

        if (count($rows) > self::MAX_MEETINGS) {
            throw new InvalidArgumentException(sprintf('A report card can list at most %d meetings.', self::MAX_MEETINGS));
        }

        $existing = array_column($this->ci->ExamMgmtPtmModel->meetingsForExam($examId, $branchId), 'id');
        $clean = [];

        foreach (array_values($rows) as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException(sprintf('Meeting %d must be an object.', $index + 1));
            }

            $date = trim((string) ($row['meeting_date'] ?? ''));
            $parsed = DateTime::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException(sprintf('Meeting %d: meeting_date must be a date in YYYY-MM-DD format.', $index + 1));
            }

            $title = trim((string) ($row['title'] ?? ''));
            if (mb_strlen($title) > 100) {
                throw new InvalidArgumentException(sprintf('Meeting %d: title cannot be longer than 100 characters.', $index + 1));
            }

            $id = isset($row['id']) && $row['id'] !== '' && $row['id'] !== null ? (int) $row['id'] : null;
            if ($id !== null && !in_array($id, $existing, true)) {
                throw new InvalidArgumentException(sprintf('Meeting %d does not belong to this exam.', $id));
            }

            $clean[] = ['id' => $id, 'meeting_date' => $date, 'title' => $title === '' ? null : $title];
        }

        $db = $this->ci->db;
        $db->trans_start();
        $this->ci->ExamMgmtPtmModel->syncMeetings($examId, $branchId, $clean);
        $db->trans_complete();

        if ($db->trans_status() === false) {
            throw new RuntimeException('Meetings could not be saved.');
        }

        return $this->ci->ExamMgmtPtmModel->meetingsForExam($examId, $branchId);
    }

    /**
     * @return array{exam:array<string,mixed>,meetings:array<int,array<string,mixed>>,students:array<int,array<string,mixed>>}
     */
    public function entryStructure(int $examId, int $branchId, int $sectionId = 0): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);
        $meetings = $this->ci->ExamMgmtPtmModel->meetingsForExam($examId, $branchId);

        $roster = $this->ci->legacyexamrepository->classSectionRoster($branchId, (int) $exam['class_id'], $sectionId, (int) $exam['session_id']);
        $studentIds = array_map(static fn (array $s): int => (int) $s['id'], $roster);
        $attendance = $this->ci->ExamMgmtPtmModel->attendance(array_column($meetings, 'id'), $studentIds);

        $students = array_map(static function (array $student) use ($meetings, $attendance): array {
            $entered = [];
            foreach ($meetings as $meeting) {
                $entered[] = [
                    'meeting_id' => $meeting['id'],
                    'attended' => $attendance[(int) $student['id']][$meeting['id']] ?? null
                ];
            }

            return $student + ['attendance' => $entered];
        }, $roster);

        return [
            'exam' => ['id' => (int) $exam['id'], 'name' => $exam['name'], 'code' => $exam['code'], 'status' => $exam['status']],
            'meetings' => $meetings,
            'students' => $students
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows each {student_id, attendance:[{meeting_id, attended: true|false|null}]}
     *                                         - null clears that entry
     * @return array{saved_students:int,saved_entries:int}
     */
    public function bulkSave(int $examId, int $branchId, array $rows, int $sectionId = 0): array
    {
        $exam = $this->ci->examtreeservice->requireExam($examId, $branchId);
        $this->assertNotLocked($exam);

        $meetingIds = array_column($this->ci->ExamMgmtPtmModel->meetingsForExam($examId, $branchId), 'id');
        $writes = [];

        foreach ($rows as $row) {
            $studentId = (int) ($row['student_id'] ?? 0);
            if (!$this->ci->legacyexamrepository->studentInClassSection($branchId, $studentId, (int) $exam['class_id'], $sectionId, (int) $exam['session_id'])) {
                throw new InvalidArgumentException(sprintf('Student %d is not an active student of this exam\'s class.', $studentId));
            }

            foreach ((array) ($row['attendance'] ?? []) as $entry) {
                $meetingId = (int) ($entry['meeting_id'] ?? 0);
                if (!in_array($meetingId, $meetingIds, true)) {
                    throw new InvalidArgumentException(sprintf('Meeting %d does not belong to this exam.', $meetingId));
                }

                $attended = $entry['attended'] ?? null;
                if ($attended !== null && !is_bool($attended) && !in_array($attended, [0, 1, '0', '1'], true)) {
                    throw new InvalidArgumentException(sprintf('Student %d: attended must be true, false or null.', $studentId));
                }

                $writes[] = [$meetingId, $studentId, $attended === null ? null : (bool) $attended];
            }
        }

        $db = $this->ci->db;
        $db->trans_start();
        foreach ($writes as [$meetingId, $studentId, $attended]) {
            if ($attended === null) {
                $this->ci->ExamMgmtPtmModel->clearAttendance($meetingId, $studentId);
            } else {
                $this->ci->ExamMgmtPtmModel->upsertAttendance($meetingId, $studentId, $attended);
            }
        }
        $db->trans_complete();

        if ($db->trans_status() === false) {
            throw new RuntimeException('Meeting attendance could not be saved.');
        }

        return ['saved_students' => count(array_unique(array_column($rows, 'student_id'))), 'saved_entries' => count($writes)];
    }

    /**
     * @param array<string,mixed> $exam
     */
    private function assertNotLocked(array $exam): void
    {
        if ($exam['status'] === 'locked') {
            throw new InvalidArgumentException(sprintf('Exam "%s" is locked - the meeting record can no longer be changed.', $exam['name']));
        }
    }
}
