<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/certificates/CertificateBaseController.php';
require_once __DIR__ . '/StudentPanelException.php';

/**
 * Staff side of the student panel services (branch admin and staff logins):
 * answering student requests, events, scholarship openings, mess menus and
 * admit card holds. Extends CertificateBaseController so student
 * certificate requests can be handed to Certificate Management with the
 * same user, permissions and engine as the certificate screens.
 *
 * Envelope {Status, message, data, errors}, like the other newer staff modules.
 */
abstract class StudentPanelAdminController extends CertificateBaseController
{
    /**
     * @param callable(array):mixed $action receives the certificate user
     *        {id, type: admin|staff, role_id, branch_id, session_id, ip, user_agent};
     *        returns response data, or null when it has sent a file
     */
    protected function run(string $method, callable $action, string $message): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== $method) {
                throw new CertificateException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $user = $this->certificateUser();
            $data = $action($user);
            if ($data !== null) {
                $this->response(200, $message, $data, []);
            }
        } catch (StudentPanelException $exception) {
            $code = $exception->getHttpCode() === 200 ? 404 : $exception->getHttpCode();
            $this->response($code, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage(), 'code' => $code === 404 ? 'NOT_FOUND' : 'VALIDATION_FAILED']]);
        } catch (CertificateException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (mysqli_sql_exception $exception) {
            if ($exception->getCode() !== 1146) {
                $this->fail($exception);

                return;
            }
            $message = 'Student panel services are not installed for this school yet. An administrator must run tenant migration 20261212_031.';
            $this->response(503, $message, null, [['field' => null, 'message' => $message, 'code' => 'MODULE_NOT_INSTALLED']]);
        } catch (Throwable $throwable) {
            $this->fail($throwable);
        }
    }

    /**
     * Raw JSON body (no xss_clean); values are validated by the services.
     *
     * @return array<string,mixed>
     */
    protected function body(): array
    {
        try {
            return parent::body();
        } catch (CertificateException $exception) {
            throw StudentPanelException::invalid($exception->getMessage());
        }
    }

    protected function requiredId($value, string $field = 'id'): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }
        throw StudentPanelException::invalid($field . ' is required.');
    }

    /**
     * @param array{rows:list<array<string,mixed>>,total:int} $result
     * @return array<string,mixed>
     */
    protected function page(array $result, int $page, int $limit): array
    {
        return ['items' => $result['rows'], 'pagination' => $this->paginationMeta($result['total'], $page, $limit)];
    }
}
