<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/exammgmt/ExamMgmtControllerTrait.php';

/**
 * Exam Management - exams (tree nodes), their child links, subjects and
 * components, readiness and the draft -> ready -> published -> locked
 * lifecycle. Contract: docs/api/exam-management.md.
 */
class Exams extends MY_Controller
{
    use ExamMgmtControllerTrait;

    public function __construct()
    {
        parent::__construct();
        $this->load->library('exammgmt/ExamTreeService');
        $this->load->library('exammgmt/ExamStructureService');
        $this->load->library('exammgmt/ExamReadinessService');
    }

    public function create(): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        if (empty($params['session_id'])) {
            $params['session_id'] = $tenant['active_session'];
        }
        if ($this->rejectIfInvalid($this->examtreeservice->validate($params, true))) {
            return;
        }

        $this->respond('Exams::create', 'Exam created successfully.', fn () => $this->examtreeservice->create($tenant['branch_id'], $tenant['user_id'], $params));
    }

    public function list(): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $page = max(1, (int) $this->input->get('page'));
        $limit = min(200, max(1, (int) ($this->input->get('per_page') ?: 20)));
        $filters = [
            'session_id' => $this->input->get('session_id'),
            'class_id' => $this->input->get('class_id'),
            'status' => $this->input->get('status'),
            'node_type' => $this->input->get('node_type'),
            'is_reportable' => $this->input->get('is_reportable')
        ];

        $this->respond('Exams::list', 'Exams fetched successfully.', function () use ($tenant, $filters, $page, $limit): array {
            $this->load->model('exammgmt/ExamMgmtExamModel', 'ExamMgmtExamModel');
            $result = $this->ExamMgmtExamModel->listForBranch($tenant['branch_id'], $filters, $page, $limit);

            return ['items' => $result['data'], 'pagination' => $this->paginationMeta($result['total'], $page, $limit)];
        });
    }

    public function detail(int $id): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('Exams::detail', 'Exam fetched successfully.', fn () => $this->examtreeservice->detail($id, $tenant['branch_id']));
    }

    public function update(int $id): void
    {
        $params = $this->validateRequest('PUT');
        $tenant = $this->tenant();

        if ($this->rejectIfInvalid($this->examtreeservice->validate($params, false))) {
            return;
        }

        $this->respond('Exams::update', 'Exam updated successfully.', fn () => $this->examtreeservice->update($id, $tenant['branch_id'], $params));
    }

    /**
     * Print-only settings (report_issue_date, report_working_days,
     * fk_template_id), editable at any status.
     */
    public function reportSettings(int $id): void
    {
        $params = $this->validateRequest('PUT');
        $tenant = $this->tenant();

        $this->respond('Exams::reportSettings', 'Report settings saved.', fn () => $this->examtreeservice->updateReportSettings($id, $tenant['branch_id'], $params));
    }

    public function delete(int $id): void
    {
        $this->validateRequest('DELETE');
        $tenant = $this->tenant();

        $this->respond('Exams::delete', 'Exam deleted successfully.', function () use ($id, $tenant) {
            $this->examtreeservice->delete($id, $tenant['branch_id']);

            return null;
        });
    }

    public function children(int $id): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('Exams::children', 'Children fetched successfully.', fn () => $this->examtreeservice->children($id, $tenant['branch_id']));
    }

    public function addChild(int $id): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        $this->respond('Exams::addChild', 'Exam added to the group.', fn () => $this->examtreeservice->addChild($id, $tenant['branch_id'], $params));
    }

    public function updateChild(int $id, int $linkId): void
    {
        $params = $this->validateRequest('PUT');
        $tenant = $this->tenant();

        $this->respond('Exams::updateChild', 'Group member updated.', fn () => $this->examtreeservice->updateChild($id, $tenant['branch_id'], $linkId, $params));
    }

    public function removeChild(int $id, int $linkId): void
    {
        $this->validateRequest('DELETE');
        $tenant = $this->tenant();

        $this->respond('Exams::removeChild', 'Exam removed from the group.', fn () => $this->examtreeservice->removeChild($id, $tenant['branch_id'], $linkId));
    }

    public function subjects(int $id): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('Exams::subjects', 'Subjects fetched successfully.', fn () => $this->examstructureservice->subjects($id, $tenant['branch_id']));
    }

    public function saveSubjects(int $id): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        if (!isset($params['subjects']) || !is_array($params['subjects'])) {
            $this->response(422, 'Validation failed.', null, [['field' => 'subjects', 'message' => 'subjects must be an array.']]);
            return;
        }

        $this->respond('Exams::saveSubjects', 'Subjects saved successfully.', fn () => $this->examstructureservice->saveSubjects($id, $tenant['branch_id'], $params['subjects']));
    }

    public function saveComponents(int $id, int $subjectId): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        if (!isset($params['components']) || !is_array($params['components'])) {
            $this->response(422, 'Validation failed.', null, [['field' => 'components', 'message' => 'components must be an array.']]);
            return;
        }

        $this->respond('Exams::saveComponents', 'Components saved successfully.', fn () => $this->examstructureservice->saveComponents($id, $tenant['branch_id'], $subjectId, $params['components']));
    }

    public function readiness(int $id): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('Exams::readiness', 'Readiness check complete.', fn () => $this->examreadinessservice->check($id, $tenant['branch_id']));
    }

    public function publish(int $id): void
    {
        $this->validateRequest('POST');
        $tenant = $this->tenant();

        $this->respond('Exams::publish', 'Exam published.', fn () => $this->examtreeservice->publish($id, $tenant['branch_id']));
    }

    public function lock(int $id): void
    {
        $this->validateRequest('POST');
        $tenant = $this->tenant();

        $this->respond('Exams::lock', 'Exam locked.', fn () => $this->examtreeservice->lock($id, $tenant['branch_id']));
    }
}
