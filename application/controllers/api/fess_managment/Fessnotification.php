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
class Fessnotification extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('FeesCollectionModel');
        $this->load->model('AcademyModel');
        $this->load->model('NotificationModel');
        $this->load->model('BranchModel');
        $this->load->model('CommonModel');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
        $this->load->helper('notification_helper');
    }
    /*----------------------------------------DO NOT TOUCH TESTED OKAY-------------------------------------------------------*/

}

