<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * @var array<string,mixed> $report output of DepartmentPayrollReportService::build()
 *
 * Every column here is driven by $report['leave_types'] / $report['allowances'] /
 * $report['deductions'] - no leave/allowance/deduction name is hardcoded, so a
 * newly configured type appears automatically without touching this view.
 */
$leaveTypes = $report['leave_types'];
$allowances = $report['allowances'];
$deductions = $report['deductions'];
$staffRows = $report['staff'];
$totals = $report['department_total'];

$money = static function ($value): string {
    return number_format((float) $value, 2);
};
$num = static function ($value): string {
    return rtrim(rtrim(number_format((float) $value, 2), '0'), '.') ?: '0';
};
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Department Payroll Sheet</title>
<style>
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #111; margin: 16px; }
    .sheet-header { text-align: center; margin-bottom: 10px; }
    .sheet-header .school-name { font-size: 18px; font-weight: bold; text-transform: uppercase; }
    .sheet-header .report-title { font-size: 14px; font-weight: bold; margin-top: 4px; text-transform: uppercase; }
    .sheet-header .report-meta { font-size: 12px; margin-top: 2px; }
    table.payroll { width: 100%; border-collapse: collapse; }
    table.payroll th, table.payroll td { border: 1px solid #333; padding: 3px 4px; text-align: center; white-space: nowrap; }
    table.payroll thead th { background: #eee; }
    table.payroll tbody td.name-col { text-align: left; white-space: normal; }
    tfoot td { font-weight: bold; background: #f3f3f3; }
    .signature-row { display: flex; justify-content: space-between; margin-top: 40px; }
    .signature-row div { text-align: center; width: 22%; font-size: 11px; }
    .signature-row div .line { border-top: 1px solid #333; margin-bottom: 4px; padding-top: 30px; }
    @page { size: A4 landscape; margin: 10mm; }
    @media print {
        body { margin: 0; }
        table.payroll { page-break-inside: auto; }
        table.payroll tr { page-break-inside: avoid; }
        thead { display: table-header-group; }
        tfoot { display: table-footer-group; }
    }
</style>
</head>
<body>

<div class="sheet-header">
    <div class="school-name"><?= htmlspecialchars($report['school_name'] ?? '') ?></div>
    <div class="report-title">Department Payroll Sheet</div>
    <div class="report-meta">
        Department: <?= htmlspecialchars($report['department']['name']) ?>
        &nbsp;|&nbsp; For the month of <?= htmlspecialchars($report['period']['month_name']) ?> - <?= (int) $report['period']['year'] ?>
    </div>
</div>

<table class="payroll">
<thead>
<tr>
    <th rowspan="2">Sl</th>
    <th rowspan="2">Name of Staff</th>
    <th rowspan="2">Designation</th>
    <th colspan="<?= 3 + count($leaveTypes) ?>">Attendance</th>
    <th colspan="<?= 2 + count($allowances) ?>">Earnings</th>
    <th colspan="<?= 4 + count($deductions) ?>">Deductions</th>
    <th colspan="3">Final</th>
</tr>
<tr>
    <th>TWD</th>
    <?php foreach ($leaveTypes as $leaveType): ?>
        <th><?= htmlspecialchars($leaveType['short_code']) ?></th>
    <?php endforeach; ?>
    <th>LOP</th>
    <th>PMD</th>

    <?php foreach ($allowances as $allowance): ?>
        <th><?= htmlspecialchars($allowance['short_code']) ?></th>
    <?php endforeach; ?>
    <th>Gross Salary</th>
    <th>Total Earning</th>

    <?php foreach ($deductions as $deduction): ?>
        <th><?= htmlspecialchars($deduction['short_code']) ?></th>
    <?php endforeach; ?>
    <th>Absent</th>
    <th>Penalty</th>
    <th>Unpaid Lv.</th>
    <th>Total Deduction</th>

    <th>Net Salary</th>
    <th>Status</th>
    <th>Payslip ID</th>
</tr>
</thead>
<tbody>
<?php foreach ($staffRows as $index => $staff): ?>
    <?php $leave = (array) $staff['leave']; $earn = (array) $staff['earnings']; $ded = (array) $staff['deductions']; ?>
    <tr>
        <td><?= $index + 1 ?></td>
        <td class="name-col"><?= htmlspecialchars($staff['full_name']) ?></td>
        <td class="name-col"><?= htmlspecialchars($staff['designation']) ?></td>

        <td><?= (int) $staff['attendance']['total_working_days'] ?></td>
        <?php foreach ($leaveTypes as $leaveType): ?>
            <td><?= $num($leave[$leaveType['id']] ?? 0) ?></td>
        <?php endforeach; ?>
        <td><?= $num($staff['attendance']['lop']) ?></td>
        <td><?= $num($staff['attendance']['pmd']) ?></td>

        <?php foreach ($allowances as $allowance): ?>
            <td><?= $money($earn[$allowance['id']] ?? 0) ?></td>
        <?php endforeach; ?>
        <td><?= $money($staff['gross_salary']) ?></td>
        <td><?= $money($staff['total_earnings']) ?></td>

        <?php foreach ($deductions as $deduction): ?>
            <td><?= $money($ded[$deduction['id']] ?? 0) ?></td>
        <?php endforeach; ?>
        <td><?= $money($staff['Total_absent_dedection']) ?></td>
        <td><?= $money($staff['Total_penalty_dedection']) ?></td>
        <td><?= $money($staff['Total_unpaid_leave_dedection']) ?></td>
        <td><?= $money($staff['total_deduction']) ?></td>

        <td><?= $money($staff['net_salary']) ?></td>
        <td><?= htmlspecialchars((string) $staff['status']) ?></td>
        <td><?= htmlspecialchars((string) ($staff['payslip_id'] ?? '-')) ?></td>
    </tr>
<?php endforeach; ?>
</tbody>
<tfoot>
<?php $totalLeave = (array) $totals['leave']; $totalEarn = (array) $totals['earnings']; $totalDed = (array) $totals['deductions']; ?>
<tr>
    <td colspan="3">Department Total (<?= (int) $totals['staff_count'] ?> Staff)</td>

    <td><?= (int) $totals['attendance']['total_working_days'] ?></td>
    <?php foreach ($leaveTypes as $leaveType): ?>
        <td><?= $num($totalLeave[$leaveType['id']] ?? 0) ?></td>
    <?php endforeach; ?>
    <td><?= $num($totals['attendance']['lop']) ?></td>
    <td><?= $num($totals['attendance']['pmd']) ?></td>

    <?php foreach ($allowances as $allowance): ?>
        <td><?= $money($totalEarn[$allowance['id']] ?? 0) ?></td>
    <?php endforeach; ?>
    <td>-</td>
    <td><?= $money($totalEarn['total']) ?></td>

    <?php foreach ($deductions as $deduction): ?>
        <td><?= $money($totalDed[$deduction['id']] ?? 0) ?></td>
    <?php endforeach; ?>
    <td><?= $money($totals['Total_absent_dedection']) ?></td>
    <td><?= $money($totals['Total_penalty_dedection']) ?></td>
    <td><?= $money($totals['Total_unpaid_leave_dedection']) ?></td>
    <td><?= $money($totalDed['total']) ?></td>

    <td><?= $money($totals['net_salary']) ?></td>
    <td colspan="2">-</td>
</tr>
</tfoot>
</table>

<div class="signature-row">
    <div><div class="line"></div>Prepared By<br>Sr. Accountant</div>
    <div><div class="line"></div>Passed By<br>National Head</div>
    <div><div class="line"></div>Passed By<br>Principal</div>
    <div><div class="line"></div>Approved By<br>Chairman</div>
</div>

</body>
</html>
