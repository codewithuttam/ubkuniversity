<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelController.php';
require_once APPPATH . 'libraries/student/StudentPanelService.php';

/**
 * Events & activities for the student's class or the whole institution, and
 * registration. Routes: api/student/studentAPP/Events[/register] (config/routes.php).
 * Docs: docs/api/student-panel-services.md section 6. Needs tenant migration 20261212_031.
 */
class StudentEvents extends StudentPanelController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentPanelModel');
    }

    /** GET Events?when=upcoming|past&page=1&per_page=10 */
    public function index()
    {
        $this->run('GET', function (array $s): array {
            [$page, $perPage, $offset] = $this->paging();
            $when = (string) ($this->input->get('when') ?: 'upcoming');
            $result = $this->service()->events($s, $when, $offset, $perPage);
            if ($result['total'] === 0) {
                throw StudentPanelException::notFound();
            }

            return [$result['rows'], 'Events.', $this->pagination($page, $perPage, $result['total'])];
        });
    }

    /** POST Events/register {event_id, action: join|leave} */
    public function register()
    {
        $this->run('POST', function (array $s): array {
            $body = $this->body();
            $eventId = $body['event_id'] ?? null;
            if (!is_int($eventId) && !(is_string($eventId) && ctype_digit($eventId))) {
                throw StudentPanelException::invalid('event_id is required.');
            }
            $action = is_string($body['action'] ?? null) ? $body['action'] : '';
            $event = $this->service()->register($s, (int) $eventId, $action);

            return [$event, $action === 'join' ? 'You are registered for this event.' : 'Your registration has been withdrawn.'];
        });
    }

    private function service(): StudentPanelService
    {
        return new StudentPanelService($this->StudentPanelModel, $this->db);
    }
}
