-- New submenu: Report > Student Report
-- Run once per tenant (school) database. Safe to re-run: inserts only when
-- the menu_key is not there yet.
--
-- Branch admin sees it automatically (all Active submenus). Staff roles get
-- it from Settings > Role Permission like any other submenu.
--
-- Note: path "Report/StudentReport" / key "StudentReport" is already used by
-- the existing "Admission report" submenu, so this one uses StudentListReport.

INSERT INTO `submenu` (`name`, `path`, `menu_key`, `icons`, `parent_id`, `dashboard_show`, `status`)
SELECT 'Student Report', 'Report/StudentListReport', 'StudentListReport', 'studentdetails.png', m.menu_id, 'YES', 'Active'
FROM `menus` m
WHERE m.path = 'Report'
  AND NOT EXISTS (SELECT 1 FROM `submenu` s WHERE s.menu_key = 'StudentListReport')
LIMIT 1;

-- Check:
-- SELECT * FROM submenu WHERE menu_key = 'StudentListReport';

-- Rollback:
-- DELETE FROM submenu_permission WHERE sub_menu_id = (SELECT submenu_id FROM submenu WHERE menu_key = 'StudentListReport');
-- DELETE FROM submenu WHERE menu_key = 'StudentListReport';
