<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * AES-256-GCM encrypt/decrypt for payment gateway secrets at rest
 * (application/services/PaymentGatewayConfigService.php). CI's own
 * Encryption library isn't used because $config['encryption_key'] is empty
 * in this project and nothing else currently depends on it - this follows
 * the same getenv()-first pattern CreatorJwt::loadKeyFromEnvironment()
 * already uses for JWT_KEY, so secrets stay out of the database/vendor tree
 * config and live only in the environment.
 */
class PaymentCredentialEncryption
{
    private const CIPHER = 'aes-256-gcm';

    private string $key;

    public function __construct()
    {
        $this->key = $this->loadKeyFromEnvironment();
    }

    public function encrypt(string $plaintext): string
    {
        $this->ensureKeyConfigured();

        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        $iv = random_bytes($ivLength);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Unable to encrypt payment credential.');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    public function decrypt(string $payload): string
    {
        $this->ensureKeyConfigured();

        $raw = base64_decode($payload, true);
        if ($raw === false) {
            throw new RuntimeException('Invalid encrypted payment credential payload.');
        }

        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        $tagLength = 16;

        if (strlen($raw) < $ivLength + $tagLength) {
            throw new RuntimeException('Invalid encrypted payment credential payload.');
        }

        $iv = substr($raw, 0, $ivLength);
        $tag = substr($raw, $ivLength, $tagLength);
        $ciphertext = substr($raw, $ivLength + $tagLength);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new RuntimeException('Unable to decrypt payment credential (wrong key or tampered data).');
        }

        return $plaintext;
    }

    private function ensureKeyConfigured(): void
    {
        if ($this->key === '') {
            throw new UnexpectedValueException('PAYMENT_CREDENTIAL_ENCRYPTION_KEY is not configured.');
        }
    }

    private function loadKeyFromEnvironment(): string
    {
        $raw = getenv('PAYMENT_CREDENTIAL_ENCRYPTION_KEY');
        if (!$raw && isset($_ENV['PAYMENT_CREDENTIAL_ENCRYPTION_KEY'])) {
            $raw = $_ENV['PAYMENT_CREDENTIAL_ENCRYPTION_KEY'];
        }
        if (!$raw && isset($_SERVER['PAYMENT_CREDENTIAL_ENCRYPTION_KEY'])) {
            $raw = $_SERVER['PAYMENT_CREDENTIAL_ENCRYPTION_KEY'];
        }

        if (!is_string($raw) || trim($raw) === '') {
            return '';
        }

        $decoded = base64_decode(trim($raw), true);
        if ($decoded === false || strlen($decoded) !== 32) {
            return '';
        }

        return $decoded;
    }
}
