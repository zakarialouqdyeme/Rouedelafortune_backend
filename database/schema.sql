SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS admin_audit_logs;
DROP TABLE IF EXISTS fixed_batch_positions;
DROP TABLE IF EXISTS fixed_batches;
DROP TABLE IF EXISTS spin_awards;
DROP TABLE IF EXISTS receipts;
DROP TABLE IF EXISTS gift_probability_rules;
DROP TABLE IF EXISTS winners;
DROP TABLE IF EXISTS spins;
DROP TABLE IF EXISTS participations;
DROP TABLE IF EXISTS gift_daily_stock;
DROP TABLE IF EXISTS devices;
DROP TABLE IF EXISTS participants;
DROP TABLE IF EXISTS gifts;
DROP TABLE IF EXISTS locations;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS admins;

CREATE TABLE admins (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(191) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin','admin','staff') NOT NULL DEFAULT 'staff',
    active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_admins_email (email),
    KEY idx_admins_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(120) NOT NULL,
    setting_value TEXT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE locations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    slug VARCHAR(191) NOT NULL,
    web_link_code VARCHAR(64) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    distribution_mode_override ENUM('random_probability','fixed_quota') NULL,
    probability_rules_override TINYINT(1) NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_locations_slug (slug),
    UNIQUE KEY uq_locations_web_link_code (web_link_code),
    KEY idx_locations_active_name (active,deleted_at,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gifts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    image_path VARCHAR(255) NULL,
    probability_weight INT UNSIGNED NOT NULL DEFAULT 1,
    is_no_prize TINYINT(1) NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1,
    display_order INT NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_gifts_wheel (active, deleted_at, display_order),
    CONSTRAINT chk_gift_weight CHECK (probability_weight > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gift_probability_rules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location_id BIGINT UNSIGNED NULL,
    gift_id BIGINT UNSIGNED NOT NULL,
    campaign_role ENUM('guaranteed','bonus','disabled') NOT NULL DEFAULT 'disabled',
    numerator INT UNSIGNED NOT NULL DEFAULT 0,
    denominator INT UNSIGNED NOT NULL DEFAULT 1,
    active TINYINT(1) NOT NULL DEFAULT 0,
    scope_location_id BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(location_id,0)) STORED,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_probability_scope_gift (scope_location_id,gift_id),
    KEY idx_probability_location (location_id),
    KEY idx_probability_gift (gift_id),
    CONSTRAINT fk_probability_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_probability_gift FOREIGN KEY (gift_id) REFERENCES gifts(id) ON DELETE RESTRICT,
    CONSTRAINT chk_probability_fraction CHECK (numerator <= denominator AND denominator > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE participants (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    phone_original VARCHAR(50) NOT NULL,
    phone_normalized VARCHAR(20) NOT NULL,
    email VARCHAR(191) NULL,
    external_reference VARCHAR(191) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_participants_phone (phone_normalized),
    KEY idx_participants_name (full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE devices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_uuid VARCHAR(191) NOT NULL,
    name VARCHAR(120) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    last_seen_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_devices_uuid (device_uuid),
    KEY idx_devices_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gift_daily_stock (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gift_id BIGINT UNSIGNED NOT NULL,
    location_id BIGINT UNSIGNED NULL,
    stock_date DATE NOT NULL,
    initial_stock INT UNSIGNED NOT NULL DEFAULT 0,
    remaining_stock INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_location_gift_stock_date (location_id, gift_id, stock_date),
    KEY idx_stock_gift (gift_id),
    KEY idx_stock_date (stock_date),
    CONSTRAINT fk_stock_gift FOREIGN KEY (gift_id) REFERENCES gifts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_remaining CHECK (remaining_stock <= initial_stock)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE participations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    participant_id BIGINT UNSIGNED NOT NULL,
    phone_normalized VARCHAR(20) NOT NULL,
    status ENUM('reserved','completed','cancelled') NOT NULL DEFAULT 'reserved',
    device_id BIGINT UNSIGNED NULL,
    location_id BIGINT UNSIGNED NULL,
    reserved_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    active_phone VARCHAR(20) GENERATED ALWAYS AS (CASE WHEN status IN ('reserved','completed') THEN phone_normalized ELSE NULL END) STORED,
    UNIQUE KEY uq_participations_active_phone (active_phone),
    KEY idx_participations_phone (phone_normalized),
    KEY idx_participations_status_date (status, created_at),
    CONSTRAINT fk_participation_participant FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_participation_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE SET NULL,
    CONSTRAINT fk_participation_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE receipts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_id CHAR(32) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    private_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(32) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    phone_normalized VARCHAR(20) NOT NULL,
    location_id BIGINT UNSIGNED NOT NULL,
    participation_id BIGINT UNSIGNED NULL,
    device_uuid VARCHAR(191) NULL,
    request_ip_hash CHAR(64) NULL,
    status ENUM('pending','claimed','expired') NOT NULL DEFAULT 'pending',
    expires_at DATETIME NOT NULL,
    uploaded_at DATETIME NOT NULL,
    claimed_at DATETIME NULL,
    UNIQUE KEY uq_receipts_public_id (public_id),
    UNIQUE KEY uq_receipts_token_hash (token_hash),
    UNIQUE KEY uq_receipts_participation (participation_id),
    KEY idx_receipts_phone_status (phone_normalized,status,expires_at),
    KEY idx_receipts_location_status (location_id,status,expires_at),
    KEY idx_receipts_ip_uploaded (request_ip_hash,uploaded_at),
    CONSTRAINT fk_receipt_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_receipt_participation FOREIGN KEY (participation_id) REFERENCES participations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE spins (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    participant_id BIGINT UNSIGNED NOT NULL,
    participation_id BIGINT UNSIGNED NOT NULL,
    device_id BIGINT UNSIGNED NULL,
    location_id BIGINT UNSIGNED NULL,
    gift_id BIGINT UNSIGNED NULL,
    result ENUM('winner','no_prize','rejected') NOT NULL,
    distribution_mode VARCHAR(32) NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_spins_participation (participation_id),
    KEY idx_spins_date_result (created_at, result),
    KEY idx_spins_gift (gift_id),
    CONSTRAINT fk_spin_participant FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_spin_participation FOREIGN KEY (participation_id) REFERENCES participations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_spin_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE SET NULL,
    CONSTRAINT fk_spin_gift FOREIGN KEY (gift_id) REFERENCES gifts(id) ON DELETE SET NULL,
    CONSTRAINT fk_spin_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE winners (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    spin_id BIGINT UNSIGNED NOT NULL,
    participant_id BIGINT UNSIGNED NOT NULL,
    gift_id BIGINT UNSIGNED NOT NULL,
    location_id BIGINT UNSIGNED NULL,
    reference_code VARCHAR(40) NOT NULL,
    status ENUM('won','confirmed','collected','cancelled') NOT NULL DEFAULT 'won',
    won_at DATETIME NOT NULL,
    confirmed_at DATETIME NULL,
    collected_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_winners_spin (spin_id),
    UNIQUE KEY uq_winners_reference (reference_code),
    KEY idx_winners_status_date (status, won_at),
    KEY idx_winners_gift (gift_id),
    CONSTRAINT fk_winner_spin FOREIGN KEY (spin_id) REFERENCES spins(id) ON DELETE RESTRICT,
    CONSTRAINT fk_winner_participant FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_winner_gift FOREIGN KEY (gift_id) REFERENCES gifts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_winner_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE spin_awards (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    spin_id BIGINT UNSIGNED NOT NULL,
    gift_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    collection_status ENUM('pending','collected','cancelled') NOT NULL DEFAULT 'pending',
    collected_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_spin_award_gift (spin_id,gift_id),
    KEY idx_awards_gift_status (gift_id,collection_status),
    CONSTRAINT fk_award_spin FOREIGN KEY (spin_id) REFERENCES spins(id) ON DELETE RESTRICT,
    CONSTRAINT fk_award_gift FOREIGN KEY (gift_id) REFERENCES gifts(id) ON DELETE RESTRICT,
    CONSTRAINT chk_award_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fixed_batches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location_id BIGINT UNSIGNED NOT NULL,
    batch_number BIGINT UNSIGNED NOT NULL,
    configuration_version BIGINT UNSIGNED NULL,
    batch_length INT UNSIGNED NULL,
    configuration_snapshot JSON NULL,
    status ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active',
    completed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_location_batch_number (location_id,batch_number),
    KEY idx_fixed_batch_active (location_id,status),
    CONSTRAINT fk_fixed_batch_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fixed_batch_positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id BIGINT UNSIGNED NOT NULL,
    position_number INT UNSIGNED NOT NULL,
    outcome ENUM('base','apron','trivet','bonus') NOT NULL,
    gift_id BIGINT UNSIGNED NULL,
    spin_id BIGINT UNSIGNED NULL,
    consumed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_batch_position (batch_id,position_number),
    UNIQUE KEY uq_fixed_position_spin (spin_id),
    CONSTRAINT fk_fixed_position_batch FOREIGN KEY (batch_id) REFERENCES fixed_batches(id) ON DELETE RESTRICT,
    CONSTRAINT fk_fixed_position_spin FOREIGN KEY (spin_id) REFERENCES spins(id) ON DELETE RESTRICT,
    CONSTRAINT fk_fixed_position_gift FOREIGN KEY (gift_id) REFERENCES gifts(id) ON DELETE RESTRICT,
    CONSTRAINT chk_fixed_position CHECK (position_number > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    details JSON NULL,
    created_at DATETIME NOT NULL,
    KEY idx_audit_admin_date (admin_id, created_at),
    KEY idx_audit_entity (entity_type, entity_id),
    CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
