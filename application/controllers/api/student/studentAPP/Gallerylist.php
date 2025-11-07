<?php 
//application/controllers/JwtToken.php
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Gallerylist extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
			$this->load->model('Gallery_model');
			$this->load->model('Common_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');

        }

		public function galleryCategoryTableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
			if($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$params = json_decode(file_get_contents('php://input'), true);
				$header= $this->input->request_headers();
				try
				{	
					$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
					
						$student_id =$jwtData['ID'];
						$branchID= $jwtData['branchID'];
						if($data = $this->Common_model->fetch_all_table_new('gallery_category',array("fk_branchID" => $branchID)))
						{
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
							);
						} else {
							http_response_code('200');
							$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
						}
					
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
                    exit;
                }
                echo json_encode($arr);
            }
        }
		public function galleryTableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
			if($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$params = json_decode(file_get_contents('php://input'), true);
				$header= $this->input->request_headers();
				try
				{	
					   $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
						$student_id =$jwtData['ID'];
						$branchID= $jwtData['branchID'];
						$catID = $this->input->get('cat_id');
						if($data = $this->Common_model->fetch_all_table_new('gallery',array("fk_branchID" => $branchID,"gal_cat_id" => $catID)))
						{
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
							);
						} else {
							http_response_code('404');
							$arr = array('Status' => "Success",'data' => [],'msg' => "No data found.");
						}
					
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
                    exit;
                }
                echo json_encode($arr);
            }
        }
	}
?>
