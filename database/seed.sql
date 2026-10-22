INSERT INTO settings (setting_key, setting_value, updated_at) VALUES
('campaign_name', 'Roue de la Fortune', NOW()),
('campaign_description', 'Tentez votre chance et gagnez un cadeau.', NOW()),
('campaign_active', '1', NOW()),
('timezone', 'Africa/Casablanca', NOW()),
('max_spins_per_phone', '1', NOW()),
('allow_admin_reset', '1', NOW()),
('device_validation_enabled', '0', NOW()),
('logo_path', '', NOW()),
('primary_color', '#0f766e', NOW()),
('web_frontend_base_url', 'https://zackmesh.com/rouedelafortune_app_web/', NOW()),
('campaign_prize_mode', 'random_probability', NOW()),
('gift_probability_config_version', '0', NOW()),
('fixed_max_batch_size', '10000', NOW()),
('prize_system_configured', '0', NOW()),
('campaign_reset_lock', '0', NOW());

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

INSERT INTO gifts (name, description, image_path, probability_weight, is_no_prize, active, display_order, created_at, updated_at) VALUES
('T-Shirt', 'T-Shirt promotionnel', NULL, 30, 0, 1, 1, NOW(), NOW()),
('Mug', 'Mug promotionnel', NULL, 20, 0, 1, 2, NOW(), NOW()),
('AirPods', 'Écouteurs sans fil', NULL, 2, 0, 1, 3, NOW(), NOW()),
('Merci pour votre participation', 'Résultat sans gain', NULL, 60, 1, 1, 4, NOW(), NOW());

INSERT INTO gift_daily_stock (gift_id, location_id, stock_date, initial_stock, remaining_stock, created_at, updated_at)
SELECT id, NULL, CURRENT_DATE, CASE name WHEN 'T-Shirt' THEN 30 WHEN 'Mug' THEN 20 ELSE 2 END,
       CASE name WHEN 'T-Shirt' THEN 30 WHEN 'Mug' THEN 20 ELSE 2 END, NOW(), NOW()
FROM gifts WHERE is_no_prize = 0;
