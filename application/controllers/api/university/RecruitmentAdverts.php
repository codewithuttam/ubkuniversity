<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRecruitmentAdvertService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11b requisitions (M4 uni_rec_requisition) and advertisements (M4 uni_rec_advertisement): lines, fees, publish, corrigenda, cancel.
 * Routes: api/university/rec-requisitions*, rec-adverts*. Docs: docs/api/university-module/recruitment.md. Needs tenant migration 20261210_023.
 */
class RecruitmentAdverts extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_recruitment_adverts';
    private ?UniversityRecruitmentAdvertService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityRecruitmentModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rec-requisitions?status=&org_unit_id=&designation_id= | POST */
    public function requisitions()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRequisition($actor, $this->body()), 'Requisition drafted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->requisitions($actor, $this->query(['status', 'org_unit_id', 'designation_id'])), 'Requisitions.', self::CONTEXT);
    }

    /** GET | PUT api/university/rec-requisitions/{id} */
    public function requisition(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateRequisition($actor, (int) $id, $this->body()), 'Requisition changed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->requisition($actor, (int) $id), 'Requisition.', self::CONTEXT);
    }

    /** POST api/university/rec-requisitions/{id}/(submit|cancel) */
    public function requisitionAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitRequisition($actor, (int) $id) : $this->service()->cancelRequisition($actor, (int) $id),
            $action === 'submit' ? 'Requisition sent for approval.' : 'Requisition cancelled.', self::CONTEXT);
    }

    /** GET api/university/rec-adverts?status= | POST */
    public function adverts()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createAdvert($actor, $this->body()), 'Advertisement drafted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->adverts($actor, $this->query(['status'])), 'Advertisements.', self::CONTEXT);
    }

    /** GET | PUT api/university/rec-adverts/{id} */
    public function advert(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateAdvert($actor, (int) $id, $this->body()), 'Advertisement changed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->advert($actor, (int) $id), 'Advertisement.', self::CONTEXT);
    }

    /** POST api/university/rec-adverts/{id}/lines (with id: update) */
    public function line(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->saveLine($actor, (int) $id, $this->body()), 'Line saved.', self::CONTEXT);
    }

    /** POST api/university/rec-adverts/{id}/lines/{line}/delete */
    public function deleteLine(string $id, string $line)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->deleteLine($actor, (int) $id, (int) $line), 'Line removed.', self::CONTEXT);
    }

    /** PUT api/university/rec-adverts/{id}/fees {fees: [{category_id, amount}]} */
    public function fees(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveFees($actor, (int) $id, $this->body()), 'Fees saved.', self::CONTEXT);
    }

    /** POST api/university/rec-adverts/{id}/(submit|publish|corrigendum|cancel) */
    public function action(string $id, string $action)
    {
        $messages = ['submit' => 'Advertisement sent for approval.', 'publish' => 'Advertisement published.', 'corrigendum' => 'Corrigendum issued.', 'cancel' => 'Advertisement cancelled.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitAdvert($actor, (int) $id);
                case 'publish':
                    return $this->service()->publishAdvert($actor, (int) $id);
                case 'corrigendum':
                    return $this->service()->corrigendum($actor, (int) $id, $this->body());
                default:
                    return $this->service()->cancelAdvert($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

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

    private function service(): UniversityRecruitmentAdvertService
    {
        return $this->service ??= new UniversityRecruitmentAdvertService($this->UniversityRecruitmentModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->buildWorkflowService());
    }
}
