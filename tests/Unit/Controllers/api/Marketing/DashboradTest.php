<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseMarketingControllerTest.php';
require_once APPPATH . 'controllers/api/marketing/Dashborad.php';

final class DashboradTest extends BaseMarketingControllerTest
{
    public function testConstructorLoadsJwtAndModels(): void
    {
        $controller = $this->makeController(DashBoard::class);

        $this->assertInstanceOf(DashBoard::class, $controller);
        $this->assertInstanceOf(MarketingFakeJwt::class, $controller->objOfJwt);
        $this->assertInstanceOf(MarketingFakeModel::class, $controller->MarketingModel);
        $this->assertInstanceOf(MarketingFakeModel::class, $controller->CommonModel);
    }
}
