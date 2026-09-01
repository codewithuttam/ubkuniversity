<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class TransportModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function check_vehicle($value,$branchID)
    {
        $this->db->select('id');
        $this->db->from('vehicle_routes');
        $this->db->where('vehicle_routes.fk_branchID', $branchID);
        $this->db->where('vehicle_routes.vehicle_id', $value);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0){
            return true;
        }else{
            return false;
        }
    }
    public function check_route($route,$branchID)
    {
        $this->db->select('id');
        $this->db->from('vehicle_routes');
        $this->db->where('vehicle_routes.fk_branchID', $branchID);
        $this->db->where('vehicle_routes.route_id', $route);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0){
            $this->db->where('vehicle_routes.fk_branchID', $branchID);
            $this->db->where('vehicle_routes.route_id', $route);
            $this->db->delete('vehicle_routes');
            return true;
        }else{
            return true;
        }
    }

    public function getVehicleDropdown($branchID,$route_id = null)
    {
        $this->db->distinct();
        $this->db->select('vehicles.id as value, CONCAT(vehicles.vehicle_no, "-", vehicles.vehicle_model)  as label');
        $this->db->from('vehicles');
        $this->db->join('vehicle_routes', 'vehicle_routes.vehicle_id = vehicles.id','left');
        $this->db->where('vehicles.fk_branchID', $branchID);
        if($route_id != null)
        {
            $this->db->where('vehicle_routes.route_id', $route_id);
        }
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0){
            return  $query->result_array();
        }else{
            return false;
        }
    }

    public function getVehicleData($branchID,$routeID)
    {
        $this->db->select('vehicle_routes.vehicle_id as value');
        $this->db->from('vehicle_routes');
        $this->db->where('vehicle_routes.fk_branchID', $branchID);
        $this->db->where('vehicle_routes.route_id', $routeID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0){
            return  $query->result_array();
        }else{
            return false;
        }
    }
    public function getvehicle_list_routes ($branchID)
    {
        $this->db->distinct();
        $this->db->select('vehicle_routes.route_id, transport_route.route_title,vehicle_routes.vehicle_id,');
        $this->db->from ('vehicle_routes');
        $this->db->where('vehicle_routes.fk_branchID',$branchID);
        $this->db->join('transport_route', 'transport_route.id = vehicle_routes.route_id');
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
    public function getassignedVehicleTable($branchID,$vehicle_id)
    {
        $this->db->select('CONCAT(vehicles.vehicle_no, "-", vehicles.vehicle_model)  as vehicle_name,vehicle_routes.start_time,vehicle_routes.drop_time,vehicle_routes.type,drivers.name as driver_name,drivers.Driver_licence,drivers.contact_number as driver_contact_number ');
        $this->db->from ('vehicles');
        $this->db->where('vehicles.id',$vehicle_id);
        $this->db->where('vehicles.fk_branchID',$branchID);
        $this->db->join('vehicle_routes', 'vehicles.id = vehicle_routes.vehicle_id');
        $this->db->join('drivers', 'drivers.id = vehicle_routes.driver_id');
        $query = $this->db->get();
                //echo $this->db->last_query(); exit;

        return $result = $query->result_array();
    }

    public function getTransportSetails($branchID,$duration,$route = null,$class = null,$section = null,$student_id = null)
    {
        $session_start = $duration[0];
        $session_end = $duration[1];
        $this->db->select('students.id,transport_route.route_title,CONCAT(students.firstname, " ", students.lastname) as full_name,classes.class,sections.section as section,students.roll_no');
        $this->db->from ('student_transport_routes');
        $this->db->join('students', 'students.id = student_transport_routes.fk_student_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('transport_route', 'transport_route.id = student_transport_routes.fk_route_id');
        if($route != null)
        {
            $this->db->where('student_transport_routes.fk_route_id',$route);
        }
        if($class != null)
        {
            $this->db->where('student_session.class_id',$class);
        }
        if($section != null)
        {
            
            $this->db->where('student_session.section_id',$section);
        }
        if($student_id != null)
        {
            $this->db->where('student_session.section_id',$section);
        }
        $this->db->where("DATE(student_transport_routes.start_date) BETWEEN '$session_start' AND '$session_end'" );
        $this->db->where('students.created_by',$branchID);
        $this->db->where('student_transport_routes.status','Active');

        // if($staff_id != null)
        // {
        //     $this->db->where('staff.id',$staff_id);
        // }
        // if($role_id != null)
        // {
        //     $this->db->where('staff.fk_roleid',$role_id);
        // }
        $query = $this->db->get();
            //   echo  $this->db->last_query(); exit;

        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
        }
        else{ 
            return false ;
        }
    }
    public function fetchrouteStudentList($branchID,$offset,$perPage,$classID,$sectionID)
    {
        $this->db->distinct();
        $this->db->select('student_transport_routes.id as id,student_transport_routes.start_date,students.admission_no,transport_route.route_title,students.roll_no,students.firstname,students.lastname,students.id as student_id,classes.class,sections.section,students.father_name,students.dob,students.gender,students.mobileno,categories.category,student_transport_routes.fk_route_id');
        $this->db->from ('students');
        $this->db->where('students.created_by',$branchID);
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('student_transport_routes', 'student_transport_routes.fk_student_id = students.id','left');
        $this->db->join('transport_route', 'transport_route.id = student_transport_routes.fk_route_id','left');
        $this->db->join('classes', 'classes.id = student_session.class_id','left');
        $this->db->join('sections', 'sections.id = student_session.section_id','left');
        $this->db->join('categories', 'categories.id = students.category_id','left');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
        }
        if($sectionID!== null)
        {
            $this->db->where('student_session.section_id', $sectionID);
        }
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->limit($perPage, $offset);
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



    public function getrouteDropdown($branchID)
    {
        $this->db->select('transport_route.id as value, transport_route.route_title as label');
        $this->db->from('transport_route');
        $this->db->where('transport_route.fk_branchID', $branchID);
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

    public function getstoppageDropdown($route_id)
    {
        $this->db->select('route_stoppage.id as value, route_stoppage.stop_name as label');
        $this->db->from('route_stoppage');
        $this->db->where('route_stoppage.fk_route_id', $route_id);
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
    

    public function getRouteAssignStudentdatabyID($id)
    {
        $this->db->select('student_transport_routes.*,students.firstname,students.lastname');
        $this->db->from ('student_transport_routes');
        $this->db->where('student_transport_routes.id',$id);
        $this->db->join('students', 'students.id = student_transport_routes.fk_student_id');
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

    public function getchechkedVehicleData($branchID,$route_id)
    {
        $this->db->select('vehicles.id');
        $this->db->from ('vehicle_routes');
        $this->db->where('vehicle_routes.route_id',$route_id);
        $this->db->where('vehicle_routes.fk_branchID',$branchID);
        $this->db->join('vehicles', 'vehicles.id = vehicle_routes.vehicle_id');
        //$this->db->group_by('vehicle_routes.route_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return array_column($query->result_array(),"id");
        }
        else{ 
            return false ;
        }
    }
    public function getvehicleListByRouteId($branchID,$route_id)
    {
        $this->db->distinct();
        $this->db->select('vehicles.id as value,CONCAT(vehicles.vehicle_no, "-", vehicles.vehicle_model)  as label');
        $this->db->from ('vehicle_routes');
        $this->db->where('vehicle_routes.route_id',$route_id);
        $this->db->join('vehicles', 'vehicles.id = vehicle_routes.vehicle_id');
        $query = $this->db->get();
        return $query->result_array();
       
    }

    public function getvehicleListByRouteIdwithCount($branchID, $route_id)
    {
        $this->db->select('vehicles.id as value, CONCAT(vehicles.vehicle_no, "-", vehicles.vehicle_model, " (", COUNT(DISTINCT student_transport_routes.fk_student_id), ")") as label');
        $this->db->from('vehicle_routes');
        $this->db->where('vehicle_routes.route_id', $route_id);
        $this->db->where('vehicle_routes.fk_branchID', $branchID);
        $this->db->join('vehicles', 'vehicles.id = vehicle_routes.vehicle_id');
        $this->db->join('student_transport_routes', 'student_transport_routes.vehicle_id = vehicle_routes.vehicle_id', 'left');
        $this->db->group_by(array('vehicles.id', 'vehicles.vehicle_no', 'vehicles.vehicle_model'));
        $query = $this->db->get();
        $result = $query->num_rows();
    
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function assignRouteTime($routeTimeTable)
    {
        $this->db->select('id');
        $this->db->from ('vehicle_routes');
        $this->db->where('fk_branchID',$routeTimeTable['fk_branchID']);
        $this->db->where('route_id',$routeTimeTable['route_id']);
        $this->db->where('vehicle_id',$routeTimeTable['vehicle_id']);
        $this->db->where('driver_id',0);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
                $assign_data= $query->result_array();
                $assign_id=$assign_data[0]['id'];
                $this->db->where('id',$assign_id);
                if($this->db->update('vehicle_routes', $routeTimeTable))
                {
                  return true;
                }
                else{
                return false;
               }
        }
        else{
            if($this->db->insert('vehicle_routes', $routeTimeTable))
            {
                return true;
            }else{
                return false;
            }
        }
          
    }
    public function assignRouteTimeList($branchID)
    {
            $this->db->distinct();
            $this->db->select('vehicle_routes.id as routeId,transport_route.route_title,transport_route.fare,vehicle_routes.start_time, CONCAT(vehicles.vehicle_no, "-", vehicles.vehicle_model) as vehicle_name, vehicle_routes.drop_time,vehicle_routes.drop_time,vehicle_routes.type,drivers.name as driver_name');
            $this->db->from ('vehicle_routes');
            $this->db->where('vehicle_routes.fk_branchID',$branchID);
            $this->db->join('vehicles', 'vehicles.id = vehicle_routes.vehicle_id');
            $this->db->join('transport_route', 'transport_route.id = vehicle_routes.route_id');
            $this->db->join('drivers', 'drivers.id = vehicle_routes.driver_id');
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

    public function getrouteStoppageDatabyRouteID($route_id)
    {
        $this->db->select('route_stoppage.*');
        $this->db->from ('route_stoppage');
        $this->db->where('route_stoppage.fk_route_id',$route_id);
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

    public function deleteaddedStopage($route_id)
    {
        $this->db->select('id');
        $this->db->from('route_stoppage');
        $this->db->where('route_stoppage.fk_route_id',$route_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0){
            $this->db->where('route_stoppage.fk_route_id', $route_id);
            $this->db->delete('route_stoppage');
            return true;
        }else{
            return true;
        }
    }

    public function getroute($branchID)
    {
        $this->db->select('transport_route.*');
        $this->db->from ('transport_route');
        $this->db->where('transport_route.fk_branchID',$branchID);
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

    public function getstudentListbyvehicleID($id)
    {
        $this->db->distinct();
        $this->db->select('student_transport_routes.id as id,CONCAT(students.firstname, " ", students.lastname) as full_name,classes.class as Class_name,sections.section,transport_route.route_title,route_stoppage.stop_name,fee_receipt.payment_status');
        $this->db->from ('student_transport_routes');
        $this->db->where('student_transport_routes.vehicle_id',$id);
        $this->db->join('transport_route', 'transport_route.id = student_transport_routes.fk_route_id');
        $this->db->join('route_stoppage', 'route_stoppage.id = student_transport_routes.stop_id');
        $this->db->join('students', 'students.id = student_transport_routes.fk_student_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id','left');
        $this->db->join('transaction_transport', 'transaction_transport.student_route_id = student_transport_routes.id','left');
        $this->db->join('fee_receipt', 'fee_receipt.id = transaction_transport.receipt_id','left');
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

    public function searchTransportfeesByClassDueDaterow($branchID, $years_months_days, $class, $section_id)
    {
        $this->db->distinct();
        $this->db->select('students.id, students.firstname, students.lastname, students.father_name, students.guardian_phone, classes.class, sections.section, classes.id as class_id, sections.id as section_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('student_transport_routes', 'student_transport_routes.fk_student_id = students.id');
        $this->db->where("DATE_FORMAT(student_transport_routes.start_date,'%Y-%m') <=", $years_months_days);

    
        // Subquery to get payment status
        $subquery = '(SELECT IFnull(MAX(student_trasport_fees_master.payment_status), "due") FROM student_trasport_fees_master WHERE student_trasport_fees_master.fk_student_id = student_transport_routes.fk_student_id AND DATE_FORMAT(student_trasport_fees_master.fee_collect_for, "%Y-%m") = ' . $this->db->escape($years_months_days) .')';
        $this->db->select($subquery . ' as payment_status', false);
    
        if ($class != '') {
            $this->db->where('student_session.class_id', $class);
        }
    
        if ($section_id != "") {
            $this->db->where('student_session.section_id', $section_id);
        }
        $this->db->where('students.created_by', $branchID);
        $this->db->from('students');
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

    public function getTransportCollection($branchID, $offset, $perPage, $years_months_days, $class, $section_id)
    {
        $this->db->distinct();
        $this->db->select('students.id, students.firstname, students.lastname, students.father_name, students.guardian_phone, classes.class, sections.section, classes.id as class_id, sections.id as section_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('student_transport_routes', 'student_transport_routes.fk_student_id = students.id');
        $this->db->where("DATE_FORMAT(student_transport_routes.start_date,'%Y-%m')<=", $years_months_days);
        $subquery = '(SELECT IFnull(MAX(student_trasport_fees_master.payment_status), "due") FROM student_trasport_fees_master WHERE student_trasport_fees_master.fk_student_id = student_transport_routes.fk_student_id AND DATE_FORMAT(student_trasport_fees_master.fee_collect_for, "%Y-%m") = ' . $this->db->escape($years_months_days) .')';
        $this->db->select($subquery . ' as payment_status', false);
        if ($class != '') {
            $this->db->where('student_session.class_id', $class);
        }
        if ($section_id != "") {
            $this->db->where('student_session.section_id', $section_id);
        }
        $this->db->where('students.created_by', $branchID);
        $this->db->from('students');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        //echo $this->db->last_query();exit;
        return $query->result_array();
    }

    public function getStudenttransportFeesDetails($branchID,$student_id)
    {
        $this->db->select('transport_route.fare,');
        $this->db->from ('transport_route');
        $this->db->join('student_transport_routes', 'student_transport_routes.fk_route_id = transport_route.id');
        $this->db->where('student_transport_routes.fk_student_id',$student_id);
        $this->db->where('transport_route.fk_branchID',$branchID);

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

    public function getStudenttransportdata($student_id,$branchID)
    {
        $this->db->select('student_transport_routes.start_date,transport_route.fare');
        $this->db->from ('student_transport_routes');
        $this->db->where('student_transport_routes.fk_student_id',$student_id);
        $this->db->join('transport_route', 'transport_route.id = student_transport_routes.fk_route_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result>0)
        {
            return $query->result_array();
            //return $query->row()->start_date;
        }
        else{ 
            return false ;
        }
    }

    public function getStudentUpcomingTansportFees($student_id, $branchID, $session_end, $session_start)
    {
        $this->db->select('student_transport_routes.rootCost, DATE_FORMAT(stm.fee_collect_for, "%Y-%m") as date');
        $this->db->select('(SELECT IFnull(MAX(payment_status), "due") FROM student_trasport_fees_master 
                                WHERE fk_student_id = ' . $this->db->escape($student_id) . ' 
                                AND DATE_FORMAT(fee_collect_for, "%Y-%m") = DATE_FORMAT(stm.fee_collect_for, "%Y-%m")) as payment_status', false);
        $this->db->from('student_transport_routes');
        $this->db->join('student_trasport_fees_master stm', 'stm.fk_student_id = student_transport_routes.fk_student_id');
        $this->db->where('student_transport_routes.fk_student_id', $student_id);
        $this->db->where("DATE_FORMAT(stm.fee_collect_for, '%Y-%m') BETWEEN '$session_start' AND '$session_end'", null, false);
        $this->db->where('stm.payment_status !=', 'paid');
        $query = $this->db->get();
    
        $result = $query->result_array();
    
        return $result;
    }
    
    public function getStudentPaidTansportFees($student_id,$branchID,$endyearMonth,$startyearMonth)
    {
        //echo $startyearMonth;exit;
        $this->db->select('*');
        $this->db->from ('student_trasport_fees_master');
        $this->db->join('fee_receipt', 'fee_receipt.id = student_trasport_fees_master.fk_receipt_id');
        $this->db->where('student_trasport_fees_master.fk_student_id',$student_id);
        $this->db->where("fee_receipt.fk_branchID",$branchID);
        $this->db->where('student_trasport_fees_master.payment_status','Paid');
        $this->db->where("DATE_FORMAT(student_trasport_fees_master.fee_collect_for, '%Y-%m') BETWEEN '$startyearMonth' AND '$endyearMonth'" );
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
    // public function getFeesMasterPaid($branchID,$fk_receipt_id)
    // {
    //     $this->db->select('*');
    //     $this->db->where("fk_branchID",$branchID);
    //     $this->db->where("id",$fk_receipt_id);
    //     $this->db->from('fee_receipt');
    //     $query=$this->db->get();
    //     $result = $query->num_rows();
    //     if($result>0)
    //     {
    //         return $query->result_array();
    //     }
    //     else{ 
    //         return false ;
    //     }
    // }
    public function getStudentDueTansportFees($student_id, $branchID, $startyearMonth,$amount)
    {
        $todayYearMonth = date('Y-m');

        $months = array();
        $currentMonth = $startyearMonth;

        while ($currentMonth <= $todayYearMonth) {
            $months[] = $currentMonth;
            $currentMonth = date('Y-m', strtotime("$currentMonth +1 month"));
        }
        $this->db->select("DATE_FORMAT(fee_collect_for, '%Y-%m') as existing_month");
        $this->db->from('student_trasport_fees_master');
        $this->db->where('fk_student_id', $student_id);
        $this->db->where_in("DATE_FORMAT(fee_collect_for, '%Y-%m')", $months);
        $query = $this->db->get();
        $existingMonths = $query->result_array();

        $existingMonthsArray = array_column($existingMonths, 'existing_month');
        

        $newMonths = array_diff($months, $existingMonthsArray);
        $newMonthsData = array();
        foreach ($newMonths as $newMonth) {
            $newMonthsData[] = array(
                'month' => $newMonth,
                'amount' => $amount
            );
        }
        return $newMonthsData;
    }
    public function getStudentupcomingTansportFeess($student_id, $branchID, $endyearMonth, $amount)
    {
        $todayYearMonth = date('Y-m');
        $months = array();

        $currentMonth = date('Y-m', strtotime("$todayYearMonth +1 month"));
        
        while ($currentMonth <= $endyearMonth) {
            $months[] = $currentMonth;
            $currentMonth = date('Y-m', strtotime("$currentMonth +1 month"));
        }

        if (!empty($months)) {
            $this->db->select("DATE_FORMAT(fee_collect_for, '%Y-%m') as existing_month");
            $this->db->from('student_trasport_fees_master');
            $this->db->where('fk_student_id', $student_id);
            $this->db->where_in("DATE_FORMAT(fee_collect_for, '%Y-%m')", $months);
            $query = $this->db->get();
            $existingMonths = $query->result_array();

            $existingMonthsArray = array_column($existingMonths, 'existing_month');

            $newMonths = array_diff($months, $existingMonthsArray);
            $newMonthsData = array();

            foreach ($newMonths as $newMonth) {
                $newMonthsData[] = array(
                    'month' => $newMonth,
                    'amount' => $amount
                );
            }
            return $newMonthsData;
        } else {
            // Handle the case where $months is empty
            return array();
        }
    }

    public function studentDetailsByClassSection($class = '',$section = '',$student_id = '',$branchID=null,$academy_session_id=null)
    {
         $this->db->distinct();
        $this->db->select('students.id as student_id, CONCAT(students.firstname, " ", students.lastname) as student_full_name,classes.class,classes.id as class_id,sections.section,sections.id as section_id,student_transport_routes.start_date,student_transport_routes.rootCost');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        if($class!='')
        {
        $this->db->where('student_session.class_id', $class);
        }
        
        $this->db->where('students.Profile_status','Completed');
        if($section!='')
        {
            $this->db->where('student_session.section_id', $section);
        }
        if($student_id!='')
        {
             $this->db->where('students.id', $student_id);
        }
         $this->db->where('student_session.session_id', $academy_session_id);
         $this->db->where('student_session.fk_createdby', $branchID);
        $this->db->join('student_transport_routes', 'student_transport_routes.fk_student_id = students.id');
        //$this->db->where("DATE_FORMAT(student_transport_routes.start_date,'%Y-%m') <=", $yearMonth);
        $this->db->from('students');
        $query = $this->db->get();
        // echo $this->db->last_query(); exit;
        return $query->result_array();
    }

    public function getFeesMasterPaidReports($branchID,$class,$academy_session_id,$fk_receipt_id)
    {
         $this->db->select('fee_groups_feetype.id,fee_groups_feetype.duration, fee_groups_feetype.session_id,fee_groups_feetype.amount as paid_amount, feetype.type as fees_name,feetype.code as fees_code,student_fees_master.fess_collect_date,student_fees_master.fee_collect_for,fee_receipt.receipt_no');
         $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
         $this->db->join('student_fees_master', 'student_fees_master.fee_session_group_id  = fee_groups_feetype.id');
         $this->db->join('fee_receipt', 'fee_receipt.id  = student_fees_master.fk_receipt_id');
         $this->db->where("student_fees_master.fk_receipt_id ",$fk_receipt_id );
         if($class!='')
         {     
          $this->db->where("fee_groups_feetype.class_id",$class);
         }
        $this->db->where("fee_groups_feetype.session_id",$academy_session_id);
        $this->db->where("fee_groups_feetype.fk_branchID",$branchID);
         $this->db->from('fee_groups_feetype');
         $query=$this->db->get();
         return $query->result_array();
    }

    public function getStudentrouteDetails($student_id,$branchID)
    {
        $this->db->distinct();
        $this->db->select("route_stoppage.stop_name,route_stoppage.pickup_time,route_stoppage.drop_time,drivers.image as driver_image,drivers.name as driver,drivers.contact_number,vehicles.vehicle_no,vehicles.vehicle_model,vehicles.gps_url,transport_route.route_title");
        $this->db->from ('student_transport_routes');
        $this->db->where('student_transport_routes.fk_student_id', $student_id);
        $this->db->where('student_transport_routes.status', 'Active');
        $this->db->join('transport_route', 'transport_route.id = student_transport_routes.fk_route_id');
        $this->db->join('vehicles', 'vehicles.id = student_transport_routes.vehicle_id');
        $this->db->join('route_stoppage', 'route_stoppage.id = student_transport_routes.stop_id');
        $this->db->join('vehicle_routes', 'vehicle_routes.vehicle_id = student_transport_routes.vehicle_id');
        $this->db->join('drivers', 'drivers.id = vehicle_routes.driver_id','left');
        $this->db->where('vehicles.fk_branchID', $branchID);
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
    public function addstoppageToRoute(int $route_id, array $add_stoppage, array $edit_stoppage, array $delete_stoppage): bool
    {
       if (empty($add_stoppage) && empty($edit_stoppage) && empty($delete_stoppage)) {
            return true;
       }

       $this->db->trans_begin();

       try {
            foreach ($add_stoppage as $value) {
                $data = array(
                    'fk_route_id' => $route_id,
                    'stop_name' => $value['name'],
                    'pickup_time' => $value['pickTime'],
                    'drop_time' => $value['drop_time']
                );

                if (!$this->db->insert('route_stoppage', $data)) {
                    $this->db->trans_rollback();
                    return false;
                }
            }

            foreach ($edit_stoppage as $value) {
                $updated = $this->db
                    ->where('id', $value['id'])
                    ->update('route_stoppage', array(
                        'stop_name' => $value['name'],
                        'pickup_time' => $value['pickTime'],
                        'drop_time' => $value['drop_time']
                    ));

                if (!$updated) {
                    $this->db->trans_rollback();
                    return false;
                }
            }

            if (!empty($delete_stoppage)) {
                $deleted = $this->db
                    ->where_in('id', $delete_stoppage)
                    ->delete('route_stoppage');

                if (!$deleted) {
                    $this->db->trans_rollback();
                    return false;
                }
            }

            if ($this->db->trans_status() === false) {
                $this->db->trans_rollback();
                return false;
            }

            $this->db->trans_commit();
            return true;
       } catch (Throwable $throwable) {
            $this->db->trans_rollback();
            return false;
       }
    }

    /**
     * @param int[] $studentIds
     * @return int[]
     */
    public function getExistingStudentIdsForBranch($branchID, array $studentIds)
    {
        if (empty($studentIds)) {
            return array();
        }
        $this->db->select('id');
        $this->db->from('students');
        $this->db->where('created_by', $branchID);
        $this->db->where_in('id', $studentIds);
        return array_map('intval', array_column($this->db->get()->result_array(), 'id'));
    }

    /**
     * @param int[] $routeIds
     * @return int[]
     */
    public function getExistingRouteIdsForBranch($branchID, array $routeIds)
    {
        if (empty($routeIds)) {
            return array();
        }
        $this->db->select('id');
        $this->db->from('transport_route');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where_in('id', $routeIds);
        return array_map('intval', array_column($this->db->get()->result_array(), 'id'));
    }

    /**
     * @param int[] $vehicleIds
     * @return int[]
     */
    public function getExistingVehicleIdsForBranch($branchID, array $vehicleIds)
    {
        if (empty($vehicleIds)) {
            return array();
        }
        $this->db->select('id');
        $this->db->from('vehicles');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where_in('id', $vehicleIds);
        return array_map('intval', array_column($this->db->get()->result_array(), 'id'));
    }

    /**
     * Maps stop id => its owning route id, so callers can confirm a stop
     * belongs to the route given for that row without a query per row.
     *
     * @param int[] $stopIds
     * @return array<int,int>
     */
    public function getStopRouteMapByIds(array $stopIds)
    {
        if (empty($stopIds)) {
            return array();
        }
        $this->db->select('id, fk_route_id');
        $this->db->from('route_stoppage');
        $this->db->where_in('id', $stopIds);
        $rows = $this->db->get()->result_array();

        $map = array();
        foreach ($rows as $row) {
            $map[(int) $row['id']] = (int) $row['fk_route_id'];
        }
        return $map;
    }

    /**
     * @param string[] $titles
     * @return string[]
     */
    public function getExistingRouteTitlesForBranch($branchID, array $titles)
    {
        if (empty($titles)) {
            return array();
        }
        $this->db->select('route_title');
        $this->db->from('transport_route');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where_in('route_title', $titles);
        return array_column($this->db->get()->result_array(), 'route_title');
    }

    /*-----------------------------------HUMAN-READABLE TRANSPORT BULK UPLOAD LOOKUPS START HERE---------------------------------------------------*/

    /**
     * @return array<int,array{id:int,route_title:string,fare:float}>
     */
    public function getRoutesForBranch($branchID): array
    {
        $this->db->select('id, route_title, fare');
        $this->db->from('transport_route');
        $this->db->where('fk_branchID', $branchID);
        $this->db->order_by('route_title', 'ASC');
        return $this->db->get()->result_array();
    }

    /**
     * @return array<int,array{id:int,vehicle_no:string,vehicle_model:string}>
     */
    public function getVehiclesForBranch($branchID): array
    {
        $this->db->select('id, vehicle_no, vehicle_model');
        $this->db->from('vehicles');
        $this->db->where('fk_branchID', $branchID);
        $this->db->order_by('vehicle_model', 'ASC');
        return $this->db->get()->result_array();
    }

    /**
     * Every stop for the branch, together with the route it belongs to -
     * route_stoppage has no fk_branchID of its own, so scoping goes through
     * transport_route.
     *
     * @return array<int,array{id:int,stop_name:string,fk_route_id:int,route_title:string}>
     */
    public function getStopsWithRouteForBranch($branchID): array
    {
        $this->db->select('route_stoppage.id, route_stoppage.stop_name, route_stoppage.fk_route_id, transport_route.route_title');
        $this->db->from('route_stoppage');
        $this->db->join('transport_route', 'transport_route.id = route_stoppage.fk_route_id');
        $this->db->where('transport_route.fk_branchID', $branchID);
        $this->db->order_by('transport_route.route_title', 'ASC');
        $this->db->order_by('route_stoppage.stop_name', 'ASC');
        return $this->db->get()->result_array();
    }

    /**
     * Every vehicle<->route pairing for the branch, so the bulk-upload
     * service can check "does this vehicle belong to this route" in memory
     * instead of a query per row.
     *
     * @return array<int,array{route_id:int,vehicle_id:int}>
     */
    public function getVehicleRouteAssignmentsForBranch($branchID): array
    {
        $this->db->distinct();
        $this->db->select('route_id, vehicle_id');
        $this->db->from('vehicle_routes');
        $this->db->where('fk_branchID', $branchID);
        return $this->db->get()->result_array();
    }

    /**
     * Bulk duplicate-detection for the preview step: every existing
     * (regardless of status) student_transport_routes row for the given
     * students, keyed by student id - mirrors the "one row per student"
     * rule FeesCollectionModel::add_receipt_transctions() already enforces.
     *
     * @param int[] $studentIds
     * @return array<int,array{id:int,fk_route_id:int,route_title:string,vehicle_id:int,stop_id:int,start_date:string,rootCost:float,status:string}>
     */
    public function getExistingTransportAssignmentsForStudents(array $studentIds): array
    {
        if (empty($studentIds)) {
            return array();
        }

        $this->db->select('student_transport_routes.id, student_transport_routes.fk_student_id, student_transport_routes.fk_route_id, transport_route.route_title, student_transport_routes.vehicle_id, student_transport_routes.stop_id, student_transport_routes.start_date, student_transport_routes.rootCost, student_transport_routes.status');
        $this->db->from('student_transport_routes');
        $this->db->join('transport_route', 'transport_route.id = student_transport_routes.fk_route_id', 'left');
        $this->db->where_in('student_transport_routes.fk_student_id', $studentIds);
        $rows = $this->db->get()->result_array();

        $map = array();
        foreach ($rows as $row) {
            $map[(int) $row['fk_student_id']] = array(
                'id' => (int) $row['id'],
                'fk_route_id' => (int) $row['fk_route_id'],
                'route_title' => $row['route_title'],
                'vehicle_id' => (int) $row['vehicle_id'],
                'stop_id' => (int) $row['stop_id'],
                'start_date' => $row['start_date'],
                'rootCost' => (float) $row['rootCost'],
                'status' => $row['status'],
            );
        }
        return $map;
    }

    /**
     * Same "one row per student" existence check as
     * FeesCollectionModel::add_receipt_transctions(), but does not manage
     * its own transaction - TransportBulkAssignService::importRows() wraps
     * a whole batch of these (plus upsertStudentTransportAssignment() calls)
     * in a single caller-owned transaction so an unexpected failure on row
     * 400 rolls back rows 1-399 too, which isn't possible if each row
     * self-commits.
     *
     * @param array{fk_student_id:int,fk_route_id:int,vehicle_id:int,stop_id:int,start_date:string,rootCost:float,status:string} $data
     * @return array{inserted:bool,id:int}
     */
    public function insertTransportAssignmentIfAbsent(array $data): array
    {
        $this->db->select('id');
        $this->db->from('student_transport_routes');
        $this->db->where('fk_student_id', $data['fk_student_id']);
        $existing = $this->db->get()->row_array();

        if ($existing) {
            return array('inserted' => false, 'id' => (int) $existing['id']);
        }

        if (!$this->db->insert('student_transport_routes', $data)) {
            return array('inserted' => false, 'id' => 0);
        }

        return array('inserted' => true, 'id' => (int) $this->db->insert_id());
    }

    /**
     * Insert-or-update counterpart to insertTransportAssignmentIfAbsent(),
     * used when the bulk upload's duplicate_action is "update" instead of
     * "skip": overwrites the student's existing student_transport_routes
     * row (whatever its current status) instead of refusing the write.
     * Caller-managed transaction - see insertTransportAssignmentIfAbsent().
     *
     * @param array{fk_student_id:int,fk_route_id:int,vehicle_id:int,stop_id:int,start_date:string,rootCost:float,status:string} $data
     * @return array{action:string,id:int}|false
     */
    public function upsertStudentTransportAssignment(array $data)
    {
        $this->db->select('id');
        $this->db->from('student_transport_routes');
        $this->db->where('fk_student_id', $data['fk_student_id']);
        $existing = $this->db->get()->row_array();

        if ($existing) {
            if (!$this->db->where('id', $existing['id'])->update('student_transport_routes', $data)) {
                return false;
            }
            return array('action' => 'updated', 'id' => (int) $existing['id']);
        }

        if (!$this->db->insert('student_transport_routes', $data)) {
            return false;
        }
        return array('action' => 'inserted', 'id' => (int) $this->db->insert_id());
    }

    /**
     * One row per active (Profile_status = Completed, student_session
     * current_status = Active) student for the Export/Import Transport
     * Excel template - columns and order defined
     * once by TransportBulkExcelColumns. Carries student identity
     * (id/first_name/last_name), Class/Section for display only, and this
     * student's current transport assignment (if any, via a left join) so
     * the exported sheet doubles as an update form for students who already
     * have one.
     *
     * @return array<int,array{id:int,first_name:string,last_name:string,class:?string,section:?string,route_title:?string,vehicle_no:?string,stop_name:?string,start_date:?string,transport_fee:?float}>
     */
    /**
     * @param int|null $classID restricts the roster to this class when given
     * @param int|null $sectionID restricts the roster to this section when given (ignored without $classID)
     */
    public function getStudentsForTransportBulkExport($branchID, ?int $classID = null, ?int $sectionID = null): array
    {
        $this->db->select('students.id, students.firstname as first_name, students.lastname as last_name, classes.class, sections.section, transport_route.route_title, vehicles.vehicle_no, route_stoppage.stop_name, student_transport_routes.start_date, student_transport_routes.rootCost as transport_fee');
        $this->db->from('students');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->where('student_session.current_status', 'Active');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('student_transport_routes', 'student_transport_routes.fk_student_id = students.id', 'left');
        $this->db->join('transport_route', 'transport_route.id = student_transport_routes.fk_route_id', 'left');
        $this->db->join('vehicles', 'vehicles.id = student_transport_routes.vehicle_id', 'left');
        $this->db->join('route_stoppage', 'route_stoppage.id = student_transport_routes.stop_id', 'left');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
            if ($sectionID !== null) {
                $this->db->where('student_session.section_id', $sectionID);
            }
        }
        $this->db->order_by('students.id', 'ASC');
        return $this->db->get()->result_array();
    }

    /*-----------------------------------HUMAN-READABLE TRANSPORT BULK UPLOAD LOOKUPS END HERE---------------------------------------------------*/

}
