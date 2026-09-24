<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Writes into the EXISTING report_card_column_sources table (defined in
 * database/report_card_module.sql, read by the frozen
 * ReportCardColumnSourceResolver). This module reuses that table as-is
 * - it is the connection point between a template's "marks"-type
 * columns and a report-card exam's components; no separate mapping
 * table is introduced. Upsert mirrors ReportCardModel's parameterized
 * ON DUPLICATE KEY UPDATE style.
 */
class ReportCardColumnSourceModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function upsert(int $templateId, string $tableConfigKey, string $columnId, int $examId, string $rawField): void
    {
        $sql = 'INSERT INTO report_card_column_sources '
            . '(fk_template_id, table_config_key, column_id, fk_exam_id, raw_field) '
            . 'VALUES (?, ?, ?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE fk_exam_id = VALUES(fk_exam_id), raw_field = VALUES(raw_field)';

        $this->db->query($sql, [$templateId, $tableConfigKey, $columnId, $examId, $rawField]);
    }

    /**
     * @return array<string,array{fk_exam_id:int,raw_field:string}> column_id => source
     */
    public function listForTemplateTable(int $templateId, string $tableConfigKey): array
    {
        $rows = $this->db
            ->select('column_id, fk_exam_id, raw_field')
            ->from('report_card_column_sources')
            ->where('fk_template_id', $templateId)
            ->where('table_config_key', $tableConfigKey)
            ->get()
            ->result_array();

        $sources = [];
        foreach ($rows as $row) {
            $sources[(string) $row['column_id']] = [
                'fk_exam_id' => (int) $row['fk_exam_id'],
                'raw_field' => (string) $row['raw_field']
            ];
        }

        return $sources;
    }

    public function deleteForTemplateColumn(int $templateId, string $tableConfigKey, string $columnId): bool
    {
        $this->db->delete('report_card_column_sources', [
            'fk_template_id' => $templateId,
            'table_config_key' => $tableConfigKey,
            'column_id' => $columnId
        ]);

        return $this->db->affected_rows() > 0;
    }
}
