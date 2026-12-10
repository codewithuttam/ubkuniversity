<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityBudgetSupport.php';
require_once __DIR__ . '/UniversityBudgetControl.php';

/**
 * Shared pieces of the M8a procurement services. Expects $this->model
 * (UniversityProcurementModel), $this->control (UniversityBudgetControl),
 * $this->audit, $this->today, $this->now, $this->scopes and $this->fileRoot.
 *
 * Quantities are integer thousandths ("milli"), money integer paise. Products
 * are worked out with mulDiv() so nothing overflows or goes through floats.
 *
 * The M6 commitment of a requisition line (source proc_requisition /
 * requisition id / line id) always equals: what approved orders commit for it
 * (proc_order_commitments) + the estimate of the quantity still unordered while
 * the line is open (syncCommitments).
 */
trait UniversityProcurementSupport
{
    use UniversityBudgetSupport;

    private static array $DEFAULT_PATTERNS = ['proc_requisition' => 'PR/{FY}/{SEQ4}', 'proc_order' => 'PO/{FY}/{SEQ4}', 'proc_receipt' => 'GRN/{FY}/{SEQ4}',
        'proc_invoice' => 'VI/{FY}/{SEQ4}', 'proc_payment' => 'PV/{FY}/{SEQ4}', 'proc_tender' => 'TND/{FY}/{SEQ4}', 'uni_exp_request' => 'EXR/{FY}/{SEQ5}',
        'uni_exp_advance' => 'ADV/{FY}/{SEQ5}', 'uni_exp_claim' => 'CLM/{FY}/{SEQ5}', 'uni_exp_bill' => 'EXB/{FY}/{SEQ5}', 'uni_exp_payment' => 'EXP/{FY}/{SEQ5}'];

    /** Administrator, or staff holding the M3 position purchase_officer (M8-Q1). */
    private function isPurchase(array $actor): bool
    {
        return !empty($actor['is_admin']) || $this->model->holdsPosition($actor['branch_id'], $actor['id'], 'purchase_officer', ($this->today)());
    }

    private function assertPurchase(array $actor): void
    {
        if (!$this->isPurchase($actor)) {
            throw new UniversityException(403, 'Only the purchase office (administrator or Purchase Officer) can do this.', 'FORBIDDEN');
        }
    }

    /** Purchase office, finance office, or staff whose scope covers the unit. */
    private function canUseUnit(array $actor, int $unitId): bool
    {
        return $this->isPurchase($actor) || $this->isFinance($actor) || in_array($unitId, $this->scopeUnits($actor), true);
    }

    /** Actor array for events made by an approval listener: the last person who approved. */
    private function approverActor(int $branchId, int $instanceId): array
    {
        $a = $this->model->lastApprover($instanceId) ?? ['actor_id' => 0, 'actor_type' => 'admin'];

        return ['id' => (int) $a['actor_id'], 'branch_id' => $branchId, 'is_admin' => $a['actor_type'] === 'admin', 'ip' => null];
    }

    // ------------------------------------------------------------------ numbers

    private function nextNumber(int $branchId, int $actorId, string $key, array $year): string
    {
        $series = $this->model->numberSeries($branchId, $key);
        if ($series === null) {
            $this->model->saveNumberSeries($branchId, $key, ['pattern' => self::$DEFAULT_PATTERNS[$key], 'seq_scope' => 'year', 'updated_by' => $actorId]);
            $series = $this->model->numberSeries($branchId, $key);
        }
        $scopeKey = $series['seq_scope'] === 'year' ? 'FY' . $year['id'] : 'B';
        $yyyy = substr((string) $year['start_date'], 0, 4);
        for ($try = 0; $try < 50; $try++) {
            $n = $this->model->nextCounter((int) $series['id'], $scopeKey);
            $value = (string) preg_replace_callback('/\{(FY|YYYY|YY|SEQ([3-6]))\}/', static function ($m) use ($year, $yyyy, $n) {
                switch ($m[1]) {
                    case 'FY':
                        return $year['code'];
                    case 'YYYY':
                        return $yyyy;
                    case 'YY':
                        return substr($yyyy, 2);
                }

                return str_pad((string) $n, (int) $m[2], '0', STR_PAD_LEFT);
            }, (string) $series['pattern']);
            if (!$this->model->numberTaken($branchId, $key, $value)) {
                return $value;
            }
        }
        throw UniversityException::conflict('Could not find a free number for ' . $key . '. Check the number pattern.', 'NUMBER_EXHAUSTED');
    }

    // ------------------------------------------------------------------ vendors

    /** Why the vendor cannot get an order on $date (null = it can): approved in M7 and not blacklisted (M8-Q6). */
    private function vendorProblem(int $branchId, int $vendorId, string $date): ?string
    {
        $v = $vendorId > 0 ? $this->model->vendor($vendorId) : null;
        if ($v === null) {
            return 'Vendor not found.';
        }
        if ($v['profile_status'] !== 'approved') {
            return 'Vendor ' . $v['name'] . ' is not approved for the university (status: ' . ($v['profile_status'] ?? 'not registered') . ').';
        }
        if (($b = $this->model->activeBlacklist($branchId, $vendorId, $date)) !== null) {
            return 'Vendor ' . $v['name'] . ' is blacklisted from ' . $b['from_date'] . ($b['to_date'] ? ' to ' . $b['to_date'] : '') . '.';
        }

        return null;
    }

    // ------------------------------------------------------------- quantities

    /** "12.5" -> 12500; null when not a positive quantity with up to 3 decimals within the limit. */
    private static function milli($value): ?int
    {
        $text = is_string($value) ? trim($value) : (is_int($value) ? (string) $value : (is_float($value) ? rtrim(rtrim(sprintf('%.3f', $value), '0'), '.') : ''));
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/', $text, $m)) {
            return null;
        }
        $v = (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0');

        return $v > 0 && $v <= 999999999 ? $v : null;
    }

    /** DECIMAL(15,3) column -> milli. */
    private static function dbMilli($value): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) ($value ?? '0'), 2), 2, '');

        return (int) $whole * 1000 + (int) str_pad(substr($fraction, 0, 3), 3, '0');
    }

    private static function qtyText(int $milli): string
    {
        return intdiv($milli, 1000) . '.' . str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** round(a * b / c), half up, for a, b >= 0, c > 0, without overflow while c * b < 4.6e18. */
    private static function mulDiv(int $a, int $b, int $c): int
    {
        $q = intdiv($a, $c);
        $r = $a % $c;

        return $q * $b + intdiv(2 * $r * $b + $c, 2 * $c);
    }

    // ---------------------------------------------------------- commitments

    /**
     * Brings each requisition line's M6 commitment to: approved ordered amount + estimate of the unordered
     * rest while the line is open. Lines whose budget was never set aside (not approved, or waiting for
     * over-budget approval) are skipped. Run inside the caller's transaction, after the lines were locked.
     */
    private function syncCommitments(array $actor, int $branchId, array $lineIds, string $stepKey): void
    {
        if ($lineIds === []) {
            return;
        }
        foreach ($this->model->requisitionLines($branchId, ['ids' => $lineIds]) as $l) {
            if (!in_array($l['commitment_status'], UniversityBudgetControl::OPEN, true)) {
                continue;
            }
            $qty = self::dbMilli($l['quantity']);
            $approvedQty = min(self::dbMilli($l['approved_quantity']), $qty);
            $approved = self::dbPaise($l['approved_amount']);
            $rest = $l['status'] === 'open' ? self::mulDiv(self::dbPaise($l['estimated_amount']), $qty - $approvedQty, $qty) : 0;
            $target = $approved + $rest;
            $source = ['source_module' => 'proc_requisition', 'document_id' => (int) $l['requisition_id'], 'line_key' => (string) $l['id']];
            if ($target === 0) {
                $this->control->close($actor, $source);
            } elseif ($target !== self::dbPaise($l['commitment_amount']) || ($approved > 0 && $l['commitment_status'] === 'reserved')) {
                $this->control->adjust($actor, $source + ['amount' => self::rupees($target), 'step_key' => $stepKey, 'convert' => $approved > 0]);
            }
        }
    }

    /** ordered_quantity of the lines = quantity on live orders. */
    private function refreshLines(array $lineIds): void
    {
        $live = $this->model->liveOrderedQuantities($lineIds);
        foreach ($lineIds as $id) {
            $this->model->updateRequisitionLine((int) $id, ['ordered_quantity' => $live[$id] ?? '0.000']);
        }
    }

    /** Status of approved requisitions from their lines: approved, partly ordered, ordered, closed. */
    private function refreshRequisitions(int $branchId, array $requisitionIds): void
    {
        foreach (array_unique($requisitionIds) as $id) {
            $r = $this->model->requisition($branchId, (int) $id);
            if ($r === null || !in_array($r['status'], ['approved', 'partly_ordered', 'ordered'], true)) {
                continue;
            }
            $lines = $this->model->requisitionLines($branchId, ['requisition_ids' => [(int) $id]]);
            $allClosed = true;
            $allDone = true;
            $anyOrdered = false;
            foreach ($lines as $l) {
                $ordered = self::dbMilli($l['approved_quantity']);
                $anyOrdered = $anyOrdered || $ordered > 0;
                $allClosed = $allClosed && $l['status'] === 'closed';
                $allDone = $allDone && ($l['status'] === 'closed' || $ordered >= self::dbMilli($l['quantity']));
            }
            $status = $allClosed ? 'closed' : ($allDone ? 'ordered' : ($anyOrdered ? 'partly_ordered' : 'approved'));
            if ($status !== $r['status']) {
                $this->model->updateRequisition((int) $id, ['status' => $status] + ($status === 'closed' && $r['closed_at'] === null ? ['closed_at' => ($this->now)()] : []));
            }
        }
    }

    /** Budget still available for a key in a year (rupees string), or null when the year is unknown. */
    private function availableFor(int $branchId, int $yearId, int $unitId, int $headId, int $fundId): ?string
    {
        $year = $this->model->year($branchId, $yearId);
        if ($year === null) {
            return null;
        }
        $id = $this->model->allocationIdByKey($branchId, $yearId, $unitId, $headId, $fundId, null);
        $actual = self::dbPaise($this->model->actualFor($year['start_date'], $year['end_date'], $unitId, $headId, $fundId));

        return self::rupees(self::figures($id === null ? [] : $this->model->allocation($branchId, $id), $actual)['available']);
    }

    // ------------------------------------------------------------------ files

    /** @return array{content:string, name:string, mime:string} PDF / JPEG / PNG up to 10 MB. */
    private function readUpload(?array $file): array
    {
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        if ($path === '' || !is_file($path)) {
            throw UniversityException::validation(['file' => 'Attach the file.']);
        }
        $size = (int) filesize($path);
        if ($size <= 0 || $size > 10485760) {
            throw UniversityException::validation(['file' => 'The file must be between 1 byte and 10 MB.']);
        }
        $content = (string) file_get_contents($path);
        foreach ([['%PDF-', 'application/pdf'], ["\xFF\xD8\xFF", 'image/jpeg'], ["\x89PNG\r\n\x1A\n", 'image/png']] as [$magic, $mime]) {
            if (str_starts_with($content, $magic)) {
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($file['name'] ?? 'file')));

                return ['content' => $content, 'name' => mb_substr($name !== '' ? $name : 'file', 0, 150), 'mime' => $mime];
            }
        }
        throw UniversityException::validation(['file' => 'The file must be PDF, JPEG or PNG.']);
    }

    /** Writes under secure/uniproc/{branch}/{folder}/ (never served by the web server); returns the relative path. */
    private function writeFile(int $branchId, string $folder, string $content): string
    {
        if ($this->fileRoot === null) {
            throw new RuntimeException('Procurement file storage is not configured.');
        }
        $relative = $branchId . '/' . $folder . '/' . bin2hex(random_bytes(16)) . '.bin';
        $full = rtrim($this->fileRoot, '/\\') . '/' . $relative;
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0750, true) && !is_dir(dirname($full))) {
            throw new RuntimeException('Cannot create the procurement file folder.');
        }
        if (file_put_contents($full, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Cannot write the procurement file.');
        }

        return $relative;
    }

    private function readFile(string $relative, string $sha256): string
    {
        $full = rtrim((string) $this->fileRoot, '/\\') . '/' . $relative;
        if (str_contains($relative, '..') || !is_file($full)) {
            throw UniversityException::notFound('The file is missing from storage.');
        }
        $content = (string) file_get_contents($full);
        if (!hash_equals($sha256, hash('sha256', $content))) {
            throw UniversityException::conflict('The stored file does not match its checksum.', 'FILE_CHANGED');
        }

        return $content;
    }

    private function presentAttachment(array $a): array
    {
        return ['id' => (int) $a['id'], 'kind' => $a['kind'], 'quotation_id' => $a['quotation_id'] === null ? null : (int) $a['quotation_id'], 'original_name' => $a['original_name'],
            'mime_type' => $a['mime_type'], 'size_bytes' => (int) $a['size_bytes'], 'uploaded_by' => (int) $a['uploaded_by'], 'uploaded_at' => $a['uploaded_at']];
    }

    // ------------------------------------------------------------------ input

    private function text($value, int $max, string $field, array &$errors, bool $required, string $label): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ($text === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        if (mb_strlen($text) > $max) {
            $errors[$field] = $label . ' can be up to ' . $max . ' characters.';

            return null;
        }

        return $text;
    }

    private static function id($value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
