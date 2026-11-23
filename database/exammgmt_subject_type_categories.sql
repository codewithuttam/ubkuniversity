-- ===========================================================
-- Exam Management: exammgmt_exam_subjects.subject_type now uses the
-- subject categories (Main, skill_based, Additional, co_scholastic,
-- extra_curricular_activities) instead of ENUM('major', 'minor').
--
-- Run once per tenant school_* database that already has the
-- exammgmt tables (and the new-school template, if it was built from
-- the old exammgmt_module.sql). Safe to re-run.
-- ===========================================================

ALTER TABLE exammgmt_exam_subjects
    MODIFY subject_type VARCHAR(40) NOT NULL DEFAULT 'Main';

UPDATE exammgmt_exam_subjects SET subject_type = 'Main' WHERE subject_type = 'major';
UPDATE exammgmt_exam_subjects SET subject_type = 'Additional' WHERE subject_type = 'minor';
