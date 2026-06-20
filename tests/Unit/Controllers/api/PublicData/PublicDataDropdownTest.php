<?php
declare(strict_types=1);

require_once __DIR__ . '/BasePublicDataControllerTest.php';
require_once APPPATH . 'controllers/api/Public_data.php';

final class PublicDataDropdownTest extends BasePublicDataControllerTest
{
    public static function invalidMethodProvider(): array
    {
        return [
            ['getsourceDropdown'],
            ['referencedropdown'],
            ['classdropdown'],
            ['sectiondropdown'],
            ['categoryDropdown'],
            ['getAdmissionNumber'],
            ['getactiveSession'],
        ];
    }

    /**
     * @dataProvider invalidMethodProvider
     */
    public function testGetEndpointsRejectInvalidMethod(string $method): void
    {
        [$decoded] = $this->invokePublicData($method, [
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makePublicDataController(Public_data::class, $this->baseOptions());

        $this->assertInstanceOf(Public_data::class, $controller);
        $this->assertNotNull($controller->AcademyModel);
        $this->assertNotNull($controller->FrontofficeModel);
        $this->assertNotNull($controller->StudentModel);
        $this->assertNotNull($controller->FeesCollectionModel);
        $this->assertNotNull($controller->NotificationModel);
    }

    public function testSourceDropdownReturnsData(): void
    {
        [$decoded] = $this->invokePublicData('getsourceDropdown');

        $this->assertSame('Online', $decoded[0]['source']);
    }

    public function testSourceDropdownHandlesNoDataUnauthorizedAndJwtFailure(): void
    {
        [$decoded] = $this->invokePublicData('getsourceDropdown', [
            'FrontofficeModel' => ['getSourceFrontOffice' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);

        [$decoded] = $this->invokePublicData('getsourceDropdown', [
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('getsourceDropdown', [
            'jwtExceptionMessage' => 'token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('token failed', $decoded['message']);
    }

    public function testReferenceDropdownReturnsDataAndNoData(): void
    {
        [$decoded] = $this->invokePublicData('referencedropdown');
        $this->assertSame('Google', $decoded[0]['reference']);

        [$decoded] = $this->invokePublicData('referencedropdown', [
            'FrontofficeModel' => ['referencedropdown' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testReferenceDropdownHandlesUnauthorizedAndDatabaseFailure(): void
    {
        [$decoded] = $this->invokePublicData('referencedropdown', [
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('referencedropdown', [
            'FrontofficeModel_throws' => ['referencedropdown' => 'reference query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('reference query failed', $decoded['message']);
    }

    public function testClassDropdownReturnsDataAndNoData(): void
    {
        [$decoded] = $this->invokePublicData('classdropdown');
        $this->assertSame('10', $decoded[0]['class']);

        [$decoded] = $this->invokePublicData('classdropdown', [
            'AcademyModel' => ['classdropdownlist' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testClassDropdownHandlesUnauthorizedAndDatabaseFailure(): void
    {
        [$decoded] = $this->invokePublicData('classdropdown', [
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('classdropdown', [
            'AcademyModel_throws' => ['classdropdownlist' => 'class query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('class query failed', $decoded['message']);
    }

    public function testSectionDropdownReturnsDataAndNoData(): void
    {
        [$decoded] = $this->invokePublicData('sectiondropdown');
        $this->assertSame('A', $decoded[0]['section']);

        [$decoded] = $this->invokePublicData('sectiondropdown', [
            'AcademyModel' => ['searchsectionoftheClass' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('No section found', $decoded['msg']);
    }

    public function testSectionDropdownHandlesUnauthorizedAndDatabaseFailure(): void
    {
        [$decoded] = $this->invokePublicData('sectiondropdown', [
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('sectiondropdown', [
            'AcademyModel_throws' => ['searchsectionoftheClass' => 'section query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('section query failed', $decoded['message']);
    }

    public function testCategoryDropdownReturnsDataAndNoData(): void
    {
        [$decoded] = $this->invokePublicData('categoryDropdown');
        $this->assertSame('General', $decoded[0]['label']);

        [$decoded] = $this->invokePublicData('categoryDropdown', [
            'CommonModel' => ['commonDropdown' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testCategoryDropdownHandlesUnauthorizedAndDatabaseFailure(): void
    {
        [$decoded] = $this->invokePublicData('categoryDropdown', [
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('categoryDropdown', [
            'CommonModel_throws' => ['commonDropdown' => 'category query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('category query failed', $decoded['message']);
    }

    public function testGetAdmissionNumberReturnsSuccessAndMissingPrefix(): void
    {
        [$decoded] = $this->invokePublicData('getAdmissionNumber');
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame('ADM-2026-001', $decoded['data']);

        $GLOBALS['public_data_helper_results']['getnew_Admission_Number'] = null;
        [$decoded] = $this->invokePublicData('getAdmissionNumber');
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testGetAdmissionNumberHandlesUnauthorizedAndJwtFailure(): void
    {
        [$decoded] = $this->invokePublicData('getAdmissionNumber', [
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('getAdmissionNumber', [
            'jwtExceptionMessage' => 'admission token failed',
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('admission token failed', $decoded['message']);
    }

    public function testGetActiveSessionReturnsDataAndNoData(): void
    {
        [$decoded] = $this->invokePublicData('getactiveSession');
        $this->assertSame(2, $decoded[0]['value']);

        [$decoded] = $this->invokePublicData('getactiveSession', [
            'CommonModel' => ['commonDropdown' => false],
        ]);
        $this->assertSame('Failed', $decoded['Status']);
    }

    public function testGetActiveSessionHandlesUnauthorizedAndDatabaseFailure(): void
    {
        [$decoded] = $this->invokePublicData('getactiveSession', [
            'jwtData' => ['role' => 'student', 'ID' => 5, 'branchID' => 5],
        ]);
        $this->assertSame('Unauthorized', $decoded['Status']);

        [$decoded] = $this->invokePublicData('getactiveSession', [
            'CommonModel_throws' => ['commonDropdown' => 'session query failed'],
        ]);
        $this->assertFalse($decoded['status']);
        $this->assertSame('session query failed', $decoded['message']);
    }
}
