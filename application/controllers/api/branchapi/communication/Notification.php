<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

require_once APPPATH . '/libraries/CreatorJwt.php';
class Notification extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Notification_model');
        $this->load->model('Common_model');
        $this->load->helper('notification_helper');
    }

    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->input->post();
            $role =  $this->input->post('role');

            if ($role == '') {
                $visible_staff = 'no';
            } else {
                $visible_staff = 'yes';
            }
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $ID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $ID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $student_notify = [];
                $staff_notify = [];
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

                        $visible_parent = $this->input->post('visible_parent');
                        $title = $this->input->post('title');
                        $message = $this->input->post('message');
                        $student_visible = 'no';
                        if ($publishDate == $currentDate) {
                            if ($visible_parent == "yes") {
                                $student_token = $this->Notification_model->getpushNotificationStudent($branchID);
                                $student_notify = pushnotificationCommunicationNew($title, $message, $student_token, 'NoticeBoard', $branchID);
                                $student_visible = 'yes';
                            }
                        }
                        $status = false;
                        $notficationData = array(
                            "title" => $title,
                            "message" => $this->input->post('message'),
                            "publish_date" => $this->input->post('publish_date'),
                            "date" => $this->input->post('date'),
                            "visible_student" => $student_visible,
                            "visible_staff" => $visible_staff,
                            "visible_parent" =>  $this->input->post('visible_parent'),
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
                                if ($publishDate == $currentDate) {
                                    if (count($params['role']) > 0) {
                                        $staff_token = $this->Notification_model->pushNotificationStaff($branchID, $params['role']);
                                        if (count($staff_token) > 0) {
                                            $staff_notify = pushnotificationCommunicationNew($title, $message, $staff_token, 'NoticeBoard', $branchID);
                                        }
                                    }
                                }
                            }
                            if ($status) {
                                http_response_code('200');
                                $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Notification send successfully", 'staff_notify' => $staff_notify, 'student_notify' => $student_notify);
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
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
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
                        if ($data = $this->Notification_model->getNoticeTable($branchID, $offset, $perPage)) {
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

    public function addMeeting()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params   = $this->input->post();
            if (empty($params['class_id']) || empty($params['section_id']) || empty($params['title']) || empty($params['start_time']) || empty($params['date'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "please enter all required field");
                echo json_encode($arr);
                exit;
            } else {
                try {
                    $header = $this->input->request_headers();

                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'class_id' => $params['class_id'],
                        'section_id' => $params['section_id'],
                        'title' => $params['title'],
                        'description' => $params['description'],
                        'date' => $params['date'],
                        'start_time' => $params['start_time'],
                        'end_time' => $params['end_time'],
                        'created_by' => $branchID
                    );
                    if ($data = $this->Common_model->data_insert('meetings', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Meeting Schedule Added Successfully");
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

    public function editMeeting()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();

            if (empty($params['class_id']) || empty($params['section_id']) || empty($params['title']) || empty($params['start_time']) || empty($params['date'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please enter all required field");
            } else {
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $insert_array = array(
                        'class_id' => $params['class_id'],
                        'section_id' => $params['section_id'],
                        'title' => $params['title'],
                        'description' => $params['description'],
                        'date' => $params['date'],
                        'start_time' => $params['start_time'],
                        'end_time' => $params['end_time']
                    );
                    if ($this->Common_model->data_update('meetings', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Meeting Schedule updated Successfully");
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

    public function getMeetingDataById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->getdatabyID('meetings', array('id' => $id))) {
                    http_response_code('200');
                    echo json_encode($data);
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

    public function meetingTable()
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
                $totalRows = $this->Common_model->fetch_all_table_RowCount('meetings', array("created_by" => $branchID));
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
                        if ($data = $this->Notification_model->getMeetingTable($branchID, $offset, $perPage)) {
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

    public function deleteMeeting($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('meetings', array("id" => $id))) {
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

    public function addMeetingAttendanceView()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $meeting_id   = $this->input->get('meeting_id');
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($data['meeting_data'] = $this->Common_model->getdatabyID('meetings', array('id' => $meeting_id))) {
                    http_response_code('200');
                    echo json_encode($data);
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
}
