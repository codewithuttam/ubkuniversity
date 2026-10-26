-- ---------------------------------------------------------
-- coscholastic_marks: absent option
-- Description: Lets a student be marked Absent per co-scholastic skill.
--
-- Written by:
--   POST api/exam/exam/assignCoscholasticMarks
--   POST api/staff/teacherAPP/ExamDetails/assignCoscholasticMarks
--   payload mark: {"skill_id":"22","type":"marks","value":"AB","full_marks":35,"status":"Absent"}
--
-- Absent row  -> status = 'Absent', marks = NULL, marks_grade_id = NULL
-- Present row -> status = 'Present', marks / marks_grade_id as before
--
-- Changes (each step is skipped if already applied, safe to re-run):
--   1. add `marks` DECIMAL(10,2) NULL (marks-type skills; missing on most tenants)
--   2. make `marks_grade_id` NULLable (absent rows have no grade)
--   3. add `status` ENUM('Present','Absent') NOT NULL DEFAULT 'Present'
--   4. every existing row (marks already given) is set to 'Present'
--
-- Run once per tenant database (MySQL 8).
-- ---------------------------------------------------------

-- 1. marks column
SET @col_exists := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'coscholastic_marks' AND column_name = 'marks');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE coscholastic_marks ADD COLUMN marks DECIMAL(10,2) NULL DEFAULT NULL AFTER marks_grade_id',
    'SELECT ''marks column already exists''');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. marks_grade_id nullable
ALTER TABLE coscholastic_marks MODIFY COLUMN marks_grade_id INT NULL DEFAULT NULL;

-- 3. status column
SET @col_exists := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'coscholastic_marks' AND column_name = 'status');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE coscholastic_marks ADD COLUMN status ENUM(''Present'',''Absent'') NOT NULL DEFAULT ''Present'' AFTER marks',
    'SELECT ''status column already exists''');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. existing marks -> Present
UPDATE coscholastic_marks SET status = 'Present' WHERE status IS NULL OR status = '';
