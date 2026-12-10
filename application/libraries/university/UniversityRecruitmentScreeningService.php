<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityRecruitmentSupport.php';

/**
 * U11b scrutiny, screening and shortlisting (U11b-Q7, Q8), after a line's
 * closing time:
 *   check (automatic eligibility per condition) -> decide each application
 *   (eligible / not eligible with a reason) -> publish the provisional list
 *   (objection window) -> decide objections -> final list -> screening scores
 *   (automatic items, committee items) -> shortlist (all, cut-off or ratio
 *   per category seat, ties included) -> call letters.
 * HR does the steps; committee members of the line see its applications and
 * enter committee screening points.
 */
class UniversityRecruitmentScreeningService
{
    use UniversityFacultySupport;
    use UniversityRecruitmentSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $sms;
    private $today;
    private $now;

    /** @param callable|null $sms fn(string $mobile, string $template, array $vars, int $branchId): bool */
    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $sms = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->sms = $sms;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityRecruitment';
    }

    /** Filters: line_id, advert_id, status, category_id. HR: all; committee members and unit scope: their lines. Drafts are never shown. */
    public function applications(array $actor, array $filters = []): array
    {
        $this->assertRecReady($actor);
        $f = ['statuses' => ['submitted', 'eligible', 'not_eligible', 'shortlisted', 'not_shortlisted', 'selected', 'waitlisted', 'not_selected', 'withdrawn', 'cancelled']];
        foreach (['line_id', 'advert_id', 'category_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, $f['statuses'], true)) {
            $f['status'] = $filters['status'];
        }
        if (!$this->isHr($actor)) {
            $units = $this->scopeUnits($actor);
            $lines = $this->model->memberLineIds((int) $actor['id']);
            foreach ($this->model->rowsIn(UniversityRecruitmentModel::LINES, 'org_unit_id', $units) as $l) {
                $lines[] = (int) $l['id'];
            }
            $f['line_ids'] = array_values(array_unique($lines));
        }

        return array_map([$this, 'presentRow'], $this->model->applications($actor['branch_id'], $f));
    }

    /** One application with its snapshot, checks, objection, screening points, interview marks and payments. */
    public function application(array $actor, int $id): array
    {
        $this->assertRecReady($actor);
        $a = $this->requireApplication($actor, $id);
        $scores = $this->model->scoresOf([$id])[$id] ?? [];

        return $this->presentRow($a) + ['snapshot' => json_decode((string) $a['snapshot'], true),
            'checks' => array_map(static fn ($c) => ['criterion_no' => (int) $c['criterion_no'], 'label' => $c['label'], 'result' => $c['result'], 'detail' => $c['detail']],
                $this->model->rows(UniversityRecruitmentModel::CHECKS, ['application_id' => $id], 'criterion_no ASC')),
            'objection' => ($o = $this->model->row(UniversityRecruitmentModel::OBJECTIONS, ['application_id' => $id])) === null ? null : ['id' => (int) $o['id'], 'text' => $o['text'],
                'status' => $o['status'], 'decision_remarks' => $o['decision_remarks'], 'decided_at' => $o['decided_at'], 'created_at' => $o['created_at']],
            'screening' => array_values(array_map(static fn ($s) => ['item_code' => $s['item_code'], 'points' => $s['points'], 'source' => $s['source']], $scores)),
            'interview_marks' => array_map(static fn ($m) => ['member_id' => $m['member_id'] === null ? null : (int) $m['member_id'], 'marks' => $m['marks'], 'remarks' => $m['remarks']],
                $this->model->interviewMarks([$id])[$id] ?? []),
            'payments' => array_map([UniversityRecruitmentPaymentService::class, 'presentPayment'], $this->model->rows(UniversityRecruitmentModel::PAYMENTS, ['application_id' => $id]))];
    }

    /** Downloads a document of a submitted application's snapshot (HR and the line's committee). */
    public function documentOf(array $actor, int $applicationId, int $documentId, string $fileRoot): array
    {
        $a = $this->requireApplication($actor, $applicationId);
        $snapshot = json_decode((string) $a['snapshot'], true) ?: [];
        if (!in_array($documentId, array_map('intval', array_column($snapshot['documents'] ?? [], 'id')), true)) {
            throw UniversityException::notFound('Document not found.');
        }
        $d = $this->model->row(UniversityRecruitmentModel::CAND_DOCUMENTS, ['id' => $documentId, 'candidate_id' => (int) $a['candidate_id']]);
        $full = rtrim($fileRoot, '/\\') . '/' . ($d['stored_path'] ?? '');
        if ($d === null || str_contains((string) $d['stored_path'], '..') || !is_file($full)) {
            throw UniversityException::notFound('The file is missing from storage.');
        }
        $content = (string) file_get_contents($full);
        if (!hash_equals((string) $d['sha256'], hash('sha256', $content))) {
            throw UniversityException::conflict('The stored file does not match its checksum.', 'FILE_CHANGED');
        }

        return ['content' => $content, 'name' => $d['file_name'], 'mime' => $d['mime']];
    }

    // ---------------------------------------------------------------- scrutiny

    /** HR, after the closing time: runs the automatic checks on every submitted application of the line (again whenever asked). */
    public function runChecks(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $line = $this->requireLine($actor, $lineId);
        $this->assertClosed($line);
        if ($line['stage'] !== 'open') {
            throw UniversityException::conflict('Checks run before the provisional list is published.', 'INVALID_STAGE');
        }
        $criteria = json_decode((string) $line['criteria_snapshot'], true) ?: [];
        $cats = $this->categoryMap($b);
        $pwd = $this->pwdCategory($b);
        $asOn = substr((string) $line['advert']['closes_at'], 0, 10);
        $counts = ['met' => 0, 'not_met' => 0, 'check' => 0];
        $this->model->transaction(function () use ($b, $lineId, $criteria, $cats, $pwd, $asOn, &$counts) {
            $this->model->lockRecSettings($b);
            foreach ($this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => $lineId]) as $a) {
                if (!in_array($a['status'], ['submitted', 'eligible', 'not_eligible'], true)) {
                    continue;
                }
                $snapshot = json_decode((string) $a['snapshot'], true) ?: [];
                $checks = $this->eligibilityChecks($criteria, $snapshot, $cats[(int) $a['category_id']], $pwd, (int) $a['is_pwd'] === 1, $asOn);
                $this->model->delete(UniversityRecruitmentModel::CHECKS, ['application_id' => (int) $a['id']]);
                $overall = 'met';
                foreach ($checks as $c) {
                    $this->model->insert(UniversityRecruitmentModel::CHECKS, $c + ['application_id' => (int) $a['id'], 'checked_at' => ($this->now)()]);
                    $overall = $c['result'] === 'not_met' ? 'not_met' : ($overall === 'met' && $c['result'] === 'check' ? 'check' : $overall);
                }
                $counts[$overall]++;
            }
        });
        $this->log($actor, 'UPDATE', $lineId, [], $counts, 'Eligibility checks run');

        return ['line_id' => $lineId, 'all_met' => $counts['met'], 'some_not_met' => $counts['not_met'], 'to_check' => $counts['check']];
    }

    /**
     * HR: {decisions: [{application_id, eligible: bool, reason?}]} or {from_checks: true} (all met -> eligible; any not met -> not eligible with the
     * conditions as reason; applications needing a hand check are left). Before the provisional list, or for an accepted objection.
     */
    public function decide(array $actor, int $lineId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $line = $this->requireLine($actor, $lineId);
        $this->assertClosed($line);
        if ($line['stage'] !== 'open') {
            throw UniversityException::conflict('Eligibility is decided before the provisional list (afterwards only through objections).', 'INVALID_STAGE');
        }
        $errors = [];
        $decisions = [];
        if (self::flag($input['from_checks'] ?? 0) === 1) {
            foreach ($this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => $lineId, 'status' => 'submitted']) as $a) {
                $checks = $this->model->rows(UniversityRecruitmentModel::CHECKS, ['application_id' => (int) $a['id']], 'criterion_no ASC');
                if ($checks === [] && json_decode((string) $line['criteria_snapshot'], true) !== []) {
                    continue;
                }
                $failed = array_values(array_filter($checks, static fn ($c) => $c['result'] === 'not_met'));
                if ($failed !== []) {
                    $decisions[(int) $a['id']] = [false, 'Does not meet: ' . implode('; ', array_column($failed, 'label'))];
                } elseif (count(array_filter($checks, static fn ($c) => $c['result'] === 'check')) === 0) {
                    $decisions[(int) $a['id']] = [true, null];
                }
            }
        } else {
            foreach (is_array($input['decisions'] ?? null) ? array_values($input['decisions']) : [] as $i => $d) {
                $id = self::id(is_array($d) ? ($d['application_id'] ?? null) : null);
                if ($id === null) {
                    $errors["decisions.$i.application_id"] = 'Application id is required.';
                    continue;
                }
                $eligible = in_array($d['eligible'] ?? null, [true, 1, '1', 'true'], true);
                $reason = $this->text($d['reason'] ?? null, 1000, "decisions.$i.reason", $errors, !$eligible, 'Reason');
                $decisions[$id] = [$eligible, $reason];
            }
            if ($decisions === [] && $errors === []) {
                $errors['decisions'] = 'Send decisions, or from_checks: true.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $done = $this->model->transaction(function () use ($actor, $b, $lineId, $decisions) {
            $this->model->lockRecSettings($b);
            $n = 0;
            foreach ($decisions as $id => [$eligible, $reason]) {
                $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id, 'line_id' => $lineId], true);
                if ($a === null || !in_array($a['status'], ['submitted', 'eligible', 'not_eligible'], true)) {
                    throw UniversityException::validation(['decisions' => 'Application ' . $id . ' is not a submitted application of this line.']);
                }
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id], ['status' => $eligible ? 'eligible' : 'not_eligible', 'eligibility_reason' => $eligible ? null : $reason,
                    'eligibility_by' => (int) $actor['id'], 'eligibility_at' => ($this->now)()]);
                $n++;
            }

            return $n;
        });
        $this->log($actor, 'UPDATE', $lineId, [], ['decided' => $done], 'Eligibility decided');

        return $this->lineSummary($actor, $lineId);
    }

    /** HR: every submitted application decided -> the provisional list is shown to candidates; objections until today + objection_days. */
    public function publishProvisional(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $line = $this->requireLine($actor, $lineId);
        $this->assertClosed($line);
        $this->model->transaction(function () use ($b, $lineId) {
            $s = $this->model->lockRecSettings($b);
            $l = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $lineId], true);
            if ($l['stage'] !== 'open') {
                throw UniversityException::conflict('The provisional list is published already.', 'INVALID_STAGE');
            }
            $open = $this->model->count(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => $lineId, 'status' => 'submitted']);
            if ($open > 0) {
                throw UniversityException::conflict($open . ' application(s) are not decided yet.', 'UNDECIDED');
            }
            $this->model->update(UniversityRecruitmentModel::LINES, ['id' => $lineId], ['stage' => 'provisional', 'provisional_at' => ($this->now)(),
                'objections_until' => self::addDays(($this->today)(), (int) $s['objection_days'])]);
        });
        $this->log($actor, 'UPDATE', $lineId, ['stage' => 'open'], ['stage' => 'provisional'], 'Provisional eligibility list published');
        $this->notifyLine($b, $lineId, ['eligible', 'not_eligible'], 'Provisional eligibility list published; objections until ' . $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $lineId])['objections_until']);

        return $this->lineSummary($actor, $lineId);
    }

    /** HR: {accept: bool, remarks} An accepted objection reverses the eligibility decision. */
    public function decideObjection(array $actor, int $objectionId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $accept = in_array($input['accept'] ?? null, [true, 1, '1', 'true'], true);
        $remarks = $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, true, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $o = $this->model->row(UniversityRecruitmentModel::OBJECTIONS, ['id' => $objectionId]);
        $a = $o === null ? null : $this->requireApplication($actor, (int) $o['application_id']);
        if ($a === null) {
            throw UniversityException::notFound('Objection not found.');
        }
        $this->model->transaction(function () use ($actor, $b, $objectionId, $accept, $remarks) {
            $this->model->lockRecSettings($b);
            $o = $this->model->row(UniversityRecruitmentModel::OBJECTIONS, ['id' => $objectionId], true);
            if ($o['status'] !== 'open') {
                throw UniversityException::conflict('This objection is decided already.', 'INVALID_STATUS');
            }
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $o['application_id']], true);
            $l = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => (int) $a['line_id']]);
            if ($l['stage'] !== 'provisional') {
                throw UniversityException::conflict('The final list is fixed already.', 'INVALID_STAGE');
            }
            $this->model->update(UniversityRecruitmentModel::OBJECTIONS, ['id' => $objectionId], ['status' => $accept ? 'accepted' : 'rejected', 'decision_remarks' => $remarks,
                'decided_by' => (int) $actor['id'], 'decided_at' => ($this->now)()]);
            if ($accept) {
                $eligible = $a['status'] !== 'eligible';
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $a['id']], ['status' => $eligible ? 'eligible' : 'not_eligible',
                    'eligibility_reason' => $eligible ? null : 'On objection: ' . $remarks, 'eligibility_by' => (int) $actor['id'], 'eligibility_at' => ($this->now)()]);
            }
        });
        $this->log($actor, 'UPDATE', $objectionId, ['status' => 'open'], ['status' => $accept ? 'accepted' : 'rejected'], 'Objection decided');

        return $this->application($actor, (int) $a['id']);
    }

    /** HR: after the objection window, with every objection decided -> final list. */
    public function finalizeList(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $this->requireLine($actor, $lineId);
        $this->model->transaction(function () use ($b, $lineId) {
            $this->model->lockRecSettings($b);
            $l = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $lineId], true);
            if ($l['stage'] !== 'provisional') {
                throw UniversityException::conflict('Publish the provisional list first.', 'INVALID_STAGE');
            }
            if (($this->today)() <= $l['objections_until']) {
                throw UniversityException::conflict('Objections are open until ' . $l['objections_until'] . '.', 'OBJECTIONS_OPEN');
            }
            $open = $this->model->openObjections($lineId);
            if ($open > 0) {
                throw UniversityException::conflict($open . ' objection(s) are not decided yet.', 'OBJECTIONS_UNDECIDED');
            }
            $this->model->update(UniversityRecruitmentModel::LINES, ['id' => $lineId], ['stage' => 'final', 'final_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $lineId, ['stage' => 'provisional'], ['stage' => 'final'], 'Final eligibility list fixed');

        return $this->lineSummary($actor, $lineId);
    }

    // --------------------------------------------------------------- screening

    /** HR: computes the automatic items of the line's screening scheme for every eligible application (final list). */
    public function autoScore(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $line = $this->requireLine($actor, $lineId);
        if ($line['stage'] !== 'final') {
            throw UniversityException::conflict('Screening scores are computed on the final list.', 'INVALID_STAGE');
        }
        $items = json_decode((string) $line['scheme_snapshot'], true) ?: [];
        if ($items === []) {
            throw UniversityException::conflict('This line has no screening scheme.', 'NO_SCHEME');
        }
        $asOn = substr((string) $line['advert']['closes_at'], 0, 10);
        $n = $this->model->transaction(function () use ($b, $lineId, $items, $asOn) {
            $this->model->lockRecSettings($b);
            $n = 0;
            foreach ($this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => $lineId, 'status' => 'eligible']) as $a) {
                $snapshot = json_decode((string) $a['snapshot'], true) ?: [];
                foreach ($items as $it) {
                    $points = $this->autoItemPoints($it, $snapshot, $asOn);
                    if ($points !== null) {
                        $this->model->delete(UniversityRecruitmentModel::SCREENING_SCORES, ['application_id' => (int) $a['id'], 'item_code' => $it['code']]);
                        $this->model->insert(UniversityRecruitmentModel::SCREENING_SCORES, ['application_id' => (int) $a['id'], 'item_code' => $it['code'], 'points' => self::hundredths($points),
                            'source' => 'auto', 'entered_at' => ($this->now)()]);
                    }
                }
                $this->refreshScreening((int) $a['id'], $items);
                $n++;
            }

            return $n;
        });
        $this->log($actor, 'UPDATE', $lineId, [], ['scored' => $n], 'Screening scores computed');

        return $this->lineSummary($actor, $lineId);
    }

    /** HR or a member of the line's committee: {scores: {item_code: points}} for the manual items (and to correct an automatic one, HR only). */
    public function enterScores(array $actor, int $applicationId, array $input): array
    {
        $this->assertRecReady($actor);
        $a = $this->requireApplication($actor, $applicationId);
        $line = $this->requireLine($actor, (int) $a['line_id']);
        $hr = $this->isHr($actor);
        if (!$hr && !in_array((int) $line['id'], $this->model->memberLineIds((int) $actor['id']), true)) {
            throw new UniversityException(403, 'Only HR or a member of this selection committee can enter screening points.', 'FORBIDDEN');
        }
        if ($line['stage'] !== 'final' || $a['status'] !== 'eligible') {
            throw UniversityException::conflict('Screening points are entered for eligible applications on the final list, before shortlisting.', 'INVALID_STAGE');
        }
        $items = [];
        foreach (json_decode((string) $line['scheme_snapshot'], true) ?: [] as $it) {
            $items[$it['code']] = $it;
        }
        $errors = [];
        $rows = [];
        foreach (is_array($input['scores'] ?? null) ? $input['scores'] : [] as $code => $value) {
            if (!isset($items[$code])) {
                $errors["scores.$code"] = 'Not an item of this line\'s scheme.';
                continue;
            }
            if ($items[$code]['source'] !== 'manual' && !$hr) {
                $errors["scores.$code"] = 'Automatic items are corrected by HR.';
                continue;
            }
            $points = $this->decimal($value, 2, (string) $items[$code]['max_points'], "scores.$code", $errors, true, $items[$code]['label']);
            if ($points !== null) {
                $rows[$code] = $points;
            }
        }
        if ($rows === [] && $errors === []) {
            $errors['scores'] = 'Send the points by item code.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $applicationId, $rows, $items) {
            $this->model->lockRecSettings($actor['branch_id']);
            foreach ($rows as $code => $points) {
                $this->model->delete(UniversityRecruitmentModel::SCREENING_SCORES, ['application_id' => $applicationId, 'item_code' => $code]);
                $this->model->insert(UniversityRecruitmentModel::SCREENING_SCORES, ['application_id' => $applicationId, 'item_code' => $code, 'points' => $points, 'source' => 'committee',
                    'entered_by' => (int) $actor['id'], 'entered_at' => ($this->now)()]);
            }
            $this->refreshScreening($applicationId, array_values($items));
        });
        $this->log($actor, 'UPDATE', $applicationId, [], ['scores' => $rows], 'Screening points entered');

        return $this->application($actor, $applicationId);
    }

    /**
     * HR: shortlists the line by its rule (U11b-Q8): all eligible; cut-off on the screening score; or ratio x seats per category
     * (open seats from every category, reserved seats from that category), everyone tied at the last score included.
     */
    public function shortlist(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $line = $this->requireLine($actor, $lineId);
        if ($line['stage'] !== 'final') {
            throw UniversityException::conflict('Shortlisting is done on the final list.', 'INVALID_STAGE');
        }
        $items = json_decode((string) $line['scheme_snapshot'], true) ?: [];
        $apps = $this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => $lineId, 'status' => 'eligible']);
        if ($line['shortlist_rule'] !== 'all' && $items !== []) {
            foreach ($apps as $a) {
                if ($a['screening_score'] === null || $this->missingItems((int) $a['id'], $items) !== []) {
                    throw UniversityException::conflict('Application ' . $a['application_no'] . ' has screening items without points: ' . implode(', ', $this->missingItems((int) $a['id'], $items)) . '.', 'SCORES_MISSING');
                }
            }
        }
        $score = static fn ($a) => $a['screening_score'] === null ? 0 : self::scaled((string) $a['screening_score'], 2);
        usort($apps, static fn ($x, $y) => [$score($y), (int) $x['id']] <=> [$score($x), (int) $y['id']]);
        $chosen = [];
        if ($line['shortlist_rule'] === 'all') {
            $chosen = array_fill_keys(array_map(static fn ($a) => (int) $a['id'], $apps), true);
        } elseif ($line['shortlist_rule'] === 'cutoff') {
            $cut = self::scaled((string) $line['shortlist_value'], 2);
            foreach ($apps as $a) {
                if ($score($a) >= $cut) {
                    $chosen[(int) $a['id']] = true;
                }
            }
        } else {
            $ratio = self::scaled((string) $line['shortlist_value'], 2);
            foreach ($this->model->seats([$lineId]) as $s) {
                $pool = (int) $s['is_unreserved'] === 1 ? $apps : array_values(array_filter($apps, static fn ($a) => (int) $a['category_id'] === (int) $s['category_id']));
                $take = intdiv((int) $s['seats'] * $ratio + 99, 100);
                $last = null;
                foreach ($pool as $i => $a) {
                    if ($i >= $take && ($last === null || $score($a) !== $last)) {
                        break;
                    }
                    $chosen[(int) $a['id']] = true;
                    $last = $score($a);
                }
            }
        }
        $this->model->transaction(function () use ($actor, $b, $lineId, $apps, $chosen) {
            $this->model->lockRecSettings($b);
            $l = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $lineId], true);
            if ($l['stage'] !== 'final') {
                throw UniversityException::conflict('The line is shortlisted already.', 'INVALID_STAGE');
            }
            foreach ($apps as $a) {
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $a['id']], ['status' => isset($chosen[(int) $a['id']]) ? 'shortlisted' : 'not_shortlisted']);
            }
            $this->model->update(UniversityRecruitmentModel::LINES, ['id' => $lineId], ['stage' => 'shortlisted', 'shortlisted_at' => ($this->now)(), 'shortlisted_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'UPDATE', $lineId, ['stage' => 'final'], ['stage' => 'shortlisted', 'shortlisted' => count($chosen), 'eligible' => count($apps)], 'Line shortlisted');

        return $this->lineSummary($actor, $lineId);
    }

    /**
     * HR: {schedule: [{application_id, interview_at, venue}]} or {start_at, minutes_each, venue} (in merit order) -> call letters in the portal and an SMS.
     */
    public function callLetters(array $actor, int $lineId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $line = $this->requireLine($actor, $lineId);
        if ($line['stage'] !== 'shortlisted') {
            throw UniversityException::conflict('Call letters go to the shortlisted candidates.', 'INVALID_STAGE');
        }
        $apps = $this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => $lineId, 'status' => 'shortlisted'], 'screening_score DESC, id ASC');
        $errors = [];
        $plan = [];
        if (is_array($input['schedule'] ?? null)) {
            $ids = array_map(static fn ($a) => (int) $a['id'], $apps);
            foreach (array_values($input['schedule']) as $i => $s) {
                $id = self::id(is_array($s) ? ($s['application_id'] ?? null) : null);
                if ($id === null || !in_array($id, $ids, true)) {
                    $errors["schedule.$i.application_id"] = 'Choose a shortlisted application of this line.';
                    continue;
                }
                $plan[$id] = [$this->dateTimeIn($s['interview_at'] ?? null, "schedule.$i.interview_at", $errors), $this->text($s['venue'] ?? null, 255, "schedule.$i.venue", $errors, true, 'Venue')];
            }
        } else {
            $start = $this->dateTimeIn($input['start_at'] ?? null, 'start_at', $errors);
            $each = $this->intIn($input['minutes_each'] ?? null, 5, 240, 'minutes_each', $errors, 'Minutes each', 30);
            $venue = $this->text($input['venue'] ?? null, 255, 'venue', $errors, true, 'Venue');
            if ($start !== null && $each !== null) {
                foreach ($apps as $i => $a) {
                    $plan[(int) $a['id']] = [date('Y-m-d H:i:s', strtotime($start) + $i * $each * 60), $venue];
                }
            }
        }
        foreach ($plan as $id => [$at]) {
            if ($at !== null && $at <= ($this->now)()) {
                $errors['schedule'] = 'Interviews are scheduled in the future.';
            }
        }
        if ($plan === [] && $errors === []) {
            $errors['schedule'] = 'Nobody to call.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($b, $plan) {
            $this->model->lockRecSettings($b);
            foreach ($plan as $id => [$at, $venue]) {
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id], ['interview_at' => $at, 'interview_venue' => $venue, 'call_letter_at' => ($this->now)()]);
            }
        });
        $this->log($actor, 'UPDATE', $lineId, [], ['called' => count($plan)], 'Interview call letters issued');
        foreach ($plan as $id => [$at, $venue]) {
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id]);
            $c = $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['id' => (int) $a['candidate_id']]);
            $this->sendSms($b, (string) $c['mobile'], 'Interview for ' . $a['application_no'] . ' on ' . substr((string) $at, 0, 16) . ' at ' . $venue . '. Download the call letter from the portal.');
        }

        return $this->lineSummary($actor, $lineId);
    }

    /** Counts of a line by status, with its stage and dates. */
    public function lineSummary(array $actor, int $lineId): array
    {
        $line = $this->requireLine($actor, $lineId);
        $counts = [];
        foreach ($this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => $lineId]) as $a) {
            $counts[$a['status']] = ($counts[$a['status']] ?? 0) + 1;
        }
        $objections = $this->model->openObjections($lineId);

        return ['line_id' => $lineId, 'advert_id' => (int) $line['advert_id'], 'stage' => $line['stage'], 'closes_at' => $line['advert']['closes_at'], 'objections_until' => $line['objections_until'],
            'open_objections' => $objections, 'by_status' => $counts];
    }

    // ----------------------------------------------------------------- helpers

    /** Total screening points (hundredths) of an application from the line's items; stored on the application. */
    private function refreshScreening(int $applicationId, array $items): void
    {
        $scores = $this->model->scoresOf([$applicationId])[$applicationId] ?? [];
        $total = 0;
        foreach ($items as $it) {
            if (isset($scores[$it['code']])) {
                $total += min(self::scaled((string) $scores[$it['code']]['points'], 2), self::scaled((string) $it['max_points'], 2));
            }
        }
        $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => $applicationId], ['screening_score' => self::hundredths($total)]);
    }

    private function missingItems(int $applicationId, array $items): array
    {
        $scores = $this->model->scoresOf([$applicationId])[$applicationId] ?? [];

        return array_values(array_map(static fn ($it) => $it['code'], array_filter($items, static fn ($it) => !isset($scores[$it['code']]))));
    }

    private function assertClosed(array $line): void
    {
        if ($line['advert']['status'] !== 'published' && $line['advert']['status'] !== 'closed') {
            throw UniversityException::conflict('The advertisement is not published.', 'INVALID_STATUS');
        }
        if ($line['advert']['closes_at'] > ($this->now)()) {
            throw UniversityException::conflict('Applications are open until ' . $line['advert']['closes_at'] . '.', 'STILL_OPEN');
        }
        if ($line['stage'] === 'cancelled') {
            throw UniversityException::conflict('This line is cancelled.', 'INVALID_STAGE');
        }
    }

    private function requireApplication(array $actor, int $id): array
    {
        $a = $this->model->applications($actor['branch_id'], ['statuses' => ['submitted', 'eligible', 'not_eligible', 'shortlisted', 'not_shortlisted', 'selected', 'waitlisted', 'not_selected',
            'withdrawn', 'cancelled']]);
        foreach ($a as $row) {
            if ((int) $row['id'] === $id) {
                $this->requireLine($actor, (int) $row['line_id']);

                return $row;
            }
        }
        throw UniversityException::notFound('Application not found.');
    }

    private function dateTimeIn($value, string $field, array &$errors): ?string
    {
        $text = is_string($value) ? trim($value) : '';
        foreach (['!Y-m-d H:i:s', '!Y-m-d H:i'] as $format) {
            $d = DateTime::createFromFormat($format, $text);
            if ($d && $d->format(substr($format, 1)) === $text) {
                return $d->format('Y-m-d H:i:s');
            }
        }
        $errors[$field] = 'A date and time (YYYY-MM-DD HH:MM).';

        return null;
    }

    private function notifyLine(int $branchId, int $lineId, array $statuses, string $text): void
    {
        foreach ($this->model->applications($branchId, ['line_id' => $lineId, 'statuses' => $statuses]) as $a) {
            $this->sendSms($branchId, (string) $a['mobile'], $a['application_no'] . ': ' . $text . '. See the recruitment portal.');
        }
    }

    private function sendSms(int $branchId, string $mobile, string $text): void
    {
        if ($this->sms === null) {
            return;
        }
        try {
            ($this->sms)($mobile, 'Recruitment Status', ['status' => $text, '$status' => $text], $branchId);
        } catch (Throwable $e) {
            log_message('error', 'Recruitment SMS: ' . $e->getMessage());
        }
    }

    private function presentRow(array $a): array
    {
        return ['id' => (int) $a['id'], 'application_no' => $a['application_no'], 'candidate_id' => (int) $a['candidate_id'], 'candidate_name' => $a['candidate_name'], 'mobile' => $a['mobile'],
            'email' => $a['email'], 'dob' => $a['dob'], 'gender' => $a['gender'], 'advert_id' => (int) $a['advert_id'], 'line_id' => (int) $a['line_id'], 'line_no' => (int) $a['line_no'],
            'designation_name' => $a['designation_name'], 'unit_name' => $a['unit_name'], 'category_id' => (int) $a['category_id'], 'category_code' => $a['category_code'],
            'is_pwd' => (int) $a['is_pwd'] === 1, 'status' => $a['status'], 'fee_amount' => $a['fee_amount'], 'fee_status' => $a['fee_status'], 'submitted_at' => $a['submitted_at'],
            'eligibility_reason' => $a['eligibility_reason'], 'screening_score' => $a['screening_score'], 'interview_score' => $a['interview_score'], 'final_score' => $a['final_score'],
            'interview_at' => $a['interview_at'], 'interview_venue' => $a['interview_venue'], 'attended' => $a['attended'] === null ? null : (int) $a['attended'] === 1];
    }
}
