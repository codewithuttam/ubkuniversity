<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * Encrypted file store for confidential exam files (module U5b, E5b-Q2):
 * question papers and unfair-means evidence. Files are encrypted with
 * AES-256-GCM through PaymentCredentialEncryption using the environment key
 * UNIVEXAM_SECRET_KEY (32 random bytes, base64) and written under a folder
 * the web server never serves (secure/univexam/). Only the relative path and
 * the SHA-256 of the plain file go to the database. Without the key every
 * write and read refuses with NOT_CONFIGURED; nothing is stored in plain text.
 */
final class UniversityExamVault
{
    public const ENV_KEY = 'UNIVEXAM_SECRET_KEY';

    private string $root;
    /** @var object with encrypt(string): string and decrypt(string): string */
    private $cipher;

    public function __construct(string $root, $cipher)
    {
        $this->root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $this->cipher = $cipher;
    }

    /** The raw 32-byte exam key from the environment, or '' when it is missing or malformed. */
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

    /** Encrypts and stores; returns the path relative to the vault (e.g. "qp/12/ab12….enc"). */
    public function put(string $folder, string $plain): string
    {
        if (!preg_match('#^[a-z0-9_]+(/[0-9]+)?$#', $folder)) {
            throw new InvalidArgumentException('Invalid vault folder.');
        }
        $payload = $this->run(fn () => $this->cipher->encrypt($plain));
        $dir = $this->root . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create the exam vault folder.');
        }
        $relative = $folder . '/' . bin2hex(random_bytes(16)) . '.enc';
        if (@file_put_contents($this->root . $relative, $payload, LOCK_EX) === false) {
            throw new RuntimeException('Cannot write to the exam vault.');
        }

        return $relative;
    }

    /** Reads and decrypts; checks the stored SHA-256 so a changed file is never served. */
    public function get(string $relative, string $sha256): string
    {
        if (!preg_match('#^[a-z0-9_]+(/[0-9]+)?/[0-9a-f]{32}\.enc$#', $relative)) {
            throw new InvalidArgumentException('Invalid vault path.');
        }
        $payload = @file_get_contents($this->root . $relative);
        if ($payload === false) {
            throw UniversityException::conflict('The stored file is missing. Please contact support.', 'FILE_MISSING');
        }
        $plain = $this->run(fn () => $this->cipher->decrypt($payload));
        if (!hash_equals($sha256, hash('sha256', $plain))) {
            throw UniversityException::conflict('The stored file does not match its checksum and was not served. Please contact support.', 'FILE_TAMPERED');
        }

        return $plain;
    }

    private function run(callable $work): string
    {
        try {
            return (string) $work();
        } catch (UnexpectedValueException $e) {
            throw UniversityException::conflict('The exam key (' . self::ENV_KEY . ') is not configured on the server, so confidential exam files cannot be stored or opened. Please contact support.', 'NOT_CONFIGURED');
        } catch (RuntimeException $e) {
            throw UniversityException::conflict('The stored file could not be decrypted (wrong exam key or damaged file). Please contact support.', 'FILE_UNREADABLE');
        }
    }
}
