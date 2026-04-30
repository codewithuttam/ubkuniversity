<?php
defined('BASEPATH') || exit('No direct script access allowed');

class MY_Controller extends CI_Controller
{
    protected CreatorJwt $objOfJwt;

    public function __construct()
    {
        parent::__construct();
        require_once APPPATH . '/libraries/CreatorJwt.php';
        $this->objOfJwt = new CreatorJwt();
    }

    protected function validateRequest(string $method): void
    {
        if ($this->input->server('REQUEST_METHOD') != $method) {
            $this->response(400, BAD_REQUEST);
        }
    }

    protected function getJwtData()
    {
        $header = $this->input->request_headers();
        $authorizationHeader = $header['authorization'] ?? ($header['Authorization'] ?? null);
        return $this->objOfJwt->DecodeToken($authorizationHeader);
    }

    protected function response(int $code, string $message, array $data = []): void
    {
        http_response_code($code);
        echo json_encode([
            'Status' => $code == 200 ? 'Success' : 'Failed',
            'data' => $data,
            'msg' => $message
        ]);
        exit;
    }
}
