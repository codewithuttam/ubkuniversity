<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class SchoolLogin extends MY_Controller
{
    public function __construct()
    {
         $this->objOfJwt = new CreatorJwt();
        parent::__construct();
        $this->load->model('BranchModel');
        $this->load->model('SuperAdminModel');
        $this->load->library('BranchAuthService');
    }

    public function index()
    {
        $this->validateRequest('POST');
        $params   = $this->getJsonBody();
        if (empty($params)) {
            $params = $this->input->post();
        }
        $email = isset($params['email']) ? trim($params['email']) : '';
        $password = isset($params['password']) ? $params['password'] : '';

        if ($email === '' || !is_string($email)) {
            echo json_encode(array('status' => 400, 'message' => 'Please enter email'));
            return;
        } elseif ($password === '' || !is_string($password)) {
            echo json_encode(array('status' => 400, 'message' => 'Please enter password'));
            return;
        } else {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                echo json_encode(array('status' => 400, 'message' => 'Invalid email format'));
                return;
            } elseif (strlen($password) > 128) {
                echo json_encode(array('status' => 400, 'message' => 'Invalid password format'));
                return;
            } else {
                $tenantContext = $this->BranchModel->BranchLoginSwichDb($email, $password);
                if ($tenantContext) {
                    $arr = $this->branchauthservice->loginNow($email, $tenantContext['schema_name']);
                    $userID = $arr['data'][0]['branch_id'];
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
                    echo json_encode(array('status' => 200, 'message' => 'Login success', 'authToken' => $arr['authToken'], 'refreshToken' => $arr['refreshToken'], 'expires_in' => $arr['expires_in']));
                    return;
                } else {

                    echo json_encode(array('status' => 400, 'message' => 'Branch not found.'));
                    return;
                }
            }
        }
    }

    public function refreshToken()
    {
        $this->validateRequest('POST');
        $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $this->input->post();
            }
        $refreshToken = isset($payload['refreshToken']) ? $payload['refreshToken'] : '';
        if ($refreshToken === '' || !is_string($refreshToken)) {
            echo json_encode(array('status' => 400, 'message' => 'Please enter refreshToken'));
            return;
        } else {
            $result =$this->objOfJwt->RefreshToken(
                $refreshToken
            );
            if ($result) {
                echo json_encode(array('status' => 200, 'message' => 'RefreshToken success', 'authToken' => $result['access_token']));
                return;
            } else {
                echo json_encode(array('status' => 400, 'message' => 'RefreshToken failed'));
                return;
            }
        }
    }
}
