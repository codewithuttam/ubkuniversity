<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Grade cards (module U5c, E5c-Q9).
 *
 * - One valid card per published result version, numbered from series
 *   grade_card (default GC{YY}{SEQ6}, running number per academic year).
 *   A new version supersedes the old card; cancelling needs a reason.
 * - The QR token is "<branch>-G<43 chars>", an HMAC of the serial with the
 *   exam key; only its SHA-256 is stored. The public check is
 *   api/university/exam-verify/{token} (shared with hall tickets).
 * - The first print is the original; every later print counts a duplicate
 *   and is marked DUPLICATE. Withheld results get no card.
 */
final class UniversityGradeCardService
{
    use UniversityExamSupport;

    public const DEFAULT_PATTERN = 'GC{YY}{SEQ6}';
    private const SEQ_SCOPES = ['branch', 'year'];
    private const MAX_BATCH = 300;

    private $model;
    private UniversityScopeService $scopes;
    private string $secret;
    private string $verifyBase;
    /** @var object|null with render(string $html): string and qrDataUri(string $text): string */
    private $pdf;
    /** @var callable|null */
    private $photo;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, string $secret, string $verifyBase, $pdf = null, ?callable $photo = null, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->secret = $secret;
        $this->verifyBase = rtrim($verifyBase, '/') . '/';
        $this->pdf = $pdf;
        $this->photo = $photo;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    // ---------------------------------------------------------------- series

    public function series(array $actor): array
    {
        $this->assertReady($actor);
        $row = $this->model->numberSeries($actor['branch_id'], 'grade_card');

        return ['pattern' => $row['pattern'] ?? self::DEFAULT_PATTERN, 'seq_scope' => $row['seq_scope'] ?? 'year', 'is_default' => $row === null,
            'tokens' => ['{YYYY}' => 'Start year of the exam session\'s academic year', '{YY}' => 'Same, 2 digits', '{PROG}' => 'Programme code', '{SEQ3}..{SEQ6}' => 'Running number (exactly one)']];
    }

    /** {pattern, seq_scope: branch|year} — exam office. */
    public function saveSeries(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $errors = [];
        $pattern = is_string($input['pattern'] ?? null) ? trim($input['pattern']) : '';
        if ($pattern === '' || strlen($pattern) > 100 || preg_match_all('/\{SEQ[3-6]\}/', $pattern) !== 1 || preg_match('/^[A-Za-z0-9\/\-_.]*$/', (string) preg_replace('/\{(YYYY|YY|PROG|SEQ[3-6])\}/', '', $pattern)) !== 1) {
            $errors['pattern'] = 'Use letters, digits, - / _ . and the tokens {YYYY} {YY} {PROG}, with exactly one {SEQ3}..{SEQ6}; up to 100 characters.';
        }
        $scope = $this->choice($input['seq_scope'] ?? null, self::SEQ_SCOPES, 'seq_scope', $errors, 'year');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->saveNumberSeries($actor['branch_id'], 'grade_card', ['pattern' => $pattern, 'seq_scope' => $scope, 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', 0, [], ['pattern' => $pattern, 'seq_scope' => $scope], 'Grade card number pattern saved');

        return $this->series($actor);
    }

    private function nextSerial(array $actor, array $result): string
    {
        $series = $this->model->numberSeries($actor['branch_id'], 'grade_card');
        if ($series === null) {
            $this->model->saveNumberSeries($actor['branch_id'], 'grade_card', ['pattern' => self::DEFAULT_PATTERN, 'seq_scope' => 'year', 'updated_by' => $actor['id']]);
            $series = $this->model->numberSeries($actor['branch_id'], 'grade_card');
        }
        $session = $this->model->findSession($actor['branch_id'], (int) $result['session_id']);
        $year = substr((string) $session['year_start'], 0, 4);
        $scopeKey = $series['seq_scope'] === 'year' ? 'Y' . (int) $session['academy_year_id'] : 'ALL';
        $prog = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $result['programme_code']));
        for ($i = 0; $i < 50; $i++) {
            $seq = $this->model->nextCounter((int) $series['id'], $scopeKey);
            $serial = (string) preg_replace_callback('/\{(YYYY|YY|PROG|SEQ([3-6]))\}/', static function (array $m) use ($year, $prog, $seq): string {
                if ($m[1] === 'YYYY') {
                    return $year;
                }
                if ($m[1] === 'YY') {
                    return substr($year, 2);
                }

                return $m[1] === 'PROG' ? $prog : str_pad((string) $seq, (int) $m[2], '0', STR_PAD_LEFT);
            }, (string) $series['pattern']);
            if (strlen($serial) > 40) {
                throw UniversityException::conflict('The grade card number pattern makes numbers longer than 40 characters. Shorten it.', 'PATTERN_TOO_LONG');
            }
            if (!$this->model->cardSerialTaken($actor['branch_id'], $serial)) {
                return $serial;
            }
        }
        throw UniversityException::conflict('Could not find a free grade card number. Check the pattern.', 'SERIES_EXHAUSTED');
    }

    // ----------------------------------------------------------------- token

    private function token(int $branchId, string $serial): string
    {
        if (strlen($this->secret) < 16) {
            throw UniversityException::conflict('Grade cards need the exam key (UNIVEXAM_SECRET_KEY) or the application encryption key to be set on the server. Please contact support.', 'NOT_CONFIGURED');
        }

        return $branchId . '-G' . substr(rtrim(strtr(base64_encode(hash_hmac('sha256', 'univexam-gradecard|' . $branchId . '|' . $serial, $this->secret, true)), '+/', '-_'), '='), 0, 43);
    }

    private static function tokenHash(string $token): string
    {
        return hash('sha256', substr($token, (int) strpos($token, '-') + 1));
    }

    // ----------------------------------------------------------------- cards

    private function requireResult(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findResult($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Result not found.');
        }
        $this->assertInScope($actor, (int) $row['org_unit_id']);

        return $row;
    }

    private function assertCardable(array $result): void
    {
        if ($result['status'] !== 'published') {
            throw UniversityException::conflict('Grade cards are issued only for the current published version.', 'NOT_PUBLISHED');
        }
        if ($result['result'] === 'withheld') {
            throw UniversityException::conflict('A withheld result gets no grade card.', 'WITHHELD');
        }
    }

    /** Valid card of the result, issued now when missing (inside the caller's transaction). */
    private function ensureCard(array $actor, array $result): array
    {
        $card = $this->model->cardsOfResults([(int) $result['id']])[(int) $result['id']] ?? null;
        if ($card !== null) {
            return $card;
        }
        $serial = $this->nextSerial($actor, $result);
        $id = $this->model->writeRow('univexam_grade_cards', ['fk_branchID' => $actor['branch_id'], 'result_id' => (int) $result['id'], 'serial_no' => $serial,
            'token_hash' => self::tokenHash($this->token($actor['branch_id'], $serial)), 'issued_by' => $actor['id'], 'issued_at' => ($this->now)()]);

        return $this->model->cardsOfResults([(int) $result['id']])[(int) $result['id']] + ['new' => $id];
    }

    /** Issues missing cards for the batch's published results — exam office. */
    public function issueBatch(array $actor, int $batchId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $batch = $batchId > 0 ? $this->model->findBatch($actor['branch_id'], $batchId) : null;
        if ($batch === null) {
            throw UniversityException::notFound('Result batch not found.');
        }
        if ($batch['status'] !== 'published') {
            throw UniversityException::conflict('The batch is not published.', 'NOT_PUBLISHED');
        }
        $results = array_values(array_filter($this->model->batchResults($batchId), static fn ($r) => $r['status'] === 'published' && $r['result'] !== 'withheld'));
        $issued = (int) $this->model->transaction(function () use ($actor, $results) {
            $n = 0;
            foreach ($results as $r) {
                $n += isset($this->ensureCard($actor, $r)['new']) ? 1 : 0;
            }

            return $n;
        });
        $this->log($actor, 'CREATE', $batchId, [], ['issued' => $issued], 'Grade cards issued');

        return ['batch_id' => $batchId, 'issued' => $issued, 'results' => count($results)];
    }

    /** Grade card data of a result (no print counted). */
    public function card(array $actor, int $resultId): array
    {
        $this->assertReady($actor);
        $result = $this->requireResult($actor, $resultId);
        $card = $this->model->cardsOfResults([$resultId])[$resultId] ?? null;

        return $this->cardData($actor, $result, $card);
    }

    private function cardData(array $actor, array $result, ?array $card): array
    {
        $entries = $this->model->entries([(int) $result['id']])[(int) $result['id']] ?? [];

        return [
            'institution' => $this->model->branchHeader($actor['branch_id']),
            'card' => $card === null ? null : ['id' => (int) $card['id'], 'serial_no' => $card['serial_no'], 'status' => $card['status'], 'duplicates' => (int) $card['duplicates'],
                'issued_at' => $card['issued_at'], 'last_printed_at' => $card['last_printed_at'], 'verification_url' => $this->verifyBase . rawurlencode($this->token($actor['branch_id'], (string) $card['serial_no']))],
            'student' => ['name' => $this->name($result), 'enrolment_no' => $result['enrolment_no'], 'seat_no' => $result['seat_no'], 'photo' => $result['photo'],
                'programme_code' => $result['programme_code'], 'programme_name' => $result['programme_name']],
            'session' => ['code' => $result['session_code'], 'name' => $result['session_name']],
            'result' => ['id' => (int) $result['id'], 'semester_no' => (int) $result['semester_no'], 'version' => $result['version'] === null ? null : (int) $result['version'],
                'status' => $result['status'], 'credits_registered' => $result['credits_registered'], 'credits_earned' => $result['credits_earned'], 'sgpa' => $result['sgpa'],
                'cgpa' => $result['cgpa'], 'percentage' => $result['percentage'], 'result' => $result['result'], 'division' => $result['division_name']],
            'courses' => array_values(array_map(static fn ($e) => ['course_code' => $e['course_code'], 'course_title' => $e['course_title'], 'credits' => $e['credits'],
                'grade' => $e['grade'], 'grade_point' => $e['grade_point'], 'credit_points' => $e['credit_points'], 'attempt' => (int) $e['attempt']], $entries)),
        ];
    }

    /**
     * {result_ids} up to 300 — exam office. Issues missing cards and counts
     * the print: the first is the original, later ones are duplicates.
     *
     * @return array{filename: string, pdf: string, count: int}
     */
    public function pdf(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $ids = is_array($input['result_ids'] ?? null) && array_is_list($input['result_ids']) && count($input['result_ids']) <= self::MAX_BATCH
            ? array_values(array_unique(array_filter(array_map(fn ($v) => $this->positiveInt(is_int($v) ? $v : (string) $v), $input['result_ids'])))) : [];
        if ($ids === []) {
            throw UniversityException::validation(['result_ids' => 'Send a list of up to ' . self::MAX_BATCH . ' result ids.']);
        }
        $results = [];
        foreach ($ids as $id) {
            $results[$id] = $this->requireResult($actor, $id);
            $this->assertCardable($results[$id]);
        }
        $pages = $this->model->transaction(function () use ($actor, $results) {
            $pages = [];
            foreach ($results as $id => $r) {
                $card = $this->ensureCard($actor, $r);
                $duplicate = $card['last_printed_at'] !== null;
                $this->model->updateRow('univexam_grade_cards', (int) $card['id'], ['last_printed_at' => ($this->now)()] + ($duplicate ? ['duplicates' => (int) $card['duplicates'] + 1] : []));
                $pages[] = $this->cardHtml($this->cardData($actor, $r, $card), $duplicate);
            }

            return $pages;
        });
        $this->log($actor, 'UPDATE', 0, [], ['result_ids' => $ids], 'Grade cards printed');
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>' . self::CSS . '</style></head><body>' . implode('<div class="break"></div>', $pages) . '</body></html>';

        return ['filename' => 'grade-cards-' . ($this->today)() . '.pdf', 'pdf' => $this->pdf->render($html), 'count' => count($pages)];
    }

    private const CSS = 'body{font-family:"DejaVu Sans",sans-serif;font-size:11px;color:#111}h1{font-size:16px;margin:0}h2{font-size:13px;margin:4px 0 8px}'
        . '.head{display:table;width:100%}.head>div{display:table-cell;vertical-align:top}.photo{width:85px;height:105px;border:1px solid #999}.qr{width:90px;height:90px}'
        . 'table{border-collapse:collapse;width:100%;margin-top:10px}th,td{border:1px solid #777;padding:4px 5px;text-align:left}th{background:#eee}.r{text-align:right}'
        . '.dup{color:#a00;font-weight:bold;font-size:13px}.sum td{border:none;padding:2px 8px 2px 0}.break{page-break-after:always}'
        . '.sign{margin-top:40px;display:table;width:100%}.sign>div{display:table-cell;text-align:center}';

    private function cardHtml(array $c, bool $duplicate): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $photo = $this->photo !== null && $c['student']['photo'] ? ($this->photo)((string) $c['student']['photo']) : null;
        $qr = $this->pdf->qrDataUri($c['card']['verification_url']);
        $rows = '';
        foreach ($c['courses'] as $k) {
            $rows .= '<tr><td>' . $e($k['course_code']) . '</td><td>' . $e($k['course_title']) . '</td><td class="r">' . $e($k['credits']) . '</td><td>' . $e($k['grade'])
                . '</td><td class="r">' . $e($k['grade_point']) . '</td><td class="r">' . $e($k['credit_points']) . '</td></tr>';
        }
        $r = $c['result'];

        return '<div class="head"><div><h1>' . $e($c['institution']['name']) . '</h1><div>' . $e($c['institution']['address']) . '</div>'
            . '<h2>Grade card: ' . $e($c['session']['name']) . '</h2>' . ($duplicate ? '<div class="dup">DUPLICATE</div>' : '')
            . '<div>Serial no: <b>' . $e($c['card']['serial_no']) . '</b></div><div>Name: <b>' . $e($c['student']['name']) . '</b></div>'
            . '<div>Enrolment no: ' . $e($c['student']['enrolment_no']) . ', seat no: ' . $e($c['student']['seat_no']) . '</div>'
            . '<div>Programme: ' . $e($c['student']['programme_name']) . ' (' . $e($c['student']['programme_code']) . '), semester ' . $e($r['semester_no']) . '</div></div>'
            . '<div style="width:95px">' . ($photo !== null ? '<img class="photo" src="' . $photo . '">' : '<div class="photo"></div>') . '</div>'
            . '<div style="width:100px"><img class="qr" src="' . $qr . '"></div></div>'
            . '<table><tr><th>Course</th><th>Title</th><th class="r">Credits</th><th>Grade</th><th class="r">Grade point</th><th class="r">Credit points</th></tr>' . $rows . '</table>'
            . '<table class="sum"><tr><td>Credits earned: <b>' . $e($r['credits_earned']) . '</b> of ' . $e($r['credits_registered']) . '</td><td>SGPA: <b>' . $e($r['sgpa'] ?? '-') . '</b></td>'
            . '<td>CGPA: <b>' . $e($r['cgpa'] ?? '-') . '</b></td>' . ($r['percentage'] !== null ? '<td>Percentage: ' . $e($r['percentage']) . '</td>' : '')
            . '<td>Result: <b>' . $e(strtoupper((string) $r['result'])) . '</b></td>' . ($r['division'] !== null ? '<td>' . $e($r['division']) . '</td>' : '') . '</tr></table>'
            . '<div>Version ' . $e($r['version']) . ', issued ' . $e(substr((string) $c['card']['issued_at'], 0, 10)) . '</div>'
            . '<div class="sign"><div>Checked by</div><div>Controller of Examinations</div></div>';
    }

    /** {reason} — exam office. */
    public function cancel(array $actor, int $cardId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $card = $cardId > 0 ? $this->model->findCard($actor['branch_id'], $cardId) : null;
        if ($card === null) {
            throw UniversityException::notFound('Grade card not found.');
        }
        if ($card['status'] !== 'valid') {
            throw UniversityException::conflict('Only a valid grade card can be cancelled.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateRow('univexam_grade_cards', $cardId, ['status' => 'cancelled', 'cancel_reason' => $reason, 'status_changed_at' => ($this->now)()]);
        $this->log($actor, 'UPDATE', $cardId, ['status' => 'valid', 'serial_no' => $card['serial_no']], ['status' => 'cancelled', 'reason' => $reason], 'Grade card cancelled');

        return ['id' => $cardId, 'serial_no' => $card['serial_no'], 'status' => 'cancelled'];
    }

    /**
     * Public check behind the QR code (no login). The caller has switched to
     * the tenant of the token's branch. Unknown or foreign tokens give the
     * same 404.
     */
    public function verify(int $branchId, string $token): array
    {
        $notFound = new UniversityException(404, 'This grade card could not be verified.', 'VERIFICATION_FAILED');
        if (!$this->model->isAvailable()) {
            throw $notFound;
        }
        $row = $this->model->cardByHash(self::tokenHash($token));
        if ($row === null || (int) $row['fk_branchID'] !== $branchId || !hash_equals($this->token($branchId, (string) $row['serial_no']), $token)) {
            throw $notFound;
        }
        $out = ['valid' => $row['status'] === 'valid', 'status' => $row['status'], 'document' => 'grade_card', 'serial_no' => $row['serial_no'],
            'session' => $row['session_name'], 'enrolment_no' => $row['enrolment_no'], 'name' => $this->name($row),
            'programme' => $row['programme_name'] . ' (' . $row['programme_code'] . ')', 'semester_no' => (int) $row['semester_no'], 'version' => (int) $row['version'],
            'sgpa' => $row['sgpa'], 'cgpa' => $row['cgpa'], 'result' => $row['result']];
        if ($row['status'] === 'superseded') {
            $out['current_serial_no'] = $this->model->currentCardSerial((int) $row['student_academic_id'], (int) $row['semester_no']);
        }

        return $out;
    }
}
