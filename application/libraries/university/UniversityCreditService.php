<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityStudentSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Credit transfer / RPL / MOOC / lateral-entry credits and Academic Bank of
 * Credits entries (module U3, E3-Q6).
 *
 * - A credit transfer is a draft until submitted to the M4 approval engine
 *   (document type uni_credit_transfer, raised by the programme's owning
 *   unit). Once approved it is frozen; a rejection is final.
 * - ABC deposits / redemptions are recorded and exported as CSV for upload
 *   on the ABC portal. There is no live ABC / APAAR connection.
 */
class UniversityCreditService
{
    use UniversityStudentSupport;

    public const SOURCE_TYPES = ['institution', 'mooc', 'abc', 'rpl', 'lateral_entry'];
    public const TRANSFER_STATUSES = ['draft', 'in_approval', 'approved', 'rejected'];
    public const ABC_TYPES = ['deposit', 'redeem'];
    public const ABC_STATUSES = ['pending', 'uploaded', 'confirmed', 'failed'];

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;

    public function __construct($model, UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $audit = null, ?callable $today = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
    }

    /**
     * Listener for UniversityWorkflowService: keeps a credit transfer's status
     * in step with its approval run (same transaction).
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');

        return [
            'uni_credit_transfer' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                $map = ['pending' => ['status' => 'in_approval'], 'approved' => ['status' => 'approved', 'approved_at' => $now()], 'rejected' => ['status' => 'rejected']];
                $model->setCreditTransferStatus($branchId, $id, ($map[$status] ?? ['status' => 'draft']) + ['workflow_instance_id' => $instanceId]);
            },
        ];
    }

    // ------------------------------------------------------ credit transfers

    /** Filters: student_academic_id, status, source_type */
    public function creditTransfers(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (($id = $this->positiveInt($filters['student_academic_id'] ?? null)) !== null) {
            $clean['student_academic_id'] = $id;
        }
        if (in_array($filters['status'] ?? null, self::TRANSFER_STATUSES, true)) {
            $clean['status'] = $filters['status'];
        }
        if (in_array($filters['source_type'] ?? null, self::SOURCE_TYPES, true)) {
            $clean['source_type'] = $filters['source_type'];
        }

        return array_map(fn ($r) => $this->presentTransfer($r), $this->model->creditTransfers($actor['branch_id'], $clean, $this->unitScope($actor)));
    }

    public function creditTransferDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentTransfer($this->requireTransfer($actor, $id));
    }

    private function requireTransfer(array $actor, int $id): array
    {
        $rows = $id > 0 ? $this->model->creditTransfers($actor['branch_id'], ['id' => $id], null) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Credit transfer not found.');
        }
        $this->assertInScope($actor, (int) $rows[0]['org_unit_id']);

        return $rows[0];
    }

    private function presentTransfer(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'student_academic_id' => (int) $r['student_academic_id'], 'enrolment_no' => $r['enrolment_no'], 'name' => $this->name($r),
            'source_type' => $r['source_type'], 'source_institution' => $r['source_institution'], 'source_course_code' => $r['source_course_code'],
            'source_course_title' => $r['source_course_title'], 'credits' => $r['credits'], 'grade' => $r['grade'], 'grade_point' => $r['grade_point'],
            'mapped_course_id' => $r['mapped_course_id'] === null ? null : (int) $r['mapped_course_id'], 'mapped_course_code' => $r['mapped_course_code'],
            'mapped_course_title' => $r['mapped_course_title'], 'semester_no' => $r['semester_no'] === null ? null : (int) $r['semester_no'],
            'evidence_url' => $r['evidence_url'], 'remarks' => $r['remarks'], 'status' => $r['status'],
            'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'approved_at' => $r['approved_at'],
            'created_at' => $r['created_at'],
        ];
    }

    /**
     * {student_academic_id, source_type, source_course_title, credits, source_institution?, source_course_code?,
     *  grade?, grade_point?, mapped_course_id?, semester_no?, evidence_url?, remarks?}
     */
    public function createCreditTransfer(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $academic = $this->requireAcademic($actor, (int) ($this->positiveInt($input['student_academic_id'] ?? null) ?? 0));
        if ($academic['status'] === 'cancelled') {
            throw UniversityException::conflict('The student\'s admission is cancelled.', 'NOT_ACTIVE');
        }
        $data = $this->transferFields($actor, $academic, $input, null);
        $id = $this->model->insertCreditTransfer($data + ['fk_branchID' => $actor['branch_id'], 'student_academic_id' => (int) $academic['id'], 'status' => 'draft', 'created_by' => $actor['id'], 'updated_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], $data, 'Credit transfer created');

        return $this->creditTransferDetail($actor, $id);
    }

    public function updateCreditTransfer(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $current = $this->requireTransfer($actor, $id);
        $this->assertTransferDraft($current);
        $academic = $this->requireAcademic($actor, (int) $current['student_academic_id']);
        $data = $this->transferFields($actor, $academic, $input + array_intersect_key($current, array_flip(['source_type', 'source_institution', 'source_course_code', 'source_course_title', 'credits', 'grade', 'grade_point', 'mapped_course_id', 'semester_no', 'evidence_url', 'remarks'])), $id);
        $this->model->updateCreditTransfer($id, $data + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, array_intersect_key($current, $data), $data, 'Credit transfer updated');

        return $this->creditTransferDetail($actor, $id);
    }

    public function deleteCreditTransfer(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $current = $this->requireTransfer($actor, $id);
        $this->assertTransferDraft($current);
        $this->model->deleteCreditTransfer($id);
        $this->log($actor, 'DELETE', $id, $this->presentTransfer($current), [], 'Credit transfer deleted');

        return ['id' => $id, 'deleted' => true];
    }

    public function submitCreditTransfer(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $current = $this->requireTransfer($actor, $id);
        $this->assertTransferDraft($current);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $academic = $this->requireAcademic($actor, (int) $current['student_academic_id']);
        $this->workflow->submit($actor, ['document_type' => 'uni_credit_transfer', 'document_id' => $id, 'org_unit_id' => (int) $academic['org_unit_id'], 'document_ref' => $academic['enrolment_no'] . ' ' . mb_substr((string) $current['source_course_title'], 0, 40)]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'submitted'], 'Credit transfer submitted for approval');

        return $this->creditTransferDetail($actor, $id);
    }

    private function assertTransferDraft(array $row): void
    {
        if ($row['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft credit transfer can be changed; this one is ' . str_replace('_', ' ', $row['status']) . '.', $row['status'] === 'in_approval' ? 'IN_APPROVAL' : 'FROZEN');
        }
    }

    private function transferFields(array $actor, array $academic, array $input, ?int $id): array
    {
        $errors = [];
        $data = [
            'source_type'         => $this->choice($input['source_type'] ?? null, self::SOURCE_TYPES, 'source_type', $errors),
            'source_institution'  => $this->text($input['source_institution'] ?? null, 200, 'source_institution', $errors, false, 'Institution'),
            'source_course_code'  => $this->text($input['source_course_code'] ?? null, 40, 'source_course_code', $errors, false, 'Course code'),
            'source_course_title' => $this->text($input['source_course_title'] ?? null, 200, 'source_course_title', $errors, true, 'Course title'),
            'credits'             => $this->decimal($input['credits'] ?? null, 1, 99, 'credits', $errors, false, 'Credits'),
            'grade'               => $this->text($input['grade'] ?? null, 5, 'grade', $errors, false, 'Grade'),
            'grade_point'         => $this->decimal($input['grade_point'] ?? null, 2, 10, 'grade_point', $errors, true, 'Grade point'),
            'semester_no'         => $this->intIn($input['semester_no'] ?? null, 1, (int) $academic['duration_semesters'], 'semester_no', $errors, true, 'Semester'),
            'evidence_url'        => $this->text($input['evidence_url'] ?? null, 500, 'evidence_url', $errors, false, 'Evidence link'),
            'remarks'             => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks'),
            'mapped_course_id'    => null,
        ];
        if ($data['credits'] !== null && self::scaled($data['credits'], 1) === 0) {
            $errors['credits'] = 'Credits must be more than 0.';
        }
        if ($data['evidence_url'] !== null && !preg_match('#^https?://#i', $data['evidence_url'])) {
            $errors['evidence_url'] = 'Evidence link must start with http:// or https://.';
        }
        $mapped = $input['mapped_course_id'] ?? null;
        if ($mapped !== null && $mapped !== '') {
            $course = ($cid = $this->positiveInt($mapped)) === null ? null : $this->model->course($actor['branch_id'], $cid);
            if ($course === null) {
                $errors['mapped_course_id'] = 'Choose a course, or leave empty for free credits.';
            } else {
                $data['mapped_course_id'] = (int) $course['id'];
                foreach ($this->model->creditTransfers($actor['branch_id'], ['student_academic_id' => (int) $academic['id']], null) as $other) {
                    if ((int) $other['id'] !== $id && (int) $other['mapped_course_id'] === (int) $course['id'] && $other['status'] !== 'rejected') {
                        $errors['mapped_course_id'] = 'Another credit transfer of this student already covers ' . $course['code'] . '.';
                    }
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $data;
    }

    // ------------------------------------------------------------------- ABC

    /** Filters: student_academic_id, status, txn_type, academy_year_id, upload_batch */
    public function abcTransactions(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        foreach (['student_academic_id', 'academy_year_id'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        foreach (['status' => self::ABC_STATUSES, 'txn_type' => self::ABC_TYPES] as $key => $allowed) {
            if (in_array($filters[$key] ?? null, $allowed, true)) {
                $clean[$key] = $filters[$key];
            }
        }
        if (is_string($filters['upload_batch'] ?? null) && preg_match('/^ABC-\d{14}$/', $filters['upload_batch'])) {
            $clean['upload_batch'] = $filters['upload_batch'];
        }

        return array_map(fn ($r) => $this->presentAbc($r), $this->model->abcTransactions($actor['branch_id'], $clean, $this->unitScope($actor)));
    }

    private function presentAbc(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'student_academic_id' => (int) $r['student_academic_id'], 'enrolment_no' => $r['enrolment_no'], 'abc_id' => $r['abc_id'],
            'name' => $this->name($r), 'txn_type' => $r['txn_type'], 'credits' => $r['credits'],
            'academy_year_id' => $r['academy_year_id'] === null ? null : (int) $r['academy_year_id'], 'academy_year_name' => $r['academy_year_name'],
            'semester_no' => $r['semester_no'] === null ? null : (int) $r['semester_no'],
            'credit_transfer_id' => $r['credit_transfer_id'] === null ? null : (int) $r['credit_transfer_id'],
            'abc_reference' => $r['abc_reference'], 'status' => $r['status'], 'status_note' => $r['status_note'], 'upload_batch' => $r['upload_batch'],
            'created_at' => $r['created_at'],
        ];
    }

    /** {student_academic_id, txn_type, credits, academy_year_id?, semester_no?, credit_transfer_id? (redeem), note?} */
    public function createAbc(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $academic = $this->requireAcademic($actor, (int) ($this->positiveInt($input['student_academic_id'] ?? null) ?? 0));
        $errors = [];
        if ($academic['abc_id'] === null || $academic['abc_id'] === '') {
            $errors['student_academic_id'] = 'Add the student\'s ABC ID first.';
        }
        $type = $this->choice($input['txn_type'] ?? null, self::ABC_TYPES, 'txn_type', $errors);
        $credits = $this->decimal($input['credits'] ?? null, 1, 999, 'credits', $errors, false, 'Credits');
        if ($credits !== null && self::scaled($credits, 1) === 0) {
            $errors['credits'] = 'Credits must be more than 0.';
        }
        $year = $this->academyYearOf($actor, $input['academy_year_id'] ?? null, 'academy_year_id', $errors, true);
        $semester = $this->intIn($input['semester_no'] ?? null, 1, (int) $academic['duration_semesters'], 'semester_no', $errors, true, 'Semester');
        $note = $this->text($input['note'] ?? null, 255, 'note', $errors, false, 'Note');
        $transferId = null;
        if (($input['credit_transfer_id'] ?? null) !== null && $input['credit_transfer_id'] !== '') {
            $transfer = null;
            if (($tid = $this->positiveInt($input['credit_transfer_id'])) !== null) {
                $rows = $this->model->creditTransfers($actor['branch_id'], ['id' => $tid, 'student_academic_id' => (int) $academic['id']], null);
                $transfer = $rows[0] ?? null;
            }
            if ($type !== 'redeem' || $transfer === null || $transfer['status'] !== 'approved') {
                $errors['credit_transfer_id'] = 'A redemption can point at an approved credit transfer of the same student.';
            } elseif ($credits !== null && $this->model->redeemedFor((int) $transfer['id']) + self::scaled($credits, 1) > self::scaled((string) $transfer['credits'], 1)) {
                $errors['credits'] = 'More than the ' . $transfer['credits'] . ' credits of that transfer would be redeemed.';
            } else {
                $transferId = (int) $transfer['id'];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $data = [
            'fk_branchID' => $actor['branch_id'], 'student_academic_id' => (int) $academic['id'], 'txn_type' => $type, 'credits' => $credits,
            'academy_year_id' => $year === null ? null : (int) $year['id'], 'semester_no' => $semester, 'credit_transfer_id' => $transferId,
            'status' => 'pending', 'status_note' => $note, 'created_by' => $actor['id'], 'updated_by' => $actor['id'],
        ];
        $id = $this->model->insertAbc($data);
        $this->log($actor, 'CREATE', $id, [], $data, 'ABC ' . $type . ' recorded');

        return $this->presentAbc($this->model->abcTransactions($actor['branch_id'], ['ids' => [$id]], null)[0]);
    }

    /**
     * {ids: [...], status: pending|uploaded|confirmed|failed, abc_reference? (one id only), note?}
     * Administrator only: records what the ABC portal answered.
     */
    public function setAbcStatus(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $errors = [];
        $ids = $this->idList($input['ids'] ?? null, 2000);
        if ($ids === null || $ids === []) {
            $errors['ids'] = 'Send a list of ABC entry ids.';
        }
        $status = $this->choice($input['status'] ?? null, self::ABC_STATUSES, 'status', $errors);
        $reference = $this->text($input['abc_reference'] ?? null, 60, 'abc_reference', $errors, false, 'ABC reference');
        if ($reference !== null && is_array($ids) && count($ids) !== 1) {
            $errors['abc_reference'] = 'Send the ABC reference for one entry at a time.';
        }
        $note = $this->text($input['note'] ?? null, 255, 'note', $errors, false, 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $found = array_map(static fn ($r) => (int) $r['id'], $this->model->abcTransactions($actor['branch_id'], ['ids' => $ids], null));
        if (count($found) !== count($ids)) {
            throw UniversityException::notFound('Some ABC entries were not found.');
        }
        $data = ['status' => $status, 'updated_by' => $actor['id']] + ($note !== null ? ['status_note' => $note] : []) + ($reference !== null ? ['abc_reference' => $reference] : []);
        $this->model->updateAbc($actor['branch_id'], $ids, $data);
        $this->log($actor, 'UPDATE', 0, ['ids' => $ids], $data, 'ABC entries status');

        return ['updated' => count($ids), 'status' => $status];
    }

    /**
     * Pending entries (or the given ids) as CSV for upload on the ABC portal;
     * they are marked uploaded with a batch id. Administrator only.
     * {ids?: [...]}
     */
    public function exportAbc(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $filters = ['status' => 'pending'];
        if (isset($input['ids'])) {
            $ids = $this->idList($input['ids'], 2000);
            if ($ids === null || $ids === []) {
                throw UniversityException::validation(['ids' => 'Send a list of ABC entry ids, or nothing for every pending entry.']);
            }
            $filters['ids'] = $ids;
        }
        $rows = $this->model->abcTransactions($actor['branch_id'], $filters, null);
        if ($rows === []) {
            throw UniversityException::conflict('There are no pending ABC entries to export.', 'NOTHING_TO_EXPORT');
        }
        $batch = 'ABC-' . date('YmdHis');
        $lines = [['ABC_ID', 'ENROLMENT_NO', 'STUDENT_NAME', 'TXN_TYPE', 'CREDITS', 'ACADEMIC_YEAR', 'SEMESTER', 'ERP_ENTRY_ID']];
        foreach ($rows as $r) {
            $lines[] = [$r['abc_id'], $r['enrolment_no'], $this->name($r), strtoupper($r['txn_type']), $r['credits'], (string) $r['academy_year_name'], $r['semester_no'] === null ? '' : (string) $r['semester_no'], (string) $r['id']];
        }
        $csv = implode("\r\n", array_map(static fn (array $line) => implode(',', array_map(static function ($cell): string {
            $cell = (string) $cell;
            if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@'], true)) {
                $cell = "'" . $cell;
            }

            return '"' . str_replace('"', '""', $cell) . '"';
        }, $line)), $lines)) . "\r\n";
        $ids = array_map(static fn ($r) => (int) $r['id'], $rows);
        $this->model->updateAbc($actor['branch_id'], $ids, ['status' => 'uploaded', 'upload_batch' => $batch, 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', 0, [], ['batch' => $batch, 'ids' => $ids], 'ABC entries exported');

        return ['upload_batch' => $batch, 'count' => count($ids), 'filename' => $batch . '.csv', 'csv' => $csv];
    }
}
