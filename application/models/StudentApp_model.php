<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class StudentApp_model extends CI_Model
{
    function __construct()
    {
		$this->load->database();
        parent::__construct();
    }

	public function studentLogin($email,$password)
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
				$this->db->join('classes', 'classes.id = student_session.class_id','left');
				$this->db->join('sections', 'sections.id = student_session.section_id','left');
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
		return TRUE;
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
	
}
?>
