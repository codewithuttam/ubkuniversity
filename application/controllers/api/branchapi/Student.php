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
class Student extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StudentModel');
        $this->load->helper('main_helper');
        $this->load->model('CommonModel');
        $this->load->model('FeesCollectionModel');
        $this->load->model('Account_model');
        $this->load->library('PHPExcel');
        $this->load->library('AccountingService');
    }
    public function addstudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == "school") {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $params = $this->input->post();
                $check_uniqueEc = array('ec_no' => $params['ec_no'], 'created_by' => $branchID);
                $check_uniqueadmission_no = array('admission_no' => $params['admission_no'], 'created_by' => $branchID);
                if ($this->CommonModel->checkIsExist('students', $check_uniqueEc)) {
                    echo json_encode(array('status' => 'failed', 'msg' => 'EC No is Already Exist'));
                    return;
                } else if ($this->CommonModel->checkIsExist('students', $check_uniqueadmission_no)) {
                    echo json_encode(array('status' => 'failed', 'msg' => 'Admission Number should be Unique'));
                    return;
                }
                else {
                    $singlegirl = $this->input->post('singleGirl');
                    if (!isset($singlegirl) || empty($singlegirl)) {
                        $singlegirl = 'No';
                    }
                    $abled = $this->input->post('Speciallyabled');
                    if (!isset($abled) || empty($abled)) {
                        $abled = 'No';
                    }
                    $esw = $this->input->post('BelongingtotheEWS');
                    if(!isset($esw) || empty($esw)) {
                        $esw = 'No';
                    }
                    $student_data = array(
                        'admission_no' => $this->input->post('admission_no'),
                        'admission_date' => $this->input->post('admission_date'),
                        'firstname' => $this->input->post('firstname'),
                        'lastname' => $this->input->post('lastname'),
                        'mobileno' => $this->input->post('mobileno'),
                        'roll_no' => $this->input->post('roll_no'),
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
                        'caste' => $this->input->post('caste'),
                        'UDISE' => $this->input->post('udise_no'),
                        'signature' => $this->input->post('signature'),
                        'otherDoc' => $this->input->post('otherDoc'),
                        'aadhaar_number' => $this->input->post('aadhaar_number'),
                        'pan_no' => $this->input->post('pan_no'),
                        'last_school_address' => $this->input->post('Addressoflastattendedschool'),
                        'last_school_name' => $this->input->post('Nameoflastattendedschool'),
                        'last_attend_class' => $this->input->post('Class_Last_attended'),
                        'last_school_board' => $this->input->post('Schoolaffiliated'),
                        'transfer_certificate_no' => $this->input->post('Transfer_Certificateno'),
                        'certificate_issue_date' => $this->input->post('Date_of_Issue'),
                        'single_girl' => $singlegirl,
                        'specially_abled' => $abled,
                        'EWS' => $esw,
                        'steps' => 1,
                        'is_active' => 'yes',
                        'created_by' => $branchID
                    );
                    if ($inserted_id = $this->CommonModel->data_insert('students', $student_data)) {
                        
                        $student_session = array(
                            'fk_createdby' => $branchID,
                            'session_id' => $this->input->post('session_id'),
                            'ec_no' => $this->input->post('ec_no'),
                            'mc_no' => 1,
                            'is_active' => 'yes',
                            'student_id' => $inserted_id,
                            'class_id' => $this->input->post('class_id'),
                            'section_id' => $this->input->post('section_id'),
                        );
                        $student_history = array(
                            'student_id' => $inserted_id,
                            'session_id' => $this->input->post('session_id'),
                            'class_id' => $this->input->post('class_id'),
                            'section_id' => $this->input->post('section_id'),
                            'admission_date' => $this->input->post('admission_date'),
                        );
                        if ($this->CommonModel->data_insert('student_session', $student_session)) {
                            if ($this->CommonModel->data_insert('student_history', $student_history)) {
                                
                                    http_response_code('200');
                                    $arr = array('Status' => "Success", 'data' => array('student_id' => $inserted_id), "msg" => "Student Admission Step 1 Basic Information Is Completed");
                                
                            }
                        } else {
                            http_response_code('200');
                            $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                        }
                    }
                    echo json_encode($arr);
                    return;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    public function getLastRollNumber()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $class_id = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }

                if ($data = $this->StudentModel->getlastrollByclassSection($class_id, $section_id, $branchID)) {

                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'message' => 'Roll Number Fetched');
                    echo json_encode($arr);
                    return;
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function addstudentSetp2()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                $params = $this->input->post();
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
                    'annual_income' => $params['annual_income'],
                    'mother_email' => $this->input->post('mother_EMail'),
                    'father_email' => $this->input->post('father_EMail'),
                    'mother_qualification' => $this->input->post('mother_Educational_Qualification'),
                    'father_qualifaction' => $this->input->post('father_Educational_Qualification'),
                    'Profile_status' => 'Pending',
                    'steps' => 2,
                );
                if ($this->CommonModel->data_update('students', $student_data, array('id' => $params['student_id']))) {
                    $student_login = array(
                            'created_byadmin' => $branchID,
                            'user_id' =>  $params['student_id'],
                            'username' =>$params['guardian_phone'],
                            'password' => getRandomPassword(10, 10, true),
                            'role' => 'student',
                            'is_active' => 'yes'
                        );
                    http_response_code('200');
                    $this->CommonModel->data_insert('users', $student_login);
                    $arr = array('Status' => "Success", 'data' => array('student_id' => $params['student_id']), "msg" => "Student Admission Step 1 Basic Information Is Completed");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                }

                echo json_encode($arr);
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    /**
     * Create accounting voucher for student admission fees
     *
     * @param int $branchID
     * @param int $staff_id
     * @param string $receipt_date
     * @param array $params
     * @param array $admission_insert_data
     * @param float $previous_due
     * @param string $payment_status
     * @return int|null
     */
    private function createAccountingVoucher(
        int $branchID,
        int $staff_id,
        string $receipt_date,
        array $params,
        array $admission_insert_data,
        float $previous_due,
        string $payment_status
    ): ?int {
        $voucher_id = null;
        try {
            $cash_ledger = $this->Account_model->get_ledger_by_name(
                'Main Cash Account',
                'asset'
            );
            $bank_ledger = $this->Account_model->get_ledger_by_name(
                'Main Bank Account',
                'asset'
            );
            $admission_fee_ledger = $this->Account_model->get_ledger_by_name(
                'Admission Fee',
                'income'
            );
            $student_receivable_ledger = $this->Account_model->get_ledger_by_name(
                'Student Receivable Account',
                'asset'
            );

            $cash_ledger_id = $cash_ledger ? $cash_ledger['id'] : 1;
            $bank_ledger_id = $bank_ledger ? $bank_ledger['id'] : 2;
            $admission_fee_ledger_id = $admission_fee_ledger ? $admission_fee_ledger['id'] : 8;
            $student_receivable_id = $student_receivable_ledger ? $student_receivable_ledger['id'] : 5;

            $payment_mode_id = $this->Account_model->get_payment_mode_id_by_name(
                $params['payment_type']
            );

            $received_amount = (float)$params['recived_payment'];
            $total_amount = (float)$params['total_fees'] + $previous_due;
            $due_amount = (float)$params['dueamount'];

            $accounting_entries = [];
            $voucher_type = 'Journal';

            if ($payment_status === 'paid') {
                $voucher_type = 'Receipt';
                $accounting_entries = [
                    [
                        'ledger_id' => $cash_ledger_id,
                        'amount' => $received_amount,
                        'entry_type' => 'Dr',
                        'line_narration' => 'Admission fees received'
                    ],
                    [
                        'ledger_id' => $admission_fee_ledger_id,
                        'amount' => $received_amount,
                        'entry_type' => 'Cr',
                        'line_narration' => 'Admission fees income'
                    ]
                ];
            } else {
                $accounting_entries = [
                    [
                        'ledger_id' => $cash_ledger_id,
                        'amount' => $received_amount,
                        'entry_type' => 'Dr',
                        'line_narration' => 'Partial admission fees received'
                    ],
                    [
                        'ledger_id' => $student_receivable_id,
                        'amount' => $due_amount,
                        'entry_type' => 'Dr',
                        'line_narration' => 'Student fees receivable'
                    ],
                    [
                        'ledger_id' => $admission_fee_ledger_id,
                        'amount' => $total_amount,
                        'entry_type' => 'Cr',
                        'line_narration' => 'Admission fees income'
                    ]
                ];
            }

            $voucher_id = $this->accountingservice->createVoucher([
                'voucher_type' => $voucher_type,
                'date' => $receipt_date,
                'branch_id' => $branchID,
                'created_by' => $staff_id,
                'reference_module' => 'admission',
                'reference_id' => $admission_insert_data['addmissionID'],
                'narration' => 'Student admission fees: ' . ($params['notes'] ?? ''),
                'payment_mode_id' => $payment_mode_id,
                'entries' => $accounting_entries
            ]);

            // Optional: Uncomment to save voucher_id back to admission details
            // $this->db->where('id', $admission_insert_data['addmissionID']);
            // $this->db->update('admission_details', ['voucher_id' => $voucher_id]);

        } catch (Exception $e) {
            log_message('error', 'Accounting Service Error: ' . $e->getMessage());
        }

        return $voucher_id;
    }

    public function addstudentStep3()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $postData = $this->getJsonBody();
            $params = $postData['arg'];
            $admissionFeesdetails = $params['admissionFeesdetails'];
            $previous_due = (float)$params['previous_due'];
            $previous_due_description = $params['previous_due_description'];
            if (count($admissionFeesdetails) === 0) {
                echo json_encode(array('status' => 'failed', 'msg' => 'Admission Fees Details is Requried'));
                return;
            }
            $header = $this->input->request_headers();
            if (!empty($params)) {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    /*---------------Need to change if baranch not add it ---------------------*/
                    if ($jwtData['role'] === "school") {
                        $branchID = $jwtData['ID'];
                        $staff_id = $jwtData['ID'];
                        $role_type = 'Branch_manager';
                    } else {
                        $branchID = $jwtData['branchID'];
                        $staff_id = $jwtData['ID'];
                        $role_type = 'Employee';
                    }
                    $active_session = $jwtData['active_session'];

                    $receipt_date = (!empty($params['receipt_date'])) ? $params['receipt_date'] : date('Y-m-d');
                    $payment_status = 'partially_paid';
                    if ($params['dueamount'] == 0) {
                        $payment_status = 'paid';
                    }
                    $insert_array = array(
                        'student_id' => $params['student_id'],
                        'course_id' => $params['course_id'],
                        'course_fees' => $params['total_fees'] + $previous_due,
                        'fk_branchId' => $branchID,
                        'staff_id' => $staff_id,
                        'net_fees' => $params['net_fees'],
                        'discount' => $params['discount'],
                        'due_amount' => $params['dueamount'],
                        'payment_status' => $payment_status,
                        'due_amount_payment_date' => $params['due_amount_payment_date'],
                        'batch_id' => $params['batch_id'],
                        'no_emi' => $params['no_emi'],
                        'session_id' => $active_session,
                    );

                    $collect_fess = array(
                        'payment_type' => $params['payment_type'],
                        'notes' => $params['notes'],
                        'attchement' => $params['attchement'],
                        'emi_discount' => $params['emi_discount'],
                        'status' => $payment_status,
                        'payment_date' => $receipt_date// date('Y-m-d H:i:s'),
                    );
                    if ($admission_insert_data = $this->StudentModel->student_Admission_emi($insert_array, $params['emi'], $collect_fess, $admissionFeesdetails,$previous_due,$previous_due_description,$active_session)) {
                        $payment_reciept = array(
                            'receipt_no' => receiptNumber($branchID),
                            'Fees_info' => 'Admission Fees',
                            'fees_discount' => $params['discount'],
                            'receipt_amount' => $params['recived_payment'],
                            'due_amount' => $params['dueamount'],
                            'receipt_date' =>  $receipt_date,
                            'recived_by' => $staff_id,
                            'role_type' => $role_type,
                            'payment_mode' => $params['payment_type'],
                            'fk_student_id' => $params['student_id'],
                            'fk_branchID' => $branchID,
                            'receipt_type' => 'Course_fees',
                            'payment_status' => $payment_status,
                            'fk_emi_id' => $admission_insert_data['emi_ID'],
                            'academy_session_id' => $active_session,
                            'addmission_id' => $admission_insert_data['addmissionID']
                        );
                        if ($this->FeesCollectionModel->add_receipt_transction($payment_reciept)) {
                            $this->createAccountingVoucher(
                                $branchID,
                                $staff_id,
                                $receipt_date,
                                $params,
                                $admission_insert_data,
                                $previous_due,
                                $payment_status
                            );

                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                "data" => $admission_insert_data['addmissionID']
                            );
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "failed", "data" => []);
                        }
                    } else {
                        http_response_code('400');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Receipt No Genrated...Please Try Download... ");
                    }
                    echo json_encode($arr);
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
        }
    }

    public function editprofile()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $params = $this->getJsonBody();
            $header = $this->input->request_headers();
            $uploadfile = $params['image'];
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $studentID = $jwtData['ID'];
                $data = array(
                    'image' => $uploadfile,
                    'state' => $params['state'],
                    'city' => $params['city'],
                    'pincode' => $params['pincode'],
                );
                if ($data = $this->CommonModel->data_update('students', $data, array('id' => $studentID))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Profile update successfully");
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
    }

    public function uploadprofilepic()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            if ($_FILES['file']['name'] != '') {
                if (!is_dir('uploads/student/profile/')) {
                    mkdir('uploads/student/profile/', 0777, true);
                }
                $time = time();
                $config['upload_path'] = 'uploads/student/profile/';
                $config['file_name'] = $time . $_FILES['file']['name'];
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = TRUE;
                $config['encrypt_name'] = FALSE;
                $config['remove_spaces'] = FALSE;
                $this->load->library('upload', $config);
                if (!is_dir($config['upload_path'])) {
                    mkdir($config['upload_path'], 0777, true);
                }
                if (!$this->upload->do_upload('file')) {
                    $arr = array(
                        'Status' => "failed",
                        'data' => [],
                        "msg" => $this->upload->display_errors()
                    );
                    echo json_encode($arr);
                    return;
                } else {
                    $this->upload->initialize($config);
                    $source_image = realpath('uploads/student/profile/' . $uploadfile);
                    $config['image_library'] = 'gd2';
                    $config['source_image'] = $source_image;
                    $config['create_thumb'] = TRUE;
                    $config['maintain_ratio'] = FALSE;
                    $config['new_image'] = 'uploads/student/profile/' . $time . $_FILES['file']['name'];
                    $config['thumb_marker'] = '';
                    //$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];
                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "profile photo"
                );
            } else {
                $arr = array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => "something is wrong"
                );
            }
            echo json_encode($arr);
        }
    }

    public function studentlist()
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
                $active_session = $jwtData['active_session'];
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $totalRows = $this->StudentModel->getstudentTotalRows($branchID, $classID = null, $sectionID = null, $keyword = null, $active_session);
                $totalPages = ceil($totalRows / $perPage);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->StudentModel->fetchstudenttable($branchID, $offset, $perPage, $classID = null, $sectionID = null, $keyword = null, $active_session)) {

                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function studentsearchbyClassSection()
    {
   
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                $totalRows = $this->StudentModel->getstudentTotalRows($branchID, $classID, $sectionID, null, $active_session);
                $totalPages = ceil($totalRows / $perPage);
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
                        if ($data = $this->StudentModel->fetchstudenttableforList($branchID, $offset, $perPage, $classID, $sectionID, $key = null, $active_session)) {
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
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }
    public function studentsearchbyKeywords()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $key = $this->input->get('key');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                $totalRows = $this->StudentModel->getstudentTotalRows($branchID, $classID = null, $sectionID = null, $key, $active_session);
                $totalPages = ceil($totalRows / $perPage);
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
                        $header = $this->input->request_headers();
                        if ($data = $this->StudentModel->fetchstudenttableforList($branchID, $offset, $perPage, $classID = null, $sectionID = null, $key, $active_session)) {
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
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function studentsearchbyClass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                $totalRows = $this->StudentModel->getstudentTotalRows($branchID, $classID, $sectionID, $active_session);
                $totalPages = ceil($totalRows / $perPage);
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
                        $header = $this->input->request_headers();
                        if ($data = $this->StudentModel->fetchstudenttableforList($branchID, $offset, $perPage, $classID, $sectionID, $active_session)) {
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
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function editstudentstep1()
    {
         $this->validateRequest('POST');
           
            try {
                $jwtData = $this->getJwtData();
                $userID = $jwtData['ID'];
                if ($jwtData['role'] == 'school') {
                   $userType = 'admin';
                   $branchID = $jwtData['ID'];
                } else {
                   $userType = 'staff';
                   $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                $params = $this->input->post();
                $studentID = $params['id'];
                $check_uniqueEc = array('ec_no' => $params['ec_no'], 'created_by' => $branchID);
                $check_uniqueadmission_no = array('admission_no' => $params['admission_no'], 'created_by' => $branchID);
                if ($data = $this->CommonModel->checkIsExistEdit('students', $check_uniqueEc, $studentID)) {
                    echo json_encode(array('status' => 'failed', 'msg' => 'EC No is Already Exist'));
                    return;
                }
                elseif ($this->CommonModel->checkIsExistEdit('students', $check_uniqueadmission_no, $studentID)) {
                    echo json_encode(array('status' => 'failed', 'msg' => 'Admission Number should be Unique'));
                    return;
                } 
                else {
                    $student_data = array(
                        'admission_no' => $this->input->post('admission_no'),
                        'admission_date' => $this->input->post('admission_date'),
                        'firstname' => $this->input->post('firstname'),
                        'lastname' => $this->input->post('lastname'),
                        'mobileno' => $this->input->post('mobileno'),
                        'roll_no' => $this->input->post('roll_no'),
                        'religion' => $this->input->post('religion'),
                        'category_id' => $this->input->post('category_id'),
                        'dob' => $this->input->post('dob'),
                        'gender' => $this->input->post('gender'),
                        'blood_group' => $this->input->post('blood_group'),
                        'height' => $this->input->post('height'),
                        'weight' => $this->input->post('weight'),
                        'ec_no' => $this->input->post('ec_no'),
                        'UDISE' => $this->input->post('udise_no'),
                        'aadhaar_number' => $this->input->post('aadhaar_number'),
                        'pan_no' => $this->input->post('pan_no'),
                        'last_school_address' => $this->input->post('Addressoflastattendedschool'),
                        'last_school_name' => $this->input->post('Nameoflastattendedschool'),
                        'last_attend_class' => $this->input->post('Class_Last_attended'),
                        'last_school_board' => $this->input->post('Schoolaffiliated'),
                        'transfer_certificate_no' => $this->input->post('Transfer_Certificateno'),
                        'certificate_issue_date' => $this->input->post('Date_of_Issue'),
                        'single_girl' => $this->input->post('singleGirl'),
                        'specially_abled' => $this->input->post('Speciallyabled'),
                        'EWS' => $this->input->post('BelongingtotheEWS'),
                        'email' => $this->input->post('email'),
                        'image' => $this->input->post('image'),
                        'signature' => $this->input->post('signature'),
                        'otherDoc' => $this->input->post('otherDoc')
                    );
                    $oldStudent = $this->CommonModel->fetch_all_table_new('students', array('id' => $params['id']));
                    $oldStudentSession = $this->CommonModel->fetch_all_table_new('student_session', array('student_id' => $params['id']));
                    if (!$oldStudent || !$oldStudentSession) {
                        echo json_encode([
                            'Status' => 'Failed',
                            'msg' => 'Student not found'
                        ]);
                        return;
                    }




                    if ($image = $this->CommonModel->getimagebyID('image,signature', 'students', array('id' => $studentID))) {
                        if (!empty($image[0]['image'])) {
                            if ($params['image'] != $image[0]['image']) {
                                $fileToDelete = 'uploads/student/profile/' . $image[0]['image'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                }
                            }
                        }
                        if (!empty($image[0]['signature'])) {
                            if ($params['signature'] != $image[0]['signature']) {
                                $fileToDelete = 'uploads/student/profile/' . $image[0]['signature'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                }
                            }
                        }
                    }
                    $student_session = array(
                        'ec_no' => $this->input->post('ec_no'),
                        'class_id' => $this->input->post('class_id'),
                        'section_id' => $this->input->post('section_id'),
                    );
                    $checkUpdate = false;
                    if ($data = $this->CommonModel->data_update('students', $student_data, array('id' => $studentID))) {
                         $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => $userType,
                        'module'      => 'Student',
                        'action_type' => 'UPDATE',
                        'record_id'   => $params['id'],
                        'old_data'    => $oldStudent[0],
                        'new_data'    => $student_data,
                        'remarks'     => STUDENT_BASIC_INFORMATION_UPDATED
                       ]);
                        $checkUpdate = true;
                    }
                    if ($this->CommonModel->data_update('student_session', $student_session, array('student_id' => $studentID,'session_id'=>$active_session))) {
                        $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => $userType,
                        'module'      => 'Student',
                        'action_type' => 'UPDATE',
                        'record_id'   => $params['id'],
                        'old_data'    => $oldStudentSession[0],
                        'new_data'    => $student_session,
                        'remarks'     => STUDENT_BASIC_INFORMATION_UPDATED
                       ]);
                       
                        $checkUpdate = true;
                    }
                    if ($checkUpdate) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('student_id' => $data), "msg" => "Student Admission Step 1 Basic Information updated");
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('student_id' => $data));
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        
    }

    public function updateEcNo()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = $this->getJsonBody();
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $studentID = $params['id'];
                $ad_no = $params['admission_no'];
                $new_ec_no = $params['ec_no'];

                $parts = explode('/', $ad_no);
                $parts[1] = $new_ec_no;
                $new_ad_no = implode('/', $parts);
                $student_data = array(
                    'admission_no' => $new_ad_no,
                    'ec_no' => $new_ec_no
                );

                $student_session = array(
                    'ec_no' => $params['ec_no']
                );

                $checkUpdate = false;
                if ($data = $this->CommonModel->data_update('students', $student_data, array('id' => $studentID))) {
                    $checkUpdate = true;
                } else {
                    $checkUpdate = false;
                }
                if ($this->CommonModel->data_update('student_session', $student_session, array('student_id' => $studentID))) {
                    $checkUpdate = true;
                } else {
                    $checkUpdate = false;
                }
                if ($checkUpdate) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => array('student_id' => $data), "msg" => "Student's EC Number Updated!");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => array('student_id' => $data), "msg" => "No changes");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function editstudentstep2()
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
                $params = $this->input->post();

                $student_data = array(
                    'father_name' => $this->input->post('father_name'),
                    'father_phone' => $this->input->post('father_phone'),
                    'father_occupation' => $this->input->post('father_occupation'),
                    'mother_name' => $this->input->post('mother_name'),
                    'mother_phone' => $this->input->post('mother_phone'),
                    'guardian_phone' => $this->input->post('guardian_phone'),
                    'mother_occupation' => $this->input->post('mother_occupation'),
                    'guardian_name' => $this->input->post('guardian_name'),
                    'address' => $this->input->post('address'),
                    'annual_income' => $this->input->post('annual_income'),
                    'father_email' => $this->input->post('father_EMail'),
                    'mother_email' => $this->input->post('mother_EMail'),
                    'mother_qualification' => $this->input->post('mother_Educational_Qualification'),
                    'father_qualifaction' => $this->input->post('father_Educational_Qualification'),
                    
                );
                $oldStudent = $this->CommonModel->fetch_all_table_new('students', array('id' => $params['id']));
                 if (!$oldStudent) {
                    echo json_encode([
                        'Status' => 'Failed',
                        'msg' => 'Student not found'
                    ]);

                   return;
                }

                if ($data = $this->CommonModel->data_update('students', $student_data, array('id' => $params['id']))) {
                    $this->CommonModel->data_update('users', array('username' => $this->input->post('guardian_phone')), array('user_id' => $params['id']));
                    $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => $userType,
                        'module'      => 'Student',
                        'action_type' => 'UPDATE',
                        'record_id'   => $params['id'],
                        'old_data'    => $oldStudent[0],
                        'new_data'    => $student_data,
                        'remarks'     => STUDENT_GUARDIAN_DETAIL_UPDATED
                    ]);

                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => array('student_id' => $data), "msg" => "Student Admission Step 2 Basic Information updated");
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => array('student_id' => $params['id']), "msg" => "No changes");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('400');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        
    }

    public function deleteStudent($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_update('students',array('is_active'=>'no'),array('id'=>$id))) {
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
    }

    public function studentdataforStep1()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->getJsonBody();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session=$jwtData['active_session'];

                $id = $params['id'];
                if ($data = $this->StudentModel->studentdata($id, $branchID, $active_session)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Student data for step 1");
                } else {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                }
                echo json_encode($arr);
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    public function studentdataforStep2()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->getJsonBody();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session=$jwtData['active_session'];
                $id = $params['id'];
                if ($data = $this->StudentModel->studentdatastep2($id, $branchID, $active_session)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Student data for step 1");
                } else {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                }
                echo json_encode($arr);
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    public function skipstep3()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            try {
                $header = $this->input->request_headers();
                 $this->objOfJwt->DecodeToken($header['Authorization']);
                $params = $this->getJsonBody();
               
                $update = [
                    'steps' => 3,
                    'Profile_status' => 'Completed'
                ];
                if ($data = $this->CommonModel->data_update('students', $update, array('id' => $params['arg']['student_id']))) {

                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, 'message' => 'Student Registered Successfully!');
                    echo json_encode($arr);
                    return;
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function studentdataforStep3()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params = $this->getJsonBody();
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->StudentModel->getCourseofStudent($params['id'], $branchID)) {
                    foreach ($data as &$course) {
                        $course['fees_list'] = array();
                        $course['emi'] = array();
                        $courseID = $course['id'];
                        $addmissionID = $course['admission_detailsID'];
                        if ($feesdata = $this->StudentModel->getCourseFeesstructure($courseID, $branchID)) {
                            foreach ($feesdata as $fee) {
                                $course['fees_list'][] = array(
                                    'name' => $fee['title'],
                                    'amount' => $fee['amount']
                                );
                            }
                        }
                        if ($emiData = $this->StudentModel->getemaiStructure($params['id'], $branchID, $addmissionID)) {
                            foreach ($emiData as $emi) {
                                $course['emi'][] = $emi;
                            }
                        }
                    }
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                    echo json_encode($arr);
                    return;
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }
        public function promotestudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
                 try {
                    $header = $this->input->request_headers();
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                        $active_session =$jwtData['active_session'];
                        $params = $this->getJsonBody();
                        $session_id = $params['session_id'];
                        $class_id = $params['class_id'];
                        $students = $params['students'];
                        if(empty($session_id) || empty($class_id) || empty($students)){
                            http_response_code('200');
                            $arr = array('Status' => "failed", 'data' => [], "msg" => "Please fill all the fields.");
                            echo json_encode($arr);
                            return;
                        }else{
                                if($this->StudentModel->promotestudent($active_session,$session_id, $class_id, $students,$branchID)){
                                    http_response_code('200');
                                    $arr = array('Status' => "success",'success'=>true, 'data' => [], "msg" => "Student Promoted Successfully.");
                                    echo json_encode($arr);
                                    return;
                                }else{
                                    http_response_code('200');
                                    $arr = array('Status' => "failed", 'success'=>false, 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                                    echo json_encode($arr);
                                    return;
                                }

                        }



                } catch (Exception $e) {
                    http_response_code(400);
                    echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                    return;
                }
            }
    }

    public function studentHistory()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $section_id = $this->input->get('section_id');
            $class_id = $this->input->get('class_id');
            $session = $this->input->get('session_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->StudentModel->getTotalstudentHistory($branchID, $section_id, $class_id, $session);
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
                        if ($data = $this->StudentModel->studentHistory($offset, $perPage, $branchID, $section_id, $class_id, $session)) {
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
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }


    public function uploadstudentbyCSV()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                //print_r($jwtData);return;
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $class_id = $this->input->post('class_id');
                $section_id = $this->input->post('section_id');
                $active_session = $jwtData['active_session'];
                //echo 1111; return;
                if (isset($_FILES["file"]) && !empty($_FILES['file']['name'])) {
                    $ext = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
                    //echo $ext; return;
                    if ($ext == 'xlsx') {

                        $file = $_FILES['file']['tmp_name'];
                        $result = $this->parse_excel_and_insert($file);
                        $all_insert = false;
                        if (!empty($result)) {
                            // echo "<pre>";
                            // print_r($result);return;
                            foreach ($result as $key => $val) {
                                $admission_date = \PHPExcel_Style_NumberFormat::toFormattedString($val['admission_date'], 'YYYY-MM-DD');
                                $date_birth = \PHPExcel_Style_NumberFormat::toFormattedString($val['dob'], 'YYYY-MM-DD');
                                if (empty($val['firstname']) || empty($val['roll_no']) || empty($val['guardian_phone']) || empty($val['category_id'])) {
                                    $arr = array(
                                        'Status' => "Failed",
                                        'data' => [],
                                        "msg" => "All mandatory Fileds are requireds"
                                    );
                                    //echo json_encode($arr); return;
                                } else {
                                    $check_uniqueEc = array('ec_no' => $val['ec_no'], 'created_by' => $branchID);
                                    $check_uniqueadmission_no = array('admission_no' => $val['admission_no'], 'created_by' => $branchID);

                                    if ($this->CommonModel->checkIsExist('students', $check_uniqueadmission_no)) {
                                        $arr = array('status' => 'failed', 'msg' => 'Admission Number should be Unique', 'data' => $check_uniqueadmission_no);
                                        echo json_encode($arr);
                                        return;
                                    } else {

                                        $student_data = array(
                                            'admission_no' => $val['admission_no'],
                                            'admission_date' => $admission_date,
                                            'firstname' => $val['firstname'],
                                            'lastname' => $val['lastname'],
                                            'mobileno' => $val['mobileno'],
                                            'roll_no' => $val['roll_no'],
                                            'dob' => $date_birth,
                                            'religion' => $val['religion'],
                                            'category_id' => $val['category_id'],
                                            'gender' => $val['gender'],
                                            'blood_group' => $val['blood_group'],
                                            'aadhaar_number' => $val['aadhaar_number'],
                                            'ec_no' => $val['ec_no'],
                                            'image' => $val['image'],
                                            'email' => $val['email'],
                                            'is_active' => 'yes',
                                            'created_by' => $branchID,
                                            'father_name' => $val['father_name'],
                                            'father_phone' => $val['father_phone'],
                                            'father_occupation' => $val['father_occupation'],
                                            'mother_name' => $val['mother_name'],
                                            'mother_phone' => $val['mother_phone'],
                                            'guardian_phone' => $val['guardian_phone'],
                                            'guardian_name' => $val['guardian_name'],
                                            'mother_occupation' => $val['mother_occupation'],
                                            'UDISE' => $val['UDISE'],
                                            'address' => $val['address'],
                                            'Profile_status' => 'Pending',
                                            'caste' => $val['caste'],
                                            'steps' => 2,

                                        );
                                        //print_r($student_data);return;
                                        if ($this->StudentModel->bulkupload($student_data, $class_id, $section_id, $active_session, $val['password'])) {
                                            $all_insert = true;
                                        } else {
                                            $all_insert = true;
                                        }
                                    }
                                }
                            }
                            if ($all_insert) {
                                $arr = array('Status' => "Success", "msg" => "Student Admission Step 2 Is Completed");
                            } else {
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "!ohh Someting Went Wrong");
                            }
                        }
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "please upload xlsx file only");
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "please choose a file");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    /*

       if ($_FILES['excel_file']['name']) {
              $config['upload_path'] = './uploads/';
              $config['allowed_types'] = 'xls|xlsx';
              $this->load->library('upload', $config);
              if (!$this->upload->do_upload('excel_file')) {
                  $error = $this->upload->display_errors();
                  echo $error;
              } else {
                  $data = $this->upload->data();
                  $excel_path = $data['full_path'];
                  $excel_data = $this->parse_excel_and_insert($excel_path);
                  echo "<pre>";
                  print_r($excel_data);return;
              }
          } else {
              echo "No file selected";
          }

       */

    private function parse_excel_and_insert($file)
    {
        $objPHPExcel = PHPExcel_IOFactory::load($file);
        //print_r($objPHPExcel);return;
        $cell_collection = $objPHPExcel->getActiveSheet()->getCellCollection();
        $data = array();
        $headers = array();
        foreach ($cell_collection as $cell) {
            $column = $objPHPExcel->getActiveSheet()->getCell($cell)->getColumn();
            $row = $objPHPExcel->getActiveSheet()->getCell($cell)->getRow();
            $data_value = $objPHPExcel->getActiveSheet()->getCell($cell)->getValue();
            if ($row == 1) {
                $headers[$column] = $data_value;
            } else {
                if (!isset($data[$row - 2])) {
                    $data[$row - 2] = array_fill_keys(array_values($headers), '');
                }
                $data[$row - 2][$headers[$column]] = $data_value;
            }
        }
        return $data;
    }


    public function studentDropdown()
    {
        //echo 1111; return;
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $class_id = $this->input->get("class");
                $section_id = $this->input->get("section");
                //print_r($_GET);return;
                if ($student_data = $this->StudentModel->studentDropdown($branchID, $section_id, $class_id)) {
                    http_response_code('200');
                    echo json_encode($student_data);
                    return;
                } else {
                    http_response_code('200');
                    $arr = [];
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    public function studentDataExport()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $params = $this->input->post();
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $class_id = $params['class'];
                $section_id = $params['section'];
                //echo 1;return;
                if ($student_data = $this->StudentModel->exportStudentdata($branchID, $section_id, $class_id)) {
                    http_response_code('200');
                    echo json_encode(array("data" => $student_data, "count" => count($student_data)));
                    return;
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", "data" => []);
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function getLaststudentRollnumber()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->StudentModel->getLaststudentRollnumber($branchID)) {
                    // print_r($data);return;
                    $newrollnumber = $data['roll_no'] + 1;
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $newrollnumber,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
        echo json_encode($arr);
    }
    public function getAdmissionNumber()
    {
        //$main_helper = new Main_helper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
               // $branchID=37;
                    if ($admission_number = getnew_Admission_Number($branchID)) {
                        $arr = array('Status' => "Success", 'data' => $admission_number, "msg" => "Here is the new admission number");
                        echo json_encode($arr, JSON_UNESCAPED_SLASHES);
                        return;
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "You have to set school admission number prefix first!!");
                    }
                
                echo json_encode($arr);
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    public function getstudenttransferCertificateList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $section_id = $this->input->get('section_id');
            $class_id = $this->input->get('class_id');
            $session = $this->input->get('session_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->StudentModel->getstudentLeavelist($branchID, $class_id, $session, $section_id);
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
                        if ($data = $this->StudentModel->getstudentLeavelist($branchID, $class_id, $session, $section_id, $offset, $perPage)) {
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
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function addSibling()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $student_id= $this->input->post('student_id');
                $sibling_student_id= $this->input->post('sibling_student_id');
                //print_r($student_id);return;
                if($this->StudentModel->addSibling($student_id,$sibling_student_id))
                {
                   $arr = array(
                                'Status' => "Success",
                                'msg' => "Record Updated Successfully"
                            );
                }else{
                    $arr = array(
                                'Status' => "Failed",
                                'msg' => "Ohh Something Went Wrong"
                            );
                }
                 echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            //echo json_encode($arr);
        }

    }
    public function siblingList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $student_id = $this->input->get('student_id');
                if($all_sibling=$this->StudentModel->siblingList_student_id($student_id))
                {
                   $studentid_data=[];
                    foreach($all_sibling as $key=>$value)
                    {
                        array_push($studentid_data,$value['student_id']);
                        $data=$this->StudentModel->siblingList_student_id($value['student_id']);
                         $s_ids = array_column($data, 'student_id');
                         foreach($s_ids as $key=>$s_id)
                         {
                            array_push($studentid_data,$s_id);
                         }
                    }
                    $student_ids = array_unique($studentid_data);
                    $data=$this->StudentModel->siblingListAll($student_ids,$student_id);
                         $arr = array(
                                'Status' => "Success",
                                'data' => $data
                            );
                }
                else{
                    $arr = array(
                                'Status' => "Failed",
                                'data' => []
                            );
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }

    }
    public function addStudentMedicineDetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                 $data= array(
                  'fk_student_id'=>$this->input->post('student_id'),    
                  'date_time'=>$this->input->post('date_time'),    
                  'notes'=>$this->input->post('notes'),    
                  'medicine'=>$this->input->post('medicine')
                );
                if($this->CommonModel->data_insert('student_health_report',$data))
                {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data
                    );
                }else{
                    $arr = array(
                        'Status' => "Failed",
                        'data' => []
                    );
                }
                
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }

    }
    public function StudentMedicineDetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                  $student_id = $this->input->get('student_id');
                  if($data=$this->StudentModel->StudentMedicineDetails($student_id))
                  {
                    $arr =  $data;
                  }else{
                    $arr = array();
                  }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }

    }
    public function allStudentMedicineDetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $class_id = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                  if($data=$this->StudentModel->allStudentMedicineDetails($branchID,$class_id,$section_id))
                  {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data
                    );

                  }else{
                    $arr = array(
                        'Status' => "Failed",
                        'data' => []
                    );
                  }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }

    }
    public function studentAuthorizedPersons()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $unique_id = random_int(10000000, 99999999);
                    $arr= array(
                        'fk_student_id'=>$this->input->post('student_id'),
                        'full_name'=>$this->input->post('full_name'),
                        'gender'=>$this->input->post('gender'),
                        'mobile_no'=>$this->input->post('mobile_no'),
                        'unique_id'=>$unique_id,
                        'image'=>$this->input->post('image'),
                        'relation'=>$this->input->post('relation'),
                        'notes'=>$this->input->post('notes'),
                        'govt_id_no'=>$this->input->post('govt_id_no'),
                        'govt_id_file'=>$this->input->post('govt_id_file'),
                    );
                
                  if($data=$this->StudentModel->studentAuthorizedPersons($arr))
                  {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data
                    );
                  }else{
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'message' => 'Failed to add authorized person.'
                    );
                  }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }
    public function studentAuthorizedPersonslist(){
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $student_id = $this->input->get('student_id');

                if($all_sibling=$this->StudentModel->siblingList_student_id($student_id))
                {
                   $studentid_data=[];
                    foreach($all_sibling as $key=>$value)
                    {
                        array_push($studentid_data,$value['student_id']);
                        $data=$this->StudentModel->siblingList_student_id($value['student_id']);
                         $s_ids = array_column($data, 'student_id');
                         foreach($s_ids as $key=>$s_id)
                         {
                            array_push($studentid_data,$s_id);
                         }
                    }
                    $student_ids = array_unique($studentid_data);
                 //    print_r($student_ids);
                }else{
                        $student_ids = array($student_id);
                }
                
                if($data=$this->StudentModel->studentAuthorizedPersonslist($student_ids))
                {
                    $arr = array(
                        'Status' => "Success",    
                        'data' => $data
                    );
                }else{
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'message' => 'Failed to get authorized persons.'
                    );
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }    
    }
    public function studentGatePass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if($data=$this->StudentModel->studentGatePass($branchID))
                {
                    $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $arr = array(
                        'Status' => "Success",    
                        'data' => $data,
                        'school_header'=>$receipt_info
                    );
                }else{
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'message' => 'Failed to get authorized persons.'
                    );
                }
              }
             catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
             echo json_encode($arr);

    }
   }
    public function studentGatePassList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
            //$branchID=32;
            $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $offset = ($page - 1) * $perPage;
            $totalRows=$this->StudentModel->studentGatePassCount($branchID);
            //echo $totalRows; return;
            if($totalRows==0)
            {
                echo json_encode(array('status' => 200,'data'=>[], 'message' => 'No data found.'));return;
                
            }
                $totalPages = ceil($totalRows / $perPage);   
                if($data=$this->StudentModel->studentGatePassList($branchID,$perPage,$offset))
                {
                    $arr = array(
                        'Status' => "Success",    
                        'data' => $data,
                        'school_header'=>$receipt_info,
                        'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                    );
                }else{
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'message' => 'No data found.'
                    );
                }
              }
             catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
             echo json_encode($arr);

    }
   }
   public function updateStudentGatePass()
   {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $id=$this->input->post('student_gatepass_id');
                $update_arr=array();
                $expected_return_date=$this->input->post('expected_return_date_time');
                $reason=$this->input->post('reason');
                $status=$this->input->post('status');
                if(isset($expected_return_date) && $expected_return_date!='')
                {
                    $update_arr['expected_return_date_time']=$this->input->post('expected_return_date_time');
                }
                if(isset($reason) && $reason!='')
                {
                    $update_arr['reason']=$this->input->post('reason');
                }
                if(isset($status) && $status!='')
                {
                    $update_arr['status']=$this->input->post('status');
                }
                if($this->CommonModel->data_update('student_gatepass',$update_arr,array('id'=>$id)))
                {
                    $arr=array('status' => 200,'data'=>[], 'message' => 'Data updated successfully.');
                }else{
                    $arr=array('status' => 400,'data'=>[], 'message' => 'Failed to update data.');
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
        }
   }
   public function getstudentInfoDetialsByEcnoMobile()
   {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //$branchID=77;
                $keywords=$this->input->get('keywords');
                //echo $keywords;return;
                if($data=$this->StudentModel->getstudentInfoDetialsByEcnoMobile($branchID,$keywords))
                {
                    $arr=array('status' => 200,'data'=>$data, 'message' => 'Data updated successfully.');
                }else{
                    $arr=array('status' => 200,'data'=>[], 'message' => 'No data found.');
                }
                  
              }
             catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
             echo json_encode($arr);

      }

   }

    public function currentSessionStudentlist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
           
            $header = $this->input->request_headers();
            try {
               $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $active_session= $jwtData['active_session'];
                $totalRows = $this->StudentModel->getstudentTotalActiveSession($classID, $sectionID, $active_session);
                //echo $totalRows; return;
                $totalPages = ceil($totalRows / $perPage);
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
                        if ($data = $this->StudentModel->cureentSessionStudentList($offset, $perPage, $classID, $sectionID, $active_session)) {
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
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }
}
