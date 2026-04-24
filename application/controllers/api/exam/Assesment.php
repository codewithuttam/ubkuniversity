<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require APPPATH . '/libraries/CreatorJwt.php';

class Assesment extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();;
        $this->load->model('Exam_model');
        $this->load->model('Common_model');
    }
    public function addAssesment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->input->post();
            $assessmentData = $this->input->post('assessment');
            $assessment_type = $this->input->post('assessment_type');
            $skills = $this->input->post('skills');
            $exam_id =  $this->input->post('exam_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $this->Common_model->data_update('exam_name', array('Isassessment' => 'Yes'), array('id' => $exam_id));
                if ($assessment_type == 'Exam_wise') {
                    $insert_array = array(
                        'name' => $this->input->post('name'),
                        'fk_branchId' => $branchID,
                        'assessment_type' => $assessment_type,
                        'fk_exam_id' => $this->input->post('exam_id'),
                    );
                    if ($this->Exam_model->addAssesment($insert_array, $assessmentData)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $params, "msg" => ASSESMENT_ADD_SUCCESSFULL);
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } else {
                    $skill_titles = $this->input->post('skill_title');
                    $skills = $this->input->post('skills');
                    $insert_array = array(
                        'name' => $this->input->post('name'),
                        'fk_branchId' => $branchID,
                        'assessment_type' => $assessment_type,
                        'fk_exam_id' => $this->input->post('exam_id'),
                        'full_marks' => $this->input->post('full_marks'),
                    );
                    if ($this->Exam_model->addAssesmentSubjectWise($insert_array, $skill_titles, $skills)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $params, "msg" => "Assesment Added Succesfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function cloneAssesment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $previous_exam_id = $this->input->post('previous_exam_id');
            $assessment_type = $this->input->post('assessment_type');
            $final_exam_id =  $this->input->post('exam_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $assesment_full_marks = $this->input->post('full_marks');
                $insert_array = array(
                    'name' => $this->input->post('name'),
                    'fk_branchId' => $branchID,
                    'assessment_type' => $assessment_type,
                    'fk_exam_id' => $final_exam_id,
                    'full_marks' => 30 //$assesment_full_marks
                );
                $this->Common_model->data_update('exam_name', array('Isassessment' => 'Yes'), array('id' => $final_exam_id));
                if ($assessment_type == 'Exam_wise') {
                    $previous_exam_id = $this->input->post('previous_exam_id');
                    if ($this->Exam_model->cloneAssesmentExamWise($previous_exam_id, $insert_array)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "msg" => "Assesment Cloned Succesfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } else {
                    if ($this->Exam_model->cloneAssesmentSubjectWise($previous_exam_id, $insert_array)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "msg" => "Assesment Cloned Succesfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function editAssesment()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->input->post();
            $assessment_type = $this->input->post('assessment_type');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if (!empty($params)) {
                    if (empty($params['name']) || empty($params['id'])) {
                        $arr = array(
                            'Status' => "failed",
                            'data' => [],
                            "msg" => REQUIRED_FIELD
                        );
                    } else {
                        if ($jwtData['role'] == 'school') {
                            $branchID = $jwtData['ID'];
                        } else {
                            $branchID = $jwtData['branchID'];
                        }
                        $id = $params['id'];
                        $result = '';
                        $insert_array = array(
                            'name' => $params['name'],
                            //'description' => $params['description'],
                            'fk_branchId' => $branchID,
                        );

                        $this->Common_model->data_update('assesment', $insert_array, array('id' => $id));

                        if ($assessment_type == 'Exam_wise') {
                            $delete_id = $this->input->post('delete_id');
                            if (!empty($delete_id)) {
                                $arr_delete_id = explode(',', $delete_id);
                                $this->Common_model->data_remove_where_in('assesment_type', 'id', $arr_delete_id);
                            }
                            if (isset($params['assessment'])) {
                                foreach ($params['assessment'] as $assesments) {
                                    $data = array(
                                        'title' => $assesments['type'],
                                        'max_marks' => $assesments['marks'],
                                    );
                                    if (($assesments['id']) != null) {
                                        $this->Common_model->data_update('assesment_type', $data, array('id' => $assesments['id']));
                                        $result = true;
                                    } else {
                                        $data['fk_assesment_id'] = $id;
                                        $this->Common_model->data_insert('assesment_type', $data);
                                        $result = true;
                                    }
                                }
                            } else {
                                $result = true;
                            }
                        } else {
                            $skills_updated = json_decode($this->input->post('skills_updated'), true);
                            $skills_addnew = json_decode($this->input->post('skills_addnew'), true);
                            $skills_deleted = json_decode($this->input->post('skills_deleted'), true);
                            if ($this->Exam_model->updatesubjectWiseSkill($skills_updated, $skills_addnew,$skills_deleted)) {
                                $result = true;
                            } else {
                                $result = false;
                            }
                        }
                        if ($result) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $params, "msg" => "Assesment Added Succesfully");
                        } else {
                            http_response_code('200');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                        }
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => REQUIRED_FIELD);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getAssesmentTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $sessionID = $jwtData['active_session'];
                $i = 1;
                if ($assesment = $this->Exam_model->getAssesmentlist($branchID, $sessionID)) {
                    foreach ($assesment as $key => $assesments) {
                        $assesments[$key]['index'] = $i;
                        if ($assesments['assessment_type'] == 'Exam_wise') {
                            $assment_data = $this->Exam_model->getAssesmenttypelist($assesments['id']);
                        } else {
                            $assment_data = $this->Exam_model->getSubjectAssement($assesments['id']);
                        }
                        $assesment[$key]['children'] = $assment_data;
                        $i++;
                    }
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $assesment);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function getAssesmentDatabyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $id = $this->input->get('id');
                if ($data = $this->Exam_model->getAssesmentbyID($id, $branchID)) {
                    foreach ($data as &$assesment) {
                        $assesment['assessment'] = array();
                        if ($assesment['assessment_type'] == 'Exam_wise') {
                            if ($assment_data = $this->Exam_model->getAssesmenttypelist($id)) {
                                foreach ($assment_data as $assesment_val) {

                                    $assesment['assessment'][] = $assesment_val;
                                }
                            }
                        } else {
                            if ($assment_data = $this->Exam_model->getSubjectAssement($id)) {
                                foreach ($assment_data as $assesment_val) {

                                    $assesment['assessment'][] = $assesment_val;
                                }
                            }
                        }
                    }
                    $arr = array('Status' => "Success", 'data' => $data);
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getAssesmentDropDown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $id = $this->input->get('id');
                if ($data = $this->Exam_model->getAssesmentbyID($id, $branchID)) {
                    foreach ($data as &$assesment) {
                        $assesment['assessment'] = array();
                        if ($data = $this->Exam_model->getAssesmentDropDown($id)) {
                            echo json_encode($data);
                            exit;
                        }
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function deleteAssesment($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data1 = $this->Common_model->data_remove('assesment', array("id" => $id))) {
                    if ($data2 = $this->Common_model->data_remove('assesment_type', array("fk_assesment_id" => $id))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data2, "msg" => "Data deleted Successfully");
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                    }
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function assesmentDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $data = $this->Exam_model->assesmentDropdown($branchID);
                http_response_code('200');
                echo json_encode($data);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
