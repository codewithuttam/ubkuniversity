<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionPortalService.php';

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Online Admission -> Admission Link: the school's public link, QR code,
 * share texts and website embed code.
 * GET link = admin + staff. code / status = admin only.
 * Docs: docs/Online Admssion/03-School-Admin-API-2-Admission-Link.md
 */
class AdmissionLink extends AdmissionBaseController
{
    private AdmissionPortalService $portals;

    public function __construct()
    {
        parent::__construct();
        $this->portals = new AdmissionPortalService();
    }

    // GET /api/admission/AdmissionLink/link
    public function link()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Admission link', $this->payload($this->portals->getOrCreate($actor['branch_id'], $actor['user_id']))]);
    }

    // POST /api/admission/AdmissionLink/code  {school_code}
    public function code()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Admission link updated. The old link will keep working.', $this->payload(
            $this->portals->changeCode($actor['branch_id'], $actor['user_id'], (string) ($params['school_code'] ?? ''))
        )]);
    }

    // POST /api/admission/AdmissionLink/status  {is_active}
    public function status()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        if (!array_key_exists('is_active', $params)) {
            $this->response(400, REQUIRED_FIELD, []);
        }
        $active = in_array($params['is_active'], [true, 1, '1', 'true', 'yes'], true);
        $this->run(fn () => [$active ? 'Admission link activated' : 'Admission link deactivated', $this->payload(
            $this->portals->setActive($actor['branch_id'], $actor['user_id'], $active)
        )]);
    }

    private function payload(array $portal): array
    {
        $code = (string) $portal['school_code'];
        $url = $this->portals->publicUrl($code);
        $embedUrl = $url . '?embed=1';
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $safeEmbed = htmlspecialchars($embedUrl, ENT_QUOTES, 'UTF-8');
        $shareText = 'Admissions are open! Apply online here: ' . $url;
        $qrSvg = (new Writer(new ImageRenderer(new RendererStyle(320, 2), new SvgImageBackEnd())))->writeString($url);

        return [
            'school_code' => $code,
            'is_active' => (bool) $portal['is_active'],
            'url' => $url,
            'old_codes' => $this->portals->oldCodes((int) $portal['id']),
            'qr_svg' => $qrSvg,
            'qr_svg_data_uri' => 'data:image/svg+xml;base64,' . base64_encode($qrSvg),
            'share' => [
                'text' => $shareText,
                'whatsapp_url' => 'https://wa.me/?text=' . rawurlencode($shareText),
                'email_subject' => 'Online admission is open',
                'email_body' => $shareText,
                'mailto_url' => 'mailto:?subject=' . rawurlencode('Online admission is open') . '&body=' . rawurlencode($shareText),
            ],
            'embed' => [
                'button_html' => '<a href="' . $safeUrl . '" target="_blank" rel="noopener" style="display:inline-block;padding:12px 24px;background:#1565c0;color:#fff;border-radius:6px;font-family:Arial,sans-serif;font-size:16px;font-weight:600;text-decoration:none;">Apply Online</a>',
                'iframe_html' => '<iframe src="' . $safeEmbed . '" style="width:100%;min-height:900px;border:0;" title="Online Admission" loading="lazy"></iframe>',
                'embed_url' => $embedUrl,
            ],
        ];
    }
}
