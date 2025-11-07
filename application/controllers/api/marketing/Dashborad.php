<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class DashBoard extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
			$this->load->model('Marketing_model');
			$this->load->model('Common_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }
       public function index()
       {
          echo 1111; exit;
       }
    }