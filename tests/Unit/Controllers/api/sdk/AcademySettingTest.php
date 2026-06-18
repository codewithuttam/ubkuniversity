<?php
declare(strict_types=1);

require_once __DIR__ . '/SdkControllerTestBase.php';
require_once APPPATH . 'controllers/api/sdk/AcademySetting.php';

final class AcademySettingTest extends SdkControllerTestBase
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['addsections', [], 'GET'],
            ['editsection', [], 'GET'],
            ['deletesection', [2], 'POST'],
            ['addclasses', [], 'GET'],
            ['deleteclass', [2], 'POST'],
            ['addsession', [], 'GET'],
            ['editsession', [], 'GET'],
            ['deletesession', [2], 'POST'],
            ['setsession', [], 'GET'],
            ['editclass', [], 'GET'],
        ];
    }

    public static function employeeRoleProvider(): array
    {
        return [
            ['addsections', [], 'POST'],
            ['editsection', [], 'POST'],
            ['deletesection', [2], 'DELETE'],
            ['addclasses', [], 'POST'],
            ['addsession', [], 'POST'],
            ['setsession', [], 'POST'],
        ];
    }

    public static function jwtFailureProvider(): array
    {
        return [
            ['addsections', [], 'POST'],
            ['editsection', [], 'POST'],
            ['deletesection', [2], 'DELETE'],
            ['addclasses', [], 'POST'],
            ['deleteclass', [2], 'DELETE'],
            ['addsession', [], 'POST'],
            ['editsession', [], 'POST'],
            ['deletesession', [2], 'DELETE'],
            ['setsession', [], 'POST'],
            ['editclass', [], 'POST'],
        ];
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeSdkController(AcademySetting::class, $this->options());
        $this->assertInstanceOf(AcademySetting::class, $controller);
        $this->assertNotNull($controller->AcademyModel);
        $this->assertNotNull($controller->CommonModel);
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testInvalidRequestMethods(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' invalid request');
        $this->assertSame(400, $decoded['status']);
    }

    /**
     * @dataProvider employeeRoleProvider
     */
    public function testEmployeeRoleBranches(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 12];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' employee');
        $this->assertNotEmpty($decoded);
    }

    /**
     * @dataProvider jwtFailureProvider
     */
    public function testJwtFailureBranches(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        $options['jwtExceptionMessage'] = 'token failed';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method . ' jwt failed');
        $this->assertSame('token failed', $decoded['message']);
    }

    public function testAddSectionsSuccessRequiredDuplicateAndJwtFailure(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addsections');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addsections success');
        $this->assertSame('Success', $decoded['Status']);

        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addsections');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addsections required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AcademyModel']['addsectionSdk'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addsections');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addsections duplicate');
        $this->assertStringContainsString('Exist', $decoded['msg']);

        $options['jwtExceptionMessage'] = 'Unauthorized';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addsections');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addsections jwt failure');
        $this->assertSame('Unauthorized', $decoded['message']);
    }

    public function testEditSectionBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['id' => '', 'section' => ''], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editsection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editsection required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel_callbacks']['fetch_all_table_new'] = static function (string $table, array $where): array {
            return [];
        };
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editsection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editsection not found');
        $this->assertSame('Section not found', $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_update_insert'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editsection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editsection failure');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([], JSON_THROW_ON_ERROR);
        $options['post'] = ['id' => 2, 'section' => 'B'];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editsection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editsection input post fallback');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editsection');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editsection success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertNotEmpty($GLOBALS['sdk_activity_log']);
    }

    public function testDeleteSectionAndClassBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'deletesection', [2]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deletesection success');
        $this->assertSame('Success', $decoded['Status']);

        $options['CommonModel']['data_remove'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'deletesection', [2]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deletesection failure');
        $this->assertSame('sorry please try again', $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'deleteclass', [3]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deleteclass success');
        $this->assertSame('Success', $decoded['Status']);

        $options['AcademyModel']['deleteclass'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'deleteclass', [3]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deleteclass failure');
        $this->assertSame('sorry please try again', $decoded['msg']);
    }

    public function testAddClassAndEditClassBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['class_name' => '', 'section_ids' => []], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addclasses');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addclasses required');
        $this->assertStringContainsString('please enter', $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AcademyModel']['addclassSdk'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addclasses');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addclasses duplicate');
        $this->assertStringContainsString('Already Exist', $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addclasses');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addclasses success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['AcademyModel']['updateclassSectionSdk'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editclass');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editclass failure');
        $this->assertSame('something is wrong', $decoded['msg']);

        $options['AcademyModel']['updateclassSectionSdk'] = true;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editclass');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editclass success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testSessionBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['name' => '', 'start_date' => '', 'end_date' => ''], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addsession required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_insert'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addsession failure');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        $options['CommonModel']['data_insert'] = 77;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'addsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addsession success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['id' => 3], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editsession required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_update_insert'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editsession failure');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        $options['CommonModel']['data_update_insert'] = true;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'editsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editsession success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'deletesession', [4]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deletesession success');
        $this->assertSame('Success', $decoded['Status']);

        $options['CommonModel']['data_remove'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'deletesession', [4]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'deletesession failure');
        $this->assertSame('sorry please try again', $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['session_id' => ''], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'setsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'setsession required');
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['GeneralSettingModel']['updateSession'] = false;
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'setsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'setsession failure');
        $this->assertSame(PLEASE_TRY_AGAIN, $decoded['msg']);

        $options['GeneralSettingModel']['updateSession'] = ['session_id' => 2025];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(AcademySetting::class, $options), 'setsession');
        $decoded = $this->assertJsonResponse($output, $thrown, 'setsession success');
        $this->assertSame('Success', $decoded['Status']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => ['id' => 2, 'section' => 'A'],
            'rawInput' => json_encode([
                'id' => 2,
                'section' => 'A',
                'class_name' => 'Class 1',
                'section_ids' => [1, 2],
                'name' => '2025-26',
                'start_date' => '2025-04-01',
                'end_date' => '2026-03-31',
                'session_id' => 2025,
            ], JSON_THROW_ON_ERROR),
            'jwtData' => ['role' => 'school', 'ID' => 9, 'branchID' => 9],
            'AcademyModel' => [
                'addsectionSdk' => 21,
                'addclassSdk' => 31,
                'deleteclass' => ['deleted' => true],
                'updateclassSectionSdk' => true,
            ],
            'SuperAdminModel' => [
                'common_insert' => true,
            ],
            'GeneralSettingModel' => [
                'updateSession' => ['session_id' => 2025],
            ],
            'CommonModel' => [
                'data_update_insert' => true,
                'data_remove' => ['deleted' => true],
                'data_insert' => 55,
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function (string $table, array $where): array {
                    return [['id' => $where['id'] ?? 2, 'section' => 'A']];
                },
            ],
        ];
    }
}
