<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityRecruitmentSupport.php';

/**
 * U11b public portal (U11b-Q5): no ERP login. The school comes from the
 * {school_code} in the URL (AdmissionPortalService); the candidate from the
 * X-Candidate-Token header issued after a mobile OTP. Own OTP and token
 * tables (an admission token cannot open recruitment data). SMS goes through
 * the $sms callable (AdmissionSmsSender with the templates "Recruitment OTP"
 * and "Recruitment Status").
 *
 * One profile per mobile is reused for every application; submitting
 * freezes it into the application (snapshot) and gives the application
 * number. Fees: UniversityRecruitmentPaymentService.
 */
class UniversityRecruitmentPortalService
{
    use UniversityFacultySupport;
    use UniversityRecruitmentSupport;

    public const OTP_TTL_MINUTES = 10;
    public const OTP_MAX_ATTEMPTS = 5;
    public const OTP_RESEND_SECONDS = 60;
    public const OTP_MAX_PER_MOBILE_15MIN = 3;
    public const OTP_MAX_PER_IP_HOUR = 10;
    public const TOKEN_TTL_MINUTES = 120;
    private const DOC_KINDS = ['photo', 'signature', 'id_proof', 'category_certificate', 'pwd_certificate', 'degree', 'marksheet', 'net_set', 'phd', 'experience', 'publication', 'other'];

    private $model;
    private ?UniversityScopeService $scopes = null;
    private $audit;
    private $sms;
    private ?string $fileRoot;
    private $pdf;
    private $today;
    private $now;

    /** @param callable|null $sms fn(string $mobile, string $template, array $vars, int $branchId): bool */
    public function __construct($model, ?callable $audit = null, ?callable $sms = null, ?string $fileRoot = null, $pdf = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->sms = $sms;
        $this->fileRoot = $fileRoot;
        $this->pdf = $pdf;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityRecruitment';
    }

    public function assertInstalled(int $branchId): void
    {
        $this->assertRecReady(['branch_id' => $branchId]);
    }

    // --------------------------------------------------------------------- otp

    public static function normalizeMobile($value): ?string
    {
        $digits = preg_replace('/\D+/', '', is_scalar($value) ? (string) $value : '');
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) ? $digits : null;
    }

    /** {mobile} Sends a login OTP. $exposeOtp (development with the log SMS driver only) returns it as dev_otp. */
    public function sendOtp(int $branchId, $mobileInput, string $ip, string $schoolName, bool $exposeOtp = false): array
    {
        $this->assertInstalled($branchId);
        $mobile = self::normalizeMobile($mobileInput);
        if ($mobile === null) {
            throw UniversityException::validation(['mobile' => 'Enter a 10-digit Indian mobile number.']);
        }
        $stats = $this->model->otpStats($branchId, $mobile, $ip);
        if ($stats['last_age'] !== null && $stats['last_age'] < self::OTP_RESEND_SECONDS) {
            throw new UniversityException(429, 'Please wait ' . (self::OTP_RESEND_SECONDS - $stats['last_age']) . ' seconds before asking for another OTP.', 'OTP_TOO_SOON');
        }
        if ($stats['mobile_15min'] >= self::OTP_MAX_PER_MOBILE_15MIN || $stats['ip_hour'] >= self::OTP_MAX_PER_IP_HOUR) {
            throw new UniversityException(429, 'Too many OTP requests. Please try again later.', 'TOO_MANY_OTPS');
        }
        $code = (string) random_int(100000, 999999);
        $salt = bin2hex(random_bytes(16));
        $this->model->newOtp($branchId, $mobile, $salt, hash('sha256', $salt . $code), self::OTP_TTL_MINUTES, $ip);
        $sent = $this->sms === null ? false : (bool) ($this->sms)($mobile, 'Recruitment OTP', ['$otp' => $code, 'otp' => $code, 'name' => $schoolName, 'minutes' => (string) self::OTP_TTL_MINUTES], $branchId);

        return ['mobile' => substr($mobile, 0, 2) . '******' . substr($mobile, -2), 'expires_in_seconds' => self::OTP_TTL_MINUTES * 60, 'sms_sent' => $sent]
            + ($exposeOtp ? ['dev_otp' => $code] : []);
    }

    /** {mobile, otp} -> token (X-Candidate-Token). Makes the candidate account on first login. */
    public function verifyOtp(int $branchId, $mobileInput, $codeInput, string $ip, string $agent): array
    {
        $this->assertInstalled($branchId);
        $mobile = self::normalizeMobile($mobileInput);
        $code = is_scalar($codeInput) ? trim((string) $codeInput) : '';
        if ($mobile === null || !preg_match('/^\d{6}$/', $code)) {
            throw UniversityException::validation(['otp' => 'Enter the mobile number and the 6-digit OTP.']);
        }

        $result = $this->model->transaction(function () use ($branchId, $mobile, $code, $ip, $agent) {
            $otp = $this->model->liveOtp($branchId, $mobile);
            if ($otp === null) {
                throw new UniversityException(400, 'The OTP has expired. Please ask for a new one.', 'OTP_EXPIRED');
            }
            if (!hash_equals((string) $otp['code_hash'], hash('sha256', $otp['salt'] . $code))) {
                $this->model->otpUpdate((int) $otp['id'], 'attempts = attempts + 1' . ((int) $otp['attempts'] + 1 >= self::OTP_MAX_ATTEMPTS ? ', expires_at = NOW()' : ''));

                return ['__wrong' => true];
            }
            $this->model->otpUpdate((int) $otp['id'], 'verified_at = NOW()');
            $candidate = $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['fk_branchID' => $branchId, 'mobile' => $mobile]);
            $id = $candidate === null ? $this->model->insert(UniversityRecruitmentModel::CANDIDATES, ['fk_branchID' => $branchId, 'mobile' => $mobile]) : (int) $candidate['id'];
            $token = bin2hex(random_bytes(32));
            $expires = $this->model->newToken($branchId, $id, hash('sha256', $token), self::TOKEN_TTL_MINUTES, $ip, $agent);

            return ['token' => $token, 'expires_at' => $expires, 'candidate_id' => $id, 'new_account' => $candidate === null];
        });
        if (isset($result['__wrong'])) {
            // The attempt is counted (committed) before refusing.
            throw new UniversityException(400, 'The OTP is not correct.', 'OTP_WRONG');
        }

        return $result;
    }

    /** The candidate of a token, or 401. */
    public function authenticate(int $branchId, ?string $token): array
    {
        $token = trim((string) $token);
        $row = preg_match('/^[a-f0-9]{64}$/', $token) ? $this->model->liveToken($branchId, hash('sha256', $token)) : null;
        $c = $row === null ? null : $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['id' => (int) $row['candidate_id'], 'fk_branchID' => $branchId]);
        if ($c === null) {
            throw new UniversityException(401, 'Please log in again with your mobile number.', 'UNAUTHORIZED');
        }

        return ['token_id' => (int) $row['id'], 'candidate' => $c];
    }

    public function logout(int $tokenId): void
    {
        $this->model->update(UniversityRecruitmentModel::TOKENS, ['id' => $tokenId], ['revoked_at' => ($this->now)()]);
    }

    // ----------------------------------------------------------------- adverts

    /** Open advertisements with their open lines, seats, fees, eligibility and corrigenda (no login). */
    public function openAdverts(int $branchId): array
    {
        $this->assertInstalled($branchId);
        $adverts = $this->model->openAdverts($branchId, ($this->now)());
        $lines = $this->model->lines(array_map(static fn ($a) => (int) $a['id'], $adverts));
        $seats = [];
        foreach ($this->model->seats(array_map(static fn ($l) => (int) $l['id'], $lines)) as $s) {
            $seats[(int) $s['line_id']][] = ['category_code' => $s['category_code'], 'category_name' => $s['category_name'], 'seats' => (int) $s['seats'], 'pwd_seats' => (int) $s['pwd_seats']];
        }
        $byAdvert = [];
        foreach ($lines as $l) {
            if ($l['stage'] === 'open') {
                $byAdvert[(int) $l['advert_id']][] = ['line_id' => (int) $l['id'], 'line_no' => (int) $l['line_no'], 'designation' => $l['designation_name'], 'department' => $l['unit_name'],
                    'specialisation' => $l['specialisation'], 'engagement' => $l['engagement'], 'pay_level' => $l['level_code'], 'posts' => (int) $l['posts_count'],
                    'seats' => $seats[(int) $l['id']] ?? [], 'eligibility' => array_column(json_decode((string) $l['criteria_snapshot'], true) ?: [], 'label')];
            }
        }

        return array_values(array_filter(array_map(fn ($a) => isset($byAdvert[(int) $a['id']]) ? ['advert_id' => (int) $a['id'], 'advert_no' => $a['advert_no'], 'title' => $a['title'],
            'description' => $a['description'], 'opens_on' => $a['opens_on'], 'closes_at' => $a['closes_at'], 'hardcopy_by' => $a['hardcopy_by'], 'lines' => $byAdvert[(int) $a['id']],
            'fees' => array_map(static fn ($f) => ['category_code' => $f['category_code'], 'amount' => $f['amount']], $this->model->fees((int) $a['id'])),
            'corrigenda' => array_map(static fn ($c) => ['corrigendum_no' => (int) $c['corrigendum_no'], 'issued_on' => $c['issued_on'], 'text' => $c['text']],
                $this->model->rows(UniversityRecruitmentModel::CORRIGENDA, ['advert_id' => (int) $a['id']], 'corrigendum_no ASC'))] : null, $adverts)));
    }

    /** Reservation categories a candidate can choose. */
    public function categories(int $branchId): array
    {
        $this->assertInstalled($branchId);

        return array_values(array_map(static fn ($c) => ['id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'kind' => $c['kind']],
            array_filter($this->categoryMap($branchId), static fn ($c) => $c['status'] === 'active')));
    }

    // ----------------------------------------------------------------- profile

    public function profile(int $branchId, array $candidate): array
    {
        $id = (int) $candidate['id'];
        $c = $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['id' => $id]);

        return ['candidate' => self::presentCandidate($c),
            'qualifications' => array_map([self::class, 'presentQualification'], $this->model->rows(UniversityRecruitmentModel::CAND_QUALIFICATIONS, ['candidate_id' => $id])),
            'experience' => array_map([self::class, 'presentExperience'], $this->model->rows(UniversityRecruitmentModel::CAND_EXPERIENCE, ['candidate_id' => $id], 'from_date ASC, id ASC')),
            'outputs' => array_map([self::class, 'presentOutput'], $this->model->rows(UniversityRecruitmentModel::CAND_OUTPUTS, ['candidate_id' => $id], 'year DESC, id ASC')),
            'documents' => array_map([self::class, 'presentDocument'], $this->model->rows(UniversityRecruitmentModel::CAND_DOCUMENTS, ['candidate_id' => $id]))];
    }

    /**
     * {name, father_name?, dob, gender, email?, address?, nationality?, category_id, category_certificate_no?, is_pwd?, pwd_kind?, pwd_percent?, net_qualified?, jrf_qualified?,
     *  set_qualified?, phd_awarded_on?, phd_subject?, awards?, award_count?, qualifications?: [...], experience?: [...], outputs?: [...]} Lists, when sent, replace the saved ones.
     */
    public function saveProfile(int $branchId, array $candidate, array $input): array
    {
        $errors = [];
        $cats = $this->categoryMap($branchId);
        $row = ['name' => $this->text($input['name'] ?? null, 150, 'name', $errors, true, 'Name'),
            'father_name' => $this->text($input['father_name'] ?? null, 150, 'father_name', $errors, false, "Father's name"),
            'dob' => $this->date($input['dob'] ?? null, 'dob', $errors, true, 'Date of birth'),
            'gender' => $this->choice($input['gender'] ?? null, ['male', 'female', 'other'], 'gender', $errors, null, 'Gender'),
            'email' => $this->text($input['email'] ?? null, 150, 'email', $errors, false, 'Email'),
            'address' => $this->text($input['address'] ?? null, 500, 'address', $errors, false, 'Address'),
            'nationality' => $this->text($input['nationality'] ?? null, 50, 'nationality', $errors, false, 'Nationality'),
            'category_certificate_no' => $this->text($input['category_certificate_no'] ?? null, 100, 'category_certificate_no', $errors, false, 'Category certificate number'),
            'is_pwd' => self::flag($input['is_pwd'] ?? 0), 'pwd_kind' => $this->text($input['pwd_kind'] ?? null, 100, 'pwd_kind', $errors, false, 'Disability'),
            'pwd_percent' => $this->intIn($input['pwd_percent'] ?? null, 40, 100, 'pwd_percent', $errors, 'Disability %', self::flag($input['is_pwd'] ?? 0) === 1 ? null : 0) ?: null,
            'net_qualified' => self::flag($input['net_qualified'] ?? 0), 'jrf_qualified' => self::flag($input['jrf_qualified'] ?? 0), 'set_qualified' => self::flag($input['set_qualified'] ?? 0),
            'phd_awarded_on' => $this->date($input['phd_awarded_on'] ?? null, 'phd_awarded_on', $errors, false, 'PhD awarded on'),
            'phd_subject' => $this->text($input['phd_subject'] ?? null, 200, 'phd_subject', $errors, false, 'PhD subject'),
            'awards' => $this->text($input['awards'] ?? null, 1000, 'awards', $errors, false, 'Awards'),
            'award_count' => $this->intIn($input['award_count'] ?? null, 0, 50, 'award_count', $errors, 'Number of awards', 0)];
        if ($row['email'] !== null && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        $cid = self::id($input['category_id'] ?? null);
        if ($cid === null || !isset($cats[$cid]) || $cats[$cid]['kind'] !== 'vertical' || $cats[$cid]['status'] !== 'active') {
            $errors['category_id'] = 'Choose your category.';
        } else {
            $row['category_id'] = $cid;
        }
        if ($row['dob'] !== null && $row['dob'] > self::addYearsExact(($this->today)(), -18)) {
            $errors['dob'] = 'You must be at least 18 years old.';
        }
        $docs = array_map('intval', array_column($this->model->rows(UniversityRecruitmentModel::CAND_DOCUMENTS, ['candidate_id' => (int) $candidate['id']]), 'id'));
        $quals = array_key_exists('qualifications', $input) ? $this->qualificationRows($input['qualifications'], $docs, $errors) : null;
        $exp = array_key_exists('experience', $input) ? $this->experienceRows($input['experience'], $docs, $errors) : null;
        $outs = array_key_exists('outputs', $input) ? $this->outputRows($input['outputs'], $errors) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = (int) $candidate['id'];
        $this->model->transaction(function () use ($id, $row, $quals, $exp, $outs) {
            $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['id' => $id], true);
            $this->model->update(UniversityRecruitmentModel::CANDIDATES, ['id' => $id], $row);
            foreach ([[UniversityRecruitmentModel::CAND_QUALIFICATIONS, $quals], [UniversityRecruitmentModel::CAND_EXPERIENCE, $exp], [UniversityRecruitmentModel::CAND_OUTPUTS, $outs]] as [$table, $rows]) {
                if ($rows !== null) {
                    $this->model->delete($table, ['candidate_id' => $id]);
                    foreach ($rows as $r) {
                        $this->model->insert($table, $r + ['candidate_id' => $id]);
                    }
                }
            }
        });

        return $this->profile($branchId, $candidate);
    }

    private function qualificationRows($list, array $docs, array &$errors): array
    {
        $out = [];
        foreach (is_array($list) ? array_values(array_slice($list, 0, 20)) : [] as $i => $q) {
            $q = is_array($q) ? $q : [];
            $f = "qualifications.$i";
            $out[] = ['degree_level' => $this->choice($q['degree_level'] ?? null, ['phd', 'mphil', 'pg_professional', 'pg', 'ug', 'diploma', 'school', 'other'], "$f.degree_level", $errors, null, 'Level'),
                'degree' => $this->text($q['degree'] ?? null, 150, "$f.degree", $errors, true, 'Degree'), 'subject' => $this->text($q['subject'] ?? null, 150, "$f.subject", $errors, false, 'Subject'),
                'university' => $this->text($q['university'] ?? null, 200, "$f.university", $errors, false, 'University'),
                'year' => $this->intIn($q['year'] ?? null, 1950, (int) substr(($this->today)(), 0, 4), "$f.year", $errors, 'Year', 0) ?: null,
                'percent' => $this->decimal($q['percent'] ?? null, 2, '100', "$f.percent", $errors, false, 'Marks %'),
                'document_id' => $this->ownDocument($q['document_id'] ?? null, $docs, "$f.document_id", $errors)];
        }

        return $out;
    }

    private function experienceRows($list, array $docs, array &$errors): array
    {
        $out = [];
        foreach (is_array($list) ? array_values(array_slice($list, 0, 30)) : [] as $i => $e) {
            $e = is_array($e) ? $e : [];
            $f = "experience.$i";
            $row = ['employer' => $this->text($e['employer'] ?? null, 200, "$f.employer", $errors, true, 'Employer'), 'post' => $this->text($e['post'] ?? null, 150, "$f.post", $errors, true, 'Post'),
                'level' => $this->choice($e['level'] ?? null, ['assistant_professor', 'associate_professor', 'professor', 'research', 'industry', 'other'], "$f.level", $errors, 'other', 'Level'),
                'from_date' => $this->date($e['from_date'] ?? null, "$f.from_date", $errors, true, 'From'), 'to_date' => $this->date($e['to_date'] ?? null, "$f.to_date", $errors, false, 'To'),
                'pay' => $this->text($e['pay'] ?? null, 100, "$f.pay", $errors, false, 'Pay'), 'document_id' => $this->ownDocument($e['document_id'] ?? null, $docs, "$f.document_id", $errors)];
            if ($row['from_date'] !== null && $row['to_date'] !== null && $row['to_date'] < $row['from_date']) {
                $errors["$f.to_date"] = 'To is before From.';
            }
            $out[] = $row;
        }

        return $out;
    }

    private function outputRows($list, array &$errors): array
    {
        $out = [];
        foreach (is_array($list) ? array_values(array_slice($list, 0, 200)) : [] as $i => $o) {
            $o = is_array($o) ? $o : [];
            $f = "outputs.$i";
            $out[] = ['output_kind' => $this->choice($o['output_kind'] ?? null, ['journal_paper', 'book', 'chapter', 'conference_paper', 'patent', 'other'], "$f.output_kind", $errors, null, 'Kind'),
                'title' => $this->text($o['title'] ?? null, 500, "$f.title", $errors, true, 'Title'), 'venue' => $this->text($o['venue'] ?? null, 300, "$f.venue", $errors, false, 'Journal / publisher'),
                'year' => $this->intIn($o['year'] ?? null, 1950, (int) substr(($this->today)(), 0, 4), "$f.year", $errors, 'Year', 0) ?: null,
                'doi_or_isbn' => $this->text($o['doi_or_isbn'] ?? null, 100, "$f.doi_or_isbn", $errors, false, 'DOI / ISBN'), 'peer_reviewed' => self::flag($o['peer_reviewed'] ?? 0),
                'claimed_points' => $this->decimal($o['claimed_points'] ?? null, 2, '1000', "$f.claimed_points", $errors, false, 'Claimed points')];
        }

        return $out;
    }

    private function ownDocument($value, array $docs, string $field, array &$errors): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = self::id($value);
        if ($id === null || !in_array($id, $docs, true)) {
            $errors[$field] = 'Choose one of your uploaded documents.';

            return null;
        }

        return $id;
    }

    // --------------------------------------------------------------- documents

    /** {doc_kind, title?} + file (PDF / JPEG / PNG up to 5 MB). */
    public function uploadDocument(int $branchId, array $candidate, array $input, ?array $file): array
    {
        $errors = [];
        $kind = $this->choice($input['doc_kind'] ?? null, self::DOC_KINDS, 'doc_kind', $errors, null, 'Document kind');
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, false, 'Title');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($this->model->count(UniversityRecruitmentModel::CAND_DOCUMENTS, ['candidate_id' => (int) $candidate['id']]) >= 60) {
            throw UniversityException::conflict('You can keep up to 60 documents. Remove one you no longer need.', 'TOO_MANY_DOCUMENTS');
        }
        $upload = $this->readUpload($file);
        $path = $this->writeFile($branchId, (int) $candidate['id'], $upload['content']);
        $id = $this->model->insert(UniversityRecruitmentModel::CAND_DOCUMENTS, ['candidate_id' => (int) $candidate['id'], 'doc_kind' => $kind, 'title' => $title, 'file_name' => $upload['name'],
            'mime' => $upload['mime'], 'size_bytes' => strlen($upload['content']), 'stored_path' => $path, 'sha256' => hash('sha256', $upload['content'])]);

        return self::presentDocument($this->model->row(UniversityRecruitmentModel::CAND_DOCUMENTS, ['id' => $id]));
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadDocument(int $branchId, array $candidate, int $id): array
    {
        $d = $this->model->row(UniversityRecruitmentModel::CAND_DOCUMENTS, ['id' => $id, 'candidate_id' => (int) $candidate['id']]);
        if ($d === null) {
            throw UniversityException::notFound('Document not found.');
        }

        return ['content' => $this->readFile((string) $d['stored_path'], (string) $d['sha256']), 'name' => $d['file_name'], 'mime' => $d['mime']];
    }

    public function deleteDocument(int $branchId, array $candidate, int $id): array
    {
        $d = $this->model->row(UniversityRecruitmentModel::CAND_DOCUMENTS, ['id' => $id, 'candidate_id' => (int) $candidate['id']]);
        if ($d === null) {
            throw UniversityException::notFound('Document not found.');
        }
        if ($this->model->documentUsed((int) $candidate['id'], $id)) {
            throw UniversityException::conflict('This document is part of a submitted application and cannot be removed.', 'DOCUMENT_IN_USE');
        }
        $this->model->delete(UniversityRecruitmentModel::CAND_DOCUMENTS, ['id' => $id]);
        $full = rtrim((string) $this->fileRoot, '/\\') . '/' . $d['stored_path'];
        if (!str_contains((string) $d['stored_path'], '..') && is_file($full)) {
            @unlink($full);
        }

        return ['deleted' => true];
    }

    // ------------------------------------------------------------ applications

    public function applications(int $branchId, array $candidate): array
    {
        return array_map(fn ($a) => $this->presentApplication($a, false), $this->model->applications($branchId, ['candidate_id' => (int) $candidate['id']]));
    }

    public function application(int $branchId, array $candidate, int $id): array
    {
        $a = $this->ownApplication($branchId, $candidate, $id);

        return $this->presentApplication($a, true);
    }

    /** {line_id} Starts (or returns) the draft for an open line. Category and PwD come from the profile. */
    public function createApplication(int $branchId, array $candidate, array $input): array
    {
        $c = $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['id' => (int) $candidate['id']]);
        if ($c['category_id'] === null || $c['name'] === null) {
            throw UniversityException::conflict('Complete your profile (name, date of birth, category) first.', 'PROFILE_INCOMPLETE');
        }
        $line = $this->openLine($branchId, $input['line_id'] ?? null);
        $existing = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['candidate_id' => (int) $c['id'], 'line_id' => (int) $line['id']]);
        if ($existing !== null) {
            return $this->application($branchId, $candidate, (int) $existing['id']);
        }
        $fee = $this->feeFor((int) $line['advert_id'], (int) $c['category_id'], (int) $c['is_pwd'] === 1, $branchId);
        $id = $this->model->insert(UniversityRecruitmentModel::APPLICATIONS, ['fk_branchID' => $branchId, 'candidate_id' => (int) $c['id'], 'line_id' => (int) $line['id'],
            'category_id' => (int) $c['category_id'], 'is_pwd' => (int) $c['is_pwd'], 'fee_amount' => self::rupees($fee), 'fee_status' => $fee === 0 ? 'exempt' : 'due']);

        return $this->application($branchId, $candidate, $id);
    }

    /**
     * {accept_declaration: true} Freezes the profile into the application and gives the application number (U11b-Q5).
     * Needs: an open line, the fee paid or exempt, a photo and signature, a category certificate (reserved categories) and a PwD certificate (PwD).
     */
    public function submit(int $branchId, array $candidate, int $id, array $input, string $schoolName = ''): array
    {
        $a = $this->ownApplication($branchId, $candidate, $id);
        if (!in_array($input['accept_declaration'] ?? false, [true, 1, '1', 'true', 'yes'], true)) {
            throw UniversityException::validation(['accept_declaration' => 'Accept the declaration to submit.']);
        }
        $result = $this->model->transaction(function () use ($branchId, $candidate, $id) {
            $s = $this->model->lockRecSettings($branchId);
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id], true);
            if ($a['status'] !== 'draft') {
                throw UniversityException::conflict('This application is submitted already.', 'ALREADY_SUBMITTED');
            }
            $this->openLine($branchId, (int) $a['line_id']);
            $c = $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['id' => (int) $candidate['id']]);
            $profile = $this->profile($branchId, $candidate);
            $cats = $this->categoryMap($branchId);
            $kinds = array_column($profile['documents'], 'doc_kind');
            $missing = [];
            foreach (['name' => 'name', 'dob' => 'date of birth', 'gender' => 'gender', 'category_id' => 'category'] as $k => $label) {
                if ($c[$k] === null || $c[$k] === '') {
                    $missing[] = $label;
                }
            }
            if ($profile['qualifications'] === []) {
                $missing[] = 'qualifications';
            }
            foreach (['photo', 'signature'] as $k) {
                if (!in_array($k, $kinds, true)) {
                    $missing[] = $k;
                }
            }
            if ($c['category_id'] !== null && (int) ($cats[(int) $c['category_id']]['is_unreserved'] ?? 1) !== 1 && !in_array('category_certificate', $kinds, true)) {
                $missing[] = 'category certificate';
            }
            if ((int) $c['is_pwd'] === 1 && !in_array('pwd_certificate', $kinds, true)) {
                $missing[] = 'disability certificate';
            }
            if ($missing !== []) {
                throw UniversityException::conflict('Before submitting, add: ' . implode(', ', $missing) . '.', 'PROFILE_INCOMPLETE');
            }
            // The profile may have changed since the draft: category, PwD and fee follow the profile at submission.
            $line = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => (int) $a['line_id']]);
            $fee = $this->feeFor((int) $line['advert_id'], (int) $c['category_id'], (int) $c['is_pwd'] === 1, $branchId);
            $paid = $this->model->count(UniversityRecruitmentModel::PAYMENTS, ['application_id' => $id, 'status' => 'paid']) > 0;
            if ($fee > 0 && !$paid) {
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id], ['category_id' => (int) $c['category_id'], 'is_pwd' => (int) $c['is_pwd'],
                    'fee_amount' => self::rupees($fee), 'fee_status' => 'due']);

                return ['fee_due' => self::rupees($fee)];
            }
            $no = $s['application_prefix'] . '-' . substr(($this->today)(), 0, 4) . '-' . str_pad((string) $s['next_application_no'], 5, '0', STR_PAD_LEFT);
            $this->model->update(UniversityRecruitmentModel::REC_SETTINGS, ['fk_branchID' => $branchId], ['next_application_no' => (int) $s['next_application_no'] + 1]);
            $snapshot = ['candidate' => $profile['candidate'], 'qualifications' => $profile['qualifications'], 'experience' => $profile['experience'], 'outputs' => $profile['outputs'],
                'documents' => array_map(static fn ($d) => ['id' => $d['id'], 'doc_kind' => $d['doc_kind'], 'title' => $d['title'], 'file_name' => $d['file_name']], $profile['documents']),
                'category_code' => $cats[(int) $c['category_id']]['code'], 'submitted_at' => ($this->now)()];
            $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id], ['status' => 'submitted', 'application_no' => $no, 'snapshot' => json_encode($snapshot),
                'category_id' => (int) $c['category_id'], 'is_pwd' => (int) $c['is_pwd'], 'fee_status' => $paid ? 'paid' : 'exempt', 'submitted_at' => ($this->now)()]);

            return ['application_no' => $no];
        });
        if (isset($result['fee_due'])) {
            throw UniversityException::conflict('Pay the application fee (' . $result['fee_due'] . ') first.', 'FEE_DUE');
        }
        $this->notify($branchId, (string) $candidate['mobile'], 'Application ' . $result['application_no'] . ' submitted', $schoolName);

        return $this->application($branchId, $candidate, $id);
    }

    /** Withdraws a draft or a submitted application (before the merit list). Fees are not refunded. */
    public function withdraw(int $branchId, array $candidate, int $id): array
    {
        $this->ownApplication($branchId, $candidate, $id);
        $this->model->transaction(function () use ($branchId, $id) {
            $this->model->lockRecSettings($branchId);
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id], true);
            if (!in_array($a['status'], ['draft', 'submitted', 'eligible', 'not_eligible', 'shortlisted', 'not_shortlisted'], true)) {
                throw UniversityException::conflict('This application can no longer be withdrawn.', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityRecruitmentModel::SELECTIONS, ['line_id' => (int) $a['line_id']]) > 0) {
                throw UniversityException::conflict('The merit list is being made; the application can no longer be withdrawn.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id], ['status' => 'withdrawn', 'withdrawn_at' => ($this->now)()]);
        });

        return $this->application($branchId, $candidate, $id);
    }

    /** {text} One objection per application while the provisional list is open for objections (U11b-Q7). */
    public function objection(int $branchId, array $candidate, int $id, array $input): array
    {
        $a = $this->ownApplication($branchId, $candidate, $id);
        $errors = [];
        $text = $this->text($input['text'] ?? null, 2000, 'text', $errors, true, 'Objection');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $line = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => (int) $a['line_id']]);
        if ($line['stage'] !== 'provisional' || $line['objections_until'] === null || ($this->today)() > $line['objections_until']) {
            throw UniversityException::conflict('Objections are taken only while the provisional list is open for them.', 'OBJECTIONS_CLOSED');
        }
        if (!in_array($a['status'], ['eligible', 'not_eligible'], true)) {
            throw UniversityException::conflict('Only an application on the provisional list can be objected.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($branchId, $id, $text) {
            $this->model->lockRecSettings($branchId);
            if ($this->model->row(UniversityRecruitmentModel::OBJECTIONS, ['application_id' => $id]) !== null) {
                throw UniversityException::conflict('You have sent an objection for this application already.', 'OBJECTION_EXISTS');
            }
            $this->model->insert(UniversityRecruitmentModel::OBJECTIONS, ['application_id' => $id, 'text' => $text]);
        });

        return $this->application($branchId, $candidate, $id);
    }

    /** {accept: true|false} Accepts or declines an issued offer before its join-by date. */
    public function respondOffer(int $branchId, array $candidate, int $id, array $input): array
    {
        $this->ownApplication($branchId, $candidate, $id);
        $accept = in_array($input['accept'] ?? null, [true, 1, '1', 'true', 'yes'], true);
        $decline = in_array($input['accept'] ?? null, [false, 0, '0', 'false', 'no'], true);
        if (!$accept && !$decline) {
            throw UniversityException::validation(['accept' => 'Send accept: true or false.']);
        }
        $this->model->transaction(function () use ($branchId, $id, $accept) {
            $this->model->lockRecSettings($branchId);
            $o = $this->model->row(UniversityRecruitmentModel::OFFERS, ['application_id' => $id, 'status' => 'issued'], true);
            if ($o === null) {
                throw UniversityException::conflict('There is no open offer on this application.', 'NO_OFFER');
            }
            if (($this->today)() > $o['join_by']) {
                throw UniversityException::conflict('The offer has expired (join by ' . $o['join_by'] . ').', 'OFFER_EXPIRED');
            }
            $this->model->update(UniversityRecruitmentModel::OFFERS, ['id' => (int) $o['id']], ['status' => $accept ? 'accepted' : 'declined', 'responded_at' => ($this->now)()]);
        });

        return $this->application($branchId, $candidate, $id);
    }

    // -------------------------------------------------------------------- pdfs

    /** @return array{filename:string, pdf:string} */
    public function acknowledgementPdf(int $branchId, array $candidate, int $id, string $schoolName): array
    {
        $a = $this->application($branchId, $candidate, $id);
        if ($a['application_no'] === null) {
            throw UniversityException::conflict('The application is not submitted yet.', 'NOT_SUBMITTED');
        }
        $c = $a['snapshot']['candidate'];
        $rows = '';
        foreach ($a['snapshot']['qualifications'] as $q) {
            $rows .= '<tr><td>' . self::h($q['degree']) . '</td><td>' . self::h($q['subject']) . '</td><td>' . self::h($q['university']) . '</td><td>' . self::h($q['year']) . '</td><td>' . self::h($q['percent']) . '</td></tr>';
        }

        return $this->pdfOf('acknowledgement-' . $a['application_no'], '<h2>' . self::h($schoolName) . '</h2><h3>Application acknowledgement</h3>'
            . '<p><b>Application number:</b> ' . self::h($a['application_no']) . '<br><b>Advertisement:</b> ' . self::h($a['advert_no']) . ' · line ' . $a['line_no'] . ' · ' . self::h($a['designation_name'])
            . ' · ' . self::h($a['unit_name']) . '<br><b>Name:</b> ' . self::h($c['name']) . '<br><b>Date of birth:</b> ' . self::h($c['dob']) . '<br><b>Category:</b> ' . self::h($a['category_code'])
            . ($a['is_pwd'] ? ' (PwD)' : '') . '<br><b>Mobile:</b> ' . self::h($c['mobile']) . '<br><b>Fee:</b> ' . self::h($a['fee_amount']) . ' (' . self::h($a['fee_status']) . ')'
            . '<br><b>Submitted:</b> ' . self::h($a['submitted_at']) . '</p><table><tr><th>Degree</th><th>Subject</th><th>University</th><th>Year</th><th>%</th></tr>' . $rows . '</table>');
    }

    /** Interview call letter of a shortlisted application. */
    public function callLetterPdf(int $branchId, array $candidate, int $id, string $schoolName): array
    {
        $a = $this->application($branchId, $candidate, $id);
        if ($a['interview_at'] === null || !in_array($a['status'], ['shortlisted', 'selected', 'waitlisted', 'not_selected'], true)) {
            throw UniversityException::conflict('There is no interview call for this application yet.', 'NO_CALL_LETTER');
        }

        return $this->pdfOf('call-letter-' . $a['application_no'], '<h2>' . self::h($schoolName) . '</h2><h3>Call letter for interview</h3><p>Application ' . self::h($a['application_no'])
            . '<br>Dear ' . self::h($a['snapshot']['candidate']['name']) . ',</p><p>You are called for the interview for the post of ' . self::h($a['designation_name']) . ' (' . self::h($a['unit_name'])
            . '), advertisement ' . self::h($a['advert_no']) . '.</p><p><b>Date and time:</b> ' . self::h($a['interview_at']) . '<br><b>Venue:</b> ' . self::h($a['interview_venue'])
            . '</p><p>Bring the originals of every document uploaded with the application, and a photo identity card.</p>');
    }

    /** Offer letter of an issued, accepted or joined offer. */
    public function offerLetterPdf(int $branchId, array $candidate, int $id, string $schoolName): array
    {
        $a = $this->application($branchId, $candidate, $id);
        $o = $a['offer'];
        if ($o === null || !in_array($o['status'], ['issued', 'accepted', 'joined'], true)) {
            throw UniversityException::conflict('There is no offer on this application.', 'NO_OFFER');
        }

        return $this->pdfOf('offer-' . $o['letter_no'], '<h2>' . self::h($schoolName) . '</h2><h3>Offer of appointment</h3><p>No. ' . self::h($o['letter_no']) . ' · ' . self::h($o['issued_on'])
            . '</p><p>Dear ' . self::h($a['snapshot']['candidate']['name']) . ',</p><p>On the recommendation of the selection committee, approved by the competent authority, you are offered the post of '
            . self::h($a['designation_name']) . ' in ' . self::h($a['unit_name']) . ' on ' . ($o['level_code'] !== null ? 'pay level ' . self::h($o['level_code']) . ', ' : '') . 'basic pay ' . self::h($o['basic_pay'])
            . ' with allowances as admissible, against a ' . self::h($o['category_code']) . ' point of the roster.</p><p>You will be on probation for ' . (int) $o['probation_months']
            . ' months. Please accept this offer in the portal and join on or before ' . self::h($o['join_by']) . ', after which the offer lapses.</p>');
    }

    // ----------------------------------------------------------------- helpers

    private function openLine(int $branchId, $lineId): array
    {
        $id = self::id($lineId);
        $l = $id === null ? null : $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $id]);
        $a = $l === null ? null : $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => (int) $l['advert_id'], 'fk_branchID' => $branchId]);
        $now = ($this->now)();
        if ($a === null || $a['status'] !== 'published' || $l['stage'] !== 'open' || $a['opens_on'] > substr($now, 0, 10) || $a['closes_at'] <= $now) {
            throw UniversityException::conflict('This post is not open for applications.', 'NOT_OPEN');
        }

        return $l;
    }

    private function ownApplication(int $branchId, array $candidate, int $id): array
    {
        foreach ($this->model->applications($branchId, ['candidate_id' => (int) $candidate['id']]) as $a) {
            if ((int) $a['id'] === $id) {
                return $a;
            }
        }
        throw UniversityException::notFound('Application not found.');
    }

    private function presentApplication(array $a, bool $detail): array
    {
        $line = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => (int) $a['line_id']]);
        $advert = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => (int) $line['advert_id']]);
        $selection = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['line_id' => (int) $a['line_id']]);
        $published = $selection !== null && $selection['status'] === 'published';
        // Eligibility and shortlisting are shown once published to candidates; the result once the merit list is published.
        $status = $a['status'];
        if (in_array($status, ['eligible', 'not_eligible'], true) && $line['provisional_at'] === null) {
            $status = 'submitted';
        }
        if (in_array($status, ['selected', 'waitlisted', 'not_selected'], true) && !$published) {
            $status = 'shortlisted';
        }
        $out = ['id' => (int) $a['id'], 'application_no' => $a['application_no'], 'advert_id' => (int) $advert['id'], 'advert_no' => $advert['advert_no'], 'advert_title' => $advert['title'],
            'closes_at' => $advert['closes_at'], 'line_id' => (int) $a['line_id'], 'line_no' => (int) $line['line_no'], 'designation_name' => $a['designation_name'], 'unit_name' => $a['unit_name'],
            'line_stage' => $line['stage'], 'category_code' => $a['category_code'], 'is_pwd' => (int) $a['is_pwd'] === 1, 'status' => $status, 'fee_amount' => $a['fee_amount'],
            'fee_status' => $a['fee_status'], 'submitted_at' => $a['submitted_at'], 'interview_at' => $status === 'shortlisted' || $published ? $a['interview_at'] : null,
            'interview_venue' => $status === 'shortlisted' || $published ? $a['interview_venue'] : null,
            'eligibility_reason' => $line['provisional_at'] !== null && $a['status'] === 'not_eligible' ? $a['eligibility_reason'] : null,
            'objections_until' => $line['stage'] === 'provisional' ? $line['objections_until'] : null];
        if (!$detail) {
            return $out;
        }
        $objection = $this->model->row(UniversityRecruitmentModel::OBJECTIONS, ['application_id' => (int) $a['id']]);
        $offer = $this->model->offers((int) $a['fk_branchID'], ['application_id' => (int) $a['id']])[0] ?? null;
        $out['snapshot'] = $a['snapshot'] === null ? null : json_decode((string) $a['snapshot'], true);
        $out['objection'] = $objection === null ? null : ['text' => $objection['text'], 'status' => $objection['status'], 'decision_remarks' => $objection['decision_remarks']];
        $out['payments'] = array_map(static fn ($p) => ['order_id' => $p['order_id'], 'mode' => $p['mode'], 'amount' => $p['amount'], 'status' => $p['status'], 'receipt_no' => $p['receipt_no'],
            'paid_at' => $p['paid_at'], 'refund_amount' => $p['refund_amount'], 'refunded_at' => $p['refunded_at']], $this->model->rows(UniversityRecruitmentModel::PAYMENTS, ['application_id' => (int) $a['id']]));
        $out['result'] = null;
        if ($published) {
            $entry = $this->model->row(UniversityRecruitmentModel::MERIT, ['selection_id' => (int) $selection['id'], 'application_id' => (int) $a['id']]);
            $scores = $this->model->scoresOf([(int) $a['id']])[(int) $a['id']] ?? [];
            $out['result'] = ['list' => $entry['list_kind'] ?? null, 'rank' => $entry === null ? null : (int) $entry['rank_no'], 'screening_score' => $a['screening_score'],
                'interview_score' => $a['interview_score'], 'final_score' => $a['final_score'],
                'screening' => array_values(array_map(static fn ($s) => ['item_code' => $s['item_code'], 'points' => $s['points']], $scores))];
        }
        $out['offer'] = $offer === null ? null : ['letter_no' => $offer['letter_no'], 'issued_on' => $offer['issued_on'], 'level_code' => $offer['level_code'], 'basic_pay' => $offer['basic_pay'],
            'probation_months' => (int) $offer['probation_months'], 'join_by' => $offer['join_by'], 'status' => $offer['status'], 'category_code' => $offer['category_code']];

        return $out;
    }

    private function notify(int $branchId, string $mobile, string $text, string $schoolName): void
    {
        if ($this->sms === null) {
            return;
        }
        try {
            ($this->sms)($mobile, 'Recruitment Status', ['name' => $schoolName, '$status' => $text, 'status' => $text], $branchId);
        } catch (Throwable $e) {
            log_message('error', 'Recruitment SMS: ' . $e->getMessage());
        }
    }

    private function pdfOf(string $name, string $body): array
    {
        if ($this->pdf === null) {
            throw new RuntimeException('PDF renderer not configured.');
        }
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #999;padding:3px}th{background:#eee}</style></head><body>'
            . $body . '<p style="color:#666">Generated ' . self::h(($this->now)()) . '.</p></body></html>';

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $name) . '.pdf', 'pdf' => $this->pdf->render($html)];
    }

    private static function h($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    /** @return array{content:string, name:string, mime:string} PDF / JPEG / PNG up to 5 MB. */
    private function readUpload(?array $file): array
    {
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        if ($path === '' || !is_file($path)) {
            throw UniversityException::validation(['file' => 'Attach the file.']);
        }
        $size = (int) filesize($path);
        if ($size <= 0 || $size > 5242880) {
            throw UniversityException::validation(['file' => 'The file must be between 1 byte and 5 MB.']);
        }
        $content = (string) file_get_contents($path);
        foreach ([['%PDF-', 'application/pdf'], ["\xFF\xD8\xFF", 'image/jpeg'], ["\x89PNG\r\n\x1A\n", 'image/png']] as [$magic, $mime]) {
            if (str_starts_with($content, $magic)) {
                if ($mime === 'application/pdf' && preg_match('#/(JavaScript|JS|Launch|EmbeddedFile)\b#', $content)) {
                    throw UniversityException::validation(['file' => 'This PDF contains active content (scripts or attachments). Please upload a plain PDF.']);
                }
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($file['name'] ?? 'file')));

                return ['content' => $content, 'name' => mb_substr($name !== '' ? $name : 'file', 0, 150), 'mime' => $mime];
            }
        }
        throw UniversityException::validation(['file' => 'The file must be PDF, JPEG or PNG.']);
    }

    /** Writes under secure/unirec/{branch}/{candidate}/ (never served by the web server); returns the relative path. */
    private function writeFile(int $branchId, int $candidateId, string $content): string
    {
        if ($this->fileRoot === null) {
            throw new RuntimeException('Recruitment file storage is not configured.');
        }
        $relative = $branchId . '/' . $candidateId . '/' . bin2hex(random_bytes(16)) . '.bin';
        $full = rtrim($this->fileRoot, '/\\') . '/' . $relative;
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0750, true) && !is_dir(dirname($full))) {
            throw new RuntimeException('Cannot create the recruitment file folder.');
        }
        if (file_put_contents($full, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Cannot write the recruitment file.');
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

    public static function presentCandidate(array $c): array
    {
        return ['id' => (int) $c['id'], 'mobile' => $c['mobile'], 'name' => $c['name'], 'father_name' => $c['father_name'], 'dob' => $c['dob'], 'gender' => $c['gender'], 'email' => $c['email'],
            'address' => $c['address'], 'nationality' => $c['nationality'], 'category_id' => $c['category_id'] === null ? null : (int) $c['category_id'],
            'category_certificate_no' => $c['category_certificate_no'], 'is_pwd' => (int) $c['is_pwd'], 'pwd_kind' => $c['pwd_kind'], 'pwd_percent' => $c['pwd_percent'] === null ? null : (int) $c['pwd_percent'],
            'net_qualified' => (int) $c['net_qualified'], 'jrf_qualified' => (int) $c['jrf_qualified'], 'set_qualified' => (int) $c['set_qualified'], 'phd_awarded_on' => $c['phd_awarded_on'],
            'phd_subject' => $c['phd_subject'], 'awards' => $c['awards'], 'award_count' => (int) $c['award_count']];
    }

    public static function presentQualification(array $q): array
    {
        return ['degree_level' => $q['degree_level'], 'degree' => $q['degree'], 'subject' => $q['subject'], 'university' => $q['university'], 'year' => $q['year'] === null ? null : (int) $q['year'],
            'percent' => $q['percent'], 'document_id' => $q['document_id'] === null ? null : (int) $q['document_id']];
    }

    public static function presentExperience(array $e): array
    {
        return ['employer' => $e['employer'], 'post' => $e['post'], 'level' => $e['level'], 'from_date' => $e['from_date'], 'to_date' => $e['to_date'], 'pay' => $e['pay'],
            'document_id' => $e['document_id'] === null ? null : (int) $e['document_id']];
    }

    public static function presentOutput(array $o): array
    {
        return ['output_kind' => $o['output_kind'], 'title' => $o['title'], 'venue' => $o['venue'], 'year' => $o['year'] === null ? null : (int) $o['year'], 'doi_or_isbn' => $o['doi_or_isbn'],
            'peer_reviewed' => (int) $o['peer_reviewed'], 'claimed_points' => $o['claimed_points']];
    }

    public static function presentDocument(array $d): array
    {
        return ['id' => (int) $d['id'], 'doc_kind' => $d['doc_kind'], 'title' => $d['title'], 'file_name' => $d['file_name'], 'mime' => $d['mime'], 'size_bytes' => (int) $d['size_bytes'],
            'created_at' => $d['created_at']];
    }
}
