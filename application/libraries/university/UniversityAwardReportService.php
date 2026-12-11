<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAwardSupport.php';
require_once __DIR__ . '/UniversityAwardDocumentService.php';

/**
 * NAD-DigiLocker upload batches (U6-Q11) and U6 reports.
 *
 * Provider "manual": a batch for an award list or a convocation lists each
 * awarded award with its degree (else provisional) certificate; the exam
 * office downloads the award-data CSV (columns from settings nad_columns) and
 * a ZIP of the PDFs, uploads them on the NAD portal, records the portal
 * reference, then confirms or fails each item from the portal's answer. Only
 * confirmed items count as "in DigiLocker" anywhere.
 */
class UniversityAwardReportService
{
    use UniversityAwardSupport;

    public const DEFAULT_NAD_COLUMNS = ['REGN_NO' => 'enrolment_no', 'ABC_ACCOUNT_ID' => 'abc_id', 'APAAR_ID' => 'apaar_id', 'CNAME' => 'name', 'FNAME' => 'father_name',
        'MNAME' => 'mother_name', 'GENDER' => 'gender', 'DOB' => 'dob', 'COURSE_NAME' => 'programme_name', 'COURSE_CODE' => 'programme_code', 'AWARD_NAME' => 'award_name',
        'STREAM' => 'specialization', 'CGPA' => 'cgpa', 'PERCENT' => 'percentage', 'DIVISION' => 'division', 'YEAR' => 'completed_on', 'DOI' => 'awarded_on', 'CERT_NO' => 'serial_no'];
    public const REPORTS = ['register', 'documents', 'requests', 'clearance', 'convocation', 'graduates'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;
    private ?UniversityAwardDocumentService $docs;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?UniversityAwardDocumentService $docs = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->docs = $docs;
        $this->auditModule = 'UniversityAwards';
    }

    // ---------------------------------------------------------------- NAD

    public function batches(array $actor): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);

        return array_map(fn ($b) => $this->presentBatch($b, false), $this->model->rows(UniversityAwardModel::NAD_BATCHES, ['fk_branchID' => $actor['branch_id']], 'id DESC'));
    }

    private function presentBatch(array $b, bool $items): array
    {
        $rows = $this->model->nadItems((int) $b['id']);
        $out = ['id' => (int) $b['id'], 'batch_no' => $b['batch_no'], 'provider' => $b['provider'], 'list_id' => self::intOrNull($b['list_id']), 'convocation_id' => self::intOrNull($b['convocation_id']),
            'status' => $b['status'], 'portal_reference' => $b['portal_reference'], 'exported_at' => $b['exported_at'], 'uploaded_at' => $b['uploaded_at'],
            'counts' => array_count_values(array_column($rows, 'status')) + ['total' => count($rows)]];
        if ($items) {
            $out['items'] = array_map(static fn ($i) => ['id' => (int) $i['id'], 'award_id' => (int) $i['award_id'], 'enrolment_no' => $i['enrolment_no'], 'name' => $i['name_printed'],
                'award_name' => $i['award_name'], 'document_id' => self::intOrNull($i['document_id']), 'serial_no' => $i['serial_no'], 'status' => $i['status'], 'error' => $i['error'],
                'portal_ref' => $i['portal_ref'], 'confirmed_at' => $i['confirmed_at']], $rows);
        }

        return $out;
    }

    public function batch(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);

        return $this->presentBatch($this->requireBatch($actor, $id), true);
    }

    private function requireBatch(array $actor, $id, bool $lock = false): array
    {
        $bid = self::id($id);
        $b = $bid === null ? null : $this->model->row(UniversityAwardModel::NAD_BATCHES, ['id' => $bid, 'fk_branchID' => $actor['branch_id']], $lock);
        if ($b === null) {
            throw UniversityException::notFound('NAD batch not found.');
        }

        return $b;
    }

    /** {list_id | convocation_id} — exam office. Awards already confirmed in NAD are left out. */
    public function createBatch(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $b = $actor['branch_id'];
        $listId = self::id($input['list_id'] ?? null);
        $convId = self::id($input['convocation_id'] ?? null);
        if (($listId === null) === ($convId === null)) {
            throw UniversityException::validation(['list_id' => 'Send either list_id or convocation_id.']);
        }
        if ($listId !== null) {
            $l = $this->model->row(UniversityAwardModel::LISTS, ['id' => $listId, 'fk_branchID' => $b]);
            if ($l === null || $l['status'] !== 'approved') {
                throw UniversityException::validation(['list_id' => 'Choose an approved award list.']);
            }
            $awards = $this->model->awards($b, ['list_id' => $listId, 'status' => 'awarded']);
        } else {
            if ($this->model->row(UniversityAwardModel::CONVOCATIONS, ['id' => $convId, 'fk_branchID' => $b]) === null) {
                throw UniversityException::validation(['convocation_id' => 'Choose a convocation.']);
            }
            $ids = array_map(static fn ($g) => (int) $g['award_id'], $this->model->registrations($convId, ['status' => 'confirmed']));
            $awards = $this->model->awards($b, ['ids' => $ids, 'status' => 'awarded']);
        }
        $confirmed = $this->model->nadConfirmed(array_map(static fn ($w) => (int) $w['id'], $awards));
        $awards = array_values(array_filter($awards, static fn ($w) => !in_array((int) $w['id'], $confirmed, true)));
        if ($awards === []) {
            throw UniversityException::conflict('There is no awarded award left to upload.', 'NOTHING_TO_UPLOAD');
        }
        $id = $this->model->transaction(function () use ($actor, $b, $listId, $convId, $awards) {
            $this->model->lockAwdSettings($b);
            $id = $this->model->insert(UniversityAwardModel::NAD_BATCHES, ['fk_branchID' => $b, 'batch_no' => $this->takeAwdNo($b, 'nad'), 'list_id' => $listId, 'convocation_id' => $convId,
                'created_by' => (int) $actor['id']]);
            foreach ($awards as $w) {
                $doc = $this->model->validDocument((int) $w['student_academic_id'], (int) $w['id'], 'degree') ?? $this->model->validDocument((int) $w['student_academic_id'], (int) $w['id'], 'provisional');
                $this->model->insert(UniversityAwardModel::NAD_ITEMS, ['batch_id' => $id, 'award_id' => (int) $w['id'], 'document_id' => $doc === null ? null : (int) $doc['id'],
                    'updated_by' => (int) $actor['id']]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['awards' => count($awards)], 'NAD batch created');

        return $this->batch($actor, $id);
    }

    /** CSV of the award data (pending and exported items); marks them exported — exam office. */
    public function csv(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $b = $this->requireBatch($actor, $id);
        $s = $this->awdSettings($actor['branch_id']);
        $map = $s['nad_columns'] === null ? self::DEFAULT_NAD_COLUMNS : (array) json_decode((string) $s['nad_columns'], true);
        $rows = array_filter($this->model->nadItems($id), static fn ($i) => in_array($i['status'], ['pending', 'exported', 'failed'], true));
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_keys($map));
        foreach ($rows as $i) {
            $values = ['enrolment_no' => $i['enrolment_no'], 'abc_id' => $i['abc_id'], 'apaar_id' => $i['apaar_id'], 'name' => $i['name_printed'], 'father_name' => $i['father_name'],
                'mother_name' => $i['mother_name'], 'gender' => $i['gender'], 'dob' => $i['dob'], 'programme_name' => $i['programme_name'], 'programme_code' => $i['programme_code'],
                'award_name' => $i['award_name'], 'award_level' => $i['award_level'], 'specialization' => $i['specialization'], 'cgpa' => $i['cgpa'], 'percentage' => $i['percentage'],
                'division' => $i['division_name'], 'completed_on' => $i['completed_on'], 'awarded_on' => $i['awarded_on'], 'notification_no' => null, 'serial_no' => $i['serial_no']];
            fputcsv($out, array_map(static fn ($f) => $values[$f] ?? '', array_values($map)));
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        $this->markExported($actor, $b, array_map(static fn ($i) => (int) $i['id'], $rows));

        return ['filename' => 'nad-' . preg_replace('/[^A-Za-z0-9-]+/', '-', $b['batch_no']) . '.csv', 'csv' => $csv];
    }

    /** ZIP of the document PDFs named by serial — exam office. */
    public function zip(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $b = $this->requireBatch($actor, $id);
        if ($this->docs === null) {
            throw new RuntimeException('Document service not configured.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'nad');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the ZIP file.');
        }
        $n = 0;
        foreach ($this->model->nadItems($id) as $i) {
            if ($i['document_id'] !== null && in_array($i['status'], ['pending', 'exported', 'failed'], true)) {
                $zip->addFromString(preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $i['serial_no']) . '.pdf', $this->docs->pdfBytes($actor['branch_id'], (int) $i['document_id']));
                $n++;
            }
        }
        if ($n === 0) {
            $zip->addFromString('README.txt', 'No document to upload in this batch.');
        }
        $zip->close();
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return ['filename' => 'nad-' . preg_replace('/[^A-Za-z0-9-]+/', '-', $b['batch_no']) . '.zip', 'zip' => $content, 'files' => $n];
    }

    private function markExported(array $actor, array $b, array $itemIds): void
    {
        $this->model->transaction(function () use ($actor, $b, $itemIds) {
            $this->model->lockAwdSettings($actor['branch_id']);
            foreach ($itemIds as $iid) {
                $this->model->db->query('UPDATE ' . UniversityAwardModel::NAD_ITEMS . " SET status = 'exported', error = NULL, updated_by = ? WHERE id = ? AND status IN ('pending','failed')",
                    [(int) $actor['id'], $iid]);
            }
            if ($b['status'] === 'draft') {
                $this->model->update(UniversityAwardModel::NAD_BATCHES, ['id' => (int) $b['id']], ['status' => 'exported', 'exported_at' => ($this->now)()]);
            }
        });
    }

    /** {portal_reference} — exam office says the exported items were uploaded on the portal. */
    public function markUploaded(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $errors = [];
        $ref = $this->text($input['portal_reference'] ?? null, 100, 'portal_reference', $errors, true, 'Portal reference');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $ref) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $b = $this->requireBatch($actor, $id, true);
            if (!in_array($b['status'], ['exported', 'uploaded'], true)) {
                throw UniversityException::conflict('Export the batch (CSV) first.', 'INVALID_STATUS');
            }
            $this->model->db->query('UPDATE ' . UniversityAwardModel::NAD_ITEMS . " SET status = 'uploaded', updated_by = ? WHERE batch_id = ? AND status = 'exported'", [(int) $actor['id'], $id]);
            $this->model->update(UniversityAwardModel::NAD_BATCHES, ['id' => $id], ['status' => 'uploaded', 'portal_reference' => $ref, 'uploaded_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['portal_reference' => $ref], 'NAD batch uploaded');

        return $this->batch($actor, $id);
    }

    /** {item_ids, outcome: confirmed|failed, error? (failed), portal_ref?} — exam office records the portal's answer for uploaded items. */
    public function itemOutcome(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $ids = self::idList($input['item_ids'] ?? null, 'item_ids', 2000);
        $errors = [];
        $outcome = $this->choice($input['outcome'] ?? null, ['confirmed', 'failed'], 'outcome', $errors, null, 'Outcome');
        $error = $this->text($input['error'] ?? null, 500, 'error', $errors, $outcome === 'failed', 'Error');
        $ref = $this->text($input['portal_ref'] ?? null, 100, 'portal_ref', $errors, false, 'Portal reference');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $ids, $outcome, $error, $ref) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $this->requireBatch($actor, $id, true);
            foreach ($ids as $iid) {
                $i = $this->model->row(UniversityAwardModel::NAD_ITEMS, ['id' => $iid, 'batch_id' => $id], true);
                if ($i === null || $i['status'] !== 'uploaded') {
                    throw UniversityException::conflict('Item ' . $iid . ' is not uploaded; only uploaded items get the portal\'s answer.', 'INVALID_STATUS');
                }
                $this->model->update(UniversityAwardModel::NAD_ITEMS, ['id' => $iid], ['status' => $outcome, 'error' => $outcome === 'failed' ? $error : null, 'portal_ref' => $ref,
                    'confirmed_at' => $outcome === 'confirmed' ? ($this->now)() : null, 'updated_by' => (int) $actor['id']]);
                $w = $this->model->row(UniversityAwardModel::AWARDS, ['id' => (int) $i['award_id']]);
                $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'nad_' . $outcome, UniversityAwardModel::NAD_ITEMS, $iid, ['error' => $error]);
            }
            if ($this->model->db->where('batch_id', $id)->where_in('status', ['pending', 'exported', 'uploaded', 'failed'])->count_all_results(UniversityAwardModel::NAD_ITEMS) === 0) {
                $this->model->update(UniversityAwardModel::NAD_BATCHES, ['id' => $id], ['status' => 'closed']);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['items' => $ids, 'outcome' => $outcome], 'NAD items ' . $outcome);

        return $this->batch($actor, $id);
    }

    // ---------------------------------------------------------------- reports

    /** {name: register|documents|requests|clearance|convocation|graduates, from?, to?, convocation_id?, programme_id?} — the offices. */
    public function report(array $actor, string $name, array $f): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $b = $actor['branch_id'];
        $db = $this->model->db;
        $from = isset($f['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f['from']) ? (string) $f['from'] : null;
        $to = isset($f['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f['to']) ? (string) $f['to'] : null;
        switch ($name) {
            case 'register':
                $filters = ['status' => 'awarded'];
                if (isset($f['programme_id']) && self::id($f['programme_id']) !== null) {
                    $filters['programme_id'] = self::id($f['programme_id']);
                }
                $rows = array_filter($this->model->awards($b, $filters, 10000), static fn ($w) => ($from === null || $w['awarded_on'] >= $from) && ($to === null || $w['awarded_on'] <= $to));

                return ['rows' => array_values(array_map(static fn ($w) => ['award_id' => (int) $w['id'], 'enrolment_no' => $w['enrolment_no'], 'name' => $w['name_printed'],
                    'programme_code' => $w['programme_code'], 'award_level' => $w['award_level'], 'award_name' => $w['award_name'], 'cgpa' => $w['cgpa'], 'division' => $w['division_name'],
                    'notification_no' => $w['notification_no'], 'awarded_on' => $w['awarded_on']], $rows))];
            case 'documents':
                $db->select('kind, status, is_duplicate, COUNT(*) AS n', false)->where('fk_branchID', $b);
                if ($from !== null) {
                    $db->where('issued_at >=', $from . ' 00:00:00');
                }
                if ($to !== null) {
                    $db->where('issued_at <=', $to . ' 23:59:59');
                }

                return ['rows' => array_map(static fn ($r) => ['kind' => $r['kind'], 'status' => $r['status'], 'duplicate' => (int) $r['is_duplicate'] === 1, 'count' => (int) $r['n']],
                    $db->group_by(['kind', 'status', 'is_duplicate'])->order_by('kind')->get(UniversityAwardModel::DOCS)->result_array())];
            case 'requests':
                return ['rows' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'request_no' => $r['request_no'], 'kind' => $r['kind'], 'status' => $r['status'],
                    'enrolment_no' => $r['enrolment_no'], 'student_name' => $r['student_name'], 'submitted_at' => $r['submitted_at'], 'fee_amount' => $r['fee_amount']],
                    array_values(array_filter($this->model->requests($b, [], 5000), static fn ($r) => in_array($r['status'], ['submitted', 'in_approval', 'approved'], true))))];
            case 'clearance':
                return ['rows' => array_map(static fn ($r) => ['section_code' => $r['code'], 'section_name' => $r['name'], 'pending' => (int) $r['pending'], 'objection' => (int) $r['objection']],
                    $db->select("s.code, s.name, SUM(i.status = 'pending') AS pending, SUM(i.status = 'objection') AS objection", false)->from(UniversityAwardModel::CLEARANCE_ITEMS . ' i')
                        ->join(UniversityAwardModel::SECTIONS . ' s', 's.id = i.section_id')->join(UniversityAwardModel::CLEARANCES . ' c', 'c.id = i.clearance_id')
                        ->where('c.fk_branchID', $b)->where('c.status', 'open')->group_by(['s.id', 's.code', 's.name'])->order_by('s.sort_order')->get()->result_array())];
            case 'convocation':
                $cid = self::id($f['convocation_id'] ?? null);
                if ($cid === null || $this->model->row(UniversityAwardModel::CONVOCATIONS, ['id' => $cid, 'fk_branchID' => $b]) === null) {
                    throw UniversityException::validation(['convocation_id' => 'Choose a convocation.']);
                }
                $regs = $this->model->registrations($cid, ['live' => true]);
                $by = [];
                foreach ($regs as $g) {
                    $k = $g['programme_code'];
                    $by[$k] ??= ['programme_code' => $k, 'in_person' => 0, 'absentia' => 0, 'confirmed' => 0, 'attended' => 0, 'handed_over' => 0, 'posted' => 0, 'collected' => 0, 'pending' => 0];
                    $by[$k][$g['mode']]++;
                    $by[$k]['confirmed'] += $g['status'] === 'confirmed' ? 1 : 0;
                    $by[$k]['attended'] += (int) $g['attended'] === 1 ? 1 : 0;
                    $by[$k][$g['degree_status']]++;
                }

                return ['rows' => array_values($by), 'gowns_not_returned' => count(array_filter($regs, static fn ($g) => $g['gown_issued_at'] !== null && $g['gown_returned_at'] === null))];
            case 'graduates':
                $db->select('p.level, w.award_level, st.gender, YEAR(w.awarded_on) AS year, COUNT(*) AS n', false)->from(UniversityAwardModel::AWARDS . ' w')
                    ->join('uni_programmes p', 'p.id = w.programme_id')->join('students st', 'st.id = w.student_id')->where('w.fk_branchID', $b)->where('w.status', 'awarded');
                if ($from !== null) {
                    $db->where('w.awarded_on >=', $from);
                }
                if ($to !== null) {
                    $db->where('w.awarded_on <=', $to);
                }

                return ['rows' => array_map(static fn ($r) => ['programme_level' => $r['level'], 'award_level' => $r['award_level'], 'gender' => $r['gender'], 'year' => (int) $r['year'],
                    'count' => (int) $r['n']], $db->group_by(['p.level', 'w.award_level', 'st.gender', 'YEAR(w.awarded_on)'])->order_by('year', 'DESC')->get()->result_array())];
        }
        throw UniversityException::notFound('Unknown report. Reports: ' . implode(', ', self::REPORTS) . '.');
    }
}
