<?php
require_once APPPATH . '/libraries/CreatorJwt.php';

class Homework extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('HomeworkModel');
        $this->load->model('CommonModel');
        $this->load->model('SuperAdminModel');
    }
    public function homeworklist()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $studentID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            $active_session = $jwtData['active_session'];
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $totalRows = $this->HomeworkModel->getTotalRows('homework', $branchID, $studentID, $active_session);
            $totalPages = ceil($totalRows / $perPage);
            if ($totalRows == 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            $totalPages = ceil($totalRows / $perPage);

            if ($page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER);
            }
            $offset = ($page - 1) * $perPage;
            if ($data = $this->HomeworkModel->fetchhomeworklist($studentID, $offset, $perPage, $active_session)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    'msg' => NO_DATA_FOUND
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }

    public function gethomeworklistByClassSection()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $subject_id = $this->input->get('subject_id');
            $totalRows = $this->CommonModel->fetch_all_table_RowCount('homework', array('class_id' => $class_id, 'section_id' => $section_id, 'subject_id' => $subject_id));

            if ($totalRows > $perPage) {
                $totalPages = ceil($totalRows / $perPage);
            } else {
                $totalPages = 1;
            }
            if ($totalRows == 0) {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            } else {
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => INVALID_PAGE_NUMBER
                    );
                } else {
                    $offset = ($page - 1) * $perPage;
                    if ($data = $this->CommonModel->fetch_all_table_Pagination('homework', array('class_id' => $class_id, 'section_id' => $section_id, 'subject_id' => $subject_id), $perPage, $offset,)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                }
                echo json_encode($arr);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
  public function uploadprofilepic()
    {
        $this->validateRequest('POST');
        try {
            $jwtData  = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            if (empty($_FILES['file']['tmp_name'])) {
                $this->response(400, 'Profile picture upload failed');
                return;
            }

            $tmpFile  = $_FILES['file']['tmp_name'];
            $fileName = time() . '_' . preg_replace('/\s+/', '_', $_FILES['file']['name']);

            $post = [
                'folder'   => 'school_' . $branchID . '/student/homework',
                'filename' => pathinfo($fileName, PATHINFO_FILENAME),
                'image'    => new CURLFile(
                    $tmpFile,
                    mime_content_type($tmpFile),
                    $fileName
                )
            ];

            $uploadUrl = rtrim($this->config->item('image_base_url'), '/') . '/upload.php';

            $ch = curl_init($uploadUrl);

            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $post,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_SSL_VERIFYPEER => false // Enable in production if SSL is configured properly
            ]);

            $response = curl_exec($ch);
            if (curl_errno($ch)) {
                $error = curl_error($ch);

                $this->response(500, 'Image picture upload failed: ' . $error);
                return;
            }
            $result = json_decode($response, true);

            if (!empty($result['success'])) {
                $this->response(200, 'photo added successfully', $result['filename']);
            }
            $this->response(400, 'Profile picture upload failed: ' . $result['message'],  $result['filename']);

        } catch (Exception $e) {
            log_message('error', $e->getMessage());
            $this->response(400, 'Profile picture upload failed: ' . $e->getMessage(),  $result['filename']);
        }
    }
    public function submithomework()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $params = $this->getJsonBody();
            $studentID = $jwtData['ID'];
            $date = date("Y-m-d");
            $homeworkID = $params['id'];
            $data = array(
                'homework_id' => $homeworkID,
                'student_id' => $studentID,
                'date' => $date,
                'status' => 'submitted'
            );
            if ($homework_evaluation_id = $this->SuperAdminModel->common_insert('homework_evaluation', $data)) {
                foreach ($params['files'] as $value) {
                    $data1 = array(
                        'homework_evaluation_id' => $homework_evaluation_id,
                        'file    ' => $value,
                    );
                    $data = $this->SuperAdminModel->common_insert('submitted_homework', $data1);
                }
                $arr = array('Status' => "success", 'data' => $data, 'msg' => $this->institutionWord('homework') . " submitted successfully");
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

    public function addHomework()
    {
        $params = $this->validateRequest('POST');
        $header = $this->input->request_headers();
        if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
            $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $staffID = $jwtData['ID'];
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data = array(
                    'class_id' => $params['class_id'],
                    'section_id' => $params['section_id'],
                    'subject_id' => $params['sub_id'],
                    'submit_date' => $params['submission_date'],
                    'homework_date' => $params['homew_date'],
                    'staff_id' => $staffID,
                    'description' => $params['description'],
                    'created_by' => $branchID,
                    'document' => $params['file'],
                    'batch_id' => $params['batch_id'],
                );
                if ($result = $this->CommonModel->data_insert('homework', $data)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $result, "msg" => HOMWORK_SUBMITTED_SUCCESSFULL);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
        echo json_encode($arr);
    }
    public function updateHomework()
    {
        $params = $this->validateRequest('POST');
        if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
            $arr = array('Status' => "Success", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                $staffID = $jwtData['ID'];
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data = array(
                    'class_id' => $params['class_id'],
                    'section_id' => $params['section_id'],
                    'subject_id' => $params['sub_id'],
                    'submit_date' => $params['submission_date'],
                    'homework_date' => $params['homew_date'],
                    'staff_id' => $staffID,
                    'description' => $params['description'],
                    'created_by' => $branchID,
                    'document' => $params['file'],
                    'batch_id' => $params['batch_id']
                );
                if (
                    ($image = $this->CommonModel->getimagebyID('document', 'homework', array('id' => $params['id'])))
                    && !empty(trim((string) $image[0]['document']))
                    && $params['file'] != $image[0]['document']
                ) {
                    $fileToDelete = 'uploads/student/homework/' . $image[0]['document'];
                    if (file_exists($fileToDelete)) {
                        unlink($fileToDelete);
                    }
                }
                if ($result = $this->CommonModel->data_update('homework', $data, array('id' => $params['id']))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $result, "msg" => $this->institutionWord('homework') . " added Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
            }
        }
    }
    public function showHomeWork()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $id = $this->input->get('id');
            if ($result = $this->CommonModel->fetch_all_table_new('homework', array('id' => $id))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $result, "msg" => $this->institutionWord('homework') . " added Successfully");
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
    public function deleteHomework($id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();

            if (
                ($image = $this->CommonModel->getimagebyID('document', 'homework', array('id' => $id)))
                && !empty(trim((string) $image[0]['document']))
            ) {
                $fileToDelete = 'uploads/student/homework/' . $image[0]['document'];
                if (file_exists($fileToDelete)) {
                    unlink($fileToDelete);
                }
            }
            if ($result = $this->CommonModel->data_remove('homework', array('id' => $id))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $result, "msg" => $this->institutionWord('homework') . " Deleted Successfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
    public function submissionDetails()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $subject_id = $this->input->get('subject_id');
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $totalRows = $this->CommonModel->fetch_all_table_RowCount('homework', array('class_id' => $class_id, 'section_id' => $section_id, 'subject_id' => $subject_id));

            if ($totalRows > $perPage) {
                $totalPages = ceil($totalRows / $perPage);
            } else {
                $totalPages = 1;
            }
            if ($totalRows == 0) {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            } else {
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => INVALID_PAGE_NUMBER
                    );
                } else {
                    $offset = ($page - 1) * $perPage;
                    if ($data = $this->CommonModel->fetch_all_table_Pagination('homework', array('class_id' => $class_id, 'section_id' => $section_id, 'subject_id' => $subject_id), $perPage, $offset,)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                        );
                    } else {
                        http_response_code('400');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                }
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
}
