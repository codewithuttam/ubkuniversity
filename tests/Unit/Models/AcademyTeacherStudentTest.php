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

final class AcademyTeacherStudentFakeLoader
{
    public int $databaseCalls = 0;

    public function database(string $name = '', bool $return = false)
    {
        $this->databaseCalls++;
        $factory = $GLOBALS['ci_model_db_factory'] ?? null;
        $db = is_callable($factory) ? $factory($name, $return) : new AcademyTeacherStudentQueryBuilderDouble();
        $GLOBALS['ci_model_services']['db'] = $db;

        return $db;
    }
}

final class AcademyTeacherStudentResultDouble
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

final class AcademyTeacherStudentQueryBuilderDouble
{
    public array $calls = [];

    public function __construct(private array $config = [])
    {
    }

    public function distinct()
    {
        return $this->record(__FUNCTION__, func_get_args());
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

    public function where_not_in($key, array $values)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function join($table, $condition, $type = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function group_by($field)
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function order_by($field, $direction = '')
    {
        return $this->record(__FUNCTION__, func_get_args());
    }

    public function limit($value, $offset = null)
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

        return new AcademyTeacherStudentResultDouble(
            (int) ($this->config['num_rows'] ?? 0),
            array_key_exists('result_array', $this->config) ? $this->config['result_array'] : [],
            array_key_exists('row_array', $this->config) ? $this->config['row_array'] : []
        );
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

final class AcademyTeacherStudentTest extends TestCase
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
        $loader = new AcademyTeacherStudentFakeLoader();
        $db = new AcademyTeacherStudentQueryBuilderDouble();
        $GLOBALS['ci_model_services']['load'] = $loader;
        $GLOBALS['ci_model_db_factory'] = static fn () => $db;

        $model = new AcademyModel();

        $this->assertInstanceOf(AcademyModel::class, $model);
        $this->assertSame(1, $loader->databaseCalls);
        $this->assertSame($db, $model->db);
    }

    /**
     * @dataProvider resultArrayMethodProvider
     */
    public function testResultArrayMethodsReturnDataFound(
        string $method,
        array $args,
        array $dbConfig,
        $expected
    ): void {
        [$model, $db] = $this->makeModel($dbConfig);

        $result = $model->{$method}(...$args);

        $this->assertSame($expected, $result);
        $this->assertContains('get', array_column($db->calls, 'method'));
    }

    /**
     * @dataProvider resultArrayMethodProvider
     */
    public function testResultArrayMethodsReturnFalseWhenNoDataFound(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);

        $this->assertFalse($model->{$method}(...$args));
    }

    /**
     * @dataProvider resultArrayMethodProvider
     */
    public function testResultArrayMethodsReturnNullDataWhenQueryReturnsNull(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'num_rows' => 1,
            'result_array' => null,
        ]);

        $this->assertNull($model->{$method}(...$args));
    }

    /**
     * @dataProvider invalidResultArrayMethodProvider
     */
    public function testResultArrayMethodsHandleInvalidIds(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);

        $this->assertFalse($model->{$method}(...$args));
    }

    /**
     * @dataProvider resultArrayMethodProvider
     */
    public function testResultArrayMethodsPropagateDatabaseExceptions(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'Database exception',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Database exception');

        $model->{$method}(...$args);
    }

    /**
     * @dataProvider rowArrayMethodProvider
     */
    public function testRowArrayMethodsReturnDataFound(
        string $method,
        array $args,
        array $dbConfig,
        $expected
    ): void {
        [$model, $db] = $this->makeModel($dbConfig);

        $result = $model->{$method}(...$args);

        $this->assertSame($expected, $result);
        $this->assertContains('get', array_column($db->calls, 'method'));
    }

    /**
     * @dataProvider rowArrayMethodProvider
     */
    public function testRowArrayMethodsReturnFalseWhenNoDataFound(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);

        $this->assertFalse($model->{$method}(...$args));
    }

    /**
     * @dataProvider rowArrayMethodProvider
     */
    public function testRowArrayMethodsReturnNullDataWhenQueryReturnsNull(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'num_rows' => 1,
            'row_array' => null,
        ]);

        $this->assertNull($model->{$method}(...$args));
    }

    /**
     * @dataProvider invalidRowArrayMethodProvider
     */
    public function testRowArrayMethodsHandleInvalidIds(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'num_rows' => 0,
        ]);

        $this->assertFalse($model->{$method}(...$args));
    }

    /**
     * @dataProvider rowArrayMethodProvider
     */
    public function testRowArrayMethodsPropagateDatabaseExceptions(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'Database exception',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Database exception');

        $model->{$method}(...$args);
    }

    public function testAssignedSubjectLookupSkipsWhereNotInWhenSubjectIdsAreNotArray(): void
    {
        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
            'result_array' => [
                ['value' => 10, 'label' => 'Math'],
            ],
        ]);

        $result = $model->getstudentClasssubjectByStudentIdGetAssignedSubject(1, 2, 'invalid', 2025);

        $this->assertSame([
            ['value' => 10, 'label' => 'Math'],
        ], $result);
        $this->assertNotContains('where_not_in', array_column($db->calls, 'method'));
    }

    public static function resultArrayMethodProvider(): array
    {
        return [
            'getteacher' => [
                'getteacher',
                [3],
                [
                    'num_rows' => 1,
                    'result_array' => [
                        ['value' => 7, 'label' => 'John Doe'],
                    ],
                ],
                [
                    ['value' => 7, 'label' => 'John Doe'],
                ],
            ],
            'getteacherID' => [
                'getteacherID',
                [7, 3],
                [
                    'num_rows' => 1,
                    'result_array' => [
                        ['id' => 7],
                    ],
                ],
                [
                    ['id' => 7],
                ],
            ],
            'getteacherClass' => [
                'getteacherClass',
                [7],
                [
                    'num_rows' => 1,
                    'result_array' => [
                        ['value' => 11, 'label' => 'X'],
                    ],
                ],
                [
                    ['value' => 11, 'label' => 'X'],
                ],
            ],
            'getteacherClasssubject' => [
                'getteacherClasssubject',
                [7, 11],
                [
                    'num_rows' => 1,
                    'result_array' => [
                        ['value' => 5, 'label' => 'Science'],
                    ],
                ],
                [
                    ['value' => 5, 'label' => 'Science'],
                ],
            ],
            'getTeacherDetailsbyClassID' => [
                'getTeacherDetailsbyClassID',
                [3, 11, 2],
                [
                    'num_rows' => 1,
                    'result_array' => [
                        ['id' => 7, 'teacher_name' => 'John Doe'],
                    ],
                ],
                [
                    ['id' => 7, 'teacher_name' => 'John Doe'],
                ],
            ],
            'getTeacherDetailssubjectbyClassID' => [
                'getTeacherDetailssubjectbyClassID',
                [3, 7, 11, 2],
                [
                    'num_rows' => 1,
                    'result_array' => [
                        ['id' => 1, 'subject_id' => 5, 'subject' => 'Science', 'code' => 'SCI'],
                    ],
                ],
                [
                    ['id' => 1, 'subject_id' => 5, 'subject' => 'Science', 'code' => 'SCI'],
                ],
            ],
            'getstudentClasssubjectByStudentId' => [
                'getstudentClasssubjectByStudentId',
                [3, 101, 2025],
                [
                    'num_rows' => 1,
                    'result_array' => [
                        ['value' => 5, 'label' => 'Science'],
                    ],
                ],
                [
                    ['value' => 5, 'label' => 'Science'],
                ],
            ],
            'getstudentClasssubjectByStudentIdGetAssignedSubject' => [
                'getstudentClasssubjectByStudentIdGetAssignedSubject',
                [3, 101, [5, 6], 2025],
                [
                    'num_rows' => 1,
                    'result_array' => [
                        ['value' => 7, 'label' => 'Math'],
                    ],
                ],
                [
                    ['value' => 7, 'label' => 'Math'],
                ],
            ],
        ];
    }

    public static function invalidResultArrayMethodProvider(): array
    {
        return [
            ['getteacher', [0]],
            ['getteacherID', ['', 0]],
            ['getteacherClass', ['']],
            ['getteacherClasssubject', [0, 0]],
            ['getTeacherDetailsbyClassID', [0, 0, 0]],
            ['getTeacherDetailssubjectbyClassID', [0, 0, 0, 0]],
            ['getstudentClasssubjectByStudentId', [0, 0, 0]],
            ['getstudentClasssubjectByStudentIdGetAssignedSubject', [0, 0, [], 0]],
        ];
    }

    public static function rowArrayMethodProvider(): array
    {
        return [
            'getlastclassofStudent' => [
                'getlastclassofStudent',
                [101],
                [
                    'num_rows' => 1,
                    'row_array' => [
                        'last_class' => 'X',
                        'student_name' => 'Alex Doe',
                    ],
                ],
                [
                    'last_class' => 'X',
                    'student_name' => 'Alex Doe',
                ],
            ],
            'getfirstclassofStudent' => [
                'getfirstclassofStudent',
                [101],
                [
                    'num_rows' => 1,
                    'row_array' => [
                        'first_class' => 'I',
                    ],
                ],
                [
                    'first_class' => 'I',
                ],
            ],
            'getlastpaidmonthofStudent' => [
                'getlastpaidmonthofStudent',
                [101, 3],
                [
                    'num_rows' => 1,
                    'row_array' => [
                        'fee_collect_for' => '2025-03',
                    ],
                ],
                [
                    'fee_collect_for' => '2025-03',
                ],
            ],
            'getschoolconsetionofStudent' => [
                'getschoolconsetionofStudent',
                [101, 3],
                [
                    'num_rows' => 1,
                    'row_array' => [
                        'discount' => '500',
                    ],
                ],
                [
                    'discount' => '500',
                ],
            ],
        ];
    }

    public static function invalidRowArrayMethodProvider(): array
    {
        return [
            ['getlastclassofStudent', [0]],
            ['getfirstclassofStudent', ['']],
            ['getlastpaidmonthofStudent', [0, 0]],
            ['getschoolconsetionofStudent', ['', 0]],
        ];
    }

    private function makeModel(array $dbConfig = []): array
    {
        $loader = new AcademyTeacherStudentFakeLoader();
        $db = new AcademyTeacherStudentQueryBuilderDouble($dbConfig);
        $GLOBALS['ci_model_services']['load'] = $loader;
        $GLOBALS['ci_model_db_factory'] = static fn () => $db;

        $model = new AcademyModel();

        return [$model, $db, $loader];
    }
}
