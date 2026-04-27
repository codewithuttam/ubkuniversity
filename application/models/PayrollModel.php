<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class PayrollModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function staffpayrolepaid_report($session_start, $session_end, $staffID)
    {
        $this->db->select('*');
        $this->db->from('staff_payslip');
        $this->db->where('staff_payslip.staff_id', $staffID);
        $this->db->where('staff_payslip.status', 'paid');
        $this->db->where("DATE(staff_payslip.payment_date) BETWEEN '$session_start' AND '$session_end'");
        $this->db->order_by('MONTH(staff_payslip.payment_date)', 'DESC');
        $query = $this->db->get();
        $result = $query->num_rows();
        //echo  $this->db->last_query();exit;
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function staffpayrollReportEmployee($start_date, $end_date, $staffID)
    {
        $this->db->select('staff_payslip.*,staff_payslip.id as payslip_id,staff.name,staff.surname,staff.employee_id,surname,contact_no,surname,image,');
        $this->db->from('staff_payslip');
        if($staffID!='')
        {    
            $this->db->where('staff_payslip.staff_id', $staffID);
        }
        $this->db->join('staff', 'staff.id = staff_payslip.staff_id');
        $this->db->where("DATE_FORMAT(staff_payslip.payment_date,'%Y-%m') BETWEEN '".$start_date."' AND '".$end_date."'");
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function staffpayroledue_report($session_start, $session_end, $staffID)
    {
        $this->db->select('*');
        $this->db->from('staff_payslip');
        $this->db->where('staff_payslip.staff_id', $staffID);
        $this->db->where('staff_payslip.status', 'due');
        $this->db->where("DATE(staff_payslip.payment_date) BETWEEN '$session_start' AND '$session_end'");
        $this->db->order_by('MONTH(staff_payslip.payment_date)', 'DESC');
        $query = $this->db->get();
        $result = $query->num_rows();
        //echo  $this->db->last_query();exit;
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
}
?>
