<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Thin data-access wrapper over the existing generic `payment_gateway`
 * table (fk_branchID + JSON `data` blob, one row per branch, already used
 * by api/payment_gateway/PaymentProcess.php for SabPaisa/etc config). No new
 * table/columns - PaymentGatewayConfigService keys the `data` JSON by
 * gateway name (e.g. "hdfc_smartgateway"), matching the provider-keyed shape
 * already implied by PaymentProcess::getPaymentGatewayList()'s dead code.
 */
class PaymentGatewayConfigModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function getRaw(int $branchID): ?array
    {
        $row = $this->db->select('*')
            ->from('payment_gateway')
            ->where('fk_branchID', $branchID)
            ->limit(1)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function save(int $branchID, array $data): bool
    {
        $this->db->select('id');
        $this->db->where('fk_branchID', $branchID);
        $existing = $this->db->get('payment_gateway')->row_array();

        if ($existing) {
            return (bool) $this->db->where('id', $existing['id'])->update('payment_gateway', $data);
        }

        $data['fk_branchID'] = $branchID;

        return (bool) $this->db->insert('payment_gateway', $data);
    }
}
