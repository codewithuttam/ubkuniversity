<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePrincipalAppTest.php';
require_once APPPATH . 'controllers/api/staff/principalAPP/PrincipalDashboard.php';

final class PrincipalDashboardTest extends PrincipalAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makePrincipalController(PrincipalDashboard::class, $this->baseOptions());

        $this->assertInstanceOf(PrincipalDashboard::class, $controller);
        $this->assertNotNull($controller->DashboardModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->StoreModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dashboard index invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testIndexReturnsDashboardSummaryAndNullCounts(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dashboard index success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(250, $decoded['data']['student']);
        $this->assertSame(35, $decoded['data']['staff']);
        $this->assertSame(220, $decoded['data']['student_present']);
        $this->assertSame(20, $decoded['data']['teacher_present']);
        $this->assertSame(28, $decoded['data']['staff_present']);

        $options['DashboardModel']['gettotalstudent'] = null;
        $options['DashboardModel']['gettotalstaff'] = null;
        $options['DashboardModel']['todayattendenceCount'] = null;
        $options['DashboardModel_callbacks']['teacherAttendanceCount'] = static function ($branchID, $role = null) {
            return null;
        };
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dashboard index null data');
        $this->assertNull($decoded['data']['student']);
        $this->assertNull($decoded['data']['staff_present']);
    }

    public function testIndexReturnsExceptionForInvalidBranchOrJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['DashboardModel_throws'] = ['gettotalstudent' => 'invalid branch'];

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dashboard index invalid branch');
        $this->assertSame('invalid branch', $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'jwt failed';
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'dashboard index jwt failure');
        $this->assertSame('jwt failed', $decoded['message']);
    }

    public function testIncomeVsExpenseRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'incomeVSexpenseBarChartforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'incomeVSexpense invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testIncomeVsExpenseReturnsMergedGraphData(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'incomeVSexpenseBarChartforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'incomeVSexpense success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(['Jan', 'Feb', 'Mar'], $decoded['data']['labels']);
        $this->assertCount(2, $decoded['data']['datasets']);
    }

    public function testIncomeVsExpenseReturnsEmptyGraphAndUnauthorizedAccess(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['DashboardModel']['getIncomeAndFeeCollectionForBranch'] = [];
        $options['DashboardModel']['getExpenseForBranch'] = [];

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'incomeVSexpenseBarChartforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'incomeVSexpense empty');
        $this->assertSame([], $decoded['labels']);
        $this->assertSame([], $decoded['datasets']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtData'] = ['role' => 'teacher', 'ID' => 11, 'branchID' => 4, 'active_session' => 2025];
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'incomeVSexpenseBarChartforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'incomeVSexpense unauthorized');
        $this->assertSame('Try to Unauthorized Access', $decoded['msg']);
    }

    public function testIncomeVsExpenseReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'token expired';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'incomeVSexpenseBarChartforBranch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'incomeVSexpense jwt failure');

        $this->assertSame('token expired', $decoded['message']);
    }

    public function testGetPrincipalProfileRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'getPrinipalProfile');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getPrinipalProfile invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetPrincipalProfileReturnsProfileDataAndNoData(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'getPrinipalProfile');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getPrinipalProfile success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Principal One', $decoded['data'][0]['name']);

        $options['StaffModel']['getstaffdetails1'] = false;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'getPrinipalProfile');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getPrinipalProfile no data');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetPrincipalProfileReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'unauthorized';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'getPrinipalProfile');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getPrinipalProfile jwt failure');

        $this->assertSame('unauthorized', $decoded['message']);
    }

    public function testListProductRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'list_product');
        $decoded = $this->assertJsonResponse($output, $thrown, 'list_product invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testListProductReturnsNotificationSummaryAndNoData(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'list_product');
        $decoded = $this->assertJsonResponse($output, $thrown, 'list_product success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);

        $options['StoreModel']['list_product'] = false;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'list_product');
        $decoded = $this->assertJsonResponse($output, $thrown, 'list_product empty');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testListProductReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'invalid branch';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'list_product');
        $decoded = $this->assertJsonResponse($output, $thrown, 'list_product jwt failure');

        $this->assertSame('invalid branch', $decoded['message']);
    }

    public function testApproveProductRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'approve_product');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approve_product invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testApproveProductReturnsSuccessFailureAndJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode(['product_id' => 10, 'status' => 'approved'], JSON_THROW_ON_ERROR);

        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'approve_product');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approve_product success');
        $this->assertSame('Product approved successfully.', $decoded['msg']);

        $options['StoreModel']['approve_product'] = false;
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'approve_product');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approve_product failure');
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'jwt failed';
        [$output, $thrown] = $this->invokeController($this->makePrincipalController(PrincipalDashboard::class, $options), 'approve_product');
        $decoded = $this->assertJsonResponse($output, $thrown, 'approve_product jwt failure');
        $this->assertSame('jwt failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer principal-token'],
            'jwtData' => ['role' => 'principal', 'ID' => 11, 'branchID' => 4, 'active_session' => 2025],
            'rawInput' => json_encode(['product_id' => 10, 'status' => 'approved'], JSON_THROW_ON_ERROR),
            'DashboardModel' => [
                'gettotalstudent' => 250,
                'gettotalstaff' => 35,
                'todayattendenceCount' => 220,
                'getIncomeAndFeeCollectionForBranch' => [
                    ['month' => 'Jan', 'issue_books' => '5000'],
                    ['month' => 'Feb', 'issue_books' => '7000'],
                ],
                'getExpenseForBranch' => [
                    ['month' => 'Feb', 'return_books' => '3000'],
                    ['month' => 'Mar', 'return_books' => '2000'],
                ],
            ],
            'DashboardModel_callbacks' => [
                'teacherAttendanceCount' => static function ($branchID, $role = null) {
                    return $role === 3 ? 20 : 28;
                },
            ],
            'StaffModel' => [
                'getstaffdetails1' => [
                    ['id' => 11, 'name' => 'Principal One', 'email' => 'principal@example.com'],
                ],
            ],
            'StoreModel' => [
                'list_product' => [
                    ['id' => 1, 'name' => 'Notebook'],
                    ['id' => 2, 'name' => 'Marker'],
                ],
                'approve_product' => true,
            ],
        ];
    }
}
