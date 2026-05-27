<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class PrincipalModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function principalLoginApi($contact_no)
    {
        $this->db->select('staff.*,settings.session_id,settings.multiple_shift,staff_designation.designation as designation_name,session_id');
        $this->db->from('staff');
        $this->db->where('staff.contact_no', $contact_no);
        $this->db->join('settings', 'settings.fk_branchId = staff.fk_branchID', 'left');
        $this->db->join('roles', 'roles.id = staff.fk_roleid');
        $this->db->where('roles.id',12);
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');

        $query = $this->db->get();
       // echo $this->db->last_query();exit;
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
}
