<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class IncomeExpenseModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchIncometable($branchID, $offset, $perPage)
    {
        $this->db->select('income.*,income_head.id as income_head_id,income_head.income_category,income_head.description,ledger.name as ledger_name,payment_ledger.name as payment_ledger_name,account_vouchers.voucher_no');
        $this->db->from('income');
        $this->db->where('income.fk_branchID', $branchID);
        $this->db->join('income_head', 'income_head.id = income.inc_head_id');
        $this->db->join('account_ledgers ledger', 'ledger.id = income.ledger_id', 'left');
        $this->db->join('account_ledgers payment_ledger', 'payment_ledger.id = income.payment_ledger_id', 'left');
        $this->db->join('account_vouchers', 'account_vouchers.id = income.voucher_id', 'left');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function addexpense($expense_data, $transactionData)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if ($this->db->insert('expenses', $expense_data)) {
            $incomeID = $this->db->insert_id();
            if ($this->db->insert('transactions', $transactionData)) {
                $tansactionID = $this->db->insert_id();
                $payment_reciept = array(
                    'fk_transaction_id' => $tansactionID,
                    'fk_expense_id' => $incomeID,
                    'expense_voucher_id' => 1,
                );
                if ($this->db->insert('transaction_expense', $payment_reciept)) {
                    if ($this->db->trans_status() === FALSE) {
                        $this->db->trans_rollback();
                        return false;
                    } else {
                        $this->db->trans_commit();
                        return $incomeID;
                    }
                } else {
                    return false;
                }
            } else {
                return false;
            }
        } else {
            return false;
        }
    }
    public function edit_expense($data, $id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if ($this->db->update('expenses', $data, array("id" => $id))) {
            $this->db->select('fk_transaction_id');
            $this->db->from('transaction_expense');
            $this->db->where('transaction_expense.fk_expense_id', $id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $row = $query->row();
                $transactionid = $row->fk_transaction_id;
                $this->db->update('transactions', array('transaction_amount' => $data['amount']), array("id" => $transactionid));
                if ($this->db->trans_status() === FALSE) {
                    $this->db->trans_rollback();
                    return false;
                } else {
                    $this->db->trans_commit();
                    return true;
                }
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    public function getExpenseVoucher($id)
    {
        $this->db->select('expenses.*,vendor.name as vendor_name,vendor.email,vendor.vendor_img,vendor.address,vendor.gst,vendor.cin_number,vendor.phone');
        $this->db->from('expenses');
        $this->db->where('expenses.id', $id);
        $this->db->join('vendor', 'vendor.id = expenses.fk_vendor_id', 'left');
        //$this->db->join('fee_receipt_info', 'fee_receipt_info.fk_branchID = expenses.fk_branchID');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function addincome($income_data, $transactionData)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if ($this->db->insert('income', $income_data)) {
            //print_r($transactionData);exit;
            $incomeID = $this->db->insert_id();
            if ($this->db->insert('transactions', $transactionData)) {
                $tansactionID = $this->db->insert_id();
                $payment_reciept = array(
                    'fk_transaction_id' => $tansactionID,
                    'fk_income_id' => $incomeID,
                    'income_voucher_id' => 1,
                );
                if ($this->db->insert('transaction_income', $payment_reciept)) {
                    if ($this->db->trans_status() === FALSE) {
                        $this->db->trans_rollback();
                        return false;
                    } else {
                        $this->db->trans_commit();
                        return $incomeID;
                    }
                } else {
                    return false;
                }
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    public function fetchExpensetable($branchID, $offset, $perPage)
    {
        $this->db->select('expenses.*,expense_head.id as expense_head_id,expense_head.exp_category,expense_head.description,ledger.name as ledger_name,payment_ledger.name as payment_ledger_name,account_vouchers.voucher_no as account_voucher_no');
        $this->db->from('expenses');
        $this->db->where('expenses.fk_branchID', $branchID);
        $this->db->join('expense_head', 'expense_head.id = expenses.exp_head_id');
        $this->db->join('account_ledgers ledger', 'ledger.id = expenses.ledger_id', 'left');
        $this->db->join('account_ledgers payment_ledger', 'payment_ledger.id = expenses.payment_ledger_id', 'left');
        $this->db->join('account_vouchers', 'account_vouchers.id = expenses.voucher_id', 'left');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTotalRowsofincome($branchID, $from_date, $to_date)
    {
        $this->db->select('*');
        $this->db->from('income');
        $this->db->where('income.fk_branchID', $branchID);
        $this->db->where('income.date >=', $from_date);
        $this->db->where('income.date <=', $to_date);
        $this->db->join('income_head', 'income_head.id = income.inc_head_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function fetchRowsofincome($branchID, $offset, $perPage, $from_date, $to_date)
    {
        $this->db->select('income.*,income_head.id as income_head_id,income_head.income_category,income_head.description');
        $this->db->from('income');
        $this->db->where('income.fk_branchID', $branchID);
        $this->db->where('income.date >=', $from_date);
        $this->db->where('income.date <=', $to_date);
        $this->db->join('income_head', 'income_head.id = income.inc_head_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTotalRowsofexpense($branchID, $from_date, $to_date)
    {
        $this->db->select('*');
        $this->db->from('expenses');
        $this->db->where('expenses.fk_branchID', $branchID);
        $this->db->where('expenses.date >=', $from_date);
        $this->db->where('expenses.date <=', $to_date);
        $this->db->join('expense_head', 'expense_head.id = expenses.exp_head_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function searchexpensebydate($branchID, $offset, $perPage, $from_date, $to_date)
    {
        $this->db->select('expenses.*,expense_head.id as expense_head,expense_head.exp_category,expense_head.description');
        $this->db->from('expenses');
        $this->db->where('expenses.fk_branchID', $branchID);
        $this->db->where('expenses.date >=', $from_date);
        $this->db->where('expenses.date <=', $to_date);
        $this->db->join('expense_head', 'expense_head.id = expenses.exp_head_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function incomeexpenseReportforAdmin($academy_session_id, $start_date, $end_date, $adminID)
    {
        $sql = "
            SELECT branch.branch_name, branch.location_name, branch.conatct_person,
                COALESCE(SUM(CASE WHEN transaction.trans_type = 'Credit' THEN transaction.transaction_amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN transaction.trans_type = 'Debit' THEN transaction.transaction_amount ELSE 0 END), 0) AS total_expense
            FROM branch
            LEFT JOIN transaction ON transaction.fk_branchID = branch.branch_id
                                AND transaction.transaction_date >= ? AND transaction.transaction_date <= ?
            WHERE branch.fk_admin_id = ?
            GROUP BY branch.branch_name
        ";

        $query = $this->db->query($sql, array($start_date, $end_date, $adminID));
        // echo $this->db->last_query();exit;
        if ($query) {
            $result = $query->result_array();
            return $result;
        } else {
            return false;
        }
    }
    public function deleteExpense($id)
    {
        $this->db->select('fk_transaction_id');
        $this->db->from('transaction_expense');
        $this->db->where('transaction_expense.fk_expense_id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $data = $query->row();
            $fk_transaction_id = $data->fk_transaction_id;



            $this->db->where('transaction_expense.fk_expense_id', $id);
            $this->db->delete('transaction_expense');

            $this->db->where('expenses.id', $id);
            $this->db->delete('expenses');

            $this->db->where('transactions.id', $fk_transaction_id);
            $this->db->delete('transactions');

            return true;
        } else {
            return false;
        }
    }
    public function deleteIncome($id)
    {
        $this->db->select('fk_transaction_id');
        $this->db->from('transaction_income');
        $this->db->where('transaction_income.fk_income_id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $data = $query->row();
            $fk_transaction_id = $data->fk_transaction_id;
            $this->db->where('transaction_income.fk_income_id', $id);
            $this->db->delete('transaction_income');

            $this->db->where('income.id', $id);
            $this->db->delete('income');

            $this->db->where('transactions.id', $fk_transaction_id);
            $this->db->delete('transactions');

            return true;
        } else {
            return false;
        }
    }
}
