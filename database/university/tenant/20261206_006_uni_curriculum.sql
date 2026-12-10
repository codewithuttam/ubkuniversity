-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-06 (docs/university/E2_U2_Curriculum_Database_Design.html, E2-Q1..Q5).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261206_005.
-- =====================================================================================================
-- @name: University course catalogue and programme schemes (CBCS / NEP)
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.1
-- @description: Module U2 part 2. uni_courses is the course catalogue (code, L-T-P, credits, CBCS / NEP course type, internal / external maximum marks); each course is linked to one existing subjects row so attendance, timetable and marks screens keep working (E2-Q1). uni_course_prerequisites lists what must be passed (or taken together) first. A scheme is the semester-wise structure of one programme under one regulation for a range of admission batches: uni_scheme_semesters (credit limits), uni_scheme_slots (a fixed course, or a choice from an elective basket, optionally on a NEP track: honours, research, minor), uni_elective_baskets + uni_elective_basket_courses (choose N, optional seat cap per course) and uni_scheme_exit_awards (NEP multiple exit: certificate after year 1, diploma after year 2 ...). Schemes go through the M4 approval engine and are frozen once approved (E2-Q4). Real foreign keys everywhere (E1-Q3): subjects, uni_org_units, uni_programmes, uni_regulations and academy_years RESTRICT; a scheme's own rows CASCADE with it, except that a slot keeps its basket (RESTRICT, because MySQL forbids the course-or-basket CHECK on a cascading column), so the service deletes a draft scheme's semesters (and with them the slots) before the scheme itself; only draft schemes can be deleted. Credits are DECIMAL(4,1) so half credits work (E2-Q5). New tables only.
-- @prerequisites: [{"type":"table_exists","table":"uni_programmes"},{"type":"table_exists","table":"uni_regulations"},{"type":"table_exists","table":"subjects"},{"type":"table_exists","table":"academy_years"}]
-- @verify: [{"type":"table_exists","table":"uni_courses"},{"type":"table_exists","table":"uni_course_prerequisites"},{"type":"table_exists","table":"uni_schemes"},{"type":"table_exists","table":"uni_scheme_semesters"},{"type":"table_exists","table":"uni_elective_baskets"},{"type":"table_exists","table":"uni_elective_basket_courses"},{"type":"table_exists","table":"uni_scheme_slots"},{"type":"table_exists","table":"uni_scheme_exit_awards"},{"type":"index_exists","table":"uni_courses","index":"uk_ucrs_subject"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_courses"},{"type":"table_not_exists","table":"uni_schemes"},{"type":"table_not_exists","table":"uni_scheme_slots"}]
-- @recovery: All CREATEs use IF NOT EXISTS, so a failed job can be retried with mode full. errno 150 means subjects or academy_years in that tenant is not InnoDB / INT id (all 32 schemas checked on 2026-12-06: InnoDB INT). Rollback drops courses and schemes only; subjects and every other legacy table are unaffected. Roll back 006 before 005.
-- @up
CREATE TABLE IF NOT EXISTS `uni_courses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL COMMENT 'e.g. PHY-101',
    `title` VARCHAR(200) NOT NULL,
    `title_hi` VARCHAR(200) NULL DEFAULT NULL,
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Offering department (uni_org_units, RESTRICT)',
    `subject_id` INT NULL DEFAULT NULL COMMENT 'Existing subjects.id used by attendance / timetable / marks (RESTRICT, one course per subject)',
    `course_type` ENUM('core','dse','ge','mdc','aec','sec','vac','minor','project','internship','seminar','audit') NOT NULL,
    `lecture_hours` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'L per week',
    `tutorial_hours` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'T per week',
    `practical_hours` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'P per week',
    `credits` DECIMAL(4,1) NOT NULL,
    `assessment` ENUM('theory','practical','theory_practical','project','viva','none') NOT NULL DEFAULT 'theory',
    `max_internal` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `max_external` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `is_credit_bearing` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = audit / non-credit (not in SGPA)',
    `syllabus_url` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ucrs_branch_code` (`fk_branchID`, `code`),
    UNIQUE KEY `uk_ucrs_subject` (`subject_id`),
    KEY `idx_ucrs_org_unit` (`org_unit_id`, `status`),
    KEY `idx_ucrs_type` (`fk_branchID`, `course_type`, `status`),
    CONSTRAINT `fk_ucrs_org_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ucrs_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_ucrs_credits` CHECK (`credits` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Course catalogue (U2).';

CREATE TABLE IF NOT EXISTS `uni_course_prerequisites` (
    `course_id` INT UNSIGNED NOT NULL,
    `prerequisite_course_id` INT UNSIGNED NOT NULL,
    `kind` ENUM('pass','corequisite') NOT NULL DEFAULT 'pass' COMMENT 'pass = must be passed earlier; corequisite = taken in the same term',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`course_id`, `prerequisite_course_id`),
    KEY `idx_ucp_prerequisite` (`prerequisite_course_id`),
    CONSTRAINT `fk_ucp_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ucp_prerequisite` FOREIGN KEY (`prerequisite_course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Course prerequisites (U2). Self-links and cycles are refused by the service.';

CREATE TABLE IF NOT EXISTS `uni_schemes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `programme_id` INT UNSIGNED NOT NULL,
    `regulation_id` INT UNSIGNED NOT NULL,
    `code` VARCHAR(40) NOT NULL COMMENT 'e.g. BSC-PHY-NEP-2024',
    `name` VARCHAR(200) NOT NULL,
    `specialization` VARCHAR(150) NULL DEFAULT NULL COMMENT 'Major / specialisation, e.g. Physics with Electronics',
    `from_academy_year_id` INT NOT NULL COMMENT 'First admission batch on this scheme',
    `to_academy_year_id` INT NULL DEFAULT NULL COMMENT 'Last admission batch; NULL = until replaced',
    `min_credits_award` DECIMAL(5,1) NULL DEFAULT NULL COMMENT 'Credits needed for the final award',
    `status` ENUM('draft','in_approval','approved','archived') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest approval run (M4)',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_usch_branch_code` (`fk_branchID`, `code`),
    KEY `idx_usch_programme` (`programme_id`, `status`, `from_academy_year_id`),
    KEY `idx_usch_regulation` (`regulation_id`),
    KEY `idx_usch_from_year` (`from_academy_year_id`),
    KEY `idx_usch_to_year` (`to_academy_year_id`),
    KEY `idx_usch_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_usch_programme` FOREIGN KEY (`programme_id`) REFERENCES `uni_programmes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usch_regulation` FOREIGN KEY (`regulation_id`) REFERENCES `uni_regulations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usch_from_year` FOREIGN KEY (`from_academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usch_to_year` FOREIGN KEY (`to_academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_usch_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Programme scheme: semester-wise structure of one programme under one regulation (U2).';

CREATE TABLE IF NOT EXISTS `uni_scheme_semesters` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scheme_id` INT UNSIGNED NOT NULL,
    `semester_no` TINYINT UNSIGNED NOT NULL,
    `min_credits` DECIMAL(4,1) NULL DEFAULT NULL COMMENT 'Minimum credits a student must register for',
    `max_credits` DECIMAL(4,1) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ussem_scheme_semester` (`scheme_id`, `semester_no`),
    CONSTRAINT `fk_ussem_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_schemes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_ussem_credits` CHECK (`min_credits` IS NULL OR `max_credits` IS NULL OR `min_credits` <= `max_credits`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Semesters of a scheme with credit limits (U2).';

CREATE TABLE IF NOT EXISTS `uni_elective_baskets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scheme_id` INT UNSIGNED NOT NULL,
    `code` VARCHAR(30) NOT NULL COMMENT 'e.g. DSE-1',
    `name` VARCHAR(150) NOT NULL,
    `choose_count` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'How many courses a student picks',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ueb_scheme_code` (`scheme_id`, `code`),
    CONSTRAINT `fk_ueb_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_schemes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Elective baskets of a scheme (U2).';

CREATE TABLE IF NOT EXISTS `uni_elective_basket_courses` (
    `basket_id` INT UNSIGNED NOT NULL,
    `course_id` INT UNSIGNED NOT NULL,
    `capacity` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Seat cap for course registration (U3); NULL = no cap',
    PRIMARY KEY (`basket_id`, `course_id`),
    KEY `idx_uebc_course` (`course_id`),
    CONSTRAINT `fk_uebc_basket` FOREIGN KEY (`basket_id`) REFERENCES `uni_elective_baskets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uebc_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Courses offered in an elective basket (U2).';

CREATE TABLE IF NOT EXISTS `uni_scheme_slots` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scheme_semester_id` INT UNSIGNED NOT NULL,
    `slot_no` TINYINT UNSIGNED NOT NULL COMMENT 'Display order inside the semester',
    `course_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Fixed course; or NULL when basket_id is set',
    `basket_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Student chooses from this basket',
    `track` ENUM('common','honours','research','minor','major') NOT NULL DEFAULT 'common' COMMENT 'NEP track the slot belongs to',
    `is_mandatory` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uss_semester_slot` (`scheme_semester_id`, `slot_no`),
    KEY `idx_uss_course` (`course_id`),
    KEY `idx_uss_basket` (`basket_id`),
    CONSTRAINT `fk_uss_semester` FOREIGN KEY (`scheme_semester_id`) REFERENCES `uni_scheme_semesters` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uss_course` FOREIGN KEY (`course_id`) REFERENCES `uni_courses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uss_basket` FOREIGN KEY (`basket_id`) REFERENCES `uni_elective_baskets` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uss_course_or_basket` CHECK ((`course_id` IS NULL) <> (`basket_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Course slots of a scheme semester: one fixed course or one elective basket (U2).';

CREATE TABLE IF NOT EXISTS `uni_scheme_exit_awards` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scheme_id` INT UNSIGNED NOT NULL,
    `after_semester_no` TINYINT UNSIGNED NOT NULL COMMENT 'Exit allowed after completing this semester',
    `award_level` ENUM('certificate','diploma','degree','honours','honours_research') NOT NULL,
    `award_name` VARCHAR(150) NOT NULL COMMENT 'e.g. UG Certificate in Physical Sciences',
    `min_credits` DECIMAL(5,1) NOT NULL,
    `extra_requirement` VARCHAR(255) NULL DEFAULT NULL COMMENT 'e.g. 4-credit summer vocational course',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_usea_scheme_level` (`scheme_id`, `award_level`),
    CONSTRAINT `fk_usea_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_schemes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='NEP multiple entry / exit awards of a scheme (U2).';
-- @down
DROP TABLE IF EXISTS `uni_scheme_exit_awards`;
DROP TABLE IF EXISTS `uni_scheme_slots`;
DROP TABLE IF EXISTS `uni_elective_basket_courses`;
DROP TABLE IF EXISTS `uni_elective_baskets`;
DROP TABLE IF EXISTS `uni_scheme_semesters`;
DROP TABLE IF EXISTS `uni_schemes`;
DROP TABLE IF EXISTS `uni_course_prerequisites`;
DROP TABLE IF EXISTS `uni_courses`;
