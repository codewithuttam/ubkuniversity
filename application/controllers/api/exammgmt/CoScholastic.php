<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/exammgmt/ExamMgmtControllerTrait.php';

/**
 * Exam Management - co-scholastic categories/areas, their marks and
 * per-student remarks. Contract: docs/api/exam-management.md.
 */
class CoScholastic extends MY_Controller
{
    use ExamMgmtControllerTrait;

    public function __construct()
    {
        parent::__construct();
        $this->load->library('exammgmt/ExamCoScholasticService');
    }

    public function createCategory(): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        $this->respond(
            'CoScholastic::createCategory',
            'Category created successfully.',
            fn () => $this->examcoscholasticservice->createCategory($tenant['branch_id'], (string) ($params['name'] ?? ''), (int) ($params['sort_order'] ?? 0))
        );
    }

    public function listCategories(): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('CoScholastic::listCategories', 'Categories fetched successfully.', fn () => $this->examcoscholasticservice->listCategories($tenant['branch_id']));
    }

    public function deleteCategory(int $id): void
    {
        $this->validateRequest('DELETE');
        $tenant = $this->tenant();

        $this->respond('CoScholastic::deleteCategory', 'Category deleted.', function () use ($id, $tenant) {
            $this->examcoscholasticservice->deleteCategory($id, $tenant['branch_id']);

            return null;
        });
    }

    public function createArea(): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        $this->respond('CoScholastic::createArea', 'Area created successfully.', fn () => $this->examcoscholasticservice->createArea($tenant['branch_id'], $params));
    }

    public function listAreas(int $classId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('CoScholastic::listAreas', 'Areas fetched successfully.', fn () => $this->examcoscholasticservice->listAreas($tenant['branch_id'], $classId));
    }

    public function deleteArea(int $id): void
    {
        $this->validateRequest('DELETE');
        $tenant = $this->tenant();

        $this->respond('CoScholastic::deleteArea', 'Area deleted.', function () use ($id, $tenant) {
            $this->examcoscholasticservice->deleteArea($id, $tenant['branch_id']);

            return null;
        });
    }

    public function entryStructure(int $examId): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond(
            'CoScholastic::entryStructure',
            'Entry structure fetched successfully.',
            fn () => $this->examcoscholasticservice->entryStructure($examId, $tenant['branch_id'], (int) $this->input->get('section_id'))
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
            'CoScholastic::bulkSave',
            'Co-scholastic marks saved successfully.',
            fn () => $this->examcoscholasticservice->bulkSave($examId, $tenant['branch_id'], $params['rows'], (int) $this->input->get('section_id'))
        );
    }
}
