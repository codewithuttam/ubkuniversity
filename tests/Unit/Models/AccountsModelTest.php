<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AccountsModelDbFactory.php';
require_once APPPATH . 'models/AccountsModel.php';

final class AccountsModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();
        $this->assertInstanceOf(AccountsModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testDataInsertSuccess(): void
    {
        [$model, $db] = $this->makeModel([
            'insert' => true,
            'insert_id' => 123
        ]);

        $result = $model->data_insert('test_table', ['key' => 'value']);
        $this->assertEquals(123, $result);
        $this->assertTrue($this->hasCall($db, 'insert'));
    }

    public function testDataUpdateSuccess(): void
    {
        [$model, $db] = $this->makeModel([
            'update' => true,
            'affected_rows' => 5
        ]);

        $result = $model->data_update('test_table', ['key' => 'value'], ['id' => 1]);
        $this->assertEquals(5, $result);
        $this->assertTrue($this->hasCall($db, 'update'));
    }

    public function testLedgerDropdownNewHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['label' => 'Test Ledger', 'value' => 1]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->ledgerdropdownNew(1);
        $this->assertIsArray($result);
        $this->assertCount(1, $result);
    }

    public function testLedgerDropdownNewNoData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [],
                'num_rows' => 0
            ]
        ]);

        $result = $model->ledgerdropdownNew(1);
        $this->assertFalse($result);
    }

    public function testGetDropdownbyledgerHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['label' => 'Test Sub Ledger', 'value' => 2]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->getdropdownbyledger(1, 1);
        $this->assertIsArray($result);
        $this->assertCount(1, $result);
    }

    public function testGetledgerdatabyidNewHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1, 'name' => 'Test']],
                'num_rows' => 1
            ]
        ]);

        $result = $model->getledgerdatabyidNew(1);
        $this->assertIsArray($result);
    }

    public function testFetchsubledgertableHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->fetchsubledgertable(1, 0, 10);
        $this->assertIsArray($result);
    }

    public function testFetchfrontofficetableHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->fetchfrontofficetable('test_table', 1, 0, 10);
        $this->assertIsArray($result);
    }

    public function testLedgertableHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->ledgertable(1, 0, 10);
        $this->assertIsArray($result);
    }

    public function testFetchfrontofficetablecommonHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->fetchfrontofficetablecommon('test_table', 1, 0, 10, 'field');
        $this->assertIsArray($result);
    }

    public function testGetdatabyIDHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->getdatabyID('test_table', ['id' => 1]);
        $this->assertIsArray($result);
    }

    public function testCommonChecksFound(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->commonChecks('test_table', ['id' => 1]);
        $this->assertTrue($result);
    }

    public function testCommonChecksNotFound(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [],
                'num_rows' => 0
            ]
        ]);

        $result = $model->commonChecks('test_table', ['id' => 1]);
        $this->assertFalse($result);
    }

    public function testFetchopeningledgertableHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1]],
                'num_rows' => 1
            ]
        ]);

        $result = $model->fetchopeningledgertable(1, 0, 10);
        $this->assertIsArray($result);
    }

    public function testGetdropdownHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['value' => 1, 'label' => 'Test']],
                'num_rows' => 1
            ]
        ]);

        $result = $model->getdropdown('test_table', 1, 'value', 'label');
        $this->assertIsArray($result);
    }

    public function testGetCountrydropdownHasData(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['value' => 1, 'label' => 'Test Country']],
                'num_rows' => 1
            ]
        ]);

        $result = $model->getcountrydropdown('test_table', 'value', 'label');
        $this->assertIsArray($result);
    }

    public function testGetTotalRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [['id' => 1], ['id' => 2]],
                'num_rows' => 2
            ]
        ]);

        $result = $model->getTotalRows('test_table', 1);
        $this->assertEquals(2, $result);
    }

    public function testAddcourseSuccess(): void
    {
        [$model, $db] = $this->makeModel([
            'insert' => true,
            'insert_id' => 55
        ]);

        $result = $model->addcourse(1, ['name' => 'Test Course']);
        $this->assertEquals(55, $result);
    }

    public function testEditcourseSuccess(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1],
                ['num_rows' => 1],
                ['num_rows' => 1]
            ],
            'update' => true,
            'delete' => true
        ]);

        $result = $model->editcourse(1, ['name' => 'Updated'], 1);
        $this->assertEquals(1, $result);
    }

    public function testEditbatchSuccess(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1],
                ['num_rows' => 1]
            ],
            'update' => true,
            'delete' => true
        ]);

        $result = $model->editbatch(1, ['name' => 'Updated Batch'], 1);
        $this->assertEquals(1, $result);
    }

    public function testCourseDeleteSuccess(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 1],
                ['num_rows' => 1],
                ['num_rows' => 1]
            ],
            'delete' => true
        ]);

        $result = $model->courseDelete(1, 1);
        $this->assertTrue($result);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(AccountsModel::class, AccountsModelDbFactory::make($dbConfig));
    }

    private function hasCall($db, string $method): bool
    {
        foreach ($db->calls as $call) {
            if ($call['method'] === $method) {
                return true;
            }
        }
        return false;
    }

    private function findCallArgs($db, string $method): ?array
    {
        foreach ($db->calls as $call) {
            if ($call['method'] === $method) {
                return $call['args'];
            }
        }
        return null;
    }
}
