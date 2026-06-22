<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseMarketingControllerTest.php';
require_once APPPATH . 'controllers/api/marketing/Records.php';

final class RecordsTest extends BaseMarketingControllerTest
{
    public function testConstructorLoadsJwtAndModels(): void
    {
        $controller = $this->makeController(Records::class);

        $this->assertInstanceOf(Records::class, $controller);
        $this->assertInstanceOf(MarketingFakeJwt::class, $controller->objOfJwt);
        $this->assertInstanceOf(MarketingFakeModel::class, $controller->MarketingModel);
        $this->assertInstanceOf(MarketingFakeModel::class, $controller->CommonModel);
    }
}
