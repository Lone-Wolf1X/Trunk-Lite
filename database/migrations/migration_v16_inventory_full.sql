-- Trunk Lite v16: Full Inventory Module (Batches, Alerts, Thresholds, Backorders)

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS low_stock_threshold INT NOT NULL DEFAULT 5 AFTER stock_qty,
  ADD COLUMN IF NOT EXISTS reorder_point INT NOT NULL DEFAULT 10 AFTER low_stock_threshold,
  ADD COLUMN IF NOT EXISTS cost_price_npr DECIMAL(10,2) NULL AFTER price_npr,
  ADD COLUMN IF NOT EXISTS track_inventory TINYINT(1) NOT NULL DEFAULT 1 AFTER reorder_point,
  ADD COLUMN IF NOT EXISTS allow_backorder TINYINT(1) NOT NULL DEFAULT 0 AFTER track_inventory;

CREATE TABLE IF NOT EXISTS inventory_batches (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id     INT UNSIGNED NOT NULL,
  vendor_id      INT UNSIGNED NULL,
  batch_no       VARCHAR(80) NOT NULL,
  quantity       INT NOT NULL DEFAULT 0,
  cost_price_npr DECIMAL(10,2) NULL,
  expiry_date    DATE NULL,
  received_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  notes          VARCHAR(255) NULL,
  INDEX idx_prod_batch (product_id, expiry_date),
  INDEX idx_vendor_batch (vendor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_alerts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id   INT UNSIGNED NOT NULL,
  vendor_id    INT UNSIGNED NULL,
  alert_type   ENUM('low_stock','out_of_stock','expiry_soon') NOT NULL,
  threshold    INT NOT NULL DEFAULT 5,
  triggered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at  DATETIME NULL,
  INDEX idx_alert_open (vendor_id, resolved_at, alert_type),
  INDEX idx_alert_prod (product_id, alert_type, resolved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
