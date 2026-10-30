<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for InstitutionProfileService: the branch's erp_type and
 * the school's own word / feature overrides. Every read tolerates a school
 * database where the override tables don't exist yet (migration
 * 20261030_002_erp_institution_overrides not run): it returns no overrides.
 */
class InstitutionProfileModel extends CI_Model
{
    private const TERM_TABLE = 'institution_term_overrides';
    private const FEATURE_TABLE = 'institution_feature_overrides';

    /**
     * The branch row for $branchId; when no row has that id (student tokens
     * carry fk_createdby as branchID), the schema's lowest branch_id row,
     * since each tenant schema holds one institution.
     *
     * @return array{branch_id:int, erp_type:string}|null
     */
    public function findBranch(int $branchId): ?array
    {
        $query = $this->db->select('branch_id, erp_type')
            ->from('branch')
            ->order_by('(branch_id = ' . (int) $branchId . ')', 'DESC', false)
            ->order_by('branch_id', 'ASC')
            ->limit(1)
            ->get();
        $row = $query ? $query->row_array() : null;
        if (!$row) {
            return null;
        }

        return array('branch_id' => (int) $row['branch_id'], 'erp_type' => (string) $row['erp_type']);
    }

    public function overrideTablesReady(): bool
    {
        return $this->db->table_exists(self::TERM_TABLE) && $this->db->table_exists(self::FEATURE_TABLE);
    }

    /** @return array<string, array{singular:string, plural:string}> */
    public function termOverrides(int $branchId): array
    {
        if (!$this->overrideTablesReady()) {
            return array();
        }
        $query = $this->db->select('term_key, singular, plural')
            ->where('fk_branchID', $branchId)
            ->get(self::TERM_TABLE);
        $out = array();
        foreach ($query ? $query->result_array() : array() as $row) {
            $out[$row['term_key']] = array('singular' => $row['singular'], 'plural' => $row['plural']);
        }

        return $out;
    }

    /** @return array<string, string> */
    public function featureOverrides(int $branchId): array
    {
        if (!$this->overrideTablesReady()) {
            return array();
        }
        $query = $this->db->select('feature_key, value')
            ->where('fk_branchID', $branchId)
            ->get(self::FEATURE_TABLE);
        $out = array();
        foreach ($query ? $query->result_array() : array() as $row) {
            $out[$row['feature_key']] = $row['value'];
        }

        return $out;
    }

    /**
     * Applies all changes in one transaction.
     *
     * @param array<string, array{singular:string, plural:string}> $set
     * @param string[] $reset term keys to remove (back to the default word)
     */
    public function saveTermOverrides(int $branchId, array $set, array $reset, int $userId): bool
    {
        $this->db->trans_start();
        foreach ($set as $key => $words) {
            $this->db->query(
                'INSERT INTO `' . self::TERM_TABLE . '` (fk_branchID, term_key, singular, plural, updated_by)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE singular = VALUES(singular), plural = VALUES(plural), updated_by = VALUES(updated_by)',
                array($branchId, $key, $words['singular'], $words['plural'], $userId)
            );
        }
        if ($reset !== array()) {
            $this->db->where('fk_branchID', $branchId)->where_in('term_key', $reset)->delete(self::TERM_TABLE);
        }
        $this->db->trans_complete();

        return $this->db->trans_status() !== false;
    }

    /**
     * @param array<string, string> $set
     * @param string[] $reset feature keys to remove (back to the type default)
     */
    public function saveFeatureOverrides(int $branchId, array $set, array $reset, int $userId): bool
    {
        $this->db->trans_start();
        foreach ($set as $key => $value) {
            $this->db->query(
                'INSERT INTO `' . self::FEATURE_TABLE . '` (fk_branchID, feature_key, value, updated_by)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)',
                array($branchId, $key, $value, $userId)
            );
        }
        if ($reset !== array()) {
            $this->db->where('fk_branchID', $branchId)->where_in('feature_key', $reset)->delete(self::FEATURE_TABLE);
        }
        $this->db->trans_complete();

        return $this->db->trans_status() !== false;
    }
}
