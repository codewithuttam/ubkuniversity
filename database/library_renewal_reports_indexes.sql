-- Indexes to support the Library Renewal Reports module
-- (application/models/LibraryRenewalReportModel.php).
--
-- These are reasoned suggestions tied to the specific WHERE/JOIN/GROUP BY
-- columns that module's queries use - they have NOT been benchmarked with
-- EXPLAIN against production-sized data. Review with EXPLAIN before
-- applying to production.
--
-- Written defensively (checked against information_schema before each
-- change, same convention as libary_fine_fine_tracking_migration.sql) so
-- it is safe to run regardless of which of these indexes already exist.
-- Only book_issues, libary_fine, and library_book_renewals are covered -
-- students/student_session are shared infrastructure used by many other
-- modules and are intentionally left out of a reports-feature migration.

DELIMITER $$

DROP PROCEDURE IF EXISTS _library_renewal_reports_indexes $$
CREATE PROCEDURE _library_renewal_reports_indexes()
BEGIN
    -- book_issues (fk_branchID, is_returned)
    -- Base WHERE of every Block B "active issue" report.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'book_issues'
          AND INDEX_NAME = 'idx_branch_returned'
    ) THEN
        ALTER TABLE `book_issues`
            ADD INDEX `idx_branch_returned` (`fk_branchID`, `is_returned`);
    END IF;

    -- book_issues (fk_branchID, is_returned, return_date)
    -- Upcoming Due / Overdue Renewal predicates and the default sort column.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'book_issues'
          AND INDEX_NAME = 'idx_branch_returned_due'
    ) THEN
        ALTER TABLE `book_issues`
            ADD INDEX `idx_branch_returned_due` (`fk_branchID`, `is_returned`, `return_date`);
    END IF;

    -- book_issues (fk_branchID, renewal_count)
    -- Renewal Limit Report / dashboard's "at renewal limit" count.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'book_issues'
          AND INDEX_NAME = 'idx_branch_renewal_count'
    ) THEN
        ALTER TABLE `book_issues`
            ADD INDEX `idx_branch_renewal_count` (`fk_branchID`, `renewal_count`);
    END IF;

    -- book_issues (member_id)
    -- Join target from the student-chain join used by every report.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'book_issues'
          AND INDEX_NAME = 'idx_member_id'
    ) THEN
        ALTER TABLE `book_issues`
            ADD INDEX `idx_member_id` (`member_id`);
    END IF;

    -- library_book_renewals (renewed_by)
    -- Staff-wise Renewal Report GROUP BY / WHERE - not covered by the
    -- indexes the original renewal migration added.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'library_book_renewals'
          AND INDEX_NAME = 'idx_renewed_by'
    ) THEN
        ALTER TABLE `library_book_renewals`
            ADD INDEX `idx_renewed_by` (`renewed_by`);
    END IF;

    -- library_book_renewals (status)
    -- `status = 'renewed'` filters used throughout Block A/C/D.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'library_book_renewals'
          AND INDEX_NAME = 'idx_status'
    ) THEN
        ALTER TABLE `library_book_renewals`
            ADD INDEX `idx_status` (`status`);
    END IF;

    -- libary_fine (fk_bookIssed_id, payment_status)
    -- Batch unpaid-fine lookup (getUnpaidFineBookIssueIds) and the
    -- existing LibraryRenewalModel::hasUnpaidFine().
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libary_fine'
          AND INDEX_NAME = 'idx_issue_status'
    ) THEN
        ALTER TABLE `libary_fine`
            ADD INDEX `idx_issue_status` (`fk_bookIssed_id`, `payment_status`);
    END IF;

    -- libary_fine (fk_branch_id, payment_status)
    -- Dashboard's unpaid-fine count.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'libary_fine'
          AND INDEX_NAME = 'idx_branch_status'
    ) THEN
        ALTER TABLE `libary_fine`
            ADD INDEX `idx_branch_status` (`fk_branch_id`, `payment_status`);
    END IF;
END $$

DELIMITER ;

CALL _library_renewal_reports_indexes();
DROP PROCEDURE IF EXISTS _library_renewal_reports_indexes;
