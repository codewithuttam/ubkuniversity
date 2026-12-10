<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityStoreSetupService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M10 set-up: store options and settings (valuation, default store, going live, legacy sync), stores with bins and keepers, item settings, reorder rules.
 * Routes: api/university/store-options, store-settings[/go-live], store-sync, stores*, store-bins/{id}, store-keepers/{id}, store-items*, store-reorder-rules*.
 * Docs: docs/api/university-module/inventory.md. Needs tenant migrations 20261209_013 to 016 and 019.
 */
class Stores extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_stores';
    private ?UniversityStoreSetupService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityInventoryModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/store-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Store options.', self::CONTEXT);
    }

    /** GET | PUT api/university/store-settings */
    public function settings()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'Settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'Settings.', self::CONTEXT);
    }

    /** POST api/university/store-settings/go-live */
    public function goLive()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->goLive($actor), 'University stores are live.', self::CONTEXT);
    }

    /** POST api/university/store-sync {product_ids?} */
    public function sync()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->syncNow($actor, $this->body()), 'Legacy changes synced.', self::CONTEXT);
    }

    /** GET api/university/stores?status=&store_kind=&org_unit_id= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createStore($actor, $this->body()), 'Store added.', self::CONTEXT);

            return;
        }
        $filters = ['status' => $this->input->get('status', true), 'store_kind' => $this->input->get('store_kind', true), 'org_unit_id' => $this->input->get('org_unit_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->stores($actor, $filters), 'Stores.', self::CONTEXT);
    }

    /** GET | PUT api/university/stores/{id} */
    public function store(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateStore($actor, (int) $id, $this->body()), 'Store saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->store($actor, (int) $id), 'Store.', self::CONTEXT);
    }

    /** POST api/university/stores/{id}/bins */
    public function bins(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->addBin($actor, (int) $id, $this->body()), 'Bin added.', self::CONTEXT);
    }

    /** PUT api/university/store-bins/{id} */
    public function bin(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updateBin($actor, (int) $id, $this->body()), 'Bin saved.', self::CONTEXT);
    }

    /** POST api/university/stores/{id}/keepers */
    public function keepers(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->addKeeper($actor, (int) $id, $this->body()), 'Store keeper named.', self::CONTEXT);
    }

    /** PUT api/university/store-keepers/{id} {to_date?} */
    public function keeper(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->endKeeper($actor, (int) $id, $this->body()), 'Store keeper ended.', self::CONTEXT);
    }

    /** GET api/university/store-items?status=&tracking=&q= */
    public function items()
    {
        $filters = ['status' => $this->input->get('status', true), 'tracking' => $this->input->get('tracking', true), 'q' => $this->input->get('q', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->items($actor, $filters), 'Store items.', self::CONTEXT);
    }

    /** PUT api/university/store-items/{productId} */
    public function item(string $productId)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveItem($actor, (int) $productId, $this->body()), 'Item settings saved.', self::CONTEXT);
    }

    /** GET api/university/store-reorder-rules?store_id=&product_id= | POST */
    public function reorderRules()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveReorderRule($actor, $this->body()), 'Reorder rule saved.', self::CONTEXT);

            return;
        }
        $filters = ['store_id' => $this->input->get('store_id', true), 'product_id' => $this->input->get('product_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->reorderRules($actor, $filters), 'Reorder rules.', self::CONTEXT);
    }

    /** DELETE api/university/store-reorder-rules/{id} */
    public function reorderRule(string $id)
    {
        $this->handle('DELETE', fn (array $actor) => $this->service()->deleteReorderRule($actor, (int) $id), 'Reorder rule removed.', self::CONTEXT);
    }

    private function service(): UniversityStoreSetupService
    {
        return $this->service ??= new UniversityStoreSetupService($this->UniversityInventoryModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
    }
}
