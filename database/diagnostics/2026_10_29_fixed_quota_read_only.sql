-- READ-ONLY production diagnostic for Atacadao Agadir.
-- Run in phpMyAdmin against the campaign database and export every result set.
-- This script does not update, delete, lock, or reset campaign data.
SET TRANSACTION READ ONLY;
START TRANSACTION;

SET @location_id := 13;
SET @from_time := '2026-10-28 23:45:00';
SET @to_time := '2026-10-29 00:30:00';

SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('participations','spins','winners','spin_awards','fixed_batches','fixed_batch_positions','gift_probability_rules','locations','settings','admin_audit_logs')
ORDER BY TABLE_NAME,ORDINAL_POSITION;

SELECT id,name,slug,active,distribution_mode_override,probability_rules_override,created_at,updated_at
FROM locations WHERE id=@location_id OR name='Atacadao Agadir';

SELECT g.id gift_id,g.name,r.location_id,r.campaign_role,r.numerator,r.denominator,r.active,r.created_at,r.updated_at
FROM gift_probability_rules r JOIN gifts g ON g.id=r.gift_id
WHERE r.location_id=@location_id
   OR (r.location_id IS NULL AND NOT EXISTS(
       SELECT 1 FROM locations l WHERE l.id=@location_id AND l.probability_rules_override=1
   ))
ORDER BY r.location_id,g.id;

SELECT setting_key,setting_value,updated_at
FROM settings
WHERE setting_key IN ('campaign_prize_mode','gift_probability_config_version','fixed_max_batch_size','timezone','prize_system_configured')
ORDER BY setting_key;

SELECT w.id winner_id,w.status winner_status,w.won_at,w.cancelled_at,
       s.id spin_id,s.created_at spin_at,s.distribution_mode,s.location_id,
       pa.id participation_id,pa.status participation_status,
       g.id gift_id,g.name gift_name,
       sa.id award_id,sa.quantity,sa.collection_status,
       bp.id position_id,bp.position_number,bp.outcome,bp.gift_id persisted_position_gift_id,bp.consumed_at,
       b.id batch_id,b.batch_number,b.configuration_version,b.batch_length,b.status batch_status,
       b.completed_at,b.created_at batch_created_at,b.configuration_snapshot
FROM winners w
JOIN spins s ON s.id=w.spin_id
JOIN participations pa ON pa.id=s.participation_id
JOIN gifts g ON g.id=w.gift_id
LEFT JOIN spin_awards sa ON sa.spin_id=s.id
LEFT JOIN fixed_batch_positions bp ON bp.spin_id=s.id
LEFT JOIN fixed_batches b ON b.id=bp.batch_id
WHERE s.location_id=@location_id
  AND s.created_at>=@from_time AND s.created_at<@to_time
ORDER BY s.created_at,s.id,sa.id;

SELECT b.id batch_id,b.batch_number,b.configuration_version,b.batch_length,b.status,b.created_at,b.completed_at,
       JSON_UNQUOTE(JSON_EXTRACT(b.configuration_snapshot,'$.guaranteed_gift_id')) guaranteed_gift_id,
       JSON_EXTRACT(b.configuration_snapshot,'$.quotas') special_quotas,
       COUNT(*) persisted_positions,
       SUM(p.consumed_at IS NOT NULL) consumed_positions,
       SUM(p.consumed_at IS NULL) remaining_positions,
       MIN(p.position_number) min_position,MAX(p.position_number) max_position,
       COUNT(DISTINCT p.position_number) distinct_position_numbers
FROM fixed_batches b
LEFT JOIN fixed_batch_positions p ON p.batch_id=b.id
WHERE b.location_id=@location_id
GROUP BY b.id,b.batch_number,b.configuration_version,b.batch_length,b.status,b.created_at,b.completed_at,b.configuration_snapshot
ORDER BY b.batch_number,b.id;

SELECT b.id batch_id,
       COALESCE(p.gift_id,CAST(JSON_UNQUOTE(JSON_EXTRACT(b.configuration_snapshot,'$.guaranteed_gift_id')) AS UNSIGNED)) effective_gift_id,
       g.name gift_name,COUNT(*) persisted_quota,
       SUM(p.consumed_at IS NOT NULL) consumed_count,
       SUM(p.consumed_at IS NULL) remaining_count
FROM fixed_batches b
JOIN fixed_batch_positions p ON p.batch_id=b.id
LEFT JOIN gifts g ON g.id=COALESCE(p.gift_id,CAST(JSON_UNQUOTE(JSON_EXTRACT(b.configuration_snapshot,'$.guaranteed_gift_id')) AS UNSIGNED))
WHERE b.location_id=@location_id
GROUP BY b.id,effective_gift_id,g.name
ORDER BY b.id,effective_gift_id;

SELECT b.location_id,b.configuration_version,b.configuration_snapshot,COUNT(*) active_batch_count,GROUP_CONCAT(b.id ORDER BY b.batch_number,b.id) active_batch_ids
FROM fixed_batches b
WHERE b.location_id=@location_id AND b.status='active'
GROUP BY b.location_id,b.configuration_version,b.configuration_snapshot;

SELECT l.id location_id,l.name,COUNT(*) active_batch_count,GROUP_CONCAT(b.id ORDER BY b.batch_number,b.id) active_batch_ids
FROM locations l JOIN fixed_batches b ON b.location_id=l.id AND b.status='active'
GROUP BY l.id,l.name HAVING COUNT(*)>1;

SELECT w.id winner_id,w.spin_id,w.status,w.won_at,w.cancelled_at,
       sa.collection_status,sa.quantity,
       p.id position_id,p.batch_id,p.position_number,p.gift_id,p.spin_id position_spin_id,p.consumed_at,
       st.stock_date,st.initial_stock,st.remaining_stock
FROM winners w
JOIN spins s ON s.id=w.spin_id
LEFT JOIN spin_awards sa ON sa.spin_id=s.id
LEFT JOIN fixed_batch_positions p ON p.spin_id=s.id
LEFT JOIN gift_daily_stock st ON st.location_id=s.location_id AND st.gift_id=w.gift_id AND st.stock_date=DATE(s.created_at)
WHERE s.location_id=@location_id AND w.status='cancelled'
ORDER BY w.won_at,w.id;

SELECT id,admin_id,action,entity_type,entity_id,details,created_at
FROM admin_audit_logs
WHERE created_at>='2026-10-28 00:00:00'
  AND (entity_id=@location_id OR entity_type IN ('probability_configuration','settings','campaign','winner','participation','location'))
ORDER BY created_at,id;

ROLLBACK;
