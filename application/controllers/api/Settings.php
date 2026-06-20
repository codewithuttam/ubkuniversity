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

class Settings extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('SettingsModel');
    }
    public function getTargetExamList()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->SettingsModel->fetch_all_table_new('target_exam', array('branch_id' => $branchID))) {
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
    public function update_settings()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $params   = json_decode(file_get_contents('php://input'), true);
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
            if ($this->SettingsModel->update_settings($settings_data, $branch_id)) {
                http_response_code('200');
                echo json_encode(array("status" => 'success', "message" => 'General Settings Updated'));
            } else {
                http_response_code('200');
                echo json_encode(array("status" => 'success', "message" => 'Ohh Someting went Wrong Please Try Again'));
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }

    public function updateSalaryPeriod()
    {
        $this->validateRequest('POST');
        try {
            $jwtData =  $this->getJwtData();
            $params = $this->input->post();
            $branchID = $jwtData['branchID'];
            $settings_data = array(
                'salary_period' => $params['salary_period'],
            );
            if ($this->SettingsModel->update_settings($settings_data, $branchID)) {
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
