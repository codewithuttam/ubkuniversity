<?php
    require_once APPPATH . '/libraries/CreatorJwt.php';
    class StudentBasicDetails extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Common_model');
            $this->load->model('Student_model');
            $this->load->model('StudentApp_model');
            $this->load->helper('main_helper');
        }

    public function getTermsandCondition()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $branchID = $jwtData['branchID'];
                    if ($data = $this->Common_model->commonDropdown('settings', array("fk_branchId" => $branchID), 'terms_condition')) {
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

    public function editprofile()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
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
                    if ($data = $this->Common_model->data_update('students', $update_array, array('id' => $student_id))) {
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
    }

    public function getprivacyPolicy()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    if ($data = $this->Common_model->commonDropdown('settings', array("fk_branchId" => $branchID), 'privacy_policy')) {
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

    public function getAboutofBranch()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $branchID = $jwtData['branchID'];
                    if ($data = $this->Common_model->commonDropdown('settings', array("fk_branchId" => $branchID), 'about_us')) {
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
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    if ($data = $this->Student_model->getstudentsubjectlist($student_id)) {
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
    public function getsyllabusBySubjectID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    if ($data = $this->Common_model->fetch_all_table_new('syllabus', array("subject_id" => $params['subject_id']))) {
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

    public function getStudentTeacherList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $sessionID = $this->input->get('session_id');
                    if ($data = $this->Student_model->getStudentTeacherlist($student_id, $sessionID)) {
                        foreach ($data as $key => $staffdata) {
                            $subjects = $this->Student_model->getTeachersubjects($student_id, $staffdata['staff_id']);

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
    }
    public function siblingList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
         }else{

            try {
                $authorization = $this->input->request_headers('authorization');
                $jwtData = $this->objOfJwt->DecodeToken($authorization);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                 $student_id= $this->input->get('student_id');
                if($all_sibling=$this->Student_model->siblingList($student_id))
                {
                    if(count($all_sibling)==1)
                    {
                        $data=$this->Student_model->siblingList($all_sibling[0]['student_id']);
                        $all_sibling= array_merge($all_sibling,$data);
                    }         
                   $arr = array(
                                'Status' => "Success",
                                'data' => $all_sibling
                            );
                }else{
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

       }
    public function studentSiblingLogin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
         }else{
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $params = json_decode(file_get_contents('php://input'), true);
                 $student_id= $params['student_id'];
                if($data=$this->StudentApp_model->studentSiblingLogin($student_id))
                {
                    $studentID = $data[0]['student_id'];
                    $branchID = $data[0]['fk_createdby'];
                    $tokenData['uniqueId'] = $studentID;
                    $tokenData['ID'] = $studentID;
                    $tokenData['branchID'] = $branchID;
                    $tokenData['role'] = 'student';
                    $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                    $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        'authToken' => $jwtToken,
                        "msg" => "Login Successful"
                    );

                }else{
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

       }

    }
?>
