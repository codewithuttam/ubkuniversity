<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/exammgmt/ExamMgmtControllerTrait.php';

/**
 * Exam Management - parent-teacher meeting record printed on a report
 * card: meeting dates per reportable exam and a YES/NO per student.
 * Contract: docs/api/exam-management.md.
 */
class Ptm extends MY_Controller
{
    use ExamMgmtControllerTrait;

    public function __construct()
    {
        parent::__construct();
        $this->load->library('exammgmt/ExamPtmService');
    }

    public function meetings(int $examId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('Ptm::meetings', 'Meetings fetched successfully.', fn () => $this->examptmservice->meetings($examId, $tenant['branch_id']));
    }

    public function saveMeetings(int $examId): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        if (!isset($params['meetings']) || !is_array($params['meetings'])) {
            $this->response(422, 'Validation failed.', null, [['field' => 'meetings', 'message' => 'meetings must be an array.']]);
            return;
        }

        $this->respond('Ptm::saveMeetings', 'Meetings saved successfully.', fn () => $this->examptmservice->saveMeetings($examId, $tenant['branch_id'], $params['meetings']));
    }

    public function entryStructure(int $examId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond(
            'Ptm::entryStructure',
            'Entry structure fetched successfully.',
            fn () => $this->examptmservice->entryStructure($examId, $tenant['branch_id'], (int) $this->input->get('section_id'))
        );
    }

    public function bulkSave(int $examId): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        if (!isset($params['rows']) || !is_array($params['rows'])) {
            $this->response(422, 'Validation failed.', null, [['field' => 'rows', 'message' => 'rows must be an array.']]);
            return;
        }

        $this->respond(
            'Ptm::bulkSave',
            'Meeting attendance saved successfully.',
            fn () => $this->examptmservice->bulkSave($examId, $tenant['branch_id'], $params['rows'], (int) $this->input->get('section_id'))
        );
    }
}
