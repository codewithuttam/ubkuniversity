<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/MockFactories/CommonModelDbFactory.php';

if (!class_exists('CI_Model', false)) {
    class CI_Model
    {
        private array $dynamic = [];

        public function __construct()
        {
        }

        public function __get(string $name)
        {
            return $this->dynamic[$name] ?? ($GLOBALS['ci_model_services'][$name] ?? null);
        }

        public function __set(string $name, $value): void
        {
            $this->dynamic[$name] = $value;
        }
    }
}

require_once APPPATH . 'models/CommonModel.php';

$query = $argv[1] ?? 'SELECT joined_rows';
$db = new CommonModelQueryBuilderDouble([
    'get' => [
        'num_rows' => 1,
        'result_array' => [['id' => 1]],
    ],
    'last_query' => $query,
]);

$master = new CommonModelQueryBuilderDouble();
$loader = new CommonModelLoaderDouble($db, $master, static fn (array $config) => new CommonModelQueryBuilderDouble([], $config['database'] ?? null));
$GLOBALS['common_model_ci_instance'] = (object) ['db' => $db, 'load' => $loader];
$GLOBALS['ci_model_services'] = ['db' => $db, 'load' => $loader];

$model = new CommonModel();
$model->withpaginationJoin('students', 'branch', 'branch.id = students.branch_id', ['students.is_active' => 1], 0, 10);
