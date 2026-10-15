<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read-only bridge between the certificate engine and the existing ERP
 * tables (students, student_session, staff, settings, academy_years,
 * fee_receipt, libary_fine/book_issues, student_attendences). It fills the
 * keys listed in CertificatePlaceholderCatalog and nothing else, and never
 * writes to an ERP table.
 *
 * Every lookup is scoped by branch: students by students.created_by, staff
 * by staff.fk_branchID - the same scoping the existing ERP models use.
 */
class CertificateDataProvider
{
    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    private const IMAGE_MIME = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** @var object CI_DB query builder */
    private $db;
    /** @var array<string,string> source => directory relative to $publicRoot */
    private array $imageDirs;
    private string $publicRoot;

    /**
     * @param array<string,string> $imageDirs from config certificate_image_dirs
     */
    public function __construct($db, array $imageDirs, string $publicRoot)
    {
        $this->db = $db;
        $this->imageDirs = $imageDirs;
        $this->publicRoot = rtrim($publicRoot, '/\\') . DIRECTORY_SEPARATOR;
    }

    /**
     * Resolves every group the certificate type is allowed to use.
     *
     * @param list<string> $groups
     * @return array{data:array<string,array<string,mixed>>,entity_name:string,images:array<string,?string>,session_id:int}
     */
    public function collect(int $branchID, string $entityType, int $entityId, int $sessionId, array $groups): array
    {
        $data = [];
        $images = [];

        $data['school'] = $this->school($branchID);
        $images['school_logo'] = $data['school']['_logo_file'] !== '' ? $this->imagePath('school_logo', $data['school']['_logo_file']) : null;
        unset($data['school']['_logo_file']);

        if ($entityType === 'student') {
            $student = $this->student($branchID, $entityId, $sessionId);
            if ($student === null) {
                throw CertificateException::notFound('Student');
            }
            $sessionId = $student['_session_id'];
            $studentSessionId = $student['_student_session_id'];
            $images['student_photo'] = $student['_photo_file'] !== '' ? $this->imagePath('student_photo', $student['_photo_file']) : null;
            unset($student['_session_id'], $student['_student_session_id'], $student['_photo_file']);
            $data['student'] = $student;
            $entityName = (string) $student['full_name'];

            if (in_array('attendance', $groups, true)) {
                $data['attendance'] = $this->attendance($branchID, $studentSessionId);
            }
            if (in_array('fees', $groups, true)) {
                $data['fees'] = $this->fees($branchID, $entityId, $sessionId);
            }
            if (in_array('library', $groups, true)) {
                $data['library'] = $this->library($branchID, $entityId);
            }
        } else {
            $staff = $this->staff($branchID, $entityId);
            if ($staff === null) {
                throw CertificateException::notFound('Staff member');
            }
            $images['staff_photo'] = $staff['_photo_file'] !== '' ? $this->imagePath('staff_photo', $staff['_photo_file']) : null;
            unset($staff['_photo_file']);
            $data['staff'] = $staff;
            $entityName = (string) $staff['full_name'];
        }

        if (in_array('session', $groups, true) && $sessionId > 0) {
            $data['session'] = $this->session($branchID, $sessionId);
        }

        return ['data' => $data, 'entity_name' => $entityName, 'images' => $images, 'session_id' => $sessionId];
    }

    /**
     * @return array<string,mixed>
     */
    public function school(int $branchID): array
    {
        $settings = $this->db->select('name, address, logo, affliated_board_id')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array() ?: [];
        $branch = $this->db->select('branch_name, email, conatct_number')->from('branch')->where('branch_id', $branchID)->limit(1)->get()->row_array() ?: [];
        $board = null;
        if (!empty($settings['affliated_board_id'])) {
            $board = $this->db->select('name')->from('affliated_boards')->where('id', (int) $settings['affliated_board_id'])->limit(1)->get()->row_array()['name'] ?? null;
        }

        return [
            'name'              => $this->str($settings['name'] ?? $branch['branch_name'] ?? ''),
            'address'           => $this->str($settings['address'] ?? ''),
            'phone'             => $this->str($branch['conatct_number'] ?? ''),
            'email'             => $this->str($branch['email'] ?? ''),
            'affiliation_board' => $this->str($board ?? ''),
            '_logo_file'        => $this->str($settings['logo'] ?? ''),
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function student(int $branchID, int $studentId, int $sessionId): ?array
    {
        $student = $this->db->from('students')->where('id', $studentId)->where('created_by', $branchID)->limit(1)->get()->row_array();
        if (!$student) {
            return null;
        }

        // Enrolment row for the requested session; fall back to the latest one
        // (e.g. a TC for a student who left before the current session).
        $this->db->select('ss.id, ss.session_id, ss.is_active, c.class, s.section')
            ->from('student_session ss')
            ->join('classes c', 'c.id = ss.class_id', 'left')
            ->join('sections s', 's.id = ss.section_id', 'left')
            ->where('ss.student_id', $studentId);
        $enrolments = $this->db->order_by('ss.id', 'DESC')->get()->result_array();
        $enrolment = null;
        foreach ($enrolments as $row) {
            if ((int) $row['session_id'] === $sessionId) {
                $enrolment = $row;
                break;
            }
        }
        $enrolment ??= $enrolments[0] ?? ['id' => 0, 'session_id' => $sessionId, 'class' => '', 'section' => ''];

        $first = $this->str($student['firstname'] ?? '');
        $last = $this->str($student['lastname'] ?? '');
        $class = $this->str($enrolment['class'] ?? '');
        $section = $this->str($enrolment['section'] ?? '');

        return [
            'full_name'           => trim($first . ' ' . $last),
            'first_name'          => $first,
            'last_name'           => $last,
            'admission_no'        => $this->str($student['admission_no'] ?? ''),
            'roll_no'             => $this->str($student['roll_no'] ?? ''),
            'admission_date'      => $this->date($student['admission_date'] ?? null),
            'dob'                 => $this->date($student['dob'] ?? null),
            'gender'              => $this->str($student['gender'] ?? ''),
            'father_name'         => $this->str($student['father_name'] ?? ''),
            'mother_name'         => $this->str($student['mother_name'] ?? ''),
            'guardian_name'       => $this->str($student['guardian_name'] ?? ''),
            'religion'            => $this->str($student['religion'] ?? ''),
            'caste'               => $this->str($student['caste'] ?? ''),
            'address'             => $this->str($student['address'] ?? ''),
            'mobile'              => $this->str($student['mobileno'] ?? ''),
            'blood_group'         => $this->str($student['blood_group'] ?? ''),
            'house'               => $this->str($student['house'] ?? ''),
            'udise_no'            => $this->str($student['UDISE'] ?? ''),
            'aadhaar_masked'      => $this->maskAadhaar((string) ($student['aadhaar_number'] ?? '')),
            'class'               => $class,
            'section'             => $section,
            'class_section'       => trim($class . ($section !== '' ? ' - ' . $section : '')),
            'last_school_name'    => $this->str($student['last_school_name'] ?? ''),
            'status'              => ($student['is_active'] ?? '') === 'yes' ? 'Active' : 'Left',
            '_session_id'         => (int) ($enrolment['session_id'] ?? $sessionId),
            '_student_session_id' => (int) ($enrolment['id'] ?? 0),
            '_photo_file'         => $this->str($student['image'] ?? ''),
        ];
    }

    /**
     * Working days = distinct marked dates except holidays; present days count
     * Present and Late as 1 and Half Day as 0.5 (attendence_type names).
     *
     * @return array<string,mixed>
     */
    public function attendance(int $branchID, int $studentSessionId): array
    {
        $empty = ['total_working_days' => '0', 'total_present_days' => '0', 'attendance_percentage' => '0'];
        if ($studentSessionId <= 0) {
            return $empty;
        }

        $typeIds = ['present' => [], 'half' => [], 'holiday' => []];
        foreach ($this->db->select('id, type')->from('attendence_type')->get()->result_array() as $type) {
            $name = strtolower(trim((string) $type['type']));
            if ($name === 'present' || $name === 'late' || $name === 'late with excuse') {
                $typeIds['present'][] = (int) $type['id'];
            } elseif ($name === 'half day') {
                $typeIds['half'][] = (int) $type['id'];
            } elseif ($name === 'holiday') {
                $typeIds['holiday'][] = (int) $type['id'];
            }
        }

        $rows = $this->db->select('date, attendence_type_id')->from('student_attendences')
            ->where('student_session_id', $studentSessionId)->where('fk_branchID', $branchID)
            ->order_by('id', 'ASC')->get()->result_array();
        $byDate = [];
        foreach ($rows as $row) {
            $byDate[(string) $row['date']] = (int) $row['attendence_type_id'];
        }

        $working = 0;
        $present = 0.0;
        foreach ($byDate as $typeId) {
            if (in_array($typeId, $typeIds['holiday'], true)) {
                continue;
            }
            $working++;
            if (in_array($typeId, $typeIds['present'], true)) {
                $present += 1;
            } elseif (in_array($typeId, $typeIds['half'], true)) {
                $present += 0.5;
            }
        }

        return [
            'total_working_days'    => (string) $working,
            'total_present_days'    => rtrim(rtrim(number_format($present, 1, '.', ''), '0'), '.'),
            'attendance_percentage' => $working > 0 ? number_format($present * 100 / $working, 2, '.', '') : '0',
        ];
    }

    /**
     * recorded_due_amount is the due on the student's latest fee receipt for
     * the session - what the fee module itself last recorded. It does not
     * project instalments that have not been billed yet.
     *
     * @return array<string,mixed>
     */
    public function fees(int $branchID, int $studentId, int $sessionId): array
    {
        $base = $this->db->from('fee_receipt')->where('fk_branchID', $branchID)->where('fk_student_id', $studentId)
            ->where('receipt_type', 'Fees_master');
        if ($sessionId > 0) {
            $base->where('academy_session_id', $sessionId);
        }
        $latest = $base->order_by('id', 'DESC')->limit(1)->get()->row_array() ?: null;

        $this->db->select('COALESCE(SUM(receipt_amount), 0) AS total', false)->from('fee_receipt')
            ->where('fk_branchID', $branchID)->where('fk_student_id', $studentId)->where('receipt_type', 'Fees_master')
            ->where_in('payment_status', ['paid', 'partially_paid']);
        if ($sessionId > 0) {
            $this->db->where('academy_session_id', $sessionId);
        }
        $total = (float) ($this->db->get()->row_array()['total'] ?? 0);

        $due = $latest !== null ? max(0.0, (float) $latest['due_amount']) : 0.0;

        return [
            'recorded_due_amount' => number_format($due, 2, '.', ''),
            'total_paid_session'  => number_format($total, 2, '.', ''),
            'last_receipt_no'     => $this->str($latest['receipt_no'] ?? ''),
            'last_receipt_date'   => $this->date($latest['receipt_date'] ?? null),
            'status'              => $due > 0 ? 'Due' : 'Clear',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function library(int $branchID, int $studentId): array
    {
        $fine = (float) ($this->db->select('COALESCE(SUM(libary_fine.due_amount), 0) AS total', false)
            ->from('libary_fine')
            ->join('book_issues', 'book_issues.id = libary_fine.fk_bookIssed_id')
            ->where('libary_fine.fk_branch_id', $branchID)
            ->where('book_issues.member_id', $studentId)
            ->where('libary_fine.due_amount >', 0)
            ->get()->row_array()['total'] ?? 0);

        $books = (int) ($this->db->select('COUNT(*) AS c', false)->from('book_issues')
            ->where('fk_branchID', $branchID)->where('member_id', $studentId)->where('is_returned', 0)
            ->get()->row_array()['c'] ?? 0);

        return [
            'unpaid_fine_amount' => number_format($fine, 2, '.', ''),
            'books_not_returned' => (string) $books,
            'status'             => ($fine > 0 || $books > 0) ? 'Due' : 'Clear',
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function staff(int $branchID, int $staffId): ?array
    {
        $staff = $this->db->from('staff')->where('id', $staffId)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$staff) {
            return null;
        }

        $designation = $this->str($staff['designation'] ?? '');
        if (ctype_digit($designation)) {
            $designation = $this->str($this->db->select('designation')->from('staff_designation')->where('id', (int) $designation)->limit(1)->get()->row_array()['designation'] ?? $designation);
        }
        $department = $this->str($staff['department'] ?? '');
        if (ctype_digit($department)) {
            $department = $this->str($this->db->select('department_name')->from('department')->where('id', (int) $department)->limit(1)->get()->row_array()['department_name'] ?? $department);
        }

        $joining = $this->date($staff['date_of_joining'] ?? null);
        $leaving = $this->date($staff['date_of_leaving'] ?? null);
        [$experienceText, $experienceYears] = $this->servicePeriod($joining, $leaving !== '' ? $leaving : date('Y-m-d'));
        $first = $this->str($staff['name'] ?? '');
        $last = $this->str($staff['surname'] ?? '');

        return [
            'full_name'        => trim($first . ' ' . $last),
            'first_name'       => $first,
            'last_name'        => $last,
            'employee_id'      => $this->str($staff['employee_id'] ?? ''),
            'designation'      => $designation,
            'department'       => $department,
            'qualification'    => $this->str($staff['qualification'] ?? ''),
            'date_of_joining'  => $joining,
            'date_of_leaving'  => $leaving,
            'dob'              => $this->date($staff['dob'] ?? null),
            'gender'           => $this->str($staff['gender'] ?? ''),
            'father_name'      => $this->str($staff['father_name'] ?? ''),
            'email'            => $this->str($staff['email'] ?? ''),
            'mobile'           => $this->str($staff['contact_no'] ?? ''),
            'address'          => $this->str($staff['address'] ?? ''),
            'experience_text'  => $experienceText,
            'experience_years' => $experienceYears,
            'status'           => ($staff['status'] ?? '') === 'Active' && $leaving === '' ? 'Active' : 'Left',
            '_photo_file'      => $this->str($staff['image'] ?? ''),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function session(int $branchID, int $sessionId): array
    {
        $row = $this->db->select('name, start_date, end_date')->from('academy_years')->where('id', $sessionId)->where('fk_branchID', $branchID)->limit(1)->get()->row_array() ?: [];

        return [
            'name'       => $this->str($row['name'] ?? ''),
            'start_date' => $this->date($row['start_date'] ?? null),
            'end_date'   => $this->date($row['end_date'] ?? null),
        ];
    }

    public function sessionExists(int $branchID, int $sessionId): bool
    {
        return (bool) $this->db->select('id')->from('academy_years')->where('id', $sessionId)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
    }

    public function activeSessionId(int $branchID): int
    {
        return (int) ($this->db->select('session_id')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array()['session_id'] ?? 0);
    }

    /**
     * Picker for the generation screens.
     *
     * @param array<string,mixed> $filters search, class_id, section_id, session_id, status
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function searchEntities(int $branchID, string $entityType, array $filters, int $offset, int $limit): array
    {
        $search = trim((string) ($filters['search'] ?? ''));

        if ($entityType === 'staff') {
            $apply = function () use ($branchID, $search, $filters): void {
                $this->db->from('staff')->where('fk_branchID', $branchID);
                if ($search !== '') {
                    $this->db->group_start()->like('name', $search)->or_like('surname', $search)->or_like('employee_id', $search)->group_end();
                }
                if (!empty($filters['status'])) {
                    $this->db->where('status', $filters['status'] === 'active' ? 'Active' : 'Deactive');
                }
            };
            $apply();
            $total = $this->db->count_all_results();
            $apply();
            $rows = $this->db->select('id, employee_id, CONCAT(name, " ", surname) AS full_name, designation, status', false)
                ->order_by('name', 'ASC')->limit($limit, $offset)->get()->result_array();

            return ['rows' => array_map(static fn (array $row): array => ['entity_type' => 'staff', 'entity_id' => (int) $row['id'], 'name' => trim((string) $row['full_name']), 'code' => (string) $row['employee_id'], 'status' => (string) $row['status']], $rows), 'total' => $total];
        }

        $sessionId = (int) ($filters['session_id'] ?? 0);
        $apply = function () use ($branchID, $search, $filters, $sessionId): void {
            $this->db->from('students st')
                ->join('student_session ss', 'ss.student_id = st.id' . ($sessionId > 0 ? ' AND ss.session_id = ' . $sessionId : ''), $sessionId > 0 ? 'inner' : 'left')
                ->join('classes c', 'c.id = ss.class_id', 'left')
                ->join('sections s', 's.id = ss.section_id', 'left')
                ->where('st.created_by', $branchID);
            if (!empty($filters['class_id'])) {
                $this->db->where('ss.class_id', (int) $filters['class_id']);
            }
            if (!empty($filters['section_id'])) {
                $this->db->where('ss.section_id', (int) $filters['section_id']);
            }
            if (!empty($filters['status'])) {
                $this->db->where('st.is_active', $filters['status'] === 'active' ? 'yes' : 'no');
            }
            if ($search !== '') {
                $this->db->group_start()->like('st.firstname', $search)->or_like('st.lastname', $search)->or_like('st.admission_no', $search)->group_end();
            }
        };
        $apply();
        $total = (int) ($this->db->select('COUNT(DISTINCT st.id) AS c', false)->get()->row_array()['c'] ?? 0);
        $apply();
        $rows = $this->db->select('st.id, st.admission_no, st.roll_no, st.firstname, st.lastname, st.is_active, MAX(c.class) AS class, MAX(s.section) AS section', false)
            ->group_by('st.id')->order_by('st.firstname', 'ASC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => array_map(static fn (array $row): array => [
            'entity_type' => 'student',
            'entity_id'   => (int) $row['id'],
            'name'        => trim($row['firstname'] . ' ' . $row['lastname']),
            'code'        => (string) $row['admission_no'],
            'roll_no'     => (string) $row['roll_no'],
            'class'       => (string) ($row['class'] ?? ''),
            'section'     => (string) ($row['section'] ?? ''),
            'status'      => $row['is_active'] === 'yes' ? 'active' : 'left',
        ], $rows), 'total' => $total];
    }

    /**
     * Absolute path of an ERP image, or null when missing/unsafe. Only the
     * stored file name is used, and the resolved path must stay inside the
     * configured directory.
     */
    public function imagePath(string $source, string $fileName): ?string
    {
        $directory = $this->imageDirs[$source] ?? null;
        $fileName = basename(str_replace('\\', '/', $fileName));
        if ($directory === null || $fileName === '' || $fileName === '.' || $fileName === '..') {
            return null;
        }
        $base = realpath($this->publicRoot . $directory);
        $path = realpath($this->publicRoot . $directory . $fileName);
        if ($base === false || $path === false || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
            return null;
        }

        return $path;
    }

    /**
     * Image file -> data URI (WebP converted to PNG for the PDF renderer).
     */
    public static function imageDataUri(?string $path): ?string
    {
        if ($path === null || !is_file($path) || filesize($path) > self::MAX_IMAGE_BYTES) {
            return null;
        }
        $info = @getimagesize($path);
        $mime = is_array($info) ? (string) $info['mime'] : '';
        if (!in_array($mime, self::IMAGE_MIME, true)) {
            return null;
        }
        if ($mime === 'image/webp') {
            if (!function_exists('imagecreatefromwebp')) {
                return null;
            }
            $image = @imagecreatefromwebp($path);
            if ($image === false) {
                return null;
            }
            ob_start();
            imagepng($image);
            imagedestroy($image);

            return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
        }

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }

    /**
     * @return array{0:string,1:string} ["8 years 3 months", "8.3"]
     */
    private function servicePeriod(string $from, string $to): array
    {
        if ($from === '') {
            return ['', ''];
        }
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if ($start === false || $end === false || $end < $start) {
            return ['', ''];
        }
        $diff = $start->diff($end);
        $parts = [];
        if ($diff->y > 0) {
            $parts[] = $diff->y . ' year' . ($diff->y === 1 ? '' : 's');
        }
        if ($diff->m > 0) {
            $parts[] = $diff->m . ' month' . ($diff->m === 1 ? '' : 's');
        }

        return [$parts === [] ? 'Less than a month' : implode(' ', $parts), number_format($diff->y + $diff->m / 12, 1, '.', '')];
    }

    private function maskAadhaar(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value);

        return strlen((string) $digits) >= 4 ? 'XXXX-XXXX-' . substr((string) $digits, -4) : '';
    }

    /**
     * @param mixed $value
     */
    private function date($value): string
    {
        $value = trim((string) $value);

        return ($value === '' || strpos($value, '0000-00-00') === 0) ? '' : substr($value, 0, 10);
    }

    /**
     * @param mixed $value
     */
    private function str($value): string
    {
        return trim((string) $value);
    }
}
