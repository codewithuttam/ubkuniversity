<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';

/**
 * U11a profiles: the career profile of a staff member, qualifications,
 * nominees, documents and the service book (U11-Q2, Q3, Q10). Before going
 * live HR sets the pay on the profile; afterwards pay, level and designation
 * change only through pay changes (UniversityFacultyPayService).
 */
class UniversityFacultyProfileService
{
    use UniversityFacultySupport;

    private const MANUAL_EVENTS = ['appointment', 'confirmation', 'designation_change', 'transfer', 'training', 'penalty', 'qualification', 'other', 'correction'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;
    private ?string $fileRoot;
    /** @var object|null renderer with render(string $html): string (CertificatePdfService) */
    private $pdf;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?string $fileRoot = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->pdf = $pdf;
    }

    // --------------------------------------------------------------- profiles

    /** Filters: cadre, employment_type, status, org_unit_id, level_id, q. HR and IQAC see all; others the profiles of their scope units. */
    public function profiles(array $actor, array $filters): array
    {
        $this->assertFacReady($actor);
        $where = [];
        foreach (['cadre' => ['teaching', 'non_teaching', 'other'], 'employment_type' => ['regular', 'contract', 'guest', 'adhoc'], 'status' => ['active', 'separated']] as $k => $allowed) {
            if (in_array($filters[$k] ?? null, $allowed, true)) {
                $where[$k] = $filters[$k];
            }
        }
        foreach (['org_unit_id', 'level_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $where[$k] = $v;
            }
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $where['q'] = mb_substr(trim($filters['q']), 0, 60);
        }
        if (!$this->isIqac($actor)) {
            $units = $this->scopeUnits($actor);
            if ($units === []) {
                throw new UniversityException(403, 'You have no access to faculty profiles (my-fac-profile shows your own).', 'FORBIDDEN');
            }
            $where['unit_ids'] = $units;
        }

        return array_map(fn ($p) => $this->presentRow($p), $this->model->profiles($actor['branch_id'], $where));
    }

    /** Active staff whose designation is mapped to the teaching cadre (or any staff with ?all=1) without a profile. */
    public function missing(array $actor, array $filters): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $all = self::flag($filters['all'] ?? null) === 1;
        $out = [];
        foreach ($this->model->staffOverview($actor['branch_id']) as $r) {
            if ($r['status'] === 'Active' && $r['profile_id'] === null && ($all || $r['map_cadre'] === 'teaching')) {
                $out[] = ['staff_id' => (int) $r['id'], 'employee_id' => $r['employee_id'], 'name' => trim($r['name'] . ' ' . $r['surname']), 'designation_id' => (int) $r['designation'] ?: null,
                    'designation_name' => $r['designation_name'], 'cadre' => $r['map_cadre'], 'date_of_joining' => $r['date_of_joining'], 'payroll_basic' => $r['payroll_basic']];
            }
        }

        return $out;
    }

    public function profile(array $actor, int $staffId): array
    {
        $this->assertFacReady($actor);

        return $this->detail($actor, $this->requireProfile($actor, $staffId));
    }

    public function myProfile(array $actor): array
    {
        $this->assertFacReady($actor);

        return $this->detail($actor, $this->ownProfile($actor));
    }

    /**
     * {staff_id, cadre?, employment_type?, org_unit_id?, appointment_date?, probation_end?, confirmation_date?, level_id?, cell_no?, basic_pay?, level_since?,
     *  academic_stage?, next_increment_date?, highest_qualification?, phd_awarded_on?, net_set?, vidwan_id?, irins_id?, orcid?, scopus_id?, google_scholar?,
     *  pension_scheme?, pran?, gpf_no?, cpf_epf_no?, superannuation_age?}
     * Once live, the basic pay must equal the payroll basic pay, and an opening service book entry is written.
     */
    public function create(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $staffId = self::id($input['staff_id'] ?? null);
        $staff = $staffId === null ? null : $this->model->staff($branch, $staffId);
        if ($staff === null) {
            throw UniversityException::validation(['staff_id' => 'Choose a staff member of this institution.']);
        }
        $designation = ctype_digit((string) $staff['designation']) ? (int) $staff['designation'] : 0;
        $map = $designation > 0 ? $this->model->row(UniversityFacultyModel::DESIGNATION_MAP, ['designation_id' => $designation]) : null;
        $settings = $this->facSettings($branch);
        $defaults = ['cadre' => $map['cadre'] ?? null, 'appointment_date' => self::validDate($staff['date_of_joining']), 'academic_stage' => $map['academic_stage'] ?? null,
            'level_id' => $map['default_level_id'] ?? null];
        $row = $this->validate($actor, $input + array_filter($defaults, static fn ($v) => $v !== null), null, $settings, $staff);
        $id = $this->model->transaction(function () use ($actor, $branch, $staffId, $row, $settings) {
            $this->model->lockSettings($branch);
            if ($this->model->profile($branch, $staffId, true) !== null) {
                throw UniversityException::conflict('This staff member already has a profile.', 'PROFILE_EXISTS');
            }
            if ((int) $settings['is_live'] === 1) {
                $payroll = $this->model->payrollRow($staffId);
                if ($payroll !== null && self::dbPaise($payroll['basic_pay']) !== self::dbPaise($row['basic_pay'])) {
                    throw UniversityException::conflict('The basic pay (' . $row['basic_pay'] . ') differs from the payroll basic pay (' . $payroll['basic_pay'] . '). Faculty career is live, so they must match when the profile is made.', 'BASIC_MISMATCH');
                }
            }
            $this->model->insert(UniversityFacultyModel::PROFILES, $row + ['staff_id' => $staffId, 'fk_branchID' => $branch, 'created_by' => (int) $actor['id']]);
            if ((int) $settings['is_live'] === 1) {
                $p = $this->model->profile($branch, $staffId);
                $cell = $p['cell_id'] === null ? null : $this->model->cell((int) $p['cell_id']);
                $staff = $this->model->staff($branch, $staffId);
                $d = ctype_digit((string) $staff['designation']) && (int) $staff['designation'] > 0 && $this->model->designation($branch, (int) $staff['designation']) !== null ? (int) $staff['designation'] : null;
                $this->addEvent($actor, $p, 'opening', ($this->today)(), ['to_level_id' => $p['level_id'], 'to_cell_no' => $cell['cell_no'] ?? null, 'to_basic' => $p['basic_pay'],
                    'to_designation_id' => $d, 'to_unit_id' => $p['org_unit_id'], 'detail' => 'Opening entry when the profile was made.']);
            }

            return $staffId;
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Faculty profile created');

        return $this->profile($actor, $id);
    }

    /** Same fields as create (except staff_id). Once live, pay fields (level_id, cell_no, basic_pay, level_since, academic_stage) change only through pay changes. */
    public function update(array $actor, int $staffId, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $old = $this->requireProfile($actor, $staffId);
        $settings = $this->facSettings($branch);
        if ((int) $settings['is_live'] === 1) {
            $pay = array_values(array_intersect(array_keys($input), ['level_id', 'cell_no', 'basic_pay', 'level_since', 'academic_stage']));
            if ($pay !== []) {
                throw UniversityException::conflict('Faculty career is live: ' . implode(', ', $pay) . ' change only through a pay change (pay-changes) or CAS.', 'PAY_CHANGE_NEEDED');
            }
        }
        $staff = $this->model->staff($branch, $staffId);
        $current = $old;
        $current['cell_no'] = $old['cell_id'] === null ? null : ($this->model->cell((int) $old['cell_id'])['cell_no'] ?? null);
        $row = $this->validate($actor, $input + array_intersect_key($current, array_flip(['cadre', 'employment_type', 'org_unit_id', 'appointment_date', 'probation_end', 'confirmation_date',
            'level_id', 'cell_no', 'basic_pay', 'level_since', 'academic_stage', 'next_increment_date', 'highest_qualification', 'phd_awarded_on', 'net_set', 'vidwan_id', 'irins_id', 'orcid',
            'scopus_id', 'google_scholar', 'pension_scheme', 'pran', 'gpf_no', 'cpf_epf_no', 'superannuation_age'])), $old, $settings, $staff);
        $this->model->transaction(function () use ($actor, $branch, $staffId, $row) {
            $this->model->lockSettings($branch);
            $this->model->profile($branch, $staffId, true);
            $this->model->update(UniversityFacultyModel::PROFILES, ['staff_id' => $staffId], $row + ['updated_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'UPDATE', $staffId, array_intersect_key($old, $row), $row, 'Faculty profile updated');

        return $this->profile($actor, $staffId);
    }

    /** My research and pension IDs: {vidwan_id, irins_id, orcid, scopus_id, google_scholar} only. */
    public function updateMyIds(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $p = $this->ownProfile($actor);
        $errors = [];
        $row = [];
        foreach ([['vidwan_id', 60], ['irins_id', 60], ['orcid', 30], ['scopus_id', 30], ['google_scholar', 100]] as [$k, $max]) {
            if (array_key_exists($k, $input)) {
                $row[$k] = $this->text($input[$k], $max, $k, $errors, false, $k);
            }
        }
        if (isset($row['orcid']) && !preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/', $row['orcid'])) {
            $errors['orcid'] = 'ORCID: 0000-0000-0000-0000.';
        }
        if ($errors !== [] || $row === []) {
            throw UniversityException::validation($errors ?: ['ids' => 'Send at least one ID.']);
        }
        $this->model->update(UniversityFacultyModel::PROFILES, ['staff_id' => (int) $p['staff_id']], $row + ['updated_by' => (int) $actor['id']]);
        $this->log($actor, 'UPDATE', (int) $p['staff_id'], array_intersect_key($p, $row), $row, 'Research IDs updated by the staff member');

        return $this->myProfile($actor);
    }

    // ------------------------------------------------------- qualifications

    /** {degree_level, degree, subject?, university?, year?, result?, document_id?} — HR, or the staff member for their own (unverified). */
    public function addQualification(array $actor, int $staffId, array $input): array
    {
        $this->assertFacReady($actor);
        $p = $this->requireProfile($actor, $staffId);
        if (!$this->isHr($actor) && !$this->isSelf($actor, $staffId)) {
            throw new UniversityException(403, 'Only HR or the staff member can add qualifications.', 'FORBIDDEN');
        }
        $errors = [];
        $row = ['degree_level' => $this->choice($input['degree_level'] ?? null, ['phd', 'mphil', 'pg_professional', 'pg', 'ug', 'diploma', 'net_set', 'other'], 'degree_level', $errors, null, 'Degree level'),
            'degree' => $this->text($input['degree'] ?? null, 150, 'degree', $errors, true, 'Degree'),
            'subject' => $this->text($input['subject'] ?? null, 150, 'subject', $errors, false, 'Subject'),
            'university' => $this->text($input['university'] ?? null, 200, 'university', $errors, false, 'University'),
            'year' => ($input['year'] ?? null) === null || $input['year'] === '' ? null : $this->intIn($input['year'], 1950, (int) substr(($this->today)(), 0, 4), 'year', $errors, 'Year'),
            'result' => $this->text($input['result'] ?? null, 50, 'result', $errors, false, 'Result'),
            'document_id' => $this->documentId($p, $input['document_id'] ?? null, $errors)];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insert(UniversityFacultyModel::QUALIFICATIONS, $row + ['staff_id' => $staffId, 'created_by' => (int) $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], $row + ['staff_id' => $staffId], 'Qualification added');

        return $this->profile($actor, $staffId);
    }

    public function verifyQualification(array $actor, int $staffId, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $p = $this->requireProfile($actor, $staffId);
        $q = $this->model->row(UniversityFacultyModel::QUALIFICATIONS, ['id' => $id, 'staff_id' => $staffId]);
        if ($q === null) {
            throw UniversityException::notFound('Qualification not found.');
        }
        if ($q['verified_at'] !== null) {
            throw UniversityException::conflict('Already verified.', 'ALREADY_VERIFIED');
        }
        $this->model->transaction(function () use ($actor, $p, $q, $id) {
            $this->model->lockSettings($actor['branch_id']);
            $this->model->update(UniversityFacultyModel::QUALIFICATIONS, ['id' => $id], ['verified_by' => (int) $actor['id'], 'verified_at' => ($this->now)()]);
            if ($this->isFacLive($actor['branch_id'])) {
                $this->addEvent($actor, $p, 'qualification', $q['year'] !== null ? sprintf('%04d-12-31', min((int) $q['year'], (int) substr(($this->today)(), 0, 4))) : ($this->today)(),
                    ['detail' => mb_substr($q['degree'] . ($q['subject'] ? ' (' . $q['subject'] . ')' : '') . ($q['university'] ? ', ' . $q['university'] : ''), 0, 1000), 'document_id' => $q['document_id']]);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['verified' => false], ['verified' => true], 'Qualification verified');

        return $this->profile($actor, $staffId);
    }

    /** Unverified qualifications only. */
    public function deleteQualification(array $actor, int $staffId, int $id): array
    {
        $this->assertFacReady($actor);
        $this->requireProfile($actor, $staffId);
        if (!$this->isHr($actor) && !$this->isSelf($actor, $staffId)) {
            throw new UniversityException(403, 'Only HR or the staff member can remove qualifications.', 'FORBIDDEN');
        }
        $q = $this->model->row(UniversityFacultyModel::QUALIFICATIONS, ['id' => $id, 'staff_id' => $staffId]);
        if ($q === null) {
            throw UniversityException::notFound('Qualification not found.');
        }
        if ($q['verified_at'] !== null) {
            throw UniversityException::conflict('A verified qualification cannot be removed.', 'ALREADY_VERIFIED');
        }
        $this->model->delete(UniversityFacultyModel::QUALIFICATIONS, ['id' => $id]);
        $this->log($actor, 'DELETE', $id, $q, [], 'Qualification removed');

        return $this->profile($actor, $staffId);
    }

    // --------------------------------------------------------------- nominees

    /** PUT {purpose, nominees: [{name, relation, birth_date?, share_percent}]} — replaces the nominees of the purpose; shares total 100 (empty list removes). */
    public function saveNominees(array $actor, int $staffId, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $this->requireProfile($actor, $staffId);
        $errors = [];
        $purpose = $this->choice($input['purpose'] ?? null, ['gpf', 'nps', 'cpf', 'gratuity', 'other'], 'purpose', $errors, null, 'Purpose');
        $list = $input['nominees'] ?? null;
        $rows = [];
        $total = 0;
        if (!is_array($list) || !array_is_list($list) || count($list) > 10) {
            $errors['nominees'] = 'Nominees: a list of up to 10.';
        } else {
            foreach ($list as $i => $n) {
                $n = is_array($n) ? $n : [];
                $share = $this->decimal($n['share_percent'] ?? null, 2, '100', "nominees.$i.share_percent", $errors, true, 'Share %');
                $rows[] = ['name' => $this->text($n['name'] ?? null, 150, "nominees.$i.name", $errors, true, 'Name'),
                    'relation' => $this->text($n['relation'] ?? null, 50, "nominees.$i.relation", $errors, true, 'Relation'),
                    'birth_date' => $this->date($n['birth_date'] ?? null, "nominees.$i.birth_date", $errors, false, 'Birth date'), 'share_percent' => $share];
                $total += $share === null ? 0 : self::scaled($share, 2);
            }
            if ($rows !== [] && $errors === [] && $total !== 10000) {
                $errors['nominees'] = 'The shares must total 100%.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $staffId, $purpose, $rows) {
            $this->model->lockSettings($actor['branch_id']);
            $this->model->delete(UniversityFacultyModel::NOMINEES, ['staff_id' => $staffId, 'purpose' => $purpose]);
            foreach ($rows as $r) {
                $this->model->insert(UniversityFacultyModel::NOMINEES, $r + ['staff_id' => $staffId, 'purpose' => $purpose, 'created_by' => (int) $actor['id']]);
            }
        });
        $this->log($actor, 'UPDATE', $staffId, [], ['purpose' => $purpose, 'nominees' => $rows], 'Nominees saved');

        return $this->profile($actor, $staffId);
    }

    // -------------------------------------------------------------- documents

    /** multipart: file (PDF / JPEG / PNG, up to 10 MB), kind (order, certificate, evidence, other), title? — HR or the staff member. */
    public function uploadDocument(array $actor, int $staffId, array $input, ?array $file): array
    {
        $this->assertFacReady($actor);
        $this->requireProfile($actor, $staffId);
        if (!$this->isHr($actor) && !$this->isSelf($actor, $staffId)) {
            throw new UniversityException(403, 'Only HR or the staff member can add documents.', 'FORBIDDEN');
        }
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, ['order', 'certificate', 'evidence', 'other'], 'kind', $errors, 'other', 'Kind');
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, false, 'Title');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $f = $this->readUpload($file);
        $path = $this->writeFile($actor['branch_id'], (string) $staffId, $f['content']);
        $id = $this->model->insert(UniversityFacultyModel::DOCUMENTS, ['fk_branchID' => $actor['branch_id'], 'staff_id' => $staffId, 'kind' => $kind, 'title' => $title,
            'original_name' => $f['name'], 'mime_type' => $f['mime'], 'size_bytes' => strlen($f['content']), 'file_path' => $path, 'sha256' => hash('sha256', $f['content']), 'uploaded_by' => (int) $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], ['staff_id' => $staffId, 'kind' => $kind, 'name' => $f['name']], 'Faculty document uploaded');

        return $this->presentDocument($this->model->row(UniversityFacultyModel::DOCUMENTS, ['id' => $id]));
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadDocument(array $actor, int $staffId, int $id): array
    {
        $this->assertFacReady($actor);
        $this->requireProfile($actor, $staffId);
        $d = $this->model->row(UniversityFacultyModel::DOCUMENTS, ['id' => $id, 'staff_id' => $staffId, 'fk_branchID' => $actor['branch_id']]);
        if ($d === null) {
            throw UniversityException::notFound('Document not found.');
        }

        return ['content' => $this->readFile($d['file_path'], $d['sha256']), 'name' => $d['original_name'], 'mime' => $d['mime_type']];
    }

    // ----------------------------------------------------------- service book

    public function serviceBook(array $actor, int $staffId): array
    {
        $this->assertFacReady($actor);
        $p = $this->requireProfile($actor, $staffId);

        return $this->book($actor, $p);
    }

    public function myServiceBook(array $actor): array
    {
        $this->assertFacReady($actor);

        return $this->book($actor, $this->ownProfile($actor));
    }

    /**
     * {event_kind, effective_date, order_no?, order_date?, detail?, to_designation_id? (designation_change), to_unit_id? (transfer), training_kind? (training),
     *  penalty_kind?, penalty_until? (penalty), corrects_event_id? (correction), document_id?}
     * Confirmation sets the confirmation date; transfer the home unit; designation change the staff designation (pay unchanged). HR only.
     */
    public function addEntry(array $actor, int $staffId, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $p = $this->requireProfile($actor, $staffId);
        $errors = [];
        $kind = $this->choice($input['event_kind'] ?? null, self::MANUAL_EVENTS, 'event_kind', $errors, null, 'Entry kind');
        $fields = ['order_no' => $this->text($input['order_no'] ?? null, 100, 'order_no', $errors, false, 'Order number'),
            'order_date' => $this->date($input['order_date'] ?? null, 'order_date', $errors, false, 'Order date'),
            'detail' => $this->text($input['detail'] ?? null, 1000, 'detail', $errors, in_array($kind, ['other', 'correction', 'penalty'], true), 'Detail'),
            'document_id' => $this->documentId($p, $input['document_id'] ?? null, $errors)];
        $date = $this->date($input['effective_date'] ?? null, 'effective_date', $errors, true, 'Effective date');
        $staff = $this->model->staff($branch, $staffId);
        $currentDesignation = ctype_digit((string) $staff['designation']) && (int) $staff['designation'] > 0 ? (int) $staff['designation'] : null;
        $profileUpdate = [];
        $designationUpdate = null;
        switch ($kind) {
            case 'confirmation':
                $profileUpdate['confirmation_date'] = $date;
                break;
            case 'transfer':
                $unit = ($u = self::id($input['to_unit_id'] ?? null)) === null ? null : $this->model->orgUnit($branch, $u);
                if ($unit === null || $unit['status'] !== 'active') {
                    $errors['to_unit_id'] = 'Choose an active org unit.';
                } elseif ((int) $unit['id'] === (int) $p['org_unit_id']) {
                    $errors['to_unit_id'] = 'The person is already in this unit.';
                } else {
                    $fields += ['from_unit_id' => $p['org_unit_id'], 'to_unit_id' => (int) $unit['id']];
                    $profileUpdate['org_unit_id'] = (int) $unit['id'];
                }
                break;
            case 'designation_change':
                $d = ($did = self::id($input['to_designation_id'] ?? null)) === null ? null : $this->model->designation($branch, $did);
                if ($d === null) {
                    $errors['to_designation_id'] = 'Choose a designation.';
                } elseif ((int) $d['id'] === $currentDesignation) {
                    $errors['to_designation_id'] = 'The person already has this designation.';
                } else {
                    $fields += ['from_designation_id' => $currentDesignation !== null && $this->model->designation($branch, $currentDesignation) !== null ? $currentDesignation : null,
                        'to_designation_id' => (int) $d['id']];
                    $designationUpdate = (int) $d['id'];
                }
                break;
            case 'training':
                $fields['training_kind'] = $this->choice($input['training_kind'] ?? null, ['orientation', 'refresher', 'fdp', 'research_methodology', 'mooc', 'other'], 'training_kind', $errors, null, 'Training kind');
                break;
            case 'penalty':
                $fields['penalty_kind'] = $this->choice($input['penalty_kind'] ?? null, ['withhold_increment', 'censure', 'recovery', 'other'], 'penalty_kind', $errors, null, 'Penalty');
                $fields['penalty_until'] = $this->date($input['penalty_until'] ?? null, 'penalty_until', $errors, ($input['penalty_kind'] ?? null) === 'withhold_increment', 'Withheld until');
                if ($fields['penalty_until'] !== null && $date !== null && $fields['penalty_until'] < $date) {
                    $errors['penalty_until'] = 'Withheld until must be on or after the effective date.';
                }
                break;
            case 'correction':
                $target = ($eid = self::id($input['corrects_event_id'] ?? null)) === null ? null : $this->model->row(UniversityFacultyModel::EVENTS, ['id' => $eid, 'staff_id' => $staffId]);
                if ($target === null) {
                    $errors['corrects_event_id'] = 'Choose the entry of this service book that is wrong.';
                } elseif ($target['event_kind'] === 'correction') {
                    $errors['corrects_event_id'] = 'A correction cannot itself be corrected; add a new entry instead.';
                } elseif ($this->model->count(UniversityFacultyModel::EVENTS, ['corrects_event_id' => (int) $target['id']]) > 0) {
                    $errors['corrects_event_id'] = 'This entry is already corrected.';
                } else {
                    $fields['corrects_event_id'] = (int) $target['id'];
                }
                break;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($date > ($this->today)() && !in_array($kind, ['penalty'], true)) {
            throw UniversityException::validation(['effective_date' => 'A service book entry cannot be dated in the future.']);
        }
        $eventId = $this->model->transaction(function () use ($actor, $branch, $staffId, $p, $kind, $date, $fields, $profileUpdate, $designationUpdate) {
            $this->model->lockSettings($branch);
            $this->model->profile($branch, $staffId, true);
            if ($profileUpdate !== []) {
                $this->model->update(UniversityFacultyModel::PROFILES, ['staff_id' => $staffId], $profileUpdate + ['updated_by' => (int) $actor['id']]);
            }
            if ($designationUpdate !== null) {
                $this->model->writeLegacyPay($staffId, null, null, $designationUpdate);
            }

            return $this->addEvent($actor, $p, $kind, $date, array_filter($fields, static fn ($v) => $v !== null));
        });
        $this->log($actor, 'CREATE', $eventId, [], ['staff_id' => $staffId, 'event_kind' => $kind, 'effective_date' => $date] + $fields, 'Service book entry added');

        return $this->serviceBook($actor, $staffId);
    }

    /** @return array{filename:string, pdf:string} */
    public function serviceBookPdf(array $actor, int $staffId): array
    {
        $book = $this->serviceBook($actor, $staffId);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF renderer not configured.');
        }
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $p = $book['profile'];
        $rows = '';
        foreach ($book['entries'] as $i => $x) {
            $pay = $x['to_basic'] !== null ? ($x['to_level_code'] !== null ? 'L' . $x['to_level_code'] . ($x['to_cell_no'] !== null ? '/C' . $x['to_cell_no'] : '') . ' ' : '') . $x['to_basic'] : '';
            $rows .= '<tr' . ($x['corrected_by'] !== null ? ' style="color:#888;text-decoration:line-through"' : '') . '><td>' . ($i + 1) . '</td><td>' . $e($x['effective_date']) . '</td><td>'
                . $e(str_replace('_', ' ', $x['event_kind'])) . '</td><td>' . $e($pay) . '</td><td>' . $e(trim(($x['to_designation'] ?? '') . ' ' . ($x['to_unit_name'] ?? '')))
                . '</td><td>' . $e(trim(($x['order_no'] ?? '') . ($x['order_date'] ? ' (' . $x['order_date'] . ')' : ''))) . '</td><td>' . $e($x['detail'] ?? '') . '</td></tr>';
        }
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #999;padding:3px;vertical-align:top}th{background:#eee}</style></head><body>'
            . '<h2>Service book</h2><p><b>' . $e($p['name']) . '</b> (' . $e($p['employee_id']) . ') · ' . $e($p['designation_name'] ?? '') . ' · ' . $e($p['unit_name'] ?? '')
            . '<br>Appointed ' . $e($p['appointment_date']) . ' · Retires ' . $e($p['retirement_date'] ?? '—') . ' · Pay ' . $e($p['payscale'] ?? '') . ' ' . $e($p['basic_pay']) . '</p>'
            . '<table><tr><th>#</th><th>Date</th><th>Entry</th><th>Pay</th><th>Post / unit</th><th>Order</th><th>Detail</th></tr>' . $rows . '</table>'
            . '<p>Printed ' . $e(($this->now)()) . '. Struck-through entries were corrected by a later entry.</p></body></html>';

        return ['filename' => 'service-book-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($p['employee_id'] ?: $staffId)) . '.pdf', 'pdf' => $this->pdf->render($html)];
    }

    // ---------------------------------------------------------------- helpers

    private function book(array $actor, array $p): array
    {
        $entries = $this->model->events((int) $p['staff_id']);
        $correctedBy = [];
        foreach ($entries as $x) {
            if ($x['corrects_event_id'] !== null) {
                $correctedBy[(int) $x['corrects_event_id']] = (int) $x['id'];
            }
        }

        return ['profile' => $this->presentRow($this->profileRow($actor, (int) $p['staff_id'])),
            'entries' => array_map(static fn ($x) => [
                'id' => (int) $x['id'], 'event_kind' => $x['event_kind'], 'effective_date' => $x['effective_date'], 'order_no' => $x['order_no'], 'order_date' => $x['order_date'],
                'from_level_code' => $x['from_level_code'], 'from_cell_no' => $x['from_cell_no'] === null ? null : (int) $x['from_cell_no'], 'from_basic' => $x['from_basic'],
                'to_level_code' => $x['to_level_code'], 'to_cell_no' => $x['to_cell_no'] === null ? null : (int) $x['to_cell_no'], 'to_basic' => $x['to_basic'],
                'from_designation' => $x['from_designation'], 'to_designation' => $x['to_designation'], 'from_unit_name' => $x['from_unit_name'], 'to_unit_name' => $x['to_unit_name'],
                'training_kind' => $x['training_kind'], 'penalty_kind' => $x['penalty_kind'], 'penalty_until' => $x['penalty_until'], 'detail' => $x['detail'],
                'corrects_event_id' => $x['corrects_event_id'] === null ? null : (int) $x['corrects_event_id'], 'corrected_by' => $correctedBy[(int) $x['id']] ?? null,
                'pay_change_id' => $x['pay_change_id'] === null ? null : (int) $x['pay_change_id'], 'special_leave_id' => $x['special_leave_id'] === null ? null : (int) $x['special_leave_id'],
                'cas_application_id' => $x['cas_application_id'] === null ? null : (int) $x['cas_application_id'], 'document_id' => $x['document_id'] === null ? null : (int) $x['document_id'],
                'created_by' => (int) $x['created_by'], 'created_at' => $x['created_at']], $entries)];
    }

    /** The joined list row of one profile. */
    private function profileRow(array $actor, int $staffId): array
    {
        $rows = $this->model->profiles($actor['branch_id'], ['staff_id' => $staffId]);
        if ($rows === []) {
            throw UniversityException::notFound('Faculty profile not found.');
        }

        return $rows[0];
    }

    private function detail(array $actor, array $p): array
    {
        $staffId = (int) $p['staff_id'];
        $row = $this->presentRow($this->profileRow($actor, $staffId));
        $payroll = $this->model->payrollRow($staffId);
        $row['payroll_basic'] = $payroll['basic_pay'] ?? null;
        $row['payroll_matches'] = $payroll === null || self::dbPaise($payroll['basic_pay']) === self::dbPaise($p['basic_pay']);
        $row['qualifications'] = array_map(static fn ($q) => ['id' => (int) $q['id'], 'degree_level' => $q['degree_level'], 'degree' => $q['degree'], 'subject' => $q['subject'],
            'university' => $q['university'], 'year' => $q['year'] === null ? null : (int) $q['year'], 'result' => $q['result'], 'document_id' => $q['document_id'] === null ? null : (int) $q['document_id'],
            'verified' => $q['verified_at'] !== null, 'verified_at' => $q['verified_at']], $this->model->rows(UniversityFacultyModel::QUALIFICATIONS, ['staff_id' => $staffId], 'year DESC, id DESC'));
        $row['nominees'] = array_map(static fn ($n) => ['id' => (int) $n['id'], 'purpose' => $n['purpose'], 'name' => $n['name'], 'relation' => $n['relation'], 'birth_date' => $n['birth_date'],
            'share_percent' => $n['share_percent']], $this->model->rows(UniversityFacultyModel::NOMINEES, ['staff_id' => $staffId], 'purpose ASC, id ASC'));
        $row['documents'] = array_map(fn ($d) => $this->presentDocument($d), $this->model->rows(UniversityFacultyModel::DOCUMENTS, ['staff_id' => $staffId], 'id DESC'));
        $row['open_pay_changes'] = $this->model->openChangeCount($staffId);

        return $row;
    }

    private function presentRow(array $p): array
    {
        if ($p === []) {
            return [];
        }

        return ['staff_id' => (int) $p['staff_id'], 'employee_id' => $p['employee_id'], 'name' => self::personName($p), 'designation_id' => ctype_digit((string) ($p['designation_id'] ?? '')) ? (int) $p['designation_id'] : null,
            'designation_name' => $p['designation_name'], 'cadre' => $p['cadre'], 'employment_type' => $p['employment_type'], 'org_unit_id' => $p['org_unit_id'] === null ? null : (int) $p['org_unit_id'],
            'unit_name' => $p['unit_name'], 'appointment_date' => $p['appointment_date'], 'probation_end' => $p['probation_end'], 'confirmation_date' => $p['confirmation_date'],
            'level_id' => $p['level_id'] === null ? null : (int) $p['level_id'], 'level_code' => $p['level_code'], 'cell_no' => $p['cell_no'] === null ? null : (int) $p['cell_no'],
            'basic_pay' => $p['basic_pay'], 'payscale' => self::payscaleText($p['level_code'], $p['cell_no'] === null ? null : (int) $p['cell_no']), 'level_since' => $p['level_since'],
            'academic_stage' => $p['academic_stage'] === null ? null : (int) $p['academic_stage'], 'next_increment_date' => $p['next_increment_date'],
            'highest_qualification' => $p['highest_qualification'], 'phd_awarded_on' => $p['phd_awarded_on'], 'net_set' => $p['net_set'],
            'research_ids' => ['vidwan_id' => $p['vidwan_id'], 'irins_id' => $p['irins_id'], 'orcid' => $p['orcid'], 'scopus_id' => $p['scopus_id'], 'google_scholar' => $p['google_scholar']],
            'pension' => ['scheme' => $p['pension_scheme'], 'pran' => $p['pran'], 'gpf_no' => $p['gpf_no'], 'cpf_epf_no' => $p['cpf_epf_no']],
            'superannuation_age' => (int) $p['superannuation_age'], 'retirement_date' => $p['retirement_date'], 'status' => $p['status'], 'separated_on' => $p['separated_on']];
    }

    private function presentDocument(array $d): array
    {
        return ['id' => (int) $d['id'], 'kind' => $d['kind'], 'title' => $d['title'], 'original_name' => $d['original_name'], 'mime_type' => $d['mime_type'],
            'size_bytes' => (int) $d['size_bytes'], 'uploaded_by' => (int) $d['uploaded_by'], 'uploaded_at' => $d['uploaded_at']];
    }

    /** Validated profile columns (create and update). $old null = create. */
    private function validate(array $actor, array $input, ?array $old, array $settings, array $staff): array
    {
        $branch = $actor['branch_id'];
        $errors = [];
        $row = [
            'cadre' => $this->choice($input['cadre'] ?? null, ['teaching', 'non_teaching', 'other'], 'cadre', $errors, null, 'Cadre'),
            'employment_type' => $this->choice($input['employment_type'] ?? null, ['regular', 'contract', 'guest', 'adhoc'], 'employment_type', $errors, 'regular', 'Employment type'),
            'appointment_date' => $this->date($input['appointment_date'] ?? null, 'appointment_date', $errors, true, 'Appointment date'),
            'probation_end' => $this->date($input['probation_end'] ?? null, 'probation_end', $errors, false, 'Probation end'),
            'confirmation_date' => $this->date($input['confirmation_date'] ?? null, 'confirmation_date', $errors, false, 'Confirmation date'),
            'level_since' => $this->date($input['level_since'] ?? null, 'level_since', $errors, false, 'In level since'),
            'academic_stage' => ($input['academic_stage'] ?? null) === null || $input['academic_stage'] === '' ? null : $this->intIn($input['academic_stage'], 1, 6, 'academic_stage', $errors, 'Academic stage'),
            'next_increment_date' => $this->date($input['next_increment_date'] ?? null, 'next_increment_date', $errors, false, 'Next increment date'),
            'highest_qualification' => ($input['highest_qualification'] ?? null) === null ? null : $this->choice($input['highest_qualification'], ['phd', 'mphil', 'pg_professional', 'pg', 'ug', 'other'], 'highest_qualification', $errors, null, 'Highest qualification'),
            'phd_awarded_on' => $this->date($input['phd_awarded_on'] ?? null, 'phd_awarded_on', $errors, false, 'PhD awarded on'),
            'net_set' => $this->choice($input['net_set'] ?? null, ['none', 'net', 'set', 'slet', 'jrf'], 'net_set', $errors, 'none', 'NET / SET'),
            'pension_scheme' => $this->choice($input['pension_scheme'] ?? null, ['nps', 'ops_gpf', 'cpf', 'epf', 'none'], 'pension_scheme', $errors, 'none', 'Pension scheme'),
        ];
        foreach ([['vidwan_id', 60], ['irins_id', 60], ['orcid', 30], ['scopus_id', 30], ['google_scholar', 100], ['pran', 20], ['gpf_no', 30], ['cpf_epf_no', 30]] as [$k, $max]) {
            $row[$k] = $this->text($input[$k] ?? null, $max, $k, $errors, false, $k);
        }
        if ($row['pran'] !== null && !preg_match('/^\d{12}$/', $row['pran'])) {
            $errors['pran'] = 'PRAN: 12 digits.';
        }
        if ($row['pension_scheme'] === 'nps' && $row['pran'] === null && $old !== null) {
            $errors['pran'] = 'PRAN is needed for NPS.';
        }
        if ($row['highest_qualification'] === 'phd' && $row['phd_awarded_on'] === null) {
            $errors['phd_awarded_on'] = 'Give the date the PhD was awarded.';
        }
        $row['org_unit_id'] = null;
        if (($input['org_unit_id'] ?? null) !== null) {
            $u = ($uid = self::id($input['org_unit_id'])) === null ? null : $this->model->orgUnit($branch, $uid);
            if ($u === null) {
                $errors['org_unit_id'] = 'Choose an org unit.';
            } else {
                $row['org_unit_id'] = (int) $u['id'];
            }
        }
        $row['level_id'] = null;
        $row['cell_id'] = null;
        $level = null;
        if (($input['level_id'] ?? null) !== null) {
            $level = ($lid = self::id($input['level_id'])) === null ? null : $this->levelRow($branch, $lid);
            if ($level === null || $level['matrix_version'] !== $settings['matrix_version']) {
                $errors['level_id'] = 'Choose a pay level of matrix ' . $settings['matrix_version'] . '.';
                $level = null;
            } else {
                $row['level_id'] = (int) $level['id'];
            }
        }
        if ($level !== null) {
            $cellNo = $this->intIn($input['cell_no'] ?? null, 1, 60, 'cell_no', $errors, 'Cell');
            $cell = $cellNo === null ? null : $this->model->cellByNo((int) $level['id'], $cellNo);
            if ($cellNo !== null && $cell === null) {
                $errors['cell_no'] = 'Level ' . $level['code'] . ' has no cell ' . $cellNo . '.';
            } elseif ($cell !== null) {
                $row['cell_id'] = (int) $cell['id'];
                $row['basic_pay'] = $cell['amount'];
                if (($input['basic_pay'] ?? null) !== null && $input['basic_pay'] !== '' && self::paise($input['basic_pay']) !== self::dbPaise($cell['amount'])) {
                    $errors['basic_pay'] = 'The basic pay is the cell amount (' . $cell['amount'] . '); leave it out.';
                }
            }
        } else {
            $paise = self::paise($input['basic_pay'] ?? null);
            if ($paise === null) {
                $errors['basic_pay'] = 'Basic pay (consolidated) is required when there is no pay level.';
            } else {
                $row['basic_pay'] = self::rupees($paise);
            }
        }
        $age = $this->intIn($input['superannuation_age'] ?? null, 50, 75, 'superannuation_age', $errors, 'Superannuation age',
            (int) ($row['cadre'] === 'teaching' ? $settings['superannuation_teaching'] : $settings['superannuation_other']));
        $row['superannuation_age'] = $age;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row['level_since'] ??= $row['level_id'] !== null ? $row['appointment_date'] : null;
        if ($row['next_increment_date'] === null && $row['employment_type'] === 'regular' && $row['cell_id'] !== null) {
            // The current cell already includes past increments: the next one is the first increment date after today on the person's cycle.
            $next = $this->firstIncrementDate($settings, $row['level_since']);
            while ($next <= ($this->today)()) {
                $next = self::addYearsExact($next, 1);
            }
            $row['next_increment_date'] = $next;
        }
        if ($row['employment_type'] !== 'regular') {
            $row['next_increment_date'] = null;
        }
        $row['retirement_date'] = self::retirementDate(self::validDate($staff['dob'] ?? null), (int) $age);

        return $row;
    }

    private function documentId(array $p, $value, array &$errors): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = self::id($value);
        if ($id === null || $this->model->row(UniversityFacultyModel::DOCUMENTS, ['id' => $id, 'staff_id' => (int) $p['staff_id']]) === null) {
            $errors['document_id'] = 'Choose a document of this profile.';

            return null;
        }

        return $id;
    }

    private static function validDate($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) && !str_starts_with($value, '0000') ? substr($value, 0, 10) : null;
    }

    // ------------------------------------------------------------------ files

    /** @return array{content:string, name:string, mime:string} PDF / JPEG / PNG up to 10 MB. */
    private function readUpload(?array $file): array
    {
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        if ($path === '' || !is_file($path)) {
            throw UniversityException::validation(['file' => 'Attach the file.']);
        }
        $size = (int) filesize($path);
        if ($size <= 0 || $size > 10485760) {
            throw UniversityException::validation(['file' => 'The file must be between 1 byte and 10 MB.']);
        }
        $content = (string) file_get_contents($path);
        foreach ([['%PDF-', 'application/pdf'], ["\xFF\xD8\xFF", 'image/jpeg'], ["\x89PNG\r\n\x1A\n", 'image/png']] as [$magic, $mime]) {
            if (str_starts_with($content, $magic)) {
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($file['name'] ?? 'file')));

                return ['content' => $content, 'name' => mb_substr($name !== '' ? $name : 'file', 0, 150), 'mime' => $mime];
            }
        }
        throw UniversityException::validation(['file' => 'The file must be PDF, JPEG or PNG.']);
    }

    /** Writes under secure/unifac/{branch}/{staff}/ (never served by the web server); returns the relative path. */
    private function writeFile(int $branchId, string $folder, string $content): string
    {
        if ($this->fileRoot === null) {
            throw new RuntimeException('Faculty file storage is not configured.');
        }
        $relative = $branchId . '/' . $folder . '/' . bin2hex(random_bytes(16)) . '.bin';
        $full = rtrim($this->fileRoot, '/\\') . '/' . $relative;
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0750, true) && !is_dir(dirname($full))) {
            throw new RuntimeException('Cannot create the faculty file folder.');
        }
        if (file_put_contents($full, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Cannot write the faculty file.');
        }

        return $relative;
    }

    private function readFile(string $relative, string $sha256): string
    {
        $full = rtrim((string) $this->fileRoot, '/\\') . '/' . $relative;
        if (str_contains($relative, '..') || !is_file($full)) {
            throw UniversityException::notFound('The file is missing from storage.');
        }
        $content = (string) file_get_contents($full);
        if (!hash_equals($sha256, hash('sha256', $content))) {
            throw UniversityException::conflict('The stored file does not match its checksum.', 'FILE_CHANGED');
        }

        return $content;
    }
}
