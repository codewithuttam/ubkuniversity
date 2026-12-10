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
        $this->load->helper('logs_helper');
    }
    public function addsections()
    {
        $params = $this->validateRequest('POST');

        if (empty($params['section'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                writeLogFile('addsections', $params, 'INFO=>' . $branchID);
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
                writeLogFile('addsections', [], 'ERROR=>' . $e->getMessage());
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }

        echo json_encode($arr);
    }
    public function editsection()
    {
        $payload =  $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $userID = $jwtData['ID'];
            if ($jwtData['role'] == 'school') {
                $userType = 'admin';
            } else {
                $userType = 'staff';
            }
            $id    =  $payload['id'];
            writeLogFile('editsection', $payload, 'INFO=>' . $userID);
            if (empty($payload['section']) || empty($id)) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
                echo json_encode($arr);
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
            if ($this->CommonModel->data_update_insert('sections', $insert_array, array('id' => $id))) {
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
            writeLogFile('editsection', [], 'ERROR=>' . $e->getMessage());
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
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
            $this->load->helper('university_usage_helper');
            if (university_uses_section($this->db, $id)) {
                $this->response(400, 'This section is used by university semester registrations and cannot be deleted.');
                return;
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
                $arr = array('Status' => "Success", 'data' => $data, "msg" => DELETE_SUCCESSFULL);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
    public function addclasses()
    {
        writeLogFile('addClassclasses',[], 'INFO=>');
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            writeLogFile('addClassclasses', $params, 'INFO=>' . $branchID);
            if ($params !== null) {
                $class = $params['class_name'];
                if (empty($class) || empty($params['section_ids'])) {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => REQUIRED_FIELD);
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
            writeLogFile('addClassclasses', [], 'ERROR=>' . $e->getMessage());
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
    public function deleteclass(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            // University programmes reference this row (FK, RESTRICT); checked before class_sections are removed.
            $this->load->helper('university_usage');
            if (university_uses_class($this->db, $id)) {
                $this->response(400, "This class cannot be deleted because a university programme uses it for a semester. Remove it from the programme first.");
                return;
            }
            if ($data = $this->AcademyModel->deleteclass($id)) {
                $this->response(200, DELETE_SUCCESSFULL, $data);
            } else {
                $this->response(400, PLEASE_TRY_AGAIN, []);
               
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }
    public function addsession()
    {
        $params = $this->validateRequest('POST');
        if (empty($params['name']) || empty($params['start_date']) || empty($params['end_date'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                $id = $params['id'] ?? null;
                writeLogFile('addsession', $params, 'INFO=>' . $branchID);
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
                writeLogFile('addsession', [], 'ERROR=>' . $e->getMessage());
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
        echo json_encode($arr);
    }
    public function editsession()
    {
        $params = $this->validateRequest('POST');
        if (empty($params['name']) || empty($params['start_date']) || empty($params['end_date']) || empty($params['id'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                $insert_array = array(
                    'name' => $params['name'],
                    'start_date' => $params['start_date'],
                    'end_date' => $params['end_date'],
                    'fk_branchID' => $branchID,
                );
                writeLogFile('editsession', $params, 'INFO=>' . $branchID);
                $id = $params['id'];
                if ($this->AcademyModel->updateInsertAcademicYear($id, $insert_array)) {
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
                writeLogFile('editsession', [], 'ERROR=>' . $e->getMessage());
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
        echo json_encode($arr);
    }
    public function deletesession(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            // University regulations / schemes reference this row (FK, RESTRICT).
            $this->load->helper('university_usage');
            if (university_uses_academy_year($this->db, $id)) {
                $this->response(400, "This academic year cannot be deleted because a university regulation or scheme uses it.");
                return;
            }
            if ($data = $this->CommonModel->data_remove('academy_years', array("id" => $id))) {

                http_response_code('200');

                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
    public function setsession()
    {
        $params = $this->validateRequest('POST');
        if (empty($params['session_id'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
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
                return;
            }
        }
        echo json_encode($arr);
    }
    public function editclasses()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            writeLogFile('editclasses', $params, 'INFO=>' . $branchID);
            if ($params !== null) {
                $id = $params['id'];
                if ($this->AcademyModel->updateclassSectionSdk($params, $branchID)) {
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
            writeLogFile('editclasses', [], 'ERROR=>' . $e->getMessage());
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
}
