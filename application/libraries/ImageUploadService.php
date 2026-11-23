<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Shared remote image upload service.
 */
class ImageUploadService
{
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci =& get_instance();
    }

    /**
     * Upload a request file to the remote image server.
     *
     * @param string $folderPath
     * @param string $fileField
     * @return array<string, mixed>
     */
    public function uploadRequestFile(string $folderPath, string $fileField = 'file'): array
    {
        $response = $this->buildUploadResponse(false, 400, 'No file received');
        $file = $_FILES[$fileField] ?? null;
        if (is_array($file) && !empty($file['tmp_name'])) {
            $tmpFile = (string) $file['tmp_name'];
            $originalName = isset($file['name']) ? (string) $file['name'] : 'upload';
            $sanitizedName = preg_replace('/\s+/', '_', $originalName);
            if (!is_string($sanitizedName) || $sanitizedName === '') {
                $sanitizedName = 'upload';
            }

            $mimeType = 'application/octet-stream';
            if (function_exists('mime_content_type')) {
                $detectedMimeType = mime_content_type($tmpFile);
                if (is_string($detectedMimeType) && $detectedMimeType !== '') {
                    $mimeType = $detectedMimeType;
                }
            }

            $response = $this->uploadLocalFile($folderPath, $tmpFile, time() . '_' . $sanitizedName, $mimeType);
        }

        return $response;
    }

    /**
     * Upload a file that already exists on local disk (e.g. a re-encoded
     * image) to the remote image server.
     *
     * @param string $folderPath folder on the image server, e.g. "school_12/student/profile"
     * @param string $localPath absolute path of the file to send
     * @param string $fileName file name (with extension) to store it under
     * @param string $mimeType
     * @return array<string, mixed>
     */
    public function uploadLocalFile(string $folderPath, string $localPath, string $fileName, string $mimeType): array
    {
        if (!is_file($localPath)) {
            return $this->buildUploadResponse(false, 400, 'No file received');
        }

        $uploadBaseUrl = (string) $this->ci->config->item('image_base_url');
        $uploadUrl = rtrim($uploadBaseUrl, '/') . '/upload.php';
        $post = array(
            'folder' => trim($folderPath, '/'),
            'filename' => pathinfo($fileName, PATHINFO_FILENAME),
            'image' => new CURLFile($localPath, $mimeType, $fileName),
        );

        $ch = curl_init($uploadUrl);
        if ($ch === false) {
            return $this->buildUploadResponse(false, 500, 'Unable to initialize upload request');
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
        ));

        $curlResponse = curl_exec($ch);
        if (curl_errno($ch)) {
            $response = $this->buildUploadResponse(false, 500, curl_error($ch));
        } else {
            $result = json_decode(is_string($curlResponse) ? $curlResponse : '', true);
            if (is_array($result)) {
                $response = $this->buildUploadResponse(
                    !empty($result['success']),
                    !empty($result['success']) ? 200 : 400,
                    (string) ($result['message'] ?? ''),
                    (string) ($result['filename'] ?? '')
                );
            } else {
                $response = $this->buildUploadResponse(false, 500, 'Invalid upload server response');
            }
        }
        curl_close($ch);

        return $response;
    }

    /**
     * @param bool $success
     * @param int $statusCode
     * @param string $message
     * @param string $filename
     * @return array<string, mixed>
     */
    private function buildUploadResponse(
        bool $success,
        int $statusCode,
        string $message,
        string $filename = ''
    ): array {
        return array(
            'success' => $success,
            'status_code' => $statusCode,
            'message' => $message,
            'filename' => $filename,
        );
    }
}
