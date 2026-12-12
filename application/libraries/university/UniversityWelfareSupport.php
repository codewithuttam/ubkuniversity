<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseSupport.php';

/**
 * Shared pieces of the U12 services (design
 * docs/university/E7_U12_Student_Welfare_Discipline_Design.html). Built on
 * UniversityCaseSupport (M18 access rules, encryption, history), so ragging
 * and misconduct cases keep every M18 rule. Expects $this->model
 * (UniversityWelfareModel), $this->audit, $this->today, $this->now,
 * $this->vault, $this->fileRoot and $this->pdf.
 *
 * Who (U12-Q2, Q6): the welfare office is the administrator, the registrar or
 * dean_students; the proctor sees misconduct cases and penalties; the exam
 * office (coe) sees exam penalties to act on; squad members are the seats of
 * the M15 Anti-Ragging Squad today; the competent authority of the case type
 * imposes, lifts and (through an appeal) loses penalties.
 */
trait UniversityWelfareSupport
{
    use UniversityCaseSupport;

    public const PENALTY_KINDS = ['warning', 'apology', 'community_service', 'counselling', 'fine', 'suspension', 'debar_exam', 'withhold_result', 'withhold_scholarship',
        'hostel_suspension', 'hostel_expulsion', 'debar_representation', 'rustication', 'expulsion'];
    /** Kinds that act on U3 / U5a / U7 when effects are live (U12-Q4). */
    public const EFFECT_KINDS = ['fine', 'suspension', 'debar_exam', 'rustication', 'expulsion'];
    /** Kinds listed for an office to act on. area => kinds */
    public const LISTED_KINDS = ['exam' => ['withhold_result'], 'scholarship' => ['withhold_scholarship'], 'hostel' => ['hostel_suspension', 'hostel_expulsion'],
        'sports' => ['debar_representation']];
    public const DISCIPLINE_TEMPLATES = ['ragging', 'discipline'];
    private const PENALTY_WORDS = ['warning' => 'Warning', 'apology' => 'Written apology', 'community_service' => 'Community service', 'counselling' => 'Counselling',
        'fine' => 'Fine', 'suspension' => 'Suspension from classes', 'debar_exam' => 'Debarred from an examination session', 'withhold_result' => 'Result withheld',
        'withhold_scholarship' => 'Scholarship withheld', 'hostel_suspension' => 'Suspended from the hostel', 'hostel_expulsion' => 'Expelled from the hostel',
        'debar_representation' => 'Debarred from representing the university', 'rustication' => 'Rusticated', 'expulsion' => 'Expelled (admission cancelled)'];

    private array $welOfficeCache = [];

    private function assertWelReady(array $actor, bool $allowStudent = false): void
    {
        if (!$this->model->isWelAvailable()) {
            throw new UniversityException(503, 'Student discipline and welfare is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        $this->assertCaseReady($actor, $allowStudent);
    }

    /** U12b (mentoring, counselling, PwD, schemes; migration 030) on top of U12a. */
    private function assertSupportReady(array $actor, bool $allowStudent = false): void
    {
        if (!$this->model->isSupportAvailable()) {
            throw new UniversityException(503, 'Mentoring, counselling and the PwD register are not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        $this->assertCaseReady($actor, $allowStudent);
    }

    private function isCounsellor(array $actor): bool
    {
        return $this->holds($actor, 'counsellor');
    }

    /** The actor's mentor row (active), or null. */
    private function myMentor(array $actor): ?array
    {
        if (self::isStudent($actor) || !empty($actor['is_admin'])) {
            return null;
        }
        $m = $this->model->mentorOfStaff($actor['branch_id'], (int) $actor['id']);

        return $m !== null && (int) $m['is_active'] === 1 ? $m : null;
    }

    /** Opens a counselling referral (from a mentor's concern, the welfare office or a penalty). No confidential text is stored with a referral. */
    private function openReferral(array $actor, int $branchId, int $studentId, string $source, ?int $refId, string $category, bool $urgent, ?string $note): int
    {
        return $this->model->insert(UniversityWelfareModel::COUNSEL_REQUESTS, ['fk_branchID' => $branchId, 'student_id' => $studentId, 'source' => $source, 'source_ref_id' => $refId,
            'category' => $category, 'request_text' => $note, 'is_encrypted' => 0, 'urgent' => $urgent ? 1 : 0, 'status' => 'requested',
            'referred_by' => $actor === [] ? null : (int) $actor['id'], 'referred_by_type' => $actor === [] ? 'system' : self::actorType($actor), 'created_at' => ($this->now)()]);
    }

    /** Welfare office (U12-Q2): administrator, registrar or dean_students today. */
    private function isWelfareOffice(array $actor): bool
    {
        if (self::isStudent($actor)) {
            return false;
        }
        if (!empty($actor['is_admin'])) {
            return true;
        }
        $id = (int) $actor['id'];
        if (!isset($this->welOfficeCache[$id])) {
            $today = ($this->today)();
            $this->welOfficeCache[$id] = $this->model->holdsPosition($actor['branch_id'], $id, 'registrar', $today)
                || $this->model->holdsPosition($actor['branch_id'], $id, 'dean_students', $today);
        }

        return $this->welOfficeCache[$id];
    }

    private function assertWelfareOffice(array $actor): void
    {
        if (!$this->isWelfareOffice($actor)) {
            throw new UniversityException(403, 'Only the welfare office (administrator, Registrar or Dean of Students\' Welfare) can do this.', 'FORBIDDEN');
        }
    }

    private function holds(array $actor, string $position): bool
    {
        return !self::isStudent($actor) && empty($actor['is_admin']) && $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], $position, ($this->today)());
    }

    /** The case if it is a ragging or misconduct case the actor may see. */
    private function requireDisciplineCase(array $actor, $id, bool $lock = false): array
    {
        [$case, $access] = $this->requireCase($actor, $id, $lock);
        if (!in_array($case['template_key'], self::DISCIPLINE_TEMPLATES, true)) {
            throw UniversityException::conflict('Case ' . $case['case_no'] . ' is not a ragging or misconduct case.', 'NOT_A_DISCIPLINE_CASE');
        }

        return [$case, $access];
    }

    /** Penalty status as shown: an in-force penalty whose period ended is "served". */
    private function shownStatus(array $p): string
    {
        return $p['status'] === 'in_force' && $p['to_date'] !== null && $p['to_date'] < ($this->today)() ? 'served' : $p['status'];
    }

    private function presentPenalty(array $p, bool $withCase = true): array
    {
        $out = ['id' => (int) $p['id'], 'student_id' => (int) $p['student_id'], 'student_name' => trim(($p['firstname'] ?? '') . ' ' . ($p['lastname'] ?? '')),
            'student_academic_id' => self::intOrNull($p['student_academic_id']), 'enrolment_no' => $p['enrolment_no'] ?? null, 'kind' => $p['kind'],
            'kind_words' => self::PENALTY_WORDS[$p['kind']] ?? $p['kind'], 'details' => $p['details'], 'amount' => $p['amount'], 'from_date' => $p['from_date'],
            'to_date' => $p['to_date'], 'semesters' => self::intOrNull($p['semesters']), 'exam_session_id' => self::intOrNull($p['exam_session_id']), 'order_no' => $p['order_no'],
            'order_date' => $p['order_date'], 'status' => $this->shownStatus($p), 'effect_status' => $p['effect_status'],
            'status_event_id' => self::intOrNull($p['status_event_id']), 'fee_demand_id' => self::intOrNull($p['fee_demand_id']), 'ended_on' => $p['ended_on'],
            'end_reason' => $p['end_reason']];
        if ($withCase) {
            $out += ['case_id' => (int) $p['case_id'], 'case_no' => $p['case_no'], 'case_type' => $p['type_name']];
        }

        return $out;
    }

    private function penaltyEvent(array $actor, int $penaltyId, string $event, ?string $note): void
    {
        $this->model->insert(UniversityWelfareModel::PENALTY_EVENTS, ['penalty_id' => $penaltyId, 'event' => $event, 'note' => $note === null ? null : mb_substr($note, 0, 1000),
            'actor_id' => $actor === [] ? null : (int) $actor['id'], 'actor_type' => $actor === [] ? 'system' : (empty($actor['is_admin']) ? 'staff' : 'admin'),
            'created_at' => ($this->now)()]);
    }
}
