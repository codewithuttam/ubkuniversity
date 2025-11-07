<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';

class Settings extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Settings_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
    public function index()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            http_response_code('400');
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function getTargetExamList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            http_response_code('400');
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                if ($data = $this->common_model->fetch_all_table_new('aget_exam', array('branch_id' => $branchID))) {
                    http_response_code('200');
                    echo json_encode(array("status" => 'success', "data" => $data));
                    exit;
                } else {
                    http_response_code('200');
                    echo json_encode(array("status" => 'failed', "data" => [], 'msg' => 'No data Found'));
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function update_settings()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = json_decode(file_get_contents('php://input'), true);
                // $params   = $_POST;
                $branch_id = $params['fk_branchId'];
                $settings_data = array(
                    'theme_primary' => $params['theme_primary'],
                    'theme_secondary' => $params['theme_secondary'],
                    'logo' => $params['logo'],
                    'country_code' => $params['country_code'],
                    'session_id' => $params['session_id'],
                    'time_zone' => $params['time_zone'],
                    'currency' => $params['currency'],
                );
                if ($this->Settings_model->update_settings($settings_data, $branch_id)) {
                    http_response_code('200');
                    echo json_encode(array("status" => 'success', "message" => 'General Settings Updated'));
                } else {
                    http_response_code('200');
                    echo json_encode(array("status" => 'success', "message" => 'Ohh Someting went Wrong Please Try Again'));
                }
                // print_r($settings_data);exit;
                //}
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function updateSalaryPeriod()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            http_response_code('400');
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            try {
                $header = $this->input->request_headers();
                $params = $this->input->post();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                $settings_data = array(
                    'salary_period' => $params['salary_period'],
                );
                if ($this->Settings_model->update_settings($settings_data, $branchID)) {
                    http_response_code('200');
                    echo json_encode(array("status" => 'success', "data" => $settings_data));
                    exit;
                } else {
                    http_response_code('200');
                    echo json_encode(array("status" => 'failed', "data" => [], 'msg' => 'Something went wrong!'));
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
