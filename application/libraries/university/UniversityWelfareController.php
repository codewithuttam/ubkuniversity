<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPenaltyService.php';
require_once __DIR__ . '/UniversityDisciplineService.php';
require_once __DIR__ . '/UniversityAffidavitService.php';
require_once __DIR__ . '/UniversityMentorService.php';
require_once __DIR__ . '/UniversityCounselService.php';
require_once __DIR__ . '/UniversityPwdService.php';
require_once __DIR__ . '/UniversitySchemeService.php';
require_once __DIR__ . '/UniversityCaseVault.php';

/**
 * Small plumbing shared by the U12 controllers (api/university/Welfare*): verb,
 * query filters, the M18 case vault (UNICASE_SECRET_KEY) and file root
 * (secure/unicase/), and the U12 services. Used together with UniversityApiTrait.
 */
trait UniversityWelfareController
{
    private function verb(): string
    {
        return (string) $this->input->server('REQUEST_METHOD');
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $this->input->get($k, true);
        }

        return $out;
    }

    private function formOrBody(): array
    {
        $post = $this->input->post(null, true);

        return is_array($post) && $post !== [] ? $post : $this->body();
    }

    private function loadWelfare(): void
    {
        $this->load->model('UniversityWelfareModel');
        $this->load->library('ActivityLog');
    }

    private static function welfareRoot(): string
    {
        return FCPATH . 'secure/unicase/';
    }

    private function welfareVault(): UniversityCaseVault
    {
        require_once APPPATH . 'libraries/PaymentCredentialEncryption.php';

        return new UniversityCaseVault(self::welfareRoot(), new PaymentCredentialEncryption(UniversityCaseVault::ENV_KEY));
    }

    private function penaltyService(): UniversityPenaltyService
    {
        return new UniversityPenaltyService($this->UniversityWelfareModel, $this->auditCallback(), null, null, $this->welfareVault());
    }

    private function disciplineService(): UniversityDisciplineService
    {
        return new UniversityDisciplineService($this->UniversityWelfareModel, $this->auditCallback(), null, null, $this->welfareVault(), self::welfareRoot(), $this->penaltyService());
    }

    private function affidavitService(): UniversityAffidavitService
    {
        return new UniversityAffidavitService($this->UniversityWelfareModel, $this->auditCallback(), null, null, self::welfareRoot());
    }

    private function mentorService(): UniversityMentorService
    {
        return new UniversityMentorService($this->UniversityWelfareModel, $this->auditCallback());
    }

    private function counselService(): UniversityCounselService
    {
        return new UniversityCounselService($this->UniversityWelfareModel, $this->auditCallback(), null, null, $this->welfareVault());
    }

    private function pwdService(): UniversityPwdService
    {
        return new UniversityPwdService($this->UniversityWelfareModel, $this->auditCallback(), null, null, self::welfareRoot());
    }

    private function schemeService(): UniversitySchemeService
    {
        return new UniversitySchemeService($this->UniversityWelfareModel, $this->auditCallback());
    }
}
