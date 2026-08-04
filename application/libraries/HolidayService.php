<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin wrapper around the existing (untouched) `holidays` table plus the
 * new `holiday_roles` role-scoping table. `holidays.created_by` doubles as
 * the branch id in existing code (confirmed via AttendaceModel /
 * StaffModel) - this service follows that same convention rather than
 * introducing a second notion of "branch" for holidays.
 */
class HolidayService
{
    /** @var CI_Controller */
    protected $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('HolidayRoleModel');
    }

    /**
     * Typed accessor for the CI query builder - CI_Controller doesn't
     * declare $db with a type, so a plain (non-CI_Model) class has no
     * other way to get IDE/static-analysis support for it.
     *
     * @return CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver
     */
    private function db()
    {
        return $this->ci->db;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listHolidays(int $branchId, ?int $sessionId = null): array
    {
        $this->db()->where('created_by', $branchId);

        if ($sessionId !== null) {
            $this->db()->where('session', $sessionId);
        }

        $this->db()->order_by('start_date', 'ASC');

        return $this->db()->get('holidays')->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getHoliday(int $id, int $branchId): ?array
    {
        $row = $this->db()
            ->where('id', $id)
            ->where('created_by', $branchId)
            ->get('holidays')
            ->row_array();

        return $row !== [] && $row !== null ? $row : null;
    }

    /**
     * @param array<string,mixed> $data holiday_title, holiday_description,
     *     start_date, end_date, session
     */
    public function createHoliday(int $branchId, array $data): int
    {
        $this->db()->insert('holidays', [
            'session'             => (int) $data['session'],
            'holiday_title'       => (string) $data['holiday_title'],
            'holiday_description' => (string) ($data['holiday_description'] ?? ''),
            'start_date'          => $data['start_date'],
            'end_date'            => $data['end_date'],
            'created_by'          => $branchId
        ]);

        return (int) $this->db()->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateHoliday(int $id, int $branchId, array $data): bool
    {
        $allowed = array_intersect_key($data, array_flip([
            'session', 'holiday_title', 'holiday_description', 'start_date', 'end_date'
        ]));

        if ($allowed === []) {
            return false;
        }

        $this->db()->where('id', $id);
        $this->db()->where('created_by', $branchId);
        $this->db()->update('holidays', $allowed);

        return $this->db()->affected_rows() > 0;
    }

    public function deleteHoliday(int $id, int $branchId): bool
    {
        $this->db()->where('id', $id);
        $this->db()->where('created_by', $branchId);
        $this->db()->delete('holidays');

        return $this->db()->affected_rows() > 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getRoles(int $holidayId): array
    {
        return $this->ci->HolidayRoleModel->getRolesForHoliday($holidayId);
    }

    public function addRole(int $holidayId, int $roleId): int
    {
        return $this->ci->HolidayRoleModel->addRole($holidayId, $roleId);
    }

    public function removeRole(int $holidayId, int $roleId): bool
    {
        return $this->ci->HolidayRoleModel->removeRole($holidayId, $roleId);
    }

    public function isApplicableForRole(int $holidayId, int $roleId): bool
    {
        return $this->ci->HolidayRoleModel->isApplicableForRole($holidayId, $roleId);
    }
}
