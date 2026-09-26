<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read-only attendance totals for report cards (attendance_mode = auto),
 * counted from the daily register (student_attendences) that the
 * attendance module already maintains.
 *
 * working days  distinct dates, other than holidays, on which the
 *               student's class+section had attendance taken in the period
 * days present  the student's own marks in the period: a half day counts
 *               0.5, absent and holiday count 0, every other type (present,
 *               late, late with excuse, early leave) counts 1
 *
 * Types are recognised by attendence_type.short_type (H, HD, A) rather
 * than by id, so a tenant whose type ids differ still counts correctly.
 */
class ExamMgmtAttendanceModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array{start_date:string,end_date:string}|null
     */
    public function sessionDates(int $branchId, int $sessionId): ?array
    {
        $row = $this->db
            ->select('start_date, end_date')
            ->from('academy_years')
            ->where('id', $sessionId)
            ->where('fk_branchID', $branchId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ? ['start_date' => (string) $row['start_date'], 'end_date' => (string) $row['end_date']] : null;
    }

    /**
     * @param array<int,int> $studentIds
     * @return array<int,array{present:float,working:int}> studentId => totals (students with no class-section row in the session are left out)
     */
    public function totals(int $branchId, int $sessionId, array $studentIds, string $from, string $to): array
    {
        if ($studentIds === []) {
            return [];
        }

        [$holiday, $halfDay, $absent] = $this->typeIds();

        $placement = $this->db
            ->select('student_id, class_id, section_id')
            ->from('student_session')
            ->where('session_id', $sessionId)
            ->where_in('student_id', $studentIds)
            ->where('current_status', 'Active')
            ->get()
            ->result_array();

        if ($placement === []) {
            return [];
        }

        $classIds = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['class_id'], $placement)));

        $this->db
            ->select('ss.class_id, ss.section_id, COUNT(DISTINCT sa.date) AS working', false)
            ->from('student_attendences sa')
            ->join('student_session ss', 'ss.id = sa.student_session_id')
            ->where('sa.fk_branchID', $branchId)
            ->where('ss.session_id', $sessionId)
            ->where_in('ss.class_id', $classIds)
            ->where('sa.date >=', $from)
            ->where('sa.date <=', $to);
        if ($holiday !== []) {
            $this->db->where_not_in('sa.attendence_type_id', $holiday);
        }
        $working = [];
        foreach ($this->db->group_by(['ss.class_id', 'ss.section_id'])->get()->result_array() as $row) {
            $working[(int) $row['class_id'] . ':' . (int) $row['section_id']] = (int) $row['working'];
        }

        $zero = array_merge($holiday, $absent);
        $presentExpr = 'SUM(CASE'
            . ($zero !== [] ? ' WHEN sa.attendence_type_id IN (' . implode(',', $zero) . ') THEN 0' : '')
            . ($halfDay !== [] ? ' WHEN sa.attendence_type_id IN (' . implode(',', $halfDay) . ') THEN 0.5' : '')
            . ' WHEN sa.attendence_type_id IS NULL THEN 0 ELSE 1 END) AS present';

        $present = [];
        $rows = $this->db
            ->select('ss.student_id, ' . $presentExpr, false)
            ->from('student_attendences sa')
            ->join('student_session ss', 'ss.id = sa.student_session_id')
            ->where('sa.fk_branchID', $branchId)
            ->where('ss.session_id', $sessionId)
            ->where_in('ss.student_id', $studentIds)
            ->where('sa.date >=', $from)
            ->where('sa.date <=', $to)
            ->group_by('ss.student_id')
            ->get()
            ->result_array();
        foreach ($rows as $row) {
            $present[(int) $row['student_id']] = (float) $row['present'];
        }

        $totals = [];
        foreach ($placement as $row) {
            $studentId = (int) $row['student_id'];
            $totals[$studentId] = [
                'present' => $present[$studentId] ?? 0.0,
                'working' => $working[(int) $row['class_id'] . ':' . (int) $row['section_id']] ?? 0
            ];
        }

        return $totals;
    }

    /**
     * @return array{0:array<int,int>,1:array<int,int>,2:array<int,int>} holiday, half-day and absent type ids
     */
    private function typeIds(): array
    {
        $byShort = ['H' => [], 'HD' => [], 'A' => []];
        foreach ($this->db->select('id, short_type')->from('attendence_type')->get()->result_array() as $row) {
            $short = strtoupper(trim((string) $row['short_type']));
            if (isset($byShort[$short])) {
                $byShort[$short][] = (int) $row['id'];
            }
        }

        return [$byShort['H'], $byShort['HD'], $byShort['A']];
    }
}
