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

class Notes extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('HomeworkModel');
        $this->load->model('CommonModel');
        $this->load->model('NotificationModel');
        $this->load->helper('notification_helper');
        $this->load->library('ImageUploadService');
    }


    public function addNotes()
    {
        $this->validateRequest('POST');
        try {
            $params   = json_decode(file_get_contents('php://input'), true);
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['ID'];
            } else {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
            }
            $active_session = $jwtData['active_session'];
            if (empty($params['class_id']) || empty($params['file']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['title'])) {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                $data = array(
                    'title' => $params['title'],
                    'file' => $params['file'],
                    'class_id' => $params['class_id'],
                    'section_id' => $params['section_id'],
                    'session_id' => $active_session,
                    'sub_id' => $params['sub_id'],
                    'remark' => $params['remark'],
                    'status' => $params['status'],
                    'fk_staffID' => $staffID,
                    'fk_branchID' => $branchID,
                );
                $student_notify = [];
                if ($result = $this->CommonModel->data_insert('notes', $data)) {
                    $title = 'New Note Arrived!';
                    $message =  $params['title'];
                    $this->load->library('PushNotificationQueue');
                    $dispatch = $this->pushnotificationqueue->dispatch((int) $branchID, $title, (string) $message, 'Download', ['type' => 'branch_students'], ['module' => 'notes', 'id' => (int) $result], (string) $staffID);
                    $student_notify = $this->pushnotificationqueue->rejectedTokens($dispatch);
                    $this->load->library('WhatsAppNotificationQueue');
                    $this->whatsappnotificationqueue->dispatch(
                        (int) $branchID,
                        'notes',
                        $title,
                        (string) $message,
                        ['type' => 'branch_students'],
                        ['module' => 'notes', 'id' => (int) $result],
                        (string) $staffID,
                        $this->whatsappservice->mediaFromUpload('school_' . $branchID . '/student/note', (string) $params['file'])
                    );
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $result, "msg" => "Notes added Successfully", "student_notify" => $student_notify);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function updateNote()
    {

       $params = $this->validateRequest('POST');
        try {
            $this->getJwtData();
            if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['title'])) {
                $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                $data = array(
                    'title' => $params['title'],
                    'file' => $params['file'],
                    'class_id' => $params['class_id'],
                    'section_id' => $params['section_id'],
                    'sub_id' => $params['sub_id'],
                    'remark' => $params['remark'],
                    'status' => $params['status'],
                );
                if ($result = $this->CommonModel->data_update('notes', $data, array('id' => $params['id']))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $result, "msg" => "Notes updated Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
        echo json_encode($arr);
    }

    public function getNotedatabyID()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();

            $id = $this->input->get('id');
            if ($result = $this->CommonModel->fetch_all_table_new('notes', array('id' => $id))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $result, "msg" => $this->institutionWord('homework') . " added Successfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }

        echo json_encode($arr);
    }
    public function deleteNotes($id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($result = $this->CommonModel->data_remove('notes', array('id' => $id))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $result, "msg" => "Notes Deleted Successfully");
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

    public function getnotelistByClassSection()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            $active_session = $jwtData['active_session'];
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $subject_id = $this->input->get('subject_id');
            $totalRows = $this->HomeworkModel->fetchnoteRows($staffID, $branchID, $class_id, $section_id, $subject_id, $active_session);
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
                    if ($data = $this->HomeworkModel->fetchnoteablecountforstaff($staffID, $branchID, $class_id, $section_id, $subject_id, $perPage, $offset, $active_session)) {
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
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    public function uploadnotes()
    {
        $this->validateRequest('POST');
        $result = array('filename' => '');
        try {
            $jwtData  = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $folderPath = 'school_' . $branchID . '/student/note';
            $result = $this->imageuploadservice->uploadRequestFile($folderPath);
            if (!empty($result['success'])) {
                $this->response(200, 'profile photo', $result['filename']);
            }
            $this->response((int) $result['status_code'], 'Profile picture upload failed: ' . $result['message'], $result['filename']);
        } catch (Exception $e) {
            $this->response(400, 'Profile picture upload failed: ' . $e->getMessage(), $result['filename']);
        }
    }
}
