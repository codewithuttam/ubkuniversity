<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

/**
 * Library card printing: student/membership list, print data, physical
 * card issue + replacement (QR tokens), scan lookup and card design.
 * Tables come from database/library_card_print_migration.sql; card
 * numbers themselves are owned by LibraryCardNumberModel.
 *
 * Branch scope is always students.created_by = the JWT branch.
 * Write methods return ['code' => HTTP code, 'msg' => string, 'data' => mixed].
 */
class LibraryCardModel extends CI_Model
{
    public const CARDS_TABLE = 'library_cards';
    public const QR_PREFIX = 'UBKLIB:';

    public const REPLACE_REASONS = ['lost', 'damaged', 'other'];
    public const CODE_TYPES = ['barcode', 'qr'];
    public const PAPER_SIZES = ['A4', 'CR80'];

    private const CARD_WIDTH_MM = 85.6;
    private const CARD_HEIGHT_MM = 54.0;
    private const A4_WIDTH_MM = 210.0;
    private const A4_HEIGHT_MM = 297.0;
    private const MYSQL_DUPLICATE_KEY = 1062;

    private ?bool $schemaReady = null;

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function isSchemaReady(): bool
    {
        if ($this->schemaReady === null) {
            $this->schemaReady = $this->db->table_exists(self::CARDS_TABLE)
                && $this->db->field_exists('card_design', 'library_card_number_settings');
        }

        return $this->schemaReady;
    }

    /** Session from the token, else the branch's current session in settings. */
    public function resolveSessionID(array $jwtData, int $branchID): int
    {
        if (!empty($jwtData['active_session'])) {
            return (int) $jwtData['active_session'];
        }
        $row = $this->db->select('session_id')->where('fk_branchId', $branchID)->get('settings')->row_array();

        return $row ? (int) $row['session_id'] : 0;
    }

    // ------------------------------------------------------------------
    // List / detail
    // ------------------------------------------------------------------

    /**
     * Students of the branch in the given session with their membership
     * and current card. Never returns card tokens.
     *
     * $filters: search, class_id, section_id, membership (all|member|non_member)
     */
    public function listStudents(int $branchID, int $sessionID, array $filters, int $offset, int $limit): array
    {
        [$where, $binds] = $this->listWhere($branchID, $filters);
        $from = $this->baseFrom();

        $total = (int) $this->db->query("SELECT COUNT(*) AS n $from $where", array_merge([$sessionID], $binds))
            ->row()->n;

        $rows = $this->db->query(
            'SELECT ' . $this->baseSelect() . " $from $where
             ORDER BY c.id IS NULL, c.id, sec.section, s.roll_no, s.firstname, s.id
             LIMIT ? OFFSET ?",
            array_merge([$sessionID], $binds, [$limit, $offset])
        )->result_array();

        return ['total' => $total, 'rows' => array_map([$this, 'formatListRow'], $rows)];
    }

    /** Student ids in a class (and section) of the session that have no membership yet. */
    public function nonMemberStudentIDs(int $branchID, int $sessionID, int $classID, int $sectionID, int $limit): array
    {
        $filters = ['class_id' => $classID, 'section_id' => $sectionID, 'membership' => 'non_member'];
        [$where, $binds] = $this->listWhere($branchID, $filters);
        $rows = $this->db->query(
            'SELECT s.id ' . $this->baseFrom() . " $where ORDER BY s.id LIMIT ?",
            array_merge([$sessionID], $binds, [$limit])
        )->result_array();

        return array_map('intval', array_column($rows, 'id'));
    }

    /** Membership + student + current card for the given memberships of the branch, keyed by membership id. */
    public function membershipsForBranch(array $membershipIDs, int $branchID, int $sessionID): array
    {
        if (empty($membershipIDs)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($membershipIDs), '?'));
        $rows = $this->db->query(
            'SELECT ' . $this->baseSelect() . ' ' . $this->baseFrom() . "
             WHERE s.created_by = ? AND m.id IN ($placeholders)",
            array_merge([$sessionID, $branchID], $membershipIDs)
        )->result_array();

        $byID = [];
        foreach ($rows as $row) {
            $byID[(int) $row['membership_id']] = $row;
        }

        return $byID;
    }

    /** Every card ever issued for a membership, newest first, without tokens. */
    public function cardHistory(int $membershipID): array
    {
        $rows = $this->db->select('id, card_version, status, print_count, last_printed_at, issued_at, issued_by, revoked_reason, revoked_at, revoked_by')
            ->where('membership_id', $membershipID)
            ->order_by('card_version', 'DESC')
            ->get(self::CARDS_TABLE)
            ->result_array();

        foreach ($rows as &$row) {
            foreach (['id', 'card_version', 'print_count'] as $int) {
                $row[$int] = (int) $row[$int];
            }
        }

        return $rows;
    }

    public function formatListRow(array $row): array
    {
        $hasMembership = $row['membership_id'] !== null;

        return [
            'student_id'        => (int) $row['student_id'],
            'name'              => $this->fullName($row),
            'admission_no'      => $row['admission_no'],
            'roll_no'           => $row['roll_no'],
            'class_id'          => $row['class_id'] !== null ? (int) $row['class_id'] : null,
            'class'             => $row['class'],
            'section_id'        => $row['section_id'] !== null ? (int) $row['section_id'] : null,
            'section'           => $row['section'],
            'has_photo'         => trim((string) $row['image']) !== '',
            'membership_id'     => $hasMembership ? (int) $row['membership_id'] : null,
            'library_card_no'   => $row['library_card_no'],
            'membership_status' => !$hasMembership ? 'none' : ($row['membership_active'] === 'yes' ? 'active' : 'inactive'),
            'card_status'       => !$hasMembership ? 'none' : ($row['card_id'] !== null ? 'active' : 'not_issued'),
            'card_version'      => $row['card_version'] !== null ? (int) $row['card_version'] : null,
            'print_count'       => $row['print_count'] !== null ? (int) $row['print_count'] : 0,
            'last_printed_at'   => $row['last_printed_at'],
        ];
    }

    private function baseSelect(): string
    {
        return 's.id AS student_id, s.firstname, s.lastname, s.admission_no, s.roll_no, s.image,
                ss.class_id, ss.section_id, c.class, sec.section,
                m.id AS membership_id, m.library_card_no, m.is_active AS membership_active,
                lc.id AS card_id, lc.card_version, lc.print_count, lc.last_printed_at, lc.issued_at';
    }

    /** First binding is always the session id (for the student_session pick). */
    private function baseFrom(): string
    {
        return 'FROM students s
            LEFT JOIN student_session ss ON ss.id = (
                SELECT MAX(x.id) FROM student_session x WHERE x.student_id = s.id AND x.session_id = ?
            )
            LEFT JOIN classes c ON c.id = ss.class_id
            LEFT JOIN sections sec ON sec.id = ss.section_id
            LEFT JOIN libarary_members m ON m.member_type = \'student\' AND m.member_id = s.id
            LEFT JOIN library_cards lc ON lc.active_membership_id = m.id';
    }

    private function listWhere(int $branchID, array $filters): array
    {
        $where = ['s.created_by = ?', "s.is_active = 'yes'", 'ss.id IS NOT NULL'];
        $binds = [$branchID];

        if (!empty($filters['class_id'])) {
            $where[] = 'ss.class_id = ?';
            $binds[] = (int) $filters['class_id'];
        }
        if (!empty($filters['section_id'])) {
            $where[] = 'ss.section_id = ?';
            $binds[] = (int) $filters['section_id'];
        }
        $membership = $filters['membership'] ?? 'all';
        if ($membership === 'member') {
            $where[] = 'm.id IS NOT NULL';
        } elseif ($membership === 'non_member') {
            $where[] = 'm.id IS NULL';
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $this->db->escape_like_str($search) . '%';
            $where[] = "(CONCAT_WS(' ', s.firstname, s.lastname) LIKE ? ESCAPE '!'
                        OR s.admission_no LIKE ? ESCAPE '!'
                        OR m.library_card_no LIKE ? ESCAPE '!')";
            array_push($binds, $like, $like, $like);
        }

        return ['WHERE ' . implode(' AND ', $where), $binds];
    }

    // ------------------------------------------------------------------
    // Physical cards
    // ------------------------------------------------------------------

    /**
     * Active card of the membership, issuing card version 1 the first time
     * it is printed. Reprints return the same card - same number, same token.
     */
    public function ensureActiveCard(int $membershipID, int $branchID, ?int $userID): ?array
    {
        $card = $this->activeCard($membershipID);
        if ($card !== null) {
            return $card;
        }

        $version = (int) $this->db->select_max('card_version', 'v')
            ->where('membership_id', $membershipID)
            ->get(self::CARDS_TABLE)->row()->v + 1;

        [$ok, $error] = $this->insertQuietly([
            'membership_id' => $membershipID,
            'fk_branch_id'  => $branchID,
            'card_version'  => $version,
            'card_token'    => $this->newToken(),
            'status'        => 'active',
            'issued_by'     => $userID,
            'issued_at'     => date('Y-m-d H:i:s'),
        ]);
        if (!$ok && $error !== self::MYSQL_DUPLICATE_KEY) {
            return null;
        }
        // On a duplicate key another request issued it a moment ago.
        $card = $this->activeCard($membershipID);
        if ($ok && $card !== null) {
            $this->auditCard($branchID, 'card_issue', $membershipID, null, 'version ' . $card['card_version'], '', $userID);
        }

        return $card;
    }

    public function markPrinted(array $cardIDs, ?int $userID): void
    {
        if (empty($cardIDs)) {
            return;
        }
        $this->db->set('print_count', 'print_count + 1', false)
            ->set('last_printed_at', date('Y-m-d H:i:s'))
            ->set('last_printed_by', $userID)
            ->where_in('id', $cardIDs)
            ->update(self::CARDS_TABLE);
    }

    /**
     * Revoke the current card and issue the next version with a new token.
     * The library card number does not change.
     */
    public function replaceCard(int $membershipID, int $branchID, string $reason, string $note, ?int $userID): array
    {
        $this->db->trans_begin();
        try {
            $cards = $this->db->query(
                'SELECT id, card_version, status FROM `' . self::CARDS_TABLE . '` WHERE membership_id = ? FOR UPDATE',
                [$membershipID]
            )->result_array();

            $active = null;
            $maxVersion = 0;
            foreach ($cards as $card) {
                $maxVersion = max($maxVersion, (int) $card['card_version']);
                if ($card['status'] === 'active') {
                    $active = $card;
                }
            }
            if ($active === null) {
                $this->db->trans_rollback();
                return $this->result(409, 'No card has been printed for this member yet. Print the card instead of replacing it.');
            }

            $now = date('Y-m-d H:i:s');
            $revokedStatus = $reason === 'other' ? 'replaced' : $reason;
            $revokedReason = mb_substr($reason . ($note !== '' ? ': ' . $note : ''), 0, 255);
            $this->db->where('id', (int) $active['id'])->update(self::CARDS_TABLE, [
                'status'         => $revokedStatus,
                'revoked_reason' => $revokedReason,
                'revoked_by'     => $userID,
                'revoked_at'     => $now,
            ]);
            $newVersion = $maxVersion + 1;
            $ok = $this->db->insert(self::CARDS_TABLE, [
                'membership_id' => $membershipID,
                'fk_branch_id'  => $branchID,
                'card_version'  => $newVersion,
                'card_token'    => $this->newToken(),
                'status'        => 'active',
                'issued_by'     => $userID,
                'issued_at'     => $now,
            ]);
            if (!$ok) {
                $this->db->trans_rollback();
                return $this->result(500, PLEASE_TRY_AGAIN);
            }
            $newCardID = (int) $this->db->insert_id();
            $this->auditCard($branchID, 'card_replace', $membershipID,
                'version ' . $active['card_version'], 'version ' . $newVersion, $revokedReason, $userID);
            $this->db->trans_commit();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            log_message('error', 'LibraryCardModel::replaceCard ' . $e->getMessage());
            return $this->result(500, PLEASE_TRY_AGAIN);
        }

        return $this->result(200, 'Card replaced. Print the new card; the old card no longer scans.', [
            'membership_id'       => $membershipID,
            'card_id'             => $newCardID,
            'card_version'        => $newVersion,
            'old_card_version'    => (int) $active['card_version'],
            'old_card_status'     => $revokedStatus,
        ]);
    }

    /**
     * Resolve a scanned value: a QR payload / card token, or a printed
     * card number. Only finds members of $branchID.
     */
    public function lookup(string $code, int $branchID, int $sessionID): array
    {
        $code = trim($code);
        if (stripos($code, self::QR_PREFIX) === 0) {
            $code = substr($code, strlen(self::QR_PREFIX));
        }

        if (preg_match('/^[a-f0-9]{32}$/i', $code)) {
            $card = $this->db->select('lc.id, lc.membership_id, lc.card_version, lc.status, lc.revoked_at')
                ->from(self::CARDS_TABLE . ' lc')
                ->join('libarary_members m', 'm.id = lc.membership_id')
                ->join('students s', 's.id = m.member_id AND m.member_type = \'student\'')
                ->where('lc.card_token', strtolower($code))
                ->where('s.created_by', $branchID)
                ->get()->row_array();
            if (!$card) {
                return $this->result(404, 'Card not recognised');
            }
            if ($card['status'] !== 'active') {
                return $this->result(410, 'This card was ' . $card['status'] . ' and replaced. Ask the member for the current card.', [
                    'membership_id' => (int) $card['membership_id'],
                    'card_version'  => (int) $card['card_version'],
                    'card_status'   => $card['status'],
                    'revoked_at'    => $card['revoked_at'],
                ]);
            }
            $membershipID = (int) $card['membership_id'];
            $matchedBy = 'qr_token';
        } else {
            $member = $this->db->select('m.id')
                ->from('libarary_members m')
                ->join('students s', 's.id = m.member_id AND m.member_type = \'student\'')
                ->where('m.library_card_no', $code)
                ->where('s.created_by', $branchID)
                ->get()->row_array();
            if (!$member) {
                return $this->result(404, 'Card not recognised');
            }
            $membershipID = (int) $member['id'];
            $matchedBy = 'card_number';
        }

        $row = $this->membershipsForBranch([$membershipID], $branchID, $sessionID)[$membershipID] ?? null;
        if ($row === null) {
            return $this->result(404, 'Card not recognised');
        }
        $data = $this->formatListRow($row);
        $data['matched_by'] = $matchedBy;

        return $this->result(200, 'Member found', $data);
    }

    // ------------------------------------------------------------------
    // School branding + design
    // ------------------------------------------------------------------

    /** School block for the card. Logos live on the image server (see ReportCardDataService). */
    public function schoolDetails(int $branchID, int $sessionID): array
    {
        $receipt = $this->db->select('name, address, fees_receipt_logo, color_code, fontcolor_code')
            ->where('fk_branchID', $branchID)->get('fee_receipt_info')->row_array() ?: [];
        $branch = $this->db->select('branch_name, location_name, branch_logo')
            ->where('branch_id', $branchID)->get('branch')->row_array() ?: [];
        $session = $sessionID > 0
            ? $this->db->select('name')->where('id', $sessionID)->get('academy_years')->row_array()
            : null;

        $imageBase = rtrim((string) $this->config->item('image_base_url'), '/');
        $logo = '';
        if (!empty($receipt['fees_receipt_logo'])) {
            $logo = $imageBase . '/uploads/school_' . $branchID . '/schoolFile/' . rawurlencode(basename($receipt['fees_receipt_logo']));
        } elseif (!empty($branch['branch_logo'])) {
            $logo = preg_match('#^https?://#i', $branch['branch_logo'])
                ? $branch['branch_logo']
                : $imageBase . '/' . ltrim($branch['branch_logo'], '/');
        }

        return [
            'name'         => (string) ($receipt['name'] ?? '') !== '' ? $receipt['name'] : (string) ($branch['branch_name'] ?? ''),
            'address'      => (string) ($receipt['address'] ?? '') !== '' ? $receipt['address'] : (string) ($branch['location_name'] ?? ''),
            'logo_url'     => $logo !== '' ? $logo : null,
            'session_name' => $session['name'] ?? null,
            'color_code'   => (string) ($receipt['color_code'] ?? ''),
        ];
    }

    /** Remote URL of a student photo, or null when no photo is on file. */
    public function photoUrl(int $branchID, ?string $image): ?string
    {
        $image = trim((string) $image);
        if ($image === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $image)) {
            return $image;
        }

        return rtrim((string) $this->config->item('image_base_url'), '/')
            . '/uploads/school_' . $branchID . '/student/profile/' . rawurlencode(basename($image));
    }

    public function defaultDesign(string $schoolColor = ''): array
    {
        return [
            'header_color'     => preg_match('/^#[0-9A-Fa-f]{6}$/', $schoolColor) ? $schoolColor : '#1F4E79',
            'header_text_color' => '#FFFFFF',
            'body_text_color'  => '#1A1A1A',
            'accent_color'     => '#C9A227',
            'show_logo'        => true,
            'show_address'     => true,
            'show_session'     => true,
            'show_issue_date'  => false,
            'show_class'       => true,
            'show_admission_no' => true,
            'show_roll_no'     => false,
            'show_back'        => true,
            'back_text'        => 'This card is the property of the school library and is not transferable. If found, please return it to the school office.',
            'code_type'        => 'barcode',
            'layout'           => [
                'paper'          => 'A4',
                'columns'        => 2,
                'rows'           => 5,
                'margin_top_mm'  => 8,
                'margin_left_mm' => 10,
                'gap_x_mm'       => 6,
                'gap_y_mm'       => 2,
                'card_border'    => true,
            ],
        ];
    }

    public function getDesign(int $branchID, string $schoolColor = ''): array
    {
        $default = $this->defaultDesign($schoolColor);
        $row = $this->db->select('card_design')->where('fk_branch_id', $branchID)
            ->get('library_card_number_settings')->row_array();
        $stored = $row && $row['card_design'] ? json_decode($row['card_design'], true) : null;
        if (!is_array($stored)) {
            return $default;
        }
        $stored['layout'] = array_merge($default['layout'], (array) ($stored['layout'] ?? []));

        return array_merge($default, array_intersect_key($stored, $default));
    }

    /** @return array{0: array<string,string>, 1: array} [errors, design] */
    public function validateDesign(array $input, array $current): array
    {
        $errors = [];
        $d = $current;

        foreach (['header_color', 'header_text_color', 'body_text_color', 'accent_color'] as $key) {
            if (array_key_exists($key, $input)) {
                $d[$key] = trim((string) $input[$key]);
                if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $d[$key])) {
                    $errors[$key] = 'Use a colour like #1F4E79';
                }
            }
        }
        foreach (['show_logo', 'show_address', 'show_session', 'show_issue_date', 'show_class',
                     'show_admission_no', 'show_roll_no', 'show_back'] as $key) {
            if (array_key_exists($key, $input)) {
                $bool = filter_var($input[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($bool === null) {
                    $errors[$key] = 'Must be true or false';
                } else {
                    $d[$key] = $bool;
                }
            }
        }
        if (array_key_exists('back_text', $input)) {
            $d['back_text'] = trim(strip_tags((string) $input['back_text']));
            if (mb_strlen($d['back_text']) > 300) {
                $errors['back_text'] = 'At most 300 characters';
            }
        }
        if (array_key_exists('code_type', $input)) {
            $d['code_type'] = strtolower(trim((string) $input['code_type']));
            if (!in_array($d['code_type'], self::CODE_TYPES, true)) {
                $errors['code_type'] = 'Must be barcode or qr';
            }
        }

        if (isset($input['layout']) && is_array($input['layout'])) {
            $in = $input['layout'];
            $l = $d['layout'];
            if (array_key_exists('paper', $in)) {
                $l['paper'] = strtoupper(trim((string) $in['paper']));
                if (!in_array($l['paper'], self::PAPER_SIZES, true)) {
                    $errors['layout.paper'] = 'Must be A4 or CR80';
                }
            }
            $ranges = ['columns' => [1, 3], 'rows' => [1, 6], 'margin_top_mm' => [0, 30],
                       'margin_left_mm' => [0, 30], 'gap_x_mm' => [0, 20], 'gap_y_mm' => [0, 20]];
            foreach ($ranges as $key => [$min, $max]) {
                if (array_key_exists($key, $in)) {
                    if (!is_numeric($in[$key]) || $in[$key] < $min || $in[$key] > $max) {
                        $errors['layout.' . $key] = "Must be between $min and $max";
                    } else {
                        $l[$key] = in_array($key, ['columns', 'rows'], true) ? (int) $in[$key] : round((float) $in[$key], 1);
                    }
                }
            }
            if (array_key_exists('card_border', $in)) {
                $l['card_border'] = (bool) filter_var($in['card_border'], FILTER_VALIDATE_BOOLEAN);
            }
            $d['layout'] = $l;
        }

        if (empty($errors) && $d['layout']['paper'] === 'A4') {
            $l = $d['layout'];
            $width = $l['margin_left_mm'] * 2 + $l['columns'] * self::CARD_WIDTH_MM + ($l['columns'] - 1) * $l['gap_x_mm'];
            $height = $l['margin_top_mm'] * 2 + $l['rows'] * self::CARD_HEIGHT_MM + ($l['rows'] - 1) * $l['gap_y_mm'];
            if ($width > self::A4_WIDTH_MM) {
                $errors['layout.columns'] = sprintf('Cards are %.1f mm wide in total; A4 is 210 mm. Reduce columns, gaps or margins.', $width);
            }
            if ($height > self::A4_HEIGHT_MM) {
                $errors['layout.rows'] = sprintf('Cards are %.1f mm tall in total; A4 is 297 mm. Reduce rows, gaps or margins.', $height);
            }
        }

        return [$errors, $d];
    }

    public function saveDesign(int $branchID, array $design, ?int $userID): array
    {
        $exists = $this->db->where('fk_branch_id', $branchID)->count_all_results('library_card_number_settings') > 0;
        $json = json_encode($design);
        $ok = $exists
            ? $this->db->where('fk_branch_id', $branchID)->update('library_card_number_settings', [
                'card_design' => $json, 'updated_by' => $userID, 'updated_at' => date('Y-m-d H:i:s'),
            ])
            : $this->db->insert('library_card_number_settings', [
                'fk_branch_id' => $branchID, 'card_design' => $json,
                'created_by' => $userID, 'created_at' => date('Y-m-d H:i:s'),
            ]);
        if (!$ok) {
            return $this->result(500, PLEASE_TRY_AGAIN);
        }
        $this->auditCard($branchID, 'card_design_update', null, null, $json, '', $userID);

        return $this->result(200, 'Card design saved', $design);
    }

    // ------------------------------------------------------------------
    // Codes
    // ------------------------------------------------------------------

    public function qrPayload(string $token): string
    {
        return self::QR_PREFIX . $token;
    }

    /** QR code SVG (error correction M, 4-module quiet zone). */
    public function qrSvg(string $payload, int $size = 240): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle($size, 4),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $svg = (new \BaconQrCode\Writer($renderer))->writeString(
            $payload,
            'UTF-8',
            \BaconQrCode\Common\ErrorCorrectionLevel::M()
        );

        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function activeCard(int $membershipID): ?array
    {
        $row = $this->db->select('id, card_version, card_token, print_count, issued_at')
            ->where('active_membership_id', $membershipID)
            ->get(self::CARDS_TABLE)->row_array();

        return $row ?: null;
    }

    private function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function insertQuietly(array $data): array
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        $ok = $this->db->insert(self::CARDS_TABLE, $data);
        $error = $this->db->error();
        $this->db->db_debug = $debug;

        return [$ok, $ok ? 0 : (int) $error['code']];
    }

    private function auditCard(int $branchID, string $action, ?int $membershipID, ?string $old, ?string $new, string $reason, ?int $userID): void
    {
        $this->db->insert('library_card_number_audit', [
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

    private function fullName(array $row): string
    {
        return trim(preg_replace('/\s+/', ' ', ($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? '')));
    }

    private function result(int $code, string $msg, mixed $data = []): array
    {
        return ['code' => $code, 'msg' => $msg, 'data' => $data];
    }
}
