<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Marks arithmetic of module U5b, in whole hundredths (int) so nothing is
 * lost to floating point:
 *
 * - valuation (E5b-Q8): single = round 1; double within the limit = the
 *   average; over the limit a third valuation decides: the average of the
 *   third and whichever of the first two is nearer to it (the higher one on a
 *   tie). The result is rounded by the session rule (up / nearest to a whole
 *   mark, or none = 2 decimals) and never exceeds the paper maximum.
 * - moderation (E5b-Q10): add N (capped at the maximum) or scale linearly so
 *   the paper's top mark becomes N.
 * - rebuild(): the univexam_marks row of each form course, from its locked
 *   papers, approved internal sheet and unfair-means cases. It is the only
 *   writer of univexam_marks and is called on a paper lock, an internal sheet
 *   approval or unlock, a UFM decision and a change after the lock.
 */
final class UniversityExamMarksBuilder
{
    public static function toHundredths($decimal): int
    {
        $text = (string) $decimal;
        $negative = str_starts_with($text, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '-'), 2), 2, '');
        $value = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $negative ? -$value : $value;
    }

    public static function fromHundredths(int $value): string
    {
        $sign = $value < 0 ? '-' : '';
        $value = abs($value);

        return $sign . intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }

    /** num / den (in hundredths) rounded by the session rule; non-negative inputs. */
    public static function roundRatio(int $num, int $den, string $rule): int
    {
        if ($rule === 'up') {
            return intdiv($num + $den * 100 - 1, $den * 100) * 100;
        }
        if ($rule === 'nearest') {
            return intdiv(2 * $num + $den * 100, 2 * $den * 100) * 100;
        }

        return intdiv(2 * $num + $den, 2 * $den);
    }

    /**
     * @param array<int,int> $marks round => hundredths of the submitted valuations
     * @return array{status:string, final:?int} status pending | third_needed | final
     */
    public static function bookResult(array $marks, string $mode, int $limitPctHundredths, int $max, string $rule): array
    {
        if (!isset($marks[1]) || ($mode === 'double' && !isset($marks[2]))) {
            return ['status' => 'pending', 'final' => null];
        }
        if ($mode === 'single') {
            return ['status' => 'final', 'final' => min($max, self::roundRatio($marks[1], 1, $rule))];
        }
        [$a, $b] = [$marks[1], $marks[2]];
        // |a - b| > max x pct / 100, all in hundredths: |a - b| x 10000 > max x pct.
        if (abs($a - $b) * 10000 <= $max * $limitPctHundredths) {
            return ['status' => 'final', 'final' => min($max, self::roundRatio($a + $b, 2, $rule))];
        }
        if (!isset($marks[3])) {
            return ['status' => 'third_needed', 'final' => null];
        }
        $c = $marks[3];
        $nearer = abs($c - $a) < abs($c - $b) ? $a : (abs($c - $b) < abs($c - $a) ? $b : max($a, $b));

        return ['status' => 'final', 'final' => min($max, self::roundRatio($c + $nearer, 2, $rule))];
    }

    /** Moderated mark (hundredths). $top is the paper's highest mark (scale only). */
    public static function moderate(int $mark, string $method, int $value, int $top, int $max, string $rule): int
    {
        if ($method === 'add') {
            return min($max, $mark + $value);
        }
        if ($top <= 0) {
            return $mark;
        }

        return min($max, self::roundRatio($mark * $value, $top, $rule));
    }

    /**
     * Rebuilds the marks rows of the form courses.
     *
     * @param list<int> $formCourseIds
     * @return array<int, array{old: ?array, new: array}> per form course
     */
    public static function rebuild($model, array $formCourseIds): array
    {
        $formCourseIds = array_values(array_unique(array_filter($formCourseIds)));
        if ($formCourseIds === []) {
            return [];
        }
        $sources = $model->marksSources($formCourseIds);
        $bySession = [];
        foreach ($sources as $s) {
            $bySession[(int) $s['session_id']][] = $s;
        }
        $internal = $model->approvedInternal(array_values(array_filter(array_map(static fn ($s) => (int) $s['course_registration_id'], $sources))));
        $cases = $model->casesOfFormCourses($formCourseIds);
        $existing = $model->marksRows($formCourseIds);
        $out = [];
        foreach ($bySession as $sessionId => $rows) {
            $rule = $model->sessionRounding($sessionId);
            $papersByCourse = $model->sessionPapersOfCourses($sessionId, array_values(array_unique(array_map(static fn ($s) => (int) $s['course_id'], $rows))));
            $paperIds = [];
            foreach ($papersByCourse as $list) {
                foreach ($list as $p) {
                    $paperIds[] = (int) $p['id'];
                }
            }
            $results = $model->paperResults($paperIds, array_map(static fn ($s) => (int) $s['id'], $rows));
            $moderations = $model->approvedModerations($paperIds);
            $tops = [];
            foreach ($rows as $s) {
                $fc = (int) $s['id'];
                $data = self::buildRow($s, $papersByCourse[(int) $s['course_id']] ?? [], $results, $moderations, $tops, $model, $rule,
                    $internal[(int) $s['course_registration_id']] ?? null, $cases[$fc] ?? []);
                $old = $existing[$fc] ?? null;
                if ($old === null) {
                    $model->insert('univexam_marks', $data + ['session_id' => $sessionId, 'form_course_id' => $fc, 'course_id' => (int) $s['course_id']]);
                } else {
                    $model->update('univexam_marks', (int) $old['id'], $data);
                }
                $out[$fc] = ['old' => $old, 'new' => $data];
            }
        }

        return $out;
    }

    private static function buildRow(array $s, array $papers, array $results, array $moderations, array &$tops, $model, string $rule, ?array $internal, array $cases): array
    {
        $eligible = (int) $s['eligible'] === 1 && $s['form_status'] === 'approved';
        $row = ['internal_max' => self::fromHundredths(self::toHundredths($s['max_internal'])), 'internal_marks' => null, 'internal_status' => 'pending',
            'external_raw' => null, 'moderation' => '0.00', 'external_final' => null, 'external_max' => '0.00', 'external_status' => 'pending', 'ufm_case_id' => null];
        if ((int) $s['max_internal'] === 0) {
            $row['internal_status'] = 'none';
        } elseif ($internal !== null) {
            if ((int) $internal['marked'] === 0 && (int) $internal['exempt'] > 0) {
                $row['internal_status'] = 'exempt';
            } elseif ((int) $internal['marked'] === 0 && (int) $internal['absent'] > 0) {
                $row['internal_status'] = 'absent';
                $row['internal_marks'] = '0.00';
            } else {
                $row['internal_status'] = 'marked';
                $row['internal_marks'] = self::fromHundredths(self::toHundredths($internal['total']));
            }
        }
        $max = 0;
        foreach ($papers as $p) {
            $max += self::toHundredths($p['max_marks']);
        }
        $row['external_max'] = self::fromHundredths($max);
        if (!$eligible) {
            $row['external_status'] = 'not_eligible';
        } elseif ($papers !== [] && count(array_filter($papers, static fn ($p) => $p['marks_status'] !== 'locked')) === 0) {
            $raw = 0;
            $delta = 0;
            $present = 0;
            foreach ($papers as $p) {
                $r = $results[$p['id'] . ':' . $s['id']] ?? null;
                if ($r === null || $r['status'] !== 'present') {
                    continue;
                }
                $present++;
                $mark = self::toHundredths($p['paper_type'] === 'theory' ? ($r['final_marks'] ?? '0') : ($r['practical_marks'] ?? '0'));
                $raw += $mark;
                $m = $moderations[(int) $p['id']] ?? null;
                if ($m !== null) {
                    $top = $tops[(int) $p['id']] ??= self::toHundredths($m['top_mark'] ?? $model->topMark((int) $p['id'], $p['paper_type']) ?? '0');
                    $delta += self::moderate($mark, $m['method'], self::toHundredths($m['value']), $top, self::toHundredths($p['max_marks']), $rule) - $mark;
                }
            }
            $row['external_status'] = $present === 0 ? 'absent' : 'present';
            $row['external_raw'] = self::fromHundredths($raw);
            $row['moderation'] = self::fromHundredths($delta);
            $row['external_final'] = self::fromHundredths($raw + $delta);
        }
        $withheld = false;
        foreach ($cases as $c) {
            if (!in_array($c['status'], ['decided', 'dropped'], true)) {
                $withheld = true;
                $row['ufm_case_id'] = (int) $c['id'];
            } elseif ($c['status'] === 'decided' && !$withheld) {
                $row['ufm_case_id'] = (int) $c['id'];
            }
        }
        $row['status'] = !$eligible ? 'not_eligible' : ($withheld ? 'withheld'
            : ($row['internal_status'] === 'pending' || $row['external_status'] === 'pending' ? 'pending' : 'complete'));

        return $row;
    }
}
