<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';

/**
 * Intellectual property (M13-Q9).
 *
 * - IPR (research cell, or a staff inventor): kind, title, unit, applicant,
 *   office, inventors (staff, students or external) with shares adding up to
 *   100, the project it came from. Drafted until filed.
 * - Status history (research cell; append-only): drafted -> filed ->
 *   published -> examined -> granted -> lapsed, or refused / abandoned.
 *   Filing records the application number and date; grant the grant number
 *   (expiry defaults to 20 years from filing for a patent). Renewal events
 *   set the next renewal date. A published or granted patent gets the kept
 *   U11a output (kind patent) for the staff inventors.
 * - Licences and royalty receipts (finance office), uni_rsh_royalty /
 *   received: Dr bank, Cr royalty_income. Shares are distributed through
 *   UniversityResearchConsultancyService (kind royalty).
 */
class UniversityResearchIprService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;

    public const KINDS = ['patent', 'design', 'copyright', 'trademark', 'plant_variety'];
    public const STATUSES = ['drafted', 'filed', 'published', 'examined', 'granted', 'refused', 'abandoned', 'lapsed'];
    private const NEXT = ['drafted' => ['filed', 'abandoned'], 'filed' => ['published', 'examined', 'granted', 'refused', 'abandoned'], 'published' => ['examined', 'granted', 'refused', 'abandoned'],
        'examined' => ['granted', 'refused', 'abandoned'], 'granted' => ['lapsed'], 'refused' => [], 'abandoned' => [], 'lapsed' => []];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;
    private $finance;
    private $poster;
    private ?string $fileRoot;
    private $pdf = null;

    public function __construct($model, ?UniversityScopeService $scopes, $finance, ?callable $poster, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->finance = $finance;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->auditModule = 'UniversityResearch';
    }

    /** Filters: status, kind, org_unit_id, renewal_within_days. */
    public function iprs(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $f = $this->listScope($actor);
        if (in_array($filters['status'] ?? null, self::STATUSES, true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['kind'] ?? null, self::KINDS, true)) {
            $f['kind'] = $filters['kind'];
        }
        if (($v = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $f['org_unit_id'] = $v;
        }
        if (($d = self::id($filters['renewal_within_days'] ?? null)) !== null) {
            $f['renewal_before'] = (new DateTime(($this->today)()))->modify('+' . min($d, 3650) . ' days')->format('Y-m-d');
        }

        return array_map(fn ($i) => $this->presentIpr($i, false), $this->model->iprs($actor['branch_id'], $f));
    }

    public function ipr(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->presentIpr($this->requireIpr($actor, $id), true);
    }

    /** {kind, title, field?, org_unit_id, applicant?, joint_applicants?, office?, country?, project_id?, inventor_pct? (research cell), inventors: [{staff_id | student_id | external_name, share_pct}]} */
    public function createIpr(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        [$row, $inventors] = $this->validateIpr($actor, $input, null);
        $id = $this->model->transaction(function () use ($actor, $row, $inventors) {
            $this->model->lockRshSettings($actor['branch_id']);
            $id = $this->model->insert(UniversityResearchModel::IPRS, $row + ['fk_branchID' => $actor['branch_id'], 'status' => 'drafted', 'created_by' => (int) $actor['id']]);
            $this->replaceInventors($id, $inventors);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'IPR recorded');

        return $this->ipr($actor, $id);
    }

    /** Same fields as create; the research cell or a staff inventor. Status and office dates change only through events. */
    public function updateIpr(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $old = $this->requireIpr($actor, $id);
        $this->assertIprEditor($actor, $id);
        if (!array_key_exists('inventors', $input)) {
            $input['inventors'] = array_map(static fn ($v) => ['staff_id' => $v['staff_id'], 'student_id' => $v['student_id'], 'external_name' => $v['external_name'], 'share_pct' => $v['share_pct']],
                $this->model->inventors($id));
        }
        [$row, $inventors] = $this->validateIpr($actor, $input + $old, $old);
        $this->model->transaction(function () use ($actor, $id, $row, $inventors, $old) {
            $this->model->lockRshSettings($actor['branch_id']);
            $this->model->update(UniversityResearchModel::IPRS, ['id' => $id], $row);
            $this->replaceInventors($id, $inventors);
            if (in_array($old['status'], ['published', 'examined', 'granted'], true) && $old['kind'] === 'patent') {
                $this->keepPatentOutput($actor, $id);
            }
        });
        $this->log($actor, 'UPDATE', $id, array_intersect_key($old, $row), $row, 'IPR changed');

        return $this->ipr($actor, $id);
    }

    /**
     * Research cell. {event_kind: status | renewal | note, status_to?, event_date?, ref_no?, amount?, next_due?, remarks?, document_id?,
     *  application_no? + filing_date? (filed), grant_no? + expiry_date? (granted)}
     */
    public function addEvent(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $i = $this->requireIpr($actor, $id);
        $errors = [];
        $kind = $this->choice($input['event_kind'] ?? null, ['status', 'renewal', 'note'], 'event_kind', $errors, null, 'Event');
        $event = ['event_kind' => $kind, 'status_to' => null, 'event_date' => $this->date($input['event_date'] ?? ($this->today)(), 'event_date', $errors, true, 'Date'),
            'ref_no' => $this->text($input['ref_no'] ?? null, 100, 'ref_no', $errors, false, 'Reference'), 'remarks' => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks'),
            'next_due' => $this->date($input['next_due'] ?? null, 'next_due', $errors, $kind === 'renewal', 'Next renewal'), 'amount' => null, 'document_id' => null];
        if (($input['amount'] ?? null) !== null && $input['amount'] !== '') {
            $a = $this->amountIn($input['amount'], 'amount', $errors, true, 'Amount', true);
            $event['amount'] = $a === null ? null : self::rupees($a);
        }
        if (($input['document_id'] ?? null) !== null) {
            $doc = ($did = self::id($input['document_id'])) === null ? null : $this->model->row(UniversityResearchModel::DOCS, ['id' => $did, 'ipr_id' => $id]);
            if ($doc === null) {
                $errors['document_id'] = 'Choose a document of this IPR.';
            }
            $event['document_id'] = $did;
        }
        if ($event['event_date'] !== null && $event['event_date'] > ($this->today)()) {
            $errors['event_date'] = 'The date cannot be in the future.';
        }
        $ipr = [];
        if ($kind === 'status') {
            $to = $this->choice($input['status_to'] ?? null, self::STATUSES, 'status_to', $errors, null, 'New status');
            if ($to !== null && !in_array($to, self::NEXT[$i['status']], true)) {
                $errors['status_to'] = 'From ' . $i['status'] . ' the status can go to: ' . (implode(', ', self::NEXT[$i['status']]) ?: 'nothing (final)') . '.';
            }
            $event['status_to'] = $to;
            $ipr['status'] = $to;
            if ($to === 'filed') {
                $ipr['application_no'] = $this->text($input['application_no'] ?? $i['application_no'], 60, 'application_no', $errors, true, 'Application number');
                $ipr['filing_date'] = $this->date($input['filing_date'] ?? $event['event_date'], 'filing_date', $errors, true, 'Filing date');
                if ($ipr['application_no'] !== null && ($dup = $this->model->row(UniversityResearchModel::IPRS, ['fk_branchID' => $actor['branch_id'], 'office' => $i['office'],
                    'application_no' => $ipr['application_no']])) !== null && (int) $dup['id'] !== $id) {
                    $errors['application_no'] = 'This application number is recorded already.';
                }
            } elseif ($to === 'published') {
                $ipr['publication_date'] = $event['event_date'];
            } elseif ($to === 'granted') {
                $ipr['grant_no'] = $this->text($input['grant_no'] ?? null, 60, 'grant_no', $errors, true, 'Grant number');
                $ipr['grant_date'] = $event['event_date'];
                $ipr['expiry_date'] = $this->date($input['expiry_date'] ?? null, 'expiry_date', $errors, false, 'Expiry date')
                    ?? ($i['kind'] === 'patent' && $i['filing_date'] !== null ? (new DateTime($i['filing_date']))->modify('+20 years')->format('Y-m-d') : null);
            } elseif (in_array($to, ['refused', 'abandoned', 'lapsed'], true)) {
                $ipr['next_renewal_due'] = null;
            }
        }
        if ($kind === 'renewal') {
            if (!in_array($i['status'], ['filed', 'published', 'examined', 'granted'], true)) {
                $errors['event_kind'] = 'Renewals are for a filed or granted IPR.';
            }
            $ipr['next_renewal_due'] = $event['next_due'];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $event, $ipr, $i) {
            $this->model->lockRshSettings($actor['branch_id']);
            $this->model->insert(UniversityResearchModel::IPR_EVENTS, $event + ['ipr_id' => $id, 'created_by' => (int) $actor['id']]);
            if ($ipr !== []) {
                $this->model->update(UniversityResearchModel::IPRS, ['id' => $id], $ipr);
            }
            if ($i['kind'] === 'patent' && in_array($ipr['status'] ?? null, ['published', 'granted'], true)) {
                $this->keepPatentOutput($actor, $id);
            }
        });
        $this->log($actor, 'CREATE', $id, ['status' => $i['status']], $event + $ipr, 'IPR event recorded');

        return $this->ipr($actor, $id);
    }

    /** multipart {doc_kind?, title?} + file. Research cell or a staff inventor. */
    public function uploadDocument(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertRshReady($actor);
        $this->requireIpr($actor, $id);
        $this->assertIprEditor($actor, $id);
        $docId = $this->storeDocument($actor, 'ipr_id', $id, $input, $file);
        $this->log($actor, 'CREATE', $docId, [], ['ipr_id' => $id], 'IPR document uploaded');

        return self::presentDocument($this->model->row(UniversityResearchModel::DOCS, ['id' => $docId]));
    }

    /** Research cell. {licensee_id, licence_kind, signed_on, valid_to?, upfront_fee?, royalty_terms?} or {licence_id, end: true}. */
    public function saveLicence(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $i = $this->requireIpr($actor, $id);
        if (($input['licence_id'] ?? null) !== null) {
            $l = $this->model->row(UniversityResearchModel::LICENCES, ['id' => (int) self::id($input['licence_id']), 'ipr_id' => $id]);
            if ($l === null) {
                throw UniversityException::notFound('Licence not found.');
            }
            $this->model->update(UniversityResearchModel::LICENCES, ['id' => (int) $l['id']], ['status' => 'ended']);
            $this->log($actor, 'UPDATE', (int) $l['id'], ['status' => $l['status']], ['status' => 'ended'], 'IPR licence ended');

            return $this->ipr($actor, $id);
        }
        if (!in_array($i['status'], ['filed', 'published', 'examined', 'granted'], true)) {
            throw UniversityException::conflict('Only a filed or granted IPR can be licensed.', 'INVALID_STATUS');
        }
        $errors = [];
        $row = ['licence_kind' => $this->choice($input['licence_kind'] ?? null, ['exclusive', 'non_exclusive', 'assignment'], 'licence_kind', $errors, null, 'Licence kind'),
            'signed_on' => $this->date($input['signed_on'] ?? null, 'signed_on', $errors, true, 'Signed on'), 'valid_to' => $this->date($input['valid_to'] ?? null, 'valid_to', $errors, false, 'Valid to'),
            'royalty_terms' => $this->text($input['royalty_terms'] ?? null, 500, 'royalty_terms', $errors, false, 'Royalty terms')];
        $fee = $this->amountIn($input['upfront_fee'] ?? '0', 'upfront_fee', $errors, true, 'Upfront fee', true);
        $licensee = ($lid = self::id($input['licensee_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::AGENCIES, ['id' => $lid, 'fk_branchID' => $actor['branch_id']]);
        if ($licensee === null) {
            $errors['licensee_id'] = 'Choose the licensee (agency list).';
        }
        if ($row['signed_on'] !== null && $row['valid_to'] !== null && $row['valid_to'] < $row['signed_on']) {
            $errors['valid_to'] = 'Valid to must be on or after the signing date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $lid2 = $this->model->insert(UniversityResearchModel::LICENCES, $row + ['ipr_id' => $id, 'licensee_id' => $lid, 'upfront_fee' => self::rupees($fee), 'created_by' => (int) $actor['id']]);
        $this->log($actor, 'CREATE', $lid2, [], $row + ['ipr_id' => $id], 'IPR licence recorded');

        return $this->ipr($actor, $id);
    }

    /** Finance office. {licence_id, received_on?, amount, utr?, remarks?} */
    public function recordRoyalty(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $i = $this->requireIpr($actor, $id);
        $l = ($lid = self::id($input['licence_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::LICENCES, ['id' => $lid, 'ipr_id' => $id]);
        $errors = [];
        if ($l === null) {
            $errors['licence_id'] = 'Choose a licence of this IPR.';
        }
        $date = $this->date($input['received_on'] ?? ($this->today)(), 'received_on', $errors, true, 'Received on');
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors, true, 'Amount');
        $utr = $this->text($input['utr'] ?? null, 60, 'utr', $errors, false, 'UTR');
        $remarks = $this->text($input['remarks'] ?? null, 300, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $rid = $this->model->transaction(function () use ($actor, $i, $lid, $date, $amount, $utr, $remarks) {
            $this->model->lockRshSettings($actor['branch_id']);
            $rid = $this->model->insert(UniversityResearchModel::ROYALTIES, ['licence_id' => $lid, 'received_on' => $date, 'amount' => self::rupees($amount), 'utr' => $utr, 'remarks' => $remarks,
                'status' => 'posted', 'created_by' => (int) $actor['id']]);
            $posting = $this->adapter()->post($actor, ['source_module' => 'uni_rsh_royalty', 'document_id' => $rid, 'event' => 'received', 'date' => $date, 'voucher_type' => 'Receipt',
                'narration' => mb_substr('Royalty ' . ($i['application_no'] ?? ('IPR ' . $i['id'])) . ($utr ? ' UTR ' . $utr : ''), 0, 255),
                'lines' => [['role' => 'bank', 'entry_type' => 'Dr', 'amount' => self::rupees($amount)], ['role' => 'royalty_income', 'entry_type' => 'Cr', 'amount' => self::rupees($amount)]]]);
            $this->model->update(UniversityResearchModel::ROYALTIES, ['id' => $rid], ['posting_id' => $posting['posting_id']]);

            return $rid;
        });
        $this->log($actor, 'CREATE', $rid, [], ['ipr_id' => $id, 'amount' => self::rupees($amount)], 'Royalty receipt posted');

        return $this->ipr($actor, $id);
    }

    /** Finance office: a royalty receipt not yet distributed. */
    public function cancelRoyalty(array $actor, int $receiptId): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $r = $this->model->row(UniversityResearchModel::ROYALTIES, ['id' => $receiptId]);
        $l = $r === null ? null : $this->model->row(UniversityResearchModel::LICENCES, ['id' => (int) $r['licence_id']]);
        if ($l === null) {
            throw UniversityException::notFound('Royalty receipt not found.');
        }
        $this->requireIpr($actor, (int) $l['ipr_id']);
        $this->model->transaction(function () use ($actor, $receiptId) {
            $this->model->lockRshSettings($actor['branch_id']);
            $r = $this->model->row(UniversityResearchModel::ROYALTIES, ['id' => $receiptId], true);
            if ($r['status'] !== 'posted' || $r['distribution_id'] !== null) {
                throw UniversityException::conflict('Only a posted receipt not taken by a distribution can be cancelled.', 'INVALID_STATUS');
            }
            $rev = $this->adapter()->reverse($actor, 'uni_rsh_royalty', $receiptId, 'received', 'cancelled', ($this->today)(), 'Royalty receipt cancelled');
            $this->model->update(UniversityResearchModel::ROYALTIES, ['id' => $receiptId], ['status' => 'cancelled', 'cancel_posting_id' => $rev['posting_id']]);
        });
        $this->log($actor, 'UPDATE', $receiptId, ['status' => 'posted'], ['status' => 'cancelled'], 'Royalty receipt cancelled');

        return $this->ipr($actor, (int) $l['ipr_id']);
    }

    private function validateIpr(array $actor, array $input, ?array $old): array
    {
        $b = $actor['branch_id'];
        $errors = [];
        $row = ['kind' => $this->choice($input['kind'] ?? null, self::KINDS, 'kind', $errors, null, 'Kind'), 'title' => $this->text($input['title'] ?? null, 500, 'title', $errors, true, 'Title'),
            'field' => $this->text($input['field'] ?? null, 200, 'field', $errors, false, 'Field'),
            'applicant' => $this->choice($input['applicant'] ?? null, ['university', 'joint'], 'applicant', $errors, 'university', 'Applicant'),
            'joint_applicants' => $this->text($input['joint_applicants'] ?? null, 300, 'joint_applicants', $errors, false, 'Joint applicants'),
            'office' => $this->choice($input['office'] ?? null, ['india', 'pct', 'foreign'], 'office', $errors, 'india', 'Office'),
            'country' => $this->text($input['country'] ?? null, 60, 'country', $errors, false, 'Country'), 'project_id' => null];
        if ($old !== null && $row['kind'] !== $old['kind'] && $old['status'] !== 'drafted') {
            $errors['kind'] = 'The kind of a filed IPR cannot change.';
        }
        if ($row['applicant'] === 'joint' && $row['joint_applicants'] === null) {
            $errors['joint_applicants'] = 'Name the joint applicants.';
        }
        $unit = ($uid = self::id($input['org_unit_id'] ?? null)) === null ? null : $this->model->orgUnit($b, $uid);
        if ($unit === null) {
            $errors['org_unit_id'] = 'Choose the unit.';
        }
        $row['org_unit_id'] = $uid;
        if (($input['project_id'] ?? null) !== null && $input['project_id'] !== '') {
            $pid = self::id($input['project_id']);
            if ($pid === null || $this->model->finProject($b, $pid) === null) {
                $errors['project_id'] = 'Project not found.';
            }
            $row['project_id'] = $pid;
        }
        $s = $this->rshSettings($b);
        $row['inventor_pct'] = $this->isCell($actor) ? $this->pctIn($input['inventor_pct'] ?? null, 'inventor_pct', $errors, $old['inventor_pct'] ?? $s['royalty_inventor_pct'], 'Inventors share %')
            : ($old['inventor_pct'] ?? $s['royalty_inventor_pct']);
        $list = $input['inventors'] ?? null;
        $out = [];
        $total = 0;
        $staff = [];
        if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > 30) {
            $errors['inventors'] = 'Inventors: a list of {staff_id | student_id | external_name, share_pct}.';
        } else {
            foreach ($list as $n => $v) {
                $v = is_array($v) ? $v : [];
                $x = ['inventor_order' => $n + 1, 'staff_id' => null, 'student_id' => null, 'external_name' => null];
                if (($v['staff_id'] ?? null) !== null && $v['staff_id'] !== '') {
                    $sid = self::id($v['staff_id']);
                    if ($sid === null || $this->model->staff($b, $sid) === null || isset($staff[$sid])) {
                        $errors["inventors.$n.staff_id"] = 'Choose a staff member (once).';
                        continue;
                    }
                    $staff[$sid] = true;
                    $x['staff_id'] = $sid;
                } elseif (($v['student_id'] ?? null) !== null && $v['student_id'] !== '') {
                    $stid = self::id($v['student_id']);
                    if ($stid === null || $this->model->student($stid) === null) {
                        $errors["inventors.$n.student_id"] = 'Choose a student.';
                        continue;
                    }
                    $x['student_id'] = $stid;
                } else {
                    $x['external_name'] = $this->text($v['external_name'] ?? null, 200, "inventors.$n.external_name", $errors, true, 'Name');
                }
                $share = $this->decimal($v['share_pct'] ?? '0', 2, '100', "inventors.$n.share_pct", $errors, true, 'Share %');
                $x['share_pct'] = $share;
                $total += $share === null ? 0 : self::scaled($share, 2);
                $out[] = $x;
            }
            if (!isset($errors['inventors']) && $total !== 10000) {
                $errors['inventors'] = 'Shares add up to ' . self::hundredths($total) . '; they must add up to 100.';
            }
            if ($staff === []) {
                $errors['inventors'] = 'At least one inventor must be a staff member.';
            } elseif (!$this->isCell($actor) && (!empty($actor['is_admin']) || !isset($staff[(int) $actor['id']]))) {
                $errors['inventors'] = 'You must be one of the inventors (the research cell can enter any IPR).';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$row, $out];
    }

    private function replaceInventors(int $id, array $inventors): void
    {
        $this->model->delete(UniversityResearchModel::INVENTORS, ['ipr_id' => $id]);
        foreach ($inventors as $v) {
            $this->model->insert(UniversityResearchModel::INVENTORS, $v + ['ipr_id' => $id]);
        }
    }

    private function keepPatentOutput(array $actor, int $id): void
    {
        $i = $this->model->row(UniversityResearchModel::IPRS, ['id' => $id]);
        $authors = [];
        foreach ($this->model->inventors($id) as $n => $v) {
            $authors[] = ['staff_id' => $v['staff_id'] === null ? null : (int) $v['staff_id'],
                'external_name' => $v['staff_id'] !== null ? null : ($v['student_id'] !== null ? $v['student_name'] : $v['external_name']), 'author_role' => $n === 0 ? 'first' : 'co'];
        }
        $date = $i['grant_date'] ?? $i['publication_date'] ?? $i['filing_date'] ?? ($this->today)();
        $venue = ['india' => 'Indian Patent Office', 'pct' => 'PCT', 'foreign' => 'Patent office ' . ($i['country'] ?? '')][$i['office']] . ($i['application_no'] ? ' ' . $i['application_no'] : '');
        $this->keepOutput($actor, 'ipr_id', $id, 'patent', $i['title'], $venue . ($i['status'] === 'granted' ? ' (granted ' . $i['grant_no'] . ')' : ' (published)'), min($date, ($this->today)()), null, $authors);
    }

    private function requireIpr(array $actor, int $id): array
    {
        foreach ($this->model->iprs($actor['branch_id'], $this->listScope($actor)) as $i) {
            if ((int) $i['id'] === $id) {
                return $i;
            }
        }
        throw UniversityException::notFound('IPR not found.');
    }

    private function assertIprEditor(array $actor, int $id): void
    {
        if (!$this->isCell($actor) && (!empty($actor['is_admin']) || $this->model->count(UniversityResearchModel::INVENTORS, ['ipr_id' => $id, 'staff_id' => (int) $actor['id']]) === 0)) {
            throw new UniversityException(403, 'Only a staff inventor or the research cell can do this.', 'FORBIDDEN');
        }
    }

    private function presentIpr(array $i, bool $detail): array
    {
        $out = ['id' => (int) $i['id'], 'kind' => $i['kind'], 'title' => $i['title'], 'field' => $i['field'], 'org_unit_id' => (int) $i['org_unit_id'], 'unit_name' => $i['unit_name'] ?? null,
            'applicant' => $i['applicant'], 'joint_applicants' => $i['joint_applicants'], 'office' => $i['office'], 'country' => $i['country'], 'application_no' => $i['application_no'],
            'filing_date' => $i['filing_date'], 'publication_date' => $i['publication_date'], 'grant_no' => $i['grant_no'], 'grant_date' => $i['grant_date'], 'expiry_date' => $i['expiry_date'],
            'next_renewal_due' => $i['next_renewal_due'], 'status' => $i['status'], 'project_id' => $i['project_id'] === null ? null : (int) $i['project_id'], 'inventor_pct' => $i['inventor_pct']];
        if ($detail) {
            $id = (int) $i['id'];
            $out += ['inventors' => array_map(static fn ($v) => ['inventor_order' => (int) $v['inventor_order'], 'staff_id' => $v['staff_id'] === null ? null : (int) $v['staff_id'],
                    'student_id' => $v['student_id'] === null ? null : (int) $v['student_id'],
                    'name' => $v['staff_id'] !== null ? $v['staff_name'] : ($v['student_id'] !== null ? $v['student_name'] : $v['external_name']), 'share_pct' => $v['share_pct']], $this->model->inventors($id)),
                'events' => array_map(static fn ($e) => ['id' => (int) $e['id'], 'event_kind' => $e['event_kind'], 'status_to' => $e['status_to'], 'event_date' => $e['event_date'], 'ref_no' => $e['ref_no'],
                    'amount' => $e['amount'], 'next_due' => $e['next_due'], 'remarks' => $e['remarks'], 'document_id' => $e['document_id'] === null ? null : (int) $e['document_id']],
                    $this->model->rows(UniversityResearchModel::IPR_EVENTS, ['ipr_id' => $id], 'event_date ASC, id ASC')),
                'licences' => array_map(static fn ($l) => ['id' => (int) $l['id'], 'licensee_id' => (int) $l['licensee_id'], 'licence_kind' => $l['licence_kind'], 'signed_on' => $l['signed_on'],
                    'valid_to' => $l['valid_to'], 'upfront_fee' => $l['upfront_fee'], 'royalty_terms' => $l['royalty_terms'], 'status' => $l['status']],
                    $this->model->rows(UniversityResearchModel::LICENCES, ['ipr_id' => $id])),
                'royalties' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'licence_id' => (int) $r['licence_id'], 'received_on' => $r['received_on'], 'amount' => $r['amount'], 'utr' => $r['utr'],
                    'status' => $r['status'], 'distribution_id' => $r['distribution_id'] === null ? null : (int) $r['distribution_id']], $this->model->royaltyReceipts($id)),
                'output_id' => $this->model->generatedOutput('ipr_id', $id),
                'documents' => array_map([self::class, 'presentDocument'], $this->model->projectDocuments('ipr_id', $id))];
        }

        return $out;
    }
}
