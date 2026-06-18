<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePrincipalAppTest.php';
require_once APPPATH . 'controllers/api/staff/principalAPP/Staffpayrole.php';

final class StaffpayroleTest extends PrincipalAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makePrincipalController(Staffpayrole::class, $this->baseOptions());

        $this->assertInstanceOf(Staffpayrole::class, $controller);
        $this->assertNotNull($controller->HumanResourceModel);
        $this->assertNotNull($controller->AttendaceModel);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->BranchModel);
    }

    public function testGetRoleDropdownRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'getRoledropdownforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getRoledropdownforBranch invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetRoleDropdownReturnsSuccessAndNoData(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'getRoledropdownforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getRoledropdownforBranch success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);

        $options['BranchModel']['getroletabelforBranch'] = false;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'getRoledropdownforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getRoledropdownforBranch no data');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetRoleDropdownReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'bad token';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'getRoledropdownforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getRoledropdownforBranch jwt failure');

        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testStaffSearchByRoleRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'staffsearchbyRole');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffsearchbyRole invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testStaffSearchByRoleReturnsPayrollList(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'staffsearchbyRole');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffsearchbyRole success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
        $this->assertSame(1, $decoded['pagination']['current_page']);
    }

    public function testStaffSearchByRoleReturnsEmptyDatasetAndInvalidPage(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['StaffModel']['getTotalRowsofstaff'] = 0;

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'staffsearchbyRole');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffsearchbyRole empty');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['get']['page'] = 5;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'staffsearchbyRole');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffsearchbyRole invalid page');
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);
    }

    public function testStaffSearchByRoleReturnsNoDataForInvalidRoleAndJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['StaffModel']['fetchstafftable'] = false;

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'staffsearchbyRole');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffsearchbyRole no rows');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'jwt failed';
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(Staffpayrole::class, $options), 'staffsearchbyRole');
        $decoded = $this->assertJsonResponse($output, $thrown, 'staffsearchbyRole jwt failure');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer principal-token'],
            'jwtData' => ['role' => 'principal', 'ID' => 17, 'branchID' => 6, 'active_session' => 2025],
            'get' => ['page' => 1, 'per_page' => 10, 'role_id' => 3],
            'BranchModel' => [
                'getroletabelforBranch' => [
                    ['value' => 3, 'label' => 'Teacher'],
                    ['value' => 4, 'label' => 'Accountant'],
                ],
            ],
            'StaffModel' => [
                'getTotalRowsofstaff' => 14,
                'fetchstafftable' => [
                    ['id' => 1, 'name' => 'Staff One'],
                    ['id' => 2, 'name' => 'Staff Two'],
                ],
            ],
        ];
    }
}
