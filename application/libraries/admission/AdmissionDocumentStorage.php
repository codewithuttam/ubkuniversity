<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';

/**
 * Private storage for applicant documents:
 *   {upload_root}/{branchID}/{applicationID}/{random 32 hex}.{ext}
 * upload_root (secure/admission/) is denied over HTTP; files are only ever
 * streamed through a permission-checked API.
 *
 * Checks on every upload: real upload, size limit, extension in the field's
 * accept list, server-side MIME (finfo) must match the extension. Images
 * are re-encoded with GD (drops EXIF/metadata and anything hidden after the
 * image data). PDFs must start with %PDF and may not contain JavaScript,
 * launch actions or embedded files.
 */
final class AdmissionDocumentStorage
{
    private const MIME = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
    ];
    private const MAX_IMAGE_PIXELS = 40000000;

    private string $root;

    public function __construct()
    {
        $ci = get_instance();
        $ci->config->load('admission', true);
        $config = (array) $ci->config->item('admission', 'admission');
        $this->root = rtrim((string) $config['upload_root'], '/\\') . DIRECTORY_SEPARATOR;
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * @param array $file   one $_FILES entry
     * @param array $rules  ['accept' => [...], 'max_size_kb' => int]
     * @return array{stored_name:string, original_name:string, mime:string, size_bytes:int, sha256:string}
     */
    public function store(int $branchID, int $applicationID, array $file, array $rules): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new AdmissionException(400, 'File is too large. Maximum ' . (int) $rules['max_size_kb'] . ' KB.');
        }
        if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new AdmissionException(400, 'No file received. Please choose a file and try again.');
        }
        $tmp = (string) $file['tmp_name'];
        $size = (int) filesize($tmp);
        if ($size <= 0) {
            throw new AdmissionException(400, 'The file is empty');
        }
        if ($size > (int) $rules['max_size_kb'] * 1024) {
            throw new AdmissionException(400, 'File is too large. Maximum ' . (int) $rules['max_size_kb'] . ' KB.');
        }

        $original = $this->cleanName((string) ($file['name'] ?? 'document'));
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $accept = array_map(static fn (string $e) => $e === 'jpeg' ? 'jpg' : $e, (array) $rules['accept']);
        if (!isset(self::MIME[$ext]) || !in_array($ext, $accept, true)) {
            throw new AdmissionException(400, 'Allowed file types: ' . implode(', ', array_unique($accept)));
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if ($mime !== self::MIME[$ext]) {
            throw new AdmissionException(400, 'The file content does not match its type (.' . $ext . '). Please upload a real ' . strtoupper($ext) . ' file.');
        }

        $dir = $this->root . $branchID . DIRECTORY_SEPARATOR . $applicationID . DIRECTORY_SEPARATOR;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new AdmissionException(500, PLEASE_TRY_AGAIN);
        }
        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $target = $dir . $storedName;

        if ($ext === 'pdf') {
            $this->assertSafePdf($tmp);
            if (!move_uploaded_file($tmp, $target)) {
                throw new AdmissionException(500, PLEASE_TRY_AGAIN);
            }
        } else {
            $this->reencodeImage($tmp, $target, $ext);
        }
        @chmod($target, 0640);

        return [
            'stored_name' => $storedName,
            'original_name' => $original,
            'mime' => self::MIME[$ext],
            'size_bytes' => (int) filesize($target),
            'sha256' => hash_file('sha256', $target),
        ];
    }

    /** Absolute path of a stored file, or null if it is missing / outside the root. */
    public function path(int $branchID, int $applicationID, string $storedName): ?string
    {
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $storedName)) {
            return null;
        }
        $path = $this->root . $branchID . DIRECTORY_SEPARATOR . $applicationID . DIRECTORY_SEPARATOR . $storedName;
        return is_file($path) ? $path : null;
    }

    public function delete(int $branchID, int $applicationID, string $storedName): void
    {
        $path = $this->path($branchID, $applicationID, $storedName);
        if ($path !== null) {
            @unlink($path);
        }
    }

    private function reencodeImage(string $tmp, string $target, string $ext): void
    {
        $info = @getimagesize($tmp);
        if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_IMAGE_PIXELS) {
            throw new AdmissionException(400, 'The image could not be read or is too large. Please upload a normal photo/scan.');
        }
        $image = @imagecreatefromstring((string) file_get_contents($tmp));
        if ($image === false) {
            throw new AdmissionException(400, 'The image could not be read. Please upload a JPG, PNG or WEBP file.');
        }
        $ok = match ($ext) {
            'jpg' => imagejpeg($image, $target, 88),
            'png' => (imagesavealpha($image, true) && imagepng($image, $target, 6)),
            'webp' => imagewebp($image, $target, 85),
            default => false,
        };
        imagedestroy($image);
        if (!$ok) {
            @unlink($target);
            throw new AdmissionException(500, PLEASE_TRY_AGAIN);
        }
    }

    private function assertSafePdf(string $tmp): void
    {
        $content = (string) file_get_contents($tmp);
        if (strncmp($content, '%PDF-', 5) !== 0) {
            throw new AdmissionException(400, 'The file is not a valid PDF');
        }
        if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA)\b#', $content)) {
            throw new AdmissionException(400, 'This PDF contains active content (scripts or attachments) and cannot be accepted. Please upload a plain scan.');
        }
    }

    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^\w.\- ()]+/u', '_', $name);
        return mb_substr($name !== '' ? $name : 'document', 0, 150);
    }
}
