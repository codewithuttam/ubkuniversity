# Certificate Management – Database Migration Package

This folder is the **only** way the Certificate Management tables are created. It is independent of
frontend and backend deployment: **nothing runs automatically**. An administrator runs it per tenant
database when that school should get the module.

| | |
|---|---|
| Runner | `application/libraries/certificates/CertificateMigrationRunner.php` |
| CLI entry point | `application/controllers/Certificates.php` (CLI only, HTTP access returns 403) |
| Migrations | `001_…php` – `011_…php` in this folder |
| Rollback policy | `rollback/rollback_certificates.php` |
| Version tracking | table `certificate_migrations` **inside each tenant schema** |
| Log file | `certificate_migrations.log` in the configured CI `log_path` (`LOG_PATH` env, default `<parent of project>/secure/logs/`) |
| Schema + ER diagram | [`SCHEMA.md`](SCHEMA.md) |

What it creates (all new tables, prefix `certificate_`):

| Version | Creates | Notes |
|---|---|---|
| 001 | `certificate_types` | |
| 002 | `certificate_templates`, `certificate_template_versions` | |
| 003 | `certificate_requests` | |
| 004 | `certificate_issued` | |
| 005 | `certificate_approvals` | |
| 006 | `certificate_number_sequences` | |
| 007 | `certificate_verification_tokens` | |
| 008 | `certificate_audit_logs` | |
| 009 | `certificate_settings` | |
| 010 | – | Seeds the 10 system certificate types (idempotent, never overwrites) |
| 011 | `certificate_assets` | |

It **never** creates, alters, renames, truncates or drops an existing ERP table and never deletes ERP
data. The package's own unit tests enforce this (`tests/Unit/Libraries/certificates/CertificateMigrationRunnerTest.php`,
`testPackageOnlyTouchesCertificateTables`).

---

## 1. Prerequisites

* PHP 8.1+ CLI (the project runs on PHP 8.2), with the same `vendor/` and `.env` as the web app.
* MySQL **5.7.8 or newer** (JSON + stored generated columns). Production uses MySQL 8.
* The DB user needs `CREATE`, `DROP`, `INDEX`, `REFERENCES`, `INSERT`, `DELETE`, `SELECT` on the tenant schema.
* The tenant must exist in master `ubk_admin_db.schools` with a `schema_name`.

The runner checks these before changing anything: selected database = confirmed schema, MySQL version,
and the presence of the ERP tables `students, student_session, staff, classes, sections, academy_years, settings`
(proof that the schema is a tenant ERP database, not the master DB).

## 2. Selecting the tenant safely

Tenants are addressed by **branch id** (`schools.id` in the master database), never by a free-typed
schema name. The runner resolves the schema through `TenantDbSwitcher::resolveSchemaNameByBranchId()` –
the same mechanism the background worker and payment webhooks use – and prints it:

```bash
php index.php certificates migrate status 22
# Target: branch 22 "TATA DAV PUBLIC SCHOOL JODA" (schema school_20260514105842)
```

Commands that change the database (`up`, `rollback`) additionally require the **resolved schema name
typed as a confirmation argument**. A mismatch aborts without touching anything:

```bash
php index.php certificates migrate up 22 school_20260425112829
# Confirmation "school_20260425112829" does not match the schema resolved for branch 22 (school_20260514105842). Nothing was changed.
```

To see every tenant and its certificate status (read only):

```bash
php index.php certificates migrate status-all
```

## 3. Back up first

Always back up the tenant schema before `up` or `rollback`:

```bash
mysqldump -h <host> -u <user> -p --single-transaction --routines --triggers school_XXXXXXXXXXXXXX > backup_school_XXXX_$(date +%F_%H%M).sql
```

## 4. Commands

Run from the project root (where `index.php` is). All commands exit with code `0` on success and `1` on failure.

| Command | What it does |
|---|---|
| `php index.php certificates migrate help` | Usage |
| `php index.php certificates migrate status <branch_id>` | Lists every version as `PENDING`, `APPLIED`, `FAILED` or `MODIFIED` (file changed after it was applied) |
| `php index.php certificates migrate up <branch_id> <schema_name>` | Applies all pending (and previously failed) versions |
| `php index.php certificates migrate up <branch_id> <schema_name> <version>` | Applies pending versions **up to and including** `<version>` (e.g. `003`) |
| `php index.php certificates migrate verify <branch_id>` | Re-checks tables, indexes and seed rows of every applied version |
| `php index.php certificates migrate rollback <branch_id> <schema_name> [<version>] [allow-data-loss]` | Controlled rollback (section 8) |
| `php index.php certificates migrate status-all` | Status of every tenant in master `schools` (read only) |
| `php index.php certificates migrate export-sql` | Prints the package as plain SQL for DBA review / the new-school provisioning template (read only) |

Example first run:

```text
$ php index.php certificates migrate up 22 school_20260514105842
Target: branch 22 "TATA DAV PUBLIC SCHOOL JODA" (schema school_20260514105842)
[INFO] Applying 001 create_certificate_types (1 statement(s))...
[INFO] Applied 001 create_certificate_types in 71 ms.
...
[INFO] Applying 010 seed_certificate_types (10 statement(s), transactional)...
[INFO] Applied 010 seed_certificate_types in 13 ms.
[INFO] Applying 011 create_certificate_assets (1 statement(s))...
[INFO] Applied 011 create_certificate_assets in 51 ms.
Done. Applied: 001, 002, 003, 004, 005, 006, 007, 008, 009, 010, 011. Already applied: none.
```

## 5. Verifying the result

```bash
php index.php certificates migrate verify 22      # every applied version: [OK] / [FAIL] ...
php index.php certificates migrate status 22      # all versions APPLIED
```

Manual SQL checks on the tenant schema:

```sql
SHOW TABLES LIKE 'certificate%';                                   -- 12 tables (11 + certificate_migrations)
SELECT version, status, batch, applied_at FROM certificate_migrations ORDER BY version;
SELECT code, name, category, entity_type, number_prefix, requires_approval
  FROM certificate_types WHERE fk_branchID = 0 ORDER BY sort_order;  -- the 10 system types
SHOW INDEX FROM certificate_issued;                                -- uk_cert_issued_number, uk_cert_issued_single, ...
```

The API also reports it: `GET /api/certificates/status` returns `"installed": true` and an empty
`missing_versions` list once the package is complete for the caller's tenant.

## 6. Logs and failures

Every run is written to `certificate_migrations.log` (see the table at the top) with time, level and schema,
and failures are also stored on the version row (`certificate_migrations.status = 'failed'`, `error_message`).

MySQL commits DDL implicitly, so a `CREATE TABLE` cannot be rolled back by a transaction. The package is
designed so that this does not matter:

* each structural version is a single re-runnable unit (`CREATE TABLE IF NOT EXISTS`);
* on the first failing version the run **stops**; earlier versions stay recorded as applied;
* fix the cause and run the **same `up` command again** – applied versions are skipped, the failed one is retried;
* the seed (010) is pure DML and runs inside a transaction (all 10 rows or none).

Other protections:

| Situation | Behaviour |
|---|---|
| A `certificate_*` table exists that this package did not create | Nothing is applied; the conflicting table is named in the error |
| Two operators migrate the same tenant at once | MySQL named lock (`GET_LOCK`) – the second run stops with "already running" |
| A migration file was edited after it was applied | `status` shows `MODIFIED`, `up` warns and does **not** re-run it |
| Wrong schema confirmation / unknown branch | Aborts before connecting to the tenant |

## 7. Re-running safely

Running `up` again is always safe: applied versions are skipped (no duplicate tables) and the seed uses
`INSERT … ON DUPLICATE KEY UPDATE code = code` on the unique key `(fk_branchID, code)`, so it never
duplicates a type and never overwrites a type the school has already used or renamed. Per-branch
changes (enable/disable a type, approval, prefix) live in `certificate_settings`, which the seed never touches.

## 8. Controlled rollback

```bash
# Roll back everything (target 000) – refused if any certificate table holds school data
php index.php certificates migrate rollback 22 school_20260514105842

# Roll back only versions newer than 009 (i.e. 011 and 010)
php index.php certificates migrate rollback 22 school_20260514105842 009

# Destroy certificate data too – only after a backup, only when you really mean it
php index.php certificates migrate rollback 22 school_20260514105842 allow-data-loss
```

* Versions are rolled back newest-first (011 → 001), which respects the foreign keys between certificate tables.
* Before anything is dropped, every affected table is counted. If **any** contains school data the rollback is
  refused and the counts are printed, unless `allow-data-loss` is given. The 10 seeded system types do not
  count as school data, so an unused tenant rolls back without the flag.
* Removing the seed rows (010) on its own is refused while templates or requests still reference them.
* After a full rollback the empty `certificate_migrations` table is removed as well.

**Cannot be undone automatically:** a rollback with `allow-data-loss` permanently deletes issued
certificates, numbering sequences, verification tokens, approvals and audit logs. They can only be
recovered from the backup taken in step 3. Issued PDFs and uploaded assets in secure storage
(`application/secure/certificates/<schema>/…`) are **not** deleted by a rollback; the run logs how many
PDFs remain so they can be archived or removed deliberately.

## 9. Production deployment workflow

1. Deploy the backend code (this folder, `application/controllers/Certificates.php`,
   `application/controllers/api/certificates/`, `application/libraries/certificates/`,
   `application/models/CertificateModel.php`, `application/config/certificates.php`, the new routes).
   Until a tenant is migrated, every certificate endpoint except `GET /api/certificates/status` answers
   `503 CERTIFICATE_MODULE_NOT_INSTALLED`; no other ERP API is affected.
2. Back up the target tenant schema (section 3).
3. `php index.php certificates migrate status <branch_id>`
4. `php index.php certificates migrate up <branch_id> <schema_name>`
5. `php index.php certificates migrate verify <branch_id>` and the SQL checks in section 5.
6. Ensure the web server can write to `application/secure/certificates/` (PDFs, template images, Dompdf font cache).
   The directory is denied to HTTP by `application/secure/.htaccess` and is git-ignored.
7. Deploy the React frontend; show the Certificates menu only when `GET /api/certificates/status`
   returns `installed: true` (and `enabled: true`).
8. Smoke test with an authorised account: create + publish a template, generate, approve, issue,
   download, and open the QR verification link.

**New schools:** add the output of `php index.php certificates migrate export-sql` to the new-school
provisioning template, or simply run `up` for the new branch after it is created. Running `up`
afterwards on a schema provisioned from the exported SQL is refused (tables exist but are not tracked);
prefer `up` per new branch so versions are recorded.

## 10. Adding a migration later

Add `012_<name>.php` returning the same array structure (`version`, `name`, `description`,
`transactional`, `creates_tables`, `up`, `verify`, `down`). Keep it additive and re-runnable, never edit an
applied file (status would show `MODIFIED`), and extend the unit tests' expected version list.
