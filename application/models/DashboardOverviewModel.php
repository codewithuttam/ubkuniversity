<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

/**
 * Read-only aggregates behind Dashboard::overview(). Every section is built
 * from COUNT/SUM queries (no row fetching) so the full snapshot stays cheap
 * enough to rebuild whenever the Redis copy expires.
 *
 * Sections for modules that are migrated per tenant (hostel, certificates,
 * ...) check table_exists() first and come back with 'enabled' => false
 * instead of failing the whole dashboard.
 */
class DashboardOverviewModel extends CI_Model
{
    private const ATT_PRESENT  = 1;
    private const ATT_LATE     = 3;
    private const ATT_ABSENT   = 4;
    private const ATT_HOLIDAY  = 5;
    private const ATT_HALF_DAY = 6;
    private const ROLE_TEACHER = 3;

    private string $today;
    private string $monthStart;
    private string $weekEnd;

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
        $this->today      = date('Y-m-d');
        $this->monthStart = date('Y-m-01');
        $this->weekEnd    = date('Y-m-d', strtotime('+7 days'));
    }

    public function students(int $branchID, int $sessionId): array
    {
        $row = $this->db->query(
            "SELECT COUNT(*) AS total,
                    SUM(s.gender = 'Male') AS male,
                    SUM(s.gender = 'Female') AS female,
                    SUM(s.gender = 'Other') AS other,
                    SUM(s.admission_date BETWEEN ? AND ?) AS new_this_month
             FROM students s
             JOIN student_session ss ON ss.student_id = s.id
             WHERE s.created_by = ? AND ss.session_id = ? AND s.is_active = 'yes'",
            array($this->monthStart, $this->today, $branchID, $sessionId)
        )->row_array();

        $classWise = $this->db->query(
            "SELECT c.id AS class_id, c.class, COUNT(*) AS students
             FROM students s
             JOIN student_session ss ON ss.student_id = s.id
             JOIN classes c ON c.id = ss.class_id
             WHERE s.created_by = ? AND ss.session_id = ? AND s.is_active = 'yes'
             GROUP BY c.id, c.class
             ORDER BY c.id",
            array($branchID, $sessionId)
        )->result_array();

        return array(
            'total'          => (int) $row['total'],
            'new_this_month' => (int) $row['new_this_month'],
            'gender'         => array(
                'male'   => (int) $row['male'],
                'female' => (int) $row['female'],
                'other'  => (int) $row['other'],
            ),
            'class_wise'     => array_map(static function ($r) {
                return array('class_id' => (int) $r['class_id'], 'class' => $r['class'], 'students' => (int) $r['students']);
            }, $classWise),
        );
    }

    public function staff(int $branchID): array
    {
        $sql = "SELECT COUNT(*) AS total,
                       SUM(fk_roleid = ?) AS teachers,
                       SUM(gender = 'Male') AS male,
                       SUM(gender = 'Female') AS female
                FROM staff
                WHERE fk_branchID = ? AND status = 'Active'";
        $binds = array(self::ROLE_TEACHER, $branchID);
        // Same exclusion DashboardModel::gettotalstaff() applies, so the
        // staff total matches the one shown by Dashboard::index().
        if ($branchID === 37) {
            $sql .= ' AND fk_roleid != 18';
        }
        $row = $this->db->query($sql, $binds)->row_array();

        return array(
            'total'     => (int) $row['total'],
            'teachers'  => (int) $row['teachers'],
            'non_teaching' => (int) $row['total'] - (int) $row['teachers'],
            'gender'    => array('male' => (int) $row['male'], 'female' => (int) $row['female']),
        );
    }

    public function studentAttendanceToday(int $branchID, int $sessionId, int $totalStudents): array
    {
        $rows = $this->db->query(
            "SELECT sa.attendence_type_id AS type_id, COUNT(DISTINCT sa.student_session_id) AS total
             FROM student_attendences sa
             JOIN student_session ss ON ss.id = sa.student_session_id
             WHERE ss.fk_createdby = ? AND ss.session_id = ? AND sa.date = ?
             GROUP BY sa.attendence_type_id",
            array($branchID, $sessionId, $this->today)
        )->result_array();

        return $this->attendanceBreakdown($rows, $totalStudents);
    }

    public function staffAttendanceToday(int $branchID, int $totalStaff, int $totalTeachers): array
    {
        $rows = $this->db->query(
            "SELECT sa.staff_attendance_type_id AS type_id,
                    COUNT(DISTINCT sa.staff_id) AS total,
                    COUNT(DISTINCT CASE WHEN st.fk_roleid = ? THEN sa.staff_id END) AS teachers
             FROM staff_attendance sa
             JOIN staff st ON st.id = sa.staff_id
             WHERE st.fk_branchID = ? AND st.status = 'Active' AND sa.date = ?
             GROUP BY sa.staff_attendance_type_id",
            array(self::ROLE_TEACHER, $branchID, $this->today)
        )->result_array();

        $teacherRows = array_map(static function ($r) {
            return array('type_id' => $r['type_id'], 'total' => $r['teachers']);
        }, $rows);

        $staff = $this->attendanceBreakdown($rows, $totalStaff);
        $staff['on_leave'] = $this->staffOnLeaveToday($branchID);
        $staff['teachers'] = $this->attendanceBreakdown($teacherRows, $totalTeachers);

        return $staff;
    }

    public function finance(int $branchID): array
    {
        $income = $this->db->query(
            "SELECT COALESCE(SUM(CASE WHEN transaction_date = ? THEN transaction_amount END), 0) AS today,
                    COALESCE(SUM(transaction_amount), 0) AS month
             FROM transactions
             WHERE fk_branchID = ? AND trans_type = 'Credit' AND transaction_date BETWEEN ? AND ?",
            array($this->today, $branchID, $this->monthStart, $this->today)
        )->row_array();

        // Expenses are not branch-filtered, matching DashboardModel::getmonthlyexpense():
        // expense transactions are not reliably stamped with fk_branchID and each
        // tenant schema already holds a single branch.
        $expense = $this->db->query(
            "SELECT COALESCE(SUM(CASE WHEN t.transaction_date = ? THEN t.transaction_amount END), 0) AS today,
                    COALESCE(SUM(t.transaction_amount), 0) AS month
             FROM transactions t
             JOIN transaction_expense te ON te.fk_transaction_id = t.id
             WHERE t.trans_type = 'Debit' AND t.transaction_date BETWEEN ? AND ?",
            array($this->today, $this->monthStart, $this->today)
        )->row_array();

        return array(
            'today' => array(
                'income'  => (float) $income['today'],
                'expense' => (float) $expense['today'],
                'net'     => round((float) $income['today'] - (float) $expense['today'], 2),
            ),
            'month' => array(
                'income'  => (float) $income['month'],
                'expense' => (float) $expense['month'],
                'net'     => round((float) $income['month'] - (float) $expense['month'], 2),
            ),
            'trend' => $this->financeTrend($branchID, 6),
        );
    }

    public function fees(int $branchID, int $sessionId): array
    {
        $collection = $this->db->query(
            "SELECT COALESCE(SUM(CASE WHEN receipt_date = ? THEN receipt_amount END), 0) AS today_amount,
                    COUNT(CASE WHEN receipt_date = ? THEN 1 END) AS today_receipts,
                    COALESCE(SUM(receipt_amount), 0) AS month_amount,
                    COUNT(*) AS month_receipts,
                    COALESCE(SUM(fees_discount), 0) AS month_discount,
                    COALESCE(SUM(total_fine), 0) AS month_fine
             FROM fee_receipt
             WHERE fk_branchID = ? AND payment_status = 'paid' AND receipt_date BETWEEN ? AND ?",
            array($this->today, $this->today, $branchID, $this->monthStart, $this->today)
        )->row_array();

        $modes = $this->db->query(
            "SELECT payment_mode, COALESCE(SUM(receipt_amount), 0) AS amount, COUNT(*) AS receipts
             FROM fee_receipt
             WHERE fk_branchID = ? AND payment_status = 'paid' AND receipt_date BETWEEN ? AND ?
             GROUP BY payment_mode
             ORDER BY amount DESC",
            array($branchID, $this->monthStart, $this->today)
        )->result_array();

        $sessionTotal = $this->db->query(
            "SELECT COALESCE(SUM(receipt_amount), 0) AS amount
             FROM fee_receipt
             WHERE fk_branchID = ? AND academy_session_id = ? AND payment_status = 'paid'",
            array($branchID, $sessionId)
        )->row_array();

        $dues = $this->db->query(
            "SELECT COUNT(*) AS installments,
                    COUNT(DISTINCT e.fk_student_id) AS students,
                    COALESCE(SUM(e.amount - COALESCE(e.emi_discount, 0)), 0) AS amount,
                    COUNT(CASE WHEN e.emi_date < ? THEN 1 END) AS overdue_installments,
                    COALESCE(SUM(CASE WHEN e.emi_date < ? THEN e.amount - COALESCE(e.emi_discount, 0) END), 0) AS overdue_amount,
                    COUNT(CASE WHEN e.emi_date BETWEEN ? AND ? THEN 1 END) AS due_this_week
             FROM emi e
             JOIN students s ON s.id = e.fk_student_id
             WHERE s.created_by = ? AND s.is_active = 'yes' AND e.status IN ('due', 'part_payment')",
            array($this->today, $this->today, $this->today, $this->weekEnd, $branchID)
        )->row_array();

        return array(
            'collection' => array(
                'today'           => (float) $collection['today_amount'],
                'today_receipts'  => (int) $collection['today_receipts'],
                'month'           => (float) $collection['month_amount'],
                'month_receipts'  => (int) $collection['month_receipts'],
                'month_discount'  => (float) $collection['month_discount'],
                'month_fine'      => (float) $collection['month_fine'],
                'session'         => (float) $sessionTotal['amount'],
            ),
            'payment_modes' => array_map(static function ($r) {
                return array('mode' => $r['payment_mode'], 'amount' => (float) $r['amount'], 'receipts' => (int) $r['receipts']);
            }, $modes),
            'dues' => array(
                'students'             => (int) $dues['students'],
                'installments'         => (int) $dues['installments'],
                'amount'               => (float) $dues['amount'],
                'overdue_installments' => (int) $dues['overdue_installments'],
                'overdue_amount'       => (float) $dues['overdue_amount'],
                'due_this_week'        => (int) $dues['due_this_week'],
            ),
        );
    }

    public function academics(int $branchID, int $sessionId): array
    {
        $upcomingExams = $this->db->query(
            "SELECT id, name, start_date, end_date
             FROM exam_name
             WHERE fk_branchID = ? AND session_id = ? AND end_date >= ?
             ORDER BY start_date ASC
             LIMIT 5",
            array($branchID, $sessionId, $this->today)
        )->result_array();

        $examsToday = $this->db->query(
            "SELECT COUNT(*) AS total FROM exam_schedules
             WHERE session_id = ? AND date_of_exam = ? AND (is_active IS NULL OR is_active != 'no')",
            array($sessionId, $this->today)
        )->row_array();

        $homework = $this->db->query(
            "SELECT COUNT(CASE WHEN homework_date = ? THEN 1 END) AS assigned_today,
                    COUNT(CASE WHEN submit_date = ? THEN 1 END) AS due_today,
                    COUNT(CASE WHEN submit_date >= ? THEN 1 END) AS active
             FROM homework
             WHERE session_id = ? AND status = 'publish'",
            array($this->today, $this->today, $this->today, $sessionId)
        )->row_array();

        return array(
            'classes'  => (int) $this->db->where('fk_branchID', $branchID)->where('is_active', 'yes')->count_all_results('classes'),
            'exams'    => array(
                'scheduled_today' => (int) $examsToday['total'],
                'upcoming'        => $upcomingExams,
            ),
            'homework' => array(
                'assigned_today' => (int) $homework['assigned_today'],
                'due_today'      => (int) $homework['due_today'],
                'active'         => (int) $homework['active'],
            ),
        );
    }

    public function library(int $branchID): array
    {
        $books = $this->db->query(
            "SELECT COUNT(*) AS titles, COALESCE(SUM(total_qty), 0) AS copies, COALESCE(SUM(available_qty), 0) AS available
             FROM books WHERE fk_branchID = ? AND (is_active IS NULL OR is_active != 'no')",
            array($branchID)
        )->row_array();

        $issues = $this->db->query(
            "SELECT COUNT(CASE WHEN is_returned = 0 THEN 1 END) AS issued,
                    COUNT(CASE WHEN is_returned = 0 AND return_date < ? THEN 1 END) AS overdue,
                    COUNT(CASE WHEN issue_date = ? THEN 1 END) AS issued_today,
                    COUNT(CASE WHEN is_returned = 0 AND return_date = ? THEN 1 END) AS due_today
             FROM book_issues
             WHERE fk_branchID = ?",
            array($this->today, $this->today, $this->today, $branchID)
        )->row_array();

        return array(
            'titles'       => (int) $books['titles'],
            'copies'       => (int) $books['copies'],
            'available'    => (int) $books['available'],
            'issued'       => (int) $issues['issued'],
            'issued_today' => (int) $issues['issued_today'],
            'due_today'    => (int) $issues['due_today'],
            'overdue'      => (int) $issues['overdue'],
        );
    }

    public function communication(int $branchID, int $sessionId): array
    {
        $notices = $this->db->query(
            "SELECT id, title, publish_date, date FROM notices
             WHERE is_active = 'yes' AND publish_date <= ?
             ORDER BY publish_date DESC, id DESC
             LIMIT 5",
            array($this->today)
        )->result_array();

        $holidays = $this->db->query(
            "SELECT id, holiday_title, start_date, end_date FROM holidays
             WHERE session = ? AND end_date >= ?
             ORDER BY start_date ASC
             LIMIT 5",
            array($sessionId, $this->today)
        )->result_array();

        $branchNotifications = $this->db->query(
            "SELECT COUNT(*) AS total FROM branch_notification
             WHERE (fk_branchID = ? OR notify_to = 'all') AND status = 'active'",
            array($branchID)
        )->row_array();

        $isHolidayToday = false;
        foreach ($holidays as $holiday) {
            if ($holiday['start_date'] <= $this->today && $holiday['end_date'] >= $this->today) {
                $isHolidayToday = true;
                break;
            }
        }

        return array(
            'is_holiday_today'     => $isHolidayToday,
            'latest_notices'       => $notices,
            'upcoming_holidays'    => $holidays,
            'branch_notifications' => (int) $branchNotifications['total'],
        );
    }

    public function frontOffice(int $branchID): array
    {
        $enquiry = $this->db->query(
            "SELECT COUNT(CASE WHEN date = ? THEN 1 END) AS today,
                    COUNT(CASE WHEN date BETWEEN ? AND ? THEN 1 END) AS month,
                    COUNT(CASE WHEN follow_up_date = ? THEN 1 END) AS follow_up_today
             FROM enquiry WHERE fk_branchID = ?",
            array($this->today, $this->monthStart, $this->today, $this->today, $branchID)
        )->row_array();

        $visitors = $this->db->query(
            "SELECT COUNT(CASE WHEN date = ? THEN 1 END) AS today, COUNT(*) AS month
             FROM visitors_book WHERE fk_branchID = ? AND date BETWEEN ? AND ?",
            array($this->today, $branchID, $this->monthStart, $this->today)
        )->row_array();

        $complaints = $this->db->query(
            "SELECT COUNT(*) AS month FROM complaint WHERE fk_branchID = ? AND date BETWEEN ? AND ?",
            array($branchID, $this->monthStart, $this->today)
        )->row_array();

        $leads = $this->db->query(
            "SELECT COUNT(CASE WHEN created_at >= ? THEN 1 END) AS new_this_month,
                    COUNT(CASE WHEN Status IN ('new_record', 'Calling', 'interested', 'next_flowup', 'Pending') THEN 1 END) AS open,
                    COUNT(CASE WHEN Status = 'Admission_done' AND updated_at >= ? THEN 1 END) AS converted_this_month
             FROM student_leads WHERE fk_branchId = ?",
            array($this->monthStart, $this->monthStart, $branchID)
        )->row_array();

        return array(
            'enquiries'  => array(
                'today'           => (int) $enquiry['today'],
                'month'           => (int) $enquiry['month'],
                'follow_up_today' => (int) $enquiry['follow_up_today'],
            ),
            'visitors'   => array('today' => (int) $visitors['today'], 'month' => (int) $visitors['month']),
            'complaints' => array('month' => (int) $complaints['month']),
            'leads'      => array(
                'new_this_month'       => (int) $leads['new_this_month'],
                'open'                 => (int) $leads['open'],
                'converted_this_month' => (int) $leads['converted_this_month'],
            ),
        );
    }

    public function leaves(int $branchID): array
    {
        $row = $this->db->query(
            "SELECT COUNT(CASE WHEN status = 'pending' THEN 1 END) AS pending,
                    COUNT(CASE WHEN status = 'approved' AND leave_from <= ? AND leave_to >= ? THEN 1 END) AS on_leave_today,
                    COUNT(CASE WHEN status = 'approved' AND leave_from > ? AND leave_from <= ? THEN 1 END) AS upcoming_week
             FROM staff_leave_request WHERE fk_branchID = ?",
            array($this->today, $this->today, $this->today, $this->weekEnd, (string) $branchID)
        )->row_array();

        return array(
            'pending'        => (int) $row['pending'],
            'on_leave_today' => (int) $row['on_leave_today'],
            'upcoming_week'  => (int) $row['upcoming_week'],
        );
    }

    public function transport(int $branchID, int $sessionId): array
    {
        if (!$this->db->table_exists('vehicles') || !$this->db->table_exists('transport_route')) {
            return array('enabled' => false);
        }

        $students = $this->db->query(
            "SELECT COUNT(*) AS total FROM student_session ss
             JOIN students s ON s.id = ss.student_id
             WHERE s.created_by = ? AND ss.session_id = ? AND s.is_active = 'yes' AND ss.vehroute_id > 0",
            array($branchID, $sessionId)
        )->row_array();

        return array(
            'enabled'  => true,
            'vehicles' => (int) $this->db->where('fk_branchID', $branchID)->count_all_results('vehicles'),
            'routes'   => (int) $this->db->where('fk_branchID', $branchID)->where('is_active', 'yes')->count_all_results('transport_route'),
            'students' => (int) $students['total'],
        );
    }

    public function hostel(int $branchID): array
    {
        if (!$this->db->table_exists('hostels') || !$this->db->table_exists('hostel_beds')) {
            return array('enabled' => false);
        }

        $beds = $this->db->query(
            "SELECT COUNT(*) AS total,
                    SUM(status = 'occupied') AS occupied,
                    SUM(status = 'available') AS available,
                    SUM(status IN ('maintenance', 'blocked')) AS unavailable
             FROM hostel_beds WHERE fk_branchID = ?",
            array($branchID)
        )->row_array();

        $total = (int) $beds['total'];
        $occupied = (int) $beds['occupied'];
        $data = array(
            'enabled'       => true,
            'hostels'       => (int) $this->db->where('fk_branchID', $branchID)->where('status', 'active')->count_all_results('hostels'),
            'beds'          => array(
                'total'       => $total,
                'occupied'    => $occupied,
                'available'   => (int) $beds['available'],
                'unavailable' => (int) $beds['unavailable'],
            ),
            'occupancy_pct' => $total > 0 ? round($occupied * 100 / $total, 1) : 0,
        );

        if ($this->db->table_exists('hostel_leaves')) {
            $data['pending_leaves'] = (int) $this->db->where('fk_branchID', $branchID)->where('status', 'pending')->count_all_results('hostel_leaves');
        }
        if ($this->db->table_exists('hostel_complaints')) {
            $data['open_complaints'] = (int) $this->db->where('fk_branchID', $branchID)
                ->where_in('status', array('open', 'assigned', 'in_progress'))
                ->count_all_results('hostel_complaints');
        }

        return $data;
    }

    public function certificates(int $branchID): array
    {
        if (!$this->db->table_exists('certificate_requests')) {
            return array('enabled' => false);
        }

        $row = $this->db->query(
            "SELECT COUNT(CASE WHEN status = 'pending_approval' THEN 1 END) AS pending_approval,
                    COUNT(CASE WHEN status = 'approved' THEN 1 END) AS ready_to_issue,
                    COUNT(CASE WHEN status = 'issued' AND issued_at >= ? THEN 1 END) AS issued_this_month
             FROM certificate_requests WHERE fk_branchID = ?",
            array($this->monthStart . ' 00:00:00', $branchID)
        )->row_array();

        return array(
            'enabled'           => true,
            'pending_approval'  => (int) $row['pending_approval'],
            'ready_to_issue'    => (int) $row['ready_to_issue'],
            'issued_this_month' => (int) $row['issued_this_month'],
        );
    }

    public function birthdaysToday(int $branchID, int $sessionId): array
    {
        $students = $this->db->query(
            "SELECT s.id, CONCAT(s.firstname, ' ', COALESCE(s.lastname, '')) AS name, s.image, c.class, sec.section
             FROM students s
             JOIN student_session ss ON ss.student_id = s.id
             LEFT JOIN classes c ON c.id = ss.class_id
             LEFT JOIN sections sec ON sec.id = ss.section_id
             WHERE s.created_by = ? AND ss.session_id = ? AND s.is_active = 'yes'
               AND MONTH(s.dob) = ? AND DAY(s.dob) = ?
             ORDER BY s.firstname
             LIMIT 20",
            array($branchID, $sessionId, (int) date('m'), (int) date('d'))
        )->result_array();

        $staff = $this->db->query(
            "SELECT id, CONCAT(name, ' ', COALESCE(surname, '')) AS name, image, designation
             FROM staff
             WHERE fk_branchID = ? AND status = 'Active' AND MONTH(dob) = ? AND DAY(dob) = ?
             ORDER BY name
             LIMIT 20",
            array($branchID, (int) date('m'), (int) date('d'))
        )->result_array();

        return array(
            'students' => array_map(array($this, 'trimName'), $students),
            'staff'    => array_map(array($this, 'trimName'), $staff),
        );
    }

    /**
     * Income vs expense for the last $months calendar months (oldest first),
     * zero-filled so every month is present for the chart.
     */
    private function financeTrend(int $branchID, int $months): array
    {
        $from = date('Y-m-01', strtotime('-' . ($months - 1) . ' months', strtotime($this->monthStart)));

        $income = $this->db->query(
            "SELECT DATE_FORMAT(transaction_date, '%Y-%m') AS ym, SUM(transaction_amount) AS amount
             FROM transactions
             WHERE fk_branchID = ? AND trans_type = 'Credit' AND transaction_date BETWEEN ? AND ?
             GROUP BY ym",
            array($branchID, $from, $this->today)
        )->result_array();

        $expense = $this->db->query(
            "SELECT DATE_FORMAT(t.transaction_date, '%Y-%m') AS ym, SUM(t.transaction_amount) AS amount
             FROM transactions t
             JOIN transaction_expense te ON te.fk_transaction_id = t.id
             WHERE t.trans_type = 'Debit' AND t.transaction_date BETWEEN ? AND ?
             GROUP BY ym",
            array($from, $this->today)
        )->result_array();

        $incomeByMonth = array_column($income, 'amount', 'ym');
        $expenseByMonth = array_column($expense, 'amount', 'ym');

        $trend = array();
        for ($i = 0; $i < $months; $i++) {
            $ts = strtotime("+{$i} months", strtotime($from));
            $ym = date('Y-m', $ts);
            $trend[] = array(
                'month'   => $ym,
                'label'   => date('M Y', $ts),
                'income'  => (float) ($incomeByMonth[$ym] ?? 0),
                'expense' => (float) ($expenseByMonth[$ym] ?? 0),
            );
        }

        return $trend;
    }

    private function staffOnLeaveToday(int $branchID): int
    {
        $row = $this->db->query(
            "SELECT COUNT(DISTINCT staff_id) AS total FROM staff_leave_request
             WHERE fk_branchID = ? AND status = 'approved' AND leave_from <= ? AND leave_to >= ?",
            array((string) $branchID, $this->today, $this->today)
        )->row_array();

        return (int) $row['total'];
    }

    /**
     * @param array<int,array{type_id:mixed,total:mixed}> $rows
     */
    private function attendanceBreakdown(array $rows, int $total): array
    {
        $byType = array();
        foreach ($rows as $row) {
            $byType[(int) $row['type_id']] = (int) $row['total'];
        }

        $present = $byType[self::ATT_PRESENT] ?? 0;
        $late = $byType[self::ATT_LATE] ?? 0;
        $halfDay = $byType[self::ATT_HALF_DAY] ?? 0;
        $marked = array_sum($byType);
        // Late and half-day students are on campus, so they count towards the rate.
        $attended = $present + $late + $halfDay;

        return array(
            'total'          => $total,
            'marked'         => $marked,
            'not_marked'     => max(0, $total - $marked),
            'present'        => $present,
            'late'           => $late,
            'half_day'       => $halfDay,
            'absent'         => $byType[self::ATT_ABSENT] ?? 0,
            'holiday'        => $byType[self::ATT_HOLIDAY] ?? 0,
            'attendance_pct' => $marked > 0 ? round($attended * 100 / $marked, 1) : 0,
        );
    }

    private function trimName(array $row): array
    {
        $row['name'] = trim($row['name']);
        return $row;
    }
}
