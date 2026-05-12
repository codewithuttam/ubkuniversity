<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class Activity extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('CommonModel');
        $this->load->helper('data_fetch_helper');
    }

    public function index()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $page = (int)$this->input->get('page') ?: 1;
            $perPage = (int)$this->input->get('per_page') ?: 10;
            $duration = $this->input->get("duration");
            $arr = withpagination('activity_logs',[], $page, $perPage);
            echo json_encode($arr);
            exit;
            
            // $this->response(200, 'SUCCESS', $arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
