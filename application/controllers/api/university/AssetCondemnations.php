<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityAssetDisposalService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M11 condemnation (M4 uni_ast_condemnation), auctions (M4 uni_ast_auction) and disposals (auction lot, sale, write-off).
 * Routes: api/university/asset-condemnations*, asset-auctions*, asset-auction-lots/{id}/dispose, asset-disposals*.
 * Docs: docs/api/university-module/assets.md. Needs tenant migration 20261209_020.
 */
class AssetCondemnations extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_asset_disposal';
    private ?UniversityAssetDisposalService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityAssetModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/asset-condemnations?status= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createCondemnation($actor, $this->body()), 'Condemnation proposed.', self::CONTEXT);

            return;
        }
        $filters = ['status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->condemnations($actor, $filters), 'Condemnation proposals.', self::CONTEXT);
    }

    /** GET | PUT api/university/asset-condemnations/{id} */
    public function condemnation(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateCondemnation($actor, (int) $id, $this->body()), 'Proposal saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->condemnation($actor, (int) $id), 'Condemnation proposal.', self::CONTEXT);
    }

    /** POST api/university/asset-condemnations/{id}/(record|sign|submit|cancel) */
    public function action(string $id, string $action)
    {
        $messages = ['record' => 'Recommendations recorded.', 'sign' => 'Signed.', 'submit' => 'Proposal sent for approval.', 'cancel' => 'Proposal cancelled.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            $s = $this->service();
            switch ($action) {
                case 'record':
                    return $s->recordCondemnation($actor, (int) $id, $this->body());
                case 'sign':
                    return $s->signCondemnation($actor, (int) $id);
                case 'submit':
                    return $s->submitCondemnation($actor, (int) $id);
            }

            return $s->cancelCondemnation($actor, (int) $id);
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/asset-auctions?status= | POST */
    public function auctions()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createAuction($actor, $this->body()), 'Auction created.', self::CONTEXT);

            return;
        }
        $filters = ['status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->auctions($actor, $filters), 'Auctions.', self::CONTEXT);
    }

    /** GET | PUT api/university/asset-auctions/{id} */
    public function auction(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateAuction($actor, (int) $id, $this->body()), 'Auction saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->auction($actor, (int) $id), 'Auction.', self::CONTEXT);
    }

    /** POST api/university/asset-auctions/{id}/(bidders|bids|submit|cancel) */
    public function auctionAction(string $id, string $action)
    {
        $messages = ['bidders' => 'Bidders saved.', 'bids' => 'Bids saved; award proposed.', 'submit' => 'Award sent for approval.', 'cancel' => 'Auction cancelled.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            $s = $this->service();
            switch ($action) {
                case 'bidders':
                    return $s->saveBidders($actor, (int) $id, $this->body());
                case 'bids':
                    return $s->saveBids($actor, (int) $id, $this->body());
                case 'submit':
                    return $s->submitAuction($actor, (int) $id);
            }

            return $s->cancelAuction($actor, (int) $id);
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/asset-auction-lots/{id}/dispose */
    public function disposeLot(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->disposeLot($actor, (int) $id, $this->body()), 'Lot disposed and posted.', self::CONTEXT);
    }

    /** GET api/university/asset-disposals?disposal_kind=&from=&to= | POST (sale or write-off) */
    public function disposals()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->dispose($actor, $this->body()), 'Assets disposed and posted.', self::CONTEXT);

            return;
        }
        $filters = ['disposal_kind' => $this->input->get('disposal_kind', true), 'from' => $this->input->get('from', true), 'to' => $this->input->get('to', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->disposals($actor, $filters), 'Disposals.', self::CONTEXT);
    }

    /** GET api/university/asset-disposals/{id} */
    public function disposal(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->disposal($actor, (int) $id), 'Disposal.', self::CONTEXT);
    }

    private function service(): UniversityAssetDisposalService
    {
        return $this->service ??= new UniversityAssetDisposalService($this->UniversityAssetModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(),
            $this->voucherPoster(), $this->auditCallback());
    }
}
