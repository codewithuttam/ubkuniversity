<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/exammgmt/ExamMgmtControllerTrait.php';

/**
 * Exam Management - grading scales and bands (scholastic and
 * co-scholastic). Contract: docs/api/exam-management.md.
 */
class Grading extends MY_Controller
{
    use ExamMgmtControllerTrait;

    public function __construct()
    {
        parent::__construct();
        $this->load->library('exammgmt/ExamGradingService');
    }

    public function createScale(): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        $this->respond(
            'Grading::createScale',
            'Grading scale created successfully.',
            fn () => $this->examgradingservice->createScale(
                $tenant['branch_id'],
                (string) ($params['name'] ?? ''),
                (string) ($params['scale_type'] ?? ''),
                is_array($params['bands'] ?? null) ? $params['bands'] : []
            )
        );
    }

    public function listScales(): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();
        $type = $this->input->get('scale_type');

        $this->respond(
            'Grading::listScales',
            'Grading scales fetched successfully.',
            fn () => $this->examgradingservice->listScales($tenant['branch_id'], $type !== null && $type !== '' ? (string) $type : null)
        );
    }

    public function scale(int $id): void
    {
        $this->validateRequest('GET');
        $tenant = $this->tenant();

        $this->respond('Grading::scale', 'Grading scale fetched successfully.', fn () => $this->examgradingservice->scale($id, $tenant['branch_id']));
    }

    public function saveBands(int $id): void
    {
        $params = $this->validateRequest('POST');
        $tenant = $this->tenant();

        if (!isset($params['bands']) || !is_array($params['bands'])) {
            $this->response(422, 'Validation failed.', null, [['field' => 'bands', 'message' => 'bands must be an array.']]);
            return;
        }

        $this->respond('Grading::saveBands', 'Bands saved successfully.', fn () => $this->examgradingservice->saveBands($id, $tenant['branch_id'], $params['bands']));
    }

    public function deleteScale(int $id): void
    {
        $this->validateRequest('DELETE');
        $tenant = $this->tenant();

        $this->respond('Grading::deleteScale', 'Grading scale deleted.', function () use ($id, $tenant) {
            $this->examgradingservice->deleteScale($id, $tenant['branch_id']);

            return null;
        });
    }
}
