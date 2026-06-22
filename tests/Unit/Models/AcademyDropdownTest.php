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

final class AcademyDropdownFakeLoader
{
    public int $databaseCalls = 0;

    public function database(string $name = '', bool $return = false)
    {
        $this->databaseCalls++;
        $factory = $GLOBALS['ci_model_db_factory'] ?? null;
        $db = is_callable($factory) ? $factory($name, $return) : new AcademyDropdownQueryBuilderDouble();
        $GLOBALS['ci_model_services']['db'] = $db;

        return $db;
    }
}

final class AcademyDropdownResultDouble
{
    public int $numRowsCalls = 0;
    public int $resultArrayCalls = 0;
    public int $resultCalls = 0;

    public function __construct(
        private int $numRows = 0,
        private $resultArray = [],
        private array $result = []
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

    public function result(): array
    {
        $this->resultCalls++;
        return $this->result;
    }
}

final class AcademyDropdownQueryBuilderDouble
{
    public array $calls = [];
    private ?AcademyDropdownResultDouble $lastResult = null;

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

        $getReturn = $this->config['get_return'] ?? null;
        if ($getReturn === false) {
            return false;
        }

        $result = $getReturn instanceof AcademyDropdownResultDouble
            ? $getReturn
            : new AcademyDropdownResultDouble(
                (int) ($this->config['num_rows'] ?? 0),
                array_key_exists('result_array', $this->config) ? $this->config['result_array'] : [],
                array_key_exists('result', $this->config) ? (array) $this->config['result'] : []
            );

        $this->lastResult = $result;

        return $result;
    }

    public function getLastResult(): ?AcademyDropdownResultDouble
    {
        return $this->lastResult;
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

final class AcademyDropdownTest extends TestCase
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
        $loader = new AcademyDropdownFakeLoader();
        $db = new AcademyDropdownQueryBuilderDouble();
        $GLOBALS['ci_model_services']['load'] = $loader;
        $GLOBALS['ci_model_db_factory'] = static fn () => $db;

        $model = new AcademyModel();

        $this->assertInstanceOf(AcademyModel::class, $model);
        $this->assertSame(1, $loader->databaseCalls);
        $this->assertSame($db, $model->db);
    }

    /**
     * @dataProvider dropdownMethodProvider
     */
    public function testMethodsReturnDataSuccessfully(
        string $method,
        array $args,
        array $expectedCalls,
        array $data
    ): void {
        [$model, $db] = $this->makeModel([
            'num_rows' => 2,
            'result_array' => $data,
        ]);

        $result = $model->{$method}(...$args);

        $this->assertSame($data, $result);
        $this->assertCallSequence($db, $expectedCalls);
        $this->assertContains('get', array_column($db->calls, 'method'));
        $this->assertNotNull($db->getLastResult());
        $this->assertSame(1, $db->getLastResult()->resultArrayCalls);
    }

    /**
     * @dataProvider dropdownMethodProvider
     */
    public function testMethodsHandleEmptyResultArray(
        string $method,
        array $args,
        array $expectedCalls
    ): void {
        [$model, $db] = $this->makeModel([
            'num_rows' => 1,
            'result_array' => [],
            'result' => [],
        ]);

        $result = $model->{$method}(...$args);

        $this->assertSame([], $result);
        $this->assertCallSequence($db, $expectedCalls);
        $this->assertNotNull($db->getLastResult());
        $this->assertSame(0, $db->getLastResult()->resultCalls);
    }

    /**
     * @dataProvider dropdownMethodProvider
     */
    public function testMethodsHandleEmptyDataset(
        string $method,
        array $args,
        array $expectedCalls,
        array $data,
        bool $returnsDirectArray
    ): void {
        [$model, $db] = $this->makeModel([
            'num_rows' => 0,
            'result_array' => [],
        ]);

        $result = $model->{$method}(...$args);

        $this->assertSame($returnsDirectArray ? [] : false, $result);
        $this->assertCallSequence($db, $expectedCalls);
    }

    /**
     * @dataProvider dropdownMethodProvider
     */
    public function testMethodsPropagateNullResponse(
        string $method,
        array $args,
        array $expectedCalls,
        array $data,
        bool $returnsDirectArray
    ): void {
        [$model, $db] = $this->makeModel([
            'num_rows' => $returnsDirectArray ? 0 : 1,
            'result_array' => null,
        ]);

        $result = $model->{$method}(...$args);

        $this->assertNull($returnsDirectArray ? $result : $result);
        $this->assertCallSequence($db, $expectedCalls);
    }

    /**
     * @dataProvider dropdownMethodProvider
     */
    public function testMethodsThrowOnDatabaseException(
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
     * @dataProvider dropdownMethodProvider
     */
    public function testMethodsFailWhenQueryBuilderGetReturnsFalse(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'get_return' => false,
        ]);

        $this->expectException(Error::class);

        $model->{$method}(...$args);
    }

    public static function dropdownMethodProvider(): array
    {
        $sample = [['value' => 1, 'label' => 'One']];

        return [
            'fetchalldropdown' => [
                'fetchalldropdown',
                ['classes', 11],
                [
                    ['select', ['*']],
                    ['from', ['classes']],
                    ['where', ['fk_branchID', 11]],
                    ['order_by', ['id', 'ASC']],
                    ['get', []],
                ],
                $sample,
                false,
            ],
            'coursedropdown' => [
                'coursedropdown',
                [12],
                [
                    ['select', ['id as value,courses_name as label']],
                    ['from', ['courses']],
                    ['where', ['fk_branchID', 12]],
                    ['order_by', ['id', 'ASC']],
                    ['get', []],
                ],
                $sample,
                false,
            ],
            'classdropdownlist' => [
                'classdropdownlist',
                [13],
                [
                    ['select', ['id as value,class as label']],
                    ['from', ['classes']],
                    ['where', ['fk_branchID', 13]],
                    ['order_by', ['id', 'ASC']],
                    ['get', []],
                ],
                $sample,
                false,
            ],
            'categoryDropdown' => [
                'categoryDropdown',
                [14],
                [
                    ['select', ['*']],
                    ['from', ['categories']],
                    ['where', ['fk_branchID', 14]],
                    ['where', ['is_active', 'yes']],
                    ['order_by', ['id', 'ASC']],
                    ['get', []],
                ],
                [['id' => 1, 'category' => 'General']],
                true,
            ],
            'categoryDropdownNew' => [
                'categoryDropdownNew',
                [15],
                [
                    ['select', ['id as value, category as label']],
                    ['from', ['categories']],
                    ['where', ['fk_branchID', 15]],
                    ['where', ['is_active', 'yes']],
                    ['order_by', ['id', 'ASC']],
                    ['get', []],
                ],
                $sample,
                true,
            ],
            'fetchsubjectlist' => [
                'fetchsubjectlist',
                [16],
                [
                    ['select', ['*']],
                    ['from', ['class_subjects']],
                    ['join', ['subjects', 'subjects.student_id = class_subjects.id']],
                    ['where', ['student_session.fk_createdby', 16]],
                    ['get', []],
                ],
                [['id' => 8, 'name' => 'Math']],
                false,
            ],
            'sectionlist' => [
                'sectionlist',
                [17],
                [
                    ['select', ['*']],
                    ['from', ['sections']],
                    ['where', ['fk_branchID', 17]],
                    ['get', []],
                ],
                [['id' => 3, 'section' => 'A']],
                false,
            ],
            'getClass' => [
                'getClass',
                [18],
                [
                    ['select', ['id,class']],
                    ['from', ['classes']],
                    ['where', ['fk_branchID', 18]],
                    ['get', []],
                ],
                [['id' => 5, 'class' => 'X']],
                false,
            ],
            'getClassSubject' => [
                'getClassSubject',
                [19],
                [
                    ['select', ['subjects.id as subject_id,subjects.name as subject_name,subjects.is_practical,subjects.is_theory']],
                    ['from', ['class_subjects']],
                    ['where', ['class_subjects.class_id', 19]],
                    ['join', ['subjects', 'class_subjects.subject_id = subjects.id']],
                    ['get', []],
                ],
                [['subject_id' => 1, 'subject_name' => 'Science']],
                false,
            ],
            'classSubjectdropdown' => [
                'classSubjectdropdown',
                [20],
                [
                    ['select', ['subjects.id as value ,subjects.name as label']],
                    ['from', ['class_subjects']],
                    ['where', ['class_subjects.class_id', 20]],
                    ['join', ['subjects', 'class_subjects.subject_id = subjects.id']],
                    ['get', []],
                ],
                $sample,
                false,
            ],
            'getClassSubjectdropdown' => [
                'getClassSubjectdropdown',
                [21],
                [
                    ['select', ['subjects.id as value ,subjects.name as label']],
                    ['from', ['subjects']],
                    ['where', ['fk_branchID', 21]],
                    ['where', ['subjects.subject_type!=', 'extra_curricular_activities']],
                    ['get', []],
                ],
                $sample,
                false,
            ],
            'SubjectExtracurricular' => [
                'SubjectExtracurricular',
                [22],
                [
                    ['select', ['subjects.id as value ,subjects.name as label']],
                    ['from', ['subjects']],
                    ['where', ['subject_type', 'extra_curricular_activities']],
                    ['where', ['fk_branchID', 22]],
                    ['get', []],
                ],
                $sample,
                false,
            ],
            'sessionlist' => [
                'sessionlist',
                [23],
                [
                    ['select', ['academy_years.name']],
                    ['from', ['branch_session']],
                    ['join', ['academy_years', 'academy_years.id = branch_session.fk_academy_id']],
                    ['where', ['branch_session.fk_branch_id', 23]],
                    ['get', []],
                ],
                [['name' => '2025-2026']],
                false,
            ],
        ];
    }

    private function makeModel(array $dbConfig = []): array
    {
        $loader = new AcademyDropdownFakeLoader();
        $db = new AcademyDropdownQueryBuilderDouble($dbConfig);
        $GLOBALS['ci_model_services']['load'] = $loader;
        $GLOBALS['ci_model_db_factory'] = static fn () => $db;

        $model = new AcademyModel();

        return [$model, $db, $loader];
    }

    private function assertCallSequence(AcademyDropdownQueryBuilderDouble $db, array $expectedCalls): void
    {
        $actualCalls = $db->calls;
        $this->assertCount(count($expectedCalls), $actualCalls);

        foreach ($expectedCalls as $index => [$method, $args]) {
            $this->assertSame($method, $actualCalls[$index]['method']);
            $this->assertSame($args, $actualCalls[$index]['args']);
        }
    }
}
