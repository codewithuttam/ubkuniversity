<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * Request plumbing shared by the api/university/* controllers: verb check,
 * actor from the validated JWT, JSON body, and the {Status, message, data,
 * errors} envelope. The tenant is selected by the Db_switcher hook.
 */
trait UniversityApiTrait
{
    private function handle(string $method, callable $action, string $message, string $context): void
    {
        try {
            if ($this->input->server('REQUEST_METHOD') !== $method) {
                throw new UniversityException(405, 'Method not allowed.', 'METHOD_NOT_ALLOWED');
            }
            $this->response(200, $message, $action($this->actor()), []);
        } catch (UniversityException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), null, $exception->getErrors());
        } catch (Throwable $throwable) {
            $errorId = bin2hex(random_bytes(6));
            $this->logApiError($context, $errorId, $throwable);
            $this->response(500, 'Something went wrong. Please try again or contact support with error id ' . $errorId . '.', null, [['field' => null, 'message' => 'Server error.', 'code' => 'SERVER_ERROR', 'error_id' => $errorId]]);
        }
    }

    /**
     * @return array{id:int,branch_id:int,is_admin:bool,ip:?string}
     */
    private function actor(): array
    {
        try {
            $jwt = (array) $this->getJwtData();
        } catch (Throwable $throwable) {
            throw new UniversityException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        $branchID = (int) ($jwt['branchID'] ?? 0);
        if ($branchID <= 0 || (int) ($jwt['ID'] ?? 0) <= 0) {
            throw new UniversityException(401, 'Unauthorized', 'UNAUTHORIZED');
        }

        return [
            'id'        => (int) $jwt['ID'],
            'branch_id' => $branchID,
            'is_admin'  => ($jwt['role'] ?? '') === 'school',
            // REMOTE_ADDR directly: CI3's ip_address() raises a PHP 8.2 deprecation notice.
            'ip'        => isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null,
        ];
    }

    /**
     * JSON request body (object). Values are validated by the services and
     * only ever stored through the query builder.
     */
    private function body(): array
    {
        $raw = $this->getRawRequestBody();
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new UniversityException(400, 'The request body must be a JSON object.', 'INVALID_JSON');
        }

        return $this->normalizeRequestData($data);
    }

    /**
     * Approval engine with the listeners of the modules that own document
     * types (U2: uni_regulation, uni_scheme; U3: uni_credit_transfer;
     * U4: uni_attendance_condonation; U5b: uni_ufm_case, uni_internal_marks,
     * uni_marks_moderation; U5c: uni_result_publication, uni_result_revision;
     * M7: uni_vendor_approval, uni_vendor_blacklist; M5: uni_fin_period_reopen;
     * M6: uni_budget_proposal, uni_budget_revision, uni_budget_transfer,
     * uni_budget_override; M8a: uni_proc_requisition, uni_proc_order; M8b: uni_proc_invoice_exception,
     * uni_proc_payment; M8c: uni_proc_tender, uni_proc_award; M9: uni_exp_request, uni_exp_claim,
     * uni_exp_bill, uni_exp_imprest; M10: uni_inv_indent, uni_inv_adjustment; M11: uni_ast_condemnation, uni_ast_auction;
     * U7: uni_fee_concession, uni_fee_scholarship, uni_fee_instalment, uni_fee_refund; U11a: uni_fac_pay_change, uni_fac_increment_run,
     * uni_fac_appraisal, uni_fac_cas, uni_fac_special_leave; U11b: uni_rec_requisition, uni_rec_advertisement, uni_rec_selection; M13: uni_rsh_proposal, uni_rsh_revision,
     * uni_rsh_utilisation, uni_rsh_engagement, uni_rsh_pay_sheet, uni_rsh_consultancy, uni_rsh_distribution; U8: uni_phd_supervision, uni_phd_proposal, uni_phd_request,
     * uni_phd_panel, uni_phd_award, uni_phd_contingency, uni_phd_examiner_pay), so every approval updates the document's status in the same
     * transaction. M9 and M13 also give the PIs of the projects on their documents (approver type project_pi); on U8 documents project_pi means the scholar's
     * current supervisor and co-supervisors.
     */
    private function buildWorkflowService(): UniversityWorkflowService
    {
        require_once __DIR__ . '/UniversityWorkflowService.php';
        require_once __DIR__ . '/UniversityCurriculumService.php';
        require_once __DIR__ . '/UniversityCreditService.php';
        require_once __DIR__ . '/UniversityAttendanceService.php';
        require_once __DIR__ . '/UniversityExamConductService.php';
        require_once __DIR__ . '/UniversityExamEvaluationService.php';
        require_once __DIR__ . '/UniversityExamInternalService.php';
        require_once __DIR__ . '/UniversityResultService.php';
        require_once __DIR__ . '/UniversityVendorService.php';
        require_once __DIR__ . '/UniversityFinanceService.php';
        require_once __DIR__ . '/UniversityBudgetService.php';
        require_once __DIR__ . '/UniversityRequisitionService.php';
        require_once __DIR__ . '/UniversityPurchaseOrderService.php';
        require_once __DIR__ . '/UniversityVendorInvoiceService.php';
        require_once __DIR__ . '/UniversityVendorPaymentService.php';
        require_once __DIR__ . '/UniversityTenderService.php';
        require_once __DIR__ . '/UniversityTenderEvaluationService.php';
        require_once __DIR__ . '/UniversityExpenseClaimService.php';
        require_once __DIR__ . '/UniversityAdvanceService.php';
        require_once __DIR__ . '/UniversityExpenseBillService.php';
        require_once __DIR__ . '/UniversityStoreIndentService.php';
        require_once __DIR__ . '/UniversityStockMoveService.php';
        require_once __DIR__ . '/UniversityAssetDisposalService.php';
        require_once __DIR__ . '/UniversityFeeDemandService.php';
        require_once __DIR__ . '/UniversityFeeRefundService.php';
        require_once __DIR__ . '/UniversityFacultyPayService.php';
        require_once __DIR__ . '/UniversityFacultyAppraisalService.php';
        require_once __DIR__ . '/UniversityFacultyCasService.php';
        require_once __DIR__ . '/UniversityFacultyLeaveService.php';
        require_once __DIR__ . '/UniversityRecruitmentAdvertService.php';
        require_once __DIR__ . '/UniversityRecruitmentSelectionService.php';
        require_once __DIR__ . '/UniversityResearchGrantService.php';
        require_once __DIR__ . '/UniversityResearchMoneyService.php';
        require_once __DIR__ . '/UniversityResearchStaffService.php';
        require_once __DIR__ . '/UniversityResearchConsultancyService.php';
        require_once __DIR__ . '/UniversityPhdScholarService.php';
        require_once __DIR__ . '/UniversityPhdProgressService.php';
        require_once __DIR__ . '/UniversityPhdThesisService.php';
        require_once __DIR__ . '/UniversityPhdFellowshipService.php';
        require_once __DIR__ . '/UniversityAwardService.php';
        require_once __DIR__ . '/UniversityAwardDocumentService.php';
        require_once __DIR__ . '/UniversityConvocationService.php';
        $this->load->model('UniversityScopeModel');
        $this->load->model('UniversityWorkflowModel');
        $this->load->model('UniversityCurriculumModel');
        $this->load->model('UniversityStudentModel');
        $this->load->model('UniversityAttendanceModel');
        $this->load->model('UniversityExamMarksModel');
        $this->load->model('UniversityResultModel');
        $this->load->model('UniversityVendorModel');
        $this->load->model('UniversityFinanceModel');
        $this->load->model('UniversityBudgetModel');
        $this->load->model('UniversityProcurementModel');
        $this->load->model('UniversityPayablesModel');
        $this->load->model('UniversityTenderModel');
        $this->load->model('UniversityExpenseModel');
        $this->load->model('UniversityInventoryModel');
        $this->load->model('UniversityAssetModel');
        $this->load->model('UniversityFeeModel');
        $this->load->model('UniversityFacultyModel');
        $this->load->model('UniversityRecruitmentModel');
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityPhdModel');
        $this->load->model('UniversityAwardModel');
        // The requisition listener may raise an over-budget approval itself, so it gets the engine once it exists.
        $holder = new stdClass();
        $holder->workflow = null;

        $holder->workflow = new UniversityWorkflowService(
            $this->UniversityWorkflowModel,
            new UniversityScopeService($this->UniversityScopeModel),
            null,
            UniversityCurriculumService::workflowListeners($this->UniversityCurriculumModel)
                + UniversityCreditService::workflowListeners($this->UniversityStudentModel)
                + UniversityAttendanceService::workflowListeners($this->UniversityAttendanceModel)
                + UniversityExamConductService::workflowListeners($this->UniversityExamMarksModel)
                + UniversityExamEvaluationService::workflowListeners($this->UniversityExamMarksModel)
                + UniversityExamInternalService::workflowListeners($this->UniversityExamMarksModel)
                + UniversityResultService::workflowListeners($this->UniversityResultModel)
                + UniversityVendorService::workflowListeners($this->UniversityVendorModel)
                + UniversityFinanceService::workflowListeners($this->UniversityFinanceModel)
                + UniversityBudgetService::workflowListeners($this->UniversityBudgetModel)
                + UniversityRequisitionService::workflowListeners($this->UniversityProcurementModel, static fn () => $holder->workflow)
                + UniversityPurchaseOrderService::workflowListeners($this->UniversityProcurementModel)
                + UniversityVendorInvoiceService::workflowListeners($this->UniversityPayablesModel, $this->voucherPoster())
                + UniversityVendorPaymentService::workflowListeners($this->UniversityPayablesModel, $this->voucherPoster())
                + UniversityTenderService::workflowListeners($this->UniversityTenderModel)
                + UniversityTenderEvaluationService::workflowListeners($this->UniversityTenderModel)
                + UniversityExpenseClaimService::workflowListeners($this->UniversityExpenseModel, $this->voucherPoster(), static fn () => $holder->workflow)
                + UniversityAdvanceService::workflowListeners($this->UniversityExpenseModel)
                + UniversityExpenseBillService::workflowListeners($this->UniversityExpenseModel, $this->voucherPoster())
                + UniversityStoreIndentService::workflowListeners($this->UniversityInventoryModel)
                + UniversityStockMoveService::workflowListeners($this->UniversityInventoryModel)
                + UniversityAssetDisposalService::workflowListeners($this->UniversityAssetModel)
                + UniversityFeeDemandService::workflowListeners($this->UniversityFeeModel)
                + UniversityFeeConcessionService::workflowListeners($this->UniversityFeeModel, $this->voucherPoster())
                + UniversityScholarshipService::workflowListeners($this->UniversityFeeModel, $this->voucherPoster())
                + UniversityFeeRefundService::workflowListeners($this->UniversityFeeModel, $this->voucherPoster())
                + UniversityFacultyPayService::workflowListeners($this->UniversityFacultyModel)
                + UniversityFacultyAppraisalService::workflowListeners($this->UniversityFacultyModel)
                + UniversityFacultyCasService::workflowListeners($this->UniversityFacultyModel)
                + UniversityFacultyLeaveService::workflowListeners($this->UniversityFacultyModel)
                + UniversityRecruitmentAdvertService::workflowListeners($this->UniversityRecruitmentModel)
                + UniversityRecruitmentSelectionService::workflowListeners($this->UniversityRecruitmentModel)
                + UniversityResearchGrantService::workflowListeners($this->UniversityResearchModel)
                + UniversityResearchMoneyService::workflowListeners($this->UniversityResearchModel)
                + UniversityResearchStaffService::workflowListeners($this->UniversityResearchModel, $this->UniversityFinanceModel, $this->voucherPoster())
                + UniversityResearchConsultancyService::workflowListeners($this->UniversityResearchModel, $this->UniversityFinanceModel, $this->voucherPoster())
                + UniversityPhdScholarService::workflowListeners($this->UniversityPhdModel)
                + UniversityPhdProgressService::workflowListeners($this->UniversityPhdModel, null, null, $this->auditCallback())
                + UniversityPhdThesisService::workflowListeners($this->UniversityPhdModel, null, null, $this->auditCallback())
                + UniversityPhdFellowshipService::workflowListeners($this->UniversityPhdModel, $this->UniversityFinanceModel, $this->voucherPoster())
                + UniversityAwardService::workflowListeners($this->UniversityAwardModel, null, null, $this->auditCallback())
                + UniversityAwardDocumentService::workflowListeners($this->UniversityAwardModel, null, null, $this->auditCallback())
                + UniversityConvocationService::workflowListeners($this->UniversityAwardModel, null, null, $this->auditCallback()),
            UniversityExpenseClaimService::piResolvers($this->UniversityExpenseModel) + UniversityExpenseBillService::piResolvers($this->UniversityExpenseModel)
                + UniversityResearchGrantService::piResolvers($this->UniversityResearchModel) + UniversityResearchMoneyService::piResolvers($this->UniversityResearchModel)
                + UniversityResearchStaffService::piResolvers($this->UniversityResearchModel) + UniversityResearchConsultancyService::piResolvers($this->UniversityResearchModel)
                + UniversityPhdScholarService::piResolvers($this->UniversityPhdModel) + UniversityPhdProgressService::piResolvers($this->UniversityPhdModel)
                + UniversityPhdThesisService::piResolvers($this->UniversityPhdModel) + UniversityPhdFellowshipService::piResolvers($this->UniversityPhdModel)
        );

        return $holder->workflow;
    }

    /** Posts one voucher through the existing AccountingService::createVoucher (M5 adapter's poster); loaded when first used. */
    private function voucherPoster(): callable
    {
        return function (array $voucher): int {
            $this->load->library('AccountingService');

            return (int) $this->accountingservice->createVoucher($voucher);
        };
    }

    private function auditCallback(): callable
    {
        return function (array $entry): void {
            $this->activitylog->save($entry);
        };
    }

    /** Encrypted store for question papers and UFM evidence (U5b, E5b-Q2). */
    private function examVault(): UniversityExamVault
    {
        require_once __DIR__ . '/UniversityExamVault.php';
        require_once APPPATH . 'libraries/PaymentCredentialEncryption.php';

        return new UniversityExamVault(FCPATH . 'secure/univexam/', new PaymentCredentialEncryption(UniversityExamVault::ENV_KEY));
    }

    /** The multipart upload in field "file", or null. */
    private function uploadedFile(): ?array
    {
        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || empty($file['tmp_name']) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            return null;
        }

        return ['path' => (string) $file['tmp_name'], 'name' => (string) ($file['name'] ?? 'file')];
    }

    /** Streams a file download (PDF / image / CSV) and stops. */
    private function sendFile(string $content, string $filename, string $mime): void
    {
        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($content));
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo $content;
        exit;
    }
}
