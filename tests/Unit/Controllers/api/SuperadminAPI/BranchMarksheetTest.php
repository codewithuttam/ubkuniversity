<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../Support/BaseControllerTestCase.php';
require_once APPPATH . 'controllers/api/SuperadminAPI/BranchMarksheet.php';

final class BranchMarksheetFakeJwt extends CreatorJwt
{
    public function __construct(private array $options = [])
    {
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        $callback = $this->options['jwtDecodeCallback'] ?? null;
        if (is_callable($callback)) {
            return (array) $callback($token);
        }

        return $this->options['jwtData'] ?? [
            'role' => 'superadmin',
            'ID' => 1,
            'branchID' => 99,
            'active_session' => 2025,
        ];
    }
}

final class BranchMarksheetFakeModel
{
    public array $calls = [];
    private array $sequences = [];

    public function __construct(private array $options, private string $name)
    {
        foreach ($options as $key => $value) {
            $prefix = $this->name . '_sequence_';
            if (str_starts_with($key, $prefix) && is_array($value)) {
                $this->sequences[substr($key, strlen($prefix))] = $value;
            }
        }
    }

    public function __call(string $method, array $arguments)
    {
        $this->calls[] = [$method, $arguments];

        $throwMap = $this->options[$this->name . '_throws'] ?? [];
        if (isset($throwMap[$method])) {
            throw new Exception((string) $throwMap[$method]);
        }

        $callbacks = $this->options[$this->name . '_callbacks'] ?? [];
        if (isset($callbacks[$method]) && is_callable($callbacks[$method])) {
            return $callbacks[$method](...$arguments);
        }

        if (isset($this->sequences[$method]) && $this->sequences[$method] !== []) {
            return array_shift($this->sequences[$method]);
        }

        $returns = $this->options[$this->name] ?? [];
        if (array_key_exists($method, $returns)) {
            return $returns[$method];
        }

        return null;
    }
}

class TestableBranchMarksheet extends BranchMarksheet
{
    public function setJwtDecoder(CreatorJwt $decoder): void
    {
        $this->objOfJwt = $decoder;
    }
}

final class BranchMarksheetTest extends BaseControllerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('NO_DATA_FOUND')) {
            define('NO_DATA_FOUND', 'NO DATA FOUND');
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($GLOBALS['ci_test_helper_calls']);
    }

    public function testConstructorInitializesModelsHelpersAndJwt(): void
    {
        $controller = $this->makeBranchMarksheetController();

        $this->assertInstanceOf(TestableBranchMarksheet::class, $controller);
        $this->assertInstanceOf(BranchMarksheetFakeJwt::class, $controller->objOfJwt);
        $this->assertInstanceOf(BranchMarksheetFakeModel::class, $controller->SuperAdminModel);
        $this->assertInstanceOf(BranchMarksheetFakeModel::class, $controller->CommonModel);
        $this->assertInstanceOf(BranchMarksheetFakeModel::class, $controller->AcademyModel);
        $this->assertInstanceOf(BranchMarksheetFakeModel::class, $controller->ExamModel);
        $this->assertInstanceOf(BranchMarksheetFakeModel::class, $controller->AdminInvoiceModel);
        $this->assertContains('main_helper', $controller->load->helpers);
        $this->assertContains('Generate_pdf_helper', $controller->load->helpers);
        $this->assertContains('Email_helper', $controller->load->helpers);
        $this->assertContains('Number_to_words_helper', $controller->load->helpers);
    }

    public function testClassdropdownlistReturnsBadRequestOnWrongMethod(): void
    {
        $controller = $this->makeBranchMarksheetController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        [$output, $thrown] = $this->invokeController($controller, 'classdropdownlist');

        $this->assertNull($thrown);
        $decoded = $this->decodeJsonOutput($output);
        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testClassdropdownlistHandlesNoDataAndMissingBranch(): void
    {
        $controller = $this->makeBranchMarksheetController([
            'get' => ['branchID' => null],
            'AcademyModel_callbacks' => [
                'classdropdownlist' => static function ($branchID) {
                    // superadmin + no ?branchID= -> 0 (branch ids are cast to int)
                    \PHPUnit\Framework\Assert::assertSame(0, $branchID);
                    return false;
                },
            ],
        ]);

        [$output, $thrown] = $this->invokeController($controller, 'classdropdownlist');

        $this->assertNull($thrown);
        $decoded = $this->decodeJsonOutput($output);
        $this->assertSame(400, http_response_code());
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testNonSuperadminCannotChooseAnotherBranch(): void
    {
        $asked = [];
        foreach ([
            [['role' => 'school', 'ID' => 7, 'branchID' => 7], 7],
            [['role' => 'staff', 'ID' => 31, 'branchID' => 8], 8],
        ] as [$jwtData, $ownBranch]) {
            $controller = $this->makeBranchMarksheetController([
                'jwtData' => $jwtData,
                'get' => ['branchID' => 999],
                'AcademyModel_callbacks' => [
                    'classdropdownlist' => static function ($branchID) use (&$asked) {
                        $asked[] = $branchID;
                        return false;
                    },
                ],
            ]);
            $this->invokeController($controller, 'classdropdownlist');
            $this->assertSame($ownBranch, end($asked));
        }
    }

    public function testClassdropdownlistReturnsClassListOnSuccess(): void
    {
        $output = $this->runBranchMarksheetSubprocess([
            'method' => 'classdropdownlist',
            'AcademyModel' => [
                'classdropdownlist' => [
                    ['value' => 1, 'label' => 'Class 1'],
                    ['value' => 2, 'label' => 'Class 2'],
                ],
            ],
        ]);

        $this->assertSame(json_encode([
            ['value' => 1, 'label' => 'Class 1'],
            ['value' => 2, 'label' => 'Class 2'],
        ]), $output);
    }

    public function testClassdropdownlistHandlesJwtFailure(): void
    {
        $output = $this->runBranchMarksheetSubprocess([
            'method' => 'classdropdownlist',
            'jwtExceptionMessage' => 'invalid token',
        ]);

        $this->assertSame(json_encode([
            'status' => false,
            'message' => 'invalid token',
        ]), $output);
    }

    public function testClassdropdownlistHandlesDatabaseException(): void
    {
        $output = $this->runBranchMarksheetSubprocess([
            'method' => 'classdropdownlist',
            'get' => ['branchID' => 'invalid'],
            'AcademyModel_throws' => ['classdropdownlist' => 'academy db failed'],
        ]);

        $this->assertSame(json_encode([
            'status' => false,
            'message' => 'academy db failed',
        ]), $output);
    }

    public function testExamdropdownReturnsBadRequestOnWrongMethod(): void
    {
        $controller = $this->makeBranchMarksheetController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        [$output, $thrown] = $this->invokeController($controller, 'examdropdown');

        $this->assertNull($thrown);
        $decoded = $this->decodeJsonOutput($output);
        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testExamdropdownReturnsExamListAndEmptyDataset(): void
    {
        $output = $this->runBranchMarksheetSubprocess([
            'method' => 'examdropdown',
            'ExamModel' => [
                'getExamdropdownsuperadmin' => [
                    ['value' => 10, 'label' => 'Final Exam'],
                ],
            ],
        ]);

        $this->assertSame(json_encode([
            ['value' => 10, 'label' => 'Final Exam'],
        ]), $output);
    }

    public function testExamdropdownHandlesNullResponse(): void
    {
        $output = $this->runBranchMarksheetSubprocess([
            'method' => 'examdropdown',
            'ExamModel' => ['getExamdropdownsuperadmin' => null],
        ]);

        $this->assertSame('null', $output);
    }

    public function testExamdropdownHandlesDatabaseException(): void
    {
        $output = $this->runBranchMarksheetSubprocess([
            'method' => 'examdropdown',
            'ExamModel_throws' => ['getExamdropdownsuperadmin' => 'exam db failed'],
        ]);

        $this->assertSame(json_encode([
            'status' => false,
            'message' => 'exam db failed',
        ]), $output);
    }

    private function makeBranchMarksheetController(array $options = []): TestableBranchMarksheet
    {
        $defaults = [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer branch-token'],
            'get' => ['branchID' => 44],
        ];
        $options = array_replace_recursive($defaults, $options);

        $GLOBALS['ci_test_model_factory'] = static function (string $name) use ($options) {
            return new BranchMarksheetFakeModel($options, $name);
        };

        $controller = new TestableBranchMarksheet();
        $controller->input = new CoreControllerFakeInput(
            $options['server'] ?? [],
            $options['headers'] ?? [],
            $options['get'] ?? [],
            $options['post'] ?? []
        );
        $controller->setJwtDecoder(new BranchMarksheetFakeJwt($options));

        return $controller;
    }

    private function runBranchMarksheetSubprocess(array $options): string
    {
        $payload = base64_encode(json_encode($options));
        $command = escapeshellarg(PHP_BINARY)
            . ' '
            . escapeshellarg('E:\\xampp\\htdocs\\easy_erp_multi_jwt\\tests\\Support\\SuperadminBranchMarksheetRunner.php')
            . ' '
            . escapeshellarg($payload);

        $output = shell_exec($command);
        $this->assertNotNull($output, 'Subprocess did not return output.');

        return trim((string) $output);
    }
}
