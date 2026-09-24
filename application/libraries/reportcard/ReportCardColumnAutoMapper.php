<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Auto-fills report_card_column_sources rows that saveTemplateMapping was
 * never called for, so a template shared across exam_types (e.g. one
 * subjectMarksTable carrying periodic_test + half_yearly + annual columns
 * in the same tableConfig) doesn't require a manual mapping step for every
 * column before readiness/generation can proceed.
 *
 * Matching is by exact, punctuation/case-insensitive text: a column's
 * title must equal one (and only one) of this exam's active components'
 * name or code. Only columns whose groupId is common ("") or equals this
 * exam's own exam_type are considered - a half_yearly column is never
 * auto-mapped from a periodic_test exam's components, even on a name
 * collision. Ambiguous (matches >1 component) or unmatched columns are
 * left unmapped for the existing manual saveTemplateMapping flow.
 */
class ReportCardColumnAutoMapper
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('reportcard/ReportCardColumnSourceModel', 'ReportCardColumnSourceModel');
    }

    /**
     * @param array<int,array<string,mixed>> $markColumns tableConfig "marks"-type columns (id, title, groupId)
     * @param array<string,array{fk_exam_id:int,raw_field:string}> $existingSources already-mapped column_id => source
     * @param array<int,array<string,mixed>> $components this exam's components (name, code, raw_field, status)
     * @return array<string,array{fk_exam_id:int,raw_field:string}> column_id => source, newly written mappings only
     */
    public function autoMap(
        int $templateId,
        string $tableConfigKey,
        array $markColumns,
        array $existingSources,
        int $examLegacyId,
        string $examType,
        array $components
    ): array {
        $written = [];

        if ($examLegacyId <= 0) {
            return $written;
        }

        foreach ($markColumns as $column) {
            $columnId = (string) ($column['id'] ?? '');
            if ($columnId === '' || isset($existingSources[$columnId])) {
                continue;
            }

            $groupId = (string) ($column['groupId'] ?? '');
            if ($groupId !== '' && $groupId !== $examType) {
                continue;
            }

            $rawField = $this->matchComponent((string) ($column['title'] ?? $columnId), $components);
            if ($rawField === null) {
                continue;
            }

            $this->ci->ReportCardColumnSourceModel->upsert($templateId, $tableConfigKey, $columnId, $examLegacyId, $rawField);
            $written[$columnId] = ['fk_exam_id' => $examLegacyId, 'raw_field' => $rawField];
        }

        return $written;
    }

    /**
     * @param array<int,array<string,mixed>> $components
     */
    private function matchComponent(string $columnTitle, array $components): ?string
    {
        $needle = $this->normalize($columnTitle);
        if ($needle === '') {
            return null;
        }

        $matches = [];
        foreach ($components as $component) {
            if ((string) ($component['status'] ?? 'active') !== 'active') {
                continue;
            }

            $name = $this->normalize((string) ($component['name'] ?? ''));
            $code = $this->normalize((string) ($component['code'] ?? ''));

            if ($needle === $name || $needle === $code) {
                $matches[(string) $component['raw_field']] = true;
            }
        }

        return count($matches) === 1 ? array_key_first($matches) : null;
    }

    private function normalize(string $value): string
    {
        return strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', $value));
    }
}
