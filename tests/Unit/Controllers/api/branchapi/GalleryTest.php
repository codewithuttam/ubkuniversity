<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BAD_REQUEST')) {
    define('BAD_REQUEST', 'BAD REQUEST');
}
if (!defined('REQUIRED_FIELD')) {
    define('REQUIRED_FIELD', 'REQUIRED FIELD');
}
if (!defined('NO_DATA_FOUND')) {
    define('NO_DATA_FOUND', 'NO DATA FOUND');
}
if (!defined('INVALID_PAGE_NUMBER')) {
    define('INVALID_PAGE_NUMBER', 'INVALID PAGE NUMBER');
}
if (!defined('INVALID_TOKEN')) {
    define('INVALID_TOKEN', 'INVALID TOKEN');
}
if (!defined('PLEASE_TRY_AGAIN')) {
    define('PLEASE_TRY_AGAIN', 'PLEASE TRY AGAIN');
}

require_once APPPATH . 'controllers/api/branchapi/Gallery.php';

final class GalleryTest extends TestCase
{
    public function testConstructorInitializesJwtObject(): void
    {
        $controller = new Gallery();
        $this->assertInstanceOf(CreatorJwt::class, $controller->objOfJwt);
    }

    public static function publicMethodProvider(): array
    {
        $ref = new ReflectionClass(Gallery::class);
        $out = [];
        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== Gallery::class) {
                continue;
            }
            if ($method->getName() === '__construct') {
                continue;
            }
            $out[] = [$method->getName()];
        }
        return $out;
    }

    public static function authMethodProvider(): array
    {
        return array_values(array_filter(self::publicMethodProvider(), static function (array $row): bool {
            return $row[0] !== 'upload_galleryimage';
        }));
    }

    public static function employeeRoleMethodProvider(): array
    {
        return [
            ['addgallery'],
            ['galleryTableList'],
            ['getgallerycategoryList'],
            ['getgalleryDatabyID'],
            ['addgalleryCategory'],
            ['getGalleryCatDropdown'],
            ['gallerycategoryTableList'],
            ['getGallerycatDatabyID'],
        ];
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodSmokeSuccessProducesJson(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jsonInput' => $this->defaultJson(),
            'jwtData' => $this->defaultJwtData(),
        ]);

        $this->setFilesForMethod($methodName, true);

        ob_start();
        $controller->{$methodName}(...$this->buildArgs($methodName));
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Smoke success did not produce JSON for {$methodName}: {$output}");
        $this->assertIsArray(json_decode($output, true));
    }

    /**
     * @dataProvider authMethodProvider
     */
    public function testEachAuthProtectedMethodHandlesJwtFailure(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer invalid'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jsonInput' => $this->defaultJson(),
            'jwtThrows' => true,
        ]);

        $this->setFilesForMethod($methodName, true);

        ob_start();
        $controller->{$methodName}(...$this->buildArgs($methodName));
        $output = (string) ob_get_clean();

        $this->assertJson($output, "JWT failure did not produce JSON for {$methodName}: {$output}");
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('message', $decoded);
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodRejectsInvalidRequestMethod(string $methodName): void
    {
        $expected = $this->guessRequestMethod($methodName);
        $invalid = $expected === 'GET' ? 'POST' : 'GET';

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $invalid],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jsonInput' => $this->defaultJson(),
            'jwtData' => $this->defaultJwtData(),
        ]);

        $this->setFilesForMethod($methodName, false);

        ob_start();
        $controller->{$methodName}(...$this->buildArgs($methodName));
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Invalid request method did not produce JSON for {$methodName}: {$output}");
        $decoded = json_decode($output, true);
        $this->assertSame(400, $decoded['status']);
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesDatabaseFailure(string $methodName): void
    {
        $controller = $this->makeController(array_merge([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jsonInput' => $this->defaultJson(),
            'jwtData' => $this->defaultJwtData(),
        ], $this->dbFailureOverridesFor($methodName)));

        $this->setFilesForMethod($methodName, false);

        ob_start();
        $controller->{$methodName}(...$this->buildArgs($methodName));
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Database failure did not produce JSON for {$methodName}: {$output}");
        $this->assertIsArray(json_decode($output, true));
    }

    /**
     * @dataProvider publicMethodProvider
     */
    public function testEachPublicMethodHandlesEmptyInput(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $this->blankGet(),
            'post' => $this->blankPost(),
            'jsonInput' => $this->blankJson(),
            'jwtData' => $this->defaultJwtData(),
        ]);

        $this->setFilesForMethod($methodName, false);

        ob_start();
        $controller->{$methodName}(...$this->buildArgs($methodName));
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Empty input did not produce JSON for {$methodName}: {$output}");
        $this->assertIsArray(json_decode($output, true));
    }

    /**
     * @dataProvider employeeRoleMethodProvider
     */
    public function testEmployeeRoleBranchesProduceJson(string $methodName): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => $this->guessRequestMethod($methodName)],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => $this->defaultGet(),
            'post' => $this->defaultPost(),
            'jsonInput' => $this->defaultJson(),
            'jwtData' => ['role' => 'employee', 'ID' => 99, 'branchID' => 7],
        ]);

        $this->setFilesForMethod($methodName, true);

        ob_start();
        $controller->{$methodName}(...$this->buildArgs($methodName));
        $output = (string) ob_get_clean();

        $this->assertJson($output, "Employee role branch did not produce JSON for {$methodName}: {$output}");
        $this->assertIsArray(json_decode($output, true));
    }

    public function testAddGalleryRejectsMalformedImagePayload(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => array_merge($this->defaultPost(), [
                'image' => 'not-json',
                'cat_id' => 5,
            ]),
            'jwtData' => $this->defaultJwtData(),
        ]);

        ob_start();
        $controller->addgallery();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('failed', $decoded['Status']);
        $this->assertSame(REQUIRED_FIELD, $decoded['msg']);
    }

    public function testEditGalleryDeletesOldImageWhenImageChanges(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gallery_edit_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);
        mkdir('uploads/branch/gallery/', 0777, true);
        file_put_contents('uploads/branch/gallery/old.jpg', 'x');

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jsonInput' => ['id' => 7, 'image' => 'new.jpg'],
            'jwtData' => $this->defaultJwtData(),
            'CommonModel.getimagebyID' => [['image' => 'old.jpg']],
            'CommonModel.data_update' => true,
        ]);

        ob_start();
        $controller->editgallery();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertFileDoesNotExist('uploads/branch/gallery/old.jpg');

        chdir($cwd ?: 'e:\\');
    }

    public function testDeleteGalleryDeletesExistingImageFile(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gallery_delete_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);
        mkdir('uploads/branch/gallery/', 0777, true);
        file_put_contents('uploads/branch/gallery/old.jpg', 'x');

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->defaultJwtData(),
            'CommonModel.getimagebyID' => [['image' => 'old.jpg']],
            'CommonModel.data_remove' => true,
        ]);

        ob_start();
        $controller->deletegallery(1);
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $this->assertFileDoesNotExist('uploads/branch/gallery/old.jpg');

        chdir($cwd ?: 'e:\\');
    }

    public function testGalleryCategoryTableListSupportsAllBranch(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'YES'],
            'jwtData' => $this->defaultJwtData(),
            'CommonModel.fetch_all_table_new' => [['id' => 1, 'gallery_name' => 'Event']],
        ]);

        ob_start();
        $controller->gallerycategoryTableList();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertCount(1, $decoded['data']);
    }

    public function testGalleryCategoryTableListCoversPaginationEdges(): void
    {
        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 3, 'per_page' => 10, 'all' => 'NO'],
            'jwtData' => ['role' => 'employee', 'ID' => 22, 'branchID' => 9],
            'CommonModel.fetch_all_table_RowCount' => 15,
        ]);

        ob_start();
        $controller->gallerycategoryTableList();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(INVALID_PAGE_NUMBER, $decoded['msg']);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'NO'],
            'jwtData' => ['role' => 'employee', 'ID' => 22, 'branchID' => 9],
            'CommonModel.fetch_all_table_RowCount' => 15,
            'CommonModel.fetch_all_table_Pagination' => false,
        ]);

        ob_start();
        $controller->gallerycategoryTableList();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'GET'],
            'headers' => ['Authorization' => 'Bearer token'],
            'get' => ['page' => 1, 'per_page' => 10, 'all' => 'NO'],
            'jwtData' => ['role' => 'employee', 'ID' => 22, 'branchID' => 9],
            'CommonModel.fetch_all_table_RowCount' => 0,
        ]);

        ob_start();
        $controller->gallerycategoryTableList();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame(NO_DATA_FOUND, $decoded['msg']);
    }

    public function testEditGalleryCategoryDeletesExistingLogoWhenChanged(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gallery_category_edit_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);
        mkdir('uploads/branch/gallery/', 0777, true);
        file_put_contents('uploads/branch/gallery/logo-old.jpg', 'x');

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'post' => ['id' => 5, 'logo' => 'logo-new.jpg', 'name' => 'Annual Day'],
            'jwtData' => $this->defaultJwtData(),
            'CommonModel.getimagebyID' => [['gallery_cat_logo' => 'logo-old.jpg']],
            'CommonModel.data_update' => true,
        ]);

        ob_start();
        $controller->editgallerycategory();
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertFileDoesNotExist('uploads/branch/gallery/logo-old.jpg');

        chdir($cwd ?: 'e:\\');
    }

    public function testDeleteGalleryCategoryDeletesExistingLogoFile(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gallery_category_delete_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);
        mkdir('uploads/branch/gallery/', 0777, true);
        file_put_contents('uploads/branch/gallery/logo-old.jpg', 'x');

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'DELETE'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => $this->defaultJwtData(),
            'CommonModel.getimagebyID' => [['gallery_cat_logo' => 'logo-old.jpg']],
            'CommonModel.data_remove' => true,
        ]);

        ob_start();
        $controller->deletegalleryCategory(1);
        $output = (string) ob_get_clean();

        $this->assertJson($output);
        $this->assertFileDoesNotExist('uploads/branch/gallery/logo-old.jpg');

        chdir($cwd ?: 'e:\\');
    }

    public function testUploadGalleryImageHandlesEmptyUploadFailureAndSuccess(): void
    {
        $cwd = getcwd();
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gallery_upload_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0777, true);
        chdir($tmp);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
        ]);

        $_FILES = ['file' => ['name' => '']];
        ob_start();
        $controller->upload_galleryimage();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertSame([], $decoded['data']);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'uploadDoUpload' => false,
        ]);
        $_FILES = ['file' => ['name' => 'photo.jpg']];
        ob_start();
        $controller->upload_galleryimage();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Failed', $decoded['Status']);
        $this->assertSame('Image upload failed', $decoded['msg']);

        $controller = $this->makeController([
            'server' => ['REQUEST_METHOD' => 'POST'],
            'uploadDoUpload' => true,
        ]);
        $_FILES = ['file' => ['name' => 'photo.jpg']];
        ob_start();
        $controller->upload_galleryimage();
        $output = (string) ob_get_clean();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertSame('Success', $decoded['Status']);
        $this->assertStringEndsWith('photo.jpg', $decoded['data']);

        chdir($cwd ?: 'e:\\');
    }

    private function makeController(array $options): Gallery
    {
        $controller = new class($options) extends Gallery {
            private array $options;

            public function __construct(array $options)
            {
                $this->options = $options;
                parent::__construct();
            }

            public function getJsonBody(): array
            {
                return $this->options['jsonInput'] ?? [];
            }
        };

        $controller->load = new GalleryFakeLoader($controller, $options);
        $controller->input = new GalleryFakeInput($options);
        $controller->objOfJwt = new GalleryFakeJwt($options);
        $controller->CommonModel = new GalleryFakeCommonModel($options);
        $controller->upload = new GalleryFakeUpload($options);

        return $controller;
    }

    private function buildArgs(string $methodName): array
    {
        $ref = new ReflectionMethod(Gallery::class, $methodName);
        $args = [];
        foreach ($ref->getParameters() as $param) {
            $args[] = 1;
        }
        return $args;
    }

    private function guessRequestMethod(string $methodName): string
    {
        $lower = strtolower($methodName);
        if (str_starts_with($lower, 'delete')) {
            return 'DELETE';
        }
        if (str_starts_with($lower, 'add') || str_starts_with($lower, 'edit') || str_starts_with($lower, 'upload')) {
            return 'POST';
        }
        return 'GET';
    }

    private function setFilesForMethod(string $methodName, bool $successfulUpload): void
    {
        if ($methodName === 'upload_galleryimage') {
            $_FILES = ['file' => ['name' => $successfulUpload ? 'gallery.jpg' : '']];
            return;
        }

        $_FILES = ['file' => ['name' => '']];
    }

    private function defaultJwtData(): array
    {
        return ['role' => 'school', 'ID' => 1, 'branchID' => 1];
    }

    private function defaultGet(): array
    {
        return [
            'id' => 1,
            'cat_id' => 5,
            'page' => 1,
            'per_page' => 10,
            'all' => 'NO',
        ];
    }

    private function blankGet(): array
    {
        return [
            'id' => 0,
            'cat_id' => '',
            'page' => 1,
            'per_page' => 10,
            'all' => 'NO',
        ];
    }

    private function defaultPost(): array
    {
        return [
            'id' => 1,
            'image' => json_encode(['first.jpg', 'second.jpg']),
            'cat_id' => 5,
            'name' => 'Sports Day',
            'logo' => 'logo.jpg',
        ];
    }

    private function blankPost(): array
    {
        return [
            'id' => 0,
            'image' => '',
            'cat_id' => '',
            'name' => '',
            'logo' => '',
        ];
    }

    private function defaultJson(): array
    {
        return [
            'id' => 1,
            'image' => 'updated.jpg',
        ];
    }

    private function blankJson(): array
    {
        return [
            'id' => 0,
            'image' => '',
        ];
    }

    private function dbFailureOverridesFor(string $methodName): array
    {
        return match ($methodName) {
            'addgallery', 'addgalleryCategory' => ['CommonModel.data_insert' => false],
            'editgallery', 'editgallerycategory' => ['CommonModel.data_update' => false],
            'galleryTableList', 'getgallerycategoryList' => ['CommonModel.fetch_all_table_new' => false],
            'getgalleryDatabyID', 'getGallerycatDatabyID' => ['CommonModel.getdatabyID' => false],
            'deletegallery', 'deletegalleryCategory' => ['CommonModel.data_remove' => false],
            'getGalleryCatDropdown' => ['CommonModel.commonDropdown' => false],
            'gallerycategoryTableList' => ['CommonModel.fetch_all_table_RowCount' => 1, 'CommonModel.fetch_all_table_Pagination' => false],
            'upload_galleryimage' => ['uploadDoUpload' => false],
            default => [],
        };
    }
}

final class GalleryFakeInput
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function server(string $key)
    {
        return $this->options['server'][$key] ?? null;
    }

    public function request_headers(): array
    {
        return $this->options['headers'] ?? [];
    }

    public function post(?string $key = null)
    {
        $post = $this->options['post'] ?? [];
        if ($key === null) {
            return $post;
        }
        return $post[$key] ?? null;
    }

    public function get(?string $key = null)
    {
        $get = $this->options['get'] ?? [];
        if ($key === null) {
            return $get;
        }
        return $get[$key] ?? null;
    }
}

final class GalleryFakeJwt
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function DecodeToken($token): array
    {
        if (!empty($this->options['jwtThrows'])) {
            throw new Exception('Invalid token');
        }
        return $this->options['jwtData'] ?? [];
    }
}

final class GalleryFakeLoader
{
    private Gallery $controller;
    private array $options;

    public function __construct(Gallery $controller, array $options)
    {
        $this->controller = $controller;
        $this->options = $options;
    }

    public function model(string $name): void {}

    public function helper(string $name): void {}

    public function library(string $name, array $params = []): void
    {
        if ($name === 'upload') {
            $this->controller->upload = new GalleryFakeUpload($this->options);
        }
    }
}

final class GalleryFakeUpload
{
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function do_upload(string $field): bool
    {
        return $this->options['uploadDoUpload'] ?? true;
    }

    public function initialize(array $config): void {}
}

final class GalleryFakeCommonModel
{
    public array $calls = [];
    private array $options;

    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function data_insert(string $table, array $data)
    {
        $this->calls[] = ['data_insert', $table, $data];
        return $this->options['CommonModel.data_insert'] ?? 1;
    }

    public function getimagebyID(string $field, string $table, array $where)
    {
        $this->calls[] = ['getimagebyID', $field, $table, $where];
        return $this->options['CommonModel.getimagebyID'] ?? [];
    }

    public function data_update(string $table, array $data, array $where)
    {
        $this->calls[] = ['data_update', $table, $data, $where];
        return $this->options['CommonModel.data_update'] ?? true;
    }

    public function fetch_all_table_new(string $table, array $where)
    {
        $this->calls[] = ['fetch_all_table_new', $table, $where];
        return $this->options['CommonModel.fetch_all_table_new'] ?? [['id' => 1]];
    }

    public function getdatabyID(string $table, array $where)
    {
        $this->calls[] = ['getdatabyID', $table, $where];
        return $this->options['CommonModel.getdatabyID'] ?? [['id' => 1]];
    }

    public function data_remove(string $table, array $where)
    {
        $this->calls[] = ['data_remove', $table, $where];
        return $this->options['CommonModel.data_remove'] ?? true;
    }

    public function commonDropdown(string $table, array $where, string $fields)
    {
        $this->calls[] = ['commonDropdown', $table, $where, $fields];
        return $this->options['CommonModel.commonDropdown'] ?? [['value' => 1, 'label' => 'Sports Day']];
    }

    public function fetch_all_table_RowCount(string $table, array $where)
    {
        $this->calls[] = ['fetch_all_table_RowCount', $table, $where];
        return $this->options['CommonModel.fetch_all_table_RowCount'] ?? 2;
    }

    public function fetch_all_table_Pagination(string $table, array $where, $limit, $offset)
    {
        $this->calls[] = ['fetch_all_table_Pagination', $table, $where, $limit, $offset];
        return $this->options['CommonModel.fetch_all_table_Pagination'] ?? [['id' => 1]];
    }
}
