<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityCaseController.php';

/**
 * M18 decisions (staff and administrator logins): decide, conciliation, issue, competent authority action, paper appeal for a party, decision letter.
 * Routes: api/university/cases/{id}/(decide|conciliate|issue|action|appeal), cases/{id}/letter/{stage}. Docs: docs/api/university-module/cases.md.
 * Needs tenant migration 20261212_028.
 */
class CaseDecisions extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityCaseController;

    private const CONTEXT = 'university_case_decisions';

    public function __construct()
    {
        parent::__construct();
        $this->loadCases();
    }

    /** POST api/university/cases/{id}/(decide|conciliate|issue|action|appeal) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            $s = $this->decisionService();
            switch ($action) {
                case 'decide':
                    return $s->decide($a, (int) $id, $this->body());
                case 'conciliate':
                    return $s->conciliate($a, (int) $id, $this->body());
                case 'issue':
                    return $s->issue($a, (int) $id);
                case 'action':
                    return $s->action($a, (int) $id, $this->body());
                default:
                    return $s->appeal($a, (int) $id, $this->body());
            }
        }, 'Done.', self::CONTEXT);
    }

    /** GET (PDF) api/university/cases/{id}/letter/(first|appeal) */
    public function letter(string $id, string $stage)
    {
        $this->handle('GET', function (array $a) use ($id, $stage) {
            $f = $this->decisionService(true)->letter($a, (int) $id, $stage);
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }
}
