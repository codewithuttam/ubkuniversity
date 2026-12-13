-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Student panel services (docs/api/student-panel-services.md), built 2026-12-12 from the panel's required-apis.md.
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager, after 20261212_030.
-- Needs only the base ERP tables (students, staff); it does not depend on any uni_* migration.
-- =====================================================================================================
-- @name: Student panel services: student requests (certificates, feedback, grievance, scholarship, hostel leave), events and registrations, scholarship openings, mess menu, admit card holds
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.26
-- @description: Tables behind the student app endpoints StudentRequest, Events, Scholarship, Canteen and StudentExam/getAdmitCard. student_request_types + student_request_categories (system rows on fk_branchID 0, branch rows override), student_requests (one row per student request; certificate requests link to certificate_requests, hostel leave links to hostel_leaves; a generated open_key stops two open requests for the same certificate or scholarship), student_events + student_event_registrations (one row per event and student), scholarship_openings (scholarships students may apply for), hostel_mess_menus (weekly menu by weekday, per mess or for all), admitcard_holds (admit cards held back by staff). No existing table is altered. Links to certificate_requests, hostel_leaves and hostel_mess are indexed but have no FK because those modules are optional per school.
-- @prerequisites: [{"type":"table_exists","table":"students"},{"type":"table_exists","table":"staff"}]
-- @verify: [{"type":"table_exists","table":"student_request_types"},{"type":"table_exists","table":"student_request_categories"},{"type":"table_exists","table":"student_requests"},{"type":"table_exists","table":"student_events"},{"type":"table_exists","table":"student_event_registrations"},{"type":"table_exists","table":"scholarship_openings"},{"type":"table_exists","table":"hostel_mess_menus"},{"type":"table_exists","table":"admitcard_holds"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"student_request_types"},{"type":"table_not_exists","table":"student_request_categories"},{"type":"table_not_exists","table":"student_requests"},{"type":"table_not_exists","table":"student_events"},{"type":"table_not_exists","table":"student_event_registrations"},{"type":"table_not_exists","table":"scholarship_openings"},{"type":"table_not_exists","table":"hostel_mess_menus"},{"type":"table_not_exists","table":"admitcard_holds"}]
-- @recovery: Safe to retry in full: CREATE TABLE IF NOT EXISTS and INSERT IGNORE of the system rows only. errno 150 means students.id or staff.id is not INT InnoDB. Rollback drops the eight tables and every student request, registration and menu in them; uploaded attachments under secure/student_requests/ stay on disk.
-- @up
CREATE TABLE IF NOT EXISTS `student_request_types` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL DEFAULT 0 COMMENT '0 = system default for every branch',
    `type` ENUM('bonafide','transfer','character','feedback','grievance','scholarship','hostel_leave') NOT NULL,
    `enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `note` VARCHAR(300) DEFAULT NULL,
    `updated_by` INT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_srty_branch_type` (`fk_branchID`, `type`),
    CONSTRAINT `chk_srty_fee` CHECK (`fee` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `student_request_types` (`fk_branchID`, `type`, `enabled`, `fee`, `note`) VALUES
    (0, 'bonafide', 1, 0.00, NULL),
    (0, 'transfer', 1, 0.00, NULL),
    (0, 'character', 1, 0.00, NULL),
    (0, 'feedback', 1, 0.00, NULL),
    (0, 'grievance', 1, 0.00, NULL),
    (0, 'scholarship', 1, 0.00, NULL),
    (0, 'hostel_leave', 1, 0.00, NULL);

CREATE TABLE IF NOT EXISTS `student_request_categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL DEFAULT 0 COMMENT '0 = system default, shown until the branch adds its own for that type',
    `type` ENUM('bonafide','transfer','character','feedback') NOT NULL COMMENT 'grievance uses complaint_type, hostel_leave uses hostel_leave_types',
    `name` VARCHAR(150) NOT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_srca_branch_type_name` (`fk_branchID`, `type`, `name`),
    KEY `idx_srca_type` (`type`, `status`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `student_request_categories` (`fk_branchID`, `type`, `name`, `sort_order`) VALUES
    (0, 'bonafide', 'Bank account', 10),
    (0, 'bonafide', 'Passport', 20),
    (0, 'bonafide', 'Scholarship', 30),
    (0, 'bonafide', 'Travel concession', 40),
    (0, 'bonafide', 'Other', 90),
    (0, 'transfer', 'Moving to another institution', 10),
    (0, 'transfer', 'Family relocation', 20),
    (0, 'transfer', 'Course completed', 30),
    (0, 'transfer', 'Other', 90),
    (0, 'character', 'Higher studies', 10),
    (0, 'character', 'Job application', 20),
    (0, 'character', 'Other', 90),
    (0, 'feedback', 'Teaching', 10),
    (0, 'feedback', 'Facilities', 20),
    (0, 'feedback', 'Transport', 30),
    (0, 'feedback', 'Canteen / mess', 40),
    (0, 'feedback', 'Other', 90);

CREATE TABLE IF NOT EXISTS `student_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `request_no` VARCHAR(30) DEFAULT NULL COMMENT 'REQ-<year>-<id>, set right after insert',
    `student_id` INT NOT NULL,
    `session_id` INT NOT NULL,
    `type` ENUM('bonafide','transfer','character','feedback','grievance','scholarship','hostel_leave') NOT NULL,
    `category_id` INT DEFAULT NULL COMMENT 'student_request_categories, complaint_type or hostel_leave_types, by type',
    `category_name` VARCHAR(150) DEFAULT NULL COMMENT 'Name at the time of the request',
    `message` VARCHAR(1000) NOT NULL COMMENT 'Plain text from the student; escape when shown',
    `files` JSON DEFAULT NULL COMMENT 'Stored names under secure/student_requests/',
    `rating` TINYINT UNSIGNED DEFAULT NULL,
    `ref_id` INT DEFAULT NULL COMMENT 'scholarship: scholarship_openings.id',
    `from_date` DATE DEFAULT NULL,
    `to_date` DATE DEFAULT NULL,
    `status` ENUM('pending','in_review','approved','issued','resolved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    `reply` VARCHAR(1000) DEFAULT NULL COMMENT 'Shown to the student',
    `internal_note` VARCHAR(1000) DEFAULT NULL COMMENT 'Staff only, never sent to the student',
    `assigned_to` INT DEFAULT NULL COMMENT 'staff.id; staff only',
    `certificate_request_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'certificate_requests.id once staff generate the certificate',
    `hostel_leave_id` INT UNSIGNED DEFAULT NULL COMMENT 'hostel_leaves.id created on submit',
    `amount` DECIMAL(12,2) DEFAULT NULL COMMENT 'scholarship: amount granted',
    `credited_on` DATE DEFAULT NULL COMMENT 'scholarship: date the money was paid',
    `decided_by` INT DEFAULT NULL,
    `decided_by_type` VARCHAR(10) DEFAULT NULL,
    `decided_at` DATETIME DEFAULT NULL,
    `open_key` VARCHAR(80) GENERATED ALWAYS AS (
        CASE
            WHEN `type` IN ('bonafide','transfer','character') AND `status` IN ('pending','in_review','approved')
                THEN CONCAT(`fk_branchID`, ':', `student_id`, ':', `type`)
            WHEN `type` = 'scholarship' AND `status` IN ('pending','in_review')
                THEN CONCAT(`fk_branchID`, ':', `student_id`, ':scholarship:', IFNULL(`ref_id`, 0))
            ELSE NULL
        END) STORED,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_sreq_request_no` (`fk_branchID`, `request_no`),
    UNIQUE KEY `uk_sreq_open` (`open_key`),
    KEY `idx_sreq_student` (`student_id`, `type`, `created_at`),
    KEY `idx_sreq_branch_status` (`fk_branchID`, `status`, `type`, `created_at`),
    KEY `idx_sreq_cert` (`certificate_request_id`),
    KEY `idx_sreq_leave` (`hostel_leave_id`),
    KEY `idx_sreq_ref` (`ref_id`),
    CONSTRAINT `fk_sreq_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_sreq_rating` CHECK (`rating` IS NULL OR `rating` BETWEEN 1 AND 5),
    CONSTRAINT `chk_sreq_dates` CHECK (`from_date` IS NULL OR `to_date` IS NULL OR `to_date` >= `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `category` VARCHAR(60) DEFAULT NULL,
    `description` TEXT,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `start_time` TIME DEFAULT NULL,
    `end_time` TIME DEFAULT NULL,
    `venue` VARCHAR(200) DEFAULT NULL,
    `image` VARCHAR(255) DEFAULT NULL COMMENT 'Image-server file name',
    `class_ids` JSON DEFAULT NULL COMMENT 'NULL = whole institution; else list of classes.id',
    `registration_open` TINYINT(1) NOT NULL DEFAULT 0,
    `last_date` DATE DEFAULT NULL COMMENT 'Last day to register; NULL = until the event starts',
    `max_seats` INT UNSIGNED DEFAULT NULL COMMENT 'NULL = no limit',
    `status` ENUM('draft','published','cancelled') NOT NULL DEFAULT 'published',
    `created_by` INT DEFAULT NULL,
    `created_by_type` VARCHAR(10) DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sevt_branch_dates` (`fk_branchID`, `status`, `end_date`, `start_date`),
    CONSTRAINT `chk_sevt_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_event_registrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `event_id` INT UNSIGNED NOT NULL,
    `student_id` INT NOT NULL,
    `status` ENUM('joined','left') NOT NULL DEFAULT 'joined',
    `joined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `left_at` DATETIME DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_sevr_event_student` (`event_id`, `student_id`),
    KEY `idx_sevr_student` (`student_id`),
    KEY `idx_sevr_event_status` (`event_id`, `status`),
    CONSTRAINT `fk_sevr_event` FOREIGN KEY (`event_id`) REFERENCES `student_events` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sevr_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `scholarship_openings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `description` VARCHAR(1000) DEFAULT NULL,
    `eligibility` VARCHAR(500) DEFAULT NULL,
    `amount` DECIMAL(12,2) DEFAULT NULL,
    `last_date` DATE DEFAULT NULL COMMENT 'NULL = no closing date',
    `class_ids` JSON DEFAULT NULL COMMENT 'NULL = every class',
    `uni_scheme_id` INT UNSIGNED DEFAULT NULL COMMENT 'Optional uni_fee_scholarship_schemes.id (U7) the opening belongs to',
    `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
    `created_by` INT DEFAULT NULL,
    `created_by_type` VARCHAR(10) DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_scop_branch` (`fk_branchID`, `status`, `last_date`),
    CONSTRAINT `chk_scop_amount` CHECK (`amount` IS NULL OR `amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hostel_mess_menus` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `mess_id` INT UNSIGNED DEFAULT NULL COMMENT 'hostel_mess.id; NULL = the menu for every mess / the canteen',
    `mess_key` INT UNSIGNED GENERATED ALWAYS AS (IFNULL(`mess_id`, 0)) STORED,
    `weekday` TINYINT UNSIGNED NOT NULL COMMENT '1 = Monday ... 7 = Sunday',
    `meal_name` VARCHAR(60) NOT NULL,
    `meal_time` TIME DEFAULT NULL,
    `items` JSON NOT NULL COMMENT 'List of item names',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `updated_by` INT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_hmmn_meal` (`fk_branchID`, `mess_key`, `weekday`, `meal_name`),
    KEY `idx_hmmn_mess` (`mess_id`),
    CONSTRAINT `chk_hmmn_weekday` CHECK (`weekday` BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admitcard_holds` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `exam_id` INT NOT NULL COMMENT 'exam_name.id',
    `student_id` INT NOT NULL,
    `reason` VARCHAR(255) NOT NULL COMMENT 'Shown to the student',
    `created_by` INT DEFAULT NULL,
    `created_by_type` VARCHAR(10) DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_achd_exam_student` (`exam_id`, `student_id`),
    KEY `idx_achd_student` (`student_id`),
    CONSTRAINT `fk_achd_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- @down
DROP TABLE IF EXISTS `admitcard_holds`;
DROP TABLE IF EXISTS `hostel_mess_menus`;
DROP TABLE IF EXISTS `scholarship_openings`;
DROP TABLE IF EXISTS `student_event_registrations`;
DROP TABLE IF EXISTS `student_events`;
DROP TABLE IF EXISTS `student_requests`;
DROP TABLE IF EXISTS `student_request_categories`;
DROP TABLE IF EXISTS `student_request_types`;
