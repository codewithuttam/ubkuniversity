<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/PaymentCredentialEncryption.php';

/**
 * Reads/writes per-tenant payment gateway configuration. One `payment_gateway`
 * row per (branch, gateway) pair: `gateway` and `status` are their own ENUM
 * columns, `data` holds the rest of that gateway's config as a JSON blob.
 * PEM key material (any field named *_key_pem in the input) is written to
 * <payment_secure_path>/<gatewayKey>/branch_<ID>/*.pem and only a
 * relative reference is persisted in the DB, and any field named in
 * `sensitive_fields` on save is AES-256-GCM encrypted at rest via
 * PaymentCredentialEncryption.
 *
 * Lives in application/services/ (not application/libraries/) per the
 * requested architecture; CI3 has no autoloader for that folder, so it's a
 * plain PHP class loaded with an explicit require_once, mirroring how this
 * codebase already require_once's CreatorJwt from MY_Controller/PaymentProcess
 * rather than relying on CI3's library autoloading.
 */
class PaymentGatewayConfigService
{
    /**
     * Must match the `payment_gateway.gateway` ENUM exactly (MySQL matches
     * ENUM inserts case-insensitively under the default _ci collation, so
     * the lowercase keys used throughout this API still resolve correctly).
     */
    private const ALLOWED_GATEWAYS = ['paytm', 'razorpay', 'sabpaisa', 'pinelabs', 'hdfc_smartgateway'];

    /** Must match the `payment_gateway.status` ENUM exactly. */
    private const ALLOWED_STATUSES = ['Active', 'Decative'];

    /** @var CI_Controller */
    private $ci;
    private PaymentGatewayConfigModel $configModel;
    private PaymentCredentialEncryption $encryption;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('PaymentGatewayConfigModel');
        $this->configModel = $this->ci->PaymentGatewayConfigModel;
        $this->encryption = new PaymentCredentialEncryption();
    }

    /**
     * Returns a decrypted, ready-to-use config array for the given tenant +
     * gateway (PEM file contents included under private_key/public_key).
     *
     * @return array<string,mixed>
     */
    public function getConfig(int $branchID, string $gatewayKey): array
    {
        $this->assertGatewayKey($gatewayKey);

        $row = $this->configModel->getRaw($branchID, $gatewayKey);
        $entry = ($row !== null && !empty($row['data'])) ? json_decode((string) $row['data'], true) : null;

        if (!is_array($entry)) {
            throw new RuntimeException("Payment gateway '{$gatewayKey}' is not configured for this branch.");
        }

        $config = $entry;

        foreach ((array) ($entry['_encrypted_fields'] ?? []) as $field) {
            if (isset($config[$field]) && is_string($config[$field])) {
                $config[$field] = $this->encryption->decrypt($config[$field]);
            }
        }
        unset($config['_encrypted_fields']);

        if (isset($config['private_key_reference'])) {
            $config['private_key'] = file_get_contents($this->resolveKeyPath((string) $config['private_key_reference']));
        }
        if (isset($config['public_key_reference'])) {
            $config['public_key'] = file_get_contents($this->resolveKeyPath((string) $config['public_key_reference']));
        }

        $config['status'] = $row['status'] ?? null;

        return $config;
    }

    /**
     * @param array<string,mixed> $input Raw admin-submitted config. Recognised
     *   control fields: private_key_pem, public_key_pem (written to secure
     *   storage, replaced by a *_reference), sensitive_fields (list of other
     *   field names in $input to encrypt at rest, e.g. ['api_key']).
     * @param string $status Must be 'Active' or 'Decative' (matches the
     *   `payment_gateway.status` ENUM as created).
     */
    public function saveConfig(int $branchID, string $gatewayKey, array $input, string $status = 'Active'): void
    {
        $this->assertGatewayKey($gatewayKey);
        $this->assertStatus($status);

        $entry = [];

        foreach ($input as $field => $value) {
            if ($field === 'sensitive_fields') {
                continue;
            }

            if ($field === 'private_key_pem' && is_string($value) && trim($value) !== '') {
                $entry['private_key_reference'] = $this->storeKeyFile($branchID, $gatewayKey, 'private.pem', $value);
                continue;
            }

            if ($field === 'public_key_pem' && is_string($value) && trim($value) !== '') {
                $entry['public_key_reference'] = $this->storeKeyFile($branchID, $gatewayKey, 'public.pem', $value);
                continue;
            }

            $entry[$field] = $value;
        }

        $encryptedFields = [];
        foreach ((array) ($input['sensitive_fields'] ?? []) as $field) {
            if (isset($entry[$field]) && is_string($entry[$field]) && $entry[$field] !== '') {
                $entry[$field] = $this->encryption->encrypt($entry[$field]);
                $encryptedFields[] = $field;
            }
        }
        if ($encryptedFields !== []) {
            $entry['_encrypted_fields'] = $encryptedFields;
        }

        $saved = $this->configModel->save($branchID, $gatewayKey, [
            'data' => json_encode($entry),
            'status' => $status,
        ]);

        if (!$saved) {
            throw new RuntimeException('Unable to save payment gateway configuration.');
        }
    }

    private function storeKeyFile(int $branchID, string $gatewayKey, string $filename, string $pem): string
    {
        $relativeDir = $gatewayKey . '/branch_' . $branchID;
        $baseDir = self::secureBaseDir();
        $absoluteDir = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);

        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0750, true) && !is_dir($absoluteDir)) {
            throw new RuntimeException('Unable to create secure key storage directory.');
        }

        $path = $absoluteDir . DIRECTORY_SEPARATOR . $filename;
        if (file_put_contents($path, $pem) === false) {
            throw new RuntimeException('Unable to write payment gateway key file.');
        }
        @chmod($path, 0640);

        return $relativeDir . '/' . $filename;
    }

    /**
     * Resolves a stored *_reference against the fixed secure base dir,
     * rejecting anything that isn't a plain "<segment>/.../<file>.pem" path
     * (the regex has no '.' or '/' inside a segment, so ".." cannot match at
     * all) and re-confirming containment with realpath() as defense in depth
     * against symlink tricks.
     */
    private function resolveKeyPath(string $reference): string
    {
        if (!preg_match('#^[a-zA-Z0-9_\-]+(/[a-zA-Z0-9_\-]+)*\.pem$#', $reference)) {
            throw new RuntimeException('Invalid payment gateway key reference.');
        }

        $base = self::secureBaseDir();
        $candidate = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
        $resolved = realpath($candidate);

        if ($resolved === false || strpos($resolved, $base . DIRECTORY_SEPARATOR) !== 0) {
            throw new RuntimeException('Payment gateway key reference resolves outside secure storage.');
        }

        return $resolved;
    }

    /**
     * Base dir comes from config `payment_secure_path` (env PAYMENT_SECURE_PATH),
     * which lives outside the project/web root so keys are never deployed by
     * git or reachable over HTTP. Created on first use if missing.
     */
    public static function secureBaseDir(): string
    {
        $configured = (string) get_instance()->config->item('payment_secure_path');
        if ($configured === '') {
            throw new RuntimeException('payment_secure_path is not configured.');
        }

        if (!is_dir($configured) && !@mkdir($configured, 0750, true) && !is_dir($configured)) {
            throw new RuntimeException('Unable to create secure payment key storage directory.');
        }

        $base = realpath($configured);
        if ($base === false) {
            throw new RuntimeException('Secure payment key storage directory is missing.');
        }

        return $base;
    }

    private function assertGatewayKey(string $gatewayKey): void
    {
        if (!preg_match('/^[a-z0-9_]+$/', $gatewayKey) || !in_array($gatewayKey, self::ALLOWED_GATEWAYS, true)) {
            throw new InvalidArgumentException('Invalid payment gateway key.');
        }
    }

    private function assertStatus(string $status): void
    {
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException('Invalid payment gateway status: must be "Active" or "Decative".');
        }
    }
}
