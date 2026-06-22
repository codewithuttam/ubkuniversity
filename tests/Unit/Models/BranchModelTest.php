<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/BranchModelDbFactory.php';
require_once APPPATH . 'models/BranchModel.php';

final class BranchModelTest extends BaseModelTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['branch_model_ci_instance']);
        parent::tearDown();
    }

    public function testConstructLoadsDefaultAndMasterConnections(): void
    {
        [$model, $harness] = $this->makeModel();

        $this->assertInstanceOf(BranchModel::class, $model);
        $this->assertSame($harness->defaultDb, $model->db);
        $this->assertSame(2, $harness->loader->databaseCalls);
        $this->assertSame(['master', true], $harness->loader->databaseArgs[1]);
    }

    public function testBranchLoginOldReturnsRowsAndFalseForNoRows(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['branch_id' => 2, 'email' => 'branch@example.com']]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame([['branch_id' => 2, 'email' => 'branch@example.com']], $model->BranchLogin_old('branch@example.com'));
        $this->assertFalse($model->BranchLogin_old('missing@example.com'));
        $this->assertSame(['select', 'from', 'where', 'get'], array_slice($this->callNames($harness->defaultDb), 0, 4));
    }

    public function testBranchLoginOldPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'branch login old failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('branch login old failed');
        $model->BranchLogin_old('branch@example.com');
    }

    public function testBranchLoginSwichDbReturnsTenantInfoOnSuccess(): void
    {
        $passwordHash = password_hash('secret', PASSWORD_BCRYPT);
        [$model, $harness] = $this->makeModel([
            'master' => [
                'get' => [
                    'num_rows' => 1,
                    'row' => (object) ['id' => 7, 'schema_name' => 'tenant_school', 'password' => $passwordHash],
                ],
            ],
            'tenant_db' => new BranchModelQueryBuilderDouble([], 'tenant_school'),
        ]);

        $result = $model->BranchLoginSwichDb('branch@example.com', 'secret');

        $this->assertSame(['branch_id' => 7, 'schema_name' => 'tenant_school'], $result);
        $this->assertSame(1, $harness->defaultDb->closeCalls);
        $this->assertSame('tenant_school', $harness->ciInstance->db->database);
    }

    /**
     * @dataProvider branchLoginSwitchFalseProvider
     */
    public function testBranchLoginSwichDbReturnsFalseForRejectedInputs(array $masterConfig, string $password): void
    {
        [$model] = $this->makeModel(['master' => $masterConfig]);

        $this->assertFalse($model->BranchLoginSwichDb('branch@example.com', $password));
    }

    public static function branchLoginSwitchFalseProvider(): array
    {
        $hash = password_hash('secret', PASSWORD_BCRYPT);

        return [
            'missing branch' => [
                ['get' => ['num_rows' => 0, 'row' => null]],
                'secret',
            ],
            'invalid password' => [
                ['get' => ['num_rows' => 1, 'row' => (object) ['id' => 7, 'schema_name' => 'tenant_school', 'password' => $hash]]],
                'wrong',
            ],
            'empty schema' => [
                ['get' => ['num_rows' => 1, 'row' => (object) ['id' => 7, 'schema_name' => '', 'password' => $hash]]],
                'secret',
            ],
            'invalid schema' => [
                ['get' => ['num_rows' => 1, 'row' => (object) ['id' => 7, 'schema_name' => 'tenant bad', 'password' => $hash]]],
                'secret',
            ],
        ];
    }

    public function testBranchLoginSwichDbReturnsFalseWhenTenantConnectionFailsAndBubblesExceptions(): void
    {
        $passwordHash = password_hash('secret', PASSWORD_BCRYPT);

        [$falseModel] = $this->makeModel([
            'master' => [
                'get' => [
                    'num_rows' => 1,
                    'row' => (object) ['id' => 7, 'schema_name' => 'tenant_school', 'password' => $passwordHash],
                ],
            ],
            'tenant_db' => null,
        ]);
        $this->assertFalse($falseModel->BranchLoginSwichDb('branch@example.com', 'secret'));

        [$exceptionModel] = $this->makeModel([
            'master' => [
                'get' => [
                    'num_rows' => 1,
                    'row' => (object) ['id' => 7, 'schema_name' => 'tenant_school', 'password' => $passwordHash],
                ],
            ],
            'tenant_throw' => true,
            'tenant_throw_message' => 'tenant connection failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tenant connection failed');
        $exceptionModel->BranchLoginSwichDb('branch@example.com', 'secret');
    }

    /**
     * @dataProvider invalidSchemaProvider
     */
    public function testConnectTenantDatabaseReturnsFalseForInvalidSchemaInput($schema): void
    {
        [$model] = $this->makeModel();
        $this->assertFalse($model->connectTenantDatabase($schema));
    }

    public static function invalidSchemaProvider(): array
    {
        return [
            'empty string' => [''],
            'bad characters' => ['tenant bad'],
            'non string' => [null],
        ];
    }

    public function testConnectTenantDatabaseReturnsTrueWhenAlreadyConnected(): void
    {
        [$model, $harness] = $this->makeModel(['default_database' => 'tenant_school']);
        $harness->ciInstance->db = $harness->defaultDb;

        $this->assertTrue($model->connectTenantDatabase('tenant_school'));
        $this->assertSame(0, $harness->defaultDb->closeCalls);
    }

    public function testConnectTenantDatabaseClosesCurrentConnectionAndLoadsTenantDatabase(): void
    {
        $tenantDb = new BranchModelQueryBuilderDouble([], 'tenant_new');
        [$model, $harness] = $this->makeModel([
            'default_database' => 'old_db',
            'tenant_db' => $tenantDb,
        ]);

        $this->assertTrue($model->connectTenantDatabase('tenant_new'));
        $this->assertSame(1, $harness->defaultDb->closeCalls);
        $this->assertSame($tenantDb, $harness->ciInstance->db);
        $this->assertSame('tenant_new', $tenantDb->database);
    }

    public function testConnectTenantDatabaseReturnsFalseWhenLoaderReturnsNullAndBubblesExceptions(): void
    {
        [$falseModel] = $this->makeModel(['tenant_db' => null]);
        $this->assertFalse($falseModel->connectTenantDatabase('tenant_new'));

        [$exceptionModel] = $this->makeModel([
            'tenant_throw' => true,
            'tenant_throw_message' => 'tenant load exploded',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tenant load exploded');
        $exceptionModel->connectTenantDatabase('tenant_new');
    }

    public function testBranchLoginReturnsQueryRowsAndCanReturnNull(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'query_sequence' => [
                    ['result_array' => [['branch_id' => 2, 'email' => 'branch@example.com']]],
                    ['result_array' => null],
                ],
            ],
        ]);

        $this->assertSame([['branch_id' => 2, 'email' => 'branch@example.com']], $model->BranchLogin('branch@example.com'));
        $this->assertNull($model->BranchLogin('null@example.com'));
        $this->assertStringContainsString('UNION', $harness->defaultDb->queries[0]['sql']);
    }

    public function testBranchLoginPropagatesQueryException(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'query', 'throw_message' => 'branch login failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('branch login failed');
        $model->BranchLogin('branch@example.com');
    }

    /**
     * @dataProvider simpleFalseOnEmptyMethodsProvider
     */
    public function testSimpleFalseOnEmptyMethodsReturnRowsThenFalse(string $method, array $args): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['id' => 1, 'label' => 'row']]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame([['id' => 1, 'label' => 'row']], $model->{$method}(...$args));
        $this->assertFalse($model->{$method}(...$args));
    }

    public static function simpleFalseOnEmptyMethodsProvider(): array
    {
        return [
            'staffErpLogin' => ['staffErpLogin', ['9999999999']],
            'branchdetailsStudents' => ['branchdetailsStudents', [2]],
            'getAdminId' => ['getAdminId', [2]],
            'getbranchData' => ['getbranchData', [2]],
            'getbranchDataFirstTime' => ['getbranchDataFirstTime', [2]],
            'getbranchDataFirstTimemulti' => ['getbranchDataFirstTimemulti', [2]],
            'getbranchGeneralSettings' => ['getbranchGeneralSettings', [2]],
            'getBranchDetails' => ['getBranchDetails', [2]],
        ];
    }

    public function testGeneralAndSessionMethodsReturnRealResultArrayShapes(): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['result_array' => [['currency_symbol' => 'Rs']]],
                    ['num_rows' => 1, 'result_array' => [['id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                    ['result_array' => [['id' => 2, 'status' => 'Active']]],
                    ['result_array' => [['session_id' => 9]]],
                    ['result_array' => [['branch_name' => 'Main', 'email' => 'a@b.c']]],
                ],
            ],
        ]);

        $this->assertSame([['currency_symbol' => 'Rs']], $model->genral_settings(2));
        $this->assertSame([['id' => 1]], $model->academy_session(2));
        $this->assertSame([], $model->academy_session(2));
        $this->assertSame([['id' => 2, 'status' => 'Active']], $model->active_academy_session(2));
        $this->assertSame([['session_id' => 9]], $model->active_session(2));
        $this->assertSame([['branch_name' => 'Main', 'email' => 'a@b.c']], $model->getBranchshort(2));
    }

    public function testAddfeereceiptUpdatesExistingRowOrInsertsNewRow(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
                'insert_id' => 45,
            ],
        ]);

        $this->assertTrue($model->addfeereceipt('fee_receipt', ['prefix' => 'FR'], 2));
        $this->assertSame(['prefix' => 'FR'], $harness->defaultDb->setCalls[0]);

        $this->assertSame(45, $model->addfeereceipt('fee_receipt', ['prefix' => 'FR'], 2));
        $this->assertSame('fee_receipt', $harness->defaultDb->insertedRows[0][0]);
    }

    public function testAddbranchReturnsFalseForDuplicateEmailOrInsertIdForNewBranch(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['branch_id' => 1]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
                'insert_id' => 88,
            ],
        ]);

        $duplicate = ['email' => 'branch@example.com', 'branch_name' => 'Main'];
        $this->assertFalse($model->addbranch($duplicate));

        $new = ['email' => 'new@example.com', 'branch_name' => 'New'];
        $this->assertSame(88, $model->addbranch($new));
        $this->assertSame(['branch', $new], $harness->defaultDb->insertedRows[0]);
    }

    public function testEditbranchUpdatesAndDeletesRelatedRows(): void
    {
        [$model, $harness] = $this->makeModel();

        $result = $model->editbranch(['branch_name' => 'Updated'], 3);

        $this->assertSame(1, $result);
        $this->assertSame(1, count($harness->defaultDb->updatedRows));
        $this->assertSame(2, count($harness->defaultDb->deletedRows));
    }

    public function testGetbranchservicesAndPermissionsReturnColumnsOrFalse(): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => [['slug' => 'erp'], ['slug' => 'crm']]],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 2, 'result_array' => [['menu_key' => 'dashboard'], ['menu_key' => 'settings']]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame(['erp', 'crm'], $model->getbranchservices(2, 'slug'));
        $this->assertFalse($model->getbranchservices(2, 'slug'));
        $this->assertSame(['dashboard', 'settings'], $model->getbranchPermissions(2, 'menu_key'));
        $this->assertFalse($model->getbranchPermissions(2, 'menu_key'));
    }

    public function testGetroletabelforBranchReturnsRolesOrFalse(): void
    {
        [$model] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'row' => (object) ['fk_admin_id' => 9]],
                    ['result_array' => [['value' => 1, 'label' => 'Admin']]],
                    ['num_rows' => 0, 'row' => null],
                ],
            ],
        ]);

        $this->assertSame([['value' => 1, 'label' => 'Admin']], $model->getroletabelforBranch(2));
        $this->assertFalse($model->getroletabelforBranch(404));
    }

    public function testRepresentativeMethodsBubbleGetExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'generic get failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('generic get failed');
        $model->getBranchDetails(2);
    }

    private function makeModel(array $config = []): array
    {
        $harness = BranchModelDbFactory::make($config);
        $model = new BranchModel();

        return [$model, $harness];
    }

    private function callNames(BranchModelQueryBuilderDouble $db): array
    {
        return array_map(static fn (array $call): string => $call['method'], $db->calls);
    }
}
