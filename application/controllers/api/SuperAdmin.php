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

class SuperAdmin extends MY_Controller
{
    protected CreatorJwt $objOfJwt;
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('SuperAdminModel');
        $this->load->model('CommonModel');
        $this->load->model('BranchModel');
        $this->load->model('AdminInvoiceModel');
        $this->load->helper('main_helper');
        $this->load->helper('Generate_pdf_helper');
        $this->load->helper('Email_helper');
        $this->load->helper('Number_to_words_helper');
        $this->load->library('ImageUploadService');
    }
    public function uploadFile()
    {
      $params = $this->validateRequest('POST');
        $result = array('filename' => '');
        try {
            $jwtData  = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $file_path = $params['filepath'];
            $folderPath = 'school_' . $branchID . '/' . $file_path;
            $result = $this->imageuploadservice->uploadRequestFile($folderPath);
            if (!empty($result['success'])) {
                $this->response(200, 'profile photo', $result['filename']);
            }
            $this->response((int) $result['status_code'], 'Profile picture upload failed: ' . $result['message'], $result['filename']);
        } catch (Exception $e) {
            log_message('error', $e->getMessage());
            $this->response(400, 'Profile picture upload failed: ' . $e->getMessage(), $result['filename']);
        }
    }
    public function states()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if (in_array($this->objOfJwt->audienceOf($jwtData), array(CreatorJwt::AUD_SUPERADMIN, CreatorJwt::AUD_ADMIN, CreatorJwt::AUD_STAFF), true)) {
                    if ($states = $this->SuperAdminModel->fetch_all_as('states', 'id as value, name as label, country_id')) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $states);
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => []);
                    }
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Unauthorized", "data" => []);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
