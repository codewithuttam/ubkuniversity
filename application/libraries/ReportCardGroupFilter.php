<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * One master template JSON is shared by every exam_type (periodic_test,
 * half_yearly, annual) - tableConfigs.subjectMarksTable.columns carries
 * all three groups' columns plus the group-agnostic ones (groupId "").
 * Shared by ReportCardDataService (filters before calculation) and
 * ReportCardRenderer (renders exactly what was filtered) so both sides
 * agree on which columns belong to a given exam_type without duplicating
 * the predicate.
 */
class ReportCardGroupFilter
{
    /**
     * @param array<int,array<string,mixed>> $columns
     * @return array<int,array<string,mixed>> only columns with groupId === "" (global) or === $examType
     */
    public function filterColumnsByExamType(array $columns, string $examType): array
    {
        return array_values(array_filter($columns, static function (array $column) use ($examType): bool {
            $groupId = (string) ($column['groupId'] ?? '');

            return $groupId === '' || $groupId === $examType;
        }));
    }

    /**
     * @param array<int,array<string,mixed>> $groups
     */
    public function groupExists(array $groups, string $examType): bool
    {
        foreach ($groups as $group) {
            if ((string) ($group['id'] ?? '') === $examType) {
                return true;
            }
        }

        return false;
    }
}
