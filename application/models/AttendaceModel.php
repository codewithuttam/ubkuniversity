<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class AttendaceModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
        $this->load->helper('Main_helper');
    }
    public function get_studenetAttendace($student_sessionid, $month_years)
    {
        $this->db->select('student_attendences.date');
        $this->db->where('student_session.session_id', $student_sessionid);
        $this->db->join('student_session', 'student_attendences.student_session_id = student_session.id');
        $this->db->where("DATE_FORMAT(date,'%Y-%m')", $month_years);
        $this->db->from('student_attendences');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function checkWeeklyOff($branchID, $currDay)
    {
        $this->db->select('weekly_off');
        $this->db->where('fk_branchId', $branchID);
        $this->db->from('settings');
        $query = $this->db->get();
        $data = $query->result_array();
        $weeklyoff = json_decode($data[0]['weekly_off']);
        if (in_array($currDay, $weeklyoff)) {
            return true;
        } else {
            return false;
        }
    }
    public function getTotalRowsofstudent($branchID, $section_id, $class_id, $session_id)
    {
        $this->db->distinct();
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->where('student_session.fk_createdby', $branchID);
        $this->db->where('student_session.section_id', $section_id);
        $this->db->where('student_session.session_id', $session_id);
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.Profile_status', 'Completed');
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }
    public function getTotalRowsofstaff($branchID, $role)
    {
        $this->db->distinct();
        $this->db->from('staff');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_roleid', $role);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }
    public function getTotalRowsofstudentbyBatch($branchID, $batchID)
    {
        $this->db->distinct();
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->where('student_session.fk_createdby', $branchID);
        $this->db->where('student_session.fk_batch_id', $batchID);

        $query = $this->db->get();
        $result = $query->num_rows();

        return $result;
    }
    public function fetchstudentTable($branchID, $offset, $perPage, $section_id, $class_id)
    {
        $this->db->select('students.id, students.firstname, students.lastname, students.roll_no,student_session.id as student_sessionID');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('student_session.section_id', $section_id);
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTotalRowsofstudentsforBatch($branchID, $offset, $perPage, $batchID)
    {
        $this->db->select('students.id, students.firstname, students.lastname, students.roll_no,student_session.id as student_sessionID');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->where('student_session.fk_batch_id', $batchID);
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getStudentAttendances($sessionID, $year, $month)
    {
        $this->db->select('date, attendence_type_id');
        $this->db->from('student_attendences');
        $this->db->where('student_session_id', $sessionID);
        $this->db->where('YEAR(date)', $year);
        $this->db->where('MONTH(date)', $month);
        $this->db->order_by('date', 'asc');
        $query = $this->db->get();
        $result = $query->result_array();
        $attendances = array();
        foreach ($result as $row) {
            $attendanceDate = $row['date'];
            $attendanceType = ($row['attendence_type_id'] == 1) ? 'present' : 'absent';

            $attendance = array(
                'date' => $attendanceDate,
                'type' => $attendanceType
            );
            $attendances[] = $attendance;
        }
        return $attendances;
    }
    public function fetchyeardropdown($branchID)
    {
        $this->db->select("YEAR(date) as year");
        $this->db->where('fk_branchID', $branchID);
        $this->db->from('student_attendences');
        $this->db->group_by("YEAR(date)");
        $query = $this->db->get();
        $result = $query->result_array();
        return $result;
    }
    public function fetchmonthdropdown($year, $branchID)
    {
        $this->db->distinct();
        $this->db->select("MONTH(date) as month_number");
        $this->db->where('fk_branchID', $branchID);
        $this->db->where("YEAR(date)", $year);
        $this->db->from('student_attendences');
        $this->db->order_by('month_number', 'asc');
        $query = $this->db->get();
        $result = $query->result_array();
        $months = [];
        foreach ($result as $row) {
            $monthNumber = $row['month_number'];
            $monthName = date("F", mktime(0, 0, 0, $monthNumber, 1));
            $months[] = array(
                'month_number' => $monthNumber,
                'month_name' => $monthName
            );
        }
        return $months;
    }
    public function getStudentyearlyAttendances($sessionID, $startDate, $endDate)
    {
        $this->db->select('student_session_id, date, attendence_type_id');
        $this->db->from('student_attendences');
        $this->db->where('student_session_id', $sessionID);
        $this->db->where('date >=', $startDate);
        $this->db->where('date <=', $endDate);
        $query = $this->db->get();
        $result = $query->result_array();
        $totalDays = 0;
        $presentDays = 0;
        $absentDays = 0;
        $halfDayDays = 0;
        foreach ($result as $attendance) {
            $totalDays++;
            switch ($attendance['attendence_type_id']) {
                case 1:
                    $presentDays++;
                    break;
                case 0:
                    $absentDays++;
                    break;
                case 2:
                    $halfDayDays++;
                    break;
            }
        }
        $percentageData = array(
            'total_days' => $totalDays,
            'present_days' => $presentDays,
            'absent_days' => $absentDays,
            'halfday_days' => $halfDayDays,
            'present_percentage' => ($totalDays > 0) ? ($presentDays / $totalDays) * 100 : 0,
            'absent_percentage' => ($totalDays > 0) ? ($absentDays / $totalDays) * 100 : 0,
            'halfday_percentage' => ($totalDays > 0) ? ($halfDayDays / $totalDays) * 100 : 0,
        );
        return $percentageData;
    }
    public function searchAttendenceClassSection($branchID, $date, $section_id, $class_id, $active_session)
    {

        $subquery = $this->db->select('student_session.id, student_session.student_id, IFnull(student_attendences.date, "") as date, student_attendences.remark, IFnull(student_attendences.intime, 0) as intime, IFnull(student_attendences.outtime, 0) as outtime,student_attendences.bus_in,student_attendences.bus_out, IFnull(student_attendences.id, 0) as attendence_id, student_attendences.attendence_type_id')
            ->from('student_session')
            ->join('student_attendences', 'student_attendences.student_session_id = student_session.id and student_attendences.date = ' . $this->db->escape($date), 'left')
            ->where('student_session.class_id', $class_id)
            ->where('student_session.session_id', $active_session)
            ->where('student_session.section_id', $section_id);
        $subquery = $this->db->get_compiled_select();
        $this->db->select('students.ec_no as ecno ,students.id,student_sessions.attendence_id, student_sessions.intime, student_sessions.outtime, student_sessions.bus_in, student_sessions.bus_out, student_sessions.remark, CONCAT(students.firstname, " ", students.lastname) as full_name, students.admission_no, student_sessions.date, students.roll_no, student_sessions.attendence_type_id, student_sessions.id as student_session_id')
            ->from('students')
            ->join("($subquery) as student_sessions", 'student_sessions.student_id = students.id', 'inner')
            ->where('students.created_by', $branchID)
            ->where('students.Profile_status', 'Completed')
            ->where('students.is_active', 'yes')
            ->where('DATE(students.admission_date) <=', DATE($date))
            ->order_by('students.firstname', 'ASC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function searchAttendenceByEcNo($branchID, $date, $ec_no, $active_session)
    {
        $subquery = $this->db->select('student_session.id, student_session.student_id, IFnull(student_attendences.date, "") as date, student_attendences.remark, IFnull(student_attendences.intime, 0) as intime, IFnull(student_attendences.outtime, 0) as outtime,student_attendences.bus_in,student_attendences.bus_out, IFnull(student_attendences.id, 0) as attendence_id, student_attendences.attendence_type_id')
            ->from('student_session')
            ->join('student_attendences', 'student_attendences.student_session_id = student_session.id and student_attendences.date = ' . $this->db->escape($date), 'left')
            ->where('student_session.session_id', $active_session);
        $subquery = $this->db->get_compiled_select();
        $this->db->select('students.ec_no as ecno ,students.id,student_sessions.attendence_id, student_sessions.intime, student_sessions.outtime, student_sessions.bus_in, student_sessions.bus_out, student_sessions.remark, CONCAT(students.firstname, " ", students.lastname) as full_name, students.admission_no, student_sessions.date, students.roll_no, student_sessions.attendence_type_id, student_sessions.id as student_session_id')
            ->from('students')
            ->join("($subquery) as student_sessions", 'student_sessions.student_id = students.id', 'inner')
            ->where('students.created_by', $branchID)
            ->where('students.ec_no', $ec_no)
            ->where('students.Profile_status', 'Completed')
            ->where('students.is_active', 'yes')
            ->where('DATE(students.admission_date) <=', DATE($date))
            ->order_by('students.firstname', 'ASC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function studentlist($branchID, $date, $class_id, $active_session)
    {
        $subquery = $this->db->select('student_session.id, student_session.student_id, IFnull(student_attendences.date, "") as date, student_attendences.remark, IFnull(student_attendences.intime, 0) as intime, IFnull(student_attendences.outtime, 0) as outtime, IFnull(student_attendences.id, 0) as attendence_id, student_attendences.attendence_type_id')
            ->from('student_session')
            ->join('student_attendences', 'student_attendences.student_session_id = student_session.id and student_attendences.date = ' . $this->db->escape($date), 'left')
            ->where('student_session.class_id', $class_id)
            ->where('student_session.session_id', $active_session);
        $subquery = $this->db->get_compiled_select();
        $this->db->select('students.ec_no as ecno ,students.id,student_sessions.attendence_id, student_sessions.intime, student_sessions.outtime, student_sessions.remark, CONCAT(students.firstname, " ", students.lastname) as full_name, students.admission_no, student_sessions.date, students.roll_no, student_sessions.attendence_type_id, student_sessions.id as student_session_id')
            ->from('students')
            ->join("($subquery) as student_sessions", 'student_sessions.student_id = students.id', 'inner')
            ->where('students.created_by', $branchID)
            ->where('students.Profile_status', 'Completed')
            ->where('DATE(students.admission_date) <=', DATE($date))
            ->order_by('students.roll_no', 'ASC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function searchStaffAttendencebyRole($branchID, $date, $role)
    {
        $query = $this->db->query("
            SELECT
                staff_attendance.staff_attendance_type_id as attendence_type_id,
                staff_attendance.intime,
                staff_attendance.outtime,
                staff_attendance.remark,
                CONCAT(staff.name, ' ', staff.surname) as full_name, 
                staff.fk_branchID,
                staff.employee_id,
                staff.contact_no,
                staff.email,
                IFnull(staff_attendance.date, 'xxx') as date,
                IFnull(staff_attendance.id, 0) as id,
                staff.id as staff_id,
                roles.name as role_name
            FROM
                staff
            LEFT JOIN
                staff_attendance
            ON
                staff.id = staff_attendance.staff_id
            AND
                staff_attendance.date = " . $this->db->escape($date) . "
            LEFT JOIN
                roles
            ON
                staff.fk_roleid = roles.id
            WHERE
                staff.fk_roleid = '" . $role . "'
            AND
                staff.is_active = 1
            AND
                staff.fk_branchID = '" . $branchID . "' AND
                staff.status = 'Active' AND staff.steps=3");
        return $query->result_array();
        
    }
    public function searchStaffAttendencebyRoleForMultiShift($branchID, $date, $role, $shift)
    {
        $this->db->select([
            'staff_attendance.staff_attendance_type_id AS attendence_type_id',
            'staff_attendance.intime',
            'staff_attendance.outtime',
            'staff_attendance.remark',
            "CONCAT(staff.name, ' ', staff.surname) AS full_name",
            'staff.fk_branchID',
            'staff.employee_id',
            'staff.contact_no',
            'staff.email',
            "IFnull(staff_attendance.date, 'xxx') AS date",
            "IFnull(staff_attendance.id, 0) AS id",
            'staff.id AS staff_id',
            'roles.name AS role_name'
        ]);

        $this->db->from('staff');
        $this->db->join('staff_attendance', 'staff.id = staff_attendance.staff_id AND staff_attendance.date = "' . $date . '" AND staff_attendance.shift_id = "' . $shift . '"', 'left');
        $this->db->join('roles', 'staff.fk_roleid = roles.id', 'left');
        $this->db->where('staff.fk_roleid', $role);
        $this->db->where('staff.is_active', 1);
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('FIND_IN_SET("' . $shift . '", staff.shift_id) >', 0);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function studentsessiondetails($student_session_id, $branchID)
    {
        $this->db->select("student_session.*,students.device_token,students.firstname,students.lastname,students.id as student_id,students.guardian_phone");
        $this->db->join('students', 'students.id = student_session.student_id');
        $this->db->where('student_session.id', $student_session_id);
        $this->db->where('student_session.fk_createdby', $branchID);
        $this->db->from('student_session');
        $this->db->group_by(['students.id', 'student_session.id']);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function studentAttendenceStatusupdate($data, $branchID)
    {
        $sessionID = $data['student_session_id'];
        $date = $data['date'];
        $this->db->select('*');
        $this->db->from('student_attendences');
        $this->db->where('student_session_id', $sessionID);
        $this->db->where('date', $date);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result === 0) {
            $this->db->insert('student_attendences', $data);
            return true;
        } else {
            $row = $query->row();
            $condition = array("id" =>  $row->id);
            $exitingAttendanceId = $row->attendence_type_id;
            if ($exitingAttendanceId == $data['attendence_type_id']) {
                return true;
            } else {
                if ($this->db->update('student_attendences', $data, $condition)) {
                    return true;
                } else {
                    return false;
                }
            }
        }
    }
    public function getHolidays($branchID, $startDate, $endDate)
    {
        $this->db->select('*');
        $this->db->where('created_by', $branchID);
        $this->db->where('start_date >=', $startDate);
        $this->db->where('end_date <=', $endDate);
        $this->db->from('holidays');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getTotalWorkingDays($startDate, $endDate, $offDays, $holidays)
    {
        $start = new DateTime($startDate);
        $end = new DateTime($endDate);
        $end->modify('+1 day');
        $interval = new DateInterval('P1D');
        $dateRange = new DatePeriod($start, $interval, $end);
        $offDays = array_map('strtolower', $offDays);
        $holidayDates = [];
        foreach ($holidays as $holiday) {
            $holidayStart = new DateTime($holiday['start_date']);
            $holidayEnd = new DateTime($holiday['end_date']);

            if ($holidayStart == $holidayEnd) {
                $holidayDates[] = $holidayStart->format('Y-m-d');
            } else {
                $holidayEnd->modify('+1 day');
                $holidayRange = new DatePeriod($holidayStart, $interval, $holidayEnd);
                foreach ($holidayRange as $holidayDate) {
                    $holidayDates[] = $holidayDate->format('Y-m-d');
                }
            }
        }
        $workingDays = 0;
        foreach ($dateRange as $date) {
            $dayOfWeek = strtolower($date->format('l'));
            $formattedDate = $date->format('Y-m-d');

            if (!in_array($dayOfWeek, $offDays) && !in_array($formattedDate, $holidayDates)) {
                $workingDays++;
            }
        }
        return $workingDays;
    }
    public function getTotalStudentAttendanceInAY($start_date, $end_date, $student_ID, $branchID)
    {
        $this->db->select('COUNT(sa.id) as attendance');
        $this->db->from('student_attendences sa');
        $this->db->join('student_session ss', 'ss.id = sa.student_session_id', 'left');
        $this->db->where('ss.student_id', $student_ID);
        $this->db->where('sa.fk_branchID', $branchID);
        $this->db->where('sa.date >=', $start_date);
        $this->db->where('sa.date <=', $end_date);
        $this->db->where('sa.attendence_type_id ', 1);
        $query = $this->db->get();
        $result = $query->result_array();
        return (int) $result[0]['attendance'];
    }
    public function studentSubjectAttendenceStatusupdate($data, $branchID)
    {
        $date = $data['date'];
        $this->db->select('*');
        $this->db->from('sub_wise_attendance');
        $this->db->where('subject_id', $data['subject_id']);
        $this->db->where('student_id', $data['student_id']);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('date', $date);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $row = $query->row();
            $condition = array("id" =>  $row->id);
            $this->db->update('sub_wise_attendance', $data, $condition);
            return true;
        } else {
            $this->db->insert('sub_wise_attendance', $data);
            return true;
        }
    }
    public function searchAttendenceByBatch($branchID, $offset, $perPage, $date, $batchID)
    {
        $this->db->select('student_sessions.attendence_id, student_sessions.intime, student_sessions.outtime, student_sessions.remark, CONCAT(students.firstname, " ", students.lastname) as full_name, students.admission_no, student_sessions.date, students.roll_no, student_sessions.attendence_type_id, student_sessions.id as student_session_id');
        $this->db->from('students');
        $this->db->join('(SELECT student_session.id, student_session.student_id, IFnull(student_attendences.date, "") as date, student_attendences.remark, IFnull(student_attendences.intime, 0) as intime, IFnull(student_attendences.outtime, 0) as outtime, IFnull(student_attendences.id, 0) as attendence_id, student_attendences.attendence_type_id FROM student_session LEFT JOIN student_attendences ON student_attendences.student_session_id = student_session.id and student_attendences.date = ' . $this->db->escape($date) . ' where student_session.fk_batch_id = ' . $batchID . ') as student_sessions', 'student_sessions.student_id = students.id and students.created_by = ' . $branchID, 'inner');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getTotalPresent($batchID, $section, $class, $month, $year, $branchID)
    {

        $this->db->select('student_attendences.id as attendence_id,student_attendences.intime,student_attendences.outtime,student_attendences.remark,students.firstname,student_attendences.date as attendanceDate,students.roll_no,students.lastname,student_attendences.student_session_id,student_attendences.attendence_type_id');
        if ($section != null || $class != null) {
            $this->db->where("student_session.class_id=" . $class . " and student_session.section_id=" . $section . " and students.created_by = $branchID and MONTH(student_attendences.date)=$month and YEAR(student_attendences.date)= $year and student_attendences.attendence_type_id = 1");
        }
        if ($batchID != null) {
            $this->db->where("student_session.fk_batch_id=" . $batchID . " and students.created_by = $branchID and MONTH(student_attendences.date)=$month and YEAR(student_attendences.date)= $year and student_attendences.attendence_type_id = 1");
        }
        $this->db->from('students');
        $this->db->join('student_session', 'students.id = student_session.student_id', 'inner');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id', 'left');

        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }
    public function searchAttendanceReport($user_type, $date, $admin_sessionid)
    {
        $query = $this->db->query("SELECT
        staff_attendance.staff_attendance_type_id as attendence_type_id,
        staff_attendance.intime,
        staff_attendance.outtime,
        staff_attendance_type.type as `att_type`,
        staff_attendance_type.key_value as `key`,
        staff_attendance.remark,
        CONCAT(staff.name, ' ', staff.surname) as full_name,
        staff.employee_id,
        staff.contact_no,
        staff.email,
        IFnull(staff_attendance.date, 'xxx') as date,
        IFnull(staff_attendance.id, 0) as attendence_id,
        staff.id as id
        FROM
            staff
        LEFT JOIN
            staff_attendance
        ON
            (staff.id = staff_attendance.staff_id)
        AND
            staff_attendance.date = " . $this->db->escape($date) . "
        LEFT JOIN
            staff_attendance_type
        ON
            staff_attendance_type.id = staff_attendance.staff_attendance_type_id
        WHERE
            staff.fk_roleid = '" . $user_type . "'
        AND
            staff.is_active = 1
        AND
        staff.fk_branchID = $admin_sessionid ");
        return $query->result_array();
    }

    public function getAllHolidays($month, $year, $admin_sessionid)
    {
        $this->db->select('*');
        $this->db->where("holidays.session = " . $this->db->escape($this->current_session) . " and holidays.created_by = $admin_sessionid and MONTH(holidays.start_date)=$month and YEAR(holidays.start_date)=$year");
        $this->db->from('holidays');
        $query = $this->db->get();
       return $query->result_array();
    }
    public function getTotalAbsent($batchID, $section, $class, $month, $year, $branchID)
    {
        $this->db->select('student_attendences.id as attendence_id,student_attendences.intime,student_attendences.outtime,student_attendences.remark,students.firstname,student_attendences.date as attendanceDate,students.roll_no,students.lastname,student_attendences.student_session_id,student_attendences.attendence_type_id');
        if ($section != null || $class != null) {
            $this->db->where("student_session.class_id=" . $class . " and student_session.section_id=" . $section . " and students.created_by = $branchID and MONTH(student_attendences.date)=$month and YEAR(student_attendences.date)=$year and student_attendences.attendence_type_id = 4");
        }
        $this->db->from('students');
        $this->db->join('student_session', 'students.id = student_session.student_id', 'inner');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id', 'left');
        $query = $this->db->get();
        return $query->num_rows();
    }

    public  function getSunday($startDt, $endDt, $weekNum)
    {
        $startDt = strtotime($startDt);
        $endDt = strtotime($endDt);
        $dateSun = array();
        do {
            if (date("w", $startDt) != $weekNum) {
                $startDt += (24 * 3600); // add 1 day
            }
        } while (date("w", $startDt) != $weekNum);
        while ($startDt <= $endDt) {
            $dateSun[] = date('Y-m-d', $startDt);
            $startDt += (7 * 24 * 3600); // add 7 days
        }
        return $dateSun;
    }
    public function searchAttendanceByMonth($section_id, $class_id, $attDate, $branchID, $student_session_id)
    {
        $this->db->select('student_attendences.attendence_type_id,student_attendences.date as attendance_date,students.id as Student_id,attendence_type.type,attendence_type.short_type,student_attendences.intime,student_attendences.outtime');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('attendence_type', 'attendence_type.id = student_attendences.attendence_type_id');
        $this->db->where('student_attendences.student_session_id', $student_session_id);
        $this->db->where('student_attendences.date', $attDate);
        if ($class_id != '') {
            $this->db->where('student_session.class_id', $class_id);
        }
        if ($section_id != '') {
            $this->db->where('student_session.section_id', $section_id);
        }
        $this->db->from('students');
        $query = $this->db->get();
        $rows = $query->num_rows();
        if ($rows > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function searchAttendanceByMonthOptimized($section_id, $class_id, $startDate, $endDate, $branchID)
    {
        $this->db->select('
        student_attendences.attendence_type_id,
        student_attendences.date as attendance_date,
        students.id as student_id,
        student_session.id as student_session_id,
        attendence_type.type,
        attendence_type.short_type,
        student_attendences.intime,
        student_attendences.outtime,
        students.firstname,
        students.lastname,
        students.roll_no
    ');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id');
        $this->db->join('attendence_type', 'attendence_type.id = student_attendences.attendence_type_id');
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('student_session.section_id', $section_id);
        $this->db->where('student_attendences.date >=', $startDate);
        $this->db->where('student_attendences.date <=', $endDate);
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_session.current_status', 'Active');
        $this->db->from('students');

        $query = $this->db->get();
        return $query->result_array();
    }
    public function searchStaffByMonth($staff_id, $branchID, $attDate)
    {
        $this->db->select('staff_attendance.staff_attendance_type_id as attendence_type_id,staff_attendance.date as attendance_date,staff_attendance.staff_id ,attendence_type.type,attendence_type.short_type,staff_attendance.intime,staff_attendance.outtime');
        $this->db->join('attendence_type', 'attendence_type.id = staff_attendance.staff_attendance_type_id');
        $this->db->where('staff_attendance.fk_branchID', $branchID);
        $this->db->where('staff_attendance.staff_id', $staff_id);
        $this->db->where('staff_attendance.date', $attDate);
        $this->db->from('staff_attendance');
        $query = $this->db->get();
        $rows = $query->num_rows();
        if ($rows > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function get($id = null)
    {
        $this->db->select()->from('attendence_type');
        if ($id != null) {
            $this->db->where('id', $id);
        } else {
            $this->db->where('is_active', 'yes');
            $this->db->order_by('id');
        }
        $query = $this->db->get();
        if ($id != null) {
            return $query->row_array();
        } else {
            return $query->result_array();
        }
    }
    public function getstaffattendencetype($id = null)
    {
        $this->db->select()->from('attendence_type');
        if ($id != null) {
            $this->db->where('id', $id);
        } else {
            $this->db->where('is_active', 'yes');
            $this->db->order_by('id');
        }
        $query = $this->db->get();
        if ($id != null) {
            return $query->row_array();
        } else {
            return $query->result_array();
        }
    }
    public function fetch_by_id($user_id, $id, $table, $adminId)
    {
        $this->db->select('*');
        $this->db->where($id, $user_id);
        $this->db->where('fk_branchID', $adminId);
        $this->db->from($table);
        $query = $this->db->get();

        return $query->result_array();
    }
    public function fetch_all_table($adminId, $session)
    {
        $this->db->select('*');
        $this->db->from('holidays');
        $this->db->where('created_by', $adminId);
        $this->db->where('session', $session);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getmonthlyHolidayonluDate($adminId, $session, $year, $month)
    {
        $this->db->select('holiday_title, start_date, end_date');
        $this->db->from('holidays');
        $this->db->where('created_by', $adminId);
        $this->db->where('session', $session);
        $this->db->where('YEAR(start_date)', $year);
        $this->db->where('MONTH(start_date)', $month);

        $this->db->or_where('YEAR(end_date)', $year);
        $this->db->where('MONTH(end_date)', $month);

        $query = $this->db->get();
        $holidays = $query->result_array();

        $result = array();

        foreach ($holidays as $holiday) {
            $startDate = new DateTime($holiday['start_date']);
            $endDate = new DateTime($holiday['end_date']);
            if ($startDate->format('Y') == $year && $startDate->format('m') == $month) {
                $currentDate = clone $startDate;
                while ($currentDate <= $endDate) {
                    if ($currentDate->format('m') == $month) {
                        $result[] = $currentDate->format('Y-m-d');
                    }
                    $currentDate->modify('+1 day');
                }
            }
        }
        return $result;
    }
    public function getmonthlyHoliday($adminId, $session, $start_date, $end_date)
    {
        $this->db->select('holiday_title, start_date, end_date');
        $this->db->from('holidays');
        $this->db->where('created_by', $adminId);
        $this->db->where('session', $session);
        $this->db->group_start();
        $this->db->where('start_date <=', $end_date);
        $this->db->where('end_date >=', $start_date);
        $this->db->group_end();
        $query = $this->db->get();
        $holidays = $query->result_array();
        $result = array();
        foreach ($holidays as $holiday) {
            $startDate = new DateTime($holiday['start_date']);
            $endDate = new DateTime($holiday['end_date']);
            $rangeStartDate = new DateTime($start_date);
            $rangeEndDate = new DateTime($end_date);
            if ($startDate <= $rangeEndDate && $endDate >= $rangeStartDate) {
                $currentDate = clone $startDate;
                while ($currentDate <= $endDate) {
                    if ($currentDate >= $rangeStartDate && $currentDate <= $rangeEndDate) {
                        $result[] = array(
                            'title' => $holiday['holiday_title'],
                            'date' => $currentDate->format('Y-m-d')
                        );
                    }
                    $currentDate->modify('+1 day');
                }
            }
        }
        return $result;
    }
    public function fetch_monthly_holiday($branchID, $session)
    {
        $this->db->select('*');
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $session);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function fetchHoliday($session, $user_id, $id, $table, $branchID)
    {
        $this->db->select('ABS(DATEDIFF(start_date,end_date)) as totaldays');
        $this->db->where($id, $user_id);
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $session);
        $this->db->from($table);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function allStudentData($class, $section, $branchID, $session_id)
    {
        $this->db->select('students.id as studentId,students.roll_no, CONCAT(students.firstname , " " , students.lastname) as full_name');
        $this->db->join('student_session', 'students.id = student_session.student_id');
        $this->db->where("student_session.class_id", $class);
        $this->db->where("student_session.section_id", $section);
        $this->db->where("students.created_by", $branchID);
        $this->db->where("student_session.session_id", $session_id);
        $this->db->where("students.Profile_status", "Completed");
        $this->db->from('students');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function totalPresentData($studentId, $admin_sessionid)
    {

        $this->db->select('student_attendences.id as attendence_id,student_attendences.intime,student_attendences.outtime,student_attendences.remark,students.firstname,student_attendences.date as attendanceDate,students.roll_no,students.lastname,student_attendences.student_session_id,student_attendences.attendence_type_id');
        $this->db->where("student_session.student_id = $studentId");
        $this->db->where("student_attendences.attendence_type_id = 1");
        $this->db->from('students');
        $this->db->join('student_session', 'students.id = student_session.student_id', 'inner');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id', 'inner');
        $query = $this->db->get();
        return $query->num_rows();
    }
    public function totalAbsentData($studentId, $admin_sessionid)
    {
        $this->db->select('student_attendences.id as attendence_id,student_attendences.intime,student_attendences.outtime,student_attendences.remark,students.firstname,student_attendences.date as attendanceDate,students.roll_no,students.lastname,student_attendences.student_session_id,student_attendences.attendence_type_id');
        $this->db->where("student_session.student_id = $studentId and student_attendences.attendence_type_id = 4");
        $this->db->from('students');
        $this->db->join('student_session', 'students.id = student_session.student_id', 'inner');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id', 'inner');
        $query = $this->db->get();
        return $query->num_rows();
    }
    public function staffAttendenceStatusupdate($data, $branchID)
    {
        $staff_id = $data['staff_id'];
        $date = $data['date'];
        $this->db->select('*');
        $this->db->from('staff_attendance');
        $this->db->where('staff_id', $staff_id);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('date', $date);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $row = $query->row();
            $condition = array("id" =>  $row->id);
            return $this->db->update('staff_attendance', $data, $condition);
        } else {
            $this->db->insert('staff_attendance', $data);
            return true;
        }
    }
    public function staffAttendenceStatusupdateForMultiShift($data, $branchID)
    {
        $staff_id = $data['staff_id'];
        $date = $data['date'];
        $shift_id = $data['shift_id'];
        $this->db->select('*');
        $this->db->from('staff_attendance');
        $this->db->where('staff_id', $staff_id);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('shift_id', $shift_id);
        $this->db->where('date', $date);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $row = $query->row();
            $condition = array("id" =>  $row->id);
            $this->db->update('staff_attendance', $data, $condition);
            return true;
        } else {
            $this->db->insert('staff_attendance', $data);
            return true;
        }
    }
    public function studentData($student_id)
    {
        $this->db->select('students.id as studentId,students.roll_no,students.firstname,students.lastname,student_session.id as student_session_id, classes.class as class_name,sections.section as section');
        $this->db->from('students');
        $this->db->join('student_session', 'students.id = student_session.student_id', 'inner');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where("students.id = $student_id");
        $query = $this->db->get();
        $rows = $query->num_rows();
        if ($rows > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getStudentByClassSection($classId, $section_id, $branchID, $session_id)
    {
        $this->db->select('students.id as student_id,CONCAT(students.firstname, " ", students.lastname) as full_name ,student_session.id as student_session_id,students.roll_no');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        if ($section_id != '') {
            $this->db->join('sections', 'sections.id = student_session.section_id');
        }
        $this->db->where('classes.id', $classId);
        $this->db->where('sections.id', $section_id);
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_session.session_id', $session_id);
        $this->db->where('student_session.current_status', 'Active');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function totalAttendenceByMonth($studentId, $branchID, $date, $end_date, $session_id)
    {
        $this->db->select('DATE_FORMAT(student_attendences.date, "%Y-%m") AS month,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 1 THEN 1 END) as total_present,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 4 THEN 1 END) as total_absent,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 3 THEN 1 END) as total_late,
        ');
        $this->db->from('students');
        $this->db->join('student_session', 'students.id = student_session.student_id', 'inner');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id', 'inner');
        $this->db->where("students.id = $studentId");
        $this->db->where('student_attendences.date >=', $date);
        $this->db->where('student_attendences.date <=', $end_date);
        $this->db->group_by('month');
        $this->db->order_by('month');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function totalPresentDataofstudent($studentId, $branchID, $date, $end_date, $session_id)
    {
        $this->db->select('
            COUNT(CASE WHEN student_attendences.attendence_type_id = 1 THEN 1 END) as total_present,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 4 THEN 1 END) as total_absent,
        ');
        $this->db->from('students');
        $this->db->join('student_session', 'students.id = student_session.student_id', 'inner');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id', 'inner');
        $this->db->where("students.id = $studentId");
        $this->db->where('student_attendences.date >=', $date);
        $this->db->where('student_attendences.date <=', $end_date);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function totalholidayofMonths($branchID, $session_id, $start_date, $end_date)
    {
        $this->db->select('start_date, end_date');
        $this->db->from('holidays');
        $this->db->where("session", $session_id);
        $this->db->where("created_by", $branchID);
        $query = $this->db->get();
        $holidays = $query->result_array();
        $monthlyData = array();
        foreach ($holidays as $holiday) {
            $startDate = new DateTime($holiday['start_date']);
            $endDate = new DateTime($holiday['end_date']);

            while ($startDate <= $endDate) {
                $monthKey = $startDate->format('Y-m');
                if (!isset($monthlyData[$monthKey])) {
                    $monthlyData[$monthKey] = 0;
                }
                $monthlyData[$monthKey]++;
                $startDate->modify('+1 day');
            }
        }
        $startDate = new DateTime($start_date);
        $endDate = new DateTime($end_date);
        $allMonths = array();
        while ($startDate <= $endDate) {
            $allMonths[] = $startDate->format('Y-m');
            $startDate->modify('+1 month');
        }
        $result = array();
        foreach ($allMonths as $month) {
            $holidayCount = isset($monthlyData[$month]) ? $monthlyData[$month] : 0;
            $result[] = array(
                'month' => $month,
                'holiday' => $holidayCount,
            );
        }
        return $result;
    }
    public function sunday($date)
    {
        $timestamp = strtotime($date);
        if (date('w', $timestamp) == 0) {
            return "yes";
        } else {
            return "no";
        }
    }
    public function holiday($date, $session, $branchID)
    {
        $this->db->select('start_date,end_date');
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $session);
        $query = $this->db->get();
        $data = $query->result_array();
        foreach ($data as $holidays) {
            $start = new DateTime($holidays['start_date']);
            $end = new DateTime($holidays['end_date']);
            $checkDate = new DateTime($date);

            if ($checkDate >= $start && $checkDate <= $end) {
                return "yes";
            }
        }
    }
    public function holidayForErp($date, $session, $branchID)
    {
        $this->db->select('start_date,end_date,holiday_title,holiday_description');
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $session);
        $query = $this->db->get();
        $data = $query->result_array();
        foreach ($data as $holidays) {
            $start = new DateTime($holidays['start_date']);
            $end = new DateTime($holidays['end_date']);
            $checkDate = new DateTime($date);
            if ($checkDate >= $start && $checkDate <= $end) {
                return array('holiday' => true, 'title' => $holidays['holiday_title'], 'holiday_description' => $holidays['holiday_description']);
            }
        }
    }

    public function studentAttendenceDetails(int $student_ID)
    {
        $this->db->select('student_attendences.*,CONCAT(students.firstname, " ", students.lastname) as full_name, students.admission_no, student_sessions.date, students.roll_no');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id', 'inner');
        $this->db->where('students.id', $student_ID);
        $query = $this->db->get();
        return  $query->num_rows();
    }
    public function getTotalPresentAbsent($month, $year, $branchID, $student_session_id, $attendance_type)
    {
        $years_months = "$year-$month";
        $this->db->select('count(student_attendences.attendence_type_id) as total');
        $this->db->from('student_attendences');
        if ($student_session_id != '') {
            $this->db->where('student_attendences.student_session_id', $student_session_id);
        }
        $this->db->where('student_attendences.attendence_type_id', $attendance_type);
        $this->db->where("DATE_FORMAT(date,'%Y-%m')", $years_months);
        $this->db->group_by('attendence_type_id');
        $query = $this->db->get();
        $rows = $query->num_rows();
        if ($rows > 0) {
            $data = $query->result_array();
            return $data[0]['total'];
        } else {
            return 0;
        }
    }
    public function getTotalPresentAbsentforMonthlyreport($start_date, $end_date, $branchID, $student_session_id, $attendance_type)
    {
        $this->db->select('count(student_attendences.attendence_type_id) as total');
        $this->db->from('student_attendences');
        if ($student_session_id != '') {
            $this->db->where('student_attendences.student_session_id', $student_session_id);
        }
        $this->db->where('student_attendences.attendence_type_id', $attendance_type);
        $this->db->where("date >=", $start_date);
        $this->db->where("date <=", $end_date);
        $this->db->group_by('attendence_type_id');
        $query = $this->db->get();
        $rows = $query->num_rows();
        if ($rows > 0) {
            $data = $query->result_array();
            return $data[0]['total'];
        } else {
            return 0;
        }
    }
    public function getTotalStaffPresentAbsent($month, $year, $branchID, $staff_id, $attendance_type)
    {
        $years_months = "$year-$month";
        $this->db->select('count(staff_attendance.staff_attendance_type_id) as total');
        $this->db->from('staff_attendance');
        if ($staff_id != '') {
            $this->db->where('staff_attendance.staff_id', $staff_id);
        }
        $this->db->where('staff_attendance.staff_attendance_type_id', $attendance_type);
        $this->db->where("DATE_FORMAT(staff_attendance.date,'%Y-%m')", $years_months);
        $this->db->group_by('staff_attendance_type_id');
        $query = $this->db->get();
        $rows = $query->num_rows();
        if ($rows > 0) {
            $data = $query->result_array();
            return $data[0]['total'];
        } else {
            return 0;
        }
    }

    public function addAttendenceforTopic($data, $branchID, $status)
    {
        $staff_id = $data['staff_id'];
        $topic_timetable_id = $data['topic_timetable_id'];
        $this->db->select('*');
        $this->db->from('subject_staff_attendence');
        $this->db->where('staff_id', $staff_id);
        $this->db->where('topic_timetable_id', $topic_timetable_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $row = $query->row();
            $condition = array("id" =>  $row->id);
            if ($this->db->update('subject_staff_attendence', $data, $condition)) {
                $this->db->update('topic_timetable', array("status" => $status), array("id" => $topic_timetable_id));
                return true;
            } else {
                return false;
            }
        } else {
            $this->db->insert('subject_staff_attendence', $data);
            return true;
        }
    }
    public function getstudentAttendencecount($attendance_date, $student_session_ID, $branchID)
    {
        $this->db->select("*");
        $this->db->from('student_attendences');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_session_id', $student_session_ID);
        $this->db->where('date', $attendance_date);
        $this->db->where_in('attendence_type_id', array('1', '3'));
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }
    public function getstaffAttendence($attendance_date, $student_session_ID, $branchID)
    {
        $this->db->select("*");
        $this->db->from('student_attendences');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_session_id', $student_session_ID);
        $this->db->where('date', $attendance_date);
        $this->db->where_in('attendence_type_id', array('1', '3'));
        $this->db->order_by('id', 'DESC');;
        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }

    public function getstudentAbsentDate($branchID, $student_session_ID, $attendance_date)
    {
        $this->db->select("*");
        $this->db->from('student_attendences');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_session_id', $student_session_ID);
        $this->db->where('date', $attendance_date);
        $this->db->where_in('attendence_type_id', '4');
        $this->db->order_by('id', 'DESC');;
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function student_attendances_check($attendance_date, $student_session_ID, $branchID)
    {
        $this->db->select("attendence_type.type");
        $this->db->from('student_attendences');
        $this->db->join('attendence_type', 'attendence_type.id = student_attendences.attendence_type_id');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_session_id', $student_session_ID);
        $this->db->where('date', $attendance_date);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getstudentAttendanceApp($student_id, $month, $year, $branchID, $student_session_ID, $sessionID)
    {
        $days_in_month = date('t', strtotime($year . '-' . $month . '-01'));
        $formatted_report = [];
        $presents = 0;
        $absents = 0;
        $holidays_count = 0;
        $weekoff_count = 0;

        // Weekly Off (Fetch Once)
        $this->load->model('GeneralSettingModel');
        $weekOffDays = [];

        $getweekoff = $this->GeneralSettingModel->getweekoff($branchID);

        if (!empty($getweekoff) && !empty($getweekoff[0]['weekly_off'])) {
            $weekOffDays = json_decode($getweekoff[0]['weekly_off'], true);

            if (!is_array($weekOffDays)) {
                $weekOffDays = [];
            }
        }

        for ($day = 1; $day <= $days_in_month; $day++) {
            $date = sprintf("%04d-%02d-%02d", $year, $month, $day);
            $this->db->select("*");
            $this->db->from('holidays');
            $this->db->where('created_by', $branchID);
            $this->db->where('start_date <=', $date);
            $this->db->where('end_date >=', $date);
            $query = $this->db->get();
            $holiday = $query->row();
            if ($holiday) {
                $holidays_count += 1;
                $formatted_report[$date] = [
                    'selected' => true,
                    'marked' => true,
                    'selectedColor' => "#FF7A00",
                    'description' => $holiday->holiday_title
                ];
                continue;
            }
            // // Check attendance
            $this->db->select("attendence_type.type,student_attendences.attendence_type_id");
            $this->db->from('student_attendences');
            $this->db->join('attendence_type', 'attendence_type.id = student_attendences.attendence_type_id');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_session_id', $student_session_ID);
            $this->db->where('date', $date);
            $query_attendance = $this->db->get();
            $attendance = $query_attendance->row();
            if ($attendance) {
                if ($attendance->attendence_type_id == 1) {
                    $presents++;
                    $formatted_report[$date] = [
                        'selected' => true,
                        'marked' => true,
                        'selectedColor' => "#39AC00"
                    ];
                } else {
                    $absents++;
                    $formatted_report[$date] = [
                        'selected' => true,
                        'marked' => true,
                        'selectedColor' => "#DE0000"
                    ];
                }
            } else {
                $dayName = date('l', strtotime($date));

                if (in_array($dayName, $weekOffDays)) {
                    $weekoff_count++;
                    $formatted_report[$date] = [
                        'selected' => true,
                        'marked' => true,
                        'selectedColor' => "#808080",
                        'description' => 'Weekly Off'
                    ];
                    continue;
                }

                $date_attendance = new DateTime($date);
                $now = new DateTime();
                if ($date_attendance < $now) {
                    $absents++;
                    $formatted_report[$date] = [
                        'selected' => true,
                        'marked' => true,
                        'selectedColor' => "#DE0000"
                    ];
                } else {
                    $formatted_report[$date] = [
                        'selected' => false,
                        'marked' => false,
                    ];
                }
            }
        }
        return array('attendance_data' => $formatted_report, 'attendance_counts' => array(
            'presents' => $presents,
            'absents' => $absents,
            'holidays' => $holidays_count,
            'weekoffs' => $weekoff_count,
        ));
    }
    public function getStudentAttendanceStatus($student_session_ID, $branchID, $attendanceDate)
    {
        $this->db->select("*");
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('start_date <=', $attendanceDate);
        $this->db->where('end_date >=', $attendanceDate);
        $query = $this->db->get();
        $holiday = $query->row();

        if ($holiday) {
            $arr = array(
                'status' => 'holiday',
                'holiday_title' => $holiday->holiday_title
            );
        } else {
            $this->db->select("attendence_type.type,intime,outtime,student_attendences.attendence_type_id");
            $this->db->from('student_attendences');
            $this->db->join('attendence_type', 'attendence_type.id = student_attendences.attendence_type_id');
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('student_session_id', $student_session_ID);
            $this->db->where('date', $attendanceDate);
            $query_attendance = $this->db->get();
            $attendance = $query_attendance->row();
            if ($attendance) {
                if ($attendance->attendence_type_id == 1) {
                    $arr = array(
                        'status' => 'present',
                        'intime' => $attendance->intime,
                        'outtime' => $attendance->outtime
                    );
                } else {
                    $arr = array(
                        'status' => 'absent',
                        'intime' => '',
                        'outtime' => ''
                    );
                }
            } else {
                $arr = array(
                    'status' => 'absent',
                    'intime' => '',
                    'outtime' => ''
                );
            }
        }
        return $arr;
    }
    public function student_attendance_techer_app($data, $attendanceDate, $student_session_id)
    {
        $this->db->select("student_attendences.id");
        $this->db->from('student_attendences');
        $this->db->where('student_session_id', $student_session_id);
        $this->db->where('date', $attendanceDate);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->where('date', $attendanceDate);
            $this->db->where('student_session_id', $student_session_id);
            if ($this->db->update('student_attendences', $data)) {
                return true;
            } else {
                return false;
            }
        } else {
            if ($this->db->insert('student_attendences', $data)) {
                return true;
            } else {
                return false;
            }
        }
    }
    public function studentpresentabsentdata($date, $branchID, $section_id, $class_id)
    {
        $this->db->select('MONTH(date) AS month,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 1 THEN 1 END) as present,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 4 THEN 1 END) as absent,date
        ');
        $this->db->from('student_attendences');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('student_attendences.classs', $class_id);
        $this->db->where('student_attendences.sectons', $section_id);
        $this->db->where('date', $date);
        $this->db->group_by('date');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function weekly_off_days($branchID)
    {
        $this->db->select("weekly_off");
        $this->db->from('settings');
        $this->db->where('fk_branchId', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->row();
    }
    public function getholidaylist($branchID)
    {
        $this->db->select('holiday_title,start_date,end_date');
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function staffAttendence($branchID, $attendance_date, $staff_id)
    {
        $this->db->select('staff_attendance_type_id,intime,outtime');
        $this->db->from('staff');
        $this->db->join('staff_attendance', 'staff_attendance.staff_id = staff.id', 'right');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff_attendance.staff_id', $staff_id);
        $this->db->where('staff_attendance.date', $attendance_date);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function staffAttendanceMultipleShift($branchID, $attendance_date, $staff_id)
    {
        $this->db->select('staff_attendance_type_id,intime,outtime,office_shifts.office_shift_id,office_shifts.shift_name,office_shifts.shift_start_to,office_shifts.start_time,attendence_type.short_type as attendance_type');
        $this->db->from('staff');
        $this->db->join('staff_attendance', 'staff_attendance.staff_id = staff.id');
        $this->db->join('office_shifts', 'office_shifts.office_shift_id = staff_attendance.shift_id');
        $this->db->join('attendence_type', 'attendence_type.id = staff_attendance.staff_attendance_type_id');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff_attendance.staff_id', $staff_id);
        $this->db->where('staff_attendance.date', $attendance_date);
        $query = $this->db->get();
        //  echo $this->db->last_query(); exit;
        return $query->result_array();
    }
    public function studentAttendence($branchID, $attendance_date, $student_ID)
    {
        $this->db->select('attendence_type_id,intime,outtime');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('student_attendences', 'student_attendences.student_session_id = student_session.id', 'inner');
        $this->db->where('student_attendences.date', $attendance_date);
        $this->db->where('students.id', $student_ID);
        $query = $this->db->get();
        $row = $query->num_rows();
        if ($row > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function staffMenualAttendance($attendance_data)
    {
        $staff_id = $attendance_data['staff_id'];
        $attendanceDate = $attendance_data['date'];
        $this->db->select("staff_attendance.id");
        $this->db->from('staff_attendance');
        $this->db->where('staff_id', $staff_id);
        $this->db->where('date', $attendanceDate);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->where('date', $attendanceDate);
            $this->db->where('staff_id', $staff_id);
            return $this->db->update('staff_attendance', $attendance_data);
        } else {
            return $this->db->insert('staff_attendance', $attendance_data);
        }
    }
    public function getstudentByEcNo($enroll_id, $branchID)
    {
        $this->db->select('students.id as student_id,students.firstname,students.lastname,students.guardian_phone,student_session.id as student_session_id,classes.class,sections.section');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.ec_no', $enroll_id);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function checkEmployeeLeave($branchID, $attendance_date, $staff_id)
    {
        $this->db->select('id');
        $this->db->from('staff_leave_request');
        $this->db->where('staff_leave_request.staff_id', $staff_id);
        $this->db->where("'$attendance_date' BETWEEN leave_from AND leave_to");
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            return false;
        }
    }
    public function getmonthlyHolidaySttaf_attendance($adminId, $session, $start_date, $end_date)
    {
        $this->db->select('holiday_title, start_date, end_date');
        $this->db->from('holidays');
        $this->db->where('created_by', $adminId);
        $this->db->where('session', $session);
        $this->db->group_start();
        $this->db->where('start_date <=', $end_date);
        $this->db->where('end_date >=', $start_date);
        $this->db->group_end();
        $query = $this->db->get();
        $holidays = $query->result_array();

        $result = array();
        foreach ($holidays as $holiday) {
            $startDate = new DateTime($holiday['start_date']);
            $endDate = new DateTime($holiday['end_date']);
            $rangeStartDate = new DateTime($start_date);
            $rangeEndDate = new DateTime($end_date);
            if ($startDate <= $rangeEndDate && $endDate >= $rangeStartDate) {
                $currentDate = clone $startDate;
                while ($currentDate <= $endDate) {
                    if ($currentDate >= $rangeStartDate && $currentDate <= $rangeEndDate) {
                        $result[] = $currentDate->format('Y-m-d');
                    }
                    $currentDate->modify('+1 day');
                }
            }
        }
        return $result;
    }
    public function studentAttendanceByTeacher($attendancedate, $attendanceData, $staff_id, $branchID, $class_id, $section_id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(false);
        foreach ($attendanceData as $val) {
            $attendance_data = array(
                'student_session_id' => $val['student_session_id'],
                'attendence_type_id' => $val['attendence_type_id'],
                'date' => $attendancedate,
                'fk_branchID' => $branchID,
                'classs' => $class_id,
                'sectons' => $section_id,
                'remark' => 'By Teacher',
                'staf_id' => $staff_id,
            );
            $student_session_id = $val['student_session_id'];
            $this->db->select('id');
            $this->db->from('student_attendences');
            $this->db->where('student_session_id', $student_session_id);
            $this->db->where('date', $attendancedate);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result === 0) {
                $this->db->insert('student_attendences', $attendance_data);
            } else {
                $row = $query->row();
                $condition = array("id" =>  $row->id);
                $exitingAttendanceId = $row->attendence_type_id;
                if ($exitingAttendanceId != $attendance_data['attendence_type_id']) {
                    $this->db->update('student_attendences', $attendance_data, $condition);
                }
            }
        }
        $this->db->trans_complete();
        if ($this->db->trans_status() === FALSE) {
            return false;
        } else {
            return true;
        }
    }
    public function getAttendenceReportofstaffApp($staffID, $branchID, $month, $year, $sessionID)
    {
        $month = (int) $month;
        $year = (int) $year;

        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));
        $days_in_month = (int) date('t', strtotime($startDate));

        $formatted_report = [];
        $presents = 0;
        $absents = 0;
        $holidays_count = 0;
        $leaves_count = 0;
        $weekoff_count = 0;

        // ============================
        // Weekly Off (Fetch Once)
        // ============================
        $this->load->model('GeneralSettingModel');
        $weekOffDays = [];

        $getweekoff = $this->GeneralSettingModel->getweekoff($branchID);

        if (!empty($getweekoff) && !empty($getweekoff[0]['weekly_off'])) {
            $weekOffDays = json_decode($getweekoff[0]['weekly_off'], true);

            if (!is_array($weekOffDays)) {
                $weekOffDays = [];
            }
        }

        // ============================
        // Attendance
        // ============================
        $attendanceByDate = [];

        $this->db->select('id,date,staff_attendance_type_id,intime,outtime');
        $this->db->from('staff_attendance');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('date >=', $startDate);
        $this->db->where('date <=', $endDate);
        $this->db->order_by('date', 'ASC');
        $this->db->order_by('id', 'DESC');

        $attendanceRows = $this->db->get()->result_array();

        foreach ($attendanceRows as $row) {
            if (!isset($attendanceByDate[$row['date']])) {
                $attendanceByDate[$row['date']] = $row;
            }
        }

        // ============================
        // Holidays
        // ============================
        $holidaysByDate = [];

        $this->db->select('holiday_title,start_date,end_date');
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $sessionID);
        $this->db->group_start();
        $this->db->where('start_date <=', $endDate);
        $this->db->where('end_date >=', $startDate);
        $this->db->group_end();

        $holidayRows = $this->db->get()->result_array();

        foreach ($holidayRows as $holiday) {
            $hStart = new DateTime(max($holiday['start_date'], $startDate));
            $hEnd = new DateTime(min($holiday['end_date'], $endDate));

            while ($hStart <= $hEnd) {
                $dateKey = $hStart->format('Y-m-d');

                if (!isset($holidaysByDate[$dateKey])) {
                    $holidaysByDate[$dateKey] = $holiday['holiday_title'];
                }

                $hStart->modify('+1 day');
            }
        }

        // ============================
        // Approved Leaves
        // ============================
        $leaveByDate = [];

        $this->db->select('leave_from,leave_to,leave_type_id');
        $this->db->from('staff_leave_request');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('status', 'approved');
        $this->db->group_start();
        $this->db->where('leave_from <=', $endDate);
        $this->db->where('leave_to >=', $startDate);
        $this->db->group_end();

        $leaveRows = $this->db->get()->result_array();

        foreach ($leaveRows as $leave) {
            $lStart = new DateTime(max($leave['leave_from'], $startDate));
            $lEnd = new DateTime(min($leave['leave_to'], $endDate));

            while ($lStart <= $lEnd) {
                $leaveByDate[$lStart->format('Y-m-d')] = $leave['leave_type_id'];
                $lStart->modify('+1 day');
            }
        }

        $now = new DateTime();

        // ============================
        // Generate Attendance Report
        // ============================
        for ($day = 1; $day <= $days_in_month; $day++) {

            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);

            // Holiday
            if (isset($holidaysByDate[$date])) {

                $holidays_count++;

                $formatted_report[] = [
                    'attendanceDate' => $date,
                    'attendance' => 'Holiday',
                    'intime' => '',
                    'outtime' => '',
                    'selectedColor' => '#FF7A00',
                    'description' => $holidaysByDate[$date]
                ];

                continue;
            }

            // Leave
            if (isset($leaveByDate[$date])) {

                $leaves_count++;

                $formatted_report[] = [
                    'attendanceDate' => $date,
                    'attendance' => 'Leave',
                    'intime' => '',
                    'outtime' => '',
                    'selectedColor' => '#0066CC',
                    'description' => 'Leave'
                ];

                continue;
            }

            // Attendance
            if (isset($attendanceByDate[$date])) {

                $attendance = $attendanceByDate[$date];

                $attType = (int)$attendance['staff_attendance_type_id'];

                $inTime = !empty($attendance['intime']) ? $attendance['intime'] : '';
                $outTime = !empty($attendance['outtime']) ? $attendance['outtime'] : '';

                switch ($attType) {

                    case 1: // Present
                        $presents++;

                        $formatted_report[] = [
                            'attendanceDate' => $date,
                            'attendance' => 'Present',
                            'intime' => $inTime,
                            'outtime' => $outTime,
                            'selectedColor' => '#39AC00'
                        ];
                        break;

                    case 3: // Late
                        $presents++;

                        $formatted_report[] = [
                            'attendanceDate' => $date,
                            'attendance' => 'Late',
                            'intime' => $inTime,
                            'outtime' => $outTime,
                            'selectedColor' => '#39AC00'
                        ];
                        break;

                    default: // Absent
                        $absents++;

                        $formatted_report[] = [
                            'attendanceDate' => $date,
                            'attendance' => 'Absent',
                            'intime' => $inTime,
                            'outtime' => $outTime,
                            'selectedColor' => '#DE0000'
                        ];
                }

                continue;
            }

            // Weekly Off
            $dayName = date('l', strtotime($date));

            if (in_array($dayName, $weekOffDays)) {

                $weekoff_count++;

                $formatted_report[] = [
                    'attendanceDate' => $date,
                    'attendance' => 'Week Off',
                    'intime' => '',
                    'outtime' => '',
                    'selectedColor' => '#808080',
                    'description' => 'Weekly Off'
                ];

                continue;
            }

            // Absent / Upcoming
            $dateObj = new DateTime($date);

            if ($dateObj < $now) {

                $absents++;

                $formatted_report[] = [
                    'attendanceDate' => $date,
                    'attendance' => 'Absent',
                    'intime' => '',
                    'outtime' => '',
                    'selectedColor' => '#DE0000'
                ];
            } else {

                $formatted_report[] = [
                    'attendanceDate' => $date,
                    'attendance' => 'Upcoming',
                    'selected' => false,
                    'marked' => false,
                    'intime' => '',
                    'outtime' => ''
                ];
            }
        }

        return [
            'attendance_data' => $formatted_report,
            'attendance_counts' => [
                'presents' => $presents,
                'absents' => $absents,
                'holidays' => $holidays_count,
                'leaves' => $leaves_count,
                'weekoffs' => $weekoff_count
            ]
        ];
    }
    public function getAttendenceReporforPayroll($staffID, $branchID, $month, $year, $sessionID)
    {
        $month = (int)$month;
        $year = (int)$year;

        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));
        $days_in_month = (int)date('t', strtotime($startDate));

        $presents = 0;
        $absents = 0;
        $holidays_count = 0;
        $leaves_count = 0;
        $weekoff_count = 0;

        // ==========================
        // Weekly Off (Fetch Once)
        // ==========================
        $this->load->model('GeneralSettingModel');
        $weekOffDays = [];

        $getweekoff = $this->GeneralSettingModel->getweekoff($branchID);

        if (!empty($getweekoff) && !empty($getweekoff[0]['weekly_off'])) {
            $weekOffDays = json_decode($getweekoff[0]['weekly_off'], true);

            if (!is_array($weekOffDays)) {
                $weekOffDays = [];
            }
        }

        // ==========================
        // Attendance
        // ==========================
        $attendanceByDate = [];

        $this->db->select('id,date,staff_attendance_type_id,intime,outtime');
        $this->db->from('staff_attendance');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('date >=', $startDate);
        $this->db->where('date <=', $endDate);
        $this->db->order_by('date', 'ASC');
        $this->db->order_by('id', 'DESC');

        $attendanceRows = $this->db->get()->result_array();

        foreach ($attendanceRows as $row) {
            if (!isset($attendanceByDate[$row['date']])) {
                $attendanceByDate[$row['date']] = $row;
            }
        }

        // ==========================
        // Holidays
        // ==========================
        $holidaysByDate = [];

        $this->db->select('holiday_title,start_date,end_date');
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $sessionID);
        $this->db->group_start();
        $this->db->where('start_date <=', $endDate);
        $this->db->where('end_date >=', $startDate);
        $this->db->group_end();

        $holidayRows = $this->db->get()->result_array();

        foreach ($holidayRows as $holiday) {
            $hStart = new DateTime(max($holiday['start_date'], $startDate));
            $hEnd = new DateTime(min($holiday['end_date'], $endDate));

            while ($hStart <= $hEnd) {
                $holidaysByDate[$hStart->format('Y-m-d')] = $holiday['holiday_title'];
                $hStart->modify('+1 day');
            }
        }

        // ==========================
        // Leaves
        // ==========================
        $leaveByDate = [];

        $this->db->select('leave_from,leave_to,leave_type_id');
        $this->db->from('staff_leave_request');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('status', 'approved');
        $this->db->group_start();
        $this->db->where('leave_from <=', $endDate);
        $this->db->where('leave_to >=', $startDate);
        $this->db->group_end();

        $leaveRows = $this->db->get()->result_array();

        foreach ($leaveRows as $leave) {
            $lStart = new DateTime(max($leave['leave_from'], $startDate));
            $lEnd = new DateTime(min($leave['leave_to'], $endDate));

            while ($lStart <= $lEnd) {
                $leaveByDate[$lStart->format('Y-m-d')] = $leave['leave_type_id'];
                $lStart->modify('+1 day');
            }
        }

        $today = new DateTime();
        $today->setTime(0, 0, 0);

        // ==========================
        // Count Attendance
        // ==========================
        for ($day = 1; $day <= $days_in_month; $day++) {

            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);

            // Holiday
            if (isset($holidaysByDate[$date])) {
                $holidays_count++;
                continue;
            }

            // Leave
            if (isset($leaveByDate[$date])) {
                $leaves_count++;
                continue;
            }

            // Attendance
            if (isset($attendanceByDate[$date])) {

                $attType = (int)$attendanceByDate[$date]['staff_attendance_type_id'];

                if ($attType == 1 || $attType == 3) {
                    $presents++;
                } else {
                    $absents++;
                }

                continue;
            }

            // Weekly Off
            $dayName = date('l', strtotime($date));

            if (in_array($dayName, $weekOffDays)) {
                $weekoff_count++;
                continue;
            }

            // Absent (Past Dates Only)
            $dateObj = new DateTime($date);
            $dateObj->setTime(0, 0, 0);

            if ($dateObj < $today) {
                $absents++;
            }
        }

        return [
            'presents' => $presents,
            'absents' => $absents,
            'holidays' => $holidays_count,
            'leaves' => $leaves_count,
            'weekoffs' => $weekoff_count,
        ];
    }

    /**
     * Lightweight holiday-day count for one branch/session/month, without the
     * full attendance/leave recomputation getAttendenceReporforPayroll() does.
     * Used by payroll, which now sources presents/absents/leaves/penalties
     * from the cached attendance_summary table instead.
     */
    public function getHolidayDaysCountForMonth($branchID, $sessionID, $month, $year)
    {
        $month = (int) $month;
        $year = (int) $year;

        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));

        $this->db->select('start_date,end_date');
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $sessionID);
        $this->db->where('start_date <=', $endDate);
        $this->db->where('end_date >=', $startDate);
        $holidayRows = $this->db->get()->result_array();

        $holidayDates = [];
        foreach ($holidayRows as $holiday) {
            $hStart = new DateTime(max($holiday['start_date'], $startDate));
            $hEnd = new DateTime(min($holiday['end_date'], $endDate));

            while ($hStart <= $hEnd) {
                $holidayDates[$hStart->format('Y-m-d')] = true;
                $hStart->modify('+1 day');
            }
        }

        return count($holidayDates);
    }
}
