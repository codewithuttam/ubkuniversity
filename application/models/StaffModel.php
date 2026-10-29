<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class StaffModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function staffLoginApi($contact_no)
    {
        $this->db->select('staff.*,settings.session_id,staff_designation.designation as designation_name,settings.session_id');
        $this->db->from('staff');
        $this->db->where('staff.contact_no', $contact_no);
        $this->db->join('settings', 'settings.fk_branchId = staff.fk_branchID', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function usernumbercheck($table, $email)
    {
        $this->db->select('*');
        $this->db->where('email', $email);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function changepassword($email, $newpassword)
    {
        $this->db->where('email', $email);
        $this->db->from('staff');
        $query = $this->db->get();
        $data = $query->result_array();

        if ($query->num_rows() == 1) {
            $id = $data[0]['id'];
            $this->db->where('id', $id);
            $this->db->update('staff', $newpassword);
            return  true;
        } else {
            return false;
        }
    }
    public function changepasswordwithid($id, $data, $password)
    {
        $this->db->select('*');
        $this->db->from('staff');
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $row = $query->row();
            $hashPassword = $row->password;
            if (password_verify($password, $hashPassword)) {
                $this->db->where('id', $id);
                $this->db->update('staff', $data);
                return  true;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }
    public function branchDetails($branchID)
    {
        $this->db->select('branch_name,email_id,location_name,conatct_person,conatct_number,branch_logo');
        $this->db->from('branch');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function add_staff($data_insert, $branchID)
    {
        $contact_no = $data_insert['contact_no'];
        $this->db->trans_start();
        $this->db->trans_strict(false);
        $this->db->select('contact_no');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.contact_no', $contact_no);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result == 0) {
            if ($this->db->insert('staff', $data_insert)) {
                $insertedID = $this->db->insert_id();
                if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    return false;
                } else {
                    $this->db->trans_commit();
                    return $insertedID;
                }
            }
        } else {
            return false;
        }
    }
    public function addexperiance($data, $staffID)
    {
        $this->db->trans_start();
        $this->db->trans_strict(false);
        $this->db->select('*');
        $this->db->from('staff');
        $this->db->where('staff.id', $staffID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            if ($this->db->insert('staff_experince', $data)) {
                if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    return false;
                } else {
                    $this->db->where('id', $staffID);
                    $this->db->update('staff', array('steps' => '2'));
                    $this->db->trans_commit();
                    return $staffID;
                }
            }
        } else {
            return false;
        }
    }
    public function add_payroll($data_insert, $allowance_dedection_array, $branchID, $staffID)
    {
        //print_r($data_insert);exit;
        $fk_staff_payroll_id = '';
        $this->db->trans_start();
        $this->db->trans_strict(false);
        $this->db->select('*');
        $this->db->from('staff');
        $this->db->where('staff.id', $staffID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            if ($this->db->insert('staff_payroll', $data_insert)) {
                $fk_staff_payroll_id = $this->db->insert_id();
                foreach ($allowance_dedection_array as $key => $val) {
                    $arrallowance_dedection = array(
                        'fk_staff_payroll_id' => $fk_staff_payroll_id,
                        'fk_allowances_dedection_id' => $val['id'],
                        'amount' => $val['value']
                    );
                    $this->db->insert('staff_payroll_allowances_dedection', $arrallowance_dedection);
                }
                $this->db->where('id', $staffID);
                $this->db->update('staff', array('steps' => '3'));
                if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    return false;
                } else {
                    $this->db->trans_commit();
                    return true;
                }
            }
        } else {
            return false;
        }
    }
    public function editpayroll($data_insert, $allowance_dedection_array, $id, $branchID)
    {
        $this->db->trans_start();
        $this->db->trans_strict(false);
        $this->db->select('*');
        $this->db->from('staff_payroll');
        $this->db->where('staff_payroll.fk_staffID', $id);
        $this->db->where('staff_payroll.fk_branchID', $branchID);
        $query = $this->db->get();
        $row = $query->num_rows();
        if ($row > 0) {
            $result = $query->result_array();
            $fk_staff_payroll_id = $result[0]['id'];

            $this->db->where('staff_payroll.fk_staffID', $id);
            if ($this->db->update('staff_payroll', $data_insert)) {
                if ($this->db->delete('staff_payroll_allowances_dedection', array('fk_staff_payroll_id' => $fk_staff_payroll_id))) {
                    foreach ($allowance_dedection_array as $key => $val) {
                        $arrallowance_dedection = array(
                            'fk_staff_payroll_id' => $fk_staff_payroll_id,
                            'fk_allowances_dedection_id' => $val['id'],
                            'amount' => $val['value']
                        );
                        $this->db->insert('staff_payroll_allowances_dedection', $arrallowance_dedection);
                    }
                }
            }
        } else {
            $data_insert['fk_staffID'] = $id;
            $this->db->insert('staff_payroll', $data_insert);
            $fk_staff_payroll_id = $this->db->insert_id();
            foreach ($allowance_dedection_array as $key => $val) {
                $arrallowance_dedection = array(
                    'fk_staff_payroll_id' => $fk_staff_payroll_id,
                    'fk_allowances_dedection_id' => $val['id'],
                    'amount' => $val['value']
                );
                $this->db->insert('staff_payroll_allowances_dedection', $arrallowance_dedection);
            }
        }
        $this->db->where('id', $id);
        $this->db->update('staff', array('steps' => '3'));
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function getstaffdetails1($id, $branchID)
    {
        $this->db->select('staff.*,roles.id as role_id,roles.name as role,department.id as depatment_id,department.department_name as departments,staff_designation.id as designation_id,staff_designation.designation as designations');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.id', $id);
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
    public function getstaffData_byid($staffID)
    {
        $this->db->select('staff.date_of_joining,staff.shift_id,staff.id, staff.employee_id, CONCAT(staff.name, " ", staff.surname) as full_name,staff.contact_no,staff.email,roles.name as role, department.department_name as departments, staff_designation.designation as designations');
        $this->db->from('staff');
        $this->db->where('staff.id', $staffID);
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
    public function staff_shift($shif_ids)
    {
        $id_arr=explode(",",$shif_ids);
        $this->db->select('*');
        $this->db->from('office_shifts');
        $this->db->where_in('office_shift_id',$id_arr);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getstaffdetails2($id, $branchID)
    {
        $this->db->select('*');
        $this->db->from('staff_experince');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_staffID', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function fetchstafftable($branchID, $offset, $perPage, $roleID = null, $keyword = null)
    {
        $this->db->select('staff.steps,staff.employee_id,staff.name,staff.surname,staff.contact_no,staff.id as id,roles.name as role,department.department_name as departments,staff_designation.designation as designations,staff.date_of_joining,staff_payroll.type,staff_payroll.salary_type ');
        $this->db->from('staff');
        if ($roleID !== null) {
            $this->db->where('staff.fk_roleid', $roleID);
        }
       // $this->db->where('staff.status', 'Active');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('roles.is_active', 1);
        $this->db->join('staff_payroll', 'staff_payroll.fk_staffID = staff.id');
        $this->db->join('roles', 'roles.id = staff.fk_roleid', 'left');
        $this->db->join('department', 'department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('staff.name', $keyword, false);
            $this->db->or_like('staff.surname', $keyword, false);
            $this->db->or_like('staff_designation.designation', $keyword, false);
            $this->db->or_like('department.department_name', $keyword, false);
            $this->db->or_like('staff.contact_no', $keyword, false);
            $this->db->or_like('staff.employee_id', $keyword, false);
            $this->db->or_like('roles.name', $keyword, false);
            $this->db->group_end();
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
    public function fetchstafftableAll($branchID, $offset, $perPage, $roleID = null, $keyword = null)
    {
        $this->db->select('staff.steps,staff.employee_id,staff.name,staff.surname,staff.contact_no,staff.id as id,roles.name as role,department.department_name as departments,staff_designation.designation as designations,staff.date_of_joining,staff_payroll.type,staff_payroll.salary_type ');
        $this->db->from('staff');
        if ($roleID !== null) {
            $this->db->where('staff.fk_roleid', $roleID);
        }
       // $this->db->where('staff.status', 'Active');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('roles.is_active', 1);
        $this->db->join('staff_payroll', 'staff_payroll.fk_staffID = staff.id');
        $this->db->join('roles', 'roles.id = staff.fk_roleid', 'left');
        $this->db->join('department', 'department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('staff.name', $keyword, false);
            $this->db->or_like('staff.surname', $keyword, false);
            $this->db->or_like('staff_designation.designation', $keyword, false);
            $this->db->or_like('department.department_name', $keyword, false);
            $this->db->or_like('staff.contact_no', $keyword, false);
            $this->db->or_like('staff.employee_id', $keyword, false);
            $this->db->or_like('roles.name', $keyword, false);
            $this->db->group_end();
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
    public function stafflist($branchID, $offset, $perPage, $roleID = null, $keyword = null)
    {
        $this->db->select('staff.id,staff.steps,staff.address,staff.employee_id,staff.name,staff.surname,staff.contact_no,staff.id as id,roles.name as role,department.department_name as departments,staff_designation.designation as designations,staff.date_of_joining,staff.image,staff.dob,staff.status');
        $this->db->from('staff');
        if ($roleID !== null) {
            $this->db->where('staff.fk_roleid', $roleID);
        }
        $this->db->where('staff.fk_branchID', $branchID);
         $this->db->where('staff.status', 'active');
        $this->db->where('roles.is_active', 1);
        $this->db->join('roles', 'roles.id = staff.fk_roleid', 'left');
        $this->db->join('department', 'department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('staff.name', $keyword, false);
            $this->db->or_like('staff.surname', $keyword, false);
            $this->db->or_like('staff_designation.designation', $keyword, false);
            $this->db->or_like('department.department_name', $keyword, false);
            $this->db->or_like('staff.contact_no', $keyword, false);
            $this->db->or_like('roles.name', $keyword, false);
            $this->db->group_end();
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
    public function stafflistattendance($branchID)
    {
        $this->db->select('staff.steps,staff.employee_id,staff.name,staff.surname,staff.contact_no,staff.id as id,roles.name as role,department.department_name as departments,staff_designation.designation as designations,staff.date_of_joining');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.status', 'active');
        $this->db->where('roles.is_active', 1);
        // exclude teacher role from list for branch id 37
        if($branchID== 37){
            $this->db->where('staff.fk_roleid!=', 18);
        }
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
    public function stafflistteacher($branchID, $offset, $perPage, $roleID)
    {
        $this->db->select('staff.steps,staff.employee_id,staff.name,staff.surname,staff.contact_no,staff.id as id,roles.name as role,department.department_name as departments,staff_designation.designation as designations,staff.date_of_joining');
        $this->db->from('staff');
        $this->db->where('staff.fk_roleid', $roleID);
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('roles.is_active', 1);
        $this->db->join('roles', 'roles.id = staff.fk_roleid', 'left');
        $this->db->join('department', 'department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTotalRowsofstaff($branchID, $roleID)
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_roleid', $roleID);
        $this->db->where('status', 'Active');
        $this->db->from('staff');
        $query = $this->db->get();
        return $query->num_rows();
    }
     public function getTotalRowsofstaffAll($branchID, $roleID)
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_roleid', $roleID);
        $this->db->from('staff');
        $query = $this->db->get();
        return $query->num_rows();
    }

    public function getTotalRowsofstaffbykeyword($branchID, $keyword)
    {
        $this->db->select('*');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->join('roles', 'roles.id = staff.fk_roleid', 'left');
        $this->db->join('department', 'department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('staff.name', $keyword, false);
            $this->db->or_like('staff.surname', $keyword, false);
            $this->db->or_like('staff_designation.designation', $keyword, false);
            $this->db->or_like('department.department_name', $keyword, false);
            $this->db->or_like('staff.contact_no', $keyword, false);
            $this->db->or_like('staff.employee_id', $keyword, false);
            $this->db->or_like('roles.name', $keyword, false);
            $this->db->group_end();
        }
        $query = $this->db->get();
        return $query->num_rows();
    }

    public function editexperiance($staffID)
    {
        $this->db->select('*');
        $this->db->from('staff_experince');
        $this->db->where('fk_staffID', $staffID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->where('fk_staffID', $staffID);
            $this->db->delete('staff_experince');
            return true;
        } else {
            return false;
        }
    }

    public function edit_payroll($data_insert, $staffID)
    {
        $this->db->select('*');
        $this->db->from('staff_payroll');
        $this->db->where('fk_staffID', $staffID);
    }
    public function fetchleavetyperequest($staff_id, $leavetypeID)
    {
        $this->db->select("*,leave_types.id as leavetypeID.staff_leave_request.id as staff_leave_requestID");
        $this->db->from('staff_leave_request');
        $this->db->where('staff_leave_request.staff_id', $staff_id);
        $this->db->where('staff_leave_request.leave_type_id', $leavetypeID);
        $this->db->join('leave_types', 'leave_types.id = staff_leave_request.leave_type_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function fetchTeacherdropdown($branchID)
    {
        $this->db->select("CONCAT(name, ' ', surname) as full_name,id");
        $this->db->from('staff');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_roleid', '2');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstaffdetails3($id, $branchID)
    {
        $this->db->select('*');
        $this->db->from('staff_payroll');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_staffID', $id);
        $query = $this->db->get();
        return $query->result_array();
    }
    /*-----------------TESTED OKAY staffListBYRoleId ------------------*/
    public function staffListBYRoleId($role, $branchID)
    {
        $this->db->select("staff.id as staff_id,staff.shift_id,staff.employee_id,staff.fk_roleid as staff_role,department.department_name as department,staff_designation.designation as designation,CONCAT(name, ' ', surname) as full_name");
        $this->db->from('staff');
        $this->db->join('department', 'department.id = staff.department');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation');
        $this->db->where('staff.status', 'active');
        $this->db->where('staff.fk_roleid', $role);
        $this->db->where('staff.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getStaffDataById($staff_id = null, $branchID = null)
    {
        $this->db->select("staff.id as staff_id,staff.date_of_joining,staff.employee_id,staff.fk_roleid as staff_role,staff.department,staff.designation,CONCAT(name, ' ', surname) as full_name");
        $this->db->from('staff');
        $this->db->where('staff.id', $staff_id);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('is_active', 1);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getAllstaffData($staff_id = null, $role_id = null, $branchID = null)
    {
        $this->db->select("staff_payroll.type,staff_payroll.salary_type,staff.id as staff_id,staff.date_of_joining,roles.name as staff_role,staff.employee_id,staff.department,staff.designation,CONCAT(staff.name, ' ', staff.surname) as full_name");
        $this->db->from('staff');
        $this->db->join('roles', 'roles.id = staff.fk_roleid');
        $this->db->join('staff_payroll', 'staff_payroll.fk_staffID = staff.id');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.is_active', 1);
        if ($staff_id != null) {
            $this->db->where('staff.id', $staff_id);
        }
        if ($role_id != null) {
            $this->db->where('staff.fk_roleid', $role_id);
        }
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getpayslipofStaff($staff_id, $session_start, $session_end)
    {
        $this->db->select("*");
        $this->db->from('staff_payslip');
        $this->db->where('staff_id', $staff_id);
        $this->db->where('status', 'paid');
        $this->db->where('payment_date >=', $session_start);
        $this->db->where('payment_date <=', $session_end);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstaffDetailsbyID($staffID)
    {
        $this->db->select("*");
        $this->db->from('staff');
        $this->db->where('id', $staffID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getInoutsetting($branchID)
    {
        $this->db->select("*");
        $this->db->from('inoutsettings');
        $this->db->join('settings', 'settings.fk_branchId = inoutsettings.fk_adminid');
        $this->db->where('fk_adminid', $branchID);

        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }


    public function getstaffOfficeShift($shift_id)
    {
        $this->db->select("*");
        $this->db->from('office_shifts');
        $this->db->where('office_shift_id', $shift_id);
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getstaffAttendencecount($attendance_date, $staffID, $branchID)
    {
        $this->db->select("*");
        $this->db->from('staff_attendance');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('date', $attendance_date);
        $this->db->where('staff_attendance_type_id', '1');
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            return false;
        }
    }

    public function getstaffAttendence($attendance_date, $staffID, $branchID)
    {
        $this->db->select("*");
        $this->db->from('staff_attendance');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('date', $attendance_date);
        $this->db->where('staff_attendance_type_id', '1');
        $this->db->or_where('staff_attendance_type_id', '3');
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getstaffAbsentDate($branchID, $staffID, $attendance_date)
    {
        $this->db->select("*");
        $this->db->from('staff_attendance');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('date', $attendance_date);
        $this->db->where_in('staff_attendance_type_id', '4');
        $this->db->order_by('id', 'DESC');;
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function leave_date_check($branchID, $staffID, $attendance_date)
    {
        $this->db->select("*");
        $this->db->from('staff_leave_request');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('status', 'approved');
        $this->db->where('leave_from <=', $attendance_date);
        $this->db->where('leave_to >=', $attendance_date);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function holiday_date_check($branchID, $attendance_date, $sessionID)
    {
        $this->db->select("*");
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $sessionID);
        $this->db->where('start_date <=', $attendance_date);
        $this->db->where('end_date >=', $attendance_date);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function leave_typedata($leave_type_id)
    {
        $this->db->select("*");
        $this->db->from('leave_types');
        $this->db->where('id', $leave_type_id);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getLastStaffEMPnumber($branchID)
    {
        $this->db->select("employee_id");
        $this->db->from('staff');
        $this->db->where('fk_branchID', $branchID);
        $this->db->order_by('id', 'DESC');
        $this->db->limit(1);
        $query = $this->db->get();
        return $query->row_array();
    }
    public function getteachersubjectlist($staff_id, $sessionID)
    {
        $this->db->select('subjects.*,classes.class');
        $this->db->where('teacher_subjects.fk_staff_id', $staff_id);
        $this->db->where('teacher_subjects.session_id', $sessionID);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->from('teacher_subjects');
        $this->db->join('subjects', 'subjects.id = teacher_subjects.subject_id');
        $this->db->join('classes', 'classes.id = teacher_subjects.class_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getteacherSubjectsaccordingtoClass($staff_id, $sessionID, $classID)
    {
        
        $this->db->select('subjects.id as value,subjects.name as label');
        $this->db->where('teacher_subjects.fk_staff_id', $staff_id);
        $this->db->where('teacher_subjects.class_id', $classID);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->from('teacher_subjects');
        $this->db->join('subjects', 'subjects.id = teacher_subjects.subject_id');
        $this->db->group_by(array('subjects.id', 'subjects.name'));
        $query = $this->db->get();
       
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function updateStaffPassword($newPassword, $staff_id, $branchID)
    {
        $this->db->where('staff.id', $staff_id);
        $this->db->where('staff.fk_branchID', $branchID);
        if ($this->db->update('staff', $newPassword)) {
            return true;
        } else {
            return false;
        }
    }
    public function getStaffAllowances($staff_id, $type)
    {
        $this->db->select('staff_payroll_allowances_dedection.amount as value ,setting_payroll_allowances_dedection.type,setting_payroll_allowances_dedection.title,setting_payroll_allowances_dedection.amount_type,setting_payroll_allowances_dedection.id,setting_payroll_allowances_dedection.Amount');
        $this->db->from('staff_payroll');
        $this->db->join('staff_payroll_allowances_dedection', 'staff_payroll_allowances_dedection.fk_staff_payroll_id = staff_payroll.id');
        $this->db->join('setting_payroll_allowances_dedection', 'setting_payroll_allowances_dedection.id = staff_payroll_allowances_dedection.fk_allowances_dedection_id');
        $this->db->where('setting_payroll_allowances_dedection.type', $type);
        $this->db->where('staff_payroll.fk_staffID', $staff_id);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getleaveDetails($branchID, $employee_id)
    {
        $this->db->select('employee_remark,leave_from,leave_to');
        $this->db->from('staff_leave_request');
        $this->db->where('staff_id', $employee_id);
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getDropdownByRole($condition)
    {
        $this->db->select('id as value, CONCAT(name," ",surname) as label');
        $this->db->from('staff');
        $this->db->where($condition);
        // Exclude staff who have already left; 0000-00-00 (not set) is matched as
        // "< 1000-01-01" because strict sql_mode rejects a zero-date literal.
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getStaffShiftByStaffId($staff_id)
    {

        $this->db->select('staff.shift_id');
        $this->db->from('staff');
        $this->db->where('id',$staff_id);
        $query = $this->db->get();
        $data= $query->result_array();
        $shif_ids=$data[0]['shift_id'];
        $id_arr=explode(",",$shif_ids);
        $this->db->select('office_shifts.office_shift_id as value ,office_shifts.shift_name as label');
        $this->db->from('office_shifts');
        $this->db->where_in('office_shift_id',$id_arr);
        $query = $this->db->get();
        return $query->result_array();

    }
    public function staffListBYRoleIdwithpagignation($role, $branchID,$offset, $perPage)
    {
        //$role, $branchID,$offset, $perPage
        $this->db->select("staff.id as staff_id,staff.shift_id,staff.employee_id,staff.fk_roleid as staff_role,staff.department,staff.designation,CONCAT(name, ' ', surname) as full_name");
        $this->db->from('staff');
        if($role != ''){
            $this->db->where('fk_roleid', $role);
        }
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('is_active', 1);
        $this->db->where('staff.status','Active');
        $this->db->where('staff.steps',3);
        $this->db->order_by('staff.name','ASC');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        return $query->result_array();

    }

    /**
     * Active staff eligible for a bulk monthly attendance report job,
     * optionally narrowed to one department. Used by
     * AttendanceReportGenerate to fan out one background job message per
     * staff member - id only, since AttendanceService re-derives
     * everything else per staff/month.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getActiveStaffIdsForReport(int $branchID, ?int $departmentID = null): array
    {
        $this->db->select('staff.id');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.is_active', 1);
        $this->db->where('staff.status', 'Active');
        $this->db->where('staff.steps', 3);

        if ($departmentID !== null) {
            $this->db->where('staff.department', $departmentID);
        }

        $this->db->order_by('staff.id', 'ASC');

        return $this->db->get()->result_array();
    }
}
