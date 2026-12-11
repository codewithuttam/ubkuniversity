<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'controllers/api/university/ExamHalls.php';
require_once APPPATH . 'controllers/api/university/GradeCards.php';
require_once APPPATH . 'controllers/api/university/AwardDocuments.php';

/**
 * PUBLIC hall-ticket and grade-card verification (the URL inside the QR
 * code, E5-Q9 / E5c-Q9). No JWT, like certificates/verify: the token is
 * "<branch_id>-<43 chars>" (hall ticket), "<branch_id>-G<43 chars>" (grade
 * card, U5c) or "<branch_id>-D<43 chars>" (transcript, marksheet, provisional,
 * degree, migration or medal certificate, U6); the branch id selects the tenant through master
 * `schools` (TenantDbSwitcher) and the random part is looked up by its
 * SHA-256 hash and must belong to that branch. Every failure returns the same
 * 404 so the endpoint cannot be used to probe branches or tokens.
 * Route: api/university/exam-verify/{token}. Access rule: public
 * (config/api_access.php).
 */
class ExamVerify extends MY_Controller
{
    private const TOKEN_PATTERN = '/^([1-9][0-9]{0,9})-([GD]?)([A-Za-z0-9_-]{43})$/';

    public function verify(string $token = ''): void
    {
        $notFound = ['field' => null, 'message' => 'This document could not be verified.', 'code' => 'VERIFICATION_FAILED'];
        try {
            if ($this->input->server('REQUEST_METHOD') !== 'GET') {
                $this->response(405, 'Method not allowed.', null, []);

                return;
            }
            $token = rawurldecode($token);
            if (!preg_match(self::TOKEN_PATTERN, $token, $match)) {
                $this->response(404, $notFound['message'], ['valid' => false], [$notFound]);

                return;
            }
            $branchId = (int) $match[1];
            $this->load->library('TenantDbSwitcher');
            try {
                $this->tenantdbswitcher->switchByBranchId($this, $branchId);
            } catch (RuntimeException $exception) {
                $this->response(404, $notFound['message'], ['valid' => false], [$notFound]);

                return;
            }
            $this->load->model('UniversityScopeModel');
            $this->load->library('ActivityLog');
            header('Cache-Control: no-store');
            if ($match[2] === 'D') {
                $this->load->model('UniversityAwardModel');
                $this->response(200, 'Document verification result.', AwardDocuments::buildService($this)->verify($branchId, $token), []);

                return;
            }
            if ($match[2] === 'G') {
                $this->load->model('UniversityResultModel');
                $this->response(200, 'Grade card verification result.', GradeCards::buildService($this)->verify($branchId, $token), []);

                return;
            }
            $this->load->model('UniversityExamModel');
            $this->response(200, 'Hall ticket verification result.', ExamHalls::buildService($this)->verify($branchId, $token), []);
        } catch (UniversityException $exception) {
            $this->response(404, $notFound['message'], ['valid' => false], [$notFound]);
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(6));
            $this->logApiError('university_exam_verify', $errorId, $throwable);
            $this->response(500, 'Something went wrong. Please try again later.', ['valid' => false], []);
        }
    }
}
