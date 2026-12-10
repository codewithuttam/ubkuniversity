<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Result arithmetic of module U5c (E5c-Q2..Q6), in whole units so nothing is
 * lost to floating point: marks and percentages in hundredths, credits in
 * tenths, grade points in hundredths, credit points in thousandths.
 *
 * - Course total = internal + external (after moderation) + grace, out of the
 *   course's own maximums (an exempt internal leaves both out). The course
 *   percentage is cut, not rounded, to 2 decimals, so nobody is shown a
 *   percentage they did not reach.
 * - A course is passed when internal >= the internal minimum, external >= the
 *   external minimum, percentage >= the course minimum (each only when the
 *   regulation sets it and the part exists) and the grade band is a pass
 *   band. Otherwise it gets the failing grade with 0 points.
 * - Fixed codes AB / NE / WH / UFM have 0 points and are not passed. Audit and
 *   non-credit courses get S / NS and stay out of SGPA.
 * - Grace (E5c-Q4): the least marks that turn a failed course into a pass,
 *   added to external marks; courses needing the fewest marks first, within
 *   the student's budget for the session.
 * - SGPA / CGPA (UGC): credit points / credits, half up to 2 decimals.
 */
final class UniversityResultCalculator
{
    public const CODES = ['AB', 'NE', 'WH', 'UFM'];

    public static function h($decimal): int
    {
        if ($decimal === null || $decimal === '') {
            return 0;
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $decimal, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    public static function tenths($decimal): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $decimal, 2), 2, '');

        return (int) $whole * 10 + (int) substr($fraction . '0', 0, 1);
    }

    public static function fromH(int $value): string
    {
        return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function fromTenths(int $value): string
    {
        return intdiv($value, 10) . '.' . ($value % 10);
    }

    public static function fromThousandths(int $value): string
    {
        return intdiv($value, 1000) . '.' . str_pad((string) ($value % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** Smallest whole x with x >= num / den (non-negative inputs). */
    private static function ceilDiv(int $num, int $den): int
    {
        return intdiv($num + $den - 1, $den);
    }

    /**
     * Reasons the regulation cannot grade results (REGULATION_INCOMPLETE):
     * relative grading, a grade table with a gap or overlap between 0 and
     * 100 %, or without a failing grade.
     *
     * @return list<string>
     */
    public static function regulationIssues(array $regulation, array $grades): array
    {
        if ($regulation['grading_method'] !== 'absolute') {
            return ['Regulation ' . $regulation['code'] . ' uses relative grading, which results do not support yet.'];
        }
        if ($grades === []) {
            return ['Regulation ' . $regulation['code'] . ' has no grade table.'];
        }
        $issues = [];
        usort($grades, static fn ($a, $b) => self::h($a['min_pct']) <=> self::h($b['min_pct']));
        $expected = 0;
        foreach ($grades as $g) {
            if (self::h($g['min_pct']) !== $expected) {
                $issues[] = 'The grade table of ' . $regulation['code'] . ' has a gap or overlap at ' . self::fromH($expected) . ' %.';
                break;
            }
            $expected = self::h($g['max_pct']) + 1;
        }
        if ($issues === [] && $expected !== 10001) {
            $issues[] = 'The grade table of ' . $regulation['code'] . ' does not reach 100 %.';
        }
        if (array_filter($grades, static fn ($g) => (int) $g['is_pass'] === 0) === []) {
            $issues[] = 'The grade table of ' . $regulation['code'] . ' has no failing grade.';
        }

        return $issues;
    }

    /** Band containing the percentage (hundredths). */
    public static function band(array $grades, int $pct): ?array
    {
        foreach ($grades as $g) {
            if ($pct >= self::h($g['min_pct']) && $pct <= self::h($g['max_pct'])) {
                return $g;
            }
        }

        return null;
    }

    /** The failing grade: the band itself when it fails, else the fail band starting lowest. */
    private static function failGrade(array $grades, ?array $band): string
    {
        if ($band !== null && (int) $band['is_pass'] === 0) {
            return (string) $band['grade'];
        }
        $fails = array_values(array_filter($grades, static fn ($g) => (int) $g['is_pass'] === 0));
        usort($fails, static fn ($a, $b) => self::h($a['min_pct']) <=> self::h($b['min_pct']));

        return (string) $fails[0]['grade'];
    }

    /**
     * Grades one course.
     *
     * @param array{code:?string, internal:?int, internal_max:int, internal_exempt:bool, external:?int, external_max:int, grace:int, credits:int, credit_bearing:bool} $c
     *        marks in hundredths, credits in tenths; code = AB | NE | WH | UFM | null
     * @return array{total:?int, max_total:int, pct:?int, grade:string, grade_point:int, credit_points:int, passed:bool}
     */
    public static function course(array $c, array $regulation, array $grades): array
    {
        $internalMax = $c['internal_exempt'] ? 0 : $c['internal_max'];
        $max = $internalMax + $c['external_max'];
        if ($c['code'] !== null) {
            return ['total' => null, 'max_total' => $max, 'pct' => null, 'grade' => $c['code'], 'grade_point' => 0, 'credit_points' => 0, 'passed' => false];
        }
        $internal = $c['internal_exempt'] ? 0 : (int) ($c['internal'] ?? 0);
        $external = (int) ($c['external'] ?? 0) + $c['grace'];
        $total = $internal + $external;
        $pct = $max > 0 ? intdiv($total * 10000, $max) : 0;
        $band = self::band($grades, min($pct, 10000));
        $passed = $max > 0 && self::meetsMinimums($internal, $internalMax, $external, $c['external_max'], $total, $max, $regulation) && $band !== null && (int) $band['is_pass'] === 1;
        if (!$c['credit_bearing']) {
            return ['total' => $total, 'max_total' => $max, 'pct' => $pct, 'grade' => $passed ? 'S' : 'NS', 'grade_point' => 0, 'credit_points' => 0, 'passed' => $passed];
        }
        $point = $passed ? self::h($band['grade_point']) : 0;

        return ['total' => $total, 'max_total' => $max, 'pct' => $pct, 'grade' => $passed ? (string) $band['grade'] : self::failGrade($grades, $band),
            'grade_point' => $point, 'credit_points' => $c['credits'] * $point, 'passed' => $passed];
    }

    /** Internal, external and course minimums (exact: marks x 10000 >= pct x max). */
    private static function meetsMinimums(int $internal, int $internalMax, int $external, int $externalMax, int $total, int $max, array $regulation): bool
    {
        if ($regulation['min_internal_pass_pct'] !== null && $internalMax > 0 && $internal * 10000 < self::h($regulation['min_internal_pass_pct']) * $internalMax) {
            return false;
        }
        if ($regulation['min_external_pass_pct'] !== null && $externalMax > 0 && $external * 10000 < self::h($regulation['min_external_pass_pct']) * $externalMax) {
            return false;
        }

        return $total * 10000 >= self::h($regulation['min_course_pass_pct']) * $max;
    }

    /**
     * Least grace (hundredths) that makes a failed, graded course pass, or
     * null when grace cannot help (a code, an internal shortfall, no external
     * part, or the external maximum would be passed).
     */
    public static function graceNeeded(array $c, array $regulation, array $grades): ?int
    {
        if ($c['code'] !== null || $c['external_max'] === 0) {
            return null;
        }
        $graded = self::course($c + ['grace' => 0], $regulation, $grades);
        if ($graded['passed']) {
            return null;
        }
        $internalMax = $c['internal_exempt'] ? 0 : $c['internal_max'];
        $max = $internalMax + $c['external_max'];
        $external = (int) ($c['external'] ?? 0);
        $total = (int) $graded['total'];
        $need = 0;
        if ($regulation['min_external_pass_pct'] !== null) {
            $need = max($need, self::ceilDiv(self::h($regulation['min_external_pass_pct']) * $c['external_max'], 10000) - $external);
        }
        $passMin = null;
        foreach ($grades as $g) {
            if ((int) $g['is_pass'] === 1 && ($passMin === null || self::h($g['min_pct']) < $passMin)) {
                $passMin = self::h($g['min_pct']);
            }
        }
        foreach ([self::h($regulation['min_course_pass_pct']), (int) $passMin] as $pct) {
            $need = max($need, self::ceilDiv($pct * $max, 10000) - $total);
        }
        if ($need <= 0 || $external + $need > $c['external_max']) {
            return null;
        }

        return self::course(['grace' => $need] + $c, $regulation, $grades)['passed'] ? $need : null;
    }

    /**
     * Shares the grace budget: courses needing the fewest marks first (then by
     * key), each only when the whole amount still fits.
     *
     * @param array<string,int> $needs key => hundredths needed
     * @return array<string,int> key => grace given
     */
    public static function allocateGrace(array $needs, int $budget): array
    {
        $order = array_keys($needs);
        usort($order, static fn ($a, $b) => [$needs[$a], (string) $a] <=> [$needs[$b], (string) $b]);
        $given = [];
        foreach ($order as $key) {
            if ($needs[$key] <= $budget) {
                $given[$key] = $needs[$key];
                $budget -= $needs[$key];
            }
        }

        return $given;
    }

    /** Credit points (thousandths) / credits (tenths) as a GPA in hundredths, half up; null without credits. */
    public static function gpa(int $creditPoints, int $credits): ?int
    {
        return $credits <= 0 ? null : intdiv(2 * $creditPoints + $credits, 2 * $credits);
    }

    /** CGPA x factor, half up, at most 100.00. */
    public static function percentage(?int $cgpa, $factor): ?int
    {
        if ($cgpa === null || $factor === null || $factor === '') {
            return null;
        }

        return min(10000, intdiv($cgpa * self::h($factor) + 50, 100));
    }

    /**
     * pass: nothing failed; atkt: backlogs within the regulation limit and SGPA
     * at or above its minimum (when set); fail otherwise.
     */
    public static function semesterResult(int $backlogs, ?int $sgpa, array $regulation): string
    {
        if ($backlogs === 0) {
            return 'pass';
        }
        $limit = $regulation['max_backlogs_for_promotion'];
        if ($limit !== null && $backlogs > (int) $limit) {
            return 'fail';
        }
        if ($regulation['min_sgpa_promotion'] !== null && ($sgpa === null || $sgpa < self::h($regulation['min_sgpa_promotion']))) {
            return 'fail';
        }

        return 'atkt';
    }

    /** Highest band the CGPA reaches (bands needing a first attempt only when $firstAttempt). */
    public static function division(array $divisions, int $cgpa, bool $firstAttempt): ?array
    {
        usort($divisions, static fn ($a, $b) => self::h($b['min_cgpa']) <=> self::h($a['min_cgpa']));
        foreach ($divisions as $d) {
            if ($cgpa >= self::h($d['min_cgpa']) && ((int) $d['first_attempt_only'] === 0 || $firstAttempt)) {
                return $d;
            }
        }

        return null;
    }

    /** Improvement: the new attempt counts when its grade point is higher, or equal with a higher percentage. */
    public static function better(array $new, array $old): bool
    {
        if (!(bool) $old['passed']) {
            return true;
        }
        if (!(bool) $new['passed']) {
            return false;
        }

        return [$new['grade_point'], $new['pct'] ?? -1] > [$old['grade_point'], $old['pct'] ?? -1];
    }
}
