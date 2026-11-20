<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/subject_attendance/AcademicTermService.php';

/**
 * Academic terms (semesters) of the active session.
 * Routes: api/academic_terms, api/academic_terms/{id}.
 * Docs: docs/api/subject-wise-attendance-admin.md (Semesters).
 *
 * GET for admin and staff (teacher app reads it for the semester filter);
 * create / update / delete for the branch administrator (role "school").
 */
class AcademicTerms extends MY_Controller
{
    private ?AcademicTermService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('AcademicTermModel');
    }

    /** GET | POST api/academic_terms */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', true, function (array $actor) {
                return $this->service()->create($actor['branch_id'], $actor['session_id'], $actor['id'], $this->body());
            }, 'Semester created.');

            return;
        }
        $this->handle('GET', false, function (array $actor) {
            return $this->service()->list($actor['branch_id'], $actor['session_id']);
        }, 'Semesters.');
    }

    /** GET | PUT | DELETE api/academic_terms/{id} */
    public function term(string $id)
    {
        $method = (string) $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', true, function (array $actor) use ($id) {
                return $this->service()->update($actor['branch_id'], $actor['session_id'], (int) $id, $this->body());
            }, 'Semester updated.');

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', true, function (array $actor) use ($id) {
                return $this->service()->delete($actor['branch_id'], $actor['session_id'], (int) $id);
            }, 'Semester deleted.');

            return;
        }
        $this->handle('GET', false, function (array $actor) use ($id) {
            return $this->service()->get($actor['branch_id'], $actor['session_id'], (int) $id);
        }, 'Semester.');
    }

    // ------------------------------------------------------------------

    private function handle(string $method, bool $adminOnly, callable $action, string $message): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== $method) {
                throw new SubjectAttendanceException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $actor = $this->actor($adminOnly);
            $this->response(200, $message, $action($actor), []);
        } catch (SubjectAttendanceException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(6));
            $this->logApiError('academic_terms', $errorId, $throwable);
            $this->response(
                500,
                'Something went wrong. Please try again or contact support with error id ' . $errorId . '.',
                null,
                [['field' => null, 'message' => 'Server error.', 'code' => 'SERVER_ERROR', 'error_id' => $errorId]]
            );
        }
    }

    /**
     * @return array{id:int,branch_id:int,session_id:int}
     */
    private function actor(bool $adminOnly): array
    {
        try {
            $jwt = (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            throw new SubjectAttendanceException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        $actor = [
            'id'         => (int) ($jwt['ID'] ?? 0),
            'branch_id'  => (int) ($jwt['branchID'] ?? 0),
            'session_id' => (int) ($jwt['active_session'] ?? 0),
        ];
        if ($actor['id'] <= 0 || $actor['branch_id'] <= 0) {
            throw new SubjectAttendanceException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        if ($actor['session_id'] <= 0) {
            throw new SubjectAttendanceException(
                409,
                'No active session. Set the active session first.',
                'NO_ACTIVE_SESSION'
            );
        }
        if ($adminOnly && ($jwt['role'] ?? '') !== 'school') {
            throw SubjectAttendanceException::forbidden('Only a branch administrator can change semesters.');
        }

        return $actor;
    }

    private function service(): AcademicTermService
    {
        if ($this->service === null) {
            $this->service = new AcademicTermService($this->AcademicTermModel);
        }

        return $this->service;
    }

    /**
     * @return array<string,mixed>
     */
    private function body(): array
    {
        $raw = $this->getRawRequestBody();
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new SubjectAttendanceException(400, 'The request body must be a JSON object.', 'INVALID_JSON');
        }

        return $this->normalizeRequestData($data);
    }
}
