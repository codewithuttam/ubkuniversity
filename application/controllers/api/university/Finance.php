<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFinanceService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University financial dimensions API (module M5): financial years and
 * periods, tag lists, ledger defaults, posting rules, line tagging and the
 * postings made by UniversityPostingAdapter.
 * Routes: application/config/routes.php (api/university/finance-options, fin-*,
 * cost-centres, funds, budget-heads, projects, ledger-defaults, posting-rules, entry-tags).
 * Docs: docs/api/university-module/finance.md.
 * The existing accounts screens (api/accounts/*) are unchanged. Finance office
 * (administrator or position finance_officer): everything; other staff read
 * the tag lists. Needs tenant migration 20261209_013.
 */
class Finance extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_finance';
    /** URL segment => tag list kind */
    private const KINDS = ['cost-centres' => 'cost_centre', 'funds' => 'fund', 'budget-heads' => 'budget_head', 'projects' => 'project'];
    private ?UniversityFinanceService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFinanceModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/finance-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Finance options.', self::CONTEXT);
    }

    /** GET | POST api/university/fin-years {start_date, code?} */
    public function years()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createYear($actor, $this->body()), 'Financial year created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->years($actor), 'Financial years.', self::CONTEXT);
    }

    /** GET api/university/fin-years/{id} (with its 12 periods) */
    public function year(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->year($actor, (int) $id), 'Financial year.', self::CONTEXT);
    }

    /** POST api/university/fin-periods/{id}/close */
    public function closePeriod(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->closePeriod($actor, (int) $id), 'Month closed.', self::CONTEXT);
    }

    /** POST api/university/fin-periods/{id}/reopen {reason} */
    public function reopenPeriod(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->requestReopen($actor, (int) $id, $this->body()), 'Reopen request sent for approval.', self::CONTEXT);
    }

    /** GET api/university/{cost-centres|funds|budget-heads|projects}?status=&q=&org_unit_id=&fund_id= | POST */
    public function items(string $segment)
    {
        $kind = self::KINDS[$segment] ?? null;
        if ($kind === null) {
            show_404();
        }
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createItem($actor, $kind, $this->body()), 'Saved.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['status', 'q', 'org_unit_id', 'fund_id'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->lists($actor, $kind, $filters), 'List.', self::CONTEXT);
    }

    /** GET | PUT api/university/{cost-centres|funds|budget-heads|projects}/{id} */
    public function item(string $segment, string $id)
    {
        $kind = self::KINDS[$segment] ?? null;
        if ($kind === null) {
            show_404();
        }
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateItem($actor, $kind, (int) $id, $this->body()), 'Saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->listItem($actor, $kind, (int) $id), 'Item.', self::CONTEXT);
    }

    /** GET api/university/ledger-defaults */
    public function ledgerDefaults()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->ledgerDefaults($actor), 'Ledger default tags.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/ledger-defaults/{ledgerId} */
    public function ledgerDefault(string $ledgerId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteLedgerDefault($actor, (int) $ledgerId), 'Default tags removed.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->saveLedgerDefault($actor, (int) $ledgerId, $this->body()), 'Default tags saved.', self::CONTEXT);
    }

    /** GET api/university/posting-rules?source_module=&event=&status= | POST */
    public function rules()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRule($actor, $this->body()), 'Posting rule created.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['source_module', 'event', 'status'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->rules($actor, $filters), 'Posting rules.', self::CONTEXT);
    }

    /** PUT api/university/posting-rules/{id} */
    public function rule(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updateRule($actor, (int) $id, $this->body()), 'Posting rule updated.', self::CONTEXT);
    }

    /** GET api/university/fin-postings?source_module=&document_id=&event= */
    public function postings()
    {
        $filters = [];
        foreach (['source_module', 'document_id', 'event'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->postings($actor, $filters), 'University postings.', self::CONTEXT);
    }

    /** GET api/university/entry-tags?from_date=&to_date=&ledger_id=&voucher_id=&tagged=&fund_id=...&page=&per_page= | POST {entry_ids, tags..., clear?} */
    public function entryTags()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->tagEntries($actor, $this->body()), 'Lines tagged.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (array_merge(['from_date', 'to_date', 'ledger_id', 'voucher_id', 'tagged', 'page', 'per_page'], UniversityFinanceModel::TAG_COLUMNS) as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->entries($actor, $filters), 'Voucher lines.', self::CONTEXT);
    }

    /** POST api/university/entry-tags/apply-defaults {from_date, to_date} */
    public function applyDefaults()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->applyDefaults($actor, $this->body()), 'Default tags applied.', self::CONTEXT);
    }

    private function service(): UniversityFinanceService
    {
        if ($this->service === null) {
            $this->service = new UniversityFinanceService($this->UniversityFinanceModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(), $this->auditCallback());
        }

        return $this->service;
    }
}
