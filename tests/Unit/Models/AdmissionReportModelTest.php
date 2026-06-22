<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AdmissionReportModelDbFactory.php';
require_once APPPATH . 'models/AdmissionReportModel.php';

final class AdmissionReportModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(AdmissionReportModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testAdmissionReportsReturnsRecordsWhenFound(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    [
                        'student_id' => 10,
                        'admission_no' => 'ADM-10',
                        'admission_date' => '2026-04-01',
                        'total_fees' => '15000',
                    ],
                    [
                        'student_id' => 11,
                        'admission_no' => 'ADM-11',
                        'admission_date' => '2026-04-02',
                        'total_fees' => '17000',
                    ],
                ],
            ],
        ]);

        $result = $model->AdmissionReports(2, ['2026-04-01', '2026-04-30'], 5, '3', '4', '10');

        $this->assertCount(2, $result);
        $this->assertSame('ADM-10', $result[0]['admission_no']);
        $this->assertSame([
            'distinct', 'select', 'select', 'select', 'select', 'select', 'from',
            'join', 'join', 'join', 'join', 'join',
            'where', 'where', 'where', 'where', 'where', 'where', 'get',
        ], $this->callNames($db));
    }

    public function testAdmissionReportsReturnsSingleRecord(): void
    {
        [$model] = $this->makeModel([
            'get' => [
                'num_rows' => 1,
                'result_array' => [
                    [
                        'student_id' => 12,
                        'admission_no' => 'ADM-12',
                        'admission_date' => '2026-05-01',
                        'total_fees' => '19000',
                    ],
                ],
            ],
        ]);

        $result = $model->AdmissionReports(2, ['2026-05-01', '2026-05-31'], 5, '', '', '');

        $this->assertCount(1, $result);
        $this->assertSame(12, $result[0]['student_id']);
    }

    public function testAdmissionReportsReturnsFalseForEmptyAndNullNoRows(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->AdmissionReports(0, ['', ''], 0, '', '', ''));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => null],
        ]);
        $this->assertFalse($modelNull->AdmissionReports(0, ['', ''], 0, '', '', ''));
    }

    public function testAdmissionReportsReturnsNullWhenRowsExistButDatasetIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);

        $this->assertNull($model->AdmissionReports(1, ['2026-01-01', '2026-01-31'], 5, '', '', ''));
    }

    public function testAdmissionReportsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'admission reports failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('admission reports failed');

        $model->AdmissionReports(1, ['2026-01-01', '2026-01-31'], 5, '', '', '');
    }

    public function testMedicalReportReturnsRecordsWhenFound(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    [
                        'name' => 'Alice Smith',
                        'father_name' => 'John Smith',
                        'medicine' => 'Paracetamol',
                        'date_time' => '2026-04-05 10:30:00',
                    ],
                    [
                        'name' => 'Bob Jones',
                        'father_name' => 'Sam Jones',
                        'medicine' => 'Ibuprofen',
                        'date_time' => '2026-04-06 11:00:00',
                    ],
                ],
            ],
        ]);

        $result = $model->medicalReport(2, ['2026-04-01', '2026-04-30'], 5, '3', '4', '10');

        $this->assertCount(2, $result);
        $this->assertSame('Paracetamol', $result[0]['medicine']);
        $this->assertSame([
            'select', 'join', 'join', 'join', 'join',
            'where', 'where', 'where', 'where', 'where', 'where', 'from', 'get',
        ], $this->callNames($db));
    }

    public function testMedicalReportReturnsFalseForEmptyAndNullNoRows(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->medicalReport(0, ['', ''], 0, '', '', ''));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => null],
        ]);
        $this->assertFalse($modelNull->medicalReport(0, ['', ''], 0, '', '', ''));
    }

    public function testMedicalReportReturnsNullWhenRowsExistButDatasetIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);

        $this->assertNull($model->medicalReport(1, ['2026-01-01', '2026-01-31'], 5, '', '', ''));
    }

    public function testMedicalReportPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'medical report failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('medical report failed');

        $model->medicalReport(1, ['2026-01-01', '2026-01-31'], 5, '', '', '');
    }

    public function testAdmissionCountReportsReturnsRecordsWhenFound(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'num_rows' => 2,
                'result_array' => [
                    ['total_course_amount' => '15000'],
                    ['total_course_amount' => '17500'],
                ],
            ],
        ]);

        $result = $model->AdmissionCountReports(2, ['2026-04-01', '2026-04-30'], 5, '3', '4', '');

        $this->assertCount(2, $result);
        $this->assertSame('15000', $result[0]['total_course_amount']);
        $this->assertSame([
            'select', 'join', 'join', 'join', 'join', 'join',
            'where', 'where', 'where', 'where', 'where', 'from', 'group_by', 'get',
        ], $this->callNames($db));
    }

    public function testAdmissionCountReportsReturnsFalseForEmptyAndNullNoRows(): void
    {
        [$modelEmpty] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => []],
        ]);
        $this->assertFalse($modelEmpty->AdmissionCountReports(0, ['', ''], 0, '', '', ''));

        [$modelNull] = $this->makeModel([
            'get' => ['num_rows' => 0, 'result_array' => null],
        ]);
        $this->assertFalse($modelNull->AdmissionCountReports(0, ['', ''], 0, '', '', ''));
    }

    public function testAdmissionCountReportsReturnsNullWhenRowsExistButDatasetIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => 1, 'result_array' => null],
        ]);

        $this->assertNull($model->AdmissionCountReports(1, ['2026-01-01', '2026-01-31'], 5, '', '', ''));
    }

    public function testAdmissionCountReportsPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'admission count failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('admission count failed');

        $model->AdmissionCountReports(1, ['2026-01-01', '2026-01-31'], 5, '', '', '');
    }

    public function testMonthlyAdmissionCountReturnsMonthlyRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    ['month' => '2026-01', 'total_admission' => '4'],
                    ['month' => '2026-02', 'total_admission' => '6'],
                ],
            ],
        ]);

        $result = $model->MonthlyAdmissionCount(8);

        $this->assertCount(2, $result);
        $this->assertSame('2026-01', $result[0]['month']);
        $this->assertSame([
            'select', 'from', 'where', 'where', 'where', 'group_by', 'order_by', 'get',
        ], $this->callNames($db));
    }

    public function testMonthlyAdmissionCountReturnsEmptyArrayWhenNoRowsExist(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->MonthlyAdmissionCount(0));
    }

    public function testMonthlyAdmissionCountReturnsNullWhenDatasetIsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => null],
        ]);

        $this->assertNull($model->MonthlyAdmissionCount(0));
    }

    public function testMonthlyAdmissionCountPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'monthly admission failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('monthly admission failed');

        $model->MonthlyAdmissionCount(8);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(AdmissionReportModel::class, AdmissionReportModelDbFactory::make($dbConfig));
    }

    private function callNames(AdmissionReportModelQueryBuilderDouble $db): array
    {
        return array_map(static fn (array $call): string => $call['method'], $db->calls);
    }
}
