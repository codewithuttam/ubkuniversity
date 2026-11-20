-- ---------------------------------------------------------
-- Subject-wise (lecture-wise) student attendance
-- Version: 2026_11_20_001
--
-- New, separate tables. The existing daily attendance
-- (student_attendences) and the old unused sub_wise_attendance table are
-- NOT touched. Lectures come from the timetable (timetable_master +
-- timetable_details); extra lectures (not in the timetable) are stored
-- with lecture_type = 'extra'.
--
-- Why the lecture row copies subject / teacher / time:
--   TimetableService deletes and re-inserts every timetable_details row on
--   each save, so timetable_details.id is not stable. A lecture is
--   identified by (branch, session, class, section, date, order_no) and
--   keeps a snapshot of what was taught; timetable_detail_id is only a
--   reference to the slot that was used when it was marked. Extra lectures
--   get order_no 1001, 1002, ... for their date.
--
-- Written / read by:
--   api/subject_attendance/*  (SubjectAttendanceService)
--   exammgmt report cards     (attendance_mode = 'lecture')
--   StudentPermanentDeleteService (removes a student's detail rows)
--
-- Semesters live in database/academic_terms_migration.sql (optional; the
-- term_id filter answers 503 until it is run).
--
-- Run once per tenant database, after a backup:
--   mysql -u<user> -p <tenant_schema> < database/subject_wise_attendance_migration.sql
-- Also run it on `rawdatabase` so newly provisioned schools get the tables.
-- Re-runnable. Until it is run, the api/subject_attendance endpoints answer
-- 503 and nothing else changes.
--
-- Rollback (deletes all subject-wise attendance):
--   DROP TABLE IF EXISTS subject_attendance_details;
--   DROP TABLE IF EXISTS subject_attendance_master;
--   DROP TABLE IF EXISTS subject_attendance_substitutes;
--   -- only if no exam uses it:
--   ALTER TABLE exammgmt_exams MODIFY attendance_mode ENUM('none','auto','manual') NOT NULL DEFAULT 'none';
-- ---------------------------------------------------------

-- One row per lecture that was held and marked.
CREATE TABLE IF NOT EXISTS subject_attendance_master (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    session_id INT NOT NULL,
    class_id INT NOT NULL,
    section_id INT NOT NULL,
    subject_id INT NOT NULL,
    -- regular = a timetable slot, extra = added outside the timetable
    lecture_type ENUM('regular', 'extra') NOT NULL DEFAULT 'regular',
    -- teacher who took the lecture (timetable teacher, or the substitute)
    teacher_id INT NULL DEFAULT NULL,
    -- timetable teacher when a substitute took the lecture
    substitute_for_teacher_id INT NULL DEFAULT NULL,

    attendance_date DATE NOT NULL,
    day_name VARCHAR(12) NOT NULL,
    order_no INT NOT NULL,
    time_from TIME NOT NULL,
    time_to TIME NOT NULL,
    room_no VARCHAR(50) NULL DEFAULT NULL,
    -- timetable_details.id used when marking (reference only, see header)
    timetable_detail_id INT NULL DEFAULT NULL,

    -- optional: what was taught in this lecture
    topic VARCHAR(255) NULL DEFAULT NULL,

    -- counters, refreshed on every save
    total_students INT NOT NULL DEFAULT 0,
    present_count INT NOT NULL DEFAULT 0,
    absent_count INT NOT NULL DEFAULT 0,

    -- who marked: admin = branch admin / web staff / principal, teacher = teacher app
    marked_by_type VARCHAR(10) NOT NULL,
    marked_by_id INT NOT NULL,
    updated_by_type VARCHAR(10) NULL DEFAULT NULL,
    updated_by_id INT NULL DEFAULT NULL,

    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (id),
    UNIQUE KEY uq_sam_lecture (fk_branchID, session_id, class_id, section_id, attendance_date, order_no),
    KEY idx_sam_teacher_date (fk_branchID, teacher_id, attendance_date),
    KEY idx_sam_class_date (fk_branchID, session_id, class_id, section_id, attendance_date),
    KEY idx_sam_subject (fk_branchID, session_id, class_id, section_id, subject_id, attendance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per student per lecture. subject / date / class are copied from
-- the master row so the percentage reports need no join.
CREATE TABLE IF NOT EXISTS subject_attendance_details (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    master_id INT UNSIGNED NOT NULL,
    fk_branchID INT NOT NULL,
    session_id INT NOT NULL,
    class_id INT NOT NULL,
    section_id INT NOT NULL,
    subject_id INT NOT NULL,
    attendance_date DATE NOT NULL,

    student_session_id INT NOT NULL,
    student_id INT NOT NULL,

    -- code from config/subject_attendance.php: P | A | L | LV | OD
    status VARCHAR(3) NOT NULL,
    remark VARCHAR(255) NULL DEFAULT NULL,

    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (id),
    UNIQUE KEY uq_sad_master_student (master_id, student_session_id),
    KEY idx_sad_student_subject (student_session_id, subject_id, attendance_date),
    KEY idx_sad_class_subject (fk_branchID, session_id, class_id, section_id, subject_id, attendance_date),
    KEY idx_sad_student (student_id, session_id, attendance_date),
    CONSTRAINT fk_sad_master FOREIGN KEY (master_id)
        REFERENCES subject_attendance_master (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Substitute teacher for one timetable lecture on one date. Keyed like a
-- lecture (class, section, date, order_no) because timetable_details ids
-- are not stable.
CREATE TABLE IF NOT EXISTS subject_attendance_substitutes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    fk_branchID INT NOT NULL,
    session_id INT NOT NULL,
    class_id INT NOT NULL,
    section_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    order_no INT NOT NULL,
    -- snapshot of the slot when the substitute was assigned
    subject_id INT NOT NULL,
    time_from TIME NOT NULL,
    time_to TIME NOT NULL,
    timetable_detail_id INT NULL DEFAULT NULL,

    original_teacher_id INT NULL DEFAULT NULL,
    substitute_teacher_id INT NOT NULL,
    reason VARCHAR(255) NULL DEFAULT NULL,

    created_by_type VARCHAR(10) NOT NULL,
    created_by_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (id),
    UNIQUE KEY uq_sas_lecture (fk_branchID, session_id, class_id, section_id, attendance_date, order_no),
    KEY idx_sas_substitute (fk_branchID, substitute_teacher_id, attendance_date),
    KEY idx_sas_date (fk_branchID, attendance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Report cards (exam module): new attendance_mode 'lecture' = lectures
-- attended / held from subject_attendance_details. Only when the exam
-- module is installed and the value is missing.
SET @sa_exam_alter = (
    SELECT IF(
        COUNT(*) = 1 AND MAX(COLUMN_TYPE) NOT LIKE '%''lecture''%',
        'ALTER TABLE exammgmt_exams MODIFY attendance_mode ENUM(''none'',''auto'',''manual'',''lecture'') NOT NULL DEFAULT ''none''',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exammgmt_exams' AND COLUMN_NAME = 'attendance_mode'
);
PREPARE sa_exam_stmt FROM @sa_exam_alter;
EXECUTE sa_exam_stmt;
DEALLOCATE PREPARE sa_exam_stmt;
