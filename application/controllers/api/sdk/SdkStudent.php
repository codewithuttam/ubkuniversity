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
    }
    public function addstudent()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == "school") {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $this->input->post();
            }
            $id = $payload['id'] ?? null;
            $gender = $payload['gender'];
            if($gender=='M'){
                $gender = 'Male';
            }else{
                $gender = 'Female';
            }
            $student_data = array(
                'id' => $id,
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
            if ($inserted_id = $this->CommonModel->data_insert('students', $student_data)) {
                $student_login = array(
                    'created_byadmin' => $branchID,
                    'user_id' => $inserted_id,
                    'username' => 'std' . $inserted_id,
                    'password' => getRandomPassword(10, 10, true),
                    'role' => 'student',
                    'is_active' => 'yes'
                );
                $student_session = array(
                    'fk_createdby' => $branchID,
                    'session_id' => $payload['session_id'],
                    'ec_no' => 0,
                    'mc_no' => 1,
                    'is_active' => 'yes',
                    'student_id' => $inserted_id,
                    'class_id' => $payload['class_id'],
                    'section_id' => $payload['section_id'],
                );
                $student_history = array(
                    'student_id' => $inserted_id,
                    'session_id' => $payload['session_id'],
                    'class_id' => $payload['class_id'],
                    'section_id' => $payload['section_id'],
                    'admission_date' => $payload['admission_date'],
                );
                if ($this->CommonModel->data_insert('student_session', $student_session)) {
                    if ($this->CommonModel->data_insert('student_history', $student_history)) {
                        if ($this->CommonModel->data_insert('users', $student_login)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'student_login_data' => $student_login, "msg" => "Student Admission  Is Completed");
                            echo json_encode($arr);
                            exit;
                        }
                    }
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                    echo json_encode($arr);
                    exit;
                }
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    public function updatestudent()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }

            $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $this->input->post();
            }
            $student_id = $payload['id'];
            if (empty($student_id) || empty($payload['roll_no'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                echo json_encode($arr);
                exit;
            }
            $gender = $payload['gender'];
            if($gender=='M'){
                $gender = 'male';
            }else{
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
            $this->StudentModel->updateStudentSdk($student_data, $student_session);
            $arr = array('Status' => "Success",  "msg" => "Student Information Updated with Class and Section");
            echo json_encode($arr);
            exit;



        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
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
}
