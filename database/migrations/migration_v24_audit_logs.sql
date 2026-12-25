-- Trunk Lite v24: Enhanced Audit Logs (Actor Name, Entity Reference, IP & User Agent)

ALTER TABLE audit_logs
  MODIFY COLUMN actor_type ENUM('admin','seller','customer','system') NOT NULL DEFAULT 'admin',
  ADD COLUMN IF NOT EXISTS actor_name VARCHAR(120) NULL AFTER actor_id,
  ADD COLUMN IF NOT EXISTS entity_type VARCHAR(50) NULL AFTER action,
  ADD COLUMN IF NOT EXISTS entity_id INT UNSIGNED NULL AFTER entity_type,
  ADD COLUMN IF NOT EXISTS ip_address VARCHAR(45) NULL AFTER details,
  ADD COLUMN IF NOT EXISTS user_agent VARCHAR(255) NULL AFTER ip_address,
  ADD INDEX IF NOT EXISTS idx_audit_actor (actor_type, actor_id, created_at),
  ADD INDEX IF NOT EXISTS idx_audit_created (created_at);
