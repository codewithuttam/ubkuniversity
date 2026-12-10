-- =====================================================================================================
-- DRAFT — NOT REGISTERED. Owner decision 2026-12-09: university vendors reuse the existing `vendor` table (no second vendor master).
-- On approval: copy without this header to easy_erp_admin/database/migrations/ and register it in the Migration Manager (include_baseline), after 20261208_011.
-- =====================================================================================================
-- @name: University vendor management: profile, contacts, addresses, bank accounts, documents, verifications, blacklist, ratings, complaints
-- @module: ERP
-- @type: schema
-- @risk: low
-- @release: university-1.7
-- @description: Module M7 (finance phase E5). The existing vendor table stays the one identity row for every vendor, so products, expenses, asset purchases, asset maintenance and asset disposals keep pointing at the same vendor.id, and the school vendor screen (api/accounts/vendor) works exactly as before. The vendor table is NOT altered: name, business name, email, phone, GSTIN (vendor.gst) and the one-line address stay in it and remain the single source for those values. University-only data lives in child tables keyed to vendor.id. uni_vendor_profiles (one row per vendor that the university manages): vendor code, legal type, PAN, GeM seller ID, MSME / Udyam details for the 45-day payment rule, TDS section, payment terms, approval status through the M4 chain uni_vendor_approval. uni_vendor_contacts and uni_vendor_addresses (several per vendor, GST state code). uni_vendor_bank_accounts (account number stored only encrypted, plus last 4 digits and a keyed hash for duplicate detection; verification status). uni_vendor_documents (path + SHA-256, validity date). uni_vendor_verifications (PAN / GSTIN / bank / MSME / document checks, insert only). uni_vendor_blacklist (debarment with period, through the M4 chain uni_vendor_blacklist). uni_vendor_ratings (per purchase order / goods receipt later in M8, or manual). uni_vendor_complaints. A vendor with a university profile cannot be deleted (RESTRICT); a school vendor without one is unaffected. Real foreign keys everywhere a row exists; actors (admin login or staff) have no FK, as in M4. New tables only.
-- @prerequisites: [{"type":"table_exists","table":"vendor"},{"type":"table_exists","table":"uni_org_units"},{"type":"table_exists","table":"uni_workflow_instances"}]
-- @verify: [{"type":"table_exists","table":"uni_vendor_profiles"},{"type":"table_exists","table":"uni_vendor_contacts"},{"type":"table_exists","table":"uni_vendor_addresses"},{"type":"table_exists","table":"uni_vendor_bank_accounts"},{"type":"table_exists","table":"uni_vendor_documents"},{"type":"table_exists","table":"uni_vendor_verifications"},{"type":"table_exists","table":"uni_vendor_blacklist"},{"type":"table_exists","table":"uni_vendor_ratings"},{"type":"table_exists","table":"uni_vendor_complaints"},{"type":"index_exists","table":"uni_vendor_profiles","index":"uk_uvp_vendor"},{"type":"index_exists","table":"uni_vendor_bank_accounts","index":"idx_uvb_hash"}]
-- @rollback_verify: [{"type":"table_not_exists","table":"uni_vendor_profiles"},{"type":"table_not_exists","table":"uni_vendor_contacts"},{"type":"table_not_exists","table":"uni_vendor_addresses"},{"type":"table_not_exists","table":"uni_vendor_bank_accounts"},{"type":"table_not_exists","table":"uni_vendor_documents"},{"type":"table_not_exists","table":"uni_vendor_verifications"},{"type":"table_not_exists","table":"uni_vendor_blacklist"},{"type":"table_not_exists","table":"uni_vendor_ratings"},{"type":"table_not_exists","table":"uni_vendor_complaints"}]
-- @recovery: Every statement is CREATE TABLE IF NOT EXISTS, so a failed run can be retried in full. Rollback drops only the nine uni_vendor_* tables; the vendor rows and everything that points at them stay as they are. Roll back 012 before 011.
-- @up
CREATE TABLE IF NOT EXISTS `uni_vendor_profiles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `vendor_id` INT NOT NULL COMMENT 'Existing vendor.id (RESTRICT); one university profile per vendor',
    `vendor_code` VARCHAR(30) NOT NULL COMMENT 'From uni_number_series key vendor',
    `org_unit_id` INT UNSIGNED NOT NULL COMMENT 'Unit that registered the vendor; approvers are resolved from here',
    `legal_type` ENUM('individual','proprietorship','partnership','llp','private_company','public_company','trust_society','government','psu','other') NOT NULL DEFAULT 'proprietorship',
    `supply_type` ENUM('goods','services','works','goods_services') NOT NULL DEFAULT 'goods',
    `pan` CHAR(10) NULL DEFAULT NULL COMMENT 'Upper case; duplicate check per branch',
    `cin_llpin` VARCHAR(21) NULL DEFAULT NULL COMMENT 'Full CIN / LLPIN (vendor.cin_number is INT and cannot hold it)',
    `gem_seller_id` VARCHAR(40) NULL DEFAULT NULL,
    `msme_category` ENUM('none','micro','small','medium') NOT NULL DEFAULT 'none',
    `udyam_number` VARCHAR(19) NULL DEFAULT NULL COMMENT 'UDYAM-XX-00-0000000',
    `msme_valid_till` DATE NULL DEFAULT NULL,
    `tds_section` VARCHAR(10) NULL DEFAULT NULL COMMENT 'e.g. 194C, 194J',
    `payment_terms_days` SMALLINT UNSIGNED NOT NULL DEFAULT 30 COMMENT 'Capped at 45 for micro / small (MSMED Act s.15) by the service',
    `status` ENUM('draft','in_approval','approved','rejected','suspended','blacklisted','inactive') NOT NULL DEFAULT 'draft',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Latest M4 instance (uni_vendor_approval)',
    `approved_at` DATETIME NULL DEFAULT NULL,
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uvp_vendor` (`vendor_id`),
    UNIQUE KEY `uk_uvp_code` (`fk_branchID`, `vendor_code`),
    KEY `idx_uvp_status` (`fk_branchID`, `status`),
    KEY `idx_uvp_pan` (`fk_branchID`, `pan`),
    KEY `idx_uvp_msme` (`fk_branchID`, `msme_category`),
    KEY `idx_uvp_org_unit` (`org_unit_id`),
    KEY `idx_uvp_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uvp_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uvp_org_unit` FOREIGN KEY (`org_unit_id`) REFERENCES `uni_org_units` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uvp_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uvp_pan` CHECK (`pan` IS NULL OR `pan` REGEXP '^[A-Z]{5}[0-9]{4}[A-Z]$'),
    CONSTRAINT `chk_uvp_msme` CHECK (`msme_category` = 'none' OR `udyam_number` IS NOT NULL),
    CONSTRAINT `chk_uvp_approved` CHECK (`status` NOT IN ('approved','suspended','blacklisted') OR `approved_at` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='University data of an existing vendor row (M7); the vendor table itself is not changed.';

CREATE TABLE IF NOT EXISTS `uni_vendor_contacts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vendor_id` INT NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `designation` VARCHAR(80) NULL DEFAULT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `phone` VARCHAR(20) NULL DEFAULT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uvc_vendor` (`vendor_id`, `is_primary`),
    CONSTRAINT `fk_uvc_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Contact people of a vendor (M7).';

CREATE TABLE IF NOT EXISTS `uni_vendor_addresses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vendor_id` INT NOT NULL,
    `address_type` ENUM('registered','billing','shipping','branch') NOT NULL DEFAULT 'registered',
    `line1` VARCHAR(200) NOT NULL,
    `line2` VARCHAR(200) NULL DEFAULT NULL,
    `city` VARCHAR(80) NOT NULL,
    `district` VARCHAR(80) NULL DEFAULT NULL,
    `state_code` CHAR(2) NOT NULL COMMENT 'GST state code, e.g. 27; decides CGST+SGST or IGST',
    `pincode` CHAR(6) NULL DEFAULT NULL,
    `country` CHAR(2) NOT NULL DEFAULT 'IN',
    `gstin` CHAR(15) NULL DEFAULT NULL COMMENT 'Only when this place has its own GST registration',
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uva_vendor` (`vendor_id`, `address_type`),
    KEY `idx_uva_gstin` (`gstin`),
    CONSTRAINT `fk_uva_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_uva_pincode` CHECK (`pincode` IS NULL OR `pincode` REGEXP '^[1-9][0-9]{5}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Structured addresses of a vendor (M7); the primary one is also written to vendor.address.';

CREATE TABLE IF NOT EXISTS `uni_vendor_bank_accounts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vendor_id` INT NOT NULL,
    `account_holder` VARCHAR(150) NOT NULL,
    `account_number_enc` VARBINARY(512) NOT NULL COMMENT 'Encrypted; never stored in plain text here',
    `account_last4` CHAR(4) NOT NULL COMMENT 'For masked display XXXXXX1234',
    `account_hash` CHAR(64) NOT NULL COMMENT 'Keyed hash of the number for duplicate detection',
    `ifsc` CHAR(11) NOT NULL,
    `bank_name` VARCHAR(100) NULL DEFAULT NULL,
    `branch_name` VARCHAR(100) NULL DEFAULT NULL,
    `account_type` ENUM('current','savings','cash_credit','overdraft','other') NOT NULL DEFAULT 'current',
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `verification_status` ENUM('unverified','verified','failed') NOT NULL DEFAULT 'unverified',
    `verified_by` INT NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uvb_vendor` (`vendor_id`, `status`, `is_primary`),
    KEY `idx_uvb_hash` (`account_hash`),
    CONSTRAINT `fk_uvb_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uvb_ifsc` CHECK (`ifsc` REGEXP '^[A-Z]{4}0[A-Z0-9]{6}$'),
    CONSTRAINT `chk_uvb_verified` CHECK (`verification_status` = 'unverified' OR `verified_at` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bank accounts of a vendor (M7), masked; payments later read the verified primary account.';

CREATE TABLE IF NOT EXISTS `uni_vendor_documents` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vendor_id` INT NOT NULL,
    `doc_type` ENUM('pan','gst_certificate','msme_certificate','cancelled_cheque','incorporation','trade_licence','iso_certificate','oem_authorisation','other') NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `valid_till` DATE NULL DEFAULT NULL,
    `status` ENUM('pending','accepted','rejected','superseded') NOT NULL DEFAULT 'pending',
    `uploaded_by` INT NOT NULL,
    `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uvd_vendor` (`vendor_id`, `doc_type`, `status`),
    KEY `idx_uvd_expiry` (`valid_till`),
    CONSTRAINT `fk_uvd_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Vendor documents (M7); files outside the web root, path + SHA-256 here.';

CREATE TABLE IF NOT EXISTS `uni_vendor_verifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vendor_id` INT NOT NULL,
    `check_type` ENUM('pan','gstin','bank','msme','documents','duplicate','manual') NOT NULL,
    `result` ENUM('pass','fail','warning') NOT NULL,
    `reference` VARCHAR(120) NULL DEFAULT NULL COMMENT 'e.g. the other vendor id found by the duplicate check',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `checked_by` INT NOT NULL,
    `checked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uvv_vendor` (`vendor_id`, `checked_at`),
    CONSTRAINT `fk_uvv_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Verification log of a vendor (M7); rows are only inserted.';

CREATE TABLE IF NOT EXISTS `uni_vendor_blacklist` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `vendor_id` INT NOT NULL,
    `reason` VARCHAR(1000) NOT NULL,
    `order_reference` VARCHAR(120) NULL DEFAULT NULL COMMENT 'Office order / committee decision',
    `from_date` DATE NOT NULL,
    `to_date` DATE NULL DEFAULT NULL COMMENT 'NULL = until lifted',
    `status` ENUM('in_approval','active','rejected','lifted','expired') NOT NULL DEFAULT 'in_approval',
    `workflow_instance_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'M4 instance (uni_vendor_blacklist)',
    `created_by` INT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `lifted_by` INT NULL DEFAULT NULL,
    `lifted_at` DATETIME NULL DEFAULT NULL,
    `lift_reason` VARCHAR(500) NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_uvbl_vendor` (`vendor_id`, `status`),
    KEY `idx_uvbl_branch` (`fk_branchID`, `status`, `from_date`),
    KEY `idx_uvbl_workflow` (`workflow_instance_id`),
    CONSTRAINT `fk_uvbl_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_uvbl_workflow` FOREIGN KEY (`workflow_instance_id`) REFERENCES `uni_workflow_instances` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uvbl_dates` CHECK (`to_date` IS NULL OR `to_date` >= `from_date`),
    CONSTRAINT `chk_uvbl_lifted` CHECK (`status` <> 'lifted' OR (`lifted_at` IS NOT NULL AND `lift_reason` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Blacklisting / debarment of a vendor (M7), approved through M4; history is kept.';

CREATE TABLE IF NOT EXISTS `uni_vendor_ratings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vendor_id` INT NOT NULL,
    `source_type` ENUM('manual','purchase_order','goods_receipt','service_acceptance') NOT NULL DEFAULT 'manual',
    `source_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'proc_* row id once M8 exists; NULL for manual',
    `quality` TINYINT UNSIGNED NOT NULL,
    `delivery` TINYINT UNSIGNED NOT NULL,
    `service` TINYINT UNSIGNED NOT NULL,
    `overall` DECIMAL(3,2) NOT NULL COMMENT 'Average of the three, set by the service',
    `remarks` VARCHAR(500) NULL DEFAULT NULL,
    `rated_by` INT NOT NULL,
    `rated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uvr_source` (`vendor_id`, `source_type`, `source_id`),
    KEY `idx_uvr_vendor` (`vendor_id`, `rated_at`),
    CONSTRAINT `fk_uvr_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uvr_scores` CHECK (`quality` BETWEEN 1 AND 5 AND `delivery` BETWEEN 1 AND 5 AND `service` BETWEEN 1 AND 5 AND `overall` BETWEEN 1 AND 5),
    CONSTRAINT `chk_uvr_source` CHECK ((`source_type` = 'manual') = (`source_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Vendor performance ratings (M7); one per purchase order / receipt.';

CREATE TABLE IF NOT EXISTS `uni_vendor_complaints` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fk_branchID` INT NOT NULL,
    `vendor_id` INT NOT NULL,
    `complaint_no` VARCHAR(30) NOT NULL,
    `subject` VARCHAR(200) NOT NULL,
    `details` TEXT NOT NULL,
    `severity` ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
    `status` ENUM('open','under_review','resolved','closed') NOT NULL DEFAULT 'open',
    `resolution` VARCHAR(1000) NULL DEFAULT NULL,
    `raised_by` INT NOT NULL,
    `raised_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_by` INT NULL DEFAULT NULL,
    `resolved_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uvcm_no` (`fk_branchID`, `complaint_no`),
    KEY `idx_uvcm_vendor` (`vendor_id`, `status`),
    CONSTRAINT `fk_uvcm_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_uvcm_resolved` CHECK (`status` NOT IN ('resolved','closed') OR (`resolved_at` IS NOT NULL AND `resolution` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Complaints against a vendor (M7).';

-- @down
DROP TABLE IF EXISTS `uni_vendor_complaints`;
DROP TABLE IF EXISTS `uni_vendor_ratings`;
DROP TABLE IF EXISTS `uni_vendor_blacklist`;
DROP TABLE IF EXISTS `uni_vendor_verifications`;
DROP TABLE IF EXISTS `uni_vendor_documents`;
DROP TABLE IF EXISTS `uni_vendor_bank_accounts`;
DROP TABLE IF EXISTS `uni_vendor_addresses`;
DROP TABLE IF EXISTS `uni_vendor_contacts`;
DROP TABLE IF EXISTS `uni_vendor_profiles`;
