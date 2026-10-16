<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class StudentBasicDetails extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('StudentModel');
        $this->load->model('StudentAppModel');
        $this->load->helper('main_helper');
    }

    public function getTermsandCondition()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'student') {
                $branchID = $jwtData['branchID'];
                if ($data = $this->CommonModel->commonDropdown('settings', array("fk_branchId" => $branchID), 'terms_condition')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
                exit;
            } else {
                http_response_code('401');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                echo json_encode($arr);
                exit;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }

    public function editprofile()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'student') {
                $student_id = $jwtData['ID'];
                $params = json_decode(file_get_contents('php://input'), true);

                $update_array = array(
                    'image' =>  $params['image'],
                    'firstname' => $params['firstname'],
                    'mother_name' => $params['mother_name'],
                    'lastname' => $params['lastname'],
                    'father_name' => $params['father_name'],
                    'email' => $params['email'],
                    'address' => $params['address'],
                );
                if ($data = $this->CommonModel->data_update('students', $update_array, array('id' => $student_id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'msg' => "Profile Updated");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "Profile Updated");
                }
                echo json_encode($arr);
                exit;
            } else {
                http_response_code('401');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                echo json_encode($arr);
                exit;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }

    public function getprivacyPolicy()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'student') {
                $branchID = $jwtData['branchID'];
                if ($data = $this->CommonModel->commonDropdown('settings', array("fk_branchId" => $branchID), 'privacy_policy')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
                exit;
            } else {
                http_response_code('401');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                echo json_encode($arr);
                exit;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }

    public function getAboutofBranch()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->getJwtData();
                if ($jwtData['role'] == 'student') {
                    $branchID = $jwtData['branchID'];
                    if ($data = $this->CommonModel->commonDropdown('settings', array("fk_branchId" => $branchID), 'about_us')) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                    echo json_encode($arr);
                    exit;
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function getStudentSubjectList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'student') {
                $student_id = $jwtData['ID'];
                $active_session = $jwtData['active_session'];
                if ($data = $this->StudentModel->getstudentsubjectlist($student_id,$active_session)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
                exit;
            } else {
                http_response_code('401');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                echo json_encode($arr);
                exit;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    public function getsyllabusBySubjectID()
    {
        $this->validateRequest('GET');
        $params = json_decode(file_get_contents('php://input'), true);
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'student') {
                if ($data = $this->CommonModel->fetch_all_table_new('syllabus', array("subject_id" => $params['subject_id']))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
                exit;
            } else {
                http_response_code('401');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                echo json_encode($arr);
                exit;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }

    public function getStudentTeacherList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'student') {
                $student_id = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $sessionID = $jwtData['active_session'];
                if ($data = $this->StudentModel->getStudentTeacherlist($student_id, $sessionID)) {
                    foreach ($data as $key => $staffdata) {
                        $subjects = $this->StudentModel->getTeachersubjects($student_id, $staffdata['staff_id']);

                        $data[$key]["subject"] = $subjects;
                    }
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
                exit;
            } else {
                http_response_code('401');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => 'Try To unauthorized Access');
                echo json_encode($arr);
                exit;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    public function siblingList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            // Always the logged-in student; the student_id query param is ignored.
            if ($all_sibling = $this->siblingsOf((int) $jwtData['ID'])) {
                $arr = array(
                    'Status' => "Success",
                    'data' => $all_sibling
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => []
                );
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            exit;
        }
        echo json_encode($arr);
    }
    public function studentSiblingLogin()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $student_id = (int) ($params['student_id'] ?? 0);
            // The new token stays in the caller's school: schema comes from the
            // signed token, never from the request (school_code is ignored).
            $schema_name = (string) ($jwtData['schema_name'] ?? '');
            if ($schema_name === '') {
                $this->response(401, 'Unauthorized');
                return;
            }
            $siblingIds = array_map('intval', array_column($this->siblingsOf((int) $jwtData['ID']), 'student_id'));
            if ($student_id <= 0 || $student_id === (int) $jwtData['ID'] || !in_array($student_id, $siblingIds, true)) {
                SecurityLog::write('sibling_switch_denied', array(
                    'user_id' => $jwtData['ID'] ?? null,
                    'target'  => $student_id,
                    'schema'  => $schema_name,
                ));
                $this->response(403, 'Student is not a registered sibling');
                return;
            }
            if ($data = $this->StudentAppModel->studentSiblingLogin($student_id)) {
                $studentID = $data[0]['student_id'];
                $branchID = $data[0]['fk_createdby'];
                $active_Session_data = $this->CommonModel->fetch_all_table_new('academy_years', array('status' => 'Active'));
                $active_Session = $active_Session_data[0]['id'];
                $tokenData['uniqueId'] = $studentID;
                $tokenData['ID'] = $studentID;
                $tokenData['branchID'] = $branchID;
                $tokenData['active_session'] = $active_Session;
                $tokenData['schema_name'] = $schema_name;
                $tokenData['role'] = 'student';
                $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                $jwtToken = $this->objOfJwt->GenerateToken($tokenData, true);
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    'authToken' => $jwtToken,
                    "msg" => "Login Successful"
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => []
                );
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            exit;
        }
        echo json_encode($arr);
    }

    /**
     * Siblings visible to $studentId - the same set siblingList() returns,
     * and the only students studentSiblingLogin() may switch to.
     */
    private function siblingsOf(int $studentId): array
    {
        if ($studentId <= 0) {
            return array();
        }
        $all = $this->StudentModel->siblingList($studentId) ?: array();
        if (count($all) == 1) {
            $all = array_merge($all, $this->StudentModel->siblingList((int) $all[0]['student_id']) ?: array());
        }

        return $all;
    }
}
