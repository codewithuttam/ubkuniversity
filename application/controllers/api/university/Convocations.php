<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityAwardController.php';

/**
 * U6 convocations (registration with U7 fee, seats, degree roll, degrees printed, attendance, degrees handed over / posted / collected) and
 * medals (rules, lists per convocation through M4 uni_medal_list, medal certificates).
 * Routes: api/university/convocations*, convocation-registrations*, medals*, medal-lists*, medal-winners*. Docs: docs/api/university-module/awards.md.
 */
class Convocations extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityAwardController;

    private const CONTEXT = 'university_convocations';

    public function __construct()
    {
        parent::__construct();
        $this->loadAwards();
    }

    /** GET | POST api/university/convocations */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->convocationService()->saveConvocation($a, $this->body()), 'Convocation saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->convocationService()->convocations($a), 'Convocations.', self::CONTEXT);
    }

    /** GET | PUT api/university/convocations/{id} */
    public function show(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->convocationService()->saveConvocation($a, ['id' => (int) $id] + $this->body()), 'Convocation saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->convocationService()->convocation($a, (int) $id), 'Convocation.', self::CONTEXT);
    }

    /** POST api/university/convocations/{id}/(lists|status|seats|print-degrees|attendance|medal-lists) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            $s = $this->convocationService();
            switch ($action) {
                case 'lists':
                    return $s->setLists($a, (int) $id, $this->body());
                case 'status':
                    return $s->setStatus($a, (int) $id, $this->body());
                case 'seats':
                    return $s->assignSeats($a, (int) $id, $this->body());
                case 'print-degrees':
                    return $s->printDegrees($a, (int) $id);
                case 'attendance':
                    return $s->attendance($a, (int) $id, $this->body());
                case 'medal-lists':
                    return $s->generateMedalList($a, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    /** GET api/university/convocations/{id}/eligible */
    public function eligible(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->convocationService()->eligible($a, (int) $id), 'Eligible awardees.', self::CONTEXT);
    }

    /** GET api/university/convocations/{id}/registrations?status&mode | POST {award_id, mode, guests?, gown_size?} */
    public function registrations(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->convocationService()->register($a, (int) $id, $this->body()), 'Registered.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->convocationService()->registrations($a, (int) $id, $this->query(['status', 'mode'])), 'Registrations.', self::CONTEXT);
    }

    /** GET api/university/convocations/{id}/degree-roll?format=json|csv|pdf */
    public function degreeRoll(string $id)
    {
        $this->handle('GET', function (array $a) use ($id) {
            $format = (string) ($this->input->get('format', true) ?: 'json');
            $r = $this->convocationService()->degreeRoll($a, (int) $id, in_array($format, ['json', 'csv', 'pdf'], true) ? $format : 'json');
            if (isset($r['csv'])) {
                $this->sendFile($r['csv'], $r['filename'], 'text/csv');
            }
            if (isset($r['pdf'])) {
                $this->sendFile($r['pdf'], $r['filename'], 'application/pdf');
            }

            return $r;
        }, 'Degree roll.', self::CONTEXT);
    }

    /** GET api/university/convocation-registrations/{id} */
    public function registration(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->convocationService()->registration($a, (int) $id), 'Registration.', self::CONTEXT);
    }

    /** POST api/university/convocation-registrations/{id}/(cancel|deliver) */
    public function registrationAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'cancel' ? $this->convocationService()->cancelRegistration($a, (int) $id, $this->body())
            : $this->convocationService()->deliverDegree($a, (int) $id, $this->body()), 'Done.', self::CONTEXT);
    }

    /** GET | POST api/university/medals */
    public function medals()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->convocationService()->saveMedal($a, $this->body()), 'Medal saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->convocationService()->medals($a), 'Medals.', self::CONTEXT);
    }

    /** PUT api/university/medals/{id} */
    public function medal(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->convocationService()->saveMedal($a, ['id' => (int) $id] + $this->body()), 'Medal saved.', self::CONTEXT);
    }

    /** GET api/university/medal-lists/{id} */
    public function medalList(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->convocationService()->medalList($a, (int) $id), 'Medal list.', self::CONTEXT);
    }

    /** POST api/university/medal-lists/{id}/(submit|certificates) */
    public function medalListAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'submit' ? $this->convocationService(true)->submitMedalList($a, (int) $id)
            : $this->convocationService()->medalCertificates($a, (int) $id), 'Done.', self::CONTEXT);
    }

    /** POST api/university/medal-winners/{id}/remove {reason} */
    public function removeWinner(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->convocationService()->removeWinner($a, (int) $id, $this->body()), 'Winner removed.', self::CONTEXT);
    }
}
