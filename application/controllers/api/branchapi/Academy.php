<?php
if(!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';
class Academy extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Academy_model');
        $this->load->model('Common_model');
        $this->load->model('SuperAdmin_model');
        $this->load->model('Exam_model');
        $this->load->model('Student_model');
        $this->load->model('Staff_model');
        $this->load->model('Notification_model');
        $this->load->helper('notification_helper');

    }
    //-----------------------------------------------SUBJECT-----------------------------------------------------//
    public function addsubjects()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            if (empty($params['name'])) {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $is_practical = (in_array('Practical', $params['subject_types'])) ? "yes" : "no";
                    $is_theory = (in_array('Theory', $params['subject_types'])) ? "yes" : "no";
                    $data = array(
                        'name' => $params['name'],
                        'code' => $params['code'],
                        'type' => $params['type'],
                        'subject_type' => $params['subject_type'],
                        'fk_branchID' => $branchID,
                        'is_active' => 'yes',
                        'is_practical' => $is_practical,
                        'is_theory' => $is_theory,
                    );
                    if ($data = $this->Common_model->data_insert('subjects', $data)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "Subject added Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function subjectShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $id   = $this->input->get('id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if ($data = $this->Common_model->showalldata('subjects', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function subjectdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Academy_model->fetchsubjectlist($branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }

    public function subjecttableList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');

            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Academy_model->getTotalRows('subjects', $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Common_model->fetchfrontofficetable('subjects', $branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => NO_DATA_FOUND
                            );
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function editsubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            // $params   = $this->input->post();
            $params   = json_decode(file_get_contents('php://input'), true);
            $id      = $params['id'];
            if (empty($params['name'])) {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $is_practical = (in_array('Practical', $params['subject_types'])) ? "yes" : "no";
                    $is_theory = (in_array('Theory', $params['subject_types'])) ? "yes" : "no";
                    $insert_array = array(
                        'name' => $params['name'],
                        'code' => $params['code'],
                        'type' => $params['type'],
                        'subject_type' => $params['subject_type'],
                        'is_practical' => $is_practical,
                        'is_theory' => $is_theory,
                    );
                    if ($data = $this->Common_model->data_update('subjects', $insert_array, array('id' => $id))) {
                        $insert_array['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Section updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function deletesubject($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('subjects', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function subjectInfo()
    {
    }

    //---------------------------------------------SECTION----------------------------------------------------//
    public function addsections()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = $this->input->post(); //json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            if (empty($params['section'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $data = array(
                        'section' => $params['section'],
                        'fk_branchID' => $branchID
                    );
                    if ($inserted_id =  $this->Academy_model->addsection($branchID, $params['section'])) {
                        $arr = array(
                            'Status' => "Success",
                            'data' => array(
                                'id' => $inserted_id,
                                'section' => $params['section'],
                                'fk_branchID' => $branchID
                            ),
                            "msg" => "Section added Successfully"
                        );
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Section already Exist");
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
        }
        echo json_encode($arr);
    }

    public function editsection()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   =  $_POST;
            //json_decode(file_get_contents('php://input'), true);

            //    echo $_POST['id']; exit();
            $id      = $params['id'];
            //    echo $id; exit();
            if (empty($params['section'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $branchID = $jwtData['ID'];
                    $insert_array = array(
                        'section' => $params['section'],
                    );
                    if ($data = $this->Common_model->data_update('sections', $insert_array, array('id' => $id))) {
                        http_response_code('200');
                        $insert_array['id'] = $id;
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Data deleted Successfully");
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function deletesection($id)
    {
        ///print_r($_SERVER['REQUEST_METHOD']); 
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('sections', array("id" => $id))) {
                    http_response_code('200');
                    $arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function classdropdownlist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {

                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Academy_model->classdropdownlist($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function sectionlist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Academy_model->fetchalldropdown('sections', $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function sectionoftheClass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $class_id = $this->input->get('class_id');
                if ($section_details = $this->Academy_model->searchsectionoftheClass($class_id, $branchID)) {
                    echo json_encode($section_details);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No section found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function sectiontableList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school'){
                    $branchID = $jwtData['ID'];
                }else{
                    $branchID = $jwtData['branchID'];
                }
                if (isset($all) && $all == 'YES') {
                    if ($data = $this->Common_model->fetchfrontofficeAllDdata('sections', $branchID)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                    exit;
                } else {
                    $totalRows = $this->Academy_model->getTotalRows('sections', $branchID);
                    if ($totalRows > $perPage) {
                        $totalPages = ceil($totalRows / $perPage);
                    } else {
                        $totalPages = 1;
                    }
                    if ($totalRows == 0) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    } else {
                        if ($page <= 0 || $page > $totalPages) {
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => INVALID_PAGE_NUMBER
                            );
                        } else {
                            $offset = ($page - 1) * $perPage;
                            $header = $this->input->request_headers();
                            if ($data = $this->Common_model->fetchfrontofficetable('sections', $branchID, $offset, $perPage)) {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                                );
                            } else {
                                http_response_code('400');
                                $arr = array(
                                    'Status' => "Failed",
                                    'data' => [],
                                    'msg' => NO_DATA_FOUND
                                );
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function sectionShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('sections', $params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees sdd type data");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    //------------------------------------------CLASS------------------------------------------------//
    public function addclasses()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($params !== null) {
                    $class = $params['name'];
                    if (empty($class) || empty($params['section'])) {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
                    } else {
                        if ($classID = $this->Academy_model->addclass($branchID, $class)) {
                            //echo $classID; exit;
                            //$all_add=false;
                            foreach ($params['section'] as $key => $value) {
                                $classsectiondata = array(
                                    'class_id' => $classID,
                                    'section_id' => $value,
                                    'is_active' => 'yes'
                                );
                                $this->SuperAdmin_model->common_insert('class_sections', $classsectiondata);
                            }
                            $arr = array('Status' => "Success", 'data' => $classsectiondata, "msg" => "class added successfully");
                        } else {
                            http_response_code('500');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "Class Name Already Exist");
                        }
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function classShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Academy_model->showclassdata($params['id'], $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function editclass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($params !== null) {
                    $classsectiondata = array(
                        'class' => $params['name'],
                    );
                    $id = $params['id'];
                     $this->Common_model->data_update('classes', $classsectiondata, array("id" => $id));
                    foreach ($params['section'] as  $value) {

                        $classsectiondata = array(
                            'section_id' => $value,
                            'class_id'  => $id,
                            'is_active' => 'yes',
                        );
                        $updatedSections[] = $classsectiondata;
                    }
                    if ($this->Academy_model->updateclassSection($updatedSections, $id)) {
                        $classsectiondata['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$classsectiondata], "msg" => "Class updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "something is wrong");
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }


    public function classestableList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {

            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $totalRows = $this->Academy_model->getTotalRows('classes', $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => INVALID_PAGE_NUMBER
                    );
                } else {
                    $offset = ($page - 1) * $perPage;
                    $header = $this->input->request_headers();
                    if ($data = $this->Academy_model->fetchclasstable($branchID, $offset, $perPage)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function deleteclass($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                 $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Academy_model->deleteclass($id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    //----------------------------------------CATEGORY-----------------------------------------------//

    public function addcategory()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = $this->input->post();
                if (empty($params['title'])) {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                } else {
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'category' => $params['title'],
                        'is_active' => 'yes'
                    );
                    if ($data = $this->Common_model->data_insert('categories', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Categories added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function editcategory()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = $this->input->post();
                if (empty($params['title'])) {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                } else {
                    $insert_array = array(
                        'category' => $params['title'],
                    );
                    if ($this->Common_model->data_update('categories', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Category updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getcategoryData()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $id   = $this->input->get('id');

                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('categories', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "category data");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function deletecategory($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('categories', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getcategoryTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->fetch_all_table_RowCount("categories", array("fk_branchID" => $branchID));
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Common_model->fetch_all_table_Pagination('categories', array("fk_branchID" => $branchID), $perPage, $offset)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function categoryDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }

                if ($data = $this->Academy_model->categoryDropdown($branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        'msg' => "Here is your data"
                    );
                } else {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }
    public function categoryDropdownNew()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school'){
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($arr = $this->Academy_model->categoryDropdownNew($branchID)) {
                    http_response_code('200');
                } else {
                    http_response_code('200');
                    $arr = array();
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    //------------------------------------------HOLIDAY----------------------------------------------------------//
    public function addholidays()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }

                $params   = $this->input->post();
                $start_date = $params['from'];
                $newStartDate = date("Y-m-d", strtotime($start_date));
                $end_date = $params['to'];
                $newEndDate = date("Y-m-d", strtotime($end_date));
                if (empty($newStartDate) || empty($newEndDate)) {
                    $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
                } else {
                    $holidaysData = array(
                        'session' => $params['session'],
                        'holiday_title' => $params['title'],
                        'holiday_description' => $params['description'],
                        'start_date' => $newStartDate,
                        'end_date' => $newEndDate,
                        'created_by' => $branchID,
                    );
                    if ($data = $this->Academy_model->addholiday($holidaysData)) {
                        $holidaysData['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$holidaysData], "msg" => "Holiday Added Successfully");
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Holiday already exist");
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function markasHoliday()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $start_date = $params['date'];
            $newStartDate = date("Y-m-d", strtotime($start_date));
            $newEndDate = date("Y-m-d", strtotime($start_date));
            if (empty($newStartDate) || empty($params['title'])) {
                $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $holidaysData = array(
                        'session' => $params['session'],
                        'holiday_title' => $params['title'],
                        'start_date' => $newStartDate,
                        'end_date' => $newEndDate,
                        'created_by' => $branchID,
                    );
                    if ($this->Academy_model->addholiday($holidaysData)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $holidaysData, "msg" => "Holiday Added Successfully");
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Holiday already exist");
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }
    public function editholidays()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $id      = $params['id'];
            $header = $this->input->request_headers();
            $start_date = $params['from'];
            $newStartDate = date("Y-m-d", strtotime($start_date));
            $end_date = $params['to'];
            $newEndDate = date("Y-m-d", strtotime($end_date));
            if (empty($newStartDate) || empty($newEndDate)) {
                $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                     $this->objOfJwt->DecodeToken($header['Authorization']);
                    $holidaysData = array(
                        'session' => $params['session'],
                        'holiday_title' => $params['title'],
                        'holiday_description' => $params['description'],
                        'start_date' => $newStartDate,
                        'end_date' => $newEndDate,
                    );
                    if ($this->Common_model->data_update('holidays', $holidaysData, array('id' => $id))) {
                        $holidaysData['id'] = $id;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$holidaysData], "msg" => "Holidays updated Successfully");
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
        }
        echo json_encode($arr);
    }
    public function getByIdholidays()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $id   = $this->input->get('id');
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->fetch_all_table_new('holidays', array('id' => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Holidays updated Successfully");
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function deleteholiday($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->SuperAdmin_model->common_delete($id, 'holidays')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function holidaytablelist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');

            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Academy_model->getTotalRowsofholiday($branchID);
                $totalPages = ceil($totalRows / $perPage);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        $header = $this->input->request_headers();
                        if ($data = $this->Frontoffice_model->fetchenquirytable($branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    //-------------------------------------ASSIGN TEACHER------------------------------------------------------//

    public function getClassSubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = json_decode(file_get_contents('php://input'), true);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Academy_model->getClass($branchID)) {
                    foreach ($data as $key => $val) {
                        $data[$key]['class_subject'] = array();
                        if ($subject_data = $this->Academy_model->getClassSubject($val['id'])) {
                            array_push($data[$key]['class_subject'], $subject_data);
                        }
                    }
                    $arr = array('Status' => "Success", 'data' => $data);
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function classSubjectdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Academy_model->getClass($branchID)) {
                    foreach ($data as $key => $val) {
                        $data[$key]['class_subject'] = array();
                        if ($subject_data = $this->Academy_model->classSubjectdropdown($val['id'])) {
                            array_push($data[$key]['class_subject'], $subject_data);
                        }
                    }
                    $arr = array('Status' => "Success", 'data' => $data);
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getClassSubjectdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                $params   = json_decode(file_get_contents('php://input'), true);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($subject_data = $this->Academy_model->getClassSubjectdropdown($branchID)) {
                    http_response_code('200');
                    echo json_encode($subject_data);
                    exit;
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function SubjectExtracurricular ()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                $params   = json_decode(file_get_contents('php://input'), true);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($subject_data = $this->Academy_model->SubjectExtracurricular($branchID)) {
                    http_response_code('200');
                    echo json_encode($subject_data);
                    exit;
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function holidayList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->fetch_all_table_RowCount('holidays', array('created_by' => $branchID));
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        $getFeesDue = $this->Common_model->fetch_all_table_Pagination('holidays', array('created_by' => $branchID), $perPage, $offset);
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $getFeesDue, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows));
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function assign_class_subjects()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $class_id   = $this->input->post('class_id');
                $subjectsarr   = $this->input->post('subject');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $status = false;
                if (count($subjectsarr) > 0) {
                    foreach ($subjectsarr as $subject_id) {
                        $this->Academy_model->assign_class_subjects($branchID, $class_id, $subject_id);
                        $status = true;
                    }
                    if ($status) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => []);
                        echo json_encode($arr);
                    } else {
                        $arr = array('Status' => "Failed", 'data' => 'already exists');
                    }
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => 'Please Select the Subject');
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getSubjectsbyClass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $class = $this->input->get('class_id');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($subject_data = $this->Academy_model->getSubjectsbyclassNew($branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $subject_data, "msg" => "subjects found");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "", 'data' => [], "msg" => "subjects found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function editSubjectsbyClass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $class_id = $this->input->get('class_id');
                if ($subject_data = $this->Academy_model->editSubjectsbyClass($branchID, $class_id)) {


                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $subject_data, "msg" => "subjects found");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "", 'data' => [], "msg" => "subjects found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }

            echo json_encode($arr);
        }
    }
    public function getstudentClasssubjectByStudentId()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                  $active_session= $jwtData['active_session'];
                  $student_id = $this->input->get('id');
                  $studentBasicDetails=$this->Student_model->studentBasicDetails($student_id,$branchID);
                if ($subject_data = $this->Academy_model->getstudentClasssubjectByStudentId($branchID, $student_id,$active_session)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $subject_data,"studentBasicDetails" => $studentBasicDetails);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [],"studentBasicDetails" => $studentBasicDetails);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function removeAssignStudentSubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session= $jwtData['active_session'];
                  $student_id = $this->input->get('id');
                  $subject_ids = $this->Academy_model->removeAssignStudentSubject($branchID, $student_id,$active_session);
                  if($arr= $this->Academy_model->getstudentClasssubjectByStudentIdGetAssignedSubject($branchID, $student_id,$subject_ids,$active_session))
                  {
                    http_response_code('200');
                  }    else{
                      $arr = array();
                  }    
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function updateAssignSubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $subject = $this->input->post('subject');
                $class_id = $this->input->post('class_id');
                if ($subject_data = $this->Academy_model->updateAssignSubject($branchID, $class_id, $subject)) {
                    $updatedSubjectData = $this->Academy_model->editSubjectsbyClass($branchID, $class_id);
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $updatedSubjectData);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [], "msg" => "subjects found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }

            echo json_encode($arr);
        }
    }
    public function unAssigneStudentSubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session= $jwtData['active_session'];
                $student_id = $this->input->post('student_id');
                $subject_ids = $this->input->post('subject');
                $subjectUncheck = $this->input->post('subjectUncheck');
                
                $unassigned_subject=json_decode($subjectUncheck[0],true);
                //print_r($unassigned_subject);exit;

                if($this->Academy_model->updateUnassignedSubjectErp($student_id,$active_session,$unassigned_subject))
                {
                    $arr = array('Status' => "Success");
                }else{
                    $arr = array('Status' => "Failed");
                }
                echo json_encode($arr);
                // if($arr= $this->Academy_model->getstudentClasssubjectByStudentIdGetAssignedSubject($branchID, $student_id,$subject_ids))
                //   {
                //     //print_r($arr); exit;
                //         if($this->Academy_model->updateUnassignedSubject($arr,$student_id,$active_session))
                //         {
                //             $arr = array('Status' => "Success");
                //         }
                //   }else{
                //         if($this->Academy_model->removeUnassignedSubject($student_id,$active_session))
                //         {
                //                 $arr = array('Status' => "Success");
                //         }
                //   }



            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            
        }
    }
    public function getSubjectsbyClassaslablevalue()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $class = $this->input->get('class_id');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($subject_data = $this->Academy_model->getSubjectsbyclass($branchID, $class)) {
                    http_response_code('200');
                    echo json_encode($subject_data);
                    exit;
                } else {
                    $arr = [];
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getweekdayslist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Academy_model->getdaysDropdown()) {
                    http_response_code('200');
                    echo json_encode($data);
                } else {
                    http_response_code('500');
                    echo json_encode($data = array());
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function assignClasstoTeacher()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params = $this->input->post();
            //(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                //echo json_encode($jwtData);exit;
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if (!empty($params)) {
                    if (!empty($params['session_id']) || !empty($params['teacher_id']) || !empty($params['section_id']) || isset($params['section_id']) || !empty($params['class_id']) || isset($params['subject_ids']) && is_array($params['subject_ids']) && !empty($params['subject_ids'])) {
                        $result = false;
                        if ($insert_id = $this->Academy_model->insertClassTeacher($params['section_id'], $params['class_id'], $params['teacher_id'], $branchID, $params['isClassTeacher'])) {
                            if (!empty($params['delete_subject']) && isset($params['delete_subject']) && is_array($params['delete_subject'])) {
                                if ($this->Academy_model->deleteassignedSubject($params['delete_subject'], $params['session_id'], $params['class_id'], $params['section_id'], $params['teacher_id'])) {
                                } else {
                                    http_response_code('200');
                                    $arr = array(
                                        'Status' => "Failed", 'data' => [], "msg" => "Please try again"
                                    );
                                    echo json_encode($arr);
                                    exit;
                                }
                            }
                            foreach ($params['subject_ids'] as $assignment) {
                                $data = array(
                                    'session_id' => $params['session_id'],
                                    'class_id' => $params['class_id'],
                                    'section_id' => $params['section_id'],
                                    'subject_id' => $assignment,
                                    'fk_staff_id' => $params['teacher_id'],
                                    'is_active' => 'Yes',
                                );
                                if ($this->Academy_model->insertTeacherSubjects($data)) {
                                    $result = true;
                                } else {
                                    $result = false;
                                }
                            }
                            if ($result) {
                                http_response_code('200');
                                $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Successfull");
                            } else {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Failed", 'data' => [], "msg" => "Please try again"
                                );
                            }
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "Class teacher already present in this class");
                            echo json_encode($arr);
                            exit;
                        }
                    } else {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD
                        );
                    }
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Please try again later");
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getSubjectsofTeacherbyTeacherID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $teacher = $this->input->get('teacher_id');
            $class = $this->input->get('class_id');
            $section = $this->input->get('section_id');
            $session = $this->input->get('session_id');

            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if (empty($class) || empty($teacher) || $class == 0 || $teacher == 0 || empty($section)) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    if ($this->Academy_model->getclassteacherdata($branchID, $teacher, $class, $section)) {
                        $classTeacher = "Yes";
                    } else {
                        $classTeacher = "No";
                    }
                    if ($subjectdata = $this->Academy_model->getSubjectDetailsbyClassIDandTeacherID($branchID, $teacher, $class, $section, $session)) {
                        $responseData = array(
                            "isClassTeacher" => $classTeacher,
                            "subject_ids" => $subjectdata
                        );
                        http_response_code(200);
                        echo json_encode($responseData);
                        exit;
                    } else {
                        http_response_code(200);
                        $arr = array("Status" => "Failed", "data" => [], "message" => "no data found");
                    }
                    // $responseData = array("isClassTeacher" => $classTeacher);
                    // if ($subjectdata = $this->Academy_model->getSubjectDetailsbyClassIDandTeacherID($branchID,$teacher,$class,$section,$session)) {
                    //     $responseData["subject_ids"] =  $subjectdata;
                    // }
                    // if(!empty($responseData))
                    // {
                    //     http_response_code(200);
                    //     echo json_encode($responseData);
                    //     exit;
                    // }else{
                    //     http_response_code(200);
                    //     $arr = array("Status" => "Failed", "data" => [], "message" => "no data found");
                    // }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getassignedSubjectsofTeacher()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $class = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');

            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                
                if (empty($class) || $class == 0) {
                    $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                } else {
                    if ($teacherData = $this->Academy_model->getTeacherDetailsbyClassID($branchID, $class, $section_id)) {
                        foreach ($teacherData as $key => $category) {
                            if ($this->Academy_model->getclassteacherdata($branchID,  $category['id'], $class, $section_id)) {
                            $classTeacher = "Yes";
                        } else {
                            $classTeacher = "No";
                        }
                            $data = $this->Academy_model->getTeacherDetailssubjectbyClassID($branchID, $category['id'], $class, $section_id);
                            $teacherData[$key]['classTeacher'] = $classTeacher;
                            $teacherData[$key]["child"] = $data;
                        }
                        http_response_code(200);
                        echo json_encode($teacherData);
                        exit;
                    } else {
                        http_response_code(200);
                        $arr = array("Status" => "Failed", "data" => [], "message" => "no data found");
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function deleteTeacherSub($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->data_remove('teacher_subjects', array("id" => $id))) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Data deleted Successfully"
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "sorry please try again"
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }

    public function addtransferCertificatedata()
    {
        //echo 1111;exit;
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $params = $this->input->post();
                if (!empty($params['student_id'])) {
                    if ($last_month = $this->Academy_model->getlastpaidmonthofStudent($params['student_id'], $branchID)) {
                        $last_paid_month = $last_month['fee_collect_for'];
                    } else {
                        $last_paid_month = '';
                    }
                    if ($school_consesion =  $this->Academy_model->getschoolconsetionofStudent($params['student_id'], $branchID)) {
                        $school_consesion = $school_consesion['discount'];
                    } else {
                        $school_consesion = 'No';
                    }
                    $active_session =  $this->Academy_model->getTotalWorkingdays($branchID);
                    $week_off = $this->Academy_model->getweekendofBranch($branchID, $active_session['session_id']);
                    $startDate = strtotime($active_session['start_date']);
                    $endDate = strtotime($active_session['end_date']);

                    $totalDays = round(($endDate - $startDate) / (60 * 60 * 24) + 1);
                    if (!empty($week_off)) {
                        $week_off_days = json_decode($week_off[0]['weekly_off'], true);
                        $workingDays = 0;
                        $currentDate = $startDate;

                        while ($currentDate <= $endDate) {
                            $currentDayOfWeek = date('l', $currentDate);
                            if (!in_array($currentDayOfWeek, $week_off_days)) {
                                $workingDays++;
                            }
                            $currentDate = strtotime('+1 day', $currentDate);
                        }
                    } else {
                        $workingDays = $totalDays;
                    }
                    $totalHolidayDays = 0;
                    if ($total_holiday = $this->Academy_model->gettotalNumberofholidays($branchID, $active_session['session_id'])) {
                        foreach ($total_holiday as $holiday) {
                            $startDate = strtotime($holiday['start_date']);
                            $endDate = strtotime($holiday['end_date']);

                            $holidayDays = ($endDate - $startDate) / (60 * 60 * 24) + 1;
                            if ($startDate == $endDate) {
                                $holidayDays = 1;
                            }
                            $totalHolidayDays += $holidayDays;
                        }
                    }
                    $total_working_days = $workingDays - $totalHolidayDays;
                    $total_present = 0;
                    if ($total_prsent = $this->Academy_model->getTotalPresent($params['student_id'], $branchID, $active_session['start_date'], $active_session['end_date'])) {
                        $total_present = $total_prsent['total_present'];
                    }
                    $student_data = array(
                        'student_id' => $this->input->post('student_id'),
                        'failed' => $this->input->post('failed'),
                        'qualified' =>$this->input->post('qualified_for_promotion'),
                        'qualified_class' => $this->input->post('qualified_class'),
                        'school_dues_paid_months' => $last_paid_month,
                        'fees_concession' => $school_consesion,
                        'total_working_days' => $total_working_days,
                        'total_present_days' => $total_present,
                        'ncc_details' => $this->input->post('ncc_details'),
                        'extra_curricular_activites' =>$this->input->post('extra_curricular_activites'),
                        'general_conduct' => $this->input->post('generalConduct'),
                        'issue_date' => $this->input->post('issue_date'),
                        'nationality' =>$this->input->post('nationality'),
                        'application_date' => $this->input->post('application_date'),
                        'reason_of_leaving' => $this->input->post('reason_of_leaving'),
                        'other_remarks' =>$this->input->post('otherRemarks'),
                        'checked_by' =>$this->input->post('checked_by'),
                        'checked_by_designation' =>$this->input->post('checked_by_designation'),
                        'school_id' => $branchID,
                        'change_of_school' => $this->input->post('change_of_school'),
                        'last_attendance' =>$this->input->post('last_attendance'),
                        'character_remark' =>$this->input->post('character_remark'),
                    );
                    //print_r($student_data);exit;
                    if ($this->Common_model->data_insert('transfer_certificate', $student_data)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('student_id' => $params['student_id']), "msg" => "Student Admission Step 1 Basic Information Is Completed");
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                    }

                    echo json_encode($arr);
                    exit;
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function gettransferCertificate()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $studentID = $this->input->get('student_id');
                $first_class = $this->Academy_model->getfirstclassofStudent($studentID);
                if ($data = $this->Academy_model->gettransferCertificatebyStudentID($studentID)) {
                    $data['first_class'] =  $first_class['first_class'];
                    $data['subjects'] = $this->Academy_model->getclasssubjects($data['class_id']);
                    http_response_code('200');
                    echo json_encode($data);
                } else {
                    http_response_code('500');
                    echo json_encode($data = array());
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getClasswithSection()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $id   = $this->input->get('id');

                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Academy_model->getclasswithSectionValue($branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "class section data");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    ////////////////////////---------- Time Groups ---------------//////////////////

    public function addTimeGroup()

    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            // print_r($params);exit;

            if (empty($params['start_time_to']) || empty($params['start_time_from']) || empty($params['end_time_to']) || empty($params['end_time_from'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "please enter all required field");
                echo json_encode($arr);
                exit;
            } else {
                try {
                    $header = $this->input->request_headers();

                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'title' => $params['title'],
                        'start_time_to' => $params['start_time_to'],
                        'start_time_from' => $params['start_time_from'],
                        'end_time_to' => $params['end_time_to'],
                        'end_time_from' => $params['end_time_from'],
                    );
                    if ($data = $this->Common_model->data_insert('timegroups', $insert_array)) {
                        $insert_array['id'] = $data;
                        // $assign = [];
                        // foreach ($params['classes_id'] as $dt) {
                        //     $insert = array(
                        //         'fk_branchID' => $branchID,
                        //         'fk_timegroupId' => $data,
                        //         'fk_classId' => $dt
                        //     );
                        //     $assign[] = $this->Common_model->data_insert('timegroup_assign', $insert);
                        // }
                        // if (count($params['classes_id']) == count($assign)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Time Group added Successfully");
                        // } else {
                        //     $this->Common_model->data_remove('timegroup_assign', $insert_array, array('fk_timegroupId' => $params['id'], 'fk_branchID' => $branchID));
                        //     $this->Common_model->data_remove('timegroups', $insert_array, array('id' => $params['id'], 'fk_branchID' => $branchID));
                        //     http_response_code('500');
                        //     $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                        // }
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                    echo json_encode($arr);
                    exit;
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
        }
    }

    public function getTimeGroupDropDown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                if ($data = $this->Academy_model->getTimeGroupDropdown($branchID)) {
                    http_response_code('200');
                    echo json_encode(array('Status' => "Success", 'data' => $data, "msg" => PLEASE_TRY_AGAIN));
                    exit;
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getTimeGroupTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->fetch_all_table_RowCount('timegroups', array('fk_branchID' => $branchID));
                //echo $totalRows; exit;
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        //echo $offset; exit;
                        $getTimeGroups = $this->Common_model->fetch_all_table_Pagination('timegroups', array('fk_branchID' => $branchID), $perPage, $offset);

                        // foreach ($getTimeGroups as &$dt) {
                        //     $classes_id = $this->Common_model->getdatabyID('timegroup_assign', array('fk_timegroupId' => $dt['id'], 'fk_branchId' => $branchID));
                        //     foreach ($classes_id as $ci) {
                        //         $cId[] = $ci['fk_classId'];
                        //     }
                        //     $classData = implode(", ", $this->Common_model->getNamesOnlyById($branchID, $cId, 'classes', 'class'));
                        //     $dt['class_names'] = $classData;
                        //     $cId = [];
                        // }

                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $getTimeGroups, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows));
                        echo json_encode($arr);
                        exit;
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getTimeGroupDataById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdatabyID('timegroups', array('id' => $company_id, 'fk_branchID' => $branchID))) {
                    // $classes_id = $this->Common_model->getdatabyID('timegroup_assign', array('fk_timegroupId' => $data[0]['id']));
                    // foreach ($classes_id as $cid) {
                    //     array_push($cid['fk_classId'], $fk_classes);
                    // }
                    // $data['classes_id'] = $fk_classes;
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fetched Successfully!");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function editTimeGroup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();

            if (empty($params['start_time_to']) || empty($params['start_time_from']) || empty($params['end_time_to']) || empty($params['end_time_from'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please enter all required field");
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'title' => $params['title'],
                        'start_time_to' => $params['start_time_to'],
                        'start_time_from' => $params['start_time_from'],
                        'end_time_to' => $params['end_time_to'],
                        'end_time_from' => $params['end_time_from'],
                    );
                    $assign = [];
                    // if ($this->Common_model->data_remove('timegroup_assign', $insert_array, array('fk_timegroupId' => $params['id'], 'fk_branchID' => $branchID))) {
                    if ($data = $this->Common_model->data_update('timegroups', $insert_array, array('id' => $params['id'], 'fk_branchID' => $branchID))) {
                        $insert_array['id'] = $params['id'];
                        // foreach ($params['classes_id'] as $dt) {
                        //     $insert = array(
                        //         'fk_branchID' => $branchID,
                        //         'fk_timegroupId' => $params['id'],
                        //         'fk_classId' => $dt
                        //     );
                        //     $assign[] = $this->Common_model->data_insert('timegroup_assign', $insert);
                        // }
                        // if (count($params['classes_id']) == count($assign)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Time Group updated Successfully");
                        // } else {
                        //     http_response_code('200');
                        //     $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                        // }
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                    // }
                    // http_response_code('500');
                    // $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function deleteTimeGroup($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                if ($data = $this->Common_model->data_remove('timegroups', array('id' => $id, 'fk_branchID' => $branchID))) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Data deleted Successfully"
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "sorry please try again"
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }

    public function assignTimeGroup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            // print_r($params);exit;

            if (empty($params['timegroup_id']) || empty($params['class_ids'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "please enter all required field");
                echo json_encode($arr);
                exit;
            } else {
                try {
                    $header = $this->input->request_headers();

                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $class_ids = $params['class_ids'];
                    $ids = [];

                    $check_data = $this->Common_model->getdatabyID('timegroup_assign', array('fk_timegroupId' => $params['timegroup_id'], 'fk_branchID' => $branchID));
                    if ($check_data) {
                        foreach ($check_data as $d) {
                            $this->Common_model->data_remove('timegroup_assign', array('fk_timegroupId' => $params['timegroup_id'], 'fk_branchID' => $branchID, 'id' => $d['id']));
                        }
                    }

                    foreach ($class_ids as $dt) {
                        $insert_array = array(
                            'fk_branchID' => $branchID,
                            'fk_timegroupId' => $params['timegroup_id'],
                            'fk_classId' => $dt,
                        );
                        $ids[] = $this->Common_model->data_insert('timegroup_assign', $insert_array);
                    }
                    if (count($ids) == count($class_ids)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $params, "msg" => "Time Group assigned Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                    echo json_encode($arr);
                    exit;
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
        }
    }

    public function getAssignedTimeGroupTable()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->fetch_all_table_RowCount('timegroups', array('fk_branchID' => $branchID));
                //echo $totalRows; exit;
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        //echo $offset; exit;
                        $getTimeGroups = $this->Common_model->fetch_all_table_Pagination('timegroups', array('fk_branchID' => $branchID), $perPage, $offset);

                        foreach ($getTimeGroups as &$dt) {
                            $classes_id = $this->Common_model->getdatabyID('timegroup_assign', array('fk_timegroupId' => $dt['id'], 'fk_branchId' => $branchID));
                            if ($classes_id) {
                                foreach ($classes_id as $ci) {
                                    $cId[] = $ci['fk_classId'];
                                }
                                $classData = implode(", ", $this->Common_model->getNamesOnlyById($branchID, $cId, 'classes', 'class'));
                                $dt['class_names'] = $classData;
                                $cId = [];
                            }
                        }

                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $getTimeGroups, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows));
                        echo json_encode($arr);
                        exit;
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getClassIdByTimeGroup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdatabyID('timegroup_assign', array('fk_timegroupId' => $id, 'fk_branchID' => $branchID))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fetched Successfully!");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getAssignedTimeGroupDataById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $fk_classes = [];
                if ($data_m = $this->Common_model->getdatabyID('timegroups', array('id' => $company_id, 'fk_branchID' => $branchID))) {
                    $classes_id = $this->Common_model->getdatabyID('timegroup_assign', array('fk_timegroupId' => $data_m[0]['id'], 'fk_branchId' => $branchID));
                    foreach ($classes_id as $cid) {
                        array_push($fk_classes, $cid['fk_classId']);
                    }
                    $data['timegroup_id'] = $data_m[0]['id'];
                    $data['class_ids'] = $fk_classes;
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fetched Successfully!");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function checkTeacherTimeTableOverlap()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = $this->input->get();
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($this->Academy_model->checkTimeSlotClash($branchID, $params['session_id'], $params['teacher_id'], $params['day'], $params['time_from'], $params['time_to'])) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => true, "msg" => "Success!");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => false, "msg" => "This teacher is already occuupied in the given time slot!");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function addWeeklyTimeTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            //echo "<pre>"
            //print_r($params['args']);exit;

            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if (!empty($params['args'])) {
                    $class_id = $params['class_id'];
                    $section_id = $params['section_id'];
                    $session_id = $params['session_id'];
                    $days = $params['day'];
                    if ($data = $this->Academy_model->addWeeklyTimeTableData($branchID, $session_id, $class_id, $section_id, $days, $params['args'])) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data, "msg" => "Time Table Successfullyu updated!");
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", 'data' => $data, "msg" => "Something Went Wrong!");
                    }
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getWeeklyTimeTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $session_id = $this->input->get('session_id');
            $section_id = $this->input->get('section_id');
            $class_id = $this->input->get('class_id');
            $day = $this->input->get('day');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                if ($data = $this->Common_model->getdatabyID('time_table', array('session_id' => $session_id, 'fk_branchID' => $branchID, 'day' => $day, 'class_id' => $class_id, 'section_id' => $section_id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fetched Successfully!");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function gettechersSubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $subject_id = $this->input->get('subject_id');
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                if ($data = $this->Academy_model->gettechersSubject($branchID, $subject_id, $class_id, $section_id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fetched Successfully!");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }
    public function gettimetablebyteacherid()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $teacher_id = $this->input->get('teacher_id');
            $session_id = $this->input->get('session_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $staff_data= $this->Staff_model->getstaffData_byid($teacher_id);
                $Brand_info = $this->Exam_model->getbranchData($branchID, $session_id);    
                //$receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                if ($data = $this->Academy_model->gettimetablebyteacherid($branchID,$teacher_id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,'staff_data'=>$staff_data,'Brand_info'=>$Brand_info, "msg" => "Fetched Successfully!");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
            exit;
        }
    }

    public function getNotesTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $class_id = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->fetch_all_table_RowCount('notes', array('fk_branchID' => $branchID, 'class_id' => $class_id, 'section_id' => $section_id));
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($getNotesTabl = $this->Academy_model->getNotesTableByBranch($branchID, $class_id, $section_id, $perPage, $offset)) {

                            http_response_code('200');
                            $arr = array('Status' => "Success", "data" => $getNotesTabl, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows));
                        } else {
                            http_response_code('200');
                            $arr = array('Status' => "Failed", "data" => [], 'msg' => 'Something Went Wrong!');
                        }
                        echo json_encode($arr);
                        exit;
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function uploadNotes()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            if ($_FILES['file']['name'] != '') {
                if (!is_dir('uploads/student/note/')) {
                    mkdir('uploads/student/note/', 0777);
                }
                $time = time();
                $config['upload_path'] = 'uploads/student/note/';
                $config['file_name'] = $time . $_FILES['file']['name'];
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf|DOC';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = TRUE;
                $config['encrypt_name'] = FALSE;
                $config['remove_spaces'] = FALSE;
                $this->load->library('upload', $config);
                if (!is_dir($config['upload_path'])) die("THE UPLOAD DIRECTORY DOES NOT EXIST");
                if (!$this->upload->do_upload('file')) {
                    echo 'NOT Uploaded'; exit;
                } else {
                    $this->upload->initialize($config);
                    $source_image = realpath('uploads/student/note/' . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = TRUE;
                    $config['maintain_ratio']  = FALSE;
                    $config['new_image']       =    'uploads/student/note/' . $time . $_FILES['file']['name'];
                    $config['thumb_marker']    = '';
                    //$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];
                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "photo added successfully"
                );
            } else {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => "something is wrong"
                );
            }
            echo json_encode($arr);
        }
    }

    public function addNotes()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['remark'])) {
                $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $staffID = $jwtData['ID'];
                    if ($jwtData['role'] == 'school') {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $data = array(
                        'title' => $params['title'],
                        'file' => $params['file'],
                        'class_id' => $params['class_id'],
                        'section_id' => $params['section_id'],
                        'sub_id' => $params['sub_id'],
                        'remark' => $params['remark'],
                        'status' => $params['status'],
                        'fk_staffID' => 0,
                        'fk_branchID' => $branchID,
                    );
                    $student_notify = [];
                    if ($result = $this->Common_model->data_insert('notes', $data)) {
                        $title = 'New Note Arrived!';
                        $message =  $params['title'];
                        $student_token = $this->Notification_model->getpushNotificationStudent($branchID);
                        $student_notify = pushnotificationCommunicationNew($title, $message, $student_token, 'Download', $branchID);
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $result, "msg" => "Notes added Successfully", 'student_notify' => $student_notify);
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }
    
    public function addcoscholastic_category()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
           $params = json_decode(file_get_contents('php://input'), true);
            $title = $params['title'];
            $header = $this->input->request_headers();
            if (empty($title)) {
                $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $staffID = $jwtData['ID'];
                    if ($jwtData['role'] == 'school') {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $data = array(
                        'title' => $title,
                        'fk_branchID' => $branchID,
                    );
                    if ($result = $this->Common_model->data_insert('scholastic_category', $data)) {
                        $arr = array('Status' => "Success", "msg" => " Added Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }
    public function getcoscholastic_category()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data = $this->Common_model->fetch_all_table_new('scholastic_category',array('fk_branchID'=>$branchID));
                
                $arr = array('Status' => "Success", "data" => $data);
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function coscholastic_categorydropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if($dropdown = $this->Common_model->getdropdown('scholastic_category',$branchID,'id','title'))
                {
                    $arr=$dropdown;
                }else{
                    $arr=array();
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function coscholasticCategoryDelete($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if($this->Academy_model->coscholasticCategoryDelete($id,$branchID))
                {
                        $arr = array('Status' => "Success",);
                }else{
                        $arr = array('Status' => "Failed", );
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function add_coscholastic_skill()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
             $params = $this->input->post();
            $skill = $params['skill'];
            $cat_id = $params['scholastic_catid'];
            $class_id = $params['class_id'];
            $header = $this->input->request_headers();
            if (empty($skill)||empty($cat_id)) {
                $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $staffID = $jwtData['ID'];
                    if ($jwtData['role'] == 'school') {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $data = array(
                        'fk_branchID' => $branchID,
                        'scholastic_catid' => $cat_id,
                        'skill' => $skill,
                        'fk_class_id' => $class_id,
                    );
                    if ($result = $this->Common_model->data_insert('co_scholasticarea', $data)) {
                        $arr = array('Status' => "Success", "msg" => " Added Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }
    public function getcoscholastic()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if($data = $this->Academy_model->getcoscholastic($branchID))
                {
                    $arr = array('Status' => "Success", "data" => $data);
                }else{
                    $arr = array('Status' => "failed", "data" => []);
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function deleteCoscholastic($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('co_scholasticarea', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getscholasticCategoryByClassId()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $class_id=$this->input->get('class_id');
                $arr = $this->Academy_model->getscholasticCategoryByClassId($branchID,$class_id);
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function addsyllabus()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            if (empty($params['class_id'])  || empty($params['sub_id']) || empty($params['description'])) {
                $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $staffID = $jwtData['ID'];
                    if ($jwtData['role'] == 'school') {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $data = array(
                        'title' => $params['title'],
                        'attchement' => $params['file'],
                        'class_id' => $params['class_id'],
                        'subject_id' => $params['sub_id'],
                        'description' => $params['description'],
                    );
                    if ($result = $this->Common_model->data_insert('syllabus', $data)) {
                        $title = 'New Syllabus Arrived!';
                        $message =  $params['title'];
                        $student_token = $this->Notification_model->getpushNotificationStudent($branchID);
                        pushnotificationCommunicationNew($title, $message, $student_token, 'Subject', $branchID);
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $result, "msg" => "Syllabus added Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }
    public function getsyllabusTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $class_id = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->fetch_all_table_RowCount('syllabus', array('class_id' => $class_id));
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($getNotesTabl = $this->Academy_model->getsyllabusTable($class_id, $perPage, $offset)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", "data" => $getNotesTabl, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows));
                        } else {
                            http_response_code('200');
                            $arr = array('Status' => "Failed", "data" => [], 'msg' => 'Something Went Wrong!');
                        }
                        echo json_encode($arr);
                        exit;
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function deletesyllabus($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('syllabus', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    


}
