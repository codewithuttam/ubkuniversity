<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once APPPATH . 'models/StudentAppModel.php';

final class StudentAppModelTest extends BaseModelTestCase
{
    public function testConstructLoadsDefaultAndMasterDatabaseConnections(): void
    {
        $db = new stdClass();
        [$model, $actualDb, $loader] = $this->instantiateModel(StudentAppModel::class, $db);
        $masterDbProperty = new ReflectionProperty(StudentAppModel::class, 'masterdb');
        $masterDbProperty->setAccessible(true);

        $this->assertInstanceOf(StudentAppModel::class, $model);
        $this->assertSame($db, $actualDb);
        $this->assertSame(2, $loader->databaseCalls);
        $this->assertSame($db, $masterDbProperty->getValue($model));
    }
}
