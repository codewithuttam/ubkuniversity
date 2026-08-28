<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class SdkStudent extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->helper('main_helper');
        $this->load->model('StudentModel');
        $this->load->model('MenuModel');
        $this->load->helper('logs_helper');
    }
    public function addstudent()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $payload = $this->getJsonBody();
            $id = $payload['id'] ?? null;
            $gender = $payload['gender'];
            if ($gender == 'M') {
                $gender = 'Male';
            } else {
                $gender = 'Female';
            }
            writeLogFile('addstudent', $payload, 'INFO=>' . $branchID);
            if ($student_login = $this->StudentModel->addStudentsdk($payload, $id, $branchID, $gender)) {

                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $student_login, "msg" => "Student Admission  Is Completed");
                echo json_encode($arr);
                return;
            } else {
                http_response_code('200');
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                echo json_encode($arr);
                return;
            }
        } catch (Exception $e) {
            writeLogFile('addstudent', [], 'ERROR=>' . $e->getMessage());
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }
    public function updatestudent()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $payload = $this->getJsonBody();

            $student_id = $payload['id'];
            if (empty($student_id) || empty($payload['roll_no'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                echo json_encode($arr);
                return;
            }
            $gender = $payload['gender'];
            if ($gender == 'M') {
                $gender = 'male';
            } else {
                $gender = 'female';
            }
            $student_data = array(
                'id' => $student_id,
                'admission_date' => $payload['admission_date'],
                'firstname' => $payload['firstname'],
                'lastname' => $payload['lastname'],
                'roll_no' => $payload['roll_no'],
                'dob' => '2000-01-01',
                'gender' => $gender,
                'steps' => 3,
                'is_active' => 'yes',
                'Profile_status' => 'Completed',
                'created_by' => $branchID
            );
            $student_session = array(
                'fk_createdby' => $branchID,
                'session_id' => $payload['session_id'],
                'ec_no' => 0,
                'mc_no' => 1,
                'is_active' => 'yes',
                'student_id' => $student_id,
                'class_id' => $payload['class_id'],
                'section_id' => $payload['section_id'],
            );
            $student_login =  $this->StudentModel->updateStudentSdk($student_data, $student_session);
            $arr = array('Status' => "Success", 'data' => $student_login, "msg" => "Student Information Updated with Class and Section");
            echo json_encode($arr);
            return;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }
    public function studentBulkAdd()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $menu_data =  $this->MenuModel->getMenuList($branchID);
            foreach ($menu_data as $menu_key => $menu) {
                if ($sub_menu_data = $this->MenuModel->getSubmenulist($menu['menu_id'])) {
                    $menu_data[$menu_key]['sub_menu'] = $sub_menu_data;
                }
            }
            $this->response(200, 'Success', $menu_data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function updateStudentProfilePic()
    {
       $params = $this->validateRequest('POST');
        try {
            $this->getJwtData();
            if($this->CommonModel->data_update('students', ['image'=>$params['image']], ['id'=>$params['id']])){
                $this->response(200, 'Success', "Student Profile Pic Updated", $params);
            }else{
                $this->response(400, "Student Profile Pic Update Failed",[]);
            }
            
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
