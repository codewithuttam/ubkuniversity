-- ===========================================================
-- Exam Management module (v2 - generic exam tree).
-- Run once per tenant school_* database (and against the
-- new-school provisioning template). Not auto-applied by this
-- codebase - no CI migrations system exists here. Every statement is
-- CREATE TABLE IF NOT EXISTS, so re-running is safe.
--
-- Independent of report_card_* (the "Report Card Exam Management"
-- module) and of every legacy exam_* / assesment* table: those cap a
-- report at six fixed mark slots (exam_type_marks' fixed columns) and
-- cannot express a group of groups. Nothing here alters them.
--
-- Reused, unchanged: subjects (id/name), classes, sections,
-- academy_years, students / student_session, marksheet_template
-- (the dynamic report-card JSON, see fk_template_id below).
--
-- ONE MODEL FOR EVERY SCHOOL PATTERN
-- ----------------------------------
-- An exam is a node in a tree:
--
--   node_type = 'entry'      marks are typed in against components
--                            (UT-1, Half-Yearly, Project, Written,
--                            Internal Assessment ...)
--   node_type = 'composite'  computed from child nodes through
--                            exammgmt_exam_links, using combine_rule
--                            (Term 1, Annual, Main = Written + Assessment)
--
-- Any node can be reported on (is_reportable) and can itself be a
-- child of another composite, so:
--
--   Annual (composite, sum)
--     |- Term 1 (composite, sum)
--     |    |- UT-1 (entry)   scale_to 10
--     |    |- Half-Yearly (entry)
--     |- Term 2 (composite, sum)
--
--   Main (composite, sum)                <- "Type B" DAV pattern
--     |- Written (entry)
--     |- Internal Assessment (entry)    <- different components per subject
--
-- Both are the same tables and the same engine
-- (application/libraries/exammgmt/ExamCalculationEngine.php); the next
-- school's pattern needs configuration, not code.
--
-- Every (entry exam, subject) owns >= 1 component. A school that does
-- not use sub-marks gets one auto-created "Total" component
-- (is_default = 1), so marks always have exactly one shape and one
-- UNIQUE key - there is no NULL-component special case.
-- ===========================================================

-- ---------------------------------------------------------
-- 1. exammgmt_exams  (the tree nodes)
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_exams (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branch_id INT NOT NULL,
    session_id INT NOT NULL,
    class_id INT NOT NULL,

    name VARCHAR(150) NOT NULL,
    -- Stable machine key used by report templates to point at a node
    -- ("UT1", "HY", "TERM1"). Unique per branch+session+class.
    code VARCHAR(50) NOT NULL,

    node_type ENUM('entry', 'composite') NOT NULL DEFAULT 'entry',

    -- Composite only. sum: add scaled children. average: mean of scaled
    -- children. best_n: keep the best best_n children (by percentage,
    -- per subject) then add them - "best 2 of 3 unit tests".
    combine_rule ENUM('sum', 'average', 'best_n') NULL,
    best_n TINYINT UNSIGNED NULL,

    -- Grade shown for this node's per-subject / overall percentage.
    fk_grading_scale_id BIGINT UNSIGNED NULL,
    -- Overall pass mark as a percentage of the node's total. NULL = no
    -- pass/fail is reported.
    pass_percentage DECIMAL(5, 2) NULL,
    -- 1 = a student fails overall if any counted subject with a
    -- pass_marks / pass_percentage rule is failed.
    fail_on_subject_fail TINYINT(1) NOT NULL DEFAULT 0,
    rounding_decimals TINYINT UNSIGNED NOT NULL DEFAULT 2,

    -- Reporting: is_reportable nodes can be generated as report cards,
    -- using marksheet_template.id fk_template_id (the same dynamic
    -- JSON templates the rest of the app uses). Per node, so a school
    -- can have different templates for term and annual reports.
    is_reportable TINYINT(1) NOT NULL DEFAULT 0,
    fk_template_id INT NULL,

    exam_date_start DATE NULL,
    exam_date_end DATE NULL,

    status ENUM('draft', 'ready', 'published', 'locked') NOT NULL DEFAULT 'draft',

    created_by VARCHAR(64) NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmex_code (fk_branch_id, session_id, class_id, code),
    KEY idx_exmex_branch_session_class (fk_branch_id, session_id, class_id),

    CONSTRAINT chk_exmex_composite_rule CHECK (
        (node_type = 'entry' AND combine_rule IS NULL AND best_n IS NULL)
        OR (node_type = 'composite' AND combine_rule IS NOT NULL
            AND (combine_rule <> 'best_n' OR (best_n IS NOT NULL AND best_n > 0)))
    )
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 2. exammgmt_exam_links  (composite -> child edges)
-- ---------------------------------------------------------
-- A DAG, not a strict tree: one entry exam may feed several
-- composites. Self-links and cycles are rejected in ExamTreeService (MySQL cannot
-- express that constraint).
--
-- scale_to converts the child's per-subject result to a fixed number
-- of marks before combining: obtained' = obtained / max * scale_to,
-- max' = scale_to. NULL = use the child's own obtained/max unchanged.
-- This is how "UT out of 20 counts as 10" and weightage are expressed.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_exam_links (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_parent_id BIGINT UNSIGNED NOT NULL,
    fk_child_id BIGINT UNSIGNED NOT NULL,

    scale_to DECIMAL(7, 2) NULL,
    -- Column title override when a template auto-expands children.
    label VARCHAR(100) NULL,
    sort_order INT NOT NULL DEFAULT 0,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmel_edge (fk_parent_id, fk_child_id),
    KEY idx_exmel_child (fk_child_id),

    CONSTRAINT fk_exmel_parent FOREIGN KEY (fk_parent_id)
        REFERENCES exammgmt_exams (id) ON DELETE CASCADE,
    CONSTRAINT fk_exmel_child FOREIGN KEY (fk_child_id)
        REFERENCES exammgmt_exams (id) ON DELETE CASCADE,
    CONSTRAINT chk_exmel_scale CHECK (scale_to IS NULL OR scale_to > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 3. exammgmt_exam_subjects  (entry exams only)
-- ---------------------------------------------------------
-- Which subjects an entry exam covers. Its max marks are never stored
-- here - they are always SUM(included components), so they cannot drift.
-- Composite exams never store a subject list: they resolve it from
-- their children.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_exam_subjects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_exam_id BIGINT UNSIGNED NOT NULL,
    subject_id INT NOT NULL,

    -- Same vocabulary as subjects.subject_type: Main, skill_based,
    -- Additional (Minor/Additional), co_scholastic,
    -- extra_curricular_activities (see ExamSubjectType). A subject only
    -- leaves the overall total through include_in_total = 0.
    subject_type VARCHAR(40) NOT NULL DEFAULT 'Main',
    include_in_total TINYINT(1) NOT NULL DEFAULT 1,
    pass_marks DECIMAL(7, 2) NULL,

    sort_order INT NOT NULL DEFAULT 0,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmes_exam_subject (fk_exam_id, subject_id),

    CONSTRAINT fk_exmes_exam FOREIGN KEY (fk_exam_id)
        REFERENCES exammgmt_exams (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 4. exammgmt_exam_components  (the mark slots - unlimited, named)
-- ---------------------------------------------------------
-- One row per named sub-mark of one entry exam + subject ("Theory 80",
-- "Project 20", "P.T-2", "Reading (bonus)"). No closed vocabulary and
-- no per-exam ceiling. include_in_total = 0 is the bonus case: entered
-- and displayed, excluded from the subject total.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_exam_components (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_exam_id BIGINT UNSIGNED NOT NULL,
    subject_id INT NOT NULL,

    name VARCHAR(100) NOT NULL,
    max_marks DECIMAL(7, 2) NOT NULL,
    pass_marks DECIMAL(7, 2) NULL,
    include_in_total TINYINT(1) NOT NULL DEFAULT 1,
    -- 1 = the auto-created single "Total" component of a subject that
    -- has no sub-marks.
    is_default TINYINT(1) NOT NULL DEFAULT 0,

    sort_order INT NOT NULL DEFAULT 0,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmec_name (fk_exam_id, subject_id, name),
    KEY idx_exmec_exam_subject (fk_exam_id, subject_id),

    CONSTRAINT fk_exmec_subject FOREIGN KEY (fk_exam_id, subject_id)
        REFERENCES exammgmt_exam_subjects (fk_exam_id, subject_id) ON DELETE CASCADE,
    CONSTRAINT chk_exmec_max CHECK (max_marks > 0),
    CONSTRAINT chk_exmec_pass CHECK (pass_marks IS NULL OR pass_marks <= max_marks)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 5. exammgmt_marks
-- ---------------------------------------------------------
-- One row per (component, student). status 'absent' scores 0 but is
-- flagged on the report; 'exempt' removes the component from both the
-- obtained and the max total for that student.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_marks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_component_id BIGINT UNSIGNED NOT NULL,
    student_id INT NOT NULL,

    marks_value DECIMAL(7, 2) NULL,
    status ENUM('present', 'absent', 'exempt') NOT NULL DEFAULT 'present',

    entered_by VARCHAR(64) NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmm_component_student (fk_component_id, student_id),
    KEY idx_exmm_student (student_id),

    CONSTRAINT fk_exmm_component FOREIGN KEY (fk_component_id)
        REFERENCES exammgmt_exam_components (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 6. exammgmt_grading_scales / 7. exammgmt_grading_bands
-- ---------------------------------------------------------
-- scale_type keeps scholastic and co-scholastic grading permanently
-- separate. Every grade lookup names an explicit scale_id, so two
-- exams (or two schools) can use different scales, and a report's
-- grading legend is read from the same bands that grade the marks.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_grading_scales (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branch_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    scale_type ENUM('scholastic', 'co_scholastic') NOT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmgs_name (fk_branch_id, scale_type, name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exammgmt_grading_bands (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_scale_id BIGINT UNSIGNED NOT NULL,

    grade_label VARCHAR(10) NOT NULL,
    min_value DECIMAL(6, 2) NOT NULL,
    max_value DECIMAL(6, 2) NOT NULL,
    remark VARCHAR(255) NULL,

    sort_order INT NOT NULL DEFAULT 0,

    PRIMARY KEY (id),

    KEY idx_exmgb_scale (fk_scale_id),

    CONSTRAINT fk_exmgb_scale FOREIGN KEY (fk_scale_id)
        REFERENCES exammgmt_grading_scales (id) ON DELETE CASCADE,
    CONSTRAINT chk_exmgb_band_range CHECK (min_value <= max_value)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Now that scales exist, the exams' scale reference can be a real FK.
-- (ALTER guarded by information_schema so the file stays re-runnable.)
SET @has_fk := (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE constraint_schema = DATABASE()
      AND table_name = 'exammgmt_exams'
      AND constraint_name = 'fk_exmex_scale'
);
SET @sql := IF(@has_fk = 0,
    'ALTER TABLE exammgmt_exams ADD CONSTRAINT fk_exmex_scale FOREIGN KEY (fk_grading_scale_id) REFERENCES exammgmt_grading_scales (id)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------
-- 8. exammgmt_co_scholastic_categories
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_co_scholastic_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branch_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,

    sort_order INT NOT NULL DEFAULT 0,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmcc_name (fk_branch_id, name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 9. exammgmt_co_scholastic_areas
-- ---------------------------------------------------------
-- category_id is nullable (flat areas are fine). fk_scale_id must
-- reference a scale_type = 'co_scholastic' row - enforced in
-- CoScholasticService, not the database.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_co_scholastic_areas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branch_id INT NOT NULL,
    class_id INT NOT NULL,
    category_id BIGINT UNSIGNED NULL,

    name VARCHAR(150) NOT NULL,
    fk_scale_id BIGINT UNSIGNED NOT NULL,

    sort_order INT NOT NULL DEFAULT 0,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmca_name (fk_branch_id, class_id, name),
    KEY idx_exmca_category (category_id),
    KEY idx_exmca_scale (fk_scale_id),

    CONSTRAINT fk_exmca_category FOREIGN KEY (category_id)
        REFERENCES exammgmt_co_scholastic_categories (id) ON DELETE SET NULL,
    CONSTRAINT fk_exmca_scale FOREIGN KEY (fk_scale_id)
        REFERENCES exammgmt_grading_scales (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 10. exammgmt_co_scholastic_marks
-- ---------------------------------------------------------
-- Entered against the exam node a report is generated for (a term or
-- annual composite, or a single entry exam) - co-scholastic assessment
-- is termly, not per unit test. Either a numeric value (graded through
-- the area's scale bands) or a directly-assigned grade_label.
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_co_scholastic_marks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_exam_id BIGINT UNSIGNED NOT NULL,
    area_id BIGINT UNSIGNED NOT NULL,
    student_id INT NOT NULL,

    marks_value DECIMAL(6, 2) NULL,
    grade_label VARCHAR(10) NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmcsm_exam_area_student (fk_exam_id, area_id, student_id),
    KEY idx_exmcsm_area (area_id),

    CONSTRAINT fk_exmcsm_exam FOREIGN KEY (fk_exam_id)
        REFERENCES exammgmt_exams (id) ON DELETE CASCADE,
    CONSTRAINT fk_exmcsm_area FOREIGN KEY (area_id)
        REFERENCES exammgmt_co_scholastic_areas (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 11. exammgmt_remarks
-- ---------------------------------------------------------

CREATE TABLE IF NOT EXISTS exammgmt_remarks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_exam_id BIGINT UNSIGNED NOT NULL,
    student_id INT NOT NULL,

    remarks TEXT NULL,

    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uk_exmr_exam_student (fk_exam_id, student_id),

    CONSTRAINT fk_exmr_exam FOREIGN KEY (fk_exam_id)
        REFERENCES exammgmt_exams (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 12. Report extras: attendance and promotion
-- ---------------------------------------------------------
-- exammgmt_exams.attendance_mode, per reportable node:
--   none    attendance is not printed ({{attendance.*}} stay blank)
--   auto    counted from student_attendences between attendance_from
--           and attendance_to (NULL from = the session's start date,
--           NULL to = exam_date_end, else the session's end date)
--   manual  typed in per student on exammgmt_remarks
-- exammgmt_remarks.days_present / working_days hold the manual figures
-- (DECIMAL so a half day can be 0.5); promoted_to is the free-text
-- "Promoted to Class" entered alongside the remark.
-- Each ALTER is guarded by information_schema so the file stays
-- re-runnable.

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'exammgmt_exams' AND column_name = 'attendance_mode'
);
SET @sql := IF(@has_col = 0,
    'ALTER TABLE exammgmt_exams '
    'ADD COLUMN attendance_mode ENUM(''none'', ''auto'', ''manual'') NOT NULL DEFAULT ''none'' AFTER exam_date_end, '
    'ADD COLUMN attendance_from DATE NULL AFTER attendance_mode, '
    'ADD COLUMN attendance_to DATE NULL AFTER attendance_from',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'exammgmt_remarks' AND column_name = 'promoted_to'
);
SET @sql := IF(@has_col = 0,
    'ALTER TABLE exammgmt_remarks '
    'ADD COLUMN days_present DECIMAL(5, 1) NULL AFTER remarks, '
    'ADD COLUMN working_days DECIMAL(5, 1) NULL AFTER days_present, '
    'ADD COLUMN promoted_to VARCHAR(100) NULL AFTER working_days',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------
-- 13. Report extras: bonus components, issue date, PTM record
-- ---------------------------------------------------------
-- exammgmt_exam_components.is_bonus: the component's marks are added to
-- the subject's obtained total but its max_marks is not added to the
-- subject's maximum, and the subject total is capped at that maximum
-- (CBSE "Reading Bonus (4)" on a "Total (30)" internal assessment).
-- exammgmt_exams.report_issue_date: printed as {{exam.issueDate}};
-- editable at any status (Exams/reportSettings).
-- exammgmt_ptm_meetings / exammgmt_ptm_attendance: the "Record of
-- Parent Teachers Meeting" box - meeting dates per reportable exam and
-- a YES/NO per student.

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'exammgmt_exam_components' AND column_name = 'is_bonus'
);
SET @sql := IF(@has_col = 0,
    'ALTER TABLE exammgmt_exam_components ADD COLUMN is_bonus TINYINT(1) NOT NULL DEFAULT 0 AFTER include_in_total',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'exammgmt_exams' AND column_name = 'report_issue_date'
);
SET @sql := IF(@has_col = 0,
    'ALTER TABLE exammgmt_exams ADD COLUMN report_issue_date DATE NULL AFTER attendance_to',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS exammgmt_ptm_meetings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branch_id INT NOT NULL,
    fk_exam_id BIGINT UNSIGNED NOT NULL,

    meeting_date DATE NOT NULL,
    title VARCHAR(100) NULL,
    sort_order INT NOT NULL DEFAULT 0,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_exmptm_exam (fk_exam_id, sort_order),

    CONSTRAINT fk_exmptm_exam FOREIGN KEY (fk_exam_id)
        REFERENCES exammgmt_exams (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exammgmt_ptm_attendance (
    fk_meeting_id BIGINT UNSIGNED NOT NULL,
    student_id INT NOT NULL,

    attended TINYINT(1) NOT NULL,

    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (fk_meeting_id, student_id),

    CONSTRAINT fk_exmptma_meeting FOREIGN KEY (fk_meeting_id)
        REFERENCES exammgmt_ptm_meetings (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
