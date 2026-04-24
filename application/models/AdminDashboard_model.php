
<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class AdminDashboard_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function getincomePiechart($adminID)
    {
        $today = date("Y-m-d");
        $date7DaysAgo = date("Y-m-d", strtotime("-6 days"));
        $this->db->select('SUM(transactions.transaction_amount) as total_amount, income_head.income_category');
        $this->db->from('transactions');
        $this->db->join('transaction_income', 'transaction_income.fk_transaction_id = transactions.id');
        $this->db->join('income', 'income.id = transaction_income.fk_income_id');
        $this->db->join('income_head', 'income_head.id = income.inc_head_id');
        $this->db->join('branch', 'branch.branch_id = income.fk_branchID', 'left');
        $this->db->where('branch.fk_admin_id', $adminID);
        $this->db->where("DATE(transactions.transaction_date) BETWEEN '$date7DaysAgo' AND '$today'");
        $this->db->where('transactions.trans_type =','Credit');
        $this->db->group_by('income_head.income_category');
        $query = $this->db->get();
        $income_results = $query->result_array();
        $this->db->select('SUM(transactions.transaction_amount) as total_amount');
        $this->db->from('transactions');
        $this->db->join('transaction_fee_collection', 'transaction_fee_collection.fk_transaction_id = transactions.id');
        $this->db->join('fee_receipt', 'fee_receipt.id = transaction_fee_collection.receipt_id');
        $this->db->join('branch', 'branch.branch_id = fee_receipt.fk_branchID', 'left');
        $this->db->where("DATE(transactions.transaction_date) BETWEEN '$date7DaysAgo' AND '$today'");
        $this->db->where('transactions.trans_type', 'Credit');
        $this->db->where('branch.fk_admin_id', $adminID);
        $query = $this->db->get();
        $fee_collection_results = $query->result_array();
        $amount = $fee_collection_results[0]['total_amount'];
        $fee_collection_results = [
            [
                'total_amount' => $amount,
                'income_category' => 'Fees Collection'
            ]
        ];
        $combined_results = array_merge($income_results, $fee_collection_results);
        return $combined_results;
    }
    public function getexpensePiechart($adminID)
    {
        $today = date("Y-m-d");
        $date7DaysAgo = date("Y-m-d", strtotime("-6 days"));

        $this->db->select('SUM(transactions.transaction_amount) as total_amount, expense_head.exp_category');
        $this->db->from('transactions');
        $this->db->join('transaction_expense', 'transaction_expense.fk_transaction_id = transactions.id');
        $this->db->join('expenses', 'expenses.id = transaction_expense.fk_expense_id');
        $this->db->join('expense_head', 'expense_head.id = expenses.exp_head_id');
        $this->db->join('branch', 'branch.branch_id = expenses.fk_branchID', 'left');
        $this->db->where('branch.fk_admin_id', $adminID);
        $this->db->where('transactions.trans_type', 'Debit');
        $this->db->where("DATE(transactions.transaction_date) BETWEEN '$date7DaysAgo' AND '$today'");
        $this->db->group_by('expense_head.exp_category');
        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getsalarybarchart($adminID)
    {
        $this->db->select('MONTH(staff_payslip.payment_date) AS month, SUM(staff_payslip.net_salary) AS amount');
        $this->db->from('staff_payslip');
        $this->db->join('branch', 'branch.branch_id = staff_payslip.fk_branchID');
        $this->db->where('branch.fk_admin_id', $adminID);
        $this->db->where('staff_payslip.status','paid');
        $this->db->where('staff_payslip.payment_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)');
        $this->db->group_by('YEAR(staff_payslip.payment_date), MONTH(staff_payslip.payment_date)');
        $this->db->order_by('YEAR(staff_payslip.payment_date) ASC, MONTH(staff_payslip.payment_date) ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return array();
        }
    }
}
?>
