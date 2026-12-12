<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityGovController.php';

/**
 * M15 agenda items: pool, proposals, accept / return / withdraw, papers, interests, and placing an open M4 task before a body.
 * Routes: api/university/gov-items*, gov-papers*. Docs: docs/api/university-module/governance.md. Needs tenant migration 20261212_027.
 */
class GovItems extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityGovController;

    private const CONTEXT = 'university_gov_items';

    public function __construct()
    {
        parent::__construct();
        $this->loadGov();
    }

    /** GET (?body_id, status, mine, q) | POST api/university/gov-items */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->itemService()->propose($a, $this->body()), 'Item proposed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->itemService()->pool($a, $this->query(['body_id', 'status', 'mine', 'q'])), 'Items.', self::CONTEXT);
    }

    /** GET | PUT api/university/gov-items/{id} */
    public function show(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->itemService()->update($a, (int) $id, $this->body()), 'Item saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->itemService()->item($a, (int) $id), 'Item.', self::CONTEXT);
    }

    /** POST api/university/gov-items/{id}/(accept|return|withdraw) */
    public function itemAction(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            switch ($action) {
                case 'accept':
                    return $this->itemService()->accept($a, (int) $id);
                case 'return':
                    return $this->itemService()->returnItem($a, (int) $id, $this->body());
                default:
                    return $this->itemService()->withdraw($a, (int) $id);
            }
        }, 'Done.', self::CONTEXT);
    }

    /** POST (multipart: title, file) api/university/gov-items/{id}/papers */
    public function papers(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->itemService()->addPaper($a, (int) $id, $this->formOrBody(), $this->uploadedFile()), 'Paper added.', self::CONTEXT);
    }

    /** GET (file) | DELETE api/university/gov-papers/{id} */
    public function paper(string $id)
    {
        if ($this->verb() === 'DELETE') {
            $this->handle('DELETE', fn (array $a) => $this->itemService()->removePaper($a, (int) $id), 'Paper removed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', function (array $a) use ($id) {
            $f = $this->itemService()->paperFile($a, (int) $id);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '', self::CONTEXT);
    }

    /** POST {nature, member_id?} api/university/gov-items/{id}/interests */
    public function interests(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->itemService()->declareInterest($a, (int) $id, $this->body()), 'Interest recorded.', self::CONTEXT);
    }

    /** POST {task_id, body_id, kind?, matter_type_id?, title?, background?, proposal?} api/university/gov-items/place-task */
    public function placeTask()
    {
        $this->handle('POST', fn (array $a) => $this->itemService()->placeTask($a, $this->body()), 'Placed before the body.', self::CONTEXT);
    }
}
