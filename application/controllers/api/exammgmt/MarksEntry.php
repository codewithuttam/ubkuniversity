<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/exammgmt/ExamMgmtControllerTrait.php';

/**
 * Exam Management - scholastic marks entry for one entry exam + subject.
 * Contract: docs/api/exam-management.md.
 */
class MarksEntry extends MY_Controller
{
    use ExamMgmtControllerTrait;

    public function __construct()
    {
        parent::__construct();
        $this->load->library('exammgmt/ExamMarksEntryService');
    }

    public function entryStructure(int $examId, int $subjectId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();
        $sectionId = (int) $this->input->get('section_id');

        $this->respond(
            'MarksEntry::entryStructure',
            'Entry structure fetched successfully.',
            fn () => $this->exammarksentryservice->entryStructure($examId, $tenant['branch_id'], $subjectId, $sectionId)
        );
    }

    public function bulkSave(int $examId, int $subjectId): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();
        $sectionId = (int) $this->input->get('section_id');

        if (!isset($params['rows']) || !is_array($params['rows'])) {
            $this->response(422, 'Validation failed.', null, [['field' => 'rows', 'message' => 'rows must be an array.']]);
            return;
        }

        $this->respond(
            'MarksEntry::bulkSave',
            'Marks saved successfully.',
            fn () => $this->exammarksentryservice->bulkSave($examId, $tenant['branch_id'], $subjectId, $tenant['user_id'], $params['rows'], $sectionId)
        );
    }
}
