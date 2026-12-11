<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAwardService.php';
require_once __DIR__ . '/UniversityException.php';
require_once __DIR__ . '/UniversityResultCalculator.php';

/**
 * Builds and publishes result versions (module U5c, E5c-Q1..Q6).
 *
 * - A batch is the approved forms of one session, programme and form
 *   semester. A result version is per student and home semester: a backlog
 *   course updates the semester the student first took it in, so one repeat
 *   form can make versions for several semesters.
 * - A new version starts from the current published version's course
 *   entries and replaces the courses attempted in this batch. In an
 *   improvement attempt the earlier entry stays when the new one is not
 *   better (kept_previous).
 * - Mode "process" grades every attempted course. Mode "reprocess" (release
 *   of a withheld result, a revision, a recheck) grades only entries that
 *   still belong to this attempt and makes a version only when something
 *   changed.
 * - The inputs read (marks, cases, internal sheets, current versions,
 *   standings) are hashed into a fingerprint; submission and publication
 *   rebuild and refuse when it changed.
 */
final class UniversityResultEngine
{
    private $model;
    /** @var callable */
    private $now;

    public function __construct($model, ?callable $now = null)
    {
        $this->model = $model;
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    private static function th($decimal): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $decimal, 2), 2, '');

        return (int) $whole * 1000 + (int) str_pad(substr($fraction, 0, 3), 3, '0');
    }

    private static function dec(?int $hundredths): ?string
    {
        return $hundredths === null ? null : UniversityResultCalculator::fromH($hundredths);
    }

    /**
     * @return array{issues:list<string>, warnings:list<string>, fingerprint:string, versions:list<array>, counts:array, forms:int}
     */
    public function build(array $session, int $programmeId, int $semesterNo, ?array $formIds, string $mode): array
    {
        $calc = UniversityResultCalculator::class;
        $forms = $this->model->batchForms((int) $session['id'], $programmeId, $semesterNo, $formIds);
        $issues = [];
        $warnings = [];
        $allFormIds = array_map(static fn ($f) => (int) $f['id'], $forms);
        $byForm = [];
        $fcIds = [];
        $onForm = [];
        foreach ($this->model->resultFormCourses($allFormIds) as $fc) {
            $byForm[(int) $fc['form_id']][] = $fc;
            $fcIds[] = (int) $fc['id'];
            $onForm[(int) $fc['course_registration_id']] = true;
        }
        $marks = $this->model->marksRows($fcIds);
        $cases = $this->model->casesOfFormCourses($fcIds);
        $formOfRegistration = [];
        foreach ($forms as $f) {
            if ($f['semester_registration_id'] !== null) {
                $formOfRegistration[(int) $f['semester_registration_id']] = (int) $f['id'];
            }
        }
        $internalOnly = [];
        foreach ($this->model->internalOnlyCourses(array_keys($formOfRegistration)) as $c) {
            if (!isset($onForm[(int) $c['course_registration_id']])) {
                $internalOnly[$formOfRegistration[(int) $c['semester_registration_id']]][] = $c;
            }
        }
        $internalCrIds = [];
        foreach ($internalOnly as $list) {
            foreach ($list as $c) {
                $internalCrIds[] = (int) $c['course_registration_id'];
            }
        }
        $internal = $this->model->approvedInternal($internalCrIds);
        $academicIds = array_values(array_unique(array_map(static fn ($f) => (int) $f['student_academic_id'], $forms)));
        $backlogCourses = [];
        foreach (array_merge(...array_values($byForm ?: [[]]), ...array_values($internalOnly ?: [[]])) as $c) {
            if ($c['cr_kind'] === 'backlog') {
                $backlogCourses[(int) $c['course_id']] = true;
            }
        }
        $first = $this->model->firstSemesters($academicIds, array_keys($backlogCourses));
        $regulationIds = array_values(array_unique(array_filter(array_map(static fn ($f) => (int) $f['regulation_id'], $forms))));
        $regs = $this->model->regulationBundles($regulationIds);
        $badRegs = [];
        foreach ($regs as $id => $r) {
            foreach ($calc::regulationIssues($r['regulation'], $r['grades']) as $msg) {
                $issues[] = $msg;
                $badRegs[$id] = true;
            }
        }
        $current = $this->model->currentResults($academicIds);
        $baseEntries = $this->model->entries(array_map(static fn ($r) => (int) $r['id'], array_values($current)));
        $previousIds = [];
        foreach ($baseEntries as $list) {
            foreach ($list as $e) {
                if ($e['previous_entry_id'] !== null) {
                    $previousIds[] = (int) $e['previous_entry_id'];
                }
            }
        }
        $previous = $this->model->entriesByIds($previousIds);
        $standings = $this->model->standings($academicIds);
        $warned = [];
        $versions = [];
        $formResults = [];

        foreach ($forms as $f) {
            $label = ($f['seat_no'] ?? $f['enrolment_no']) . ' ' . $f['enrolment_no'];
            $bundle = $f['regulation_id'] !== null ? ($regs[(int) $f['regulation_id']] ?? null) : null;
            if ($bundle === null) {
                $issues[] = $label . ': the student has no scheme with a regulation.';
                continue;
            }
            if (isset($badRegs[(int) $f['regulation_id']])) {
                continue;
            }
            $reg = $bundle['regulation'];
            $grades = $bundle['grades'];
            $formUfm = false;
            foreach ($byForm[(int) $f['id']] ?? [] as $fc) {
                foreach ($cases[(int) $fc['id']] ?? [] as $case) {
                    if ($case['status'] === 'decided' && in_array($case['penalty'], ['cancel_session', 'debar'], true)) {
                        $formUfm = true;
                    }
                }
            }
            $graded = [];
            $blocked = false;
            $home = function (array $c) use ($f, $first): int {
                if ($c['cr_kind'] !== 'backlog') {
                    return (int) $c['cr_semester'];
                }

                return $first[$f['student_academic_id'] . ':' . $c['course_id']] ?? (int) $f['semester_no'];
            };
            foreach ($byForm[(int) $f['id']] ?? [] as $fc) {
                $m = $marks[(int) $fc['id']] ?? null;
                $code = null;
                if ((int) $fc['eligible'] === 0 || ($m !== null && $m['status'] === 'not_eligible')) {
                    $code = 'NE';
                } elseif ($m === null || $m['status'] === 'pending') {
                    $issues[] = $label . ' ' . $fc['course_code'] . ': marks are not complete.';
                    $blocked = true;
                    continue;
                } else {
                    $open = false;
                    $cancelled = false;
                    foreach ($cases[(int) $fc['id']] ?? [] as $case) {
                        if (!in_array($case['status'], ['decided', 'dropped'], true)) {
                            $open = true;
                        } elseif ($case['status'] === 'decided' && $case['penalty'] === 'cancel_paper') {
                            $cancelled = true;
                        }
                    }
                    if ($open || $m['status'] === 'withheld') {
                        $code = 'WH';
                    } elseif ($formUfm || $cancelled) {
                        $code = 'UFM';
                    } elseif ($m['external_status'] === 'absent') {
                        $code = 'AB';
                    }
                }
                $internalMax = $m === null ? $calc::h($fc['max_internal']) : $calc::h($m['internal_max']);
                $internalMarks = null;
                $exempt = false;
                if ($m !== null) {
                    if ($m['internal_status'] === 'none') {
                        $internalMax = 0;
                    } elseif ($m['internal_status'] === 'exempt') {
                        $exempt = true;
                    } elseif ($m['internal_marks'] !== null) {
                        $internalMarks = $calc::h($m['internal_marks']);
                    }
                }
                $externalMax = $m === null ? $calc::h($fc['max_external']) : $calc::h($m['external_max']);
                if ($m !== null && $externalMax !== $calc::h($fc['max_external']) && !isset($warned[$fc['course_code']])) {
                    $warned[$fc['course_code']] = true;
                    $warnings[] = $fc['course_code'] . ': the papers add up to ' . $calc::fromH($externalMax) . ' external marks, the course says ' . $fc['max_external'] . '; the papers are used.';
                }
                $graded['fc' . $fc['id']] = [
                    'input' => ['code' => $code, 'internal' => $internalMarks, 'internal_max' => $internalMax, 'internal_exempt' => $exempt,
                        'external' => $m !== null && $m['external_final'] !== null ? $calc::h($m['external_final']) : null, 'external_max' => $externalMax, 'grace' => 0,
                        'credits' => $calc::tenths($fc['credits']), 'credit_bearing' => (int) $fc['is_credit_bearing'] === 1],
                    'home' => $home($fc), 'course_id' => (int) $fc['course_id'], 'course_registration_id' => (int) $fc['course_registration_id'],
                    'form_course_id' => (int) $fc['id'], 'marks_id' => $m !== null ? (int) $m['id'] : null, 'improvement' => $fc['kind'] === 'improvement', 'credits' => $fc['credits'],
                ];
            }
            foreach ($internalOnly[(int) $f['id']] ?? [] as $c) {
                if ((int) $c['max_internal'] === 0) {
                    if (!isset($warned['none:' . $c['course_code']])) {
                        $warned['none:' . $c['course_code']] = true;
                        $warnings[] = $c['course_code'] . ' has neither internal nor external marks and is left out of results.';
                    }
                    continue;
                }
                $i = $internal[(int) $c['course_registration_id']] ?? null;
                if ($i === null) {
                    $issues[] = $label . ' ' . $c['course_code'] . ': the internal-marks sheet is not approved.';
                    $blocked = true;
                    continue;
                }
                if ((int) $i['marked'] === 0 && (int) $i['absent'] === 0) {
                    $issues[] = $label . ' ' . $c['course_code'] . ': the student is exempt from the only assessment; enter a mark or absent.';
                    $blocked = true;
                    continue;
                }
                $graded['cr' . $c['course_registration_id']] = [
                    'input' => ['code' => null, 'internal' => $calc::h($i['total']), 'internal_max' => $calc::h($i['max_total']), 'internal_exempt' => false,
                        'external' => null, 'external_max' => 0, 'grace' => 0, 'credits' => $calc::tenths($c['credits']), 'credit_bearing' => (int) $c['is_credit_bearing'] === 1],
                    'home' => $home($c), 'course_id' => (int) $c['course_id'], 'course_registration_id' => (int) $c['course_registration_id'],
                    'form_course_id' => null, 'marks_id' => null, 'improvement' => false, 'credits' => $c['credits'],
                ];
            }
            if ($blocked) {
                continue;
            }
            if ($session['exam_type'] !== 'improvement' && (int) $reg['grace_marks_max'] > 0) {
                $needs = [];
                foreach ($graded as $k => $g) {
                    $need = $calc::graceNeeded($g['input'], $reg, $grades);
                    if ($need !== null) {
                        $needs[$k] = $need;
                    }
                }
                foreach ($calc::allocateGrace($needs, (int) $reg['grace_marks_max'] * 100) as $k => $given) {
                    $graded[$k]['input']['grace'] = $given;
                }
            }
            $bySem = [];
            foreach ($graded as $k => $g) {
                $g['calc'] = $calc::course($g['input'], $reg, $grades);
                $bySem[$g['home']][] = $g;
            }
            ksort($bySem);
            $made = [];
            foreach ($bySem as $sem => $list) {
                $version = $this->version($f, (int) $sem, $list, $current, $baseEntries, $previous, $reg, $mode);
                if ($version !== null) {
                    $made[(int) $sem] = $version;
                }
            }
            if ($made === []) {
                continue;
            }
            $this->cumulative($f, $made, $standings[(int) $f['student_academic_id']] ?? [], $bundle);
            foreach ($made as $v) {
                $versions[] = $v;
            }
            $formResults[] = $this->formResult(array_map(static fn ($v) => $v['header']['result'], $made));
        }

        $fingerprint = hash('sha256', json_encode([
            'forms' => $allFormIds,
            'courses' => array_map(static fn ($fc) => [$fc['id'], $fc['eligible'], $fc['course_registration_id']], array_merge(...array_values($byForm ?: [[]]))),
            'marks' => array_map(static function ($m) {
                unset($m['updated_at']);

                return $m;
            }, array_values($marks)),
            'cases' => array_map(static fn ($list) => array_map(static fn ($c) => [$c['id'], $c['status'], $c['penalty']], $list), $cases),
            'internal' => $internal,
            'current' => array_map(static fn ($r) => $r['id'], $current),
            'standing' => array_map(static fn ($list) => array_map(static fn ($s) => $s['result_id'], $list), $standings),
            'regulations' => array_map(static fn ($r) => [$r['regulation']['id'], $r['regulation']['status'], count($r['grades']), count($r['divisions'])], $regs),
        ]));
        $counts = ['students' => count($formResults), 'passed' => 0, 'atkt' => 0, 'failed' => 0, 'withheld' => 0, 'absent' => 0];
        foreach ($formResults as $r) {
            $counts[['pass' => 'passed', 'atkt' => 'atkt', 'fail' => 'failed', 'withheld' => 'withheld', 'absent' => 'absent'][$r]]++;
        }
        $graded = $counts['students'] - $counts['withheld'] - $counts['absent'];
        $counts['pass_pct'] = $graded > 0 ? $calc::fromH(intdiv(2 * $counts['passed'] * 10000 + $graded, 2 * $graded)) : null;

        return ['forms' => count($forms), 'issues' => array_values(array_unique($issues)), 'warnings' => $warnings, 'fingerprint' => $fingerprint, 'versions' => $versions, 'counts' => $counts];
    }

    /** The form's overall result for the batch counts: the weakest of its semester results. */
    private function formResult(array $results): string
    {
        foreach (['withheld', 'fail', 'atkt', 'absent'] as $r) {
            if (in_array($r, $results, true)) {
                return $r === 'absent' && count(array_unique($results)) > 1 ? 'fail' : $r;
            }
        }

        return 'pass';
    }

    /** New version of one student semester, or null when reprocessing changed nothing. */
    private function version(array $f, int $sem, array $attempted, array $current, array $baseEntries, array $previous, array $reg, string $mode): ?array
    {
        $calc = UniversityResultCalculator::class;
        $base = $current[$f['student_academic_id'] . ':' . $sem] ?? null;
        $baseE = $base !== null ? ($baseEntries[(int) $base['id']] ?? []) : [];
        $columns = ['course_id', 'course_registration_id', 'form_course_id', 'marks_id', 'previous_entry_id', 'kept_previous', 'attempt', 'credits', 'is_credit_bearing',
            'internal_marks', 'internal_max', 'external_marks', 'external_max', 'grace', 'total', 'max_total', 'percentage', 'grade', 'grade_point', 'credit_points', 'passed'];
        $entries = [];
        foreach ($baseE as $cid => $e) {
            $entries[$cid] = array_intersect_key($e, array_flip($columns));
        }
        $changed = $base === null;
        foreach ($attempted as $g) {
            $e = $baseE[$g['course_id']] ?? null;
            $belongs = $e !== null && ($g['form_course_id'] !== null ? (int) $e['form_course_id'] === $g['form_course_id']
                : ($e['form_course_id'] === null && (int) $e['course_registration_id'] === $g['course_registration_id']));
            if ($mode === 'reprocess' && !$belongs) {
                continue;
            }
            $prior = $belongs ? ($e['previous_entry_id'] !== null ? ($previous[(int) $e['previous_entry_id']] ?? null) : null) : $e;
            $c = $g['calc'];
            $row = [
                'course_id' => $g['course_id'], 'course_registration_id' => $g['course_registration_id'], 'form_course_id' => $g['form_course_id'], 'marks_id' => $g['marks_id'],
                'previous_entry_id' => $prior !== null ? (int) $prior['id'] : null, 'kept_previous' => 0, 'attempt' => $prior !== null ? (int) $prior['attempt'] + 1 : 1,
                'credits' => $calc::fromTenths($g['input']['credits']), 'is_credit_bearing' => $g['input']['credit_bearing'] ? 1 : 0,
                'internal_marks' => $g['input']['internal_exempt'] || $g['input']['internal_max'] === 0 ? null : self::dec($g['input']['internal']),
                'internal_max' => $calc::fromH($g['input']['internal_exempt'] ? 0 : $g['input']['internal_max']),
                'external_marks' => self::dec($g['input']['external']), 'external_max' => $calc::fromH($g['input']['external_max']), 'grace' => $calc::fromH($g['input']['grace']),
                'total' => self::dec($c['total']), 'max_total' => $calc::fromH($c['max_total']), 'percentage' => self::dec($c['pct'] === null ? null : min($c['pct'], 10000)),
                'grade' => $c['grade'], 'grade_point' => $calc::fromH($c['grade_point']), 'credit_points' => $calc::fromThousandths($c['credit_points']), 'passed' => $c['passed'] ? 1 : 0,
            ];
            if ($g['improvement'] && $prior !== null && !$calc::better(['passed' => $c['passed'], 'grade_point' => $c['grade_point'], 'pct' => $c['pct']],
                ['passed' => (int) $prior['passed'] === 1, 'grade_point' => $calc::h($prior['grade_point']), 'pct' => $prior['percentage'] === null ? null : $calc::h($prior['percentage'])])) {
                $row = array_merge(array_intersect_key($prior, array_flip($columns)), ['course_registration_id' => $g['course_registration_id'], 'form_course_id' => $g['form_course_id'],
                    'marks_id' => $g['marks_id'], 'previous_entry_id' => (int) $prior['id'], 'kept_previous' => 1, 'attempt' => (int) $prior['attempt'] + 1]);
            }
            if ($e === null || self::signature($row) !== self::signature(array_intersect_key($e, array_flip($columns)))) {
                $changed = true;
            }
            $entries[$g['course_id']] = $row;
        }
        if (!$changed) {
            return null;
        }
        $credits = 0;
        $earned = 0;
        $points = 0;
        $backlogs = 0;
        $withheld = false;
        $exam = 0;
        $absent = 0;
        $anyPassed = false;
        $grace = 0;
        $firstAttempt = true;
        foreach ($entries as $r) {
            $passed = (int) $r['passed'] === 1;
            $withheld = $withheld || $r['grade'] === 'WH';
            if ($r['form_course_id'] !== null) {
                $exam++;
                $absent += $r['grade'] === 'AB' ? 1 : 0;
            }
            $passed ? $anyPassed = true : $backlogs++;
            if ((int) $r['is_credit_bearing'] === 1) {
                $credits += $calc::tenths($r['credits']);
                $points += self::th($r['credit_points']);
                $earned += $passed ? $calc::tenths($r['credits']) : 0;
            }
            $grace += $calc::h($r['grace']);
            if ((int) $r['attempt'] !== 1 && (int) $r['kept_previous'] !== 1) {
                $firstAttempt = false;
            }
        }
        $sgpa = $withheld ? null : $calc::gpa($points, $credits);
        $result = $withheld ? 'withheld' : ($exam > 0 && $absent === $exam && !$anyPassed ? 'absent' : $calc::semesterResult($backlogs, $sgpa, $reg));

        return [
            'form_id' => (int) $f['id'], 'seat_no' => $f['seat_no'], 'enrolment_no' => $f['enrolment_no'], 'name' => trim($f['firstname'] . ' ' . $f['lastname']),
            'header' => [
                'form_id' => (int) $f['id'], 'student_academic_id' => (int) $f['student_academic_id'], 'semester_no' => $sem,
                'semester_registration_id' => $base !== null ? $base['semester_registration_id'] : ($sem === (int) $f['semester_no'] ? $f['semester_registration_id'] : null),
                'regulation_id' => (int) $f['regulation_id'], 'base_result_id' => $base !== null ? (int) $base['id'] : null,
                'credits_registered' => $calc::fromTenths($credits), 'credits_earned' => $calc::fromTenths($earned), 'credit_points' => $calc::fromThousandths($points),
                'sgpa' => self::dec($sgpa), 'cgpa' => null, 'percentage' => null, 'result' => $result, 'promoted' => in_array($result, ['pass', 'atkt'], true) ? 1 : 0,
                'backlogs' => $backlogs, 'grace_used' => $calc::fromH($grace), 'division_id' => null, 'warnings' => null,
            ],
            'entries' => array_values($entries),
            'standing' => ['cleared' => $backlogs === 0 && !$withheld ? 1 : 0, 'first_attempt' => $backlogs === 0 && !$withheld && $firstAttempt ? 1 : 0],
        ];
    }

    private static function signature(array $row): string
    {
        ksort($row);

        return json_encode(array_map(static fn ($v) => $v === null ? null : (string) $v, $row));
    }

    /** CGPA, percentage and division of the student's new versions. */
    private function cumulative(array $f, array &$made, array $standing, array $bundle): void
    {
        $calc = UniversityResultCalculator::class;
        $sems = [];
        foreach ($standing as $sem => $s) {
            $sems[(int) $sem] = ['withheld' => $s['result'] === 'withheld', 'cr' => $calc::tenths($s['credits_registered']), 'cp' => self::th($s['credit_points']),
                'cleared' => (int) $s['cleared'] === 1, 'first' => (int) $s['first_attempt'] === 1];
        }
        foreach ($made as $sem => $v) {
            $h = $v['header'];
            $sems[$sem] = ['withheld' => $h['result'] === 'withheld', 'cr' => $calc::tenths($h['credits_registered']), 'cp' => self::th($h['credit_points']),
                'cleared' => $v['standing']['cleared'] === 1, 'first' => $v['standing']['first_attempt'] === 1];
        }
        $cr = 0;
        $cp = 0;
        foreach ($sems as $s) {
            if (!$s['withheld']) {
                $cr += $s['cr'];
                $cp += $s['cp'];
            }
        }
        $cgpa = $calc::gpa($cp, $cr);
        $allCleared = (int) $f['duration_semesters'] > 0;
        $first = true;
        for ($s = max(1, (int) ($f['entry_semester_no'] ?? 1)); $s <= (int) $f['duration_semesters']; $s++) {
            if (!isset($sems[$s]) || !$sems[$s]['cleared']) {
                $allCleared = false;
                break;
            }
            $first = $first && $sems[$s]['first'];
        }
        $last = max(array_keys($made));
        foreach ($made as $sem => &$v) {
            if ($v['header']['result'] === 'withheld') {
                continue;
            }
            $v['header']['cgpa'] = self::dec($cgpa);
            $v['header']['percentage'] = self::dec($calc::percentage($cgpa, $bundle['regulation']['cgpa_percent_factor']));
            if ($allCleared && $cgpa !== null && $sem === $last) {
                $division = $calc::division($bundle['divisions'], $cgpa, $first);
                $v['header']['division_id'] = $division !== null ? (int) $division['id'] : null;
            }
        }
        unset($v);
    }

    /** Inserts the versions as drafts of the batch; returns their ids. */
    public function saveDrafts(int $branchId, int $batchId, array $versions, string $reason, ?string $note, ?int $actorId, array $warnings = []): array
    {
        $ids = [];
        $text = $warnings === [] ? null : mb_substr(implode(' ', $warnings), 0, 500);
        foreach ($versions as $v) {
            $id = $this->model->writeRow('univexam_results', $v['header'] + ['fk_branchID' => $branchId, 'batch_id' => $batchId, 'status' => 'draft',
                'reason' => $reason, 'reason_note' => $note, 'created_by' => $actorId] + ($text !== null ? ['warnings' => $text] : []));
            $this->model->insertEntries(array_map(static fn ($e) => $e + ['result_id' => $id], $v['entries']));
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * Publishes drafts: each must still be based on the current version
     * (RESULTS_STALE otherwise); the current version and its valid grade card
     * are superseded and the standing row follows. Call inside a transaction.
     */
    public function publish(array $drafts): void
    {
        $now = ($this->now)();
        $entries = $this->model->entries(array_map(static fn ($d) => (int) $d['id'], $drafts));
        foreach ($drafts as $d) {
            $academicId = (int) $d['student_academic_id'];
            $sem = (int) $d['semester_no'];
            $current = $this->model->lockCurrent($academicId, $sem);
            if ($current !== ($d['base_result_id'] === null ? null : (int) $d['base_result_id'])) {
                throw UniversityException::conflict('Semester ' . $sem . ' of a student got a newer result after this batch was processed. Process the batch again.', 'RESULTS_STALE');
            }
            $version = $this->model->maxVersion($academicId, $sem) + 1;
            if ($current !== null) {
                $this->model->updateRow('univexam_results', $current, ['status' => 'superseded', 'superseded_by' => (int) $d['id'], 'superseded_at' => $now]);
                $this->model->supersedeCards($current, $now);
            }
            $this->model->updateRow('univexam_results', (int) $d['id'], ['status' => 'published', 'version' => $version, 'published_at' => $now]);
            $list = $entries[(int) $d['id']] ?? [];
            $cleared = $d['result'] !== 'withheld' && (int) $d['backlogs'] === 0;
            $first = $cleared && array_filter($list, static fn ($e) => (int) $e['attempt'] !== 1 && (int) $e['kept_previous'] !== 1) === [];
            $this->model->saveStanding(['student_academic_id' => $academicId, 'semester_no' => $sem, 'result_id' => (int) $d['id'], 'result' => $d['result'], 'sgpa' => $d['sgpa'],
                'credits_registered' => $d['credits_registered'], 'credits_earned' => $d['credits_earned'], 'credit_points' => $d['credit_points'],
                'cleared' => $cleared ? 1 : 0, 'first_attempt' => $first ? 1 : 0]);
            // U6-Q8: a newer result after the award flags it for a recheck.
            UniversityAwardService::flagResultChange($this->model->db, $academicId, $now);
        }
    }

    /**
     * Re-grades one form of a published batch after a release, revision or
     * recheck and publishes the versions that changed. Call inside a
     * transaction. Returns the new version ids.
     */
    public function reprocessForm(array $actor, array $form, string $reason, ?string $note): array
    {
        $batch = $this->model->formBatch((int) $form['id']);
        if ($batch === null || $batch['status'] !== 'published') {
            throw UniversityException::conflict('The results of this form are not published.', 'NOT_PUBLISHED');
        }
        $session = $this->model->findSession($actor['branch_id'], (int) $batch['session_id']);
        $build = $this->build($session, (int) $batch['programme_id'], (int) $batch['semester_no'], [(int) $form['id']], 'reprocess');
        if ($build['issues'] !== []) {
            throw new UniversityException(409, 'The result cannot be graded: ' . implode(' ', array_slice($build['issues'], 0, 5)), 'RESULTS_BLOCKED', ['issues' => $build['issues']]);
        }
        if ($build['versions'] === []) {
            return [];
        }
        $ids = $this->saveDrafts($actor['branch_id'], (int) $batch['id'], $build['versions'], $reason, $note, $actor['id']);
        $this->publish(array_values(array_filter($this->model->drafts((int) $batch['id'], [(int) $form['id']]), static fn ($d) => in_array((int) $d['id'], $ids, true))));

        return $ids;
    }
}
