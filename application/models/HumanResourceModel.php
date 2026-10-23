<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class HumanResourceModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchhumanresourcetables($table, $branchID, $offset, $perPage)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where($table . '.fk_branchID', $branchID);
        $this->db->group_by($table . '.id');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function humanresourceDropdown($table, $branchID)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where($table . '.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchleaveapplytables($branchID, $staffID = null, $offset = null, $perPage = null)
    {
        $this->db->select('*,staff_leave_request.id as id,leave_types.id as leavetype_id,leave_types.type as leavetype');
        $this->db->from('staff_leave_request');
        $this->db->where('staff_leave_request.fk_branchID', $branchID);
        if ($staffID != null) {
            $this->db->where('staff_leave_request.staff_id', $staffID);
        }
        $this->db->join('leave_types', 'leave_types.id = staff_leave_request.leave_type_id');
        if ($offset != null || $perPage != null) {
            // echo 1;exit;
            $this->db->order_by('staff_leave_request.date', 'DESC');
            $this->db->limit($perPage, $offset);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $query->result_array();
            } else {
                return false;
            }
        }
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }

    public function fetchleaverequesttables($branchID, $offset, $perPage)
    {
        $this->db->select('staff_leave_request.*,leave_types.id as leavetype_id,leave_types.type as leavetype,staff.employee_id, CONCAT(staff.name, " ", staff.surname) as full_name');
        $this->db->from('staff_leave_request');
        $this->db->where('staff_leave_request.fk_branchID', $branchID);
        $this->db->join('leave_types', 'leave_types.id = staff_leave_request.leave_type_id', 'left');
        $this->db->join('staff', 'staff.id = staff_leave_request.staff_id', 'left');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchstaffpayroll($Staff_id,$year,$month,$branchID)
    {
        $this->db->select('staff_id');
        $this->db->from('staff_payslip');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('year', $year);
        $this->db->where('month', $month);
        $this->db->where('status', 'paid');
        $subquery = $this->db->get_compiled_select();

        // Main query
        $this->db->select('staff_payroll.id,staff_payroll.*,staff_payslip.id as payslip_id,staff.employee_id, CONCAT(staff.name, " ", staff.surname) as full_name');
        $this->db->select("(CASE WHEN staff.id IN ($subquery) THEN 'paid' ELSE 'due' END) as status", false);
        $this->db->from('staff_payroll');
        $this->db->join('staff', 'staff.id = staff_payroll.fk_staffID', 'left');
        $this->db->join('staff_payslip', 'staff_payslip.staff_id = staff.id', 'left');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.id', $Staff_id);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        return $query->row_array();
        
    }

    public function getstaffpayrolldetails($id, $branchID, $year, $month)
    {
        $this->db->select('staff_id');
        $this->db->from('staff_payslip');
        $this->db->where('YEAR(payment_date)', $year);
        $this->db->where('staff_id', $id);
        $this->db->where('MONTH(payment_date)', $month);
        $this->db->where('status', 'paid');
        $subquery = $this->db->get_compiled_select();
        $this->db->select('staff_payroll.*, staff.employee_id, staff.fk_roleid, CONCAT(staff.name, " ", staff.surname) as full_name');
        $this->db->select("(CASE WHEN staff.id IN ($subquery) THEN 'paid' ELSE 'due' END) as status", false);
        $this->db->from('staff_payroll');
        $this->db->where('staff_payroll.fk_staffID', $id);
        $this->db->join('staff', 'staff.id = staff_payroll.fk_staffID', 'left');
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    // public function getstaffAllowenece($id, $branchID)
    // {
    //     $this->db->select('allowance.*, branch.branch_name');
    //     $this->db->from('allowance');
    //     $this->db->join('branch', 'branch.id=allowance.fk_branchID', 'LEFT');
    //     $this->db->where('allowance.fk_branchID', $branchID);
    //     $data['allownces'] = $this->db->get()->result_array();

    //     foreach ($data['allownces'] as $key => &$value) {
    //         $this->db->select('SUM(amount) AS totalAmount')
    //             ->from('salary_allowances')
    //             ->where('fk_allowanceId', $value['id'])
    //             ->where('fk_staffId', $id)
    //             ->group_by('fk_staffId');
    //         $totalAmount = $this->db->get_compiler_selection();
    //         $value['totalAmount'] = isset($totalAmount[0]->totalAmount)?$totalAmount[0]->totalAmount:0;
    //     }
    //     return $data;
    // }

    public function getstaffAllowenece($id, $branchID)
    {
        // echo $id;exit;
        $this->db->select('staff_payroll_allowances_dedection.*,setting_payroll_allowances_dedection.title,setting_payroll_allowances_dedection.type,setting_payroll_allowances_dedection.amount_type,setting_payroll_allowances_dedection.Amount as allownece_amount');
        $this->db->from('staff_payroll_allowances_dedection');
        $this->db->join('staff_payroll', 'staff_payroll.id=staff_payroll_allowances_dedection.fk_staff_payroll_id', 'LEFT');
        $this->db->join('setting_payroll_allowances_dedection', 'setting_payroll_allowances_dedection.id=staff_payroll_allowances_dedection.fk_allowances_dedection_id', 'LEFT');
        $this->db->where('staff_payroll.fk_staffID', $id);
        $this->db->where('setting_payroll_allowances_dedection.type', 'Allowances');

        $this->db->where('setting_payroll_allowances_dedection.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return null;
        }
    }
    public function getstaffdeduction($id, $branchID)
    {
        // echo $id;exit;
        $this->db->select('staff_payroll_allowances_dedection.*,setting_payroll_allowances_dedection.title,setting_payroll_allowances_dedection.type,setting_payroll_allowances_dedection.amount_type,setting_payroll_allowances_dedection.Amount as allownece_amount');
        $this->db->from('staff_payroll_allowances_dedection');
        $this->db->join('staff_payroll', 'staff_payroll.id=staff_payroll_allowances_dedection.fk_staff_payroll_id', 'LEFT');
        $this->db->join('setting_payroll_allowances_dedection', 'setting_payroll_allowances_dedection.id=staff_payroll_allowances_dedection.fk_allowances_dedection_id', 'LEFT');
        $this->db->where('staff_payroll.fk_staffID', $id);
        $this->db->where('setting_payroll_allowances_dedection.fk_branchID', $branchID);
        $this->db->where('setting_payroll_allowances_dedection.type', 'Dedection');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return null;
        }
    }

    public function stafftotalLeave($id, $branchID, $year, $month)
    {
        $this->db->select("SUM(staff_leave_request.leave_days) as total_leave");
        $this->db->from('staff_leave_request');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $id);
        $this->db->where('status', 'approved');
        $this->db->where('MONTH(date)', $month);
        $this->db->where('YEAR(date)', $year);
        $query = $this->db->get();

        $row = $query->row();

        if ($row) {
            return $row->total_leave;
        } else {
            return 0;
        }
    }

    public function getmonthlypayroleReport($role, $branchID, $month, $year)
    {
        $this->db->select('SUM(staff_payslip.tds) as total_tds,SUM(staff_payslip.esi) as total_esi, SUM(staff_payslip.pf) as total_pf, SUM(staff_payslip.net_salary) as total_net_salary');
        $this->db->from('staff_payslip');
        $this->db->join('staff', 'staff.id = staff_payslip.staff_id', 'left');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('MONTH(staff_payslip.payment_date)', $month);
        $this->db->where('YEAR(staff_payslip.payment_date)', $year);

        $query = $this->db->get();
        $result = $query->row();

        if ($result) {
            return $result;
        } else {
            return false;
        }
    }

    public function gettotalstaff($role, $branchID)
    {
        $this->db->select('id');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.fk_roleid', $role);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $ids = array_column($query->result_array(), 'id');
            return $ids;
        } else {
            return false;
        }
    }

    public function gettotalstaffforPayrole($role,$branchID,$year_month)
    {
        // echo $curDateMonth;exit;
        $this->db->select('id');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where("DATE_FORMAT(staff.date_of_joining, '%Y-%m') <=", $year_month);
        $this->db->where('staff.fk_roleid', $role);
        $this->db->where('staff.steps', 3);

        $query = $this->db->get();
        // echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            $ids = array_column($query->result_array(), 'id');
            return $ids;
        } else {
            return array();
        }
    }
    public function getstaffpayrolllist($role,$branchID,$year_month)
    {
        $this->db->select('staff.date_of_joining,staff.shift_id,staff.id, staff.employee_id, CONCAT(staff.name, " ", staff.surname) as full_name,staff.contact_no,staff.email,roles.name as role, department.department_name as departments, staff_designation.designation as designations');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where("DATE_FORMAT(staff.date_of_joining, '%Y-%m') <=", $year_month);
        $this->db->where('staff.fk_roleid', $role);
        $this->db->where('staff.steps', 3);
        $this->db->where('staff.status', 'Active');
        // No salary for months that start after the last working day
        // (staff separation). 0000-00-00 (not set) is matched as
        // "< 1000-01-01" because strict sql_mode rejects a zero-date literal.
        $this->db->group_start();
        $this->db->where('staff.date_of_leaving IS NULL', null, false);
        $this->db->or_where('staff.date_of_leaving <', '1000-01-01');
        $this->db->or_where('staff.date_of_leaving >=', date('Y-m-01', strtotime($year_month . '-01')));
        $this->db->group_end();
        $this->db->join('roles', 'roles.id = staff.fk_roleid', 'left');
        $this->db->join('department', 'department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function checkjoiningdate($staffID,$branchID,$year_month)
    {
        $this->db->select('id');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where("DATE_FORMAT(staff.date_of_joining, '%Y-%m') <=", $year_month);
        $this->db->where('staff.id', $staffID);
        $this->db->where('staff.steps', 3);

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            return false;
        }
    }

    public function gettotalstaffData($role, $branchID, $yearMonth)
    {
        $this->db->select('staff.shift_id,staff.date_of_joining,staff.employee_id,CONCAT(staff.name, " ", staff.surname) as full_name,staff.contact_no,staff.email,department.department_name as departments,staff_designation.designation as designations,staff.id as staff_id,roles.name as role,staff_payroll.type,staff_payroll.*');
        $this->db->from('staff');
        $this->db->join('staff_payroll', 'staff_payroll.fk_staffID = staff.id');
        $this->db->join('roles', 'roles.id = staff.fk_roleid');
        $this->db->join('department', 'department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.fk_roleid', $role);
        $this->db->where("DATE_FORMAT(staff.date_of_joining,'%Y-%m') <=", $yearMonth);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    // public function getTotalrowofstaff($staff_id,$year,$month)
    // {
    //     $this->db->select('*');
    //     $this->db->from('staff_payslip');
    //     if(is_array($staff_id))
    //     {
    //     if(count($staff_id)>0)
    //     {
    //         $this->db->where_in('staff_id',$staff_id);
    //     }

    //     }
    //     $this->db->where('MONTH(payment_date)', $month);
    //     $this->db->where('YEAR(payment_date)', $year);
    //     $query = $this->db->get();
    //     $result = $query->num_rows();
    //     if ($result) {
    //         return $result;
    //     } else {
    //         return false;
    //     }
    // }

    public function totalabsentcount($role, $branchID, $ID, $year, $month)
    {

        $this->db->select('staff_id, COUNT(*) as total_absent');
        $this->db->from('staff_attendance');
        $this->db->join('staff', 'staff.id = staff_attendance.staff_id', 'left');
        $this->db->where('staff.fk_roleid', $role);
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('YEAR(date)', $year);
        $this->db->where('MONTH(date)', $month);
        $this->db->where('staff_attendance_type_id', 4);

        $this->db->group_by('staff_id');
        $query = $this->db->get();
        $results = $query->result();

        $staffIDs = array_map(function ($id) {
            return (int)$id;
        }, $ID);

        $absentData = array_fill_keys($staffIDs, 0);

        $absentData = array_reduce($results, function ($carry, $result) {
            $carry[$result->staff_id] = $result->total_absent;
            return $carry;
        }, $absentData);

        return $absentData;
    }

    public function addtopayslip($insert_array, $expense_data, $transactionData, $months)
    {
        $this->db->select('id');
        $this->db->from('staff_payslip');
        $this->db->where('status', 'paid');
        $this->db->where('year', $insert_array['year']);
        $this->db->where('month', $months);
        $this->db->where('staff_id', $insert_array['staff_id']);
        $this->db->where('fk_branchID', $insert_array['fk_branchID']);
        $query = $this->db->get();
        $alreadyPaid = $query->num_rows() > 0;

        if ($alreadyPaid) {
            return false;
        }

        $payroll_breakups = $this->db
            ->select('setting_payroll_allowances_dedection.*,staff_payroll_allowances_dedection.amount as total_amount,staff_payroll.fk_staffID')
            ->from('staff_payroll')
            ->join('staff_payroll_allowances_dedection', 'staff_payroll_allowances_dedection.fk_staff_payroll_id = staff_payroll.id')
            ->join('setting_payroll_allowances_dedection', 'setting_payroll_allowances_dedection.id = staff_payroll_allowances_dedection.fk_allowances_dedection_id')
            ->where('staff_payroll.fk_staffID', $insert_array['staff_id'])
            ->get()
            ->result_array();

        $this->db->trans_begin();

        try {
            $insertedPayslip = $this->db->insert('staff_payslip', $insert_array);
            $insertedID = (int) $this->db->insert_id();
            if (!$insertedPayslip || $insertedID <= 0) {
                $this->db->trans_rollback();
                return false;
            }

            foreach ($payroll_breakups as $payroll_breakup) {
                $payroll_breakup_arr = array(
                    'title' => $payroll_breakup['title'],
                    'amount' => $payroll_breakup['Amount'],
                    'total_amount' => $payroll_breakup['total_amount'],
                    'amount_type' => $payroll_breakup['amount_type'],
                    'type' => $payroll_breakup['type'],
                    'staff_id' => $payroll_breakup['fk_staffID'],
                    'fk_staff_payslip_id' => $insertedID,
                );

                if (!$this->db->insert('staff_payroll_breakup', $payroll_breakup_arr)) {
                    $this->db->trans_rollback();
                    return false;
                }
            }

            $insertedExpense = $this->db->insert('expenses', $expense_data);
            $incomeID = (int) $this->db->insert_id();
            if (!$insertedExpense || $incomeID <= 0) {
                $this->db->trans_rollback();
                return false;
            }

            $insertedTransaction = $this->db->insert('transactions', $transactionData);
            $tansactionID = (int) $this->db->insert_id();
            if (!$insertedTransaction || $tansactionID <= 0) {
                $this->db->trans_rollback();
                return false;
            }

            $payment_reciept = array(
                'fk_transaction_id' => $tansactionID,
                'fk_expense_id' => $incomeID,
                'expense_voucher_id' => 1,
            );

            if (!$this->db->insert('transaction_expense', $payment_reciept)) {
                $this->db->trans_rollback();
                return false;
            }

            if ($this->db->trans_status() === false) {
                $this->db->trans_rollback();
                return false;
            }

            $this->db->trans_commit();
            return $insertedID;
        } catch (Throwable $throwable) {
          // echo $throwable->getMessage(); exit;
            $this->db->trans_rollback();
            return false;
        }
    }

    public function getactiveDAdetails($branchID)
    {
        $this->db->select('*');
        $this->db->from('da_calculation');
        $this->db->where('fk_branch_id', $branchID);
        $this->db->where('status', 'Active');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getannounceDAdetails($branchID)
    {
        $this->db->select('*');
        $this->db->from('da_calculation');
        $this->db->where('fk_branch_id', $branchID);
        $this->db->where('status', 'Deactive');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getLeaveDetails($staffID, $branchID)
    {
        $this->db->select('SUM(CASE WHEN status = "approved" THEN leave_days ELSE null END) as total_leave');
        $this->db->select('COUNT(CASE WHEN status = "pending" THEN id ELSE null END) as total_leave_request');
        $this->db->from('staff_leave_request');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);

        $query = $this->db->get();
        $result = $query->row_array();

        if (!empty($result)) {
            return $result;
        } else {
            return false;
        }
    }

    public function getTodaysattendenceDetails($staffID, $branchID)
    {
        $today = date('Y-m-d');
        $this->db->select('staff_attendance_type_id,intime,outtime,date');
        $this->db->from('staff_attendance');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('date', $today);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    

    public function getexpenseHead($branchID)
    {
        $this->db->select('id');
        $this->db->from('expense_head');
        $this->db->where('is_system', '1');
        $query = $this->db->get();
        $row = $query->row();

        if ($row) {
            return $row->id;
        } else {
            return 0;
        }
    }
    public function checkpayrollStatusByMonths($month, $year, $staffID, $sessionID, $branchID)
    {
          $this->db->select('id');
          $this->db->where('staff_id',$staffID);
          $this->db->where('year', $year);
          $this->db->where('month', $month);
          $this->db->from('staff_payslip');
          $query=$this->db->get();
          //echo $this->db->last_query();exit;
          $result = $query->num_rows();
          if($result==1)
          {
            return true ;
           }
          else{ 
             return false;
          }
    }
    public function getpayrollid($month, $year, $staffID, $sessionID, $branchID)
    {
          $this->db->select('id');
          $this->db->where('staff_id',$staffID);
          $this->db->where('year', $year);
          $this->db->where('month', $month);
          $this->db->from('staff_payslip');
          $query=$this->db->get();
          //echo $this->db->last_query();exit;
          $result = $query->num_rows();
          if($result==1)
          {
            $row = $query->row();
            return $row->id;

           }
          else{ 
             return false;
          }
    }
    public function payslip($payslip_id)
    {
            $this->db->select('staff_payslip.*,staff.pan_no,staff.adhar_no,staff.name,staff.name,staff.surname,staff.father_name, staff.employee_id,staff.date_of_joining,staff.date_of_joining,staff.epf_no,staff.address,department.department_name,staff_designation.designation');
            $this->db->from('staff_payslip');
            $this->db->join('staff', 'staff.id = staff_payslip.staff_id');
            $this->db->join('department', 'department.id = staff.department', 'left');
            $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
            $this->db->where('staff_payslip.id', $payslip_id);
            $query = $this->db->get();
           // echo $this->db->last_query(); exit;
            $result = $query->num_rows();
            if ($result > 0) {
                return $query->result_array();
            } else {
                return false;
            }
    }
    public function payroll_allowances($fk_branchID,$staff_id)
    {
          $this->db->select('SUM(staff_payroll_allowances_dedection.amount) as allowances_total');
          $this->db->where('staff_payroll.fk_branchID',$fk_branchID);
          $this->db->where('staff_payroll.fk_staffID',$staff_id);
          $this->db->where('setting_payroll_allowances_dedection.type','Allowances');
          $this->db->join('staff_payroll_allowances_dedection', 'staff_payroll_allowances_dedection.fk_staff_payroll_id = staff_payroll.id');
          $this->db->join('setting_payroll_allowances_dedection', 'setting_payroll_allowances_dedection.id = staff_payroll_allowances_dedection.fk_allowances_dedection_id');
          $this->db->from('staff_payroll');
          $query=$this->db->get();
          //echo $this->db->last_query();exit;
          $result = $query->num_rows();
          if ($result > 0) {
                //return $query->result_array();
                $row = $query->row();
                return $row->allowances_total;
           } else {
                return false;
            }
    }
    
    public function payroll_dedection($fk_branchID,$staff_id)
    {
          $this->db->select('SUM(staff_payroll_allowances_dedection.amount) as total_dedection');
          $this->db->where('staff_payroll.fk_branchID',$fk_branchID);
          $this->db->where('staff_payroll.fk_staffID',$staff_id);
          $this->db->where('setting_payroll_allowances_dedection.type','Dedection');
          $this->db->join('staff_payroll_allowances_dedection', 'staff_payroll_allowances_dedection.fk_staff_payroll_id = staff_payroll.id');
          $this->db->join('setting_payroll_allowances_dedection', 'setting_payroll_allowances_dedection.id = staff_payroll_allowances_dedection.fk_allowances_dedection_id');
          $this->db->from('staff_payroll');
          $query=$this->db->get();
          //echo $this->db->last_query();exit;
          $result = $query->num_rows();
          if ($result > 0) {
                //return $query->result_array();
                $row = $query->row();
                return $row->total_dedection;
           } else {
                return false;
            }
    }
}
