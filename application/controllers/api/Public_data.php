<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . 'libraries/CreatorJwt.php';

class Public_data extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('AcademyModel');
        $this->load->model('CommonModel');
        $this->load->model('FrontofficeModel');
        $this->load->model('GeneralSettingModel');
        $this->load->model('StudentModel');
        $this->load->model('FeesCollectionModel');
        $this->load->model('LibraryModel');
        $this->load->model('AttendaceModel');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
        $this->load->helper('notification_helper');
        $this->load->model('NotificationModel');
        $this->load->model('ExamModel');
    }

    protected function getSabPaisaLogFilePath()
    {
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'testing' && !empty($GLOBALS['public_data_sabpaisa_log_file'])) {
            return $GLOBALS['public_data_sabpaisa_log_file'];
        }

        return __DIR__ . '/post-data.log';
    }

    protected function executeWhatsappRequest($url)
    {
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'testing') {
            $GLOBALS['public_data_whatsapp_requests'][] = $url;
            return true;
        }

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_HEADER, false);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        return curl_exec($curl);
    }

    public function addenquiry()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if (empty($params['name']) || empty($params['phone']) || empty($params['source'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            }
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['branchID'];
                $userDetails = array(
                    'name'             => $params['name'],
                    'contact'         => $params['phone'],
                    'address'         => $params['address'],
                    'reference'     => $params['reference'],
                    'date'             => $params['date'],
                    'description'     => $params['description'],
                    'note'             => $params['note'],
                    'source'         => $params['source'],
                    'email'         => $params['email'],
                    'class'         => $params['class'],
                    'no_of_child'     => $params['num_child'],
                    'status'         => 'active',
                    'fk_branchID' => $branchID
                );
                if ($data = $this->CommonModel->data_insert('enquiry', $userDetails)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Addmission enquiry data added Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => UNAUTHORIZED_ACCESS);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function getsourceDropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($data = $this->FrontofficeModel->getSourceFrontOffice($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                } else {
                    http_response_code('200');
                    echo json_encode(array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND));
                }
            } else {
                http_response_code('401');
                echo json_encode(array('Status' => "Unauthorized", 'data' => [], "msg" => UNAUTHORIZED_ACCESS));
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function referencedropdown()
    {
        $this->validateRequest('GET');
        $header = $this->input->get('token');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header);
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($data = $this->FrontofficeModel->referencedropdown($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    die;
                } else {
                    http_response_code('200');
                    echo json_encode(array('Status' => "Failed", 'data' => [], "msg" => "No data found"));
                }
            } else {
                http_response_code('401');
                echo json_encode(array('Status' => "Unauthorized", 'data' => [], "msg" => UNAUTHORIZED_ACCESS));
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function classdropdown()
    {
        $this->validateRequest('GET');
        $header = $this->input->get('token');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header);
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($data = $this->AcademyModel->classdropdownlist($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    return;
                } else {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => UNAUTHORIZED_ACCESS);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
            return;
        }
        echo json_encode($arr);
    }

    public function sectiondropdown()
    {
        $this->validateRequest('GET');
        $header = $this->input->get('token');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header);
            $class_id = $this->input->get('class_id');
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($section_details = $this->AcademyModel->searchsectionoftheClass($class_id, $branchID)) {
                    echo json_encode($section_details);
                    return;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No section found");
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => UNAUTHORIZED_ACCESS);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function categoryDropdown()
    {
        $this->validateRequest('GET');
        $header = $this->input->get('token');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header);
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($data = $this->CommonModel->commonDropdown('categories', array("is_active" => "yes", "fk_branchID" => $branchID), 'id as value,category as label')) {
                    http_response_code('200');
                    echo json_encode($data);
                    return;
                } else {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => UNAUTHORIZED_ACCESS);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
            return;
        }

        echo json_encode($arr);
    }

    public function getAdmissionNumber()
    {
        $this->validateRequest('GET');
        $header = $this->input->get('token');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header);
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($admission_number = getnew_Admission_Number($branchID)) {
                    $arr = array('Status' => "Success", 'data' => $admission_number, "msg" => "Here is the new admission number");
                    echo json_encode($arr, JSON_UNESCAPED_SLASHES);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "You have to set school admission number prefix first!!");
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => UNAUTHORIZED_ACCESS);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function addstudentstep1()
    {
       $params =  $this->validateRequest('POST');
        $header = $this->input->post('token');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header);
            if ($jwtData['role'] == 'school') {
                $branchId = $jwtData['ID'];
                $check_uniqueadmission_no = array('admission_no' => $params['admission_no'], 'created_by' => $branchId);
                $check_aadhaar_no = array('aadhaar_number' => $params['aadhaar_number'], 'created_by' => $branchId);
                if ($this->CommonModel->checkIsExist('students', $check_uniqueadmission_no)) {
                    echo json_encode(array('status' => 'failed', 'msg' => 'Admission Number should be Unique'));
                } elseif ($this->CommonModel->checkIsExist('students', $check_aadhaar_no)) {
                    echo json_encode(array('status' => 'failed', 'msg' => 'Aadhaar Number should be Unique'));
                } else {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");

                    $student_data = array(
                        'admission_no' => $this->input->post('admission_no'),
                        'admission_date' => $this->input->post('admission_date'),
                        'firstname' => $this->input->post('firstname'),
                        'lastname' => $this->input->post('lastname'),
                        'mobileno' => $this->input->post('mobileno'),
                        'roll_no' => 0,
                        'dob' => $this->input->post('dob'),
                        'religion' => $this->input->post('religion'),
                        'category_id' => $this->input->post('category_id'),
                        'gender' => $this->input->post('gender'),
                        'blood_group' => $this->input->post('blood_group'),
                        'height' => $this->input->post('height'),
                        'weight' => $this->input->post('weight'),
                        'ec_no' => $this->input->post('ec_no'),
                        'image' => $this->input->post('image'),
                        'email' => $this->input->post('email'),
                        'signature' => $this->input->post('signature'),
                        'otherDoc' => $this->input->post('otherDoc'),
                        'aadhaar_number' => $this->input->post('aadhaar_number'),
                        'steps' => 1,
                        'is_active' => 'yes',
                        'created_by' => $branchId
                    );
                    if ($inserted_id = $this->CommonModel->data_insert('students', $student_data)) {
                        $student_login = array(
                            'created_byadmin' => $branchId,
                            'user_id' => $inserted_id,
                            'username' => 'std' . $inserted_id,
                            'password' => getRandomPassword(10, 10, true),
                            'role' => 'student',
                            'is_active' => 'yes'
                        );
                        $student_session = array(
                            'fk_createdby' => $branchId,
                            'fk_batch_id' => $this->input->post('batch_id'),
                            'session_id' => $this->input->post('session_id'),
                            'ec_no' => $this->input->post('ec_no'),
                            'mc_no' => 1,
                            'is_active' => 'yes',
                            'student_id' => $inserted_id,
                            'class_id' => $this->input->post('class_id'),
                            'section_id' => '',
                        );
                        $student_history = array(
                            'student_id' => $inserted_id,
                            'session_id' => $this->input->post('session_id'),
                            'class_id' => $this->input->post('class_id'),
                            'section_id' => '',
                            'admission_date' => $this->input->post('admission_date'),
                        );
                        if (
                            $this->CommonModel->data_insert('student_session', $student_session)
                            && $this->CommonModel->data_insert('student_history', $student_history)
                            && $this->CommonModel->data_insert('users', $student_login)
                        ) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => array('student_id' => $inserted_id), "msg" => "Student Admission Step 1 Basic Information Is Completed");
                        }
                    }
                    echo json_encode($arr);
                    die;
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => UNAUTHORIZED_ACCESS);
                echo json_encode($arr);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function addstudentSetp2()
    {
        $params   = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $student_data = array(
                    'father_name' => $params['father_name'],
                    'father_phone' => $params['father_phone'],
                    'father_occupation' => $params['father_occupation'],
                    'mother_name' => $params['mother_name'],
                    'mother_phone' => $params['mother_phone'],
                    'guardian_phone' => $params['guardian_phone'],
                    'guardian_name' => $params['guardian_name'],
                    'mother_occupation' => $params['mother_occupation'],
                    'address' => $params['address'],
                    'Profile_status' => 'Pending',
                    'steps' => 2,
                );
                if ($this->CommonModel->data_update('students', $student_data, array('id' => $params['student_id']))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => array('student_id' => $params['student_id']), "msg" => "Student Admission Step 1 Basic Information Is Completed");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
                die;
            } else {
                http_response_code('401');
                $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
                echo json_encode($arr);
                die;
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
            return;
        }
    }

    public function getfeescollection()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($params['token']);
            if (empty($params['admission_number']) || empty($params['dob']) || empty($params['user_name'])) {
                echo json_encode(array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD));
                die;
            }
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['branchID'];
                if ($student = $this->StudentModel->checkStudentwithUser_name($params['user_name'], $branchID)) {
                    $studentID = $student[0]['user_id'];
                    if ($data = $this->StudentModel->checkStudentwithadd_dob($params['admission_number'], $params['dob'], $studentID, $branchID)) {
                        $feesDetails = $this->getStudentFeesDetails($branchID, $studentID, $data[0]['class_id'], $data[0]['session_id']);
                        echo json_encode($feesDetails);
                    } else {
                        echo json_encode(array('Status' => "Failed", 'data' => [], "msg" => "Please Enter correct admission number or date of birth"));
                        die;
                    }
                } else {
                    http_response_code('401');
                    echo json_encode(array('Status' => "Failed", 'data' => [], "msg" => "No student present with this username"));
                    die;
                }
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
            return;
        }
    }
    protected function getStudentFeesDetails($branchID, $student_id, $class, $academy_session_id)
    {
        $fees_helper = new Feeshelper();
        $todayDate = Date("Y-m-d");

        $latedata = $this->CommonModel->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
        $searchDate = date('Y-m-d');

        if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
            return array('Status' => "Success", "msg" => "Please enter all required fields");
        }

        $session_details = $this->CommonModel->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
        $session_end = $session_details[0]['end_date'];
        $upcoming_fees = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
        $getStudentFeesDetailsData = $this->FeesCollectionModel->getStudentFeesDetails($branchID, $student_id);
        $getStudentFeesDetails = array();

        foreach ($getStudentFeesDetailsData as $emidata) {
            if ($emidata['status'] == 'due') {
                if ($todayDate > $emidata['emi_date']) {
                    $datetime1 = new DateTime($todayDate);
                    $datetime2 = new DateTime($emidata['emi_date']);
                    $difference = $datetime1->diff($datetime2);
                    $nodays = $difference->days;
                    if ($latedata > 0) {
                        $late_fine = $latedata[0]['fine_type'];
                        $fine_amount = $latedata[0]['fine_amount'];
                        $emidata['late_fine'] = $nodays * $fine_amount;
                    }
                } else {
                    $emidata['late_fine'] = 0;
                }
            } else {
                $emidata['late_fine'] = 0;
            }
            array_push($getStudentFeesDetails, $emidata);
        }

        $getStudentinformation = $this->FeesCollectionModel->getStudentinformation($branchID, $student_id);
        $getPaidRecipt = $this->FeesCollectionModel->getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id);

        foreach ($getPaidRecipt as $key => $receipt) {
            $get_paid = $this->FeesCollectionModel->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
            $getPaidRecipt[$key]["children"] = $get_paid;
        }

        usort($upcoming_fees, function ($a, $b) {
            return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
        });

        if (count($getStudentinformation) > 0 || count($getStudentFeesDetails) || count($upcoming_fees) || count($getPaidRecipt)) {
            return array('Status' => "Success", "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $upcoming_fees, "Paid_fees" => $getPaidRecipt);
        } else {
            return array('Status' => "failed", 'message' => "No Data Found");
        }
    }

    public function getactiveSession()
    {
        $this->validateRequest('GET');
        $header = $this->input->get('token');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header);
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($data = $this->CommonModel->commonDropdown('settings', array("fk_branchId" => $branchID), 'session_id')) {
                    http_response_code('200');
                    echo json_encode($data);
                } else {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
            return;
        }
    }
    public function sendStudentPushNotifcation()
    {
        $this->validateRequest('GET');
        $title = $this->input->get('title');
        $message = $this->input->get('message');
        $student_id = $this->input->get('student_id');
        $branchID = $this->input->get('branchID');
        if ($student_token = $this->NotificationModel->getpushNotificationStudentById($branchID, $student_id)) {
            if (count($student_token) > 0) {
                pushnotification($title, $message, $student_token, 'NoticeBoard', $branchID);
            }
        } else {
            echo json_encode(array("Status" => "Failed", "Message" => "No student found"));
        }
        echo json_encode(array("Status" => "Success", "Message" => "Notification processed"));
    }

    public function sendNotifications()
    {
        $this->validateRequest('GET');
        $header = $this->input->get('token');
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header);
            $branchID = $jwtData['branchID'];
            $currentDate = date('Y-m-d');
            $notifications = $this->NotificationModel->getNotificationsByPublishDate($currentDate, $branchID);
            foreach ($notifications as $notification) {
                $title = $notification['title'];
                $message = $notification['message'];
                if ($notification['visible_parent'] == "yes") {
                    $student_token = $this->NotificationModel->getpushNotificationStudent($branchID);
                    if (count($student_token) > 0) {
                        pushnotificationCommunicationNew($title, $message, $student_token, 'NoticeBoard', $branchID);
                    }
                }
                if ($notification['visible_staff'] == "yes") {
                    $roleID = $this->NotificationModel->getstaffRole($notification['id']);
                    if (count($roleID) > 0) {
                        $staff_token = $this->NotificationModel->pushNotificationStaff($branchID, $roleID);
                        if (count($staff_token) > 0) {
                            pushnotification($title, $message, $staff_token, 'NoticeBoard', $branchID);
                        }
                    }
                }
            }
            echo json_encode(array("Status" => "Success", "Message" => "Notification send succesfully"));
        } catch (Exception $e) {
          $this->response(401, $e->getMessage());
        }
    }
    public function getSabPaisaCallBack()
    {
        $payload=  $this->validateRequest('POST');
        $logFile = $this->getSabPaisaLogFilePath();
        $timestamp = date("Y-m-d H:i:s");
        $postData = json_encode($payload, JSON_PRETTY_PRINT);
        $logMessage = "[$timestamp] POST Data:\n$postData\n\n";
        file_put_contents($logFile, $logMessage, FILE_APPEND);
        echo json_encode(array('Status' => 'Success', 'message' => 'POST data logged.'));
    }
    public function studentPushnotification()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method == 'GET') {
            $student_session_id = $this->input->get('student_session_id');
            $branchID = $this->input->get('branchID');
            $dtNow = $this->input->get('dtNow');
            $type = $this->input->get('type');
            $student_session = $this->AttendaceModel->studentsessiondetails($student_session_id, $branchID);
            if (empty($student_session)) {
                echo json_encode(array('Status' => 'Failed', 'msg' => 'Invalid student'));
            }
            $student_name = $student_session[0]['firstname'] . ' ' . $student_session[0]['lastname'];
            if ($type == 'IN') {
                $status = 'reached';
            } else {
                $status = 'left';
            }
            $message = "Dear Parentss, Your child $student_name is  at $status  $dtNow ";
            $token = $student_session[0]['device_token'];
            if ($token != null || !empty($token)) {
                $title = 'Attendance Alert';
                pushnotificationCommunicationNew($title, $message, $token, 'NoticeBoard', $branchID);
            }
            echo json_encode(array('Status' => 'Success', 'message' => $message));
        }
        echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    }

    public function getAbsentIStudentList()
    {
        $branchID = $this->input->get('branchID') ?: 40;
        $exam_date = $this->input->get('exam_date') ?: '2025-09-02';
        $getAbsentIStudentList = $this->AttendaceModel->getAbsentIStudentList($exam_date, $branchID);
        echo json_encode($getAbsentIStudentList ?: array());
    }

    public function studentPushnotification_demo()
    {
        
        $method = $this->input->server('REQUEST_METHOD');
        if ($method == 'GET') {
            $student_session_id = $this->input->get('student_session_id');
            $branchID = $this->input->get('branchID');
            $attandance_date = $this->input->get('attandance_date');
            $dtNow = $this->input->get('dtNow');
            $type = $this->input->get('type');
          
            $student_session = $this->AttendaceModel->studentsessiondetails($student_session_id, $branchID);
            if (empty($student_session)) {
                echo json_encode(array('Status' => 'Failed', 'msg' => 'Invalid student'));
                return;
            }

            $student_name = $student_session[0]['firstname'] . ' ' . $student_session[0]['lastname'];
            $section_id = $student_session[0]['section_id'];
            $class_id = $student_session[0]['class_id'];
            $guardian_phone = $student_session[0]['guardian_phone'];
            $message = $this->input->get('message');
            $token = $student_session[0]['device_token'];

            switch ($type) {
                case "all":
                    sendSms($message, $guardian_phone, $student_name, $dtNow);
                    sendWhatsapp($branchID, $message, $guardian_phone);
                    if ($token != null || !empty($token)) {
                        $title = 'Attendance Alert';
                        pushnotificationCommunicationNew($title, $message, $token, 'NoticeBoard', $branchID);
                    }
                    break;

                case "sms":
                    sendSms($message, $guardian_phone, $student_name, $dtNow);
                    if ($token != null || !empty($token)) {
                        $title = 'Attendance Alert';
                        pushnotificationCommunicationNew($title, $message, $token, 'NoticeBoard', $branchID);
                    }
                    break;

                case "wp":
                    sendWhatsapp($branchID, $message, $guardian_phone);
                    if ($token != null || !empty($token)) {
                        $title = 'Attendance Alert';
                        pushnotificationCommunicationNew($title, $message, $token, 'NoticeBoard', $branchID);
                    }
                    break;

                case "notification":
                    if ($token != null || !empty($token)) {
                        $title = 'Attendance Alert';
                        pushnotificationCommunicationNew($title, $message, $token, 'NoticeBoard', $branchID);
                        //pushnotification($title, $message, $token, 'NoticeBoard', $branchID);
                    }
                    break;

                default:
                    echo json_encode(array('Status' => 'Failed', 'msg' => 'Invalid payload'));
                    return;
            }

            echo json_encode(array('Status' => 'Success', 'message' => $message));
            return;
        }

        echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    }


     public function studentPushnotification_device()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method == 'GET') {
            $student_session_id = $this->input->get('student_session_id');
            $branchID = $this->input->get('branchID');
            $attandance_date = $this->input->get('attandance_date');
            $dtNow = $this->input->get('dtNow');
            $type = $this->input->get('type');
            $token = $this->input->get('token');
            $guardian_phone = $this->input->get('guardian_phone');
            $student_name = $this->input->get('student_name');
            $message = $this->input->get('message');
            $filename = $this->input->get('filename');
         /// testNotification("ssssssss", $message, $token, 'NoticeBoard', $branchID);
          
            switch ($type) {
                case "all":
                    
                    sendSms($message, $guardian_phone, "", "");
                     sendWhatsapp($branchID, $message, $guardian_phone);
                     if ($token != null || !empty($token)) {
                        $title = 'Attendance Alert';
                        pushnotificationCommunicationNewFileName($title, $message, $token, 'NoticeBoard', $branchID, $filename);
                    }
                    break;

                case "sms":
                     
                    sendSms($message, $guardian_phone, "", "");
                    if ($token != null || !empty($token)) {
                        $title = 'Attendance Alert';
                        pushnotificationCommunicationNewFileName($title, $message, $token, 'NoticeBoard', $branchID, $filename);
                    }
                    break;

                case "wp":
                    
                   sendWhatsapp($branchID, $message, $guardian_phone);
                    if ($token != null || !empty($token)) {
                        $title = 'Attendance Alert';
                        pushnotificationCommunicationNewFileName($title, $message, $token, 'NoticeBoard', $branchID, $filename);
                    }
                    break;

                case "notification":
                   
                    if ($token != null || !empty($token)) {
                        $title = 'Attendance Alert';
                         pushnotificationCommunicationNewFileName($title, $message, $token, 'NoticeBoard', $branchID, $filename);
                    }
                    break;

                default:
                    echo json_encode(array('Status' => 'Failed', 'msg' => 'Invalid payload'));
                    return;
            }

            //echo json_encode(array('Status' => 'Success', 'message' => $message));
            return;
        }

        echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    }
}
