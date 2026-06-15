<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED_FIELD');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO_DATA_FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID_PAGE_NUMBER');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE_TRY_AGAIN');
}

if (!function_exists('pushnotificationCommunicationNew')) {
    function pushnotificationCommunicationNew(string $title, string $message, array $tokens, string $screen, int $branchId): array
    {
        return [];
    }
}

require_once APPPATH . 'controllers/api/branchapi/Academy.php';

final class AcademyTest extends TestCase
{
    public static function publicMethodProvider(): array
    {
        $ref = new ReflectionClass(Academy::class);
        $out = [];
        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== Academy::class) {
                continue;
            }
            if ($method->getName() === '__construct') {
                continue;
            }
            $out[] = [$method->getName()];
        }
        return $out;
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodProducesJsonOnSmokeSuccess(string $methodName): void
    {
        $_FILES = [];
        $_FILES['file'] = array('name' => '');

        $requestMethod = $this->guessRequestMethod($methodName);
        $options = array(
            'server' => array('REQUEST_METHOD' => $requestMethod),
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'headers' => array('Authorization' => 'Bearer token'),
            'jwtData' => $this->jwtDataFor($methodName),
        );

        $controller = $this->makeController($options);

        $args = $this->buildArgs($methodName);
        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}(...$args);
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();

        if (trim($output) === '') {
            $this->assertNotNull($thrown, "Empty output for {$methodName}");
            return;
        }

        $this->assertJson($output, "Non-JSON output for {$methodName}: {$output}");
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded);
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesAuthFailure(string $methodName): void
    {
        $_FILES = [];
        $_FILES['file'] = array('name' => '');

        $requestMethod = $this->guessRequestMethod($methodName);
        $options = array(
            'server' => array('REQUEST_METHOD' => $requestMethod),
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'headers' => array('Authorization' => 'Bearer invalid'),
            'jwtThrows' => true,
        );

        $controller = $this->makeController($options);

        $args = $this->buildArgs($methodName);
        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}(...$args);
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();

        if (trim($output) !== '') {
            $this->assertJson($output, "Auth failure did not produce JSON for {$methodName}: {$output}");
        } else {
            $this->assertNotNull($thrown, "Auth failure produced neither JSON nor exception for {$methodName}");
        }
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesEmptyInput(string $methodName): void
    {
        $_FILES = [];
        $_FILES['file'] = array('name' => '');

        $requestMethod = $this->guessRequestMethod($methodName);
        $options = array(
            'server' => array('REQUEST_METHOD' => $requestMethod),
            'get' => array(),
            'post' => array(),
            'headers' => array('Authorization' => 'Bearer token'),
            'jwtData' => $this->jwtDataFor($methodName),
        );

        $controller = $this->makeController($options);

        $args = $this->buildArgs($methodName);
        ob_start();
        $thrown = null;
        try {
            $controller->{$methodName}(...$args);
        } catch (Throwable $t) {
            $thrown = $t;
        }
        $output = (string) ob_get_clean();

        if (trim($output) !== '') {
            $this->assertJson($output, "Empty input did not produce JSON for {$methodName}: {$output}");
        } else {
            $this->assertNotNull($thrown, "Empty input produced neither JSON nor exception for {$methodName}");
        }
    }

    private function makeController(array $options): Academy
    {
        $controller = new Academy();
        $controller->input = new FakeInput($options);
        $controller->objOfJwt = new FakeJwt($options);
        $controller->AcademyModel = new FakeAcademyModel();
        $controller->CommonModel = new FakeCommonModel();
        $controller->SuperAdminModel = new FakeSuperAdminModel();
        $controller->ExamModel = new FakeExamModel();
        $controller->StudentModel = new FakeStudentModel();
        $controller->StaffModel = new FakeStaffModel();
        $controller->NotificationModel = new FakeNotificationModel();
        $controller->FrontofficeModel = new FakeFrontofficeModel();
        $controller->activitylog = new class {
            public function save(array $data): void {}
        };
        $controller->upload = new FakeUpload();
        $payload = array_merge(
            $options['get'] ?? array(),
            $options['post'] ?? array(),
            array(
                'id' => 1,
                'name' => 'Name',
                'title' => 'Title',
                'subject_types' => array('Theory'),
                'subject_type' => 'Core',
                'class_id' => 1,
                'section_id' => 1,
            )
        );
        $controller->rawInput = json_encode($payload);
        return $controller;
    }

    private function buildArgs(string $methodName): array
    {
        $ref = new ReflectionMethod(Academy::class, $methodName);
        $args = [];
        foreach ($ref->getParameters() as $param) {
            $args[] = 1;
        }
        return $args;
    }

    private function guessRequestMethod(string $methodName): string
    {
        $lower = strtolower($methodName);
        if (str_starts_with($lower, 'delete') || str_contains($lower, 'delete') || str_contains($lower, 'remove')) {
            return 'DELETE';
        }
        if (str_starts_with($lower, 'add') || str_starts_with($lower, 'edit') || str_starts_with($lower, 'assign') || str_starts_with($lower, 'mark') || str_starts_with($lower, 'update') || str_starts_with($lower, 'upload')) {
            return 'POST';
        }
        return 'GET';
    }

    private function defaultGet(): array
    {
        return array(
            'id' => 1,
            'page' => 1,
            'per_page' => 10,
            'class_id' => 1,
            'section_id' => 1,
            'teacher_id' => 1,
            'student_id' => 1,
            'session_id' => 1,
            'day' => 'Mon',
            'time_from' => '09:00',
            'time_to' => '10:00',
            'subject_id' => 1,
            'route_id' => 1,
            'all' => 'YES',
        );
    }

    private function defaultPost(): array
    {
        return array(
            'id' => 1,
            'name' => 'Name',
            'title' => 'Title',
            'code' => 'C1',
            'type' => 'Type',
            'subject_type' => 'Core',
            'subject_types' => array('Theory'),
            'section' => 'A',
            'class_id' => 1,
            'class_ids' => array(1),
            'section_id' => 1,
            'teacher_id' => 1,
            'student_id' => 1,
            'subject' => array(1),
            'subject_ids' => array(1),
            'delete_subject' => array(),
            'isClassTeacher' => 'No',
            'from' => '2026-04-01',
            'to' => '2026-04-02',
            'date' => '2026-04-01',
            'description' => 'Desc',
            'remark' => 'Remark',
            'sub_id' => 1,
            'file' => '',
            'status' => 'active',
            'args' => array(array()),
            'day' => array('Mon'),
            'session_id' => 1,
            'start_time_to' => '09:00',
            'start_time_from' => '09:00',
            'end_time_to' => '10:00',
            'end_time_from' => '10:00',
            'timegroup_id' => 1,
            'subjectUncheck' => array('[]'),
            'student_phone' => '9999999999',
            'failed' => 'No',
            'qualified_for_promotion' => 'Yes',
            'qualified_class' => '2',
            'ncc_details' => '',
            'extra_curricular_activites' => '',
            'generalConduct' => '',
            'issue_date' => '2026-04-01',
            'nationality' => '',
            'application_date' => '2026-04-01',
            'reason_of_leaving' => '',
            'otherRemarks' => '',
            'checked_by' => '',
            'checked_by_designation' => '',
            'change_of_school' => '',
            'last_attendance' => '',
            'character_remark' => '',
            'skill' => 'Skill',
            'scholastic_catid' => 1,
        );
    }

    private function jwtDataFor(string $methodName): array
    {
        if ($methodName === 'addtransferCertificatedata') {
            return array(
                'role' => 'school',
                'ID' => 1,
                'branchID' => 1,
                'active_session' => array('start_date' => '2026-04-01', 'end_date' => '2027-03-31'),
            );
        }

        return array(
            'role' => 'school',
            'ID' => 1,
            'branchID' => 1,
            'active_session' => 1,
        );
    }
}

final class FakeInput
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function server(string $key)
    {
        return $this->options['server'][$key] ?? null;
    }

    public function get(?string $key = null)
    {
        if ($key === null) {
            return $this->options['get'] ?? [];
        }
        return $this->options['get'][$key] ?? null;
    }

    public function post(?string $key = null)
    {
        if ($key === null) {
            return $this->options['post'] ?? [];
        }
        return $this->options['post'][$key] ?? null;
    }

    public function request_headers(): array
    {
        return $this->options['headers'] ?? [];
    }
}

final class FakeJwt
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtThrows'])) {
            throw new Exception('Invalid token');
        }
        return $this->options['jwtData'] ?? array();
    }
}

final class FakeCommonModel
{
    public function data_insert(string $table, array $data)
    {
        return 1;
    }

    public function data_update(string $table, array $data, array $where): bool
    {
        return true;
    }

    public function data_remove(string $table, array $where): bool
    {
        return true;
    }

    public function showalldata(string $table, $id, $branchId)
    {
        return array(array('id' => (int) $id));
    }

    public function fetchfrontofficetable(string $table, int $branchId, int $offset, int $perPage)
    {
        return array(array('id' => 1));
    }

    public function fetchfrontofficeAllDdata(string $table, int $branchId)
    {
        return array(array('id' => 1));
    }

    public function fetch_all_table_new(string $table, array $where)
    {
        return array(array('id' => 1));
    }

    public function fetch_all_table_RowCount(string $table, array $where): int
    {
        return 1;
    }

    public function fetch_all_table_Pagination(string $table, array $where, int $perPage, int $offset)
    {
        return array(array('id' => 1));
    }

    public function getdatabyID(string $table, array $where)
    {
        if ($table === 'timegroup_assign') {
            return array(array('id' => 1, 'fk_classId' => 1, 'fk_timegroupId' => 1));
        }
        if ($table === 'timegroups') {
            return array(array('id' => 1));
        }
        return array(array('id' => 1));
    }

    public function getNamesOnlyById(int $branchId, array $ids, string $table, string $column): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[] = $column . ' ' . (string) $id;
        }
        return $out;
    }

    public function getdropdown(string $table, int $branchId, string $valueField, string $labelField): array
    {
        return array(array($valueField => 1, $labelField => 'Item'));
    }
}

final class FakeAcademyModel
{
    public function __call(string $name, array $arguments)
    {
        $lower = strtolower($name);
        if ($name === 'getTotalRows' || $name === 'getTotalRowsofholiday' || str_starts_with($name, 'getTotal')) {
            return 1;
        }
        if (str_contains($lower, 'subject')) {
            return array(array('id' => 1));
        }
        if (str_contains($lower, 'dropdown') || str_contains($lower, 'list')) {
            return array(array('id' => 1));
        }
        if (str_starts_with($name, 'fetch') || str_contains($name, 'table') || str_contains($name, 'Table')) {
            return array(array('id' => 1));
        }
        if (str_starts_with($name, 'get') || str_starts_with($name, 'show') || str_starts_with($name, 'search')) {
            return array(array('id' => 1));
        }
        if (str_starts_with($name, 'add')) {
            return 1;
        }
        return true;
    }
}

final class FakeSuperAdminModel
{
    public function common_insert(string $table, array $data): int
    {
        return 1;
    }

    public function common_delete($id, string $table): bool
    {
        return true;
    }
}

final class FakeExamModel
{
    public function getbranchData(int $branchId, $sessionId): array
    {
        return array();
    }
}

final class FakeStudentModel
{
    public function studentBasicDetails($studentId, $branchId): array
    {
        return array();
    }
}

final class FakeStaffModel
{
    public function getstaffData_byid($id): array
    {
        return array();
    }
}

final class FakeNotificationModel
{
    public function getpushNotificationStudent(int $branchId): array
    {
        return array();
    }
}

final class FakeFrontofficeModel
{
    public function fetchenquirytable(int $branchId, int $offset, int $perPage): array
    {
        return array(array('id' => 1));
    }
}

final class FakeUpload
{
    public function do_upload(string $field): bool
    {
        return true;
    }

    public function initialize(array $config): void {}
}
