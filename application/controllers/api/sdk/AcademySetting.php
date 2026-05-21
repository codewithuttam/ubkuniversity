<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class AcademySetting extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AcademyModel');
        $this->load->model('SuperAdminModel');
        $this->load->model('GeneralSettingModel');
        $this->load->model('CommonModel');
    }
    public function addsections()
    {
        $this->validateRequest('POST');
        $params   = json_decode(file_get_contents('php://input'), true);
        if (empty($params['section'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $id = $params['id'] ?? null;
                $sections_data = array('id' => $id, 'fk_branchID' => $branchID, 'section' => $params['section']);
                if ($inserted_id =  $this->AcademyModel->addsectionSdk($branchID, $sections_data)) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => array(
                            'id' => $inserted_id,
                            'section' => $params['section'],
                            'fk_branchID' => $branchID
                        ),
                        "msg" => "Section added Successfully"
                    );
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Section already Exist");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }

        echo json_encode($arr);
    }
    public function editsection()
    {
        $this->validateRequest('POST');
        
        try {
            $jwtData = $this->getJwtData();
            $userID = $jwtData['ID'];
            if ($jwtData['role'] == 'school') {
                $userType = 'admin';
            } else {
                $userType = 'staff';
            }
            $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $this->input->post();
            }
            $id    =  $payload['id'];
            if (empty($payload['section'])||empty($id)) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                return;
            }
            $insert_array = array(
                'section' => $payload['section'],
            );

            $oldSectionData = $this->CommonModel->fetch_all_table_new('sections', array('id' => $id));
            if (!$oldSectionData) {
                echo json_encode([
                    'Status' => 'Failed',
                    'msg' => 'Section not found'
                ]);
                return;
            }
            if ($this->CommonModel->data_update('sections', $insert_array, array('id' => $id))) {
                http_response_code('200');
                $this->activitylog->save([
                    'user_id'     => $userID,
                    'user_type'   => $userType,
                    'module'      => 'Academy',
                    'action_type' => 'UPDATE',
                    'record_id'   => $id,
                    'old_data'    => $oldSectionData[0],
                    'new_data'    => $insert_array,
                    'remarks'     => 'Section updated Successfully'
                ]);
                $insert_array['id'] = $id;
                $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Data updated Successfully");
            } else {
                http_response_code('400');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }

        echo json_encode($arr);
    }

    public function deletesection(int $id)
    {
        $this->validateRequest('DELETE');
            try {
                $jwtData = $this->getJwtData();
                $userID = $jwtData['ID'];
                if ($jwtData['role'] == 'school') {
                    $userType = 'admin';
                } else {
                    $userType = 'staff';
                }
                if ($data = $this->CommonModel->data_remove('sections', array("id" => $id))) {
                    http_response_code('200');
                    $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => $userType,
                        'module'      => 'Academy',
                        'action_type' => 'DELETE',
                        'record_id'   => $id,
                        'old_data'    => [],
                        'new_data'    => [],
                        'remarks'     => 'Section deleted Successfully'
                    ]);
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        
    }
    public function addclasses()
    {
        $this->validateRequest('POST');
        $params   = json_decode(file_get_contents('php://input'), true);
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($params !== null) {
                $class = $params['class_name'];
                if (empty($class) || empty($params['section_ids'])) {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
                } else {
                    $id = $params['id'] ?? null;
                    $class_data = array('id' => $id, 'fk_branchID' => $branchID, 'class' => $class, 'is_active' => 'yes');
                    if ($classID = $this->AcademyModel->addclassSdk($branchID, $class_data)) {
                        foreach ($params['section_ids'] as $value) {
                            $classsectiondata = array(
                                'class_id' => $classID,
                                'section_id' => $value,
                                'is_active' => 'yes'
                            );
                            $this->SuperAdminModel->common_insert('class_sections', $classsectiondata);
                        }
                        $arr = array('Status' => "Success", "msg" => "class added successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Class Name Already Exist");
                    }
                }
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
        echo json_encode($arr);
    }
    public function deleteclass(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($data = $this->AcademyModel->deleteclass($id)) {
                http_response_code('200');
                
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
        echo json_encode($arr);
    }

    public function addsession()
    {

        $this->validateRequest('POST');
        $params   = json_decode(file_get_contents('php://input'), true);
        if (empty($params['name']) || empty($params['start_date']) || empty($params['end_date'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $id = $params['id'] ?? null;
                $insert_array = array('id' => $id, 'name' => $params['name'], 'fk_branchID' => $branchID, 'status' => 'Deactive', 'start_date' => $params['start_date'], 'end_date' => $params['end_date']);
                if ($data = $this->CommonModel->data_insert('academy_years', $insert_array)) {
                    $insert_array['id'] = $data;
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Session added Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }
    public function editsession()
	{
        $this->validateRequest('POST');
			$params   = json_decode(file_get_contents('php://input'), true);
			if (empty($params['name']) || empty($params['start_date']) || empty($params['end_date'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
			} else {
				try {
                    $this->getJwtData();
					$insert_array = array(
						'name' => $params['name'],
						'start_date' => $params['start_date'],
						'end_date' => $params['end_date'],
					);
					if ($this->CommonModel->data_update('academy_years', $insert_array, array('id' => $params['id']))) {
						$insert_array['id'] = $params['id'];
						http_response_code('200');
						$arr = array(
							'Status' => "Success",
							'data' => [$insert_array],
							"msg" => "Session updated Successfully"
						);
					} else {
						http_response_code('500');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		
	}
	public function deletesession(int $id)
	{
		$this->validateRequest('DELETE');		
			try {
                $this->getJwtData();
				if ($data = $this->CommonModel->data_remove('academy_years', array("id" => $id))) {

					http_response_code('200');
                    
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		
	}
    public function setsession()
    {

        $this->validateRequest('POST');
        $params   = json_decode(file_get_contents('php://input'), true);
        if (empty($params['session_id'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $session_id = $params['session_id'];
                if ($data = $this->GeneralSettingModel->updateSession($session_id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Session set Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('failed' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }
    public function editclass()
    {
        $this->validateRequest('POST');
        $params   = $this->getJsonBody();
        try {
             $this->getJwtData();
            if ($params !== null) {
                $classsectiondata = array(
                    'class' => $params['name'],
                );
                $id = $params['id'];
                $this->CommonModel->data_update('classes', $classsectiondata, array("id" => $id));
                foreach ($params['section'] as  $value) {

                    $classsectiondata = array(
                        'section_id' => $value,
                        'class_id'  => $id,
                        'is_active' => 'yes',
                    );
                    $updatedSections[] = $classsectiondata;
                }
                if ($this->AcademyModel->updateclassSection($updatedSections, $id)) {
                    $classsectiondata['id'] = $id;
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$classsectiondata], "msg" => "Class updated Successfully");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "something is wrong");
                }
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
        echo json_encode($arr);
    }

}
