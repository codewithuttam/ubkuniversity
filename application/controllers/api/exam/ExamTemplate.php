<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';
class ExamTemplate extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
    }

    public function createTemplete()
    {
        $data = $this->ValidateRequest('POST');
        try {
            $this->getJwtData();
            if (empty($data['name'] || $data['temp_json'])) {
                $this->response(400, REQUIRED_FIELD);
                return;
            }
            $templateData = [
                'name' => $data['name'],
                'temp_json' => json_encode($data['temp_json']),
                'description' => $data['description'],
            ];
            if ($this->CommonModel->data_insert('marksheet_template', $templateData)) {
                $this->response(200, 'Template Created successfully', $templateData);
            } else {
                $this->response(400, 'Template Created failed', []);
            }
        } catch (Exception $e) {
            $this->response($e->getMessage(), 400);
        }
    }
    public function updateTemplete(int $id)
    {
        $data = $this->ValidateRequest('POST');
        try {
            $this->getJwtData();
            if (empty($data['name'] || $data['temp_json'] || empty($id))) {
                $this->response(400, REQUIRED_FIELD);
                return;
            }

            $templateData = [
                'name' => $data['name'],
                'temp_json' => json_encode($data['temp_json']),
                'description' => $data['description'],
            ];
            if ($this->CommonModel->data_update('marksheet_template', $templateData, ['id' => $id])) {
                $this->response(200, 'Template Updated successfully');
            } else {
                $this->response(400, 'Template Updated failed');
            }
        } catch (Exception $e) {
            $this->response($e->getMessage(), 400);
        }
    }
}
