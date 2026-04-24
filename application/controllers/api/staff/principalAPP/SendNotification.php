<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';

class SendNotification extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        // header('Content-Type: application/json'); 
        //date_default_timezone_set("Asia/Kolkata");
        $this->load->model('Dashboard_model');
        $this->load->model('Notification_model');
        $this->load->helper('Main_helper');
        $this->load->helper('notification_helper');
        $this->load->model('Common_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
    }
        public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'principal') {
                    $params = json_decode(file_get_contents('php://input'), true);
                    //print_r($params); exit;
                    $role =  $params['role'];
                    if ($role == '') {
                        $visible_staff = 'no';
                    } else {
                        $visible_staff = 'yes';
                    }
                    $ID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    if ($params !== null) {
                        if (empty($params['title']) || empty($params['message']) || empty($params['publish_date'])) {
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
                        } else {
                            $publishDate = $params['publish_date'];
                            $currentDate = date('Y-m-d');
                            if ($publishDate < $currentDate) {
                                http_response_code('200');
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter a right publish date");
                                echo json_encode($arr);
                                exit;
                            }

                            $visible_parent = $params['visible_student'];
                            $title = $params['title'];
                            $message = $params['message'];
                            $student_visible = 'no';

                                if ($visible_parent == "yes") {
                                   // echo 11111; exit;
                                    $student_token = $this->Notification_model->getpushNotificationStudent($branchID);
                                    foreach($student_token as $s_token)
                                    {
                                         pushnotificationCommunication($title, $message, $s_token, 'NoticeBoard', $branchID);
                                    }
                                    $student_visible = 'yes';
                                }
                            
                            $status = false;
                            $notficationData = array(
                                "title" => $title,
                                "message" => $params['message'],
                                "publish_date" => $params['publish_date'],
                                "date" =>$params['date'],
                                "visible_student" => $student_visible,
                                "visible_staff" => $visible_staff,
                                "visible_parent" =>  $params['visible_parent'],
                                "created_by" => $branchID,
                                "created_id" => $ID,
                                "is_active" => "yes"
                            );
                            if ($notificationID = $this->Common_model->data_insert('notices', $notficationData)) {
                                $status = true;
                                if ($visible_staff === "yes") {
                                    foreach ($params['role'] as $value) {
                                        $roledata = array(
                                            'notices_id' => $notificationID,
                                            'role_id' => $value,
                                            'is_active' => 1
                                        );
                                        if ($this->Common_model->data_insert('notification_roles', $roledata)) {
                                            $status = true;
                                        }
                                    }
                                
                                        if (count($params['role']) > 0) {
                                            //echo 22222222;exit;
                                            $staff_token = $this->Notification_model->pushNotificationStaff($branchID, $params['role']);
                                            if (count($staff_token) > 0) {
                                              //  print_r($staff_token);exit;
                                                foreach($staff_token as $f_token)
                                                {
                                                     pushnotificationCommunication($title, $message, $f_token, 'NoticeBoard', $branchID);
                                                }
                                            
                                            }
                                        }
                                        
                                }
                                if ($status) {
                                    http_response_code('200');
                                    $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Notification send successfully");
                                    echo json_encode($arr);
                                    exit;
                                } else {
                                    http_response_code('400');
                                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry please try again");
                                }
                            } else {
                                http_response_code('400');
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry please try again");
                            }
                        }
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
                    }
                } else {
                    http_response_code(401);
                    $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function noticeTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                //$branchID=4;
                $totalRows = $this->Common_model->fetch_all_table_RowCount('notices', array("created_id" => $branchID));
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
                        if ($data = $this->Notification_model->getNoticeTable($staffID, $offset, $perPage)) {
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
}
