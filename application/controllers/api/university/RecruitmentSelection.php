<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRecruitmentSelectionService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11b selection committee, interview attendance and marks, merit list (M4 uni_rec_selection), result, offers, joining and closing a line.
 * Routes: api/university/rec-lines/{id}/(committee*|attendance|marks|merit|selection*|close), rec-offers*.
 * Docs: docs/api/university-module/recruitment.md. Needs tenant migration 20261210_023.
 */
class RecruitmentSelection extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_recruitment_selection';
    private ?UniversityRecruitmentSelectionService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityRecruitmentModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | POST api/university/rec-lines/{id}/committee */
    public function committee(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->addMember($actor, (int) $id, $this->body()), 'Member added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->committee($actor, (int) $id), 'Selection committee.', self::CONTEXT);
    }

    /** POST api/university/rec-lines/{id}/committee/{member}/(delete|conflict) */
    public function member(string $id, string $member, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'delete' ? $this->service()->removeMember($actor, (int) $id, (int) $member)
            : $this->service()->declareConflict($actor, (int) $id, (int) $member, $this->body()), $action === 'delete' ? 'Member removed.' : 'Declaration saved.', self::CONTEXT);
    }

    /** GET api/university/rec-lines/{id}/selection; POST rec-lines/{id}/(attendance|marks|merit|submit|publish|close) */
    public function line(string $id, string $action)
    {
        if ($action === 'selection') {
            $this->handle('GET', fn (array $actor) => $this->service()->selection($actor, (int) $id), 'Merit list.', self::CONTEXT);

            return;
        }
        $messages = ['attendance' => 'Attendance saved.', 'marks' => 'Marks saved.', 'merit' => 'Merit list made.', 'submit' => 'Merit list sent for approval.',
            'publish' => 'Result published.', 'close' => 'Line closed.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            $s = $this->service();
            switch ($action) {
                case 'attendance':
                    return $s->attendance($actor, (int) $id, $this->body());
                case 'marks':
                    return $s->enterMarks($actor, (int) $id, $this->body());
                case 'merit':
                    return $s->computeMerit($actor, (int) $id, $this->body());
                case 'submit':
                    return $s->submitSelection($actor, (int) $id);
                case 'publish':
                    return $s->publishSelection($actor, (int) $id);
                default:
                    return $s->closeLine($actor, (int) $id);
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/rec-offers?status=&line_id= | POST (issue) */
    public function offers()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->issueOffer($actor, $this->body()), 'Offer issued.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->offers($actor, ['status' => $this->input->get('status', true), 'line_id' => $this->input->get('line_id', true)]), 'Offers.', self::CONTEXT);
    }

    /** GET api/university/rec-offers/{id} */
    public function offer(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->offer($actor, (int) $id), 'Offer.', self::CONTEXT);
    }

    /** POST api/university/rec-offers/{id}/(lapse|join) */
    public function offerAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'join' ? $this->service()->join($actor, (int) $id, $this->body()) : $this->service()->lapseOffer($actor, (int) $id, $this->body()),
            $action === 'join' ? 'Joining recorded. Share the password with the new staff member once.' : 'Offer lapsed.', self::CONTEXT);
    }

    private function service(): UniversityRecruitmentSelectionService
    {
        return $this->service ??= new UniversityRecruitmentSelectionService($this->UniversityRecruitmentModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->buildWorkflowService(), function (string $mobile, string $template, array $vars, int $branchId): bool {
                require_once APPPATH . 'libraries/admission/AdmissionSmsSender.php';

                return (bool) ((new AdmissionSmsSender())->send($mobile, $template, $vars, $branchId)['sent'] ?? false);
            });
    }
}
