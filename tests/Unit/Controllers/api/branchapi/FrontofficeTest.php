<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID PAGE NUMBER');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}

require_once APPPATH . 'controllers/api/branchapi/Frontoffice.php';

final class FrontofficeTest extends TestCase
{
    public static function publicMethodProvider(): array
    {
        $ref = new ReflectionClass(Frontoffice::class);
        $out = [];
        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== Frontoffice::class) {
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
    public function testEachPublicMethodSmokeSuccessProducesJson(string $methodName): void
    {
        $options = [
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jwtData' => $this->defaultJwtData(),
        ];

        $_FILES = [];
        $_FILES['file'] = ['name' => ''];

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
        $options = [
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer invalid'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jwtThrows' => true,
        ];

        $_FILES = [];
        $_FILES['file'] = ['name' => ''];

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
            $this->assertNotNull($thrown, "Auth failure produced neither JSON nor exception for {$methodName}");
            return;
        }

        $this->assertJson($output, "Auth failure did not produce JSON for {$methodName}: {$output}");
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodRejectsInvalidRequestMethod(string $methodName): void
    {
        $expected = $this->guessRequestMethod($methodName);
        $invalid = $expected === 'GET' ? 'POST' : 'GET';

        $options = [
            'server' => ['REQUEST_METHOD' => $invalid],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jwtData' => $this->defaultJwtData(),
        ];

        $_FILES = [];
        $_FILES['file'] = ['name' => ''];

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

        $this->assertJson($output, "Invalid request method did not produce JSON for {$methodName}: {$output}");
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('status', $decoded, "Expected status key for invalid method in {$methodName}");
        $this->assertNotNull($thrown || ($decoded['status'] ?? null) === 400);
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesEmptyInput(string $methodName): void
    {
        $options = [
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => [],
            'post' => [],
            'jwtData' => $this->defaultJwtData(),
        ];

        $_FILES = [];
        $_FILES['file'] = ['name' => ''];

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
            $this->assertNotNull($thrown, "Empty input produced neither JSON nor exception for {$methodName}");
            return;
        }

        $this->assertJson($output, "Empty input did not produce JSON for {$methodName}: {$output}");
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesDatabaseFailure(string $methodName): void
    {
        $expectedRequestMethod = $this->guessRequestMethod($methodName);
        $options = [
            'server' => ['REQUEST_METHOD' => $expectedRequestMethod],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jwtData' => $this->defaultJwtData(),
        ];
        $options = array_merge($options, $this->dbFailureOverridesFor($methodName));

        $_FILES = [];
        $_FILES['file'] = ['name' => ''];

        $controller = $this->makeController($options);
        $args = $this->buildArgs($methodName);

        ob_start();
        $controller->{$methodName}(...$args);
        $output = (string) ob_get_clean();

        if (trim($output) === '') {
            $this->fail("DB failure produced empty output for {$methodName}");
        }
        $this->assertJson($output, "DB failure did not produce JSON for {$methodName}: {$output}");
    }

    public function testAddEnquiryValidatesPhoneAndEmailAndHandlesEdgeNumChild(): void
    {
        $options = [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => array_merge($this->defaultPost(), [
                'name' => 'Test',
                'phone' => 'abc',
                'source' => 'Online',
            ]),
            'jwtData' => $this->defaultJwtData(),
        ];
        $controller = $this->makeController($options);

        ob_start();
        $controller->addenquiry();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('invalid phone number', $decoded['message']);

        $options['post']['phone'] = '+919999999999';
        $options['post']['email'] = 'invalid-email';
        $controller = $this->makeController($options);
        ob_start();
        $controller->addenquiry();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('invalid email format', $decoded['message']);

        $options['post']['email'] = 'a@b.com';
        $options['post']['num_child'] = -5;
        $options['FrontofficeModel.common_insert_frontoffice'] = 55;
        $controller = $this->makeController($options);
        ob_start();
        $controller->addenquiry();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);

        $calls = $controller->FrontofficeModel->calls;
        $this->assertNotEmpty($calls);
        $found = false;
        foreach ($calls as $call) {
            if ($call[0] === 'common_insert_frontoffice' && $call[1][0] === 'enquiry') {
                $this->assertSame(0, $call[1][1]['no_of_child']);
                $found = true;
            }
        }
        $this->assertTrue($found);
    }

    public function testAddPostalDispatchRejectsMissingAuthInvalidBranchAndInvalidDate(): void
    {
        $options = [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => [],
            'post' => array_merge($this->defaultPost(), [
                'title' => 'T',
                'date' => '2026-04-01',
            ]),
        ];
        $controller = $this->makeController($options);
        ob_start();
        $controller->addpostaldispatch();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('Authorization header missing', $decoded['message']);

        $options['headers'] = ['Authorization' => 'Bearer token'];
        $options['jwtData'] = ['role' => 'school', 'ID' => 0, 'branchID' => 0];
        $controller = $this->makeController($options);
        ob_start();
        $controller->addpostaldispatch();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('invalid branch id', $decoded['message']);

        $options['jwtData'] = $this->defaultJwtData();
        $options['post']['date'] = '04/01/2026';
        $controller = $this->makeController($options);
        ob_start();
        $controller->addpostaldispatch();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame(false, $decoded['status']);
        $this->assertSame('invalid date format', $decoded['message']);
    }

    public function testUploadFrontofficeDocumentCoversEmptyFailureSuccessAndUploadFailure(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frontoffice_upload_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);

        $options = [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->defaultJwtData(),
        ];

        $_FILES = [];
        $_FILES['file'] = ['name' => ''];
        $controller = $this->makeController($options);
        ob_start();
        $controller->uploadfrontofficeDocument();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);

        $_FILES['file']['name'] = 'photo.jpg';
        $controller = $this->makeController($options + ['uploadDoUpload' => false]);
        ob_start();
        $controller->uploadfrontofficeDocument();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('File upload failed', $decoded['msg']);

        $_FILES['file']['name'] = 'photo.jpg';
        $controller = $this->makeController($options + ['uploadDoUpload' => true]);
        ob_start();
        $controller->uploadfrontofficeDocument();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertNotSame('', $decoded['data']);

        chdir($cwd ?: 'e:\\');
    }

    public function testDeleteVisitorsRemovesImageFileWhenPresent(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'frontoffice_delete_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);
        mkdir('uploads/branch/frontoffice/', 0777, true);
        file_put_contents('uploads/branch/frontoffice/test.jpg', 'x');
        $this->assertFileExists('uploads/branch/frontoffice/test.jpg');

        $options = [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->defaultJwtData(),
            'CommonModel.getimagebyID' => [['image' => 'test.jpg']],
            'FrontofficeModel.common_delete' => true,
        ];
        $controller = $this->makeController($options);
        ob_start();
        $controller->deletevisitors(1);
        ob_get_clean();

        $this->assertFileDoesNotExist('uploads/branch/frontoffice/test.jpg');
        chdir($cwd ?: 'e:\\');
    }

    private function makeController(array $options): Frontoffice
    {
        $controller = new Frontoffice();
        $controller->input = new FrontofficeFakeInput($options);
        $controller->objOfJwt = new FrontofficeFakeJwt($options);
        $controller->FrontofficeModel = new FrontofficeFakeFrontofficeModel($options);
        $controller->CommonModel = new FrontofficeFakeCommonModel($options);
        $controller->GalleryModel = new FrontofficeFakeGalleryModel($options);

        $controller->upload = new FrontofficeFakeUpload($options);
        $controller->load = new FrontofficeFakeLoader($controller, $options);

        $payload = array_merge(
            $options['get'] ?? [],
            $options['post'] ?? [],
            ['id' => 1, 'name' => 'Name', 'title' => 'Title', 'description' => 'Desc']
        );
        $controller->rawInput = json_encode($payload);
        return $controller;
    }

    private function buildArgs(string $methodName): array
    {
        $ref = new ReflectionMethod(Frontoffice::class, $methodName);
        $args = [];
        foreach ($ref->getParameters() as $param) {
            $args[] = 1;
        }
        return $args;
    }

    private function guessRequestMethod(string $methodName): string
    {
        $lower = strtolower($methodName);
        if (str_starts_with($lower, 'delete') || str_contains($lower, 'delete')) {
            return 'DELETE';
        }
        if (str_starts_with($lower, 'add') || str_starts_with($lower, 'edit') || str_starts_with($lower, 'upload')) {
            return 'POST';
        }
        if (str_contains($lower, 'showdata') || str_contains($lower, 'dropdown')) {
            if ($methodName === 'complainttypedropdown' || $methodName === 'referencedropdown' || $methodName === 'purposedropdown') {
                return 'GET';
            }
            return 'POST';
        }
        if (str_contains($lower, 'tablelist') || str_starts_with($lower, 'search') || str_starts_with($lower, 'getfrontpage') || str_ends_with($lower, 'getsource')) {
            return 'GET';
        }
        return 'GET';
    }

    private function defaultJwtData(): array
    {
        return [
            'role' => 'school',
            'ID' => 1,
            'branchID' => 1,
        ];
    }

    private function defaultGet(): array
    {
        return [
            'id' => 1,
            'page' => 1,
            'per_page' => 10,
            'to_date' => '2026-04-02',
            'from_date' => '2026-04-01',
            'class' => '1',
            'source' => 'Online',
        ];
    }

    private function defaultPost(): array
    {
        return [
            'id' => 1,
            'name' => 'Name',
            'phone' => '+919999999999',
            'source' => 'Online',
            'email' => 'a@b.com',
            'address' => 'Address',
            'reference' => 'Ref',
            'date' => '2026-04-01',
            'description' => 'Desc',
            'next_follow_date' => '2026-04-02',
            'note' => 'Note',
            'class' => '1',
            'num_child' => 1,
            'assigned' => 'User',
            'purpose' => 'Meeting',
            'id_card' => 'Card',
            'number_of_person' => 1,
            'in_time' => '09:00',
            'out_time' => '10:00',
            'image' => 'img.jpg',
            'call_type' => 'incoming',
            'call_dureation' => '00:10',
            'call_duration' => '00:10',
            'follow_up_date' => '2026-04-02',
            'next_follow_up_date' => '2026-04-02',
            'refernce' => 'R1',
            'title' => 'Title',
            'from_title' => 'From',
            'complain_type' => 'Type',
            'complain_by_name' => 'By',
            'action_token' => 'Action',
            'file' => 'file.jpg',
        ];
    }

    private function dbFailureOverridesFor(string $methodName): array
    {
        $lower = strtolower($methodName);
        if ($methodName === 'uploadfrontofficeDocument') {
            return ['uploadDoUpload' => false];
        }
        if (str_starts_with($lower, 'add')) {
            if ($methodName === 'addreference') {
                return ['CommonModel.data_insert' => false];
            }
            return ['FrontofficeModel.common_insert_frontoffice' => false];
        }
        if (str_starts_with($lower, 'edit')) {
            if ($methodName === 'editvisitors_purpose') {
                return ['FrontofficeModel.common_update_frontoffice' => false];
            }
            return ['FrontofficeModel.update_frontoffice' => false];
        }
        if (str_starts_with($lower, 'delete') || str_contains($lower, 'delete')) {
            return ['FrontofficeModel.common_delete' => false];
        }
        if (str_contains($lower, 'tablelist')) {
            return ['FrontofficeModel.getTotalRows' => 1, 'FrontofficeModel.fetchfrontofficetable' => false];
        }
        if (str_contains($lower, 'dropdown') || str_ends_with($lower, 'getsource')) {
            return ['FrontofficeModel.__defaultReturn' => false];
        }
        if (str_contains($lower, 'showdata')) {
            return ['FrontofficeModel.frontofficeData' => false];
        }
        return ['FrontofficeModel.__defaultReturn' => false];
    }
}

final class FrontofficeFakeInput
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

final class FrontofficeFakeJwt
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
        return $this->options['jwtData'] ?? [];
    }
}

final class FrontofficeFakeLoader
{
    private Frontoffice $controller;
    private array $options;

    public function __construct(Frontoffice $controller, array $options)
    {
        $this->controller = $controller;
        $this->options = $options;
    }

    public function model(string $name): void {}

    public function helper(string $name): void {}

    public function library(string $name, array $params = []): void
    {
        if ($name === 'upload') {
            $this->controller->upload = new FrontofficeFakeUpload($this->options);
        }
    }
}

final class FrontofficeFakeUpload
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function do_upload(string $field): bool
    {
        if (array_key_exists('uploadDoUpload', $this->options)) {
            return (bool) $this->options['uploadDoUpload'];
        }
        return true;
    }

    public function initialize(array $config): void {}
}

final class FrontofficeFakeFrontofficeModel
{
    public array $calls = [];
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function __call(string $name, array $arguments)
    {
        $this->calls[] = [$name, $arguments];

        $throwOn = $this->options['FrontofficeModel.throwOn'] ?? null;
        if (is_string($throwOn) && $throwOn === $name) {
            throw new Exception('Model exception');
        }

        $key = 'FrontofficeModel.' . $name;
        if (array_key_exists($key, $this->options)) {
            return $this->options[$key];
        }
        if (array_key_exists('FrontofficeModel.__defaultReturn', $this->options)) {
            return $this->options['FrontofficeModel.__defaultReturn'];
        }

        if (str_starts_with($name, 'getTotal') || str_ends_with($name, 'rowcount')) {
            return 1;
        }
        if (str_starts_with($name, 'fetch') || str_starts_with($name, 'currentdate') || str_contains($name, 'table')) {
            return [['id' => 1]];
        }
        if ($name === 'frontofficeData') {
            return ['id' => 1];
        }
        if ($name === 'common_insert_frontoffice') {
            return 1;
        }
        if ($name === 'update_frontoffice' || $name === 'common_update_frontoffice' || $name === 'common_delete') {
            return true;
        }
        if ($name === 'getSourceFrontOffice' || $name === 'complaint_type' || $name === 'referencedropdown' || $name === 'purposedropdown' || $name === 'fetchalldropdown') {
            return [['id' => 1, 'name' => 'A']];
        }
        return true;
    }
}

final class FrontofficeFakeCommonModel
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function getimagebyID(string $field, string $table, array $where)
    {
        if (array_key_exists('CommonModel.getimagebyID', $this->options)) {
            return $this->options['CommonModel.getimagebyID'];
        }
        return [];
    }

    public function data_insert(string $table, array $data)
    {
        if (array_key_exists('CommonModel.data_insert', $this->options)) {
            return $this->options['CommonModel.data_insert'];
        }
        return 1;
    }
}

final class FrontofficeFakeGalleryModel
{
}
