-- Rollback for database/report_card_designer_templates.sql.
-- DESTRUCTIVE: drops every designed report-card template for the tenant.
-- Back the table up first if it holds real data.

DROP TABLE IF EXISTS report_card_designer_templates;
