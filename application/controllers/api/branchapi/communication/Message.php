<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';

class Message extends MY_Controller
{
    private const BHASHSMS_BASE_URL = 'https://bhashsms.com/api/sendmsgutil.php';
    private const BHASHSMS_USER = 'kolkatainterbwa';
    private const BHASHSMS_PASS = '123456';
    private const BHASHSMS_SENDER = 'BUZWAP';
    private const BHASHSMS_PRIORITY = 'wa';
    private const BHASHSMS_STYPE = 'normal';

    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('NotificationModel');
        $this->load->helper('notification_helper');
        $this->load->helper('whatsapp_helper');
    }

    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $params = $this->getJsonBody();
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = "";
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($params !== null) {
                    if (empty($params['message'])) {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => REQUIRED_FIELD);
                    } else {
                        $status = false;
                        $message = $params['message'];
                        $title = $params['title'];
                        $notficationData = array(
                            "message" => $params['message'],
                            "is_class" => $params['is_class'],
                            "is_individual" => $params['is_individual'],
                            "fk_staffID" => $staffID,
                            "fk_branchID" => $branchID
                        );
                        if ($notificationID = $this->CommonModel->data_insert('messages', $notficationData)) {
                            $status = true;
                            if ($params['is_individual'] == "1" && array_key_exists('student_ids', $params)) {

                                $student_data = $this->NotificationModel->getpushNotificationByStudentIds($branchID, $params['student_ids']);
                                $student_token = array_column($student_data, 'device_token');
                                $student_phone = array_column($student_data, 'guardian_phone');
                                if ($branchID == '17990') {
                                    $this->sendBhashSmsWhatsappMessage($student_phone, $message);
                                }
                                if (count($student_token) > 0) {
                                    $this->load->library('PushNotificationQueue');
                                    $this->pushnotificationqueue->dispatch((int) $branchID, (string) $title, (string) $message, 'NoticeBoard', ['type' => 'student_ids', 'ids' => array_values((array) $params['student_ids'])], ['module' => 'messages', 'id' => (int) $notificationID], (string) $jwtData['ID']);
                                }
                                $this->load->library('WhatsAppNotificationQueue');
                                $this->whatsappnotificationqueue->dispatch((int) $branchID, 'message', (string) $title, (string) $message, ['type' => 'student_ids', 'ids' => array_values((array) $params['student_ids'])], ['module' => 'messages', 'id' => (int) $notificationID], (string) $jwtData['ID']);
                                foreach ($params['student_ids'] as $val) {
                                    $roledata = array(
                                        'message_id' => $notificationID,
                                        'student_id' => $val
                                    );
                                    if ($this->CommonModel->data_insert('individual_message', $roledata)) {
                                        $status = true;
                                    }
                                }
                            } elseif ($params['is_individual'] == "1" && array_key_exists('staff_ids', $params)) {
                                if (count($params['staff_ids']) > 0) {
                                    $this->load->library('PushNotificationQueue');
                                    $this->pushnotificationqueue->dispatch((int) $branchID, (string) $title, (string) $message, 'NoticeBoard', ['type' => 'staff_ids', 'ids' => array_values((array) $params['staff_ids'])], ['module' => 'messages', 'id' => (int) $notificationID], (string) $jwtData['ID']);
                                    $this->load->library('WhatsAppNotificationQueue');
                                    $this->whatsappnotificationqueue->dispatch((int) $branchID, 'message', (string) $title, (string) $message, ['type' => 'staff_ids', 'ids' => array_values((array) $params['staff_ids'])], ['module' => 'messages', 'id' => (int) $notificationID], (string) $jwtData['ID']);
                                }
                                foreach ($params['staff_ids'] as $val) {
                                    $roledata = array(
                                        'message_id' => $notificationID,
                                        'staff_id' => $val
                                    );
                                    if ($this->CommonModel->data_insert('individual_message', $roledata)) {
                                        $status = true;
                                    }
                                }
                            } elseif ($params['is_class'] == "1" &&  count($params['classArr']) > 0) {

                                $class_id = $params['classArr'][0]['class_id'];
                                $section_ids = $params['classArr'][0]['section_ids'];
                                $student_data = $this->NotificationModel->getpushNotificationBydeviceTokenByClassSection($branchID, $class_id, $section_ids);
                                $student_token = array_column($student_data, 'device_token');
                                $student_phone = array_column($student_data, 'guardian_phone');
                                if ($branchID == '17990') {
                                    $this->sendBhashSmsWhatsappMessage($student_phone, $message);
                                }
                                if (count($student_token) > 0) {
                                    $this->load->library('PushNotificationQueue');
                                    $this->pushnotificationqueue->dispatch((int) $branchID, (string) $title, (string) $message, 'NoticeBoard', ['type' => 'class_sections', 'class_id' => (int) $class_id, 'section_ids' => array_values((array) $section_ids)], ['module' => 'messages', 'id' => (int) $notificationID], (string) $jwtData['ID']);
                                }
                                $this->load->library('WhatsAppNotificationQueue');
                                $this->whatsappnotificationqueue->dispatch((int) $branchID, 'message', (string) $title, (string) $message, ['type' => 'class_sections', 'class_id' => (int) $class_id, 'section_ids' => array_values((array) $section_ids)], ['module' => 'messages', 'id' => (int) $notificationID], (string) $jwtData['ID']);


                                foreach ($params['classArr'] as $value) {
                                    foreach ($value['section_ids'] as $val) {
                                        $roledata = array(
                                            'message_id' => $notificationID,
                                            'class_id' => $value['class_id'],
                                            'section_id' => $val
                                        );
                                        if ($this->CommonModel->data_insert('class_message', $roledata)) {
                                            $status = true;
                                        }
                                    }
                                }
                            }
                            if ($status) {
                                http_response_code('200');
                                $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Notification send successfully");
                                echo json_encode($arr);
                                exit;
                            } else {
                                http_response_code('400');
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                            }
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                        }
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }
    }

    private function sendBhashSmsWhatsappMessage(array $studentPhone, string $message): void
    {
        $phones = $this->normalizePhoneList($studentPhone);
        if ($phones === '' || trim($message) === '') {
            return;
        }

        $query = http_build_query([
            'user' => self::BHASHSMS_USER,
            'pass' => self::BHASHSMS_PASS,
            'sender' => self::BHASHSMS_SENDER,
            'phone' => $phones,
            'text' => $message,
            'priority' => self::BHASHSMS_PRIORITY,
            'stype' => self::BHASHSMS_STYPE,
        ]);

        $url = self::BHASHSMS_BASE_URL . '?' . $query;
        $curl = curl_init();
        if ($curl === false) {
            log_message('error', 'BhashSMS init failed.');
            return;
        }

        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $response = curl_exec($curl);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($response === false) {
            log_message('error', 'BhashSMS request failed: ' . $curlError);
        }
    }

    private function normalizePhoneList(array $studentPhone): string
    {
        $phones = [];

        foreach ($studentPhone as $phone) {
            $digits = preg_replace('/\D+/', '', (string) $phone);
            if ($digits === null || $digits === '') {
                continue;
            }

            $phones[] = $digits;
        }

        $phones = array_values(array_unique($phones));

        return implode(',', $phones);
    }

    public function Whatsapp()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $params = $this->getJsonBody();
            $attchement = $this->input->post('image');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = "";
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($params !== null) {
                    if (empty($params['message'])) {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
                    } else {
                        $status = false;
                        $message = $this->input->post('message');
                        $title = $this->input->post('title');
                        $notficationData = array(
                            "message" => $this->input->post('message'),
                            "is_class" => $this->input->post('is_class'),
                            "is_individual" => $this->input->post('is_individual'),
                            "fk_staffID" => $staffID,
                            "fk_branchID" => $branchID
                        );
                        if ($notificationID = $this->CommonModel->data_insert('messages', $notficationData)) {
                            $status = true;
                            if ($params['is_individual'] == "1" && array_key_exists('student_ids', $params)) {
                                $guardian_phones = $this->NotificationModel->getStudentPhoneNo($branchID, $params['student_ids']);
                                if (count($guardian_phones) > 0) {
                                    foreach ($guardian_phones as $key => $phone) {
                                        sendWhatsappMessage($title, $message, $phone, $branchID, $attchement);
                                    }
                                }
                                foreach ($params['student_ids'] as $val) {
                                    $roledata = array(
                                        'message_id' => $notificationID,
                                        'student_id' => $val
                                    );
                                    if ($this->CommonModel->data_insert('individual_message', $roledata)) {
                                        $status = true;
                                    }
                                }
                            } elseif ($params['is_individual'] == "1" && array_key_exists('staff_ids', $params)) {
                                if (count($params['staff_ids']) > 0) {
                                    $phones_nos = $this->NotificationModel->phoneNoStaffIds($branchID, $params['staff_ids']);
                                    if (count($phones_nos) > 0) {
                                        foreach ($phones_nos as $key => $phone) {
                                            sendWhatsappMessage($title, $message, $phone, $branchID, $attchement);
                                        }
                                    }
                                }
                                foreach ($params['staff_ids'] as $val) {
                                    $roledata = array(
                                        'message_id' => $notificationID,
                                        'staff_id' => $val
                                    );
                                    if ($this->CommonModel->data_insert('individual_message', $roledata)) {
                                        $status = true;
                                    }
                                }
                            } elseif ($params['is_class'] == "1" &&  count($params['classArr']) > 0) {

                                $class_id = $params['classArr'][0]['class_id'];
                                $section_ids = $params['classArr'][0]['section_ids'];


                                $guardian_phones = $this->NotificationModel->getPhoneNoClassSection($branchID, $class_id, $section_ids);
                                if (count($guardian_phones) > 0) {
                                    foreach ($guardian_phones as $key => $phone) {
                                        sendWhatsappMessage($title, $message, $phone, $branchID, $attchement);
                                    }
                                }


                                foreach ($params['classArr'] as $value) {
                                    foreach ($value['section_ids'] as $val) {
                                        $roledata = array(
                                            'message_id' => $notificationID,
                                            'class_id' => $value['class_id'],
                                            'section_id' => $val
                                        );
                                        if ($this->CommonModel->data_insert('class_message', $roledata)) {
                                            $status = true;
                                        }
                                    }
                                }
                            }
                            if ($status) {
                                http_response_code('200');
                                $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Notification send successfully");
                                echo json_encode($arr);
                                exit;
                            } else {
                                http_response_code('400');
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry please try again");
                            }
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry please try again");
                        }
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all data field");
                }
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
            echo json_encode($arr);
        }
    }
    public function studentsearchbyName()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $key = $this->input->get('key');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $key = $this->input->get('name');
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->NotificationModel->getStudentname($branchID, $key)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
            
        }
    }
    public function studentDropdownbyClass()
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
                $class_id = $this->input->get("class");
                $section_id = $this->input->get("section");
                if ($student_data = $this->NotificationModel->studentDropdown($branchID, $section_id, $class_id)) {
                    http_response_code('200');
                    echo json_encode($student_data);
                    exit;
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", "data" => []);
                    http_response_code('200');
                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }
    }
    public function staffsearchbyname()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $key = $this->input->get('name');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $key = $this->input->get('name');
                $role = $this->input->get('role');
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->NotificationModel->fetchstafftable($branchID, $key, $role)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
            echo json_encode($arr);
        }
    }
    public function uploadFile()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $file_path = 'uploads/communication/whatsapp/';
            if ($_FILES['file']['name'] != '') {
                if (!is_dir($file_path)) {
                    mkdir($file_path, 0777);
                }
                $time = time();
                $config['upload_path'] = $file_path;
                $originalName = isset($_FILES['file']['name']) ? $_FILES['file']['name'] : '';
                $sanitizedName = preg_replace('/\s+/', '_', $originalName);
                $config['file_name'] = $time . $sanitizedName;
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf|DOC|';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = true;
                $config['encrypt_name'] = false;
                $config['remove_spaces'] = false;

                $this->load->library('upload', $config);

                if (!is_dir($config['upload_path'])) {
                    die("THE UPLOAD DIRECTORY DOES NOT EXIST");
                }
                if (!$this->upload->do_upload('file')) {
                    echo "error";
                    die;
                } else {
                    $this->upload->initialize($config);
                    $source_image = realpath($file_path . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = true;
                    $config['maintain_ratio']  = false;
                    $config['new_image']       =    $file_path . $config['file_name'];
                    $config['thumb_marker']    = '';
                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "profile photo"
                );
            } else {
                $arr = array('Status' => "Success", 'data' => [], "msg" => "something is wrong");
            }
            echo json_encode($arr);
        }
    }
    public function createWhatsappGroup()
    {
       $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $chatId = md5($branchID);
            $name = $params['name'];
            $type = $params['type'];
            if ($type == 'Staff') {
                $staff_id = $params['staff_id'];
                $member_data = $this->NotificationModel->getmemberforWhatsapp($branchID, $staff_id);
                $group_type = 'Staff';
            } else {
                $class_id = $params['class_id'];
                $section_id = $params['section_id'];
                $member_data = $this->NotificationModel->getmemberforWhatsappStudent($branchID, $class_id, $section_id);
                $group_type = 'Student';
            }
            if ($response=createWhatappGroup($name, $chatId, $member_data, $branchID)) {
             
                $group_data = array(
                    'group_name' => $name,
                    'whatsapp_group_id' => $response['group'][0]['id'],
                    'members' => json_encode($member_data),
                    'fk_branchId' => $branchID,
                    'type' => $group_type,
                );
                if ($this->CommonModel->data_insert('whatsapp_groups', $group_data)) {
                    $arr = array('Status' => "Success", 'data' => $group_data, "msg" => "Group created successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Group creation failed");
                }
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "Group creation failed");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function whatappgroupList()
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
                $data = $this->CommonModel->fetch_all_table_new('whatsapp_groups', array('fk_branchId' => $branchID));
                if ($data) {
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Group list fetched successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Group list fetch failed");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }
    }
}
