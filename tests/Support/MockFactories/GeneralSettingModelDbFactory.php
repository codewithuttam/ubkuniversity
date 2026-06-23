<?php
declare(strict_types=1);

require_once __DIR__ . '/FrontofficeModelDbFactory.php';

final class GeneralSettingModelHarness
{
    public function __construct(
        public FrontofficeModelQueryBuilderDouble $db,
        public FrontofficeModelLoaderDouble $loader
    ) {
    }
}

final class GeneralSettingModelDbFactory
{
    public static function make(array $config = []): GeneralSettingModelHarness
    {
        $harness = FrontofficeModelDbFactory::make($config);

        return new GeneralSettingModelHarness($harness->db, $harness->loader);
    }
}
