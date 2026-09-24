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

class Sms extends MY_Controller
{
    private const INVALID_STATUS = 'Status must be Active or Deactive';
    private const ADMIN_ONLY = 'Only admin can manage SMS templates';

    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('SmsModel');
    }

    //-------------------------------------------SMS TEMPLATE-----------------------------------------------------//
    public function addtemplate()
    {
        $params = $this->validateRequest('POST');

        try {
            $jwtData = $this->getJwtData();
            if (!$this->isAdmin($jwtData)) {
                $this->response(403, self::ADMIN_ONLY, []);
                return;
            }
            $name = trim((string) ($params['name'] ?? ''));
            $body = trim((string) ($params['template_body'] ?? ''));
            $status = $params['status'] ?? SmsModel::STATUS_ACTIVE;

            $error = $this->validateTemplateInput($name, $body, $status);
            if ($error !== null) {
                $this->response(400, $error, []);
                return;
            }

            $data = [
                'name' => $name,
                'template_body' => $body,
                'status' => $status,
            ];
            $id = $this->SmsModel->createTemplate($data);
            if ($id === 0) {
                $this->response(500, PLEASE_TRY_AGAIN);
                return;
            }

            $data['id'] = $id;
            $this->saveTemplateLog($jwtData, 'INSERT', $id, [], $data, 'SMS template added Successfully');
            $this->response(200, 'SMS template added Successfully', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function templateShowdata()
    {
        $this->validateRequest('GET');

        try {
            $this->getJwtData();
            $id = (int) $this->input->get('id');

            $data = $this->SmsModel->findTemplate($id);
            if ($data === null) {
                $this->response(400, NO_DATA_FOUND);
                return;
            }
            $this->response(200, 'SMS template data found', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function templatedropdown()
    {
        $this->validateRequest('GET');

        try {
            $this->getJwtData();

            $data = $this->SmsModel->listTemplates(SmsModel::STATUS_ACTIVE);
            if ($data === []) {
                $this->response(400, NO_DATA_FOUND);
                return;
            }
            $this->response(200, 'SMS template list found', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function templatetableList()
    {
        $params = $this->validateRequest('GET');

        try {
            $this->getJwtData();
            $page = (int) ($params['page'] ?? 1);
            $perPage = (int) ($params['per_page'] ?? 10);
            $search = isset($params['search']) ? trim((string) $params['search']) : null;
            $status = $params['status'] ?? null;

            if ($status !== null && $status !== '' && !$this->isValidStatus($status)) {
                $this->response(400, self::INVALID_STATUS, []);
                return;
            }

            $result = $this->SmsModel->paginateTemplates($page, $perPage, $search, $status);
            if ($result['total_rows'] === 0) {
                echo json_encode(['Status' => 'Failed', 'data' => [], 'msg' => NO_DATA_FOUND]);
                return;
            }
            if ($result['data'] === []) {
                echo json_encode(['Status' => 'Failed', 'data' => [], 'msg' => INVALID_PAGE_NUMBER]);
                return;
            }

            echo json_encode([
                'Status' => 'Success',
                'data' => $result['data'],
                'pagination' => [
                    'current_page' => $result['current_page'],
                    'total_pages' => $result['total_pages'],
                    'total_rows' => $result['total_rows'],
                ],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function edittemplate()
    {
        $params = $this->validateRequest('POST');

        try {
            $jwtData = $this->getJwtData();
            if (!$this->isAdmin($jwtData)) {
                $this->response(403, self::ADMIN_ONLY, []);
                return;
            }
            $id = (int) ($params['id'] ?? 0);
            $name = trim((string) ($params['name'] ?? ''));
            $body = trim((string) ($params['template_body'] ?? ''));
            $status = $params['status'] ?? SmsModel::STATUS_ACTIVE;

            $oldData = $id > 0 ? $this->SmsModel->findTemplate($id) : null;
            $error = $oldData === null
                ? NO_DATA_FOUND
                : $this->validateTemplateInput($name, $body, $status, $id);
            if ($error !== null) {
                $this->response(400, $error, []);
                return;
            }

            $data = [
                'name' => $name,
                'template_body' => $body,
                'status' => $status,
            ];
            if (!$this->SmsModel->updateTemplate($id, $data)) {
                $this->response(500, PLEASE_TRY_AGAIN);
                return;
            }

            $data['id'] = $id;
            $this->saveTemplateLog($jwtData, 'UPDATE', $id, $oldData, $data, 'SMS template updated Successfully');
            $this->response(200, 'SMS template updated Successfully', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function changetemplatestatus()
    {
        $params = $this->validateRequest('POST');

        try {
            $jwtData = $this->getJwtData();
            if (!$this->isAdmin($jwtData)) {
                $this->response(403, self::ADMIN_ONLY, []);
                return;
            }
            $id = (int) ($params['id'] ?? 0);
            $status = $params['status'] ?? '';

            $oldData = $id > 0 ? $this->SmsModel->findTemplate($id) : null;
            $error = match (true) {
                $oldData === null => NO_DATA_FOUND,
                !$this->isValidStatus($status) => self::INVALID_STATUS,
                default => null,
            };
            if ($error !== null) {
                $this->response(400, $error, []);
                return;
            }
            if (!$this->SmsModel->updateStatus($id, $status)) {
                $this->response(500, PLEASE_TRY_AGAIN);
                return;
            }

            $newData = ['id' => $id, 'status' => $status];
            $this->saveTemplateLog($jwtData, 'UPDATE', $id, $oldData, $newData, 'SMS template status changed Successfully');
            $this->response(200, 'SMS template status changed Successfully', $newData);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function deletetemplate(int $id)
    {
        $this->validateRequest('DELETE');

        try {
            $jwtData = $this->getJwtData();
            if (!$this->isAdmin($jwtData)) {
                $this->response(403, self::ADMIN_ONLY, []);
                return;
            }

            $oldData = $this->SmsModel->findTemplate($id);
            if ($oldData === null) {
                $this->response(400, 'SMS template not found');
                return;
            }
            if (!$this->SmsModel->deleteTemplate($id)) {
                $this->response(500, PLEASE_TRY_AGAIN);
                return;
            }

            $this->saveTemplateLog($jwtData, 'DELETE', $id, $oldData, [], 'SMS template deleted Successfully');
            $this->response(200, DELETE_SUCCESSFULL);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Returns the first validation error message, or null when the input is valid.
     * Pass $excludeId when editing so a template does not clash with its own name.
     */
    private function validateTemplateInput(string $name, string $body, mixed $status, ?int $excludeId = null): ?string
    {
        return match (true) {
            $name === '' || $body === '' => REQUIRED_FIELD,
            mb_strlen($name) > 45 => 'Template name must not exceed 45 characters',
            !$this->isValidStatus($status) => self::INVALID_STATUS,
            $this->SmsModel->templateNameExists($name, $excludeId) => 'Template name already exists',
            default => null,
        };
    }

    /**
     * The school (branch admin) login has role 'school'; everything else is staff.
     */
    private function isAdmin(array $jwtData): bool
    {
        return ($jwtData['role'] ?? '') === 'school';
    }

    private function isValidStatus(mixed $status): bool
    {
        return in_array($status, [SmsModel::STATUS_ACTIVE, SmsModel::STATUS_DEACTIVE], true);
    }

    private function saveTemplateLog(
        array $jwtData,
        string $actionType,
        int $recordId,
        array $oldData,
        array $newData,
        string $remarks
    ): void {
        $this->activitylog->save([
            'user_id' => $jwtData['ID'],
            'user_type' => $this->isAdmin($jwtData) ? 'admin' : 'staff',
            'module' => 'SMS Template',
            'action_type' => $actionType,
            'record_id' => $recordId,
            'old_data' => $oldData,
            'new_data' => $newData,
            'remarks' => $remarks,
        ]);
    }
}
