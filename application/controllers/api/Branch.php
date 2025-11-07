<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class Branch extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		$this->load->model('Branch_model');
		$this->load->model('SuperAdmin_model');
		$this->load->model('Admin_model');
		$this->load->model('Academy_model');
		$this->load->model('Frontoffice_model');
		$this->load->model('Menu_model');
		$this->load->model('Common_model');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
	}
	public function BranchLogin()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$email = $params['email'];
			$password = $params['password'];
			if (empty($email)) {
				$arr = array('status' => 400, 'message' => 'please enter email');
			} elseif (empty($password)) {
				$arr = array('status' => 400, 'message' => 'please enter password');
			} else {

				if ($data = $this->Branch_model->BranchLogin($email)) {
					$storedHashedPassword = $data[0]['password'];
					$branchID = $data[0]['branch_id'];
					$receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
					$getadminData = $this->Branch_model->getAdminId($branchID);
					//$data[0]['admin_id'] = $getadminData[0]['fk_admin_id'];
					$data[0]['admin_type'] = $getadminData[0]['admin_type'];
					$data[0]['admin_id'] = $getadminData[0]['fk_admin_id'];
					if (password_verify($password, $storedHashedPassword)) {
						$genral_settings = $this->Branch_model->genral_settings($branchID);
						@$board_name = $this->Common_model->fetch_all_table_new('affliated_boards', array('id' => $genral_settings[0]['affliated_board_id']));
						$genral_settings[0]['board_name'] = @$board_name[0]['name'];
						$active_sessionData = $this->Branch_model->active_session($branchID);
						$academy_session = $this->Branch_model->active_academy_session($branchID);
						if ($data[0]['type_branch'] == 'single_branch') {
							$ID = $branchID;
							$roll = 'school';
						} else {
							$ID = $data[0]['ID'];
							$roll = 'staff';
						}
						$tokenData['ID'] = $ID;
						$tokenData['branchID'] = $branchID;
						$tokenData['session'] = $branchID;
						$tokenData['uniqueId'] = $email;
						$tokenData['role'] = $roll;
						$tokenData['active_session'] = @$active_sessionData[0]['session_id'];
						$tokenData['timeStamp'] = Date('Y-m-d h:i:s');

						$jwtToken = $this->objOfJwt->GenerateToken($tokenData);
						if ($data[0]['type_branch'] == 'single_branch') {
							$menu_data =  $this->Menu_model->getMenuList($branchID);
							foreach ($menu_data as $menu_key => $menu) {
								if ($sub_menu_data = $this->Menu_model->getSubmenulist($menu['menu_id'])) {
									$menu_data[$menu_key]['sub_menu'] = $sub_menu_data;
								}
							}
						} else {
							if ($menu_data = $this->Menu_model->getAdminPermissionMenu($getadminData[0]['fk_admin_id'], $data[0]['type_branch'])) {
								foreach ($menu_data as $menu_key => $menu) {
									if ($submenu_data = $this->Admin_model->getSubmenubyMenuidExistingBranch($getadminData[0]['fk_admin_id'], $menu['menu_id'], $data[0]['type_branch'])) {
										$menu_data[$menu_key]["sub_menu"] = $submenu_data;
									}
								};
							}
						}
						$arr = array(
							'Status' => "Success",
							'data' => $data,
							'authToken' => $jwtToken,
							'menu_permission' => $menu_data,
							'genrall_settings' => $genral_settings,
							'receipt_info' => $receipt_info,
							'academy_session' => $academy_session,
							"msg" => "Login Successful"
						);
					} else {

						$arr = array(
							'Status' => "Failed",
							'data' => [],
							"msg" => "Incorrect password"
						);
					}
				} else {
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						"msg" => "User not found"
					);
				}
			}
			echo json_encode($arr);
		}
	}
	public function add_branch()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = $this->input->post();
			//$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			//echo json_encode($params);exit;
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$id = $jwtData['ID'];
				if (!empty($params)) {
					$new_password2 = password_hash($params['password'], PASSWORD_DEFAULT);
					if (empty($params['email'])) {
						$arr = array('status' => 400, 'message' => 'please enter email');
					} elseif (empty($params['password'])) {
						$arr = array('status' => 400, 'message' => 'please enter password');
					} elseif (empty($params['school_name']) || empty($params['contactPersonName']) || empty($params['contact']) || empty($params['location'])) {
						$arr = array('status' => 400, 'message' => 'please all required field');
					} else {
						$branchDetails = array(
							'branch_name' => $params['school_name'],
							'email' => $params['email'],
							'password' => $new_password2,
							'location_name' => $params['location'],
							'conatct_person' => $params['contactPersonName'],
							'conatct_number' => $params['contact'],
							'branch_logo' => $params['file'],
							'status' => 'Active',
							'type_branch' => 'single_branch',
							//'main_branch'=> '0',
							'fk_admin_id' => $id,
						);
						//print_r($branchDetails);exit;
						$status = false;
						if ($branch_id = $this->Branch_model->addbranch($branchDetails)) {
							$general_settings = array(
								'fk_branchId' => $branch_id,
								'currency' => 'INR',
								'currency_symbol' => '₹'
							);
							$this->Common_model->data_insert('settings', $general_settings);
							if (!empty($params['services']) && is_array($params['services'])) {
								foreach ($params['services'] as $service) {
									$data = array(
										'service_id' => $service,
										'branch_id' => $branch_id,
									);
									if ($this->Common_model->data_insert('branch_service', $data)) {

										$status = true;
									}
								}
							} else {
								http_response_code('400');
								$arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
							}
							if (!empty($params['permission']) && is_array($params['permission'])) {
								foreach ($params['permission'] as $menu) {
									$data = array(
										'menu_id' => $menu,
										'fk_role_id' => 2,
										'fk_admin_id' => $id,
										'fk_branchID' => $branch_id,
									);
									if ($this->Common_model->data_insert('menu_permission', $data)) {
										$status = true;
									}
								}
							} else {
								http_response_code('400');
								$arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
							}
							if ($status) {
								http_response_code('200');
								$arr = array('Status' => "Success", 'data' => [$params], "msg" => "Branch Added Successfully");
							} else {
								http_response_code('400');
								$arr = array('Status' => "Failed", 'data' => [], "msg" => "Something went wrong");
							}
						} else {
							$arr = array('Status' => "Error", 'data' => [], "msg" => "Email Already Exist");
						}
					}
				} else {
					$arr = array('Status' => "Error", 'data' => [], "msg" => "Something is wrong");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function BranchLogintest()
	{
		// $method = $this->input->server('REQUEST_METHOD');
		// if ($method != 'POST') {
		// 	echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		// } else {
		// 	$params   = json_decode(file_get_contents('php://input'), true);
		$email = 'teacher@gmail.com'; //$params['email'];
		$password = '12345'; //$params['password'];
		if (empty($email)) {
			$arr = array('status' => 400, 'message' => 'please enter email');
		} elseif (empty($password)) {
			$arr = array('status' => 400, 'message' => 'please enter password');
		} else {

			if ($data = $this->Branch_model->BranchLogin($email)) {
				$storedHashedPassword = $data[0]['password'];
				$branchID = $data[0]['branch_id'];
				$getadminData = $this->Branch_model->getAdminId($branchID);
				if (password_verify($password, $storedHashedPassword)) {
					$genral_settings = $this->Branch_model->genral_settings($branchID);
					$academy_session = $this->Branch_model->academy_session($branchID);
					if ($data[0]['type_branch'] == 'single_branch') {
						$ID = $branchID;
						$roll = 'school';
					} else {
						$ID = $data[0]['ID'];
						$roll = 'staff';
					}
					$tokenData['ID'] = $ID;
					$tokenData['branchID'] = $branchID;
					$tokenData['session'] = $branchID;
					$tokenData['uniqueId'] = $email;
					$tokenData['role'] = $roll;
					$tokenData['timeStamp'] = Date('Y-m-d h:i:s');
					$jwtToken = $this->objOfJwt->GenerateToken($tokenData);
					if ($data[0]['type_branch'] == 'single_branch') {
						//	echo "IF";
						$menu_data =  $this->Menu_model->getMenuList($branchID);
						foreach ($menu_data as $menu_key => $menu) {
							if ($sub_menu_data = $this->Menu_model->getSubmenulist($menu['menu_id'])) {
								$menu_data[$menu_key]['sub_menu'] = $sub_menu_data;
							}
						}
					} else {
						//echo "else";
						if ($menu_data = $this->Menu_model->getAdminPermissionMenu($getadminData[0]['fk_admin_id'], $data[0]['type_branch'])) {
							foreach ($menu_data as $menu_key => $menu) {
								$submenu_data = $this->Admin_model->getSubmenubyMenuidExistingBranch($getadminData[0]['fk_admin_id'], $menu['menu_id'], $data[0]['type_branch']);
								$menu_data[$menu_key]["submenu"] = $submenu_data;
							}
						}
						// $ID=$data[0]['ID'];
						// $roll='staff';
					}



					$arr = array(
						'Status' => "Success",
						'data' => $data,
						'authToken' => $jwtToken,
						'menu_permission' => $menu_data,
						'genrall_settings' => $genral_settings,
						'academy_session' => $academy_session,
						"msg" => "Login Successful"
					);
				} else {

					$arr = array(
						'Status' => "Failed",
						'data' => [],
						"msg" => "Incorrect password"
					);
				}
			} else {
				$arr = array(
					'Status' => "Failed",
					'data' => [],
					"msg" => "User not found"
				);
			}
		}
		echo json_encode($arr);
		// }
	}
	public function BranchLogin_old()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$email = $params['email'];
			$password = $params['password'];
			if (empty($email)) {
				$arr = array('status' => 400, 'message' => 'please enter email');
			} elseif (empty($password)) {
				$arr = array('status' => 400, 'message' => 'please enter password');
			} else {

				if ($data = $this->Branch_model->BranchLogin($email)) {
					$storedHashedPassword = $data[0]['password'];
					$branchID = $data[0]['branch_id'];

					if (password_verify($password, $storedHashedPassword)) {
						$genral_settings = $this->Branch_model->genral_settings($branchID);
						$academy_session = $this->Branch_model->academy_session($branchID);
						$tokenData['ID'] = $branchID;
						$tokenData['branchID'] = $branchID;
						$tokenData['session'] = $branchID;
						$tokenData['uniqueId'] = $email;
						$tokenData['role'] = 'school';
						$tokenData['timeStamp'] = Date('Y-m-d h:i:s');
						$jwtToken = $this->objOfJwt->GenerateToken($tokenData);
						$menu_data =  $this->Menu_model->getMenuList();

						foreach ($menu_data as $menu_key => $menu) {
							if ($sub_menu_data = $this->Menu_model->getSubmenulist($menu['menu_id'])) {
								$menu_data[$menu_key]['sub_menu'] = $sub_menu_data;
							}
						}
						$arr = array(
							'Status' => "Success",
							'data' => $data,
							'authToken' => $jwtToken,
							'menu_permission' => $menu_data,
							'genrall_settings' => $genral_settings,
							'academy_session' => $academy_session,
							"msg" => "Login Successful"
						);
					} else {

						$arr = array(
							'Status' => "Failed",
							'data' => [],
							"msg" => "Incorrect password"
						);
					}
				} else {

					$arr = array(
						'Status' => "Failed",
						'data' => [],
						"msg" => "User not found"
					);
				}
			}
			echo json_encode($arr);
		}
	}

	public function branchdetailsForstudent()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			$params   = json_decode(file_get_contents('php://input'), true);
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$studentID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				if ($data = $this->Branch_model->branchdetailsStudents($branchID)) {
					http_response_code('200');
					$arr = array(
						'Status' => "Success",
						'data' => $data,
						"msg" => "Branch Details"
					);
				} else {
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						"msg" => "sorry please try again"
					);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function brachdetailsForstaff()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			$params   = json_decode(file_get_contents('php://input'), true);
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				if ($section_details = $this->Branch_model->branchdetailsStudents($branchID)) {
					$arr = array(
						'Status' => "Success",
						'data' => $section_details,
						"msg" => "school found"
					);
				} else {
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						"msg" => "No school found"
					);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}


	public function getRoledropdownforBranch()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				//$branchID = $jwtData['ID'];
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				//if ($jwtData['role'] == 'school') {
				if ($data = $this->Branch_model->getroletabelforBranch($branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data);
					echo json_encode($arr);
					exit;
				} else {
					http_response_code('400');
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
				// } else {
				// 	http_response_code(401);
				// 	$arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
				// }
				echo json_encode($arr);
				exit;
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
		}
	}

	public function getbranchProfile()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					if ($jwtData['role'] == 'school') {
						$staffID = '';
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					if ($data = $this->Branch_model->getBranchDetails($branchID)) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $data);
					} else {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					}
					echo json_encode($arr);
					exit;
				} else {
					http_response_code(401);
					$arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}


	public function resetPassword()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			// $params   = json_decode(file_get_contents('php://input'), true);
			$params   = $this->input->post();
			$header = $this->input->request_headers();
			$oldpassword = isset($params['oldpassword']) ? $params['oldpassword'] : '';
			$new_password = isset($params['newpassword']) ? $params['newpassword'] : '';

			// echo $oldpassword . "----" . $new_password;exit;

			if (empty($oldpassword) || empty($new_password)) {
				$arr = array(
					'Status' => "failed",
					'data' => [],
					"msg" => "Please enter all required field"
				);
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if ($jwtData['role'] == 'school') {
						$staffID = '';
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$new_password2 = password_hash($new_password, PASSWORD_DEFAULT);
					$newPasswordArray = array('password' => $new_password2);
					if ($data = $this->Branch_model->changepasswordwithid($branchID, $newPasswordArray, $oldpassword)) {
						$arr = array(
							'Status' => "Success",
							'data' => $data,
							"msg" => "Password Reset Successfuly"
						);
					} else {
						$arr = array(
							'Status' => "failed",
							'data' => [],
							"msg" => "you have entered a wrong password"
						);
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
}
