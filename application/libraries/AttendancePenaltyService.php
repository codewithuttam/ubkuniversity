<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * CRUD over attendance_rule_penalties (the configured thresholds).
 * AttendanceService::calculatePenalties() is the consumer that resolves
 * these thresholds against a staff member's monthly occurrence counts.
 */
class AttendancePenaltyService
{
    /** @var CI_Controller */
    protected $ci;

    private const VALID_RULE_TYPES = ['late', 'half_day', 'early_leave'];
    private const VALID_PERIOD_TYPES = ['monthly', 'yearly'];

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('AttendanceRulePenaltyModel');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listRules(int $branchId, ?string $ruleType = null): array
    {
        return $this->ci->AttendanceRulePenaltyModel->getRulesByBranch($branchId, $ruleType);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getRule(int $id, int $branchId): ?array
    {
        return $this->ci->AttendanceRulePenaltyModel->getById($id, $branchId);
    }

    /**
     * @param array<string,mixed> $data rule_type, occurrence_count,
     *     deduction_days, period_type
     */
    public function createRule(int $branchId, array $data): int
    {
        $errors = $this->validateRule($data);

        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        return $this->ci->AttendanceRulePenaltyModel->create($branchId, [
            'rule_type'        => $data['rule_type'],
            'occurrence_count' => (int) $data['occurrence_count'],
            'deduction_days'   => (float) $data['deduction_days'],
            'period_type'      => $data['period_type'] ?? 'monthly',
            'is_active'        => $data['is_active'] ?? 'yes'
        ]);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateRule(int $id, int $branchId, array $data): bool
    {
        $allowed = array_intersect_key($data, array_flip([
            'rule_type', 'occurrence_count', 'deduction_days', 'period_type', 'is_active'
        ]));

        return $this->ci->AttendanceRulePenaltyModel->update($id, $branchId, $allowed);
    }

    public function deleteRule(int $id, int $branchId): bool
    {
        return $this->ci->AttendanceRulePenaltyModel->delete($id, $branchId);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<int,string>
     */
    private function validateRule(array $data): array
    {
        $errors = [];

        if (empty($data['rule_type']) || !in_array($data['rule_type'], self::VALID_RULE_TYPES, true)) {
            $errors[] = 'rule_type must be one of: ' . implode(', ', self::VALID_RULE_TYPES) . '.';
        }

        if (!isset($data['occurrence_count']) || (int) $data['occurrence_count'] < 1) {
            $errors[] = 'occurrence_count must be a positive integer.';
        }

        if (!isset($data['deduction_days']) || (float) $data['deduction_days'] < 0) {
            $errors[] = 'deduction_days must be zero or greater.';
        }

        if (isset($data['period_type']) && !in_array($data['period_type'], self::VALID_PERIOD_TYPES, true)) {
            $errors[] = 'period_type must be one of: ' . implode(', ', self::VALID_PERIOD_TYPES) . '.';
        }

        return $errors;
    }
}
