<?php
defined('BASEPATH') || exit('No direct script access allowed');

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * PDF rendering (Dompdf), QR codes (bacon-qr-code - both already composer
 * dependencies) and the secure file store for issued PDFs and template
 * assets.
 *
 * Dompdf runs with remote fetching, PHP and JavaScript disabled and is
 * chrooted to the certificate storage root; every image reaches it as an
 * inline data URI prepared by the service, never as a URL or path.
 *
 * Stored paths are always relative ("<schema>/<branch>/<yyyy>/<mm>/<random>.pdf")
 * and resolved through resolve(), which refuses anything outside the root.
 *
 * Template assets live on the shared image server (ImageUploadService, like
 * student photos and homework) as "school_<branch>/certificates/<file>".
 * resolve() downloads such an asset once into "_assetcache/" under the
 * storage root - asset file names are random and never overwritten, so the
 * cached copy never goes stale. Assets uploaded before the move keep their
 * "<schema>/<branch>/assets/..." path inside the storage root.
 */
class CertificatePdfService
{
    private const REMOTE_ASSET_PATTERN = '#^school_\d+/certificates/[A-Za-z0-9_\-.]+$#';

    private const REMOTE_MAX_BYTES = 5 * 1024 * 1024;

    private string $root;

    private ?ImageUploadService $uploader;

    private string $imageBaseUrl;

    public function __construct(string $storageRoot, ?ImageUploadService $uploader = null, string $imageBaseUrl = '')
    {
        $this->root = rtrim(str_replace('\\', '/', $storageRoot), '/') . '/';
        $this->uploader = $uploader;
        $this->imageBaseUrl = rtrim($imageBaseUrl, '/');
    }

    public function render(string $html): string
    {
        if (!is_dir($this->root)) {
            @mkdir($this->root, 0750, true);
        }

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Serif');
        $options->setChroot([$this->root]);
        // Font metric cache in the (writable) storage root, never inside vendor/.
        $fontCache = $this->root . '_fontcache';
        if (!is_dir($fontCache)) {
            @mkdir($fontCache, 0750, true);
        }
        $options->setFontCache($fontCache);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function qrDataUri(string $text): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,' . base64_encode($writer->writeString($text));
    }

    /**
     * @return string relative path inside the storage root
     */
    public function store(string $bytes, string $schema, int $branchID, string $folder, string $extension): string
    {
        $relative = sprintf(
            '%s/%d/%s/%s/%s.%s',
            preg_replace('/[^A-Za-z0-9_\-]/', '', $schema),
            $branchID,
            $folder === 'assets' ? 'assets' : date('Y'),
            $folder === 'assets' ? date('Ym') : date('m'),
            bin2hex(random_bytes(16)),
            preg_replace('/[^a-z0-9]/', '', strtolower($extension))
        );
        $absolute = $this->root . $relative;
        $directory = dirname($absolute);
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create certificate storage directory.');
        }
        if (@file_put_contents($absolute, $bytes, LOCK_EX) !== strlen($bytes)) {
            throw new RuntimeException('Unable to write certificate file.');
        }

        return $relative;
    }

    /**
     * Uploads a (re-encoded) template asset to the image server.
     *
     * @return string stored path "school_<branch>/certificates/<file>"
     */
    public function storeRemoteAsset(string $bytes, int $branchID, string $extension, string $mime): string
    {
        if ($this->uploader === null || $this->imageBaseUrl === '') {
            throw new RuntimeException('Image server is not configured for certificate assets.');
        }
        $temp = tempnam(sys_get_temp_dir(), 'cert');
        if ($temp === false || @file_put_contents($temp, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Unable to prepare certificate asset for upload.');
        }
        $folder = 'school_' . $branchID . '/certificates';
        $fileName = bin2hex(random_bytes(16)) . '.' . preg_replace('/[^a-z0-9]/', '', strtolower($extension));
        try {
            $result = $this->uploader->uploadLocalFile($folder, $temp, $fileName, $mime);
        } finally {
            @unlink($temp);
        }
        $stored = $folder . '/' . basename(str_replace('\\', '/', (string) ($result['filename'] ?? '')));
        if (empty($result['success']) || preg_match(self::REMOTE_ASSET_PATTERN, $stored) !== 1) {
            throw new RuntimeException('Image server upload failed: ' . (string) ($result['message'] ?? 'unknown error'));
        }

        return $stored;
    }

    /**
     * Absolute path of a stored file, or null when missing or outside the root.
     * Image-server assets resolve to their local cached copy.
     */
    public function resolve(?string $relative): ?string
    {
        if ($relative === null || $relative === '' || strpos($relative, '..') !== false || !preg_match('#^[A-Za-z0-9_\-/.]+$#', $relative)) {
            return null;
        }
        if (preg_match(self::REMOTE_ASSET_PATTERN, $relative) === 1) {
            return $this->cachedRemoteAsset($relative);
        }
        $root = realpath($this->root);
        $path = realpath($this->root . $relative);
        if ($root === false || $path === false || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
            return null;
        }

        return $path;
    }

    /**
     * Local copy of an image-server asset, downloaded on first use.
     */
    private function cachedRemoteAsset(string $relative): ?string
    {
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        $cache = $this->root . '_assetcache/' . sha1($relative) . ($extension !== '' ? '.' . $extension : '');
        if (is_file($cache)) {
            return $cache;
        }
        if ($this->imageBaseUrl === '') {
            return null;
        }

        $ch = curl_init($this->imageBaseUrl . '/uploads/' . implode('/', array_map('rawurlencode', explode('/', $relative))));
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_MAXFILESIZE    => self::REMOTE_MAX_BYTES,
        ]);
        $bytes = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($bytes) || $status !== 200 || $bytes === '' || strlen($bytes) > self::REMOTE_MAX_BYTES || @getimagesizefromstring($bytes) === false) {
            return null;
        }

        $directory = dirname($cache);
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            return null;
        }
        // Write-then-rename so a concurrent render never reads a partial file.
        $partial = $cache . '.' . bin2hex(random_bytes(4)) . '.part';
        if (@file_put_contents($partial, $bytes, LOCK_EX) !== strlen($bytes) || !@rename($partial, $cache)) {
            @unlink($partial);

            return is_file($cache) ? $cache : null;
        }

        return $cache;
    }

    public function read(?string $relative): ?string
    {
        $path = $this->resolve($relative);

        return $path === null ? null : (string) file_get_contents($path);
    }
}
