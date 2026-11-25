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

class Message extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('NotificationModel');
        $this->load->model('CommonModel');
        $this->load->model('MessageModel');
        $this->load->helper('notification_helper');
    }

    public function index()
    {
        $params   =  $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            if (empty($params['message']) || empty($params['title'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            if ($studentData = $this->MessageModel->sendStudentMessage($params, $branchID, $staffID)) {
                $studentToken = array_column(
                    array_filter($studentData, function ($row) {
                        return isset($row['device_token']) && trim($row['device_token']) !== '';
                    }),
                    'device_token'
                );
                $this->load->library('PushNotificationQueue');
                $this->pushnotificationqueue->dispatch((int) $branchID, (string) $params['title'], (string) $params['message'], 'Message', ['type' => 'tokens', 'tokens' => $studentToken], ['module' => 'teacher_message'], (string) $staffID);
                $this->load->library('WhatsAppNotificationQueue');
                $this->whatsappnotificationqueue->dispatch((int) $branchID, 'message', (string) $params['title'], (string) $params['message'], ['type' => 'phones', 'phones' => array_column($studentData, 'guardian_phone')], ['module' => 'teacher_message'], (string) $staffID);
                $this->response(200, "Notification send successfully");
            } else {
                $this->response(400, "Notification send failed", []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function getmessagelist()
    {

        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $totalRows = $this->NotificationModel->messagetecherApp($staffID, $branchID, $class_id, $section_id);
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
                    if ($data = $this->NotificationModel->messagetecherApp($staffID, $branchID, $class_id, $section_id, $perPage, $offset)) {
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
            echo json_encode($arr);
            exit;
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function getStudentlistwithMessageId()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $id = $this->input->get('id');
            if ($result = $this->NotificationModel->getstudentsfromMessageId($id, $staffID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $result, "msg" => "Here is the student list");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }

        echo json_encode($arr);
    }

    public function studentlistformessage()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $section_id = $this->input->get('section_id');
            $class_id = $this->input->get('class_id');

            $data = array();
            if ($data['student'] = $this->NotificationModel->studentlistwithCount($branchID, $section_id, $class_id)) {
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
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            exit;
        }
        echo json_encode($arr);
    }

    public function getnotificationlist()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $totalRows = $this->NotificationModel->getstaffNotification($branchID, $staffID);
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
                    if ($data = $this->NotificationModel->getstaffNotification($branchID, $staffID, $offset, $perPage)) {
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
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }

        echo json_encode($arr);
        exit;
    }
}
