<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAssetSupport.php';

/**
 * M11 condemnation, auction and disposal (design
 * docs/university/E5_M11_Fixed_Assets_Design.html, M11-Q8 and Q9).
 *
 * - Condemnation: a unit or the asset officer proposes assets; a committee of
 *   at least 3 staff records a recommendation per asset (condemn, repair,
 *   retain) and an estimated value, every member signs, and the proposal goes
 *   through M4 uni_ast_condemnation. On approval the assets to condemn become
 *   condemned (depreciation goes on until disposal).
 * - Auction: lots of condemned assets with a reserve price, bidders (M7
 *   vendor or a named buyer) with EMD, bids entered after the auction; the
 *   highest bid at or above the reserve is proposed per lot and the award goes
 *   through M4 uni_ast_auction.
 * - Disposal (finance office): an awarded lot, a sale to a named buyer or a
 *   write-off. One transaction and one journal: depreciation up to the
 *   disposal date, then Dr accumulated depreciation, Dr sale proceeds, Dr loss
 *   / Cr gain, Cr asset cost. A lot's price is split between its assets by
 *   book value. An asset_disposals row keeps the old disposal report right.
 *
 * Every write locks the settings row first (one asset writer at a time).
 */
class UniversityAssetDisposalService
{
    use UniversityAssetSupport;

    private const GROUNDS = ['beyond_repair', 'obsolete', 'lost', 'life_over', 'other'];
    private const RECOMMENDATIONS = ['condemn', 'repair', 'retain'];
    private const REASONS = ['damaged', 'expired', 'obsolete', 'sold', 'lost', 'scrapped', 'other'];
    private const MIN_MEMBERS = 3;

    private string $auditModule = 'UniversityAssets';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    /** @var callable|null */
    private $poster;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $poster = null, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_ast_condemnation' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, null, $today, $now))->decideCondemnation($branchId, $id, $status, $instanceId);
            },
            'uni_ast_auction' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, null, $today, $now))->decideAuction($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** M4 decision on a condemnation: on approval, assets recommended for condemnation (still in use) become condemned. */
    public function decideCondemnation(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockAstSettings($branchId);
        $c = $this->model->condemnation($branchId, $id, true);
        if ($c === null) {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updateCondemnation($id, ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status]
                + (in_array($status, ['rejected', 'returned'], true) ? ['decided_at' => ($this->now)()] : []));

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $items = array_filter($this->model->condemnationItems($id), static fn ($i) => $i['recommendation'] === 'condemn');
        $assets = $this->model->lockAssets($branchId, array_map(static fn ($i) => (int) $i['asset_id'], $items));
        foreach ($assets as $assetId => $a) {
            if ($a['status'] !== 'in_use') {
                continue;
            }
            $this->model->updateProfile($assetId, ['status' => 'condemned']);
            $this->model->addEvent($branchId, $assetId, 'condemned', ($this->today)(), ['condemnation' => $c['condemn_no']], (int) $actor['id']);
        }
        $this->model->updateCondemnation($id, ['workflow_instance_id' => $instanceId, 'status' => 'approved', 'decided_at' => ($this->now)()]);
    }

    /** M4 decision on an auction award: on approval awarded lots wait for disposal, lots without an award are unsold. */
    public function decideAuction(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockAstSettings($branchId);
        $au = $this->model->auction($branchId, $id, true);
        if ($au === null) {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updateAuction($id, ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status]);

            return;
        }
        foreach ($this->model->lots($id) as $l) {
            $this->model->updateLot((int) $l['id'], ['status' => $this->model->awardedBid((int) $l['id']) === null ? 'unsold' : 'awarded']);
        }
        $this->model->updateAuction($id, ['workflow_instance_id' => $instanceId, 'status' => 'approved']);
    }

    // =========================================================== condemnation

    /** Filters: status. Asset officer and finance office see all; others the units of their scope. */
    public function condemnations(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['status'] = $filters['status'];
        }
        if (($units = $this->visibleUnits($actor)) !== null) {
            $where['org_unit_ids'] = $units;
        }

        return array_map(fn ($c) => $this->presentCondemnation($c, false), $this->model->condemnations($actor['branch_id'], $where));
    }

    public function condemnation(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentCondemnation($this->requireCondemnation($actor, $id), true);
    }

    /** {org_unit_id, reason, items: [{asset_id, ground, remarks}], members: [staff_id]} The asset officer or staff of the unit. */
    public function createCondemnation(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->assertAstLive($branch);
        $id = $this->model->transaction(function () use ($actor, $branch, $input) {
            $this->model->lockAstSettings($branch);
            [$head, $items, $members] = $this->condemnationInput($actor, $branch, $input, 0);
            $id = $this->model->insertCondemnation($head + ['fk_branchID' => $branch, 'condemn_no' => $this->astNumber($branch, (int) $actor['id'], 'ast_condemn', ($this->today)()),
                'created_by' => $actor['id']]);
            $this->model->replaceCondemnationItems($id, $items);
            $this->model->replaceCondemnationMembers($id, $members);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['org_unit_id' => $input['org_unit_id'] ?? null], 'Condemnation proposed');

        return $this->condemnation($actor, $id);
    }

    /** Same input as create; a draft or returned proposal. Recommendations and signatures are cleared. */
    public function updateCondemnation(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireCondemnation($actor, $id);
        $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $this->model->lockAstSettings($branch);
            $c = $this->editableCondemnation($actor, $branch, $id);
            [$head, $items, $members] = $this->condemnationInput($actor, $branch, $input, $id);
            $this->model->updateCondemnation($id, $head);
            $this->model->replaceCondemnationItems($id, $items);
            $this->model->replaceCondemnationMembers($id, $members);

            return $c;
        });
        $this->log($actor, 'UPDATE', $id, [], ['org_unit_id' => $input['org_unit_id'] ?? null], 'Condemnation proposal changed');

        return $this->condemnation($actor, $id);
    }

    /** {items: [{asset_id, recommendation, estimated_value, remarks}]} The asset officer or a committee member; signatures are cleared. */
    public function recordCondemnation(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $rows = $input['items'] ?? null;
        if (!is_array($rows) || $rows === []) {
            throw UniversityException::validation(['items' => 'Give the committee recommendation for the assets.']);
        }
        $this->requireCondemnation($actor, $id);
        $this->model->transaction(function () use ($actor, $branch, $id, $rows) {
            $this->model->lockAstSettings($branch);
            $c = $this->model->condemnation($branch, $id, true);
            if (!in_array($c['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Recommendations can be recorded only on a draft or returned proposal; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            if (!$this->isAssetOfficer($actor) && !in_array((int) $actor['id'], array_map('intval', array_column($this->model->condemnationMembers($id), 'staff_id')), true)) {
                throw new UniversityException(403, 'Only the asset officer or a committee member can record recommendations.', 'FORBIDDEN');
            }
            $items = array_column($this->model->condemnationItems($id), null, 'asset_id');
            $errors = [];
            $changes = [];
            foreach (array_values($rows) as $k => $row) {
                $f = "items.$k.";
                $assetId = is_array($row) ? self::id($row['asset_id'] ?? null) : null;
                if ($assetId === null || !isset($items[$assetId])) {
                    $errors[$f . 'asset_id'] = 'Asset on this proposal.';
                    continue;
                }
                $rec = $this->pick($row['recommendation'] ?? null, self::RECOMMENDATIONS, $f . 'recommendation', $errors);
                $value = self::paise($row['estimated_value'] ?? '0');
                if ($value === null) {
                    $errors[$f . 'estimated_value'] = 'Estimated value: an amount with up to 2 decimals.';
                }
                $remarks = $this->text($row['remarks'] ?? null, 500, $f . 'remarks', $errors, false, 'Remarks');
                $changes[$assetId] = ['recommendation' => $rec, 'estimated_value' => self::rupees((int) $value), 'remarks' => $remarks];
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            foreach ($changes as $assetId => $row) {
                $this->model->updateCondemnationItem($id, $assetId, $row);
            }
            $this->model->signCondemnation($id, null, null);
        });
        $this->log($actor, 'UPDATE', $id, [], ['recommendations' => count($rows)], 'Condemnation recommendations recorded');

        return $this->condemnation($actor, $id);
    }

    /** A committee member signs (every asset needs a recommendation first). */
    public function signCondemnation(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireCondemnation($actor, $id);
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockAstSettings($branch);
            $c = $this->model->condemnation($branch, $id, true);
            if (!in_array($c['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned proposal can be signed; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            if (!in_array((int) $actor['id'], array_map('intval', array_column($this->model->condemnationMembers($id), 'staff_id')), true)) {
                throw new UniversityException(403, 'Only a member of the committee can sign.', 'FORBIDDEN');
            }
            $this->assertRecommended($id);
            $this->model->signCondemnation($id, (int) $actor['id'], ($this->now)());
        });
        $this->log($actor, 'UPDATE', $id, [], ['signed_by' => $actor['id']], 'Condemnation signed');

        return $this->condemnation($actor, $id);
    }

    /** Sends a signed draft (or returned) proposal into M4 uni_ast_condemnation. */
    public function submitCondemnation(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireCondemnation($actor, $id);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockAstSettings($branch);
            $c = $this->editableCondemnation($actor, $branch, $id);
            $items = $this->assertRecommended($id);
            if (array_filter($items, static fn ($i) => $i['recommendation'] === 'condemn') === []) {
                throw UniversityException::conflict('The committee recommends no asset for condemnation; cancel the proposal instead.', 'NOTHING_TO_CONDEMN');
            }
            $unsigned = array_filter($this->model->condemnationMembers($id), static fn ($m) => $m['signed_at'] === null);
            if ($unsigned !== []) {
                throw UniversityException::conflict('Not signed yet by: ' . implode(', ', array_column($unsigned, 'name')) . '.', 'NOT_SIGNED');
            }
            foreach ($items as $i) {
                if ($i['recommendation'] === 'condemn' && $i['asset_m11_status'] !== 'in_use') {
                    throw UniversityException::conflict('Asset ' . $i['asset_code'] . ' is ' . $i['asset_m11_status'] . '; only assets in use can be condemned.', 'INVALID_STATUS');
                }
            }
            $value = self::rupees(array_sum(array_map(static fn ($i) => $i['recommendation'] === 'condemn' ? self::dbPaise($i['estimated_value']) : 0, $items)));
            $this->model->updateCondemnation($id, ['status' => 'pending', 'submitted_at' => ($this->now)()]);
            if ($c['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $c['workflow_instance_id'], ['amount' => $value]);
            } else {
                $i = $this->workflow->submit($actor, ['document_type' => 'uni_ast_condemnation', 'document_id' => $id, 'org_unit_id' => (int) $c['org_unit_id'], 'amount' => $value,
                    'document_ref' => mb_substr($c['condemn_no'] . ' ' . $c['org_unit_name'], 0, 60)], true);
                $this->model->updateCondemnation($id, ['workflow_instance_id' => (int) $i['id']]);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending'], 'Condemnation sent for approval');

        return $this->condemnation($actor, $id);
    }

    /** A draft or returned proposal is cancelled (a pending one is withdrawn in M4 first). */
    public function cancelCondemnation(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireCondemnation($actor, $id);
        $old = $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockAstSettings($branch);
            $c = $this->editableCondemnation($actor, $branch, $id);
            $this->model->updateCondemnation($id, ['status' => 'cancelled']);

            return $c['status'];
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $old], ['status' => 'cancelled'], 'Condemnation cancelled');

        return $this->condemnation($actor, $id);
    }

    /** {reason} Asset officer: a condemned asset not in an auction goes back into use. */
    public function liftCondemnation(array $actor, int $assetId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $assetId, $reason) {
            $this->model->lockAstSettings($branch);
            $a = $this->model->lockAssets($branch, [$assetId])[$assetId] ?? null;
            if ($a === null || $a['source'] === null) {
                throw UniversityException::notFound('Asset not found.');
            }
            if ($a['status'] !== 'condemned') {
                throw UniversityException::conflict('Asset ' . $a['asset_code'] . ' is not condemned.', 'INVALID_STATUS');
            }
            if ($this->model->assetsInLiveLots($branch, [$assetId]) !== []) {
                throw UniversityException::conflict('Asset ' . $a['asset_code'] . ' is in an auction lot; take it out of the auction first.', 'ASSET_IN_AUCTION');
            }
            $this->model->updateProfile($assetId, ['status' => 'in_use']);
            $this->model->addEvent($branch, $assetId, 'condemnation_lifted', ($this->today)(), ['reason' => $reason], (int) $actor['id']);
        });
        $this->log($actor, 'UPDATE', $assetId, ['status' => 'condemned'], ['status' => 'in_use', 'reason' => $reason], 'Condemnation lifted');

        return $this->presentAsset($this->model->asset($branch, $assetId));
    }

    // ================================================================ auctions

    /** Filters: status. Asset officer and finance office. */
    public function auctions(array $actor, array $filters): array
    {
        $this->assertAuctionReader($actor);
        $where = is_string($filters['status'] ?? null) && $filters['status'] !== '' ? ['status' => $filters['status']] : [];

        return array_map(fn ($a) => $this->presentAuction($a, false), $this->model->auctions($actor['branch_id'], $where));
    }

    public function auction(array $actor, int $id): array
    {
        $this->assertAuctionReader($actor);

        return $this->presentAuction($this->requireAuction($actor['branch_id'], $id), true);
    }

    /** {auction_date, venue, remarks, lots: [{description, reserve_price, asset_ids}]} Asset officer. */
    public function createAuction(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $this->assertAstLive($branch);
        $id = $this->model->transaction(function () use ($actor, $branch, $input) {
            $this->model->lockAstSettings($branch);
            [$head, $lots] = $this->auctionInput($branch, $input, 0);
            $id = $this->model->insertAuction($head + ['fk_branchID' => $branch, 'auction_no' => $this->astNumber($branch, (int) $actor['id'], 'ast_auction', $head['auction_date']),
                'created_by' => $actor['id']]);
            $this->model->replaceLots($id, $lots);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['auction_date' => $input['auction_date'] ?? null], 'Auction created');

        return $this->auction($actor, $id);
    }

    /** Same input as create; a draft or returned auction. Bids go with the old lots. */
    public function updateAuction(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($branch, $id, $input) {
            $this->model->lockAstSettings($branch);
            $this->editableAuction($branch, $id);
            [$head, $lots] = $this->auctionInput($branch, $input, $id);
            $this->model->updateAuction($id, $head);
            $this->model->replaceLots($id, $lots);
        });
        $this->log($actor, 'UPDATE', $id, [], ['auction_date' => $input['auction_date'] ?? null], 'Auction changed');

        return $this->auction($actor, $id);
    }

    /** {bidders: [{vendor_id, bidder_name, emd_amount, emd_reference}]} Asset officer; replaces the bidders (and their bids). */
    public function saveBidders(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $rows = $input['bidders'] ?? null;
        if (!is_array($rows)) {
            throw UniversityException::validation(['bidders' => 'List the bidders.']);
        }
        $this->model->transaction(function () use ($branch, $id, $rows) {
            $this->model->lockAstSettings($branch);
            $this->editableAuction($branch, $id);
            $errors = [];
            $out = [];
            $names = [];
            foreach (array_values($rows) as $k => $row) {
                $f = "bidders.$k.";
                $row = is_array($row) ? $row : [];
                $vendorId = self::id($row['vendor_id'] ?? null);
                $vendor = $vendorId === null ? null : $this->model->vendor($vendorId);
                if ($vendorId !== null && $vendor === null) {
                    $errors[$f . 'vendor_id'] = 'Vendor not found.';
                }
                $name = $this->text($row['bidder_name'] ?? ($vendor['name'] ?? null), 200, $f . 'bidder_name', $errors, true, 'Bidder name');
                if ($name !== null && isset($names[mb_strtolower($name)])) {
                    $errors[$f . 'bidder_name'] = 'Bidder listed twice.';
                }
                $names[mb_strtolower((string) $name)] = true;
                $emd = self::paise($row['emd_amount'] ?? '0');
                if ($emd === null) {
                    $errors[$f . 'emd_amount'] = 'EMD: an amount with up to 2 decimals.';
                }
                $ref = $this->text($row['emd_reference'] ?? null, 100, $f . 'emd_reference', $errors, false, 'EMD reference');
                $out[] = ['vendor_id' => $vendorId, 'bidder_name' => $name, 'emd_amount' => self::rupees((int) $emd), 'emd_reference' => $ref];
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->replaceBidders($id, $out);
            foreach ($this->model->lots($id) as $l) {
                $this->model->updateLot((int) $l['id'], ['status' => 'open']);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['bidders' => count($rows)], 'Auction bidders saved');

        return $this->auction($actor, $id);
    }

    /** {bids: [{lot_id, bidder_id, amount}]} Asset officer, on or after the auction date. The highest bid at or above the reserve is proposed per lot. */
    public function saveBids(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $rows = $input['bids'] ?? null;
        if (!is_array($rows)) {
            throw UniversityException::validation(['bids' => 'List the bids.']);
        }
        $this->model->transaction(function () use ($branch, $id, $rows) {
            $this->model->lockAstSettings($branch);
            $au = $this->editableAuction($branch, $id);
            if ($au['auction_date'] > ($this->today)()) {
                throw UniversityException::conflict('Bids are entered after the auction (' . $au['auction_date'] . ').', 'AUCTION_NOT_HELD');
            }
            $lots = array_column($this->model->lots($id), null, 'id');
            $bidders = array_column($this->model->bidders($id), null, 'id');
            $errors = [];
            $out = [];
            $seen = [];
            foreach (array_values($rows) as $k => $row) {
                $f = "bids.$k.";
                $row = is_array($row) ? $row : [];
                $lotId = self::id($row['lot_id'] ?? null);
                $bidderId = self::id($row['bidder_id'] ?? null);
                if ($lotId === null || !isset($lots[$lotId])) {
                    $errors[$f . 'lot_id'] = 'Lot of this auction.';
                }
                if ($bidderId === null || !isset($bidders[$bidderId])) {
                    $errors[$f . 'bidder_id'] = 'Bidder of this auction.';
                }
                if (isset($seen[$lotId . ':' . $bidderId])) {
                    $errors[$f . 'bidder_id'] = 'One bid per bidder and lot (the highest).';
                }
                $seen[$lotId . ':' . $bidderId] = true;
                $amount = self::paise($row['amount'] ?? null);
                if ($amount === null || $amount <= 0) {
                    $errors[$f . 'amount'] = 'Bid: an amount more than 0.';
                }
                $out[] = ['lot_id' => $lotId, 'bidder_id' => $bidderId, 'amount' => self::rupees((int) $amount)];
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->replaceBids($id, $out);
            $bids = $this->model->bids($id);
            foreach ($lots as $lotId => $l) {
                $best = null;
                foreach ($bids as $b) {
                    if ((int) $b['lot_id'] === $lotId && self::dbPaise($b['amount']) >= self::dbPaise($l['reserve_price'])
                        && ($best === null || self::dbPaise($b['amount']) > self::dbPaise($best['amount']) || (self::dbPaise($b['amount']) === self::dbPaise($best['amount']) && (int) $b['id'] < (int) $best['id']))) {
                        $best = $b;
                    }
                }
                $this->model->setAward($lotId, $best === null ? null : (int) $best['id']);
                $this->model->updateLot($lotId, ['status' => 'open']);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['bids' => count($rows)], 'Auction bids saved');

        return $this->auction($actor, $id);
    }

    /** Sends the proposed award (at least one lot awarded) into M4 uni_ast_auction, raised by the university unit. */
    public function submitAuction(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockAstSettings($branch);
            $au = $this->editableAuction($branch, $id);
            $value = 0;
            foreach ($this->model->lots($id) as $l) {
                $value += ($b = $this->model->awardedBid((int) $l['id'])) === null ? 0 : self::dbPaise($b['amount']);
                foreach ($this->model->assets($branch, ['ids' => $this->model->lotAssetIds((int) $l['id'])]) as $a) {
                    if ($a['status'] !== 'condemned') {
                        throw UniversityException::conflict('Asset ' . $a['asset_code'] . ' in lot ' . $l['lot_no'] . ' is no longer condemned.', 'NOT_CONDEMNED');
                    }
                }
            }
            if ($value === 0) {
                throw UniversityException::conflict('No lot has a bid at or above its reserve price.', 'NO_AWARD');
            }
            $this->model->updateAuction($id, ['status' => 'pending']);
            if ($au['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $au['workflow_instance_id'], ['amount' => self::rupees($value)]);
            } else {
                $i = $this->workflow->submit($actor, ['document_type' => 'uni_ast_auction', 'document_id' => $id, 'org_unit_id' => $this->rootUnit($branch), 'amount' => self::rupees($value),
                    'document_ref' => mb_substr($au['auction_no'] . ' ' . $au['auction_date'], 0, 60)], true);
                $this->model->updateAuction($id, ['workflow_instance_id' => (int) $i['id']]);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending'], 'Auction award sent for approval');

        return $this->auction($actor, $id);
    }

    /** A draft, returned or rejected auction is cancelled; its assets stay condemned. */
    public function cancelAuction(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $old = $this->model->transaction(function () use ($branch, $id) {
            $this->model->lockAstSettings($branch);
            $au = $this->requireAuction($branch, $id, true);
            if (!in_array($au['status'], ['draft', 'returned', 'rejected'], true)) {
                throw UniversityException::conflict('Only a draft, returned or rejected auction can be cancelled; this one is ' . $au['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->updateAuction($id, ['status' => 'cancelled']);

            return $au['status'];
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $old], ['status' => 'cancelled'], 'Auction cancelled');

        return $this->auction($actor, $id);
    }

    // =============================================================== disposals

    /** Filters: disposal_kind, from, to. Finance office and asset officer. */
    public function disposals(array $actor, array $filters): array
    {
        $this->assertAuctionReader($actor);
        $where = [];
        foreach (['disposal_kind', 'from', 'to'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }

        return array_map(fn ($d) => $this->presentDisposal($d, false), $this->model->disposals($actor['branch_id'], $where));
    }

    public function disposal(array $actor, int $id): array
    {
        $this->assertAuctionReader($actor);
        $d = $this->model->disposal($actor['branch_id'], $id);
        if ($d === null) {
            throw UniversityException::notFound('Disposal not found.');
        }

        return $this->presentDisposal($d, true);
    }

    /** {disposal_date, remarks} Finance office: an awarded lot of an approved auction is disposed to its highest bidder. */
    public function disposeLot(array $actor, int $lotId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->assertAstLive($branch);
        $errors = [];
        $date = $this->date($input['disposal_date'] ?? ($this->today)(), 'disposal_date', $errors, true, 'Disposal date');
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $lotId, $date, $remarks) {
            $this->model->lockAstSettings($branch);
            $l = $this->model->lot($lotId, true);
            $au = $l === null ? null : $this->model->auction($branch, (int) $l['auction_id'], true);
            if ($au === null) {
                throw UniversityException::notFound('Auction lot not found.');
            }
            if ($au['status'] !== 'approved' || $l['status'] !== 'awarded') {
                throw UniversityException::conflict('Only an awarded lot of an approved auction can be disposed (auction ' . $au['status'] . ', lot ' . $l['status'] . ').', 'INVALID_STATUS');
            }
            if ($date < $au['auction_date']) {
                throw UniversityException::validation(['disposal_date' => 'The disposal cannot be before the auction (' . $au['auction_date'] . ').']);
            }
            $bid = $this->model->awardedBid($lotId);
            $id = $this->doDispose($actor, $branch, ['disposal_kind' => 'auction', 'reason' => 'sold', 'disposal_date' => $date, 'lot_id' => $lotId,
                'buyer_vendor_id' => $bid['vendor_id'] === null ? null : (int) $bid['vendor_id'], 'buyer_name' => $bid['bidder_name'],
                'remarks' => $remarks ?? ('Auction ' . $au['auction_no'] . ' lot ' . $l['lot_no'])], $this->model->lotAssetIds($lotId), self::dbPaise($bid['amount']));
            $this->model->updateLot($lotId, ['status' => 'disposed']);
            if (array_filter($this->model->lots((int) $au['id']), static fn ($x) => $x['status'] === 'awarded') === []) {
                $this->model->updateAuction((int) $au['id'], ['status' => 'completed']);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['lot_id' => $lotId, 'disposal_date' => $date], 'Auction lot disposed');

        return $this->disposal($actor, $id);
    }

    /**
     * {disposal_kind: sale|write_off, reason, disposal_date, asset_ids, buyer_vendor_id, buyer_name, proceeds, remarks}
     * Finance office: condemned assets not in an auction are sold to a named buyer, or written off (proceeds: an insurance
     * settlement, buyer_name: the insurer).
     */
    public function dispose(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->assertAstLive($branch);
        $errors = [];
        $kind = $this->pick($input['disposal_kind'] ?? null, ['sale', 'write_off'], 'disposal_kind', $errors);
        $reason = $this->pick($input['reason'] ?? ($kind === 'sale' ? 'sold' : null), self::REASONS, 'reason', $errors);
        if ($kind === 'write_off' && $reason === 'sold') {
            $errors['reason'] = 'A write-off is not a sale; record a sale instead.';
        }
        $date = $this->date($input['disposal_date'] ?? ($this->today)(), 'disposal_date', $errors, true, 'Disposal date');
        $ids = self::idList($input['asset_ids'] ?? null);
        if ($ids === []) {
            $errors['asset_ids'] = 'Choose the assets to dispose.';
        }
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, $kind === 'write_off', 'Remarks');
        // A sale has a buyer and an amount; a write-off may carry an insurance settlement (M11-Q7) received from the insurer.
        $raw = $input['proceeds'] ?? null;
        $proceeds = $raw === null || $raw === '' ? 0 : self::paise($raw);
        if ($proceeds === null || ($kind === 'sale' && $proceeds <= 0)) {
            $errors['proceeds'] = $kind === 'sale' ? 'Sale amount: more than 0.' : 'Settlement: an amount with up to 2 decimals.';
            $proceeds = 0;
        }
        $vendorId = self::id($input['buyer_vendor_id'] ?? null);
        $vendor = $vendorId === null ? null : $this->model->vendor($vendorId);
        if ($vendorId !== null && $vendor === null) {
            $errors['buyer_vendor_id'] = 'Vendor not found.';
        }
        $buyer = $this->text($input['buyer_name'] ?? ($vendor['name'] ?? null), 200, 'buyer_name', $errors, $kind === 'sale' || $proceeds > 0, $kind === 'sale' ? 'Buyer' : 'Paid by');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $kind, $reason, $date, $ids, $remarks, $proceeds, $vendorId, $buyer) {
            $this->model->lockAstSettings($branch);
            if (($inLots = $this->model->assetsInLiveLots($branch, $ids)) !== []) {
                throw UniversityException::conflict('Assets in an auction lot are disposed through the auction (asset ids ' . implode(', ', $inLots) . ').', 'ASSET_IN_AUCTION');
            }

            return $this->doDispose($actor, $branch, ['disposal_kind' => $kind, 'reason' => $reason, 'disposal_date' => $date, 'lot_id' => null, 'buyer_vendor_id' => $vendorId,
                'buyer_name' => $buyer, 'remarks' => $remarks], $ids, $proceeds);
        });
        $this->log($actor, 'CREATE', $id, [], ['disposal_kind' => $kind, 'asset_ids' => $ids, 'proceeds' => self::rupees($proceeds)], 'Assets disposed');

        return $this->disposal($actor, $id);
    }

    // ================================================================ helpers

    /**
     * One disposal: depreciation up to the date, the journal, lines, old asset_disposals rows, assets disposed.
     * Runs inside the caller's transaction, after the settings lock.
     */
    private function doDispose(array $actor, int $branch, array $head, array $assetIds, int $proceeds): int
    {
        $date = $head['disposal_date'];
        if ($date > ($this->today)()) {
            throw UniversityException::validation(['disposal_date' => 'A disposal cannot be dated after today.']);
        }
        $assets = $this->model->lockAssets($branch, $assetIds);
        $pending = [];
        foreach ($assetIds as $assetId) {
            $a = $assets[$assetId] ?? null;
            if ($a === null || $a['source'] === null) {
                throw UniversityException::validation(['asset_ids' => 'Asset ' . $assetId . ' is not a university asset of this institution.']);
            }
            if ($a['status'] !== 'condemned') {
                throw UniversityException::conflict('Asset ' . $a['asset_code'] . ' is ' . $a['status'] . '; only condemned assets can be disposed.', 'NOT_CONDEMNED');
            }
            if ((int) $a['cost_fixed'] === 0 && $a['order_line_id'] !== null) {
                $pending[] = (int) $a['order_line_id'];
            }
        }
        if ($pending !== []) {
            $this->fixCosts($actor, $branch, $pending);
            $assets = $this->model->lockAssets($branch, $assetIds);
        }
        $engine = $this->engine();
        $rules = [];
        $work = [];
        foreach ($assets as $assetId => $a) {
            if ((int) $a['cost_fixed'] === 0) {
                throw UniversityException::conflict('The cost of ' . $a['asset_code'] . ' is not fixed yet (its invoice is not approved).', 'COST_NOT_FIXED');
            }
            if ($a['depreciated_to'] !== null && $a['depreciated_to'] >= $date) {
                throw UniversityException::conflict('Depreciation of ' . $a['asset_code'] . ' is posted up to ' . $a['depreciated_to'] . '; the disposal must be dated after it (undo the run first to go back).', 'DEPRECIATED_BEYOND');
            }
            if ($date < $a['acquired_on'] || (($last = $this->model->lastAcceptedMoveDate($assetId)) !== null && $date < $last)) {
                throw UniversityException::validation(['disposal_date' => 'Asset ' . $a['asset_code'] . ' was acquired or last moved after this date.']);
            }
            $cat = (int) $a['asset_category_id'];
            $rules[$cat] ??= $this->requireRule($branch, $cat);
            $slices = $engine->slices($a + ['asset_id' => $assetId], $date);
            $catchUp = array_sum(array_column($slices, 'amount'));
            $cost = self::dbPaise($a['cost']);
            $acc = self::dbPaise($a['accumulated_depreciation']) + $catchUp;
            $work[$assetId] = ['a' => $a, 'rule' => $rules[$cat], 'slices' => $slices, 'cost' => $cost, 'acc' => $acc, 'book' => $cost - $acc];
        }

        // Proceeds split by book value (by cost when nothing is left on the books, else equally); the last asset takes the rest.
        $weights = array_map(static fn ($w) => $w['book'], $work);
        if (array_sum($weights) <= 0) {
            $weights = array_map(static fn ($w) => $w['cost'], $work);
        }
        if (array_sum($weights) <= 0) {
            $weights = array_map(static fn () => 1, $work);
        }
        $totalWeight = array_sum($weights);
        $given = 0;
        $n = 0;
        foreach ($work as $assetId => &$w) {
            $n++;
            $w['proceeds'] = $n === count($work) ? $proceeds - $given : self::mulDiv($proceeds, $weights[$assetId], $totalWeight);
            $given += $w['proceeds'];
        }
        unset($w);

        $id = $this->model->insertDisposal($head + ['fk_branchID' => $branch, 'disposal_no' => $this->astNumber($branch, (int) $actor['id'], 'ast_disposal', $date),
            'proceeds' => self::rupees($proceeds), 'created_by' => $actor['id']]);
        $journal = [];
        $add = static function (string $role, string $side, int $amount, array $tags) use (&$journal): void {
            if ($amount <= 0) {
                return;
            }
            $k = $side . ':' . $role . ':' . json_encode($tags);
            $journal[$k] ??= ['role' => $role, 'entry_type' => $side, 'amount' => 0, 'tags' => $tags];
            $journal[$k]['amount'] += $amount;
        };
        $depLines = [];
        foreach ($work as $assetId => $w) {
            $rule = $w['rule'];
            foreach ($w['slices'] as $s) {
                $depLines[] = ['asset_id' => $assetId, 'disposal_id' => $id, 'from_date' => $s['from_date'], 'to_date' => $s['to_date'], 'days' => $s['days'], 'base_amount' => self::rupees($s['base']),
                    'amount' => self::rupees($s['amount']), 'expense_role' => $rule['expense_role'], 'accdep_role' => $rule['accdep_role']] + $s['tags'];
                $add($rule['expense_role'], 'Dr', $s['amount'], $s['tags']);
                $add($rule['accdep_role'], 'Cr', $s['amount'], $s['tags']);
            }
            $tags = self::postingTags($w['a']);
            $gain = $w['proceeds'] - $w['book'];
            $add($rule['accdep_role'], 'Dr', $w['acc'], $tags);
            $add('sale_proceeds', 'Dr', $w['proceeds'], $tags);
            $add('disposal_loss', 'Dr', -$gain, $tags);
            $add('disposal_gain', 'Cr', $gain, $tags);
            $add($rule['cost_role'], 'Cr', $w['cost'], $tags);
        }
        if ($depLines !== []) {
            $this->model->insertDepLines($depLines);
        }
        $what = ['auction' => 'Auction', 'sale' => 'Sale', 'write_off' => 'Write-off'][$head['disposal_kind']];
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_ast_disposal', 'document_id' => $id, 'event' => 'posted', 'date' => $date,
            'narration' => mb_substr($what . ' of ' . implode(', ', array_map(static fn ($w) => $w['a']['asset_code'], $work)) . ($head['buyer_name'] ? ' to ' . $head['buyer_name'] : ''), 0, 250),
            'lines' => array_values(array_map(static fn ($x) => ['amount' => self::rupees($x['amount'])] + $x, $journal))]);
        $this->model->updateDisposal($id, ['posting_id' => $posting['posting_id']]);

        foreach ($work as $assetId => $w) {
            $old = null;
            if ($this->model->oldDisposalOf($branch, $assetId) === null) {
                $old = $this->model->insertOldDisposal(['fk_branchID' => $branch, 'asset_id' => $assetId, 'disposal_date' => $date, 'disposal_reason' => $head['reason'],
                    'disposal_value' => self::rupees($w['proceeds']), 'buyer_vendor_id' => $head['buyer_vendor_id'], 'buyer_name' => $head['buyer_name'], 'remarks' => $head['remarks'],
                    'approved_by' => $actor['id'], 'voucher_id' => $posting['voucher_id'], 'created_by' => $actor['id']]);
            }
            $this->model->insertDisposalLine(['disposal_id' => $id, 'asset_id' => $assetId, 'cost' => self::rupees($w['cost']), 'accumulated_depreciation' => self::rupees($w['acc']),
                'book_value' => self::rupees($w['book']), 'proceeds' => self::rupees($w['proceeds']), 'gain_loss' => self::rupees($w['proceeds'] - $w['book']), 'asset_disposal_id' => $old]);
            $this->model->updateProfile($assetId, ['status' => 'disposed', 'accumulated_depreciation' => self::rupees($w['acc'])]
                + ($w['slices'] !== [] ? ['depreciated_to' => end($w['slices'])['to_date']] : []));
            $this->model->updateAssetRow($assetId, ['status' => 'disposed', 'current_value' => '0.00']);
            $this->model->addEvent($branch, $assetId, 'disposed', $date, ['disposal' => $head['disposal_kind'], 'book_value' => self::rupees($w['book']),
                'proceeds' => self::rupees($w['proceeds']), 'gain_loss' => self::rupees($w['proceeds'] - $w['book'])], (int) $actor['id']);
        }

        return $id;
    }

    /** [head, item rows, member ids] of a condemnation proposal. */
    private function condemnationInput(array $actor, int $branch, array $input, int $exceptId): array
    {
        $errors = [];
        $unitId = self::id($input['org_unit_id'] ?? null);
        if ($unitId === null || $this->model->orgUnit($branch, $unitId) === null) {
            $errors['org_unit_id'] = 'Choose the unit proposing the condemnation.';
        } elseif (!$this->isAssetOfficer($actor) && !in_array($unitId, $this->scopeUnits($actor), true)) {
            $errors['org_unit_id'] = 'You can only propose for units in your scope.';
        }
        $reason = $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason');
        $rows = $input['items'] ?? null;
        $items = [];
        if (!is_array($rows) || $rows === []) {
            $errors['items'] = 'Choose the assets to condemn.';
            $rows = [];
        }
        $ids = [];
        foreach (array_values($rows) as $k => $row) {
            $f = "items.$k.";
            $row = is_array($row) ? $row : [];
            $assetId = self::id($row['asset_id'] ?? null);
            $a = $assetId === null ? null : $this->model->asset($branch, $assetId);
            if ($a === null || $a['source'] === null) {
                $errors[$f . 'asset_id'] = 'Choose a university asset of this institution.';
                continue;
            }
            if (isset($ids[$assetId])) {
                $errors[$f . 'asset_id'] = 'Asset listed twice.';
            } elseif ($a['status'] !== 'in_use') {
                $errors[$f . 'asset_id'] = 'Asset ' . $a['asset_code'] . ' is ' . $a['status'] . '; only assets in use can be proposed.';
            } elseif ($unitId !== null && (int) $a['org_unit_id'] !== $unitId && !$this->isAssetOfficer($actor)) {
                $errors[$f . 'asset_id'] = 'Asset ' . $a['asset_code'] . ' belongs to another unit.';
            }
            $ids[$assetId] = true;
            $ground = $this->pick($row['ground'] ?? null, self::GROUNDS, $f . 'ground', $errors);
            $remarks = $this->text($row['remarks'] ?? null, 500, $f . 'remarks', $errors, false, 'Remarks');
            $items[] = ['asset_id' => $assetId, 'ground' => $ground, 'remarks' => $remarks];
        }
        if (($taken = $this->model->assetsOnLiveCondemnations($branch, array_keys($ids), $exceptId)) !== []) {
            $errors['items'] = 'Already on another open proposal: asset ids ' . implode(', ', $taken) . '.';
        }
        $members = self::idList($input['members'] ?? null);
        if (count($members) < self::MIN_MEMBERS) {
            $errors['members'] = 'Name a committee of at least ' . self::MIN_MEMBERS . ' staff.';
        }
        foreach ($members as $staffId) {
            if (($s = $this->model->staffBasic($branch, $staffId)) === null || $s['status'] !== 'Active') {
                $errors['members'] = 'Committee members must be active staff of this institution (' . $staffId . ').';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [['org_unit_id' => $unitId, 'reason' => $reason], $items, $members];
    }

    /** [head, lots] of an auction. */
    private function auctionInput(int $branch, array $input, int $exceptId): array
    {
        $errors = [];
        $date = $this->date($input['auction_date'] ?? null, 'auction_date', $errors, true, 'Auction date');
        $venue = $this->text($input['venue'] ?? null, 255, 'venue', $errors, false, 'Venue');
        $remarks = $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, false, 'Remarks');
        $rows = $input['lots'] ?? null;
        if (!is_array($rows) || $rows === []) {
            $errors['lots'] = 'Add at least one lot.';
            $rows = [];
        }
        $lots = [];
        $seen = [];
        foreach (array_values($rows) as $k => $row) {
            $f = "lots.$k.";
            $row = is_array($row) ? $row : [];
            $description = $this->text($row['description'] ?? null, 500, $f . 'description', $errors, true, 'Description');
            $reserve = self::paise($row['reserve_price'] ?? '0');
            if ($reserve === null) {
                $errors[$f . 'reserve_price'] = 'Reserve price: an amount with up to 2 decimals.';
            }
            $ids = self::idList($row['asset_ids'] ?? null);
            if ($ids === []) {
                $errors[$f . 'asset_ids'] = 'Choose the assets of the lot.';
            }
            $found = array_column($this->model->assets($branch, ['ids' => $ids === [] ? [0] : $ids]), null, 'id');
            foreach ($ids as $assetId) {
                $a = $found[$assetId] ?? null;
                if ($a === null || $a['status'] !== 'condemned') {
                    $errors[$f . 'asset_ids'] = 'Only condemned assets can be auctioned (' . ($a['asset_code'] ?? $assetId) . ').';
                } elseif (isset($seen[$assetId])) {
                    $errors[$f . 'asset_ids'] = 'Asset ' . $a['asset_code'] . ' is in two lots.';
                }
                $seen[$assetId] = true;
            }
            $lots[] = ['lot_no' => $k + 1, 'description' => $description, 'reserve_price' => self::rupees((int) $reserve), 'assets' => $ids];
        }
        if (($taken = $this->model->assetsInLiveLots($branch, array_keys($seen), $exceptId)) !== []) {
            $errors['lots'] = 'Already in another auction: asset ids ' . implode(', ', $taken) . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [['auction_date' => $date, 'venue' => $venue, 'remarks' => $remarks], $lots];
    }

    /** Every item has a recommendation; returns the items. */
    private function assertRecommended(int $id): array
    {
        $items = $this->model->condemnationItems($id);
        $open = array_filter($items, static fn ($i) => $i['recommendation'] === null);
        if ($open !== []) {
            throw UniversityException::conflict('The committee has not recommended on: ' . implode(', ', array_column($open, 'asset_code')) . '.', 'NOT_RECOMMENDED');
        }

        return $items;
    }

    private function requireCondemnation(array $actor, int $id): array
    {
        $c = $this->model->condemnation($actor['branch_id'], $id);
        $units = $this->visibleUnits($actor);
        if ($c === null || ($units !== null && !in_array((int) $c['org_unit_id'], $units, true)
            && !in_array((int) $actor['id'], array_map('intval', array_column($this->model->condemnationMembers($id), 'staff_id')), true))) {
            throw UniversityException::notFound('Condemnation proposal not found.');
        }

        return $c;
    }

    /** Locked draft or returned proposal the actor may change (asset officer or its proposer). */
    private function editableCondemnation(array $actor, int $branch, int $id): array
    {
        $c = $this->model->condemnation($branch, $id, true);
        if (!in_array($c['status'], ['draft', 'returned'], true)) {
            throw UniversityException::conflict('Only a draft or returned proposal can be changed or sent; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
        }
        if (!$this->isAssetOfficer($actor) && (int) $c['created_by'] !== (int) $actor['id']) {
            throw new UniversityException(403, 'Only the asset officer or the proposer can change this proposal.', 'FORBIDDEN');
        }

        return $c;
    }

    private function requireAuction(int $branch, int $id, bool $lock = false): array
    {
        $au = $this->model->auction($branch, $id, $lock);
        if ($au === null) {
            throw UniversityException::notFound('Auction not found.');
        }

        return $au;
    }

    private function editableAuction(int $branch, int $id): array
    {
        $au = $this->requireAuction($branch, $id, true);
        if (!in_array($au['status'], ['draft', 'returned'], true)) {
            throw UniversityException::conflict('Only a draft or returned auction can be changed or sent; this one is ' . $au['status'] . '.', 'INVALID_STATUS');
        }

        return $au;
    }

    private function assertAuctionReader(array $actor): void
    {
        $this->assertReady($actor);
        if (!$this->isFinance($actor) && !$this->isAssetOfficer($actor)) {
            throw new UniversityException(403, 'Only the finance office or the asset officer can see auctions and disposals.', 'FORBIDDEN');
        }
    }

    private function pick($value, array $allowed, string $field, array &$errors): ?string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $errors[$field] = 'Choose one of: ' . implode(', ', $allowed) . '.';

            return null;
        }

        return $value;
    }

    private function presentCondemnation(array $c, bool $detail): array
    {
        $out = ['id' => (int) $c['id'], 'condemn_no' => $c['condemn_no'], 'org_unit_id' => (int) $c['org_unit_id'], 'org_unit_code' => $c['org_unit_code'], 'org_unit_name' => $c['org_unit_name'],
            'reason' => $c['reason'], 'status' => $c['status'], 'workflow_instance_id' => $c['workflow_instance_id'] === null ? null : (int) $c['workflow_instance_id'],
            'created_by' => (int) $c['created_by'], 'created_at' => $c['created_at'], 'submitted_at' => $c['submitted_at'], 'decided_at' => $c['decided_at']];
        if ($detail) {
            $out['items'] = array_map(static fn ($i) => ['asset_id' => (int) $i['asset_id'], 'asset_code' => $i['asset_code'], 'asset_name' => $i['asset_name'], 'asset_status' => $i['asset_m11_status'],
                'cost' => $i['cost'], 'accumulated_depreciation' => $i['accumulated_depreciation'], 'ground' => $i['ground'], 'recommendation' => $i['recommendation'],
                'estimated_value' => $i['estimated_value'], 'remarks' => $i['remarks']], $this->model->condemnationItems((int) $c['id']));
            $out['members'] = array_map(static fn ($m) => ['staff_id' => (int) $m['staff_id'], 'name' => $m['name'], 'signed_at' => $m['signed_at']],
                $this->model->condemnationMembers((int) $c['id']));
        }

        return $out;
    }

    private function presentAuction(array $au, bool $detail): array
    {
        $out = ['id' => (int) $au['id'], 'auction_no' => $au['auction_no'], 'auction_date' => $au['auction_date'], 'venue' => $au['venue'], 'remarks' => $au['remarks'], 'status' => $au['status'],
            'workflow_instance_id' => $au['workflow_instance_id'] === null ? null : (int) $au['workflow_instance_id'], 'created_by' => (int) $au['created_by'], 'created_at' => $au['created_at']];
        if ($detail) {
            $bids = $this->model->bids((int) $au['id']);
            $out['lots'] = array_map(fn ($l) => ['id' => (int) $l['id'], 'lot_no' => (int) $l['lot_no'], 'description' => $l['description'], 'reserve_price' => $l['reserve_price'], 'status' => $l['status'],
                'asset_ids' => $this->model->lotAssetIds((int) $l['id']),
                'bids' => array_values(array_map(static fn ($b) => ['id' => (int) $b['id'], 'bidder_id' => (int) $b['bidder_id'], 'bidder_name' => $b['bidder_name'], 'amount' => $b['amount'],
                    'is_awarded' => (int) $b['is_awarded'] === 1], array_filter($bids, static fn ($b) => (int) $b['lot_id'] === (int) $l['id'])))], $this->model->lots((int) $au['id']));
            $out['bidders'] = array_map(static fn ($b) => ['id' => (int) $b['id'], 'vendor_id' => $b['vendor_id'] === null ? null : (int) $b['vendor_id'], 'bidder_name' => $b['bidder_name'],
                'emd_amount' => $b['emd_amount'], 'emd_reference' => $b['emd_reference']], $this->model->bidders((int) $au['id']));
        }

        return $out;
    }

    private function presentDisposal(array $d, bool $detail): array
    {
        $out = ['id' => (int) $d['id'], 'disposal_no' => $d['disposal_no'], 'disposal_kind' => $d['disposal_kind'], 'reason' => $d['reason'], 'disposal_date' => $d['disposal_date'],
            'lot_id' => $d['lot_id'] === null ? null : (int) $d['lot_id'], 'buyer_vendor_id' => $d['buyer_vendor_id'] === null ? null : (int) $d['buyer_vendor_id'], 'buyer_name' => $d['buyer_name'],
            'proceeds' => $d['proceeds'], 'remarks' => $d['remarks'], 'posting_id' => $d['posting_id'] === null ? null : (int) $d['posting_id'], 'created_by' => (int) $d['created_by'],
            'created_at' => $d['created_at']];
        if (isset($d['asset_count'])) {
            $out['asset_count'] = (int) $d['asset_count'];
        }
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['asset_id' => (int) $l['asset_id'], 'asset_code' => $l['asset_code'], 'asset_name' => $l['asset_name'], 'cost' => $l['cost'],
                'accumulated_depreciation' => $l['accumulated_depreciation'], 'book_value' => $l['book_value'], 'proceeds' => $l['proceeds'], 'gain_loss' => $l['gain_loss']],
                $this->model->disposalLines((int) $d['id']));
            $out['depreciation'] = array_map(static fn ($l) => ['asset_id' => (int) $l['asset_id'], 'from_date' => $l['from_date'], 'to_date' => $l['to_date'], 'days' => (int) $l['days'],
                'amount' => $l['amount']], $this->model->depLines(['disposal_id' => (int) $d['id']]));
        }

        return $out;
    }
}
