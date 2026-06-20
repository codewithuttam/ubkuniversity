<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePublicDataControllerTest.php';
require_once APPPATH . 'controllers/api/Public_data.php';

final class PublicDataNotificationTest extends BasePublicDataControllerTest
{
    public function testSendStudentPushNotificationRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('sendStudentPushNotifcation', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testSendStudentPushNotificationProcessesStudent(): void
    {
        [$decoded] = $this->invokePublicData('sendStudentPushNotifcation');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $GLOBALS['public_data_push_calls']);
    }

    public function testSendStudentPushNotificationHandlesMissingStudent(): void
    {
        [$decoded] = $this->invokePublicData('sendStudentPushNotifcation', [
            'NotificationModel' => ['getpushNotificationStudentById' => false],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testSendNotificationsRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('sendNotifications', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testSendNotificationsDispatchesParentAndStaffPushes(): void
    {
        [$decoded] = $this->invokePublicData('sendNotifications');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $GLOBALS['public_data_push_calls']);
    }

    public function testSendNotificationsHandlesEmptyAudienceAndJwtFailure(): void
    {
        [$decoded] = $this->invokePublicData('sendNotifications', [
            'NotificationModel' => ['getNotificationsByPublishDate' => []],
        ]);
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokePublicData('sendNotifications', [
            'jwtExceptionMessage' => 'notification token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('notification token failed', $decoded['message']);
    }

    public function testSendNotificationsSupportsBranchUsers(): void
    {
        [$decoded] = $this->invokePublicData('sendNotifications', [
            'jwtData' => ['role' => 'employee', 'ID' => 7, 'branchID' => 15, 'active_session' => 2025],
        ]);

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $GLOBALS['public_data_push_calls']);
    }

    public function testStudentPushNotificationRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('studentPushnotification', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testStudentPushNotificationReturnsSuccessForInAndOut(): void
    {
        [$decoded] = $this->invokePublicData('studentPushnotification');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertStringContainsString('reached', $decoded['message']);

        [$decoded] = $this->invokePublicData('studentPushnotification', [
            'get' => [
                'student_session_id' => 901,
                'branchID' => 5,
                'dtNow' => '03:10 PM',
                'type' => 'OUT',
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertStringContainsString('left', $decoded['message']);
    }

    public function testStudentPushNotificationHandlesInvalidStudent(): void
    {
        [$decoded] = $this->invokePublicData('studentPushnotification', [
            'AttendaceModel' => ['studentsessiondetails' => []],
        ]);

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Invalid student', $decoded['msg']);
    }

    public function testStudentPushNotificationDemoRejectsInvalidMethod(): void
    {
        [$decoded] = $this->invokePublicData('studentPushnotification_demo', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $decoded['status']);
    }

    public function testStudentPushNotificationDemoSupportsAllSmsWpAndNotificationModes(): void
    {
        [$decoded] = $this->invokePublicData('studentPushnotification_demo', [
            'get' => [
                'student_session_id' => 901,
                'branchID' => 5,
                'attandance_date' => '2026-06-19',
                'dtNow' => '09:05 AM',
                'type' => 'all',
                'message' => 'Child reached school',
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $GLOBALS['public_data_sms_calls']);
        $this->assertCount(1, $GLOBALS['public_data_whatsapp_helper_calls']);

        [$decoded] = $this->invokePublicData('studentPushnotification_demo', [
            'get' => [
                'student_session_id' => 901,
                'branchID' => 5,
                'attandance_date' => '2026-06-19',
                'dtNow' => '09:05 AM',
                'type' => 'sms',
                'message' => 'SMS only',
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokePublicData('studentPushnotification_demo', [
            'get' => [
                'student_session_id' => 901,
                'branchID' => 5,
                'attandance_date' => '2026-06-19',
                'dtNow' => '09:05 AM',
                'type' => 'wp',
                'message' => 'WP only',
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);

        [$decoded] = $this->invokePublicData('studentPushnotification_demo', [
            'get' => [
                'student_session_id' => 901,
                'branchID' => 5,
                'attandance_date' => '2026-06-19',
                'dtNow' => '09:05 AM',
                'type' => 'notification',
                'message' => 'Push only',
            ],
        ]);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testStudentPushNotificationDemoHandlesInvalidPayloadAndStudent(): void
    {
        [$decoded] = $this->invokePublicData('studentPushnotification_demo', [
            'get' => [
                'student_session_id' => 901,
                'branchID' => 5,
                'attandance_date' => '2026-06-19',
                'dtNow' => '09:05 AM',
                'type' => 'invalid',
                'message' => 'Invalid',
            ],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokePublicData('studentPushnotification_demo', [
            'AttendaceModel' => ['studentsessiondetails' => []],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Invalid student', $decoded['msg']);
    }
}
