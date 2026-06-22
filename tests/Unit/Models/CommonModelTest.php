<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/CommonModelDbFactory.php';
require_once APPPATH . 'models/CommonModel.php';

final class CommonModelTest extends BaseModelTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['common_model_ci_instance']);
        parent::tearDown();
    }

    public function testConstructLoadsDefaultAndMasterConnections(): void
    {
        [$model, $harness] = $this->makeModel();

        $this->assertInstanceOf(CommonModel::class, $model);
        $this->assertSame($harness->defaultDb, $model->db);
        $this->assertSame(2, $harness->loader->databaseCalls);
        $this->assertSame(1, $model->index());
    }

    public function testCrudInsertUpdateAndDeleteMethodsReturnExpectedValues(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'insert_id_sequence' => [99, 11],
                'affected_rows_sequence' => [2, 1],
                'insert_return_sequence' => [true, false, true, true],
                'update_return_sequence' => [true, false, true, true, false],
                'delete_return_sequence' => [true, false],
            ],
        ]);

        $this->assertSame(99, $model->data_insert('students', ['name' => 'A']));
        $this->assertSame(2, $model->data_update('students', ['name' => 'B'], ['id' => 1]));
        $this->assertTrue($model->data_remove('students', ['id' => 1]));
        $this->assertTrue($model->user_data_insert('users', ['email' => 'a@b.c']));
        $this->assertSame(1, $model->delete_item('students', 'id', 2));
        $this->assertSame(11, $model->data_insert('students', ['name' => 'C']));
    }

    public function testCrudMethodsPropagateDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'insert', 'throw_message' => 'insert failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('insert failed');
        $model->data_insert('students', ['name' => 'A']);
    }

    public function testDataUpdateInsertCoversUpdateAndInsertBranches(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertTrue($model->data_update_insert('settings', ['name' => 'A'], ['id' => 1]));
        $this->assertSame('update', $harness->defaultDb->calls[2]['method']);
        $this->assertTrue($model->data_update_insert('settings', ['name' => 'A'], ['id' => 2]));
        $this->assertSame('insert', $harness->defaultDb->calls[5]['method']);
    }

    public function testUpdateAttendanceReturnsBooleanFromUpdateCall(): void
    {
        [$modelTrue] = $this->makeModel([
            'default' => ['update_return' => true],
        ]);
        $this->assertTrue($modelTrue->update_attendance([
            'student_session_id' => 10,
            'date' => '2026-04-01',
            'outtime' => '15:00',
        ]));

        [$modelFalse] = $this->makeModel([
            'default' => ['update_return' => false],
        ]);
        $this->assertFalse($modelFalse->update_attendance([
            'student_session_id' => 10,
            'date' => '2026-04-01',
            'outtime' => '15:00',
        ]));
    }

    public function testInsertAttendanceHandlesDuplicateAndInsertPaths(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $payload = ['student_session_id' => 10, 'date' => '2026-04-01'];
        $this->assertTrue($model->insert_attendance($payload));
        $this->assertTrue($model->insert_attendance($payload));
        $this->assertSame(1, count($harness->defaultDb->insertedRows));
    }

    public function testDataRemoveWhereInReturnsTrueOrFalse(): void
    {
        [$trueModel] = $this->makeModel([
            'default' => ['delete_return' => true],
        ]);
        $this->assertTrue($trueModel->data_remove_where_in('students', 'id', [1, 2]));

        [$falseModel] = $this->makeModel([
            'default' => ['delete_return' => false],
        ]);
        $this->assertFalse($falseModel->data_remove_where_in('students', 'id', [1, 2]));
    }

    /**
     * @dataProvider simpleResultArrayMethodsProvider
     */
    public function testSimpleResultArrayMethodsReturnConfiguredDatasets(string $method, array $args): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['result_array' => [['id' => 1, 'name' => 'Row']]],
                    ['result_array' => []],
                    ['result_array' => null],
                ],
            ],
        ]);

        $this->assertSame([['id' => 1, 'name' => 'Row']], $model->{$method}(...$args));
        $this->assertSame([], $model->{$method}(...$args));
        $this->assertNull($model->{$method}(...$args));
    }

    public static function simpleResultArrayMethodsProvider(): array
    {
        return [
            'fetch_by_where' => ['fetch_by_where', ['students', 'id', 1]],
            'fetch_all_table_new' => ['fetch_all_table_new', ['students', ['is_active' => 1]]],
            'fetch_all' => ['fetch_all', ['students']],
            'fetch_walltebal_byid' => ['fetch_walltebal_byid', [10]],
            'select_settings' => ['select_settings', []],
        ];
    }

    /**
     * @dataProvider falseOnEmptyMethodsProvider
     */
    public function testFalseOnEmptyMethodsReturnRowsFalseAndNullVariants(string $method, array $args): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['id' => 1, 'label' => 'Row']]],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 1, 'result_array' => null],
                ],
            ],
        ]);

        $this->assertSame([['id' => 1, 'label' => 'Row']], $model->{$method}(...$args));
        $this->assertFalse($model->{$method}(...$args));
        $this->assertNull($model->{$method}(...$args));
    }

    public static function falseOnEmptyMethodsProvider(): array
    {
        return [
            'fetch_all_table_Pagination' => ['fetch_all_table_Pagination', ['students', ['is_active' => 1], 10, 0]],
            'getdatabyID' => ['getdatabyID', ['students', ['id' => 1]]],
            'getimagebyID' => ['getimagebyID', ['image', 'students', ['id' => 1]]],
            'fetchfrontofficetable' => ['fetchfrontofficetable', ['visitors', 2, 0, 10]],
            'fetchalldropdown' => ['fetchalldropdown', ['classes', 2]],
            'getdropdown' => ['getdropdown', ['classes', 2, 'id', 'name']],
            'getdropdownaAll' => ['getdropdownaAll', ['roles', 'id', 'name']],
            'getproductdropdownwithdata' => ['getproductdropdownwithdata', ['products', 2, 'id', 'name']],
            'commonDropdown' => ['commonDropdown', ['roles', ['is_active' => 1], 'id as value,name as label']],
            'fetchfrontofficeAllDdata' => ['fetchfrontofficeAllDdata', ['visitors', 2]],
            'showalldata' => ['showalldata', ['visitors', 1, 2]],
        ];
    }

    public function testGetNamesOnlyByIdReturnsColumnValuesOrFalse(): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => [['name' => 'A'], ['name' => 'B']]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame(['A', 'B'], $model->getNamesOnlyById(2, [1, 2], 'subjects', 'name'));
        $this->assertFalse($model->getNamesOnlyById(2, [3], 'subjects', 'name'));
    }

    public function testFetchAllTableRowCountAndTotalRowMethodsReturnNumRows(): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 5],
                    ['num_rows' => 4],
                    ['num_rows' => 0],
                    ['num_rows' => 3],
                    ['num_rows' => 2],
                ],
            ],
        ]);

        $this->assertSame(5, $model->fetch_all_table_RowCount('students', ['is_active' => 1]));
        $this->assertSame(4, $model->getTotalRows('visitors', 2));
        $this->assertSame(0, $model->getTotalRowsWithconduction('visitors', ['status' => 'open']));
        $this->assertSame(3, $model->getstaffteacher(2));
        $this->assertSame(2, $model->fetch_all_table_RowCount('students', ['is_active' => 0]));
    }

    public function testCheckIsExistAndEditReturnExpectedBooleans(): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 1, 'result_array' => [['id' => 5]]],
                    ['num_rows' => 1, 'result_array' => [['id' => 6]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertTrue($model->checkIsExist('students', ['email' => 'a@b.c']));
        $this->assertFalse($model->checkIsExist('students', ['email' => 'x@y.z']));
        $this->assertFalse($model->checkIsExistEdit('students', ['email' => 'a@b.c'], 5));
        $this->assertTrue($model->checkIsExistEdit('students', ['email' => 'a@b.c'], 5));
        $this->assertFalse($model->checkIsExistEdit('students', ['email' => 'a@b.c'], 5));
    }

    public function testDeleteItemReturnsAffectedRowsIncludingZero(): void
    {
        [$model] = $this->makeModel([
            'default' => ['affected_rows_sequence' => [3, 0]],
        ]);

        $this->assertSame(3, $model->delete_item('students', 'id', 1));
        $this->assertSame(0, $model->delete_item('students', 'id', 2));
    }

    public function testDataupdateInsertMethodCoversUpdateAndInsertBranches(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['id' => 8]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
                'update_return' => true,
                'insert_return' => false,
            ],
        ]);

        $this->assertTrue($model->dataupdateInsert('settings', ['name' => 'A'], ['key' => 'x']));
        $this->assertSame(['id', 8], $harness->defaultDb->calls[3]['args']);
        $this->assertFalse($model->dataupdateInsert('settings', ['name' => 'A'], ['key' => 'y']));
    }

    public function testGetSchemaReturnsSchemaOrFalse(): void
    {
        [$model] = $this->makeModel([
            'master' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'row' => (object) ['schema_name' => 'tenant_school']],
                    ['num_rows' => 0, 'row' => null],
                ],
            ],
        ]);

        $this->assertSame('tenant_school', $model->getSchema('school'));
        $this->assertFalse($model->getSchema('missing'));
    }

    /**
     * @dataProvider invalidSchemaProvider
     */
    public function testConnectTenantDatabaseReturnsFalseForInvalidSchema($schema): void
    {
        [$model] = $this->makeModel();
        $this->assertFalse($model->connectTenantDatabase($schema));
    }

    public static function invalidSchemaProvider(): array
    {
        return [
            'empty' => [''],
            'invalid chars' => ['tenant bad'],
            'null' => [null],
        ];
    }

    public function testConnectTenantDatabaseReturnsTrueWhenAlreadyConnected(): void
    {
        [$model, $harness] = $this->makeModel(['default_database' => 'tenant_school']);
        $harness->ciInstance->db = $harness->defaultDb;

        $this->assertTrue($model->connectTenantDatabase('tenant_school'));
        $this->assertSame(0, $harness->defaultDb->closeCalls);
    }

    public function testConnectTenantDatabaseReconnectsOrReturnsFalse(): void
    {
        $tenantDb = new CommonModelQueryBuilderDouble([], 'tenant_new');
        [$successModel, $successHarness] = $this->makeModel([
            'default_database' => 'old_db',
            'tenant_db' => $tenantDb,
        ]);
        $this->assertTrue($successModel->connectTenantDatabase('tenant_new'));
        $this->assertSame(1, $successHarness->defaultDb->closeCalls);
        $this->assertSame($tenantDb, $successHarness->ciInstance->db);

        [$falseModel] = $this->makeModel(['tenant_db' => null]);
        $this->assertFalse($falseModel->connectTenantDatabase('tenant_new'));
    }

    public function testConnectTenantDatabaseReturnsFalseWhenDefaultConfigMissingAndBubblesExceptions(): void
    {
        $runner = $this->createDatabaseConfigBackup();
        try {
            file_put_contents(APPPATH . 'config/database.php', "<?php\n\$db = [];\n");
            [$model] = $this->makeModel();
            $this->assertFalse($model->connectTenantDatabase('tenant_new'));
        } finally {
            $runner();
        }

        [$exceptionModel] = $this->makeModel([
            'tenant_throw' => true,
            'tenant_throw_message' => 'tenant failure',
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tenant failure');
        $exceptionModel->connectTenantDatabase('tenant_new');
    }

    public function testWithpaginationJoinOutputsLastQueryInSubprocess(): void
    {
        $runner = 'E:\\xampp\\htdocs\\easy_erp_multi_jwt\\tests\\Support\\CommonModelWithPaginationJoinRunner.php';
        $command = '"' . PHP_BINARY . '" "' . $runner . '" "SELECT joined_rows FROM branch"';
        $output = shell_exec($command);

        $this->assertIsString($output);
        $this->assertStringContainsString('SELECT joined_rows FROM branch', $output);
    }

    public function testRepresentativeMethodsBubbleGetExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'get failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('get failed');
        $model->fetch_all('students');
    }

    private function makeModel(array $config = []): array
    {
        $harness = CommonModelDbFactory::make($config);
        $model = new CommonModel();

        return [$model, $harness];
    }

    private function createDatabaseConfigBackup(): callable
    {
        $path = APPPATH . 'config/database.php';
        $original = file_get_contents($path);

        return static function () use ($path, $original): void {
            if ($original !== false) {
                file_put_contents($path, $original);
            }
        };
    }
}
