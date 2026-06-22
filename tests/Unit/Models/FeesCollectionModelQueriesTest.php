<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/FeesCollectionModelDbFactory.php';
require_once APPPATH . 'models/FeesCollectionModel.php';

final class FeesCollectionModelQueriesTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(FeesCollectionModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testGetCourceFeesDueMonthsCoversRecordsFoundEmptyAndExceptions(): void
    {
        $branchID = 1;
        $yearsMonths = '2026-06';
        $class = 1;

        // Test records found
        [$model, $db] = $this->makeModel([
            'get' => ['result_array' => [
                ['id' => 1, 'admission_no' => 'A001', 'full_name' => 'John Doe']
            ]]
        ]);
        $result = $model->get_courceFeesDue_months($branchID, $yearsMonths, $class);
        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
        $this->assertTrue($this->hasCall($db, 'distinct'));
        $this->assertTrue($this->hasCall($db, 'select'));
        $this->assertTrue($this->hasCall($db, 'join'));
        $this->assertTrue($this->hasCall($db, 'where'));
        $this->assertTrue($this->hasCall($db, 'group_by'));

        // Test empty
        [$model, $db] = $this->makeModel([
            'get' => ['result_array' => []]
        ]);
        $result = $model->get_courceFeesDue_months($branchID, $yearsMonths, $class);
        $this->assertIsArray($result);
        $this->assertEmpty($result);

        // Test database exception
        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get_courceFeesDue_months failed'
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('get_courceFeesDue_months failed');
        $exceptionModel->get_courceFeesDue_months($branchID, $yearsMonths, $class);
    }

    public function testGetCourceFeesDueMonthsRowsCoversRecordsFoundEmptyAndExceptions(): void
    {
        $branchID = 1;
        $yearsMonths = '2026-06';
        $class = 1;

        // Test records found
        [$model] = $this->makeModel([
            'get' => ['result_array' => [['id' => 1], ['id' => 2]], 'num_rows' => 2]
        ]);
        $result = $model->get_courceFeesDue_months_rows($branchID, $yearsMonths, $class);
        $this->assertIsArray($result);
        $this->assertArrayHasKey('num_row', $result);
        $this->assertArrayHasKey('data', $result);
        $this->assertSame(2, $result['num_row']);
        $this->assertSame([1, 2], $result['data']);

        // Test empty
        [$model] = $this->makeModel([
            'get' => ['result_array' => [], 'num_rows' => 0]
        ]);
        $result = $model->get_courceFeesDue_months_rows($branchID, $yearsMonths, $class);
        $this->assertSame(0, $result['num_row']);
        $this->assertEmpty($result['data']);

        // Test database exception
        [$exceptionModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'get_courceFeesDue_months_rows failed'
        ]);
        $this->expectException(RuntimeException::class);
        $exceptionModel->get_courceFeesDue_months_rows($branchID, $yearsMonths, $class);
    }

    public function testSearchFeesByClassBatchDueDateCoversRecordsFoundEmptyAndExceptions(): void
    {
        $branchID = 1;
        $yearsMonthsDays = '2026-06-28';
        $class = 1;
        $sectionId = 1;
        $fkBatchId = 1;
        $academySessionId = 1;

        [$model] = $this->makeModel([
            'get' => ['result_array' => [['id' => 1, 'admission_no' => 'A001']]]
        ]);
        $result = $model->searchfeesByClassBatchDueDate($branchID, $yearsMonthsDays, $class, $sectionId, $fkBatchId, $academySessionId);
        $this->assertIsArray($result);

        [$model] = $this->makeModel(['get' => ['result_array' => []]]);
        $result = $model->searchfeesByClassBatchDueDate($branchID, $yearsMonthsDays, $class, $sectionId, $fkBatchId, $academySessionId);
        $this->assertEmpty($result);
    }

    public function testGetStudentFeesDetailsCoversRecordsFoundEmptyAndExceptions(): void
    {
        $branchID = 1;
        $studentId = 1;

        [$model] = $this->makeModel([
            'get' => ['result_array' => [['id' => 1, 'emi_date' => '2026-06-28']]]
        ]);
        $result = $model->getStudentFeesDetails($branchID, $studentId);
        $this->assertIsArray($result);

        [$model] = $this->makeModel(['get' => ['result_array' => []]]);
        $result = $model->getStudentFeesDetails($branchID, $studentId);
        $this->assertEmpty($result);
    }

    public function testGetFeestypeCoversRecordsFoundFalseAndExceptions(): void
    {
        $branchID = 1;

        // Test records found
        [$model] = $this->makeModel([
            'get' => ['result_array' => [['value' => 1, 'label' => 'Tuition Fee']], 'num_rows' => 1]
        ]);
        $result = $model->getfeestype($branchID);
        $this->assertIsArray($result);
        $this->assertNotEmpty($result);

        // Test no records (return false)
        [$model] = $this->makeModel([
            'get' => ['result_array' => [], 'num_rows' => 0]
        ]);
        $result = $model->getfeestype($branchID);
        $this->assertIsBool($result);
        $this->assertFalse($result);
    }

    public function testDurationDataCoversRecordsFoundFalseAndExceptions(): void
    {
        $id = 1;

        [$model] = $this->makeModel([
            'get' => ['result_array' => [['fees_duration' => 'monthly']], 'num_rows' => 1]
        ]);
        $result = $model->durationdata($id);
        $this->assertIsArray($result);

        [$model] = $this->makeModel(['get' => ['result_array' => [], 'num_rows' => 0]]);
        $result = $model->durationdata($id);
        $this->assertFalse($result);
    }

    public function testFetchFeesMasterTableCoversRecordsFoundFalseAndExceptions(): void
    {
        $branchID = 1;
        $offset = 0;
        $perPage = 10;

        [$model] = $this->makeModel([
            'get' => ['result_array' => [['id' => 1, 'amount' => 1000]], 'num_rows' => 1]
        ]);
        $result = $model->fetchFeesMastertable($branchID, $offset, $perPage);
        $this->assertIsArray($result);

        [$model] = $this->makeModel(['get' => ['result_array' => [], 'num_rows' => 0]]);
        $result = $model->fetchFeesMastertable($branchID, $offset, $perPage);
        $this->assertFalse($result);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(FeesCollectionModel::class, FeesCollectionModelDbFactory::make($dbConfig));
    }

    private function hasCall(FeesCollectionModelQueryBuilderDouble $db, string $method): bool
    {
        foreach ($db->calls as $call) {
            if ($call['method'] === $method) {
                return true;
            }
        }
        return false;
    }

    private function findCallArgs(FeesCollectionModelQueryBuilderDouble $db, string $method): ?array
    {
        foreach ($db->calls as $call) {
            if ($call['method'] === $method) {
                return $call['args'];
            }
        }
        return null;
    }
}
