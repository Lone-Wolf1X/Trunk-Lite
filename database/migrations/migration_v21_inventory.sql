-- Trunk Lite v21: Inventory Module Enhancements (Settings, Remaining Qty, Reorder Point Alerts)

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS total_stock_value_npr DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER cost_price_npr,
  ADD COLUMN IF NOT EXISTS last_restock_at DATETIME NULL AFTER allow_backorder;

ALTER TABLE inventory_batches
  ADD COLUMN IF NOT EXISTS remaining_qty INT NOT NULL DEFAULT 0 AFTER quantity;

UPDATE inventory_batches SET remaining_qty = quantity WHERE remaining_qty = 0 AND quantity > 0;

ALTER TABLE inventory_alerts
  MODIFY COLUMN alert_type ENUM('low_stock','out_of_stock','expiry_soon','reorder_point') NOT NULL,
  ADD COLUMN IF NOT EXISTS current_stock INT NULL AFTER threshold,
  ADD COLUMN IF NOT EXISTS resolved_by INT UNSIGNED NULL AFTER resolved_at,
  ADD COLUMN IF NOT EXISTS notes TEXT NULL AFTER resolved_by;

CREATE TABLE IF NOT EXISTS inventory_settings (
  id                          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vendor_id                   INT UNSIGNED NOT NULL UNIQUE,
  default_low_stock_threshold INT NOT NULL DEFAULT 5,
  default_reorder_point       INT NOT NULL DEFAULT 10,
  auto_alert_email            TINYINT(1) NOT NULL DEFAULT 1,
  auto_alert_fcm              TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
