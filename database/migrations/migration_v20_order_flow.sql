-- Trunk Lite v20: Order Status Flow + Auto-Update + Flexible Tracking (Manual -> API Ready)
-- Preserves existing orders.payment_status enum ('verified','refunded',...) and orders.order_status enum ('pending','confirmed','packed','dispatched','delivered','cancelled','rto').

ALTER TABLE orders
  MODIFY COLUMN tracking_url VARCHAR(500) NULL,
  ADD COLUMN IF NOT EXISTS tracking_type ENUM('manual','api') NOT NULL DEFAULT 'manual' AFTER tracking_url,
  ADD COLUMN IF NOT EXISTS courier_api_provider VARCHAR(50) NULL AFTER tracking_type,
  ADD COLUMN IF NOT EXISTS courier_api_data LONGTEXT NULL AFTER courier_api_provider,
  ADD COLUMN IF NOT EXISTS last_tracking_sync_at DATETIME NULL AFTER courier_api_data,
  ADD COLUMN IF NOT EXISTS delivery_estimate DATE NULL AFTER last_tracking_sync_at,
  ADD COLUMN IF NOT EXISTS payment_confirmed_at DATETIME NULL AFTER delivery_estimate,
  ADD COLUMN IF NOT EXISTS payment_confirmed_by INT UNSIGNED NULL AFTER payment_confirmed_at,
  ADD COLUMN IF NOT EXISTS packed_at DATETIME NULL AFTER payment_confirmed_by,
  ADD COLUMN IF NOT EXISTS packed_by INT UNSIGNED NULL AFTER packed_at,
  ADD COLUMN IF NOT EXISTS shipped_at DATETIME NULL AFTER packed_by,
  ADD COLUMN IF NOT EXISTS shipped_by INT UNSIGNED NULL AFTER shipped_at,
  ADD COLUMN IF NOT EXISTS delivered_at DATETIME NULL AFTER shipped_by,
  ADD COLUMN IF NOT EXISTS delivered_by INT UNSIGNED NULL AFTER delivered_at,
  ADD COLUMN IF NOT EXISTS cancelled_at DATETIME NULL AFTER delivered_by,
  ADD COLUMN IF NOT EXISTS cancelled_by INT UNSIGNED NULL AFTER cancelled_at,
  ADD COLUMN IF NOT EXISTS cancellation_reason TEXT NULL AFTER cancelled_by;

CREATE TABLE IF NOT EXISTS order_status_history (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id        INT UNSIGNED NOT NULL,
  old_status      VARCHAR(50) NULL,
  new_status      VARCHAR(50) NOT NULL,
  changed_by      INT UNSIGNED NULL,
  changed_by_role ENUM('customer','seller','admin','system') NOT NULL DEFAULT 'system',
  reason          TEXT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_osh_order (order_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_tracking_events (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id          INT UNSIGNED NOT NULL,
  event_type        ENUM('picked','in_transit','out_for_delivery','delivered','exception','other') NOT NULL DEFAULT 'other',
  event_title       VARCHAR(150) NOT NULL,
  event_description TEXT NULL,
  location          VARCHAR(255) NULL,
  event_time        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  source            ENUM('manual','api') NOT NULL DEFAULT 'manual',
  api_payload       LONGTEXT NULL,
  INDEX idx_ote_order (order_id, event_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_events_log (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NOT NULL,
  event_type VARCHAR(50) NOT NULL,
  event_data LONGTEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_oel_order (order_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
