<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class ReportGraph_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function frontOfficeEnquiryReport($branch_id)
    {
        $this->db->select('date, COUNT(*) as admission_enquiry');
        $this->db->from('enquiry');
        $this->db->where("date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->where('fk_branchID', $branch_id);
        $this->db->group_by('date');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function frontOfficeVisitorReport($branch_id)
    {
        $this->db->select('date, COUNT(*) as admission_enquiry');
        $this->db->from('visitors_book');
        $this->db->where("date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->where('fk_branchID', $branch_id);
        $this->db->group_by('date');
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function feesCollectionReport($branch_id)
    {
        $this->db->select('MONTH(transaction_date) AS month, SUM(transaction_amount) AS total_amnount');
        $this->db->from('transactions');
        $this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
        $this->db->join('fee_receipt', 'fee_receipt.id = transaction_fee_collection.receipt_id');
        $this->db->where('fee_receipt.fk_branchID', $branch_id);
        $this->db->where('transactions.trans_type', 'Credit');
        $this->db->where('transactions.transaction_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(transactions.transaction_date), MONTH(transactions.transaction_date)');
        $this->db->order_by('YEAR(transactions.transaction_date) ASC, MONTH(transactions.transaction_date) ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function feesCollectionReportWeeklyReport($branch_id)
    {


        $this->db->select('transaction_date as date, SUM(transaction_amount) AS admission_enquiry');
        $this->db->from('transactions');
        $this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
        $this->db->join('fee_receipt', 'fee_receipt.id = transaction_fee_collection.receipt_id');
        $this->db->where('fee_receipt.fk_branchID', $branch_id);
        $this->db->where('transactions.trans_type', 'Credit');
        $this->db->where("transactions.transaction_date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->group_by('transactions.transaction_date');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function incomeexpensemonthlyReport($branch_id, $type)
    {
        if ($type == 'Credit') {
            $table1 = 'transaction_income';
            $column1 = 'fk_income_id';
            $table2 = 'income';
        } else if ($type == 'Debit') {
            $table1 = 'transaction_expense';
            $column1 = 'fk_expense_id';
            $table2 = 'expenses';
        }
        $this->db->select('MONTH(transaction_date) AS month, SUM(transaction_amount) AS total_amnount');
        $this->db->from('transactions');
        $this->db->join($table1, $table1 . '.fk_transaction_id = transactions.id');
        $this->db->join($table2, $table2 . '.id = ' . $table1 . '.' . $column1);
        $this->db->where($table2 . '.fk_branchID', $branch_id);
        $this->db->where('transactions.trans_type', $type);
        $this->db->where('transactions.transaction_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(transactions.transaction_date), MONTH(transactions.transaction_date)');
        $this->db->order_by('YEAR(transactions.transaction_date) ASC, MONTH(transactions.transaction_date) ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function transportmonthlyreport($branch_id)
    {
        $this->db->select('MONTH(transaction_date) AS month, SUM(transaction_amount) AS total_amnount');
        $this->db->from('transactions');
        $this->db->join('transaction_transport', 'transaction_transport.transaction_id = transactions.id');
        $this->db->where('transaction_transport.fk_branchID', $branch_id);
        $this->db->where('transactions.trans_type', 'Credit');
        $this->db->where('transactions.transaction_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(transactions.transaction_date), MONTH(transactions.transaction_date)');
        $this->db->order_by('YEAR(transactions.transaction_date) ASC, MONTH(transactions.transaction_date) ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function transportweeklyReport($branch_id)
    {
        $this->db->select('transaction_date as date, SUM(transaction_amount) AS admission_enquiry');
        $this->db->from('transactions');
        $this->db->join('transaction_transport', 'transaction_transport.transaction_id = transactions.id');
        $this->db->where('transaction_transport.fk_branchID', $branch_id);
        $this->db->where('transactions.trans_type', 'Credit');
        $this->db->where("transactions.transaction_date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->group_by('transactions.transaction_date');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function incomeexpenseweeklyReport($branch_id, $type)
    {
        if ($type == 'Credit') {
            $table1 = 'transaction_income';
            $column1 = 'fk_income_id';
            $table2 = 'income';
        } else if ($type == 'Debit') {
            $table1 = 'transaction_expense';
            $column1 = 'fk_expense_id';
            $table2 = 'expenses';
        }
        $this->db->select('transaction_date as date, SUM(transaction_amount) AS admission_enquiry');
        $this->db->from('transactions');
        $this->db->join($table1, $table1 . '.fk_transaction_id = transactions.id');
        $this->db->join($table2, $table2 . '.id = ' . $table1 . '.' . $column1);
        $this->db->where($table2 . '.fk_branchID', $branch_id);
        $this->db->where('transactions.trans_type', $type);
        $this->db->where("transactions.transaction_date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->group_by('transactions.transaction_date');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function studentadmissionReport($branch_id, $value)
    {
        $this->db->select('MONTH(admission_date) AS month, COUNT(admission_date) as total_amnount');
        $this->db->from('students');
        $this->db->where('created_by', $branch_id);
        $this->db->where('Profile_status', $value);
        $this->db->where('admission_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(admission_date), MONTH(admission_date)');
        $this->db->order_by('YEAR(admission_date) ASC, MONTH(admission_date) ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    // need to improve //
    public function issuebookmonthlyReport($branch_id)
    {
        echo 11111; exit;
        $this->db->select('months.month AS month, IFNULL(issues.issue_books, 0) as issue_books, IFNULL(returns.return_books, 0) as return_books');
        $this->db->from('(SELECT DISTINCT MONTH(issue_date) AS month FROM book_issues WHERE issue_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH) UNION SELECT DISTINCT MONTH(retured_by_user) AS month FROM book_issues WHERE retured_by_user >= DATE_SUB(NOW(), INTERVAL 6 MONTH)) months', null, false);
        $this->db->join('(SELECT MONTH(issue_date) AS month, COUNT(issue_date) as issue_books FROM book_issues WHERE fk_branchID = ' . $branch_id . ' AND issue_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY YEAR(issue_date), MONTH(issue_date)) issues', 'months.month = issues.month', 'left');
        $this->db->join('(SELECT MONTH(retured_by_user) AS month, COUNT(retured_by_user) as return_books FROM book_issues WHERE fk_branchID = ' . $branch_id . ' AND retured_by_user >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY YEAR(retured_by_user), MONTH(retured_by_user)) returns', 'months.month = returns.month', 'left');
        $this->db->order_by('months.month', 'ASC');
        $query = $this->db->get();
        //$this->db->last_query(); exit;
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }



    // public function issuebookweeklyReport($branch_id)
    // {
    //     $this->db->select('all_dates.date AS date, IFNULL(issues.issue_books, 0) as issue_books, IFNULL(returns.return_books, 0) as return_books');
    //     $this->db->from('(SELECT DATE_SUB(CURDATE(), INTERVAL 6 DAY) + INTERVAL seq DAY AS date FROM seq_0_to_6) all_dates', null, false);
    //     $this->db->join('(SELECT DATE(issue_date) AS date, COUNT(issue_date) as issue_books FROM book_issues WHERE fk_branchID = '.$branch_id.' AND issue_date >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY DATE(issue_date)) issues', 'all_dates.date = issues.date', 'left');
    //     $this->db->join('(SELECT DATE(retured_by_user) AS date, COUNT(retured_by_user) as return_books FROM book_issues WHERE fk_branchID = '.$branch_id.' AND retured_by_user >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY DATE(retured_by_user)) returns', 'all_dates.date = returns.date', 'left');
    //     $this->db->order_by('all_dates.date', 'ASC');
    //     $query = $this->db->get();
    //     $result = $query->num_rows();
    //     if ($result > 0) {
    //         return $query->result_array();
    //     } else {
    //         return false;
    //     }
    // }
    // public function issuebookweeklyReport($branch_id)
    // {
    //     $this->db->select('DATE(issue_date) AS date, COALESCE(COUNT(issue_date), 0) as issue_books, COALESCE(returns.return_books, 0) as return_books', false);
    //     $this->db->from('book_issues');
    //     $this->db->where('fk_branchID', $branch_id);
    //     $this->db->where('issue_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)');
    //     $this->db->join('(SELECT DATE(retured_by_user) AS date, COUNT(retured_by_user) as return_books FROM book_issues WHERE fk_branchID = '.$branch_id.' AND retured_by_user >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY DATE(retured_by_user)) returns', 'book_issues.issue_date = returns.date', 'left');
    //     $this->db->group_by('DATE(issue_date)');
    //     $this->db->order_by('date', 'ASC');

    //     $query = $this->db->get();

    //     return ($query->num_rows() > 0) ? $query->result_array() : false;
    // }

    public function issuebookweeklyReport($branch_id)
    {
        $this->db->select('date, COALESCE(SUM(issue_books), 0) as issue_books, COALESCE(SUM(return_books), 0) as return_books');

        $this->db->from(
            '(SELECT DATE(issue_date) as date, COUNT(issue_date) as issue_books, 0 as return_books FROM book_issues 
              WHERE fk_branchID = ' . $branch_id . ' AND issue_date >= DATE_SUB(NOW(), INTERVAL 7 DAY) 
              GROUP BY DATE(issue_date)
            UNION 
             SELECT DATE(retured_by_user) as date, 0 as issue_books, COUNT(retured_by_user) as return_books FROM book_issues 
              WHERE fk_branchID = ' . $branch_id . ' AND retured_by_user >= DATE_SUB(NOW(), INTERVAL 7 DAY) 
              GROUP BY DATE(retured_by_user)) combined',
            null,
            false
        );

        $this->db->group_by('date');
        $this->db->order_by('date', 'ASC');

        $query = $this->db->get();

        return ($query->num_rows() > 0) ? $query->result_array() : false;
    }



    ////////////////////

    public function staffmonthlypayroleReport($branch_id)
    {
        $this->db->select('MONTH(payment_date) AS month, SUM(net_salary) AS total_amnount');
        $this->db->from('staff_payslip');
        $this->db->where('fk_branchID', $branch_id);
        $this->db->where('status', 'paid');
        $this->db->where('payment_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(payment_date), MONTH(payment_date)');
        $this->db->order_by('YEAR(payment_date) ASC, MONTH(payment_date) ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function homeworkgivenMonthlyReportGraph($branch_id)
    {
        $this->db->select('MONTH(homework.homework_date) AS month, COUNT(student_session.student_id) AS issue_books');
        $this->db->from('homework');
        $this->db->join('student_session', 'student_session.class_id = homework.class_id');
        $this->db->where('homework.created_by', $branch_id);
        $this->db->where('student_session.section_id = homework.section_id');
        $this->db->where('homework_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(homework.homework_date), MONTH(homework.homework_date)');
        $this->db->order_by('YEAR(homework.homework_date) ASC, MONTH(homework.homework_date) ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return;
        }
    }

    public function homeworksubmittedMonthlyReportGraph($branch_id)
    {
        $this->db->select('MONTH(homework_evaluation.date) AS month, COUNT(student_id) AS return_books');
        $this->db->from('homework_evaluation');
        $this->db->join('homework', 'homework.id = homework_evaluation.homework_id');
        $this->db->where('homework.created_by', $branch_id);
        $this->db->where('homework_evaluation.status', 'submitted');
        $this->db->where('homework_evaluation.date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(homework_evaluation.date), MONTH(homework_evaluation.date)');
        $this->db->order_by('YEAR(homework_evaluation.date) ASC, MONTH(homework_evaluation.date) ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        //if ($result > 0) {
        return $query->result_array();
        // } else {
        //     return false;
        // }
    }

    public function homeworkgivenWeeklyReportGraph($branch_id)
    {
        $this->db->select('homework.homework_date AS date, COUNT(student_session.student_id) AS issue_books');
        $this->db->from('homework');
        $this->db->join('student_session', 'student_session.class_id = homework.class_id');
        $this->db->where('homework.created_by', $branch_id);
        $this->db->where('student_session.section_id = homework.section_id');
        $this->db->where("homework.homework_date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->group_by('homework.homework_date');


        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function homeworksubmittedWeeklyReportGraph($branch_id)
    {
        $this->db->select('homework_evaluation.date AS date, COUNT(student_id) AS return_books');
        $this->db->from('homework_evaluation');
        $this->db->join('homework', 'homework.id = homework_evaluation.homework_id');
        $this->db->where('homework.created_by', $branch_id);
        $this->db->where('homework_evaluation.status', 'submitted');
        $this->db->where("homework_evaluation.date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->group_by('homework_evaluation.date');


        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }


    public function studentpresentabsentMonthlyGraph($branchID)
    {
        $this->db->select('MONTH(date) AS month,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 1 THEN 1 END) as issue_books,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 4 THEN 1 END) as return_books,
        ');
        $this->db->from('student_attendences');
        $this->db->where('date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->where('fk_branchID', $branchID);
        $this->db->group_by('YEAR(date), MONTH(date)');
        $this->db->order_by('YEAR(date) ASC, MONTH(date) ASC');
        $query = $this->db->get();
        return $query->result_array();
    }

    public function studentpresentabsentWeeklyGraph($branchID)
    {
        $this->db->select('MONTH(date) AS month,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 1 THEN 1 END) as issue_books,
            COUNT(CASE WHEN student_attendences.attendence_type_id = 4 THEN 1 END) as return_books,date
        ');
        $this->db->from('student_attendences');
        $this->db->where("date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);

        $this->db->where('fk_branchID', $branchID);
        $this->db->group_by('date');
        $query = $this->db->get();
        return $query->result_array();
    }


    public function getpermanentstaffPresentAbsentData($branch_id)
    {
        $this->db->select('MONTH(date) AS month,
            COUNT(CASE WHEN staff_attendance.staff_attendance_type_id = 1 THEN 1 END) as issue_books,
            COUNT(CASE WHEN staff_attendance.staff_attendance_type_id = 4 THEN 1 END) as return_books,
        ');
        $this->db->from('staff_attendance');
        $this->db->where('fk_branchID', $branch_id);
        $this->db->where('date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(date), MONTH(date)');
        $this->db->order_by('YEAR(date) ASC, MONTH(date) ASC');
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getnonpermanentstaffPresentAbsentData($branch_id)
    {
        $this->db->select('MONTH(filtered_attendance.date) AS month,
            COUNT(CASE WHEN filtered_attendance.attendence_type_id = 1 THEN 1 END) as issue_books,
            COUNT(CASE WHEN filtered_attendance.attendence_type_id = 4 THEN 1 END) as return_books,
        ');
        $this->db->from('(SELECT staff_id, DATE_FORMAT(date, "%Y-%m-01") AS date, attendence_type_id
                          FROM subject_staff_attendence
                          WHERE date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                          GROUP BY staff_id, DATE_FORMAT(date, "%Y-%m-01"), attendence_type_id) filtered_attendance');
        $this->db->join('staff', 'staff.id = filtered_attendance.staff_id');
        $this->db->join('staff_payroll', 'staff_payroll.fk_staffID = staff.id');
        $this->db->where('staff.fk_branchID', $branch_id);
        $this->db->where('staff_payroll.type', 'Nonpermanent');
        $this->db->where('filtered_attendance.date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(filtered_attendance.date), MONTH(filtered_attendance.date)');
        $this->db->order_by('YEAR(filtered_attendance.date) ASC, MONTH(filtered_attendance.date) ASC');

        $query = $this->db->get();
        return $query->result_array();
    }
    public function getnoticeMonthlyReport($branch_id)
    {
        $this->db->select("MONTH(publish_date) AS month,
            COUNT(CASE WHEN notices.visible_student = 'yes' THEN 1 END) as issue_books,
            COUNT(CASE WHEN notices.visible_staff = 'yes' THEN 1 END) as return_books,
        ");
        $this->db->from('notices');
        $this->db->where('publish_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->where('created_id', $branch_id);
        $this->db->group_by('YEAR(publish_date), MONTH(publish_date)');
        $this->db->order_by('YEAR(publish_date) ASC, MONTH(publish_date) ASC');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getnoticeWeeklyReport($branch_id)
    {
        $this->db->select("publish_date as date,
            COUNT(CASE WHEN notices.visible_student = 'yes' THEN 1 END) as issue_books,
            COUNT(CASE WHEN notices.visible_staff = 'yes' THEN 1 END) as return_books,
        ");
        $this->db->from('notices');
        $this->db->where("publish_date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->where('created_id', $branch_id);
        $this->db->group_by('publish_date');
        //$this->db->order_by('YEAR(publish_date) ASC, MONTH(publish_date) ASC');
        $query = $this->db->get();
        return $query->result_array();
    }

    // public function getproductSellvs($branch_id)
    // {
    //     $this->db->select('MONTH(date) AS month,
    //         COUNT(CASE WHEN staff_attendance.staff_attendance_type_id = 1 THEN 1 END) as issue_books,
    //         COUNT(CASE WHEN staff_attendance.staff_attendance_type_id = 4 THEN 1 END) as return_books,
    //     ');
    //     $this->db->from('staff_attendance');
    //     $this->db->where('fk_branchID', $branch_id);
    //     $this->db->where('date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
    //     $this->db->group_by('YEAR(date), MONTH(date)');
    //     $this->db->order_by('YEAR(date) ASC, MONTH(date) ASC');
    //     $query = $this->db->get();
    //     return $query->result_array();
    // }
    public function exammonthlyreport($branch_id)
    {
        $this->db->select('MONTH(exam_name.start_date) AS month, COUNT(id) AS total_amnount');
        $this->db->from('exam_name');
        $this->db->where('exam_name.fk_branchID', $branch_id);
        $this->db->where('exam_name.start_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)');
        $this->db->group_by('YEAR(exam_name.start_date), MONTH(exam_name.start_date)');
        $this->db->order_by('YEAR(exam_name.start_date) ASC, MONTH(exam_name.start_date) ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function examweeklyReport($branch_id)
    {
        $this->db->select('exam_schedules.date_of_exam as date, COUNT(exam_schedules.id) AS admission_enquiry');
        $this->db->from('exam_name');
        $this->db->join('exam_schedules', 'exam_schedules.exam_id = exam_name.id');
        $this->db->where('exam_name.fk_branchID', $branch_id);
        $this->db->where("exam_schedules.date_of_exam >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->group_by('exam_schedules.date_of_exam');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getproductsellMonthlyreport($branch_id)
    {
        $this->db->select("MONTH(sell_product.date) AS month, SUM(sell_product.total_price) AS issue_books");
        $this->db->from('sell_product');
        $this->db->where('sell_product.date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)');
        $this->db->where('sell_product.fk_branchID', $branch_id);
        $this->db->where('sell_product.payment_status', 'paid');
        $this->db->group_by('YEAR(sell_product.date), MONTH(sell_product.date)');
        $this->db->order_by('YEAR(sell_product.date) ASC, MONTH(sell_product.date) ASC');
        $query = $this->db->get();
        $result_array = $query->result_array();
        return $result_array;
    }

    public function getproductbuyMonthlyreport($branch_id)
    {
        $this->db->select("MONTH(purchase_product.date) AS month, SUM(purchase_product.total_price) AS return_books");
        $this->db->from('purchase_product');
        $this->db->where('purchase_product.date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)');
        $this->db->where('purchase_product.fk_branchID', $branch_id);
        $this->db->group_by('YEAR(purchase_product.date), MONTH(purchase_product.date)');
        $this->db->order_by('YEAR(purchase_product.date) ASC, MONTH(purchase_product.date) ASC');
        $query = $this->db->get();
        return $query->result_array();
        //print_r($query->result_array());exit;

    }

    public function getproductsellWeeklyreport($branch_id)
    {
        $this->db->select('sell_product.date as date, SUM(sell_product.total_price) AS issue_books');
        $this->db->from('sell_product');
        $this->db->where('sell_product.fk_branchID', $branch_id);
        $this->db->where('sell_product.payment_status', 'paid');
        $this->db->where("sell_product.date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->group_by('sell_product.date');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getproductbuyWeeklyreport($branch_id)
    {
        $this->db->select('purchase_product.date as date, SUM(purchase_product.total_price) AS return_books');
        $this->db->from('purchase_product');
        $this->db->where('purchase_product.fk_branchID', $branch_id);
        $this->db->where("purchase_product.date >= DATE_SUB(NOW(),INTERVAL 7 DAY)", NULL, FALSE);
        $this->db->group_by('purchase_product.date');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }

    }
}
