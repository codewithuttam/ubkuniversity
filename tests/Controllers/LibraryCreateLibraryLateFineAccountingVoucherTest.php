<?php

require_once __DIR__ . '/LibraryRange781To1267Base.php';

final class LibraryCreateLibraryLateFineAccountingVoucherTest extends LibraryRange781To1267TestCase
{
    private function invokeVoucherMethod($controller, array $args): ?int
    {
        $method = new ReflectionMethod(Library::class, 'createLibraryLateFineAccountingVoucher');
        $method->setAccessible(true);

        return $method->invokeArgs($controller, $args);
    }

    private function makeVoucherController(array $options = [])
    {
        $controller = $this->makeController([]);

        $controller->Account_model = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function get_payment_mode_id_by_name($name)
            {
                $this->calls[] = ['get_payment_mode_id_by_name', $name];
                return $this->options['paymentModeId'] ?? 1;
            }

            public function get_ledger_by_name($name, $type)
            {
                $this->calls[] = ['get_ledger_by_name', $name, $type];
                $map = $this->options['ledgerMap'] ?? [];
                return $map[$name] ?? false;
            }
        };

        $controller->accountingservice = new class($options) {
            public array $calls = [];
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function createVoucher(array $payload)
            {
                $this->calls[] = $payload;
                if (!empty($this->options['voucherExceptionMessage'])) {
                    throw new Exception((string) $this->options['voucherExceptionMessage']);
                }

                return $this->options['voucherResult'] ?? 501;
            }
        };

        return $controller;
    }

    public function testReturnsNullWhenAmountIsZero(): void
    {
        $controller = $this->makeVoucherController();

        $result = $this->invokeVoucherMethod($controller, [
            12,
            5,
            '2026-06-13',
            ['amount' => 0, 'member_id' => 8],
            ['receipt_no' => 'RCPT-1'],
            44,
        ]);

        $this->assertNull($result);
        $this->assertCount(0, $controller->accountingservice->calls);
    }

    public function testCreatesCashVoucherUsingCashLedgerAndNarration(): void
    {
        $controller = $this->makeVoucherController([
            'paymentModeId' => 7,
            'ledgerMap' => [
                'Main Cash Account' => ['id' => 101],
                'Main Bank Account' => ['id' => 202],
                'Fine Collection' => ['id' => 303],
            ],
            'voucherResult' => 901,
        ]);

        $result = $this->invokeVoucherMethod($controller, [
            12,
            5,
            '2026-06-13',
            ['amount' => '15.50', 'member_id' => 8, 'payment_type' => 'Cash'],
            ['receipt_no' => 'RCPT-15'],
            44,
        ]);

        $this->assertSame(901, $result);
        $payload = $controller->accountingservice->calls[0];
        $this->assertSame('Receipt', $payload['voucher_type']);
        $this->assertSame(7, $payload['payment_mode_id']);
        $this->assertSame('Library late fine: RCPT-15 - Student ID: 8', $payload['narration']);
        $this->assertSame(101, $payload['entries'][0]['ledger_id']);
        $this->assertEquals(15.50, $payload['entries'][0]['amount']);
        $this->assertSame(303, $payload['entries'][1]['ledger_id']);
    }

    public function testCreatesBankVoucherUsingFallbackLedgers(): void
    {
        $controller = $this->makeVoucherController([
            'paymentModeId' => 9,
            'ledgerMap' => [
                'Main Cash Account' => false,
                'Cash Account' => ['id' => 111],
                'Main Bank Account' => false,
                'State Bank of India' => ['id' => 222],
                'Fine Collection' => false,
            ],
            'voucherResult' => 777,
        ]);

        $result = $this->invokeVoucherMethod($controller, [
            12,
            5,
            '2026-06-13',
            ['amount' => '20', 'member_id' => 8, 'payment_type' => 'Card'],
            ['receipt_no' => 'RCPT-20'],
            45,
        ]);

        $this->assertSame(777, $result);
        $payload = $controller->accountingservice->calls[0];
        $this->assertSame(222, $payload['entries'][0]['ledger_id']);
        $this->assertSame(12, $payload['entries'][1]['ledger_id']);
        $this->assertSame('Cr', $payload['entries'][1]['entry_type']);
    }

    public function testReturnsNullWhenVoucherCreationThrowsException(): void
    {
        $controller = $this->makeVoucherController([
            'ledgerMap' => [
                'Main Cash Account' => ['id' => 101],
                'Main Bank Account' => ['id' => 202],
                'Fine Collection' => ['id' => 303],
            ],
            'voucherExceptionMessage' => 'Accounting failed',
        ]);

        $result = $this->invokeVoucherMethod($controller, [
            12,
            5,
            '2026-06-13',
            ['amount' => '20', 'member_id' => 8, 'payment_type' => 'Cash'],
            ['receipt_no' => 'RCPT-20'],
            45,
        ]);

        $this->assertNull($result);
        $this->assertCount(1, $controller->accountingservice->calls);
    }
}
