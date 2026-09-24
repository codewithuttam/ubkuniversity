<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pure calculation logic for a template's tableConfigs entry: raw vs
 * weighted marks, group/report totals, percentage, grade and pass/fail.
 * Deliberately has no DB/CI dependency of its own (the grade lookup is
 * injected as a callable) so the calculation formulas can be unit tested
 * against plain array fixtures.
 *
 * Column "marks" carries both fullMarks (raw maximum) and weightage
 * (weighted maximum): weightedObtained = (rawObtained / fullMarks) *
 * weightage. computed_total_obtained/computed_total_full sum every
 * "marks" column across the WHOLE tableConfig regardless of group,
 * because a group is not required to expose its own computed_group_full
 * column (confirmed against the real template: the class-test group has
 * no group-subtotal column at all, so summing only "displayed" group
 * totals would silently drop its weightage from the report total).
 */
class ReportCardCalculationService
{
    /** @var callable(float $percentage): string */
    private $gradeResolver;

    /**
     * @param callable(float $percentage): string $gradeResolver
     */
    public function __construct(callable $gradeResolver)
    {
        $this->gradeResolver = $gradeResolver;
    }

    /**
     * @param array{columns:array<int,array<string,mixed>>,passThreshold?:float} $tableConfig
     * @param array<string,float> $rawMarksByColumnId column_id => raw obtained marks
     * @param array<string,string> $textByColumnId column_id => teacher-entered text (e.g. remarks)
     * @return array{columns:array<string,mixed>,totalObtained:float,totalFull:float}
     */
    public function computeSubjectRow(array $tableConfig, array $rawMarksByColumnId, array $textByColumnId = []): array
    {
        $columns = $tableConfig['columns'] ?? [];
        $passThreshold = (float) ($tableConfig['passThreshold'] ?? 0);

        [$values, $groupTotals, $totalObtained, $totalFull] = $this->computeMarksAndGroupTotals(
            $columns,
            $rawMarksByColumnId
        );

        $percentage = $this->percentageOf($totalObtained, $totalFull);

        foreach ($columns as $column) {
            $columnId = (string) ($column['id'] ?? '');
            $type = (string) ($column['type'] ?? '');
            $groupId = (string) ($column['groupId'] ?? '');

            if ($columnId === '' || $type === 'subject' || $type === 'marks') {
                continue;
            }

            $values[$columnId] = $this->computeDerivedColumn(
                $type,
                $textByColumnId[$columnId] ?? '',
                $groupTotals[$groupId] ?? ['obtained' => 0.0, 'full' => 0.0],
                $totalObtained,
                $totalFull,
                $percentage,
                $passThreshold
            );
        }

        return [
            'columns' => $values,
            'totalObtained' => $totalObtained,
            'totalFull' => $totalFull
        ];
    }

    /**
     * @param array<int,array{totalObtained:float,totalFull:float}> $subjectRows
     * @return array{obtained:float,fullMarks:float,percentage:float,grade:string,result:string}
     */
    public function computeOverall(array $subjectRows, float $passThreshold): array
    {
        $obtained = 0.0;
        $full = 0.0;

        foreach ($subjectRows as $row) {
            $obtained += (float) $row['totalObtained'];
            $full += (float) $row['totalFull'];
        }

        $percentage = $this->percentageOf($obtained, $full);

        return [
            'obtained' => $obtained,
            'fullMarks' => $full,
            'percentage' => round($percentage, 2),
            'grade' => ($this->gradeResolver)($percentage),
            'result' => $this->passFail($percentage, $passThreshold)
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<string,float> $rawMarksByColumnId
     * @return array{0:array<string,float>,1:array<string,array{obtained:float,full:float}>,2:float,3:float}
     */
    private function computeMarksAndGroupTotals(array $columns, array $rawMarksByColumnId): array
    {
        $values = [];
        $groupTotals = [];
        $totalObtained = 0.0;
        $totalFull = 0.0;

        foreach ($columns as $column) {
            if (($column['type'] ?? '') !== 'marks') {
                continue;
            }

            $columnId = (string) ($column['id'] ?? '');
            $groupId = (string) ($column['groupId'] ?? '');
            $fullMarks = (float) ($column['fullMarks'] ?? 0);
            $weightage = (float) ($column['weightage'] ?? 0);
            $raw = (float) ($rawMarksByColumnId[$columnId] ?? 0);
            $weighted = $fullMarks > 0 ? ($raw / $fullMarks) * $weightage : 0.0;

            $values[$columnId] = $raw;

            if (!isset($groupTotals[$groupId])) {
                $groupTotals[$groupId] = ['obtained' => 0.0, 'full' => 0.0];
            }
            $groupTotals[$groupId]['obtained'] += $weighted;
            $groupTotals[$groupId]['full'] += $weightage;

            $totalObtained += $weighted;
            $totalFull += $weightage;
        }

        return [$values, $groupTotals, $totalObtained, $totalFull];
    }

    /**
     * @param array{obtained:float,full:float} $groupTotal
     */
    private function computeDerivedColumn(
        string $type,
        string $textValue,
        array $groupTotal,
        float $totalObtained,
        float $totalFull,
        float $percentage,
        float $passThreshold
    ): mixed {
        return match ($type) {
            'computed_group_full' => $groupTotal['full'],
            'computed_group_grade' => ($this->gradeResolver)($this->percentageOf($groupTotal['obtained'], $groupTotal['full'])),
            'computed_total_obtained' => $totalObtained,
            'computed_total_full' => $totalFull,
            'computed_percentage' => round($percentage, 2),
            'computed_grade' => ($this->gradeResolver)($percentage),
            'computed_pass_fail' => $this->passFail($percentage, $passThreshold),
            'text' => $textValue,
            default => ''
        };
    }

    private function percentageOf(float $obtained, float $full): float
    {
        return $full > 0 ? ($obtained / $full) * 100 : 0.0;
    }

    private function passFail(float $percentage, float $passThreshold): string
    {
        return $percentage >= $passThreshold ? 'Pass' : 'Fail';
    }
}
