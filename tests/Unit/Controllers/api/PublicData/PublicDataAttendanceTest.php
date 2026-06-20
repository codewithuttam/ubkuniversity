<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePublicDataControllerTest.php';
require_once APPPATH . 'controllers/api/Public_data.php';

final class PublicDataAttendanceTest extends BasePublicDataControllerTest
{
    public function testGetStudentAttendanceRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('getstudentAttendance', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testGetStudentAttendanceReturnsLogIdOnSuccess(): void
    {
        [$decoded] = $this->invokePublicData('getstudentAttendance', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame('LOG-1', $decoded['log_id']);
    }

    public function testGetStudentAttendanceHandlesInsertFailure(): void
    {
        [$decoded] = $this->invokePublicData('getstudentAttendance', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel' => ['insert_attendance' => false],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testUpdateStudentAttendanceRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('updatestudentAttendance', [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testUpdateStudentAttendanceReturnsLogIdOnSuccess(): void
    {
        [$decoded] = $this->invokePublicData('updatestudentAttendance', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame('LOG-1', $decoded['log_id']);
    }

    public function testUpdateStudentAttendanceHandlesUpdateFailure(): void
    {
        [$decoded] = $this->invokePublicData('updatestudentAttendance', [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'CommonModel' => ['update_attendance' => false],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testGetAbsentStudentListReturnsDataAndEmptyArray(): void
    {
        [$decoded] = $this->invokePublicData('getAbsentIStudentList');
        $this->assertCount(1, $decoded);

        [$decoded] = $this->invokePublicData('getAbsentIStudentList', [
            'AttendaceModel' => ['getAbsentIStudentList' => []],
        ]);
        $this->assertSame([], $decoded);
    }

    public function testGetAbsentStudentListUsesCustomDateAndBranch(): void
    {
        $captured = [];
        [$decoded] = $this->invokePublicData('getAbsentIStudentList', [
            'get' => [
                'branchID' => 99,
                'exam_date' => '2026-10-01',
            ],
            'AttendaceModel_callbacks' => [
                'getAbsentIStudentList' => static function ($examDate, $branchID) use (&$captured) {
                    $captured = [$examDate, $branchID];
                    return [['student_session_id' => 999]];
                },
            ],
        ]);

        $this->assertSame([['student_session_id' => 999]], $decoded);
        $this->assertSame(['2026-10-01', 99], $captured);
    }
}
