<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/reportcard/ReportCardDesignerException.php';

/**
 * Report Card Studio - template designer storage API.
 * Docs: docs/api/REPORT_CARD_DESIGNER_TEMPLATE_API.md
 *
 *   GET    api/reportcard/designer/templates                 list (?status=&search=)
 *   POST   api/reportcard/designer/templates                 create
 *   GET    api/reportcard/designer/templates/{id}            fetch one
 *   PUT    api/reportcard/designer/templates/{id}            save designer layout
 *   DELETE api/reportcard/designer/templates/{id}            soft delete
 *   POST   api/reportcard/designer/templates/{id}/duplicate  copy
 *
 * Responses use the {success, message?, ...} shape the Report Card Studio
 * frontend was built against (API-REQUIREMENTS.md), not the ERP's
 * {Status, data} envelope. Tenant schema comes from the JWT (Db_switcher
 * hook); templates are additionally scoped to the token's branch. Only
 * admin and staff logins may call it (also enforced by Api_access_gate).
 */
class ReportCardDesignerTemplates extends MY_Controller
{
    // Large multi-page templates are a few hundred KB; matches the old Express limit.
    private const MAX_BODY_BYTES = 2 * 1024 * 1024;

    public function __construct()
    {
        parent::__construct();
        $this->load->library('reportcard/ReportCardDesignerTemplateService', null, 'designerTemplates');
    }

    // GET|POST api/reportcard/designer/templates
    public function templates(): void
    {
        $this->run(['GET', 'POST'], function (string $method, array $user): void {
            if ($method === 'POST') {
                $uuid = $this->designerTemplates->createTemplate($user, $this->bodyArray());
                $this->json(201, ['success' => true, 'template_id' => $uuid]);

                return;
            }
            $filters = [];
            foreach (['status', 'search'] as $key) {
                $value = $this->input->get($key);
                if (is_string($value) && trim($value) !== '') {
                    $filters[$key] = trim($value);
                }
            }
            $this->json(200, ['success' => true, 'templates' => $this->designerTemplates->listTemplates($user['branch_id'], $filters)]);
        });
    }

    // GET|PUT|DELETE api/reportcard/designer/templates/{id}
    public function template(string $id = ''): void
    {
        $this->run(['GET', 'PUT', 'DELETE'], function (string $method, array $user) use ($id): void {
            if ($method === 'PUT') {
                $result = $this->designerTemplates->updateTemplate($user, $id, $this->bodyObject());
                $this->json(200, ['success' => true] + $result);

                return;
            }
            if ($method === 'DELETE') {
                $this->designerTemplates->deleteTemplate($user, $id);
                $this->json(200, ['success' => true]);

                return;
            }
            $this->json(200, ['success' => true] + $this->designerTemplates->getTemplate($user['branch_id'], $id));
        });
    }

    // POST api/reportcard/designer/templates/{id}/duplicate
    public function duplicate(string $id = ''): void
    {
        $this->run(['POST'], function (string $method, array $user) use ($id): void {
            $uuid = $this->designerTemplates->duplicateTemplate($user, $id, $this->bodyArray());
            $this->json(201, ['success' => true, 'template_id' => $uuid]);
        });
    }

    /**
     * Method check, auth, install check and error mapping around an action.
     *
     * @param list<string>                  $methods
     * @param callable(string, array): void $action
     */
    private function run(array $methods, callable $action): void
    {
        try {
            $method = strtoupper((string) $this->input->server('REQUEST_METHOD'));
            if (!in_array($method, $methods, true)) {
                header('Allow: ' . implode(', ', $methods));
                throw new ReportCardDesignerException(405, 'Method not allowed.');
            }
            $user = $this->designerUser();
            $this->designerTemplates->assertInstalled();
            $action($method, $user);
        } catch (ReportCardDesignerException $exception) {
            $this->json($exception->getHttpCode(), ['success' => false, 'message' => $exception->getMessage()] + $exception->getExtra());
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(6));
            $this->logApiError('ReportCardDesignerTemplates', $errorId, $throwable);
            $this->json(500, ['success' => false, 'message' => 'Something went wrong. Please try again or contact support with error id ' . $errorId . '.', 'error_id' => $errorId]);
        }
    }

    /**
     * @return array{id:int,type:string,branch_id:int}
     */
    private function designerUser(): array
    {
        try {
            $claims = (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            throw new ReportCardDesignerException(401, 'Unauthorized');
        }

        $audience = $this->objOfJwt->audienceOf($claims);
        if (!in_array($audience, ['admin', 'staff'], true)) {
            throw new ReportCardDesignerException(403, 'The report card designer is available to school administrators and staff only.');
        }

        $id = (int) ($claims['ID'] ?? 0);
        $branchId = $audience === 'admin' ? $id : (int) ($claims['branchID'] ?? 0);
        if ($id <= 0 || $branchId <= 0) {
            throw new ReportCardDesignerException(401, 'Unauthorized');
        }

        return ['id' => $id, 'type' => $audience, 'branch_id' => $branchId];
    }

    /**
     * Raw JSON body (no xss_clean - template text, colours like
     * "rgba(...)" and markup-like strings must be stored exactly as sent;
     * the designer escapes on render).
     */
    private function rawBody(): string
    {
        $raw = $this->getRawRequestBody();
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            throw new ReportCardDesignerException(413, 'Request body is too large (max 2 MB).');
        }

        return $raw;
    }

    /**
     * @return array<string,mixed>
     */
    private function bodyArray(): array
    {
        $raw = $this->rawBody();
        if (trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new ReportCardDesignerException(400, 'The request body must be a JSON object.');
        }

        return $data;
    }

    /**
     * Decoded as stdClass so empty JSON objects stay objects when re-encoded.
     */
    private function bodyObject(): stdClass
    {
        $data = json_decode($this->rawBody(), false, 512);
        if (!$data instanceof stdClass) {
            throw new ReportCardDesignerException(400, 'The request body must be a JSON object.');
        }

        return $data;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function json(int $code, array $payload): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if (defined('ENVIRONMENT') && ENVIRONMENT === 'testing') {
            return;
        }
        exit;
    }
}
