<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/certificates/CertificateBaseController.php';

/**
 * PUBLIC certificate verification (the URL inside the certificate QR code).
 * No JWT. The token itself is "<branch_id>-<43 random chars>": the branch id
 * selects the tenant through master `schools` (TenantDbSwitcher, as payment
 * webhooks do); the random part is looked up by its SHA-256 hash and must
 * belong to that same branch. Every failure returns the same 404 so the
 * endpoint cannot be used to probe which branches or tokens exist.
 */
class CertificateVerify extends CertificateBaseController
{
    private const TOKEN_PATTERN = '/^([1-9][0-9]{0,9})-([A-Za-z0-9_-]{43})$/';

    // GET /api/certificates/verify/{token}
    public function verify(string $token = ''): void
    {
        $notFound = new CertificateException(404, 'This certificate could not be verified. Check the link or contact the issuing school.', 'VERIFICATION_FAILED');
        try {
            if ($this->input->server('REQUEST_METHOD') !== 'GET') {
                throw new CertificateException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $token = rawurldecode($token);
            if (!preg_match(self::TOKEN_PATTERN, $token, $match)) {
                throw $notFound;
            }
            $branchID = (int) $match[1];

            $this->load->library('TenantDbSwitcher');
            try {
                $this->tenantdbswitcher->switchByBranchId($this, $branchID);
            } catch (RuntimeException $exception) {
                throw $notFound;
            }
            $state = $this->service()->installation($this->migrationDir());
            if (!$state['installed']) {
                throw $notFound;
            }

            header('Cache-Control: no-store');
            $this->response(200, 'Certificate verification result.', $this->service()->verify($branchID, $token), []);
        } catch (CertificateException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), ['valid' => false], $exception->getErrors());
        } catch (Throwable $throwable) {
            $this->fail($throwable);
        }
    }
}
