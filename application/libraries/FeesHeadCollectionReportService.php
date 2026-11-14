<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Builds the "Complete Fees Collection (With Head)" report: one row per
 * money receipt (like a bank statement), the received amount split across
 * the fee heads it paid, grouped and totalled by FEE GROUP - the group each
 * head is assigned to in Fees Master (fee_groups_feetype.fees_group_id ->
 * fee_groups.name). Group names are whatever the school created, so the
 * report has no fixed group names.
 *
 * The group is taken from each collected fee row (student_fees_master ->
 * fee_groups_feetype), not from the fee type, because the same fee type
 * can sit in different groups for different classes/sessions. A column is
 * therefore one (group, fee type) pair.
 *
 * Collections that are not in any fee group (transport, late fee, online
 * admission payments, excess) go to the group "Other Collections".
 *
 * How a receipt is split (all maths in paise so every row adds up exactly):
 *  1. Gross components = each (group, fee type) on the receipt + transport
 *     + late fee (fee_receipt.total_fine, else the per-head late_fine sum).
 *  2. The receipt discount is taken off the heads and transport pro rata.
 *  3. The amount actually received is spread pro rata over the net
 *     components. A part payment therefore credits every head with the
 *     same share, and the later "partially_paid" balance receipt is split
 *     with the components of the original receipt it settles.
 *  4. Anything received above the receipt's net total goes to
 *     "unallocated" so Amount always equals the sum of the head columns.
 *
 * Docs: docs/api/Complete-fees-collection-Withhead.md
 */
class FeesHeadCollectionReportService
{
    public const OTHER_GROUP_KEY = 'others';
    public const OTHER_GROUP_NAME = 'Other Collections';

    private const MAX_PARENT_DEPTH = 20;

    /** Heads outside Fees Master groups, in report column order. */
    private const OTHER_HEADS = [
        'transport'              => 'Transport Fees',
        'late_fee'               => 'Late Fee',
        'admission:application'  => 'Admission Form Sale',
        'admission:registration' => 'Registration Fee (Online Admission)',
        'admission:admission'    => 'Admission Fee (Online Admission)',
        'unallocated'            => 'Unallocated / Excess',
    ];

    private const ADMISSION_MODES = [
        'cash'          => 'Cash',
        'upi'           => 'UPI',
        'cheque'        => 'Cheque',
        'dd'            => 'DD',
        'bank_transfer' => 'Bank',
        'card'          => 'Card',
        'online'        => 'online',
    ];

    /** @var FeesHeadCollectionModel */
    private $model;

    public function __construct()
    {
        $ci = &get_instance();
        $ci->load->model('FeesHeadCollectionModel');
        $this->model = $ci->FeesHeadCollectionModel;
    }

    /**
     * @param array{session_id:?int,class_id:?int,section_id:?int,payment_modes:array<int,string>,include_admission:bool,show_all_heads:bool} $filters
     * @return array<string,mixed>
     */
    public function build(int $branchID, string $fromDate, string $toDate, array $filters): array
    {
        $rows = array_merge(
            $this->receiptRows($branchID, $fromDate, $toDate, $filters),
            $filters['include_admission'] ? $this->admissionRows($branchID, $fromDate, $toDate, $filters) : []
        );

        usort($rows, static function (array $a, array $b): int {
            return [$a['date'], $a['sort']] <=> [$b['date'], $b['sort']];
        });

        // Zero columns for every head of the selected class's Fees Master
        // (like the paper sheet), or for the whole Fees Master on request.
        $masterHeads = ($filters['class_id'] !== null || $filters['show_all_heads'])
            ? $this->model->getFeesMasterHeads($branchID, $filters['session_id'], $filters['class_id'])
            : [];

        [$groups, $columns] = $this->columnPlan(
            $rows,
            $masterHeads,
            array_column($this->model->getFeeTypes($branchID), null, 'id'),
            array_column($this->model->getFeeGroups($branchID), null, 'id')
        );

        $headTotals = array_fill_keys(array_column($columns, 'key'), 0);
        $groupTotals = array_fill_keys(array_column($groups, 'key'), 0);
        $groupOf = array_column($columns, 'group_key', 'key');
        $modeTotals = [];
        $grandTotal = 0;

        $outRows = [];
        foreach ($rows as $index => $row) {
            $heads = [];
            $rowGroups = array_fill_keys(array_keys($groupTotals), 0);
            foreach ($columns as $column) {
                $paise = $row['heads'][$column['key']] ?? 0;
                $heads[$column['key']] = $this->rupees($paise);
                $headTotals[$column['key']] += $paise;
                $rowGroups[$groupOf[$column['key']]] += $paise;
            }
            foreach ($rowGroups as $groupKey => $paise) {
                $groupTotals[$groupKey] += $paise;
                $rowGroups[$groupKey] = $this->rupees($paise);
            }
            $modeTotals[$row['payment_mode']] = ($modeTotals[$row['payment_mode']] ?? 0) + $row['amount'];
            $grandTotal += $row['amount'];

            unset($row['sort']);
            $row['sl'] = $index + 1;
            $row['amount'] = $this->rupees($row['amount']);
            $row['heads'] = $heads;
            $row['groups'] = $rowGroups;
            $outRows[] = $row;
        }

        foreach ($columns as $i => $column) {
            $columns[$i]['total'] = $this->rupees($headTotals[$column['key']]);
        }
        foreach ($groups as $i => $group) {
            $groups[$i]['total'] = $this->rupees($groupTotals[$group['key']]);
        }
        $modes = [];
        foreach ($modeTotals as $mode => $paise) {
            $modes[] = ['payment_mode' => $mode, 'total' => $this->rupees($paise)];
        }

        return [
            'school_name' => $this->model->getBranchName($branchID),
            'period'      => ['from_date' => $fromDate, 'to_date' => $toDate],
            'filters'     => [
                'session_id'    => $filters['session_id'],
                'class_id'      => $filters['class_id'],
                'section_id'    => $filters['section_id'],
                'payment_modes' => $filters['payment_modes'],
            ],
            'groups'      => $groups,
            'columns'     => $columns,
            'rows'        => $outRows,
            'totals'      => [
                'amount'       => $this->rupees($grandTotal),
                'receipts'     => count($outRows),
                'payment_mode' => $modes,
            ],
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function receiptRows(int $branchID, string $fromDate, string $toDate, array $filters): array
    {
        $receipts = $this->model->getReceipts($branchID, $fromDate, $toDate, $filters);
        if ($receipts === []) {
            return [];
        }

        $known = array_column($receipts, null, 'id');
        $rootOf = $this->resolveRoots($branchID, $receipts, $known);

        $rootIDs = array_values(array_unique($rootOf));
        $headAmounts = $this->model->getHeadAmounts($rootIDs);
        $transportAmounts = $this->model->getTransportAmounts($rootIDs);

        $netComponents = [];
        foreach ($rootIDs as $rootID) {
            $netComponents[$rootID] = $this->netComponents($known[$rootID], $headAmounts[$rootID] ?? [], $transportAmounts[$rootID] ?? null);
        }

        $rows = [];
        foreach ($receipts as $receipt) {
            $id = (int) $receipt['id'];
            if (!isset($rootOf[$id])) {
                continue;
            }

            $received = $this->paise($receipt['receipt_amount']);
            $isBalance = $receipt['receipt_type'] !== 'Fees_master';

            $rows[] = [
                'sort'           => $id,
                'source'         => $isBalance ? 'balance_payment' : 'fees_master',
                'receipt_id'     => $id,
                'receipt_no'     => (string) $receipt['receipt_no'],
                'parent_receipt_id' => $isBalance ? $rootOf[$id] : null,
                'date'           => (string) $receipt['receipt_date'],
                'student_id'     => (int) $receipt['fk_student_id'],
                'student_name'   => (string) $receipt['student_name'],
                'admission_no'   => (string) ($receipt['admission_no'] ?? ''),
                'class_id'       => $receipt['class_id'] !== null ? (int) $receipt['class_id'] : null,
                'class'          => (string) ($receipt['class_name'] ?? ''),
                'section'        => (string) ($receipt['section_name'] ?? ''),
                'payment_mode'   => (string) $receipt['payment_mode'],
                'txn_id'         => (string) ($receipt['TxnId'] ?? ''),
                'payment_status' => (string) $receipt['payment_status'],
                'amount'         => $received,
                'heads'          => $this->allocate($received, $netComponents[$rootOf[$id]]),
            ];
        }

        return $rows;
    }

    /**
     * Maps every receipt to the Fees_master receipt it belongs to: itself,
     * or - for a partially_paid balance receipt - the original receipt it
     * settles (walking parent_recipt_id). Receipts that do not lead back to
     * a Fees_master receipt (e.g. a Course_fees balance) are left out.
     * Parents loaded on the way are added to $known.
     *
     * @param array<int,array<string,mixed>> $receipts
     * @param array<int,array<string,mixed>> $known receipt id => row
     * @return array<int,int> receipt id => root receipt id
     */
    private function resolveRoots(int $branchID, array $receipts, array &$known): array
    {
        $rootOf = [];
        $pending = [];
        foreach ($receipts as $receipt) {
            if ($receipt['receipt_type'] === 'Fees_master') {
                $rootOf[(int) $receipt['id']] = (int) $receipt['id'];
            } else {
                $pending[(int) $receipt['id']] = (int) $receipt['parent_recipt_id'];
            }
        }

        for ($depth = 0; $pending !== [] && $depth < self::MAX_PARENT_DEPTH; $depth++) {
            $missing = array_values(array_unique(array_diff(array_filter($pending), array_keys($known))));
            $known += $this->model->getReceiptsByIds($branchID, $missing);

            foreach ($pending as $childID => $parentID) {
                $parent = $known[$parentID] ?? null;
                $parentType = $parent['receipt_type'] ?? null;
                if ($parentType === 'Fees_master') {
                    $rootOf[$childID] = $parentID;
                    unset($pending[$childID]);
                } elseif ($parentType === 'partially_paid' && (int) $parent['parent_recipt_id'] > 0) {
                    $pending[$childID] = (int) $parent['parent_recipt_id'];
                } else {
                    unset($pending[$childID]);
                }
            }
        }

        return $rootOf;
    }

    /**
     * Net (after discount) amount of every component of a fees master receipt, in paise.
     *
     * @param array<string,mixed> $receipt
     * @param array<int,array{group_id:int,feetype_id:int,amount:float,late_fine:float}> $heads
     * @param array{amount:float,late_fine:float}|null $transport
     * @return array<string,int>
     */
    private function netComponents(array $receipt, array $heads, ?array $transport): array
    {
        $discountable = [];
        $headLateFine = 0;
        foreach ($heads as $head) {
            $key = $this->headKey($head['group_id'], $head['feetype_id']);
            $discountable[$key] = ($discountable[$key] ?? 0) + $this->paise($head['amount']);
            $headLateFine += $this->paise($head['late_fine']);
        }
        if ($transport !== null) {
            $discountable['transport'] = $this->paise($transport['amount']);
            $headLateFine += $this->paise($transport['late_fine']);
        }

        $lateFee = $this->paise($receipt['total_fine']);
        if ($lateFee <= 0) {
            $lateFee = $headLateFine;
        }

        $discount = max(0, $this->paise($receipt['fees_discount']));
        $onHeads = min($discount, $this->positiveSum($discountable));
        if ($onHeads > 0) {
            foreach ($this->distribute($onHeads, $discountable) as $key => $cut) {
                $discountable[$key] -= $cut;
            }
        }
        $lateFee = max(0, $lateFee - ($discount - $onHeads));

        $components = $discountable;
        if ($lateFee > 0) {
            $components['late_fee'] = $lateFee;
        }

        return $components;
    }

    /**
     * Splits a received amount over the receipt's net components.
     *
     * @param array<string,int> $components
     * @return array<string,int>
     */
    private function allocate(int $received, array $components): array
    {
        $netTotal = $this->positiveSum($components);

        if ($received <= 0) {
            return [];
        }
        if ($netTotal <= 0) {
            return ['unallocated' => $received];
        }

        $allocated = $this->distribute(min($received, $netTotal), $components);
        if ($received > $netTotal) {
            $allocated['unallocated'] = $received - $netTotal;
        }

        return $allocated;
    }

    /**
     * Largest-remainder split of $total (paise) in proportion to $weights,
     * so the parts always add up to exactly $total.
     *
     * @param array<string,int> $weights
     * @return array<string,int>
     */
    private function distribute(int $total, array $weights): array
    {
        $weights = array_filter(array_map(static function (int $value): int {
            return max(0, $value);
        }, $weights));
        $sum = array_sum($weights);
        if ($sum <= 0 || $total <= 0) {
            return [];
        }

        $parts = [];
        $remainders = [];
        foreach ($weights as $key => $weight) {
            $parts[$key] = intdiv($total * $weight, $sum);
            $remainders[$key] = ($total * $weight) % $sum;
        }

        $left = $total - array_sum($parts);
        arsort($remainders);
        foreach (array_keys($remainders) as $key) {
            if ($left <= 0) {
                break;
            }
            $parts[$key]++;
            $left--;
        }

        return array_filter($parts);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function admissionRows(int $branchID, string $fromDate, string $toDate, array $filters): array
    {
        $rows = [];
        foreach ($this->model->getAdmissionPayments($branchID, $fromDate, $toDate, $filters) as $payment) {
            $mode = self::ADMISSION_MODES[strtolower((string) $payment['payment_method'])] ?? (string) $payment['payment_method'];
            if ($filters['payment_modes'] !== [] && !in_array(strtolower($mode), array_map('strtolower', $filters['payment_modes']), true)) {
                continue;
            }

            $key = 'admission:' . strtolower((string) $payment['fee_type']);
            if (!isset(self::OTHER_HEADS[$key])) {
                $key = 'admission:application';
            }
            $received = $this->paise($payment['amount']);

            $rows[] = [
                'sort'           => 1000000000 + (int) $payment['id'],
                'source'         => 'online_admission',
                'receipt_id'     => (int) $payment['id'],
                'receipt_no'     => (string) ($payment['receipt_no'] ?? ''),
                'parent_receipt_id' => null,
                'date'           => (string) $payment['receipt_date'],
                'student_id'     => $payment['converted_student_id'] !== null ? (int) $payment['converted_student_id'] : null,
                'student_name'   => (string) ($payment['student_name'] ?? ''),
                'admission_no'   => (string) ($payment['application_no'] ?? ''),
                'class_id'       => $payment['class_id'] !== null ? (int) $payment['class_id'] : null,
                'class'          => (string) ($payment['class_name'] ?? ''),
                'section'        => (string) ($payment['section_name'] ?? ''),
                'payment_mode'   => $mode,
                'txn_id'         => (string) ($payment['gateway_txn_id'] ?: ($payment['reference_no'] ?? '')),
                'payment_status' => (string) $payment['status'],
                'amount'         => $received,
                'heads'          => $received > 0 ? [$key => $received] : [],
            ];
        }

        return $rows;
    }

    /**
     * Groups (Fees Master group order, "Other Collections" last) and their
     * columns (fee type order inside a group). A head is shown when it
     * collected money in the period or is in $masterHeads.
     *
     * @param array<int,array{group_id:int,feetype_id:int}> $masterHeads
     * @param array<int,array<string,mixed>> $feeTypes keyed by id
     * @param array<int,array<string,mixed>> $feeGroups keyed by id
     * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>}
     */
    private function columnPlan(array $rows, array $masterHeads, array $feeTypes, array $feeGroups): array
    {
        $feeHeads = [];   // group id => [feetype id => true]
        $otherUsed = [];
        $note = static function (string $key) use (&$feeHeads, &$otherUsed): void {
            if (preg_match('/^g(\d+):f(\d+)$/', $key, $m)) {
                $feeHeads[(int) $m[1]][(int) $m[2]] = true;
            } else {
                $otherUsed[$key] = true;
            }
        };
        foreach ($rows as $row) {
            foreach ($row['heads'] as $key => $paise) {
                if ($paise !== 0) {
                    $note($key);
                }
            }
        }
        foreach ($masterHeads as $head) {
            $note($this->headKey($head['group_id'], $head['feetype_id']));
        }

        ksort($feeHeads);
        $groups = [];
        $columns = [];
        foreach ($feeHeads as $groupID => $typeIDs) {
            $groupKey = 'group:' . $groupID;
            $groupName = trim((string) ($feeGroups[$groupID]['name'] ?? ''));
            if ($groupName === '') {
                $groupName = 'Group #' . $groupID;
            }
            $groups[] = ['key' => $groupKey, 'group_id' => $groupID, 'name' => $groupName];

            ksort($typeIDs);
            foreach (array_keys($typeIDs) as $typeID) {
                $columns[] = [
                    'key'        => $this->headKey($groupID, $typeID),
                    'feetype_id' => $typeID,
                    'label'      => isset($feeTypes[$typeID]) ? (string) $feeTypes[$typeID]['type'] : 'Deleted fee type #' . $typeID,
                    'code'       => (string) ($feeTypes[$typeID]['code'] ?? ''),
                    'group_key'  => $groupKey,
                    'group_name' => $groupName,
                ];
            }
        }

        if ($otherUsed !== []) {
            $groups[] = ['key' => self::OTHER_GROUP_KEY, 'group_id' => null, 'name' => self::OTHER_GROUP_NAME];
            foreach (self::OTHER_HEADS as $key => $label) {
                if (isset($otherUsed[$key])) {
                    $columns[] = [
                        'key'        => $key,
                        'feetype_id' => null,
                        'label'      => $label,
                        'code'       => '',
                        'group_key'  => self::OTHER_GROUP_KEY,
                        'group_name' => self::OTHER_GROUP_NAME,
                    ];
                }
            }
        }

        return [$groups, $columns];
    }

    private function headKey(int $groupID, int $feeTypeID): string
    {
        return 'g' . $groupID . ':f' . $feeTypeID;
    }

    /** @param array<string,int> $values */
    private function positiveSum(array $values): int
    {
        $sum = 0;
        foreach ($values as $value) {
            $sum += max(0, $value);
        }

        return $sum;
    }

    private function paise($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function rupees(int $paise): float
    {
        return round($paise / 100, 2);
    }
}
