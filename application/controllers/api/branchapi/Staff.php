<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

class Staff extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StaffModel');
        $this->load->model('CommonModel');
        $this->load->model('StaffShiftHistoryModel');
        $this->load->helper('main_helper');
        $this->load->helper('shift_helper');
    }

    public function addstaffbasicdetails()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $email = isset($params["email"]) ? $params["email"] : '';
            if (empty($params["emp_number"]) || empty($params["role"]) || empty($params["f_name"]) || empty($params["gender"]) || empty($params["dob"]) || empty($email)) {
                 $arr = array('Status' => "Failed",  "msg" =>"Please Enter all required fields.");
            }
            $check_uniqueEmp = array('employee_id' => $params['emp_number'], 'fk_branchID' => $branchID);
            if ($this->CommonModel->checkIsExist('staff', $check_uniqueEmp)) {
                $arr = array('Status' => "Failed",  "msg" => "Employee Number Already Exist");
            }

            $user_password = getRandomPassword(10, 10, true);
            $data_insert = array(
                'password' => password_hash($user_password, PASSWORD_DEFAULT),
                'fk_roleid' => $params["role"],
                'qualification' => $params["education"],
                'employee_id' => $params["emp_number"],
                'shift_id' => is_array($params['shift_id']) ? implode(',', $params['shift_id']) : $params['shift_id'],
                'department' => $params["department"],
                'designation' => $params["designation"],
                'name' => $params["f_name"],
                'contact_no' => $params["contact_no"],
                'email' => $email,
                'dob' => date("Y-m-d", strtotime($params["dob"])),
                'date_of_joining' => date("Y-m-d", strtotime($params["doj"])),
                'address' => $params["address"],
                'pan_no' => $this->input->post('pan_no'),
                'adhar_no' => $this->input->post('adhar_no'),
                'image' => isset($params["file"]) ? $params["file"] : '',
                'surname' => $params["l_name"],
                'gender' => $params["gender"],
                'blood_group' => $params["bloodGroup"],
                'fk_branchID' => $branchID,
                'is_active' => 1,
                'steps' => '1'
            );
            if ($staffID = $this->StaffModel->add_staff($data_insert, $branchID)) {
                $primaryShiftId = primary_shift_id($data_insert['shift_id']);
                if ($primaryShiftId !== null) {
                    $this->StaffShiftHistoryModel->createAssignment([
                        'fk_branchID'    => $branchID,
                        'staff_id'       => $staffID,
                        'shift_id'       => $primaryShiftId,
                        'effective_from' => $data_insert['date_of_joining'],
                        'effective_to'   => null,
                        'created_by'     => $jwtData['ID'] ?? null
                    ]);
                }
                $data_insert['ID'] = $staffID;
                $data_insert['Password'] = $user_password;
                $arr = array('Status' => "Success", 'data' => $data_insert, "msg" => "staff added successfully");
            } else {

                $arr = array('Status' => "Failed",  "msg" => "staff already exist");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function addstaffExperience()
    {
        $params = $this->validateRequest('POST');
        if (!empty($params)) {
            if (empty($params['experience'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->getJwtData();
                    $branchID = $jwtData['branchID'];
                    $staffID = $params['staff_id'];
                    foreach ($params['experience'] as $value) {
                        $data = array(
                            'name' => $value['name'],
                            'fk_staffID' => $staffID,
                            'fk_branchID' => $branchID,
                            'from_date' => $value['from'],
                            'to_date' => $value['to'],
                            'image' => $value['image'],
                        );
                        if ($subjectID = $this->StaffModel->addexperiance($data, $staffID)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $subjectID,
                                "msg" => "Staff experience added Successfully"
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "No user found");
                        }
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
        } else {
            $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
        }
        echo json_encode($arr);
    }

    public function addstaffpayroll()
    {
        $params = $this->validateRequest('POST');
        $allowances = $this->input->post('Allowances');
        $dedection = $this->input->post('Dedection');
        $allowancesArr = json_decode($allowances, true);
        $dedectionArr = json_decode($dedection, true);
        $allowance_dedection_array = array_merge($allowancesArr, $dedectionArr);
        $basic_pay = $this->input->post('basic_pay');
        $declarationPERyear = $this->input->post('declarationPERyear');
        $amount = $this->input->post('amount');
        $type = $this->input->post('type');
        $salary_type = $this->input->post('salary_type');
        if (empty($basic_pay) || empty($declarationPERyear) || empty($amount)) {
            $arr = array(
                'Status' => "Success",
                'data' => [],
                "msg" => REQUIRED_FIELD
            );
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                $staff_ID = $this->input->post('staff_id');
                if ($type == "Permanent" && ($blocked = $this->universityPayBlocked((int) $branchID, (int) $staff_ID, $basic_pay)) !== null) {
                    http_response_code('409');
                    echo json_encode(array('Status' => "Failed", 'data' => [], "msg" => $blocked));
                    return;
                }
                if ($type == "Permanent") {
                    $data_insert = array(
                        'fk_staffID'     => $staff_ID,
                        'fk_branchID'     => $branchID,
                        'basic_pay'             => $basic_pay,
                        'it_declarationPERyear'     => $declarationPERyear,
                        'net_amount'                 => $amount,
                        'type'    => $type
                    );
                } elseif ($type == "Nonpermanent") {
                    $data_insert = array(
                        'fk_staffID'     => $staff_ID,
                        'fk_branchID'     => $branchID,
                        'net_amount'     => $basic_pay,
                        'type'            => $type,
                        'salary_type'    => $salary_type
                    );
                }
                if ($this->StaffModel->add_payroll($data_insert, $allowance_dedection_array, $branchID, $staff_ID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Payroll added succesfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Exist", 'data' => [], "msg" => "Please try again later");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
        echo json_encode($arr);
    }
    public function stafflist()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $totalRows = $this->CommonModel->getTotalRowsWithconduction('staff', array('fk_branchID' => $branchID, 'status' => 'Active'));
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
                    if ($data = $this->StaffModel->stafflist($branchID, $offset, $perPage)) {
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

    public function staffsearchbyRole()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page', true);
        $perPage = $this->input->get('per_page', true);
        $role_id = $this->input->get('role_id', true);
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $totalRows = $this->StaffModel->getTotalRowsofstaffAll($branchID, $role_id);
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
                    if ($data = $this->StaffModel->fetchstafftableall($branchID, $offset, $perPage, $role_id)) {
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

    public function staffsearchbyKeywords()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        $key = $this->input->get('key');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $totalRows = $this->StaffModel->getTotalRowsofstaffbykeyword($branchID, $key);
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
                    if ($data = $this->StaffModel->fetchstafftableall($branchID, $offset, $perPage, $role = null, $key)) {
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

    public function editstaffbasicdetails()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $id = $params["staff_id"];
            $email = $params["email"];
            if (($blocked = $this->universityCareerBlocked((int) $branchID, (int) $id, $params)) !== null) {
                http_response_code('409');
                echo json_encode(array('status' => 'failed', 'msg' => $blocked));
                return;
            }
            if (empty($params["emp_number"]) || empty($params["role"]) || empty($params["f_name"]) || empty($params["gender"]) || empty($params["dob"]) || empty($email)) {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                $check_uniqueEmail = array('email' => $email, 'fk_branchID' => $branchID);
                $check_uniqueEmp = array('employee_id' => $params['emp_number'], 'fk_branchID' => $branchID);
                if ($this->CommonModel->checkIsExistEdit('staff', $check_uniqueEmp, $id)) {
                    echo json_encode(array('status' => 'failed', 'msg' => 'Employee number is Already Exist'));
                    return;
                } elseif ($this->CommonModel->checkIsExistEdit('staff', $check_uniqueEmail, $id)) {
                    echo json_encode(array('status' => 'failed', 'msg' => 'This Email ID Already Exist'));
                    return;
                } else {
                    $newShiftIdRaw = is_array($params['shift_id']) ? implode(',', $params['shift_id']) : $params['shift_id'];
                    $newPrimaryShiftId = primary_shift_id($newShiftIdRaw);
                    $oldStaffRow = $this->StaffModel->getstaffData_byid($id);
                    $oldPrimaryShiftId = primary_shift_id($oldStaffRow ? $oldStaffRow[0]['shift_id'] : null);
                    $shiftEffectiveFrom = null;

                    if ($newPrimaryShiftId !== null && $newPrimaryShiftId !== $oldPrimaryShiftId) {
                        if (!empty($params['shift_effective_from'])) {
                            $shiftEffectiveFromTs = strtotime($params['shift_effective_from']);
                            if ($shiftEffectiveFromTs === false) {
                                echo json_encode(array('status' => 'failed', 'msg' => 'shift_effective_from must be a valid date.'));
                                return;
                            }
                            $shiftEffectiveFrom = date('Y-m-d', $shiftEffectiveFromTs);
                        } else {
                            $shiftEffectiveFrom = date('Y-m-d');
                        }

                        $currentAssignment = $this->StaffShiftHistoryModel->getCurrentOpen($branchID, (int) $id);
                        if ($currentAssignment !== null && $shiftEffectiveFrom < $currentAssignment['effective_from']) {
                            echo json_encode(array('status' => 'failed', 'msg' => 'shift_effective_from cannot be earlier than the current assignment\'s effective_from (' . $currentAssignment['effective_from'] . ').'));
                            return;
                        }
                    }

                    $data_insert = array(
                        'fk_roleid'     => $params["role"],
                        'qualification'     => $params["education"],
                        'employee_id'     => $params["emp_number"],
                        'department'     => $params["department"],
                        'designation'     => $params["designation"],
                        'name'             => $params["f_name"],
                        'shift_id' => $newShiftIdRaw,
                        'contact_no'     => $params["contact_no"],
                        'email'         => $email,
                        'dob'             => date("Y-m-d", strtotime($params["dob"])),
                        'date_of_joining'         => date("Y-m-d", strtotime($params["doj"])),
                        'address'                 => $params["address"],
                        'surname'                 => $params["l_name"],
                        'pan_no' => $this->input->post('pan_no'),
                        'adhar_no' => $this->input->post('adhar_no'),
                        'gender'                 => $params["gender"],
                        'image'                 => $params["file"],
                        'blood_group'            => $params["bloodGroup"],
                        'signature' => $params["signature"]??null,
                    );

                    if ($image = $this->CommonModel->getimagebyID('image', 'staff', array('id' => $id))) {
                        if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                            if ($params['file'] != $image[0]['image']) {
                                $fileToDelete = 'uploads/staff/Profile_picture/' . $image[0]['image'];
                                if (file_exists($fileToDelete)) {
                                    unlink($fileToDelete);
                                }
                            }
                        }
                    }
                    $checkUpdate = false;
                    if ($this->CommonModel->data_update('staff', $data_insert, array('id' => $id))) {
                        $checkUpdate = true;
                    }

                    if ($shiftEffectiveFrom !== null) {
                        $historyResult = $this->StaffShiftHistoryModel->changeAssignment(
                            $branchID,
                            (int) $id,
                            $newPrimaryShiftId,
                            $shiftEffectiveFrom,
                            $jwtData['ID'] ?? null
                        );

                        if (!empty($historyResult['error'])) {
                            echo json_encode(array('status' => 'failed', 'msg' => $historyResult['error']));
                            return;
                        }
                    }

                    if ($checkUpdate) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('staff_id' => $id), "msg" => "Step 1 Basic Information updated");
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('staff_id' => $id), "msg" => "No changes");
                    }
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }

    public function editstaffExperience()
    {
        $params = $this->validateRequest('POST');
        if (!empty($params)) {
            if (empty($params['experience'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->getJwtData();
                    $branchID = $jwtData['branchID'];
                    $staffID = $params['staff_id'];
                    $checkUpdate = false;
                    $this->StaffModel->editexperiance($staffID);
                    foreach ($params['experience'] as  $value) {
                        $data = array(
                            'name' => $value['name'],
                            'from_date' => $value['from'],
                            'to_date' => $value['to'],
                            'image' => $value['image'],
                            'fk_branchID' => $branchID,
                            'fk_staffID' => $staffID,
                        );
                        if ($this->CommonModel->data_insert('staff_experince', $data)) {
                            $data = array(
                                "steps" => "2"
                            );
                            $this->CommonModel->data_update('staff', $data, array("id" => $staffID));
                            $checkUpdate = true;
                        }
                    }
                    if ($checkUpdate) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('staff_id' => $staffID), "msg" => "Step 2 Work Experence updated");
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => array('staff_id' => $staffID), "msg" => "No changes");
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
        } else {
            $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
        }
        echo json_encode($arr);
    }

    public function editstaffpayroll()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $allowances = $params['Allowances'];
            $dedection = $params['Dedection'];
            $allowancesArr = json_decode($allowances, true);
            $dedectionArr = json_decode($dedection, true);
            $allowance_dedection_array = array_merge($allowancesArr, $dedectionArr);
            $basic_pay = $params['basic_pay'];
            $declarationPERyear = $params['declarationPERyear'];
            $amount = $params['amount'];
            $type = $params['type'];
            $id = $params['staff_id'];
            if ($type == "Permanent" && ($blocked = $this->universityPayBlocked((int) $branchID, (int) $id, $basic_pay)) !== null) {
                http_response_code('409');
                echo json_encode(array('Status' => "Failed", 'data' => [], "msg" => $blocked));
                return;
            }
            if ($type == "Permanent") {
                $data_insert = array(
                    'fk_branchID'     => $branchID,
                    'basic_pay'             => $basic_pay,
                    'it_declarationPERyear'     => $declarationPERyear,
                    'net_amount'                 => $amount,
                    'type'    => $type
                );
            } elseif ($type == "Nonpermanent") {
                $data_insert = array(
                    'fk_branchID'     => $branchID,
                    'net_amount'     => $basic_pay,
                    'type'            => $type,
                    'salary_type'    => $params['salary_type']
                );
            }
            if ($this->StaffModel->editpayroll($data_insert, $allowance_dedection_array, $id, $branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data_insert, "msg" => "Step 1 Basic Information updated");
            } else {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => [], "msg" => "No changes");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
    /**
     * U11a (once faculty career is live): basic pay of a staff member with a profile changes only through a university pay change.
     * Returns the refusal message, or null when the save may go ahead.
     */
    private function universityPayBlocked(int $branchID, int $staffID, $basicPay): ?string
    {
        $this->load->helper('university_usage');
        $profile = university_faculty_profile($this->db, $branchID, $staffID);
        if ($profile === null || round((float) $basicPay * 100) === round((float) $profile['basic_pay'] * 100)) {
            return null;
        }

        return 'Basic pay of this staff member is managed by University Faculty Career (current ' . $profile['basic_pay'] . '). Change it through a pay change there; allowances and deductions can still be saved here with the same basic pay.';
    }

    /** U11a: designation and date of joining of a staff member with a profile change only through the service book once faculty career is live. */
    private function universityCareerBlocked(int $branchID, int $staffID, array $params): ?string
    {
        $this->load->helper('university_usage');
        if (university_faculty_profile($this->db, $branchID, $staffID) === null) {
            return null;
        }
        $staff = $this->db->select('designation, date_of_joining')->where('id', $staffID)->where('fk_branchID', $branchID)->get('staff')->row_array();
        if (!$staff) {
            return null;
        }
        if (array_key_exists('designation', $params) && (string) $params['designation'] !== (string) $staff['designation']) {
            return 'The designation of this staff member is managed by University Faculty Career. Record the change in the service book (or through CAS / a pay change).';
        }
        if (!empty($params['doj']) && date('Y-m-d', strtotime($params['doj'])) !== substr((string) $staff['date_of_joining'], 0, 10)) {
            return 'The date of joining of this staff member is managed by University Faculty Career (appointment date on the profile).';
        }

        return null;
    }

    public function staffDropdown()
    {
        $this->validateRequest('GET');
        try {
             $this->getJwtData();
            if ($data = $this->CommonModel->getdropdownaAll('staff','staff.id','CONCAT(staff.name, " ", staff.surname)')) {
               echo json_encode($data);
            } 
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }
    public function teacherdropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->StaffModel->fetchTeacherdropdown($branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data,);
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

    public function getbasicdetailsbyID()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('staff_id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->StaffModel->getstaffdetails1($id, $branchID)) {
                http_response_code('200');
                echo json_encode($data);
                return;
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function getworkexperencebyID()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('staff_id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->StaffModel->getstaffdetails2($id, $branchID)) {
                http_response_code('200');
                echo json_encode($data);
                return;
            } else {
                $data = [];
                echo json_encode($data);
                return;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }

    public function getpayrollbyID()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('staff_id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->StaffModel->getstaffdetails3($id, $branchID)) {
                $allowances = $this->StaffModel->getStaffAllowances($id, 'Allowances');
                $dedection = $this->StaffModel->getStaffAllowances($id, 'Dedection');
                $arr = array('Status' => "Success", 'data' => $data, 'allowances' => $allowances, 'dedection' => $dedection);
            } else {
                $allowances = $this->CommonModel->fetch_all_table_new('setting_payroll_allowances_dedection', array('fk_branchID' => $branchID, 'type' => 'Allowances'));
                $dedection = $this->CommonModel->fetch_all_table_new('setting_payroll_allowances_dedection', array('fk_branchID' => $branchID, 'type' => 'Dedection'));
                $arr = array('Status' => "Failed", 'data' => [], 'allowances' => $allowances, 'dedection' => $dedection);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }

    public function uploadstaffbyCSV()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (isset($_FILES["file"]) && !empty($_FILES['file']['name'])) {
                $ext = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
                if ($ext == 'csv') {
                    $file = $_FILES['file']['tmp_name'];
                    $this->load->library('CSVReader');
                    $result = $this->csvreader->parse_file($file);
                    $validationPassed = true;
                    foreach ($result as  $val) {
                        if (empty($val["emp_number"]) || empty($val["role"]) || empty($val["f_name"]) || empty($val["gender"]) || empty($val["dob"]) || empty($val['email'])) {
                            $validationPassed = false;
                            break;
                        }
                    }
                    if ($validationPassed) {
                        if (!empty($result)) {
                            foreach ($result as $key => $val) {
                                $check_uniqueEmp = array('employee_id' => $val['emp_number'], 'fk_branchID' => $branchID);
                                if ($this->CommonModel->checkIsExist('staff', $check_uniqueEmp)) {
                                    echo json_encode(array('status' => 'failed', 'msg' => 'Employee number is Already Exist'));
                                    return;
                                } else {
                                    $user_password = getRandomPassword(10, 10, true);
                                    $data_insert = array(
                                        'password'         => password_hash($user_password, PASSWORD_DEFAULT),
                                        'fk_roleid'     => $val["role"],
                                        'employee_id'     => $val["emp_number"],
                                        'shift_id'         => $val["shift_id"],
                                        'department'     => $val["department"],
                                        'designation'     => $val["designation"],
                                        'name'             => $val["f_name"],
                                        'contact_no'     => $val["contact_no"],
                                        'email'         => $val["email"],
                                        'dob'             => date("Y-m-d", strtotime($val["dob"])),
                                        'date_of_joining'         => date("Y-m-d", strtotime($val["doj"])),
                                        'address'                 => $val["address"],
                                        'surname'                 => $val["l_name"],
                                        'gender'                 => $val["gender"],
                                        'blood_group'            => $val["bloodGroup"],
                                        'fk_branchID'            => $branchID,
                                        'is_active'             => 1
                                    );
                                    if ($staffID = $this->StaffModel->add_staff($data_insert, $branchID)) {
                                        $data_insert['ID'] = $staffID;
                                        $data_insert['Password'] = $user_password;
                                        http_response_code('200');
                                        $arr = array('Status' => "Success", 'data' => $data_insert, "msg" => "staff added successfully");
                                    } else {
                                        $arr = array('Status' => "Exist", 'data' => [], "msg" => "Email already exist");
                                    }
                                }
                            }
                        } else {
                            http_response_code('500');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all field");
                        }
                    } else {
                        http_response_code('500');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "All mandatory Fileds are requireds"
                        );
                    }
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "please upload a csv file");
                }
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "please choose a file");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
    }

    public function getLastStaffEMPnumber()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->StaffModel->getLastStaffEMPnumber($branchID)) {
                $newEMPnumber = $data['employee_id'] + 1;
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $newEMPnumber);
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

    public function updateStaffPassword()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['branchID'];
                $staff_id = $params['staff_id'];
                $new_passwod = $params['new_passwod'];
                $newPassword = array(
                    'password' => password_hash($new_passwod, PASSWORD_DEFAULT),
                );
                if ($this->StaffModel->updateStaffPassword($newPassword, $staff_id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'message' => 'Password Updated');
                } else {
                    $arr = array('Status' => "failed", 'message' => 'Ohh Someting Went Wrong');
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "failed", 'message' => "You Don't have this Permission");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
    public function staff_deactive(int $staff_id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $arr = array('status' => 'Deactive');
                if ($this->CommonModel->data_update('staff', $arr, array('id' => $staff_id))) {
                    $arr = array('Status' => "Success", 'message' => 'Staff Deactivated Successfully');
                } else {
                    $arr = array('Status' => "failed", 'message' => '!ohh Someting Went Wrong');
                }
            } else {
                http_response_code('401');
                $arr = array('Status' => "failed", 'message' => "You Don't have this Permission");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
    public function getStaffShiftByStaffId()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $staff_id = $this->input->get('staff_id');
            if ($data = $this->StaffModel->getStaffShiftByStaffId($staff_id)) {
                $arr = $data;
            } else {
                $arr = array();
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }
}
