<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityAwardController.php';

/**
 * U6 eligibility, award lists (M4 uni_award_list), historic awards, the award register, name confirmation, result-change recheck and reissue,
 * withdrawals (M4 uni_award_withdrawal).
 * Routes: api/university/students/{id}/award-check, award-lists*, awards*, award-withdrawals*. Docs: docs/api/university-module/awards.md.
 */
class Awards extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityAwardController;

    private const CONTEXT = 'university_awards';

    public function __construct()
    {
        parent::__construct();
        $this->loadAwards();
    }

    /** GET api/university/students/{id}/award-check?exit_award_id */
    public function check(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->awardService()->check($a, (int) $id, $this->query(['exit_award_id'])), 'Eligibility.', self::CONTEXT);
    }

    /** GET api/university/award-lists?status&kind | POST {title, kind} */
    public function lists()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->awardService()->createList($a, $this->body()), 'Award list created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->awardService()->lists($a, $this->query(['status', 'kind'])), 'Award lists.', self::CONTEXT);
    }

    /** GET api/university/award-lists/{id} */
    public function awardList(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->awardService()->awardList($a, (int) $id), 'Award list.', self::CONTEXT);
    }

    /** POST api/university/award-lists/{id}/(students|submit|historic|close) */
    public function listAction(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            switch ($action) {
                case 'students':
                    return $this->awardService()->addStudents($a, (int) $id, $this->body());
                case 'submit':
                    return $this->awardService(true)->submitList($a, (int) $id);
                case 'historic':
                    return $this->awardService()->addHistoric($a, (int) $id, $this->body());
                case 'close':
                    return $this->awardService()->closeHistoric($a, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    /** GET api/university/awards?list_id&status&programme_id&award_level&result_changed&q */
    public function index()
    {
        $this->handle('GET', fn (array $a) => $this->awardService()->awards($a, $this->query(['list_id', 'status', 'programme_id', 'award_level', 'result_changed', 'q'])), 'Awards.', self::CONTEXT);
    }

    /** GET | DELETE api/university/awards/{id} (DELETE: remove a draft award from its draft list) */
    public function award(string $id)
    {
        if ($this->verb() === 'DELETE') {
            $this->handle('DELETE', fn (array $a) => $this->awardService()->removeAward($a, (int) $id), 'Removed from the list.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->awardService()->award($a, (int) $id), 'Award.', self::CONTEXT);
    }

    /** POST api/university/awards/{id}/(confirm-name|recheck|reissue) */
    public function awardAction(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            switch ($action) {
                case 'confirm-name':
                    return $this->awardService()->confirmName($a, (int) $id, $this->body());
                case 'recheck':
                    return $this->awardService()->recheck($a, (int) $id);
                case 'reissue':
                    return $this->documentService()->reissue($a, (int) $id);
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    /** POST api/university/award-withdrawals {award_id, reason, order_no, order_date} */
    public function withdrawals()
    {
        $this->handle('POST', fn (array $a) => $this->awardService(true)->createWithdrawal($a, $this->body()), 'Withdrawal sent for approval.', self::CONTEXT);
    }

    /** GET api/university/award-withdrawals/{id} */
    public function withdrawal(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->awardService()->withdrawal($a, (int) $id), 'Withdrawal.', self::CONTEXT);
    }

    /** POST api/university/award-withdrawals/{id}/resubmit {cancel?} */
    public function resubmitWithdrawal(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->awardService(true)->resubmitWithdrawal($a, (int) $id, $this->body()), 'Done.', self::CONTEXT);
    }
}
