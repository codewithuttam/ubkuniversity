<?php
declare(strict_types=1);

require_once __DIR__ . '/FrontofficeModelDbFactory.php';

final class HomeworkModelHarness
{
    public function __construct(
        public FrontofficeModelQueryBuilderDouble $db,
        public FrontofficeModelLoaderDouble $loader
    ) {
    }
}

final class HomeworkModelDbFactory
{
    public static function make(array $config = []): HomeworkModelHarness
    {
        $harness = FrontofficeModelDbFactory::make($config);

        return new HomeworkModelHarness($harness->db, $harness->loader);
    }
}
