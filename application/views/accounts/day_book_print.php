<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * @var array<string,mixed> $report output of AccountsReportService::getDayBookForPrint()
 */
$vouchers = (array) $report['data'];
$grandTotal = (array) $report['grand_total'];

$money = static function ($value): string {
    return number_format((float) $value, 2);
};
$date = static function (string $value): string {
    $time = strtotime($value);

    return $time ? date('d-m-Y', $time) : $value;
};
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Day Book</title>
<style>
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #111; margin: 16px; }
    .sheet-header { text-align: center; margin-bottom: 10px; }
    .sheet-header .school-name { font-size: 18px; font-weight: bold; text-transform: uppercase; }
    .sheet-header .report-title { font-size: 14px; font-weight: bold; margin-top: 4px; text-transform: uppercase; }
    .sheet-header .report-meta { font-size: 12px; margin-top: 2px; }
    table.daybook { width: 100%; border-collapse: collapse; }
    table.daybook th, table.daybook td { border: 1px solid #333; padding: 3px 5px; vertical-align: top; }
    table.daybook thead th { background: #eee; text-align: center; }
    table.daybook td.num { text-align: right; white-space: nowrap; }
    table.daybook td.center { text-align: center; white-space: nowrap; }
    table.daybook tr.voucher-total td { font-weight: bold; background: #fafafa; }
    table.daybook td.narration { font-style: italic; color: #444; }
    tfoot td { font-weight: bold; background: #f3f3f3; }
    .empty { text-align: center; padding: 20px; }
    .signature-row { display: flex; justify-content: space-between; margin-top: 40px; }
    .signature-row div { text-align: center; width: 22%; font-size: 11px; }
    .signature-row div .line { border-top: 1px solid #333; margin-bottom: 4px; padding-top: 30px; }
    .print-btn { margin-bottom: 10px; text-align: right; }
    @page { size: A4 portrait; margin: 10mm; }
    @media print {
        body { margin: 0; }
        .print-btn { display: none; }
        table.daybook { page-break-inside: auto; }
        table.daybook tbody { page-break-inside: avoid; }
        thead { display: table-header-group; }
        tfoot { display: table-footer-group; }
    }
</style>
</head>
<body>

<div class="print-btn"><button type="button" onclick="window.print()">Print</button></div>

<div class="sheet-header">
    <div class="school-name"><?= htmlspecialchars((string) ($report['school_name'] ?? '')) ?></div>
    <div class="report-title">Day Book</div>
    <div class="report-meta">
        From <?= htmlspecialchars($date((string) $report['from_date'])) ?>
        to <?= htmlspecialchars($date((string) $report['to_date'])) ?>
        <?php if (!empty($report['voucher_type'])): ?>
            &nbsp;|&nbsp; Voucher Type: <?= htmlspecialchars((string) $report['voucher_type']) ?>
        <?php endif; ?>
        <?php if (!empty($report['search'])): ?>
            &nbsp;|&nbsp; Search: <?= htmlspecialchars((string) $report['search']) ?>
        <?php endif; ?>
    </div>
</div>

<table class="daybook">
<thead>
<tr>
    <th style="width:4%">Sl</th>
    <th style="width:10%">Date</th>
    <th style="width:16%">Voucher No</th>
    <th style="width:9%">Type</th>
    <th>Particulars</th>
    <th style="width:12%">Debit (&#8377;)</th>
    <th style="width:12%">Credit (&#8377;)</th>
</tr>
</thead>
<?php if ($vouchers === []): ?>
<tbody>
<tr><td colspan="7" class="empty">No vouchers found for the selected period.</td></tr>
</tbody>
<?php endif; ?>
<?php foreach ($vouchers as $index => $voucher): ?>
    <?php $entries = (array) $voucher['entries']; $rowspan = count($entries) + 2; ?>
<tbody>
    <tr>
        <td class="center" rowspan="<?= $rowspan ?>"><?= $index + 1 ?></td>
        <td class="center" rowspan="<?= $rowspan ?>"><?= htmlspecialchars($date((string) $voucher['transaction_date'])) ?></td>
        <td class="center" rowspan="<?= $rowspan ?>"><?= htmlspecialchars((string) $voucher['voucher_no']) ?></td>
        <td class="center" rowspan="<?= $rowspan ?>"><?= htmlspecialchars((string) $voucher['voucher_type']) ?></td>
        <td class="narration" colspan="3"><?= htmlspecialchars((string) $voucher['narration']) ?></td>
    </tr>
    <?php foreach ($entries as $entry): ?>
    <tr>
        <td><?= (float) $entry['credit'] > 0 ? '&nbsp;&nbsp;&nbsp;&nbsp;To ' : '' ?><?= htmlspecialchars((string) $entry['ledger_name']) ?><?= (float) $entry['debit'] > 0 ? ' Dr' : '' ?></td>
        <td class="num"><?= (float) $entry['debit'] > 0 ? $money($entry['debit']) : '' ?></td>
        <td class="num"><?= (float) $entry['credit'] > 0 ? $money($entry['credit']) : '' ?></td>
    </tr>
    <?php endforeach; ?>
    <tr class="voucher-total">
        <td class="num">Voucher Total</td>
        <td class="num"><?= $money($voucher['total_debit']) ?></td>
        <td class="num"><?= $money($voucher['total_credit']) ?></td>
    </tr>
</tbody>
<?php endforeach; ?>
<tfoot>
<tr>
    <td colspan="5" class="num">Grand Total (<?= count($vouchers) ?> Vouchers)</td>
    <td class="num"><?= $money($grandTotal['total_debit'] ?? 0) ?></td>
    <td class="num"><?= $money($grandTotal['total_credit'] ?? 0) ?></td>
</tr>
</tfoot>
</table>

<div class="signature-row">
    <div><div class="line"></div>Prepared By</div>
    <div><div class="line"></div>Checked By</div>
    <div><div class="line"></div>Accountant</div>
    <div><div class="line"></div>Principal</div>
</div>

</body>
</html>
