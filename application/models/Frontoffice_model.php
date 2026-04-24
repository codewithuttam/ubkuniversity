<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Frontoffice_model extends CI_Model
{
    function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function common_insert_frontoffice($table, $data)
    {
        $insert = $this->db->insert($table,$data);
        return $this->db->insert_id();
    }
    public function update_frontoffice($table,$array,$condition) 
    {
    $this->db->set($array);
    $this->db->where($condition);
    $this->db->update($table);
    return TRUE;
    }
    public function common_delete($id,$table)
    {
        $this->db->where('id', $id);
        $this->db->delete($table);
        return $this->db->affected_rows();
    }
    public function fetchalldropdown($table,$admin_id)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where('fk_branchID', $admin_id);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    public function complaint_type($fk_branchID)
    {
        $this->db->select('id as value,complaint_type as label');
        $this->db->from('complaint_type');
        $this->db->where('fk_branchID', $fk_branchID);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    public function purposedropdown($branchID)
    {
        $this->db->select('id as value,visitors_purpose as label');
        $this->db->from('visitors_purpose');
        $this->db->where('fk_branchID', $branchID);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    public function referencedropdown($branchID)
    {
        $this->db->select('id as value,reference as label');
        $this->db->from('reference');
        $this->db->where('fk_branchID', $branchID);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    public function getSourceFrontOffice($branch_id)
    {
        $this->db->select('id as value,source as label');
        $this->db->from('source');
        $this->db->where('fk_branchID', $branch_id);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    public function searchadmissionEnquiry($to_date, $from_date, $source,$status,$admin_id)
    {
        $this->db->select('*');
        $this->db->from('enquiry');
        $this->db->where('follow_up_date >=', $from_date);
        $this->db->where('follow_up_date <=', $to_date);
        $this->db->where('created_byadmin', $admin_id);
        if (!empty($source)) {
            $this->db->where('source', $source);
        }
        if (!empty($status)) {
            $this->db->where('status', $status);
        }
        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function fetchfrontofficetable($table,$branchID,$offset,$perPage)
    {
        $this->db->select('*');
        $this->db->from ($table);
        $this->db->where('fk_branchID',$branchID);
        $this->db->limit($perPage, $offset);
        $this->db->order_by("id","desc");
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }
    public function getTotalRows($table,$branchID)
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->from ($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }

    public function getTotalRowsofrecivedispatch($table,$branchID,$type)
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('type', $type);
        $this->db->from ($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }
    public function fetchdispatchrecivetable($table,$branchID,$offset,$perPage,$type)
    {
        $this->db->select('*');
        $this->db->from ($table);
        $this->db->where('fk_branchID',$branchID);
        $this->db->where('type',$type);
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }
    public function fetchcomplainttable($branchID,$offset,$perPage)
    {
        $this->db->select('complaint.id,complaint.action_taken,complaint.assigned,complaint.description,complaint.name,complaint.contact,complaint.email,complaint.date,complaint_type.complaint_type');
        $this->db->from ('complaint');
        $this->db->where('complaint.fk_branchID',$branchID);
        $this->db->join('complaint_type', 'complaint_type.id = complaint.complaint_type');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }

    public function fetchenquirytable($branchID,$offset,$perPage)
    {
        $this->db->select('enquiry.id ,enquiry.name,enquiry.contact,enquiry.description,source.id as source_id,enquiry.date,enquiry.follow_up_date,enquiry.note,enquiry.status,source.source as source_name');
        $this->db->from ('enquiry');
        $this->db->where('enquiry.fk_branchID',$branchID);
        $this->db->join('source', 'source.id = enquiry.source');
        $this->db->limit($perPage, $offset);
        $this->db->order_by("enquiry.id desc");
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }

    public function visitortablerowcount($branchID)
    {
        $this->db->select('*,visitors_book.id as id,visitors_purpose.id as purpose_id,visitors_purpose.visitors_purpose as purpose ');
        $this->db->from ('visitors_book');
        $this->db->where('visitors_book.fk_branchID',$branchID);
        $this->db->join('visitors_purpose', 'visitors_purpose.id = visitors_book.purpose');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $result;
        }
        else{ 
            return false ;
        }
    }
    public function fetchvisitortable($branchID,$offset,$perPage)
    {
        $this->db->select('*,visitors_book.id as id,visitors_purpose.id as purpose_id,visitors_purpose.visitors_purpose as purpose ');
        $this->db->from ('visitors_book');
        $this->db->where('visitors_book.fk_branchID',$branchID);
        $this->db->join('visitors_purpose', 'visitors_purpose.id = visitors_book.purpose');
        $this->db->limit($perPage, $offset);
        $this->db->order_by("visitors_book.id desc");
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }
    public function frontofficeData($table,$id,$branchID)
    {
        $this->db->select('*');
        $this->db->from ($table);
        $this->db->where('fk_branchID',$branchID);
        $this->db->where('id',$id);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }

    public function getTotalEnquiryRows($branchID,$to_date,$from_date,$source = NULL,$class= NULL)
    {
        $this->db->select('id');
        $this->db->from ('enquiry');
        $this->db->where('fk_branchID',$branchID);
        $this->db->where('class',$class);
        $this->db->where('date >=', $from_date);
        $this->db->where('date <=', $to_date);
        if (!empty($source)) {
            $this->db->where('source', $source);
        }
        $this->db->where('status', 'active');
        
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $result;
        }
        else{ 
            return false ;
        }
    }

    public function getEnquirytable($branchID,$to_date=NULL,$from_date=NULL,$source= NULL,$offset= NULL,$perPage= NULL,$class= NULL)
    {
        $this->db->select('enquiry.*,source.source as source_name');
        $this->db->from ('enquiry');
        $this->db->where('enquiry.fk_branchID',$branchID);
        $this->db->where('enquiry.class',$class);
        $this->db->where('enquiry.date >=', $from_date);
        $this->db->where('enquiry.date <=', $to_date);
        if (!empty($source)) {
            $this->db->where('enquiry.source', $source);
        }
        $this->db->where('enquiry.status', 'active');
        $this->db->join('source', 'source.id = enquiry.source');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }

    public function currentdateEnquiry($branchID,$date)
    {
        $this->db->select('enquiry.*,source.source as source_name');
        $this->db->from ('enquiry');
        $this->db->where('enquiry.fk_branchID',$branchID);
        $this->db->where('enquiry.follow_up_date',$date);
        $this->db->where('enquiry.status', 'active');
        $this->db->join('source', 'source.id = enquiry.source');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }

    public function currentdatecalls($branchID,$date)
    {
        $this->db->select('*');
        $this->db->from ('general_calls');
        $this->db->where('fk_branchID',$branchID);
        $this->db->where('follow_up_date',$date);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }

    public function getTotalRowsoftable($table,$branchID,$date)
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('follow_up_date',$date);
        $this->db->from ($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }
}

?>
