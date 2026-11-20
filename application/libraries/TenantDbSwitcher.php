<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The one place that knows how to point $CI->db at a tenant's schema.
 * Extracted from Db_switcher (the post_controller_constructor hook that
 * switches DB for every HTTP request using the JWT's schema_name) so the
 * CLI background worker - which has no JWT/HTTP request to read a header
 * from - can activate the same tenant database the exact same way instead
 * of growing a second switching mechanism.
 */
class TenantDbSwitcher
{
    /**
     * Switches the active connection's schema to $schemaName. Mirrors
     * Db_switcher::activateTenantDatabase(): switches the schema on the
     * existing connection (USE <schema>) rather than closing/replacing
     * $CI->db, since callers who already captured a reference to it
     * (models/libraries loaded earlier) would otherwise be left holding a
     * dead connection.
     */
    public function activate($CI, string $schemaName): void
    {
        if (!$this->isValidSchemaName($schemaName)) {
            throw new UnexpectedValueException('Invalid tenant schema name');
        }

        if (!isset($CI->db) || !is_object($CI->db)) {
            $CI->load->database();
        }

        if (!isset($CI->db) || !is_object($CI->db) || !$CI->db->conn_id) {
            throw new RuntimeException('Unable to connect to database');
        }

        if (isset($CI->db->database) && $CI->db->database === $schemaName) {
            return;
        }

        if (!$CI->db->db_select($schemaName)) {
            throw new RuntimeException('Unable to connect to tenant database');
        }
    }

    public function isValidSchemaName($schemaName): bool
    {
        return is_string($schemaName) && $schemaName !== '' && preg_match('/^[a-zA-Z0-9_\-]+$/', $schemaName) === 1;
    }

    /**
     * Resolves schema_name for fk_admin_id + branch_id via the master
     * "schools" table - the same table CreatorJwt::resolveSchemaName()
     * reads for branchID alone. Requiring fk_admin_id to match too is what
     * stops a stale/forged fk_admin_id + someone else's branch_id from
     * resolving to the wrong tenant database.
     */
    public function resolveSchemaName($CI, int $fkAdminId, int $branchId): ?string
    {
        $row = $this->masterQuery($CI, function ($masterDb) use ($fkAdminId, $branchId) {
            return $masterDb->select('schema_name')
                ->from('schools')
                ->where('id', $branchId)
                ->where('fk_admin_id', $fkAdminId)
                ->limit(1)
                ->get()
                ->row_array();
        });

        if (!$row || empty($row['schema_name'])) {
            return null;
        }

        $schemaName = trim((string) $row['schema_name']);

        return $this->isValidSchemaName($schemaName) ? $schemaName : null;
    }

    /**
     * Same master.schools lookup as resolveSchemaName(), scoped by branch id
     * alone - for contexts (webhooks, gateway return callbacks, the CLI
     * worker's per-branch jobs, etc.) that only ever have a branch/school id
     * on hand, no JWT/session to additionally read a trusted fk_admin_id
     * from. Mirrors what CreatorJwt::resolveSchemaName() and
     * PaymentWebhook::resolveSchemaName() each already did for a JWT's/
     * webhook's branchID - kept here as the one reusable place instead of
     * every caller re-implementing this same query.
     */
    public function resolveSchemaNameByBranchId($CI, int $branchId): ?string
    {
        $row = $this->masterQuery($CI, function ($masterDb) use ($branchId) {
            return $masterDb->select('schema_name')
                ->from('schools')
                ->where('id', $branchId)
                ->limit(1)
                ->get()
                ->row_array();
        });

        if (!$row || empty($row['schema_name'])) {
            return null;
        }

        $schemaName = trim((string) $row['schema_name']);

        return $this->isValidSchemaName($schemaName) ? $schemaName : null;
    }

    /**
     * One-call resolve + activate by branch id alone - the reusable entry
     * point most callers that only have a branch_id (no fk_admin_id) want.
     * Throws instead of returning null/false so a caller that doesn't need
     * to distinguish "unresolvable branch" from "DB unreachable" can just
     * try/catch once; a caller that DOES need that distinction (e.g.
     * PaymentWebhook::hdfc(), which acks a webhook either way but only
     * retries on the latter) should call resolveSchemaNameByBranchId() and
     * activate() separately instead, as it already does.
     *
     * @throws RuntimeException if the branch's schema can't be resolved, or
     *   the tenant database can't be reached/selected.
     */
    public function switchByBranchId($CI, int $branchId): string
    {
        $schemaName = $this->resolveSchemaNameByBranchId($CI, $branchId);
        if ($schemaName === null) {
            throw new RuntimeException(sprintf('Unable to resolve tenant schema for branch %d.', $branchId));
        }

        $this->activate($CI, $schemaName);

        return $schemaName;
    }

    /**
     * Runs $query against a cached, reusable "master" connection.
     *
     * Previously each caller did $CI->load->database('master', true), which
     * opens a NEW connection every call (the `true` = "don't cache"), leaking
     * connections and - after a MySQL restart/recreate - querying a stale
     * handle, which surfaces as "MySQL server has gone away".
     *
     * Here we: (1) keep one cached connection, (2) ping it and reconnect if
     * dead before each query, (3) retry once on a gone-away/Lost-connection
     * error, so a mid-flight MySQL restart self-heals on the next message.
     *
     * @param CI_Controller $CI
     * @param callable $query receives the master CI_DB_driver, returns the row
     * @return array|null
     */
    private function masterQuery($CI, callable $query): ?array
    {
        $this->ensureMasterConnection($CI);

        try {
            return $query($CI->master_db);
        } catch (\Throwable $e) {
            if (!$this->isDbGoneAway($e)) {
                throw $e;
            }

            // Stale handle (e.g. MySQL was recreated) - drop and retry once
            // with a fresh connection.
            log_message('error', 'TenantDbSwitcher: master DB reconnect - ' . $e->getMessage());
            $this->ensureMasterConnection($CI, true);

            return $query($CI->master_db);
        }
    }

    /**
     * Ensures $CI->master_db exists and its handle is alive.
     * Pass $force = true to forcibly reconnect (after a gone-away error).
     */
    private function ensureMasterConnection($CI, bool $force = false): void
    {
        $isUsable = isset($CI->master_db)
            && is_object($CI->master_db)
            && !empty($CI->master_db->conn_id);

        if ($isUsable && $force) {
            // Close the dead handle first to avoid leaking it.
            @$CI->master_db->close();
            $isUsable = false;
        }

        if ($isUsable && !@mysqli_ping($CI->master_db->conn_id)) {
            // Handle exists but the server dropped it - reconnect in place.
            @$CI->master_db->reconnect();
            $isUsable = !empty($CI->master_db->conn_id);
        }

        if (!$isUsable) {
            // `true` = return a fresh, independent connection object we cache.
            $CI->master_db = $CI->load->database('master', true);
        }
    }

    private function isDbGoneAway(\Throwable $e): bool
    {
        $m = $e->getMessage();

        return stripos($m, 'MySQL server has gone away') !== false
            || stripos($m, 'Lost connection') !== false
            || stripos($m, 'server has gone away') !== false
            || stripos($m, 'Connection refused') !== false;
    }
}
