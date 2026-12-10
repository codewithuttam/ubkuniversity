<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Depreciation of one M11 asset over a stretch of days (design
 * docs/university/E5_M11_Fixed_Assets_Design.html, M11-Q5). The only place
 * that works out depreciation amounts; runs and disposals store what it
 * returns.
 *
 * - The stretch starts the day after "depreciated up to" (or on the
 *   put-to-use date) and ends on the run or disposal date.
 * - It is cut at financial year starts (M5 years, April-March when no year
 *   covers a date) and at accepted moves, so each slice has one set of tags
 *   and one year.
 * - Straight line: (cost - residual) x days / days of useful life
 *   (life years x 365). Written-down value: book value at the start of the
 *   slice's financial year x rate x days / days in that year.
 * - Never below the residual value; a low-value asset takes all that is left
 *   in its first slice.
 *
 * All money is integer paise.
 */
final class UniversityDepreciationEngine
{
    private $model;
    /** @var array<string, array{0:string,1:string}> */
    private array $years = [];

    public function __construct($model)
    {
        $this->model = $model;
    }

    /**
     * @param array $p profile row joined with the asset (asset_id, fk_branchID, cost, residual_value, accumulated_depreciation,
     *                 opening_depreciation, depreciated_to, put_to_use_date, method, life_years, rate_pct, low_value, tag columns)
     * @return list<array{from_date:string, to_date:string, days:int, base:int, amount:int, tags:array}>
     */
    public function slices(array $p, string $upTo, int $alreadyThisStretch = 0): array
    {
        $start = $p['depreciated_to'] === null ? $p['put_to_use_date'] : self::addDays($p['depreciated_to'], 1);
        if ($start < $p['put_to_use_date']) {
            $start = $p['put_to_use_date'];
        }
        if ($start > $upTo) {
            return [];
        }
        $cost = self::paise($p['cost']);
        $residual = self::paise($p['residual_value']);
        $accumulated = self::paise($p['accumulated_depreciation']);
        $remaining = $cost - $residual - $accumulated - $alreadyThisStretch;
        if ($remaining <= 0) {
            return [];
        }
        $branchId = (int) $p['fk_branchID'];
        $assetId = (int) $p['asset_id'];

        // Tags in force on $start, and where they change.
        $moves = $this->model->acceptedMovesAfter($assetId, self::addDays($start, -1));
        $tags = self::tagsOf($p, '');
        $changes = [];
        foreach ($moves as $n => $m) {
            if ($n === 0) {
                $tags = self::tagsOf($m, 'from_');
            }
            if ($m['move_date'] <= $upTo) {
                $changes[$m['move_date']] = self::tagsOf($m, 'to_');
            }
        }
        // Cut points: year starts and move dates inside (start, upTo].
        $cuts = [];
        $d = $start;
        while (true) {
            [, $yearEnd] = $this->yearOf($branchId, $d);
            if ($yearEnd >= $upTo) {
                break;
            }
            $d = self::addDays($yearEnd, 1);
            $cuts[$d] = true;
        }
        foreach (array_keys($changes) as $date) {
            if ($date > $start) {
                $cuts[$date] = true;
            }
        }
        ksort($cuts);
        if (isset($changes[$start])) {
            $tags = $changes[$start];
        }

        $out = [];
        $charged = 0;
        $from = $start;
        $points = array_merge(array_keys($cuts), [self::addDays($upTo, 1)]);
        $costLessResidual = $cost - $residual;
        foreach ($points as $next) {
            $to = self::addDays($next, -1);
            $days = self::days($from, $to);
            [$yearStart, $yearEnd] = $this->yearOf($branchId, $from);
            if ((int) $p['low_value'] === 1) {
                $base = $costLessResidual;
                $amount = $remaining - $charged;
            } elseif ($p['method'] === 'slm') {
                $base = $costLessResidual;
                $lifeDays = self::mulDiv((int) round(((float) $p['life_years']) * 100), 365, 100);
                $amount = self::mulDiv($base, $days, max(1, $lifeDays));
            } else {
                $before = self::paise($p['opening_depreciation']) + $this->model->postedDepreciationBefore($assetId, $yearStart)
                    + $alreadyThisStretch + $this->chargedBefore($out, $yearStart);
                $base = max(0, $cost - min($cost, $before));
                $rate = (int) round(((float) $p['rate_pct']) * 100);
                $amount = self::mulDiv($base, $rate * $days, 10000 * self::days($yearStart, $yearEnd));
            }
            $amount = min($amount, $remaining - $charged);
            if ($amount > 0) {
                $out[] = ['from_date' => $from, 'to_date' => $to, 'days' => $days, 'base' => $base, 'amount' => $amount, 'tags' => $tags];
                $charged += $amount;
            }
            if (isset($changes[$next])) {
                $tags = $changes[$next];
            }
            $from = $next;
            if ($charged >= $remaining) {
                break;
            }
        }

        return $out;
    }

    /** [start, end] of the financial year holding $date: the M5 year, or April-March. */
    private function yearOf(int $branchId, string $date): array
    {
        foreach ($this->years as $range) {
            if ($date >= $range[0] && $date <= $range[1]) {
                return $range;
            }
        }
        $y = $this->model->yearCovering($branchId, $date);
        if ($y !== null) {
            $range = [$y['start_date'], $y['end_date']];
        } else {
            $year = (int) substr($date, 0, 4) - (substr($date, 5, 5) < '04-01' ? 1 : 0);
            $range = [$year . '-04-01', ($year + 1) . '-03-31'];
        }
        $this->years[] = $range;

        return $range;
    }

    private function chargedBefore(array $slices, string $date): int
    {
        $sum = 0;
        foreach ($slices as $s) {
            if ($s['to_date'] < $date) {
                $sum += $s['amount'];
            }
        }

        return $sum;
    }

    private static function tagsOf(array $row, string $prefix): array
    {
        $out = [];
        foreach (['org_unit_id', 'cost_centre_id', 'fund_id', 'budget_head_id', 'project_id'] as $c) {
            $v = $row[$prefix . $c] ?? null;
            $out[$c] = $v === null ? null : (int) $v;
        }

        return $out;
    }

    public static function days(string $from, string $to): int
    {
        return (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a') + 1;
    }

    public static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' day')->format('Y-m-d');
    }

    private static function paise($value): int
    {
        return (int) round(((float) $value) * 100);
    }

    /** round(a * b / c), half up, a, b >= 0, c > 0. */
    private static function mulDiv(int $a, int $b, int $c): int
    {
        $q = intdiv($a, $c);
        $r = $a % $c;

        return $q * $b + intdiv(2 * $r * $b + $c, 2 * $c);
    }
}
