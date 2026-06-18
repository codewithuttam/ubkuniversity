<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class Notificationlist extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StudentModel');
        $this->load->model('NotificationModel');
    }

    public function index()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'student') {
                $studentID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $totalRows = $this->NotificationModel->getstudentNotification($branchID, $studentID);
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
                        if ($data = $this->NotificationModel->getstudentNotification($branchID, $studentID, $offset, $perPage)) {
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
            } else {
                http_response_code('401');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => 'Try To unauthorized Access');
                echo json_encode($arr);
                return;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }

        echo json_encode($arr);
        return;
    }
}
