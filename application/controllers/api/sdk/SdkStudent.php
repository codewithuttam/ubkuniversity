<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class SdkStudent extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->helper('main_helper');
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

            $student_data = array(
                'id' => $id,
                'admission_date' => $payload['admission_date'],
                'firstname' => $payload['firstname'],
                'lastname' => $payload['lastname'],
                'roll_no' => $payload['roll_no'],
                'dob' => '2000-01-01',
                'gender' => $payload['gender'],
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
            $userID = $jwtData['ID'];
            if ($jwtData['role'] == 'school') {
                $userType = 'admin';
            } else {
                $userType = 'staff';
            }

            $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $this->input->post();
            }
            $student_id = $payload['id'];
            if (empty($student_id)) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                return;
            }
            $oldStudent = $this->CommonModel->fetch_all_table_new('students', array('id' => $payload['id']));
            $oldStudentSession = $this->CommonModel->fetch_all_table_new('student_session', array('student_id' => $payload['id']));
            if (!$oldStudent || !$oldStudentSession) {
                echo json_encode([
                    'Status' => 'Failed',
                    'msg' => 'Student not found'
                ]);
                return;
            }
            $student_data = array(
                'id' => $student_id,
                'admission_date' => $payload['admission_date'],
                'firstname' => $payload['firstname'],
                'lastname' => $payload['lastname'],
                'roll_no' => $payload['roll_no'],
                'gender' => $payload['gender']
            );
            $student_session = array(
                'class_id' => $payload['class_id'],
                'section_id' => $payload['section_id'],
            );
            if ($this->CommonModel->data_update('students', $student_data, array('id' => $student_id))) {
                $this->activitylog->save([
                    'user_id'     => $userID,
                    'user_type'   => $userType,
                    'module'      => 'Student',
                    'action_type' => 'UPDATE',
                    'record_id'   => $student_id,
                    'old_data'    => $oldStudent[0],
                    'new_data'    => $student_data,
                    'remarks'     => STUDENT_BASIC_INFORMATION_UPDATED
                ]);


                if ($this->CommonModel->data_update('student_session', $student_session, array('student_id' => $student_id))) {
                    $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => $userType,
                        'module'      => 'Student',
                        'action_type' => 'UPDATE',
                        'record_id'   => $student_id,
                        'old_data'    => $oldStudentSession[0],
                        'new_data'    => $student_session,
                        'remarks'     => STUDENT_BASIC_INFORMATION_UPDATED
                    ]);
                    http_response_code('200');
                    $arr = array('Status' => "Success",  "msg" => "Student Admission  Is Completed");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "failed", "msg" => "Ohh! someting Went Wrong Please Try Again");
                }

                echo json_encode($arr);
                exit;
            }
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
