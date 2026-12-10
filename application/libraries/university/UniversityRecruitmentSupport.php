<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';

/**
 * Shared pieces of the U11b recruitment services (design
 * docs/university/E6_U11b_Recruitment_Design.html). Used together with
 * UniversityFacultySupport (input, money and date helpers, HR check, scope,
 * service book). Expects $this->model (UniversityRecruitmentModel).
 *
 * Who: the HR office (administrator or hr_officer) runs recruitment; HoDs
 * and deans raise requisitions for and see the units in their M3 scope;
 * committee members see the lines they sit on. Candidates use the public
 * portal (UniversityRecruitmentPortalService) with their own token.
 */
trait UniversityRecruitmentSupport
{
    private static array $REC_DEFAULTS = ['roster_unit' => 'university', 'objection_days' => '7', 'waitlist_months' => '12', 'retention_years' => '3', 'quorum' => '4',
        'min_external_experts' => '2', 'online_account_role' => 'bank_online', 'application_prefix' => 'REC', 'next_application_no' => '1'];

    /** Committee roles (U11b-Q9). */
    private const MEMBER_ROLES = ['chair', 'chancellor_nominee', 'subject_expert', 'dean', 'hod', 'category_representative', 'other'];
    private const REPRESENTS = ['sc', 'st', 'obc', 'minority', 'women', 'pwd'];

    private function assertRecReady(array $actor): void
    {
        if (!$this->model->isRecAvailable()) {
            throw new UniversityException(503, 'University recruitment is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('University recruitment is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function recSettingsRow(int $branchId): array
    {
        return array_intersect_key(($this->model->recSettings($branchId) ?? []) + self::$REC_DEFAULTS, self::$REC_DEFAULTS);
    }

    private function canSeeUnit(array $actor, ?int $unitId): bool
    {
        return $this->isHr($actor) || ($unitId !== null && in_array($unitId, $this->scopeUnits($actor), true));
    }

    /** HR, a member of the line's committee, or staff whose scope covers the line's unit. */
    private function canSeeLine(array $actor, array $line): bool
    {
        return $this->canSeeUnit($actor, (int) $line['org_unit_id']) || (empty($actor['is_admin']) && in_array((int) $line['id'], $this->model->memberLineIds((int) $actor['id']), true));
    }

    private function requireLine(array $actor, $lineId, bool $lock = false): array
    {
        $id = self::id($lineId);
        $line = $id === null ? null : $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $id], $lock);
        $advert = $line === null ? null : $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => (int) $line['advert_id'], 'fk_branchID' => $actor['branch_id']]);
        if ($advert === null || !$this->canSeeLine($actor, $line)) {
            throw UniversityException::notFound('Advertisement line not found.');
        }
        $line['advert'] = $advert;

        return $line;
    }

    /** Categories of the branch keyed by id. */
    private function categoryMap(int $branchId): array
    {
        $out = [];
        foreach ($this->model->rows(UniversityRecruitmentModel::CATEGORIES, ['fk_branchID' => $branchId], 'sort_order ASC, id ASC') as $c) {
            $out[(int) $c['id']] = $c;
        }

        return $out;
    }

    private function unreservedCategory(int $branchId): ?array
    {
        return $this->model->row(UniversityRecruitmentModel::CATEGORIES, ['fk_branchID' => $branchId, 'is_unreserved' => 1, 'status' => 'active']);
    }

    private function pwdCategory(int $branchId): ?array
    {
        return $this->model->row(UniversityRecruitmentModel::CATEGORIES, ['fk_branchID' => $branchId, 'kind' => 'horizontal', 'code' => 'PWD', 'status' => 'active']);
    }

    private function approvalUnitOf(int $branchId, ?int $unitId): int
    {
        $unit = $unitId ?? $this->model->rootUnitId($branchId);
        if ($unit === null) {
            throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
        }

        return $unit;
    }

    private function decimalHundredths($value): int
    {
        return $value === null || $value === '' ? 0 : self::scaled(ltrim((string) $value, '+'), 2);
    }

    // ------------------------------------------------------------------ roster

    /**
     * Vertical roster points (U11b-Q3): each point goes to the category whose share is furthest behind (n x percent - points given),
     * the open category included; reserved categories win a tie. 200 points with the central sample: UR 81, SC 30, ST 15, OBC 54, EWS 20.
     *
     * @param list<array{id:int, percent:string, is_unreserved:int|string}> $categories in priority order
     * @return array<int, int> point number => category id
     */
    private static function generateVerticalPoints(array $categories, int $count): array
    {
        $reserved = array_values(array_filter($categories, static fn ($c) => (int) $c['is_unreserved'] !== 1));
        $open = array_values(array_filter($categories, static fn ($c) => (int) $c['is_unreserved'] === 1))[0] ?? null;
        $shares = [];
        $sum = 0;
        foreach ($reserved as $c) {
            $shares[(int) $c['id']] = self::scaled((string) $c['percent'], 2);
            $sum += $shares[(int) $c['id']];
        }
        if ($open !== null) {
            $shares[(int) $open['id']] = max(0, 10000 - $sum);
        }
        $given = array_fill_keys(array_keys($shares), 0);
        $points = [];
        for ($n = 1; $n <= $count; $n++) {
            $best = null;
            $bestDeficit = PHP_INT_MIN;
            foreach ($shares as $id => $share) {
                $deficit = $n * $share - $given[$id] * 10000;
                if ($deficit > $bestDeficit) {
                    $best = $id;
                    $bestDeficit = $deficit;
                }
            }
            $points[$n] = $best;
            $given[$best]++;
        }

        return $points;
    }

    /** PwD roster: point 1, then every (100 / percent) points (4% -> 1, 26, 51, 76). @return list<int> reserved point numbers */
    private static function pwdPoints(string $percent, int $count): array
    {
        $share = self::scaled($percent, 2);
        if ($share <= 0) {
            return [];
        }
        $step = max(1, intdiv(10000 + intdiv($share, 2), $share));
        $out = [];
        for ($n = 1; $n <= $count; $n += $step) {
            $out[] = $n;
        }

        return $out;
    }

    // ------------------------------------------------------------- eligibility

    /** Best % at a degree level in a snapshot (pg also matches pg_professional); null when the level is there without %; false when absent. */
    private static function bestPercent(array $snapshot, string $level)
    {
        $levels = $level === 'pg' ? ['pg', 'pg_professional'] : [$level];
        $found = false;
        $best = null;
        foreach ($snapshot['qualifications'] ?? [] as $q) {
            if (in_array($q['degree_level'], $levels, true)) {
                $found = true;
                if ($q['percent'] !== null && $q['percent'] !== '') {
                    $p = self::scaled((string) $q['percent'], 2);
                    $best = $best === null ? $p : max($best, $p);
                }
            }
        }

        return $found ? $best : false;
    }

    private static function hasPhd(array $snapshot): bool
    {
        if (!empty($snapshot['candidate']['phd_awarded_on'])) {
            return true;
        }
        foreach ($snapshot['qualifications'] ?? [] as $q) {
            if ($q['degree_level'] === 'phd') {
                return true;
            }
        }

        return false;
    }

    /** Years (hundredths) of experience up to $asOn, optionally only at some levels. */
    private static function experienceHundredths(array $snapshot, string $asOn, array $levels = []): int
    {
        $days = 0;
        foreach ($snapshot['experience'] ?? [] as $e) {
            if ($levels !== [] && !in_array($e['level'], $levels, true)) {
                continue;
            }
            $to = $e['to_date'] === null || $e['to_date'] > $asOn ? $asOn : $e['to_date'];
            if ($to >= $e['from_date']) {
                $days += self::daysBetween($e['from_date'], $to) + 1;
            }
        }

        return intdiv($days * 10000, 36525);
    }

    private static function peerReviewed(array $snapshot): int
    {
        return count(array_filter($snapshot['outputs'] ?? [], static fn ($o) => (int) $o['peer_reviewed'] === 1));
    }

    private static function claimedResearch(array $snapshot): int
    {
        $sum = 0;
        foreach ($snapshot['outputs'] ?? [] as $o) {
            $sum += $o['claimed_points'] === null ? 0 : self::scaled((string) $o['claimed_points'], 2);
        }

        return $sum;
    }

    /** Age in whole years on a date. */
    private static function ageOn(?string $dob, string $date): ?int
    {
        if ($dob === null || $dob === '') {
            return null;
        }
        $age = (int) substr($date, 0, 4) - (int) substr($dob, 0, 4);

        return substr($date, 5, 5) < substr($dob, 5, 5) ? $age - 1 : $age;
    }

    /**
     * Automatic eligibility check (U11b-Q7) of a submitted snapshot against a line's copied criteria.
     * Relaxation: the larger of the claimed category's and (for PwD candidates) the PwD category's.
     *
     * @return list<array{criterion_no:int, label:string, result:string, detail:string}>
     */
    private function eligibilityChecks(array $criteria, array $snapshot, array $category, ?array $pwdCategory, bool $isPwd, string $asOn): array
    {
        $marks = self::scaled((string) $category['marks_relaxation'], 2);
        $ageRelax = (int) $category['age_relaxation_years'];
        if ($isPwd && $pwdCategory !== null) {
            $marks = max($marks, self::scaled((string) $pwdCategory['marks_relaxation'], 2));
            $ageRelax += (int) $pwdCategory['age_relaxation_years'];
        }
        $out = [];
        foreach (array_values($criteria) as $i => $c) {
            $p = is_array($c['params']) ? $c['params'] : (json_decode((string) $c['params'], true) ?: []);
            $result = 'check';
            $detail = '';
            switch ($c['kind']) {
                case 'degree_percent':
                    $min = self::scaled((string) ($p['min'] ?? '0'), 2);
                    $need = max(0, $min - $marks);
                    $best = self::bestPercent($snapshot, (string) ($p['degree_level'] ?? 'pg'));
                    if ($best === false) {
                        [$result, $detail] = ['not_met', 'No ' . ($p['degree_level'] ?? 'pg') . ' degree given.'];
                    } elseif ($best === null) {
                        [$result, $detail] = ['check', 'Degree given without marks %.'];
                    } else {
                        $result = $best >= $need ? 'met' : 'not_met';
                        $detail = 'Best ' . self::hundredths($best) . '% against ' . self::hundredths($need) . '%' . ($need < $min ? ' (relaxed)' : '') . '.';
                    }
                    break;
                case 'one_of':
                    $have = [];
                    $cand = $snapshot['candidate'] ?? [];
                    foreach ((array) ($p['any'] ?? []) as $t) {
                        if (($t === 'net' && ((int) ($cand['net_qualified'] ?? 0) === 1 || (int) ($cand['jrf_qualified'] ?? 0) === 1)) || ($t === 'jrf' && (int) ($cand['jrf_qualified'] ?? 0) === 1)
                            || (in_array($t, ['set', 'slet'], true) && (int) ($cand['set_qualified'] ?? 0) === 1) || ($t === 'phd' && self::hasPhd($snapshot))) {
                            $have[] = $t;
                        }
                    }
                    $result = $have !== [] ? 'met' : 'not_met';
                    $detail = $have !== [] ? 'Has ' . implode(', ', $have) . '.' : 'None of ' . implode(', ', (array) ($p['any'] ?? [])) . '.';
                    break;
                case 'phd':
                    $result = self::hasPhd($snapshot) ? 'met' : 'not_met';
                    break;
                case 'experience_years':
                    $years = self::experienceHundredths($snapshot, $asOn, (array) ($p['levels'] ?? []));
                    $need = self::scaled((string) ($p['years'] ?? '0'), 2);
                    $result = $years >= $need ? 'met' : 'not_met';
                    $detail = self::hundredths($years) . ' years against ' . self::hundredths($need) . '.';
                    break;
                case 'publications':
                    $n = self::peerReviewed($snapshot);
                    $result = $n >= (int) ($p['count'] ?? 0) ? 'met' : 'not_met';
                    $detail = $n . ' peer-reviewed against ' . (int) ($p['count'] ?? 0) . '.';
                    break;
                case 'research_score':
                    $score = self::claimedResearch($snapshot);
                    $need = self::scaled((string) ($p['min'] ?? '0'), 2);
                    $result = $score >= $need ? 'met' : 'not_met';
                    $detail = 'Claimed ' . self::hundredths($score) . ' against ' . self::hundredths($need) . ' (checked by the screening committee).';
                    break;
                case 'max_age':
                    $age = self::ageOn($snapshot['candidate']['dob'] ?? null, $asOn);
                    $limit = (int) ($p['age'] ?? 0) + $ageRelax;
                    $result = $age === null ? 'check' : ($age <= $limit ? 'met' : 'not_met');
                    $detail = $age === null ? 'No date of birth.' : 'Age ' . $age . ' against ' . $limit . '.';
                    break;
            }
            $out[] = ['criterion_no' => $i + 1, 'label' => mb_substr((string) $c['label'], 0, 255), 'result' => $result, 'detail' => mb_substr($detail, 0, 255)];
        }

        return $out;
    }

    // --------------------------------------------------------------- screening

    /** Points (hundredths) of an automatic screening item for a snapshot; null for manual items. */
    private function autoItemPoints(array $item, array $snapshot, string $asOn): ?int
    {
        $p = is_array($item['params']) ? $item['params'] : (json_decode((string) ($item['params'] ?? ''), true) ?: []);
        $max = self::scaled((string) $item['max_points'], 2);
        $cand = $snapshot['candidate'] ?? [];
        $bands = static function (?int $percent, array $list): int {
            if ($percent === null) {
                return 0;
            }
            usort($list, static fn ($a, $b) => self::scaled((string) $b['min'], 2) <=> self::scaled((string) $a['min'], 2));
            foreach ($list as $b) {
                if ($percent >= self::scaled((string) $b['min'], 2)) {
                    return self::scaled((string) $b['points'], 2);
                }
            }

            return 0;
        };
        switch ($item['source']) {
            case 'degree_percent':
                $best = self::bestPercent($snapshot, (string) ($p['degree_level'] ?? 'pg'));
                $points = $bands($best === false ? null : $best, (array) ($p['bands'] ?? []));
                break;
            case 'phd':
                $best = self::bestPercent($snapshot, 'mphil');
                $points = (self::hasPhd($snapshot) ? self::scaled((string) ($p['phd'] ?? '0'), 2) : 0) + $bands($best === false ? null : $best, (array) ($p['mphil_bands'] ?? []));
                break;
            case 'tests':
                $points = (int) ($cand['jrf_qualified'] ?? 0) === 1 ? self::scaled((string) ($p['jrf'] ?? '0'), 2)
                    : ((int) ($cand['net_qualified'] ?? 0) === 1 ? self::scaled((string) ($p['net'] ?? '0'), 2) : ((int) ($cand['set_qualified'] ?? 0) === 1 ? self::scaled((string) ($p['set'] ?? '0'), 2) : 0));
                break;
            case 'publications':
                $points = self::peerReviewed($snapshot) * self::scaled((string) ($p['per_unit'] ?? '0'), 2);
                break;
            case 'awards':
                $points = (int) ($cand['award_count'] ?? 0) * self::scaled((string) ($p['per_unit'] ?? '0'), 2);
                break;
            case 'experience_years':
                $points = intdiv(self::experienceHundredths($snapshot, $asOn, (array) ($p['levels'] ?? [])), 100) * self::scaled((string) ($p['per_unit'] ?? '0'), 2);
                break;
            default:
                return null;
        }

        return min($max, $points);
    }

    // -------------------------------------------------------------------- fees

    /** Fee (paise) of an application: the category's fee; a PwD candidate pays the lower of that and the PwD fee. Categories without a row pay nothing. */
    private function feeFor(int $advertId, int $categoryId, bool $isPwd, int $branchId): int
    {
        $fees = [];
        foreach ($this->model->fees($advertId) as $f) {
            $fees[(int) $f['category_id']] = self::dbPaise($f['amount']);
        }
        $fee = $fees[$categoryId] ?? 0;
        $pwd = $isPwd ? $this->pwdCategory($branchId) : null;
        if ($pwd !== null && array_key_exists((int) $pwd['id'], $fees)) {
            $fee = min($fee, $fees[(int) $pwd['id']]);
        }

        return $fee;
    }
}
