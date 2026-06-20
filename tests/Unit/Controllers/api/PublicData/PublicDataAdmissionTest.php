<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePublicDataControllerTest.php';
require_once APPPATH . 'controllers/api/Public_data.php';

final class PublicDataAdmissionTest extends BasePublicDataControllerTest
{
    public function testAddEnquiryRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('addenquiry', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testAddEnquiryCreatesEnquiryFromJsonBody(): void
    {
        [$decoded] = $this->invokePublicData('addenquiry', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Addmission enquiry data added Successfully', $decoded['msg']);
    }

    public function testAddEnquirySupportsPostFallbackAndMissingFields(): void
    {
        [$decoded] = $this->invokePublicData('addenquiry', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'rawInput' => json_encode([], JSON_THROW_ON_ERROR),
            'post' => [
                'token' => 'school-token',
                'name' => 'John Enquiry',
                'phone' => '9999999999',
                'source' => 'Online',
                'address' => 'Jaipur',
                'reference' => 'Google',
                'date' => '2026-06-19',
                'description' => 'Admission enquiry',
                'note' => 'Urgent',
                'email' => 'student@example.com',
                'class' => '10',
                'num_child' => 1,
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokePublicData('addenquiry', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'rawInput' => json_encode(['token' => 'school-token', 'name' => '', 'phone' => '', 'source' => ''], JSON_THROW_ON_ERROR),
            'post' => [],
        ]);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testAddEnquiryHandlesMissingTokenUnauthorizedFailureAndException(): void
    {
        [$decoded] = $this->invokePublicData('addenquiry', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'rawInput' => json_encode([
                'name' => 'John',
                'phone' => '9999999999',
                'source' => 'Online',
            ], JSON_THROW_ON_ERROR),
            'post' => [],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('addenquiry', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('addenquiry', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel' => ['data_insert' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokePublicData('addenquiry', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel_throws' => ['data_insert' => 'enquiry write failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('enquiry write failed', $decoded['message']);
    }

    public function testAddStudentStep1RejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('addstudentstep1', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testAddStudentStep1CreatesStudentSuccessfully(): void
    {
        [$decoded] = $this->invokePublicData('addstudentstep1', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(101, $decoded['data']['student_id']);
    }

    public function testAddStudentStep1HandlesDuplicateAdmissionAndAadhaar(): void
    {
        [$decoded] = $this->invokePublicData('addstudentstep1', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel_callbacks' => [
                'checkIsExist' => static function ($table, array $where) {
                    return array_key_exists('admission_no', $where);
                },
            ],
        ]);
        $this->assertSame('failed', $decoded['status']);
        $this->assertSame('Admission Number should be Unique', $decoded['msg']);

        [$decoded] = $this->invokePublicData('addstudentstep1', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel_callbacks' => [
                'checkIsExist' => static function ($table, array $where) {
                    return array_key_exists('aadhaar_number', $where);
                },
            ],
        ]);
        $this->assertSame('failed', $decoded['status']);
        $this->assertSame('Aadhaar Number should be Unique', $decoded['msg']);
    }

    public function testAddStudentStep1HandlesFailureUnauthorizedAndException(): void
    {
        [$decoded] = $this->invokePublicData('addstudentstep1', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel_callbacks' => [
                'data_insert' => static function (string $table) {
                    return $table === 'students' ? 101 : ($table === 'student_session' ? false : true);
                },
            ],
        ]);
        $this->assertSame('failed', $decoded['Status']);

        [$decoded] = $this->invokePublicData('addstudentstep1', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('addstudentstep1', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel_throws' => ['data_insert' => 'student insert failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('student insert failed', $decoded['message']);
    }

    public function testAddStudentStep2RejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('addstudentSetp2', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testAddStudentStep2CompletesAdmission(): void
    {
        [$decoded] = $this->invokePublicData('addstudentSetp2', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(101, $decoded['data']['student_id']);
    }

    public function testAddStudentStep2HandlesUpdateFailureUnauthorizedAndException(): void
    {
        [$decoded] = $this->invokePublicData('addstudentSetp2', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel' => ['data_update' => false],
        ]);
        $this->assertSame('failed', $decoded['Status']);

        [$decoded] = $this->invokePublicData('addstudentSetp2', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('addstudentSetp2', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel_throws' => ['data_update' => 'student update failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('student update failed', $decoded['message']);
    }
}
