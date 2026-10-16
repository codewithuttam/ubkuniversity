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

class BranchMarksheet extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('SuperAdminModel');
        $this->load->model('CommonModel');
        $this->load->model('AcademyModel');
        $this->load->model('ExamModel');
        $this->load->model('AdminInvoiceModel');
        $this->load->helper('main_helper');
        $this->load->helper('Generate_pdf_helper');
        $this->load->helper('Email_helper');
        $this->load->helper('Number_to_words_helper');
    }
    public function classdropdownlist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $branchID = $this->requestBranchId($this->objOfJwt->DecodeToken($header['Authorization']));
                if ($data = $this->AcademyModel->classdropdownlist($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
                 echo json_encode($arr);
            } catch (Exception $e) {
               $this->response(401, $e->getMessage());
            }
           
        }
    }
    public function examdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $branchID = $this->requestBranchId($this->objOfJwt->DecodeToken($header['Authorization']));
                $exam_menu = $this->ExamModel->getExamdropdownsuperadmin($branchID);
                http_response_code('200');
                echo json_encode($exam_menu);
                exit;
            } catch (Exception $e) {
               $this->response(401, $e->getMessage());
            }

        }
    }

    /**
     * Only a superadmin may pick any branch via ?branchID=; every other
     * login is pinned to the branch in its token.
     */
    private function requestBranchId(array $jwtData): int
    {
        if ($this->objOfJwt->audienceOf($jwtData) === CreatorJwt::AUD_SUPERADMIN) {
            return (int) $this->input->get('branchID');
        }

        return (int) (($jwtData['role'] ?? '') === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
    }
}
