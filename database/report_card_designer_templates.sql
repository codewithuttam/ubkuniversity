-- ===========================================================
-- Report Card Studio - template designer storage.
-- Run once per tenant school_* database (and against the
-- new-school provisioning template). Not auto-applied.
--
-- Backs api/reportcard/designer/templates* (see
-- docs/api/REPORT_CARD_DESIGNER_TEMPLATE_API.md). Additive only - it does
-- not touch marksheet_template / assign_templete / exammgmt_report_templates.
--
-- layout_json holds the full designer template object exactly as the
-- frontend sends it (elements, tableConfigs, ... are opaque to the server).
-- The other columns are denormalised copies used for listing, filtering
-- and uniqueness checks.
--
-- Rollback: database/report_card_designer_templates_rollback.sql
-- ===========================================================

CREATE TABLE IF NOT EXISTS report_card_designer_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    -- Public id used in URLs and in the template object ("id"/"templateId").
    template_uuid CHAR(36) NOT NULL,
    fk_branch_id INT NOT NULL,

    template_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    grading_system VARCHAR(100) NULL,

    page_width INT UNSIGNED NOT NULL,
    page_height INT UNSIGNED NOT NULL,
    orientation ENUM('portrait', 'landscape') NOT NULL DEFAULT 'portrait',
    primary_color CHAR(7) NOT NULL,
    accent_color CHAR(7) NOT NULL,
    font_family VARCHAR(100) NOT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',

    -- Up to 16 MB; the API caps request bodies at 2 MB.
    layout_json MEDIUMTEXT NOT NULL,

    -- Optimistic-locking counter, bumped on every save.
    version INT UNSIGNED NOT NULL DEFAULT 1,

    -- Taken from the JWT, never from the request body.
    created_by_id INT NOT NULL,
    created_by_type ENUM('admin', 'staff') NOT NULL,
    updated_by_id INT NULL,
    updated_by_type ENUM('admin', 'staff') NULL,

    -- Soft delete: the row is kept so report cards generated from it stay
    -- reproducible; deleted rows are invisible to every endpoint.
    deleted_at DATETIME NULL,
    deleted_by_id INT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_rcdt_uuid (template_uuid),
    KEY idx_rcdt_branch_list (fk_branch_id, deleted_at, status, updated_at),
    KEY idx_rcdt_branch_name (fk_branch_id, template_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
