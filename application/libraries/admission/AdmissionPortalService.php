<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';

/**
 * The school's public admission link, stored in the MASTER database
 * (admission_portals). This is the only place a public school_code is
 * turned into a school: code -> schools.id -> schools.schema_name ->
 * TenantDbSwitcher. A request never supplies a schema or branch id.
 *
 * Codes are unique case-insensitively (the table collation is _ci) across
 * both current codes and old codes, so an old link can never start
 * pointing at another school.
 */
final class AdmissionPortalService
{
    public const NOT_FOUND = 'Admission page not found. Please check the link or contact the school.';
    private const CODE_PATTERN = '/^[A-Za-z0-9](?:[A-Za-z0-9-]{1,58})[A-Za-z0-9]$/';

    private CI_Controller $ci;
    /** @var CI_DB_query_builder|null */
    private $master = null;
    private array $config;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->config->load('admission', true);
        $this->config = (array) $this->ci->config->item('admission', 'admission');
    }

    // ----------------------------------------------------------------
    // Admin (school context)
    // ----------------------------------------------------------------

    /** The school's portal, created with a generated code on first use. */
    public function getOrCreate(int $schoolID, int $userID): array
    {
        $portal = $this->portalBySchool($schoolID);
        if ($portal) {
            return $portal;
        }
        $school = $this->school($schoolID);
        if (!$school) {
            throw new AdmissionException(404, 'School not found');
        }

        $code = $this->generateCode();
        $db = $this->master();
        $db->insert('admission_portals', [
            'school_id' => $schoolID,
            'school_code' => $code,
            'is_active' => 1,
            'created_by' => $userID,
        ]);
        // A concurrent first call may have created it; the unique key on
        // school_id means we just read whichever row won.
        $portal = $this->portalBySchool($schoolID);
        if (!$portal) {
            throw new AdmissionException(500, PLEASE_TRY_AGAIN);
        }
        return $portal;
    }

    /** Changes the school's code; the previous code keeps redirecting. */
    public function changeCode(int $schoolID, int $userID, string $newCode): array
    {
        $newCode = trim($newCode);
        $this->assertValidCode($newCode);

        $portal = $this->getOrCreate($schoolID, $userID);
        if (strcasecmp($portal['school_code'], $newCode) === 0) {
            if ($portal['school_code'] !== $newCode) {
                // Only the letter case changed.
                $this->master()->update('admission_portals', ['school_code' => $newCode, 'updated_by' => $userID], ['id' => (int) $portal['id']]);
            }
            return $this->portalBySchool($schoolID);
        }

        $db = $this->master();
        $takenNow = $db->select('id')->from('admission_portals')->where('school_code', $newCode)->where('id !=', (int) $portal['id'])->get()->num_rows() > 0;
        $oldOwner = $db->select('portal_id')->from('admission_portal_old_codes')->where('school_code', $newCode)->get()->row_array();
        if ($takenNow || ($oldOwner && (int) $oldOwner['portal_id'] !== (int) $portal['id'])) {
            throw new AdmissionException(400, 'This code is already used by another school. Please choose another.');
        }

        $db->trans_begin();
        // Taking back one of our own old codes: it is current again.
        $db->delete('admission_portal_old_codes', ['school_code' => $newCode, 'portal_id' => (int) $portal['id']]);
        $db->insert('admission_portal_old_codes', [
            'portal_id' => (int) $portal['id'],
            'school_code' => $portal['school_code'],
            'replaced_by' => $userID,
        ]);
        $db->update('admission_portals', ['school_code' => $newCode, 'updated_by' => $userID], ['id' => (int) $portal['id']]);
        if ($db->trans_status() === false) {
            $db->trans_rollback();
            throw new AdmissionException(500, PLEASE_TRY_AGAIN);
        }
        $db->trans_commit();

        return $this->portalBySchool($schoolID);
    }

    public function setActive(int $schoolID, int $userID, bool $active): array
    {
        $portal = $this->getOrCreate($schoolID, $userID);
        $this->master()->update('admission_portals', ['is_active' => $active ? 1 : 0, 'updated_by' => $userID], ['id' => (int) $portal['id']]);
        return $this->portalBySchool($schoolID);
    }

    /** @return string[] */
    public function oldCodes(int $portalID): array
    {
        $rows = $this->master()->select('school_code')->from('admission_portal_old_codes')
            ->where('portal_id', $portalID)->order_by('id', 'desc')->get()->result_array();
        return array_column($rows, 'school_code');
    }

    public function publicUrl(string $code): string
    {
        return rtrim((string) $this->config['public_base_url'], '/') . '/' . rawurlencode($code);
    }

    // ----------------------------------------------------------------
    // Public resolution
    // ----------------------------------------------------------------

    /**
     * Resolves a public code (current or old) to an active school and
     * switches the connection to that school's tenant database.
     * Any failure is the same 404 so the endpoint can't be used to probe.
     *
     * @return array{school_id:int, school_code:string, requested_code:string, code_changed:bool, school:array}
     */
    public function resolveAndActivate(string $code): array
    {
        $code = trim(rawurldecode($code));
        if (!preg_match(self::CODE_PATTERN, $code)) {
            throw new AdmissionException(404, self::NOT_FOUND);
        }

        $db = $this->master();
        $portal = $db->select('*')->from('admission_portals')->where('school_code', $code)->limit(1)->get()->row_array();
        if (!$portal) {
            $old = $db->select('portal_id')->from('admission_portal_old_codes')->where('school_code', $code)->limit(1)->get()->row_array();
            if ($old) {
                $portal = $db->select('*')->from('admission_portals')->where('id', (int) $old['portal_id'])->limit(1)->get()->row_array();
            }
        }
        if (!$portal || (int) $portal['is_active'] !== 1) {
            throw new AdmissionException(404, self::NOT_FOUND);
        }

        $schoolID = (int) $portal['school_id'];
        $school = $this->school($schoolID);
        if (!$school || $school['status'] === 'Deactive') {
            throw new AdmissionException(404, self::NOT_FOUND);
        }

        $this->ci->load->library('TenantDbSwitcher');
        try {
            $this->ci->tenantdbswitcher->switchByBranchId($this->ci, $schoolID);
        } catch (Throwable $throwable) {
            log_message('error', 'AdmissionPortalService::resolveAndActivate tenant switch failed for school ' . $schoolID . ': ' . $throwable->getMessage());
            throw new AdmissionException(404, self::NOT_FOUND);
        }

        return [
            'school_id' => $schoolID,
            'school_code' => (string) $portal['school_code'],
            'requested_code' => $code,
            'code_changed' => strcasecmp($code, (string) $portal['school_code']) !== 0,
            'school' => $school,
        ];
    }

    // ----------------------------------------------------------------
    // Internals
    // ----------------------------------------------------------------

    private function assertValidCode(string $code): void
    {
        if (!preg_match(self::CODE_PATTERN, $code) || strpos($code, '--') !== false) {
            throw new AdmissionException(400, 'Code must be 3-60 characters: letters, numbers and hyphens, not starting or ending with a hyphen.');
        }
        if (ctype_digit($code)) {
            throw new AdmissionException(400, 'Code cannot be only numbers.');
        }
        if (in_array(strtolower($code), array_map('strtolower', (array) $this->config['reserved_codes']), true)) {
            throw new AdmissionException(400, 'This code is reserved. Please choose another.');
        }
    }

    /**
     * Random public key, e.g. "K7MQ2X9A": 8 characters from an alphabet
     * without look-alikes (no 0/O, 1/I/L), about 850 billion combinations.
     * It carries NO database id, so the link reveals nothing about
     * schools.id / branch ids and codes can't be guessed by counting.
     * Uniqueness is checked against current and old codes (the unique
     * keys are the final guard).
     */
    private function generateCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        $db = $this->master();
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $candidate = '';
            for ($i = 0; $i < 8; $i++) {
                $candidate .= $alphabet[random_int(0, $max)];
            }
            if (ctype_digit($candidate) || in_array(strtolower($candidate), array_map('strtolower', (array) $this->config['reserved_codes']), true)) {
                continue;
            }
            $used = $db->select('id')->from('admission_portals')->where('school_code', $candidate)->get()->num_rows() > 0
                || $db->select('id')->from('admission_portal_old_codes')->where('school_code', $candidate)->get()->num_rows() > 0;
            if (!$used) {
                return $candidate;
            }
        }
        throw new AdmissionException(500, PLEASE_TRY_AGAIN);
    }

    private function portalBySchool(int $schoolID): ?array
    {
        $row = $this->master()->select('*')->from('admission_portals')->where('school_id', $schoolID)->limit(1)->get()->row_array();
        return $row ?: null;
    }

    private function school(int $schoolID): ?array
    {
        $row = $this->master()->select('id, school_name, status, schema_name')->from('schools')->where('id', $schoolID)->limit(1)->get()->row_array();
        return $row ?: null;
    }

    /** @return CI_DB_query_builder */
    private function master()
    {
        if ($this->master === null) {
            $this->master = $this->ci->load->database('master', true);
        }
        return $this->master;
    }
}
