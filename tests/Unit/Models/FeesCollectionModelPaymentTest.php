<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/FeesCollectionModelDbFactory.php';
require_once APPPATH . 'models/FeesCollectionModel.php';

// Mock transactionreceiptNumber function
if (!function_exists('transactionreceiptNumber')) {
    function transactionreceiptNumber($branchId): string
    {
        return 'RCPT-' . $branchId . '-' . time();
    }
}

final class FeesCollectionModelPaymentTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();
        $this->assertInstanceOf(FeesCollectionModel::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testCollectPaymentSuccess(): void
    {
        $emiId = 1;
        $studentId = 2;
        $collectFees = ['status' => 'paid'];

        [$model, $db] = $this->makeModel([
            'update' => true,
            'trans_status' => true
        ]);

        $result = $model->collect_payment($emiId, $studentId, $collectFees);
        $this->assertTrue($result);

        $this->assertTrue($this->hasCall($db, 'trans_start'));
        $this->assertTrue($this->hasCall($db, 'trans_strict'));
        $this->assertTrue($this->hasCall($db, 'update'));
        $this->assertTrue($this->hasCall($db, 'trans_commit'));
    }

    public function testCollectPaymentFailure(): void
    {
        $emiId = 1;
        $studentId = 2;
        $collectFees = ['status' => 'paid'];

        [$model, $db] = $this->makeModel([
            'update' => true,
            'trans_status' => false
        ]);

        $result = $model->collect_payment($emiId, $studentId, $collectFees);
        $this->assertFalse($result);

        $this->assertTrue($this->hasCall($db, 'trans_start'));
        $this->assertTrue($this->hasCall($db, 'trans_strict'));
        $this->assertTrue($this->hasCall($db, 'trans_rollback'));
    }

    public function testCollectPaymentReturnsFalseWhenUpdateFails(): void
    {
        $emiId = 1;
        $studentId = 2;
        $collectFees = ['status' => 'paid'];

        [$model, $db] = $this->makeModel([
            'update' => false,
        ]);

        $result = $model->collect_payment($emiId, $studentId, $collectFees);
        $this->assertFalse($result);

        $this->assertTrue($this->hasCall($db, 'trans_start'));
        $this->assertTrue($this->hasCall($db, 'trans_strict'));
        $this->assertTrue($this->hasCall($db, 'update'));
        $this->assertTrue($this->hasCall($db, 'trans_rollback'));
    }

    public function testCollectFessmasterPaymentSuccess(): void
    {
        $studentId = 1;
        $paymentReceipt = [
            'fk_branchID' => 1,
            'receipt_amount' => 1000,
            'receipt_date' => date('Y-m-d'),
            'role_type' => 'admission',
            'academy_session_id' => 1,
            'recived_by' => 1
        ];
        $feesData = [
            [
                'fess_type' => 'fess',
                'id' => 1,
                'session_id' => 1,
                'next_due_date' => date('Y-m-d'),
                'due_amount' => 500,
                'late_fine' => 0
            ],
            [
                'fess_type' => 'transport',
                'id' => 2,
                'session_id' => 1,
                'next_due_date' => date('Y-m-d'),
                'due_amount' => 500,
                'late_fine' => 0
            ]
        ];

        [$model, $db] = $this->makeModel([
            'insert' => true,
            'insert_id' => 101,
            'trans_status' => true
        ]);

        $result = $model->collectFessmasterPayment($studentId, $paymentReceipt, $feesData);
        $this->assertSame(101, $result);

        $this->assertTrue($this->hasCall($db, 'trans_start'));
        $this->assertTrue($this->hasCall($db, 'insert'));
        $this->assertTrue($this->hasCall($db, 'trans_commit'));
    }

    public function testCollectFessmasterPaymentRollback(): void
    {
        $studentId = 1;
        $paymentReceipt = [
            'fk_branchID' => 1,
            'receipt_amount' => 1000,
            'receipt_date' => date('Y-m-d'),
            'role_type' => 'admission',
            'academy_session_id' => 1,
            'recived_by' => 1
        ];
        $feesData = [];

        [$model, $db] = $this->makeModel([
            'insert' => true,
            'insert_id' => 101,
            'trans_status' => false
        ]);

        $result = $model->collectFessmasterPayment($studentId, $paymentReceipt, $feesData);
        $this->assertFalse($result);

        $this->assertTrue($this->hasCall($db, 'trans_rollback'));
    }

    public function testCollectFessmasterPaymentOnlineDetailsSuccess(): void
    {
        $studentId = 1;
        $paymentReceipt = [
            'fk_branchID' => 1,
            'receipt_amount' => 1000,
            'receipt_date' => date('Y-m-d'),
            'role_type' => 'admission',
            'academy_session_id' => 1,
            'recived_by' => 1
        ];
        $clientTxnId = 'TXN123456';

        [$model, $db] = $this->makeModel([
            'get' => [
                'result_array' => [
                    [
                        'order_id' => 'TXN123456',
                        'recipt_genrated' => 'NO',
                        'order_amount' => 1000,
                        'total_fine' => 0,
                        'fine_details' => '',
                        'due_amount' => 0,
                        'discount_amount' => 0,
                        'order_data' => json_encode([
                            ['fess_type' => 'fess', 'id' => 1, 'session_id' => 1, 'due_amount' => 1000, 'next_due_date' => date('Y-m-d'), 'late_fine' => 0]
                        ])
                    ]
                ]
            ],
            'insert_sequence' => [true, true, true, true],
            'insert_id' => 201,
            'update' => true,
            'affected_rows' => 1,
            'trans_status' => true
        ]);

        $result = $model->collectFessmasterPaymentOnlineDetails($studentId, $paymentReceipt, $clientTxnId);
        $this->assertIsArray($result);
        $this->assertSame(201, $result['receipt_id']);
    }

    public function testCollectFessmasterPaymentOnlineDetailsAlreadyClaimedWritesNothing(): void
    {
        // Another finalizer (webhook / return URL / verify) already claimed
        // the order: the claim UPDATE matches 0 rows, so no receipt may be
        // inserted - this is the duplicate-receipt race guard.
        [$model, $db] = $this->makeModel([
            'update' => true,
            'affected_rows' => 0,
            'trans_status' => true
        ]);

        $result = $model->collectFessmasterPaymentOnlineDetails(1, ['fk_branchID' => 1, 'receipt_amount' => 1000], 'TXN123456');

        $this->assertFalse($result);
        $this->assertTrue($this->hasCall($db, 'trans_rollback'));
        $this->assertFalse($this->hasCall($db, 'insert'));
    }

    public function testPartiallyPaidSuccess(): void
    {
        $studentId = 1;
        $paymentReceipt = [
            'fk_branchID' => 1,
            'receipt_amount' => 500,
            'receipt_date' => date('Y-m-d'),
            'role_type' => 'admission',
            'academy_session_id' => 1,
            'recived_by' => 1,
            'due_amount' => 500,
            'payment_status' => 'partial',
            'addmission_id' => 10
        ];

        [$model, $db] = $this->makeModel([
            'update' => true,
            'affected_rows' => 1,
            'insert' => true,
            'insert_id' => 301,
            'trans_status' => true
        ]);

        $result = $model->PartiallyPaid($studentId, $paymentReceipt, 1);
        $this->assertSame(301, $result);
    }

    public function testAddReceiptTransactionSuccess(): void
    {
        $paymentReceipt = [
            'fk_branchID' => 1,
            'receipt_amount' => 1000,
            'receipt_date' => date('Y-m-d'),
            'role_type' => 'admission',
            'academy_session_id' => 1,
            'recived_by' => 1,
            'fk_student_id' => 1
        ];

        [$model, $db] = $this->makeModel([
            'insert' => true,
            'insert_id' => 401,
            'trans_status' => true
        ]);

        $result = $model->add_receipt_transction($paymentReceipt);
        $this->assertSame(401, $result);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(FeesCollectionModel::class, FeesCollectionModelDbFactory::make($dbConfig));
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
