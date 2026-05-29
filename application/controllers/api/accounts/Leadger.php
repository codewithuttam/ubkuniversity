<?php

class Ledger extends My_Controller
{
    public function __construct()
    {
        parent::__construct();
        // $this->load->model('LedgerModel');
    }
    public function index()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $payload = $this->getJsonBody();
            if ($payload === array()) {
                $payload = (array) $this->input->post();
            }


        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
