<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Runs the independent Certificate Management migration package
 * (database/migrations/certificates/) against ONE already-selected tenant
 * database. It never selects a database itself - the CLI controller
 * (application/controllers/Certificates.php) resolves and activates the
 * tenant through TenantDbSwitcher first, exactly like every other tenant
 * entry point.
 *
 * Applied versions are tracked in the tenant's own `certificate_migrations`
 * table. Nothing here runs on application start-up or deployment; it is only
 * reachable from the CLI.
 *
 * MySQL commits DDL implicitly, so CREATE/DROP migrations cannot be wrapped in
 * a transaction. They are made re-runnable instead (CREATE TABLE IF NOT
 * EXISTS / DROP TABLE IF EXISTS) and a failed version is recorded as
 * 'failed' and retried on the next `up`. Pure DML migrations (the seed) run
 * inside a transaction.
 */
class CertificateMigrationRunner
{
    public const TRACKING_TABLE = 'certificate_migrations';
    public const MIN_MYSQL_VERSION = '5.7.8';

    /** ERP tables whose presence proves the selected schema is a tenant ERP database. */
    public const REQUIRED_ERP_TABLES = ['students', 'student_session', 'staff', 'classes', 'sections', 'academy_years', 'settings'];

    private const LOCK_PREFIX = 'ubk_cert_migrate_';

    /** @var object CI database driver (query builder) */
    private $db;
    private string $path;
    /** @var callable(string,string):void */
    private $logger;
    /** @var array<string,array<string,mixed>>|null */
    private ?array $migrations = null;

    /**
     * @param object        $db     CI_DB driver already pointed at the tenant schema
     * @param callable|null $logger fn(string $level, string $message)
     */
    public function __construct($db, string $migrationPath, ?callable $logger = null)
    {
        $this->db = $db;
        $this->path = rtrim($migrationPath, '/\\') . DIRECTORY_SEPARATOR;
        $this->logger = $logger ?? static function (string $level, string $message): void {
        };
    }

    // ------------------------------------------------------------------
    // Migration definitions
    // ------------------------------------------------------------------

    /**
     * @return array<string,array<string,mixed>> version => definition (sorted)
     */
    public function migrations(): array
    {
        if ($this->migrations !== null) {
            return $this->migrations;
        }

        $files = glob($this->path . '[0-9][0-9][0-9]_*.php') ?: [];
        sort($files, SORT_STRING);

        $migrations = [];
        foreach ($files as $file) {
            $definition = include $file;
            $this->assertDefinition($definition, basename($file));
            $version = (string) $definition['version'];
            if (isset($migrations[$version])) {
                throw new RuntimeException(sprintf('Duplicate migration version %s (%s).', $version, basename($file)));
            }
            $definition['file'] = basename($file);
            $definition['checksum'] = hash('sha256', json_encode([$definition['up'], $definition['down']]));
            $migrations[$version] = $definition;
        }

        return $this->migrations = $migrations;
    }

    /**
     * @return array<string,mixed>
     */
    public function rollbackPolicy(): array
    {
        $file = $this->path . 'rollback' . DIRECTORY_SEPARATOR . 'rollback_certificates.php';
        $policy = is_file($file) ? include $file : [];

        return is_array($policy) ? $policy : [];
    }

    /**
     * @param mixed $definition
     */
    private function assertDefinition($definition, string $file): void
    {
        if (!is_array($definition)) {
            throw new RuntimeException(sprintf('Migration %s must return an array.', $file));
        }
        foreach (['version', 'name', 'up', 'down'] as $key) {
            if (!isset($definition[$key])) {
                throw new RuntimeException(sprintf('Migration %s is missing "%s".', $file, $key));
            }
        }
        if (!preg_match('/^\d{3}$/', (string) $definition['version']) || strpos($file, $definition['version'] . '_') !== 0) {
            throw new RuntimeException(sprintf('Migration %s: version must be 3 digits and match the file name prefix.', $file));
        }
        if (!is_array($definition['up']) || $definition['up'] === [] || !is_array($definition['down'])) {
            throw new RuntimeException(sprintf('Migration %s: "up" must be a non-empty list and "down" a list.', $file));
        }
    }

    // ------------------------------------------------------------------
    // Status
    // ------------------------------------------------------------------

    /**
     * @return array{installed:bool,latest_version:?string,applied_version:?string,pending:int,failed:int,modified:int,migrations:list<array<string,mixed>>}
     */
    public function status(): array
    {
        $tracked = $this->trackedRows();
        $rows = [];
        $counts = ['pending' => 0, 'failed' => 0, 'modified' => 0];
        $appliedVersion = null;

        foreach ($this->migrations() as $version => $migration) {
            $row = $tracked[$version] ?? null;
            $state = 'pending';
            if ($row !== null) {
                $state = $row['status'] === 'applied' ? 'applied' : 'failed';
                if ($state === 'applied' && $row['checksum'] !== $migration['checksum']) {
                    $state = 'modified';
                }
            }
            if ($state === 'applied' || $state === 'modified') {
                $appliedVersion = $version;
            }
            if (isset($counts[$state])) {
                $counts[$state]++;
            }
            $rows[] = [
                'version'      => $version,
                'name'         => $migration['name'],
                'state'        => $state,
                'batch'        => $row['batch'] ?? null,
                'applied_at'   => $row['applied_at'] ?? null,
                'execution_ms' => $row['execution_ms'] ?? null,
                'error'        => $row['error_message'] ?? null,
            ];
        }

        $versions = array_keys($this->migrations());

        return [
            'installed'       => $counts['pending'] === 0 && $counts['failed'] === 0,
            'latest_version'  => $versions === [] ? null : (string) end($versions),
            'applied_version' => $appliedVersion,
            'pending'         => $counts['pending'],
            'failed'          => $counts['failed'],
            'modified'        => $counts['modified'],
            'migrations'      => $rows,
        ];
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function trackedRows(): array
    {
        if (!$this->tableExists(self::TRACKING_TABLE)) {
            return [];
        }

        $rows = [];
        foreach ($this->db->query('SELECT * FROM `' . self::TRACKING_TABLE . '` ORDER BY `version`')->result_array() as $row) {
            $rows[(string) $row['version']] = $row;
        }

        return $rows;
    }

    // ------------------------------------------------------------------
    // Prerequisites
    // ------------------------------------------------------------------

    /**
     * @return list<string> human readable problems; empty = OK
     */
    public function checkPrerequisites(string $expectedSchema): array
    {
        $problems = [];

        $current = (string) ($this->db->query('SELECT DATABASE() AS db')->row_array()['db'] ?? '');
        if ($current === '' || $current !== $expectedSchema) {
            $problems[] = sprintf('Selected database "%s" is not the confirmed tenant schema "%s".', $current, $expectedSchema);
        }

        $version = (string) ($this->db->query('SELECT VERSION() AS v')->row_array()['v'] ?? '0');
        $numeric = preg_replace('/[^0-9.].*$/', '', $version);
        if (version_compare($numeric, self::MIN_MYSQL_VERSION, '<')) {
            $problems[] = sprintf('MySQL %s or newer is required (JSON + generated columns); server is %s.', self::MIN_MYSQL_VERSION, $version);
        }

        $missing = array_values(array_filter(self::REQUIRED_ERP_TABLES, fn (string $table): bool => !$this->tableExists($table)));
        if ($missing !== []) {
            $problems[] = 'Not an ERP tenant schema - missing tables: ' . implode(', ', $missing) . '.';
        }

        return $problems;
    }

    // ------------------------------------------------------------------
    // Up
    // ------------------------------------------------------------------

    /**
     * Applies every pending/failed migration up to $target (inclusive).
     *
     * @return array{ok:bool,applied:list<string>,skipped:list<string>,error:?string}
     */
    public function up(string $expectedSchema, ?string $target = null, string $executedBy = 'cli'): array
    {
        return $this->withLock($expectedSchema, function () use ($expectedSchema, $target, $executedBy): array {
            $problems = $this->checkPrerequisites($expectedSchema);
            if ($problems !== []) {
                foreach ($problems as $problem) {
                    $this->log('error', 'Prerequisite failed: ' . $problem);
                }

                return ['ok' => false, 'applied' => [], 'skipped' => [], 'error' => implode(' ', $problems)];
            }

            if ($target !== null && !isset($this->migrations()[$target])) {
                return ['ok' => false, 'applied' => [], 'skipped' => [], 'error' => sprintf('Unknown target version %s.', $target)];
            }

            $tracked = $this->trackedRows();

            // A table that already exists while its version has never been
            // attempted means someone created it by hand (or another module owns
            // the name). Checked for every pending version BEFORE anything is
            // applied, so a conflict never leaves the package half-installed.
            foreach ($this->migrations() as $version => $migration) {
                if ($target !== null && strcmp($version, $target) > 0) {
                    break;
                }
                if (isset($tracked[$version])) {
                    continue;
                }
                $preexisting = array_values(array_filter((array) ($migration['creates_tables'] ?? []), fn (string $table): bool => $this->tableExists($table)));
                if ($preexisting !== []) {
                    $error = sprintf('%s: table(s) %s already exist but were not created by this package. Nothing was applied - inspect them manually before migrating.', $version, implode(', ', $preexisting));
                    $this->log('error', $error);

                    return ['ok' => false, 'applied' => [], 'skipped' => [], 'error' => $error];
                }
            }

            $this->ensureTrackingTable();
            $batch = $this->nextBatch();
            $applied = [];
            $skipped = [];

            foreach ($this->migrations() as $version => $migration) {
                if ($target !== null && strcmp($version, $target) > 0) {
                    break;
                }
                $row = $tracked[$version] ?? null;
                if ($row !== null && $row['status'] === 'applied') {
                    if ($row['checksum'] !== $migration['checksum']) {
                        $this->log('warning', sprintf('%s %s was changed after it was applied (checksum mismatch) - not re-run. Review the file against the applied schema.', $version, $migration['name']));
                    }
                    $skipped[] = $version;
                    continue;
                }

                $result = $this->applyOne($migration, $batch, $executedBy);
                if ($result !== null) {
                    return ['ok' => false, 'applied' => $applied, 'skipped' => $skipped, 'error' => $result];
                }
                $applied[] = $version;
            }

            return ['ok' => true, 'applied' => $applied, 'skipped' => $skipped, 'error' => null];
        });
    }

    /**
     * @param array<string,mixed> $migration
     * @return string|null error message, null on success
     */
    private function applyOne(array $migration, int $batch, string $executedBy): ?string
    {
        $version = (string) $migration['version'];
        $label = $version . ' ' . $migration['name'];
        $transactional = !empty($migration['transactional']);
        $started = microtime(true);

        $this->log('info', sprintf('Applying %s (%d statement(s)%s)...', $label, count($migration['up']), $transactional ? ', transactional' : ''));

        try {
            if ($transactional) {
                $this->db->trans_begin();
            }
            foreach ($migration['up'] as $index => $statement) {
                $this->execute($statement, sprintf('%s statement %d', $label, $index + 1));
            }
            if ($transactional) {
                $this->db->trans_commit();
            }

            $failures = $this->verifyMigration($migration);
            if ($failures !== []) {
                throw new RuntimeException('Verification failed: ' . implode('; ', $failures));
            }
        } catch (Throwable $throwable) {
            if ($transactional) {
                $this->db->trans_rollback();
            }
            $message = $throwable->getMessage();
            $this->record($migration, $batch, 'failed', (int) round((microtime(true) - $started) * 1000), $executedBy, $message);
            $this->log('error', sprintf('FAILED %s: %s', $label, $message));

            return sprintf('%s failed: %s', $label, $message);
        }

        $elapsed = (int) round((microtime(true) - $started) * 1000);
        $this->record($migration, $batch, 'applied', $elapsed, $executedBy, null);
        $this->log('info', sprintf('Applied %s in %d ms.', $label, $elapsed));

        return null;
    }

    // ------------------------------------------------------------------
    // Verify
    // ------------------------------------------------------------------

    /**
     * Re-checks every applied migration's tables, indexes and seed rows.
     *
     * @return array<string,list<string>> version => failures (empty list = OK)
     */
    public function verify(): array
    {
        $tracked = $this->trackedRows();
        $report = [];
        foreach ($this->migrations() as $version => $migration) {
            if (($tracked[$version]['status'] ?? null) !== 'applied') {
                continue;
            }
            $report[$version] = $this->verifyMigration($migration);
        }

        return $report;
    }

    /**
     * @param array<string,mixed> $migration
     * @return list<string>
     */
    private function verifyMigration(array $migration): array
    {
        $verify = (array) ($migration['verify'] ?? []);
        $failures = [];

        foreach ((array) ($verify['tables'] ?? []) as $table) {
            if (!$this->tableExists($table)) {
                $failures[] = sprintf('table %s missing', $table);
            }
        }
        foreach ((array) ($verify['indexes'] ?? []) as $table => $indexes) {
            if (!$this->tableExists($table)) {
                continue;
            }
            $present = array_unique(array_column($this->db->query('SHOW INDEX FROM `' . $table . '`')->result_array(), 'Key_name'));
            foreach ((array) $indexes as $index) {
                if (!in_array($index, $present, true)) {
                    $failures[] = sprintf('index %s.%s missing', $table, $index);
                }
            }
        }
        foreach ((array) ($verify['rows'] ?? []) as $check) {
            $count = (int) ($this->db->query($check['sql'])->row_array()['c'] ?? 0);
            if ($count < (int) $check['min']) {
                $failures[] = sprintf('%s: expected at least %d, found %d', $check['label'], $check['min'], $count);
            }
        }

        return $failures;
    }

    // ------------------------------------------------------------------
    // Rollback
    // ------------------------------------------------------------------

    /**
     * Rolls back applied migrations with version > $target ('000' = everything),
     * newest first.
     *
     * @return array{ok:bool,rolled_back:list<string>,error:?string,row_counts:array<string,int>}
     */
    public function rollback(string $expectedSchema, string $target = '000', bool $allowDataLoss = false): array
    {
        return $this->withLock($expectedSchema, function () use ($expectedSchema, $target, $allowDataLoss): array {
            $empty = ['ok' => false, 'rolled_back' => [], 'error' => null, 'row_counts' => []];

            $current = (string) ($this->db->query('SELECT DATABASE() AS db')->row_array()['db'] ?? '');
            if ($current !== $expectedSchema) {
                return array_merge($empty, ['error' => sprintf('Selected database "%s" is not the confirmed tenant schema "%s".', $current, $expectedSchema)]);
            }
            if (!preg_match('/^\d{3}$/', $target) || ($target !== '000' && !isset($this->migrations()[$target]))) {
                return array_merge($empty, ['error' => sprintf('Unknown rollback target %s.', $target)]);
            }

            $tracked = $this->trackedRows();
            $policy = $this->rollbackPolicy();
            $superseded = (array) ($policy['superseded_downs'] ?? []);

            $toRollBack = [];
            foreach (array_reverse($this->migrations(), true) as $version => $migration) {
                if (strcmp($version, $target) <= 0) {
                    break;
                }
                if (isset($tracked[$version])) {
                    $toRollBack[$version] = $migration;
                }
            }
            if ($toRollBack === []) {
                $this->log('info', 'Nothing to roll back.');

                return ['ok' => true, 'rolled_back' => [], 'error' => null, 'row_counts' => []];
            }

            // Count school data (seed rows excluded) in every table that will be
            // dropped, before changing anything.
            $seedConditions = (array) ($policy['seed_row_conditions'] ?? []);
            $rowCounts = [];
            foreach ($toRollBack as $migration) {
                foreach ((array) ($migration['creates_tables'] ?? []) as $table) {
                    if ($this->tableExists($table)) {
                        $where = isset($seedConditions[$table]) ? ' WHERE NOT (' . $seedConditions[$table] . ')' : '';
                        $rowCounts[$table] = (int) ($this->db->query('SELECT COUNT(*) AS c FROM `' . $table . '`' . $where)->row_array()['c'] ?? 0);
                    }
                }
            }
            $nonEmpty = array_filter($rowCounts);
            if ($nonEmpty !== [] && !$allowDataLoss) {
                $summary = implode(', ', array_map(static fn ($table, $count) => $table . '=' . $count, array_keys($nonEmpty), $nonEmpty));
                $error = 'Rollback refused: these tables contain data (' . $summary . '). Back up the database and re-run with the '
                    . ($policy['data_loss_flag'] ?? 'allow-data-loss') . ' flag if you really intend to delete it.';
                $this->log('error', $error);

                return array_merge($empty, ['error' => $error, 'row_counts' => $rowCounts]);
            }

            // A data-only down (e.g. removing seed rows) must not orphan rows that
            // reference it in tables that will survive this rollback.
            foreach ($toRollBack as $version => $migration) {
                if (isset($superseded[$version]) && strcmp($target, (string) $superseded[$version]) < 0) {
                    continue;
                }
                foreach ((array) ($migration['down_requires_empty'] ?? []) as $table) {
                    if ($this->tableExists($table) && (int) ($this->db->query('SELECT COUNT(*) AS c FROM `' . $table . '`')->row_array()['c'] ?? 0) > 0) {
                        $error = sprintf('Rollback of %s refused: %s still has rows that depend on it.', $version, $table);
                        $this->log('error', $error);

                        return array_merge($empty, ['error' => $error, 'row_counts' => $rowCounts]);
                    }
                }
            }

            if ($this->tableExists('certificate_issued')) {
                $pdfCount = (int) ($this->db->query("SELECT COUNT(*) AS c FROM `certificate_issued` WHERE `pdf_path` IS NOT NULL")->row_array()['c'] ?? 0);
                if ($pdfCount > 0 && isset($toRollBack['004'])) {
                    $this->log('warning', sprintf('%d issued certificate PDF(s) remain in secure storage and are NOT deleted by this rollback.', $pdfCount));
                }
            }

            $rolledBack = [];
            foreach ($toRollBack as $version => $migration) {
                $label = $version . ' ' . $migration['name'];
                if (isset($superseded[$version]) && strcmp($target, (string) $superseded[$version]) < 0) {
                    $this->log('info', sprintf('Skipping down of %s (superseded by rollback of %s).', $label, $superseded[$version]));
                } else {
                    try {
                        foreach ($migration['down'] as $index => $statement) {
                            $this->execute($statement, sprintf('%s down statement %d', $label, $index + 1));
                        }
                    } catch (Throwable $throwable) {
                        $error = sprintf('Rollback of %s failed: %s', $label, $throwable->getMessage());
                        $this->log('error', $error);

                        return ['ok' => false, 'rolled_back' => $rolledBack, 'error' => $error, 'row_counts' => $rowCounts];
                    }
                }
                $this->db->query('DELETE FROM `' . self::TRACKING_TABLE . '` WHERE `version` = ?', [$version]);
                $rolledBack[] = $version;
                $this->log('info', sprintf('Rolled back %s.', $label));
            }

            if ($target === '000' && $this->tableExists(self::TRACKING_TABLE)
                && (int) ($this->db->query('SELECT COUNT(*) AS c FROM `' . self::TRACKING_TABLE . '`')->row_array()['c'] ?? 0) === 0) {
                $this->db->query('DROP TABLE IF EXISTS `' . self::TRACKING_TABLE . '`');
                $this->log('info', 'Removed empty ' . self::TRACKING_TABLE . ' tracking table.');
            }

            return ['ok' => true, 'rolled_back' => $rolledBack, 'error' => null, 'row_counts' => $rowCounts];
        });
    }

    // ------------------------------------------------------------------
    // Export (for DBA review / new-school provisioning templates)
    // ------------------------------------------------------------------

    public function exportSql(): string
    {
        $out = "-- UBK ERP Certificate Management migration package (generated)\n"
            . "-- Apply to ONE tenant schema. Prefer `php index.php certificates migrate up ...`,\n"
            . "-- which also records versions in certificate_migrations.\n\n";
        foreach ($this->migrations() as $version => $migration) {
            $out .= sprintf("-- %s %s\n", $version, $migration['name']);
            foreach ($migration['up'] as $statement) {
                $out .= $this->interpolate($statement) . ";\n\n";
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * @param string|array{sql:string,binds?:array<int,mixed>} $statement
     */
    private function execute($statement, string $label): void
    {
        $sql = is_array($statement) ? (string) $statement['sql'] : (string) $statement;
        $binds = is_array($statement) ? ($statement['binds'] ?? []) : [];

        $result = $binds === [] ? $this->db->query($sql) : $this->db->query($sql, $binds);
        if ($result === false) {
            $error = $this->db->error();
            throw new RuntimeException(sprintf('%s: [%s] %s', $label, $error['code'] ?? '?', $error['message'] ?? 'unknown error'));
        }
    }

    /**
     * @param string|array{sql:string,binds?:array<int,mixed>} $statement
     */
    private function interpolate($statement): string
    {
        if (!is_array($statement)) {
            return trim((string) $statement);
        }
        $sql = (string) $statement['sql'];
        foreach ((array) ($statement['binds'] ?? []) as $value) {
            $position = strpos($sql, '?');
            if ($position === false) {
                break;
            }
            $sql = substr_replace($sql, (string) $this->db->escape($value), $position, 1);
        }

        return trim($sql);
    }

    private function ensureTrackingTable(): void
    {
        $this->execute('CREATE TABLE IF NOT EXISTS `' . self::TRACKING_TABLE . '` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `version` VARCHAR(10) NOT NULL,
            `name` VARCHAR(100) NOT NULL,
            `checksum` CHAR(64) NOT NULL,
            `batch` INT UNSIGNED NOT NULL,
            `status` ENUM(\'applied\',\'failed\') NOT NULL,
            `error_message` TEXT NULL,
            `execution_ms` INT UNSIGNED NOT NULL DEFAULT 0,
            `executed_by` VARCHAR(150) NULL DEFAULT NULL,
            `applied_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_cert_migration_version` (`version`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'tracking table');
    }

    private function nextBatch(): int
    {
        return (int) ($this->db->query('SELECT COALESCE(MAX(`batch`), 0) + 1 AS b FROM `' . self::TRACKING_TABLE . '`')->row_array()['b'] ?? 1);
    }

    /**
     * @param array<string,mixed> $migration
     */
    private function record(array $migration, int $batch, string $status, int $elapsedMs, string $executedBy, ?string $error): void
    {
        $this->db->query(
            'INSERT INTO `' . self::TRACKING_TABLE . '` (`version`, `name`, `checksum`, `batch`, `status`, `error_message`, `execution_ms`, `executed_by`, `applied_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `checksum` = VALUES(`checksum`), `batch` = VALUES(`batch`), `status` = VALUES(`status`),
                `error_message` = VALUES(`error_message`), `execution_ms` = VALUES(`execution_ms`), `executed_by` = VALUES(`executed_by`), `applied_at` = NOW()',
            [$migration['version'], $migration['name'], $migration['checksum'], $batch, $status, $error === null ? null : mb_substr($error, 0, 5000), $elapsedMs, mb_substr($executedBy, 0, 150)]
        );
    }

    public function tableExists(string $table): bool
    {
        $query = $this->db->query('SHOW TABLES LIKE ' . $this->db->escape($table));

        return $query !== false && $query->num_rows() > 0;
    }

    /**
     * Named MySQL lock per schema so two operators (or two terminals) cannot
     * migrate the same tenant at the same time.
     *
     * @param callable():array<string,mixed> $callback
     * @return array<string,mixed>
     */
    private function withLock(string $schema, callable $callback): array
    {
        $lockName = self::LOCK_PREFIX . substr(hash('sha256', $schema), 0, 40);
        $acquired = (int) ($this->db->query('SELECT GET_LOCK(?, 0) AS l', [$lockName])->row_array()['l'] ?? 0);
        if ($acquired !== 1) {
            $error = 'Another certificate migration is already running for this tenant. Try again when it has finished.';
            $this->log('error', $error);

            return ['ok' => false, 'applied' => [], 'skipped' => [], 'rolled_back' => [], 'row_counts' => [], 'error' => $error];
        }

        try {
            return $callback();
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    private function log(string $level, string $message): void
    {
        ($this->logger)($level, $message);
    }
}
