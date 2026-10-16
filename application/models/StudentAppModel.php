<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class StudentAppModel extends CI_Model
{
    protected $masterdb;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->masterdb = $this->load->database('master', true);
    }

    public function studentLogin($email,$password,$sub_domain)
    {
        $this->db->select('*');
        $this->db->from ('users');
        $this->db->where('username',$email);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $this->db->select('*');
            $this->db->from('users');
            $this->db->where('username', $email);
            $this->db->where('password', $password);
            $query = $this->db->get();
            $result = $query->num_rows();

            if ($result > 0) {
                $row = $query->row_array(); 
                $userID = $row['user_id'];
                $this->db->select('students.*,student_session.*,classes.class,sections.section,student_session.id as student_session_id,student_session.session_id as academic_id');
                $this->db->from ('students');
                $this->db->where('students.id',$userID);
                $this->db->join('student_session', 'student_session.student_id = students.id');
                $this->db->join('classes', 'classes.id = student_session.class_id');
                $this->db->join('sections', 'sections.id = student_session.section_id');
                $this->db->where('student_session.current_status', 'Active');
                $query = $this->db->get();
                return $query->result_array();

            } else {
                return false;
            }
        }
        else{
            return 'nouser';
        }
    }
    public function studentSiblingLogin($userID)
    {

        $this->db->select('students.*,student_session.*,classes.class,sections.section,student_session.id as student_session_id,student_session.session_id as academic_id');
        $this->db->from ('students');
        $this->db->where('students.id',$userID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id','left');
        $this->db->join('sections', 'sections.id = student_session.section_id','left');
        $query = $this->db->get();
        return $query->result_array();
    }
    /** Registered phone numbers of a student (students.id = users.user_id). */
    public function studentContactPhones(int $studentId): array
    {
        $row = $this->db->select('mobileno, guardian_phone, father_phone, mother_phone')
            ->from('students')
            ->where('id', $studentId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ? array_values(array_filter($row, 'strlen')) : array();
    }

    public function usernumbercheck($username)
    {
        $this->db->select('*');
        $this->db->where('username', $username);
        $this->db->from('users');
        $query=$this->db->get();
        $result=$query->num_rows();
        if($result > 0){
            if ($result > 0) {
                $row = $query->row_array(); 
                $userID = $row['user_id'];

                $this->db->select('*');
                $this->db->from ('students');
                $this->db->where('students.id',$userID);
                $this->db->join('student_session', 'student_session.student_id = students.id');
                $query = $this->db->get();
                return $query->result_array();
            }else{
                return false;
            }
        }else
        {
           return false;
        }
    }
    public function changepassword($userID,$newpassword)
    {
        $this->db->where('user_id',$userID);
        $this->db->from('users');
        $query = $this->db->get();
        $data=$query->result_array();

        if($query->num_rows()==1){
        $id=$data[0]['id'];
        $this->db->where('id', $id);
        $this->db->update('users',$newpassword);
            return  true;
        }
        else {
        return false;
        }
    }
    public function studentresetPassword($id,$data,$password)
    {
        $this->db->select('*');
        $this->db->from ('users');
        $this->db->where('user_id',$id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $row = $query->row();
            $originalPassword = $row->password;
            if($originalPassword == $password)
            {
                $this->db->where('user_id', $id);
                $this->db->update('users',$data);
                return  true;
            }else{
                return false;
            }
        }
        else{ 
            return false;
        }
    }

    public function student_common_update($table,$array,$condition) 
    {
        $this->db->set($array);
        $this->db->where($condition);
        $this->db->update($table);
        return true;
    }
    public function fetchdropdownlist($table,$id,$column)
    {
        $this->db->select('*');
        $this->db->from ($table);
        $this->db->where($column, $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false;
        }
    }
    public function getSchema($sub_domain)
    {
        $this->masterdb->select('schema_name');
        $this->masterdb->where('subdomain', $sub_domain);
        $this->masterdb->from('schools');
        $query = $this->masterdb->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $row = $query->row();
            return $row->schema_name;
        }
        else{
            return false;
        }
    }

    public function connectTenantDatabase($schemaName)
    {
        if (!is_string($schemaName) || $schemaName === '') {
            return false;
        }

        if (!preg_match('/^[a-zA-Z0-9_\\-]+$/', $schemaName)) {
            return false;
        }

        $ci =& get_instance();
        if (isset($ci->db) && is_object($ci->db) && isset($ci->db->database) && $ci->db->database === $schemaName) {
            return true;
        }

        if (isset($ci->db) && is_object($ci->db)) {
            $ci->db->close();
        }

        $db = array();
        include(APPPATH . 'config/database.php');
        if (!isset($db['default']) || !is_array($db['default'])) {
            return false;
        }
        $config = $db['default'];
        $config['database'] = $schemaName;
        $tenantDb = $ci->load->database($config, TRUE);
        if (!is_object($tenantDb)) {
            return false;
        }

        $ci->db = $tenantDb;

        return true;
    }
    
}
?>
