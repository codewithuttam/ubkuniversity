<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceService.php';
require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceReportService.php';
require_once APPPATH . 'libraries/subject_attendance/AcademicTermService.php';
require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceExportBuilder.php';
require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceExportWriter.php';

/**
 * Subject-wise attendance for the student / parent app (read-only, own data).
 * Routes: api/subject_attendance/student/... (application/config/routes.php).
 * Docs: docs/api/subject-wise-attendance-students.md.
 *
 * The student is always taken from the JWT (ID = students.id); nothing in
 * the request can select another student.
 */
class StudentSubjectAttendance extends MY_Controller
{
    private ?SubjectAttendanceReportService $reports = null;
    private ?AcademicTermService $terms = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('SubjectAttendanceModel');
        $this->load->model('AcademicTermModel');
        $this->load->helper('institution');
    }

    /** GET api/subject_attendance/student/settings */
    public function settings()
    {
        $this->handle(function (array $actor) {
            $service = new SubjectAttendanceService(
                $this->SubjectAttendanceModel,
                $this->moduleConfig(),
                $this->feature(),
                date('Y-m-d'),
                null,
                null,
                $this->termService()
            );
            $settings = $service->settings($actor);

            return [
                'enabled'             => $settings['enabled'] && $settings['installed'],
                'attendance_mode'     => $settings['attendance_mode'],
                'statuses'            => $settings['statuses'],
                'default_min_percent' => $settings['default_min_percent'],
                'semesters'           => $settings['semesters'],
            ];
        }, 'Subject-wise attendance settings.', false);
    }

    /** GET api/subject_attendance/student/summary?term_id=|from=&to= */
    public function summary()
    {
        $this->handle(function (array $actor) {
            return $this->reportService()->studentSummary($actor, $this->query(['from', 'to', 'term_id']));
        }, 'Subject-wise attendance.');
    }

    /** GET api/subject_attendance/student/summary/export?format=pdf|xlsx&term_id=|from=&to= */
    public function summaryExport()
    {
        try {
            $format = strtolower((string) ($this->input->get('format', true) ?: 'pdf'));
            if (!in_array($format, SubjectAttendanceExportWriter::FORMATS, true)) {
                throw SubjectAttendanceException::validation(['format' => 'format must be pdf or xlsx.']);
            }
            $actor = $this->actor();
            $this->reportService()->assertEnabled($actor['branch_id']);
            $data = $this->reportService()->studentSummary($actor, $this->query(['from', 'to', 'term_id']));
            $table = (new SubjectAttendanceExportBuilder())->build('student', $data);

            $this->load->model('BranchModel');
            $branch = $this->BranchModel->getBranchDetails($actor['branch_id']);
            $schoolName = is_array($branch) && isset($branch[0]['branch_name'])
                ? (string) $branch[0]['branch_name']
                : '';
            (new SubjectAttendanceExportWriter())->stream($table, $schoolName, $format);
        } catch (SubjectAttendanceException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (Throwable $throwable) {
            $this->serverError($throwable);
        }
    }

    /** GET api/subject_attendance/student/semesters */
    public function semesters()
    {
        $this->handle(function (array $actor) {
            return $this->reportService()->studentSemesters($actor, []);
        }, 'Semester-wise attendance.');
    }

    /** GET api/subject_attendance/student/subject/{subject_id}?term_id=|from=&to= */
    public function subject(string $subjectId)
    {
        $this->handle(function (array $actor) use ($subjectId) {
            if (!ctype_digit($subjectId) || (int) $subjectId <= 0) {
                throw SubjectAttendanceException::validation(['subject_id' => 'subject_id must be a positive number.']);
            }
            $query = $this->query(['from', 'to', 'term_id']);

            return $this->reportService()->studentSubjectLectures($actor, (int) $subjectId, $query);
        }, 'Subject lectures.');
    }

    /** GET api/subject_attendance/student/day?date= */
    public function day()
    {
        $this->handle(function (array $actor) {
            return $this->reportService()->studentDay($actor, $this->query(['date']));
        }, 'Lectures of the day.');
    }

    // ------------------------------------------------------------------

    private function handle(callable $action, string $message, bool $requireEnabled = true): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== 'GET') {
                throw new SubjectAttendanceException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $actor = $this->actor();
            if ($requireEnabled) {
                $this->reportService()->assertEnabled($actor['branch_id']);
            }
            $this->response(200, $message, $action($actor), []);
        } catch (SubjectAttendanceException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (Throwable $throwable) {
            $this->serverError($throwable);
        }
    }

    private function serverError(Throwable $throwable): void
    {
        $errorId = bin2hex(random_bytes(6));
        $this->logApiError('subject_attendance_student', $errorId, $throwable);
        $this->response(
            500,
            'Something went wrong. Please try again or contact support with error id ' . $errorId . '.',
            null,
            [['field' => null, 'message' => 'Server error.', 'code' => 'SERVER_ERROR', 'error_id' => $errorId]]
        );
    }

    /**
     * @return array{type:string,id:int,branch_id:int,session_id:int}
     */
    private function actor(): array
    {
        try {
            $jwt = (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            throw new SubjectAttendanceException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        if (($jwt['role'] ?? '') !== 'student') {
            throw new SubjectAttendanceException(403, 'Student login required.', 'FORBIDDEN');
        }
        $actor = [
            'type'       => SubjectAttendanceService::ACTOR_STUDENT,
            'id'         => (int) ($jwt['ID'] ?? 0),
            'branch_id'  => (int) ($jwt['branchID'] ?? 0),
            'session_id' => (int) ($jwt['active_session'] ?? 0),
        ];
        if ($actor['id'] <= 0 || $actor['branch_id'] <= 0 || $actor['session_id'] <= 0) {
            throw new SubjectAttendanceException(401, 'Unauthorized', 'UNAUTHORIZED');
        }

        return $actor;
    }

    /**
     * @return array<string,mixed>
     */
    private function moduleConfig(): array
    {
        $this->config->load('subject_attendance', true);

        return (array) $this->config->item('subject_attendance');
    }

    private function feature(): callable
    {
        return static function (int $branchId, string $key): ?string {
            return institution_feature($branchId, $key);
        };
    }

    private function termService(): AcademicTermService
    {
        if ($this->terms === null) {
            $this->terms = new AcademicTermService($this->AcademicTermModel);
        }

        return $this->terms;
    }

    private function reportService(): SubjectAttendanceReportService
    {
        if ($this->reports === null) {
            $this->reports = new SubjectAttendanceReportService(
                $this->SubjectAttendanceModel,
                $this->moduleConfig(),
                $this->feature(),
                date('Y-m-d'),
                $this->termService()
            );
        }

        return $this->reports;
    }

    /**
     * @param list<string> $keys
     * @return array<string,string>
     */
    private function query(array $keys): array
    {
        $values = [];
        foreach ($keys as $key) {
            $value = $this->input->get($key, true);
            if ($value !== null && $value !== '' && is_scalar($value)) {
                $values[$key] = trim((string) $value);
            }
        }

        return $values;
    }
}
