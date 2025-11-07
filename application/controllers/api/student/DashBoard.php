<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class DashBoard extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
			$this->load->model('StudentApp_model');
			$this->load->model('Common_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }
       public function index()
       {
          //echo 1111; exit;
       }
		public function update_token()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
                try
                {
					$header= $this->input->request_headers();
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);	
					$params   = json_decode(file_get_contents('php://input'), true);
					$studentId = $jwtData['ID'];
                   // print_r($jwtData);
                   // print_r($params);
                  //  exit;
					if($this->StudentApp_model->student_common_update('students',array('device_token'=>$params['device_token']),array('id'=>$studentId)))
                    {
                        http_response_code('200');
                        echo json_encode(array('Status' => "Success"));exit;
                    }else{
                         http_response_code('200');
                        echo json_encode(array('Status' => "Failed "));exit;
                    }
				}
				catch (Exception $e)
				{
					http_response_code('401');
					echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			
			}
		}

		
	}
?>




