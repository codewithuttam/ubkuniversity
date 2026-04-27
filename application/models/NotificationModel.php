<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class NotificationModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function getStudentname($branchID, $keyword)
    {
        $this->db->select('students.id as value, CONCAT(students.firstname, " ", students.lastname) as label ');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.is_active', 'yes');
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->group_end();
        }
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function studentDropdown($branchID, $section_id, $class_id)
    {
        $this->db->distinct();
        $this->db->select('students.id as id, CONCAT(students.roll_no, " ", classes.class,"(", sections.section,")") as value, CONCAT(students.firstname, " ", students.lastname) as label ');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.Profile_status', 'Completed');
        if ($section_id != '') {
            $this->db->where('student_session.section_id', $section_id);
        }
        $this->db->from('students');
        //$this->db->group_by('students.id');
        $query = $this->db->get();
        return $query->result_array();
    }

    public function studentlistwithCount($branchID, $section_id, $class_id)
    {
        $this->db->distinct();
        $this->db->select('students.id as id,students.roll_no, CONCAT(students.firstname, " ", students.lastname) as full_name ');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('student_session.section_id', $section_id);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->from('students');
        //$this->db->group_by('students.id');
        $this->db->order_by('students.roll_no', 'asc');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchstafftable($branchID, $keyword, $role)
    {
        $this->db->select('staff.id as value, CONCAT(staff.name, " ", staff.surname) as label');
        $this->db->from('staff');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.fk_roleid', $role);
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('staff.name', $keyword, false);
            $this->db->or_like('staff.surname', $keyword, false);
            $this->db->group_end();
        }
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getNoticeTable($staffID, $offset, $perPage)
    {
        $this->db->select('*');
        $this->db->where("created_id", $staffID);
        $this->db->from('notices');
        $this->db->limit($perPage, $offset);
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return  $query->result_array();
        } else {
            return false;
        }
    }

    public function getMeetingTable($branchID, $offset, $perPage)
    {
        $this->db->select('m.*,classes.class,sections.section');
        $this->db->join('classes', 'm.class_id = classes.id');
        $this->db->join('sections', 'm.section_id = sections.id');
        $this->db->where("created_by", $branchID);
        $this->db->from('meetings m');
        $this->db->limit($perPage, $offset);
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return  $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchstudenttableforList($branchID, $offset, $perPage, $classID = null, $sectionID = null, $keyword = null, $active_session = null)
    {
        $this->db->select('students.admission_no,students.ec_no,students.roll_no,students.firstname,students.lastname,students.id as id,classes.class,sections.section,students.father_name,students.dob,students.gender,students.mobileno,categories.category,students.steps,students.Profile_status');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
        }
        if ($sectionID !== null) {
            $this->db->where('student_session.section_id', $sectionID);
        }
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->like('students.admission_no', $keyword, false);
            $this->db->or_like('students.ec_no', $keyword, false);
            $this->db->or_like('students.roll_no', $keyword, false);
            $this->db->or_like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->or_like('students.mobileno', $keyword, false);
            $this->db->or_like('students.gender', $keyword, false);
            $this->db->or_like('students.guardian_phone', $keyword, false);
            $this->db->or_like('students.father_phone', $keyword, false);
            $this->db->or_like('students.mother_phone', $keyword, false);
            $this->db->or_like('students.dob', $keyword, false);
            $this->db->group_end();
        }
        $this->db->where('student_session.session_id', $active_session);
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();

        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getStudentnoticelist($branchID, $offset = null, $perPage = null)
    {
        $date = date('Y-m-d');
        $this->db->select('*');
        $this->db->where("created_id", $branchID);
        $this->db->where("visible_student", 'yes');
        $this->db->where("is_active", 'yes');
        $this->db->where("publish_date <=", $date);
        $this->db->from('notices');
        if ($offset != null || $perPage != null) {
            $this->db->order_by('id', 'DESC');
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
        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function getstudentNotification($branchID, $studentID, $offset = null, $perPage = null)
    {
        $this->db->select('*');
        $this->db->where("fk_branchID", $branchID);
        $this->db->where("type", 'student');
        $this->db->where("student_id", $studentID);
        $this->db->from('notification_table');
        if ($offset != null || $perPage != null) {
            $this->db->order_by('id', 'DESC');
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
        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function getstaffNotification($branchID, $staffID, $offset = null, $perPage = null)
    {
        $this->db->select('*');
        $this->db->where("fk_branchID", $branchID);
        $this->db->where("type", 'student');
        $this->db->where("staff_id", $staffID);
        $this->db->from('notification_table');
        if ($offset != null || $perPage != null) {
            $this->db->order_by('id', 'DESC');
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
        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function getStaffnoticelist($branchID, $offset = null, $perPage = null)
    {
        $date = date('Y-m-d');
        $this->db->select('*');
        $this->db->where("created_id", $branchID);
        $this->db->where("visible_staff", 'yes');
        $this->db->where("is_active", 'yes');
        $this->db->where("publish_date <=", $date);
        $this->db->from('notices');
        if ($offset != null || $perPage != null) {
            $this->db->order_by('publish_date', 'DESC');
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
        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function fetchmessagecountofStaff($staffID, $branchID, $class_id, $section_id, $perPage = null, $offset = null)
    {
        $this->db->select('messages.*');
        $this->db->from('messages');
        $this->db->join('individual_message', 'individual_message.message_id = messages.id');
        $this->db->join('student_session', 'student_session.student_id = individual_message.student_id');

        $this->db->where('messages.fk_branchID', $branchID);
        $this->db->where('messages.fk_staffID', $staffID);
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('student_session.section_id', $section_id);
        $this->db->group_by('messages.id');
        $this->db->order_by('messages.id', 'desc');

        if ($perPage != null || $offset != null) {
            $this->db->limit($perPage, $offset);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $query->result_array();
            } else {
                return false;
            }
        } else {
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $result;
            } else {
                return false;
            }
        }
    }
    public function messagetecherApp($staffID, $branchID, $class_id, $section_id, $perPage = null, $offset = null)
    {
        $this->db->select('messages.*');
        $this->db->from('messages');
        $this->db->join('class_message', 'class_message.message_id = messages.id', 'left');
        $this->db->where('messages.fk_branchID', $branchID);
        $this->db->where('messages.fk_staffID', $staffID);
        // $this->db->where('class_message.class_id', $class_id);
        // $this->db->where('class_message.section_id', $section_id);
        $this->db->group_by('messages.id');
        $this->db->order_by('messages.id', 'desc');

        if ($perPage != null || $offset != null) {
            $this->db->limit($perPage, $offset);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $query->result_array();
            } else {
                return false;
            }
        } else {
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                return $result;
            } else {
                return false;
            }
        }
    }

    public function getstudentsfromMessageId($id, $staffID)
    {
         $this->db->distinct();
        $this->db->select('students.id as student_id,CONCAT(students.firstname, " ", students.lastname) as full_name,students.roll_no');
        $this->db->from('messages');
        $this->db->join('class_message', 'class_message.message_id = messages.id');
        $this->db->join('student_session', 'student_session.class_id = class_message.class_id');
        $this->db->join('students', 'students.id = student_session.student_id ');
        $this->db->where('messages.id', $id);
        $this->db->where('messages.fk_staffID', $staffID);
        $this->db->group_by('students.id, students.firstname, students.lastname, students.roll_no');
        $this->db->order_by('students.roll_no', 'asc');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstudenttokenbyclasssection($class_id, $section_id, $branchID)
    {
        $this->db->select('students.id,students.device_token');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('student_session.section_id', $section_id);
        $this->db->from('students');
        $query = $this->db->get();

        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstudenttokenbystudentID($ID, $branchID)
    {
         $this->db->distinct();
        $this->db->select('students.id,students.device_token');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.id', $ID);
        $this->db->from('students');
        //$this->db->group_by('students.id');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getpushNotificationStudent($branchID)
    {
        $this->db->select('students.device_token');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.device_token!=', '');
        $this->db->from('students');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'device_token');
    }
    public function getpushNotificationByStudentIds($branchID, $stduentids)
    {
        $this->db->select('students.device_token');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.created_by', $branchID);
        $this->db->where_in('students.id', $stduentids);
        $this->db->where('students.device_token!=', '');
        $this->db->from('students');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'device_token');
    }
    public function getStudentPhoneNo($branchID, $stduentids)
    {
        $this->db->select('students.guardian_phone');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.created_by', $branchID);
        $this->db->where_in('students.id', $stduentids);
        $this->db->from('students');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'guardian_phone');
    }
    public function getpushNotificationBydeviceTokenByClassSection($branchID, $class_id, $section_ids)
    {
        $this->db->distinct();
        $this->db->select('students.device_token');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.created_by', $branchID);
        $this->db->where_in('student_session.section_id', $section_ids);
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.device_token!=', '');
        $this->db->from('students');
        //$this->db->group_by('students.id');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'device_token');
    }
    public function getPhoneNoClassSection($branchID, $class_id, $section_ids)
    {
        $this->db->distinct();
        $this->db->select('students.guardian_phone');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('academy_years', 'academy_years.id = student_session.session_id');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.created_by', $branchID);
        $this->db->where_in('student_session.section_id', $section_ids);
        $this->db->where('student_session.class_id', $class_id);
        $this->db->from('students');
        //$this->db->group_by('students.id');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'guardian_phone');
    }
    public function getpushNotificationStudentById($branchID, $studentID)
    {
        $this->db->select('students.device_token');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.id', $studentID);
        $this->db->where('students.device_token!=', '');
        $this->db->from('students');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'device_token');
    }
    public function pushNotificationStaff($branchID, $roles)
    {
        $this->db->select('device_token');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where_in('fk_roleid', $roles);
        $this->db->where('device_token!=', '');
        $this->db->where('steps', 3);
        $this->db->from('staff');
        $query = $this->db->get();
        $data=    array_column($query->result_array(), 'device_token');
        return $data;
    }
    public function pushNotificationByStaffIds($branchID, $staffids)
    {
        $this->db->select('device_token');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where_in('staff.id', $staffids);
        $this->db->where('device_token!=', '');
        $this->db->where('steps', 3);
        $this->db->from('staff');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'device_token');
    }
    public function phoneNoStaffIds($branchID, $staffids)
    {
        $this->db->select('contact_no');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where_in('staff.id', $staffids);
        $this->db->where('steps', 3);
        $this->db->from('staff');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'contact_no');
    }

    public function getNotificationsByPublishDate($publish_date, $branchID)
    {

        $this->db->select('notices.*');
        // $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->where('notices.created_by', $branchID);
        $this->db->where('notices.publish_date', $publish_date);
        $this->db->from('notices');
        $query = $this->db->get();

        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstaffRole($id)
    {
        $this->db->select('role_id');
        $this->db->where('notification_roles.notices_id', $id);
        $this->db->from('notification_roles');
        $query = $this->db->get();
        return $ids = array_column($query->result_array(), 'role_id');
    }

    public function getpushNotificationStudentAndNameById($branchID, $studentID)
    {
        $this->db->select('students.device_token,CONCAT(students.firstname," ",students.lastname) as full_name,branch.branch_name,students.guardian_phone');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->join('branch', 'branch.branch_id = students.created_by');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.id', $studentID);
        $this->db->where('students.device_token!=', '');
        $this->db->from('students');
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getpushNotificationStudentTransportAndNameById($branchID, $student_id)
    {
        $this->db->select('students.device_token,CONCAT(students.firstname," ",students.lastname) as full_name,route_stoppage.stop_name,transport_route.route_title');
        $this->db->join('student_transport_routes', 'student_transport_routes.fk_student_id = students.id');
        $this->db->join('transport_route', 'transport_route.id = student_transport_routes.fk_route_id');
        $this->db->join('route_stoppage', 'route_stoppage.id = student_transport_routes.stop_id');
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.id', $student_id);
        $this->db->where('students.device_token!=', '');
        $this->db->from('students');
        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }

    public function getactiveSession($branchID)
    {
        $this->db->select('settings.session_id,sms_alert_setting.fk_fees_alert');
        $this->db->join('sms_alert_setting', 'sms_alert_setting.fk_branchID = settings.fk_branchId', 'left');
        $this->db->where('settings.fk_branchId', $branchID);
        $this->db->from('settings');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getmemberforWhatsapp($branchID,$staffid_str){
        
        ///$staff_id=explode(',',$staffid_str);
        $this->db->select("CONCAT('91', contact_no, '@c.us') AS whatsapp_number");
        $this->db->from('staff');
        $this->db->where_in('staff.id', $staffid_str);
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        $whatsapp_numbers= array_column($query->result_array(), 'whatsapp_number');
        //print_r($whatsapp_numbers);exit;
        return array_unique($whatsapp_numbers);
    }
    public function getmemberforWhatsappStudent($branchID,$class_id,$section_id){
        //$staff_id=explode(',',$staffid_str);
        $this->db->select("CONCAT('91', guardian_phone, '@c.us') AS whatsapp_number");
        $this->db->from('students');
        $this->db->join('student_section', 'student_section.student_id = students.id');
        $this->db->where('created_by', $branchID);
        $this->db->where('student_section.class_id', $class_id);
        $this->db->where('student_section.section_id', $section_id);
        $query = $this->db->get();
        $whatsapp_numbers= array_column($query->result_array(), 'whatsapp_number');
        return array_unique($whatsapp_numbers);
    }
}
