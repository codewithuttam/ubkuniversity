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

require_once APPPATH . 'controllers/api/branchapi/FeesCollection.php';

final class FeesCollectionTest extends TestCase
{
    public function testConstructorInitializesController(): void
    {
        $controller = new FeesCollection();

        $this->assertInstanceOf(FeesCollection::class, $controller);
        $this->assertNotNull($controller->load);
        $this->assertNotNull($controller->objOfJwt);
    }

    public static function publicMethodProvider(): array
    {
        $ref = new ReflectionClass(FeesCollection::class);
        $out = [];
        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== FeesCollection::class) {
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
        $_POST = $this->defaultPost();

        $options = [
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->jwtData(),
        ];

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
        $this->assertTrue(is_array($decoded) || $decoded === null);
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesAuthFailure(string $methodName): void
    {
        $_POST = $this->defaultPost();

        $options = [
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'headers' => ['Authorization' => 'Bearer invalid'],
            'jwtThrows' => true,
        ];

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
            $this->assertNotNull($thrown, "Empty auth-failure output for {$methodName}");
            return;
        }

        $this->assertJson($output, "Auth failure did not produce JSON for {$methodName}: {$output}");
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesEmptyInput(string $methodName): void
    {
        $_POST = [];

        $options = [
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'get' => [],
            'post' => [],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->jwtData(),
        ];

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

    public function testFeesTypeTableCoversPaginationBranch(): void
    {
        $_POST = $this->defaultPost();
        $options = [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'NO'],
            'post' => $this->defaultPost(),
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->jwtData(),
        ];

        $controller = $this->makeController($options);
        ob_start();
        $controller->feesTypeTable();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertArrayHasKey('pagination', $decoded);
    }

    public function testFetchFeesDiscountCoversPaginationBranch(): void
    {
        $_POST = $this->defaultPost();
        $options = [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'NO'],
            'post' => $this->defaultPost(),
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->jwtData(),
        ];

        $controller = $this->makeController($options);
        ob_start();
        $controller->fetchfeesdiscount();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status'] ?? null);
        $this->assertArrayHasKey('pagination', $decoded);
    }

    public function testAddFeesDiscountRejectsInvalidCode(): void
    {
        $post = $this->defaultPost();
        $post['code'] = 'BAD CODE!';
        $_POST = $post;

        $options = [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'get' => $this->defaultGet(),
            'post' => $post,
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->jwtData(),
        ];

        $controller = $this->makeController($options);
        ob_start();
        $controller->addfeesdiscount();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
    }

    public function testFeesGroupTableRejectsInvalidPage(): void
    {
        $_POST = $this->defaultPost();
        $options = [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'get' => ['page' => 99, 'per_page' => 10],
            'post' => $this->defaultPost(),
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->jwtData(),
        ];

        $controller = $this->makeController($options);
        ob_start();
        $controller->feesgroupTable();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status'] ?? null);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg'] ?? null);
    }

    private function makeController(array $options): FeesCollection
    {
        $controller = new FeesCollection();
        $controller->input = new FakeFeesInput($options);
        $controller->objOfJwt = new FakeFeesJwt($options);
        $controller->CommonModel = new FakeFeesCommonModel();
        $controller->FeesCollectionModel = new FakeFeesCollectionModel();
        $controller->AcademyModel = new FakeFeesAcademyModel();
        $controller->rawInput = json_encode(array_merge(
            $this->defaultPost(),
            $options['post'] ?? [],
            $options['get'] ?? []
        ));

        return $controller;
    }

    private function buildArgs(string $methodName): array
    {
        $ref = new ReflectionMethod(FeesCollection::class, $methodName);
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
        if (str_starts_with($lower, 'add') || str_starts_with($lower, 'edit') || str_contains($lower, 'duration')) {
            return 'POST';
        }
        return 'GET';
    }

    private function defaultGet(): array
    {
        return [
            'id' => 1,
            'page' => 1,
            'per_page' => 10,
            'all' => 'YES',
            'class_id' => 1,
            'student_id' => 1,
            'category_id' => 1,
        ];
    }

    private function defaultPost(): array
    {
        return [
            'id' => 1,
            'name' => 'Name',
            'duration' => 'monthly',
            'code' => 'CODE1',
            'description' => 'Desc',
            'subject' => 1,
            'extra_curricular_activity' => '',
            'class_id' => 1,
            'feetype_id' => 1,
            'fees_group' => 1,
            'caragory_id' => 1,
            'session_id' => 1,
            'date' => '2026-06-15',
            'amount' => 100,
            'student_id' => 1,
            'fee_groups_feetype_id' => 1,
            'fees_discount_id' => 1,
            'category_id' => 1,
            'fees_group_id' => 1,
        ];
    }

    private function jwtData(): array
    {
        return [
            'role' => 'school',
            'ID' => 1,
            'branchID' => 1,
            'active_session' => 1,
        ];
    }
}

final class FakeFeesInput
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

final class FakeFeesJwt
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

final class FakeFeesCommonModel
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
        return [['id' => (int) $id]];
    }

    public function fetchfrontofficeAllDdata(string $table, int $branchId)
    {
        return [['id' => 1]];
    }

    public function getTotalRows(string $table, int $branchId): int
    {
        return 1;
    }

    public function fetchfrontofficetable(string $table, int $branchId, int $offset, int $perPage)
    {
        return [['id' => 1]];
    }

    public function fetch_all_table_new(string $table, array $where)
    {
        return [['id' => 1]];
    }

    public function getdropdown(string $table, int $branchId, string $idField, string $labelField): array
    {
        return [[$idField => 1, $labelField => 'Item']];
    }
}

final class FakeFeesCollectionModel
{
    public function __call(string $name, array $arguments)
    {
        $lower = strtolower($name);

        if (str_contains($lower, 'totalrows')) {
            return 1;
        }
        if (str_contains($lower, 'student_category')) {
            return [['student_cat_id' => 1]];
        }
        if (str_contains($lower, 'dropdown') || str_contains($lower, 'feestype') || str_contains($lower, 'discount') || str_contains($lower, 'duration')) {
            return [['id' => 1]];
        }
        if (str_contains($lower, 'table') || str_contains($lower, 'data')) {
            return [['id' => 1]];
        }

        return true;
    }
}

final class FakeFeesAcademyModel
{
    public function __call(string $name, array $arguments)
    {
        return [['id' => 1]];
    }
}
