<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';
require_once APPPATH . 'libraries/ImageUploadService.php';

/**
 * Storage for applicant documents on the ERP image server (image_base_url,
 * upload.php), like homework / notice files:
 *   {image_base_url}/uploads/school_{branchID}/admission/{applicationID}/{random 32 hex}.{ext}
 * The random name is the only thing exposing the file; the APIs still
 * fetch it server-side and stream it after the permission check.
 *
 * Documents uploaded before the move live in the old local folder
 * {upload_root}/{branchID}/{applicationID}/ and are still served from there.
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

    /** Local copies fetched from the image server during this request. */
    private static array $tempFiles = [];

    private string $root;
    private string $imageBaseUrl;

    public function __construct()
    {
        $ci = get_instance();
        $ci->config->load('admission', true);
        $config = (array) $ci->config->item('admission', 'admission');
        $this->root = rtrim((string) $config['upload_root'], '/\\') . DIRECTORY_SEPARATOR;
        $this->imageBaseUrl = rtrim((string) $ci->config->item('image_base_url'), '/');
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

        // Clean (validated / re-encoded) copy in the system temp folder, then
        // pushed to the image server.
        $target = (string) tempnam(sys_get_temp_dir(), 'adm');
        if ($target === '') {
            throw new AdmissionException(500, PLEASE_TRY_AGAIN);
        }
        try {
            if ($ext === 'pdf') {
                $this->assertSafePdf($tmp);
                if (!copy($tmp, $target)) {
                    throw new AdmissionException(500, PLEASE_TRY_AGAIN);
                }
            } else {
                $this->reencodeImage($tmp, $target, $ext);
            }
            clearstatcache(true, $target);
            $size = (int) filesize($target);
            $sha256 = hash_file('sha256', $target);

            $upload = (new ImageUploadService())->uploadLocalFile(
                $this->folder($branchID, $applicationID),
                $target,
                bin2hex(random_bytes(16)) . '.' . $ext,
                self::MIME[$ext]
            );
            $storedName = basename((string) $upload['filename']);
            if (empty($upload['success']) || !$this->validName($storedName)) {
                log_message('error', 'Admission document upload to image server failed: ' . $upload['message']);
                throw new AdmissionException(500, 'The document could not be uploaded. Please try again.');
            }
        } finally {
            @unlink($target);
        }

        return [
            'stored_name' => $storedName,
            'original_name' => $original,
            'mime' => self::MIME[$ext],
            'size_bytes' => $size,
            'sha256' => $sha256,
        ];
    }

    /**
     * Absolute local path of a stored file, or null if it is missing.
     * Old documents come from the local folder; others are downloaded from
     * the image server into a temp file removed at the end of the request.
     */
    public function path(int $branchID, int $applicationID, string $storedName): ?string
    {
        if (!$this->validName($storedName)) {
            return null;
        }
        $local = $this->localPath($branchID, $applicationID, $storedName);
        if (is_file($local)) {
            return $local;
        }

        $temp = (string) tempnam(sys_get_temp_dir(), 'adm');
        if ($temp === '') {
            return null;
        }
        $this->registerTemp($temp);
        $handle = fopen($temp, 'wb');
        $ch = curl_init($this->url($branchID, $applicationID, $storedName));
        if ($handle === false || $ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_FILE => $handle,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $ok = curl_exec($ch) !== false && (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
        curl_close($ch);
        fclose($handle);
        clearstatcache(true, $temp);

        return $ok && filesize($temp) > 0 ? $temp : null;
    }

    /**
     * Removes an old local copy. The image server has no delete endpoint, so
     * a replaced / removed document stays there under its random name; the
     * database row is what links it to the application.
     */
    public function delete(int $branchID, int $applicationID, string $storedName): void
    {
        if (!$this->validName($storedName)) {
            return;
        }
        $local = $this->localPath($branchID, $applicationID, $storedName);
        if (is_file($local)) {
            @unlink($local);
        }
    }

    private function folder(int $branchID, int $applicationID): string
    {
        return 'school_' . $branchID . '/admission/' . $applicationID;
    }

    private function url(int $branchID, int $applicationID, string $storedName): string
    {
        return $this->imageBaseUrl . '/uploads/' . $this->folder($branchID, $applicationID)
            . '/' . rawurlencode($storedName);
    }

    private function localPath(int $branchID, int $applicationID, string $storedName): string
    {
        return $this->root . $branchID . DIRECTORY_SEPARATOR . $applicationID . DIRECTORY_SEPARATOR . $storedName;
    }

    private function validName(string $storedName): bool
    {
        return strlen($storedName) <= 100
            && (bool) preg_match('/^[A-Za-z0-9_\-]+(\.[A-Za-z0-9_\-]+)*\.(jpg|jpeg|png|webp|pdf)$/i', $storedName);
    }

    private function registerTemp(string $path): void
    {
        if (self::$tempFiles === []) {
            register_shutdown_function(static function (): void {
                foreach (self::$tempFiles as $file) {
                    @unlink($file);
                }
            });
        }
        self::$tempFiles[] = $path;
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
