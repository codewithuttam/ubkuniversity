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

final class AcademyUpdateDeleteFakeLoader
{
    public function database(string $name = '', bool $return = false)
    {
        $factory = $GLOBALS['ci_model_db_factory'] ?? null;
        $db = is_callable($factory) ? $factory($name, $return) : new AcademyUpdateDeleteQueryBuilderDouble();
        $GLOBALS['ci_model_services']['db'] = $db;

        return $db;
    }
}

final class AcademyUpdateDeleteResultDouble
{
    public int $numRowsCalls = 0;
    public int $resultArrayCalls = 0;

    public function __construct(private int $numRows = 0, private $resultArray = [])
    {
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
}

final class AcademyUpdateDeleteQueryBuilderDouble
{
    public array $calls = [];
    public int $insertCalls = 0;
    public int $deleteCalls = 0;
    public int $updateCalls = 0;
    public int $affectedRowsCalls = 0;
    public int $transStartCalls = 0;
    public int $transCompleteCalls = 0;
    public int $transStatusCalls = 0;
    public int $transCommitCalls = 0;
    public int $transRollbackCalls = 0;
    public array $insertedRows = [];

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

    public function group_by($field)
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
            return $entry instanceof AcademyUpdateDeleteResultDouble
                ? $entry
                : new AcademyUpdateDeleteResultDouble(
                    (int) ($entry['num_rows'] ?? 0),
                    $entry['result_array'] ?? []
                );
        }

        return new AcademyUpdateDeleteResultDouble(
            (int) ($this->config['num_rows'] ?? 0),
            array_key_exists('result_array', $this->config) ? $this->config['result_array'] : []
        );
    }

    public function delete(string $table)
    {
        $this->deleteCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);

        if (($this->config['throw_on'] ?? null) === 'delete') {
            throw new RuntimeException((string) ($this->config['throw_message'] ?? 'Delete exception'));
        }

        $sequence = $this->config['delete_sequence'] ?? null;
        if (is_array($sequence) && $sequence !== []) {
            return (bool) array_shift($this->config['delete_sequence']);
        }

        return (bool) ($this->config['delete_return'] ?? true);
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

    public function update(string $table, array $data = [])
    {
        $this->updateCalls++;
        $this->record(__FUNCTION__, func_get_args(), false);

        if (($this->config['throw_on'] ?? null) === 'update') {
            throw new RuntimeException((string) ($this->config['throw_message'] ?? 'Update exception'));
        }

        return (bool) ($this->config['update_return'] ?? true);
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

final class AcademyUpdateDeleteTest extends TestCase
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

    public function testDeleteclassDeletesRelatedRowsAndClassSuccessfully(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
            'delete_sequence' => [true, true],
        ]);

        $this->assertTrue($model->deleteclass(9));
        $this->assertSame(2, $db->deleteCalls);
        $this->assertSame(0, $db->updateCalls);
        $this->assertSame(0, $db->affectedRowsCalls);
        $this->assertContains(['method' => 'where', 'args' => ['class_id', 9]], $db->calls);
        $this->assertContains(['method' => 'where', 'args' => ['id', 9]], $db->calls);
    }

    /**
     * @dataProvider idProvider
     */
    public function testDeleteclassReturnsFalseWhenRecordIsMissing($id): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
        ]);

        $this->assertFalse($model->deleteclass($id));
        $this->assertSame(0, $db->deleteCalls);
        $this->assertSame(0, $db->updateCalls);
        $this->assertSame(0, $db->affectedRowsCalls);
    }

    public function testDeleteclassPropagatesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'delete',
            'throw_message' => 'delete failed',
            'num_rows' => 1,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('delete failed');
        $model->deleteclass(4);
    }

    public function testUpdateclassSectionDeletesAndReinsertsRows(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
            'insert_id' => 222,
        ]);

        $payload = [
            ['class_id' => 3, 'section_id' => 1],
            ['class_id' => 3, 'section_id' => 2],
        ];

        $this->assertSame(222, $model->updateclassSection($payload, 3));
        $this->assertSame(1, $db->deleteCalls);
        $this->assertSame(2, $db->insertCalls);
        $this->assertSame(0, $db->updateCalls);
        $this->assertSame(0, $db->affectedRowsCalls);
    }

    public function testUpdateclassSectionReturnsTrueWhenNothingExistsAndHandlesEmptyPayload(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertTrue($model->updateclassSection([], 3));
        $this->assertSame(0, $db->deleteCalls);
        $this->assertSame(0, $db->insertCalls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
            'insert_id' => 333,
        ]);
        $this->assertSame(333, $model->updateclassSection([], 3));
        $this->assertSame(1, $db->deleteCalls);
        $this->assertSame(0, $db->insertCalls);
    }

    public function testUpdateclassSectionPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'insert',
            'throw_message' => 'section update failed',
            'num_rows' => 1,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('section update failed');
        $model->updateclassSection([['class_id' => 1, 'section_id' => 2]], 1);
    }

    public function testUpdateclassSectionSdkHandlesExistingAndNewClassPaths(): void
    {
        $payload = [
            'id' => 5,
            'class_name' => 'XI',
            'section_ids' => [2, 3],
        ];

        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
        ]);
        $this->assertTrue($model->updateclassSectionSdk($payload, 8));
        $this->assertSame(1, $db->deleteCalls);
        $this->assertSame(2, $db->insertCalls);
        $this->assertContains(['method' => 'delete', 'args' => ['class_sections']], $db->calls);

        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertTrue($model->updateclassSectionSdk($payload, 8));
        $this->assertSame(0, $db->deleteCalls);
        $this->assertSame(3, $db->insertCalls);
        $this->assertContains(['method' => 'insert', 'args' => ['classes', [
            'id' => 5,
            'fk_branchID' => 8,
            'class' => 'XI',
            'is_active' => 'yes',
        ]]], $db->calls);
    }

    public function testUpdateclassSectionSdkHandlesEmptySectionsAndInvalidPayload(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertTrue($model->updateclassSectionSdk([
            'id' => 5,
            'class_name' => 'XI',
            'section_ids' => [],
        ], 8));
        $this->assertSame(1, $db->insertCalls);
        $this->assertSame(0, $db->deleteCalls);
        $this->assertSame(0, $db->updateCalls);
        $this->assertSame(0, $db->affectedRowsCalls);

        [$model] = $this->makeModel();
        $this->expectPayloadFailure(static fn () => $model->updateclassSectionSdk([], 8));
    }

    public function testUpdateclassSectionSdkPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'sdk get failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('sdk get failed');
        $model->updateclassSectionSdk([
            'id' => 5,
            'class_name' => 'XI',
            'section_ids' => [2],
        ], 8);
    }

    public function testEditSubjectsbyClassReturnsRowsFalseAndNullResponse(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 2,
            'result_array' => [
                ['id' => 1, 'subject_id' => 4],
                ['id' => 2, 'subject_id' => 5],
            ],
        ]);

        $this->assertSame([
            ['id' => 1, 'subject_id' => 4],
            ['id' => 2, 'subject_id' => 5],
        ], $model->editSubjectsbyClass(2, 7));
        $this->assertContains(['method' => 'group_by', 'args' => [[
            'class_subjects.id',
            'class_subjects.subject_id',
        ]]], $db->calls);

        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertFalse($model->editSubjectsbyClass(2, 0));

        [$model] = $this->makeModel([
            'num_rows' => 1,
            'result_array' => null,
        ]);
        $this->assertNull($model->editSubjectsbyClass(2, 7));
    }

    public function testEditSubjectsbyClassPropagatesErrors(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'edit subjects failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('edit subjects failed');
        $model->editSubjectsbyClass(2, 7);
    }

    public function testRemoveAssignStudentSubjectReturnsSubjectIdsFalseAndInvalidResponse(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 2,
            'result_array' => [
                ['subject_id' => 4],
                ['subject_id' => 9],
            ],
        ]);
        $this->assertSame([4, 9], $model->removeAssignStudentSubject(1, 2, 2025));
        $this->assertSame(0, $db->deleteCalls);

        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);
        $this->assertFalse($model->removeAssignStudentSubject(1, '', 2025));

        [$model] = $this->makeModel([
            'num_rows' => 1,
            'result_array' => null,
        ]);
        $this->expectException(TypeError::class);
        $model->removeAssignStudentSubject(1, 2, 2025);
    }

    public function testRemoveAssignStudentSubjectPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'remove assign failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('remove assign failed');
        $model->removeAssignStudentSubject(1, 2, 2025);
    }

    public function testUpdateAssignSubjectCommitsRollsBackAndHandlesDeleteFailure(): void
    {
        [$model, $db] = $this->makeModel([
            'delete_return' => true,
            'trans_status' => true,
        ]);
        $this->assertTrue($model->updateAssignSubject(5, 8, [1, 2]));
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(1, $db->deleteCalls);
        $this->assertSame(2, $db->insertCalls);
        $this->assertSame(1, $db->transCommitCalls);
        $this->assertSame(0, $db->transRollbackCalls);
        $this->assertSame(0, $db->updateCalls);
        $this->assertSame(0, $db->affectedRowsCalls);

        [$model, $db] = $this->makeModel([
            'delete_return' => true,
            'trans_status' => false,
        ]);
        $this->assertFalse($model->updateAssignSubject(5, 8, [1]));
        $this->assertSame(1, $db->transRollbackCalls);
        $this->assertSame(0, $db->transCommitCalls);

        [$model, $db] = $this->makeModel([
            'delete_return' => false,
        ]);
        $this->assertNull($model->updateAssignSubject(5, 8, [1]));
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(0, $db->insertCalls);
        $this->assertSame(0, $db->transCommitCalls);
    }

    public function testUpdateAssignSubjectHandlesEmptyAndInvalidPayloads(): void
    {
        [$model, $db] = $this->makeModel([
            'delete_return' => true,
            'trans_status' => true,
        ]);
        $this->assertTrue($model->updateAssignSubject(5, '', []));
        $this->assertSame(0, $db->insertCalls);

        [$model] = $this->makeModel([
            'delete_return' => true,
        ]);
        $this->expectPayloadFailure(static fn () => $model->updateAssignSubject(5, 8, null));
    }

    public function testUpdateAssignSubjectPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'delete',
            'throw_message' => 'assign update failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('assign update failed');
        $model->updateAssignSubject(5, 8, [1]);
    }

    public function testDeleteassignedSubjectHandlesDeleteSuccessAndRollback(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1],
                ['num_rows' => 0],
            ],
            'trans_status' => true,
        ]);

        $this->assertTrue($model->deleteassignedSubject([11, 12], 2025, 3, 1, 9));
        $this->assertSame(1, $db->deleteCalls);
        $this->assertSame(1, $db->transStartCalls);
        $this->assertSame(1, $db->transCommitCalls);
        $this->assertSame(0, $db->transRollbackCalls);
        $this->assertSame(0, $db->updateCalls);
        $this->assertSame(0, $db->affectedRowsCalls);

        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1],
            ],
            'trans_status' => false,
        ]);
        $this->assertFalse($model->deleteassignedSubject([11], 2025, 3, 1, 9));
        $this->assertSame(1, $db->transRollbackCalls);
        $this->assertSame(0, $db->transCommitCalls);
    }

    public function testDeleteassignedSubjectHandlesEmptyAndInvalidPayloads(): void
    {
        [$model, $db] = $this->makeModel([
            'trans_status' => true,
        ]);
        $this->assertTrue($model->deleteassignedSubject([], 2025, 3, 1, 9));
        $this->assertSame(0, $db->deleteCalls);
        $this->assertSame(1, $db->transCommitCalls);

        [$model] = $this->makeModel();
        $this->expectPayloadFailure(static fn () => $model->deleteassignedSubject(null, 2025, 3, 1, 9));
    }

    public function testDeleteassignedSubjectPropagatesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'assigned subject delete failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('assigned subject delete failed');
        $model->deleteassignedSubject([11], 2025, 3, 1, 9);
    }

    public static function idProvider(): array
    {
        return [
            [''],
            [null],
            [0],
        ];
    }

    private function makeModel(array $dbConfig = []): array
    {
        $loader = new AcademyUpdateDeleteFakeLoader();
        $db = new AcademyUpdateDeleteQueryBuilderDouble($dbConfig);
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
