<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionServiceTools.php';
require_once __DIR__ . '/AdmissionPaymentService.php';
require_once __DIR__ . '/AdmissionDocumentStorage.php';
require_once __DIR__ . '/AdmissionSmsSender.php';

/**
 * Phase 9: selection letter + conversion of a selected application into an
 * ERP student.
 *
 * convert() writes exactly the rows the existing admission does (Student::
 * addstudent + addstudentSetp2: students -> student_session -> student_history
 * -> users), but in ONE transaction, with the admission number reserved under
 * a lock (GET_LOCK) and EC number = its middle part (decision D6), and it is
 * idempotent (converted_student_id, UNIQUE). Existing Student.php is untouched.
 *
 * After commit: the photo is copied to the ERP image server (production), the
 * parent login is sent by SMS only (D7), and the response carries the Step 3
 * fee pre-fill (D4) - the admission fee is entered through the existing Step 3
 * screen, which posts the receipt and voucher.
 */
final class AdmissionConversionService
{
    use AdmissionServiceTools;

    public const CONVERTIBLE = ['selected', 'admission_fee_pending', 'confirmed'];
    public const FORCEABLE = ['unpaid_fees', 'documents_not_verified', 'possible_duplicate'];
    private const LETTER_STATUSES = ['selected', 'admission_fee_pending', 'confirmed'];

    private CI_Controller $ci;
    private AdmissionApplicationService $apps;
    private AdmissionPaymentService $payments;
    private array $config;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->config->load('admission', true);
        $this->config = (array) $this->ci->config->item('admission', 'admission');
        $this->apps = new AdmissionApplicationService();
        $this->payments = new AdmissionPaymentService();
        $this->ci->load->helper('main_helper');
    }

    // ----------------------------------------------------------------
    // Selection letter
    // ----------------------------------------------------------------

    /** $mobile null = admin. */
    public function letterPdf(int $branchID, int $appID, ?string $mobile): array
    {
        $this->payments->assertInstalled();
        $row = $this->application($branchID, $appID);
        $d = $this->apps->detail($branchID, $mobile ?? (string) $row['mobile'], $appID);
        if (!in_array($row['status'], self::LETTER_STATUSES, true) && $row['converted_student_id'] === null) {
            throw new AdmissionException(400, 'The selection letter is available after the student is selected');
        }
        $summary = $this->payments->summary($branchID, $appID, false);
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $school = $this->schoolName($branchID);
        $date = $row['decision_at'] ? date('d M Y', strtotime((string) $row['decision_at'])) : date('d M Y');

        $fees = '';
        foreach ($summary['dues'] as $due) {
            $fees .= '<tr><td>' . $e($due['label']) . '</td><td>Rs. ' . $e(number_format($due['amount'], 2)) . '</td><td>' . $e(ucfirst($due['status'])) . '</td><td>' . $e($due['due_date'] ? date('d M Y', strtotime($due['due_date'])) : '-') . '</td></tr>';
        }
        $pay = [];
        if ($summary['pending_amount'] > 0) {
            if ($summary['options']['online']) {
                $pay[] = 'Pay online from the admission page using your application number and registered mobile.';
            }
            if ($summary['options']['offline']) {
                $pay[] = 'Pay at the school office' . ($summary['options']['offline_instructions'] ? ': ' . $summary['options']['offline_instructions'] : '.');
            }
        }
        $html = $this->payments->letterHead($branchID, $e)
            . '<p style="text-align:right">Date: ' . $e($date) . '<br>Ref: ' . $e($d['application_no']) . '</p>'
            . '<h2 style="text-align:center">ADMISSION SELECTION LETTER</h2>'
            . '<p>Dear Parent / Guardian,</p>'
            . '<p>We are pleased to inform you that <b>' . $e($d['student_name']) . '</b> (application number <b>' . $e($d['application_no']) . '</b>) has been <b>selected for admission</b> to <b>Class '
            . $e(trim(($d['class_name'] ?? '') . ' ' . ($d['section_name'] ?? ''))) . '</b> for the academic session <b>' . $e($d['session_name']) . '</b> at ' . $e(rtrim($school, '.')) . '.</p>'
            . ($fees !== '' ? '<h2>Fees</h2><table><tr><th style="width:auto">Fee</th><th style="width:auto">Amount</th><th style="width:auto">Status</th><th style="width:auto">Due by</th></tr>' . $fees . '</table>' : '')
            . ($pay ? '<h2>How to pay</h2><ul><li>' . implode('</li><li>', array_map($e, $pay)) . '</li></ul>' : '')
            . '<p>Please complete the admission formalities and bring the original documents submitted with the application at the time of admission.</p>'
            . '<p>We look forward to welcoming ' . $e($d['student_name']) . ' to our school.</p>'
            . '<div class="sign">Principal / Admission Office<br>' . $e($school) . '</div>'
            . '<p class="note">This letter is valid only for the student and class named above. Admission is subject to verification of the original documents and payment of the fees.</p></body></html>';
        return ['filename' => 'selection-letter-' . preg_replace('/[^A-Za-z0-9]+/', '-', (string) $d['application_no']) . '.pdf', 'pdf' => $this->apps->renderPdf($html)];
    }

    // ----------------------------------------------------------------
    // Preview + convert
    // ----------------------------------------------------------------

    public function preview(int $branchID, int $appID): array
    {
        $this->payments->assertInstalled();
        $app = $this->application($branchID, $appID);
        if ($app['converted_student_id'] !== null) {
            return ['converted' => true, 'student' => $this->studentSummary((int) $app['converted_student_id']), 'step3_prefill' => $this->step3Prefill($branchID, $app, (int) $app['converted_student_id'])];
        }
        $mapped = $this->mapStudent($branchID, $app);
        $sections = $this->sections((int) $app['class_id']);
        $number = getnew_Admission_Number($branchID);
        $this->payments->syncApplicationDue($app);
        $pendingDues = $this->db()->query("SELECT fee_type, amount FROM admission_fee_dues WHERE application_id = ? AND status = 'pending'", [$appID])->result_array();

        $blockers = [];
        if (!in_array($app['status'], self::CONVERTIBLE, true)) {
            $blockers[] = ['code' => 'status', 'forceable' => false, 'message' => 'Only selected applications can be converted (status: ' . $this->statusLabel($app['status']) . ')'];
        }
        if ($sections === []) {
            $blockers[] = ['code' => 'no_section', 'forceable' => false, 'message' => 'This class has no section. Add a section to the class first (the student / parent app login needs one).'];
        }
        if ($number === false) {
            $blockers[] = ['code' => 'no_admission_prefix', 'forceable' => false, 'message' => 'Set the admission number prefix in General Settings first'];
        }
        if ($pendingDues) {
            $blockers[] = ['code' => 'unpaid_fees', 'forceable' => true, 'message' => 'Unpaid: ' . implode(', ', array_map(static fn ($d) => AdmissionPaymentService::FEE_TYPES[$d['fee_type']] . ' Rs. ' . number_format((float) $d['amount'], 2), $pendingDues))];
        }
        if ($app['document_status'] !== 'verified') {
            $blockers[] = ['code' => 'documents_not_verified', 'forceable' => true, 'message' => 'Documents are not fully verified (' . str_replace('_', ' ', $app['document_status']) . ')'];
        }
        $duplicates = $this->duplicates($branchID, $mapped);
        if ($duplicates) {
            $blockers[] = ['code' => 'possible_duplicate', 'forceable' => true, 'message' => 'Possible duplicate of existing student(s): ' . implode(', ', array_map(static fn ($s) => '#' . $s['id'] . ' ' . $s['name'] . ' (' . $s['admission_no'] . ')', $duplicates))];
        }
        $warnings = [];
        if ($this->db()->select('id')->from('users')->where('username', $mapped['guardian_phone'])->where('role', 'student')->limit(1)->get()->row_array()) {
            $warnings[] = 'A parent app login already exists for ' . $mapped['guardian_phone'] . ' (sibling). Another login row is added, as in the normal admission.';
        }
        if (!$this->config['photo_copy_enabled']) {
            $warnings[] = 'The photo is not copied to the image server on this server (photo_copy_enabled is off outside production)';
        }
        return [
            'converted' => false,
            'can_convert' => !array_filter($blockers, static fn ($b) => !$b['forceable']),
            'blockers' => $blockers,
            'warnings' => $warnings,
            'proposed' => [
                'admission_no' => $number ?: null,
                'ec_no' => $number ? (explode('/', (string) $number)[1] ?? null) : null,
                'admission_date' => date('Y-m-d'),
                'session_id' => (int) $app['session_id'],
                'class_id' => (int) $app['class_id'],
                'section_id' => (int) $app['section_id'] ?: null,
            ],
            'sections' => $sections,
            'student' => $mapped,
            'duplicates' => $duplicates,
        ];
    }

    /**
     * $p: id, section_id, admission_date?, roll_no?, force?: ["unpaid_fees", ...], force_reason?
     */
    public function convert(int $branchID, int $actorID, array $p): array
    {
        $this->payments->assertInstalled();
        $appID = (int) ($p['id'] ?? 0);
        $force = array_values(array_unique(array_map('strval', is_array($p['force'] ?? null) ? $p['force'] : [])));
        if (array_diff($force, self::FORCEABLE)) {
            throw new AdmissionException(400, 'force can contain: ' . implode(', ', self::FORCEABLE));
        }
        $reason = $this->text($p['force_reason'] ?? '', 300, 'force_reason');
        if ($force && mb_strlen($reason) < 3) {
            throw new AdmissionException(400, 'Give force_reason when converting despite ' . implode(', ', $force));
        }
        $date = (string) ($p['admission_date'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            throw new AdmissionException(400, 'admission_date must be YYYY-MM-DD');
        }
        $rollNo = $p['roll_no'] ?? null;
        if ($rollNo !== null && $rollNo !== '' && (!is_numeric($rollNo) || (int) $rollNo < 0)) {
            throw new AdmissionException(400, 'roll_no must be a whole number');
        }
        $sectionID = (int) ($p['section_id'] ?? 0);

        $lock = 'admno_' . $branchID;
        if ((int) $this->db()->query('SELECT GET_LOCK(?, 10) AS l', [$lock])->row()->l !== 1) {
            throw new AdmissionException(409, 'Another admission is being saved right now. Please try again.');
        }
        try {
            $result = $this->transaction(function () use ($branchID, $actorID, $appID, $force, $reason, $date, $rollNo, $sectionID) {
                $app = $this->db()->query('SELECT * FROM admission_applications WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$appID, $branchID])->row_array();
                if (!$app || $app['status'] === 'draft') {
                    throw new AdmissionException(404, 'Application not found');
                }
                if ($app['converted_student_id'] !== null) {
                    return ['already' => true, 'student_id' => (int) $app['converted_student_id'], 'app' => $app];
                }
                if (!in_array($app['status'], self::CONVERTIBLE, true)) {
                    throw new AdmissionException(400, 'Only selected applications can be converted (status: ' . $this->statusLabel($app['status']) . ')');
                }
                $sections = array_column($this->sections((int) $app['class_id']), 'section_id');
                if ($sections === []) {
                    throw new AdmissionException(400, 'This class has no section. Add a section to the class first.');
                }
                if (!in_array($sectionID, $sections, true)) {
                    throw new AdmissionException(400, 'Choose a section of this class (section_id)');
                }
                $this->payments->syncApplicationDue($app);
                if (!in_array('unpaid_fees', $force, true) && $this->db()->query("SELECT id FROM admission_fee_dues WHERE application_id = ? AND status = 'pending' LIMIT 1", [$appID])->row_array()) {
                    throw new AdmissionException(400, 'Fees are not paid yet. Record the payment, waive it, or convert with force ["unpaid_fees"].');
                }
                if (!in_array('documents_not_verified', $force, true) && $app['document_status'] !== 'verified') {
                    throw new AdmissionException(400, 'Documents are not fully verified. Verify them, or convert with force ["documents_not_verified"].');
                }
                $student = $this->mapStudent($branchID, $app);
                $dups = $this->duplicates($branchID, $student);
                if ($dups && !in_array('possible_duplicate', $force, true)) {
                    throw new AdmissionException(400, 'Possible duplicate: student #' . $dups[0]['id'] . ' ' . $dups[0]['name'] . ' (' . $dups[0]['admission_no'] . '). Check, or convert with force ["possible_duplicate"].');
                }
                foreach (['firstname' => 'First name', 'dob' => 'Date of birth', 'gender' => 'Gender', 'guardian_phone' => 'Primary mobile'] as $k => $label) {
                    if (empty($student[$k])) {
                        throw new AdmissionException(400, $label . ' is missing in the application. Correct it with AdmissionApplication/update first.');
                    }
                }

                [$admissionNo, $ecNo] = $this->reserveNumber($branchID);
                $roll = $rollNo !== null && $rollNo !== '' ? (int) $rollNo : $this->nextRoll($branchID, (int) $app['class_id'], $sectionID);
                $studentRow = $this->fitColumns('students', $student + [
                    'created_by' => $branchID, 'parent_id' => 0, 'admission_no' => $admissionNo, 'roll_no' => $roll, 'admission_date' => $date,
                    'UDISE' => '', 'image' => '', 'route_id' => 0, 'vehroute_id' => 0, 'hostel_room_id' => 0,
                    'father_pic' => '', 'mother_pic' => '', 'is_active' => 'yes', 'height' => '', 'weight' => '',
                    'app_key' => '', 'signature' => '', 'parent_app_key' => '', 'note' => '', 'ec_no' => $ecNo, 'mc_no' => '',
                    'device_token' => '', 'steps' => 2, 'Profile_status' => 'Pending', 'house' => '',
                ]);
                $this->db()->insert('students', $studentRow);
                $studentID = (int) $this->db()->insert_id();
                if ($studentID <= 0) {
                    throw new AdmissionException(500, PLEASE_TRY_AGAIN);
                }
                $this->db()->insert('student_session', [
                    'fk_createdby' => $branchID, 'session_id' => (int) $app['session_id'], 'ec_no' => $ecNo, 'mc_no' => 1, 'is_active' => 'yes',
                    'student_id' => $studentID, 'class_id' => (int) $app['class_id'], 'section_id' => $sectionID,
                    'route_id' => 0, 'hostel_room_id' => 0, 'vehroute_id' => 0, 'transport_fees' => 0, 'fees_discount' => 0, 'current_status' => 'Active',
                ]);
                $this->db()->insert('student_history', [
                    'student_id' => $studentID, 'session_id' => (int) $app['session_id'], 'class_id' => (int) $app['class_id'],
                    'section_id' => $sectionID, 'admission_date' => $date, 'yearly_result' => '',
                ]);
                $this->ci->load->helper('main_helper');
                $password = getRandomPassword(10, 10, true);
                $this->db()->insert('users', [
                    'created_byadmin' => $branchID, 'user_id' => $studentID, 'username' => $student['guardian_phone'],
                    'password' => $password, 'childs' => '', 'role' => 'student', 'verification_code' => '', 'is_active' => 'yes', 'fbtoken_id' => '',
                ]);
                $this->db()->update('admission_applications', ['converted_student_id' => $studentID, 'converted_at' => date('Y-m-d H:i:s'), 'status' => 'confirmed', 'section_id' => $sectionID], ['id' => $appID]);
                $this->apps->history($branchID, $appID, $app['status'], 'confirmed', 'converted',
                    'Admission confirmed. Admission number ' . $admissionNo . '. Welcome to ' . rtrim($this->schoolName($branchID), '.') . '!', 'admin', $actorID,
                    array_filter(['student_id' => $studentID, 'admission_no' => $admissionNo, 'forced' => $force ?: null, 'force_reason' => $reason ?: null]));
                $this->log($branchID, $appID, $studentID, $admissionNo, 'success', null, ['section_id' => $sectionID, 'forced' => $force, 'force_reason' => $reason ?: null], $actorID);
                return ['already' => false, 'student_id' => $studentID, 'admission_no' => $admissionNo, 'ec_no' => $ecNo, 'username' => $student['guardian_phone'], 'password' => $password, 'app' => $app];
            });
        } catch (Throwable $throwable) {
            $this->db()->query('SELECT RELEASE_LOCK(?)', [$lock]);
            if ($throwable instanceof AdmissionException) {
                $this->log($branchID, $appID, null, null, 'failed', $throwable->getMessage(), ['forced' => $force], $actorID);
                throw $throwable;
            }
            log_message('error', 'Admission conversion ' . $appID . ': ' . $throwable->getMessage());
            $this->log($branchID, $appID, null, null, 'failed', 'Unexpected error: ' . mb_substr($throwable->getMessage(), 0, 400), ['forced' => $force], $actorID);
            throw new AdmissionException(500, PLEASE_TRY_AGAIN);
        }
        $this->db()->query('SELECT RELEASE_LOCK(?)', [$lock]);

        $app = $this->application($branchID, $appID);
        if ($result['already']) {
            return ['already_converted' => true, 'student' => $this->studentSummary($result['student_id']), 'step3_prefill' => $this->step3Prefill($branchID, $app, $result['student_id'])];
        }
        $photo = $this->copyPhoto($branchID, $app, $result['student_id']);
        $sms = $this->loginSms($branchID, $app, $result['username'], $result['password']);
        return [
            'already_converted' => false,
            'student' => $this->studentSummary($result['student_id']),
            'username' => $result['username'],
            'login_sms' => $sms,
            'photo' => $photo,
            'step3_prefill' => $this->step3Prefill($branchID, $app, $result['student_id']),
        ];
    }

    /** Sends the stored parent login again (SMS only, D7). */
    public function resendLogin(int $branchID, int $appID): array
    {
        $app = $this->application($branchID, $appID);
        if ($app['converted_student_id'] === null) {
            throw new AdmissionException(400, 'This application has not been converted yet');
        }
        $user = $this->db()->select('username, password')->from('users')->where('user_id', (int) $app['converted_student_id'])->where('role', 'student')->order_by('id', 'DESC')->limit(1)->get()->row_array();
        if (!$user) {
            throw new AdmissionException(404, 'No parent login found for this student');
        }
        return ['username' => $user['username'], 'login_sms' => $this->loginSms($branchID, $app, (string) $user['username'], (string) $user['password'])];
    }

    public function logs(int $branchID, int $appID): array
    {
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'status' => $r['status'], 'student_id' => $r['student_id'] !== null ? (int) $r['student_id'] : null,
            'admission_no' => $r['admission_no'], 'error' => $r['error'], 'details' => json_decode((string) $r['details'], true), 'at' => $r['created_at'],
        ], $this->db()->select('*')->from('admission_conversion_logs')->where('fk_branchID', $branchID)->where('application_id', $appID)->order_by('id', 'DESC')->get()->result_array());
    }

    public function step3(int $branchID, int $appID): array
    {
        $app = $this->application($branchID, $appID);
        if ($app['converted_student_id'] === null) {
            throw new AdmissionException(400, 'This application has not been converted yet');
        }
        return $this->step3Prefill($branchID, $app, (int) $app['converted_student_id']);
    }

    // ----------------------------------------------------------------

    /** Application answers -> students columns (catalog map_to), same column names / values as the existing form. */
    private function mapStudent(int $branchID, array $app): array
    {
        $v = json_decode((string) $app['form_data'], true) ?: [];
        $catalog = AdmissionFormSchema::systemFields();
        $out = [];
        foreach ($catalog as $key => $def) {
            $column = $def[4] ?? null;
            if ($column === null || $def[1] === 'file' || !isset($v[$key]) || $v[$key] === '' || $v[$key] === []) {
                continue;
            }
            $out[$column] = is_array($v[$key]) ? implode(', ', $v[$key]) : $v[$key];
        }
        $yesNo = static fn ($x) => in_array($x, ['Yes', 'No'], true) ? $x : 'No';
        $out['single_girl'] = $yesNo($out['single_girl'] ?? 'No');
        $out['specially_abled'] = $yesNo($out['specially_abled'] ?? 'No');
        $out['EWS'] = $yesNo($out['EWS'] ?? 'No');
        if (isset($out['caste'])) {
            $caste = strtoupper(trim((string) $out['caste']));
            if (in_array($caste, ['GENERAL', 'SC', 'ST', 'OBC'], true)) {
                $out['caste'] = $caste;
            } else {
                unset($out['caste']);
            }
        }
        if (isset($out['category_id'])) {
            $out['category_id'] = (int) $out['category_id'] ?: null;
        }
        $out['guardian_phone'] = $out['guardian_phone'] ?? $app['mobile'];
        $out['guardian_name'] = $out['guardian_name'] ?? ($out['father_name'] ?? ($out['mother_name'] ?? ''));
        $out['mobileno'] = $out['mobileno'] ?? ($out['father_phone'] ?? $out['guardian_phone']);
        $out['aadhaar_number'] = $out['aadhaar_number'] ?? '';
        $out['blood_group'] = $out['blood_group'] ?? '';
        if (isset($out['annual_income'])) {
            $out['annual_income'] = (string) $out['annual_income'];
        }
        return $out;
    }

    /** Cuts strings to the column length (existing table widths) so the insert never fails on length. */
    private function fitColumns(string $table, array $row): array
    {
        static $widths = [];
        if (!isset($widths[$table])) {
            $widths[$table] = [];
            foreach ($this->db()->query('SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])->result_array() as $c) {
                $widths[$table][$c['COLUMN_NAME']] = $c['CHARACTER_MAXIMUM_LENGTH'] !== null ? (int) $c['CHARACTER_MAXIMUM_LENGTH'] : null;
            }
        }
        $out = [];
        foreach ($row as $k => $value) {
            if (!array_key_exists($k, $widths[$table])) {
                continue; // e.g. D5 columns before the Phase 9 SQL has run
            }
            $max = $widths[$table][$k];
            $out[$k] = is_string($value) && $max !== null && $max < 65535 ? mb_substr($value, 0, $max) : $value;
        }
        return $out;
    }

    /** Next admission number (existing helper) with EC no = middle part (D6), unique for this branch. */
    private function reserveNumber(int $branchID): array
    {
        $this->ci->load->helper('main_helper');
        $number = getnew_Admission_Number($branchID);
        if ($number === false) {
            throw new AdmissionException(400, 'Set the admission number prefix in General Settings first');
        }
        $parts = explode('/', (string) $number);
        for ($i = 0; $i < 100; $i++) {
            $no = implode('/', $parts);
            $taken = $this->db()->query('SELECT id FROM students WHERE created_by = ? AND (admission_no = ? OR ec_no = ?) LIMIT 1', [$branchID, $no, (string) ($parts[1] ?? '')])->row_array();
            if (!$taken) {
                return [$no, (string) ($parts[1] ?? '')];
            }
            $parts[1] = (string) (((int) ($parts[1] ?? 0)) + 1);
        }
        throw new AdmissionException(409, 'Could not find a free admission number. Please check the admission number settings.');
    }

    private function nextRoll(int $branchID, int $classID, int $sectionID): int
    {
        $this->ci->load->model('StudentModel');
        return (int) $this->ci->StudentModel->getlastrollByclassSection($classID, $sectionID, $branchID) + 1;
    }

    private function sections(int $classID): array
    {
        return array_map(static fn (array $r) => ['section_id' => (int) $r['section_id'], 'section_name' => $r['section']],
            $this->db()->select('cs.section_id, s.section')->from('class_sections cs')->join('sections s', 's.id = cs.section_id', 'inner')
                ->where('cs.class_id', $classID)->order_by('s.section', 'ASC')->get()->result_array());
    }

    private function duplicates(int $branchID, array $s): array
    {
        $db = $this->db();
        $db->select('id, firstname, lastname, admission_no, dob')->from('students')->where('created_by', $branchID)->group_start();
        $any = false;
        if (!empty($s['aadhaar_number'])) {
            $db->where('aadhaar_number', $s['aadhaar_number']);
            $any = true;
        }
        if (!empty($s['firstname']) && !empty($s['dob'])) {
            $phones = array_values(array_filter([$s['guardian_phone'] ?? null, $s['father_phone'] ?? null]));
            $db->or_group_start()->where('firstname', $s['firstname'])->where('dob', $s['dob']);
            if ($phones) {
                $db->group_start()->where_in('guardian_phone', $phones)->or_where_in('father_phone', $phones)->group_end();
            }
            $db->group_end();
            $any = true;
        }
        $db->group_end();
        if (!$any) {
            $db->reset_query();
            return [];
        }
        return array_map(static fn (array $r) => ['id' => (int) $r['id'], 'name' => trim($r['firstname'] . ' ' . $r['lastname']), 'admission_no' => $r['admission_no'], 'dob' => $r['dob']],
            $db->limit(5)->get()->result_array());
    }

    private function studentSummary(int $studentID): array
    {
        $s = $this->db()->select('s.id, s.admission_no, s.ec_no, s.roll_no, s.firstname, s.lastname, s.admission_date, s.image, ss.session_id, ss.class_id, ss.section_id, c.class AS class_name, sec.section AS section_name', false)
            ->from('students s')->join('student_session ss', 'ss.student_id = s.id', 'left')->join('classes c', 'c.id = ss.class_id', 'left')->join('sections sec', 'sec.id = ss.section_id', 'left')
            ->where('s.id', $studentID)->limit(1)->get()->row_array() ?: [];
        return [
            'student_id' => $studentID, 'admission_no' => $s['admission_no'] ?? null, 'ec_no' => $s['ec_no'] ?? null, 'roll_no' => isset($s['roll_no']) ? (int) $s['roll_no'] : null,
            'name' => trim(($s['firstname'] ?? '') . ' ' . ($s['lastname'] ?? '')), 'admission_date' => $s['admission_date'] ?? null, 'image' => $s['image'] ?? null,
            'session_id' => isset($s['session_id']) ? (int) $s['session_id'] : null, 'class_id' => isset($s['class_id']) ? (int) $s['class_id'] : null, 'class_name' => $s['class_name'] ?? null,
            'section_id' => isset($s['section_id']) ? (int) $s['section_id'] : null, 'section_name' => $s['section_name'] ?? null,
        ];
    }

    /** D4: what the existing Step 3 fee screen should start with for the new student. */
    private function step3Prefill(int $branchID, array $app, int $studentID): array
    {
        $paid = $this->db()->query("SELECT * FROM admission_payments WHERE application_id = ? AND fee_type = 'admission' AND status = 'success' ORDER BY id", [(int) $app['id']])->result_array();
        $amount = round(array_sum(array_map(static fn ($p) => (float) $p['amount'], $paid)), 2);
        $methods = array_values(array_unique(array_column($paid, 'payment_method')));
        $refs = array_map(static fn ($p) => $p['receipt_no'] . ($p['gateway_txn_id'] ? ' txn ' . $p['gateway_txn_id'] : '') . ($p['reference_no'] ? ' ref ' . $p['reference_no'] : ''), $paid);
        $other = $this->db()->query("SELECT fee_type, SUM(amount) AS amount FROM admission_payments WHERE application_id = ? AND fee_type <> 'admission' AND status = 'success' GROUP BY fee_type", [(int) $app['id']])->result_array();
        return [
            'student_id' => $studentID,
            'recived_payment' => $amount,
            'payment_type' => $amount > 0 ? (count($methods) === 1 ? ($methods[0] === 'online' ? 'online' : $methods[0]) : 'online') : null,
            'receipt_date' => $paid ? date('Y-m-d', strtotime((string) end($paid)['paid_at'])) : null,
            'notes' => $amount > 0 ? 'Online admission ' . $app['application_no'] . ': admission fee paid - ' . implode('; ', $refs) : 'Online admission ' . $app['application_no'],
            'already_received' => array_map(static fn ($r) => ['fee_type' => $r['fee_type'], 'amount' => (float) $r['amount'], 'note' => 'Already posted by the admission module - do not enter again'], $other),
        ];
    }

    private function copyPhoto(int $branchID, array $app, int $studentID): array
    {
        if (!$this->config['photo_copy_enabled']) {
            return ['copied' => false, 'reason' => 'disabled_in_this_environment'];
        }
        $doc = $this->db()->select('stored_name, original_name, mime')->from('admission_documents')->where('application_id', (int) $app['id'])->where('field_key', 'photo')->limit(1)->get()->row_array();
        $path = $doc ? (new AdmissionDocumentStorage())->path($branchID, (int) $app['id'], (string) $doc['stored_name']) : null;
        if ($path === null) {
            return ['copied' => false, 'reason' => 'no_photo'];
        }
        try {
            $base = rtrim((string) $this->ci->config->item('image_base_url'), '/');
            $fileName = time() . '_adm' . (int) $app['id'];
            $ch = curl_init($base . '/upload.php');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
                CURLOPT_POSTFIELDS => ['folder' => 'school_' . $branchID . '/student/profile', 'filename' => $fileName,
                    'image' => new CURLFile($path, (string) $doc['mime'], $fileName . '.' . pathinfo((string) $doc['stored_name'], PATHINFO_EXTENSION))],
            ]);
            $response = json_decode((string) curl_exec($ch), true);
            curl_close($ch);
            if (is_array($response) && !empty($response['success']) && !empty($response['filename'])) {
                $this->db()->update('students', ['image' => mb_substr((string) $response['filename'], 0, 100)], ['id' => $studentID]);
                return ['copied' => true, 'image' => $response['filename']];
            }
            return ['copied' => false, 'reason' => 'upload_failed'];
        } catch (Throwable $throwable) {
            log_message('error', 'Admission photo copy: ' . $throwable->getMessage());
            return ['copied' => false, 'reason' => 'upload_failed'];
        }
    }

    /** D7: login by SMS only (template "Admission Login"); sent whatever notify_sms is. */
    private function loginSms(int $branchID, array $app, string $username, string $password): array
    {
        $result = (new AdmissionSmsSender())->send($username, 'Admission Login', [
            'student_name' => $app['student_name'], 'school_name' => $this->schoolName($branchID), 'username' => $username, 'password' => $password,
            'application_no' => $app['application_no'],
        ], $branchID);
        return ['sent' => $result['sent'], 'reason' => $result['reason']];
    }

    private function log(int $branchID, int $appID, ?int $studentID, ?string $admissionNo, string $status, ?string $error, array $details, int $actorID): void
    {
        try {
            $this->db()->insert('admission_conversion_logs', [
                'fk_branchID' => $branchID, 'application_id' => $appID, 'student_id' => $studentID, 'admission_no' => $admissionNo,
                'status' => $status, 'error' => $error !== null ? mb_substr($error, 0, 500) : null, 'details' => json_encode($details), 'actor_id' => $actorID,
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'Admission conversion log: ' . $throwable->getMessage());
        }
    }

    private function application(int $branchID, int $id): array
    {
        $row = $id > 0 ? $this->db()->select('*')->from('admission_applications')->where('id', $id)->where('fk_branchID', $branchID)->limit(1)->get()->row_array() : null;
        if (!$row || $row['status'] === 'draft') {
            throw new AdmissionException(404, 'Application not found');
        }
        return $row;
    }
}
