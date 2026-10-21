-- Additive production migration. Back up the database and run once in a maintenance window.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS locations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(160) NOT NULL, slug VARCHAR(191) NOT NULL, web_link_code VARCHAR(64) NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 distribution_mode_override ENUM('random_probability','fixed_quota_20') NULL,
 created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_locations_slug (slug), UNIQUE KEY uq_locations_web_link_code (web_link_code),
 KEY idx_locations_active_name (active,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO locations (name,slug,web_link_code,active,created_at,updated_at) VALUES
('Marjane Aïn Sebaâ','marjane-ain-sebaa','lljpEmOOMj3Q0WIpuzgEYfqU',1,NOW(),NOW()),
('Marjane Hay Hassani','marjane-hay-hassani','w87bztuokBXepzIHfxIu_8sI',1,NOW(),NOW()),
('Marjane Riad','marjane-riad','PAnKuHtDCtok68RryVzfRkV-',1,NOW(),NOW()),
('Marjane Tanger Médina','marjane-tanger-medina','loKmAZcDW9OCmSvnCbd8AufT',1,NOW(),NOW()),
('Marjane Fès Saïss','marjane-fes-saiss','Ng7wC_td5SODAFZw4yNtBKBf',1,NOW(),NOW()),
('Marjane Meknès Route de Rabat','marjane-meknes-route-de-rabat','daesoxIMjJ8p9dR7ChvGcFBW',1,NOW(),NOW()),
('Marjane Oujda','marjane-oujda','PellALCpFK13MbQLmhLebl0m',1,NOW(),NOW()),
('Marjane Marrakech Ménara','marjane-marrakech-menara','I-pfIw9VP-bHPhSm58yAVUyN',1,NOW(),NOW()),
('Marjane Agadir','marjane-agadir','6SWhPoEy0yvRisLKYmF8PBPu',1,NOW(),NOW()),
('Marjane Mohammedia','marjane-mohammedia','sXt3PtxI_gL0uUn8OGuV5Bkg',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=updated_at;

ALTER TABLE gift_daily_stock ADD COLUMN location_id BIGINT UNSIGNED NULL AFTER gift_id;
ALTER TABLE gift_daily_stock ADD INDEX idx_stock_gift (gift_id);
ALTER TABLE gift_daily_stock DROP INDEX uq_gift_stock_date;
ALTER TABLE gift_daily_stock ADD UNIQUE INDEX uq_location_gift_stock_date (location_id,gift_id,stock_date);
ALTER TABLE gift_daily_stock ADD INDEX idx_stock_location_date (location_id,stock_date);
ALTER TABLE gift_daily_stock ADD CONSTRAINT fk_stock_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT;

ALTER TABLE participations ADD COLUMN location_id BIGINT UNSIGNED NULL AFTER device_id;
ALTER TABLE participations ADD INDEX idx_participation_location_date (location_id,created_at);
ALTER TABLE participations ADD CONSTRAINT fk_participation_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT;
ALTER TABLE spins ADD COLUMN location_id BIGINT UNSIGNED NULL AFTER device_id;
ALTER TABLE spins ADD COLUMN distribution_mode VARCHAR(32) NULL AFTER result;
ALTER TABLE spins ADD INDEX idx_spin_location_date (location_id,created_at);
ALTER TABLE spins ADD CONSTRAINT fk_spin_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT;
ALTER TABLE winners ADD COLUMN location_id BIGINT UNSIGNED NULL AFTER gift_id;
ALTER TABLE winners ADD INDEX idx_winner_location_date (location_id,won_at);
ALTER TABLE winners ADD CONSTRAINT fk_winner_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS spin_awards (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, spin_id BIGINT UNSIGNED NOT NULL, gift_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 1, collection_status ENUM('pending','collected','cancelled') NOT NULL DEFAULT 'pending',
 collected_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_spin_award_gift (spin_id,gift_id), KEY idx_awards_gift_status (gift_id,collection_status),
 CONSTRAINT fk_award_spin FOREIGN KEY (spin_id) REFERENCES spins(id) ON DELETE RESTRICT,
 CONSTRAINT fk_award_gift FOREIGN KEY (gift_id) REFERENCES gifts(id) ON DELETE RESTRICT,
 CONSTRAINT chk_award_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill legacy physical wins so old history is visible through the new award relation.
INSERT IGNORE INTO spin_awards (spin_id,gift_id,quantity,collection_status,collected_at,created_at,updated_at)
SELECT w.spin_id,w.gift_id,1,IF(w.status='collected','collected',IF(w.status='cancelled','cancelled','pending')),w.collected_at,w.created_at,w.updated_at FROM winners w;

CREATE TABLE IF NOT EXISTS fixed_batches (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, location_id BIGINT UNSIGNED NOT NULL, batch_number BIGINT UNSIGNED NOT NULL,
 status ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active', completed_at DATETIME NULL,
 created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_location_batch_number (location_id,batch_number), KEY idx_fixed_batch_active (location_id,status),
 CONSTRAINT fk_fixed_batch_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fixed_batch_positions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, batch_id BIGINT UNSIGNED NOT NULL, position_number TINYINT UNSIGNED NOT NULL,
 outcome ENUM('base','apron','trivet') NOT NULL, spin_id BIGINT UNSIGNED NULL, consumed_at DATETIME NULL, created_at DATETIME NOT NULL,
 UNIQUE KEY uq_batch_position (batch_id,position_number), UNIQUE KEY uq_fixed_position_spin (spin_id),
 CONSTRAINT fk_fixed_position_batch FOREIGN KEY (batch_id) REFERENCES fixed_batches(id) ON DELETE RESTRICT,
 CONSTRAINT fk_fixed_position_spin FOREIGN KEY (spin_id) REFERENCES spins(id) ON DELETE RESTRICT,
 CONSTRAINT chk_fixed_position CHECK (position_number BETWEEN 1 AND 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (setting_key,setting_value,updated_at) VALUES
('web_frontend_base_url','https://zackmesh.com/rouedelafortune_app_web/',NOW()),
('campaign_prize_mode','random_probability',NOW()),
('guaranteed_base_gift_id','',NOW()),('apron_bonus_gift_id','',NOW()),('trivet_bonus_gift_id','',NOW()),
('prize_system_configured','0',NOW())
ON DUPLICATE KEY UPDATE setting_value=setting_value;
