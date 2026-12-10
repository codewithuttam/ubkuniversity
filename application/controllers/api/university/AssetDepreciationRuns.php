<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityAssetDepreciationService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M11 depreciation runs: draft, post (one journal through the M5 adapter), discard, undo the latest.
 * Routes: api/university/asset-depreciation-runs*.
 * Docs: docs/api/university-module/assets.md. Needs tenant migration 20261209_020.
 */
class AssetDepreciationRuns extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_asset_depreciation';
    private ?UniversityAssetDepreciationService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityAssetModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/asset-depreciation-runs?status= | POST {up_to} */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRun($actor, $this->body()), 'Depreciation calculated (draft).', self::CONTEXT);

            return;
        }
        $filters = ['status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->runs($actor, $filters), 'Depreciation runs.', self::CONTEXT);
    }

    /** GET api/university/asset-depreciation-runs/{id} */
    public function run(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->run($actor, (int) $id), 'Depreciation run.', self::CONTEXT);
    }

    /** POST api/university/asset-depreciation-runs/{id}/(post|discard|undo) */
    public function action(string $id, string $action)
    {
        $messages = ['post' => 'Depreciation posted.', 'discard' => 'Draft run discarded.', 'undo' => 'Depreciation run undone.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'post':
                    return $this->service()->postRun($actor, (int) $id);
                case 'discard':
                    return $this->service()->discardRun($actor, (int) $id);
            }

            return $this->service()->undoRun($actor, (int) $id);
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    private function service(): UniversityAssetDepreciationService
    {
        return $this->service ??= new UniversityAssetDepreciationService($this->UniversityAssetModel, new UniversityScopeService($this->UniversityScopeModel), $this->voucherPoster(), $this->auditCallback());
    }
}
