-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-06 (docs/university/E2_U2_Curriculum_Database_Design.html, E2-Q1..Q5).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261205_004.
-- =====================================================================================================
-- @name: University programmes, class mapping, regulations and grade scales
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.1
-- @description: Module U2 part 1. uni_programmes is the programme master (B.Sc. Physics, MBA, PhD ...) owned by an org unit (department / school). uni_structure_map links programme + semester number to an existing classes row, so every existing screen (attendance, timetable, fees, exams) keeps working on classes/sections (E2-Q2); existing tables are not altered. uni_regulations holds the academic rules of a batch range (credits, attendance, passing, CGPA) as typed columns, and uni_regulation_grades its grade scale (E2-Q3). Regulations go through the M4 approval engine and are frozen once approved (E2-Q4). Real foreign keys everywhere (E1-Q3): uni_org_units, classes and academy_years RESTRICT, so no programme or regulation can point at a missing row and no linked class or academic year can be deleted (AcademyModel::deleteclass checks first). Percentages are DECIMAL(5,2), grade points DECIMAL(4,2), credits DECIMAL(5,1). New tables only.
-- @prerequisites: [{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"classes"},{"type":"table_exists","table":"academy_years"}]
-- @verify: [{"type":"table_exists","table":"uni_programmes"},{"type":"table_exists","table":"uni_structure_map"},{"type":"table_exists","table":"uni_regulations"},{"type":"table_exists","table":"uni_regulation_grades"},{"type":"index_exists","table":"uni_structure_map","index":"uk_usm_class"},{"type":"index_exists","table":"uni_programmes","index":"uk_uprg_branch_code"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_programmes"},{"type":"table_not_exists","table":"uni_structure_map"},{"type":"table_not_exists","table":"uni_regulations"},{"type":"table_not_exists","table":"uni_regulation_grades"}]
-- @recovery: All CREATEs use IF NOT EXISTS, so a failed job can be retried with mode full. errno 150 means classes or academy_years in that tenant is not InnoDB / INT id (all 32 schemas checked on 2026-12-06: InnoDB INT). Rollback must run after 20261206_006 is rolled back; it drops only programme and regulation data, never classes or academy_years.
-- @up
CREATE TABLE IF NOT EXISTS `uni_programmes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL COMMENT 'e.g. BSC-PHY',
    `name` VARCHAR(200) NOT NULL COMMENT 'e.g. Bachelor of Science (Physics)',
    `name_hi` VARCHAR(200) NULL DEFAULT NULL,
    `short_name` VARCHAR(60) NULL DEFAULT NULL COMMENT 'e.g. B.Sc. Physics',
    `degree_name` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Printed on the degree, e.g. Bachelor of Science',
    `level` ENUM('certificate','diploma','ug','pg','pg_diploma','integrated','mphil','phd') NOT NULL,
    `discipline` VARCHAR(100) NULL DEFAULT NULL COMMENT 'AISHE discipline group',
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Owning department / school (uni_org_units, RESTRICT)',
    `duration_semesters` TINYINT UNSIGNED NOT NULL COMMENT 'Normal duration, e.g. 8 for a 4-year UG',
    `max_duration_semesters` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'N + 2 years rule; NULL = regulation decides',
    `mode` ENUM('regular','part_time','distance','online') NOT NULL DEFAULT 'regular',
    `intake` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Sanctioned seats per batch',
    `approving_body` VARCHAR(30) NULL DEFAULT NULL COMMENT 'UGC, AICTE, NCTE, PCI, BCI, NMC, INC, COA ...',
    `approval_ref` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Letter / order number of the approving body',
    `is_nep` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = NEP 2020 structure (multiple entry / exit, majors / minors)',
    `status` ENUM('draft','active','closed') NOT NULL DEFAULT 'draft' COMMENT 'closed = no new admissions; existing students continue',
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uprg_branch_code` (`fk_branchID`, `code`),
    KEY `idx_uprg_org_unit` (`org_unit_id`, `status`),
    KEY `idx_uprg_level` (`fk_branchID`, `level`, `status`),
    CONSTRAINT `fk_uprg_org_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Programme master (U2).';

CREATE TABLE IF NOT EXISTS `uni_structure_map` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `programme_id` INT UNSIGNED NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL COMMENT '1 .. duration_semesters',
    `class_id` INT NOT NULL COMMENT 'Existing classes.id used for this programme + semester every year (RESTRICT)',
    `created_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_usm_programme_semester` (`programme_id`, `semester_no`),
    UNIQUE KEY `uk_usm_class` (`class_id`),
    CONSTRAINT `fk_usm_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_usm_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Programme + semester -> existing class (U2). Divisions stay in sections / class_sections.';

CREATE TABLE IF NOT EXISTS `uni_regulations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL COMMENT 'e.g. CBCS-2024',
    `version` SMALLINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'An amended regulation is a new version; approved versions are frozen',
    `name` VARCHAR(200) NOT NULL,
    `from_academy_year_id` INT NOT NULL COMMENT 'First admission batch it applies to (academy_years, RESTRICT)',
    `to_academy_year_id` INT NULL DEFAULT NULL COMMENT 'Last admission batch; NULL = until replaced',
    `credit_system` ENUM('cbcs','nep','annual','other') NOT NULL DEFAULT 'cbcs',
    `grading_method` ENUM('absolute','relative') NOT NULL DEFAULT 'absolute',
    `max_grade_point` DECIMAL(4,2) NOT NULL DEFAULT 10.00,
    `min_attendance_pct` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
    `condonation_attendance_pct` DECIMAL(5,2) NULL DEFAULT NULL COMMENT 'Lowest attendance that may be condoned, e.g. 65.00',
    `internal_weight_pct` DECIMAL(5,2) NOT NULL DEFAULT 30.00 COMMENT 'Share of internal assessment in the course total',
    `min_internal_pass_pct` DECIMAL(5,2) NULL DEFAULT NULL,
    `min_external_pass_pct` DECIMAL(5,2) NULL DEFAULT NULL,
    `min_course_pass_pct` DECIMAL(5,2) NOT NULL DEFAULT 40.00,
    `min_sgpa_promotion` DECIMAL(4,2) NULL DEFAULT NULL COMMENT 'NULL = no SGPA condition for promotion',
    `max_backlogs_for_promotion` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = no limit (ATKT / carry-over)',
    `cgpa_percent_factor` DECIMAL(4,2) NULL DEFAULT NULL COMMENT 'Percentage = CGPA x factor (e.g. 9.50); NULL = not printed',
    `grace_marks_max` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `notes` TEXT NULL DEFAULT NULL COMMENT 'Rules that are not (yet) machine-checked',
    `status` ENUM('draft','in_approval','approved','archived') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest approval run (M4)',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ureg_code_version` (`fk_branchID`, `code`, `version`),
    KEY `idx_ureg_status` (`fk_branchID`, `status`),
    KEY `idx_ureg_from_year` (`from_academy_year_id`),
    KEY `idx_ureg_to_year` (`to_academy_year_id`),
    KEY `idx_ureg_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_ureg_from_year` FOREIGN KEY (`from_academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ureg_to_year` FOREIGN KEY (`to_academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ureg_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ureg_pct` CHECK (`min_attendance_pct` BETWEEN 0 AND 100 AND `internal_weight_pct` BETWEEN 0 AND 100 AND `min_course_pass_pct` BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Academic regulations per admission-batch range (U2). Shared by many programmes through schemes.';

CREATE TABLE IF NOT EXISTS `uni_regulation_grades` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `regulation_id` INT UNSIGNED NOT NULL,
    `grade` VARCHAR(5) NOT NULL COMMENT 'O, A+, A, B+, B, C, P, F, Ab ...',
    `grade_point` DECIMAL(4,2) NOT NULL,
    `min_pct` DECIMAL(5,2) NOT NULL COMMENT 'Inclusive lower bound of the course percentage (absolute grading)',
    `max_pct` DECIMAL(5,2) NOT NULL COMMENT 'Inclusive upper bound',
    `description` VARCHAR(60) NULL DEFAULT NULL COMMENT 'Outstanding, Excellent ...',
    `is_pass` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_urg_regulation_grade` (`regulation_id`, `grade`),
    CONSTRAINT `fk_urg_regulation` FOREIGN KEY (`regulation_id`) REFERENCES `uni_regulations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_urg_band` CHECK (`min_pct` <= `max_pct` AND `min_pct` >= 0 AND `max_pct` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Grade scale of a regulation (U2). Overlap / gap checks are done by the service.';
-- @down
DROP TABLE IF EXISTS `uni_regulation_grades`;
DROP TABLE IF EXISTS `uni_regulations`;
DROP TABLE IF EXISTS `uni_structure_map`;
DROP TABLE IF EXISTS `uni_programmes`;
