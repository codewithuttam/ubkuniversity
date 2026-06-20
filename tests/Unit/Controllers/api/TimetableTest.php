<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseTimetableControllerTest.php';

final class TimetableTest extends BaseTimetableControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['save', [], 'GET'],
            ['classTimetable', [1, 2], 'POST'],
            ['teacherTimetable', [5], 'POST'],
            ['deleteTimetable', [1, 2], 'GET'],
        ];
    }

    public static function unauthorizedProvider(): array
    {
        return [
            ['save', [], 'POST'],
            ['classTimetable', [1, 2], 'GET'],
            ['teacherTimetable', [5], 'GET'],
            ['deleteTimetable', [1, 2], 'DELETE'],
        ];
    }

    public static function saveValidationProvider(): array
    {
        return [
            'missing class id' => [new ValidationException('class_id is required', 400), 'class_id is required'],
            'missing section id' => [new ValidationException('section_id is required', 400), 'section_id is required'],
            'missing teacher id' => [new ValidationException('teacher_id is required', 400), 'teacher_id is required'],
            'missing subject id' => [new ValidationException('subject_id is required', 400), 'subject_id is required'],
            'invalid time range' => [new ValidationException('time_from must be less than time_to', 400), 'time_from must be less than time_to'],
            'duplicate timetable entry' => [new ConflictException('Duplicate timetable entry', 409), 'Duplicate timetable entry'],
        ];
    }

    public function testConstructorLoadsTimetableServiceLibrary(): void
    {
        $controller = $this->makeTimetableController();

        $this->assertInstanceOf(TestableTimetable::class, $controller);
        $this->assertInstanceOf(TimetableFakeService::class, $controller->timetableservice);
        $this->assertSame([], $controller->timetableservice->calls);
    }

    public function testSaveReturnsSuccessForJsonPayload(): void
    {
        $payload = [
            'class_id' => 10,
            'section_id' => 2,
            'session_id' => '2026',
            'days' => [
                [
                    'day' => 'monday',
                    'args' => [
                        [
                            'order_no' => 1,
                            'teacher_id' => 9,
                            'subject_id' => 11,
                            'time_from' => '09:00',
                            'time_to' => '09:45',
                        ],
                    ],
                ],
            ],
        ];

        [$decoded, $controller, $status] = $this->invokeTimetable('save', [], [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'rawInput' => json_encode($payload, JSON_THROW_ON_ERROR),
            'timetableservice_returns' => [
                'save' => [
                    'message' => 'Timetable saved successfully',
                    'data' => ['master_id' => 55],
                ],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('Timetable saved successfully', $decoded['msg']);
        $this->assertSame(['master_id' => 55], $decoded['data']);
        $this->assertServiceCalled($controller, 'save', [$payload]);
    }

    public function testSaveFallsBackToPostWhenJsonBodyIsEmpty(): void
    {
        $postPayload = [
            'class_id' => 12,
            'section_id' => 4,
            'teacher_id' => 15,
            'subject_id' => 99,
        ];

        [$decoded, $controller, $status] = $this->invokeTimetable('save', [], [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'post' => $postPayload,
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Timetable saved successfully', $decoded['msg']);
        $this->assertServiceCalled($controller, 'save', [$postPayload]);
    }

    public function testSaveHandlesEmptyRequestBody(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('save', [], [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'timetableservice_callbacks' => [
                'save' => static function (array $payload): array {
                    if ($payload === []) {
                        throw new ValidationException('Request body is empty', 400);
                    }

                    return [];
                },
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Request body is empty', $decoded['msg']);
        $this->assertSame([], $decoded['data']);
        $this->assertServiceCalled($controller, 'save', [[]]);
    }

    /**
     * @dataProvider saveValidationProvider
     */
    public function testSaveHandlesValidationAndConflictFailures(TimetableException $throwable, string $message): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('save', [], [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'rawInput' => json_encode(['class_id' => 1], JSON_THROW_ON_ERROR),
            'timetableservice_throws' => ['save' => $throwable],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame($message, $decoded['msg']);
        $this->assertServiceCalled($controller, 'save', [['class_id' => 1]]);
    }

    public function testSaveHandlesDatabaseException(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('save', [], [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'rawInput' => json_encode(['class_id' => 1], JSON_THROW_ON_ERROR),
            'timetableservice_throws' => ['save' => new TimetableException('Failed to save timetable', 500)],
        ]);

        $this->assertSame(500, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertStringStartsWith('Internal server error (', $decoded['msg']);
        $this->assertCount(1, $controller->loggedErrors);
        $this->assertSame('Timetable', $controller->loggedErrors[0]['context']);
        $this->assertServiceCalled($controller, 'save', [['class_id' => 1]]);
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testWrongRequestMethodReturnsBadRequest(string $method, array $args, string $requestMethod): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable($method, $args, [
            'server' => ['REQUEST_METHOD' => $requestMethod],
        ]);

        $this->assertSame(400, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(BAD_REQUEST, $decoded['msg']);
        $this->assertServiceNotCalled($controller);
    }

    /**
     * @dataProvider unauthorizedProvider
     */
    public function testUnauthorizedAccessReturns401(string $method, array $args, string $requestMethod): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable($method, $args, [
            'server' => ['REQUEST_METHOD' => $requestMethod],
            'jwtExceptionMessage' => 'JWT failure',
        ]);

        $this->assertSame(401, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Unauthorized', $decoded['msg']);
        $this->assertServiceNotCalled($controller);
    }

    public function testClassTimetableReturnsFoundTimetableSchema(): void
    {
        $response = [
            'message' => 'Timetable fetched successfully',
            'data' => [
                'master' => ['id' => 7, 'class_id' => 1, 'section_id' => 2],
                'days' => [
                    'monday' => [
                        ['order_no' => 1, 'subject_name' => 'Math', 'teacher_name' => 'John'],
                    ],
                ],
            ],
        ];

        [$decoded, $controller, $status] = $this->invokeTimetable('classTimetable', [1, 2], [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'timetableservice_returns' => ['getClassTimetable' => $response],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame(['Status', 'data', 'msg'], array_keys($decoded));
        $this->assertSame(7, $decoded['data']['master']['id']);
        $this->assertSame('Math', $decoded['data']['days']['monday'][0]['subject_name']);
        $this->assertServiceCalled($controller, 'getClassTimetable', [1, 2]);
    }

    public function testClassTimetableHandlesNoDataEmptyAndNullResponses(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('classTimetable', [3, 4], [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'timetableservice_returns' => [
                'getClassTimetable' => ['message' => 'No timetable found', 'data' => []],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('No timetable found', $decoded['msg']);
        $this->assertSame([], $decoded['data']);
        $this->assertServiceCalled($controller, 'getClassTimetable', [3, 4]);

        [$decoded, $controller, $status] = $this->invokeTimetable('classTimetable', [5, 6], [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'timetableservice_returns' => [
                'getClassTimetable' => ['message' => 'Timetable fetched successfully', 'data' => null],
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame([], $decoded['data']);
        $this->assertServiceCalled($controller, 'getClassTimetable', [5, 6]);
    }

    public function testClassTimetableRejectsMissingAndInvalidParameters(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('classTimetable', [null, 2], [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $status);
        $this->assertSame('Invalid class_id or section_id', $decoded['msg']);
        $this->assertServiceNotCalled($controller);

        [$decoded, $controller, $status] = $this->invokeTimetable('classTimetable', ['abc', 0], [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $status);
        $this->assertSame('Invalid class_id or section_id', $decoded['msg']);
        $this->assertServiceNotCalled($controller);
    }

    public function testClassTimetableHandlesDatabaseException(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('classTimetable', [1, 2], [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'timetableservice_throws' => ['getClassTimetable' => new TimetableException('db failed', 500)],
        ]);

        $this->assertSame(500, $status);
        $this->assertStringStartsWith('Internal server error (', $decoded['msg']);
        $this->assertCount(1, $controller->loggedErrors);
        $this->assertServiceCalled($controller, 'getClassTimetable', [1, 2]);
    }

    public function testTeacherTimetableReturnsStructuredTimetableData(): void
    {
        $rows = [
            [
                'day_name' => 'monday',
                'order_no' => 1,
                'subject_name' => 'Science',
                'teacher_id' => 9,
                'time_from' => '09:00:00',
                'time_to' => '09:45:00',
            ],
        ];

        [$decoded, $controller, $status] = $this->invokeTimetable('teacherTimetable', [9], [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'timetableservice_returns' => ['getTeacherTimetable' => ['message' => 'Timetable fetched successfully', 'data' => $rows]],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Science', $decoded['data'][0]['subject_name']);
        $this->assertSame(1, $decoded['data'][0]['order_no']);
        $this->assertSame('09:45:00', $decoded['data'][0]['time_to']);
        $this->assertServiceCalled($controller, 'getTeacherTimetable', [9]);
    }

    public function testTeacherTimetableHandlesMissingInvalidAndEmptyData(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('teacherTimetable', [null], [
            'server' => ['REQUEST_METHOD' => 'GET'],
        ]);

        $this->assertSame(400, $status);
        $this->assertSame('Invalid teacher_id', $decoded['msg']);
        $this->assertServiceNotCalled($controller);

        [$decoded, $controller, $status] = $this->invokeTimetable('teacherTimetable', [7], [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'timetableservice_returns' => ['getTeacherTimetable' => ['message' => 'No timetable available', 'data' => []]],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('No timetable available', $decoded['msg']);
        $this->assertSame([], $decoded['data']);
        $this->assertServiceCalled($controller, 'getTeacherTimetable', [7]);
    }

    public function testTeacherTimetableHandlesValidationAndDatabaseFailures(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('teacherTimetable', [9], [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'timetableservice_throws' => ['getTeacherTimetable' => new ValidationException('Invalid teacher_id', 400)],
        ]);

        $this->assertSame(400, $status);
        $this->assertSame('Invalid teacher_id', $decoded['msg']);
        $this->assertServiceCalled($controller, 'getTeacherTimetable', [9]);

        [$decoded, $controller, $status] = $this->invokeTimetable('teacherTimetable', [9], [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'timetableservice_throws' => ['getTeacherTimetable' => new TimetableException('Teacher query failed', 500)],
        ]);

        $this->assertSame(500, $status);
        $this->assertStringStartsWith('Internal server error (', $decoded['msg']);
        $this->assertCount(1, $controller->loggedErrors);
        $this->assertServiceCalled($controller, 'getTeacherTimetable', [9]);
    }

    public function testDeleteTimetableReturnsSuccessAndRecordNotFound(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('deleteTimetable', [1, 2], [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'timetableservice_returns' => ['deleteTimetable' => ['message' => 'Timetable deleted successfully', 'data' => []]],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Timetable deleted successfully', $decoded['msg']);
        $this->assertServiceCalled($controller, 'deleteTimetable', [1, 2]);

        [$decoded, $controller, $status] = $this->invokeTimetable('deleteTimetable', [3, 4], [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'timetableservice_returns' => ['deleteTimetable' => ['message' => 'No timetable found', 'data' => []]],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('No timetable found', $decoded['msg']);
        $this->assertSame([], $decoded['data']);
        $this->assertServiceCalled($controller, 'deleteTimetable', [3, 4]);
    }

    public function testDeleteTimetableHandlesMissingInvalidAndServiceValidation(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('deleteTimetable', [null, 2], [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
        ]);

        $this->assertSame(400, $status);
        $this->assertSame('Invalid class_id or section_id', $decoded['msg']);
        $this->assertServiceNotCalled($controller);

        [$decoded, $controller, $status] = $this->invokeTimetable('deleteTimetable', [0, 2], [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'timetableservice_throws' => ['deleteTimetable' => new ValidationException('Invalid class_id or section_id', 400)],
        ]);

        $this->assertSame(400, $status);
        $this->assertSame('Invalid class_id or section_id', $decoded['msg']);
        $this->assertServiceCalled($controller, 'deleteTimetable', [0, 2]);
    }

    public function testDeleteTimetableHandlesDatabaseDeleteFailure(): void
    {
        [$decoded, $controller, $status] = $this->invokeTimetable('deleteTimetable', [1, 2], [
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'timetableservice_throws' => ['deleteTimetable' => new TimetableException('Failed to delete timetable', 500)],
        ]);

        $this->assertSame(500, $status);
        $this->assertStringStartsWith('Internal server error (', $decoded['msg']);
        $this->assertCount(1, $controller->loggedErrors);
        $this->assertServiceCalled($controller, 'deleteTimetable', [1, 2]);
    }
}
