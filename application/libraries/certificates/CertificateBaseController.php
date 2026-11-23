<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/CertificateService.php';

/**
 * Shared plumbing for the api/certificates/* controllers (kept outside
 * application/controllers so it is not routable).
 *
 * - Tenant: the Db_switcher hook has already selected the tenant schema from
 *   the validated JWT before any action runs; nothing here reads a schema or
 *   branch from the request.
 * - User: JWT role "school" = branch administrator (all permissions);
 *   role "staff" = staff member whose staff.fk_roleid is looked up in the
 *   tenant and matched against certificate_settings.permissions. Any other
 *   role (student/parent apps) is refused.
 * - Errors: CertificateException -> its status/code/errors; anything else ->
 *   500 with an error id logged to api_errors.log.
 * - Responses use the {Status, message, data, errors} envelope.
 */
abstract class CertificateBaseController extends MY_Controller
{
    protected const DEFAULT_LIMIT = 20;
    protected const MAX_LIMIT = 100;

    private ?CertificateService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('CertificateModel');
        $this->config->load('certificates', true);
    }

    protected function service(): CertificateService
    {
        if ($this->service === null) {
            $config = (array) $this->config->item('certificates');
            $config['api_base_url'] = (string) $this->config->item('base_url');
            $provider = new CertificateDataProvider($this->db, (array) $config['certificate_image_dirs'], FCPATH);
            $this->load->library('ImageUploadService');
            $pdf = new CertificatePdfService(
                (string) $config['certificate_storage_root'],
                $this->imageuploadservice,
                (string) $this->config->item('image_base_url')
            );
            $this->service = new CertificateService($this->CertificateModel, $provider, $pdf, $config, (string) $this->db->database);
        }

        return $this->service;
    }

    protected function migrationDir(): string
    {
        return FCPATH . CertificateService::MIGRATION_DIR;
    }

    /**
     * Runs an action with the standard checks and error mapping.
     *
     * @param string|list<string>|null $permission one action, any of several, or null (authenticated only)
     * @param callable(array):mixed     $action     receives the user context, returns response data
     */
    protected function handle(string $method, $permission, callable $action, string $message, bool $requireEnabled = false): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== $method) {
                throw new CertificateException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $user = $this->certificateUser();
            $this->service()->assertInstalled($this->migrationDir());
            if ($permission !== null) {
                $this->authorizeAny($user, (array) $permission);
            }
            if ($requireEnabled) {
                $this->service()->assertEnabled($user);
            }
            $data = $action($user);
            if ($data !== null) {
                $this->response(200, $message, $data, []);
            }
        } catch (CertificateException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (Throwable $throwable) {
            $this->fail($throwable);
        }
    }

    protected function fail(Throwable $throwable): void
    {
        $errorId = bin2hex(random_bytes(6));
        $this->logApiError('certificates', $errorId, $throwable);
        $this->response(500, 'Something went wrong. Please try again or contact support with error id ' . $errorId . '.', null, [['field' => null, 'message' => 'Server error.', 'code' => 'SERVER_ERROR', 'error_id' => $errorId]]);
    }

    /**
     * @param list<string> $actions
     */
    protected function authorizeAny(array $user, array $actions): void
    {
        $last = null;
        foreach ($actions as $action) {
            try {
                $this->service()->authorize($user, $action);

                return;
            } catch (CertificateException $exception) {
                $last = $exception;
            }
        }
        if ($last !== null) {
            throw $last;
        }
    }

    /**
     * @return array{id:int,type:string,role_id:?int,branch_id:int,session_id:int,ip:?string,user_agent:?string}
     */
    protected function certificateUser(): array
    {
        try {
            $jwt = (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            throw new CertificateException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        $role = (string) ($jwt['role'] ?? '');
        $id = (int) ($jwt['ID'] ?? 0);
        if ($id <= 0 || !in_array($role, ['school', 'staff'], true)) {
            throw CertificateException::forbidden('Certificate Management is available to school administrators and staff only.');
        }

        $branchID = $role === 'school' ? $id : (int) ($jwt['branchID'] ?? 0);
        if ($branchID <= 0) {
            throw new CertificateException(401, 'Unauthorized', 'UNAUTHORIZED');
        }

        $roleId = null;
        if ($role === 'staff') {
            $staff = $this->db->select('fk_roleid, status')->from('staff')->where('id', $id)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
            if (!$staff || ($staff['status'] ?? 'Active') !== 'Active') {
                throw CertificateException::forbidden('Your staff account is not active for this branch.');
            }
            $roleId = (int) $staff['fk_roleid'];
        }

        return [
            'id'         => $id,
            'type'       => $role === 'school' ? 'admin' : 'staff',
            'role_id'    => $roleId,
            'branch_id'  => $branchID,
            'session_id' => (int) ($jwt['active_session'] ?? 0),
            // REMOTE_ADDR directly: CI3's ip_address() raises a PHP 8.2 deprecation notice.
            'ip'         => isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null,
            'user_agent' => (string) $this->input->user_agent(),
        ];
    }

    /**
     * @return array{0:int,1:int,2:int} [page, limit, offset]
     */
    protected function paging(): array
    {
        $page = max(1, (int) ($this->input->get('page') ?: 1));
        $limit = (int) ($this->input->get('limit') ?: self::DEFAULT_LIMIT);
        $limit = max(1, min(self::MAX_LIMIT, $limit));

        return [$page, $limit, ($page - 1) * $limit];
    }

    /**
     * @param array{rows:list<array<string,mixed>>,total:int} $result
     * @return array<string,mixed>
     */
    protected function paginated(array $result, int $page, int $limit): array
    {
        return ['items' => $result['rows'], 'pagination' => $this->paginationMeta($result['total'], $page, $limit)];
    }

    /**
     * Query-string filters, whitelisted.
     *
     * @param list<string> $keys
     * @return array<string,string>
     */
    protected function queryFilters(array $keys): array
    {
        $filters = [];
        foreach ($keys as $key) {
            $value = $this->input->get($key, true);
            if ($value !== null && $value !== '' && is_scalar($value)) {
                $filters[$key] = trim((string) $value);
            }
        }

        return $filters;
    }

    /**
     * Raw JSON request body, decoded without xss_clean so template text and
     * numbers arrive exactly as sent. All values are validated by the
     * certificate services and escaped when rendered.
     *
     * @return array<string,mixed>
     */
    protected function body(): array
    {
        $raw = $this->getRawRequestBody();
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new CertificateException(400, 'The request body must be a JSON object.', 'INVALID_JSON');
        }

        return $data;
    }

    protected function sendFile(string $bytes, string $mime, string $fileName, bool $inline): void
    {
        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($bytes));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $fileName) . '"');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        if (!defined('ENVIRONMENT') || ENVIRONMENT !== 'testing') {
            exit;
        }
    }
}
