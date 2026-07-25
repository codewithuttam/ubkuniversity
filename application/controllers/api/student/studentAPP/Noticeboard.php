<?php
class Noticeboard extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('NotificationModel');
        $this->load->model('MessageModel');
        $this->load->model('NoticeBoardModel');
    }

    public function index()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $studentID = $jwtData['ID'];
            $activeSessionId = $jwtData['active_session'];
            $page = (int)$this->input->get('page') ?: 1;
            $perPage = (int)$this->input->get('per_page') ?: 10;
            $totalRows = $this->NoticeBoardModel->getStudentNotice($studentID, $activeSessionId,0,0);
            if (count($totalRows) == 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            $totalPages = ceil(count($totalRows) / $perPage);
            
            if ($page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->NoticeBoardModel->getStudentNotice($studentID, $activeSessionId, $offset, $perPage);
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
    public function messageList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $studentID = $jwtData['ID'];
            $activeSessionId = $jwtData['active_session'];
            $page = (int)$this->input->get('page') ?: 1;
            $perPage = (int)$this->input->get('per_page') ?: 10;
            $totalRows = $this->MessageModel->getStudentMessage($studentID, $activeSessionId,0,0);
            if (count($totalRows) == 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            $totalPages = ceil(count($totalRows) / $perPage);
            
            if ($page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->MessageModel->getStudentMessage($studentID, $activeSessionId, $offset, $perPage);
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
}
