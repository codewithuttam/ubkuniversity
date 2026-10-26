-- Hostel Management Module — Phase 3
-- Data seed only (no schema change) into the EXISTING account_ledgers
-- table, exactly mirroring how the Asset module added AST-FIXED /
-- AST-ACCDEP / EXP-DEPR / ITC-AST: new rows keyed by a unique `code`,
-- referencing existing account_groups. No existing ledger row is
-- modified. Uses INSERT ... WHERE NOT EXISTS so this file is safe to
-- re-run.
INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 18, 'Hostel Admission Fee', 'HST-ADM', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-ADM');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 18, 'Hostel Fee', 'HST-FEE', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-FEE');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 18, 'Hostel Mess Fee', 'HST-MESS', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-MESS');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 14, 'Hostel Security Deposit Payable', 'HST-DEP', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-DEP');

INSERT INTO account_ledgers (group_id, name, code, opening_balance, opening_balance_type, is_system, branch_id, status)
SELECT 6, 'Hostel Deposit Forfeiture Income', 'HST-DEDN', 0.00, 'Dr', 1, 1, 'active'
WHERE NOT EXISTS (SELECT 1 FROM account_ledgers WHERE code = 'HST-DEDN');
