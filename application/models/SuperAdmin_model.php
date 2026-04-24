<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class SuperAdmin_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function superadminLogin($email)
    {
        $this->db->select('*');
        $this->db->from('super_admin');
        $this->db->where('email_id', $email);
        $query = $this->db->get();
        // echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function insert_branch_details($table, $data)
    {
        $email = $data['email_id'];
        $this->db->select('*');
        $this->db->from('super_admin');
        $this->db->where('email_id', $email);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return false;
        } else {
            $insert = $this->db->insert($table, $data);
            return $this->db->insert_id();
        }
    }
    public function fetchdropdownlist($table)
    {
        $this->db->select('*');
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function common_insert($table, $data)
    {
        $insert = $this->db->insert($table, $data);
        return $this->db->insert_id();
    }
    public function common_update($table, $array, $condition)
    {
        $this->db->set($array);
        $this->db->where($condition);
        $this->db->update($table);
        return TRUE;
    }
    public function common_delete($id, $table)
    {
        $this->db->where('id', $id);
        $this->db->delete($table);
        return $this->db->affected_rows();
    }
    public function fetchalltable($table, $offset, $perPage)
    {

        $query = $this->db->get($table, $perPage, $offset);

        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTotalRows($table)
    {
        return $this->db->count_all($table);
    }
    public function insert_branch_details2($table, $data)
    {
        $email = $data['email_id'];
        $this->db->select('*');
        $this->db->from('branch');
        $this->db->where('email', $email);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return false;
        } else {
            $insert = $this->db->insert($table, $data);
            return $this->db->insert_id();
        }
    }

    // public function permissionadd($table, $data)
    // {
    //     $this->db->select('*');
    //     $this->db->from($table);
    //     $query = $this->db->get();
    //     $result = $query->num_rows();
    //     if ($result > 0) {
    //         $insert = $this->db->insert($table, $data);
    //         return $this->db->insert_id();
    //     } else {
    //         return false;
    //     }    
    // }

    public function fetchroledropdown()
    {
        $this->db->select('name as label,id as value');
        $this->db->from('roles');
        $this->db->where('is_active', 1);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    // public function checkpermission($table,$roleID,$menuID)
    // {

    //     $this->db->select('*');
    //     $this->db->from ($table);
    //     $this->db->where('role_id',$roleID);
    //     $this->db->where('fk_menuId',$menuID);
    //     $query = $this->db->get();
    //     $result = $query->num_rows();
    //     if($result>0)
    //     {
    //         return $query->result_array();
    //     }
    //     else{ 
    //         return false;
    //     }
    // }

    public function addAdmin($userDetails)
    {
        $this->db->select('*');
        $this->db->from('admin');
        $this->db->where('email_id', $userDetails['email_id']);
        $query = $this->db->get();
        $result = $query->num_rows();
        // print_r($result); exit;
        if ($result > 0) {
            return false;
        } else {
            $insert = $this->db->insert('admin', $userDetails);
            return $this->db->insert_id();
        }
    }
    public function updateadmin($userDetails, $adminID, $id)
    {
        $this->db->select('*');
        $this->db->from('admin');
        $this->db->where('id', $adminID);
        $this->db->where('created_by', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->set($userDetails);
            $this->db->where('id', $adminID);
            $this->db->update('admin');
            return TRUE;
        } else {
            return false;
        }
    }
    public function updatestatus($id, $status)
    {
        $data = array();
        if ($status == "active") {
            $data['status'] = "deactive";
        } elseif ($status == "deactive") {
            $data['status'] = "active";
        }
        $this->db->set($data);
        $this->db->where('id', $id);
        $this->db->update('admin');
        return TRUE;
    }


    public function deletepermission($roleID)
    {
        $this->db->select('*');
        $this->db->from('role_permssion');
        $this->db->where('role_id', $roleID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->where('role_id', $roleID);
            $this->db->delete('role_permssion');
            return true;
        } else {
            return true;
        }
    }

    public function getMenu($role_id)
    {
        $this->db->select('menu_id');
        $this->db->from('role_permssion');
        $this->db->where('role_id', $role_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getadminDropdown($id)
    {
        $this->db->select('id as value, CONCAT("first_name" , "last_name") as label');
        $this->db->from('admin');
        $this->db->where('created_by', $id);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getadminPermission($id)
    {
        $this->db->select('menu_id');
        $this->db->from('admin_permission');
        $this->db->where('fk_admin_id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $ids = array_column($query->result_array(), 'menu_id');
            return $ids;
        } else {
            return false;
        }
    }
    public function getadminPermissionwithValue($adminID)
    {
        $this->db->select('menus.name');
        $this->db->from('admin_permission');
        $this->db->join('menus', 'menus.menu_id = admin_permission.menu_id');
        $this->db->where('admin_permission.fk_admin_id', $adminID);
        $query = $this->db->get();
        // print_r($query->result_array());
        $result = $query->num_rows();
        if ($result > 0) {
            $ids = array_column($query->result_array(), 'name');
            return $ids;
        } else {
            return false;
        }
    }

    public function getadminData($id, $offset, $perPage)
    {
        $this->db->select('admin.id, CONCAT(admin.first_name, " ", admin.last_name) AS full_name');
        $this->db->select('IFNULL(branch_count.total_branch, 0) AS total_branch');
        $this->db->select('IFNULL(student_count.total_student, 0) AS total_student');
        $this->db->from('admin');

        $this->db->join('(SELECT fk_admin_id, COUNT(branch_id) AS total_branch FROM branch GROUP BY fk_admin_id) as branch_count', 'admin.id = branch_count.fk_admin_id', 'left');

        $this->db->join('(SELECT branch.fk_admin_id, COUNT(students.id) AS total_student FROM branch LEFT JOIN students ON students.created_by = branch.branch_id GROUP BY branch.fk_admin_id) as student_count', 'admin.id = student_count.fk_admin_id', 'left');

        $this->db->where('admin.created_by', $id);
        $this->db->limit((int)$perPage, (int)$offset);

        $query = $this->db->get();

        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getbranchData($adminID)
    {
        $today = date("Y-m-d");
        $this->db->select('branch.branch_id, branch_name, COUNT(DISTINCT staff.id) as total_staff, COUNT(DISTINCT students.id) as total_student');
        $this->db->select('COALESCE(income.total_income, 0) as total_income', false);
        $this->db->select('COALESCE(expense.total_expense, 0) as total_expense', false);
        $this->db->from('branch');
        $this->db->where('branch.fk_admin_id', $adminID);
        $this->db->where('students.is_active', 'yes');
        $this->db->join('students', 'students.created_by = branch.branch_id', 'left');
        $this->db->join('staff', 'staff.fk_branchID = branch.branch_id', 'left');
        $this->db->join('(SELECT fk_branchID, SUM(transaction_amount) as total_income FROM transaction WHERE trans_type = "Credit" AND DATE(transaction_date) = "' . $today . '" GROUP BY fk_branchID) as income', 'income.fk_branchID = branch.branch_id', 'left');
        $this->db->join('(SELECT fk_branchID, SUM(transaction_amount) as total_expense FROM transaction WHERE trans_type = "Debit" AND DATE(transaction_date) = "' . $today . '" GROUP BY fk_branchID) as expense', 'expense.fk_branchID = branch.branch_id', 'left');
        $this->db->group_by('branch.branch_id');
        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getSchoolDataByAdminId($adminId)
    {
        $this->db->select('COUNT(*) as total');
        $this->db->from('students');
        $this->db->join('branch', 'branch.branch_id = students.created_by');
        $this->db->where('branch.fk_admin_id', $adminId);
        $this->db->where('students.is_active', 'yes');
        $query = $this->db->get();
        // echo $this->db->last_query();exit;
        $result = $query->row_array();

        return $result['total'];
    }

    public function getStudentCountBySchool($branchID,$active_session)
    {
    
        $this->db->select('COUNT(*) as total');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_session.session_id', $active_session);
        $this->db->where('students.is_active', 'yes');
        $query = $this->db->get();
        $result = $query->row_array();
        return $result['total'];    
    }

    public function getDataByIds($table, $column, $find_array, $condition = null)
    {
        $this->db->select('*');
        $this->db->from($table);

        $this->db->where_in($column, $find_array);
        if ($condition != null) {
            $this->db->where($condition);
        }
        $query = $this->db->get();
        // echo $this->db->last_query();exit;
        $result = $query->result_array();
        return $result;
    }

    public function getPaidAgentSchoolDetails($condition)
    {
        $this->db->select('s_pay.receipt_no as school_receipt_no, s_pay.receipt_date as school_receipt_date');
        $this->db->from('paying_monthly_payments as s_pay');
        $this->db->join('agent_payment_invoice as a_pay', 's_pay.id = a_pay.fk_paid_school_invoice_id');
        $this->db->where($condition);
        $query = $this->db->get();
        // echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getDropDownCommon($table, $label)
    {
        $this->db->select($label . " as label,id as value");
        $this->db->from($table);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function paymonthlyBill($insert_array, $data)
    {
        if (is_array($data)) {
            $no_months_payments = count($data);
            $this->db->trans_start();
            $this->db->trans_strict(FALSE);
            $this->db->select('id');
            $this->db->from('paying_monthly_payments');
            $this->db->where('client_transaction_id', $insert_array['client_transaction_id']);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $this->db->trans_commit();
                return true;
            } else {
                $this->db->insert('paying_monthly_payments', $insert_array);
                $inserted_id = $this->db->insert_id();
                foreach ($data as $d) {
                    $paying_monthly_payment_details = array(
                        'fk_branchID' => $insert_array['fk_branchID'],
                        'monthly_schedule_payment_date' => $d['payment_month'],
                        'fk_paying_monthly_id' => $inserted_id,
                        'fk_adminID' => $insert_array['fk_admin_id'],
                        'recived_amount' => $d['amount'],
                    );
                    $this->db->insert('monthly_payments_invoice', $paying_monthly_payment_details);
                }
                $this->db->select('admin_commission,next_payment_date,created_at');
                $this->db->from('branch');
                $this->db->where('branch.branch_id', $insert_array['fk_branchID']);
                $query = $this->db->get();
                $data = $query->row_array();
                $previous_payment_date = $data['next_payment_date'];
                if ($previous_payment_date == null) {
                    $previous_payment_date =  date('Y-m-d', strtotime($data['created_at']));
                }
                $date = new DateTime($previous_payment_date);
                $date->modify('+' . $no_months_payments . ' month');
                $previous_payment_date = $date->format('Y-m-d');
                $this->db->update('branch', array('next_payment_date' => $previous_payment_date), array('branch_id' => $insert_array['fk_branchID']));
                //print_r($data);exit;
                $commission_percent = $data['admin_commission'];
                if ($commission_percent != 0 || $commission_percent != null) {
                    $commission_amount = $insert_array['payment_amount'] * ($commission_percent / 100);
                    $rand = rand(1000, 9999);
                    $dateObj = new DateTime($insert_array['receipt_date']);
                    $formatted_date = $dateObj->format('m/y');
                    $receipt_no = "UBK/PAY/" . $rand . "/" . $formatted_date;
                    $insert_array = array(
                        'fk_agent_id' => $insert_array['fk_admin_id'],
                        'fk_branchID' =>  $insert_array['fk_branchID'],
                        'receipt_date' => $insert_array['receipt_date'],
                        'receipt_no' => $receipt_no,
                        'agent_commission' => $commission_amount,
                        'fk_paying_monthly_payments' => $inserted_id,
                        'status' => 'Due'
                    );
                    $this->db->insert('paying_agent_commission', $insert_array);
                }
                if ($this->db->trans_status() === FALSE) {
                    $this->db->trans_rollback();
                    return false;
                } else {
                    $this->db->trans_commit();
                    return true;
                }
            }
        }
    }
    public function uniqueInvoiceCheck($table, $condition)
    {
        $this->db->select('*');
        $this->db->where($condition);
        $this->db->from($table);
        $query = $this->db->get();
        // echo $this->db->last_query(); exit;
        $result =  $query->result_array();

        if (count($result) > 0) {
            return true;
        } else {
            return false;
        }
    }

    public function fetch_all_as($table, $selection, $conditions = null)
    {
        $this->db->select($selection);
        if ($conditions !== null && !empty($conditions)) {
            if (is_array($conditions)) {
                $this->db->where($conditions);
            } else if (is_string($conditions)) {
                $this->db->where($conditions);
            }
        }
        $this->db->from($table);
        $query = $this->db->get();
        $result =  $query->result_array();

        if (count($result) > 0) {
            return $result;
        } else {
            return false;
        }
    }


    public function totalCount($table, $conditions = null)
    {
        if ($conditions !== null && !empty($conditions)) {
            if (is_array($conditions)) {
                $this->db->where($conditions);
            } else if (is_string($conditions)) {
                $this->db->where($conditions);
            }
            $count = $this->db->count_all_results($table);
        } else {
            $count = $this->db->count_all($table);
        }

        return ($count > 0) ? $count : 0;
    }

    public function totalCountColumn($table, $column, $conditions = null)
    {
        $this->db->select("COUNT($column) as total");
        $this->db->from($table);
        if ($conditions !== null && !empty($conditions)) {
            if (is_array($conditions)) {
                $this->db->where($conditions);
            } else if (is_string($conditions)) {
                $this->db->where($conditions);
            }
        }
        $query = $this->db->get();
        $result = $query->row();

        return $result->total ? $result->total : 0;
    }

    public function sumColumn($table, $column, $conditions = null)
    {
        $this->db->select("SUM($column) as total");
        $this->db->from($table);

        if ($conditions !== null && !empty($conditions)) {
            if (is_array($conditions)) {
                $this->db->where($conditions);
            } else {
                $this->db->where($conditions);
            }
        }

        $query = $this->db->get();
        $result = $query->row();

        return $result->total ? $result->total : 0;
    }
    public function existingPayments($branch_id)
    {
        $this->db->select('paying_monthly_payments.*,monthly_payments_invoice.monthly_schedule_payment_date,monthly_payments_invoice.recived_amount');
        $this->db->from('paying_monthly_payments');
        $this->db->join('monthly_payments_invoice', 'monthly_payments_invoice.fk_paying_monthly_id = paying_monthly_payments.id');
        $this->db->where('paying_monthly_payments.fk_branchID', $branch_id);
        //$this->db->where('paying_monthly_payments.fk_admin_id', $adminid);
        $this->db->order_by('monthly_payments_invoice.monthly_schedule_payment_date', 'asc');
        $query = $this->db->get();
        $row = $query->num_rows();
        if ($row > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getAgentPaymentsPerSchool($adminid)
    {
        $this->db->select('paying_agent_commission.*,branch.branch_name,branch.location_name,branch.per_student_cost,branch.admin_commission,paying_monthly_payments.payment_amount,');
        $this->db->from('paying_agent_commission');
        $this->db->join('branch', 'branch.branch_id = paying_agent_commission.fk_branchID');
        $this->db->join('paying_monthly_payments', 'paying_monthly_payments.id = paying_agent_commission.fk_paying_monthly_payments');
        $this->db->where('paying_agent_commission.fk_agent_id', $adminid);
        $this->db->order_by('paying_agent_commission.created_at', 'desc');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function payingAgentCommission($params)
    {

        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $payment_status = $params['payment_status'];
        $data = json_decode($params['data'], true);
        $notes = $params['notes'];
        $attchement = $params['attchement'];
        foreach ($data as $key => $value) {
            $id = $value['id'];
            $arr = array(
                'status' => $payment_status,
                'notes' => $notes,
                'payment_mode' => 'upi',
                'attachment' => $attchement,
            );
            $this->db->where('id', $id);
            $this->db->update('paying_agent_commission', $arr);
        }

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
}
