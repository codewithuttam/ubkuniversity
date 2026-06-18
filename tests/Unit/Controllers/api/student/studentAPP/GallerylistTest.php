<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseStudentAppTest.php';
require_once APPPATH . 'controllers/api/student/studentAPP/Gallerylist.php';

final class GallerylistTest extends StudentAppControllerBase
{
    public function testConstructorLoadsDependencies(): void
    {
        $controller = $this->makeStudentController(Gallerylist::class, $this->baseOptions());

        $this->assertInstanceOf(Gallerylist::class, $controller);
        $this->assertNotNull($controller->GalleryModel);
        $this->assertNotNull($controller->CommonModel);
    }

    public function testGalleryCategoryTableListRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryCategoryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryCategory invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testGalleryCategoryTableListReturnsCategories(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryCategoryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryCategory success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
    }

    public function testGalleryCategoryTableListReturnsEmptyDataset(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['CommonModel_callbacks']['fetch_all_table_new'] = static function (string $table, array $where) {
            if ($table === 'gallery_category') {
                return false;
            }

            return [];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryCategoryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryCategory empty');

        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGalleryCategoryTableListReturnsJwtFailure(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'token failed';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryCategoryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryCategory jwt');

        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGalleryCategoryTableListReturnsDatabaseException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['CommonModel_throws'] = ['fetch_all_table_new' => 'gallery category failed'];

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryCategoryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryCategory exception');

        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    public function testGalleryTableListRejectsInvalidRequestMethod(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'POST';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryTable invalid method');

        $this->assertSame(400, $decoded['status']);
        $this->assertSame(BAD_REQUEST, $decoded['message']);
    }

    public function testGalleryTableListReturnsRecords(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryTable success');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(2, $decoded['data']);
    }

    public function testGalleryTableListReturnsNoDataFound(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['CommonModel_callbacks']['fetch_all_table_new'] = static function (string $table, array $where) {
            if ($table === 'gallery') {
                return false;
            }

            return [
                ['id' => 1, 'name' => 'Annual Day'],
            ];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryTable empty');

        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testGalleryTableListSupportsMissingCategoryId(): void
    {
        $capturedWhere = [];
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        unset($options['get']['cat_id']);
        $options['CommonModel_callbacks']['fetch_all_table_new'] = static function (string $table, array $where) use (&$capturedWhere): array {
            if ($table === 'gallery') {
                $capturedWhere = $where;
                return [['id' => 91, 'title' => 'Image']];
            }

            return [];
        };

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryTable missing cat');

        $this->assertArrayHasKey('gal_cat_id', $capturedWhere);
        $this->assertNull($capturedWhere['gal_cat_id']);
        $this->assertSame('Success', $decoded['Status']);
    }

    public function testGalleryTableListReturnsJwtFailureAndInvalidBranchException(): void
    {
        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['jwtExceptionMessage'] = 'invalid token';

        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryTable jwt');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);

        $options = $this->baseOptions();
        $options['server']['REQUEST_METHOD'] = 'GET';
        $options['CommonModel_throws'] = ['fetch_all_table_new' => 'invalid branch'];
        [$output, $thrown] = $this->invokeController($this->makeStudentController(Gallerylist::class, $options), 'galleryTableList');
        $decoded = $this->assertJsonResponse($output, $thrown, 'galleryTable exception');
        $this->assertSame(INVALID_TOKEN, $decoded['message']);
    }

    private function baseOptions(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => [
                'Authorization' => 'Bearer student-token',
                'authorization' => 'Bearer student-token',
            ],
            'jwtData' => ['role' => 'student', 'ID' => 21, 'branchID' => 7, 'active_session' => 2025],
            'get' => ['cat_id' => 5],
            'CommonModel_callbacks' => [
                'fetch_all_table_new' => static function (string $table, array $where) {
                    if ($table === 'gallery_category') {
                        return [
                            ['id' => 1, 'name' => 'Annual Day'],
                            ['id' => 2, 'name' => 'Sports'],
                        ];
                    }

                    return [
                        ['id' => 11, 'title' => 'Annual Day Photo'],
                        ['id' => 12, 'title' => 'Sports Photo'],
                    ];
                },
            ],
        ];
    }
}
