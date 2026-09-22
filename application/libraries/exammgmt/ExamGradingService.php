<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Grading scales and their bands. A band set must be non-empty, use
 * unique labels, have min <= max, and not overlap - so a percentage can
 * never resolve to two grades.
 */
class ExamGradingService
{
    public const SCALE_TYPES = ['scholastic', 'co_scholastic'];

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('exammgmt/ExamMgmtGradingModel', 'ExamMgmtGradingModel');
        $this->ci->load->database();
    }

    /**
     * @return array<string,mixed>
     */
    public function createScale(int $branchId, string $name, string $scaleType, array $bands = []): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('name is required.');
        }
        if (!in_array($scaleType, self::SCALE_TYPES, true)) {
            throw new InvalidArgumentException('scale_type must be one of: ' . implode(', ', self::SCALE_TYPES) . '.');
        }
        if ($this->ci->ExamMgmtGradingModel->scaleNameExists($branchId, $scaleType, $name)) {
            throw new InvalidArgumentException(sprintf('A %s scale named "%s" already exists.', $scaleType, $name));
        }
        if ($bands !== []) {
            $this->assertValidBands($bands);
        }

        $scaleId = $this->ci->ExamMgmtGradingModel->createScale($branchId, $name, $scaleType);
        if ($bands !== []) {
            $this->ci->ExamMgmtGradingModel->replaceBands($scaleId, $bands);
        }

        return $this->scale($scaleId, $branchId);
    }

    /**
     * @return array<string,mixed>
     */
    public function scale(int $scaleId, int $branchId): array
    {
        $scale = $this->ci->ExamMgmtGradingModel->findScale($scaleId, $branchId);
        if ($scale === null) {
            throw new InvalidArgumentException(sprintf('Grading scale %d not found.', $scaleId));
        }

        $scale['bands'] = $this->presentBands($this->ci->ExamMgmtGradingModel->bandsForScale($scaleId));

        return $scale;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listScales(int $branchId, ?string $scaleType): array
    {
        if ($scaleType !== null && !in_array($scaleType, self::SCALE_TYPES, true)) {
            throw new InvalidArgumentException('scale_type must be one of: ' . implode(', ', self::SCALE_TYPES) . '.');
        }

        $scales = $this->ci->ExamMgmtGradingModel->listScales($branchId, $scaleType);
        $bands = $this->ci->ExamMgmtGradingModel->bandsForScales(array_map(static fn (array $s): int => (int) $s['id'], $scales));

        return array_map(function (array $scale) use ($bands): array {
            $scale['bands'] = $this->presentBands($bands[(int) $scale['id']] ?? []);

            return $scale;
        }, $scales);
    }

    /**
     * @param array<int,array<string,mixed>> $bands
     * @return array<string,mixed>
     */
    public function saveBands(int $scaleId, int $branchId, array $bands): array
    {
        $this->scale($scaleId, $branchId);
        $this->assertValidBands($bands);
        $this->ci->ExamMgmtGradingModel->replaceBands($scaleId, $bands);

        return $this->scale($scaleId, $branchId);
    }

    public function deleteScale(int $scaleId, int $branchId): void
    {
        $this->scale($scaleId, $branchId);

        $usedByExam = $this->ci->db->from('exammgmt_exams')->where('fk_grading_scale_id', $scaleId)->count_all_results();
        $usedByArea = $this->ci->db->from('exammgmt_co_scholastic_areas')->where('fk_scale_id', $scaleId)->count_all_results();

        if ($usedByExam > 0 || $usedByArea > 0) {
            throw new InvalidArgumentException('This grading scale is in use by an exam or co-scholastic area and cannot be deleted.');
        }

        $this->ci->ExamMgmtGradingModel->deleteScale($scaleId, $branchId);
    }

    /**
     * @param array<int,array<string,mixed>> $bands
     */
    public function assertValidBands(array $bands): void
    {
        if ($bands === []) {
            throw new InvalidArgumentException('A grading scale needs at least one band.');
        }

        $labels = [];
        $ranges = [];

        foreach ($bands as $band) {
            $label = trim((string) ($band['grade_label'] ?? ''));
            if ($label === '' || mb_strlen($label) > 10) {
                throw new InvalidArgumentException('Every band needs a grade_label of 1-10 characters.');
            }
            if (isset($labels[mb_strtolower($label)])) {
                throw new InvalidArgumentException(sprintf('Grade label "%s" is used more than once.', $label));
            }
            $labels[mb_strtolower($label)] = true;

            if (!isset($band['min_value'], $band['max_value']) || !is_numeric($band['min_value']) || !is_numeric($band['max_value'])) {
                throw new InvalidArgumentException(sprintf('Band "%s": min_value and max_value must be numbers.', $label));
            }
            if ((float) $band['min_value'] > (float) $band['max_value']) {
                throw new InvalidArgumentException(sprintf('Band "%s": min_value cannot be greater than max_value.', $label));
            }

            $ranges[] = [(float) $band['min_value'], (float) $band['max_value'], $label];
        }

        usort($ranges, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        for ($i = 1, $count = count($ranges); $i < $count; $i++) {
            if ($ranges[$i][0] <= $ranges[$i - 1][1]) {
                throw new InvalidArgumentException(sprintf('Bands "%s" and "%s" overlap.', $ranges[$i - 1][2], $ranges[$i][2]));
            }
        }
    }

    /**
     * @param array<int,array<string,mixed>> $bands
     * @return array<int,array<string,mixed>>
     */
    private function presentBands(array $bands): array
    {
        return array_map(static fn (array $band): array => [
            'grade_label' => (string) $band['grade_label'],
            'min_value' => (float) $band['min_value'],
            'max_value' => (float) $band['max_value'],
            'remark' => $band['remark'] ?? null,
            'sort_order' => (int) $band['sort_order']
        ], $bands);
    }
}
