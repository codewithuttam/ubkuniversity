<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/GeneralSettingModelDbFactory.php';
require_once APPPATH . 'models/GeneralSettingModel.php';

final class GeneralSettingModelPart1Test extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $harness] = $this->makeModel();

        $this->assertInstanceOf(GeneralSettingModel::class, $model);
        $this->assertSame($harness->db, $model->db);
        $this->assertSame(1, $harness->loader->databaseCalls);
        $this->assertSame(['', false], $harness->loader->databaseArgs[0]);
    }

    public function testAddGeneralSettingsDataUpdatesExistingRecord(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => [['id' => 5]]],
                ],
                'update' => false,
            ],
        ]);

        $result = $model->addgeneralsettingsdata('settings', ['name' => 'ERP'], 8);

        $this->assertTrue($result);
        $this->assertSame([['name' => 'ERP']], $harness->db->setCalls);
        $this->assertCallRecorded($harness->db->calls, 'from', ['settings']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['fk_branchId', 8]);
        $this->assertCallRecorded($harness->db->calls, 'update', ['settings']);
        $this->assertSame([], $harness->db->insertedRows);
    }

    public function testAddGeneralSettingsDataInsertsWhenNoRecordExists(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 0, 'result_array' => []],
                ],
                'insert_sequence' => [true, false],
                'insert_id_sequence' => [51, 0],
            ],
        ]);

        $this->assertSame(51, $model->addgeneralsettingsdata('settings', ['name' => 'ERP'], 8));
        $this->assertSame(0, $model->addgeneralsettingsdata('settings', [], 8));
        $this->assertSame(
            [
                ['settings', ['name' => 'ERP']],
                ['settings', []],
            ],
            $harness->db->insertedRows
        );
    }

    public function testAddGeneralSettingsDataBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'general settings failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('general settings failed');
        $model->addgeneralsettingsdata('settings', ['name' => 'ERP'], 8);
    }

    /**
     * @dataProvider upsertAlwaysTrueMethodsProvider
     */
    public function testUpsertMethodsReturnTrueForExistingAndMissingRows(string $method, string $table, string $whereField): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => [['id' => 1], ['id' => 2]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
                'update_sequence' => [true],
                'insert_sequence' => [false],
            ],
        ]);

        $data = ['value' => 'x'];

        $this->assertTrue($model->{$method}($data, 3));
        $this->assertTrue($model->{$method}($data, 3));

        $this->assertSame([$data], $harness->db->setCalls);
        $this->assertCallRecorded($harness->db->calls, 'from', [$table]);
        $this->assertCallRecorded($harness->db->calls, 'where', [$whereField, 3]);
        $this->assertCallRecorded($harness->db->calls, 'update', [$table]);
        $this->assertSame([[$table, $data]], $harness->db->insertedRows);
    }

    /**
     * @dataProvider upsertAlwaysTrueMethodsProvider
     */
    public function testUpsertMethodsBubbleDatabaseExceptions(string $method): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'upsert failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('upsert failed');
        $model->{$method}(['value' => 'x'], 3);
    }

    /**
     * @dataProvider resultArrayMethodsProvider
     */
    public function testResultArrayMethodsReturnRowsEmptyArrayAndFalse(
        string $method,
        array $args,
        array $rows,
        array $expectedCalls
    ): void {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => $rows],
                    ['num_rows' => 1, 'result_array' => []],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->{$method}(...$args));
        $this->assertSame([], $model->{$method}(...$args));
        $this->assertFalse($model->{$method}(...$args));

        foreach ($expectedCalls as $expectedCall) {
            $this->assertCallRecorded($harness->db->calls, $expectedCall['method'], $expectedCall['args']);
        }
    }

    /**
     * @dataProvider resultArrayMethodsProvider
     */
    public function testResultArrayMethodsBubbleDatabaseExceptions(string $method, array $args): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'query failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('query failed');
        $model->{$method}(...$args);
    }

    public function testOrganizationsettingsDataUsesRepeatedJoinsAndReturnsRows(): void
    {
        $rows = [['session_id' => 2, 'name' => '2026-27']];
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get' => ['num_rows' => 1, 'result_array' => $rows],
            ],
        ]);

        $result = $model->organizationsettingsData(9);

        $this->assertSame($rows, $result);
        $joinCalls = array_values(array_filter(
            $harness->db->calls,
            static fn (array $call): bool => $call['method'] === 'join'
                && $call['args'][0] === 'academy_years'
                && $call['args'][1] === 'academy_years.id = settings.session_id'
        ));
        $this->assertCount(3, $joinCalls);
    }

    public function testOrganizationsettingsDatasAndCurrentsessionModelCoverResultVariants(): void
    {
        $organizationRows = [['branch_name' => 'Main Campus']];
        $sessionRows = [['session_id' => 2, 'name' => '2026-27']];

        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => $organizationRows],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 1, 'result_array' => $sessionRows],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame($organizationRows, $model->organizationsettingsDatas(9));
        $this->assertFalse($model->organizationsettingsDatas(9));
        $this->assertSame($sessionRows, $model->currentsessionModel(9));
        $this->assertFalse($model->currentsessionModel(9));

        $this->assertCallRecorded($harness->db->calls, 'join', ['branch', 'branch.branch_id = settings.fk_branchId']);
        $this->assertCallRecorded($harness->db->calls, 'join', ['academy_years', 'academy_years.id = settings.session_id', 'left']);
        $this->assertCallRecorded($harness->db->calls, 'join', ['timezones', 'timezones.id = settings.time_zone', 'left']);
        $this->assertCallRecorded($harness->db->calls, 'join', ['academy_years', 'academy_years.id = settings.session_id']);
    }

    public function testOrganizationsettingsDatasBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'organization failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('organization failed');
        $model->organizationsettingsDatas(9);
    }

    public static function upsertAlwaysTrueMethodsProvider(): array
    {
        return [
            'inoutSetting' => ['inoutSetting', 'inoutsettings', 'fk_adminid'],
            'manage_fine' => ['manage_fine', 'manage_fine', 'fk_branchID'],
            'firebaseServerKey' => ['firebaseServerKey', 'notification_settings', 'fk_branchID'],
        ];
    }

    public static function resultArrayMethodsProvider(): array
    {
        $rows = [
            ['id' => 1, 'name' => 'One'],
            ['id' => 2, 'name' => 'Two'],
        ];

        return [
            'generalsettingsData' => [
                'generalsettingsData',
                ['settings', 4],
                $rows,
                [
                    ['method' => 'from', 'args' => ['settings']],
                    ['method' => 'where', 'args' => ['fk_branchId', 4]],
                ],
            ],
            'getshiftData' => [
                'getshiftData',
                [7, 4],
                $rows,
                [
                    ['method' => 'from', 'args' => ['office_shifts']],
                    ['method' => 'where', 'args' => ['fk_branchId', 4]],
                    ['method' => 'where', 'args' => ['office_shift_id', 7]],
                ],
            ],
            'fecthoranizatonDropdown' => [
                'fecthoranizatonDropdown',
                ['organizations'],
                $rows,
                [
                    ['method' => 'from', 'args' => ['organizations']],
                ],
            ],
        ];
    }

    private function makeModel(array $config = []): array
    {
        $harness = GeneralSettingModelDbFactory::make($config);
        $model = new GeneralSettingModel();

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
