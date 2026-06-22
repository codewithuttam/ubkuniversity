<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../bootstrap.php';

if (!class_exists('CI_Model', false)) {
    class CI_Model
    {
        private array $dynamic = [];

        public function __construct()
        {
        }

        public function __get(string $name)
        {
            return $this->dynamic[$name] ?? ($GLOBALS['ci_model_services'][$name] ?? null);
        }

        public function __set(string $name, $value): void
        {
            $this->dynamic[$name] = $value;
        }
    }
}

final class AcademyComplexFakeLoader
{
    public int $databaseCalls = 0;

    public function database(string $name = '', bool $return = false)
    {
        $this->databaseCalls++;
        $factory = $GLOBALS['ci_model_db_factory'] ?? null;
        $db = is_callable($factory) ? $factory($name, $return) : new AcademyComplexQueryBuilderDouble();
        $GLOBALS['ci_model_services']['db'] = $db;

        return $db;
    }
}

final class AcademyComplexResultDouble
{
    public int $numRowsCalls = 0;
    public int $resultArrayCalls = 0;
    public int $rowArrayCalls = 0;

    public function __construct(
        private int $numRows = 0,
        private $resultArray = [],
        private $rowArray = []
    ) {
    }

    public function num_rows(): int
    {
        $this->numRowsCalls++;
        return $this->numRows;
    }

    public function result_array()
    {
        $this->resultArrayCalls++;
        return $this->resultArray;
    }

    public function row_array()
    {
        $this->rowArrayCalls++;
        return $this->rowArray;
    }
}

final class AcademyComplexQueryBuilderDouble
{
    public array $calls = [];
    public array $insertedRows = [];
    public int $insertCalls = 0;
    public int $deleteCalls = 0;
    public int $transStartCalls = 0;
    public int $transStrictCalls = 0;
    public int $transStatusCalls = 0;
    public int $transCommitCalls = 0;
    public int $transRollbackCalls = 0;

    public function __construct(private array $config = [])
    {
    }

    public function select($value)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function from($value)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function where($key, $value = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function join($table, $condition, $type = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function order_by($field, $direction = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_start()
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function or_where($key, $value = null)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_end()
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function get()
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        if (($this->config['throw_on'] ?? null) === 'get') {
            throw new RuntimeException((string) ($this->config['throw_message'] ?? 'Database exception'));
        }

        if (($this->config['get_return'] ?? null) === false) {
            return false;
        }

        $sequence = $this->config['get_sequence'] ?? null;
        if (is_array($sequence) && $sequence !== []) {
            $entry = array_shift($this->config['get_sequence']);
            return $entry instanceof AcademyComplexResultDouble
                ? $entry
                : new AcademyComplexResultDouble(
                    (int) ($entry['num_rows'] ?? 0),
                    array_key_exists('result_array', $entry) ? $entry['result_array'] : [],
                    array_key_exists('row_array', $entry) ? $entry['row_array'] : []
                );
        }

        return new AcademyComplexResultDouble(
            (int) ($this->config['num_rows'] ?? 0),
            array_key_exists('result_array', $this->config) ? $this->config['result_array'] : [],
            array_key_exists('row_array', $this->config) ? $this->config['row_array'] : []
        );
    }

    public function insert(string $table, array $data)
    {
        $this->insertCalls++;
        $this->insertedRows[] = [$table, $data];
        $this->record(__FUNCTION__, func_get_args(), false);

        if (($this->config['throw_on'] ?? null) === 'insert') {
            throw new RuntimeException((string) ($this->config['throw_message'] ?? 'Insert exception'));
        }

        $sequence = $this->config['insert_sequence'] ?? null;
        if (is_array($sequence) && $sequence !== []) {
            return (bool) array_shift($this->config['insert_sequence']);
        }

        return (bool) ($this->config['insert_return'] ?? true);
    }

    public function delete(string $table)
    {
        $this->deleteCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);

        if (($this->config['throw_on'] ?? null) === 'delete') {
            throw new RuntimeException((string) ($this->config['throw_message'] ?? 'Delete exception'));
        }

        return (bool) ($this->config['delete_return'] ?? true);
    }

    public function trans_start(): void
    {
        $this->transStartCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_strict(bool $mode): void
    {
        $this->transStrictCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_status(): bool
    {
        $this->transStatusCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
        return (bool) ($this->config['trans_status'] ?? true);
    }

    public function trans_commit(): void
    {
        $this->transCommitCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_rollback(): void
    {
        $this->transRollbackCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    private function record(string $method, array $args, bool $fluent = true)
    {
        $this->calls[] = ['method' => $method, 'args' => $args];

        if (($this->config['throw_on'] ?? null) === $method) {
            throw new RuntimeException((string) ($this->config['throw_message'] ?? 'Database exception'));
        }

        return $fluent ? $this : null;
    }
}

require_once APPPATH . 'models/AcademyModel.php';

final class AcademyComplexTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['ci_model_services'] = [];
        $GLOBALS['ci_model_db_factory'] = null;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['ci_model_services'], $GLOBALS['ci_model_db_factory']);
        parent::tearDown();
    }

    public function testConstructorLoadsDatabase(): void
    {
        $loader = new AcademyComplexFakeLoader();
        $db = new AcademyComplexQueryBuilderDouble();
        $GLOBALS['ci_model_services']['load'] = $loader;
        $GLOBALS['ci_model_db_factory'] = static fn () => $db;

        $model = new AcademyModel();

        $this->assertInstanceOf(AcademyModel::class, $model);
        $this->assertSame(1, $loader->databaseCalls);
        $this->assertSame($db, $model->db);
    }

    public function testInsertClassTeacherReturnsTrueWhenMatchingRecordAlreadyExists(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1],
                ['num_rows' => 1],
            ],
        ]);

        $result = $model->insertClassTeacher(2, 10, 7, 3, 'Yes');

        $this->assertTrue($result);
        $this->assertSame(0, $db->insertCalls);
        $this->assertSame(0, $db->deleteCalls);
        $this->assertSame(1, $db->transCommitCalls);
        $this->assertSame(0, $db->transRollbackCalls);
    }

    public function testInsertClassTeacherReplacesDifferentTeacherWhenSectionExists(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1],
                ['num_rows' => 0],
            ],
        ]);

        $result = $model->insertClassTeacher(2, 10, 8, 3, 'Yes');

        $this->assertTrue($result);
        $this->assertSame(1, $db->deleteCalls);
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame([['class_teacher', [
            'class_id' => 10,
            'section_id' => 2,
            'staff_id' => 8,
            'fk_branchID' => 3,
        ]]], $db->insertedRows);
        $this->assertSame(1, $db->transCommitCalls);
    }

    public function testInsertClassTeacherInsertsNewRecordAndCommits(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 0],
            ],
            'trans_status' => true,
        ]);

        $result = $model->insertClassTeacher(2, 10, 9, 3, 'Yes');

        $this->assertTrue($result);
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame(0, $db->deleteCalls);
        $this->assertSame(1, $db->transStatusCalls);
        $this->assertSame(1, $db->transCommitCalls);
    }

    public function testInsertClassTeacherRollsBackWhenInsertTransactionFails(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 0],
            ],
            'trans_status' => false,
        ]);

        $result = $model->insertClassTeacher(2, 10, 9, 3, 'Yes');

        $this->assertFalse($result);
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame(1, $db->transRollbackCalls);
        $this->assertSame(0, $db->transCommitCalls);
    }

    public function testInsertClassTeacherDeletesMappingWhenStatusIsNotYes(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1],
            ],
            'trans_status' => true,
        ]);

        $result = $model->insertClassTeacher(2, 10, 9, 3, 'No');

        $this->assertTrue($result);
        $this->assertSame(1, $db->deleteCalls);
        $this->assertSame(0, $db->insertCalls);
        $this->assertSame(1, $db->transCommitCalls);
    }

    public function testInsertClassTeacherNoStatusDeleteStillCommitsWhenNothingFound(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 0],
            ],
            'trans_status' => true,
        ]);

        $result = $model->insertClassTeacher(2, 10, 9, 3, 'No');

        $this->assertTrue($result);
        $this->assertSame(0, $db->deleteCalls);
        $this->assertSame(0, $db->insertCalls);
        $this->assertSame(1, $db->transCommitCalls);
    }

    public function testInsertClassTeacherPropagatesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'teacher insert failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('teacher insert failed');
        $model->insertClassTeacher(2, 10, 9, 3, 'Yes');
    }

    public function testCheckTimeSlotClashReturnsFalseWhenClashExists(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
        ]);

        $result = $model->checkTimeSlotClash(3, 2025, 7, 'monday', '09:00', '10:00');

        $this->assertFalse($result);
        $this->assertContains('group_start', array_column($db->calls, 'method'));
        $this->assertContains('or_where', array_column($db->calls, 'method'));
        $this->assertContains('group_end', array_column($db->calls, 'method'));
    }

    public function testCheckTimeSlotClashReturnsTrueWhenNoClashExists(): void
    {
        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);

        $this->assertTrue($model->checkTimeSlotClash(3, 2025, 7, 'monday', '09:00', '10:00'));
    }

    public function testCheckTimeSlotClashSupportsEdgeTimesAndPropagatesExceptions(): void
    {
        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertTrue($model->checkTimeSlotClash(0, 0, 0, '', '00:00', '00:00'));

        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'clash check failed',
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('clash check failed');
        $model->checkTimeSlotClash(3, 2025, 7, 'monday', '09:00', '10:00');
    }

    public function testAddWeeklyTimeTableDataInsertsAllRowsAndCommits(): void
    {
        [$model, $db] = $this->makeModel([
            'trans_status' => true,
        ]);

        $rows = [
            [
                'subject_id' => 5,
                'teacher_id' => 7,
                'time_from' => '09:00',
                'time_to' => '10:00',
                'room_no' => 'R1',
            ],
            [
                'subject_id' => 6,
                'teacher_id' => 8,
                'time_from' => '10:00',
                'time_to' => '11:00',
                'room_no' => 'R2',
            ],
        ];

        $result = $model->addWeeklyTimeTableData(3, 2025, 10, 2, 'monday', $rows);

        $this->assertTrue($result);
        $this->assertSame(2, $db->insertCalls);
        $this->assertSame(1, $db->transCommitCalls);
        $this->assertSame(0, $db->transRollbackCalls);
        $this->assertSame(['time_table', [
            'fk_branchID' => 3,
            'class_id' => 10,
            'section_id' => 2,
            'subject_id' => 5,
            'teacher_id' => 7,
            'day' => 'monday',
            'time_from' => '09:00',
            'time_to' => '10:00',
            'room_no' => 'R1',
            'session_id' => 2025,
        ]], $db->insertedRows[0]);
    }

    public function testAddWeeklyTimeTableDataHandlesEmptyDatasetAndRollback(): void
    {
        [$model, $db] = $this->makeModel([
            'trans_status' => true,
        ]);

        $this->assertTrue($model->addWeeklyTimeTableData(3, 2025, 10, 2, 'monday', []));
        $this->assertSame(0, $db->insertCalls);
        $this->assertSame(1, $db->transCommitCalls);

        [$model, $db] = $this->makeModel([
            'trans_status' => false,
        ]);

        $result = $model->addWeeklyTimeTableData(3, 2025, 10, 2, 'monday', [[
            'subject_id' => 5,
            'teacher_id' => 7,
            'time_from' => '09:00',
            'time_to' => '10:00',
            'room_no' => 'R1',
        ]]);

        $this->assertFalse($result);
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame(1, $db->transRollbackCalls);
    }

    public function testAddWeeklyTimeTableDataPropagatesPayloadAndDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'insert',
            'throw_message' => 'weekly insert failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('weekly insert failed');
        $model->addWeeklyTimeTableData(3, 2025, 10, 2, 'monday', [[
            'subject_id' => 5,
            'teacher_id' => 7,
            'time_from' => '09:00',
            'time_to' => '10:00',
            'room_no' => 'R1',
        ]]);
    }

    public function testAddWeeklyTimeTableDataRaisesOnInvalidPayloadShape(): void
    {
        [$model] = $this->makeModel();
        $this->expectPayloadFailure(static fn () => $model->addWeeklyTimeTableData(3, 2025, 10, 2, 'monday', [['subject_id' => 5]]));
    }

    public function testGetTotalWorkingdaysReturnsRowOrFalseOrNull(): void
    {
        [$model] = $this->makeModel([
            'num_rows' => 1,
            'row_array' => [
                'start_date' => '2025-04-01',
                'end_date' => '2026-03-31',
                'session_id' => 9,
            ],
        ]);
        $this->assertSame([
            'start_date' => '2025-04-01',
            'end_date' => '2026-03-31',
            'session_id' => 9,
        ], $model->getTotalWorkingdays(3));

        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertFalse($model->getTotalWorkingdays(3));

        [$model] = $this->makeModel([
            'num_rows' => 1,
            'row_array' => null,
        ]);
        $this->assertNull($model->getTotalWorkingdays(3));
    }

    public function testGetTotalWorkingdaysPropagatesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'working days failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('working days failed');
        $model->getTotalWorkingdays(3);
    }

    public function testGettotalNumberofholidaysReturnsArrayFalseOrNull(): void
    {
        [$model] = $this->makeModel([
            'num_rows' => 2,
            'result_array' => [
                ['start_date' => '2025-05-01', 'end_date' => '2025-05-02'],
                ['start_date' => '2025-06-01', 'end_date' => '2025-06-02'],
            ],
        ]);
        $this->assertSame([
            ['start_date' => '2025-05-01', 'end_date' => '2025-05-02'],
            ['start_date' => '2025-06-01', 'end_date' => '2025-06-02'],
        ], $model->gettotalNumberofholidays(3, 9));

        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertFalse($model->gettotalNumberofholidays(3, 9));

        [$model] = $this->makeModel([
            'num_rows' => 1,
            'result_array' => null,
        ]);
        $this->assertNull($model->gettotalNumberofholidays(3, 9));
    }

    public function testGettotalNumberofholidaysPropagatesExceptions(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'holiday lookup failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('holiday lookup failed');
        $model->gettotalNumberofholidays(3, 9);
    }

    public function testGetweekendofBranchReturnsArrayFalseOrNull(): void
    {
        [$model] = $this->makeModel([
            'num_rows' => 1,
            'result_array' => [
                ['weekly_off' => 'Sunday'],
            ],
        ]);
        $this->assertSame([
            ['weekly_off' => 'Sunday'],
        ], $model->getweekendofBranch(3, 9));

        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertFalse($model->getweekendofBranch(3, 9));

        [$model] = $this->makeModel([
            'num_rows' => 1,
            'result_array' => null,
        ]);
        $this->assertNull($model->getweekendofBranch(3, 9));
    }

    public function testGetweekendofBranchPropagatesExceptions(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'weekend lookup failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('weekend lookup failed');
        $model->getweekendofBranch(3, 9);
    }

    public function testGetTotalPresentReturnsRowFalseOrNull(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
            'row_array' => [
                'total_present' => '19',
            ],
        ]);
        $this->assertSame([
            'total_present' => '19',
        ], $model->getTotalPresent(101, 3, '2025-04-01', '2025-04-30'));
        $this->assertContains(['method' => 'where', 'args' => ["student_attendences.date BETWEEN '2025-04-01' AND '2025-04-30'"]], $db->calls);

        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertFalse($model->getTotalPresent(101, 3, '2025-04-01', '2025-04-30'));

        [$model] = $this->makeModel([
            'num_rows' => 1,
            'row_array' => null,
        ]);
        $this->assertNull($model->getTotalPresent(101, 3, '2025-04-01', '2025-04-30'));
    }

    public function testGetTotalPresentSupportsEdgeDatesAndPropagatesExceptions(): void
    {
        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertFalse($model->getTotalPresent(0, 0, '', ''));

        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'attendance lookup failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('attendance lookup failed');
        $model->getTotalPresent(101, 3, '2025-04-01', '2025-04-30');
    }

    private function makeModel(array $dbConfig = []): array
    {
        $loader = new AcademyComplexFakeLoader();
        $db = new AcademyComplexQueryBuilderDouble($dbConfig);
        $GLOBALS['ci_model_services']['load'] = $loader;
        $GLOBALS['ci_model_db_factory'] = static fn () => $db;

        $model = new AcademyModel();

        return [$model, $db, $loader];
    }

    private function expectPayloadFailure(callable $callback): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $callback();
            $this->fail('Expected payload access failure.');
        } catch (Throwable $throwable) {
            $this->assertInstanceOf(Throwable::class, $throwable);
        } finally {
            restore_error_handler();
        }
    }
}
