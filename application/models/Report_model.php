<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Report_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function getsessiondetails($academy_session_id)
    {
        $this->db->select('*');
        $this->db->where("id", $academy_session_id);
        $this->db->from('academy_years');
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        return $query->result_array();
    }
    public function getTransactionReports($branchID, $academy_session_id, $duration, $class = NULL, $section = NULL, $student_id = NULL)
    {
        $start_date = $duration[0];
        $end_date = $duration[1];
        $this->db->select('transaction_id,transaction_amount,transaction_date,trans_type');
        $this->db->where("transactions.fk_branchID", $branchID);
        $this->db->where("DATE(transactions.transaction_date) BETWEEN '$start_date' AND '$end_date'");
        if ($class != NULL) {
            $this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
            $this->db->join('student_session', 'student_session.student_id = transaction_fee_collection.student_id');
            $this->db->where("student_session.class_id", "$class");
            if ($section != NULL) {
                $this->db->where("student_session.section_id", "$section");
            }
            if ($student_id != NULL) {
                $this->db->where("student_session.student_id", "$student_id");
            }
        }
        $this->db->from('transactions');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getTransactionCredit($branchID, $academy_session_id, $duration, $class = NULL, $section = NULL, $student_id = NULL)
    {
        $start_date = $duration[0];
        $end_date = $duration[1];
        $this->db->select('SUM(transaction_amount) as total_credit');
        $this->db->where("transactions.trans_type", 'Credit');
        $this->db->where("transactions.fk_branchID", $branchID);
        $this->db->where("DATE(transactions.transaction_date) BETWEEN '$start_date' AND '$end_date'");
        if ($class != NULL) {
            $this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
            $this->db->join('student_session', 'student_session.student_id = transaction_fee_collection.student_id');
            $this->db->where("student_session.class_id", "$class");
            if ($section != NULL) {
                $this->db->where("student_session.section_id", "$section");
            }
            if ($student_id != NULL) {
                $this->db->where("student_session.student_id", "$student_id");
            }
        }
        $this->db->from('transactions');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getTransactionDebit($branchID, $academy_session_id, $duration, $class = NULL, $section = NULL, $student_id = NULL)
    {
        $start_date = $duration[0];
        $end_date = $duration[1];
        $this->db->select('SUM(transaction_amount) as total_debit');
        $this->db->where("transactions.trans_type", 'Debit');
        $this->db->where("transactions.fk_branchID", $branchID);
        $this->db->where("DATE(transactions.transaction_date) BETWEEN '$start_date' AND '$end_date'");
        if ($class != NULL) {
            $this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
            $this->db->join('student_session', 'student_session.student_id = transaction_fee_collection.student_id');
            $this->db->where("student_session.class_id", "$class");
            if ($section != NULL) {
                $this->db->where("student_session.section_id", "$section");
            }
            if ($student_id != NULL) {
                $this->db->where("student_session.student_id", "$student_id");
            }
        }
        $this->db->from('transactions');
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getmonthlypayroleReport($role, $branchID, $start_date, $end_date, $duration)
    {
        $this->db->select('SUM(staff_payslip.tds) as total_tds,SUM(staff_payslip.esi) as total_esi, SUM(staff_payslip.pf) as total_pf, SUM(staff_payslip.net_salary) as total_net_salary');
        $this->db->from('staff_payslip');
        $this->db->join('staff', 'staff.id = staff_payslip.staff_id', 'left');
        $this->db->where('staff.fk_branchID', $branchID);
        if ($duration == 'yearly') {
            $this->db->where("staff_payslip.payment_date BETWEEN '$start_date' AND '$end_date'");
        }
        // if ($duration == 'monthly') {
        //     $this->db->where("DATE_FORMAT(staff_payslip.payment_date,'%Y-%m')", $years_months);
        // }
        // if ($duration == 'quarterly') {
        //     $this->db->where('DATE(staff_payslip.payment_date) >= DATE("' . $currentDate . '" - INTERVAL 3 MONTH)');
        // }
        // if ($duration == 'half_yearly') {
        //     $this->db->where('DATE(staff_payslip.payment_date) >= DATE("' . $currentDate . '" - INTERVAL 6 MONTH)');
        // }
        if ($duration == 'this_week') {
            $this->db->where('YEARWEEK(staff_payslip.payment_date) = YEARWEEK(NOW())');
        }
        if ($duration == 'last_week') {
            $this->db->where('YEARWEEK(staff_payslip.payment_date) = YEARWEEK(NOW()) - 1');
        }
        $query = $this->db->get();
        $result = $query->row();

        if ($result) {
            return $result;
        } else {
            return false;
        }
    }
    public function payroleReport($role, $branchID, $duration)
    {
        $start_date = $duration[0];
        $end_date = $duration[1];
        $this->db->select('SUM(staff_payslip.tds) as total_tds,SUM(staff_payslip.esi) as total_esi, SUM(staff_payslip.pf) as total_pf, SUM(staff_payslip.net_salary) as total_net_salary');
        $this->db->from('staff_payslip');
        $this->db->join('staff', 'staff.id = staff_payslip.staff_id', 'left');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where("staff_payslip.payment_date BETWEEN '$start_date' AND '$end_date'");
        $query = $this->db->get();
        $result = $query->row();

        if ($result) {
            return $result;
        } else {
            return false;
        }
    }
    public function getincomeexpenseDonutChart($adminID)
    {
        $today = date("Y-m-d");
        $date7DaysAgo = date("Y-m-d", strtotime("-6 days"));

        // $this->db->select(
        //     'SUM(CASE WHEN transactions.trans_type = "Credit" THEN transactions.transaction_amount ELSE 0 END) as Income', false
        // );
        $this->db->select(
            'SUM(CASE WHEN transactions.trans_type = "Debit" THEN transactions.transaction_amount ELSE 0 END) as Expense',
            false
        );
        $this->db->from('transactions');
        $this->db->join('transaction_expense', 'transaction_expense.fk_transaction_id = transactions.id');
        //$this->db->join('transaction_income', 'transaction_income.fk_transaction_id = transactions.id');
        // $this->db->join('income', 'income.id = transaction_income.fk_income_id');
        $this->db->join('expenses', 'expenses.id = transaction_expense.fk_expense_id');
        // $this->db->join('branch', 'branch.branch_id = income.fk_branchID', 'left');
        $this->db->join('branch', 'branch.branch_id = expenses.fk_branchID', 'left');
        $this->db->where('branch.fk_admin_id', $adminID);
        $this->db->where('transactions.transaction_date >=', $date7DaysAgo);
        $this->db->where('transactions.transaction_date <=', $today);
        // $this->db->('branch.fk_admin_id');

        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        if ($query->num_rows() > 0) {
            return $query->row_array(); // Assuming you want a single row with total credit and debit.
        } else {
            return false;
        }
    }
    public function getincomeDonutChart($adminID)
    {
        $today = date("Y-m-d");
        $date7DaysAgo = date("Y-m-d", strtotime("-6 days"));

        $this->db->select(
            'SUM(CASE WHEN transactions.trans_type = "Credit" THEN transactions.transaction_amount ELSE 0 END) as Income',
            false
        );
        // $this->db->select(
        //     'SUM(CASE WHEN transactions.trans_type = "Debit" THEN transactions.transaction_amount ELSE 0 END) as Expense', false
        // );
        $this->db->from('transactions');
        // $this->db->join('transaction_expense', 'transaction_expense.fk_transaction_id = transactions.id');
        $this->db->join('transaction_income', 'transaction_income.fk_transaction_id = transactions.id');
        $this->db->join('income', 'income.id = transaction_income.fk_income_id');
        // $this->db->join('expenses', 'expenses.id = transaction_expense.fk_expense_id');
        $this->db->join('branch', 'branch.branch_id = income.fk_branchID', 'left');
        //$this->db->join('branch', 'branch.branch_id = expenses.fk_branchID', 'left');
        $this->db->where('branch.fk_admin_id', $adminID);
        $this->db->where('transactions.transaction_date >=', $date7DaysAgo);
        $this->db->where('transactions.transaction_date <=', $today);
        // $this->db->group_by('branch.fk_admin_id');

        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        if ($query->num_rows() > 0) {
            return $query->row_array(); // Assuming you want a single row with total credit and debit.
        } else {
            return false;
        }
    }
    public function getstudentAttendenceforDonutChart($adminID)
    {
        $today = date("Y-m-d");
        $date7DaysAgo = date("Y-m-d", strtotime("-6 days"));

        $this->db->select(
            'SUM(CASE WHEN student_attendences.attendence_type_id = "1" THEN 1 ELSE 0 END) as present',
            false
        );
        $this->db->select(
            'SUM(CASE WHEN student_attendences.attendence_type_id = "4" THEN 1 ELSE 0 END) as absent',
            false
        );
        $this->db->from('admin');
        $this->db->where('admin.id', $adminID);
        $this->db->join('branch', 'branch.fk_admin_id = admin.id', 'left');
        $this->db->join('student_attendences', 'student_attendences.fk_branchID = branch.branch_id', 'left');
        $this->db->where('student_attendences.date >=', $date7DaysAgo);
        $this->db->where('student_attendences.date <=', $today);

        $query = $this->db->get();

        if ($query->num_rows() > 0) {
            $result = $query->result_array()[0];
            $total = $result['present'] + $result['absent'];
            if(!empty($total))
            {
                $percentagePresent = round(($result['present'] / $total) * 100, 1);
                $percentageAbsent = round(($result['absent'] / $total) * 100, 1);
            }else{
                $percentagePresent = 0;
                $percentageAbsent = 0;
            }
            return [
                [
                    'present' => $percentagePresent,
                    'absent' => $percentageAbsent,
                ],
            ];
        } else {
            return false;
        }
    }


    public function fetchstudenttablefoLibrary($branchID, $offset, $perPage, $classID, $sectionID)
    {
        $this->db->select('students.admission_no,students.roll_no,students.firstname,students.lastname,students.id as id,classes.class,sections.section,students.father_name,students.dob,students.gender,students.mobileno,categories.category,libarary_members.library_card_no,libarary_members.id as libarary_members_id');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('student_transport_routes', 'student_transport_routes.fk_student_id = students.id', 'left');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        // $this->db->join('categories', 'categories.id = students.category_id','left');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
        }
        if ($sectionID !== null) {
            $this->db->where('student_session.section_id', $sectionID);
        }
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
}
?>
