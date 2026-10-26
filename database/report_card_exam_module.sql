-- ===========================================================
-- Report Card Exam Management module.
-- Run once per tenant school_* database (and against the
-- new-school provisioning template). Not auto-applied by this
-- codebase - no CI migrations system exists here.
--
-- This module is additive only. It feeds the existing, unmodified
-- Report Card Generation engine (ReportCardGenerate,
-- ReportCardGenerationService, ReportCardDataService,
-- ReportCardTemplateResolver, ReportCardRenderer,
-- ReportCardCalculationService, ReportCardColumnSourceResolver) by
-- letting an admin define a report-card exam, its components,
-- class/subject configuration, and its template column mappings
-- through a dedicated API instead of hand-written SQL.
--
-- report_card_column_sources (defined in report_card_module.sql) is
-- reused as-is - this module's template-mapping API writes into that
-- existing table, it does not duplicate it.
--
-- Compatibility note: the generation engine reads exam_name,
-- exam_schedules and exam_type_marks directly and cannot be changed.
-- report_card_exams.fk_exam_id links each report-card exam to one
-- exam_name row (created once, at report-card-exam creation time, by
-- application/libraries/reportcard/LegacyExamRepository.php - the
-- only class in this module allowed to touch those legacy tables).
-- ===========================================================

-- ---------------------------------------------------------
-- 1. report_card_exams
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS report_card_exams (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branch_id INT NOT NULL,
    session_id INT NOT NULL,

    -- exam_name.id this report-card exam is linked to. Populated once,
    -- at creation time, by LegacyExamRepository::createLinkedExam().
    fk_exam_id INT NULL,

    exam_name VARCHAR(150) NOT NULL,
    exam_code VARCHAR(50) NOT NULL,

    -- Classification only (see application/libraries/reportcard/ReportCardExamValidationService.php
    -- for the enforced value set). Set once at creation and never changed
    -- afterwards. It does NOT drive column visibility/filtering in the
    -- frozen Report Card Generation engine - report_card_column_sources
    -- (per-column, per-exam mapping) remains the sole mechanism for that.
    exam_type ENUM('periodic_test', 'half_yearly', 'annual') NOT NULL,

    exam_date_start DATE NULL,
    exam_date_end DATE NULL,
    description TEXT NULL,

    status ENUM('draft', 'configured', 'ready', 'published', 'locked') NOT NULL DEFAULT 'draft',

    created_by VARCHAR(64) NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_branch_exam_code (fk_branch_id, exam_code),
    KEY idx_branch_session (fk_branch_id, session_id),
    KEY idx_fk_exam_id (fk_exam_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 2. report_card_exam_components
-- ---------------------------------------------------------
-- raw_field mirrors report_card_column_sources.raw_field exactly - it
-- is the closed set of six mark slots exam_type_marks actually has
-- (one row per student/subject/exam). A component IS one of those six
-- slots, so two components in the same exam can never share a
-- raw_field: that would mean two "components" silently reading/writing
-- the same underlying column.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS report_card_exam_components (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_report_card_exam_id BIGINT UNSIGNED NOT NULL,

    name VARCHAR(100) NOT NULL,
    code VARCHAR(50) NOT NULL,

    raw_field ENUM(
        'exam_marks', 'practical_marks', 'PeriodicTest',
        'Assessment', 'Enrichment', 'Portfolio'
    ) NOT NULL,

    full_marks DECIMAL(6, 2) NOT NULL,
    weightage DECIMAL(6, 2) NOT NULL DEFAULT 0,
    pass_marks DECIMAL(6, 2) NULL,

    sort_order INT NOT NULL DEFAULT 0,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exam_component_code (fk_report_card_exam_id, code),
    UNIQUE KEY uk_exam_component_rawfield (fk_report_card_exam_id, raw_field),

    CONSTRAINT fk_rcec_exam FOREIGN KEY (fk_report_card_exam_id)
        REFERENCES report_card_exams (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 3. report_card_exam_classes
-- ---------------------------------------------------------
-- fk_template_id caches the template resolved from the existing
-- assign_templete table at the time the class was attached, purely so
-- the API can show "class X currently maps to template Y" without an
-- extra join - it is re-validated (not trusted) by the readiness check,
-- since assign_templete can change independently.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS report_card_exam_classes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_report_card_exam_id BIGINT UNSIGNED NOT NULL,
    class_id INT NOT NULL,
    fk_template_id INT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exam_class (fk_report_card_exam_id, class_id),

    CONSTRAINT fk_rcecl_exam FOREIGN KEY (fk_report_card_exam_id)
        REFERENCES report_card_exams (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 4. report_card_exam_subjects
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS report_card_exam_subjects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_report_card_exam_id BIGINT UNSIGNED NOT NULL,
    class_id INT NOT NULL,
    subject_id INT NOT NULL,

    is_applicable TINYINT(1) NOT NULL DEFAULT 1,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exam_class_subject (fk_report_card_exam_id, class_id, subject_id),

    CONSTRAINT fk_rces_exam FOREIGN KEY (fk_report_card_exam_id)
        REFERENCES report_card_exams (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 5. report_card_exam_subject_components
-- ---------------------------------------------------------
-- Planning/validation data only: the frozen ReportCardCalculationService
-- applies each template column's fullMarks/weightage uniformly to every
-- subject in a table - there is no per-subject override hook in the
-- generation engine. These rows let an admin plan/record subject-wise
-- full marks & weightage and let the readiness check flag mismatches
-- against the assigned template's column definitions, but they do NOT
-- themselves change calculated report-card output.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS report_card_exam_subject_components (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_report_card_exam_id BIGINT UNSIGNED NOT NULL,
    class_id INT NOT NULL,
    subject_id INT NOT NULL,
    component_id BIGINT UNSIGNED NOT NULL,

    full_marks DECIMAL(6, 2) NOT NULL,
    weightage DECIMAL(6, 2) NOT NULL,
    pass_marks DECIMAL(6, 2) NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exam_subject_component (fk_report_card_exam_id, class_id, subject_id, component_id),

    CONSTRAINT fk_rcesc_exam FOREIGN KEY (fk_report_card_exam_id)
        REFERENCES report_card_exams (id) ON DELETE CASCADE,
    CONSTRAINT fk_rcesc_component FOREIGN KEY (component_id)
        REFERENCES report_card_exam_components (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
