<?php
declare(strict_types=1);

require_once __DIR__ . '/SdkControllerTestBase.php';
require_once APPPATH . 'controllers/api/sdk/Menus.php';

final class MenusTest extends SdkControllerTestBase
{
    public function testConstructorLoadsMenuModel(): void
    {
        $controller = $this->makeSdkController(Menus::class, $this->options());
        $this->assertInstanceOf(Menus::class, $controller);
        $this->assertNotNull($controller->MenuModel);
    }

    public function testIndexInvalidMethodSuccessEmptyEmployeeAndJwtFailure(): void
    {
        $options = $this->options();
        $options['server']['REQUEST_METHOD'] = 'GET';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(Menus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'menus invalid method');
        $this->assertSame(400, $decoded['status']);

        $options = $this->options();
        [$output, $thrown] = $this->invokeController($this->makeSdkController(Menus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'menus success');
        $this->assertSame('Success', $decoded['msg']);
        $this->assertCount(2, $decoded['data']);

        $options['MenuModel']['getMenuList'] = [];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(Menus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'menus empty');
        $this->assertSame([], $decoded['data']);

        $options = $this->options();
        $options['jwtData'] = ['role' => 'employee', 'ID' => 4, 'branchID' => 15];
        [$output, $thrown] = $this->invokeController($this->makeSdkController(Menus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'menus employee');
        $this->assertSame('Success', $decoded['msg']);

        $options['jwtExceptionMessage'] = 'Token invalid';
        [$output, $thrown] = $this->invokeController($this->makeSdkController(Menus::class, $options), 'index');
        $decoded = $this->assertJsonResponse($output, $thrown, 'menus jwt failure');
        $this->assertSame('Token invalid', $decoded['msg']);
    }

    private function options(): array
    {
        return [
            'server' => ['REQUEST_METHOD' => 'POST'],
            'headers' => ['Authorization' => 'Bearer token'],
            'jwtData' => ['role' => 'school', 'ID' => 15, 'branchID' => 15],
            'MenuModel' => [
                'getMenuList' => [
                    ['menu_id' => 1, 'label' => 'Dashboard'],
                    ['menu_id' => 2, 'label' => 'Students'],
                ],
                'getSubmenulist' => [
                    ['menu_id' => 11, 'label' => 'Overview'],
                ],
            ],
        ];
    }
}
