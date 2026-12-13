<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityLegalController.php';

/**
 * U13a diary (staff and administrator logins): hearings, orders, tasks, cause list (JSON or PDF), attention list.
 * Routes: api/university/legal-cases/{id}/(hearings|orders|tasks), legal-hearings/{id}/record, legal-tasks[/{id}[/(done|drop)]], legal-cause-list,
 * legal-attention. Docs: docs/api/university-module/legal-cases.md. Needs tenant migration 20261213_032.
 */
class LegalDiary extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityLegalController;

    private const CONTEXT = 'university_legal_diary';

    public function __construct()
    {
        parent::__construct();
        $this->loadLegal();
    }

    /** POST api/university/legal-cases/{id}/(hearings|orders|tasks) */
    public function add(string $id, string $what)
    {
        $this->handle('POST', function (array $a) use ($id, $what) {
            $s = $this->legalDiaryService();
            switch ($what) {
                case 'hearings':
                    return $s->schedule($a, (int) $id, $this->body());
                case 'orders':
                    return $s->addOrder($a, (int) $id, $this->body());
                case 'tasks':
                    return $s->addTask($a, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Saved.', self::CONTEXT);
    }

    /** POST api/university/legal-hearings/{id}/record */
    public function record(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->legalDiaryService()->record($a, (int) $id, $this->body()), 'Hearing recorded.', self::CONTEXT);
    }

    /** GET api/university/legal-tasks (?status, responsible_staff_id, overdue) */
    public function tasks()
    {
        $this->handle('GET', fn (array $a) => $this->legalDiaryService()->tasks($a, $this->query(['status', 'responsible_staff_id', 'overdue'])), 'Legal tasks.', self::CONTEXT);
    }

    /** POST api/university/legal-tasks/{id} */
    public function task(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->legalDiaryService()->updateTask($a, (int) $id, $this->body()), 'Task changed.', self::CONTEXT);
    }

    /** POST api/university/legal-tasks/{id}/(done|drop) */
    public function finish(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $this->legalDiaryService()->finishTask($a, (int) $id, $action, $this->body()), 'Task closed.', self::CONTEXT);
    }

    /** GET api/university/legal-cause-list (?from, days, court_id, format=pdf) */
    public function causeList()
    {
        $f = $this->query(['from', 'days', 'court_id', 'format']);
        if ($f['format'] === 'pdf') {
            $this->handle('GET', function (array $a) use ($f) {
                $p = $this->legalDiaryService(true)->causeListPdf($a, $f);
                $this->sendFile($p['pdf'], $p['filename'], 'application/pdf');
            }, '', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->legalDiaryService()->causeList($a, $f), 'Cause list.', self::CONTEXT);
    }

    /** GET api/university/legal-attention */
    public function attention()
    {
        $this->handle('GET', fn (array $a) => $this->legalDiaryService()->attention($a), 'Needs attention.', self::CONTEXT);
    }
}
