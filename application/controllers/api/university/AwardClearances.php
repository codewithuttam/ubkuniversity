<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityAwardController.php';

/**
 * U6 no-dues clearance: open (one or many), read (automatic sections re-checked), signers clear or object, bulk clear, a signer's own items.
 * Routes: api/university/clearances*, clearance-items*, my-clearance-items. Docs: docs/api/university-module/awards.md.
 */
class AwardClearances extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityAwardController;

    private const CONTEXT = 'university_award_clearances';

    public function __construct()
    {
        parent::__construct();
        $this->loadAwards();
    }

    /** GET api/university/clearances?purpose&status&programme_id | POST {student_academic_ids | student_academic_id, purpose} */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->clearanceService()->open($a, $this->body()), 'Clearances opened.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->clearanceService()->clearances($a, $this->query(['purpose', 'status', 'programme_id'])), 'Clearances.', self::CONTEXT);
    }

    /** GET api/university/clearances/{id} */
    public function show(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->clearanceService()->clearance($a, (int) $id), 'Clearance.', self::CONTEXT);
    }

    /** POST api/university/clearance-items/{id}/(clear|object) */
    public function act(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'clear' ? $this->clearanceService()->clearItem($a, (int) $id, $this->body())
            : $this->clearanceService()->objectItem($a, (int) $id, $this->body()), $action === 'clear' ? 'Cleared.' : 'Objection recorded.', self::CONTEXT);
    }

    /** POST api/university/clearance-items/bulk-clear {item_ids, note?} */
    public function bulkClear()
    {
        $this->handle('POST', fn (array $a) => $this->clearanceService()->bulkClear($a, $this->body()), 'Cleared.', self::CONTEXT);
    }

    /** GET api/university/my-clearance-items?status=pending|objection */
    public function mine()
    {
        $this->handle('GET', fn (array $a) => $this->clearanceService()->myItems($a, $this->query(['status'])), 'Items to sign.', self::CONTEXT);
    }
}
