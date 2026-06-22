<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/FrontofficeModelDbFactory.php';
require_once APPPATH . 'models/FrontofficeModel.php';

final class FrontofficeModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDatabaseConnection(): void
    {
        [$model, $harness] = $this->makeModel();

        $this->assertInstanceOf(FrontofficeModel::class, $model);
        $this->assertSame($harness->db, $model->db);
        $this->assertSame(1, $harness->loader->databaseCalls);
        $this->assertSame(['', false], $harness->loader->databaseArgs[0]);
    }

    public function testCommonInsertFrontofficeReturnsInsertIdsForCurrentImplementation(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'insert_sequence' => [true, false, true, true],
                'insert_id_sequence' => [77, 0, 15, 9],
            ],
        ]);

        $this->assertSame(77, $model->common_insert_frontoffice('enquiry', ['name' => 'Alice']));
        $this->assertSame(0, $model->common_insert_frontoffice('enquiry', ['invalid' => tmpfile()]));
        $this->assertSame(15, $model->common_insert_frontoffice('enquiry', []));
        $this->assertSame(9, $model->common_insert_frontoffice('enquiry', null));

        $this->assertSame(
            [
                ['enquiry', ['name' => 'Alice']],
                ['enquiry', ['invalid' => $harness->db->insertedRows[1][1]['invalid']]],
                ['enquiry', []],
                ['enquiry', null],
            ],
            $harness->db->insertedRows
        );
    }

    public function testCommonInsertFrontofficeBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'insert', 'throw_message' => 'insert failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('insert failed');
        $model->common_insert_frontoffice('enquiry', ['name' => 'Alice']);
    }

    public function testUpdateFrontofficeReturnsTrueForSuccessFailureAndEdgeConditions(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'update_sequence' => [true, false, true],
            ],
        ]);

        $this->assertTrue($model->update_frontoffice('enquiry', ['status' => 'new'], ['id' => 5]));
        $this->assertTrue($model->update_frontoffice('enquiry', [], ['id' => null]));
        $this->assertTrue($model->update_frontoffice('enquiry', ['status' => 'missing'], ['id' => 9999]));

        $this->assertSame(
            [
                ['status' => 'new'],
                [],
                ['status' => 'missing'],
            ],
            $harness->db->setCalls
        );
        $this->assertCount(3, array_filter($harness->db->calls, static fn (array $call): bool => $call['method'] === 'update'));
    }

    public function testUpdateFrontofficeBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'update', 'throw_message' => 'update failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('update failed');
        $model->update_frontoffice('enquiry', ['status' => 'new'], ['id' => 5]);
    }

    public function testCommonDeleteReturnsAffectedRowsForSuccessAndMissingRecords(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'affected_rows_sequence' => [1, 0, 0],
            ],
        ]);

        $this->assertSame(1, $model->common_delete(5, 'complaint'));
        $this->assertSame(0, $model->common_delete(null, 'complaint'));
        $this->assertSame(0, $model->common_delete(9999, 'complaint'));

        $this->assertCount(3, array_filter($harness->db->calls, static fn (array $call): bool => $call['method'] === 'delete'));
    }

    public function testCommonDeleteBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'delete', 'throw_message' => 'delete failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('delete failed');
        $model->common_delete(5, 'complaint');
    }

    /**
     * @dataProvider dropdownMethodsProvider
     */
    public function testDropdownMethodsReturnRowsFalseAndNullVariants(
        string $method,
        array $args,
        string $expectedSelect,
        string $expectedTable,
        array $expectedWhere
    ): void {
        $rows = [
            ['value' => 1, 'label' => 'One'],
            ['value' => 2, 'label' => 'Two'],
        ];
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => $rows],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 1, 'result_array' => null],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->{$method}(...$args));
        $this->assertFalse($model->{$method}(...$args));
        $this->assertNull($model->{$method}(...$args));

        $this->assertCallRecorded($harness->db->calls, 'select', [$expectedSelect]);
        $this->assertCallRecorded($harness->db->calls, 'from', [$expectedTable]);
        $this->assertCallRecorded($harness->db->calls, 'where', $expectedWhere);
        $this->assertCallRecorded($harness->db->calls, 'order_by', ['id', 'ASC']);
    }

    /**
     * @dataProvider dropdownMethodsProvider
     */
    public function testDropdownMethodsBubbleDatabaseExceptions(
        string $method,
        array $args
    ): void {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'dropdown failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('dropdown failed');
        $model->{$method}(...$args);
    }

    public function testSearchAdmissionEnquiryReturnsRowsAndAppliesOptionalFilters(): void
    {
        $rows = [['id' => 1, 'status' => 'active']];
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => $rows],
                ],
            ],
        ]);

        $result = $model->searchadmissionEnquiry('2026-06-30', '2026-06-01', 'web', 'active', 7);

        $this->assertSame($rows, $result);
        $this->assertCallRecorded($harness->db->calls, 'where', ['source', 'web']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['status', 'active']);
    }

    public function testSearchAdmissionEnquirySkipsOptionalFiltersAndReturnsFalseWhenNoRowsExist(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertFalse($model->searchadmissionEnquiry('2026-06-30', '2026-06-01', '', '', 7));
        $this->assertCallNotRecorded($harness->db->calls, 'where', ['source', '']);
        $this->assertCallNotRecorded($harness->db->calls, 'where', ['status', '']);
    }

    public function testSearchAdmissionEnquiryBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'search failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('search failed');
        $model->searchadmissionEnquiry('2026-06-30', '2026-06-01', 'web', 'active', 7);
    }

    /**
     * @dataProvider listMethodsProvider
     */
    public function testListMethodsReturnRowsFalseAndNullVariants(
        string $method,
        array $args,
        array $expectedCalls
    ): void {
        $rows = [
            ['id' => 1, 'name' => 'Row One'],
            ['id' => 2, 'name' => 'Row Two'],
        ];
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => $rows],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 1, 'result_array' => null],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->{$method}(...$args));
        $this->assertFalse($model->{$method}(...$args));
        $this->assertNull($model->{$method}(...$args));

        foreach ($expectedCalls as $expectedCall) {
            $this->assertCallRecorded($harness->db->calls, $expectedCall['method'], $expectedCall['args']);
        }
    }

    /**
     * @dataProvider listMethodsProvider
     */
    public function testListMethodsBubbleDatabaseExceptions(string $method, array $args): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'list failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('list failed');
        $model->{$method}(...$args);
    }

    public function testGetTotalRowsMethodsReturnConfiguredCounts(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 3],
                    ['num_rows' => 0],
                    ['num_rows' => 4],
                ],
            ],
        ]);

        $this->assertSame(3, $model->getTotalRows('enquiry', 7));
        $this->assertSame(0, $model->getTotalRowsofrecivedispatch('postal_dispatch', 7, 'receive'));
        $this->assertSame(4, $model->getTotalRowsoftable('general_calls', 7, '2026-06-22'));

        $this->assertCallRecorded($harness->db->calls, 'from', ['enquiry']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['type', 'receive']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['follow_up_date', '2026-06-22']);
    }

    public function testGetTotalRowsMethodsBubbleDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'count failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('count failed');
        $model->getTotalRows('enquiry', 7);
    }

    public function testVisitorTableRowCountReturnsCountOrFalse(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 2, 'result_array' => [['id' => 1], ['id' => 2]]],
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertSame(2, $model->visitortablerowcount(4));
        $this->assertFalse($model->visitortablerowcount(4));

        $this->assertCallRecorded($harness->db->calls, 'join', ['visitors_purpose', 'visitors_purpose.id = visitors_book.purpose']);
    }

    public function testVisitorTableRowCountBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'visitor failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('visitor failed');
        $model->visitortablerowcount(4);
    }

    public function testGetTotalEnquiryRowsReturnsCountAndAppliesOptionalSourceFilter(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 5, 'result_array' => [['id' => 1]]],
                ],
            ],
        ]);

        $this->assertSame(5, $model->getTotalEnquiryRows(7, '2026-06-30', '2026-06-01', 'web', '10'));

        $this->assertCallRecorded($harness->db->calls, 'where', ['class', '10']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['source', 'web']);
        $this->assertCallRecorded($harness->db->calls, 'where', ['status', 'active']);
    }

    public function testGetTotalEnquiryRowsSkipsOptionalSourceFilterAndReturnsFalse(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 0, 'result_array' => []],
                ],
            ],
        ]);

        $this->assertFalse($model->getTotalEnquiryRows(7, '2026-06-30', '2026-06-01', '', '10'));
        $this->assertCallNotRecorded($harness->db->calls, 'where', ['source', '']);
    }

    public function testGetTotalEnquiryRowsBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'enquiry count failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('enquiry count failed');
        $model->getTotalEnquiryRows(7, '2026-06-30', '2026-06-01', 'web', '10');
    }

    public function testGetEnquirytableReturnsRowsAndAppliesOptionalSourceFilter(): void
    {
        $rows = [['id' => 8, 'source_name' => 'Website']];
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => $rows],
                ],
            ],
        ]);

        $result = $model->getEnquirytable(7, '2026-06-30', '2026-06-01', 'web', 5, 10, '12');

        $this->assertSame($rows, $result);
        $this->assertCallRecorded($harness->db->calls, 'where', ['enquiry.source', 'web']);
        $this->assertCallRecorded($harness->db->calls, 'join', ['source', 'source.id = enquiry.source']);
        $this->assertCallRecorded($harness->db->calls, 'limit', [10, 5]);
    }

    public function testGetEnquirytableSkipsOptionalSourceFilterAndReturnsFalseAndNull(): void
    {
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 1, 'result_array' => null],
                ],
            ],
        ]);

        $this->assertFalse($model->getEnquirytable(7, '2026-06-30', '2026-06-01', '', 0, 10, '12'));
        $this->assertNull($model->getEnquirytable(7, '2026-06-30', '2026-06-01', null, 0, 10, '12'));
        $this->assertCallNotRecorded($harness->db->calls, 'where', ['enquiry.source', '']);
    }

    public function testGetEnquirytableBubblesDatabaseExceptions(): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'enquiry table failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('enquiry table failed');
        $model->getEnquirytable(7, '2026-06-30', '2026-06-01', 'web', 0, 10, '12');
    }

    /**
     * @dataProvider currentDateMethodsProvider
     */
    public function testCurrentDateMethodsReturnRowsFalseAndNullVariants(
        string $method,
        array $args,
        array $expectedCalls
    ): void {
        $rows = [['id' => 5, 'follow_up_date' => '2026-06-22']];
        [$model, $harness] = $this->makeModel([
            'default' => [
                'get_sequence' => [
                    ['num_rows' => 1, 'result_array' => $rows],
                    ['num_rows' => 0, 'result_array' => []],
                    ['num_rows' => 1, 'result_array' => null],
                ],
            ],
        ]);

        $this->assertSame($rows, $model->{$method}(...$args));
        $this->assertFalse($model->{$method}(...$args));
        $this->assertNull($model->{$method}(...$args));

        foreach ($expectedCalls as $expectedCall) {
            $this->assertCallRecorded($harness->db->calls, $expectedCall['method'], $expectedCall['args']);
        }
    }

    /**
     * @dataProvider currentDateMethodsProvider
     */
    public function testCurrentDateMethodsBubbleDatabaseExceptions(string $method, array $args): void
    {
        [$model] = $this->makeModel([
            'default' => ['throw_on' => 'get', 'throw_message' => 'date failed'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('date failed');
        $model->{$method}(...$args);
    }

    public static function dropdownMethodsProvider(): array
    {
        return [
            'fetchalldropdown' => [
                'fetchalldropdown',
                ['complaint_type', 4],
                '*',
                'complaint_type',
                ['fk_branchID', 4],
            ],
            'complaint_type' => [
                'complaint_type',
                [4],
                'id as value,complaint_type as label',
                'complaint_type',
                ['fk_branchID', 4],
            ],
            'purposedropdown' => [
                'purposedropdown',
                [4],
                'id as value,visitors_purpose as label',
                'visitors_purpose',
                ['fk_branchID', 4],
            ],
            'referencedropdown' => [
                'referencedropdown',
                [4],
                'id as value,reference as label',
                'reference',
                ['fk_branchID', 4],
            ],
            'getSourceFrontOffice' => [
                'getSourceFrontOffice',
                [4],
                'id as value,source as label',
                'source',
                ['fk_branchID', 4],
            ],
        ];
    }

    public static function listMethodsProvider(): array
    {
        return [
            'fetchfrontofficetable' => [
                'fetchfrontofficetable',
                ['enquiry', 7, 5, 10],
                [
                    ['method' => 'from', 'args' => ['enquiry']],
                    ['method' => 'limit', 'args' => [10, 5]],
                    ['method' => 'order_by', 'args' => ['id', 'desc']],
                ],
            ],
            'fetchdispatchrecivetable' => [
                'fetchdispatchrecivetable',
                ['postal_dispatch', 7, 5, 10, 'receive'],
                [
                    ['method' => 'from', 'args' => ['postal_dispatch']],
                    ['method' => 'where', 'args' => ['type', 'receive']],
                    ['method' => 'limit', 'args' => [10, 5]],
                ],
            ],
            'fetchcomplainttable' => [
                'fetchcomplainttable',
                [7, 5, 10],
                [
                    ['method' => 'from', 'args' => ['complaint']],
                    ['method' => 'join', 'args' => ['complaint_type', 'complaint_type.id = complaint.complaint_type']],
                    ['method' => 'limit', 'args' => [10, 5]],
                ],
            ],
            'fetchenquirytable' => [
                'fetchenquirytable',
                [7, 5, 10],
                [
                    ['method' => 'from', 'args' => ['enquiry']],
                    ['method' => 'join', 'args' => ['source', 'source.id = enquiry.source']],
                    ['method' => 'order_by', 'args' => ['enquiry.id desc']],
                ],
            ],
            'fetchvisitortable' => [
                'fetchvisitortable',
                [7, 5, 10],
                [
                    ['method' => 'from', 'args' => ['visitors_book']],
                    ['method' => 'join', 'args' => ['visitors_purpose', 'visitors_purpose.id = visitors_book.purpose']],
                    ['method' => 'order_by', 'args' => ['visitors_book.id desc']],
                ],
            ],
            'frontofficeData' => [
                'frontofficeData',
                ['enquiry', 8, 7],
                [
                    ['method' => 'from', 'args' => ['enquiry']],
                    ['method' => 'where', 'args' => ['fk_branchID', 7]],
                    ['method' => 'where', 'args' => ['id', 8]],
                ],
            ],
        ];
    }

    public static function currentDateMethodsProvider(): array
    {
        return [
            'currentdateEnquiry' => [
                'currentdateEnquiry',
                [7, '2026-06-22'],
                [
                    ['method' => 'from', 'args' => ['enquiry']],
                    ['method' => 'where', 'args' => ['enquiry.follow_up_date', '2026-06-22']],
                    ['method' => 'join', 'args' => ['source', 'source.id = enquiry.source']],
                ],
            ],
            'currentdatecalls' => [
                'currentdatecalls',
                [7, '2026-06-22'],
                [
                    ['method' => 'from', 'args' => ['general_calls']],
                    ['method' => 'where', 'args' => ['follow_up_date', '2026-06-22']],
                ],
            ],
        ];
    }

    private function makeModel(array $config = []): array
    {
        $harness = FrontofficeModelDbFactory::make($config);
        $model = new FrontofficeModel();

        return [$model, $harness];
    }

    private function assertCallRecorded(array $calls, string $method, array $expectedArgsPrefix): void
    {
        foreach ($calls as $call) {
            if ($call['method'] !== $method) {
                continue;
            }

            $args = $call['args'];
            $matches = true;
            foreach ($expectedArgsPrefix as $index => $expectedArg) {
                if (!array_key_exists($index, $args) || $args[$index] !== $expectedArg) {
                    $matches = false;
                    break;
                }
            }

            if ($matches) {
                $this->assertTrue(true);
                return;
            }
        }

        $this->fail('Failed asserting that call "' . $method . '" with expected arguments was recorded.');
    }

    private function assertCallNotRecorded(array $calls, string $method, array $expectedArgsPrefix): void
    {
        foreach ($calls as $call) {
            if ($call['method'] !== $method) {
                continue;
            }

            $args = $call['args'];
            $matches = true;
            foreach ($expectedArgsPrefix as $index => $expectedArg) {
                if (!array_key_exists($index, $args) || $args[$index] !== $expectedArg) {
                    $matches = false;
                    break;
                }
            }

            if ($matches) {
                $this->fail('Failed asserting that call "' . $method . '" with expected arguments was not recorded.');
            }
        }

        $this->assertTrue(true);
    }
}
