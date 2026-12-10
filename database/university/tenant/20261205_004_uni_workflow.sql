-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Design approved 2026-12-05 (docs/university/E0_E1_University_Database_Design.html, section G, decision D5).
-- On release: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline).
-- =====================================================================================================
-- @name: University workflow engine: definitions, steps, instances, tasks, actions
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.0
-- @description: Module M4 (decision D5): one engine for institutional approvals (purchase requests, leave of senior staff, budget re-appropriation, affiliation files ...). A definition is a versioned chain of steps for one document type; each step names its approver as a position (resolved at the document's org unit or the nearest ancestor that has it, through uni_user_scopes), a fixed staff member, or an ERP role, and can apply only inside an amount band (DECIMAL, thresholds per university, D11). Submitting a document creates an instance; every approver who must act gets a row in uni_workflow_tasks, so "my pending approvals" is one indexed lookup instead of resolving positions on every page load. uni_workflow_actions is the audit trail: rows are only inserted, and triggers refuse UPDATE and DELETE. Foreign keys everywhere a row exists (E1-Q3): staff and roles RESTRICT (a configured approver or someone with open tasks cannot be removed), uni_positions RESTRICT, uni_org_units RESTRICT; instances, tasks and actions never cascade so history is never lost. Actors may be the school admin login or a staff member, so actor_id + actor_type has no FK (checked by the service). Requires 20261205_003_uni_user_scopes. New tables only.
-- @prerequisites: [{"type":"table_exists","table":"uni_positions"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"staff"},{"type":"table_exists","table":"roles"}]
-- @verify: [{"type":"table_exists","table":"uni_workflow_definitions"},{"type":"table_exists","table":"uni_workflow_steps"},{"type":"table_exists","table":"uni_workflow_instances"},{"type":"table_exists","table":"uni_workflow_tasks"},{"type":"table_exists","table":"uni_workflow_actions"},{"type":"index_exists","table":"uni_workflow_tasks","index":"idx_uwt_inbox"},{"type":"trigger_exists","name":"trg_uwa_no_update"},{"type":"trigger_exists","name":"trg_uwa_no_delete"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_workflow_definitions"},{"type":"table_not_exists","table":"uni_workflow_actions"}]
-- @recovery: Tables use IF NOT EXISTS and the triggers are dropped before being created, so the script is safe to re-run with mode full. Rollback removes all workflow history; only roll back before the university goes live. To clean test data from uni_workflow_actions an operator must drop trg_uwa_no_delete by hand and recreate it afterwards.
-- @up
CREATE TABLE IF NOT EXISTS `uni_workflow_definitions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `code` VARCHAR(40) NOT NULL COMMENT 'e.g. PURCHASE_REQUEST',
    `version` SMALLINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'A changed chain is a new version; running instances keep their version',
    `name` VARCHAR(150) NOT NULL,
    `document_type` VARCHAR(60) NOT NULL COMMENT 'Table or service key of the document, e.g. proc_purchase_request',
    `description` VARCHAR(500) NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Only one active version per code (enforced by the service)',
    `created_by` INT NULL DEFAULT NULL,
    `updated_by` INT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uwd_code_version` (`fk_branchID`, `code`, `version`),
    KEY `idx_uwd_document_active` (`fk_branchID`, `document_type`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Approval chains, versioned per document type (M4).';

CREATE TABLE IF NOT EXISTS `uni_workflow_steps` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `definition_id` INT UNSIGNED NOT NULL,
    `step_no` TINYINT UNSIGNED NOT NULL COMMENT '1, 2, 3 ... in order',
    `name` VARCHAR(150) NOT NULL COMMENT 'e.g. HOD recommendation',
    `approver_type` ENUM('position','staff','role') NOT NULL,
    `position_code` VARCHAR(30) NULL DEFAULT NULL COMMENT 'approver_type = position: uni_positions.code',
    `position_search` ENUM('unit_then_ancestors','university') NOT NULL DEFAULT 'unit_then_ancestors' COMMENT 'Where to find the position holder',
    `staff_id` INT NULL DEFAULT NULL COMMENT 'approver_type = staff: staff.id',
    `role_id` INT NULL DEFAULT NULL COMMENT 'approver_type = role: roles.id (any active staff with that role in scope)',
    `min_amount` DECIMAL(15,2) NULL DEFAULT NULL COMMENT 'Step applies only when amount >= this (NULL = no lower bound)',
    `max_amount` DECIMAL(15,2) NULL DEFAULT NULL COMMENT 'Step applies only when amount <= this (NULL = no upper bound)',
    `approval_rule` ENUM('any_one','all') NOT NULL DEFAULT 'any_one' COMMENT 'When several people hold the approver slot',
    `sla_hours` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'Task is overdue after this; NULL = no deadline',
    `allow_self_approval` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0 = the submitter can never approve their own document',
    `can_return` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Approver may send it back to the submitter for changes',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uws_definition_step` (`definition_id`, `step_no`),
    KEY `idx_uws_position` (`position_code`),
    KEY `idx_uws_staff` (`staff_id`),
    KEY `idx_uws_role` (`role_id`),
    CONSTRAINT `fk_uws_definition` FOREIGN KEY (`definition_id`) REFERENCES `uni_workflow_definitions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uws_position` FOREIGN KEY (`position_code`) REFERENCES `uni_positions` (`code`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uws_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uws_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uws_amount_band` CHECK (`min_amount` IS NULL OR `max_amount` IS NULL OR `min_amount` <= `max_amount`),
    CONSTRAINT `chk_uws_approver` CHECK (
        (`approver_type` = 'position' AND `position_code` IS NOT NULL) OR
        (`approver_type` = 'staff' AND `staff_id` IS NOT NULL) OR
        (`approver_type` = 'role' AND `role_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Steps of an approval chain (M4).';

CREATE TABLE IF NOT EXISTS `uni_workflow_instances` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `definition_id` INT UNSIGNED NOT NULL COMMENT 'The exact version the document started on',
    `document_type` VARCHAR(60) NOT NULL,
    `document_id` INT UNSIGNED NOT NULL,
    `document_ref` VARCHAR(60) NULL DEFAULT NULL COMMENT 'Human number shown in lists, e.g. PR/2026/0012',
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Unit that raised the document; positions are resolved from here',
    `amount` DECIMAL(15,2) NULL DEFAULT NULL,
    `current_step_no` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL once finished',
    `status` ENUM('pending','returned','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    `submitted_by` INT NOT NULL,
    `submitted_by_type` ENUM('admin','staff') NOT NULL,
    `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uwi_document` (`document_type`, `document_id`),
    KEY `idx_uwi_status` (`fk_branchID`, `status`, `submitted_at`),
    KEY `idx_uwi_submitter` (`submitted_by_type`, `submitted_by`, `status`),
    KEY `idx_uwi_definition` (`definition_id`),
    KEY `idx_uwi_org_unit` (`org_unit_id`, `status`),
    CONSTRAINT `fk_uwi_definition` FOREIGN KEY (`definition_id`) REFERENCES `uni_workflow_definitions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uwi_org_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='One approval run of one document (M4). A resubmitted document gets a new instance.';

CREATE TABLE IF NOT EXISTS `uni_workflow_tasks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `instance_id` INT UNSIGNED NOT NULL,
    `step_no` TINYINT UNSIGNED NOT NULL,
    `assignee_staff_id` INT NOT NULL COMMENT 'staff.id resolved when the step started',
    `status` ENUM('open','done','skipped','cancelled') NOT NULL DEFAULT 'open',
    `due_at` DATETIME NULL DEFAULT NULL COMMENT 'From sla_hours',
    `completed_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uwt_assignment` (`instance_id`, `step_no`, `assignee_staff_id`),
    KEY `idx_uwt_inbox` (`assignee_staff_id`, `status`, `due_at`),
    KEY `idx_uwt_overdue` (`status`, `due_at`),
    CONSTRAINT `fk_uwt_instance` FOREIGN KEY (`instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uwt_staff` FOREIGN KEY (`assignee_staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Approval inbox (M4): one row per person who must act on a step.';

CREATE TABLE IF NOT EXISTS `uni_workflow_actions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `instance_id` INT UNSIGNED NOT NULL,
    `step_no` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL for submit / cancel',
    `action` ENUM('submit','approve','reject','return','resubmit','cancel','comment','reassign','escalate') NOT NULL,
    `actor_id` INT NOT NULL COMMENT 'admin or staff id, see actor_type; no FK (two possible tables), checked by the service',
    `actor_type` ENUM('admin','staff','system') NOT NULL,
    `comment` TEXT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `acted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uwa_instance` (`instance_id`, `acted_at`),
    KEY `idx_uwa_actor` (`actor_type`, `actor_id`, `acted_at`),
    CONSTRAINT `fk_uwa_instance` FOREIGN KEY (`instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Approval audit trail (M4). Insert only: triggers refuse UPDATE and DELETE.';

DROP TRIGGER IF EXISTS `trg_uwa_no_update`;
CREATE TRIGGER `trg_uwa_no_update` BEFORE UPDATE ON `uni_workflow_actions` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_workflow_actions is an audit trail: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_uwa_no_delete`;
CREATE TRIGGER `trg_uwa_no_delete` BEFORE DELETE ON `uni_workflow_actions` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'uni_workflow_actions is an audit trail: rows cannot be deleted';
-- @down
DROP TABLE IF EXISTS `uni_workflow_actions`;
DROP TABLE IF EXISTS `uni_workflow_tasks`;
DROP TABLE IF EXISTS `uni_workflow_instances`;
DROP TABLE IF EXISTS `uni_workflow_steps`;
DROP TABLE IF EXISTS `uni_workflow_definitions`;
