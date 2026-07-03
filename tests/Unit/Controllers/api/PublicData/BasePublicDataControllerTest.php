<?php
declare(strict_types=1);

require_once __DIR__ . '/PublicDataMockFactory.php';

abstract class BasePublicDataControllerTest extends AccountsControllerTestBase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['public_data_helper_results'] = [
            'getnew_Admission_Number' => 'ADM-2026-001',
            'getRandomPassword' => 'RANDOMPASS1',
            'getStudentStudentPaidUpcomingFees' => [],
            'pushnotificationCommunicationNew' => true,
            'sendSms' => true,
            'sendWhatsapp' => true,
        ];
        $GLOBALS['public_data_helper_callbacks'] = [];
        $GLOBALS['public_data_push_calls'] = [];
        $GLOBALS['public_data_sms_calls'] = [];
        $GLOBALS['public_data_whatsapp_helper_calls'] = [];
        $GLOBALS['public_data_whatsapp_requests'] = [];
        $GLOBALS['public_data_sabpaisa_log_file'] = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sabpaisa_' . bin2hex(random_bytes(4)) . '.log';
    }

    protected function tearDown(): void
    {
        if (!empty($GLOBALS['public_data_sabpaisa_log_file']) && is_file($GLOBALS['public_data_sabpaisa_log_file'])) {
            @unlink($GLOBALS['public_data_sabpaisa_log_file']);
        }

        unset(
            $GLOBALS['public_data_helper_results'],
            $GLOBALS['public_data_helper_callbacks'],
            $GLOBALS['public_data_push_calls'],
            $GLOBALS['public_data_sms_calls'],
            $GLOBALS['public_data_whatsapp_helper_calls'],
            $GLOBALS['public_data_whatsapp_requests'],
            $GLOBALS['public_data_sabpaisa_log_file']
        );

        parent::tearDown();
    }

    protected function makePublicDataController(string $className, array $options = []): object
    {
        $input = new AccountsFakeInput($options);
        $db = new AccountsFakeDb($options);
        $output = new AccountsFakeOutput();
        $upload = new AccountsFakeUpload($options);
        $formValidation = new AccountsFakeFormValidation($options);

        PublicDataMockFactory::register($options, $formValidation, $upload);

        $controller = new $className();
        $controller->input = $input;
        $controller->db = $db;
        $controller->output = $output;
        $controller->form_validation = $controller->form_validation ?? $formValidation;
        $controller->upload = $controller->upload ?? $upload;
        $controller->objOfJwt = new PublicDataFakeJwt($options);
        $controller->rawInput = $options['rawInput'] ?? '';

        return $controller;
    }

    protected function invokePublicData(string $method, array $overrides = [], array $args = []): array
    {
        $options = $this->mergeOptions($this->baseOptions(), $overrides);
        $controller = $this->makePublicDataController(Public_data::class, $options);
        [$output, $thrown] = $this->invokeController($controller, $method, $args);
        $decoded = $this->assertJsonResponse($output, $thrown, $method);

        return [$decoded, $controller, $output, $thrown];
    }

    protected function mergeOptions(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (
                is_array($value)
                && array_key_exists($key, $base)
                && is_array($base[$key])
                && $this->isAssociativeArray($value)
                && $this->isAssociativeArray($base[$key])
            ) {
                $base[$key] = $this->mergeOptions($base[$key], $value);
                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }

    protected function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer public-data-token'],
            'rawInput' => json_encode([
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
            ], JSON_THROW_ON_ERROR),
            'jwtData' => ['role' => 'school', 'ID' => 5, 'branchID' => 5, 'active_session' => 2025],
            'get' => [
                'token' => 'school-token',
                'class_id' => 10,
                'title' => 'Attendance Alert',
                'message' => 'Student reached school',
                'student_id' => 101,
                'student_session_id' => 901,
                'branchID' => 5,
                'dtNow' => '09:05 AM',
                'type' => 'IN',
                'attandance_date' => '2026-06-19',
                'mobile_no' => '9999999999',
                'InstanceID' => 'INSTANCE-1',
                'AccessToken' => 'ACCESS-1',
                'exam_date' => '2026-09-02',
            ],
            'post' => [
                'token' => 'school-token',
                'admission_no' => 'ADM-101',
                'aadhaar_number' => '123412341234',
                'admission_date' => '2026-06-19',
                'firstname' => 'John',
                'lastname' => 'Doe',
                'mobileno' => '9999999999',
                'dob' => '2010-01-01',
                'religion' => 'Hindu',
                'category_id' => 2,
                'gender' => 'Male',
                'blood_group' => 'A+',
                'height' => '150',
                'weight' => '45',
                'ec_no' => 'EC-1',
                'image' => 'img.png',
                'email' => 'student@example.com',
                'signature' => 'sign.png',
                'otherDoc' => 'doc.pdf',
                'batch_id' => 7,
                'session_id' => 2025,
                'class_id' => 10,
                'father_name' => 'Father Doe',
                'father_phone' => '8888888888',
                'father_occupation' => 'Engineer',
                'mother_name' => 'Mother Doe',
                'mother_phone' => '7777777777',
                'guardian_phone' => '6666666666',
                'guardian_name' => 'Guardian Doe',
                'mother_occupation' => 'Teacher',
                'address' => 'Jaipur',
                'student_id' => 101,
                'admission_number' => 'ADM-101',
                'user_name' => 'std101',
                'attendance_date' => '2026-06-19',
                'intime' => '09:00:00',
                'outime' => '15:00:00',
                'student_session_id' => 901,
                'fk_branchid' => 5,
                'log_id' => 'LOG-1',
                'oldpassword' => 'old-pass',
                'newpassword' => 'new-pass',
            ],
            'FrontofficeModel' => [
                'getSourceFrontOffice' => [['id' => 1, 'source' => 'Online']],
                'referencedropdown' => [['id' => 2, 'reference' => 'Google']],
            ],
            'AcademyModel' => [
                'classdropdownlist' => [['id' => 10, 'class' => '10']],
                'searchsectionoftheClass' => [['id' => 3, 'section' => 'A']],
            ],
            'CommonModel' => [
                'commonDropdown' => [['value' => 2, 'label' => 'General']],
                'data_insert' => 101,
                'checkIsExist' => false,
                'data_update' => true,
                'fetch_all_table_new' => [['fine_type' => 'perday', 'fine_amount' => 10]],
                'insert_attendance' => true,
                'update_attendance' => true,
            ],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function (string $table) {
                    return $table === 'manage_fine'
                        ? [['fine_type' => 'perday', 'fine_amount' => 10]]
                        : [['end_date' => '2026-12-31']];
                },
            ],
            'StudentModel' => [
                'checkStudentwithUser_name' => [['user_id' => 101]],
                'checkStudentwithadd_dob' => [['class_id' => 10, 'session_id' => 2025]],
            ],
            'FeesCollectionModel' => [
                'getStudentFeesDetails' => [[
                    'status' => 'due',
                    'emi_date' => '2026-06-10',
                    'late_fine' => 0,
                ]],
                'getStudentinformation' => [['student_id' => 101, 'firstname' => 'John']],
                'getFeesMasterPaidGroup' => [['fees_receipt_id' => 5001]],
                'getFeesMasterPaid' => [['amount' => 1500]],
            ],
            'NotificationModel' => [
                'getpushNotificationStudentById' => [['token' => 'device-1']],
                'getNotificationsByPublishDate' => [[
                    'id' => 10,
                    'title' => 'Holiday',
                    'message' => 'School closed',
                    'visible_parent' => 'yes',
                    'visible_staff' => 'yes',
                ]],
                'getpushNotificationStudent' => [['token' => 'student-device']],
                'getstaffRole' => [2],
                'pushNotificationStaff' => [['token' => 'staff-device']],
            ],
            'AttendaceModel' => [
                'studentsessiondetails' => [[
                    'firstname' => 'John',
                    'lastname' => 'Doe',
                    'device_token' => 'device-1',
                    'section_id' => 1,
                    'class_id' => 10,
                    'guardian_phone' => '9999999999',
                ]],
                'getAbsentIStudentList' => [['student_session_id' => 901]],
            ],
        ];
    }

    private function isAssociativeArray(array $value): bool
    {
        if ($value === []) {
            return false;
        }

        return array_keys($value) !== range(0, count($value) - 1);
    }
}
