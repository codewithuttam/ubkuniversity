<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/CreatorJwt.php';
require_once __DIR__ . '/StudentPanelException.php';

/**
 * Shared plumbing for the student panel controllers added for
 * docs/api/student-panel-services.md (StudentRequest, Events, Scholarship,
 * Hostel, Canteen and the new StudentExam actions). Kept outside
 * application/controllers so it is not routable.
 *
 * - The student comes only from the validated JWT (ID, branchID,
 *   active_session); nothing here reads a student, branch or session from
 *   the request.
 * - Envelope {Status, data, msg} (+ pagination on lists), as the panel's
 *   existing endpoints use.
 * - 401 only for a missing/expired token (the panel then refreshes the
 *   login), 403 for a non-student token, 400 for input errors, 500 with an
 *   error id (never an empty body) for anything unexpected.
 */
abstract class StudentPanelController extends MY_Controller
{
    protected const DEFAULT_PER_PAGE = 10;
    protected const MAX_PER_PAGE = 100;

    /** @var array{student_id:int,branch_id:int,session_id:int,ip:?string}|null */
    private ?array $student = null;

    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
    }

    /**
     * Runs one action: method check, student check, error mapping. The
     * action returns [data, msg] or [data, msg, pagination], or null when it
     * has already sent a file.
     */
    protected function run(string $method, callable $action): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== $method) {
                throw new StudentPanelException(405, 'Method not allowed.');
            }
            $result = $action($this->student());
            if ($result === null) {
                return;
            }
            $payload = ['Status' => 'Success', 'data' => $result[0], 'msg' => $result[1]];
            if (isset($result[2])) {
                $payload['pagination'] = $result[2];
            }
            $this->send(200, $payload);
        } catch (StudentPanelException $exception) {
            $this->send($exception->getHttpCode(), ['Status' => 'Failed', 'data' => [], 'msg' => $exception->getMessage()]);
        } catch (mysqli_sql_exception $exception) {
            if ($exception->getCode() !== 1146) {
                $this->fail($exception);

                return;
            }
            // 1146: the school has not run tenant migration 20261212_031 yet.
            $this->send(503, ['Status' => 'Failed', 'data' => [], 'msg' => 'This service is not set up for your institution yet.']);
        } catch (Throwable $throwable) {
            $this->fail($throwable);
        }
    }

    private function fail(Throwable $throwable): void
    {
        $errorId = bin2hex(random_bytes(6));
        $this->logApiError('student_panel', $errorId, $throwable);
        $this->send(500, ['Status' => 'Failed', 'data' => [], 'msg' => 'Something went wrong. Please try again later (error id ' . $errorId . ').']);
    }

    /**
     * @return array{student_id:int,branch_id:int,session_id:int,ip:?string}
     */
    protected function student(): array
    {
        if ($this->student !== null) {
            return $this->student;
        }
        try {
            $jwt = (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            throw new StudentPanelException(401, 'Your login has expired. Please sign in again.');
        }
        if (($jwt['role'] ?? '') !== 'student') {
            throw new StudentPanelException(403, 'This service is for student logins only.');
        }
        $studentId = (int) ($jwt['ID'] ?? 0);
        $branchId = (int) ($jwt['branchID'] ?? 0);
        if ($studentId <= 0 || $branchId <= 0) {
            throw new StudentPanelException(401, 'Your login has expired. Please sign in again.');
        }

        return $this->student = [
            'student_id' => $studentId,
            'branch_id'  => $branchId,
            'session_id' => (int) ($jwt['active_session'] ?? 0),
            // REMOTE_ADDR directly: CI3's ip_address() raises a PHP 8.2 deprecation notice.
            'ip'         => isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null,
        ];
    }

    /**
     * @return array{0:int,1:int,2:int} [page, per_page, offset]
     */
    protected function paging(int $default = self::DEFAULT_PER_PAGE): array
    {
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        $page = ($page === null || $page === '') ? 1 : $page;
        $perPage = ($perPage === null || $perPage === '') ? $default : $perPage;
        if (!ctype_digit((string) $page) || (int) $page < 1) {
            throw new StudentPanelException(400, 'page must be a whole number from 1.');
        }
        if (!ctype_digit((string) $perPage) || (int) $perPage < 1 || (int) $perPage > self::MAX_PER_PAGE) {
            throw new StudentPanelException(400, 'per_page must be a whole number from 1 to ' . self::MAX_PER_PAGE . '.');
        }

        return [(int) $page, (int) $perPage, ((int) $page - 1) * (int) $perPage];
    }

    /**
     * @return array{current_page:int,total_pages:int,total_rows:int}
     */
    protected function pagination(int $page, int $perPage, int $total): array
    {
        return ['current_page' => $page, 'total_pages' => (int) ceil($total / max(1, $perPage)), 'total_rows' => $total];
    }

    /**
     * JSON body without xss_clean: student text is stored as typed and
     * escaped where it is shown.
     *
     * @return array<string,mixed>
     */
    protected function body(): array
    {
        $raw = $this->getRawRequestBody();
        if (trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new StudentPanelException(400, 'The request body must be a JSON object.');
        }

        return $data;
    }

    protected function sendFile(string $bytes, string $mime, string $fileName): void
    {
        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($bytes));
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $fileName) . '"');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        if (!defined('ENVIRONMENT') || ENVIRONMENT !== 'testing') {
            exit;
        }
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function send(int $code, array $payload): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        if (!defined('ENVIRONMENT') || ENVIRONMENT !== 'testing') {
            exit;
        }
    }
}
