<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/HomeworkModelDbFactory.php';
require_once APPPATH . 'models/HomeworkModel.php';

final class HomeworkModelPart1Test extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $harness] = $this->makeModel();

        $this->assertInstanceOf(HomeworkModel::class, $model);
        $this->assertSame($harness->db, $model->db);
        $this->assertSame(1, $harness->loader->databaseCalls);
        $this->assertSame(['', false], $harness->loader->databaseArgs[0]);
    }

    public function testFetchHomeworkListReturnsRowsAndFalseWhenStudentSessionMissing(): void
    {
        $rows = [
            ['id' => 100, 'title' => 'Algebra'],
            ['id' => 101, 'title' => 'Geometry'],
        ];

        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['class_id' => 5, 'section_id' => 6]]],
                    ['num_rows' => 2, 'result_array' => $rows],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->fetchhomeworklist(10, 0, 20, 2026));
        $this->assertFalse($model->fetchhomeworklist(10, 0, 20, 2026));

        $this->assertCallRecorded($harness->db->calls, 'from', ['student_session']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['student_id', 10]);
        $this->assertCallRecorded($harness->db->calls, 'join', ['subjects', 'subjects.id = homework.subject_id']);
        $this->assertCallRecorded(
            $harness->db->calls,
            'join',
            ['homework_evaluation', 'homework_evaluation.homework_id = homework.id AND homework_evaluation.student_id = 10', 'left']
        );
        $this->assertCallRecorded($harness->db->calls, 'limit', [20, 0]);
    }

    public function testFetchHomeworkListBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'fetchhomeworklist failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('fetchhomeworklist failed');
        $model->fetchhomeworklist(10, 0, 20, 2026);
    }

    public function testGetTotalRowsReturnsCountAndFalseWhenStudentSessionMissing(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['class_id' => 7, 'section_id' => 8]]],
                    ['num_rows' => 4, 'result_array' => [['id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame(4, $model->getTotalRows('homework', 3, 11, 2026));
        $this->assertFalse($model->getTotalRows('homework', 3, 11, 2026));

        $this->assertCallRecorded($harness->db->calls, 'where', ['created_by', 3]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['class_id', 7]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['section_id', 8]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['session_id', 2026]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['status', 'publish']);
        $this->assertCallRecorded($harness->db->calls, 'from', ['homework']);
    }

    public function testGetTotalRowsBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'getTotalRows failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('getTotalRows failed');
        $model->getTotalRows('homework', 3, 11, 2026);
    }

    public function testFetchHomeworkTableCountForStaffCoversPaginatedAndCountBranches(): void
    {
        $rows = [
            ['id' => 1, 'staff_name' => 'Jane Doe'],
            ['id' => 2, 'staff_name' => 'John Doe'],
        ];

        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => $rows],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 5, 'result_array' => [['id' => 5]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->fetchhomeworktablecountforstaff(9, 4, 1, 2, 3, 10, 0, 2026));
        $this->assertFalse($model->fetchhomeworktablecountforstaff(9, 4, 1, 2, 3, 10, 0, 2026));
        $this->assertSame(5, $model->fetchhomeworktablecountforstaff(null, 4, null, null, null, null, null, 2026));
        $this->assertFalse($model->fetchhomeworktablecountforstaff(null, 4, null, null, null, null, null, 2026));

        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.created_by', 4]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.session_id', 2026]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.staff_id', 9]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.class_id', 1]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.section_id', 2]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.subject_id', 3]);
        $this->assertCallRecorded($harness->db->calls, 'group_by', ['homework.id']);
        $this->assertCallRecorded($harness->db->calls, 'order_by', ['homework.id', 'desc']);
        $this->assertCallRecorded($harness->db->calls, 'limit', [10, 0]);
    }

    public function testFetchHomeworkTableCountForStaffBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'fetchhomeworktablecountforstaff failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('fetchhomeworktablecountforstaff failed');
        $model->fetchhomeworktablecountforstaff(9, 4, 1, 2, 3, 10, 0, 2026);
    }

    public function testFetchHomeworkTableCountForStaffRowReturnsCountOrFalse(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 3, 'result_array' => [['id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame(3, $model->fetchhomeworktablecountforstaffrow(9, 4, 1, 2, 3, 2026));
        $this->assertFalse($model->fetchhomeworktablecountforstaffrow(null, 4, null, null, null, 2026));

        $this->assertCallRecorded($harness->db->calls, 'join', ['homework_evaluation', 'homework_evaluation.homework_id = homework.id', 'left']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.staff_id', 9]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.subject_id', 3]);
    }

    public function testFetchHomeworkTableCountForStaffRowBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'fetchhomeworktablecountforstaffrow failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('fetchhomeworktablecountforstaffrow failed');
        $model->fetchhomeworktablecountforstaffrow(9, 4, 1, 2, 3, 2026);
    }

    public function testHomeworkListByClassSectionBranchRowReturnsCountOrFalse(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 6, 'result_array' => [['id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame(6, $model->gethomeworklistByClassSectionBranchRow(9, 4, 1, 2, 3, '2026-06-22'));
        $this->assertFalse($model->gethomeworklistByClassSectionBranchRow(null, 4, null, null, null, null));

        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.homework_date', '2026-06-22']);
        $this->assertCallRecorded($harness->db->calls, 'order_by', ['homework.id', 'desc']);
    }

    public function testHomeworkListByClassSectionBranchRowBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'gethomeworklistByClassSectionBranchRow failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('gethomeworklistByClassSectionBranchRow failed');
        $model->gethomeworklistByClassSectionBranchRow(9, 4, 1, 2, 3, '2026-06-22');
    }

    public function testHomeworkListByClassSectionBranchReturnsRowsOrFalse(): void
    {
        $rows = [
            ['id' => 1, 'title' => 'Worksheet'],
            ['id' => 2, 'title' => 'Project'],
        ];

        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => $rows],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->gethomeworklistByClassSectionBranch(9, 4, 1, 2, 3, 25, 0, '2026-06-22'));
        $this->assertFalse($model->gethomeworklistByClassSectionBranch(null, 4, null, null, null, 25, 0, null));

        $this->assertCallRecorded($harness->db->calls, 'limit', [25, 0]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.homework_date', '2026-06-22']);
    }

    public function testHomeworkListByClassSectionBranchBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'gethomeworklistByClassSectionBranch failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('gethomeworklistByClassSectionBranch failed');
        $model->gethomeworklistByClassSectionBranch(9, 4, 1, 2, 3, 25, 0, '2026-06-22');
    }

    public function testGetHomeworkWithSubmissionCountCoversPaginatedAndCountBranches(): void
    {
        $rows = [
            ['id' => 1, 'title' => 'Essay'],
            ['id' => 2, 'title' => 'Presentation'],
        ];

        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => $rows],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 7, 'result_array' => [['id' => 9]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->getHomeworkwithSubmissionCount(4, 1, 2, 3, 15, 0));
        $this->assertFalse($model->getHomeworkwithSubmissionCount(4, 1, 2, 3, 15, 0));
        $this->assertSame(7, $model->getHomeworkwithSubmissionCount(4, null, null, null));
        $this->assertFalse($model->getHomeworkwithSubmissionCount(4, null, null, null));

        $this->assertCallRecorded(
            $harness->db->calls,
            'join',
            ['homework_evaluation', 'homework_evaluation.homework_id = homework.id AND homework_evaluation.status = submitted', 'left']
        );
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.class_id', 1]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.section_id', 2]);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework.subject_id', 3]);
        $this->assertCallRecorded($harness->db->calls, 'order_by', ['id', 'desc']);
        $this->assertCallRecorded($harness->db->calls, 'limit', [15, 0]);
    }

    public function testGetHomeworkWithSubmissionCountBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'getHomeworkwithSubmissionCount failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('getHomeworkwithSubmissionCount failed');
        $model->getHomeworkwithSubmissionCount(4, 1, 2, 3, 15, 0);
    }

    public function testStudentSubmissionListMethodsReturnRowsIncludingEmptyResults(): void
    {
        $submittedRows = [
            ['id' => 1, 'full_name' => 'Student One'],
            ['id' => 2, 'full_name' => 'Student Two'],
        ];
        $titleRows = [['title' => 'Algebra', 'id' => 1]];

        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => $submittedRows],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 1, 'result_array' => $titleRows],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame($submittedRows, $model->getStudentlistWhosubmitted(12));
        $this->assertSame([], $model->getStudentlistWhosubmitted(12));
        $this->assertSame($titleRows, $model->getStudentlistWhosubmittedwithhomeworkTitle(12));
        $this->assertSame([], $model->getStudentlistWhosubmittedwithhomeworkTitle(12));

        $this->assertCallRecorded($harness->db->calls, 'join', ['students', 'students.id = homework_evaluation.student_id']);
        $this->assertCallRecorded($harness->db->calls, 'join', ['homework', 'homework.id = homework_evaluation.homework_id']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['homework_evaluation.homework_id', 12]);
    }

    public function testStudentSubmissionListMethodsBubbleDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'submission list failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('submission list failed');
        $model->getStudentlistWhosubmitted(12);
    }

    public function testGetStudentHomeworkListWhoSubmittedReturnsRowsOrFalse(): void
    {
        $rows = [
            ['file' => 'assignment.pdf'],
            ['file' => 'diagram.png'],
        ];

        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => $rows],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->getStudenthomeworklistWhosubmitted(33));
        $this->assertFalse($model->getStudenthomeworklistWhosubmitted(33));

        $this->assertCallRecorded($harness->db->calls, 'from', ['submitted_homework']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['submitted_homework.homework_evaluation_id', 33]);
    }

    public function testGetStudentHomeworkListWhoSubmittedBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'student homework list failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('student homework list failed');
        $model->getStudenthomeworklistWhosubmitted(33);
    }

    private function makeModel(array $config = []): array
    {
        $harness = HomeworkModelDbFactory::make($config);
        $model = new HomeworkModel();

        return [$model, $harness];
    }

    private function assertCallRecorded(array $calls, string $method, array $expectedArgsPrefix): void
    {
        foreach ($calls as $call) {
            if ($call['method'] !== $method) {
                continue;
            }

            $args = $call['args'];
            $matches = true;
            foreach ($expectedArgsPrefix as $index => $expectedArg) {
                if (!array_key_exists($index, $args) || $args[$index] !== $expectedArg) {
                    $matches = false;
                    break;
                }
            }

            if ($matches) {
                $this->assertTrue(true);
                return;
            }
        }

        $this->fail('Failed asserting that call "' . $method . '" with expected arguments was recorded.');
    }
}
