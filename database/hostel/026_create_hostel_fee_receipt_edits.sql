-- Hostel Management Module - receipt edit audit
-- One row per edit of a hostel fee receipt (POST api/hostel/HostelFee/editReceipt,
-- Google Authenticator protected). old_values / new_values hold the receipt
-- fields before and after; the linked accounting voucher change is logged
-- separately in account_transaction_logs (action UPDATE).
CREATE TABLE IF NOT EXISTS `hostel_fee_receipt_edits` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `fk_branchID` int NOT NULL,
  `receipt_id` int unsigned NOT NULL,
  `fee_transaction_id` int unsigned NOT NULL,
  `reason` varchar(500) NOT NULL,
  `old_values` json NOT NULL,
  `new_values` json NOT NULL,
  `voucher_id` int DEFAULT NULL,
  `edited_by` int NOT NULL,
  `edited_by_type` enum('admin','staff') NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_branch_receipt` (`fk_branchID`,`receipt_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
