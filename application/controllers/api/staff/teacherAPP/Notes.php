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
                    'session_id'=>$active_session,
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
                    $student_token = $this->NotificationModel->getpushNotificationStudent($branchID);
                    $student_notify = pushnotificationCommunicationNew($title, $message, $student_token, 'Download', $branchID);
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $result, "msg" => "Notes added Successfully", "student_notify" => $student_notify);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }

    public function updateNote()
    {

        $this->validateRequest('POST');
        try {
             $this->getJwtData();
            $params   = json_decode(file_get_contents('php://input'), true);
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
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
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
                $arr = array('Status' => "Success", 'data' => $result, "msg" => "Homework added Successfully");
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
                $totalRows = $this->HomeworkModel->fetchnoteRows($staffID, $branchID, $class_id, $section_id, $subject_id, $active_session );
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
            if ($_FILES['file']['name'] != '') {
                if (!is_dir('uploads/student/note/')) {
                    mkdir('uploads/student/note/', 0777);
                }
                $time = time();
                $config['upload_path'] = 'uploads/student/note/';
                $config['file_name'] = $time . str_replace(' ', '_', $_FILES['file']['name']);
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf|DOC';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = true;
                $config['encrypt_name'] = false;
                $config['remove_spaces'] = false;
                $this->load->library('upload', $config);
                if (!is_dir($config['upload_path'])) {
                    mkdir($config['upload_path'], 0777);
                }
                if (!$this->upload->do_upload('file')) {
                    die('error');
                } else {
                    $this->upload->initialize($config);
                    $source_image = realpath('uploads/student/note/' . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = true;
                    $config['maintain_ratio']  = false;
                    $config['new_image']       = 'uploads/student/note/' . $uploadfile;
                    $config['thumb_marker']    = '';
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
