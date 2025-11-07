<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Category extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Store_model');
			$this->load->model('Common_model');
			$this->load->helper('main_helper');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
		}

		public function addcategory()
		{

			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$params   = $this->input->post();

				if (empty($params['name'])) {
					$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
				} else {
					try {
						$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
						if($jwtData['role'] == 'school')
						{
							$staffID = '';
							$branchID = $jwtData['ID'];
						}else{
							$staffID = $jwtData['ID'];
							$branchID = $jwtData['branchID'];
						}
						$insert_array = array(
							'name' => $params['name'],
							// 'img' => $params['img'],
							'description' => $params['description'],
							'fk_branchID' => $branchID
						);
						if ($data = $this->Common_model->data_insert('storecategory',$insert_array)) {
							$insert_array['id'] = $data;
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Category added Successfully");
						} else {
							http_response_code('500');
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					} catch (Exception $e) {
						http_response_code('401');
						echo json_encode(array("status" => false, "message" => $e->getMessage()));
						exit;
					}
				}
				echo json_encode($arr);
			}
		}



		public function editcategory()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$params   = $this->input->post();
				if (empty($params['name'])) {
					$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
				} else {
					try {
						$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
						if($jwtData['role'] == 'school')
						{
							$staffID = '';
							$branchID = $jwtData['ID'];
						}else{
							$staffID = $jwtData['ID'];
							$branchID = $jwtData['branchID'];
						}
						$set_array = array(
							'name' => $params['name'],
							'description' => $params['description'],
							// 'img' => $params['image']
						);
						if ($data = $this->Common_model->data_update('storecategory', $set_array, array('id' => $params['id']))) {
							//$set_array['id'] = $id;
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => [$set_array], "msg" => "Category type updated Successfully");
						} else {
							http_response_code('400');
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					} catch (Exception $e) {
						http_response_code('401');
						echo json_encode(array("status" => false, "message" => $e->getMessage()));
						exit;
					}
				}
				echo json_encode($arr);
			}
		}



		public function removecategory($id)
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'DELETE') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}

					if ($data = $this->Common_model->data_remove('storecategory', array('id' => $id))) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $data, "msg" => "Category removed Successfully");
					} else {
						http_response_code('500');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
	
				echo json_encode($arr);
			}
		}

		public function categoryDropdown()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					if ($data = $this->Common_model->getdropdown('storecategory', $branchID,'id','name')) {
						http_response_code('200');
						echo  json_encode($data);exit;
					} else {
						$arr = array();
					}
				} catch (Exception $e) {
					http_response_code(400);
					//echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}
		public function subcategoryDropdown()
		{
			//echo 111;
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$category_id= $this->input->get('category_id');
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					//$branchID=36;
					if ($data = $this->Common_model->commonDropdown('storesubcategory',array('category_id'=>$category_id,'fk_branchID'=>$branchID),'id  as value,name as label ')) {
						http_response_code('200');
						echo  json_encode($data);exit;
					} else {
						$arr = array();
					}
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}

		public function fetchcategorybyid()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$id = $this->input->get('id');
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					if ($data = $this->Common_model->fetch_all_table_new('storecategory',array('id'=>$id,'fk_branchID'=>$branchID))) {
						http_response_code('200');
						echo json_encode($data);exit;
					} else {

						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					}
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}


		public function fetchcategorytable()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$totalRows = $this->Common_model->getTotalRows("storecategory", $branchID);
					//echo $totalRows; die;
					if ($totalRows == 0) {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					} else {
						if($totalRows > $perPage ){
							$totalPages = ceil($totalRows / $perPage);
						}else{
							$totalPages =1;
						}
						if ($page <= 0 || $page > $totalPages) {
							$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
						} else {
							$offset = ($page - 1) * $perPage;
							$header = $this->input->request_headers();

							if ($data = $this->Common_model->fetchfrontofficetable('storecategory', $branchID, $offset, $perPage)) {
								http_response_code('200');
								$arr = array(
									'Status' => "Success",
									'data' => $data,
									'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
								);
							} else {
								$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
							}
						}
					}
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}

		public function addsubcategory()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$params   = $this->input->post();
				if (empty($params['name'])) {
					$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
				} else {
					try {
						$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
						if($jwtData['role'] == 'school')
						{
							$staffID = '';
							$branchID = $jwtData['ID'];
						}else{
							$staffID = $jwtData['ID'];
							$branchID = $jwtData['branchID'];
						}
						$insert_array = array(
							'category_id' => $params['category_id'],
							'name' => $params['name'],
							'description' => $params['description'],
							'img' => $params['img'],
							'status' => $params['status'],
							'fk_branchID' => $branchID
						);
						if ($data = $this->Common_model->data_insert('storesubcategory', $insert_array)) {
							$insert_array['id'] = $data;
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Sub category added Successfully");
						} else {
							http_response_code('500');
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					
					} catch (Exception $e) {
						http_response_code('401');
						echo json_encode(array("status" => false, "message" => $e->getMessage()));
						exit;
					}
				}
				echo json_encode($arr);
			}
		}


		public function editsubcategory()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$params   = $this->input->post();
				$id = $params['id'];
				if (empty($params['name'])) {
					$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
				} else {
					try {
						$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
						if($jwtData['role'] == 'school')
						{
							$staffID = '';
							$branchID = $jwtData['ID'];
						}else{
							$staffID = $jwtData['ID'];
							$branchID = $jwtData['branchID'];
						}
						$set_array = array(
							'category_id' => $params['category_id'],
							'name' => $params['name'],
							'description' => $params['description'],
							'img' => $params['img'],
						);
						if ($data = $this->Common_model->data_update('storesubcategory', $set_array, array('id' => $id))) {
							//$set_array['id'] = $id;
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => [$set_array], "msg" => "Sub category type updated Successfully");
						} else {
							http_response_code('500');
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					} catch (Exception $e) {
						http_response_code('401');
						echo json_encode(array("status" => false, "message" => $e->getMessage()));
						exit;
					}
				}
				echo json_encode($arr);
			}
		}
		public function removesubcategory($id)
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'DELETE') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					if ($data = $this->Common_model->data_remove('storesubcategory', array('id' => $id))) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $data, "msg" => "Sub category removed Successfully");
					} else {
						http_response_code('500');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
				echo json_encode($arr);
			}
		}

		public function fetchallsubcategory()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					if ($data = $this->Common_model->getdropdown('storesubcategory', $branchID,'id','name')) {
						http_response_code('200');
						$arr = array(
							'Status' => "Success",
							'data' => $data,
						);
					} else {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					}
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}

		public function fetchsubcategorybyid()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$id = $this->input->get('id');
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					if ($data = $this->Common_model->showalldata('storesubcategory',$id,$branchID)) {
						http_response_code('200');
						$arr = array(
							'Status' => "Success",
							'data' => $data,
						);
					} else {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					}
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}


		public function fetchsubcategorytable()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$totalRows = $this->Common_model->getTotalRows("storesubcategory", $branchID);
					//echo $totalRows; die;
					if ($totalRows == 0) {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					} else {
						if($totalRows > $perPage ){
							$totalPages = ceil($totalRows / $perPage);
						}else{
							$totalPages =1;
						}
						if ($page <= 0 || $page > $totalPages) {
							$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
						} else {
							$offset = ($page - 1) * $perPage;
							$header = $this->input->request_headers();

							if ($data = $this->Common_model->fetchfrontofficetable('storesubcategory', $branchID, $offset, $perPage)) {
								http_response_code('200');
								$arr = array(
									'Status' => "Success",
									'data' => $data,
									'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
								);
							} else {
								$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
							}
						}
					}
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}

		public function addunit()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$params   = $this->input->post();
				if (empty($params['name'])) {
					$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
				} else {
					try {
						$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
						if($jwtData['role'] == 'school')
						{
							$staffID = '';
							$branchID = $jwtData['ID'];
						}else{
							$staffID = $jwtData['ID'];
							$branchID = $jwtData['branchID'];
						}
						$insert_array = array(
							'name' => $params['name'],
							'description' => $params['description'],
							'fk_branchID' => $branchID
						);
						if ($data = $this->Common_model->data_insert('unit', $insert_array)) {
							$insert_array['id'] = $data;
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Unit added Successfully");
						} else {
							http_response_code('500');
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					} catch (Exception $e) {
						http_response_code('401');
						echo json_encode(array("status" => false, "message" => $e->getMessage()));
						exit;
					}
				}
				echo json_encode($arr);
			}
		}
	
		public function editunit()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$params = $this->input->post();
				$id = $params['id'];
				if (empty($params['name'])) {
					$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
				} else {
					try {
						$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
						if($jwtData['role'] == 'school')
						{
							$staffID = '';
							$branchID = $jwtData['ID'];
						}else{
							$staffID = $jwtData['ID'];
							$branchID = $jwtData['branchID'];
						}
						$set_array = array(
							'name' => $params['name'],
							'description' => $params['description'],
						);
						if ($data = $this->Common_model->data_update('unit', $set_array, array('id' => $id))) {
							$insert_array['id'] = $id;
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => $set_array, "msg" => "Unit updated Successfully");
						} else {
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					} catch (Exception $e) {
						http_response_code('401');
						echo json_encode(array("status" => false, "message" => $e->getMessage()));
						exit;
					}
				}
				echo json_encode($arr);
			}
		}
	
		public function removeunit($id)
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'DELETE') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if ($data = $this->Common_model->data_remove('unit', array('id' => $id))) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $data, "msg" => "Unit removed Successfully");
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
				echo json_encode($arr);
			}
		}
	
		public function unitDropdown()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					//$branchID = 1;
					if ($data = $this->Common_model->getdropdown('unit', $branchID,'id','name')) {
						http_response_code('200');
						 echo json_encode($data);exit;
					} else {
						http_response_code('400');
						$arr = array();
					}
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}
	
		public function fetchunitbyid()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$id = $this->input->get('id');
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					if ($data = $this->Common_model->showalldata('unit', $id, $branchID)) {
						http_response_code('200');
						$arr = $data;
					} else {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					}
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
				echo json_encode($arr);
			}
		}
	
	
		public function fetchunit()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$header = $this->input->request_headers();
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if($jwtData['role'] == 'school')
					{
						$staffID = '';
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$totalRows = $this->Common_model->getTotalRows("unit", $branchID);
					if ($totalRows == 0) {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					} else {
						if($totalRows > $perPage ){
							$totalPages = ceil($totalRows / $perPage);
						}else{
							$totalPages =1;
						}
						if ($page <= 0 || $page > $totalPages) {
							$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
						} else {
							$offset = ($page - 1) * $perPage;
							if ($data = $this->Common_model->fetchfrontofficetable('unit', $branchID, $offset, $perPage)) {
								http_response_code('200');
								$arr = array(
									'Status' => "Success",
									'data' => $data,
									'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
								);
							} else {
								$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
							}
						}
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
