<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * CLI entry point for the independent Certificate Management migration
 * package (database/migrations/certificates/). Never runs automatically -
 * an administrator executes it per tenant when they decide to enable the
 * module. See database/migrations/certificates/README.md.
 *
 *   php index.php certificates migrate help
 *   php index.php certificates migrate status      <branch_id>
 *   php index.php certificates migrate up          <branch_id> <schema_name> [target_version]
 *   php index.php certificates migrate verify      <branch_id>
 *   php index.php certificates migrate rollback    <branch_id> <schema_name> [target_version] [allow-data-loss]
 *   php index.php certificates migrate status-all
 *   php index.php certificates migrate export-sql
 *
 * The tenant database is resolved from the branch id through master
 * `schools` (TenantDbSwitcher - the same mechanism the background worker and
 * payment webhooks use). Commands that change the schema additionally
 * require the resolved schema name to be typed as a confirmation argument.
 */
class Certificates extends CI_Controller
{
    private const MIGRATION_DIR = 'database/migrations/certificates';
    private const LOG_FILE = 'certificate_migrations.log';

    public function __construct()
    {
        parent::__construct();

        if (!is_cli()) {
            show_error('Certificate migrations can only be run from the command line.', 403);
        }

        require_once APPPATH . 'libraries/certificates/CertificateMigrationRunner.php';
        $this->load->library('TenantDbSwitcher');
    }

    public function index(): void
    {
        $this->migrate('help');
    }

    public function migrate(string $action = 'help', ?string $branchId = null, ?string $confirmSchema = null, ?string $arg4 = null, ?string $arg5 = null): void
    {
        switch ($action) {
            case 'status':
                $this->exitWith($this->status($branchId));
                break;
            case 'verify':
                $this->exitWith($this->verify($branchId));
                break;
            case 'up':
                $this->exitWith($this->up($branchId, $confirmSchema, $arg4));
                break;
            case 'rollback':
                $flags = array_filter([$arg4, $arg5]);
                $allowDataLoss = in_array('allow-data-loss', $flags, true);
                $target = '000';
                foreach ($flags as $flag) {
                    if (preg_match('/^\d{3}$/', $flag)) {
                        $target = $flag;
                    }
                }
                $this->exitWith($this->rollback($branchId, $confirmSchema, $target, $allowDataLoss));
                break;
            case 'status-all':
                $this->exitWith($this->statusAll());
                break;
            case 'export-sql':
                // Read-only: the connection is only used to escape seed values.
                $this->load->database();
                fwrite(STDOUT, $this->runner(true)->exportSql());
                $this->exitWith(0);
                break;
            default:
                $this->help();
                $this->exitWith($action === 'help' ? 0 : 1);
        }
    }

    // ------------------------------------------------------------------

    private function status(?string $branchId): int
    {
        $tenant = $this->selectTenant($branchId);
        if ($tenant === null) {
            return 1;
        }

        $status = $this->runner()->status();
        $this->out(sprintf('Certificate migrations for %s: %s', $tenant['label'], $status['installed'] ? 'UP TO DATE' : 'NOT COMPLETE'));
        $this->out(sprintf('Latest package version %s, applied up to %s, pending %d, failed %d, modified %d', $status['latest_version'], $status['applied_version'] ?? 'none', $status['pending'], $status['failed'], $status['modified']));
        $this->out(str_repeat('-', 96));
        $this->out(sprintf('%-8s %-42s %-9s %-6s %-20s %s', 'VERSION', 'NAME', 'STATE', 'BATCH', 'APPLIED AT', 'ERROR'));
        foreach ($status['migrations'] as $row) {
            $this->out(sprintf('%-8s %-42s %-9s %-6s %-20s %s', $row['version'], $row['name'], strtoupper($row['state']), $row['batch'] ?? '-', $row['applied_at'] ?? '-', $row['error'] ? mb_substr((string) $row['error'], 0, 80) : ''));
        }

        return 0;
    }

    private function verify(?string $branchId): int
    {
        $tenant = $this->selectTenant($branchId);
        if ($tenant === null) {
            return 1;
        }

        $runner = $this->runner();
        $report = $runner->verify();
        $status = $runner->status();
        $failed = 0;
        foreach ($report as $version => $failures) {
            if ($failures === []) {
                $this->out(sprintf('[OK]   %s', $version));
                continue;
            }
            $failed++;
            foreach ($failures as $failure) {
                $this->out(sprintf('[FAIL] %s %s', $version, $failure));
            }
        }
        if (!$status['installed']) {
            $this->out(sprintf('Package not fully applied: %d pending, %d failed.', $status['pending'], $status['failed']));
        }
        $this->out($failed === 0 && $status['installed'] ? 'Verification passed for ' . $tenant['label'] : 'Verification FAILED for ' . $tenant['label']);

        return $failed === 0 && $status['installed'] ? 0 : 1;
    }

    private function up(?string $branchId, ?string $confirmSchema, ?string $target): int
    {
        $tenant = $this->selectTenant($branchId, $confirmSchema);
        if ($tenant === null) {
            return 1;
        }

        $this->log('info', sprintf('UP requested for %s by %s (target %s)', $tenant['label'], $this->operator(), $target ?? 'latest'));
        $result = $this->runner()->up($tenant['schema'], $target, $this->operator());

        if (!$result['ok']) {
            $this->out('Migration FAILED: ' . $result['error']);
            $this->out('Applied in this run: ' . ($result['applied'] === [] ? 'none' : implode(', ', $result['applied'])));
            $this->out('Fix the cause and run the same command again - completed versions are skipped, the failed one is retried.');

            return 1;
        }

        $this->out(sprintf('Done. Applied: %s. Already applied: %s.', $result['applied'] === [] ? 'none' : implode(', ', $result['applied']), $result['skipped'] === [] ? 'none' : implode(', ', $result['skipped'])));

        return 0;
    }

    private function rollback(?string $branchId, ?string $confirmSchema, string $target, bool $allowDataLoss): int
    {
        $tenant = $this->selectTenant($branchId, $confirmSchema);
        if ($tenant === null) {
            return 1;
        }

        $this->log('warning', sprintf('ROLLBACK requested for %s by %s (target %s, allow-data-loss=%s)', $tenant['label'], $this->operator(), $target, $allowDataLoss ? 'yes' : 'no'));
        $result = $this->runner()->rollback($tenant['schema'], $target, $allowDataLoss);

        if (!$result['ok']) {
            $this->out('Rollback NOT completed: ' . $result['error']);
            if ($result['rolled_back'] !== []) {
                $this->out('Rolled back before the failure: ' . implode(', ', $result['rolled_back']));
            }

            return 1;
        }

        $this->out('Rolled back: ' . ($result['rolled_back'] === [] ? 'nothing' : implode(', ', $result['rolled_back'])));

        return 0;
    }

    /**
     * Read-only overview across every tenant in master `schools`.
     */
    private function statusAll(): int
    {
        $master = $this->load->database('master', true);
        $schools = $master->select('id, school_name, schema_name')->from('schools')->where('schema_name IS NOT NULL', null, false)->order_by('id')->get()->result_array();

        $this->out(sprintf('%-8s %-24s %-40s %s', 'BRANCH', 'SCHEMA', 'SCHOOL', 'CERTIFICATES'));
        foreach ($schools as $school) {
            $schema = trim((string) $school['schema_name']);
            $state = 'unknown';
            try {
                $this->tenantdbswitcher->activate($this, $schema);
                $this->db->db_debug = false;
                $status = $this->runner(true)->status();
                $state = $status['installed'] ? 'installed (' . $status['applied_version'] . ')' : sprintf('not installed (pending %d, failed %d)', $status['pending'], $status['failed']);
            } catch (Throwable $throwable) {
                $state = 'error: ' . $throwable->getMessage();
            }
            $this->out(sprintf('%-8s %-24s %-40s %s', $school['id'], $schema, mb_substr((string) $school['school_name'], 0, 40), $state));
        }

        return 0;
    }

    // ------------------------------------------------------------------

    /**
     * Resolves branch -> tenant schema via master `schools`, activates it,
     * and (for mutating commands) requires the operator to have typed the
     * same schema name.
     *
     * @return array{schema:string,label:string}|null
     */
    private function selectTenant(?string $branchId, ?string $confirmSchema = 'n/a'): ?array
    {
        if ($branchId === null || !ctype_digit($branchId) || (int) $branchId <= 0) {
            $this->out('A numeric branch id is required (the `schools.id` of the tenant in the master database).');
            $this->help();

            return null;
        }

        $schema = $this->tenantdbswitcher->resolveSchemaNameByBranchId($this, (int) $branchId);
        if ($schema === null) {
            $this->out(sprintf('Branch %s has no tenant schema in master `schools` - nothing to migrate.', $branchId));

            return null;
        }

        $master = $this->load->database('master', true);
        $school = $master->select('school_name')->from('schools')->where('id', (int) $branchId)->get()->row_array();
        $label = sprintf('branch %d "%s" (schema %s)', (int) $branchId, $school['school_name'] ?? '?', $schema);

        if ($confirmSchema !== 'n/a') {
            if ($confirmSchema === null || $confirmSchema === '') {
                $this->out(sprintf('Target: %s', $label));
                $this->out('Re-run with the schema name as confirmation, e.g.:');
                $this->out(sprintf('  php index.php certificates migrate <up|rollback> %d %s', (int) $branchId, $schema));

                return null;
            }
            if (!hash_equals($schema, $confirmSchema)) {
                $this->out(sprintf('Confirmation "%s" does not match the schema resolved for branch %d (%s). Nothing was changed.', $confirmSchema, (int) $branchId, $schema));

                return null;
            }
        }

        try {
            $this->tenantdbswitcher->activate($this, $schema);
        } catch (Throwable $throwable) {
            $this->out('Unable to select tenant database: ' . $throwable->getMessage());

            return null;
        }
        // Errors must come back to the runner as results, not as CI error pages.
        $this->db->db_debug = false;

        $this->out('Target: ' . $label);

        return ['schema' => $schema, 'label' => $label];
    }

    private function runner(bool $quiet = false): CertificateMigrationRunner
    {
        $logger = $quiet
            ? function (string $level, string $message): void {
                if ($level !== 'info') {
                    $this->log($level, $message);
                }
            }
            : function (string $level, string $message): void {
                $this->out(sprintf('[%s] %s', strtoupper($level), $message));
                $this->log($level, $message);
            };

        return new CertificateMigrationRunner($this->db, FCPATH . self::MIGRATION_DIR, $logger);
    }

    private function log(string $level, string $message): void
    {
        $directory = (string) $this->config->item('log_path');
        if ($directory === '') {
            $directory = APPPATH . 'logs/';
        }
        if (!is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }
        $schema = isset($this->db->database) ? (string) $this->db->database : '-';
        @file_put_contents(
            rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . self::LOG_FILE,
            sprintf("[%s] [%s] [%s] %s%s", date('Y-m-d H:i:s'), strtoupper($level), $schema, $message, PHP_EOL),
            FILE_APPEND | LOCK_EX
        );
    }

    private function operator(): string
    {
        return (get_current_user() ?: 'unknown') . '@' . (gethostname() ?: 'unknown');
    }

    private function help(): void
    {
        $this->out(<<<TXT
Certificate Management migrations (manual, per tenant):

  php index.php certificates migrate status      <branch_id>
  php index.php certificates migrate up          <branch_id> <schema_name> [target_version]
  php index.php certificates migrate verify      <branch_id>
  php index.php certificates migrate rollback    <branch_id> <schema_name> [target_version] [allow-data-loss]
  php index.php certificates migrate status-all
  php index.php certificates migrate export-sql

<branch_id>    schools.id in the master database; the tenant schema is resolved from it.
<schema_name>  must equal the resolved schema - a typed confirmation for up/rollback.
Back up the tenant database before up/rollback. See database/migrations/certificates/README.md.
TXT);
    }

    private function out(string $line): void
    {
        fwrite(STDOUT, $line . PHP_EOL);
    }

    private function exitWith(int $code): void
    {
        exit($code);
    }
}
