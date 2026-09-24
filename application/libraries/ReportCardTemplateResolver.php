<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Resolves the marksheet_template assigned to a class via the existing,
 * live assign_templete table - the same table GeneralSettings/ExamModel's
 * templeteDetails_branch() already reads in production. This is a fresh,
 * minimal 2-table join rather than a reuse of templeteDetails_branch(),
 * which also pulls the unrelated template_details flag table we don't
 * need here: temp_json's own per-element "visible" flags are authoritative
 * for what a canvas-based template renders.
 */
class ReportCardTemplateResolver
{
    /** @var MY_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->database();
    }

    /**
     * @return array{template_id:int,name:string,temp_json:array<string,mixed>}
     * @throws InvalidArgumentException when the class has no assigned template,
     *         or the assigned template has no usable temp_json.
     */
    public function resolveForClass(int $classId): array
    {
        $row = $this->ci->db
            ->select('marksheet_template.id as template_id, marksheet_template.name, marksheet_template.temp_json')
            ->from('assign_templete')
            ->join('marksheet_template', 'marksheet_template.id = assign_templete.fk_template_id')
            ->where('assign_templete.class_id', $classId)
            ->limit(1)
            ->get()
            ->row_array();

        if (!$row) {
            throw new InvalidArgumentException(
                sprintf('No report-card template assigned to class %d.', $classId)
            );
        }

        $tempJson = trim((string) ($row['temp_json'] ?? ''));

        if ($tempJson === '') {
            throw new InvalidArgumentException(
                sprintf('Template "%s" (id %d) assigned to class %d has no temp_json configured.', $row['name'], (int) $row['template_id'], $classId)
            );
        }

        $decoded = json_decode($tempJson, true);

        if (!is_array($decoded)) {
            throw new InvalidArgumentException(
                sprintf('Template "%s" (id %d) has invalid temp_json.', $row['name'], (int) $row['template_id'])
            );
        }

        return [
            'template_id' => (int) $row['template_id'],
            'name' => (string) $row['name'],
            'temp_json' => $decoded
        ];
    }
}
