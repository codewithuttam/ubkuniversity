-- ---------------------------------------------------------
-- Academic terms (semesters) inside an academic session
-- Version: 2026_11_20_001
--
-- Colleges run two (or more) semesters per academic year. A term is a
-- named date range inside one session (academy_years row). Promotion stays
-- yearly; terms only split the year for reports.
--
-- Used by:
--   api/academic_terms (CRUD, admin)
--   api/subject_attendance/* reports and the student app (term_id filter,
--   semester-wise percentages)
--
-- Run once per tenant database (and on `rawdatabase`), after a backup:
--   mysql -u<user> -p <tenant_schema> < database/academic_terms_migration.sql
-- Re-runnable. Until it is run, api/academic_terms and the term_id filter
-- answer 503; everything else works.
--
-- Rollback:
--   DROP TABLE IF EXISTS academic_terms;
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS academic_terms (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    session_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,

    created_by INT NULL DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (id),
    UNIQUE KEY uq_at_name (fk_branchID, session_id, name),
    KEY idx_at_session (fk_branchID, session_id, start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
