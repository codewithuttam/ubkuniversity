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
 */
class CertificatePdfService
{
    private string $root;

    public function __construct(string $storageRoot)
    {
        $this->root = rtrim(str_replace('\\', '/', $storageRoot), '/') . '/';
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
     * Absolute path of a stored file, or null when missing or outside the root.
     */
    public function resolve(?string $relative): ?string
    {
        if ($relative === null || $relative === '' || strpos($relative, '..') !== false || !preg_match('#^[A-Za-z0-9_\-/.]+$#', $relative)) {
            return null;
        }
        $root = realpath($this->root);
        $path = realpath($this->root . $relative);
        if ($root === false || $path === false || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
            return null;
        }

        return $path;
    }

    public function read(?string $relative): ?string
    {
        $path = $this->resolve($relative);

        return $path === null ? null : (string) file_get_contents($path);
    }
}
