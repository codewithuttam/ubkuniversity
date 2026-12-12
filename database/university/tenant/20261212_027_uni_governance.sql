-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner approved M15-Q1..Q12 as recommended on 2026-12-12 (docs/university/E7_M15_Committees_Governance_Design.html).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261211_026.
-- =====================================================================================================
-- @name: University committees and governance (M15): bodies, seats and terms, powers, meetings, agenda, resolutions, minutes, circulation, emergency action, action taken
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.22
-- @description: Module M15 (phase E7, first part). uni_gov_matter_types (kinds of matter, defaults added by the service on first use), uni_gov_bodies (statutory bodies, standing and ad hoc committees and cells: unit, reports-to body, statute, quorum, notice period, number patterns, per-body meeting / resolution / circulation counters; the row is also the lock of every write about the body), uni_gov_constitutions (constitution and reconstitution orders), uni_gov_members (seats: ex officio = a position in a unit resolved on the date, staff, student or external; role, voting, term, end reason), uni_gov_body_powers (recommend to the next body / approve / note per matter type), uni_gov_meetings (number and sitting, notice, quorum, adjournment, minutes stages draft / approved / circulated / confirmed), uni_gov_attendance, uni_gov_items (pool and agenda; links to an M4 task, a document and a confirmed meeting), uni_gov_item_papers, uni_gov_interests, uni_gov_resolutions (decision, number per body, votes, in force, amended / rescinded by, M4 outcome, next item of a recommendation = the resolution trail), uni_gov_dissents, uni_gov_minute_comments, uni_gov_circulations + _circulation_votes, uni_gov_emergency_actions, uni_gov_actions (action taken reports). No existing table is altered; M4 tables are only referenced. Real foreign keys everywhere; actors have no FK, as in M4.
-- @prerequisites: [{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"students"},{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_user_scopes"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_workflow_tasks"}]
-- @verify: [{"type":"table_exists","table":"uni_gov_matter_types"},{"type":"table_exists","table":"uni_gov_bodies"},{"type":"table_exists","table":"uni_gov_constitutions"},{"type":"table_exists","table":"uni_gov_members"},{"type":"table_exists","table":"uni_gov_body_powers"},{"type":"table_exists","table":"uni_gov_meetings"},{"type":"table_exists","table":"uni_gov_attendance"},{"type":"table_exists","table":"uni_gov_items"},{"type":"table_exists","table":"uni_gov_item_papers"},{"type":"table_exists","table":"uni_gov_interests"},{"type":"table_exists","table":"uni_gov_resolutions"},{"type":"table_exists","table":"uni_gov_dissents"},{"type":"table_exists","table":"uni_gov_minute_comments"},{"type":"table_exists","table":"uni_gov_circulations"},{"type":"table_exists","table":"uni_gov_circulation_votes"},{"type":"table_exists","table":"uni_gov_emergency_actions"},{"type":"table_exists","table":"uni_gov_actions"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_gov_matter_types"},{"type":"table_not_exists","table":"uni_gov_bodies"},{"type":"table_not_exists","table":"uni_gov_constitutions"},{"type":"table_not_exists","table":"uni_gov_members"},{"type":"table_not_exists","table":"uni_gov_body_powers"},{"type":"table_not_exists","table":"uni_gov_meetings"},{"type":"table_not_exists","table":"uni_gov_attendance"},{"type":"table_not_exists","table":"uni_gov_items"},{"type":"table_not_exists","table":"uni_gov_item_papers"},{"type":"table_not_exists","table":"uni_gov_interests"},{"type":"table_not_exists","table":"uni_gov_resolutions"},{"type":"table_not_exists","table":"uni_gov_dissents"},{"type":"table_not_exists","table":"uni_gov_minute_comments"},{"type":"table_not_exists","table":"uni_gov_circulations"},{"type":"table_not_exists","table":"uni_gov_circulation_votes"},{"type":"table_not_exists","table":"uni_gov_emergency_actions"},{"type":"table_not_exists","table":"uni_gov_actions"}]
-- @recovery: Safe to retry in full: only CREATE TABLE IF NOT EXISTS; no existing table is altered and no row is written. errno 150 means staff / students are not INT InnoDB (checked on 2026-12-12 in the university tenant), or 002 / 003 / 004 has not run. Rollback drops the seventeen M15 tables; M4 tasks already approved, rejected or returned by a resolution stay as they are (their action comment quotes the resolution), and files under secure/unigov/ stay. Roll back 027 before 026.
-- @up
CREATE TABLE IF NOT EXISTS `uni_gov_matter_types` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gmt_code` (`fk_branchID`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Kinds of matter a body decides (M15-Q4): syllabus, regulation, budget ...';

CREATE TABLE IF NOT EXISTS `uni_gov_bodies` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(20) NOT NULL COMMENT 'e.g. AC, BOM, BOS-CSE; {CODE} in number patterns',
    `name` VARCHAR(200) NOT NULL,
    `name_hi` VARCHAR(200) NULL DEFAULT NULL COMMENT 'Hindi name for the screens (PDFs are English)',
    `kind` ENUM('statutory','standing','ad_hoc','cell') NOT NULL,
    `template_key` VARCHAR(30) NULL DEFAULT NULL COMMENT 'Standard body it was made from (sgrc, icc, anti_ragging ...); M18 / U12 find their cells by it',
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Unit the body belongs to; for a cell, the unit it serves',
    `reports_to_body_id` INT UNSIGNED NULL DEFAULT NULL,
    `statute_ref` VARCHAR(300) NULL DEFAULT NULL,
    `purpose` VARCHAR(1000) NULL DEFAULT NULL,
    `quorum_kind` ENUM('number','fraction') NOT NULL DEFAULT 'fraction',
    `quorum_number` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `quorum_fraction` DECIMAL(4,3) NULL DEFAULT 0.333 COMMENT 'Of the voting seats on the meeting date, rounded up',
    `adjourned_needs_quorum` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Many Acts: no quorum for a meeting adjourned for want of quorum',
    `notice_days` SMALLINT UNSIGNED NOT NULL DEFAULT 7,
    `min_meetings_per_year` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `term_months` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Default term of a nominated seat',
    `comment_days` TINYINT UNSIGNED NOT NULL DEFAULT 7 COMMENT 'Days members have to comment on circulated minutes',
    `confidential_default` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Items confidential unless the secretary says otherwise (ICC)',
    `allows_circulation` TINYINT(1) NOT NULL DEFAULT 1,
    `circulation_rule` ENUM('majority','two_thirds','all') NOT NULL DEFAULT 'majority',
    `resolution_pattern` VARCHAR(60) NOT NULL DEFAULT '{CODE}/{MEETING}.{ITEM}',
    `circulation_pattern` VARCHAR(60) NOT NULL DEFAULT '{CODE}/C/{YYYY}/{SEQ3}',
    `next_meeting_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `seq_year` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Year of the {SEQ} counters below',
    `next_resolution_seq` INT UNSIGNED NOT NULL DEFAULT 1,
    `next_circulation_seq` INT UNSIGNED NOT NULL DEFAULT 1,
    `ends_on` DATE NULL DEFAULT NULL COMMENT 'Ad hoc committees: dissolved on this date',
    `status` ENUM('active','dissolved') NOT NULL DEFAULT 'active',
    `dissolved_on` DATE NULL DEFAULT NULL,
    `dissolved_reason` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gbd_code` (`fk_branchID`, `code`),
    KEY `idx_gbd_unit` (`org_unit_id`),
    KEY `idx_gbd_reports_to` (`reports_to_body_id`),
    KEY `idx_gbd_template` (`fk_branchID`, `template_key`),
    CONSTRAINT `fk_gbd_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gbd_reports_to` FOREIGN KEY (`reports_to_body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_gbd_values` CHECK (((`quorum_kind` = 'number' AND `quorum_number` IS NOT NULL AND `quorum_number` >= 1) OR (`quorum_kind` = 'fraction' AND `quorum_fraction` IS NOT NULL AND `quorum_fraction` > 0 AND `quorum_fraction` <= 1))
        AND (`kind` <> 'ad_hoc' OR `ends_on` IS NOT NULL)
        AND ((`status` = 'dissolved') = (`dissolved_on` IS NOT NULL))
        AND `notice_days` <= 90 AND `comment_days` <= 60 AND `next_meeting_no` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Statutory bodies, committees and cells (M15-Q2). Every write about a body locks its row first.';

CREATE TABLE IF NOT EXISTS `uni_gov_constitutions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `body_id` INT UNSIGNED NOT NULL,
    `order_no` VARCHAR(100) NULL DEFAULT NULL,
    `order_date` DATE NULL DEFAULT NULL,
    `effective_from` DATE NOT NULL,
    `effective_to` DATE NULL DEFAULT NULL COMMENT 'Day before the next reconstitution',
    `notes` VARCHAR(1000) NULL DEFAULT NULL,
    `file_name` VARCHAR(150) NULL DEFAULT NULL,
    `file_path` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Relative path under secure/unigov/',
    `sha256` CHAR(64) NULL DEFAULT NULL,
    `current_flag` TINYINT AS (IF(`effective_to` IS NULL, 1, NULL)) VIRTUAL COMMENT 'One current constitution per body',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gcn_current` (`body_id`, `current_flag`),
    KEY `idx_gcn_body` (`body_id`, `effective_from`),
    CONSTRAINT `fk_gcn_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_gcn_dates` CHECK ((`effective_to` IS NULL OR `effective_to` >= `effective_from`) AND ((`file_path` IS NULL) = (`sha256` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Constitution and each reconstitution of a body, with the order.';

CREATE TABLE IF NOT EXISTS `uni_gov_members` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `body_id` INT UNSIGNED NOT NULL,
    `constitution_id` INT UNSIGNED NOT NULL,
    `seat_kind` ENUM('ex_officio','staff','student','external') NOT NULL,
    `position_code` VARCHAR(30) NULL DEFAULT NULL COMMENT 'ex_officio: whoever holds this position in org_unit_id (M3) on the date',
    `org_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `student_id` INT NULL DEFAULT NULL,
    `ext_name` VARCHAR(150) NULL DEFAULT NULL,
    `ext_designation` VARCHAR(150) NULL DEFAULT NULL,
    `ext_organisation` VARCHAR(200) NULL DEFAULT NULL,
    `ext_email` VARCHAR(150) NULL DEFAULT NULL,
    `ext_mobile` VARCHAR(20) NULL DEFAULT NULL,
    `role` ENUM('chair','vice_chair','member_secretary','convener','member','special_invitee') NOT NULL DEFAULT 'member',
    `category` VARCHAR(100) NULL DEFAULT NULL COMMENT 'In words: nominated by the Chancellor, elected teacher, woman member, NGO member ...',
    `is_voting` TINYINT(1) NOT NULL DEFAULT 1,
    `nomination_ref` VARCHAR(150) NULL DEFAULT NULL,
    `term_from` DATE NOT NULL,
    `term_to` DATE NULL DEFAULT NULL,
    `ended_on` DATE NULL DEFAULT NULL COMMENT 'Not a member from this day',
    `end_reason` ENUM('term_over','resigned','removed','deceased','reconstituted','ceased_office') NULL DEFAULT NULL,
    `end_note` VARCHAR(500) NULL DEFAULT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_gmb_body` (`body_id`, `ended_on`),
    KEY `idx_gmb_constitution` (`constitution_id`),
    KEY `idx_gmb_staff` (`staff_id`),
    KEY `idx_gmb_student` (`student_id`),
    KEY `idx_gmb_position` (`position_code`, `org_unit_id`),
    KEY `idx_gmb_unit` (`org_unit_id`),
    CONSTRAINT `fk_gmb_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_gmb_constitution` FOREIGN KEY (`constitution_id`) REFERENCES `uni_gov_constitutions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gmb_position` FOREIGN KEY (`position_code`) REFERENCES `uni_positions` (`code`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gmb_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gmb_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gmb_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_gmb_kind` CHECK (
        (`seat_kind` = 'ex_officio' AND `position_code` IS NOT NULL AND `org_unit_id` IS NOT NULL AND `staff_id` IS NULL AND `student_id` IS NULL AND `ext_name` IS NULL)
        OR (`seat_kind` = 'staff' AND `staff_id` IS NOT NULL AND `position_code` IS NULL AND `org_unit_id` IS NULL AND `student_id` IS NULL AND `ext_name` IS NULL)
        OR (`seat_kind` = 'student' AND `student_id` IS NOT NULL AND `position_code` IS NULL AND `org_unit_id` IS NULL AND `staff_id` IS NULL AND `ext_name` IS NULL)
        OR (`seat_kind` = 'external' AND `ext_name` IS NOT NULL AND `position_code` IS NULL AND `org_unit_id` IS NULL AND `staff_id` IS NULL AND `student_id` IS NULL)),
    CONSTRAINT `chk_gmb_values` CHECK ((`role` <> 'special_invitee' OR `is_voting` = 0)
        AND (`seat_kind` NOT IN ('student','external') OR `role` NOT IN ('chair','vice_chair','member_secretary'))
        AND (`term_to` IS NULL OR `term_to` >= `term_from`) AND (`ended_on` IS NULL OR `ended_on` >= `term_from`)
        AND ((`ended_on` IS NULL) = (`end_reason` IS NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Seats of a body with terms (M15-Q3). Never deleted: who sat on a date can always be answered.';

CREATE TABLE IF NOT EXISTS `uni_gov_body_powers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `body_id` INT UNSIGNED NOT NULL,
    `matter_type_id` INT UNSIGNED NOT NULL,
    `power` ENUM('recommend','approve','note') NOT NULL,
    `next_body_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'recommend: where the recommendation goes',
    `updated_by` INT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gpw_pair` (`body_id`, `matter_type_id`),
    KEY `idx_gpw_matter` (`matter_type_id`),
    KEY `idx_gpw_next` (`next_body_id`),
    CONSTRAINT `fk_gpw_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_gpw_matter` FOREIGN KEY (`matter_type_id`) REFERENCES `uni_gov_matter_types` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gpw_next` FOREIGN KEY (`next_body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_gpw_next` CHECK ((`power` = 'recommend') = (`next_body_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Power of a body per matter type (M15-Q4): recommend (to next_body_id), approve or note.';

CREATE TABLE IF NOT EXISTS `uni_gov_meetings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body_id` INT UNSIGNED NOT NULL,
    `meeting_no` INT UNSIGNED NOT NULL,
    `sitting_no` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '2, 3 ... = adjourned sittings under the same number',
    `adjourned_from_id` INT UNSIGNED NULL DEFAULT NULL,
    `kind` ENUM('ordinary','special','emergency') NOT NULL DEFAULT 'ordinary',
    `meeting_date` DATE NOT NULL,
    `start_time` TIME NULL DEFAULT NULL,
    `venue` VARCHAR(200) NULL DEFAULT NULL,
    `mode` ENUM('in_person','online','hybrid') NOT NULL DEFAULT 'in_person',
    `link` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('scheduled','noticed','held','adjourned','cancelled') NOT NULL DEFAULT 'scheduled',
    `notice_date` DATE NULL DEFAULT NULL,
    `notice_issued_by` INT NULL DEFAULT NULL,
    `short_notice_reason` VARCHAR(500) NULL DEFAULT NULL,
    `agenda_snapshot` JSON NULL DEFAULT NULL COMMENT 'Agenda as sent with the notice (items added later are supplementary)',
    `quorum_required` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL on an adjourned sitting that needs no quorum',
    `voting_seats` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `voting_present` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `quorum_met` TINYINT(1) NULL DEFAULT NULL,
    `held_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
    `minutes_status` ENUM('none','draft','approved','circulated','confirmed') NOT NULL DEFAULT 'none',
    `proceedings` TEXT NULL DEFAULT NULL COMMENT 'Opening text of the minutes (chair, leave granted, welcome ...)',
    `minutes_approved_by` INT NULL DEFAULT NULL,
    `minutes_approved_at` DATETIME NULL DEFAULT NULL,
    `circulated_at` DATETIME NULL DEFAULT NULL,
    `comments_until` DATE NULL DEFAULT NULL,
    `confirmed_in_meeting_id` INT UNSIGNED NULL DEFAULT NULL,
    `confirmed_at` DATETIME NULL DEFAULT NULL,
    `signed_file_name` VARCHAR(150) NULL DEFAULT NULL,
    `signed_file_path` VARCHAR(255) NULL DEFAULT NULL,
    `signed_sha256` CHAR(64) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by` INT NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gmt_number` (`body_id`, `meeting_no`, `sitting_no`),
    KEY `idx_gmt_branch` (`fk_branchID`, `meeting_date`),
    KEY `idx_gmt_adjourned` (`adjourned_from_id`),
    KEY `idx_gmt_confirmed_in` (`confirmed_in_meeting_id`),
    CONSTRAINT `fk_gmt_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gmt_adjourned` FOREIGN KEY (`adjourned_from_id`) REFERENCES `uni_gov_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gmt_confirmed_in` FOREIGN KEY (`confirmed_in_meeting_id`) REFERENCES `uni_gov_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_gmt_values` CHECK (((`sitting_no` = 1) = (`adjourned_from_id` IS NULL))
        AND (`status` IN ('scheduled','cancelled') OR `notice_date` IS NOT NULL)
        AND ((`status` = 'cancelled') = (`cancel_reason` IS NOT NULL))
        AND (`status` NOT IN ('held','adjourned') OR (`held_at` IS NOT NULL AND `quorum_met` IS NOT NULL))
        AND (`status` <> 'adjourned' OR `quorum_met` = 0)
        AND (`minutes_status` = 'none' OR `status` = 'held')
        AND ((`minutes_status` IN ('approved','circulated','confirmed')) = (`minutes_approved_at` IS NOT NULL))
        AND ((`minutes_status` = 'circulated' OR (`minutes_status` = 'confirmed' AND `circulated_at` IS NOT NULL)) = (`circulated_at` IS NOT NULL))
        AND ((`minutes_status` = 'confirmed') = (`confirmed_at` IS NOT NULL))
        AND ((`signed_file_path` IS NULL) = (`signed_sha256` IS NULL)) AND (`mode` = 'in_person' OR `link` IS NOT NULL OR `status` = 'scheduled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Meetings and adjourned sittings (M15-Q5) with the minutes stages (M15-Q8).';

CREATE TABLE IF NOT EXISTS `uni_gov_attendance` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `meeting_id` INT UNSIGNED NOT NULL,
    `member_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NULL DEFAULT NULL COMMENT 'Person who held the seat on the date (ex officio and staff seats)',
    `person_name` VARCHAR(200) NOT NULL COMMENT 'As resolved on the meeting date',
    `is_voting` TINYINT(1) NOT NULL,
    `status` ENUM('present','present_online','absent','leave_granted') NOT NULL,
    `recorded_by` INT NOT NULL,
    `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gat_seat` (`meeting_id`, `member_id`),
    KEY `idx_gat_member` (`member_id`),
    KEY `idx_gat_staff` (`staff_id`),
    CONSTRAINT `fk_gat_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `uni_gov_meetings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_gat_member` FOREIGN KEY (`member_id`) REFERENCES `uni_gov_members` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Attendance per seat with the name of the person on that date.';

CREATE TABLE IF NOT EXISTS `uni_gov_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body_id` INT UNSIGNED NOT NULL,
    `meeting_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Set while the item is on a meeting',
    `item_no` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Given on notice: 45.3 = meeting 45, item 3',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `kind` ENUM('approval','recommendation','information','ratification','confirmation','action_taken','other') NOT NULL,
    `matter_type_id` INT UNSIGNED NULL DEFAULT NULL,
    `title` VARCHAR(300) NOT NULL,
    `background` TEXT NULL DEFAULT NULL,
    `proposal` TEXT NULL DEFAULT NULL COMMENT 'Draft resolution',
    `proposing_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `is_confidential` TINYINT(1) NOT NULL DEFAULT 0,
    `is_supplementary` TINYINT(1) NOT NULL DEFAULT 0,
    `source` ENUM('proposal','recommendation','m4_task','secretary','circulation','emergency','system') NOT NULL,
    `status` ENUM('proposed','accepted','returned','placed','deferred','decided','withdrawn') NOT NULL DEFAULT 'proposed',
    `return_reason` VARCHAR(500) NULL DEFAULT NULL,
    `confirms_meeting_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'confirmation items: the meeting whose minutes are confirmed',
    `workflow_task_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 task placed before the body (M15-Q11); travels with a recommendation',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `document_type` VARCHAR(60) NULL DEFAULT NULL,
    `document_id` INT UNSIGNED NULL DEFAULT NULL,
    `document_ref` VARCHAR(60) NULL DEFAULT NULL,
    `proposed_by` INT NOT NULL,
    `proposed_by_type` ENUM('admin','staff','system') NOT NULL,
    `accepted_by` INT NULL DEFAULT NULL,
    `accepted_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gim_number` (`meeting_id`, `item_no`),
    KEY `idx_gim_pool` (`body_id`, `status`),
    KEY `idx_gim_matter` (`matter_type_id`),
    KEY `idx_gim_unit` (`proposing_unit_id`),
    KEY `idx_gim_confirms` (`confirms_meeting_id`),
    KEY `idx_gim_task` (`workflow_task_id`),
    KEY `idx_gim_instance` (`workflow_instance_id`),
    KEY `idx_gim_document` (`document_type`, `document_id`),
    CONSTRAINT `fk_gim_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gim_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `uni_gov_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gim_matter` FOREIGN KEY (`matter_type_id`) REFERENCES `uni_gov_matter_types` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gim_unit` FOREIGN KEY (`proposing_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gim_confirms` FOREIGN KEY (`confirms_meeting_id`) REFERENCES `uni_gov_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gim_task` FOREIGN KEY (`workflow_task_id`) REFERENCES `uni_workflow_tasks` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gim_instance` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_gim_values` CHECK ((`status` <> 'placed' OR `meeting_id` IS NOT NULL) AND (`status` IN ('placed','decided') OR `meeting_id` IS NULL)
        AND (`item_no` IS NULL OR `meeting_id` IS NOT NULL)
        AND ((`status` = 'returned') = (`return_reason` IS NOT NULL))
        AND ((`kind` = 'confirmation') = (`confirms_meeting_id` IS NOT NULL))
        AND ((`workflow_task_id` IS NULL) = (`workflow_instance_id` IS NULL))
        AND (`document_id` IS NULL OR `document_type` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Agenda items: the pool of a body and the items on a meeting (M15-Q6). Decided by circulation = decided without a meeting.';

CREATE TABLE IF NOT EXISTS `uni_gov_item_papers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `item_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `file_name` VARCHAR(150) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `mime` VARCHAR(60) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `uploaded_by` INT NOT NULL,
    `uploaded_by_type` ENUM('admin','staff') NOT NULL,
    `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_gip_item` (`item_id`),
    CONSTRAINT `fk_gip_item` FOREIGN KEY (`item_id`) REFERENCES `uni_gov_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Agenda papers (files outside the web root, served after a visibility check).';

CREATE TABLE IF NOT EXISTS `uni_gov_interests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `item_id` INT UNSIGNED NOT NULL,
    `member_id` INT UNSIGNED NOT NULL,
    `nature` VARCHAR(500) NOT NULL,
    `declared_by` INT NOT NULL,
    `declared_by_type` ENUM('admin','staff') NOT NULL,
    `declared_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gin_pair` (`item_id`, `member_id`),
    KEY `idx_gin_member` (`member_id`),
    CONSTRAINT `fk_gin_item` FOREIGN KEY (`item_id`) REFERENCES `uni_gov_items` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_gin_member` FOREIGN KEY (`member_id`) REFERENCES `uni_gov_members` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Conflict of interest per item and seat: the member takes no part and is left out of the vote count (M15-Q7).';

CREATE TABLE IF NOT EXISTS `uni_gov_resolutions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `meeting_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = resolution by circulation',
    `item_no` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Item number at that meeting (kept when a deferred item goes back to the pool)',
    `source` ENUM('meeting','circulation') NOT NULL DEFAULT 'meeting',
    `resolution_no` VARCHAR(60) NULL DEFAULT NULL COMMENT 'Given when the resolution comes into force; none for deferred',
    `decision` ENUM('approved','recommended','not_approved','deferred','noted','ratified','not_ratified','referred_back') NOT NULL,
    `recommend_to_body_id` INT UNSIGNED NULL DEFAULT NULL,
    `next_item_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Item created in the next body by a recommendation: the resolution trail',
    `resolution_text` TEXT NOT NULL,
    `decided_how` ENUM('unanimous','consensus','vote') NOT NULL DEFAULT 'consensus',
    `votes_for` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `votes_against` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `votes_abstain` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('draft','in_force','rescinded') NOT NULL DEFAULT 'draft',
    `in_force_at` DATETIME NULL DEFAULT NULL,
    `amends_resolution_id` INT UNSIGNED NULL DEFAULT NULL,
    `amend_kind` ENUM('amend','rescind') NULL DEFAULT NULL,
    `amended_by_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest later resolution that amended this one',
    `rescinded_by_id` INT UNSIGNED NULL DEFAULT NULL,
    `workflow_outcome` ENUM('done','skipped') NULL DEFAULT NULL COMMENT 'What M15 did to the linked M4 task',
    `workflow_note` VARCHAR(300) NULL DEFAULT NULL,
    `recorded_by` INT NOT NULL,
    `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_grs_number` (`fk_branchID`, `resolution_no`),
    UNIQUE KEY `uk_grs_item_meeting` (`item_id`, `meeting_id`),
    KEY `idx_grs_body` (`body_id`, `status`),
    KEY `idx_grs_meeting` (`meeting_id`),
    KEY `idx_grs_recommend_to` (`recommend_to_body_id`),
    KEY `idx_grs_next_item` (`next_item_id`),
    KEY `idx_grs_amends` (`amends_resolution_id`),
    KEY `idx_grs_amended_by` (`amended_by_id`),
    KEY `idx_grs_rescinded_by` (`rescinded_by_id`),
    CONSTRAINT `fk_grs_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_grs_item` FOREIGN KEY (`item_id`) REFERENCES `uni_gov_items` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_grs_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `uni_gov_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_grs_recommend_to` FOREIGN KEY (`recommend_to_body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_grs_next_item` FOREIGN KEY (`next_item_id`) REFERENCES `uni_gov_items` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_grs_amends` FOREIGN KEY (`amends_resolution_id`) REFERENCES `uni_gov_resolutions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_grs_amended_by` FOREIGN KEY (`amended_by_id`) REFERENCES `uni_gov_resolutions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_grs_rescinded_by` FOREIGN KEY (`rescinded_by_id`) REFERENCES `uni_gov_resolutions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_grs_values` CHECK (((`source` = 'meeting') = (`meeting_id` IS NOT NULL))
        AND ((`decision` = 'recommended') = (`recommend_to_body_id` IS NOT NULL))
        AND (`next_item_id` IS NULL OR `decision` = 'recommended')
        AND (`decision` <> 'deferred' OR (`resolution_no` IS NULL AND `source` = 'meeting')) AND ((`source` = 'meeting') = (`item_no` IS NOT NULL))
        AND ((`status` = 'draft') = (`in_force_at` IS NULL))
        AND (`status` = 'draft' OR `decision` = 'deferred' OR `resolution_no` IS NOT NULL)
        AND (`status` <> 'draft' OR `resolution_no` IS NULL)
        AND ((`decided_how` = 'vote') = (`votes_for` IS NOT NULL AND `votes_against` IS NOT NULL AND `votes_abstain` IS NOT NULL))
        AND ((`amends_resolution_id` IS NULL) = (`amend_kind` IS NULL))
        AND ((`status` = 'rescinded') = (`rescinded_by_id` IS NOT NULL))
        AND ((`workflow_outcome` IS NULL) OR `workflow_note` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Resolutions (M15-Q7). Text in force is never edited; a later resolution amends or rescinds it.';

CREATE TABLE IF NOT EXISTS `uni_gov_dissents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `resolution_id` INT UNSIGNED NOT NULL,
    `member_id` INT UNSIGNED NOT NULL,
    `person_name` VARCHAR(200) NOT NULL,
    `note` TEXT NOT NULL,
    `recorded_by` INT NOT NULL,
    `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gds_pair` (`resolution_id`, `member_id`),
    KEY `idx_gds_member` (`member_id`),
    CONSTRAINT `fk_gds_resolution` FOREIGN KEY (`resolution_id`) REFERENCES `uni_gov_resolutions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_gds_member` FOREIGN KEY (`member_id`) REFERENCES `uni_gov_members` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Dissent notes recorded by name at a member''s request.';

CREATE TABLE IF NOT EXISTS `uni_gov_minute_comments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `meeting_id` INT UNSIGNED NOT NULL,
    `member_id` INT UNSIGNED NOT NULL,
    `resolution_id` INT UNSIGNED NULL DEFAULT NULL,
    `comment` TEXT NOT NULL,
    `on_behalf` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Entered by the secretary for a member who replied by email or letter',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_gmc_meeting` (`meeting_id`),
    KEY `idx_gmc_member` (`member_id`),
    KEY `idx_gmc_resolution` (`resolution_id`),
    CONSTRAINT `fk_gmc_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `uni_gov_meetings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_gmc_member` FOREIGN KEY (`member_id`) REFERENCES `uni_gov_members` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gmc_resolution` FOREIGN KEY (`resolution_id`) REFERENCES `uni_gov_resolutions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Member comments on approved minutes before confirmation (M15-Q8).';

CREATE TABLE IF NOT EXISTS `uni_gov_circulations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `closes_on` DATE NOT NULL,
    `pass_rule` ENUM('majority','two_thirds','all') NOT NULL,
    `status` ENUM('open','passed','failed','withdrawn') NOT NULL DEFAULT 'open',
    `voting_seats` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Voting seats counted at close, less members with an interest',
    `votes_agree` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `votes_disagree` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `votes_abstain` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `resolution_id` INT UNSIGNED NULL DEFAULT NULL,
    `noting_item_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Item placed for noting at the next meeting',
    `circulated_by` INT NOT NULL,
    `circulated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `closed_by` INT NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `close_note` VARCHAR(500) NULL DEFAULT NULL,
    `live_flag` TINYINT AS (IF(`status` IN ('open','passed'), 1, NULL)) VIRTUAL COMMENT 'One open or passed circulation per item',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gci_item_live` (`item_id`, `live_flag`),
    KEY `idx_gci_body` (`body_id`, `status`),
    KEY `idx_gci_resolution` (`resolution_id`),
    KEY `idx_gci_noting` (`noting_item_id`),
    CONSTRAINT `fk_gci_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gci_item` FOREIGN KEY (`item_id`) REFERENCES `uni_gov_items` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gci_resolution` FOREIGN KEY (`resolution_id`) REFERENCES `uni_gov_resolutions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gci_noting` FOREIGN KEY (`noting_item_id`) REFERENCES `uni_gov_items` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_gci_values` CHECK (((`status` = 'open') = (`closed_at` IS NULL))
        AND ((`status` = 'passed') = (`resolution_id` IS NOT NULL))
        AND (`status` NOT IN ('passed','failed') OR `voting_seats` IS NOT NULL)
        AND (`status` <> 'withdrawn' OR `close_note` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Resolutions by circulation (M15-Q9).';

CREATE TABLE IF NOT EXISTS `uni_gov_circulation_votes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `circulation_id` INT UNSIGNED NOT NULL,
    `member_id` INT UNSIGNED NOT NULL,
    `staff_id` INT NULL DEFAULT NULL,
    `person_name` VARCHAR(200) NOT NULL,
    `vote` ENUM('agree','disagree','abstain') NOT NULL,
    `remark` VARCHAR(1000) NULL DEFAULT NULL,
    `on_behalf` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Recorded by the secretary for a member who replied by email',
    `recorded_by` INT NOT NULL,
    `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gcv_pair` (`circulation_id`, `member_id`),
    KEY `idx_gcv_member` (`member_id`),
    CONSTRAINT `fk_gcv_circulation` FOREIGN KEY (`circulation_id`) REFERENCES `uni_gov_circulations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_gcv_member` FOREIGN KEY (`member_id`) REFERENCES `uni_gov_members` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One vote per voting seat on a circulation.';

CREATE TABLE IF NOT EXISTS `uni_gov_emergency_actions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body_id` INT UNSIGNED NOT NULL COMMENT 'Body that must ratify',
    `authority` VARCHAR(150) NOT NULL COMMENT 'e.g. Vice-Chancellor',
    `authority_staff_id` INT NULL DEFAULT NULL,
    `statute_ref` VARCHAR(300) NOT NULL,
    `order_no` VARCHAR(100) NOT NULL,
    `order_date` DATE NOT NULL,
    `subject` VARCHAR(300) NOT NULL,
    `action_text` TEXT NOT NULL,
    `item_id` INT UNSIGNED NOT NULL COMMENT 'The for-ratification item',
    `status` ENUM('pending','ratified','not_ratified') NOT NULL DEFAULT 'pending',
    `resolution_id` INT UNSIGNED NULL DEFAULT NULL,
    `undo_note` VARCHAR(1000) NULL DEFAULT NULL COMMENT 'What the office did after a refusal',
    `undone_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_gea_item` (`item_id`),
    KEY `idx_gea_body` (`body_id`, `status`),
    KEY `idx_gea_staff` (`authority_staff_id`),
    KEY `idx_gea_resolution` (`resolution_id`),
    CONSTRAINT `fk_gea_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gea_staff` FOREIGN KEY (`authority_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gea_item` FOREIGN KEY (`item_id`) REFERENCES `uni_gov_items` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gea_resolution` FOREIGN KEY (`resolution_id`) REFERENCES `uni_gov_resolutions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_gea_values` CHECK (((`status` = 'pending') = (`resolution_id` IS NULL))
        AND (`undone_at` IS NULL OR (`status` = 'not_ratified' AND `undo_note` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Action under emergency powers awaiting ratification (M15-Q9).';

CREATE TABLE IF NOT EXISTS `uni_gov_actions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `body_id` INT UNSIGNED NOT NULL,
    `resolution_id` INT UNSIGNED NOT NULL,
    `description` VARCHAR(1000) NOT NULL,
    `owner_kind` ENUM('staff','position') NOT NULL,
    `owner_staff_id` INT NULL DEFAULT NULL,
    `owner_position_code` VARCHAR(30) NULL DEFAULT NULL,
    `owner_unit_id` INT UNSIGNED NULL DEFAULT NULL,
    `due_date` DATE NULL DEFAULT NULL,
    `status` ENUM('open','done','dropped') NOT NULL DEFAULT 'open',
    `action_taken` TEXT NULL DEFAULT NULL,
    `drop_reason` VARCHAR(500) NULL DEFAULT NULL,
    `closed_by` INT NULL DEFAULT NULL,
    `closed_at` DATETIME NULL DEFAULT NULL,
    `reported_meeting_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Meeting whose action taken report showed the closure',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_gac_body` (`body_id`, `status`),
    KEY `idx_gac_resolution` (`resolution_id`),
    KEY `idx_gac_staff` (`owner_staff_id`, `status`),
    KEY `idx_gac_position` (`owner_position_code`, `owner_unit_id`),
    KEY `idx_gac_unit` (`owner_unit_id`),
    KEY `idx_gac_reported` (`reported_meeting_id`),
    CONSTRAINT `fk_gac_body` FOREIGN KEY (`body_id`) REFERENCES `uni_gov_bodies` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gac_resolution` FOREIGN KEY (`resolution_id`) REFERENCES `uni_gov_resolutions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gac_staff` FOREIGN KEY (`owner_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gac_position` FOREIGN KEY (`owner_position_code`) REFERENCES `uni_positions` (`code`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gac_unit` FOREIGN KEY (`owner_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_gac_reported` FOREIGN KEY (`reported_meeting_id`) REFERENCES `uni_gov_meetings` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_gac_values` CHECK (
        ((`owner_kind` = 'staff' AND `owner_staff_id` IS NOT NULL AND `owner_position_code` IS NULL AND `owner_unit_id` IS NULL)
            OR (`owner_kind` = 'position' AND `owner_staff_id` IS NULL AND `owner_position_code` IS NOT NULL AND `owner_unit_id` IS NOT NULL))
        AND ((`status` = 'open') = (`closed_at` IS NULL))
        AND (`status` <> 'done' OR `action_taken` IS NOT NULL) AND (`status` <> 'dropped' OR `drop_reason` IS NOT NULL)
        AND (`reported_meeting_id` IS NULL OR `status` <> 'open'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Actions on resolutions with owner and due date; reported to the next meeting (M15-Q10).';

-- @down
DROP TABLE IF EXISTS `uni_gov_actions`;
DROP TABLE IF EXISTS `uni_gov_emergency_actions`;
DROP TABLE IF EXISTS `uni_gov_circulation_votes`;
DROP TABLE IF EXISTS `uni_gov_circulations`;
DROP TABLE IF EXISTS `uni_gov_minute_comments`;
DROP TABLE IF EXISTS `uni_gov_dissents`;
DROP TABLE IF EXISTS `uni_gov_resolutions`;
DROP TABLE IF EXISTS `uni_gov_interests`;
DROP TABLE IF EXISTS `uni_gov_item_papers`;
DROP TABLE IF EXISTS `uni_gov_items`;
DROP TABLE IF EXISTS `uni_gov_attendance`;
DROP TABLE IF EXISTS `uni_gov_meetings`;
DROP TABLE IF EXISTS `uni_gov_body_powers`;
DROP TABLE IF EXISTS `uni_gov_members`;
DROP TABLE IF EXISTS `uni_gov_constitutions`;
DROP TABLE IF EXISTS `uni_gov_bodies`;
DROP TABLE IF EXISTS `uni_gov_matter_types`;
