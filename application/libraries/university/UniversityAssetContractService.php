<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAssetSupport.php';

/**
 * M11 warranty, AMC and insurance contracts and insurance claims (design
 * docs/university/E5_M11_Fixed_Assets_Design.html, M11-Q7). The asset
 * officer keeps them; the finance office reads them. No posting: premiums and
 * AMC charges are paid through M9 bills or M8 orders, and a claim settlement
 * is entered as proceeds when the asset is written off.
 *
 * The warranty dates on assets follow the active warranty contracts, so the
 * existing asset screens show them.
 */
class UniversityAssetContractService
{
    use UniversityAssetSupport;

    private const KINDS = ['warranty', 'amc', 'insurance'];
    private const CLAIM_ENDS = ['settled', 'rejected', 'withdrawn'];

    private string $auditModule = 'UniversityAssets';
    private $model;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $poster = null;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /** Filters: contract_kind, status, asset_id, vendor_id, ending_by. */
    public function contracts(array $actor, array $filters): array
    {
        $this->assertReader($actor);
        $where = [];
        foreach (['contract_kind', 'status', 'ending_by'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }
        foreach (['asset_id', 'vendor_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }

        return array_map(fn ($c) => $this->present($c, false), $this->model->contracts($actor['branch_id'], $where));
    }

    public function contract(array $actor, int $id): array
    {
        $this->assertReader($actor);

        return $this->present($this->requireContract($actor['branch_id'], $id), true);
    }

    /**
     * {contract_kind, vendor_id?, party_name, reference_no?, start_date, end_date, amount?, sum_insured? (insurance),
     *  visits_per_year? (AMC), remarks?, asset_ids} Asset officer.
     */
    public function createContract(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $id = $this->model->transaction(function () use ($actor, $branch, $input) {
            $this->model->lockAstSettings($branch);
            [$row, $assets] = $this->contractInput($branch, $input, null);
            $id = $this->model->insertContract($row + ['fk_branchID' => $branch, 'created_by' => $actor['id']]);
            $this->model->replaceContractAssets($id, $assets);
            $this->syncWarranty($branch, $row['contract_kind'] === 'warranty' ? $assets : []);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['contract_kind' => $input['contract_kind'] ?? null, 'asset_ids' => $input['asset_ids'] ?? []], 'Asset contract added');

        return $this->contract($actor, $id);
    }

    /** Same input as create (contract_kind cannot change); an active contract. */
    public function updateContract(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $old = $this->requireContract($branch, $id);
        if ($old['status'] !== 'active') {
            throw UniversityException::conflict('A cancelled contract cannot be changed.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($branch, $id, $input, $old) {
            $this->model->lockAstSettings($branch);
            [$row, $assets] = $this->contractInput($branch, $input, $old);
            $before = $this->model->contractAssetIds($id);
            $claimed = array_map('intval', array_column($this->model->claims($branch, ['contract_id' => $id]), 'asset_id'));
            if (($gone = array_diff($claimed, $assets)) !== []) {
                throw UniversityException::conflict('Assets with claims on this contract cannot be taken off it (asset ids ' . implode(', ', $gone) . ').', 'HAS_CLAIMS');
            }
            $this->model->updateContract($id, $row);
            $this->model->replaceContractAssets($id, $assets);
            $this->syncWarranty($branch, $old['contract_kind'] === 'warranty' ? array_merge($before, $assets) : []);
        });
        $this->log($actor, 'UPDATE', $id, ['end_date' => $old['end_date']], ['end_date' => $input['end_date'] ?? null], 'Asset contract changed');

        return $this->contract($actor, $id);
    }

    /** {reason} Asset officer; open claims must be closed first. */
    public function cancelContract(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $c = $this->requireContract($branch, $id);
        if ($c['status'] !== 'active') {
            throw UniversityException::conflict('The contract is already cancelled.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($branch, $id, $c, $reason) {
            $this->model->lockAstSettings($branch);
            if ($this->model->claims($branch, ['contract_id' => $id, 'status' => 'open']) !== []) {
                throw UniversityException::conflict('Close the open claims of this contract first.', 'OPEN_CLAIMS');
            }
            $this->model->updateContract($id, ['status' => 'cancelled', 'remarks' => mb_substr(trim(($c['remarks'] ? $c['remarks'] . ' | ' : '') . 'Cancelled: ' . $reason), 0, 500)]);
            $this->syncWarranty($branch, $c['contract_kind'] === 'warranty' ? $this->model->contractAssetIds($id) : []);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'active'], ['status' => 'cancelled', 'reason' => $reason], 'Asset contract cancelled');

        return $this->contract($actor, $id);
    }

    // ------------------------------------------------------------------ claims

    /** Filters: contract_id, asset_id, status. */
    public function claims(array $actor, array $filters): array
    {
        $this->assertReader($actor);
        $where = [];
        foreach (['contract_id', 'asset_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['status'] = $filters['status'];
        }

        return array_map(fn ($c) => $this->presentClaim($c), $this->model->claims($actor['branch_id'], $where));
    }

    /** {asset_id, claim_date, cause, amount_claimed, remarks?} Asset officer: a claim on an active insurance contract covering the asset. */
    public function createClaim(array $actor, int $contractId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $c = $this->requireContract($branch, $contractId);
        if ($c['contract_kind'] !== 'insurance' || $c['status'] !== 'active') {
            throw UniversityException::conflict('Claims are made on an active insurance contract.', 'NOT_INSURANCE');
        }
        $errors = [];
        $assetId = self::id($input['asset_id'] ?? null);
        if ($assetId === null || !in_array($assetId, $this->model->contractAssetIds($contractId), true)) {
            $errors['asset_id'] = 'Choose an asset covered by this policy.';
        }
        $date = $this->date($input['claim_date'] ?? ($this->today)(), 'claim_date', $errors, true, 'Claim date');
        if ($date !== null && ($date < $c['start_date'] || $date > ($this->today)())) {
            $errors['claim_date'] = 'The claim date must be within the policy (from ' . $c['start_date'] . ') and not after today.';
        }
        $cause = $this->text($input['cause'] ?? null, 500, 'cause', $errors, true, 'Cause');
        $amount = self::paise($input['amount_claimed'] ?? null);
        if ($amount === null || $amount <= 0) {
            $errors['amount_claimed'] = 'Amount claimed: more than 0.';
        }
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insertClaim(['fk_branchID' => $branch, 'contract_id' => $contractId, 'asset_id' => $assetId, 'claim_date' => $date, 'cause' => $cause,
            'amount_claimed' => self::rupees($amount), 'remarks' => $remarks, 'created_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], ['contract_id' => $contractId, 'asset_id' => $assetId, 'amount_claimed' => self::rupees($amount)], 'Insurance claim made');

        return $this->presentClaim($this->model->claim($branch, $id));
    }

    /** {status: settled|rejected|withdrawn, amount_settled? (settled), settled_on? (settled), remarks?} Asset officer closes an open claim. */
    public function closeClaim(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $cl = $this->model->claim($branch, $id);
        if ($cl === null) {
            throw UniversityException::notFound('Claim not found.');
        }
        if ($cl['status'] !== 'open') {
            throw UniversityException::conflict('The claim is already ' . $cl['status'] . '.', 'INVALID_STATUS');
        }
        $errors = [];
        $status = is_string($input['status'] ?? null) && in_array($input['status'], self::CLAIM_ENDS, true) ? $input['status'] : null;
        if ($status === null) {
            $errors['status'] = 'Choose one of: ' . implode(', ', self::CLAIM_ENDS) . '.';
        }
        $row = ['status' => $status];
        if ($status === 'settled') {
            $settled = self::paise($input['amount_settled'] ?? null);
            if ($settled === null) {
                $errors['amount_settled'] = 'Amount settled: an amount with up to 2 decimals.';
            }
            $on = $this->date($input['settled_on'] ?? ($this->today)(), 'settled_on', $errors, true, 'Settled on');
            if ($on !== null && ($on < $cl['claim_date'] || $on > ($this->today)())) {
                $errors['settled_on'] = 'Between the claim date and today.';
            }
            $row += ['amount_settled' => self::rupees((int) $settled), 'settled_on' => $on];
        }
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, $status !== 'settled', 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateClaim($id, $row + ['remarks' => $remarks ?? $cl['remarks']]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'open'], $row, 'Insurance claim closed');

        return $this->presentClaim($this->model->claim($branch, $id));
    }

    // ================================================================ helpers

    /** [contract row, asset ids]. */
    private function contractInput(int $branch, array $input, ?array $old): array
    {
        $errors = [];
        $kind = $old['contract_kind'] ?? (is_string($input['contract_kind'] ?? null) && in_array($input['contract_kind'], self::KINDS, true) ? $input['contract_kind'] : null);
        if ($kind === null) {
            $errors['contract_kind'] = 'Choose one of: ' . implode(', ', self::KINDS) . '.';
        }
        $vendorId = self::id($input['vendor_id'] ?? null);
        $vendor = $vendorId === null ? null : $this->model->vendor($vendorId);
        if ($vendorId !== null && $vendor === null) {
            $errors['vendor_id'] = 'Vendor not found.';
        }
        $party = $this->text($input['party_name'] ?? ($vendor['name'] ?? null), 200, 'party_name', $errors, true, $kind === 'insurance' ? 'Insurer' : 'Vendor');
        $ref = $this->text($input['reference_no'] ?? null, 100, 'reference_no', $errors, $kind === 'insurance', $kind === 'insurance' ? 'Policy number' : 'Reference');
        $start = $this->date($input['start_date'] ?? null, 'start_date', $errors, true, 'From');
        $end = $this->date($input['end_date'] ?? null, 'end_date', $errors, true, 'To');
        if ($start !== null && $end !== null && $end < $start) {
            $errors['end_date'] = 'The end date cannot be before the start date.';
        }
        $amount = self::paise($input['amount'] ?? '0');
        if ($amount === null) {
            $errors['amount'] = 'Amount: up to 2 decimals.';
        }
        $insured = null;
        if ($kind === 'insurance') {
            $insured = self::paise($input['sum_insured'] ?? null);
            if ($insured === null || $insured <= 0) {
                $errors['sum_insured'] = 'Sum insured: more than 0.';
            }
        }
        $visits = null;
        if ($kind === 'amc' && ($input['visits_per_year'] ?? null) !== null && $input['visits_per_year'] !== '') {
            $visits = filter_var($input['visits_per_year'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 52]]);
            if ($visits === false) {
                $errors['visits_per_year'] = 'Visits per year: 0 to 52.';
                $visits = null;
            }
        }
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        $ids = self::idList($input['asset_ids'] ?? null);
        if ($ids === []) {
            $errors['asset_ids'] = 'Choose the assets covered.';
        }
        $found = array_column($this->model->assets($branch, ['ids' => $ids === [] ? [0] : $ids]), null, 'id');
        foreach ($ids as $assetId) {
            $a = $found[$assetId] ?? null;
            if ($a === null || $a['source'] === null || $a['status'] === 'disposed') {
                $errors['asset_ids'] = 'Only university assets not disposed can be covered (' . ($a['asset_code'] ?? $assetId) . ').';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [['contract_kind' => $kind, 'vendor_id' => $vendorId, 'party_name' => $party, 'reference_no' => $ref, 'start_date' => $start, 'end_date' => $end,
            'amount' => self::rupees((int) $amount), 'sum_insured' => $insured === null ? null : self::rupees($insured), 'visits_per_year' => $visits, 'remarks' => $remarks], $ids];
    }

    /** assets.warranty_start/end_date follow the active warranty ending last. */
    private function syncWarranty(int $branch, array $assetIds): void
    {
        foreach (array_unique($assetIds) as $assetId) {
            $best = null;
            foreach ($this->model->contracts($branch, ['asset_id' => (int) $assetId, 'contract_kind' => 'warranty', 'status' => 'active']) as $c) {
                if ($best === null || $c['end_date'] > $best['end_date']) {
                    $best = $c;
                }
            }
            $this->model->updateAssetRow((int) $assetId, ['warranty_start_date' => $best['start_date'] ?? null, 'warranty_end_date' => $best['end_date'] ?? null]);
        }
    }

    private function requireContract(int $branch, int $id): array
    {
        $c = $this->model->contract($branch, $id);
        if ($c === null) {
            throw UniversityException::notFound('Contract not found.');
        }

        return $c;
    }

    private function assertReader(array $actor): void
    {
        $this->assertReady($actor);
        if (!$this->isFinance($actor) && !$this->isAssetOfficer($actor)) {
            throw new UniversityException(403, 'Only the finance office or the asset officer can see asset contracts.', 'FORBIDDEN');
        }
    }

    private function present(array $c, bool $detail): array
    {
        $out = ['id' => (int) $c['id'], 'contract_kind' => $c['contract_kind'], 'vendor_id' => $c['vendor_id'] === null ? null : (int) $c['vendor_id'], 'party_name' => $c['party_name'],
            'reference_no' => $c['reference_no'], 'start_date' => $c['start_date'], 'end_date' => $c['end_date'], 'amount' => $c['amount'], 'sum_insured' => $c['sum_insured'],
            'visits_per_year' => $c['visits_per_year'] === null ? null : (int) $c['visits_per_year'], 'remarks' => $c['remarks'], 'status' => $c['status'],
            'expired' => $c['end_date'] < ($this->today)(), 'created_by' => (int) $c['created_by'], 'created_at' => $c['created_at']];
        if (isset($c['asset_count'])) {
            $out['asset_count'] = (int) $c['asset_count'];
        }
        if ($detail) {
            $ids = $this->model->contractAssetIds((int) $c['id']);
            $out['assets'] = array_map(static fn ($a) => ['id' => (int) $a['id'], 'asset_code' => $a['asset_code'], 'asset_name' => $a['asset_name'], 'status' => $a['status']],
                $ids === [] ? [] : $this->model->assets((int) $c['fk_branchID'], ['ids' => $ids]));
            $out['claims'] = array_map(fn ($cl) => $this->presentClaim($cl), $this->model->claims((int) $c['fk_branchID'], ['contract_id' => (int) $c['id']]));
        }

        return $out;
    }

    private function presentClaim(array $cl): array
    {
        return ['id' => (int) $cl['id'], 'contract_id' => (int) $cl['contract_id'], 'reference_no' => $cl['reference_no'], 'party_name' => $cl['party_name'], 'asset_id' => (int) $cl['asset_id'],
            'asset_code' => $cl['asset_code'], 'claim_date' => $cl['claim_date'], 'cause' => $cl['cause'], 'amount_claimed' => $cl['amount_claimed'], 'amount_settled' => $cl['amount_settled'],
            'settled_on' => $cl['settled_on'], 'status' => $cl['status'], 'remarks' => $cl['remarks'], 'created_at' => $cl['created_at']];
    }
}
