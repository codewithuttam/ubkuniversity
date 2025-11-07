<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Dashboard_model extends CI_Model
{
	function __construct()
	{
		$this->load->database();
		parent::__construct();
	}
	public function gettotalstudent($branchID,$active_session)
	{
		$this->db->select('students.id');
		$this->db->from('students');
		$this->db->join('student_session', 'student_session.student_id = students.id');
		$this->db->where('students.created_by', $branchID);
		$this->db->where('student_session.session_id', $active_session);
		$this->db->where('students.is_active', 'yes');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $result;
		} else {
			return 0;
		}
	}
	public function gettotalstaff($branchID)
	{
		$this->db->select('staff.id');
		$this->db->from('staff');
		$this->db->where('fk_branchID', $branchID);
		$this->db->where('status', 'Active');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $result;
		} else {
			return 0;
		}
	}
	public function branchStatus($branchID)
	{
		$this->db->select('branch_id,status');
		$this->db->from('branch');
		$this->db->where('branch_id', $branchID);
		$query = $this->db->get();
		return $query->result_array();
	}
	public function gettotalteacher($branchID)
	{
		$this->db->select('staff.id');
		$this->db->from('staff');
		$this->db->where('fk_branchID', $branchID);
		$this->db->where('fk_roleid', '3');

		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $result;
		} else {
			return 0;
		}
	}
	public function todayattendenceCount($branchID)
	{
		$currentDate = date('Y-m-d');
		$this->db->join('student_session', 'student_session.id = student_attendences.student_session_id', 'inner');
		$this->db->where('student_session.fk_createdby', $branchID);
		$this->db->where('student_attendences.date', $currentDate);
		$this->db->where('student_attendences.attendence_type_id', 1);
		$this->db->from('student_attendences');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $result;
		} else {
			return 0;
		}
	}
	public function todayabsentCount($branchID)
	{
		$currentDate = date('Y-m-d');
		$this->db->join('student_session', 'student_session.id = student_attendences.student_session_id', 'inner');
		$this->db->where('student_session.fk_createdby', $branchID);
		$this->db->where('student_attendences.date', $currentDate);
		$this->db->where('student_attendences.attendence_type_id', 4);
		$this->db->from('student_attendences');
		$query = $this->db->get();
		$result = $query->num_rows();
		if ($result > 0) {
			return $result;
		} else {
			return 0;
		}
	}
	public function teacherAttendanceCount($branchID, $teacher = NULL)
	{
		$currentDate = date('Y-m-d');
		$this->db->select('COUNT(DISTINCT(staff_attendance.staff_id)) as total_teachers_present');
		$this->db->from('staff');
		$this->db->join('staff_attendance', 'staff_attendance.staff_id = staff.id', 'inner');
		if ($teacher != NULL) {
			$this->db->where('staff.fk_roleid', $teacher);
		}
		$this->db->where('staff.fk_branchID', $branchID);
		$this->db->where('staff_attendance.date', $currentDate);
		$this->db->where('staff_attendance.staff_attendance_type_id', 1);
		$query = $this->db->get();
		$result = $query->row();

		if ($result && $result->total_teachers_present !== null) {
			return $result->total_teachers_present;
		} else {
			return 0;
		}
	}
	public function teacherabsentCount($branchID, $teacher = 3)
	{
		$currentDate = date('Y-m-d');
		$this->db->select('COUNT(*) as total_teachers_present');
		$this->db->from('staff');
		$this->db->join('staff_attendance', 'staff_attendance.staff_id = staff.id', 'inner');
		if ($teacher != NULL) {
			$this->db->where('staff.fk_roleid', $teacher);
		}
		$this->db->where('staff.fk_branchID', $branchID);
		$this->db->where('staff_attendance.date', $currentDate);
		$this->db->where('staff_attendance.staff_attendance_type_id', 4);

		$query = $this->db->get();
		$result = $query->row();

		if ($result && $result->total_teachers_present !== null) {
			return $result->total_teachers_present;
		} else {
			return 0;
		}
	}

	public function getmonthlyexpense($branchID)
	{
		$currentYear = date('Y');
		$currentMonth = date('m');
		$currentMonthYear = sprintf('%04d-%02d', $currentYear, $currentMonth);
		$this->db->select('SUM(transactions.transaction_amount) as total_amount');
		$this->db->from('transactions');
		$this->db->join('transaction_expense', 'transaction_expense.fk_transaction_id = transactions.id');
		$this->db->join('expenses', 'expenses.id = transaction_expense.fk_expense_id');
		$this->db->where('expenses.fk_branchID', $branchID);
		$this->db->where('transactions.trans_type', 'Debit');
		$this->db->where('DATE_FORMAT(transactions.transaction_date, "%Y-%m") =', "'$currentMonthYear'", false);
		$query = $this->db->get();
		$result = $query->row();
		if ($result && $result->total_amount !== null) {
			return $result->total_amount;
		} else {
			return 0;
		}
	}

	public function getmonthlyincome($branchID)
	{
		$currentYear = date('Y');
		$currentMonth = date('m');
		$currentMonthYear = sprintf('%04d-%02d', $currentYear, $currentMonth);

		$this->db->select('SUM(transactions.transaction_amount) as total_amount');
		$this->db->from('transactions');
		$this->db->join('transaction_income', 'transaction_income.fk_transaction_id = transactions.id');
		$this->db->join('income', 'income.id = transaction_income.fk_income_id');
		$this->db->where('income.fk_branchID', $branchID);
		$this->db->where('DATE_FORMAT(transactions.transaction_date, "%Y-%m") =', "'$currentMonthYear'", false);
		$this->db->where('transactions.trans_type =', 'Credit');
		$query = $this->db->get();
		$income_results = $query->result_array();
		$incomeamount = $income_results[0]['total_amount'];
		$this->db->select('SUM(transactions.transaction_amount) as total_amount');
		$this->db->from('transactions');
		$this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
		$this->db->join('fee_receipt', 'fee_receipt.id = transaction_fee_collection.receipt_id');
		$this->db->where('DATE_FORMAT(transactions.transaction_date, "%Y-%m") =', "'$currentMonthYear'", false);
		$this->db->where('transactions.trans_type', 'Credit');
		$this->db->where('fee_receipt.fk_branchID', $branchID);

		$query = $this->db->get();
		$fee_collection_results = $query->result_array();
		$amount = $fee_collection_results[0]['total_amount'];
		$totalincome = $incomeamount + $amount;
		//print_r($combined_results);
		return $totalincome;
	}

	public function gettodayexpense($branchID)
	{
		$today = date('Y-m-d');

		$this->db->select('SUM(transactions.transaction_amount) as total_amount');
		$this->db->from('transactions');
		$this->db->join('transaction_expense', 'transaction_expense.fk_transaction_id = transactions.id');
		$this->db->join('expenses', 'expenses.id = transaction_expense.fk_expense_id');
		$this->db->where('expenses.fk_branchID', $branchID);
		$this->db->where('transactions.trans_type', 'Debit');
		$this->db->where("DATE(transactions.transaction_date)", $today);
		$query = $this->db->get();

		$result = $query->row();

		if ($result && $result->total_amount !== null) {
			return $result->total_amount;
		} else {
			return 0;
		}
	}

	public function gettodayincome($branchID)
	{
		$today = date("Y-m-d");
		$this->db->select('SUM(transactions.transaction_amount) as total_amount');
		$this->db->from('transactions');
		$this->db->join('transaction_income', 'transaction_income.fk_transaction_id = transactions.id');
		$this->db->join('income', 'income.id = transaction_income.fk_income_id');
		$this->db->where('income.fk_branchID', $branchID);
		$this->db->where("DATE(transactions.transaction_date)", $today);
		$this->db->where('transactions.trans_type =', 'Credit');
		$query = $this->db->get();
		$income_results = $query->result_array();
		$incomeamount = $income_results[0]['total_amount'];
		$this->db->select('SUM(transactions.transaction_amount) as total_amount');
		$this->db->from('transactions');
		$this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
		$this->db->join('fee_receipt', 'fee_receipt.id = transaction_fee_collection.receipt_id');
		$this->db->where("DATE(transactions.transaction_date)", $today);
		$this->db->where('transactions.trans_type', 'Credit');
		$this->db->where('fee_receipt.fk_branchID', $branchID);
		$query = $this->db->get();
		$fee_collection_results = $query->result_array();
		$amount = $fee_collection_results[0]['total_amount'];
		$totalincome = $incomeamount + $amount;
		//print_r($combined_results);
		return $totalincome;
	}

	public function monthlyFeesTotal($branchID)
	{
		$currentMonthYear = date('Y-m');
		$this->db->select('SUM(emi.amount) as total_amount');
		$this->db->from('admission_details');
		$this->db->join('emi', 'emi.fk_admission_id = admission_details.id', 'inner');
		$this->db->where('admission_details.fk_branchID', $branchID);
		$this->db->where('emi.status', 'paid');
		$this->db->where('emi.payment_date >=', $currentMonthYear . '-01');
		$this->db->where('emi.payment_date <', date('Y-m-d', strtotime($currentMonthYear . '-01 +1 month')));

		$query = $this->db->get();
		$result = $query->row();

		if ($result && $result->total_amount !== null) {
			return $result->total_amount;
		} else {
			return 0;
		}
	}

	public function totalnumberoffine($branchID)
	{
		$currentMonthYear = date('Y-m');


		$query = $this->db->get();
		$result = $query->row();

		if ($result && $result->total_amount !== null) {
			return $result->total_amount;
		} else {
			return 0;
		}
	}
	public function getIncomeAndFeeCollectionForBranch($branch_id)
	{
		$this->db->select("MONTH(transactions.transaction_date) AS month, SUM(transactions.transaction_amount) AS issue_books");
		$this->db->from('transactions');
		$this->db->join('transaction_income', 'transaction_income.fk_transaction_id = transactions.id');
		$this->db->join('income', 'income.id = transaction_income.fk_income_id');
		$this->db->where('transactions.transaction_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)');
		$this->db->where('transactions.trans_type', 'Credit');
		$this->db->where('income.fk_branchID', $branch_id);
		$this->db->group_by('YEAR(transactions.transaction_date), MONTH(transactions.transaction_date)');
		$this->db->order_by('YEAR(transactions.transaction_date) ASC, MONTH(transactions.transaction_date) ASC');
		$query = $this->db->get();
		$income_results = $query->result_array();
		$this->db->select("MONTH(transactions.transaction_date) AS month, SUM(transactions.transaction_amount) AS issue_books");
		$this->db->from('transactions');
		$this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
		$this->db->join('fee_receipt', 'fee_receipt.id = transaction_fee_collection.receipt_id');
		$this->db->where('transactions.transaction_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)');
		$this->db->where('transactions.trans_type', 'Credit');
		$this->db->where('fee_receipt.fk_branchID', $branch_id);
		$this->db->group_by('YEAR(transactions.transaction_date), MONTH(transactions.transaction_date)');
		$this->db->order_by('YEAR(transactions.transaction_date) ASC, MONTH(transactions.transaction_date) ASC');
		$query = $this->db->get();
		$fee_collection_results = $query->result_array();
		$merged_results = [];
		$merged_results = array_reduce(
			array_merge_recursive($income_results, $fee_collection_results),
			function ($carry, $item) {
				$month = $item['month'];
				$carry[$month]['month'] = $month;
				$carry[$month]['issue_books'] = ($carry[$month]['issue_books'] ?? 0) + $item['issue_books'];
				return $carry;
			},
			[]
		);

		$result_array = array_values($merged_results);

		return $result_array;
	}

	public function getExpenseForBranch($branch_id)
	{
		$this->db->select("MONTH(transactions.transaction_date) AS month, SUM(transactions.transaction_amount) AS return_books");
		$this->db->from('transactions');
		$this->db->join('transaction_expense', 'transaction_expense.fk_transaction_id = transactions.id');
		$this->db->join('expenses', 'expenses.id = transaction_expense.fk_expense_id');
		$this->db->where('transactions.transaction_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)');
		$this->db->where('transactions.trans_type', 'Debit');
		$this->db->where('expenses.fk_branchID', $branch_id);
		$this->db->group_by('YEAR(transactions.transaction_date), MONTH(transactions.transaction_date)');
		$this->db->order_by('YEAR(transactions.transaction_date) ASC, MONTH(transactions.transaction_date) ASC');
		$query = $this->db->get();
		return $query->result_array();
	}

	public function getpaymentreceivePiechartforAdmin($adminID, $academy_session_id)
	{
		$today = date("Y-m-d");
		$onemonths = date("Y-m-d", strtotime("-30 days"));
		$this->db->select('SUM(fee_receipt.receipt_amount) as total_amount, fee_receipt.payment_mode');
		$this->db->from('fee_receipt');
		$this->db->where('fee_receipt.fk_branchID', $adminID);
		$this->db->where('fee_receipt.academy_session_id', $academy_session_id);
		$this->db->where('fee_receipt.payment_status', 'paid');
		$this->db->group_by('fee_receipt.payment_mode');
		$query = $this->db->get();
		if ($query->num_rows() > 0) {
			return $query->result_array();
		} else {
			return false;
		}
	}
	public function branchNotificationCount($branchID)
	{

		$this->db->from('branch_notification');
		$this->db->group_start();
		$this->db->where('fk_branchID', $branchID);
		$this->db->or_where('notify_to', 'all');
		$this->db->group_end();
		$this->db->where('status', 'active');
		$count = $this->db->count_all_results();
		return $count;
	}
	public function getDetailsBranchNotification($branchId)
	{
		$this->db->select('*');
		$this->db->from('branch_notification');
		$this->db->group_start();
		$this->db->where('fk_branchID', $branchId);
		$this->db->or_where('notify_to', 'all');
		$this->db->group_end();
		$this->db->where('status', 'active');
		$query = $this->db->get();
		return $query->result_array();
	}
}
