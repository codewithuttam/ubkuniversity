<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', __DIR__ . DIRECTORY_SEPARATOR);
}
if (!defined('APPPATH')) {
    define('APPPATH', dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR);
}

final class AuthHelperLoaderDouble
{
    public array $helpers = [];

    public function helper(string $name): void
    {
        $this->helpers[] = $name;
    }
}

if (!function_exists('show_error')) {
    function show_error(string $message, int $statusCode = 500): void
    {
        throw new RuntimeException($message, $statusCode);
    }
}

if (!function_exists('jwt_get_authorization_header')) {
    function jwt_get_authorization_header()
    {
        return $GLOBALS['auth_helper_authorization_header'] ?? null;
    }
}

if (!function_exists('jwt_validate_token')) {
    function jwt_validate_token($token = null, array $requiredClaims = [])
    {
        if (!empty($GLOBALS['auth_helper_jwt_exception'])) {
            throw new Exception((string) $GLOBALS['auth_helper_jwt_exception']);
        }

        return $GLOBALS['auth_helper_jwt_data'] ?? [];
    }
}

if (!function_exists('get_instance')) {
    function get_instance()
    {
        return $GLOBALS['auth_helper_ci'];
    }
}

require_once APPPATH . 'helpers/auth_helper.php';

/**
 * @runInSeparateProcess
 * @preserveGlobalState disabled
 */
final class AuthHelperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $ci = new stdClass();
        $ci->load = new AuthHelperLoaderDouble();
        $GLOBALS['auth_helper_ci'] = $ci;
        $GLOBALS['core_controller_instance'] = $ci;
        $GLOBALS['auth_helper_authorization_header'] = 'Bearer token';
        $GLOBALS['auth_helper_jwt_data'] = ['role' => 'school', 'ID' => 7, 'branchID' => 3];
        unset($GLOBALS['auth_helper_jwt_exception']);
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['auth_helper_ci'],
            $GLOBALS['core_controller_instance'],
            $GLOBALS['auth_helper_authorization_header'],
            $GLOBALS['auth_helper_jwt_data'],
            $GLOBALS['auth_helper_jwt_exception']
        );

        parent::tearDown();
    }

    public function testCheckAuthBranchStaffReturnsSchoolBranchData(): void
    {
        $result = checkAuthBranchStaff();

        $this->assertSame(7, $result['branchID']);
        $this->assertSame('', $result['staffID']);
        $this->assertSame('jwt_auth', $GLOBALS['auth_helper_ci']->load->helpers[0]);
    }

    public function testCheckAuthBranchStaffReturnsStaffBranchData(): void
    {
        $GLOBALS['auth_helper_jwt_data'] = ['role' => 'staff', 'ID' => 11, 'branchID' => 4];

        $result = checkAuthBranchStaff();

        $this->assertSame(4, $result['branchID']);
        $this->assertSame(11, $result['staffID']);
    }

    public function testCheckAuthBranchStaffThrowsWhenAuthorizationHeaderIsMissing(): void
    {
        $GLOBALS['auth_helper_authorization_header'] = null;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Authorization header missing');

        checkAuthBranchStaff();
    }

    public function testCheckAuthBranchStaffThrowsWhenJwtValidationFails(): void
    {
        $GLOBALS['auth_helper_jwt_exception'] = 'token expired';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unauthorized: token expired');

        checkAuthBranchStaff();
    }
}
