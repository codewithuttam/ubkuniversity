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

final class AcademyInsertFakeLoader
{
    public int $databaseCalls = 0;

    public function database(string $name = '', bool $return = false)
    {
        $this->databaseCalls++;
        $factory = $GLOBALS['ci_model_db_factory'] ?? null;
        $db = is_callable($factory) ? $factory($name, $return) : new AcademyInsertQueryBuilderDouble();
        $GLOBALS['ci_model_services']['db'] = $db;

        return $db;
    }
}

final class AcademyInsertResultDouble
{
    public int $numRowsCalls = 0;

    public function __construct(private int $numRows = 0)
    {
    }

    public function num_rows(): int
    {
        $this->numRowsCalls++;
        return $this->numRows;
    }
}

final class AcademyInsertQueryBuilderDouble
{
    public array $calls = [];
    public int $insertCalls = 0;
    public int $affectedRowsCalls = 0;
    public int $transStartCalls = 0;
    public int $transCompleteCalls = 0;
    public int $transCommitCalls = 0;
    public int $transRollbackCalls = 0;
    public int $transStatusCalls = 0;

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

    public function get()
    {
        $this->record(__FUNCTION__, func_get_args(), false);

        if (($this->config['throw_on'] ?? null) === 'get') {
            throw new RuntimeException((string) ($this->config['throw_message'] ?? 'Database exception'));
        }

        if (($this->config['get_return'] ?? null) === false) {
            return false;
        }

        return new AcademyInsertResultDouble((int) ($this->config['num_rows'] ?? 0));
    }

    public function insert(string $table, array $data)
    {
        $this->insertCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);

        if (($this->config['throw_on'] ?? null) === 'insert') {
            throw new RuntimeException((string) ($this->config['throw_message'] ?? 'Insert exception'));
        }

        return (bool) ($this->config['insert_return'] ?? true);
    }

    public function insert_id(): int
    {
        $this->record(__FUNCTION__, func_get_args(), false);
        return (int) ($this->config['insert_id'] ?? 101);
    }

    public function affected_rows(): int
    {
        $this->affectedRowsCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
        return (int) ($this->config['affected_rows'] ?? 0);
    }

    public function trans_start(): void
    {
        $this->transStartCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_strict(bool $mode): void
    {
        $this->record(__FUNCTION__, func_get_args(), false);
    }

    public function trans_complete(): void
    {
        $this->transCompleteCalls++;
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

final class AcademyInsertTest extends TestCase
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
        restore_error_handler();
        parent::tearDown();
    }

    /**
     * @dataProvider duplicateGuardMethodProvider
     */
    public function testDuplicateGuardMethodsInsertSuccessfully(
        string $method,
        array $args,
        array $expectedCalls,
        string $table,
        array $expectedInsertData
    ): void {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => true,
            'insert_id' => 501,
            'affected_rows' => 1,
        ]);

        $result = $model->{$method}(...$args);

        $this->assertSame(501, $result);
        $this->assertCallSequence($db, $expectedCalls);
        $this->assertSame(1, $db->insertCalls);
        $this->assertContains(['method' => 'insert', 'args' => [$table, $expectedInsertData]], $db->calls);
        $this->assertSame(0, $db->affectedRowsCalls);
        $this->assertSame(0, $db->transStartCalls);
        $this->assertSame(0, $db->transCompleteCalls);
    }

    /**
     * @dataProvider duplicateGuardMethodProvider
     */
    public function testDuplicateGuardMethodsReturnFalseForDuplicates(
        string $method,
        array $args,
        array $expectedCalls
    ): void {
        [$model, $db] = $this->makeModel([
            'num_rows' => 2,
        ]);

        $result = $model->{$method}(...$args);

        $this->assertFalse($result);
        $this->assertCallSequence($db, $expectedCalls);
        $this->assertSame(0, $db->insertCalls);
        $this->assertSame(0, $db->transStartCalls);
    }

    /**
     * @dataProvider duplicateGuardMethodProvider
     */
    public function testDuplicateGuardMethodsReturnNullWhenInsertFails(
        string $method,
        array $args
    ): void {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => false,
        ]);

        $result = $model->{$method}(...$args);

        $this->assertNull($result);
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame(0, $db->transStartCalls);
        $this->assertSame(0, $db->transCompleteCalls);
    }

    /**
     * @dataProvider duplicateGuardMethodProvider
     */
    public function testDuplicateGuardMethodsPropagateDatabaseExceptions(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'throw_on' => 'insert',
            'throw_message' => 'Database exception',
            'num_rows' => 0,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Database exception');

        $model->{$method}(...$args);
    }

    /**
     * @dataProvider duplicateGuardMethodProvider
     */
    public function testDuplicateGuardMethodsFailWhenQueryBuilderGetReturnsFalse(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'get_return' => false,
        ]);

        $this->expectException(Error::class);

        $model->{$method}(...$args);
    }

    public function testAddsectionAndAddclassAllowEmptyScalarPayloads(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => true,
            'insert_id' => 601,
        ]);

        $this->assertSame(601, $model->addsection(4, ''));
        $this->assertSame(1, $db->insertCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => true,
            'insert_id' => 602,
        ]);

        $this->assertSame(602, $model->addclass(4, ''));
        $this->assertSame(1, $db->insertCalls);
    }

    public function testSdkAndTransactionalMethodsRaiseOnEmptyPayload(): void
    {
        [$model] = $this->makeModel();
        $this->expectPayloadAccessFailure(static fn () => $model->addsectionSdk(2, []));

        [$model] = $this->makeModel();
        $this->expectPayloadAccessFailure(static fn () => $model->addclassSdk(2, []));

        [$model] = $this->makeModel();
        $this->expectPayloadAccessFailure(static fn () => $model->addbatch(2, []));

        [$model] = $this->makeModel();
        $this->expectPayloadAccessFailure(static fn () => $model->addsubjects(2, []));

        [$model] = $this->makeModel();
        $this->expectPayloadAccessFailure(static fn () => $model->addholiday([]));
    }

    public function testSdkAndTransactionalMethodsRaiseOnInvalidPayloadType(): void
    {
        [$model] = $this->makeModel();
        $this->expectThrowable(fn () => $model->addsectionSdk(2, 'invalid'));

        [$model] = $this->makeModel();
        $this->expectThrowable(fn () => $model->addclassSdk(2, 'invalid'));

        [$model] = $this->makeModel();
        $this->expectThrowable(fn () => $model->addbatch(2, 'invalid'));

        [$model] = $this->makeModel();
        $this->expectThrowable(fn () => $model->addsubjects(2, 'invalid'));

        [$model] = $this->makeModel();
        $this->expectThrowable(fn () => $model->addholiday('invalid'));
    }

    public function testAddbatchHandlesSuccessDuplicateInsertFailureRollbackAndException(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => true,
            'insert_id' => 701,
            'trans_status' => true,
        ]);
        $payload = ['batch_name' => 'Morning', 'academic_year' => 2025];

        $this->assertSame(701, $model->addbatch(8, $payload));
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(1, $db->transStatusCalls);
        $this->assertSame(1, $db->transCommitCalls);
        $this->assertSame(0, $db->transRollbackCalls);
        $this->assertSame(0, $db->transCompleteCalls);
        $this->assertSame(0, $db->affectedRowsCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
        ]);
        $this->assertFalse($model->addbatch(8, $payload));
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(0, $db->insertCalls);
        $this->assertSame(0, $db->transCommitCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => false,
        ]);
        $this->assertNull($model->addbatch(8, $payload));
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(0, $db->transStatusCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => true,
            'trans_status' => false,
        ]);
        $this->assertFalse($model->addbatch(8, $payload));
        $this->assertSame(1, $db->transRollbackCalls);
        $this->assertSame(0, $db->transCommitCalls);

        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'batch db failed',
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('batch db failed');
        $model->addbatch(8, $payload);
    }

    public function testAddsubjectsHandlesSuccessDuplicateInsertFailureRollbackAndException(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => true,
            'insert_id' => 801,
            'trans_status' => true,
        ]);
        $payload = ['name' => 'Science', 'type' => 'theory'];

        $this->assertSame(801, $model->addsubjects(9, $payload));
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(1, $db->transStatusCalls);
        $this->assertSame(1, $db->transCommitCalls);
        $this->assertSame(0, $db->transRollbackCalls);
        $this->assertSame(0, $db->transCompleteCalls);
        $this->assertSame(0, $db->affectedRowsCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
        ]);
        $this->assertFalse($model->addsubjects(9, $payload));
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(0, $db->insertCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => false,
        ]);
        $this->assertNull($model->addsubjects(9, $payload));
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(0, $db->transStatusCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => true,
            'trans_status' => false,
        ]);
        $this->assertFalse($model->addsubjects(9, $payload));
        $this->assertSame(1, $db->transRollbackCalls);
        $this->assertSame(0, $db->transCommitCalls);

        [$model] = $this->makeModel([
            'throw_on' => 'insert',
            'throw_message' => 'subject insert failed',
            'num_rows' => 0,
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('subject insert failed');
        $model->addsubjects(9, $payload);
    }

    public function testAddholidayHandlesInsertSuccessDuplicateFailureAndException(): void
    {
        $payload = [
            'session' => 2025,
            'created_by' => 2,
            'start_date' => '2025-01-01',
            'end_date' => '2025-01-02',
        ];

        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => true,
            'insert_id' => 901,
        ]);
        $this->assertSame(901, $model->addholiday($payload));
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame(0, $db->transStartCalls);
        $this->assertSame(0, $db->affectedRowsCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
        ]);
        $this->assertFalse($model->addholiday($payload));
        $this->assertSame(0, $db->insertCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'insert_return' => false,
        ]);
        $this->assertSame(101, $model->addholiday($payload));
        $this->assertSame(1, $db->insertCalls);

        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'holiday db failed',
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('holiday db failed');
        $model->addholiday($payload);
    }

    public static function duplicateGuardMethodProvider(): array
    {
        return [
            'addsection' => [
                'addsection',
                [3, 'A'],
                [
                    ['select', ['id']],
                    ['from', ['sections']],
                    ['where', ['sections.fk_branchID', 3]],
                    ['where', ['sections.section', 'A']],
                    ['get', []],
                ],
                'sections',
                ['fk_branchID' => 3, 'section' => 'A'],
            ],
            'addsectionSdk' => [
                'addsectionSdk',
                [3, ['section' => 'B', 'is_active' => 'yes']],
                [
                    ['select', ['id']],
                    ['from', ['sections']],
                    ['where', ['sections.fk_branchID', 3]],
                    ['where', ['sections.section', 'B']],
                    ['get', []],
                ],
                'sections',
                ['section' => 'B', 'is_active' => 'yes'],
            ],
            'addclass' => [
                'addclass',
                [4, 'X'],
                [
                    ['select', ['id']],
                    ['from', ['classes']],
                    ['where', ['classes.fk_branchID', 4]],
                    ['where', ['classes.class', 'X']],
                    ['get', []],
                ],
                'classes',
                ['fk_branchID' => 4, 'class' => 'X', 'is_active' => 'yes'],
            ],
            'addclassSdk' => [
                'addclassSdk',
                [4, ['class' => 'XI', 'is_active' => 'yes']],
                [
                    ['select', ['id']],
                    ['from', ['classes']],
                    ['where', ['classes.fk_branchID', 4]],
                    ['where', ['classes.class', 'XI']],
                    ['get', []],
                ],
                'classes',
                ['class' => 'XI', 'is_active' => 'yes'],
            ],
            'assign_class_subjects' => [
                'assign_class_subjects',
                [5, 10, 12],
                [
                    ['select', ['id']],
                    ['from', ['class_subjects']],
                    ['where', ['branchID', 5]],
                    ['where', ['class_id', 10]],
                    ['where', ['subject_id', 12]],
                    ['get', []],
                ],
                'class_subjects',
                ['branchID' => 5, 'class_id' => 10, 'subject_id' => 12],
            ],
        ];
    }

    private function makeModel(array $dbConfig = []): array
    {
        $loader = new AcademyInsertFakeLoader();
        $db = new AcademyInsertQueryBuilderDouble($dbConfig);
        $GLOBALS['ci_model_services']['load'] = $loader;
        $GLOBALS['ci_model_db_factory'] = static fn () => $db;

        $model = new AcademyModel();

        return [$model, $db, $loader];
    }

    private function assertCallSequence(AcademyInsertQueryBuilderDouble $db, array $expectedCalls): void
    {
        $actualCalls = $db->calls;
        $this->assertGreaterThanOrEqual(count($expectedCalls), count($actualCalls));

        foreach ($expectedCalls as $index => [$method, $args]) {
            $this->assertSame($method, $actualCalls[$index]['method']);
            $this->assertSame($args, $actualCalls[$index]['args']);
        }
    }

    private function expectPayloadAccessFailure(callable $callback): void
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

    private function expectThrowable(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected throwable was not raised.');
        } catch (Throwable $throwable) {
            $this->assertInstanceOf(Throwable::class, $throwable);
        }
    }
}
