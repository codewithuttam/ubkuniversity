<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Role-scoping for a holiday. A holiday with zero rows here applies to
 * everyone in the branch, preserving current (pre-role-scoping) behavior.
 */
class HolidayRoleModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getRolesForHoliday(int $holidayID): array
    {
        $this->db->select('holiday_roles.id, holiday_roles.role_id, roles.name AS role_name');
        $this->db->from('holiday_roles');
        $this->db->join('roles', 'roles.id = holiday_roles.role_id', 'left');
        $this->db->where('holiday_roles.holiday_id', $holidayID);

        return $this->db->get()->result_array();
    }

    public function addRole(int $holidayID, int $roleID): int
    {
        $this->db->where('holiday_id', $holidayID);
        $this->db->where('role_id', $roleID);
        $existing = $this->db->get('holiday_roles')->row_array();

        if ($existing) {
            return (int) $existing['id'];
        }

        $this->db->insert('holiday_roles', [
            'holiday_id' => $holidayID,
            'role_id'    => $roleID
        ]);

        return (int) $this->db->insert_id();
    }

    public function removeRole(int $holidayID, int $roleID): bool
    {
        $this->db->where('holiday_id', $holidayID);
        $this->db->where('role_id', $roleID);
        $this->db->delete('holiday_roles');

        return $this->db->affected_rows() > 0;
    }

    /**
     * True when the holiday has no role restrictions at all, or the given
     * role is one of the configured roles.
     */
    public function isApplicableForRole(int $holidayID, int $roleID): bool
    {
        $this->db->where('holiday_id', $holidayID);
        $totalScoped = $this->db->count_all_results('holiday_roles');

        if ($totalScoped === 0) {
            return true;
        }

        $this->db->where('holiday_id', $holidayID);
        $this->db->where('role_id', $roleID);

        return $this->db->count_all_results('holiday_roles') > 0;
    }
}
