-- =====================================================================================================
-- DRAFT — NOT APPLIED. Waiting for owner approval of decisions D1-D3 (docs/university/E0_E1_University_Database_Design.html).
-- On approval: copy to easy_erp_admin/database/central-migrations/ and run: php index.php cli/CentralMigrate up
-- =====================================================================================================
-- @name: schools.erp_type: add 'university'
-- @description: Appends 'university' to the schools.erp_type ENUM so a tenant can be created as a university (decision D3). Appending at the end keeps 'school' (1), 'class' (2), 'college' (3) and every stored value unchanged; NOT NULL / no default is kept exactly, so rows inserted without erp_type still get 'school'. MySQL 8 applies it as a metadata-only change (ALGORITHM=INSTANT refuses instead of copying the table). Same pattern as 20261030_027_schools_erp_type_college. Tenant side: 20261205_001_erp_branch_erp_type_university.sql.
-- @up
ALTER TABLE `schools` MODIFY `erp_type` ENUM('school','class','college','university') NOT NULL, ALGORITHM=INSTANT;
