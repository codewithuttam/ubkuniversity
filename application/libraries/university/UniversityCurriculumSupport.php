<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * Shared checks and parsers of the U2 services (UniversityProgrammeService,
 * UniversityCurriculumService). Expects $this->model (UniversityCurriculumModel)
 * and $this->audit (?callable).
 *
 * Exact decimals without floats: credits are handled as integer tenths
 * (DECIMAL(4,1) / (5,1)), percentages and grade points as integer hundredths.
 */
trait UniversityCurriculumSupport
{
    private function assertReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'Curriculum is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Curriculum is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function assertAdmin(array $actor): void
    {
        if (empty($actor['is_admin'])) {
            throw new UniversityException(403, 'Only the university administrator can change the curriculum.', 'FORBIDDEN');
        }
    }

    private function positiveInt($value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** Whole number in [min, max]; null when empty and allowed; records an error otherwise. */
    private function intIn($value, int $min, int $max, string $field, array &$errors, bool $nullable = false, string $label = 'Value'): ?int
    {
        if (($value === null || $value === '') && $nullable) {
            return null;
        }
        $int = is_int($value) ? $value : (is_string($value) && preg_match('/^\d{1,9}$/', trim($value)) ? (int) trim($value) : null);
        if ($int === null || $int < $min || $int > $max) {
            $errors[$field] = $label . ' must be a whole number from ' . $min . ' to ' . $max . '.';

            return null;
        }

        return $int;
    }

    /**
     * Non-negative decimal with up to $places decimals, at most $max (in units).
     * Returns the canonical string (e.g. "4.0", "75.00") or null.
     */
    private function decimal($value, int $places, int $max, string $field, array &$errors, bool $nullable = true, string $label = 'Value'): ?string
    {
        if ($value === null || $value === '') {
            if (!$nullable) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        $text = is_string($value) ? trim($value) : (is_int($value) || is_float($value) ? (string) $value : '');
        if (!preg_match('/^\d{1,6}(\.\d{1,' . $places . '})?$/', $text) || self::scaled($text, $places) > $max * (10 ** $places)) {
            $errors[$field] = $label . ' must be a number from 0 to ' . $max . ' with up to ' . $places . ' decimal(s).';

            return null;
        }

        return self::unscale(self::scaled($text, $places), $places);
    }

    /** Integer value of a validated decimal string in units of 10^-places. */
    private static function scaled($decimal, int $places): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $decimal, 2), 2, '');

        return (int) $whole * (10 ** $places) + (int) str_pad(substr($fraction, 0, $places), $places, '0');
    }

    private static function unscale(int $scaled, int $places): string
    {
        $factor = 10 ** $places;

        return intdiv($scaled, $factor) . '.' . str_pad((string) ($scaled % $factor), $places, '0', STR_PAD_LEFT);
    }

    private function text($value, int $max, string $field, array &$errors, bool $required, string $label): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ($text === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        if (mb_strlen($text) > $max) {
            $errors[$field] = $label . ' can be up to ' . $max . ' characters.';

            return null;
        }

        return $text;
    }

    private function choice($value, array $allowed, string $field, array &$errors, ?string $default = null): ?string
    {
        if (($value === null || $value === '') && $default !== null) {
            return $default;
        }
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $errors[$field] = 'Choose one of: ' . implode(', ', $allowed) . '.';

            return null;
        }

        return $value;
    }

    private function flag($value, bool $default): int
    {
        if ($value === null) {
            return $default ? 1 : 0;
        }

        return in_array($value, [true, 1, '1', 'true', 'yes'], true) ? 1 : 0;
    }

    /** Upper-case code: letters, digits and - _ / . ; 2..$max characters. */
    private function code($value, int $max, string $field, array &$errors): ?string
    {
        $code = is_scalar($value) ? strtoupper(trim((string) $value)) : '';
        if (!preg_match('/^[A-Z0-9][A-Z0-9_\-\/.]{1,' . ($max - 1) . '}$/', $code)) {
            $errors[$field] = 'Code: 2-' . $max . ' characters (letters, digits, - _ / .), starting with a letter or digit.';

            return null;
        }

        return $code;
    }

    private function academyYearOf(array $actor, $value, string $field, array &$errors, bool $nullable): ?array
    {
        if (($value === null || $value === '') && $nullable) {
            return null;
        }
        $id = $this->positiveInt($value);
        $year = $id === null ? null : $this->model->academyYear($actor['branch_id'], $id);
        if ($year === null) {
            $errors[$field] = 'Choose an academic year.';
        }

        return $year;
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => !empty($actor['is_admin']) ? 'admin' : 'staff', 'module' => 'UniversityCurriculum', 'action_type' => $action, 'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University curriculum audit: ' . $e->getMessage());
        }
    }

    /**
     * Listeners for UniversityWorkflowService: keep a regulation's / scheme's
     * status in step with its approval run (same transaction).
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $change = static function (string $status, int $instanceId) use ($now): array {
            if ($status === 'pending') {
                return ['status' => 'in_approval', 'workflow_instance_id' => $instanceId];
            }
            if ($status === 'approved') {
                return ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'approved_at' => $now()];
            }

            return ['status' => 'draft', 'workflow_instance_id' => $instanceId];
        };

        return [
            'uni_regulation' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $change): void {
                $model->setRegulationStatus($branchId, $id, $change($status, $instanceId));
            },
            'uni_scheme' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $change): void {
                $model->setSchemeStatus($branchId, $id, $change($status, $instanceId));
            },
        ];
    }
}
