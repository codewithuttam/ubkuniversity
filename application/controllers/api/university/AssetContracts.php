<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityAssetContractService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M11 warranty, AMC and insurance contracts and insurance claims.
 * Routes: api/university/asset-contracts*, asset-claims*.
 * Docs: docs/api/university-module/assets.md. Needs tenant migration 20261209_020.
 */
class AssetContracts extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_asset_contracts';
    private ?UniversityAssetContractService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityAssetModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/asset-contracts?contract_kind=&status=&asset_id=&vendor_id=&ending_by= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createContract($actor, $this->body()), 'Contract added.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['contract_kind', 'status', 'asset_id', 'vendor_id', 'ending_by'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->contracts($actor, $filters), 'Asset contracts.', self::CONTEXT);
    }

    /** GET | PUT api/university/asset-contracts/{id} */
    public function contract(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateContract($actor, (int) $id, $this->body()), 'Contract saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->contract($actor, (int) $id), 'Asset contract.', self::CONTEXT);
    }

    /** POST api/university/asset-contracts/{id}/(cancel|claims) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'cancel' ? $this->service()->cancelContract($actor, (int) $id, $this->body())
            : $this->service()->createClaim($actor, (int) $id, $this->body()), $action === 'cancel' ? 'Contract cancelled.' : 'Claim made.', self::CONTEXT);
    }

    /** GET api/university/asset-claims?contract_id=&asset_id=&status= */
    public function claims()
    {
        $filters = ['contract_id' => $this->input->get('contract_id', true), 'asset_id' => $this->input->get('asset_id', true), 'status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->claims($actor, $filters), 'Insurance claims.', self::CONTEXT);
    }

    /** POST api/university/asset-claims/{id}/close */
    public function closeClaim(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->closeClaim($actor, (int) $id, $this->body()), 'Claim closed.', self::CONTEXT);
    }

    private function service(): UniversityAssetContractService
    {
        return $this->service ??= new UniversityAssetContractService($this->UniversityAssetModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
    }
}
