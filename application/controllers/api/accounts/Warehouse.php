<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
  Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
  © CODE COPY RIGHT: UBK INFOTCH PVT LTD
  ® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Warehouse extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('Store_model');
			$this->load->model('Common_model');
			$this->load->helper('main_helper');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
		}

        public function index()
        {
            
        }
        public function add()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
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
                    $addWareHouse= array(
                        'title'=>$this->input->post('title'),
                        'description'=>$this->input->post('description'),
                        'fk_branchID '=>$branchID,
                    );
                    if($this->Common_model->data_insert('warehouse',$addWareHouse))
                    {
                        	http_response_code('200');
							$arr = array('Status' => "Success",'data' => [$addWareHouse],"msg" => "Warehouse Added");
                    }else{      
                            http_response_code('400');
							$arr = array('Status' => "Failed",'data' => []);         
                    }
                    echo json_encode($arr); exit;



                 } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
                exit;
            }

            }

        }
        public function list()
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
					$totalRows = $this->Common_model->getTotalRows("warehouse", $branchID);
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

							if ($data = $this->Common_model->fetchfrontofficetable('warehouse', $branchID, $offset, $perPage)) {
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
        public function edit()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header = $this->input->request_headers();
				$params   = $this->input->post();
				$id = $this->input->post('id');
				if (empty($params['title'])&& empty($params['id'])) {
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
                            'title'=>$this->input->post('title'),
                            'description'=>$this->input->post('description'),
						);
						if ($data = $this->Common_model->data_update('warehouse', $set_array, array('id' => $id))) {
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
        public function fetchbyid()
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
					if ($data = $this->Common_model->fetch_all_table_new('warehouse',array('id'=>$id,'fk_branchID'=>$branchID))) {
						http_response_code('200');
						echo json_encode($data);exit;
					} else {
                        http_response_code('400');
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
        public function remove($id)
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
					if ($data = $this->Common_model->data_remove('warehouse', array('id' => $id,'fk_branchID'=>$branchID))) {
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
        
    }
    ?>