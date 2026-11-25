<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceService.php';
require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceReportService.php';
require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceSubstituteService.php';
require_once APPPATH . 'libraries/subject_attendance/AcademicTermService.php';
require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceExportBuilder.php';
require_once APPPATH . 'libraries/subject_attendance/SubjectAttendanceExportWriter.php';

/**
 * Subject-wise (lecture-wise) student attendance: admin web panel and
 * teacher app. Routes: application/config/routes.php (api/subject_attendance/...).
 * Docs: docs/api/subject-wise-attendance-admin.md and
 * docs/api/subject-wise-attendance-teacherapp.md.
 *
 * - Tenant: selected by the Db_switcher hook from the validated JWT.
 * - Access: admin (role "school"), web staff (role "staff"), principal and
 *   teachers (numeric role). Teachers only see / mark the lectures they
 *   take; the rules live in the subject_attendance services.
 * - Enabled only when the institution feature student_attendance_mode is
 *   "period" or "both" (403 FEATURE_DISABLED otherwise). The existing daily
 *   attendance APIs are not affected.
 * - Responses: {Status, message, data, errors} envelope; exports stream a
 *   file (format=xlsx | pdf).
 */
class SubjectAttendance extends MY_Controller
{
    private const DEFAULT_LIMIT = 20;
    private const MAX_LIMIT = 100;
    private const EXPORT_LIMIT = 5000;
    private const ADMIN_ROLES = ['school', 'staff', 'principal'];
    private const RANGE_KEYS = ['from', 'to', 'term_id'];

    private ?SubjectAttendanceService $service = null;
    private ?SubjectAttendanceReportService $reports = null;
    private ?SubjectAttendanceSubstituteService $substitutes = null;
    private ?AcademicTermService $terms = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('SubjectAttendanceModel');
        $this->load->model('AcademicTermModel');
        $this->load->helper('institution');
    }

    /** GET api/subject_attendance/settings */
    public function settings()
    {
        $this->handle('GET', function (array $actor) {
            return $this->service()->settings($actor);
        }, 'Subject-wise attendance settings.', false);
    }

    /** GET api/subject_attendance/lectures?date=&class_id=&section_id= */
    public function lectures()
    {
        $this->handle('GET', function (array $actor) {
            return $this->service()->lecturesForDay($actor, $this->query(['date', 'class_id', 'section_id']));
        }, 'Lectures.');
    }

    /**
     * GET api/subject_attendance/roster
     *   ?timetable_detail_id=&date=   timetable lecture
     *   ?lecture_id=                  marked lecture
     *   ?class_id=&section_id=&subject_id=&date=   new extra lecture
     */
    public function roster()
    {
        $this->handle('GET', function (array $actor) {
            $query = $this->query(
                ['timetable_detail_id', 'lecture_id', 'date', 'class_id', 'section_id', 'subject_id']
            );

            return $this->service()->roster($actor, $query);
        }, 'Lecture students.');
    }

    /** POST api/subject_attendance/mark */
    public function mark()
    {
        $this->handle('POST', function (array $actor) {
            return $this->service()->mark($actor, $this->body(), $this->transaction());
        }, 'Attendance saved.');
    }

    /** GET | DELETE api/subject_attendance/lecture/{id} */
    public function lecture(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', function (array $actor) use ($id) {
                return $this->service()->deleteLecture($actor, (int) $id, $this->transaction());
            }, 'Lecture attendance deleted.');

            return;
        }
        $this->handle('GET', function (array $actor) use ($id) {
            return $this->service()->lecture($actor, (int) $id);
        }, 'Lecture attendance.');
    }

    /**
     * GET api/subject_attendance/history
     *   ?from=&to=&term_id=&class_id=&section_id=&subject_id=&teacher_id=&lecture_type=
     */
    public function history()
    {
        $this->handle('GET', function (array $actor) {
            [$page, $limit, $offset] = $this->paging();
            $result = $this->service()->history($actor, $this->historyQuery(), $offset, $limit);

            return [
                'items'      => $result['rows'],
                'term'       => $result['term'],
                'pagination' => $this->paginationMeta($result['total'], $page, $limit),
            ];
        }, 'Marked lectures.');
    }

    /** GET | POST api/subject_attendance/substitutes */
    public function substitutes()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', function (array $actor) {
                return $this->substituteService()->assign($actor, $this->body());
            }, 'Substitute assigned.');

            return;
        }
        $this->handle('GET', function (array $actor) {
            return $this->substituteService()->list($actor, $this->substituteQuery());
        }, 'Substitute teachers.');
    }

    /** DELETE api/subject_attendance/substitutes/{id} */
    public function substitute(string $id)
    {
        $this->handle('DELETE', function (array $actor) use ($id) {
            return $this->substituteService()->remove($actor, (int) $id);
        }, 'Substitute removed.');
    }

    /** GET api/subject_attendance/report/pending?from=&to=&class_id=&section_id=&teacher_id= */
    public function pending()
    {
        $this->handle('GET', function (array $actor) {
            return $this->reportService()->pending($actor, $this->pendingQuery());
        }, 'Lectures not marked.');
    }

    /** GET api/subject_attendance/report/summary?class_id=&section_id=&subject_id=&term_id=|from=&to=&min_percent= */
    public function summary()
    {
        $this->handle('GET', function (array $actor) {
            return $this->reportService()->classSummary($actor, $this->reportQuery());
        }, 'Subject-wise attendance summary.');
    }

    /** GET api/subject_attendance/report/shortage?class_id=&section_id=&subject_id=&term_id=|from=&to=&min_percent= */
    public function shortage()
    {
        $this->handle('GET', function (array $actor) {
            return $this->reportService()->shortage($actor, $this->reportQuery());
        }, 'Attendance shortage list.');
    }

    /** GET api/subject_attendance/report/register?class_id=&section_id=&subject_id=&term_id=|from=&to= */
    public function register()
    {
        $this->handle('GET', function (array $actor) {
            return $this->reportService()->register($actor, $this->reportQuery());
        }, 'Subject attendance register.');
    }

    /** GET api/subject_attendance/report/day?class_id=&section_id=&date= */
    public function day()
    {
        $this->handle('GET', function (array $actor) {
            return $this->reportService()->dayView($actor, $this->query(['class_id', 'section_id', 'date']));
        }, 'Day-wise lecture attendance.');
    }

    /** GET api/subject_attendance/report/semester?class_id=&section_id=&subject_id=&min_percent= */
    public function semester()
    {
        $this->handle('GET', function (array $actor) {
            return $this->reportService()->semesterReport($actor, $this->reportQuery());
        }, 'Semester-wise attendance.');
    }

    /**
     * GET api/subject_attendance/report/student/{student_session_id}
     *   ?term_id=|from=&to=&min_percent=&with_lectures=1
     */
    public function student(string $studentSessionId)
    {
        $this->handle('GET', function (array $actor) use ($studentSessionId) {
            $query = $this->query(array_merge(self::RANGE_KEYS, ['min_percent', 'with_lectures']));

            return $this->reportService()->studentReport($actor, (int) $studentSessionId, $query);
        }, 'Student subject-wise attendance.');
    }

    /**
     * GET api/subject_attendance/report/{report}/export?format=xlsx|pdf&...
     * report: summary | shortage | register | day | pending | semester |
     *         student (student_session_id=) | history | substitutes
     * Same parameters and permissions as the JSON report.
     */
    public function export(string $report)
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== 'GET') {
                throw new SubjectAttendanceException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $format = strtolower((string) ($this->input->get('format', true) ?: 'xlsx'));
            if (!in_array($format, ['xlsx', 'pdf'], true)) {
                throw SubjectAttendanceException::validation(['format' => 'format must be xlsx or pdf.']);
            }
            if (!in_array($report, SubjectAttendanceExportBuilder::REPORTS, true)) {
                throw SubjectAttendanceException::notFound('Unknown report.');
            }
            $actor = $this->actor();
            $this->service()->assertEnabled($actor['branch_id']);
            $table = (new SubjectAttendanceExportBuilder())->build($report, $this->exportData($actor, $report));

            (new SubjectAttendanceExportWriter())->stream($table, $this->schoolName($actor['branch_id']), $format);
        } catch (SubjectAttendanceException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (Throwable $throwable) {
            $this->serverError($throwable);
        }
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    private function exportData(array $actor, string $report): array
    {
        switch ($report) {
            case 'summary':
                return $this->reportService()->classSummary($actor, $this->reportQuery());
            case 'shortage':
                return $this->reportService()->shortage($actor, $this->reportQuery());
            case 'register':
                return $this->reportService()->register($actor, $this->reportQuery());
            case 'day':
                return $this->reportService()->dayView($actor, $this->query(['class_id', 'section_id', 'date']));
            case 'pending':
                return $this->reportService()->pending($actor, $this->pendingQuery());
            case 'semester':
                return $this->reportService()->semesterReport($actor, $this->reportQuery());
            case 'student':
                $query = $this->query(array_merge(self::RANGE_KEYS, ['min_percent', 'student_session_id']));

                return $this->reportService()->studentReport($actor, (int) ($query['student_session_id'] ?? 0), $query);
            case 'history':
                $result = $this->service()->history($actor, $this->historyQuery(), 0, self::EXPORT_LIMIT);

                return ['items' => $result['rows'], 'term' => $result['term']]
                    + $this->query(['from', 'to']) + ['to' => date('Y-m-d')];
            default:
                return ['items' => $this->substituteService()->list($actor, $this->substituteQuery())];
        }
    }

    private function handle(string $method, callable $action, string $message, bool $requireEnabled = true): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== $method) {
                throw new SubjectAttendanceException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $actor = $this->actor();
            if ($requireEnabled) {
                $this->service()->assertEnabled($actor['branch_id']);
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
        $this->logApiError('subject_attendance', $errorId, $throwable);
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
        $branchId = (int) ($jwt['branchID'] ?? 0);
        $id = (int) ($jwt['ID'] ?? 0);
        $sessionId = (int) ($jwt['active_session'] ?? 0);
        if ($branchId <= 0 || $id <= 0) {
            throw new SubjectAttendanceException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        if ($sessionId <= 0) {
            throw new SubjectAttendanceException(
                409,
                'No active session. Set the active session first.',
                'NO_ACTIVE_SESSION'
            );
        }

        $role = isset($jwt['role']) && is_scalar($jwt['role']) ? trim((string) $jwt['role']) : '';
        if (in_array($role, self::ADMIN_ROLES, true)) {
            $type = SubjectAttendanceService::ACTOR_ADMIN;
        } elseif ($role !== '' && ctype_digit($role)) {
            // Teacher app login: role = roles.id, ID = staff.id
            $type = SubjectAttendanceService::ACTOR_TEACHER;
        } else {
            throw new SubjectAttendanceException(403, 'Staff login required.', 'FORBIDDEN');
        }

        return ['type' => $type, 'id' => $id, 'branch_id' => $branchId, 'session_id' => $sessionId];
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

    private function service(): SubjectAttendanceService
    {
        if ($this->service === null) {
            $this->load->library('ActivityLog');
            $this->service = new SubjectAttendanceService(
                $this->SubjectAttendanceModel,
                $this->moduleConfig(),
                $this->feature(),
                date('Y-m-d'),
                function (int $branchId, array $students): void {
                    $this->queueAbsentAlerts($branchId, $students);
                },
                function (array $entry): void {
                    $this->activitylog->save($entry);
                },
                $this->termService()
            );
        }

        return $this->service;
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

    private function substituteService(): SubjectAttendanceSubstituteService
    {
        if ($this->substitutes === null) {
            $this->substitutes = new SubjectAttendanceSubstituteService(
                $this->SubjectAttendanceModel,
                $this->moduleConfig(),
                $this->feature(),
                date('Y-m-d')
            );
        }

        return $this->substitutes;
    }

    /**
     * Runs $work in one DB transaction. db_debug is switched off meanwhile so
     * a failed query returns false (the model turns it into an exception)
     * instead of printing CI's error page.
     *
     * @return callable(callable):mixed
     */
    private function transaction(): callable
    {
        return function (callable $work) {
            $debug = $this->db->db_debug;
            $this->db->db_debug = false;
            $this->db->trans_begin();
            try {
                $result = $work();
                if ($this->db->trans_status() === false) {
                    throw new RuntimeException('Database transaction failed');
                }
                $this->db->trans_commit();

                return $result;
            } catch (Throwable $throwable) {
                $this->db->trans_rollback();
                throw $throwable;
            } finally {
                $this->db->db_debug = $debug;
            }
        };
    }

    private function schoolName(int $branchId): string
    {
        $this->load->model('BranchModel');
        $branch = $this->BranchModel->getBranchDetails($branchId);

        return is_array($branch) && isset($branch[0]['branch_name']) ? (string) $branch[0]['branch_name'] : '';
    }

    /**
     * Same channels as the daily attendance alert: one push per student
     * through the notification.push queue plus a notification_table row.
     *
     * @param list<array<string,mixed>> $students
     */
    private function queueAbsentAlerts(int $branchId, array $students): void
    {
        $this->load->model('CommonModel');
        $branchName = $this->schoolName($branchId);
        $title = 'Lecture Attendance';

        $pushes = [];
        $whatsApp = [];
        foreach ($students as $student) {
            $message = 'Dear Parent, ' . trim((string) $student['full_name']) . ' was marked absent in the '
                . $student['subject_name'] . ' lecture (' . substr((string) $student['time_from'], 0, 5) . ' - '
                . substr((string) $student['time_to'], 0, 5) . ') on ' . $student['attendance_date'] . '.'
                . ($branchName !== '' ? ' Regards, ' . $branchName : '');
            $whatsApp[] = [
                'title'    => $title,
                'message'  => $message,
                'audience' => ['type' => 'student_ids', 'ids' => [(int) $student['student_id']]],
            ];
            $token = (string) ($student['device_token'] ?? '');
            if ($token !== '') {
                $pushes[] = [
                    'title'    => $title,
                    'message'  => $message,
                    'path'     => 'subject_attendance',
                    'audience' => ['type' => 'tokens', 'tokens' => [$token]],
                ];
            }
            $this->CommonModel->data_insert('notification_table', [
                'student_id'  => (int) $student['student_id'],
                'fk_branchID' => $branchId,
                'type'        => 'student',
                'message'     => $message,
                'title'       => $title,
            ]);
        }
        if ($pushes !== []) {
            $this->load->library('PushNotificationQueue');
            $this->pushnotificationqueue->dispatchMany(
                $branchId,
                $pushes,
                ['module' => 'subject_attendance', 'id' => (int) ($students[0]['lecture_id'] ?? 0)]
            );
        }
        if ($whatsApp !== []) {
            $this->load->library('WhatsAppNotificationQueue');
            $this->whatsappnotificationqueue->dispatchMany(
                $branchId,
                'subject_attendance_absent',
                $whatsApp,
                ['module' => 'subject_attendance', 'id' => (int) ($students[0]['lecture_id'] ?? 0)]
            );
        }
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

    /**
     * @return array<string,string>
     */
    private function reportQuery(): array
    {
        return $this->query(array_merge(self::RANGE_KEYS, ['class_id', 'section_id', 'subject_id', 'min_percent']));
    }

    /**
     * @return array<string,string>
     */
    private function historyQuery(): array
    {
        return $this->query(array_merge(
            self::RANGE_KEYS,
            ['class_id', 'section_id', 'subject_id', 'teacher_id', 'lecture_type']
        ));
    }

    /**
     * @return array<string,string>
     */
    private function pendingQuery(): array
    {
        return $this->query(['from', 'to', 'class_id', 'section_id', 'teacher_id']);
    }

    /**
     * @return array<string,string>
     */
    private function substituteQuery(): array
    {
        return $this->query(['date', 'from', 'to', 'teacher_id', 'class_id', 'section_id']);
    }

    /**
     * @return array{0:int,1:int,2:int} [page, limit, offset]
     */
    private function paging(): array
    {
        $page = max(1, (int) ($this->input->get('page') ?: 1));
        $limit = max(1, min(self::MAX_LIMIT, (int) ($this->input->get('limit') ?: self::DEFAULT_LIMIT)));

        return [$page, $limit, ($page - 1) * $limit];
    }

    /**
     * JSON request body (object).
     *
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
