<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once APPPATH . 'models/GalleryModel.php';
require_once APPPATH . 'models/StaffModel.php';
require_once APPPATH . 'models/StoreModel.php';
require_once APPPATH . 'models/SuperAdminModel.php';
require_once APPPATH . 'models/TeacherAppModel.php';
require_once APPPATH . 'models/TransportModel.php';
require_once APPPATH . 'models/Voucher_model.php';

final class LegacyModelConstructorCoverageTest extends BaseModelTestCase
{
    /**
     * @dataProvider constructorModelsProvider
     */
    public function testConstructorLoadsDefaultDatabaseConnection(string $className): void
    {
        $db = new stdClass();
        [$model, $actualDb, $loader] = $this->instantiateModel($className, $db);

        $this->assertInstanceOf($className, $model);
        $this->assertSame($db, $actualDb);
        $this->assertSame($db, $model->db);
        $this->assertSame(1, $loader->databaseCalls);
    }

    public static function constructorModelsProvider(): array
    {
        return [
            'GalleryModel' => [GalleryModel::class],
            'StaffModel' => [StaffModel::class],
            'StoreModel' => [StoreModel::class],
            'SuperAdminModel' => [SuperAdminModel::class],
            'TeacherAppModel' => [TeacherAppModel::class],
            'TransportModel' => [TransportModel::class],
            'VoucherModel' => [VoucherModel::class],
        ];
    }
}
