<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityWelfareController.php';

/**
 * U12b counselling (staff): counsellors list, take, record sessions (notes encrypted with UNICASE_SECRET_KEY), close or decline; the welfare office or a
 * mentor refers a student; the referrer follows the status; figures without names. Routes: api/university/counselling*.
 * Docs: docs/api/university-module/welfare-support.md. Needs tenant migration 20261212_030.
 */
class WelfareCounselling extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityWelfareController;

    private const CONTEXT = 'university_welfare_counselling';

    public function __construct()
    {
        parent::__construct();
        $this->loadWelfare();
    }

    /** GET (?status, mine) counsellors | POST (refer) api/university/counselling */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->counselService()->refer($a, $this->body()), 'Student referred.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->counselService()->list($a, $this->query(['status', 'mine'])), 'Counselling requests.', self::CONTEXT);
    }

    /** GET api/university/counselling/{id} */
    public function show(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->counselService()->get($a, (int) $id), 'Counselling request.', self::CONTEXT);
    }

    /** POST api/university/counselling/{id}/take */
    public function take(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->counselService()->take($a, (int) $id), 'Request taken.', self::CONTEXT);
    }

    /** POST api/university/counselling/{id}/sessions {session_date, mode, notes, next_date?} */
    public function session(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->counselService()->addSession($a, (int) $id, $this->body()), 'Session recorded.', self::CONTEXT);
    }

    /** POST api/university/counselling/{id}/(close|decline) {note} */
    public function finish(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $this->counselService()->finish($a, (int) $id, $action, $this->body()), 'Done.', self::CONTEXT);
    }

    /** GET api/university/counselling-referred */
    public function referred()
    {
        $this->handle('GET', fn (array $a) => $this->counselService()->referred($a), 'My referrals.', self::CONTEXT);
    }

    /** GET api/university/counselling-stats (?from, to) */
    public function stats()
    {
        $this->handle('GET', fn (array $a) => $this->counselService()->stats($a, $this->query(['from', 'to'])), 'Counselling figures.', self::CONTEXT);
    }
}
