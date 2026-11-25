<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';
class Homeworks extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('HomeworkModel');
        $this->load->model('CommonModel');
        $this->load->model('NotificationModel');
        $this->load->helper('notification_helper');
        $this->load->helper('data_fetch_helper');
    }
    public function addHomework()
    {
        $params   = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $staffID = '';
                $branchID = $jwtData['ID'];
            } else {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
            }
            $active_session = $jwtData['active_session'];
            if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $data = array(
                'title' => $params['title'],
                'class_id' => $params['class_id'],
                'section_id' => $params['section_id'],
                'subject_id' => $params['sub_id'],
                'submit_date' => $params['submission_date'],
                'homework_date' => $params['homew_date'],
                'staff_id' => $staffID,
                'session_id' => $active_session,
                'description' => $params['description'],
                'created_by' => $branchID,
                'create_date' => date('Y-m-d'),
                'document' => $params['file'],
            );
            if ($result = $this->CommonModel->data_insert('homework', $data)) {
                $class_id = $params['class_id'];
                $section_ids = $params['section_id'];
                $title = $params['title'];
                $message = $params['description'];
                $this->load->library('PushNotificationQueue');
                $this->pushnotificationqueue->dispatch(
                    (int) $branchID,
                    (string) $title,
                    (string) $message,
                    'HomeWork',
                    ['type' => 'class_sections', 'class_id' => (int) $class_id, 'section_ids' => [(int) $section_ids]],
                    ['module' => 'homework', 'id' => (int) $result],
                    (string) $jwtData['ID']
                );
                $this->load->library('WhatsAppNotificationQueue');
                $this->whatsappnotificationqueue->dispatch(
                    (int) $branchID,
                    'homework',
                    (string) $title,
                    (string) $message,
                    ['type' => 'class_sections', 'class_id' => (int) $class_id, 'section_ids' => [(int) $section_ids], 'session_id' => (int) $active_session],
                    ['module' => 'homework', 'id' => (int) $result],
                    (string) $jwtData['ID'],
                    $this->whatsappservice->mediaFromUpload('school_' . $branchID . '/student/homework', (string) $params['file'])
                );
                $this->response(200,  HOMWORK_ADDED_SUCCESSFULL, $result,);
            } else {
                $this->response(400,  PLEASE_TRY_AGAIN, []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function updateHomework()
    {
        $params   = $this->validateRequest('POST');
        if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
            $this->response(400, REQUIRED_FIELD);
        }
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['ID'];
            } else {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
            }
            $data = array(
                'title' => $params['title'],
                'class_id' => $params['class_id'],
                'section_id' => $params['section_id'],
                'subject_id' => $params['sub_id'],
                'submit_date' => $params['submission_date'],
                'homework_date' => $params['homew_date'],
                'staff_id' => $staffID,
                'description' => $params['description'],
                'created_by' => $branchID,
                'document' => $params['file'],
            );

            if ($result = $this->CommonModel->data_update('homework', $data, array('id' => $params['id']))) {
                $this->response(200,  DATA_UPDATED_SUCCESSFULL,  $result,);
            } else {
                $this->response(400,  PLEASE_TRY_AGAIN, []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function showHomeWork()
    {
        $params   = $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $id = $params['id'];
            if ($result = $this->CommonModel->fetch_all_table_new('homework', array('id' => $id))) {
                $this->response(200,  HOMWORK_ADDED_SUCCESSFULL,  $result,);
            } else {
                $this->response(400,  PLEASE_TRY_AGAIN, []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function deleteHomework(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($result = $this->CommonModel->data_remove('homework', array('id' => $id))) {
                http_response_code('200');
                $this->response(200,  DELETE_SUCCESSFULL,  $result,);
            } else {
                $this->response(400,  PLEASE_TRY_AGAIN, []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function gethomeworklistByClassSection()
    {
        $this->validateRequest('GET');
        $header = $this->input->request_headers();
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

            $where = [];
            if ($jwtData['role'] == 'school') {
                $staffID = '';
            } else {
                $staffID = $jwtData['ID'];
                $where['staff_id'] = $staffID;
            }
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');

            $arr = withpagination('homework', $where, $page, $perPage);
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function gethomeworklistByClassSectionBranch()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();

            if ($jwtData['role'] == 'school') {
                $staffID = '';
                $branchID = $jwtData['ID'];
            } else {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
            }
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $subject_id = $this->input->get('subject_id');
            $date = $this->input->get('date');

            $totalRows = $this->HomeworkModel->gethomeworklistByClassSectionBranchRow($staffID, $branchID, $class_id, $section_id, $subject_id, $date);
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
                    if ($data = $this->HomeworkModel->gethomeworklistByClassSectionBranch($staffID, $branchID, $class_id, $section_id, $subject_id, $perPage, $offset, $date)) {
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
            return;
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function studentsubmissionList()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $id = $this->input->get('homework_id');
            if ($result = $this->HomeworkModel->getStudentlistWhosubmitted($id)) {
                if (is_array($result) || isset($result)) {
                    foreach ($result as $key => $value) {

                        if ($submittedhomework = $this->HomeworkModel->getStudenthomeworklistWhosubmitted($value['id'])) {
                            $result[$key]["submitted_homework"] = $submittedhomework;
                        } else {
                            $result[$key]["submitted_homework"] = '';
                        }
                    }
                }
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $result, "msg" => "Student List");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function uploadhomework()
    {
        $this->validateRequest('POST');
        $result = array('filename' => '');
        try {
            $jwtData  = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $folderPath = 'school_' . $branchID . '/student/homework';
            $result = $this->imageuploadservice->uploadRequestFile($folderPath);
            if (!empty($result['success'])) {
                $this->response(200, 'photo added successfully', $result['filename']);
            }
            $this->response((int) $result['status_code'], 'Profile picture upload failed: ' . $result['message'], $result['filename']);
        } catch (Exception $e) {
            log_message('error', $e->getMessage());
            $this->response(400, 'Profile picture upload failed: ' . $e->getMessage(), $result['filename']);
        }
    }

    public function givemarkstoHomework()
    {
        $params = $this->validateRequest('POST');
        try {
            $this->getJwtData();
            if (empty($params['id']) || empty($params['remark']) || empty($params['number'])) {
               $this->response(400, REQUIRED_FIELD);
            }
            $data = array(
                'number' => $params['number'],
                'remark' => $params['remark']
            );
            if ($this->CommonModel->data_update('homework_evaluation', $data, array("id" => $params['id']))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => [$data], "msg" => "homework marks added succesfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }

            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
