<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/PaymentCredentialEncryption.php';

/**
 * Reads/writes per-tenant payment gateway configuration. Gateway-agnostic:
 * config is stored under `payment_gateway.data[<gatewayKey>]` (no new table),
 * PEM key material (any field named *_key_pem in the input) is written to
 * application/secure/payment/<gatewayKey>/branch_<ID>/*.pem and only a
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

        $static = $this->loadStaticTestConfig($branchID, $gatewayKey);
        if ($static !== null) {
            return $static;
        }

        $stored = $this->loadRawGatewayData($branchID);
        $entry = $stored[$gatewayKey] ?? null;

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

        return $config;
    }

    /**
     * @param array<string,mixed> $input Raw admin-submitted config. Recognised
     *   control fields: private_key_pem, public_key_pem (written to secure
     *   storage, replaced by a *_reference), sensitive_fields (list of other
     *   field names in $input to encrypt at rest, e.g. ['api_key']).
     */
    public function saveConfig(int $branchID, string $gatewayKey, array $input): void
    {
        $this->assertGatewayKey($gatewayKey);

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

        $stored = $this->loadRawGatewayData($branchID);
        $stored[$gatewayKey] = $entry;

        if (!$this->configModel->save($branchID, ['data' => json_encode($stored)])) {
            throw new RuntimeException('Unable to save payment gateway configuration.');
        }
    }

    /**
     * TEMPORARY testing hook: application/secure/payment/branch_<ID>/config.json
     * (the same MERCHANT_ID/KEY_UUID/PAYMENT_PAGE_CLIENT_ID/PRIVATE_KEY_PATH/
     * PUBLIC_KEY_PATH shape as the HDFC_pay reference project, PEM paths
     * relative to that same directory) is used as-is when present, bypassing
     * the DB and PaymentCredentialEncryption entirely - so a branch can be
     * pointed at real HDFC test credentials without provisioning the
     * PAYMENT_CREDENTIAL_ENCRYPTION_KEY env var or calling saveGatewayConfig()
     * first. Only wired for hdfc_smartgateway (branch_49 today, for testing).
     * Remove once real per-branch config is provisioned through the normal
     * saveGatewayConfig() flow.
     *
     * @return array<string,mixed>|null
     */
    private function loadStaticTestConfig(int $branchID, string $gatewayKey): ?array
    {
        if ($gatewayKey !== 'hdfc_smartgateway') {
            return null;
        }

        $dir = APPPATH . 'secure' . DIRECTORY_SEPARATOR . 'payment' . DIRECTORY_SEPARATOR . 'branch_' . $branchID;
        $configPath = $dir . DIRECTORY_SEPARATOR . 'config.json';

        if (!is_file($configPath)) {
            return null;
        }

        $raw = json_decode((string) file_get_contents($configPath), true);
        if (!is_array($raw)) {
            return null;
        }

        $privateKeyPath = $dir . DIRECTORY_SEPARATOR . (string) ($raw['PRIVATE_KEY_PATH'] ?? '');
        $publicKeyPath = $dir . DIRECTORY_SEPARATOR . (string) ($raw['PUBLIC_KEY_PATH'] ?? '');

        return [
            'merchant_id' => (string) ($raw['MERCHANT_ID'] ?? ''),
            'key_uuid' => (string) ($raw['KEY_UUID'] ?? ''),
            'payment_page_client_id' => (string) ($raw['PAYMENT_PAGE_CLIENT_ID'] ?? ''),
            'environment' => (string) ($raw['ENVIRONMENT'] ?? 'production'),
            'base_url' => isset($raw['BASE_URL']) ? (string) $raw['BASE_URL'] : null,
            'private_key' => is_file($privateKeyPath) ? file_get_contents($privateKeyPath) : null,
            'public_key' => is_file($publicKeyPath) ? file_get_contents($publicKeyPath) : null,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function loadRawGatewayData(int $branchID): array
    {
        $row = $this->configModel->getRaw($branchID);
        if (!$row || empty($row['data'])) {
            return [];
        }

        $decoded = json_decode((string) $row['data'], true);

        return is_array($decoded) ? $decoded : [];
    }

    private function storeKeyFile(int $branchID, string $gatewayKey, string $filename, string $pem): string
    {
        $relativeDir = $gatewayKey . '/branch_' . $branchID;
        $baseDir = $this->secureBaseDir();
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

        $base = $this->secureBaseDir();
        $candidate = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
        $resolved = realpath($candidate);

        if ($resolved === false || strpos($resolved, $base . DIRECTORY_SEPARATOR) !== 0) {
            throw new RuntimeException('Payment gateway key reference resolves outside secure storage.');
        }

        return $resolved;
    }

    private function secureBaseDir(): string
    {
        $base = realpath(APPPATH . 'secure/payment');
        if ($base === false) {
            throw new RuntimeException('Secure payment key storage directory is missing.');
        }

        return $base;
    }

    private function assertGatewayKey(string $gatewayKey): void
    {
        if (!preg_match('/^[a-z0-9_]+$/', $gatewayKey)) {
            throw new InvalidArgumentException('Invalid payment gateway key.');
        }
    }
}
