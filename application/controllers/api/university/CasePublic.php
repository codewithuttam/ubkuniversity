<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionPortalService.php';
require_once APPPATH . 'libraries/university/UniversityCaseReportService.php';

/**
 * PUBLIC grievance cells page (M18-Q9; UGC 2023 asks for it on the website): each active cell that takes complaints, its members today, the
 * Ombudsperson, how to complain, the deadlines and the calendar year's totals. No case data. The school comes from the admission code in the URL
 * (as for the recruitment portal); an unknown code or a school without M18 gets the same 404.
 * Route: api/university/public/{code}/grievance-cells. Access rule: public (config/api_access.php). Needs tenant migration 20261212_028.
 */
class CasePublic extends MY_Controller
{
    public function cells(string $code = '')
    {
        if ($this->input->server('REQUEST_METHOD') !== 'GET') {
            $this->response(405, 'Method not allowed', null, []);

            return;
        }
        header('Cache-Control: public, max-age=300');
        try {
            $portal = (new AdmissionPortalService())->resolveAndActivate($code);
            $this->load->model('UniversityCaseModel');
            $data = (new UniversityCaseReportService($this->UniversityCaseModel))->publicPage((int) $portal['school_id']);
            $this->response(200, 'Grievance cells', $data, []);
        } catch (AdmissionException $e) {
            $this->response(404, AdmissionPortalService::NOT_FOUND, null, []);
        } catch (UniversityException $e) {
            $this->response(404, AdmissionPortalService::NOT_FOUND, null, []);
        } catch (Throwable $t) {
            $errorId = bin2hex(random_bytes(6));
            log_message('error', 'CasePublic ' . $errorId . ': ' . $t->getMessage() . ' @ ' . $t->getFile() . ':' . $t->getLine());
            $this->response(500, 'Something went wrong. Please try again or contact the university with error id ' . $errorId . '.', null, []);
        }
    }
}
