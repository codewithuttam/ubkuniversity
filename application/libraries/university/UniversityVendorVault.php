<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * Encryption for university vendor data (module M7): bank account numbers
 * and vendor documents (PAN card, cancelled cheque, certificates ...).
 *
 * - Values and files are encrypted with AES-256-GCM through
 *   PaymentCredentialEncryption using the environment key
 *   UNIVENDOR_SECRET_KEY (32 random bytes, base64), the same way as the exam
 *   vault. Files go under secure/univendor/, which the web server never serves.
 * - A bank account number is also hashed with an HMAC derived from the same
 *   key, so duplicates can be found without decrypting every account.
 *
 * Without the key every write and read refuses with NOT_CONFIGURED; nothing
 * is stored in plain text.
 */
final class UniversityVendorVault
{
    public const ENV_KEY = 'UNIVENDOR_SECRET_KEY';

    private string $root;
    /** @var object with encrypt(string): string and decrypt(string): string */
    private $cipher;
    private string $secret;

    /** @param string $secret raw 32-byte key ('' when not configured) */
    public function __construct(string $root, $cipher, string $secret)
    {
        $this->root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $this->cipher = $cipher;
        $this->secret = $secret;
    }

    /** The raw 32-byte vendor key from the environment, or '' when it is missing or malformed. */
    public static function secretFromEnvironment(): string
    {
        $raw = getenv(self::ENV_KEY);
        if (!$raw && isset($_ENV[self::ENV_KEY])) {
            $raw = $_ENV[self::ENV_KEY];
        }
        if (!$raw && isset($_SERVER[self::ENV_KEY])) {
            $raw = $_SERVER[self::ENV_KEY];
        }
        $decoded = is_string($raw) && trim($raw) !== '' ? base64_decode(trim($raw), true) : false;

        return $decoded !== false && strlen($decoded) === 32 ? $decoded : '';
    }

    public function isConfigured(): bool
    {
        return $this->secret !== '';
    }

    /** Keyed hash (hex) of a normalised value, for duplicate detection. */
    public function hash(string $value): string
    {
        $this->assertConfigured();

        return hash_hmac('sha256', $value, hash_hmac('sha256', 'univendor-account-hash', $this->secret, true));
    }

    public function encrypt(string $plain): string
    {
        return $this->run(fn () => $this->cipher->encrypt($plain));
    }

    public function decrypt(string $payload): string
    {
        return $this->run(fn () => $this->cipher->decrypt($payload));
    }

    /** Encrypts and stores a file; returns the path relative to the vault (e.g. "docs/12/ab12….enc"). */
    public function put(string $folder, string $plain): string
    {
        if (!preg_match('#^[a-z0-9_]+(/[0-9]+)?$#', $folder)) {
            throw new InvalidArgumentException('Invalid vault folder.');
        }
        $payload = $this->encrypt($plain);
        $dir = $this->root . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create the vendor file folder.');
        }
        $relative = $folder . '/' . bin2hex(random_bytes(16)) . '.enc';
        if (@file_put_contents($this->root . $relative, $payload, LOCK_EX) === false) {
            throw new RuntimeException('Cannot write the vendor file.');
        }

        return $relative;
    }

    /** Reads and decrypts a file; checks the stored SHA-256 so a changed file is never served. */
    public function get(string $relative, string $sha256): string
    {
        if (!preg_match('#^[a-z0-9_]+(/[0-9]+)?/[0-9a-f]{32}\.enc$#', $relative)) {
            throw new InvalidArgumentException('Invalid vault path.');
        }
        $payload = @file_get_contents($this->root . $relative);
        if ($payload === false) {
            throw UniversityException::conflict('The stored file is missing. Please contact support.', 'FILE_MISSING');
        }
        $plain = $this->decrypt($payload);
        if (!hash_equals($sha256, hash('sha256', $plain))) {
            throw UniversityException::conflict('The stored file does not match its checksum and was not served. Please contact support.', 'FILE_TAMPERED');
        }

        return $plain;
    }

    private function assertConfigured(): void
    {
        if ($this->secret === '') {
            throw UniversityException::conflict('The vendor key (' . self::ENV_KEY . ') is not configured on the server, so bank accounts and vendor documents cannot be stored or opened. Please contact support.', 'NOT_CONFIGURED');
        }
    }

    private function run(callable $work): string
    {
        $this->assertConfigured();
        try {
            return (string) $work();
        } catch (UnexpectedValueException $e) {
            $this->secret = '';
            $this->assertConfigured();

            return '';
        } catch (RuntimeException $e) {
            throw UniversityException::conflict('The stored value could not be decrypted (wrong vendor key or damaged data). Please contact support.', 'FILE_UNREADABLE');
        }
    }
}
