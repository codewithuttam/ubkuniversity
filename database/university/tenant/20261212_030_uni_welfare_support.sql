-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved U12-Q1..Q12 as recommended on 2026-12-12 (docs/university/E7_U12_Student_Welfare_Discipline_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261212_029.
-- =====================================================================================================
-- @name: University student welfare support (U12b): mentors and mentees, meetings, concerns, counselling (encrypted), PwD register and accommodations, welfare schemes
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.25
-- @description: Module U12b (phase E7). uni_wel_mentors (staff mentors with a capacity), uni_wel_mentor_allocations (one open allocation per student by a generated unique key; history kept), uni_wel_mentor_meetings + uni_wel_meeting_students (individual or group meetings, private note for the mentor), uni_wel_concerns (raised by a mentor, referral to counselling or the welfare office), uni_wel_counsel_requests + uni_wel_counsel_sessions (requests by students or referrals; request text and session notes encrypted with the M18 case key), uni_wel_pwd_profiles (RPwD Act 2016 categories, UDID, certificate) + uni_wel_accommodations (scribe, compensatory time, rooms, reader, devices), uni_wel_schemes + uni_wel_beneficiaries (equal opportunity and welfare schemes). No existing table is altered.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"students"},{"type":"table_exists","table":"academy_years"},{"type":"table_exists","table":"uni_student_academic"},{"type":"table_exists","table":"uni_gov_bodies"},{"type":"table_exists","table":"uni_wel_settings"},{"type":"table_exists","table":"uni_wel_penalties"}]
-- @verify: [{"type":"table_exists","table":"uni_wel_mentors"},{"type":"table_exists","table":"uni_wel_mentor_allocations"},{"type":"table_exists","table":"uni_wel_mentor_meetings"},{"type":"table_exists","table":"uni_wel_meeting_students"},{"type":"table_exists","table":"uni_wel_concerns"},{"type":"table_exists","table":"uni_wel_counsel_requests"},{"type":"table_exists","table":"uni_wel_counsel_sessions"},{"type":"table_exists","table":"uni_wel_pwd_profiles"},{"type":"table_exists","table":"uni_wel_accommodations"},{"type":"table_exists","table":"uni_wel_schemes"},{"type":"table_exists","table":"uni_wel_beneficiaries"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_wel_mentors"},{"type":"table_not_exists","table":"uni_wel_mentor_allocations"},{"type":"table_not_exists","table":"uni_wel_mentor_meetings"},{"type":"table_not_exists","table":"uni_wel_meeting_students"},{"type":"table_not_exists","table":"uni_wel_concerns"},{"type":"table_not_exists","table":"uni_wel_counsel_requests"},{"type":"table_not_exists","table":"uni_wel_counsel_sessions"},{"type":"table_not_exists","table":"uni_wel_pwd_profiles"},{"type":"table_not_exists","table":"uni_wel_accommodations"},{"type":"table_not_exists","table":"uni_wel_schemes"},{"type":"table_not_exists","table":"uni_wel_beneficiaries"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS; no existing table is altered and no row is written. errno 150 means staff / students / academy_years are not INT InnoDB (checked on 2026-12-12 in the university tenant), or 007 / 027 / 029 has not run. Rollback drops the eleven U12b tables; encrypted counselling notes are lost with them, and files under secure/unicase/ stay. Roll back 030 before 029.
-- @up
CREATE TABLE IF NOT EXISTS `uni_wel_mentors` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `staff_id` INT NOT NULL,
    `max_mentees` SMALLINT UNSIGNED NOT NULL DEFAULT 20,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_wmen_staff` (`fk_branchID`, `staff_id`),
    KEY `idx_wmen_staffid` (`staff_id`),
    CONSTRAINT `fk_wmen_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wmen_values` CHECK (`max_mentees` BETWEEN 1 AND 500)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Mentors and their capacity (U12-Q7).';

CREATE TABLE IF NOT EXISTS `uni_wel_mentor_allocations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `mentor_id` INT UNSIGNED NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL,
    `end_reason` VARCHAR(300) NULL DEFAULT NULL,
    `open_student` INT UNSIGNED GENERATED ALWAYS AS (IF(`to_date` IS NULL, `student_academic_id`, NULL)) VIRTUAL COMMENT 'One open allocation per student',
    `allocated_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_wmal_open` (`open_student`),
    KEY `idx_wmal_mentor` (`mentor_id`, `to_date`),
    KEY `idx_wmal_student` (`student_academic_id`),
    CONSTRAINT `fk_wmal_mentor` FOREIGN KEY (`mentor_id`) REFERENCES `uni_wel_mentors` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wmal_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wmal_values` CHECK ((`to_date` IS NULL OR `to_date` >= `from_date`) AND ((`to_date` IS NULL) = (`end_reason` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Mentor-mentee allocations with history (U12-Q7).';

CREATE TABLE IF NOT EXISTS `uni_wel_mentor_meetings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `mentor_id` INT UNSIGNED NOT NULL,
    `meeting_date` DATE NOT NULL,
    `kind` ENUM('individual','group') NOT NULL DEFAULT 'individual',
    `mode` ENUM('in_person','online','phone') NOT NULL DEFAULT 'in_person',
    `points` TEXT NOT NULL,
    `action_agreed` VARCHAR(1000) NULL DEFAULT NULL,
    `private_note` TEXT NULL DEFAULT NULL COMMENT 'Seen only by the mentor',
    `recorded_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wmmt_mentor` (`mentor_id`, `meeting_date`),
    CONSTRAINT `fk_wmmt_mentor` FOREIGN KEY (`mentor_id`) REFERENCES `uni_wel_mentors` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Mentoring meetings (U12-Q7).';

CREATE TABLE IF NOT EXISTS `uni_wel_meeting_students` (
    `meeting_id` INT UNSIGNED NOT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`meeting_id`, `student_academic_id`),
    KEY `idx_wmms_student` (`student_academic_id`),
    CONSTRAINT `fk_wmms_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `uni_wel_mentor_meetings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_wmms_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Students present at a mentoring meeting.';

CREATE TABLE IF NOT EXISTS `uni_wel_counsel_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_id` INT NOT NULL,
    `source` ENUM('self','mentor','welfare_office','penalty') NOT NULL,
    `source_ref_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Concern or penalty that referred the student',
    `category` ENUM('academic','stress','family','relationship','health','career','other') NOT NULL DEFAULT 'other',
    `request_text` MEDIUMTEXT NULL DEFAULT NULL COMMENT 'Encrypted when is_encrypted = 1',
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `urgent` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('requested','in_progress','closed','declined') NOT NULL DEFAULT 'requested',
    `assigned_staff_id` INT NULL DEFAULT NULL COMMENT 'Counsellor who took the request',
    `referred_by` INT NULL DEFAULT NULL,
    `referred_by_type` ENUM('admin','staff','student','system') NOT NULL,
    `last_seen_on` DATE NULL DEFAULT NULL,
    `close_note` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Not confidential: seen by the referrer',
    `closed_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wcrq_student` (`student_id`),
    KEY `idx_wcrq_status` (`fk_branchID`, `status`, `urgent`),
    KEY `idx_wcrq_assigned` (`assigned_staff_id`),
    CONSTRAINT `fk_wcrq_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wcrq_assigned` FOREIGN KEY (`assigned_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wcrq_values` CHECK (((`status` IN ('closed','declined')) = (`closed_at` IS NOT NULL)) AND (`status` = 'requested' OR `assigned_staff_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Counselling requests and referrals (U12-Q8).';

CREATE TABLE IF NOT EXISTS `uni_wel_counsel_sessions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_id` INT UNSIGNED NOT NULL,
    `counsellor_staff_id` INT NOT NULL,
    `session_date` DATE NOT NULL,
    `mode` ENUM('in_person','online','phone') NOT NULL DEFAULT 'in_person',
    `notes` MEDIUMTEXT NOT NULL COMMENT 'Encrypted when is_encrypted = 1',
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `next_date` DATE NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wcse_request` (`request_id`, `session_date`),
    KEY `idx_wcse_counsellor` (`counsellor_staff_id`),
    CONSTRAINT `fk_wcse_request` FOREIGN KEY (`request_id`) REFERENCES `uni_wel_counsel_requests` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wcse_counsellor` FOREIGN KEY (`counsellor_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wcse_values` CHECK (`next_date` IS NULL OR `next_date` > `session_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Counselling sessions; notes encrypted (U12-Q8).';

CREATE TABLE IF NOT EXISTS `uni_wel_concerns` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `mentor_id` INT UNSIGNED NULL DEFAULT NULL,
    `student_academic_id` INT UNSIGNED NOT NULL,
    `category` ENUM('academic','attendance','financial','health','behaviour','other') NOT NULL,
    `details` VARCHAR(2000) NOT NULL,
    `referral` ENUM('none','counselling','welfare_office') NOT NULL DEFAULT 'none',
    `counsel_request_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
    `close_note` VARCHAR(1000) NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `raised_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wcon_mentor` (`mentor_id`, `status`),
    KEY `idx_wcon_student` (`student_academic_id`),
    KEY `idx_wcon_request` (`counsel_request_id`),
    CONSTRAINT `fk_wcon_mentor` FOREIGN KEY (`mentor_id`) REFERENCES `uni_wel_mentors` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wcon_student` FOREIGN KEY (`student_academic_id`) REFERENCES `uni_student_academic` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wcon_request` FOREIGN KEY (`counsel_request_id`) REFERENCES `uni_wel_counsel_requests` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wcon_values` CHECK (((`status` = 'closed') = (`closed_at` IS NOT NULL)) AND (`referral` <> 'counselling' OR `counsel_request_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Concerns raised by mentors (U12-Q7).';

CREATE TABLE IF NOT EXISTS `uni_wel_pwd_profiles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `student_id` INT NOT NULL,
    `disability_type` ENUM('blindness','low_vision','leprosy_cured','hearing_impairment','locomotor','dwarfism','intellectual','mental_illness','autism','cerebral_palsy',
        'muscular_dystrophy','chronic_neurological','specific_learning','multiple_sclerosis','speech_language','thalassemia','haemophilia','sickle_cell','multiple','acid_attack',
        'parkinsons') NOT NULL COMMENT 'RPwD Act 2016, 21 categories',
    `percentage` TINYINT UNSIGNED NULL DEFAULT NULL,
    `udid_no` VARCHAR(40) NULL DEFAULT NULL,
    `certificate_valid_until` DATE NULL DEFAULT NULL COMMENT 'NULL = permanent',
    `file_path` VARCHAR(255) NULL DEFAULT NULL,
    `file_name` VARCHAR(150) NULL DEFAULT NULL,
    `mime_type` VARCHAR(100) NULL DEFAULT NULL,
    `size_bytes` INT UNSIGNED NULL DEFAULT NULL,
    `sha256` CHAR(64) NULL DEFAULT NULL,
    `notes` VARCHAR(1000) NULL DEFAULT NULL,
    `status` ENUM('submitted','verified','rejected') NOT NULL DEFAULT 'submitted',
    `verified_by` INT NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `reject_reason` VARCHAR(500) NULL DEFAULT NULL,
    `entered_by` INT NOT NULL,
    `entered_by_type` ENUM('admin','staff','student') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_wpwd_student` (`student_id`),
    KEY `idx_wpwd_branch` (`fk_branchID`, `status`, `disability_type`),
    CONSTRAINT `fk_wpwd_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wpwd_values` CHECK ((`percentage` IS NULL OR `percentage` <= 100) AND ((`status` = 'verified') = (`verified_at` IS NOT NULL))
        AND ((`status` = 'rejected') = (`reject_reason` IS NOT NULL)) AND ((`file_path` IS NULL) = (`sha256` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='PwD register (U12-Q9).';

CREATE TABLE IF NOT EXISTS `uni_wel_accommodations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `profile_id` INT UNSIGNED NOT NULL,
    `kind` ENUM('scribe','compensatory_time','separate_room','ground_floor','reader','assistive_device','other') NOT NULL,
    `minutes_per_hour` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Compensatory time per hour of examination',
    `details` VARCHAR(500) NULL DEFAULT NULL,
    `valid_from` DATE NOT NULL,
    `valid_to` DATE NULL DEFAULT NULL,
    `status` ENUM('approved','withdrawn') NOT NULL DEFAULT 'approved',
    `approved_by` INT NOT NULL,
    `withdrawn_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wacc_profile` (`profile_id`, `status`),
    CONSTRAINT `fk_wacc_profile` FOREIGN KEY (`profile_id`) REFERENCES `uni_wel_pwd_profiles` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wacc_values` CHECK ((`valid_to` IS NULL OR `valid_to` >= `valid_from`)
        AND (`kind` <> 'compensatory_time' OR (`minutes_per_hour` IS NOT NULL AND `minutes_per_hour` BETWEEN 1 AND 60)) AND (`kind` = 'compensatory_time' OR `minutes_per_hour` IS NULL)
        AND ((`status` = 'withdrawn') = (`withdrawn_reason` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Approved accommodations of a PwD student (U12-Q9).';

CREATE TABLE IF NOT EXISTS `uni_wel_schemes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `body_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Cell running the scheme (M15), e.g. EOC, SC/ST Cell',
    `target_group` VARCHAR(200) NULL DEFAULT NULL,
    `academy_year_id` INT NULL DEFAULT NULL,
    `description` VARCHAR(2000) NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_wsch_code` (`fk_branchID`, `code`),
    KEY `idx_wsch_body` (`body_id`),
    KEY `idx_wsch_year` (`academy_year_id`),
    CONSTRAINT `fk_wsch_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wsch_year` FOREIGN KEY (`academy_year_id`) REFERENCES `academy_years` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Equal opportunity and welfare schemes (U12-Q10).';

CREATE TABLE IF NOT EXISTS `uni_wel_beneficiaries` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scheme_id` INT UNSIGNED NOT NULL,
    `student_id` INT NOT NULL,
    `benefit_date` DATE NOT NULL,
    `benefit` VARCHAR(300) NOT NULL,
    `amount` DECIMAL(12,2) NULL DEFAULT NULL COMMENT 'Record only; money moves through U7 / M9',
    `notes` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wben_scheme` (`scheme_id`, `benefit_date`),
    KEY `idx_wben_student` (`student_id`),
    CONSTRAINT `fk_wben_scheme` FOREIGN KEY (`scheme_id`) REFERENCES `uni_wel_schemes` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_wben_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_wben_values` CHECK (`amount` IS NULL OR `amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Scheme beneficiaries (U12-Q10).';
-- @down
DROP TABLE IF EXISTS `uni_wel_beneficiaries`;
DROP TABLE IF EXISTS `uni_wel_schemes`;
DROP TABLE IF EXISTS `uni_wel_accommodations`;
DROP TABLE IF EXISTS `uni_wel_pwd_profiles`;
DROP TABLE IF EXISTS `uni_wel_concerns`;
DROP TABLE IF EXISTS `uni_wel_counsel_sessions`;
DROP TABLE IF EXISTS `uni_wel_counsel_requests`;
DROP TABLE IF EXISTS `uni_wel_meeting_students`;
DROP TABLE IF EXISTS `uni_wel_mentor_meetings`;
DROP TABLE IF EXISTS `uni_wel_mentor_allocations`;
DROP TABLE IF EXISTS `uni_wel_mentors`;
