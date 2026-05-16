<?php
class Syllabus extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AcademyModel');
    }

    public function index()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] !== 'student') {
                $this->response(401, 'Unauthorized Access');
            }
            $class_id = $this->input->get('class_id');
            //echo 111111111111; exit;
             if ($getNotesTabl = $this->AcademyModel->getsyllabusTable($class_id, 0, 0)) {
                http_response_code('200');
                $arr = array('Status' => "Success", "data" => $getNotesTabl);
            } else {
                http_response_code('200');
                $arr = array('Status' => "Failed", "data" => [], 'msg' => 'No Syllabus Assigned');
            }
            echo json_encode($arr);


        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
