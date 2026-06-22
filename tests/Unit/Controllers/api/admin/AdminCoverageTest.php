<?php
declare(strict_types=1);

require_once __DIR__ . '/../accounts/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/admin/Admin.php';
require_once APPPATH . 'controllers/api/admin/AdminDashboard.php';
require_once APPPATH . 'controllers/api/admin/AdminInvoice.php';
require_once APPPATH . 'controllers/api/admin/AdminLogin.php';

final class AdminCoverageTest extends AccountsControllerTestBase
{
    public function testAdminConstructorsLoadDependencies(): void
    {
        $admin = $this->makeController(Admin::class, $this->adminOptions());
        $dashboard = $this->makeController(AdminDashboard::class, $this->dashboardOptions());
        $invoice = $this->makeController(AdminInvoice::class, $this->invoiceOptions());
        $login = $this->makeController(AdminLogin::class, $this->loginOptions());

        $this->assertInstanceOf(Admin::class, $admin);
        $this->assertInstanceOf(AdminDashboard::class, $dashboard);
        $this->assertInstanceOf(AdminInvoice::class, $invoice);
        $this->assertInstanceOf(AdminLogin::class, $login);
        $this->assertNotNull($admin->AdminModel);
        $this->assertNotNull($dashboard->AdminDashboardModel);
        $this->assertNotNull($invoice->AdminInvoiceModel);
        $this->assertNotNull($login->BranchModel);
    }

    public function testAdminAndAdminLoginRejectInvalidRequestMethods(): void
    {
        $options = $this->adminOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeController(Admin::class, $options), 'add_branch');
        $decoded = $this->assertJsonResponse($output, $thrown, 'Admin add_branch invalid method');
        $this->assertSame(400, $decoded['status']);

        $options = $this->loginOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeController(AdminLogin::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'AdminLogin index invalid method');
        $this->assertSame(400, $decoded['status']);
    }

    public function testAdminDashboardConstructorCoversDependencyLoading(): void
    {
        $controller = $this->makeController(AdminDashboard::class, $this->dashboardOptions());

        $this->assertInstanceOf(AdminDashboard::class, $controller);
        $this->assertNotNull($controller->ReportModel);
        $this->assertNotNull($controller->CommonModel);
        $this->assertNotNull($controller->AdminDashboardModel);
    }

    public function testAdminInvoiceReturnsInvoiceData(): void
    {
        $options = $this->invoiceOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeController(AdminInvoice::class, $options), 'invoice');
        $decoded = $this->assertJsonResponse($output, $thrown, 'AdminInvoice success');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('997331', $decoded['data']['order_details'][0]['hsn_no']);
    }

    private function adminOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer admin-token'],
            'post' => [],
            'get' => [],
            'jwtData' => ['role' => 'admin', 'ID' => 1, 'branchID' => 2, 'active_session' => 2025],
        ];
    }

    private function dashboardOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer admin-token'],
            'jwtData' => ['role' => 'admin', 'ID' => 1, 'branchID' => 2, 'active_session' => 2025],
            'ReportModel' => [
                'getincomeexpenseDonutChart' => ['Expense' => 20],
                'getincomeDonutChart' => ['Income' => 80],
            ],
            'AdminDashboardModel' => [],
        ];
    }

    private function invoiceOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer admin-token'],
            'jwtData' => ['role' => 'admin', 'ID' => 1, 'branchID' => 2, 'active_session' => 2025],
            'get' => ['receipt_id' => 99, 'branch_id' => 4],
            'AdminInvoiceModel' => [
                'fetchPayingMonthlyPayments' => [[
                    'fk_admin_id' => 1,
                    'cgst' => 9,
                    'sgst' => 9,
                    'igst' => 18,
                    'grand_total' => 118.40,
                ]],
                'getbuyerDetails' => [[
                    'fk_state_id' => 28,
                    'name' => 'Buyer',
                ]],
                'fetchMonthlyPaymentsInvoiceTable' => [
                    ['month' => 'Jun', 'amount' => 118.40],
                ],
            ],
        ];
    }

    private function loginOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer admin-token'],
            'post' => [],
            'get' => [],
        ];
    }
}
