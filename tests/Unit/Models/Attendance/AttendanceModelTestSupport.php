<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../../Support/MockFactories/AttendaceModelDbFactory.php';
require_once APPPATH . 'models/AttendaceModel.php';

trait AttendanceModelTestSupport
{
    private function makeAttendanceModel(array $dbConfig = []): array
    {
        /** @var BaseModelTestCase $this */
        return $this->instantiateModel(AttendaceModel::class, AttendaceModelDbFactory::make($dbConfig));
    }

    private function callNames(AttendaceModelQueryBuilderDouble $db): array
    {
        return array_map(static fn (array $call): string => $call['method'], $db->calls);
    }

    private function resultConfig(
        int $numRows = 0,
        $resultArray = [],
        $row = null,
        $rowArray = []
    ): array {
        $config = ['num_rows' => $numRows, 'result_array' => $resultArray];

        if ($row !== null) {
            $config['row'] = $row;
        }

        if ($rowArray !== []) {
            $config['row_array'] = $rowArray;
        }

        return $config;
    }

    private function currentMonthContext(): array
    {
        $now = new DateTimeImmutable();

        return [
            'year' => (int) $now->format('Y'),
            'month' => (int) $now->format('m'),
            'today' => $now->format('Y-m-d'),
            'month_start' => $now->format('Y-m-01'),
        ];
    }
}
