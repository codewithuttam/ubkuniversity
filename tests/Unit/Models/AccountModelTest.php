<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AccountModelDbFactory.php';
require_once APPPATH . 'models/Account_model.php';

final class AccountModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $db, $loader] = $this->makeModel();

        $this->assertInstanceOf(Account_model::class, $model);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public function testGetActiveAcademicYearReturnsRow(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 4, 'title' => '2026-27', 'status' => 'Active']],
        ]);

        $result = $model->get_active_academic_year(1);

        $this->assertSame(['id' => 4, 'title' => '2026-27', 'status' => 'Active'], $result);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'order_by', 'get']);
    }

    public function testGetActiveAcademicYearReturnsEmptyArrayWhenNoRowFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);

        $this->assertSame([], $model->get_active_academic_year());
    }

    public function testGetActiveAcademicYearReturnsNullWhenDatabaseReturnsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => null],
        ]);

        $this->assertNull($model->get_active_academic_year());
    }

    public function testGetActiveAcademicYearPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'academic year query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('academic year query failed');

        $model->get_active_academic_year();
    }

    public function testGenerateVoucherNoUsesJournalPrefixForFirstVoucher(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);

        $result = $model->generate_voucher_no('Journal', 5);

        $this->assertMatchesRegularExpression('/^JV-\d{8}-00001$/', $result);
        $this->assertSame([
            ['method' => 'select', 'args' => ['MAX(id) as last_id']],
            ['method' => 'where', 'args' => ['voucher_type', 'Journal']],
            ['method' => 'where', 'args' => ['branch_id', 5]],
            ['method' => 'get', 'args' => ['account_vouchers']],
        ], $db->calls);
    }

    public function testGenerateVoucherNoIncrementsExistingVoucherNumber(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => ['last_id' => 41]],
        ]);

        $result = $model->generate_voucher_no('Payment', 2);

        $this->assertMatchesRegularExpression('/^PV-\d{8}-00042$/', $result);
    }

    public function testGenerateVoucherNoDefaultsToJournalPrefixForUnknownType(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => ['last_id' => 7]],
        ]);

        $result = $model->generate_voucher_no('Unknown', 3);

        $this->assertMatchesRegularExpression('/^JV-\d{8}-00008$/', $result);
    }

    public function testGenerateVoucherNoHandlesNullDatabaseRow(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => null],
        ]);

        $result = $model->generate_voucher_no('Receipt', 8);

        $this->assertMatchesRegularExpression('/^RV-\d{8}-00001$/', $result);
    }

    public function testGenerateVoucherNoThrowsTypeErrorForMalformedPreviousVoucherData(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => ['last_id' => 'ABC']],
        ]);

        $this->expectException(TypeError::class);

        $model->generate_voucher_no('Contra', 8);
    }

    public function testGenerateVoucherNoPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'voucher query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('voucher query failed');

        $model->generate_voucher_no('Journal', 1);
    }

    public function testInsertVoucherReturnsInsertId(): void
    {
        [$model, $db] = $this->makeModel([
            'insert' => true,
            'insert_id' => 99,
        ]);

        $data = ['voucher_no' => 'JV-20260621-00099'];
        $result = $model->insert_voucher($data);

        $this->assertSame(99, $result);
        $this->assertSame([
            ['method' => 'insert', 'args' => ['account_vouchers', $data]],
            ['method' => 'insert_id', 'args' => []],
        ], $db->calls);
    }

    public function testInsertVoucherReturnsZeroWhenInsertFails(): void
    {
        [$model] = $this->makeModel([
            'insert' => false,
            'insert_id' => 0,
        ]);

        $this->assertSame(0, $model->insert_voucher([]));
    }

    public function testInsertVoucherPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'insert',
            'throw_message' => 'voucher insert failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('voucher insert failed');

        $model->insert_voucher(['voucher_no' => 'x']);
    }

    public function testInsertEntriesBuildsBatchPayloadAndReturnsInsertedCount(): void
    {
        [$model, $db] = $this->makeModel([
            'insert_batch' => 2,
        ]);

        $entries = [
            ['ledger_id' => 5, 'amount' => 100.5, 'entry_type' => 'debit', 'line_narration' => 'Fee'],
            ['ledger_id' => 6, 'amount' => 100.5, 'entry_type' => 'credit'],
        ];

        $result = $model->insert_entries($entries, 10);

        $expectedBatch = [
            ['voucher_id' => 10, 'ledger_id' => 5, 'amount' => 100.5, 'entry_type' => 'debit', 'line_narration' => 'Fee'],
            ['voucher_id' => 10, 'ledger_id' => 6, 'amount' => 100.5, 'entry_type' => 'credit', 'line_narration' => ''],
        ];

        $this->assertSame(2, $result);
        $this->assertSame([
            ['method' => 'insert_batch', 'args' => ['voucher_entries', $expectedBatch]],
        ], $db->calls);
    }

    public function testInsertEntriesSupportsSingleEntryInsertBatch(): void
    {
        [$model] = $this->makeModel([
            'insert_batch' => 1,
        ]);

        $entries = [
            ['ledger_id' => 9, 'amount' => 500, 'entry_type' => 'debit', 'line_narration' => 'Single line'],
        ];

        $this->assertSame(1, $model->insert_entries($entries, 11));
    }

    public function testInsertEntriesReturnsZeroForEmptyEntries(): void
    {
        [$model, $db] = $this->makeModel([
            'insert_batch' => 0,
        ]);

        $this->assertSame(0, $model->insert_entries([], 12));
        $this->assertSame([
            ['method' => 'insert_batch', 'args' => ['voucher_entries', []]],
        ], $db->calls);
    }

    public function testInsertEntriesReturnsFalseWhenBatchInsertFails(): void
    {
        [$model] = $this->makeModel([
            'insert_batch' => false,
        ]);

        $entries = [
            ['ledger_id' => 1, 'amount' => 50, 'entry_type' => 'credit'],
        ];

        $this->assertFalse($model->insert_entries($entries, 13));
    }

    public function testInsertEntriesPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'insert_batch',
            'throw_message' => 'entry insert failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('entry insert failed');

        $model->insert_entries([
            ['ledger_id' => 1, 'amount' => 100, 'entry_type' => 'debit'],
        ], 14);
    }

    public function testLogTransactionReturnsTrueForSuccessfulInsert(): void
    {
        [$model, $db] = $this->makeModel([
            'insert' => true,
        ]);

        $data = ['voucher_id' => 1, 'action' => 'created'];
        $this->assertTrue($model->log_transaction($data));
        $this->assertSame([
            ['method' => 'insert', 'args' => ['account_transaction_logs', $data]],
        ], $db->calls);
    }

    public function testLogTransactionReturnsFalseWhenInsertFails(): void
    {
        [$model] = $this->makeModel([
            'insert' => false,
        ]);

        $this->assertFalse($model->log_transaction([]));
    }

    public function testLogTransactionPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'insert',
            'throw_message' => 'log insert failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('log insert failed');

        $model->log_transaction(['voucher_id' => 4]);
    }

    public function testGetSystemLedgersReturnsRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['result_array' => [['id' => 1], ['id' => 2]]],
        ]);

        $result = $model->get_system_ledgers(3);

        $this->assertCount(2, $result);
        $this->assertSame([
            ['method' => 'where', 'args' => ['is_system', 1]],
            ['method' => 'where', 'args' => ['branch_id', 3]],
            ['method' => 'get', 'args' => ['account_ledgers']],
        ], $db->calls);
    }

    public function testGetSystemLedgersReturnsEmptyArrayWhenNoRowsFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->get_system_ledgers(4));
    }

    public function testGetSystemLedgersPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'system ledgers query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('system ledgers query failed');

        $model->get_system_ledgers(5);
    }

    public function testGetPaymentModeIdByNameReturnsMatchedId(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 7, 'name' => 'Cash']],
        ]);

        $result = $model->get_payment_mode_id_by_name('Cash');

        $this->assertSame(7, $result);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'where', 'get']);
    }

    public function testGetPaymentModeIdByNameReturnsDefaultCashIdWhenNotFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);

        $this->assertSame(1, $model->get_payment_mode_id_by_name('Unknown'));
    }

    public function testGetPaymentModeIdByNameAllowsInactiveSearch(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 9]],
        ]);

        $result = $model->get_payment_mode_id_by_name('Card', false);

        $this->assertSame(9, $result);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'get']);
    }

    public function testGetPaymentModeIdByNameReturnsDefaultForNullDatabaseResponse(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => null],
        ]);

        $this->assertSame(1, $model->get_payment_mode_id_by_name(''));
    }

    public function testGetPaymentModeIdByNamePropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'payment mode query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('payment mode query failed');

        $model->get_payment_mode_id_by_name('Cash');
    }

    public function testGetLedgerByNameReturnsLedgerWithoutNatureFilter(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 11, 'name' => 'Fees']],
        ]);

        $result = $model->get_ledger_by_name('Fees');

        $this->assertSame(['id' => 11, 'name' => 'Fees'], $result);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'get']);
    }

    public function testGetLedgerByNameReturnsLedgerWithNatureFilter(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['row_array' => ['id' => 12, 'name' => 'Bank Fees']],
        ]);

        $result = $model->get_ledger_by_name('Bank Fees', 'expense');

        $this->assertSame(['id' => 12, 'name' => 'Bank Fees'], $result);
        $this->assertCallSequence($db, ['select', 'from', 'where', 'join', 'where', 'get']);
    }

    public function testGetLedgerByNameReturnsEmptyArrayWhenNotFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => []],
        ]);

        $this->assertSame([], $model->get_ledger_by_name('Missing'));
    }

    public function testGetLedgerByNameReturnsNullWhenDatabaseReturnsNull(): void
    {
        [$model] = $this->makeModel([
            'get' => ['row_array' => null],
        ]);

        $this->assertNull($model->get_ledger_by_name(''));
    }

    public function testGetLedgerByNamePropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'ledger query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ledger query failed');

        $model->get_ledger_by_name('Fees');
    }

    public function testGetFeeLedgersReturnsRows(): void
    {
        [$model, $db] = $this->makeModel([
            'get' => ['result_array' => [['id' => 1], ['id' => 2], ['id' => 3]]],
        ]);

        $result = $model->get_fee_ledgers(2);

        $this->assertCount(3, $result);
        $this->assertCallSequence($db, ['select', 'from', 'join', 'where', 'where', 'get']);
    }

    public function testGetFeeLedgersReturnsEmptyArrayWhenNoRowsFound(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => []],
        ]);

        $this->assertSame([], $model->get_fee_ledgers(2));
    }

    public function testGetFeeLedgersHandlesNullResultArrayAsEmptyDataset(): void
    {
        [$model] = $this->makeModel([
            'get' => ['result_array' => null],
        ]);

        $this->assertNull($model->get_fee_ledgers(2));
    }

    public function testGetFeeLedgersPropagatesDatabaseException(): void
    {
        [$model] = $this->makeModel([
            'throw_on' => 'get',
            'throw_message' => 'fee ledgers query failed',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('fee ledgers query failed');

        $model->get_fee_ledgers(2);
    }

    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(Account_model::class, AccountModelDbFactory::make($dbConfig));
    }

    private function assertCallSequence(AccountModelQueryBuilderDouble $db, array $expectedMethods): void
    {
        $actualMethods = array_map(static fn (array $call): string => $call['method'], $db->calls);
        $this->assertSame($expectedMethods, $actualMethods);
    }
}
