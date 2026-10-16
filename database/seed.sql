INSERT INTO settings (setting_key, setting_value, updated_at) VALUES
('campaign_name', 'Roue de la Fortune', NOW()),
('campaign_description', 'Tentez votre chance et gagnez un cadeau.', NOW()),
('campaign_active', '1', NOW()),
('timezone', 'Africa/Casablanca', NOW()),
('max_spins_per_phone', '1', NOW()),
('allow_admin_reset', '1', NOW()),
('device_validation_enabled', '0', NOW()),
('logo_path', '', NOW()),
('primary_color', '#0f766e', NOW());

INSERT INTO gifts (name, description, image_path, probability_weight, is_no_prize, active, display_order, created_at, updated_at) VALUES
('T-Shirt', 'T-Shirt promotionnel', NULL, 30, 0, 1, 1, NOW(), NOW()),
('Mug', 'Mug promotionnel', NULL, 20, 0, 1, 2, NOW(), NOW()),
('AirPods', 'Écouteurs sans fil', NULL, 2, 0, 1, 3, NOW(), NOW()),
('Merci pour votre participation', 'Résultat sans gain', NULL, 60, 1, 1, 4, NOW(), NOW());

INSERT INTO gift_daily_stock (gift_id, stock_date, initial_stock, remaining_stock, created_at, updated_at)
SELECT id, CURRENT_DATE, CASE name WHEN 'T-Shirt' THEN 30 WHEN 'Mug' THEN 20 ELSE 2 END,
       CASE name WHEN 'T-Shirt' THEN 30 WHEN 'Mug' THEN 20 ELSE 2 END, NOW(), NOW()
FROM gifts WHERE is_no_prize = 0;
