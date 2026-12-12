<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityWelfareController.php';

/**
 * U12 "My welfare" for student logins (api_access: api/university/welfareself => student): my penalties and my anti-ragging affidavits (enter the
 * antiragging.in numbers, upload a copy); with U12b (migration 030) also my mentor and meetings, counselling requests (status only), my PwD record and
 * certificate, and scheme benefits. Routes: api/university/my-welfare*. Docs: docs/api/university-module/discipline.md.
 * Needs tenant migration 20261212_029.
 */
class WelfareSelf extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityWelfareController;

    private const CONTEXT = 'university_welfare_self';

    public function __construct()
    {
        parent::__construct();
        $this->loadWelfare();
    }

    /** GET api/university/my-welfare */
    public function index()
    {
        $this->run('GET', function (array $a) {
            $out = ['penalties' => $this->penaltyService()->mine($a), 'affidavits' => $this->affidavitService()->mine($a)];
            if ($this->UniversityWelfareModel->isSupportAvailable()) {
                $out += $this->mentorService()->mine($a) + ['counselling' => $this->counselService()->mine($a), 'pwd' => $this->pwdService()->mine($a),
                    'schemes' => $this->schemeService()->mine($a)];
            }

            return $out;
        }, 'My welfare.');
    }

    /** GET (my requests, status only) | POST {category, text?, urgent?} api/university/my-welfare/counselling */
    public function counselling()
    {
        if ($this->verb() === 'POST') {
            $this->run('POST', fn (array $a) => $this->counselService()->request($a, $this->body()), 'Request sent.');

            return;
        }
        $this->run('GET', fn (array $a) => $this->counselService()->mine($a), 'My counselling requests.');
    }

    /** GET | POST {disability_type, percentage?, udid_no?, certificate_valid_until?, notes?} api/university/my-welfare/pwd */
    public function pwd()
    {
        if ($this->verb() === 'POST') {
            $this->run('POST', fn (array $a) => $this->pwdService()->save($a, $this->body()), 'Details saved.');

            return;
        }
        $this->run('GET', fn (array $a) => $this->pwdService()->mine($a), 'My PwD record.');
    }

    /** GET (file) | POST (multipart: file) api/university/my-welfare/pwd/file */
    public function pwdFile()
    {
        if ($this->verb() === 'POST') {
            $this->run('POST', fn (array $a) => $this->pwdService()->upload($a, $this->myPwdId($a), $this->uploadedFile()), 'Certificate uploaded.');

            return;
        }
        $this->run('GET', function (array $a) {
            $f = $this->pwdService()->file($a, $this->myPwdId($a));
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '');
    }

    private function myPwdId(array $a): int
    {
        $p = $this->pwdService()->mine($a);
        if ($p === null) {
            throw UniversityException::notFound('Save your details first.');
        }

        return $p['id'];
    }

    /** POST api/university/my-welfare/affidavits {academy_year_id, student_ref_no, parent_ref_no, submitted_on?} */
    public function affidavit()
    {
        $this->run('POST', fn (array $a) => $this->affidavitService()->save($a, $this->body()), 'Affidavit saved.');
    }

    /** GET (file) | POST (multipart: file) api/university/my-welfare/affidavits/{id}/file */
    public function file(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->run('POST', fn (array $a) => $this->affidavitService()->upload($a, (int) $id, $this->uploadedFile()), 'Copy uploaded.');

            return;
        }
        $this->run('GET', function (array $a) use ($id) {
            $f = $this->affidavitService()->file($a, (int) $id);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '');
    }

    /** Student login only: actor {id: student id, branch_id, role: student}. */
    private function run(string $method, callable $action, string $message): void
    {
        $this->handle($method, function () use ($action) {
            try {
                $jwt = (array) $this->getJwtData();
            } catch (Throwable $e) {
                throw new UniversityException(401, 'Unauthorized', 'UNAUTHORIZED');
            }
            $branchId = (int) ($jwt['branchID'] ?? 0);
            $studentId = (int) ($jwt['ID'] ?? 0);
            if (($jwt['role'] ?? '') !== 'student' || $branchId <= 0 || $studentId <= 0) {
                throw new UniversityException(403, 'Only a student login can use this.', 'FORBIDDEN');
            }

            return $action(['id' => $studentId, 'branch_id' => $branchId, 'is_admin' => false, 'role' => 'student',
                'ip' => isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null]);
        }, $message, self::CONTEXT);
    }

    /** handle() builds the staff actor first; for students the JWT role is checked in run(), so the staff actor() must not refuse them. */
    private function actor(): array
    {
        return [];
    }
}
