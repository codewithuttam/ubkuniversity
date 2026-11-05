<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';
require_once __DIR__ . '/AdmissionApplicationService.php';
require_once __DIR__ . '/AdmissionSmsSender.php';

/**
 * Small helpers shared by the Phase 7+ school-side services (the using
 * class must have a CI_Controller $ci property).
 */
trait AdmissionServiceTools
{
    /** @return CI_DB_query_builder */
    private function db()
    {
        return $this->ci->db;
    }

    private function text($value, int $max, string $label): string
    {
        $text = is_scalar($value) ? trim(strip_tags((string) $value)) : '';
        if (mb_strlen($text) > $max) {
            throw new AdmissionException(400, $label . ' can be at most ' . $max . ' characters');
        }
        return $text;
    }

    /** @return int[] 1..$max unique positive ids */
    private function ids($raw, int $max = 200): array
    {
        $ids = is_array($raw) ? array_values(array_unique(array_filter(array_map('intval', $raw), static fn (int $v) => $v > 0))) : [];
        if ($ids === []) {
            throw new AdmissionException(400, 'Select at least one application');
        }
        if (count($ids) > $max) {
            throw new AdmissionException(400, 'At most ' . $max . ' applications at once');
        }
        return $ids;
    }

    /** Validated active staff ids of this school (panel / teachers). */
    private function staffIds(int $branchID, $raw): array
    {
        $ids = is_array($raw) ? array_values(array_unique(array_filter(array_map('intval', $raw), static fn (int $v) => $v > 0))) : [];
        if ($ids === []) {
            return [];
        }
        $found = array_map('intval', array_column($this->db()->select('id')->from('staff')
            ->where('fk_branchID', $branchID)->where('is_active', 1)->where_in('id', $ids)->get()->result_array(), 'id'));
        $missing = array_diff($ids, $found);
        if ($missing) {
            throw new AdmissionException(400, 'Staff not found (use active staff of this school): ' . implode(', ', $missing));
        }
        return $ids;
    }

    /** id => "Name Surname" */
    private function staffNames(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db()->select('id, name, surname')->from('staff')->where_in('id', $ids)->get()->result_array() as $r) {
            $out[(int) $r['id']] = trim($r['name'] . ' ' . $r['surname']);
        }
        return $out;
    }

    private function schoolName(int $branchID): string
    {
        $row = $this->db()->select('name')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array();
        if (!empty($row['name'])) {
            return (string) $row['name'];
        }
        $branch = $this->db()->select('branch_name')->from('branch')->where('branch_id', $branchID)->limit(1)->get()->row_array();
        return (string) ($branch['branch_name'] ?? '');
    }

    private function settingByID(int $settingID): array
    {
        return $this->db()->select('s.*, ay.name AS session_name, ay.start_date AS session_start')->from('admission_settings s')
            ->join('academy_years ay', 'ay.id = s.session_id', 'left')
            ->where('s.id', $settingID)->limit(1)->get()->row_array() ?: [];
    }

    private function settingForSession(int $branchID, int $sessionID): array
    {
        $row = $sessionID > 0 ? $this->db()->select('s.*, ay.name AS session_name, ay.start_date AS session_start')->from('admission_settings s')
            ->join('academy_years ay', 'ay.id = s.session_id', 'left')
            ->where('s.fk_branchID', $branchID)->where('s.session_id', $sessionID)->limit(1)->get()->row_array() : null;
        if (!$row) {
            throw new AdmissionException(400, 'Online admission is not set up for this session');
        }
        return $row;
    }

    /** Locks a submitted application (inside the caller's transaction). */
    private function lockApplication(int $branchID, int $id): array
    {
        $app = $this->db()->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchID])->row_array();
        if (!$app || $app['status'] === 'draft') {
            throw new AdmissionException(404, 'Application not found');
        }
        if ($app['converted_student_id'] !== null) {
            throw new AdmissionException(400, 'Already converted to a student');
        }
        return $app;
    }

    private function statusLabel(string $status): string
    {
        return AdmissionApplicationService::STATUS_LABELS[$status] ?? $status;
    }

    /** Sends an SMS template to the applicant if the session's notify_sms is on. */
    private function sms(int $branchID, array $app, string $template, array $vars): array
    {
        $setting = $this->db()->select('notify_sms')->from('admission_settings')->where('id', (int) $app['setting_id'])->limit(1)->get()->row_array();
        if ((int) ($setting['notify_sms'] ?? 0) !== 1) {
            return ['sent' => false, 'reason' => 'notify_sms_off'];
        }
        $result = (new AdmissionSmsSender())->send((string) $app['mobile'], $template, $vars + [
            'application_no' => $app['application_no'],
            'student_name' => $app['student_name'],
            'school_name' => $this->schoolName($branchID),
        ]);
        return ['sent' => $result['sent'], 'reason' => $result['reason']];
    }

    private function statusSms(int $branchID, array $app, string $toStatus): array
    {
        return $this->sms($branchID, $app, 'Admission Status Update', ['status_label' => $this->statusLabel($toStatus)]);
    }

    /** Runs $work in a transaction; commits or rolls back and rethrows. */
    private function transaction(callable $work)
    {
        $db = $this->db();
        $db->trans_begin();
        try {
            $result = $work();
            if ($db->trans_status() === false) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
            $db->trans_commit();
            return $result;
        } catch (Throwable $throwable) {
            $db->trans_rollback();
            throw $throwable;
        }
    }

    /** Runs $one($id) per id in its own transaction; collects per-row results. */
    private function eachApplication(array $ids, callable $one): array
    {
        $results = [];
        foreach ($ids as $id) {
            try {
                $results[] = ['id' => $id, 'success' => true] + $this->transaction(fn () => $one($id));
            } catch (AdmissionException $exception) {
                $results[] = ['id' => $id, 'success' => false, 'message' => $exception->getMessage()];
            }
        }
        $ok = count(array_filter($results, static fn (array $r) => $r['success']));
        return ['done' => $ok, 'failed' => count($results) - $ok, 'results' => $results];
    }

    private function dateTime($value, string $label): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        $dt = DateTime::createFromFormat('Y-m-d H:i', substr(str_replace('T', ' ', $value), 0, 16));
        if (!$dt || $dt->format('Y-m-d H:i') !== substr(str_replace('T', ' ', $value), 0, 16)) {
            throw new AdmissionException(400, $label . ' must be YYYY-MM-DD HH:MM');
        }
        return $dt->format('Y-m-d H:i:00');
    }
}
