<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseTeacherAppTest.php';
require_once APPPATH . 'controllers/api/staff/teacherAPP/Payrole.php';

final class PayroleTest extends TeacherAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeTeacherController(Payrole::class, $this->baseOptions());

        $this->assertInstanceOf(Payrole::class, $controller);
        $this->assertNotNull($controller->HumanResourceModel);
        $this->assertNotNull($controller->StaffModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->PayrollModel);
    }

    public function testIndexRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'payrole index invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testIndexReturnsPayrollSummary(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $this->baseOptions()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'payrole index success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(1, $decoded['data'][0]['index']);
        $this->assertNotEmpty($decoded['data'][0]['paid']);
        $this->assertNotEmpty($decoded['data'][0]['due']);
    }

    public function testIndexMapsMissingPaidAndDueReportsToEmptyArrays(): void
    {
        $options = $this->baseOptions();
        $options['PayrollModel']['staffpayrolepaid_report'] = false;
        $options['PayrollModel']['staffpayroledue_report'] = false;

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'payrole index empty paid due');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data'][0]['paid']);
        $this->assertSame([], $decoded['data'][0]['due']);
    }

    public function testIndexReturnsEmptyDatasetWhenStaffRecordDoesNotExist(): void
    {
        $options = $this->baseOptions();
        $options['StaffModel']['getAllstaffData'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'payrole index empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
    }

    public function testIndexReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'expired token';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'payrole index jwt');

        $this->assertFalse($decoded['status']);
        $this->assertSame('expired token', $decoded['message']);
    }

    public function testIndexReturnsDatabaseExceptionResponse(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel_throws'] = ['fetch_all_table_new' => 'session query failed'];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'payrole index exception');

        $this->assertSame('session query failed', $decoded['message']);
    }

    public function testGetPayrollByIdRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getpayrollbyID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayrollbyID invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetPayrollByIdReturnsDetailedPayrollPayload(): void
    {
        $GLOBALS['teacher_payrole_helper_result'] = [
            'basic_salary' => 25000,
            'Total_Late_Absent' => 1,
            'no_of_absent' => 2,
            'total_half_day' => 1,
            'total_late_day' => 3,
            'Total_Fullday_Working' => 24,
            'Total_Fullday_Salary' => 22000,
            'Total_halfday_Salary' => 1000,
            'Total_overtime_Salary' => 500,
            'Total_Payable_Amount' => 23500,
        ];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $this->baseOptions()), 'getpayrollbyID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayrollbyID success');

        $this->assertSame(25000, $decoded[0]['childern']['Net_amount']);
        $this->assertSame(3, $decoded[0]['childern']['late']);
        $this->assertSame(2, $decoded[0]['leave']['total_leave']);
        $this->assertCount(1, $decoded[0]['allallowence']);
    }

    public function testGetPayrollByIdReturnsFailureWhenPayrollRecordIsMissing(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel']['getstaffpayrolldetails'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getpayrollbyID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayrollbyID empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No data found', $decoded['msg']);
    }

    public function testGetPayrollByIdReturnsEmptyChildrenWhenHelperReturnsNoData(): void
    {
        $GLOBALS['teacher_payrole_helper_result'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $this->baseOptions()), 'getpayrollbyID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayrollbyID helper empty');

        $this->assertSame([], $decoded[0]['childern']);
        $this->assertSame(2, $decoded[0]['leave']['total_leave']);
    }

    public function testGetPayrollByIdReturnsExceptionMessage(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel_throws'] = ['getstaffpayrolldetails' => 'payroll lookup failed'];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getpayrollbyID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayrollbyID exception');

        $this->assertSame('payroll lookup failed', $decoded['message']);
    }

    public function testGetPayroleDetailsRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getpayroleDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayroleDetails invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetPayroleDetailsReturnsNoDataForInvalidJoiningDate(): void
    {
        $options = $this->baseOptions();
        $options['HumanResourceModel']['checkjoiningdate'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getpayroleDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayroleDetails no joining date');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGetPayroleDetailsReturnsFailureWhenHelperReturnsEmptyData(): void
    {
        $GLOBALS['teacher_payrole_helper_result'] = [];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $this->baseOptions()), 'getpayroleDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayroleDetails helper empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Please try again later', $decoded['message']);
    }

    public function testGetPayroleDetailsReturnsSuccessPayload(): void
    {
        $GLOBALS['teacher_payrole_helper_result'] = [
            'status' => 'paid',
            'basic_salary' => 25000,
            'Total_Payable_Amount' => 23500,
        ];

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $this->baseOptions()), 'getpayroleDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayroleDetails success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(23500, $decoded['data']['Total_Payable_Amount']);
    }

    public function testGetPayroleDetailsReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'jwt failed';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getpayroleDetails');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getpayroleDetails jwt');

        $this->assertSame('jwt failed', $decoded['message']);
    }

    public function testGetStaffPayroleByStaffIdRejectsInvalidMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getStaffPayroleByStaffID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffPayroleByStaffID invalid method');

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetStaffPayroleByStaffIdReturnsNoStaffPresentForInvalidStaffId(): void
    {
        $options = $this->baseOptions();
        $options['CommonModel_callbacks']['fetch_all_table_new'] = static function (string $table, array $where): array {
            if ($table === 'academy_years') {
                return [['id' => $where['id'], 'start_date' => '2026-05-01', 'end_date' => '2026-06-30']];
            }

            if ($table === 'staff') {
                return [];
            }

            return [];
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getStaffPayroleByStaffID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffPayroleByStaffID missing staff');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No Staff Present', $decoded['msg']);
    }

    public function testGetStaffPayroleByStaffIdReturnsDueAndPaidBuckets(): void
    {
        $GLOBALS['teacher_payrole_helper_callback'] = static function ($month, $year, $staffID, $sessionID, $branchID): array {
            if ($month === '05') {
                return ['status' => 'due', 'month' => $month, 'year' => $year];
            }

            return ['status' => 'paid', 'month' => $month, 'year' => $year];
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $this->baseOptions()), 'getStaffPayroleByStaffID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffPayroleByStaffID success');

        $this->assertCount(1, $decoded['due_salary']);
        $this->assertCount(1, $decoded['paid_salary']);
        $this->assertSame('05', $decoded['due_salary'][0]['month']);
    }

    public function testGetStaffPayroleByStaffIdReturnsJwtFailureResponse(): void
    {
        $options = $this->baseOptions();
        $options['jwtExceptionMessage'] = 'invalid token';

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $options), 'getStaffPayroleByStaffID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffPayroleByStaffID jwt');

        $this->assertSame('invalid token', $decoded['message']);
    }

    public function testGetStaffPayroleByStaffIdReturnsExceptionMessage(): void
    {
        $GLOBALS['teacher_payrole_helper_callback'] = static function (): array {
            throw new Exception('payrole helper failed');
        };

        [$output, $thrown] = $this->invokeController($this->makeTeacherController(Payrole::class, $this->baseOptions()), 'getStaffPayroleByStaffID');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getStaffPayroleByStaffID exception');

        $this->assertSame('payrole helper failed', $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer teacher-token'],
            'jwtData' => ['role' => 'employee', 'ID' => 14, 'branchID' => 7, 'active_session' => 2025],
            'get' => [
                'session_id' => 2025,
                'year' => '2026',
                'month' => '05',
                'session' => 2025,
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function (string $table, array $where): array {
                    if ($table === 'academy_years') {
                        return [[
                            'id' => $where['id'],
                            'start_date' => '2026-05-01',
                            'end_date' => '2026-06-30',
                        ]];
                    }

                    if ($table === 'staff') {
                        return [[
                            'id' => $where['id'],
                            'date_of_joining' => '2026-05-15',
                        ]];
                    }

                    return [];
                },
            ],
            'StaffModel' => [
                'getAllstaffData' => [[
                    'id' => 14,
                    'name' => 'Teacher One',
                    'date_of_joining' => '2026-05-15',
                ]],
            ],
            'PayrollModel' => [
                'staffpayrolepaid_report' => [['amount' => 12000]],
                'staffpayroledue_report' => [['amount' => 3000]],
            ],
            'HumanResourceModel' => [
                'getstaffpayrolldetails' => [[
                    'staff_id' => 14,
                    'salary' => 25000,
                ]],
                'getstaffAllowenece' => [['name' => 'HRA', 'amount' => 2000]],
                'getstaffdeduction' => [['name' => 'Tax', 'amount' => 500]],
                'stafftotalLeave' => ['total_leave' => 2],
                'checkjoiningdate' => [['staff_id' => 14]],
            ],
        ];
    }
}
