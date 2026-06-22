<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/DashboardModelDbFactory.php';
require_once APPPATH . 'models/DashboardModel.php';

final class DashboardModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(DashboardModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testGettotalstudentReturnsTotalAndCanRaiseWarningOnMissingTotal(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => ['total' => 12]],
        ]);
        $this->assertSame(12, $model->gettotalstudent(2, 9));

        [$warningModel] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);
        try {
            $this->expectPhpWarning(static fn() => $warningModel->gettotalstudent(2, 9));
            $this->fail('Expected warning was not raised.');
        } catch (ErrorException $e) {
            $this->assertStringContainsString('Undefined array key "total"', $e->getMessage());
        }
    }

    public function testCountStyleMethodsReturnCountsOrZero(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 5],
                ['num_rows' => 0],
                ['num_rows' => 3],
                ['num_rows' => 0],
                ['num_rows' => 4],
                ['num_rows' => 0],
                ['num_rows' => 6],
                ['num_rows' => 0],
            ],
            'count_all_results_sequence' => [2, 0],
        ]);

        $this->assertSame(5, $model->gettotalstaff(2));
        $this->assertSame(0, $model->gettotalstaff(37));
        $this->assertSame(3, $model->gettotalteacher(2));
        $this->assertSame(0, $model->gettotalteacher(0));
        $this->assertSame(4, $model->todayattendenceCount(2));
        $this->assertSame(0, $model->todayattendenceCount(2));
        $this->assertSame(6, $model->todayabsentCount(2));
        $this->assertSame(0, $model->todayabsentCount(2));
        $this->assertSame(2, $model->branchNotificationCount(2));
        $this->assertSame(0, $model->branchNotificationCount(999));
    }

    public function testBranchStatusReturnsResultArrayIncludingEmptyAndNull(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [['branch_id' => 2, 'status' => 'Active']]],
                ['result_array' => []],
                ['result_array' => null],
            ],
        ]);

        $this->assertSame([['branch_id' => 2, 'status' => 'Active']], $model->branchStatus(2));
        $this->assertSame([], $model->branchStatus(404));
        $this->assertNull($model->branchStatus(-1));
    }

    public function testTeacherAttendanceMethodsReturnCountOrZero(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['row' => (object) ['total_teachers_present' => 7]],
                ['row' => (object) ['total_teachers_present' => null]],
                ['row' => (object) ['total_teachers_present' => 3]],
                ['row' => null],
            ],
        ]);

        $this->assertSame(7, $model->teacherAttendanceCount(2, 3));
        $this->assertSame(0, $model->teacherAttendanceCount(2, null));
        $this->assertSame(3, $model->teacherabsentCount(2, 3));
        $this->assertSame(0, $model->teacherabsentCount(2, null));
    }

    public function testMonthlyExpenseAndTodayExpenseReturnAmountOrZero(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['row' => (object) ['total_amount' => '550.00']],
                ['row' => (object) ['total_amount' => null]],
                ['row' => (object) ['total_amount' => '45.00']],
                ['row' => null],
            ],
        ]);

        $this->assertSame('550.00', $model->getmonthlyexpense());
        $this->assertSame(0, $model->getmonthlyexpense());
        $this->assertSame('45.00', $model->gettodayexpense());
        $this->assertSame(0, $model->gettodayexpense());
    }

    public function testMonthlyIncomeAndTodayIncomeReturnFirstResultOrRaiseWarnings(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [['total_amount' => '1000.00']]],
                ['result_array' => [['total_amount' => '90.00']]],
            ],
        ]);

        $this->assertSame('1000.00', $model->getmonthlyincome(2));
        $this->assertSame('90.00', $model->gettodayincome(2));

        [$warningModel] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => []],
                ['result_array' => null],
            ],
        ]);

        try {
            $this->expectPhpWarning(static fn() => $warningModel->getmonthlyincome(2));
            $this->fail('Expected warning was not raised.');
        } catch (ErrorException $e) {
            $this->assertStringContainsString('Undefined array key 0', $e->getMessage());
        }

        try {
            $this->expectPhpWarning(static fn() => $warningModel->gettodayincome(2));
            $this->fail('Expected warning was not raised.');
        } catch (ErrorException $e) {
            $this->assertStringContainsString('Trying to access array offset on value of type null', $e->getMessage());
        }
    }

    public function testMonthlyFeesAndFineTotalsReturnAmountOrZero(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['row' => (object) ['total_amount' => '2500.00']],
                ['row' => (object) ['total_amount' => null]],
                ['row' => (object) ['total_amount' => '15.00']],
                ['row' => null],
            ],
        ]);

        $this->assertSame('2500.00', $model->monthlyFeesTotal(2));
        $this->assertSame(0, $model->monthlyFeesTotal(0));
        $this->assertSame('15.00', $model->totalnumberoffine(2));
        $this->assertSame(0, $model->totalnumberoffine(0));
    }

    public function testGetIncomeAndFeeCollectionForBranchMergesMonthsAndHandlesEmptyData(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [
                    ['month' => 1, 'issue_books' => 100],
                    ['month' => 1, 'issue_books' => 50],
                    ['month' => 2, 'issue_books' => 75],
                ]],
                ['result_array' => []],
            ],
        ]);

        $this->assertSame([
            ['month' => 1, 'issue_books' => 150],
            ['month' => 2, 'issue_books' => 75],
        ], $model->getIncomeAndFeeCollectionForBranch(2));

        $this->assertSame([], $model->getIncomeAndFeeCollectionForBranch(999));
    }

    public function testGetExpenseForBranchReturnsRowsEmptyAndNull(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [['month' => 1, 'return_books' => '80']]],
                ['result_array' => []],
                ['result_array' => null],
            ],
        ]);

        $this->assertSame([['month' => 1, 'return_books' => '80']], $model->getExpenseForBranch());
        $this->assertSame([], $model->getExpenseForBranch());
        $this->assertNull($model->getExpenseForBranch());
    }

    public function testPaymentReceivePiechartReturnsRowsOrFalse(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['num_rows' => 2, 'result_array' => [
                    ['total_amount' => '100', 'payment_mode' => 'Cash'],
                    ['total_amount' => '50', 'payment_mode' => 'UPI'],
                ]],
                ['num_rows' => 0, 'result_array' => []],
                ['num_rows' => 1, 'result_array' => null],
            ],
        ]);

        $this->assertSame([
            ['total_amount' => '100', 'payment_mode' => 'Cash'],
            ['total_amount' => '50', 'payment_mode' => 'UPI'],
        ], $model->getpaymentreceivePiechartforAdmin(2, 9));
        $this->assertFalse($model->getpaymentreceivePiechartforAdmin(2, 9));
        $this->assertNull($model->getpaymentreceivePiechartforAdmin(2, 9));
    }

    public function testDetailsBranchNotificationReturnsRowsEmptyAndNull(): void
    {
        [$model, $db] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [['id' => 1, 'title' => 'Notice']]],
                ['result_array' => []],
                ['result_array' => null],
            ],
        ]);

        $this->assertSame([['id' => 1, 'title' => 'Notice']], $model->getDetailsBranchNotification(2));
        $this->assertSame([], $model->getDetailsBranchNotification(999));
        $this->assertNull($model->getDetailsBranchNotification(-1));
        $this->assertContains('group_start', $this->callNames($db));
        $this->assertContains('or_where', $this->callNames($db));
    }

    public function testGetStudentBirthdayReturnsRowsEmptyAndNull(): void
    {
        [$model] = $this->makeModel([
            'get_sequence' => [
                ['result_array' => [
                    ['full_name' => 'Alice Smith', 'dob' => '2010-06-21'],
                    ['full_name' => 'Bob Jones', 'dob' => '2011-06-21'],
                ]],
                ['result_array' => []],
                ['result_array' => null],
            ],
        ]);

        $this->assertCount(2, $model->getStudentBirthday());
        $this->assertSame([], $model->getStudentBirthday());
        $this->assertNull($model->getStudentBirthday());
    }

    public function testRepresentativeMethodsPropagateDatabaseExceptions(): void
    {
        [$countModel] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'count query failed',
        ]);
        try {
            $countModel->gettotalstaff(2);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('count query failed', $e->getMessage());
        }

        [$notificationModel] = $this->makeModel([
            'throw_on' => 'count_all_results',
            'throw_message' => 'notification count failed',
        ]);
        try {
            $notificationModel->branchNotificationCount(2);
            $this->fail('Expected exception was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('notification count failed', $e->getMessage());
        }
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(DashboardModel::class, DashboardModelDbFactory::make($dbConfig));
    }

    private function callNames(DashboardModelQueryBuilderDouble $db): array
    {
        return array_map(static fn(array $call): string => $call['method'], $db->calls);
    }
}
