<?php
if (!defined('BASEPATH')) {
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
        $this->load->library('ImageUploadService');
    }
    public function addstudent()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $params = $this->getJsonBody();
            if ($this->respondForExistingStudentIdentifiers($params, $branchID)) {
                return;
            }
            $inserted_id = $this->CommonModel->data_insert('students', $this->buildStudentData($branchID));
            if (!$inserted_id) {
                return;
            }

            if (!$this->CommonModel->data_insert('student_session', $this->buildStudentSessionData($branchID, $inserted_id))) {
                http_response_code('200');
                echo json_encode(array('Status' => "failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN));
                die;
            }

            if ($this->CommonModel->data_insert('student_history', $this->buildStudentHistoryData($inserted_id))) {
                http_response_code('200');
                echo json_encode(array('Status' => "Success", 'data' => array('student_id' => $inserted_id), "msg" => "Student Admission Step 1 Basic Information Is Completed"));
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }

    private function respondForExistingStudentIdentifiers(array $params, int $branchID): bool
    {
        $check_uniqueEc = array('ec_no' => $params['ec_no'], 'created_by' => $branchID);
        if ($this->CommonModel->checkIsExist('students', $check_uniqueEc)) {
            echo json_encode(array('status' => 'failed', 'msg' => 'EC No is Already Exist'));
            return true;
        }

        $check_uniqueadmission_no = array('admission_no' => $params['admission_no'], 'created_by' => $branchID);
        if ($this->CommonModel->checkIsExist('students', $check_uniqueadmission_no)) {
            echo json_encode(array('status' => 'failed', 'msg' => ADMISSION_NUMBER_SHOULD_BE_UNIQUE));
            return true;
        }

        return false;
    }

    private function buildStudentData(int $branchID): array
    {
        return array(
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
            'UDISE' => $this->input->post('apaarr_no'),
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
            'single_girl' => $this->getStudentFlagValue('singleGirl'),
            'specially_abled' => $this->getStudentFlagValue('Speciallyabled'),
            'EWS' => $this->getStudentFlagValue('BelongingtotheEWS'),
            'steps' => 1,
            'is_active' => 'yes',
            'created_by' => $branchID
        );
    }

    private function buildStudentSessionData($branchID, $inserted_id): array
    {
        return array(
            'fk_createdby' => $branchID,
            'session_id' => $this->input->post('session_id'),
            'ec_no' => $this->input->post('ec_no'),
            'mc_no' => 1,
            'is_active' => 'yes',
            'student_id' => $inserted_id,
            'class_id' => $this->input->post('class_id'),
            'section_id' => $this->input->post('section_id'),
        );
    }

    private function buildStudentHistoryData(int $inserted_id): array
    {
        return array(
            'student_id' => $inserted_id,
            'session_id' => $this->input->post('session_id'),
            'class_id' => $this->input->post('class_id'),
            'section_id' => $this->input->post('section_id'),
            'admission_date' => $this->input->post('admission_date'),
        );
    }

    private function getStudentFlagValue(string $fieldName): string
    {
        $value = $this->input->post($fieldName);
        if (!isset($value) || empty($value)) {
            return 'No';
        }

        return $value;
    }

    public function getLastRollNumber()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $branchID = $jwtData['branchID'];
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

    public function addstudentSetp2()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $params = $this->getJsonBody();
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
                    'username' => $params['guardian_phone'],
                    'password' => getRandomPassword(10, 10, true),
                    'role' => 'student',
                    'is_active' => 'yes'
                );
                http_response_code('200');
                $this->CommonModel->data_insert('users', $student_login);
                $arr = array('Status' => "Success", 'data' => array('student_id' => $params['student_id']), "msg" => "Student Admission Step 1 Basic Information Is Completed");
            } else {
                http_response_code('200');
                $arr = array('Status' => "failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }

            echo json_encode($arr);
            return;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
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
            $cash_ledger_id = $cash_ledger ? $cash_ledger['id'] : 1;
            $bank_ledger_id = $bank_ledger ? $bank_ledger['id'] : 2;
            $admission_fee_ledger_id = $admission_fee_ledger ? $admission_fee_ledger['id'] : 8;

            $payment_mode_id = $this->Account_model->get_payment_mode_id_by_name(
                $params['payment_type']
            );

            // Cash basis: only the amount actually received is posted.
            // Unpaid dues are booked when collected (see FessStatement admission_due).
            $received_amount = round(max(0.0, (float)$params['recived_payment']), 2);
            if ($received_amount <= 0) {
                return null;
            }

            $is_cash = strtolower(trim((string)$params['payment_type'])) === 'cash';
            $payment_ledger_id = $is_cash ? $cash_ledger_id : $bank_ledger_id;

            $voucher_type = 'Receipt';
            $accounting_entries = [
                [
                    'ledger_id' => $payment_ledger_id,
                    'amount' => $received_amount,
                    'entry_type' => 'Dr',
                    'line_narration' => $payment_status === 'paid' ? 'Admission fees received' : 'Partial admission fees received'
                ],
                [
                    'ledger_id' => $admission_fee_ledger_id,
                    'amount' => $received_amount,
                    'entry_type' => 'Cr',
                    'line_narration' => 'Admission fees income'
                ]
            ];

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
        } catch (Exception $e) {
            log_message('error', 'Accounting Service Error: ' . $e->getMessage());
        }

        return $voucher_id;
    }

    public function addstudentStep3()
    {
        $this->validateRequest('POST');
        $header = $this->input->request_headers();
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
            $postData = $this->getJsonBody();
            $params = $postData['arg'];
            $admissionFeesdetails = $params['admissionFeesdetails'];
            $previous_due = (float)$params['previous_due'];
            $previous_due_description = $params['previous_due_description'];
            if (count($admissionFeesdetails) === 0) {
                echo json_encode(array('status' => 'failed', 'msg' => 'Admission Fees Details is Requried'));
                die;
            }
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
                'payment_date' => $receipt_date // date('Y-m-d H:i:s'),
            );
            if ($admission_insert_data = $this->StudentModel->student_Admission_emi($insert_array, $params['emi'], $collect_fess, $admissionFeesdetails, $previous_due, $previous_due_description, $active_session)) {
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

    public function editprofile()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $params = $this->getJsonBody();
            $uploadfile = $params['image'];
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
    public function uploadprofilepic()
    {
        $this->validateRequest('POST');
        $result = array('filename' => '');
        try {
            $jwtData  = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $folderPath = 'school_' . $branchID . '/student/profile';
            $result = $this->imageuploadservice->uploadRequestFile($folderPath);
            if (!empty($result['success'])) {
                $this->response(200, 'profile photo', $result['filename']);
            }
            $this->response((int) $result['status_code'], 'Profile picture upload failed: ' . $result['message'], $result['filename']);
        } catch (Exception $e) {
            log_message('error', $e->getMessage());
            $this->response(400, 'Profile picture upload failed: ' . $e->getMessage(), $result['filename']);
        }
    }
   
    public function studentlist()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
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

    public function studentsearchbyClassSection()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $active_session = $jwtData['active_session'];
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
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
    public function studentsearchbyKeywords()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $active_session = $jwtData['active_session'];
            $page = $this->input->get('page');
            $perPage = (int) $this->input->get('per_page') ?: 10;
            $key = $this->input->get('key');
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

    public function searchByecno()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $active_session = $jwtData['active_session'];
            $page = (int) $this->input->get('page') ?: 1;
            $perPage = (int) $this->input->get('per_page') ?: 10;
            $ecNo = trim((string) $this->input->get('ec_no'));
            if ($ecNo === '') {
                http_response_code(400);
                echo json_encode(array('Status' => "Failed", 'data' => [], 'msg' => 'ec_no is required'));
                return;
            }
            $totalRows = $this->StudentModel->getstudentTotalRowsByEcNo($branchID, $ecNo, $active_session);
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
                    if ($data = $this->StudentModel->fetchstudentByEcNo($branchID, $offset, $perPage, $ecNo, $active_session)) {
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

    public function studentsearchbyClass()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
            $branchID = $jwtData['branchID'];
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
            $params = $params = $this->getJsonBody();
            $studentID = $params['id'];
            $check_uniqueEc = array('ec_no' => $params['ec_no'], 'created_by' => $branchID);
            $check_uniqueadmission_no = array('admission_no' => $params['admission_no'], 'created_by' => $branchID);
            if ($data = $this->CommonModel->checkIsExistEdit('students', $check_uniqueEc, $studentID)) {
                echo json_encode(array('status' => 'failed', 'msg' => 'EC No is Already Exist'));
                die;
            } elseif ($this->CommonModel->checkIsExistEdit('students', $check_uniqueadmission_no, $studentID)) {
                echo json_encode(array('status' => 'failed', 'msg' => 'Admission Number should be Unique'));
                die;
            } else {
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
                    'UDISE' => $this->input->post('apaarr_no'),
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
                    die;
                }

                if ($image = $this->CommonModel->getimagebyID('image,signature', 'students', array('id' => $studentID))) {
                    if (!empty($image[0]['image']) && $params['image'] != $image[0]['image']) {
                        $fileToDelete = 'uploads/student/profile/' . $image[0]['image'];
                        if (file_exists($fileToDelete)) {
                            unlink($fileToDelete);
                        }
                    }
                    if (!empty($image[0]['signature']) && $params['signature'] != $image[0]['signature']) {
                        $fileToDelete = 'uploads/student/profile/' . $image[0]['signature'];
                        if (file_exists($fileToDelete)) {
                            unlink($fileToDelete);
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
                if ($this->CommonModel->data_update('student_session', $student_session, array('student_id' => $studentID, 'session_id' => $active_session))) {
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
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $params  = $this->getJsonBody();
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
            $params = $params = $this->getJsonBody();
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

    public function deleteStudent(int $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->CommonModel->data_update('students', array('is_active' => 'no'), array('id' => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
            echo json_encode($arr);
        }
    }

    /**
     * DELETE api/branchapi/student/permanentDeleteStudent/{id}
     * Removes the student and all of their data for good. Branch admin only, and the
     * student must already be deactivated via deleteStudent.
     */
    public function permanentDeleteStudent(int $id)
    {
        $this->validateRequest('DELETE');
        $jwtData = $this->requireJwtData();
        if (($jwtData['role'] ?? '') !== 'school') {
            $this->response(403, 'Only the branch admin can permanently delete a student');
        }

        $this->load->library('StudentPermanentDeleteService');
        try {
            $result = $this->studentpermanentdeleteservice->delete($id, (int) $jwtData['ID'], (int) $jwtData['ID'], 'admin');
        } catch (RuntimeException $e) {
            $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 500;
            $this->response($code, $e->getMessage());
        }
        $this->response(200, 'Student permanently deleted', $result);
    }

    public function studentdataforStep1()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $params = $this->getJsonBody();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $active_session = $jwtData['active_session'];

            $id = $params['id'];
            if ($data = $this->StudentModel->studentdata($id, $branchID, $active_session)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Student data for step 1");
            } else {
                $arr = array('Status' => "failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
            return;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }

    public function studentdataforStep2()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $params = $this->getJsonBody();
            $active_session = $jwtData['active_session'];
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

    public function skipstep3()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
                    die;
                } else {
                    http_response_code('200');
                    echo json_encode(array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND));
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
            }
        }
    }

    public function studentdataforStep3()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $params = $this->getJsonBody();
            $branchID = $jwtData['branchID'];
            $data = $this->StudentModel->getCourseofStudent($params['id'], $branchID);
            if (!$data) {
                http_response_code('200');
                echo json_encode(array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND));
                return;
            }

            $data = $this->prepareStudentStep3Courses($data, $params['id'], $branchID);
            http_response_code('200');
            echo json_encode(array('Status' => "Success", 'data' => $data));
            return;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }

    private function prepareStudentStep3Courses(array $courses, $studentID, $branchID): array
    {
        foreach ($courses as &$course) {
            $course = $this->prepareStudentStep3Course($course, $studentID, $branchID);
        }
        unset($course);

        return $courses;
    }

    private function prepareStudentStep3Course(array $course, $studentID, $branchID): array
    {
        $course['fees_list'] = $this->getStudentStep3FeesList($course['id'], $branchID);
        $course['emi'] = $this->getStudentStep3EmiList($studentID, $branchID, $course['admission_detailsID']);

        return $course;
    }

    private function getStudentStep3FeesList($courseID, $branchID): array
    {
        $feesList = array();
        $feesdata = $this->StudentModel->getCourseFeesstructure($courseID, $branchID);
        if (!$feesdata) {
            return $feesList;
        }

        foreach ($feesdata as $fee) {
            $feesList[] = array(
                'name' => $fee['title'],
                'amount' => $fee['amount']
            );
        }

        return $feesList;
    }

    private function getStudentStep3EmiList($studentID, $branchID, $admissionID): array
    {
        $emiList = array();
        $emiData = $this->StudentModel->getemaiStructure($studentID, $branchID, $admissionID);
        if (!$emiData) {
            return $emiList;
        }

        foreach ($emiData as $emi) {
            $emiList[] = $emi;
        }

        return $emiList;
    }
    public function promotestudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            try {
                $jwtData = $this->getJwtData();
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                $params = $this->getJsonBody();
                $session_id = $params['session_id'];
                $class_id = $params['class_id'];
                $students = $params['students'];
                if (empty($session_id) || empty($class_id) || empty($students)) {
                    http_response_code('200');
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "Please fill all the fields.");
                    echo json_encode($arr);
                } else {
                    $this->load->helper('university_usage_helper');
                    if (university_enrolled_students($this->db, is_array($students) ? array_column($students, 'student_id') : []) !== []) {
                        $this->response(400, 'University students move to the next semester through University semester registration, not Promote.');
                        return;
                    }
                    if ($this->StudentModel->promotestudent($active_session, $session_id, $class_id, $students, $branchID)) {
                        http_response_code('200');
                        $arr = array('Status' => "success", 'success' => true, 'data' => [], "msg" => "Student Promoted Successfully.");
                        echo json_encode($arr);
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "failed", 'success' => false, 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                        echo json_encode($arr);
                    }
                }
            } catch (Exception $e) {
                http_response_code(400);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
            }
        }
    }
    public function studentHistory()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $section_id = $this->input->get('section_id');
            $class_id = $this->input->get('class_id');
            
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $session = $jwtData['active_session'];      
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
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $class_id = $this->input->post('class_id');
            $section_id = $this->input->post('section_id');
            $active_session = $jwtData['active_session'];
            if (!$this->hasUploadedStudentCsvFile()) {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "please choose a file");
                echo json_encode($arr);
                return;
            }

            if (!$this->isUploadedStudentCsvXlsx()) {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "please upload xlsx file only");
                echo json_encode($arr);
                return;
            }

            $arr = $this->processStudentCsvUpload(
                $_FILES['file']['tmp_name'],
                $branchID,
                $class_id,
                $section_id,
                $active_session
            );
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    private function hasUploadedStudentCsvFile(): bool
    {
        return isset($_FILES['file']) && !empty($_FILES['file']['name']);
    }

    private function isUploadedStudentCsvXlsx(): bool
    {
        return pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION) == 'xlsx';
    }

    private function processStudentCsvUpload($file, $branchID, $class_id, $section_id, $active_session): array
    {
        $result = $this->parse_excel_and_insert($file);
        if (empty($result)) {
            return array('Status' => "Failed", 'data' => [], "msg" => "!ohh Someting Went Wrong");
        }

        $all_insert = false;
        foreach ($result as $val) {
            if ($this->isStudentCsvRowEmpty($val)) {
                continue;
            }
            $rowResponse = $this->processStudentCsvUploadRow($val, $branchID, $class_id, $section_id, $active_session);
            if ($rowResponse !== null) {
                return $rowResponse;
            }
            $all_insert = $this->uploadStudentCsvRow($val, $branchID, $class_id, $section_id, $active_session);
        }

        if ($all_insert) {
            return array('Status' => "Success", "msg" => "Student Admission Step 2 Is Completed");
        }

        return array('Status' => "Failed", 'data' => [], "msg" => "!ohh Someting Went Wrong");
    }

    private function isStudentCsvRowEmpty(array $val): bool
    {
        foreach ($val as $fieldValue) {
            if ($fieldValue !== null && trim((string) $fieldValue) !== '') {
                return false;
            }
        }

        return true;
    }

    private function processStudentCsvUploadRow(array $val, $branchID, $class_id, $section_id, $active_session): ?array
    {
        if ($this->hasMissingStudentCsvMandatoryFields($val)) {
            return array(
                'Status' => "Failed",
                'data' => [],
                "msg" => "All mandatory Fileds are requireds"
            );
        }

        return $this->getStudentCsvDuplicateAdmissionResponse($val, $branchID);
    }

    private function hasMissingStudentCsvMandatoryFields(array $val): bool
    {
        return empty($val['firstname']) || empty($val['roll_no']) || empty($val['guardian_phone']) || empty($val['category_id']);
    }

    private function getStudentCsvDuplicateAdmissionResponse(array $val, $branchID): ?array
    {
        $check_uniqueadmission_no = array('admission_no' => $val['admission_no'], 'created_by' => $branchID);
        if ($this->CommonModel->checkIsExist('students', $check_uniqueadmission_no)) {
            return array('status' => 'failed', 'msg' => 'Admission Number should be Unique', 'data' => $check_uniqueadmission_no);
        }

        return null;
    }

    private function uploadStudentCsvRow(array $val, $branchID, $class_id, $section_id, $active_session): bool
    {
        $student_data = $this->buildStudentCsvRowData($val, $branchID);

        return (bool) $this->StudentModel->bulkupload($student_data, $class_id, $section_id, $active_session, $val['password']);
    }

    private function buildStudentCsvRowData(array $val, $branchID): array
    {
        $admission_date = \PHPExcel_Style_NumberFormat::toFormattedString($val['admission_date'], 'YYYY-MM-DD');
        $date_birth = \PHPExcel_Style_NumberFormat::toFormattedString($val['dob'], 'YYYY-MM-DD');

        return array(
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
    }

    private function parse_excel_and_insert($file)
    {
        $objPHPExcel = PHPExcel_IOFactory::load($file);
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
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $class_id = $this->input->get("class");
            $section_id = $this->input->get("section");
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

    public function studentDataExport()
    {
        $this->validateRequest('POST');
        $params = $params = $this->getJsonBody();
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $class_id = $params['class'];
            $section_id = $params['section'];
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

    public function getLaststudentRollnumber()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            if ($data = $this->StudentModel->getLaststudentRollnumber($branchID)) {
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

        echo json_encode($arr);
    }
    public function getAdmissionNumber()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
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

    public function getstudenttransferCertificateList()
    {
        $this->validateRequest('GET');
        try {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $section_id = $this->input->get('section_id');
            $class_id = $this->input->get('class_id');
            
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $session = $jwtData['active_session'];      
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

    public function addSibling()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $student_id = $this->input->post('student_id');
            $sibling_student_id = $this->input->post('sibling_student_id');
            if ($this->StudentModel->addSibling($student_id, $sibling_student_id)) {
                $arr = array(
                    'Status' => "Success",
                    'msg' => "Record Updated Successfully"
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'msg' => "Ohh Something Went Wrong"
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
        }
    }
    public function siblingList()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $student_id = $this->input->get('student_id');
            if ($all_sibling = $this->StudentModel->siblingList_student_id($student_id)) {
                $studentid_data = [];
                foreach ($all_sibling as  $value) {
                    array_push($studentid_data, $value['student_id']);
                    $data = $this->StudentModel->siblingList_student_id($value['student_id']);
                    $s_ids = array_column($data, 'student_id');
                    foreach ($s_ids as  $s_id) {
                        array_push($studentid_data, $s_id);
                    }
                }
                $student_ids = array_unique($studentid_data);
                $data = $this->StudentModel->siblingListAll($student_ids, $student_id);
                $arr = array(
                    'Status' => "Success",
                    'data' => $data
                );
            } else {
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
    public function addStudentMedicineDetails()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $data = array(
                'fk_student_id' => $this->input->post('student_id'),
                'date_time' => $this->input->post('date_time'),
                'notes' => $this->input->post('notes'),
                'medicine' => $this->input->post('medicine')
            );
            if ($this->CommonModel->data_insert('student_health_report', $data)) {
                $arr = array(
                    'Status' => "Success",
                    'data' => $data
                );
            } else {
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
    public function StudentMedicineDetails()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $student_id = $this->input->get('student_id');
            if ($data = $this->StudentModel->StudentMedicineDetails($student_id)) {
                $arr =  $data;
            } else {
                $arr = array();
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }
    public function allStudentMedicineDetails()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            if ($data = $this->StudentModel->allStudentMedicineDetails($branchID, $class_id, $section_id)) {
                $arr = array(
                    'Status' => "Success",
                    'data' => $data
                );
            } else {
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
    public function studentAuthorizedPersons()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $unique_id = random_int(10000000, 99999999);
            $arr = array(
                'fk_student_id' => $this->input->post('student_id'),
                'full_name' => $this->input->post('full_name'),
                'gender' => $this->input->post('gender'),
                'mobile_no' => $this->input->post('mobile_no'),
                'unique_id' => $unique_id,
                'image' => $this->input->post('image'),
                'relation' => $this->input->post('relation'),
                'notes' => $this->input->post('notes'),
                'govt_id_no' => $this->input->post('govt_id_no'),
                'govt_id_file' => $this->input->post('govt_id_file'),
            );

            if ($data = $this->StudentModel->studentAuthorizedPersons($arr)) {
                $arr = array(
                    'Status' => "Success",
                    'data' => $data
                );
            } else {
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
    public function studentAuthorizedPersonslist()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $student_id = $this->input->get('student_id');
            if ($all_sibling = $this->StudentModel->siblingList_student_id($student_id)) {
                $studentid_data = [];
                foreach ($all_sibling as  $value) {
                    array_push($studentid_data, $value['student_id']);
                    $data = $this->StudentModel->siblingList_student_id($value['student_id']);
                    $s_ids = array_column($data, 'student_id');
                    foreach ($s_ids as $s_id) {
                        array_push($studentid_data, $s_id);
                    }
                }
                $student_ids = array_unique($studentid_data);
            } else {
                $student_ids = array($student_id);
            }
            if ($data = $this->StudentModel->studentAuthorizedPersonslist($student_ids)) {
                $arr = array(
                    'Status' => "Success",
                    'data' => $data
                );
            } else {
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
    public function studentGatePass()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->StudentModel->studentGatePass($branchID)) {
                $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    'school_header' => $receipt_info
                );
            } else {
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
    public function studentGatePassList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $offset = ($page - 1) * $perPage;
            $totalRows = $this->StudentModel->studentGatePassCount($branchID);
            if ($totalRows == 0) {
                echo json_encode(array('status' => 200, 'data' => [], 'message' => NO_DATA_FOUND));
                return;
            }
            $totalPages = ceil($totalRows / $perPage);
            if ($data = $this->StudentModel->studentGatePassList($branchID, $perPage, $offset)) {
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    'school_header' => $receipt_info,
                    'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    'message' => 'No data found.'
                );
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }
    public function updateStudentGatePass()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $id = $this->input->post('student_gatepass_id');
            $update_arr = array();
            $expected_return_date = $this->input->post('expected_return_date_time');
            $reason = $this->input->post('reason');
            $status = $this->input->post('status');
            if (isset($expected_return_date) && $expected_return_date != '') {
                $update_arr['expected_return_date_time'] = $this->input->post('expected_return_date_time');
            }
            if (isset($reason) && $reason != '') {
                $update_arr['reason'] = $this->input->post('reason');
            }
            if (isset($status) && $status != '') {
                $update_arr['status'] = $this->input->post('status');
            }
            if ($this->CommonModel->data_update('student_gatepass', $update_arr, array('id' => $id))) {
                $arr = array('status' => 200, 'data' => [], 'message' => 'Data updated successfully.');
            } else {
                $arr = array('status' => 400, 'data' => [], 'message' => 'Failed to update data.');
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
    }
    public function getstudentInfoDetialsByEcnoMobile()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $keywords = $this->input->get('keywords');
            if ($data = $this->StudentModel->getstudentInfoDetialsByEcnoMobile($branchID, $keywords)) {
                $arr = array('status' => 200, 'data' => $data, 'message' => 'Data updated successfully.');
            } else {
                $arr = array('status' => 200, 'data' => [], 'message' => 'No data found.');
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }

    public function currentSessionStudentlist()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
            $active_session = $jwtData['active_session'];
            $totalRows = $this->StudentModel->getstudentTotalActiveSession($classID, $sectionID, $active_session);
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
            echo json_encode(array('status' => false, 'message' => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
    public function activateStudent()
    {
        $params = $this->validateRequest('POST');
        try {
             $this->getJwtData();
             $student_id = $params['student_id'];
             if($this->CommonModel->data_update('students', array('is_active' => 'yes'), array('id' => $student_id))){
               $this->response(200, "Student Activated Successfully", []);
             }else{
                $this->response(200, "Failed to activate student", []);
             }
        }
        catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => $e->getMessage()));
            return;
        }
       
    }
}
