<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseSupport.php';

/**
 * M18 decisions (M18-Q5, Q6): the decision or recommendation of each stage
 * (changeable until issued), conciliation, issue to the parties (and to the
 * competent authority where the cell only recommends), the competent
 * authority's action (M18 changes no staff or student record), one appeal per
 * case to the appellate body with its own panel and deadline, and the
 * decision letter PDF.
 */
class UniversityCaseDecisionService
{
    use UniversityCaseSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault;
    private ?string $fileRoot = null;
    private $workflow = null;
    private $pdf;
    /** @var callable|null fn(array $actor, array $case, array $decision): void - runs when an appeal decision is issued (U12 revokes penalties) */
    private $appealListener;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?UniversityCaseVault $vault = null, $pdf = null,
        ?callable $appealListener = null)
    {
        $this->appealListener = $appealListener;
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->vault = $vault;
        $this->pdf = $pdf;
        $this->auditModule = 'UniversityCases';
    }

    /** {outcome, findings, relief?, dissent?} — the cell decides (or recommends) for the current stage; can be changed until issued. */
    public function decide(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $outcome = $this->choice($input['outcome'] ?? null, self::DECIDE_OUTCOMES, 'outcome', $errors, null, 'Outcome');
        $findings = self::longText($input['findings'] ?? null, 60000, 'findings', $errors, true, 'Findings');
        $relief = $this->text($input['relief'] ?? null, 2000, 'relief', $errors, false, 'Relief or recommended action');
        $dissent = $this->text($input['dissent'] ?? null, 2000, 'dissent', $errors, false, 'Dissent');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $outcome, $findings, $relief, $dissent) {
            [$case] = $this->requireManager($actor, $id);
            $stage = $case['stage'];
            if ($stage === 'first') {
                self::assertStatus($case, ['received', 'acknowledged', 'under_inquiry', 'decided'], 'decide');
                if ($case['status'] === 'received' && $outcome !== 'not_maintainable') {
                    throw UniversityException::conflict('Acknowledge the case first; before that it can only be decided as not maintainable.', 'WRONG_STATUS');
                }
            } else {
                self::assertStatus($case, ['appealed'], 'decide the appeal');
            }
            $current = $this->model->decision((int) $case['id'], $stage);
            if ($current !== null && $current['issued_on'] !== null) {
                throw UniversityException::conflict('The decision is already issued and cannot change.', 'ALREADY_ISSUED');
            }
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            [$stored, $enc] = $this->seal($case, $findings);
            $today = ($this->today)();
            $row = ['outcome' => $outcome, 'findings' => $stored, 'is_encrypted' => $enc, 'relief' => $relief, 'dissent' => $dissent, 'decided_on' => $today,
                'decided_by' => (int) $actor['id'], 'decided_by_type' => empty($actor['is_admin']) ? 'staff' : 'admin'];
            if ($current === null) {
                $this->model->insert(UniversityCaseModel::DECISIONS, $row + ['case_id' => (int) $case['id'], 'stage' => $stage]);
            } else {
                $this->model->update(UniversityCaseModel::DECISIONS, ['id' => (int) $current['id']], $row);
            }
            $due = self::addDays($today, (int) $type['report_days']);
            if ($stage === 'first') {
                $this->moveTo($actor, $case, 'decided', $due, 'issue', $current === null ? 'decided' : 'decision_changed', self::OUTCOME_WORDS[$outcome] . '.', ['outcome' => $outcome]);
            } else {
                $this->moveTo($actor, $case, 'appealed', $due, 'issue', $current === null ? 'appeal_decision_recorded' : 'decision_changed', 'Appeal: ' . self::OUTCOME_WORDS[$outcome] . '.',
                    ['outcome' => $outcome]);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['outcome' => $outcome], 'Case decided');

        return $this->detail($actor, $id);
    }

    /** {terms} — settlement by conciliation at the complainant's request, no money settlement (POSH section 10); closes the case. */
    public function conciliate(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $terms = self::longText($input['terms'] ?? null, 20000, 'terms', $errors, true, 'Terms of the settlement');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $terms) {
            [$case] = $this->requireManager($actor, $id);
            self::assertStatus($case, self::BEFORE_DECISION, 'record a conciliation');
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            if ((int) $type['allows_conciliation'] !== 1) {
                throw UniversityException::conflict('Conciliation is not available for this kind of complaint.', 'NOT_ALLOWED');
            }
            if ($case['conciliation_requested_on'] === null) {
                throw UniversityException::conflict('Conciliation is possible only at the complainant\'s request.', 'NO_REQUEST');
            }
            [$stored, $enc] = $this->seal($case, $terms);
            $today = ($this->today)();
            $this->model->insert(UniversityCaseModel::DECISIONS, ['case_id' => (int) $case['id'], 'stage' => 'first', 'outcome' => 'conciliated', 'findings' => $stored,
                'is_encrypted' => $enc, 'decided_on' => $today, 'decided_by' => (int) $actor['id'], 'decided_by_type' => empty($actor['is_admin']) ? 'staff' : 'admin',
                'letter_no' => $case['case_no'] . '/D', 'issued_on' => $today]);
            $this->moveTo($actor, $case, 'conciliated', null, null, 'conciliated', 'Settled by conciliation.', ['outcome' => 'conciliated', 'closed_on' => $today]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'conciliated'], 'Case settled by conciliation');

        return $this->detail($actor, $id);
    }

    /** Issues the current stage's decision to the parties (and, where the cell recommends, to the competent authority); starts the appeal window. */
    public function issue(array $actor, int $id): array
    {
        $this->assertCaseReady($actor);
        $this->model->transaction(function () use ($actor, $id) {
            [$case] = $this->requireManager($actor, $id);
            $stage = $case['stage'];
            self::assertStatus($case, [$stage === 'first' ? 'decided' : 'appealed'], 'issue the decision');
            $d = $this->model->decision((int) $case['id'], $stage);
            if ($d === null) {
                throw UniversityException::conflict('Record the decision first.', 'NO_DECISION');
            }
            if ($d['issued_on'] !== null) {
                throw UniversityException::conflict('Already issued.', 'ALREADY_ISSUED');
            }
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            $today = ($this->today)();
            $this->model->update(UniversityCaseModel::DECISIONS, ['id' => (int) $d['id']], ['issued_on' => $today, 'letter_no' => $case['case_no'] . ($stage === 'first' ? '/D' : '/A')]);
            $recommends = $type['outcome_mode'] === 'recommends';
            if ($stage === 'first') {
                $until = $type['appellate_body_id'] === null ? null : self::addDays($today, (int) $type['appeal_days']);
                $recommends
                    ? $this->moveTo($actor, $case, 'reported', self::addDays($today, (int) $type['action_days']), 'action', 'issued', 'Report issued to the parties and the competent authority.',
                        ['appeal_until' => $until])
                    : $this->moveTo($actor, $case, 'decided', null, null, 'issued', 'Decision issued to the parties.', ['appeal_until' => $until]);
            } else {
                $this->model->update(UniversityCaseModel::APPEALS, ['case_id' => (int) $case['id']], ['status' => 'decided']);
                $this->moveTo($actor, $case, 'appeal_decided', $recommends ? self::addDays($today, (int) $type['action_days']) : null, 'action', 'issued',
                    'Appeal decision issued.');
                if ($this->appealListener !== null) {
                    ($this->appealListener)($actor, $case, $this->model->decision((int) $case['id'], 'appeal'));
                }
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['issued' => true], 'Case decision issued');

        return $this->detail($actor, $id);
    }

    /** {action_kind, details, order_no?, order_date} — the competent authority records the action on a recommendation (M18-Q6). */
    public function action(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $kind = $this->choice($input['action_kind'] ?? null, self::ACTION_KINDS, 'action_kind', $errors, null, 'Action');
        $details = $this->text($input['details'] ?? null, 2000, 'details', $errors, true, 'Details');
        $orderNo = $this->text($input['order_no'] ?? null, 60, 'order_no', $errors, false, 'Order number');
        $orderDate = $this->date($input['order_date'] ?? ($this->today)(), 'order_date', $errors, true, 'Order date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $kind, $details, $orderNo, $orderDate) {
            [$case, $access] = $this->requireCase($actor, $id, true);
            if (!$access['competent']) {
                throw new UniversityException(403, 'Only the competent authority records the action.', 'FORBIDDEN');
            }
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            if ($type['outcome_mode'] !== 'recommends') {
                throw UniversityException::conflict('This cell decides on its own; there is no action by the competent authority.', 'NOT_ALLOWED');
            }
            if (in_array($type['template_key'], ['ragging', 'discipline'], true)) {
                throw UniversityException::conflict('Penalties on a ragging or misconduct case are imposed through U12 (cases/{id}/penalties).', 'USE_PENALTIES');
            }
            self::assertStatus($case, ['reported', 'appeal_decided', 'action_taken'], 'record the action');
            $decision = $this->model->decision((int) $case['id'], 'appeal');
            if ($decision === null || $decision['issued_on'] === null) {
                $decision = $this->model->decision((int) $case['id'], 'first');
            }
            if ($orderDate < (string) $decision['issued_on']) {
                throw UniversityException::validation(['order_date' => 'The order cannot be dated before the report (' . $decision['issued_on'] . ').']);
            }
            $this->model->insert(UniversityCaseModel::ACTIONS_TAKEN, ['case_id' => (int) $case['id'], 'decision_id' => (int) $decision['id'], 'action_kind' => $kind,
                'details' => $details, 'order_no' => $orderNo, 'order_date' => $orderDate, 'taken_by' => (int) $actor['id'], 'taken_by_type' => empty($actor['is_admin']) ? 'staff' : 'admin',
                'created_at' => ($this->now)()]);
            if ($case['status'] !== 'action_taken') {
                $this->moveTo($actor, $case, 'action_taken', null, null, 'action_taken', 'Action recorded by the competent authority.');
            } else {
                $this->event($actor, (int) $case['id'], 'action_taken', $case['status'], $case['status'], 'Further action recorded.');
            }

            return true;
        });
        $this->log($actor, 'CREATE', $id, [], ['action_kind' => $kind], 'Case action recorded');

        return $this->detail($actor, $id);
    }

    /** {grounds, party_id?} — a party appeals from "My cases", or the cell / office enters a paper appeal for a party (M18-Q6). */
    public function appeal(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor, true);
        $errors = [];
        $grounds = self::longText($input['grounds'] ?? null, 60000, 'grounds', $errors, true, 'Grounds of appeal');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $input, $grounds) {
            [$case, $access] = $this->requireCase($actor, $id, true);
            if ($access['level'] === 'party') {
                $partyId = $access['party_ids'][0];
            } elseif ($access['manage'] || ($access['office'] && $case['confidentiality'] === 'standard')) {
                $pid = self::id($input['party_id'] ?? null);
                $party = $pid === null ? null : $this->model->row(UniversityCaseModel::PARTIES, ['id' => $pid, 'case_id' => (int) $case['id']]);
                if ($party === null) {
                    throw UniversityException::validation(['party_id' => 'Choose the party who appeals.']);
                }
                $partyId = (int) $party['id'];
            } else {
                throw new UniversityException(403, 'Only a party can appeal.', 'FORBIDDEN');
            }
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            if ($type['appellate_body_id'] === null) {
                throw UniversityException::conflict('There is no appeal for this kind of complaint.', 'NO_APPEAL');
            }
            if ($case['stage'] !== 'first' || !in_array($case['status'], ['decided', 'reported', 'action_taken'], true) || $case['appeal_until'] === null) {
                throw UniversityException::conflict('An appeal is possible once the decision is issued, and only once.', 'WRONG_STATUS');
            }
            $today = ($this->today)();
            if ($today > $case['appeal_until']) {
                throw UniversityException::conflict('The appeal window closed on ' . $case['appeal_until'] . '.', 'APPEAL_WINDOW_OVER');
            }
            if ($this->model->appeal((int) $case['id']) !== null) {
                throw UniversityException::conflict('This case has already been appealed.', 'DUPLICATE');
            }
            $body = $this->model->body($actor['branch_id'], (int) $type['appellate_body_id']);
            $this->assertBodyCanHandle($body, $case['confidentiality'] === 'standard');
            [$stored, $enc] = $this->seal($case, $grounds);
            $due = self::addDays($today, (int) $type['appeal_decision_days']);
            $this->model->insert(UniversityCaseModel::APPEALS, ['case_id' => (int) $case['id'], 'party_id' => $partyId, 'grounds' => $stored, 'is_encrypted' => $enc,
                'filed_on' => $today, 'appellate_body_id' => (int) $body['id'], 'due_on' => $due, 'status' => 'filed', 'filed_by' => (int) $actor['id'],
                'filed_by_type' => self::actorType($actor)]);
            $this->moveTo($actor, $case, 'appealed', $due, 'appeal_decision', 'appealed', 'Appeal to ' . $body['name'] . '.', ['stage' => 'appeal']);
            $this->createPanel($actor, ['stage' => 'appeal', 'status' => 'appealed'] + $case, (int) $body['id'], 'appeal', $today);

            return true;
        });
        $this->forgetAccess();
        $this->log($actor, 'CREATE', $id, [], ['appeal' => true], 'Case appealed');

        return $this->detail($actor, $id);
    }

    /** Decision letter PDF of a stage (logged): full access any time; parties and the competent authority once issued. */
    public function letter(array $actor, int $id, string $stage): array
    {
        $this->assertCaseReady($actor, true);
        [$case, $access] = $this->requireCase($actor, $id);
        $d = in_array($stage, ['first', 'appeal'], true) ? $this->model->decision((int) $case['id'], $stage) : null;
        if ($d === null || !in_array($access['level'], ['full', 'party', 'competent'], true) || ($access['level'] !== 'full' && $d['issued_on'] === null)) {
            throw UniversityException::notFound('Decision not found.');
        }
        $parties = $this->model->parties((int) $case['id']);
        $rows = '';
        foreach ($parties as $p) {
            if ($p['role'] === 'respondent' && $p['served_on'] === null) {
                continue;
            }
            $rows .= '<tr><td>' . self::h(ucfirst($p['role'])) . '</td><td>' . self::h($this->partyName($p)) . '</td></tr>';
        }
        $appealBody = $stage === 'appeal' ? $this->model->body((int) $case['fk_branchID'], (int) $this->model->appeal((int) $case['id'])['appellate_body_id']) : null;
        $html = '<table><tr><th>Case number</th><td>' . self::h($case['case_no']) . '</td><th>Letter</th><td>' . self::h($d['letter_no'] ?? 'Draft (not issued)') . '</td></tr>'
            . '<tr><th>Kind</th><td>' . self::h($case['type_name']) . '</td><th>Date</th><td>' . self::h($d['issued_on'] ?? $d['decided_on']) . '</td></tr>'
            . '<tr><th>Decided by</th><td colspan="3">' . self::h($appealBody['name'] ?? $case['body_name']) . '</td></tr>'
            . '<tr><th>Subject</th><td colspan="3">' . self::h($case['subject']) . '</td></tr></table>'
            . '<h3>Parties</h3><table>' . $rows . '</table>'
            . '<h3>' . ($case['outcome_mode'] === 'recommends' && $stage === 'first' ? 'Findings and recommendation' : 'Findings and decision') . '</h3>'
            . '<p><strong>' . self::h(self::OUTCOME_WORDS[$d['outcome']] ?? $d['outcome']) . '</strong></p>'
            . '<p>' . self::nl($this->unseal($d['findings'], $d['is_encrypted'])) . '</p>'
            . ($d['relief'] !== null ? '<h3>' . ($case['outcome_mode'] === 'recommends' ? 'Action recommended' : 'Relief') . '</h3><p>' . self::nl($d['relief']) . '</p>' : '')
            . ($stage === 'first' && $case['appeal_until'] !== null ? '<p class="muted">An appeal may be filed until ' . self::h($case['appeal_until']) . '.</p>' : '')
            . ($case['confidentiality'] === 'strict' ? '<p class="muted">Confidential. Not to be published or shared (POSH Act 2013, section 16).</p>' : '')
            . '<p class="sign right">Presiding officer / Member secretary</p>';
        $this->logAccess($actor, $case, $access, 'letter', (int) $d['id']);

        return $this->renderPdf((int) $case['fk_branchID'], 'decision-' . $case['case_no'] . '-' . $stage, ($stage === 'appeal' ? 'Appeal decision' : 'Decision') . ' in case '
            . $case['case_no'], $html);
    }

    private function detail(array $actor, int $id): array
    {
        [$case, $access] = $this->requireCase($actor, $id);

        return $this->presentCase($actor, $case, $access);
    }
}
