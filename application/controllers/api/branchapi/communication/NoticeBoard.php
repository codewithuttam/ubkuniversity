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
class NoticeBoard extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('NoticeBoardModel');
        $this->load->helper('notification_helper');
    }
    public function index()
    {
        $params   =  $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            $params['session_id'] = $jwtData['active_session'];
            if (empty($params['message']) || empty($params['title'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            if ($studentData = $this->NoticeBoardModel->sendStudentNotice($params, $branchID, $staffID)) {
                $studentToken = array_column(
                    array_filter($studentData, function ($row) {
                        return isset($row['device_token']) && trim($row['device_token']) !== '';
                    }),
                    'device_token'
                );
                $this->load->library('PushNotificationQueue');
                $this->pushnotificationqueue->dispatch((int) $branchID, 'New Notice', (string) $params['title'], 'Message', ['type' => 'tokens', 'tokens' => $studentToken], ['module' => 'notice_board'], (string) $staffID);
                $this->load->library('WhatsAppNotificationQueue');
                $this->whatsappnotificationqueue->dispatch((int) $branchID, 'notice', (string) $params['title'], (string) $params['message'], ['type' => 'phones', 'phones' => array_column($studentData, 'guardian_phone')], ['module' => 'notice_board'], (string) $staffID);

                $this->response(200, "Notice sent successfully");
            } else {
                $this->response(400, "Notice failed", []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function getNoticeBoardListSchool()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $activeSessionId = $jwtData['active_session'];
            $page = (int)$this->input->get('page') ?: 1;
            $perPage = (int)$this->input->get('per_page') ?: 10;
            $classID = $this->input->get('class') ?: 0;
            $studentID = $this->input->get('student_id') ?: 0;
            $sectionId = $this->input->get('section') ?: 0;
            $duration = $this->input->get('duration') ?: 0;
            $totalRows = $this->NoticeBoardModel->getNoticeBoardListSchool($studentID, $classID, $sectionId, $activeSessionId,$duration, 0,0);
            if (count($totalRows) == 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            $totalPages = ceil(count($totalRows) / $perPage);

            if ($page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->NoticeBoardModel->getNoticeBoardListSchool($studentID, $classID, $sectionId, $activeSessionId,$duration ,$offset, $perPage);
            http_response_code(200);
            echo json_encode([
                'Status' => "Success",
                'data' => $data,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => $totalPages,
                    'total_rows' => count($totalRows)
                ]
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function deleteNotice($id = null)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->getJwtData();
            $activeSessionId = $jwtData['active_session'];
            if (empty($id) || !ctype_digit((string)$id)) {
                $this->response(400, REQUIRED_FIELD);
            }
            if ($this->NoticeBoardModel->deleteNotice((int)$id, $activeSessionId)) {
                $this->response(200, DELETE_SUCCESSFULL);
            } else {
                $this->response(400, "Notice not found");
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
