-- Additive production migration. Back up the database and run once in a maintenance window.
-- Do not run database/schema.sql on an existing installation.

ALTER TABLE gifts
    ADD COLUMN deleted_at DATETIME NULL AFTER display_order,
    DROP INDEX idx_gifts_wheel,
    ADD INDEX idx_gifts_wheel (active, deleted_at, display_order);

ALTER TABLE locations
    ADD COLUMN deleted_at DATETIME NULL AFTER probability_rules_override,
    DROP INDEX idx_locations_active_name,
    ADD INDEX idx_locations_active_name (active, deleted_at, name);

INSERT INTO settings (setting_key, setting_value, updated_at)
VALUES ('campaign_reset_lock', '0', NOW())
ON DUPLICATE KEY UPDATE setting_key = VALUES(setting_key);
