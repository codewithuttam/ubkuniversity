<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountsControllerTestBase.php';
require_once APPPATH . 'controllers/api/accounts/Product.php';

final class ProductTest extends AccountsControllerTestBase
{
    public static function methodProvider(): array
    {
        return [
            ['addproduct', [], 'POST'],
            ['editproduct', [], 'POST'],
            ['removeproduct', [1], 'DELETE'],
            ['productdropdown', [], 'GET'],
            ['productdropdownAccounts', [], 'GET'],
            ['getproductbyid', [], 'GET'],
            ['fetchproducttable', [], 'GET'],
            ['searchproductbyNameandBarcode', [], 'GET'],
            ['purchaseProduct', [], 'POST'],
            ['searchVendorbyName', [], 'GET'],
            ['getstoreSellReports', [], 'GET'],
            ['addStock', [], 'POST'],
        ];
    }

    /**
     * @dataProvider methodProvider
     */
    public function testSuccessForEveryRegularMethod(string $method, array $args, string $requestMethod): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = $requestMethod;
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), $method, $args);
        $this->assertJsonResponse($output, $thrown, $method . ' success');
    }

    public function testAddEditAndSearchFailures(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['name'] = '';
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'addproduct');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addproduct required');
        $this->assertSame('failed', strtolower((string) ($decoded['Status'] ?? '')));

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StoreModel']['addproduct'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'addproduct');
        $decoded = $this->assertJsonResponse($output, $thrown, 'addproduct duplicate');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['StoreModel']['fetchproduct'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'searchproductbyNameandBarcode');
        $decoded = $this->assertJsonResponse($output, $thrown, 'searchproductbyNameandBarcode empty');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testEditAndRemoveDeleteOldImageBranches(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post']['image'] = 'new.png';
        $options['CommonModel']['getimagebyID'] = [['image' => 'old.png']];
        $options['beforeInvoke'] = static function (string $tmp): void {
            mkdir($tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branch' . DIRECTORY_SEPARATOR . 'frontoffice', 0777, true);
            file_put_contents($tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branch' . DIRECTORY_SEPARATOR . 'frontoffice' . DIRECTORY_SEPARATOR . 'old.png', 'x');
        };
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'editproduct');
        $decoded = $this->assertJsonResponse($output, $thrown, 'editproduct delete image');
        $this->assertSame('Success', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'DELETE';
        $options['CommonModel']['getimagebyID'] = [['image' => 'old.png']];
        $options['beforeInvoke'] = static function (string $tmp): void {
            mkdir($tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branch' . DIRECTORY_SEPARATOR . 'frontoffice', 0777, true);
            file_put_contents($tmp . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branch' . DIRECTORY_SEPARATOR . 'frontoffice' . DIRECTORY_SEPARATOR . 'old.png', 'x');
        };
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'removeproduct', [1]);
        $decoded = $this->assertJsonResponse($output, $thrown, 'removeproduct delete image');
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testFetchTableInvalidPageAndEmptyProduct(): void
    {
        $options = $this->options();
        $options['get']['page'] = 0;
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'fetchproducttable');
        $decoded = $this->assertJsonResponse($output, $thrown, 'fetchproducttable invalid page');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['CommonModel']['showalldata'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'getproductbyid');
        $decoded = $this->assertJsonResponse($output, $thrown, 'getproductbyid empty');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testSellProductSuccessRequiredFailureAndJwtFailure(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['rawInput'] = json_encode([
            'arg' => [
                'product' => json_encode([['product_name' => 'Book', 'price' => 20, 'quantity' => 2]], JSON_THROW_ON_ERROR),
                'payment_type' => 'Cash',
                'student_id' => 10,
                'discount' => 5,
                'amount' => 40,
                'total_payable_amount' => 35,
                'attchement' => 'bill.png',
                'notes' => 'sale',
            ],
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'sellproduct');
        $decoded = $this->assertJsonResponse($output, $thrown, 'sellproduct success');
        $this->assertSame('Success', $decoded['Status']);

        $options['rawInput'] = json_encode([
            'arg' => [
                'product' => json_encode([['product_name' => 'Book', 'price' => 20, 'quantity' => 2]], JSON_THROW_ON_ERROR),
                'payment_type' => '',
                'student_id' => '',
            ],
        ], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'sellproduct');
        $decoded = $this->assertJsonResponse($output, $thrown, 'sellproduct required');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['jwtExceptionMessage'] = 'INVALID TOKEN';
        $options['rawInput'] = json_encode(['arg' => ['product' => '[]', 'payment_type' => 'Cash', 'student_id' => 1]], JSON_THROW_ON_ERROR);
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'sellproduct');
        $this->assertJsonResponse($output, $thrown, 'sellproduct jwt failure');
    }

    public function testPurchaseProductFailuresAndStockFailure(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['post'] = [];
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'purchaseProduct');
        $decoded = $this->assertJsonResponse($output, $thrown, 'purchaseProduct empty');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StoreModel']['productDetails'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'purchaseProduct');
        $decoded = $this->assertJsonResponse($output, $thrown, 'purchaseProduct missing product');
        $this->assertSame('Failed', $decoded['Status']);

        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'POST';
        $options['StoreModel']['addStock'] = false;
        [$output, $thrown] = $this->invokeController($this->makeController(Product::class, $options), 'addStock');
        $this->assertJsonResponse($output, $thrown, 'addStock failure');
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['id' => 1, 'page' => 1, 'per_page' => 10, 'name' => 'Book', 'barcode' => 'BAR1', 'vendor_id' => 5, 'type' => 'sale', 'class' => 1, 'section' => 1, 'student_id' => 10, 'duration' => 'monthly'],
            'post' => [
                'id' => 1,
                'name' => 'Book',
                'vendor_id' => 5,
                'fk_vendor_id' => 5,
                'fk_categoryID' => 2,
                'fk_sub_categoryID' => 3,
                'price' => 20,
                'quantity' => 5,
                'hsn_code' => 'HSN1',
                'description' => 'Book item',
                'image' => 'book.png',
                'barcode' => '',
                'unit' => 1,
                'product' => [['product_id' => 1, 'quantity' => 2, 'price' => 15]],
                'tran_date' => '2026-01-10',
                'remarks' => 'restock',
                'reference_no' => 'REF-1',
                'qty' => 3,
                'product_id' => 1,
            ],
            'jwtData' => ['role' => 'school', 'ID' => 4, 'branchID' => 4, 'active_session' => 2026],
            'StoreModel' => [
                'addproduct' => 10,
                'fetchProductTable' => [['id' => 1, 'name' => 'Book']],
                'fetchproduct' => [['id' => 1, 'name' => 'Book']],
                'sell_product' => 20,
                'productDetails' => [['quantity' => 10]],
                'getvendorbyNameBarcode' => [['id' => 5, 'name' => 'ABC Vendor']],
                'getstudentstoreRecipt' => [['receipt_id' => 100]],
                'getstudentSelling' => [['product_name' => 'Book']],
                'addStock' => true,
            ],
            'CommonModel' => [
                'getimagebyID' => [['image' => 'book.png']],
                'data_update' => true,
                'data_remove' => true,
                'getproductdropdownwithdata' => [['id' => 1, 'name' => 'Book']],
                'showalldata' => [['id' => 1, 'name' => 'Book']],
                'getTotalRows' => 4,
                'data_insert' => true,
            ],
            'AccountsModel' => [
                'getproductdropdownwithdataAccounts' => [['id' => 1, 'name' => 'Book']],
            ],
            'Account_model' => [
                'get_payment_mode_id_by_name' => 1,
                'get_ledger_by_name' => ['id' => 2],
            ],
            'accountingservice_returns' => ['createVoucher' => 99],
        ];
    }
}
