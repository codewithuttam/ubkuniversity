<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityWelfareController.php';

/**
 * U12a penalties: imposed by the competent authority on a decided ragging or misconduct case, lifted, the register (welfare office, proctor) and the
 * "to act on" lists (exam, scholarship, hostel, sports). Routes: api/university/cases/{id}/penalties, welfare-penalties*. Docs:
 * docs/api/university-module/discipline.md. Needs tenant migration 20261212_029.
 */
class WelfarePenalties extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityWelfareController;

    private const CONTEXT = 'university_welfare_penalties';

    public function __construct()
    {
        parent::__construct();
        $this->loadWelfare();
    }

    /** GET | POST api/university/cases/{id}/penalties */
    public function ofCase(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->penaltyService()->impose($a, (int) $id, $this->body()), 'Penalties imposed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->penaltyService()->casePenalties($a, (int) $id), 'Penalties.', self::CONTEXT);
    }

    /** GET api/university/welfare-penalties (?status, kind, student_id) */
    public function index()
    {
        $this->handle('GET', fn (array $a) => $this->penaltyService()->register($a, $this->query(['status', 'kind', 'student_id'])), 'Penalties.', self::CONTEXT);
    }

    /** GET api/university/welfare-penalties/to-act (?area=exam|scholarship|hostel|sports) */
    public function toAct()
    {
        $this->handle('GET', fn (array $a) => $this->penaltyService()->toAct($a, $this->query(['area'])), 'Penalties to act on.', self::CONTEXT);
    }

    /** POST api/university/welfare-penalties/{id}/lift {reason} */
    public function lift(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->penaltyService()->lift($a, (int) $id, $this->body()), 'Penalty lifted.', self::CONTEXT);
    }
}
