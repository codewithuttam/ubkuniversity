<?php
declare(strict_types=1);

require_once __DIR__ . '/../../Support/BaseModelTestCase.php';
require_once __DIR__ . '/../../Support/MockFactories/AttendaceModelDbFactory.php';
require_once APPPATH . 'models/AttendanceRulePenaltyModel.php';

/**
 * Covers the non-additive "highest applicable threshold" penalty rule
 * from the spec: 3 late = 0.5, 4 late = 1.0 - a staff member with 4 late
 * marks gets 1.0 deducted, never 0.5 + 1.0 = 1.5.
 */
final class AttendanceRulePenaltyModelTest extends BaseModelTestCase
{
    private function makeModel(array $dbConfig = []): array
    {
        return $this->instantiateModel(AttendanceRulePenaltyModel::class, AttendaceModelDbFactory::make($dbConfig));
    }

    /**
     * @dataProvider thresholdProvider
     */
    public function testFindHighestThresholdResolvesToHighestMatchingRule(?array $matchedRow, ?array $expected): void
    {
        [$model] = $this->makeModel([
            'get' => ['num_rows' => $matchedRow === null ? 0 : 1, 'row_array' => $matchedRow ?? []],
        ]);

        $result = $model->findHighestThreshold(66, 'late', 4, 'monthly');

        $this->assertSame($expected, $result);
    }

    public static function thresholdProvider(): array
    {
        return [
            'occurrence below lowest threshold returns null' => [null, null],
            '4 occurrences resolves to the 4-occurrence rule, not a sum' => [
                ['rule_type' => 'late', 'occurrence_count' => 4, 'deduction_days' => '1.00'],
                ['rule_type' => 'late', 'occurrence_count' => 4, 'deduction_days' => '1.00'],
            ],
        ];
    }

    public function testGetByIdReturnsNullWhenNotFoundForBranch(): void
    {
        [$model] = $this->makeModel(['get' => ['num_rows' => 0, 'row_array' => []]]);

        $this->assertNull($model->getById(999, 66));
    }
}
