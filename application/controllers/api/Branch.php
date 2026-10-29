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
class Branch extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->library('BranchAuthService');
        $this->load->model('BranchModel');
        $this->load->model('SuperAdminModel');
        $this->load->model('AdminModel');
        $this->load->model('AcademyModel');
        $this->load->model('FrontofficeModel');
        $this->load->model('MenuModel');
        $this->load->model('CommonModel');
          $this->load->helper('logs_helper');
    }



    public function BranchLogin()
    {
        $params = $this->validateRequest('POST');
        $email = isset($params['email']) ? trim($params['email']) : '';
        $password = isset($params['password']) ? $params['password'] : '';

        if ($email === '' || !is_string($email)) {
            echo json_encode(array('status' => 400, 'message' => 'Please enter email'));
        } elseif ($password === '' || !is_string($password)) {
            echo json_encode(array('status' => 400, 'message' => 'Please enter password'));
        } else {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                echo json_encode(array('status' => 400, 'message' => 'Invalid email format'));
            } elseif (strlen($password) > 128) {
                echo json_encode(array('status' => 400, 'message' => 'Invalid password format'));
            } else {
                $tenantContext = $this->BranchModel->BranchLoginSwichDb($email, $password);
                if ($tenantContext) {
                    $this->load->library('TwoFactorService');
                    if ($this->twofactorservice->isEnabledForSchool((int) $tenantContext['branch_id'])) {
                        echo json_encode($this->twofactorservice->loginChallengeResponse(
                            (int) $tenantContext['branch_id'],
                            $tenantContext['schema_name'],
                            $email
                        ));
                        return;
                    }
                    $arr = $this->branchauthservice->loginNow($email, $tenantContext['schema_name']);
                    $userID = $arr['data'][0]['branch_id'];
                        writeLogFile('Login', [
                            'user_id'     => $userID,
                            'user_type'   => 'admin',
                            'module'      => 'Branch',
                            'action_type' => 'LOGIN',
                            'record_id'   => null,
                            'old_data'    => [],
                            'new_data'    => [],
                            'remarks'     => 'Admin Login'
                        ], 'INFO=>' . $userID);
                    $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => 'admin',
                        'module'      => 'Branch',
                        'action_type' => 'LOGIN',
                        'record_id'   => null,
                        'old_data'    => [],
                        'new_data'    => [],
                        'remarks'     => 'Admin Login'
                    ]);
                    echo json_encode($arr);
                } else {

                    echo json_encode(array('status' => 400, 'message' => 'Branch not found.'));
                }
            }
        }
    }
    public function staffLogin()
    {
        $params = $this->validateRequest('POST');
        if (empty($params)) {
            $params = $params = $this->getJsonBody();
        }
        $email = isset($params['email']) ? trim($params['email']) : '';
        $password = isset($params['password']) ? $params['password'] : '';
        $sub_domain = isset($params['schoolCode']) ? trim($params['schoolCode']) : '';
        if (empty($email)) {
            $arr = array('status' => 400, 'message' => 'please enter phone');
        } elseif (empty($password)) {
            $arr = array('status' => 400, 'message' => 'please enter password');
        } elseif (empty($sub_domain)) {
            $arr = array('status' => 400, 'message' => 'please enter School code');
        } else {
            if ($schema_name = $this->CommonModel->getSchema($sub_domain)) {
                if (!$this->CommonModel->connectTenantDatabase($schema_name)) {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Unable to connect school database");
                } elseif (!$this->staffLoginPasswordMatches($email, $password)) {
                    SecurityLog::write('login_failed', array('route' => 'api/branch::stafflogin', 'schema' => $schema_name));
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Invalid login credentials");
                } else {
                    $this->load->library('TwoFactorService');
                    $school = $this->twofactorservice->findSchoolBySchema($schema_name);
                    if (
                        $school !== null
                        && $this->isBranchAdminAccount($email)
                        && $this->twofactorservice->isEnabledForSchool((int) $school['id'])
                    ) {
                        echo json_encode($this->twofactorservice->loginChallengeResponse((int) $school['id'], $schema_name, $email));
                        return;
                    }
                    $arr = $this->branchauthservice->loginNow($email, $schema_name);
                    $userID = $arr['data'][0]['branch_id'];
                    $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => 'staff',
                        'module'      => 'Branch',
                        'action_type' => 'LOGIN',
                        'record_id'   => null,
                        'old_data'    => [],
                        'new_data'    => [],
                        'remarks'     => 'Staff Login'
                    ]);
                    echo json_encode($arr);
                    return;
                }
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "School not found");
            }
        }
        echo json_encode($arr);
    }
    /**
     * Step 2 of an admin login when Google Authenticator is enabled: trade
     * the tfa_token from BranchLogin/staffLogin plus a 6-digit code (or a
     * recovery code) for the normal login response.
     * Docs: docs/api/two-factor-authentication.md
     */
    public function verifyTwoFactorLogin()
    {
        $params = $this->validateRequest('POST');
        $tfaToken = isset($params['tfa_token']) && is_string($params['tfa_token']) ? trim($params['tfa_token']) : '';
        $otp = isset($params['otp_code']) && is_string($params['otp_code']) ? trim($params['otp_code']) : '';
        $recoveryCode = isset($params['recovery_code']) && is_string($params['recovery_code']) ? trim($params['recovery_code']) : '';

        if ($tfaToken === '' || ($otp === '' && $recoveryCode === '')) {
            $this->response(400, 'tfa_token and otp_code (or recovery_code) are required');
            return;
        }

        $this->load->library('TwoFactorService');
        try {
            $challenge = $this->twofactorservice->decodeLoginChallenge($tfaToken);
        } catch (Throwable $throwable) {
            $this->response(401, 'Login session expired. Please login again.');
            return;
        }

        try {
            $this->twofactorservice->verify($challenge['school_id'], $otp, true, true, $recoveryCode);
        } catch (InvalidArgumentException $e) {
            $this->response(403, $e->getMessage());
            return;
        } catch (DomainException $e) {
            $this->response(429, $e->getMessage());
            return;
        }

        if (!$this->BranchModel->connectTenantDatabase($challenge['schema_name'])) {
            $this->response(500, 'Unable to connect school database');
            return;
        }

        $arr = $this->branchauthservice->loginNow($challenge['login'], $challenge['schema_name']);
        if (($arr['Status'] ?? '') === 'Success') {
            $this->activitylog->save([
                'user_id'     => $arr['data'][0]['branch_id'],
                'user_type'   => 'admin',
                'module'      => 'Branch',
                'action_type' => 'LOGIN',
                'record_id'   => null,
                'old_data'    => [],
                'new_data'    => [],
                'remarks'     => $recoveryCode !== '' ? 'Admin Login (2FA recovery code)' : 'Admin Login (2FA)'
            ]);
        }
        echo json_encode($arr);
    }

    /**
     * True when $login (email or phone) resolves to the school's own branch
     * row rather than a staff member - staff rows carry a numeric role id in
     * type_branch (see BranchModel::BranchLogin).
     */
    /**
     * loginNow() issues the token for the first account row BranchLogin()
     * returns, so the password must be checked against that same row.
     */
    private function staffLoginPasswordMatches(string $login, $password): bool
    {
        if (!is_string($password) || $password === '' || strlen($password) > 128) {
            return false;
        }
        $rows = $this->BranchModel->BranchLogin($login);
        $hash = isset($rows[0]['password']) ? (string) $rows[0]['password'] : '';

        return $hash !== '' && password_verify($password, $hash);
    }

    private function isBranchAdminAccount(string $login): bool
    {
        $rows = $this->BranchModel->BranchLogin($login);
        if (!is_array($rows) || !isset($rows[0]['type_branch'])) {
            return false;
        }

        return !is_numeric($rows[0]['type_branch']);
    }

    public function branchdetailsForstudent()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->BranchModel->branchdetailsStudents($branchID)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    "msg" => "Branch Details"
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    "msg" => "sorry please try again"
                );
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function brachdetailsForstaff()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($section_details = $this->BranchModel->branchdetailsStudents($branchID)) {
                $arr = array(
                    'Status' => "Success",
                    'data' => $section_details,
                    "msg" => "school found"
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    "msg" => "No school found"
                );
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }


    public function getRoledropdownforBranch()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($data = $this->BranchModel->getroletabelforBranch($branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data);
                echo json_encode($arr);
                return;
            } else {
                http_response_code('400');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
            return;
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
    }

    public function getbranchProfile()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($data = $this->BranchModel->getBranchDetails($branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
            } else {
                http_response_code(401);
                $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                echo json_encode($arr);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            die;
        }
    }


    public function resetPassword()
    {
        $params =  $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            $oldpassword = isset($params['oldpassword']) ? $params['oldpassword'] : '';
            $new_password = isset($params['newpassword']) ? $params['newpassword'] : '';
            if (empty($oldpassword) || empty($new_password)) {
                echo json_encode(array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => "Please enter all required field"
                ));
                die;
            }
            if (strlen($new_password) > 128) {
                echo json_encode(array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => "Invalid password format"
                ));
                die;
            }
            $new_password2 = password_hash($new_password, PASSWORD_DEFAULT);
            $newPasswordArray = array('password' => $new_password2);

            if ($this->BranchModel->changeBranchPassword($branchID, $newPasswordArray, $oldpassword)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => "Password Reset Successfully"
                );
            } else {
                http_response_code('400');
                $arr = array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => "You have entered a wrong password"
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
}
