<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

/**
 * Library card number generation: per-branch format settings, the
 * sequence counter, number corrections and their audit trail.
 * Tables come from database/library_card_number_migration.sql.
 *
 * Every write method returns ['code' => HTTP code, 'msg' => string,
 * 'data' => mixed] so the controller only has to pass it on.
 */
class LibraryCardNumberModel extends CI_Model
{
    public const SETTINGS_TABLE = 'library_card_number_settings';
    public const AUDIT_TABLE = 'library_card_number_audit';
    public const MEMBERS_TABLE = 'libarary_members';

    public const SEPARATORS = ['', '-', '/', '_', '.'];
    public const BARCODE_TYPES = ['CODE128'];

    private const MAX_INSERT_RETRIES = 5;
    private const MYSQL_DUPLICATE_KEY = 1062;

    private ?bool $schemaReady = null;

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /** True once the migration has been run on the current tenant database. */
    public function isSchemaReady(): bool
    {
        if ($this->schemaReady === null) {
            $this->schemaReady = $this->db->table_exists(self::SETTINGS_TABLE)
                && $this->db->table_exists(self::AUDIT_TABLE)
                && $this->db->field_exists('card_no_source', self::MEMBERS_TABLE);
        }

        return $this->schemaReady;
    }

    public function defaults(): array
    {
        return [
            'auto_generate'      => 0,
            'allow_manual_entry' => 1,
            'school_prefix'      => '',
            'prefix_separator'   => '-',
            'prefix'             => 'LIB',
            'number_length'      => 6,
            'start_number'       => 1,
            'next_number'        => 1,
            'barcode_enabled'    => 1,
            'barcode_type'       => 'CODE128',
        ];
    }

    public function getSettingsRow(int $branchID): ?array
    {
        $row = $this->db->where('fk_branch_id', $branchID)
            ->get(self::SETTINGS_TABLE)
            ->row_array();

        return $row ?: null;
    }

    /** Stored settings, or the defaults when the branch has none yet. */
    public function resolveSettings(int $branchID): array
    {
        $row = $this->getSettingsRow($branchID);
        $settings = $this->normalizeSettings($row ?? $this->defaults());
        $settings['configured'] = $row !== null;

        return $settings;
    }

    public function normalizeSettings(array $row): array
    {
        return [
            'auto_generate'      => (int) $row['auto_generate'],
            'allow_manual_entry' => (int) $row['allow_manual_entry'],
            'school_prefix'      => (string) ($row['school_prefix'] ?? ''),
            'prefix_separator'   => (string) $row['prefix_separator'],
            'prefix'             => (string) $row['prefix'],
            'number_length'      => (int) $row['number_length'],
            'start_number'       => (int) $row['start_number'],
            'next_number'        => (int) $row['next_number'],
            'barcode_enabled'    => (int) $row['barcode_enabled'],
            'barcode_type'       => (string) $row['barcode_type'],
        ];
    }

    /** Text in front of the zero-padded number, e.g. "UBK121-LIB". */
    public function numberStem(array $settings): string
    {
        $schoolPrefix = (string) ($settings['school_prefix'] ?? '');
        $stem = $schoolPrefix !== '' ? $schoolPrefix . $settings['prefix_separator'] : '';

        return $stem . $settings['prefix'];
    }

    public function formatCardNumber(array $settings, int $number): string
    {
        return $this->numberStem($settings)
            . str_pad((string) $number, (int) $settings['number_length'], '0', STR_PAD_LEFT);
    }

    /**
     * Next number that would be issued, skipping numbers already held by a
     * (manual) card. Reserves nothing.
     */
    public function previewNext(array $settings): array
    {
        $taken = $this->takenSequenceNumbers($settings);
        $number = max((int) $settings['next_number'], (int) $settings['start_number']);
        while (isset($taken[$number])) {
            $number++;
        }

        return ['number' => $number, 'card_no' => $this->formatCardNumber($settings, $number)];
    }

    /**
     * Sequence values already used by existing cards in this format, as a
     * set (value => true). Covers every branch: card numbers are unique
     * across the whole tenant database.
     */
    private function takenSequenceNumbers(array $settings): array
    {
        $stem = $this->numberStem($settings);
        $rows = $this->db->select('library_card_no')
            ->like('library_card_no', $stem, 'after')
            ->get(self::MEMBERS_TABLE)
            ->result_array();

        $taken = [];
        $stemLength = strlen($stem);
        $minDigits = (int) $settings['number_length'];
        foreach ($rows as $row) {
            $card = (string) $row['library_card_no'];
            if (strncmp($card, $stem, $stemLength) !== 0) {
                continue; // LIKE is case-insensitive under the table collation
            }
            $digits = substr($card, $stemLength);
            if (strlen($digits) >= $minDigits && ctype_digit($digits)) {
                $taken[(int) $digits] = true;
            }
        }

        return $taken;
    }

    // ------------------------------------------------------------------
    // Settings
    // ------------------------------------------------------------------

    /**
     * Merge $input over the current settings and validate the result.
     *
     * @return array{0: array<string,string>, 1: array} [errors, settings]
     */
    public function validateSettingsInput(array $input, array $current): array
    {
        $errors = [];
        $s = $current;

        foreach (['auto_generate', 'allow_manual_entry', 'barcode_enabled'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $bool = $this->parseBool($input[$flag]);
                if ($bool === null) {
                    $errors[$flag] = 'Must be true or false';
                } else {
                    $s[$flag] = $bool ? 1 : 0;
                }
            }
        }

        if (array_key_exists('school_prefix', $input)) {
            $s['school_prefix'] = trim((string) $input['school_prefix']);
            if (!preg_match('/^[A-Za-z0-9]{0,20}$/', $s['school_prefix'])) {
                $errors['school_prefix'] = 'Letters and digits only, up to 20 characters';
            }
        }
        if (array_key_exists('prefix_separator', $input)) {
            $s['prefix_separator'] = (string) $input['prefix_separator'];
            if (!in_array($s['prefix_separator'], self::SEPARATORS, true)) {
                $errors['prefix_separator'] = 'Must be one of: (none) - / _ .';
            }
        }
        if (array_key_exists('prefix', $input)) {
            $s['prefix'] = trim((string) $input['prefix']);
            if (!preg_match('/^[A-Za-z0-9]{1,10}$/', $s['prefix'])) {
                $errors['prefix'] = 'Required; letters and digits only, up to 10 characters';
            }
        }
        if (array_key_exists('number_length', $input)) {
            $s['number_length'] = $this->parseInt($input['number_length']);
            if ($s['number_length'] === null || $s['number_length'] < 3 || $s['number_length'] > 10) {
                $errors['number_length'] = 'Must be between 3 and 10';
            }
        }
        foreach (['start_number', 'next_number'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== '' && $input[$field] !== null) {
                $s[$field] = $this->parseInt($input[$field]);
                if ($s[$field] === null || $s[$field] < 1 || $s[$field] > 4294967295) {
                    $errors[$field] = 'Must be a whole number of 1 or more';
                }
            }
        }
        if (array_key_exists('barcode_type', $input)) {
            $s['barcode_type'] = strtoupper(trim((string) $input['barcode_type']));
            if (!in_array($s['barcode_type'], self::BARCODE_TYPES, true)) {
                $errors['barcode_type'] = 'Only CODE128 is supported';
            }
        }

        if (empty($errors) && !$s['auto_generate'] && !$s['allow_manual_entry']) {
            $errors['allow_manual_entry'] = 'Turn on automatic numbers or manual entry - at least one is needed';
        }

        return [$errors, $s];
    }

    /**
     * Create or update the branch settings. Moving next_number backwards is
     * a sequence reset: it needs a reason and is refused if any number from
     * the new position onwards is already on a card.
     */
    public function saveSettings(int $branchID, array $input, ?int $userID, string $reason = ''): array
    {
        $this->db->trans_begin();
        try {
            $row = $this->lockSettingsRow($branchID);
            $current = $this->normalizeSettings($row ?? $this->defaults());

            // A new branch starts counting at start_number unless told otherwise.
            if ($row === null && array_key_exists('start_number', $input) && !array_key_exists('next_number', $input)) {
                $input['next_number'] = $input['start_number'];
            }

            [$errors, $new] = $this->validateSettingsInput($input, $current);
            if (!empty($errors)) {
                $this->db->trans_rollback();
                return $this->result(400, 'Please correct the highlighted fields', ['errors' => $errors]);
            }
            if ($new['next_number'] < $new['start_number']) {
                $new['next_number'] = $new['start_number'];
            }

            $isReset = $row !== null && $new['next_number'] < $current['next_number'];
            if ($isReset) {
                if ($reason === '') {
                    $this->db->trans_rollback();
                    return $this->result(400, 'A reason is required to move the next number backwards', [
                        'errors' => ['reason' => 'Required for a sequence reset'],
                    ]);
                }
                $conflicts = $this->conflictsFrom($new, $new['next_number']);
                if (!empty($conflicts)) {
                    $this->db->trans_rollback();
                    return $this->result(409, 'Cards already exist at or after that number', [
                        'errors'    => ['next_number' => 'Already used: ' . implode(', ', $conflicts)],
                        'conflicts' => $conflicts,
                    ]);
                }
            }

            $changes = $this->diff($current, $new);
            if ($row !== null && empty($changes)) {
                $this->db->trans_rollback();
                return $this->result(200, 'No changes', $this->settingsPayload($branchID));
            }

            $now = date('Y-m-d H:i:s');
            if ($row === null) {
                $ok = $this->db->insert(self::SETTINGS_TABLE, $new + [
                    'fk_branch_id' => $branchID,
                    'created_by'   => $userID,
                    'created_at'   => $now,
                ]);
            } else {
                $ok = $this->db->where('fk_branch_id', $branchID)
                    ->update(self::SETTINGS_TABLE, $new + ['updated_by' => $userID, 'updated_at' => $now]);
            }
            if (!$ok) {
                $this->db->trans_rollback();
                return $this->result(500, PLEASE_TRY_AGAIN);
            }

            $this->audit($branchID, $isReset ? 'sequence_reset' : 'config_update', null,
                $row === null ? null : json_encode(array_intersect_key($current, $changes)),
                json_encode($row === null ? $new : $changes),
                $reason, $userID);

            $this->db->trans_commit();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            log_message('error', 'LibraryCardNumberModel::saveSettings ' . $e->getMessage());
            return $this->result(500, PLEASE_TRY_AGAIN);
        }

        return $this->result(200, 'Card number settings saved', $this->settingsPayload($branchID));
    }

    /** Settings plus the number the next new member would receive. */
    public function settingsPayload(int $branchID): array
    {
        $settings = $this->resolveSettings($branchID);
        $next = $this->previewNext($settings);
        $settings['next_card_no'] = $next['card_no'];
        $settings['next_available_number'] = $next['number'];
        $settings['separators'] = self::SEPARATORS;
        $settings['barcode_types'] = self::BARCODE_TYPES;

        return $settings;
    }

    /** Existing card numbers in this format at or above $from (first 10). */
    private function conflictsFrom(array $settings, int $from): array
    {
        $numbers = array_keys($this->takenSequenceNumbers($settings));
        $numbers = array_values(array_filter($numbers, static fn ($n) => $n >= $from));
        sort($numbers);

        return array_map(fn ($n) => $this->formatCardNumber($settings, $n), array_slice($numbers, 0, 10));
    }

    private function diff(array $old, array $new): array
    {
        $changes = [];
        foreach ($new as $key => $value) {
            if (!array_key_exists($key, $old) || (string) $old[$key] !== (string) $value) {
                $changes[$key] = $value;
            }
        }

        return $changes;
    }

    // ------------------------------------------------------------------
    // Members
    // ------------------------------------------------------------------

    public function studentBelongsToBranch(int $studentID, int $branchID): bool
    {
        return $this->db->where('id', $studentID)
            ->where('created_by', $branchID)
            ->count_all_results('students') > 0;
    }

    public function studentMembership(int $studentID): ?array
    {
        $row = $this->db->where('member_type', 'student')
            ->where('member_id', $studentID)
            ->limit(1)
            ->get(self::MEMBERS_TABLE)
            ->row_array();

        return $row ?: null;
    }

    /** Membership row with student details, only if the student is in $branchID. */
    public function membershipForBranch(int $membershipID, int $branchID): ?array
    {
        $row = $this->db->select('libarary_members.*, students.firstname, students.lastname, students.admission_no')
            ->from(self::MEMBERS_TABLE)
            ->join('students', 'students.id = libarary_members.member_id')
            ->where('libarary_members.id', $membershipID)
            ->where('libarary_members.member_type', 'student')
            ->where('students.created_by', $branchID)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    /**
     * Allocate the next card number and create the membership in one
     * transaction. The settings row stays locked (FOR UPDATE) until commit,
     * so two requests can never get the same number; a rollback leaves the
     * counter untouched.
     */
    public function createAutoMembership(int $branchID, int $studentID, ?int $userID = null): array
    {
        $this->db->trans_begin();
        try {
            $row = $this->lockSettingsRow($branchID);
            if ($row === null || !(int) $row['auto_generate']) {
                $this->db->trans_rollback();
                return $this->result(400, 'Automatic card numbers are turned off for this branch. Enter a card number.');
            }
            // Auto memberships of a branch queue on the settings row lock, so
            // this check also stops two parallel requests for one student.
            $existing = $this->studentMembership($studentID);
            if ($existing !== null) {
                $this->db->trans_rollback();
                return $this->result(409, 'This student is already a library member (card ' . $existing['library_card_no'] . ')', [
                    'id' => (int) $existing['id'], 'library_card_no' => $existing['library_card_no'], 'existing' => true,
                ]);
            }
            $settings = $this->normalizeSettings($row);
            $taken = $this->takenSequenceNumbers($settings);
            $number = max($settings['next_number'], $settings['start_number']);

            for ($attempt = 0; $attempt < self::MAX_INSERT_RETRIES; $attempt++) {
                while (isset($taken[$number])) {
                    $number++;
                }
                $cardNo = $this->formatCardNumber($settings, $number);
                [$insertID, $errorCode] = $this->insertQuietly(self::MEMBERS_TABLE, [
                    'library_card_no' => $cardNo,
                    'card_no_source'  => 'auto',
                    'member_type'     => 'student',
                    'member_id'       => $studentID,
                    'is_active'       => 'yes',
                ]);

                if ($insertID) {
                    $advanced = $this->db->where('fk_branch_id', $branchID)
                        ->update(self::SETTINGS_TABLE, ['next_number' => $number + 1]);
                    if (!$advanced) {
                        break;
                    }
                    $this->audit($branchID, 'membership_create', $insertID, null, $cardNo, 'auto', $userID);
                    $this->db->trans_commit();

                    return $this->result(200, 'Library Number added Successfully', [
                        'id'              => $insertID,
                        'library_card_no' => $cardNo,
                        'card_no_source'  => 'auto',
                        'member_id'       => $studentID,
                    ]);
                }
                if ($errorCode !== self::MYSQL_DUPLICATE_KEY) {
                    break;
                }
                if ($this->studentMembership($studentID) !== null) {
                    // uq_libarary_members_member: a manual add for this student won the race.
                    $this->db->trans_rollback();
                    return $this->result(409, 'This student is already a library member');
                }
                // Someone typed this number in by hand a moment ago - skip it.
                $taken[$number] = true;
            }

            $this->db->trans_rollback();
            return $this->result(500, 'Could not allocate a card number. Please try again.');
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            log_message('error', 'LibraryCardNumberModel::createAutoMembership ' . $e->getMessage());
            return $this->result(500, PLEASE_TRY_AGAIN);
        }
    }

    /** Manual-entry membership; the caller has already checked the number is free. */
    public function createManualMembership(int $studentID, string $cardNo, int $branchID = 0, ?int $userID = null): array
    {
        [$insertID, $errorCode] = $this->insertQuietly(self::MEMBERS_TABLE, [
            'library_card_no' => $cardNo,
            'card_no_source'  => 'manual',
            'member_type'     => 'student',
            'member_id'       => $studentID,
            'is_active'       => 'yes',
        ]);
        if ($insertID) {
            $this->audit($branchID, 'membership_create', $insertID, null, $cardNo, 'manual', $userID);
            return $this->result(200, 'Library Number added Successfully', $insertID);
        }
        if ($errorCode === self::MYSQL_DUPLICATE_KEY) {
            return $this->studentMembership($studentID) !== null
                ? $this->result(409, 'This student is already a library member')
                : $this->result(409, 'Library card number already assigned to another member');
        }

        return $this->result(400, PLEASE_TRY_AGAIN);
    }

    /** Change an issued card number. Audited; the old number is not reused. */
    public function correctCardNumber(int $branchID, int $membershipID, string $newCardNo, string $reason, ?int $userID): array
    {
        $member = $this->membershipForBranch($membershipID, $branchID);
        if ($member === null) {
            return $this->result(404, 'Library membership not found');
        }
        $oldCardNo = (string) $member['library_card_no'];
        if ($oldCardNo === $newCardNo) {
            return $this->result(400, 'The new card number is the same as the current one');
        }
        $taken = $this->db->where('library_card_no', $newCardNo)
            ->where('id !=', $membershipID)
            ->count_all_results(self::MEMBERS_TABLE) > 0;
        if ($taken) {
            return $this->result(409, 'Library card number already assigned to another member');
        }

        $this->db->trans_begin();
        try {
            $debug = $this->db->db_debug;
            $this->db->db_debug = false;
            $ok = $this->db->where('id', $membershipID)
                ->update(self::MEMBERS_TABLE, ['library_card_no' => $newCardNo, 'card_no_source' => 'manual']);
            $error = $this->db->error();
            $this->db->db_debug = $debug;

            if (!$ok) {
                $this->db->trans_rollback();
                return (int) $error['code'] === self::MYSQL_DUPLICATE_KEY
                    ? $this->result(409, 'Library card number already assigned to another member')
                    : $this->result(500, PLEASE_TRY_AGAIN);
            }

            $this->audit($branchID, 'number_correction', $membershipID, $oldCardNo, $newCardNo, $reason, $userID);
            $this->db->trans_commit();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            log_message('error', 'LibraryCardNumberModel::correctCardNumber ' . $e->getMessage());
            return $this->result(500, PLEASE_TRY_AGAIN);
        }

        return $this->result(200, 'Card number corrected', [
            'id'              => $membershipID,
            'old_card_no'     => $oldCardNo,
            'library_card_no' => $newCardNo,
            'card_no_source'  => 'manual',
        ]);
    }

    public function auditLog(int $branchID, int $limit = 50): array
    {
        return $this->db->where('fk_branch_id', $branchID)
            ->order_by('id', 'DESC')
            ->limit($limit)
            ->get(self::AUDIT_TABLE)
            ->result_array();
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function lockSettingsRow(int $branchID): ?array
    {
        $row = $this->db->query(
            'SELECT * FROM `' . self::SETTINGS_TABLE . '` WHERE `fk_branch_id` = ? FOR UPDATE',
            [$branchID]
        )->row_array();

        return $row ?: null;
    }

    /**
     * Insert without CI's error page on a duplicate key (db_debug is on
     * outside production), so the caller can react to error 1062.
     *
     * @return array{0: int|false, 1: int} [insert id or false, MySQL error code]
     */
    private function insertQuietly(string $table, array $data): array
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        $ok = $this->db->insert($table, $data);
        $error = $this->db->error();
        $this->db->db_debug = $debug;

        return $ok ? [(int) $this->db->insert_id(), 0] : [false, (int) $error['code']];
    }

    private function audit(int $branchID, string $action, ?int $membershipID, ?string $old, ?string $new, string $reason, ?int $userID): void
    {
        $this->db->insert(self::AUDIT_TABLE, [
            'fk_branch_id'  => $branchID,
            'action'        => $action,
            'membership_id' => $membershipID,
            'old_value'     => $old,
            'new_value'     => $new,
            'reason'        => $reason !== '' ? mb_substr($reason, 0, 255) : null,
            'performed_by'  => $userID,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
    }

    private function parseBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $value = strtolower(trim((string) $value));
        if (in_array($value, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($value, ['0', 'false', 'no', 'off', ''], true)) {
            return false;
        }

        return null;
    }

    private function parseInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        $value = trim((string) $value);

        return ctype_digit($value) ? (int) $value : null;
    }

    private function result(int $code, string $msg, mixed $data = []): array
    {
        return ['code' => $code, 'msg' => $msg, 'data' => $data];
    }
}
