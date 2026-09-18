<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin data-access wrapper over the `payment_gateway` table: one row per
 * (fk_branchID, gateway) pair - `gateway` and `status` are their own ENUM
 * columns (added via a manual ALTER TABLE), `data` holds the rest of that
 * gateway's config as a JSON blob. PaymentGatewayConfigService is the only
 * caller and owns encryption/PEM handling; this class just does the
 * upsert-by-(branch,gateway) lookup.
 */
class PaymentGatewayConfigModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function getRaw(int $branchID, string $gatewayKey): ?array
    {
        $row = $this->db->select('*')
            ->from('payment_gateway')
            ->where('fk_branchID', $branchID)
            ->where('gateway', $gatewayKey)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $data Column values to write, e.g. ['data' => json, 'status' => 'Active'].
     */
    public function save(int $branchID, string $gatewayKey, array $data): bool
    {
        $data['gateway'] = $gatewayKey;

        $this->db->select('id');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('gateway', $gatewayKey);
        $existing = $this->db->get('payment_gateway')->row_array();

        if ($existing) {
            $ok = (bool) $this->db->where('id', $existing['id'])->update('payment_gateway', $data);
        } else {
            $data['fk_branchID'] = $branchID;
            $ok = (bool) $this->db->insert('payment_gateway', $data);
        }

        if (!$ok) {
            $error = $this->db->error();
            error_log('[PaymentGatewayConfigModel::save] branchID=' . $branchID . ' gateway=' . $gatewayKey . ' db_error=' . json_encode($error));
        }

        return $ok;
    }
    public function getPaymentGatewayList(int $branchID): array
    {
        $query = $this->db->select('id,gateway, status')
            ->from('payment_gateway')
            ->where('fk_branchID', $branchID)
            ->get();

        return $query->result_array();
    }
}
