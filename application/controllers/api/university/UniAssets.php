<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityAssetRegisterService.php';
require_once APPPATH . 'libraries/university/UniversityAssetDisposalService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M11 asset register: settings and going live, category rules, the GRN queue, opening register, take-over of old
 * assets, donations, assets and their moves.
 * Routes: api/university/assets*, asset-moves*.
 * Docs: docs/api/university-module/assets.md. Needs tenant migration 20261209_020.
 */
class UniAssets extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_assets';
    private ?UniversityAssetRegisterService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityAssetModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/assets/options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Asset options.', self::CONTEXT);
    }

    /** PUT api/university/assets/settings */
    public function settings()
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'Asset settings saved.', self::CONTEXT);
    }

    /** POST api/university/assets/go-live */
    public function goLive()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->goLive($actor), 'University fixed assets switched on.', self::CONTEXT);
    }

    /** GET api/university/assets/categories */
    public function categories()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->categories($actor), 'Asset categories.', self::CONTEXT);
    }

    /** PUT api/university/assets/categories/{id}/rule */
    public function rule(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveRule($actor, (int) $id, $this->body()), 'Capitalisation rule saved.', self::CONTEXT);
    }

    /** GET api/university/assets/queue?open= */
    public function queue()
    {
        $filters = ['open' => $this->input->get('open', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->queue($actor, $filters), 'Asset queue.', self::CONTEXT);
    }

    /** POST api/university/assets/queue/{id}/register */
    public function register(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->register($actor, (int) $id, $this->body()), 'Assets registered.', self::CONTEXT);
    }

    /** POST api/university/assets/fix-costs */
    public function fixCosts()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->fixCostsNow($actor), 'Costs fixed from approved invoices.', self::CONTEXT);
    }

    /** POST api/university/assets/opening */
    public function opening()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createOpening($actor, $this->body()), 'Opening asset added.', self::CONTEXT);
    }

    /** POST api/university/assets/donations */
    public function donations()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createDonation($actor, $this->body()), 'Donated asset added.', self::CONTEXT);
    }

    /** GET api/university/assets?status=&q=&category_id=&location_id=&fund_id=&project_id=&custodian_staff_id=&org_unit_id=&taken_over= */
    public function index()
    {
        $filters = [];
        foreach (['status', 'q', 'category_id', 'location_id', 'fund_id', 'project_id', 'custodian_staff_id', 'org_unit_id', 'taken_over'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->assets($actor, $filters), 'Assets.', self::CONTEXT);
    }

    /** GET | PUT api/university/assets/{id} */
    public function asset(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateAsset($actor, (int) $id, $this->body()), 'Asset saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->asset($actor, (int) $id), 'Asset.', self::CONTEXT);
    }

    /** POST api/university/assets/{id}/(take-over|moves|lift-condemnation) */
    public function action(string $id, string $action)
    {
        $messages = ['take-over' => 'Asset taken over.', 'moves' => 'Move recorded.', 'lift-condemnation' => 'Condemnation lifted.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'take-over':
                    return $this->service()->takeOver($actor, (int) $id, $this->body());
                case 'moves':
                    return $this->service()->createMove($actor, (int) $id, $this->body());
            }

            return $this->disposals()->liftCondemnation($actor, (int) $id, $this->body());
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/asset-moves?status=&asset_id= */
    public function moves()
    {
        $filters = ['status' => $this->input->get('status', true), 'asset_id' => $this->input->get('asset_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->moves($actor, $filters), 'Asset moves.', self::CONTEXT);
    }

    /** POST api/university/asset-moves/{id}/(accept|reject|cancel) */
    public function moveAction(string $id, string $action)
    {
        $messages = ['accept' => 'Move accepted.', 'reject' => 'Move rejected.', 'cancel' => 'Move cancelled.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'accept':
                    return $this->service()->acceptMove($actor, (int) $id);
                case 'reject':
                    return $this->service()->rejectMove($actor, (int) $id);
            }

            return $this->service()->cancelMove($actor, (int) $id);
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    private function service(): UniversityAssetRegisterService
    {
        return $this->service ??= new UniversityAssetRegisterService($this->UniversityAssetModel, new UniversityScopeService($this->UniversityScopeModel), $this->voucherPoster(), $this->auditCallback());
    }

    private function disposals(): UniversityAssetDisposalService
    {
        return new UniversityAssetDisposalService($this->UniversityAssetModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(), $this->voucherPoster(), $this->auditCallback());
    }
}
