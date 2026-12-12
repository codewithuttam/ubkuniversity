<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * Encryption for strict grievance cases (module M18, M18-Q8): complaint
 * details, statements, hearing proceedings, findings, appeal grounds and every
 * file of an ICC or SC/ST case. AES-256-GCM through PaymentCredentialEncryption
 * with the environment key UNICASE_SECRET_KEY (32 random bytes, base64), as
 * UniversityExamVault does for question papers. Files go under a folder the
 * web server never serves (secure/unicase/); only the relative path and the
 * SHA-256 of the plain file reach the database. Without the key every write and
 * read refuses with NOT_CONFIGURED; nothing is stored in plain text.
 */
final class UniversityCaseVault
{
    public const ENV_KEY = 'UNICASE_SECRET_KEY';

    private string $root;
    /** @var object with encrypt(string): string and decrypt(string): string */
    private $cipher;

    public function __construct(string $root, $cipher)
    {
        $this->root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $this->cipher = $cipher;
    }

    /** True when the key is present and well formed (checked without using it). */
    public function configured(): bool
    {
        try {
            $this->cipher->decrypt($this->cipher->encrypt('probe'));

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function encryptText(string $plain): string
    {
        return $this->run(fn () => $this->cipher->encrypt($plain));
    }

    public function decryptText(string $payload): string
    {
        return $this->run(fn () => $this->cipher->decrypt($payload));
    }

    /** Encrypts and stores; returns the path relative to the vault (e.g. "12/case/ab12….enc"). */
    public function put(string $folder, string $plain): string
    {
        if (!preg_match('#^[0-9]+/[a-z0-9_]+(/[0-9]+)?$#', $folder)) {
            throw new InvalidArgumentException('Invalid case vault folder.');
        }
        $payload = $this->encryptText($plain);
        $dir = $this->root . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create the case vault folder.');
        }
        $relative = $folder . '/' . bin2hex(random_bytes(16)) . '.enc';
        if (@file_put_contents($this->root . $relative, $payload, LOCK_EX) === false) {
            throw new RuntimeException('Cannot write to the case vault.');
        }

        return $relative;
    }

    /** Reads and decrypts; checks the stored SHA-256 so a changed file is never served. */
    public function get(string $relative, string $sha256): string
    {
        if (!preg_match('#^[0-9]+/[a-z0-9_]+(/[0-9]+)?/[0-9a-f]{32}\.enc$#', $relative)) {
            throw new InvalidArgumentException('Invalid case vault path.');
        }
        $payload = @file_get_contents($this->root . $relative);
        if ($payload === false) {
            throw UniversityException::conflict('The stored file is missing. Please contact support.', 'FILE_MISSING');
        }
        $plain = $this->decryptText($payload);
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
            throw UniversityException::conflict('The case key (' . self::ENV_KEY . ') is not configured on the server, so confidential case records cannot be stored or opened. Please contact support.', 'NOT_CONFIGURED');
        } catch (RuntimeException $e) {
            throw UniversityException::conflict('The confidential record could not be decrypted (wrong case key or damaged data). Please contact support.', 'FILE_UNREADABLE');
        }
    }
}
