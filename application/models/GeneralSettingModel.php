<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class GeneralSettingModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function addgeneralsettingsdata($table,$insert_array,$branchID)
    {
        $this->db->select('*');
        $this->db->from ($table);
        $this->db->where('fk_branchId',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
                $this->db->set($insert_array);
                $this->db->where('fk_branchId',$branchID);
                $this->db->update($table);
                return true;
        }
        else{
           $this->db->insert($table,$insert_array);
            return $this->db->insert_id();
        }
    }
    public function inoutSetting($insert_array,$branchID)
    {
        $this->db->select('*');
        $this->db->from ('inoutsettings');
        $this->db->where('fk_adminid',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $this->db->set($insert_array);
            $this->db->where('fk_adminid',$branchID);
            $this->db->update('inoutsettings');
            return TRUE;
        }
        else{
            $insert = $this->db->insert('inoutsettings',$insert_array);
            return TRUE;
        }
    }
    public function manage_fine($insert_array,$branchID)
    {
        $this->db->select('*');
        $this->db->from ('manage_fine');
        $this->db->where('fk_branchID',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $this->db->set($insert_array);
            $this->db->where('fk_branchID',$branchID);
            $this->db->update('manage_fine');
            return TRUE;
        }
        else{
            $insert = $this->db->insert('manage_fine',$insert_array);
            return TRUE;
        }
    }
    public function firebaseServerKey($insert_array,$branchID)
    {
        $this->db->select('*');
        $this->db->from ('notification_settings');
        $this->db->where('fk_branchID',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $this->db->set($insert_array);
            $this->db->where('fk_branchID',$branchID);
            $this->db->update('notification_settings');
            return TRUE;
        }
        else{
            $insert = $this->db->insert('notification_settings',$insert_array);
            return TRUE;
        }
    }
    public function generalsettingsData($table,$branchID)
    {
        $this->db->select('*');
        $this->db->from ($table);
        $this->db->where('fk_branchId',$branchID);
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

    public function getshiftData($id,$branchID)
    {
        $this->db->select('*');
        $this->db->from ('office_shifts');
        $this->db->where('fk_branchId',$branchID);
        $this->db->where('office_shift_id',$id);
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
    public function fecthoranizatonDropdown($table)
    {
        $this->db->select('*');
        $this->db->from ($table);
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
    public function organizationsettingsData($branchID)
    {
        $this->db->select('settings.session_id,academy_years.name');
        $this->db->from ('settings');
        $this->db->where('settings.fk_branchId',$branchID);
        $this->db->join('academy_years', 'academy_years.id = settings.session_id');
        $this->db->join('academy_years', 'academy_years.id = settings.session_id');
        $this->db->join('academy_years', 'academy_years.id = settings.session_id');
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
    public function organizationsettingsDatas($branchID)
    {
        $this->db->select('settings.*,branch.branch_name,branch.branch_logo,branch.location_name,settings.session_id,settings.name as organization,academy_years.name as session_name,timezones.timezone_name,timezones.timezone_code');
        $this->db->from ('settings');
        $this->db->where('settings.fk_branchId',$branchID);
        $this->db->join('branch', 'branch.branch_id = settings.fk_branchId');
        $this->db->join('academy_years', 'academy_years.id = settings.session_id','left');
        $this->db->join('country_code', 'country_code.id = settings.country_code','left');
        $this->db->join('timezones', 'timezones.id = settings.time_zone','left');
        $this->db->join('currency', 'currency.id = settings.currency','left');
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
    public function currentsessionModel($branchID)
    {
        $this->db->select('settings.session_id,academy_years.name,academy_years.start_date,academy_years.end_date');
        $this->db->from ('settings');
        $this->db->where('settings.fk_branchId',$branchID);
        $this->db->join('academy_years', 'academy_years.id = settings.session_id');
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
    public function addFeesInfo($insert_array,$fees_recipt_settings,$branchID)
    {
        $this->db->select('id');
        $this->db->from ('fee_receipt_info');
        $this->db->where('fk_branchId',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $this->db->where('fk_branchId',$branchID);
            if($this->db->update('fee_receipt_info',$insert_array))
            {
                return true;
            }else{
                return false;
            }
        }
        else{
            if($this->db->insert('fee_receipt_info',$insert_array))
            {
                return true;
            }else{
                return false;
            }
        }

    }
    public function fees_recipt_settings($fees_recipt_settings,$branchID)
    {
        $this->db->select('id');
        $this->db->from ('fee_receipt_setting');
        $this->db->where('fk_branchId',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $this->db->where('fk_branchId',$branchID);
            if($this->db->update('fee_receipt_setting',$fees_recipt_settings))
            {
                return true;
            }else{
                return false;
            }
        }
        else{
            if($this->db->insert('fee_receipt_setting',$fees_recipt_settings))
            {
                return true;
            }else{
                return false;
            }
        }

    }
    public function legal_page($table,$branchID,$data)
    {
        $this->db->select('id');
        $this->db->from ($table);
        $this->db->where('fk_branchId',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            $this->db->where('fk_branchId',$branchID);
            if($this->db->update($table,$data))
            {
                return true;
            }else{
                return false;
            }
        }
        else{
            if($this->db->insert($table,$data))
            {
                return true;
            }else{
                return false;
            }
        }

    }
    public function fetchshiftdropdown($branchID)
    {
        $this->db->select('office_shift_id as value,shift_name as label,start_time,end_time');
        $this->db->from('office_shifts');
        $this->db->where('fk_branchID', $branchID);
        $this->db->order_by('office_shift_id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    public function fetchShifttable($branchID,$offset,$perPage)
    {
        $this->db->select('*,office_shifts.office_shift_id as id');
        $this->db->from ('office_shifts');
        $this->db->where('fk_branchID',$branchID);
        $this->db->limit($perPage, $offset);
        $this->db->order_by("office_shift_id","desc");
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
    public function getTotalRowsofTopicstable($branchID,$module_id = null,$offset = null,$perPage = null)
    {
        $this->db->select('topics.*,topics.id as id,module.title as module,classes.class,sections.section,subjects.name as subject');
        $this->db->from ('topics');
        $this->db->join('module', 'module.id = topics.module_id');
        $this->db->where('module.fk_branchID',$branchID);
        $this->db->join('classes', 'classes.id = module.class');
        $this->db->join('sections', 'sections.id = module.section');
        $this->db->join('subjects', 'subjects.id = module.subject');
        if($module_id != null)
        {
            $this->db->where('topics.module_id',$module_id);
        }
        $this->db->order_by("topics.id","desc");
        if($offset != null || $perPage != null)
        {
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
    public function getTotalRowsofTopictable($branchID,$class = null,$subject = null,$section = null,$offset = null,$perPage = null)
    {
        $this->db->select('module.id,module.title,classes.class,sections.section,subjects.name as subject');
        $this->db->from ('module');
        $this->db->where('module.fk_branchID',$branchID);
        $this->db->join('classes', 'classes.id = module.class');
        $this->db->join('sections', 'sections.id = module.section');
        $this->db->join('subjects', 'subjects.id = module.subject');
        if($class != null)
        {
            $this->db->where('module.class',$class);
        }
        if($section != null)
        {
            $this->db->where('module.section',$section);
        }
        if($subject != null)
        {
            $this->db->where('module.subject',$subject);
        }
        $this->db->order_by("module.id","desc");
        if($offset != null || $perPage != null)
        {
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

    public function getmoduleDropdown($branchID,$class,$subject,$section)
    {
        $this->db->select('module.id as value,module.title as label');
        $this->db->from ('module');
        $this->db->where('module.fk_branchID',$branchID);
        if($class != null)
        {
            $this->db->where('module.class',$class);
        }
        if($section != null)
        {
            $this->db->where('module.section',$section);
        }
        if($subject != null)
        {
            $this->db->where('module.subject',$subject);
        }
        $this->db->order_by("module.id","desc");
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

    public function checkmoduleTimetable($module_id)
    {
        $this->db->select('*');
        $this->db->from ('topic_timetable');
        $this->db->where('module_id',$module_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->where('topic_timetable.module_id', $module_id);
            $this->db->delete('topic_timetable');
            return true;
        } else {
            return true;
        }
    }

    public function existTopicReminder($branchID)
    {
        $this->db->select('*');
        $this->db->from ('topic_reminder');
        $this->db->where('fk_branchID',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->where('topic_reminder.fk_branchID', $branchID);
            $this->db->delete('topic_reminder');
            return true;
        } else {
            return true;
        }
    }
    public function gettopicsbyModeulID($module)
    {
        $this->db->select('topics.*,module.title as module_name,classes.class as class_name,sections.section as section_name,subjects.name as subject_name');
        $this->db->from ('topics');
        $this->db->where('topics.module_id',$module);
        $this->db->join('module', 'module.id = topics.module_id');
        $this->db->join('classes', 'classes.id = module.class');
        $this->db->join('sections', 'sections.id = module.section');
        $this->db->join('subjects', 'subjects.id = module.subject');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function gettopicDatabyID($id)
    {
        $this->db->select('topics.*,module.class,module.section,module.subject');
        $this->db->from ('topics');
        $this->db->where('topics.id',$id);
        $this->db->join('module', 'module.id = topics.module_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }    public function getlatefine($branchID)
    {
        $this->db->select('fine_amount as late_fine,fine_start_after_nodays');
        $this->db->from ('manage_fine');
        $this->db->where('fk_branchId',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function currencyDropdown()
    {
        $this->db->select('name as label,id as value');
        $this->db->from('currency');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function contrycodeDropdown()
    {
        $this->db->select('name as label,id as value');
        $this->db->from('country_code');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function timezoneDropdown()
    {
        $this->db->select('timezone_name as label,id as value');
        $this->db->from('timezones');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function boardsDropdown()
    {
        $this->db->select('name as label,id as value');
        $this->db->from('affliated_boards');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function inpoutSettings($data,$branchID)
    {
        $this->db->select('id');
        $this->db->from ('inoutsettings');
        $this->db->where('fk_adminid',$branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result===0) {
            if($this->db->insert('inoutsettings',$data))
            {
                return true;
            }else{
                return false;
            }
        } else {
            $this->db->where('fk_adminid',$branchID);
            if($this->db->update('inoutsettings',$data))
            {
                return true;
            }else{
                return false;
            }
        }
    }

    public function getlastaddmissionNumber($branchID)
    {
        $this->db->select('admission_no');
        $this->db->from('students');
        $this->db->where('created_by', $branchID);
        $this->db->order_by('id', 'DESC');
        $this->db->limit(1);
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $result = $query->row();
    
        if ($result) {
            return $result->admission_no;
        } else {
            return false;
        }
    }

    public function getadmissionPrefix($branchID)
    {
        $this->db->select('admission_no_prefix,admission_prefix');
        $this->db->from('settings');
        $this->db->where('fk_branchId', $branchID);
        $query = $this->db->get();
        $result = $query->row();
    
        if ($result) {
            return $result;
        } else {
            return false;
        }
    }

    public function getactivesession($branchID)
    {
        $this->db->select('academy_years.name');
        $this->db->from('settings');
        $this->db->join('academy_years', 'academy_years.id = settings.session_id');
        $this->db->where('settings.fk_branchId', $branchID);

        $query = $this->db->get();
        $result = $query->row();
    
        if ($result) {
            return $result->admission_no_prefix;
        } else {
            return false;
        }
    }

    public function getlastreceiptNumber($branchID)
    {
        $this->db->select('receipt_no');
        $this->db->from('fee_receipt');
        $this->db->where('fk_branchID', $branchID);
        $this->db->order_by('id', 'DESC');
        $this->db->limit(1);
        $query = $this->db->get();
        $result = $query->row();
    
        if ($result) {
            return $result->receipt_no;
        } else {
            return false;
        }
    }

    public function getSchoolAlldetailsForIDcard($branchID)
    {
        $this->db->select('fee_receipt_info.*');
        $this->db->from('fee_receipt_info');
        $this->db->where('fee_receipt_info.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getweekoff($branchID)
    {
        $this->db->select('weekly_off');
        $this->db->from('settings');
        $this->db->where('settings.fk_branchId', $branchID);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getmarkssheetTemplate()
    {
        $this->db->select('marksheet_template.id as value , marksheet_template.name as label,marksheet_template.temp_json,marksheet_template.description');
        $this->db->from('marksheet_template');
        $this->db->where('Status', 'Active');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function assign_templete($class_ids,$temp_id,$templete_type,$ui_id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(false);
        foreach($class_ids as $class_id )
        {
                $data =array(
                'fk_template_id'=>$temp_id,
                'class_id'=>$class_id,
                'templete_type'=>$templete_type,
                'ui_id'=>$ui_id
                
                );
                $this->db->select('id');
                $this->db->from('assign_templete');
                $this->db->where('assign_templete.class_id', $class_id);
                $query = $this->db->get();
                $result = $query->num_rows();
                if ($result== 0) {
                    $this->db->insert('assign_templete',$data);
                }else{
                    $this->db->where('assign_templete.class_id', $class_id);
                    $this->db->update('assign_templete',$data);
                }
        }
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function getassign_templete(int $branchID)
    {
        $this->db->select('classes.class,marksheet_template.name,assign_templete.id,classes.id as class_id,assign_templete.ui_id,assign_templete.templete_type');
        $this->db->from ('assign_templete');
        $this->db->join('classes', 'classes.id = assign_templete.class_id');
        $this->db->join('marksheet_template', 'marksheet_template.id = assign_templete.fk_template_id');
        $this->db->where('classes.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }

    }
    public function gettemplateDetailsByClassId($branchID,$class_id)
    {

        $this->db->select('template_details.*');
        $this->db->from ('assign_templete');
        $this->db->join('classes', 'classes.id = assign_templete.class_id');
        $this->db->join('template_details', 'template_details.fk_template_id = assign_templete.fk_template_id');
        $this->db->where('classes.fk_branchID', $branchID);
        $this->db->where('assign_templete.class_id', $class_id);
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row();
        } else {
            return false;
        }
    }
    public function updateSession( $session_id, $branchID)
    {
        $this->db->trans_begin();
        $this->db->set(array('status'=>'Deactive'));
        $this->db->where('fk_branchID', $branchID);
        if (!$this->db->update('academy_years')) {
            $this->db->trans_rollback();
            return false;
        }
        $this->db->set(array('status'=>'Active'));
        $this->db->where('id', $session_id);
        if (!$this->db->update('academy_years')) {
            $this->db->trans_rollback();
            return false;
        }
        $this->db->set(array('session_id'=>$session_id));
        $this->db->where('fk_branchId', $branchID);
        if (!$this->db->update('settings')) {
            $this->db->trans_rollback();
            return false;
        }
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return false;
        }
        $this->db->trans_commit();
        $this->db->select('*');
        $this->db->from ('academy_years');
        $this->db->where('academy_years.id', $session_id);
        $query = $this->db->get();
        return $query->result_array();
    }
}
?>
