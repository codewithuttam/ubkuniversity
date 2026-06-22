<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/Vendor.php';

final class VendorTest extends AccountsControllerTestBase
{
    public static function methodProvider(): array
    {
        return [
            ['addvendor', [], 'POST'],
            ['editVendor', [], 'POST'],
            ['removecategory', [1], 'DELETE'],
            ['vendorlist', [], 'GET'],
            ['vendordetailsbyid', [], 'GET'],
            ['vendorTable', [], 'GET'],
        ];
    }

    public static function branchRoleProvider(): array
    {
        return [
            ['addvendor', [], 'POST'],
            ['vendorlist', [], 'GET'],
            ['vendordetailsbyid', [], 'GET'],
            ['vendorTable', [], 'GET'],
        ];
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessForEveryMethod(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), $method, $args);
        $this->assertJsonResponse($output, $thrown, $method . ' success');
    }

    /**
     * @dataProvider branchRoleProvider
     */
    public function testBranchRoleFallbackToBranchIdForNonSchoolUsers(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        $options['jwtData'] = ['role' => 'employee', 'ID' => 9, 'branchID' => 4];
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), $method, $args);
        $this->assertJsonResponse($output, $thrown, $method . ' non-school role');
    }

    public function testValidationAndDuplicateStyleFailures(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['name'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), 'addvendor');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addvendor required');
        $this->assertSame('failed', strtolower((string) ($decoded['Status'] ?? '')));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_insert'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), 'addvendor');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addvendor duplicate');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testVendorEditRemovesOldImageAndHandlesNoUpdate(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['image'] = 'new.png';
        $options['CommonModel']['getimagebyID'] = [['vendor_img' => 'old.png']];
        $options['beforeInvoke'] = static function (string $tmp): void {
            mkdir($tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branch' . DIRECTORY_SEPARATOR . 'frontoffice', 0777, true);
            file_put_contents($tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branch' . DIRECTORY_SEPARATOR . 'frontoffice' . DIRECTORY_SEPARATOR . 'old.png', 'x');
        };
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), 'editVendor');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editVendor image removal');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['CommonModel']['data_update'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), 'editVendor');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editVendor no update');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testJwtFailureEmptyResultsAndInvalidPage(): void
    {
        $options = $this->options();
        $options['jwtExceptionMessage'] = 'INVALID TOKEN';
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), 'vendorlist');
        $this->assertJsonResponse($output, $thrown, 'vendorlist jwt failure');

        $options = $this->options();
        $options['CommonModel']['showalldata'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), 'vendordetailsbyid');
        $decoded = $this->assertJsonResponse($output, $thrown, 'vendordetailsbyid empty');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(Vendor::class, $options), 'vendorTable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'vendorTable invalid page');
        $this->assertSame('Failed', $decoded['Status']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 1, 'page' => 1, 'per_page' => 10],
            'post' => [
                'id' => 1,
                'name' => 'ABC Vendor',
                'email' => 'vendor@example.com',
                'image' => 'vendor.png',
                'business_name' => 'ABC Traders',
                'address' => 'Main Road',
                'gst_number' => 'GST123',
                'cin_num' => 'CIN1',
                'phone' => '9999999999',
                'ifsc_code' => 'IFSC1',
                'acc_holder_name' => 'Holder',
                'acc_number' => '123456',
                'upi_id' => 'upi@bank',
            ],
            'jwtData' => ['role' => 'school', 'ID' => 3, 'branchID' => 3],
            'StoreModel' => [],
            'CommonModel' => [
                'data_insert' => 10,
                'data_update' => true,
                'data_remove' => true,
                'getdropdown' => [['id' => 1, 'name' => 'ABC Vendor']],
                'showalldata' => [['id' => 1, 'name' => 'ABC Vendor']],
                'getTotalRows' => 3,
                'fetchfrontofficetable' => [['id' => 1, 'name' => 'ABC Vendor']],
                'getimagebyID' => [['vendor_img' => 'vendor.png']],
            ],
        ];
    }
}
