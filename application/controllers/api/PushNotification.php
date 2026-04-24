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
    class PushNotification extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Attendace_model');
            $this->load->model('Student_model');
            $this->load->model('Common_model');
            $this->load->model('Staff_model');
            $this->load->helper('Main_helper');
        }
    }
