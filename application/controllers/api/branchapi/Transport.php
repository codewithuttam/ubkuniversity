<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';

class Transport extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Transport_model');
        $this->load->model('FeesCollection_model');
        $this->load->model('Common_model');
        $this->load->model('Student_model');
        $this->load->model('Notification_model');
        $this->load->model('Branch_model');
        $this->load->helper('notification_helper');
        $this->load->helper('Main_helper');
    }

    public function addroute()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['title']) || empty($params['fare'])) {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => REQUIRED_FIELD
                );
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
                    $inserteddata = array(
                        'route_title' => $params['title'],
                        'fare' => $params['fare'],
                        // 'no_of_vehicle' => $params['no_of_vehicle'],
                        'note' => $params['note'],
                        'fk_branchID' => $branchID,
                        'is_active' => 'yes'
                    );
                    if ($data = $this->Common_model->data_insert('transport_route', $inserteddata)) {
                        $inserteddata['id'] = $data;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$inserteddata],
                            "msg" => "Route added Successfully"
                        );
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "somthing is wrong");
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
    public function editroute()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['title']) || empty($params['fare'])) {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => REQUIRED_FIELD
                );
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
                    $inserted_data = array(
                        'route_title' => $params['title'],
                        'fare' => $params['fare'],
                        'no_of_vehicle' => $params['no_of_vehicle'],
                        'note' => $params['note']
                    );
                    //echo "<pre>";
                    //print_r($inserted_data);exit;
                    if ($data = $this->Common_model->data_update('transport_route', $inserted_data, array('id' => $params['id']))) {
                        $inserted_data['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$inserted_data],
                            "msg" => "Income data updated Successfully"
                        );
                    } else {
                        http_response_code('404');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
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

    public function routeTableList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            //$branchID=36;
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
                if (isset($all) && $all == 'YES') {
                    if ($data = $this->Common_model->fetch_all_table_new('transport_route', array('fk_branchID' => $branchID))) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                    exit;
                } else {
                    $totalRows = $this->Common_model->getTotalRows('transport_route', $branchID);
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
                            if ($data = $this->Common_model->fetch_all_table_Pagination('transport_route', array('fk_branchID' => $branchID), $perPage, $offset)) {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                                );
                            } else {
                                http_response_code('404');
                                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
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

    public function routeShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
                if ($data = $this->Common_model->showalldata('transport_route', $id, $branchID)) {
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

    public function deleteroute($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('transport_route', array("id" => $id))) {
                    http_response_code('200');
                    //$arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                    $arr = new stdClass;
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

    public function deletevehicle_routes($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('vehicle_routes', array("id" => $id))) {
                    http_response_code('200');
                    //$arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                    $arr = new stdClass;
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

    public function addvehicles()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['number'])) {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => REQUIRED_FIELD
                );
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
                    $inserteddata = array(
                        'vehicle_no' => $params['number'],
                        'vehicle_model' => $params['model'],
                        'manufacture_year' => $params['manufacture_year'],
                        'gps_url' => $params['gps_url'],
                        'note' => $params['note'],
                        'seating_capacity' => $params['seating_capacity'],
                        'fk_branchID' => $branchID
                    );
                    if ($data = $this->Common_model->data_insert('vehicles', $inserteddata)) {
                        $inserteddata['id'] = $data;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $inserteddata,
                            "msg" => "Route added Successfully"
                        );
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "somthing is wrong");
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
    public function editvehicle()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['number'])) {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => REQUIRED_FIELD
                );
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
                    $inserted_data = array(
                        'vehicle_no' => $params['number'],
                        'vehicle_model' => $params['model'],
                        'manufacture_year' => $params['manufacture_year'],
                        'gps_url' => $params['gps_url'],
                        'seating_capacity' => $params['seating_capacity'],
                        'note' => $params['note']
                    );
                    if ($data = $this->Common_model->data_update('vehicles', $inserted_data, array('id' => $params['id']))) {
                        $inserted_data['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$inserted_data],
                            "msg" => "Income data updated Successfully"
                        );
                    } else {
                        http_response_code('404');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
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

    public function vehiclesTableList()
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
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if (isset($all) && $all == 'YES') {
                    if ($data = $this->Common_model->getTotalRows('vehicles', $branchID)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                    exit;
                } else {
                    $totalRows = $this->Common_model->getTotalRows('vehicles', $branchID);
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
                            if ($data = $this->Common_model->fetch_all_table_Pagination('vehicles', array('fk_branchID' => $branchID), $perPage, $offset)) {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                                );
                            } else {
                                http_response_code('404');
                                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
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

    public function vehiclesShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
                if ($data = $this->Common_model->showalldata('vehicles', $id, $branchID)) {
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

    public function deletevehicle($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('vehicles', array("id" => $id))) {
                    http_response_code('200');
                    //$arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                    $arr = new stdClass;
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




    /*-----------------------------------TRANSPORT ROUTES ASSIGN OPTION START HERE---------------------------------------------------*/
    public function assignTransportRoutesStudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            // $id = $params['id'];
            if (empty($params['fk_route_id']) || empty($params['student_id'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $student_transport_routes = array(
                        'fk_student_id'  => $params['student_id'],
                        'fk_route_id'  => $params['fk_route_id'],
                        'vehicle_id'  => $params['vehicle_id'],
                        'start_date'  => $params['start_date'],
                        'stop_id' => $params['stop_id'],
                        'rootCost' => $params['rootCost'],
                        'status' => 'Active'
                    );
                    if ($id_data = $this->FeesCollection_model->add_receipt_transctions($student_transport_routes)) {
                        $branchName = $this->Branch_model->getBranchDetails($branchID);
                        $student_token = $this->Notification_model->getpushNotificationStudentTransportAndNameById($branchID, $params['student_id']);
                        if (count($student_token) > 0) {
                            $title = "Transport Assiged";
                            $routeCost = $params['rootCost'];
                            $startDate = $params['start_date'];
                            $stopName = $student_token[0]['stop_name'];
                            $routeTitle = $student_token[0]['route_title'];
                            $studentName = $student_token[0]['full_name'];

                            $message = "Dear Parent,\n\nThis is to inform you that your student, $studentName, has been assigned to the route vehicle \"$routeTitle\" for our school transportation. The assigned stop is \"$stopName\". The route cost for this assignment is $routeCost. Your student will start using this transportation service from $startDate.\n\nThank you.\n\nSincerely,\n";
                            $message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";

                            pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'NoticeBoard', $branchID);
                            $notification_data = array(
                                "student_id" => $params['student_id'],
                                "fk_branchID" => $branchID,
                                "type" => 'student',
                                "message" => $message,
                                "title" => $title
                            );
                            $notificationID = $this->Common_model->data_insert('notification_table', $notification_data);
                        }
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            "msg" => "Transport assigned Successfully"
                        );
                    }else{
                        $arr = array(
                            'Status' => "Failed",
                            "msg" => "This student already assigned to a route"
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
    }
    public function updateTransportRoutesStudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            $id = $params['id'];
            if (empty($params['fk_route_id']) || empty($params['student_id'])) {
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
                    $service_push =$params['puse_service'] ?? [];
                        $service_push_json = json_encode($service_push);
                        $data = array(
                        'fk_student_id'  => $params['student_id'],
                        'fk_route_id'  => $params['fk_route_id'],
                        'vehicle_id'  => $params['vehicle_id'],
                        'start_date'  => $params['start_date'],
                        'rootCost'  => $params['rootCost'],
                        'service_push' => $service_push_json,
                        'status' => 'Active',
                    );
                    if ($data = $this->Common_model->data_update('student_transport_routes', $data, array('id' => $params['id']))) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$params],
                            "msg" => "Student Route ID updated Successfully"
                        );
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
    public function showRouteAssignStudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
                if ($data = $this->Transport_model->getRouteAssignStudentdatabyID($id)) {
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
    public function routeStudentList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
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
                 $active_session=$jwtData['active_session'];
                $totalRows = $this->Student_model->getstudentTotalRows($branchID, $classID, $sectionID,$keyword = NULL,$active_session);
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
                        if ($data = $this->Transport_model->fetchrouteStudentList($branchID, $offset, $perPage, $classID, $sectionID)) {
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
    public function getrouteDropdown()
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
                $data = $this->Transport_model->getrouteDropdown($branchID);
                echo json_encode($data);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function getvehicleDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $route_id = $this->input->get('route_id');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data = $this->Transport_model->getVehicleDropdown($branchID, $route_id);
                echo json_encode($data);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function assignedVehicleTable()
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
                $i = 1;
                //$j=1;
                if ($routes = $this->Transport_model->getvehicle_list_routes($branchID)) {
                    foreach ($routes as $key => $route) {
                        $routes[$key]['index'] = $i;
                        $vehicle_data = $this->Transport_model->getassignedVehicleTable($branchID, $route['vehicle_id']);
                        //$vehicle_data[$key]['index']=$j;
                        $routes[$key]['children'] = $vehicle_data;
                        $i++;
                        //$j++;
                    }
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $routes);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function assignvehicle()
    {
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
                $vehicle_ids = $this->input->post('vehicle_ids');
                $route_id = $this->input->post('route_id');
                if (empty($route_id) || empty($vehicle_ids)) {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                } else {
                    $all_assign = false;
                    foreach ($vehicle_ids as $key => $vehicle_id) {
                        $assign_vehicle_routes = array(
                            'fk_branchID' => $branchID,
                            'route_id' => $this->input->post('route_id'),
                            'vehicle_id' => $vehicle_id
                        );
                    //    print_r($assign_vehicle_routes);
                        if ($this->Common_model->data_insert('vehicle_routes', $assign_vehicle_routes)) {
                            $all_assign = true;
                            //exit;
                        } else {
                            $all_assign = false;
                        }
                    }
                    if ($all_assign) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => [$assign_vehicle_routes]);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed");
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function getchechkedVehicleData()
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
                $route_id = $this->input->get('route_id');
                $session_id = $this->input->get('session_id');

                if ($data = $this->Transport_model->getchechkedVehicleData($branchID, $route_id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function getvehicleListByRouteId()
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
                $route_id = $this->input->get('route_id');
                if ($data = $this->Transport_model->getvehicleListByRouteId($branchID, $route_id)) {
                    http_response_code('200');
                    $arr = $data;
                } else {
                    http_response_code('400');
                    $arr = array();
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function getvehicleListByRouteIdwithCount()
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
                $route_id = $this->input->get('route_id');
                if ($data = $this->Transport_model->getvehicleListByRouteIdwithCount($branchID, $route_id)) {
                    http_response_code('200');
                    $arr = $data;
                } else {
                    http_response_code('400');
                    $arr = array();
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function add_driver()
    {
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
                if (empty($this->input->post('name')) || empty($this->input->post('Driver_licence')) || empty($this->input->post('contact_number'))) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => REQUIRED_FIELD
                    );
                } else {
                    $driver_data = array(
                        'name' => $this->input->post('name'),
                        'Driver_licence' => $this->input->post('Driver_licence'),
                        'contact_number' => $this->input->post('contact_number'),
                        'address' => $this->input->post('address'),
                        'image' => $this->input->post('file'),
                        'branch_id' => $branchID,
                    );

                    if ($data = $this->Common_model->data_insert('drivers', $driver_data)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed");
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function edit_driver()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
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
                if (empty($this->input->post('name')) || empty($this->input->post('Driver_licence')) || empty($this->input->post('contact_number'))) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => REQUIRED_FIELD
                    );
                } else {
                    $driver_id = $this->input->post('id');
                    $driver_data = array(
                        'name' => $this->input->post('name'),
                        'Driver_licence' => $this->input->post('Driver_licence'),
                        'contact_number' => $this->input->post('contact_number'),
                        'address' => $this->input->post('address'),
                        'image' => $this->input->post('file')
                    );
                    $images = $this->input->post('image');
                    if($image = $this->Common_model->getimagebyID('image','drivers',array('id'=>$driver_id))){
                        if($image[0]['image'] != " " || $image[0]['image'] != NULL){
                            if($images != $image[0]['image']){
                                $fileToDelete = 'uploads/staff/document/' . $image[0]['image'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                } 
                            }
                        }
                    }
                    if ($data = $this->Common_model->data_update('drivers', $driver_data, array('id' => $driver_id))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => [$driver_data]);
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "failed", "data" => []);
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }

    public function getdriverDatabyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdatabyID('drivers', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "visitor book");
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

    public function deletedriver($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if($image = $this->Common_model->getimagebyID('image','drivers',array('id'=>$id))){
                    if($image[0]['image'] != " " || $image[0]['image'] != NULL){
                        $fileToDelete = 'uploads/staff/document/' . $image[0]['image'];
                        if (file_exists($fileToDelete)) {
                            unlink($fileToDelete);
                        } 
                    }
                }
                if ($data = $this->Common_model->data_remove('drivers', array("id" => $id))) {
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

    public function driverDropdown()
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
                if ($data = $this->Common_model->commonDropdown('drivers', array("branch_id" => $branchID), 'id as value,name as label')) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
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

    public function getdriverTable()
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
                $totalRows = $this->Common_model->fetch_all_table_RowCount("drivers", array("branch_id" => $branchID));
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
                        if ($data = $this->Common_model->fetch_all_table_Pagination("drivers", array("branch_id" => $branchID), $perPage, $offset)) {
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
    public function assignRouteTime()
    {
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
                $routeTimeTable = array(
                    'route_id' => $this->input->post('route_id'),
                    'driver_id' => $this->input->post('driver_id'),
                    'vehicle_id' => $this->input->post('vehicle_id'),
                    'start_time' => $this->input->post('start_time'),
                    'drop_time' => $this->input->post('drop_time'),
                    'type' => $this->input->post('type'),
                    'fk_branchID' => $branchID
                );
                if ($this->Transport_model->assignRouteTime($routeTimeTable)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "msg" => "Route Time Assigned Successfully", "data" => [$routeTimeTable]);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", "msg" => "Route Time Assigned Successfully");
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function editAssignRouteTime()
    {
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
                $routeTimeTable = array(
                    'route_id' => $this->input->post('route_id'),
                    'driver_id' => $this->input->post('driver_id'),
                    'vehicle_id' => $this->input->post('vehicle_id'),
                    'start_time' => $this->input->post('start_time'),
                    'drop_time' => $this->input->post('drop_time'),
                    'type' => $this->input->post('type'),
                    'fk_branchID' => $branchID
                );
                $conduction = array('id' => $this->input->post('id'));
                if ($this->Common_model->data_update('vehicle_routes', $routeTimeTable, $conduction)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => [$routeTimeTable], "msg" => "Route Time Assigned Successfully");
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", "data" => [], "msg" => "please try again latter");
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function deleteAssignRouteTime($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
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

                $conduction = array('id' => $id);
                if ($this->Common_model->data_remove('vehicle_routes', $conduction)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "msg" => "Route Time Assigned Successfully");
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", "msg" => "Route Time Assigned Successfully");
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function assignRouteTimeList()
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
                //$branchID=55;
                if ($data = $this->Transport_model->assignRouteTimeList($branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $data);
                } else {
                    http_response_code('200');

                    $arr = array("Status" => "Failed", "data" => [], "msg" => "No data found.");
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function routeTimetableShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
                if ($data = $this->Common_model->showalldata('vehicle_routes', $id, $branchID)) {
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


    /*-----------------------------------TRANSPORT ROUTES ASSIGN OPTION END HERE---------------------------------------------------*/
    /*-------------------------------------ROUTE STOPPAGE ADD START HERE--------------------------------------------------*/

    public function addstoppageToRoute()
    {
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
                $params   = $this->input->post();
                $route_id = $params['route_id'];
                if (empty($route_id)) {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                } else {
                    $all_assign = false;
                    //$this->Transport_model->deleteaddedStopage($route_id);
                    foreach ($params['stoppage'] as $key => $stoppage) {
                        $assign_route_stoppage = array(
                            'fk_route_id' => $route_id,
                            'stop_name' => $stoppage['name'],
                            'pickup_time' => $stoppage['pickTime'],
                            'drop_time' => $stoppage['drop_time'],
                        );
                        if ($this->Common_model->data_insert('route_stoppage', $assign_route_stoppage)) {
                            $all_assign = true;
                        } else {
                            $all_assign = false;
                        }
                    }
                    if ($all_assign) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => [$params]);
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed");
                    }
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }

    public function getrouteStoppageData()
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
                $route_id = $this->input->get('route_id');
                $session_id = $this->input->get('session_id');

                if ($data = $this->Transport_model->getrouteStoppageDatabyRouteID($route_id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }

    public function getrouteStoppagetable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            //$params   = json_decode(file_get_contents('php://input'), true);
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
                $academy_session_id = $this->input->get("session_id");
                $route = $this->Transport_model->getroute($branchID);
                $i = 1;
                foreach ($route as $key => $routes) {
                    $route[$key]['index'] = $i;
                    if ($stoppage = $this->Transport_model->getrouteStoppageDatabyRouteID($routes['id'])) {
                        $route[$key]["children"] = $stoppage;
                    }
                    $i++;
                }
                //exit;
                if (count($route) > 0) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $route);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", "data" => []);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getStoppageDropdown()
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

                $route_id = $this->input->get('route_id');
                $data = $this->Transport_model->getstoppageDropdown($route_id);
                echo json_encode($data);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }

    public function getStudentlistbyVehicleID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            //$params   = json_decode(file_get_contents('php://input'), true);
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
                $vehicle_id = $this->input->get("id");
                $data = $this->Transport_model->getstudentListbyvehicleID($vehicle_id);
                if (count($data) > 0) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", "data" => $data);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", "data" => [], "msg" => "no data found");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function searchTransportfeesByClassDueDate()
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
                $year_month = $this->input->get('date');
                $class = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                $academy_session_id = $this->input->get('session_id');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //$branchID=36;
                $totalRows = $this->Transport_model->searchTransportfeesByClassDueDaterow($branchID, $year_month, $class, $section_id);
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
                        //echo $offset;exit;
                        $getFeesDue = $this->Transport_model->searchTransportfeesByClassDueDate($branchID, $year_month, $class, $section_id, $offset, $perPage);
                        if (count($getFeesDue) > 0) {
                            $arr = array(
                                'Status' => "Success", "data" => $getFeesDue, 'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                        echo json_encode($arr);
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function collectTransportFees()
    {
        // $method = $this->input->server('REQUEST_METHOD');
        // if ($method != 'GET') {
        //     echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        // } else {
        //     $header= $this->input->request_headers();
        //     try
        //     {    
        //         $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
        //         $student_id = 433;
        //         if($jwtData['role'] == 'school')
        //         {
        //             $staffID = '';
        //             $branchID = $jwtData['ID'];
        //         }else{
        //             $staffID = $jwtData['ID'];
        //             $branchID = $jwtData['branchID'];
        //         }
        $branchID = 36;
        $student_id = 1;

        //     }
        //     catch (Exception $e){
        //     http_response_code('401');
        //     echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
        //     }

        // }
    }
    public function getStudentTransportFeesDetails()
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
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $student_id = $this->input->get('student_id');
                // $branchID= $jwtData['branchID'];

                $academy_session_id = $this->input->get("session_id");
                $session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                $session_end = $session_details[0]['end_date'];
                $session_start = $session_details[0]['start_date'];

                $student_data = $this->Transport_model->studentDetailsByClassSection($class = '', $section = '', $student_id, $branchID, $academy_session_id);

                foreach ($student_data as &$student) {
                    $total_transportfees_due = 0;
                    $total_paid_amount = 0;
                    $total_upcoming_amount = 0;
                    $startdate = $student_data[0]['start_date'];

                    if ($session_start < $startdate) {
                        $session_start = $startdate;
                    }
                    $startyearMonth = substr($session_start, 0, 7);
                    $endyearMonth = substr($session_end, 0, 7);
                    if ($paid_fees = $this->Transport_model->getStudentPaidTansportFees($student_id, $branchID, $endyearMonth, $startyearMonth)) {
                        foreach ($paid_fees as $keys => $receipt) {
                            $total_paid_amount += $receipt['amount'];
                        }
                        $student["paid"] = $paid_fees;
                    } else {
                        $student["paid"] = NULL;
                    }

                    if ($due_fees = $this->Transport_model->getStudentDueTansportFees($student_id, $branchID, $startyearMonth, $student_data[0]['rootCost'])) {
                        foreach ($due_fees as $keys => $due) {
                            $total_transportfees_due += $due['amount'];
                        }
                        $student["due"] = $due_fees;
                    }

                    if ($upcoming = $this->Transport_model->getStudentupcomingTansportFeess($student_id, $branchID, $endyearMonth, $student_data[0]['rootCost'])) {
                        foreach ($upcoming as $keys => $upcomings) {
                            $total_upcoming_amount += $upcomings['amount'];
                        }
                        $student["upcoming"] = $upcoming;
                    }
                    $student['total_paid'] = round($total_paid_amount, 2);
                    $student['total_due'] = round($total_transportfees_due, 2);
                    $student['total_upcoming_amount'] = round($total_upcoming_amount, 2);
                }
                http_response_code('200');
                $arr = array('Status' => "Success", "data" => $student_data);
                echo json_encode($arr); //exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
        public function removeStudentTransport($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('student_transport_routes', array("id" => $id))) {
                    http_response_code('200');
                    //$arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                    $arr = new stdClass;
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
