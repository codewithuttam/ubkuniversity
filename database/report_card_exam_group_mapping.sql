-- ===========================================================
-- Report Card Group Mapping.
-- Run once per tenant school_* database (and against the
-- new-school provisioning template), after report_card_exam_module.sql.
--
-- Lets one report_card_exams row (the "target" exam whose report card
-- is being generated) source each master-template group
-- (periodic_test / half_yearly / annual) from one or more OTHER
-- report_card_exams rows ("source exams") instead of always from its
-- own fk_exam_id. See application/libraries/ReportCardGroupSourceResolver.php
-- and application/libraries/ReportCardDataService.php::buildTable() for
-- how this is consumed at render time, and
-- application/libraries/reportcard/ReportCardExamGroupMappingService.php
-- for how it is validated/saved.
--
-- Additive only - a report_card_exams row with no rows here renders
-- exactly as it did before this table existed (single-exam, single-group
-- behavior via report_card_column_sources, unchanged).
-- ===========================================================

CREATE TABLE IF NOT EXISTS report_card_exam_group_mapping (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    -- The exam whose report card is being generated.
    fk_report_card_exam_id BIGINT UNSIGNED NOT NULL,

    -- Which master-template group (tableConfigs.*.groups[].id) this row
    -- feeds. Not a formal FK (groups live in template JSON, not a table) -
    -- validated in code against ReportCardExamValidationService's group
    -- hierarchy for the TARGET exam's own exam_type.
    group_id VARCHAR(30) NOT NULL,

    -- The report_card_exams row supplying the marks for this group slot.
    -- References report_card_exams.id (not legacy exam_name.id) - every
    -- other table in this module is scoped that way, and it's the id an
    -- admin picks from a "created exams" list.
    fk_source_exam_id BIGINT UNSIGNED NOT NULL,

    -- This source exam's own maximum, for the existing
    -- (raw / full_marks) * weightage ratio ReportCardCalculationService
    -- already applies to every "marks"-type column - mirrors
    -- report_card_exam_components.full_marks/weightage, not derived from
    -- the source exam's own component config (that stays private to the
    -- source exam).
    full_marks DECIMAL(6, 2) NOT NULL,
    weightage DECIMAL(6, 2) NOT NULL DEFAULT 0,

    sort_order INT NOT NULL DEFAULT 0,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exam_group_source (fk_report_card_exam_id, group_id, fk_source_exam_id),
    KEY idx_source_exam (fk_source_exam_id),

    CONSTRAINT fk_rcegm_exam FOREIGN KEY (fk_report_card_exam_id)
        REFERENCES report_card_exams (id) ON DELETE CASCADE,

    -- Intentionally NO CASCADE: deleting an exam that is in use as a
    -- source for another exam's report card must be blocked with a
    -- friendly error (ReportCardExamService::delete()), not silently
    -- corrupt that other exam's mapping.
    CONSTRAINT fk_rcegm_source_exam FOREIGN KEY (fk_source_exam_id)
        REFERENCES report_card_exams (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
