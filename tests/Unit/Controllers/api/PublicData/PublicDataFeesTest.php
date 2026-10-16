<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePublicDataControllerTest.php';
require_once APPPATH . 'controllers/api/Public_data.php';

final class PublicDataFeesTest extends BasePublicDataControllerTest
{
    public function testGetFeesCollectionRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('getfeescollection', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetFeesCollectionValidatesMissingFieldsAndMissingToken(): void
    {
        [$decoded] = $this->invokePublicData('getfeescollection', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [],
        ]);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);

        [$decoded] = $this->invokePublicData('getfeescollection', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => [
                'admission_number' => 'ADM-101',
                'dob' => '2010-01-01',
                'user_name' => 'std101',
                'token' => '',
            ],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);
    }

    public function testGetFeesCollectionHandlesInvalidStudentAndInvalidDetails(): void
    {
        [$decoded] = $this->invokePublicData('getfeescollection', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'StudentModel' => ['checkStudentwithUser_name' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokePublicData('getfeescollection', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'StudentModel' => [
                'checkStudentwithUser_name' => [['user_id' => 101]],
                'checkStudentwithadd_dob' => false,
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertStringContainsString('correct admission number', $decoded['msg']);
    }

    public function testGetFeesCollectionReturnsFeesDetailsAndUnauthorizedRole(): void
    {
        [$decoded] = $this->invokePublicData('getfeescollection', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertArrayHasKey('emi_data', $decoded);
        $this->assertNotEmpty($decoded['emi_data']);

        [$decoded] = $this->invokePublicData('getfeescollection', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);
    }

    public function testGetFeesCollectionHandlesException(): void
    {
        [$decoded] = $this->invokePublicData('getfeescollection', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'StudentModel_throws' => ['checkStudentwithUser_name' => 'fees lookup failed'],
        ]);

        $this->assertFalse($decoded['status']);
        $this->assertSame('fees lookup failed', $decoded['message']);
    }

    public function testGetStudentFeesDetailsReturnsRequiredFieldFailure(): void
    {
        $controller = $this->makePublicDataController(Public_data::class, $this->baseOptions());
        $result = $this->callFeesDetails($controller, 5, 0, 0, 0);

        $this->assertSame('Success', $result['Status']);
        $this->assertSame('Please enter all required fields', $result['msg']);
    }

    public function testGetStudentFeesDetailsBuildsFeesPayloadWithLateFineAndChildren(): void
    {
        $options = $this->mergeOptions($this->baseOptions(), [
            'CommonModel' => [
                'fetch_all_table_new' => [
                    ['fine_type' => 'perday', 'fine_amount' => 10],
                    ['end_date' => '2026-12-31'],
                ],
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function (string $table) {
                    return $table === 'manage_fine'
                        ? [['fine_type' => 'perday', 'fine_amount' => 10]]
                        : [['end_date' => '2026-12-31']];
                },
            ],
            'FeesCollectionModel' => [
                'getStudentFeesDetails' => [
                    ['status' => 'due', 'emi_date' => '2026-06-01'],
                    ['status' => 'due', 'emi_date' => '2099-06-25'],
                    ['status' => 'paid', 'emi_date' => '2026-06-25'],
                ],
                'getStudentinformation' => [['student_id' => 101, 'firstname' => 'John']],
                'getFeesMasterPaidGroup' => [['fees_receipt_id' => 5001]],
                'getFeesMasterPaid' => [['amount' => 1200]],
            ],
        ]);
        $GLOBALS['public_data_helper_results']['getStudentStudentPaidUpcomingFees'] = [
            ['next_due_date' => '2026-07-10'],
            ['next_due_date' => '2026-07-01'],
        ];

        $controller = $this->makePublicDataController(Public_data::class, $options);
        $result = $this->callFeesDetails($controller, 5, 101, 10, 2025);

        $this->assertSame('Success', $result['Status']);
        $this->assertGreaterThan(0, $result['emi_data'][0]['late_fine']);
        $this->assertSame(0, $result['emi_data'][1]['late_fine']);
        $this->assertSame(0, $result['emi_data'][2]['late_fine']);
        $this->assertSame('2026-07-01', $result['upcoming_payments'][0]['next_due_date']);
        $this->assertSame(1200, $result['Paid_fees'][0]['children'][0]['amount']);
    }

    public function testGetStudentFeesDetailsReturnsNoDataFound(): void
    {
        $options = $this->mergeOptions($this->baseOptions(), [
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function () {
                    return [['end_date' => '2026-12-31']];
                },
            ],
            'FeesCollectionModel' => [
                'getStudentFeesDetails' => [],
                'getStudentinformation' => [],
                'getFeesMasterPaidGroup' => [],
                'getFeesMasterPaid' => [],
            ],
        ]);
        $GLOBALS['public_data_helper_results']['getStudentStudentPaidUpcomingFees'] = [];

        $controller = $this->makePublicDataController(Public_data::class, $options);
        $result = $this->callFeesDetails($controller, 5, 101, 10, 2025);

        $this->assertSame('failed', $result['Status']);
        $this->assertSame('No Data Found', $result['message']);
    }

    /** getStudentFeesDetails() is an internal helper - no longer a routable (public) URL. */
    private function callFeesDetails(object $controller, ...$args)
    {
        $method = new ReflectionMethod($controller, 'getStudentFeesDetails');
        $method->setAccessible(true);

        return $method->invoke($controller, ...$args);
    }
}
