<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';
class Ebooklist extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Student_model');
        $this->load->model('Common_model');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
    }

    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $studentID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $page = $this->input->get('page');
                    $perPage = $this->input->get('per_page');
                    $totalRows = $this->Student_model->getstudentEbooklist($branchID, $studentID);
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
                            if ($data = $this->Student_model->getstudentEbooklist($branchID, $studentID, $offset, $perPage)) {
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
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
        exit;
    }

    public function getNotebookList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $studentID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $page = $this->input->get('page');
                    $perPage = $this->input->get('per_page');
                    $totalRows = $this->Student_model->getNoteBookListRows($branchID, $studentID);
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
                            if ($data = $this->Student_model->getNotebookList($branchID, $studentID, $offset, $perPage)) {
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
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
        exit;
    }
}
