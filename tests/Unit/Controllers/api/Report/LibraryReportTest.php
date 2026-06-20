<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseReportControllerTest.php';
require_once APPPATH . 'controllers/api/report/LibraryReport.php';

final class LibraryReportTest extends BaseReportControllerTest
{
    public function testLibraryReportReturnsIssuedReturnedAndOverdueRows(): void
    {
        $GLOBALS['report_module_helper_results']['calculateLibaryFine'] = 35;

        [$decoded, , $status] = $this->invokeReport(LibraryReport::class, 'libraryReport', [
            'jwtData' => ['role' => 'admin', 'ID' => 10, 'branchID' => 24],
            'LibraryModel_callbacks' => [
                'libraryReport' => static function ($branchID) {
                    \PHPUnit\Framework\Assert::assertSame(24, $branchID);

                    return [
                        ['book_name' => 'Physics', 'is_returned' => 0, 'return_date' => '2000-01-01', 'perday_fine' => 5],
                        ['book_name' => 'Chemistry', 'is_returned' => 1, 'return_date' => '2099-01-01', 'perday_fine' => 5],
                    ];
                },
            ],
        ]);

        $this->assertSame(200, $status);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame(35, $decoded['data'][0]['late_fine']);
        $this->assertArrayNotHasKey('late_fine', $decoded['data'][1]);
    }

    public function testLibraryReportHandlesEmptyInvalidMethodAndException(): void
    {
        [$decoded, , $status] = $this->invokeReport(LibraryReport::class, 'libraryReport', [
            'LibraryModel' => ['libraryReport' => []],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        [$decoded, , $status] = $this->invokeReport(LibraryReport::class, 'libraryReport', [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);
        $this->assertSame(200, $status);
        $this->assertSame(BAD_REQUEST, $decoded['message']);

        [$decoded, , $status] = $this->invokeReport(LibraryReport::class, 'libraryReport', [
            'jwtExceptionMessage' => 'library token failed',
        ]);
        $this->assertSame(401, $status);
        $this->assertFalse($decoded['status']);
        $this->assertSame('library token failed', $decoded['message']);
    }
}
