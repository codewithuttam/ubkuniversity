<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/Expense.php';

final class ExpenseTest extends AccountsControllerTestBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeController(Expense::class, $this->options());
        $this->assertInstanceOf(Expense::class, $controller);
        $this->assertNotNull($controller->Expense_model);
        $this->assertNotNull($controller->accountingservice);
        $this->assertNotNull($controller->form_validation);
    }

    public function testIndexAndLedgersSuccess(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $this->options()), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index success');
        $this->assertSame('Success', $decoded['Status']);

        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $this->options()), 'ledgers');
        $decoded = $this->assertJsonResponse($output, $thrown, 'ledgers success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testSaveValidationFailureAndUploadSuccess(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['form_validation_run'] = false;
        $options['validation_errors'] = 'Amount required';
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save validation');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['upload_do_upload'] = true;
        $options['upload_data'] = ['file_name' => 'invoice.pdf'];
        $_FILES['attachment'] = ['name' => 'invoice.pdf'];
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'save', [], ['attachment' => ['name' => 'invoice.pdf']]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'save success');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testSaveTransactionFailureAndServiceException(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['db_trans_status'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save transaction failure');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['accountingservice_throws'] = ['createVoucher' => 'voucher failed'];
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'save');
        $decoded = $this->assertJsonResponse($output, $thrown, 'save service exception');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testViewAndDeleteFoundAndMissing(): void
    {
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $this->options()), 'view', [5]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'view success');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['Expense_model']['get_expense_by_id'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'view', [404]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'view missing');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'delete', [5]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete success');
        $this->assertSame('Success', $decoded['Status']);

        $options['Expense_model']['get_expense_by_id'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'delete', [404]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'delete missing');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testInvalidRequestAndUnauthorized(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'index invalid request');
        $this->assertSame(400, $decoded['status']);

        $options = $this->options();
        $options['jwtExceptionMessage'] = 'Unauthorized';
        [$output, $thrown] = $this->invokeController($this->makeController(Expense::class, $options), 'ledgers');
        $this->assertSame('', $output);
        $this->assertInstanceOf(Exception::class, $thrown);
        $this->assertSame('Unauthorized', $thrown->getMessage());
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10],
            'post' => [
                'expense_date' => '2026-01-10',
                'ledger_id' => 3,
                'payment_ledger_id' => 5,
                'amount' => 250.50,
                'narration' => 'Office expense',
                'payment_mode_id' => 1,
            ],
            'jwtData' => ['role' => 'school', 'ID' => 3, 'branchID' => 3],
            'Expense_model' => [
                'get_expenses' => [['id' => 1, 'amount' => 250.50]],
                'get_total_rows' => 1,
                'get_expense_ledgers' => [['id' => 3, 'name' => 'Stationery']],
                'get_payment_ledgers' => [['id' => 5, 'name' => 'Cash']],
                'insert_expense' => 5,
                'update_expense' => true,
                'get_expense_by_id' => ['id' => 5, 'amount' => 250.50],
                'delete_expense' => true,
            ],
            'accountingservice_returns' => ['createVoucher' => 11],
        ];
    }
}
