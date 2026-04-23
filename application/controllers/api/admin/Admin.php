<?php
if(!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';
class Admin extends CI_Controller
{
	protected $razorpay;
	protected $razorpayKeyId = '';
	protected $razorpayKeySecret = '';
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		$this->load->model('Common_model');
		$this->load->model('Admin_model');
		$this->load->model('Branch_model');
		$this->load->model('SuperAdmin_model');
		$this->load->model('Admin_invoice_model');
		$this->load->model('FeesCollection_model');
		$this->load->model('Notification_model');
		$this->load->helper('main_helper');
		// Ensure Composer autoload is loaded so Razorpay classes are available
		if (!class_exists('\Razorpay\Api\Api')) {
			require_once FCPATH . 'vendor/autoload.php';
		}
		$this->razorpayKeyId = getenv('RAZORPAY_KEY_ID') ?: (isset($_ENV['RAZORPAY_KEY_ID']) ? $_ENV['RAZORPAY_KEY_ID'] : '');
		$this->razorpayKeySecret = getenv('RAZORPAY_KEY_SECRET') ?: (isset($_ENV['RAZORPAY_KEY_SECRET']) ? $_ENV['RAZORPAY_KEY_SECRET'] : '');
		$this->razorpay = ($this->razorpayKeyId !== '' && $this->razorpayKeySecret !== '') ? new \Razorpay\Api\Api($this->razorpayKeyId, $this->razorpayKeySecret) : null;
	}
	public function add_branch()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = $this->input->post();
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$id = $jwtData['ID'];
				if (!empty($params)) {
					$new_password2 = password_hash($params['password'], PASSWORD_DEFAULT);
					if (empty($params['email'])) {
						$arr = array('status' => 400, 'message' => 'please enter email');
					} elseif (empty($params['password'])) {
						$arr = array('status' => 400, 'message' => 'please enter password');
					} elseif (empty($params['school_name']) || empty($params['services']) || empty($params['permission']) || empty($params['contactPersonName']) || empty($params['contact']) || empty($params['location'])) {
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

	public function editbranch()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = $this->input->post();
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$id = $jwtData['ID'];
				if (!empty($params)) {
					if (empty($params['email'])) {
						$arr = array('status' => 400, 'message' => 'please enter email');
					} elseif (empty($params['school_name']) || empty($params['services']) || empty($params['permission']) || empty($params['contactPersonName']) || empty($params['contact']) || empty($params['location'])) {
						$arr = array('status' => 400, 'message' => 'please enter all required field');
					} else {
						$branchDetails = array(
							'branch_name' => $params['school_name'],
							'email' => $params['email'],
							'location_name' => $params['location'],
							'conatct_person' => $params['contactPersonName'],
							'conatct_number' => $params['contact'],
							'branch_logo' => $params['file'],
							'status' => $params['status']
						);
						//print_r($branchDetails);exit;
						$status = false;
						if ($branch_id = $this->Branch_model->editbranch($branchDetails, $params['id'])) {
							// echo $branch_id;exit;
							if (!empty($params['services']) && is_array($params['services'])) {
								//echo 1;exit;
								foreach ($params['services'] as $service) {
									$data = array(
										'service_id' => $service,
										'branch_id' => $params['id'],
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
										'fk_branchID' => $params['id'],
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
								$arr = array('Status' => "Success", 'data' => [$params], "msg" => "Branch update Successfully");
							} else {
								http_response_code('400');
								$arr = array('Status' => "Success", 'data' => [], "msg" => "Something went wrong");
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

	public function branchlist() {}
	public function removebranch($id)
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'DELETE') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($data = $this->Common_model->data_remove('branch', array('branch_id' => $id))) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Product removed Successfully");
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
	public function getbranchdata()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $this->input->get('branch_id');
				$adminID = $jwtData['ID'];
				if ($data = $this->Branch_model->getbranchData($branchID)) {
					foreach ($data as &$branch) {
						$branch['services'] = array();
						$branch['permission'] = array();

						if ($service = $this->Branch_model->getbranchservices($branchID, 'id')) {
							foreach ($service as $services) {
								$branch['services'][] = $services;
							}
						}
						if ($permission = $this->Branch_model->getbranchPermissions($branchID, 'menu_id')) {
							foreach ($permission as $permissions) {
								$branch['permission'][] = $permissions;
							}
						}
					}
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, 'msg' => "Here is your branch data");
				} else {
					http_response_code('400');
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function branchstatusUpdate()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			$params   = $this->input->post();
			if (empty($params['status'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$id = $params['branch_id'];
					$set_array = array(
						'status' => $params['status'],
					);
					if ($data = $this->Common_model->data_update('branch', $set_array, array('branch_id' => $id))) {
						// $insert_array['id'] =$params['id'];
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $set_array, "msg" => "Status updated successfully");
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
	public function servicelist()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($data = $this->Admin_model->servicedropdown()) {
					http_response_code('200');
					$arr = array(
						'Status' => "Success",
						'data' => $data,
					);
				} else {
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						'msg' => "No data found."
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

	public function branchDropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$id = $jwtData['ID'];
				if ($data = $this->Admin_model->getbranchDropdown($id)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data,);
				} else {
					http_response_code('400');
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function addpermissionofRole()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params = $this->input->post();
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$adminID = $jwtData['ID'];
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode(1);
		}
	}
	public function getadminMenu()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$adminID = $jwtData['ID'];
				$next_upcomingDueDate = array();
				if ($menu = $this->Admin_model->getAdminMenu($adminID)) {
					http_response_code('200');
					$arr = $menu;
				} else {
					http_response_code('400');
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function getMenuandSubmenu()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$roleID = $this->input->get('role_id');
				$adminID = $jwtData['ID'];
				if ($menu = $this->Admin_model->getAdminPermissionMenu($adminID, $roleID)) {
					$index = 1;
					foreach ($menu as $key => $menus) {
						$sub_menu_id = array();
						if ($submenu_data = $this->Admin_model->getSubmenubyMenuidExisting($adminID, $menus['menu_id'], $roleID)) {
							foreach ($submenu_data as $sub_menu => $sub_data) {
								array_push($sub_menu_id, $sub_data['submenu_id']);
							}
							$submenu_not_assigned = $this->Admin_model->getSubmenubyId($menus['menu_id'], $sub_menu_id);
							if (is_array($submenu_not_assigned)) {
								if (count($submenu_not_assigned) > 0) {
									foreach ($submenu_not_assigned as $subkey => $subval) {
										$subval['add_permission'] = 0;
										$subval['view_permission'] = 0;
										$subval['update_permission'] = 0;
										$subval['delete_permission'] = 0;
										array_push($submenu_data, $subval);
									}
								}
							}
							$menu[$key]["submenu"] = $submenu_data;
							$index++;
						} else {
							$submenu_data = $this->Admin_model->getSubmenubyId($menus['menu_id'], null);
							$menu[$key]["submenu"] = $submenu_data;
							$index++;
						}
					}
					//  echo "<pre>";
					//  print_r($menu);
					// exit;
					if (count($menu)) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $menu);
						echo json_encode($arr);
						exit;
					} else {
						http_response_code('400');
						$arr = array('Status' => "failed", 'message' => "No Data Found");
					}
				} else {
					http_response_code('400');
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function branchTable()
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
				$id = $jwtData['ID'];
				$totalRows = $this->Common_model->fetch_all_table_RowCount("branch", array("fk_admin_id" => $id));

				if ($totalRows == 0) {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				} else {
					if ($totalRows > $perPage) {
						$totalPages = ceil($totalRows / $perPage);
					} else {
						$totalPages = 1;
					}
					if ($page <= 0 || $page > $totalPages) {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
					} else {
						$offset = ($page - 1) * $perPage;
						$header = $this->input->request_headers();

						if ($data = $this->Admin_model->getbranchDetails($id, $perPage, $offset)) {
							foreach ($data as &$branch) {
								$branch['services'] = array();
								$branch['permission'] = array();

								if ($service = $this->Branch_model->getbranchservices($branch['id'], 'service_name')) {
									foreach ($service as $services) {
										$branch['services'][] = $services;
									}
								}
								if ($permission = $this->Branch_model->getbranchPermissions($branch['id'], 'name')) {
									foreach ($permission as $permissions) {
										$branch['permission'][] = $permissions;
									}
								}
							}
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
								'pagination' => array(
									'current_page' => $page,
									'total_pages' => $totalPages,
									'total_rows' => $totalRows
								)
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

	public function AdminDashboard()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$adminID = $jwtData['ID'];
				//echo $adminID; exit;
				if ($jwtData['role'] == 'admin') {
					$total_schools = $this->SuperAdmin_model->totalCount('branch', ['fk_admin_id' => $adminID]);
					$income = $this->SuperAdmin_model->sumColumn('paying_monthly_payments', 'payment_amount', ['fk_admin_id' => $adminID]);
					if ($total_active_schools = $this->SuperAdmin_model->fetch_all_as('branch', 'branch_id', ['status' => 'active', 'fk_admin_id' => $adminID])) {
						$branch_ids = array_column($total_active_schools, 'branch_id');
						$total_active_students = $this->Admin_model->totalActiveStudentsByBranchIds($branch_ids);
					} else {
						$total_active_students = 0;
					}

					$expenditure = 0;
					$total_attendence = 0;
					$pending = 0;
					$dashboardData = [
						"total_schools" 			=> $total_schools,
						"total_active_schools"   	=> count($total_active_schools),
						"total_active_students" 	=> $total_active_students,
						"total_attendence"   		=> $total_attendence,
						"income"        			=> $income,
						"expenditure"   			=> $expenditure,
						"pending_due"   			=> $pending,

					];
					// print_r(count($total_schools));exit;
					http_response_code('200');
					$arr = array('Status' => "Success", "data" => $dashboardData);
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", "data" => []);
				}
				echo json_encode($arr);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function payonline()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			if (!$this->razorpay) {
				http_response_code('500');
				echo json_encode(array('status' => false, 'message' => 'Razorpay is not configured'));
				exit;
			}
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$adminID = $jwtData['ID'];
				$p = json_decode(file_get_contents('php://input'), true);
				$params = $p['arg'];
				$data = json_decode($params['data'], true);
				$admin_id = $params['admin_id'];
				$amount = $params['amount'];
				$fk_branchID = $data[0]['fk_branchID'];
				$orderencpData = [];
				foreach ($data as $order_data) {
					try {
						$decpt_orderdata = $this->objOfJwt->DecodeToken($order_data['enc_data']);
						array_push($orderencpData, $decpt_orderdata);
					} catch (Exception $e) {
						http_response_code('403');
						echo json_encode(array("status" => "Failed", "message" => $e->getMessage()));
						exit;
					}
				}
				$total_due = array_sum(array_column($orderencpData, 'amount'));
				if ($total_due == $amount) {
					$gst = ($total_due * 18) / 100;
					$grand_total = $gst + $total_due;
					$client_transaction_id = time();
					$orderData = [
						'amount'          => (int) round($grand_total * 100),
						'currency'        => 'INR',
						'receipt'         => 'rcpt_' . uniqid(),
						'payment_capture' => 1,
						'notes'           => [
							'main_amount' => $total_due,
							'admin_id' => $admin_id,
							'fk_branchID' => $fk_branchID,
							'data' => $orderencpData,
							'client_transaction_id' => $client_transaction_id,
						],
					];
					$razorpayOrder = $this->razorpay->order->create($orderData);
					echo  json_encode(['id' => $razorpayOrder['id'], 'amount' => $total_due]);
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", "data" => []);
					echo json_encode($arr);
					exit;
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	// public function payonlinetest()
	// {
	// 	        $total_due=10;
	// 				$client_transaction_id = time();
	// 				$orderData = [
	// 					'amount'          => (int) round($total_due * 100),
	// 					'currency'        => 'INR',
	// 					'receipt'         => 'rcpt_' . uniqid(),
	// 					'payment_capture' => 1,
	// 					'notes'           => [
	// 						'admin_id' => 1,
	// 						'fk_branchID' => 1,
	// 						'data' => [],
	// 						'client_transaction_id' => $client_transaction_id,
	// 					],
	// 				];
	// 				$razorpayOrder = $this->razorpay->order->create($orderData);
	// 				echo  json_encode(['id' => $razorpayOrder['id'], 'amount' => $total_due]);	
	// }
	public function paymentLink()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			if (!$this->razorpay) {
				http_response_code('500');
				echo json_encode(array('status' => false, 'message' => 'Razorpay is not configured'));
				exit;
			}
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$adminID = $jwtData['ID'];
				$p = json_decode(file_get_contents('php://input'), true);
				$params = $p['arg'];
				$data = json_decode($params['data'], true);
				$admin_id = $params['admin_id'];
				$amount = $params['amount'];
				$fk_branchID = $data[0]['fk_branchID'];
				$branchData = $this->Branch_model->getBranchshort($fk_branchID);
				$orderencpData = array();
				foreach ($data as $order_data) {
					try {
						$decpt_orderdata = $this->objOfJwt->DecodeToken($order_data['enc_data']);
						array_push($orderencpData, $decpt_orderdata);
					} catch (Exception $e) {
						http_response_code('403');
						echo json_encode(array("status" => "Failed", "message" => $e->getMessage()));
						exit;
					}
				}
				//$api->paymentLink->create();
				$total_due = array_sum(array_column($orderencpData, 'amount'));
				if ($total_due == $amount) {
					$client_transaction_id = time();
					$gst = ($total_due * 18) / 100;
					$grand_total = $gst + $total_due;
					$orderData =	array(
						'amount' => (int) round($grand_total * 100),
						'currency' => 'INR',
						'accept_partial' => false,
						'description' => 'Payment For ERP',
						'customer' => array('name' => $branchData[0]['branch_name'], 'email' => $branchData[0]['email'], 'contact' => $branchData[0]['conatct_number']),
						'notify' => array('sms' => true, 'email' => true),
						'reminder_enable' => true,
						'notes'           => array(
							'main_amount' => $total_due,
							'admin_id' => $admin_id,
							'fk_branchID' => $fk_branchID,
							'data' => $orderencpData,
							'client_transaction_id' => $client_transaction_id,
						),
						"callback_url" => base_url('payment'),
						"callback_method" => "get"
					);
					$razorpayLinkData = $this->razorpay->paymentLink->create($orderData);
					$paymentArray = $razorpayLinkData->toArray();
					echo  json_encode(['short_url' => $paymentArray['short_url']]);
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", "data" => []);
					echo json_encode($arr);
					exit;
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}

	public function paymentVerify()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			if (!$this->razorpay) {
				http_response_code('500');
				echo json_encode(array('status' => false, 'message' => 'Razorpay is not configured'));
				exit;
			}
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$adminID = $jwtData['ID'];
				$p = json_decode(file_get_contents('php://input'), true);
				$params = $p['arg'];
				$razorpay_order_id =	$params['razorpay_order_id'];
				$razorpay_payment_id =	$params['razorpay_payment_id'];
				$razorpay_signature =	$params['razorpay_signature'];
				$success = true;
				$error = null;
				try {
					// Verify the payment
					$attributes = array(
						'razorpay_order_id' => $razorpay_order_id,
						'razorpay_payment_id' => $razorpay_payment_id,
						'razorpay_signature' => $razorpay_signature
					);
					$this->razorpay->utility->verifyPaymentSignature($attributes);
				} catch (\Razorpay\Api\Errors\SignatureVerificationError $e) {
					$success = false;
					$error = 'Razorpay Signature Verification Failed';
				}
				if ($success) {
					$payment = $this->razorpay->payment->fetch($razorpay_payment_id);
					//print_r($payment);exit;
					$paymentArray = $payment->toArray();
					$notes = $paymentArray['notes'];
					$amount = $paymentArray['amount'] / 100;
					$data = $notes['data'];
					// echo "<pre>";
					// print_r($data);exit;
					$main_amount = $notes['main_amount'];
					$client_transaction_id = $notes['client_transaction_id'];
					$params = array(
						'receipt_date' => date('Y-m-d'),
						'discount' => 0,
						'main_amount' => $main_amount,
						'amount' => $amount,
						'notes' => '',
						'attchement' => '',
						'next_due_date' => '',
						'payment_type' => 'Online',
						'client_transaction_id' => $client_transaction_id,
					);

					$adminData = $this->Admin_invoice_model->fetchAdminTable($notes['admin_id']);
					//print_r($adminData);exit;
					if (collect_payment($adminData, $notes['admin_id'], $notes['fk_branchID'], $params, $main_amount, $data)) {
						$arr = array(
							'Status' => "Success",
							'data' => $data,
							'msg' => "Payment successfully Done!"
						);
					} else {
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							"msg" => "Receipt add failed"
						);
					}
				} else {
					// Payment failed, handle accordingly
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						"msg" => "Receipt add failed"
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

	public function webhookforpayementErphdfc()
	{
		$webhookBody = @file_get_contents("php://input");
		$event = json_decode($webhookBody, true);
		file_put_contents('hdfcwebhook.log', print_r($event, true) . PHP_EOL, FILE_APPEND);
		$header = $this->input->request_headers();
		$Authorization =	$header['Authorization'];
		file_put_contents('hdfcwebhookAuthorization.log', print_r($Authorization, true) . PHP_EOL, FILE_APPEND);

		$arr = explode(" ", $Authorization);
		$signature = $arr[1];
		$data = base64_decode($signature);
		$user_password = explode(":", $data);
		$user_name = $user_password[0];
		$password = $user_password[1];
		if ($user_name == 'Techno_sodepur' && $password == 'Technoindia@54321#') {
			//$user_name_password= base64_decode($Authorization);
			//	file_put_contents('hdfcwebhook_username_password.log', print_r($user_name_password, true) . PHP_EOL, FILE_APPEND);
			$order_id = $event['content']['order']['txn_detail']['order_id'];
			$status = $event['content']['order']['txn_detail']['status'];
			$net_amount = $event['content']['order']['txn_detail']['net_amount'];
			$TxnId = $event['content']['order']['txn_detail']['txn_id'];
			$udf3 = $event['content']['order']['udf3'];
			$event_name = $event['event_name'];
			//$udf1 = $event['content']['order']['metadata']['udf1'];

			file_put_contents('hdfc_fetch.log', print_r(array('order_id' => $order_id, 'status' => $status, 'net_amount' => $net_amount, 'udf3' => $udf3, 'TxnId' => $TxnId, 'event_name' => $event_name), true) . PHP_EOL, FILE_APPEND);

			$before_payment_data = $this->Common_model->fetch_all_table_new('before_paymentgateway', array('order_id' => $order_id, 'recipt_genrated' => 'NO'));
			if (count($before_payment_data) > 0 && $status == 'CHARGED' && $udf3 == $before_payment_data[0]['student_id'] && $event_name == 'ORDER_SUCCEEDED') {
				file_put_contents('hdfcwebhook_payment_CHARGED.log', print_r($before_payment_data, true) . PHP_EOL, FILE_APPEND);
				// $before_amount=$before_payment_data[0]['order_amount'];
				$student_id = $before_payment_data[0]['student_id'];
				$academy_session_id = $before_payment_data[0]['session_id'];
				// $total_fine=$before_payment_data[0]['total_fine'];
				// $fine_details=$before_payment_data[0]['fine_details'];   
				$branchID = $before_payment_data[0]['branch_id'];
				//$fees_data= json_decode($before_payment_data[0]['order_data'],true);
				$payment_reciept = array(
					'receipt_no' => receiptNumber($branchID),
					'Fees_info' => 'fess master payment',
					'fees_discount' => 0,
					'receipt_amount' => $net_amount,
					'total_payable_amount' => $net_amount,
					'receipt_date' => date('Y-m-d'),
					'fk_student_id' => $student_id,
					'fk_branchID' => $branchID,
					'receipt_type' => 'Fees_master',
					'payment_mode' => 'online',
					'recived_by' => $branchID,
					'role_type' => 'Parent',
					'payment_status' => 'paid',
					'academy_session_id' => $academy_session_id,
					'TxnId' => $TxnId,
					'fk_emi_id' => 0,
					'notes' => 'Online Payment Receipt'
				);
				if ($fees_recipt_id = $this->FeesCollection_model->collectFessmasterPaymentOnline($student_id, $payment_reciept, $order_id)) {
					$branchName = $this->Branch_model->getBranchDetails($branchID);
					$student_token = $this->Notification_model->getpushNotificationStudentAndNameById($branchID, $student_id);
					// print_r($student_token);exit;
					if (count($student_token) > 0) {
						$payment_date = date('Y-m-d');
						$title = "Payment Successful";
						$message = "Dear Parent,\n\nThis is to inform you that a payment of {$net_amount} has been successfully received for {$student_token[0]['full_name']}. The payment was made using Online on {$payment_date}. The receipt number for the transaction is {$payment_reciept['receipt_no']}.\n\nThank you.\n\nSincerely,\n";
						$message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";
						pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'Fees', $branchID);
						$notification_data = array(
							"student_id" => $student_id,
							"fk_branchID" => $branchID,
							"type" => 'student',
							"message" => $message,
							"title" => $title
						);
						$notificationID = $this->Common_model->data_insert('notification_table', $notification_data);
					}
					http_response_code('200');
					$arr = array('Status' => "Success", "data" => $fees_recipt_id);
					file_put_contents('hdfcwebhook_payment_status.log', print_r($arr, true) . PHP_EOL, FILE_APPEND);
				}
			}
		}
	}
	public function webhookforpayementErp()
	{
		if (!$this->razorpay) {
			http_response_code('500');
			echo json_encode(array('status' => false, 'message' => 'Razorpay is not configured'));
			exit;
		}
		$webhookBody = @file_get_contents("php://input");
		$event = json_decode($webhookBody, true);
		file_put_contents('razorpay.log', print_r($event, true) . PHP_EOL, FILE_APPEND);
		if (isset($event['event']) === true && (empty($event['event']) === false)) {
			$webhook_signature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'];
			if (isset($webhook_signature)) {
				$webhookSecret = getenv('RAZORPAY_WEBHOOK_SECRET') ?: (isset($_ENV['RAZORPAY_WEBHOOK_SECRET']) ? $_ENV['RAZORPAY_WEBHOOK_SECRET'] : '');

				try {
					// Verify the payment
					$this->razorpay->utility->verifyWebhookSignature($webhookBody, $webhook_signature, $webhookSecret);
					file_put_contents('razorpay.log', print_r($event, true) . PHP_EOL, FILE_APPEND);
					switch ($event['event']) {
						case 'payment.captured':
							file_put_contents('payment______captured.log', print_r($event, true) . PHP_EOL, FILE_APPEND);
							$notes = $event['payload']['payment']['entity']['notes'];
							$data = $notes['data'];
							$client_transaction_id = $notes['client_transaction_id'];
							$amount = $event['payload']['payment']['entity']['amount'] / 100;
							$main_amount = $notes['main_amount'];
							file_put_contents('razorpay_notes.log', print_r($notes, true) . PHP_EOL, FILE_APPEND);

							$params = array(
								'receipt_date' => date('Y-m-d'),
								'discount' => 0,
								'main_amount' => $main_amount,
								'amount' => $amount,
								'notes' => '',
								'attchement' => '',
								'next_due_date' => '',
								'payment_type' => 'Online',
								'client_transaction_id' => $client_transaction_id,
							);
							$adminData = $this->Admin_invoice_model->fetchAdminTable($notes['admin_id']);
							if (collect_payment($adminData, $notes['admin_id'], $notes['fk_branchID'], $params, $main_amount, $data)) {
								$arr = array(
									'Status' => "Success",
									'data' => $data,
									'msg' => "Payment successfully Done!"
								);
								file_put_contents('razorpay.log', print_r($arr, true) . PHP_EOL, FILE_APPEND);
							}
							break;
						case 'payment_link.paid':
							$notes = $event['payload']['payment']['entity']['notes'];
							$data = $notes['data'];
							$client_transaction_id = $notes['client_transaction_id'];
							$amount = $event['payload']['payment']['entity']['amount'] / 100;
							$main_amount = $notes['main_amount'];
							preg_match_all('/map\[([^\]]+)\]/', $data, $matches);
							$result = [];
							foreach ($matches[1] as $item) {
								// Split by space and ignore empty parts
								$parts = preg_split('/\s+/', trim($item));
								$row = [];
								foreach ($parts as $part) {
									$kv = explode(':', $part, 2);
									if (count($kv) == 2) {
										$key = trim($kv[0]);
										$value = trim($kv[1]);
										$row[$key] = $value;
									}
								}
								$result[] = $row;
							}
							$params = array(
								'receipt_date' => date('Y-m-d'),
								'discount' => 0,
								'main_amount' => $main_amount,
								'amount' => $amount,
								'notes' => '',
								'attchement' => '',
								'next_due_date' => '',
								'payment_type' => 'Online',
								'client_transaction_id' => $client_transaction_id,
							);
							$adminData = $this->Admin_invoice_model->fetchAdminTable($notes['admin_id']);
							if (collect_payment($adminData, $notes['admin_id'], $notes['fk_branchID'], $params, $main_amount, $result)) {
								$arr = array(
									'Status' => "Success",
									'data' => $data,
									'msg' => "Payment successfully Done!"
								);
								file_put_contents('razorpay.log', print_r($arr, true) . PHP_EOL, FILE_APPEND);
							}
						default:
							//code block
					}
				} catch (\Razorpay\Api\Errors\SignatureVerificationError $e) {
					//$success = false;
					file_put_contents('razorpay_catch.log', "Webhook signature is invalid. Event rejected." . PHP_EOL, FILE_APPEND);
				}
			}
		}
	}
	public function fetchPaymentLinkData()
	{
		if (!$this->razorpay) {
			http_response_code('500');
			echo 'Razorpay is not configured';
			exit;
		}
		try {
			$plinkId = $this->input->get('razorpay_payment_link_id');
			$plinkData = $this->razorpay->paymentLink->fetch($plinkId);
			$event = $plinkData->toArray();
			// echo "<pre>";
			// print_r($event);
			$payments_status = $event['payments'][0]['status'];
			$status = $event['status'];
			$amount = $event['amount'] / 100;
			$notes = $event['notes'];
			$main_amount = $notes['main_amount'];
			$data = $notes['data'];
			$client_transaction_id = $notes['client_transaction_id'];
			preg_match_all('/map\[([^\]]+)\]/', $data, $matches);
			$result = [];
			foreach ($matches[1] as $item) {
				// Split by space and ignore empty parts
				$parts = preg_split('/\s+/', trim($item));
				$row = [];
				foreach ($parts as $part) {
					$kv = explode(':', $part, 2);
					if (count($kv) == 2) {
						$key = trim($kv[0]);
						$value = trim($kv[1]);
						$row[$key] = $value;
					}
				}
				$result[] = $row;
			}
			if ($status == 'paid' && $payments_status == 'captured') {
				$params = array(
					'receipt_date' => date('Y-m-d'),
					'discount' => 0,
					'main_amount' => $main_amount,
					'amount' => $amount,
					'notes' => '',
					'attchement' => '',
					'next_due_date' => '',
					'payment_type' => 'Online',
					'client_transaction_id' => $client_transaction_id,
				);
				$adminData = $this->Admin_invoice_model->fetchAdminTable($notes['admin_id']);
				if (collect_payment($adminData, $notes['admin_id'], $notes['fk_branchID'], $params, $main_amount, $result)) {

					$success = '
						<div role="alert" aria-live="polite" style="
						max-width:480px;
						margin:20px auto;
						padding:18px;
						border-radius:12px;
						box-shadow:0 6px 18px rgba(0,0,0,0.08);
						background:linear-gradient(180deg,#ffffff 0%, #f7fffb 100%);
						display:flex;
						gap:14px;
						align-items:center;
						font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
						color:#0f5132;
						border:1px solid rgba(15,81,50,0.08);
						">
						<span style="flex:0 0 44px; height:44px; display:inline-flex; align-items:center; justify-content:center; background:rgba(15,81,50,0.08); border-radius:8px;">
							<!-- inline SVG check -->
							<svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
							<path d="M20 6L9 17l-5-5" stroke="#0f5132" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
							</svg>
						</span>

						<div style="flex:1; min-width:0;">
							<div style="font-size:16px; font-weight:600; margin-bottom:4px;">Thank you — payment received</div>
							<div style="font-size:13px; color:rgba(15,81,50,0.8); line-height:1.35;">
							Payment completed successfully. A confirmation has been sent to your email. If you need anything else, we’re here to help Contact No: +91 9477463934 /+91 6200938310 .
							</div>
						</div>
						</div>
						';
					echo $success;
					echo '<script>
							     setTimeout(function(){
							  	 window.location.href = "https://www.ubkerp.com/";
							     }, 5000); // 5 seconds
					        </script>';
				}
			} else {
				$failed = '
							<div role="alert" aria-live="assertive" style="
							max-width:480px;
							margin:20px auto;
							padding:18px;
							border-radius:12px;
							box-shadow:0 6px 18px rgba(0,0,0,0.08);
							background:linear-gradient(180deg,#fffafa 0%, #fff4f4 100%);
							display:flex;
							gap:14px;
							align-items:center;
							font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
							color:#842029;
							border:1px solid rgba(132,32,41,0.1);
							">
							<span style="flex:0 0 44px; height:44px; display:inline-flex; align-items:center; justify-content:center; background:rgba(132,32,41,0.08); border-radius:8px;">
								<!-- inline SVG cross icon -->
								<svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
								<path d="M18 6L6 18M6 6l12 12" stroke="#842029" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
							</span>

							<div style="flex:1; min-width:0;">
								<div style="font-size:16px; font-weight:600; margin-bottom:4px;">Payment Failed</div>
								<div style="font-size:13px; color:rgba(132,32,41,0.85); line-height:1.35;">
								Unfortunately, your payment could not be processed. Please try again or contact support if the issue persists Contact No: +91 9477463934 /+91 6200938310.
								</div>
							</div>
							</div>
							';
				echo $failed;
				echo '<script>
							     setTimeout(function(){
							  	 window.location.href = "https://www.ubkerp.com/";
							     }, 5000); // 5 seconds
					        </script>';
			}
		} catch (\Razorpay\Api\Errors\SignatureVerificationError $e) {
			//$success = false;
			file_put_contents('razorpay_catch.log', "Webhook signature is invalid. Event rejected." . PHP_EOL, FILE_APPEND);
		}
	}
}
