-- Trunk Lite v17: Dynamic Pricing Mechanism (Tiers, Price History, Admin Pricing Rules)

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS pricing_type ENUM('fixed','tiered','dynamic') NOT NULL DEFAULT 'fixed' AFTER price_npr,
  ADD COLUMN IF NOT EXISTS auto_price_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER pricing_type,
  ADD COLUMN IF NOT EXISTS min_price_npr DECIMAL(10,2) NULL AFTER auto_price_enabled;

CREATE TABLE IF NOT EXISTS pricing_tiers (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id   INT UNSIGNED NOT NULL,
  vendor_id    INT UNSIGNED NULL,
  min_qty      INT UNSIGNED NOT NULL,
  max_qty      INT UNSIGNED NULL,
  price_npr    DECIMAL(10,2) NOT NULL,
  discount_pct DECIMAL(5,2) NULL,
  label        VARCHAR(80) NULL,
  INDEX idx_prod_tier (product_id, min_qty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS price_history (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  vendor_id  INT UNSIGNED NULL,
  old_price  DECIMAL(10,2) NOT NULL,
  new_price  DECIMAL(10,2) NOT NULL,
  old_mrp    DECIMAL(10,2) NULL,
  new_mrp    DECIMAL(10,2) NULL,
  changed_by VARCHAR(80) NULL,
  reason     VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_prod_hist (product_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pricing_rules (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,
  rule_type    ENUM('category_discount','bulk_discount','season_discount','first_order','loyalty') NOT NULL,
  category_id  INT UNSIGNED NULL,
  discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  min_qty      INT UNSIGNED NOT NULL DEFAULT 1,
  max_qty      INT UNSIGNED NULL,
  start_at     DATETIME NULL,
  end_at       DATETIME NULL,
  priority     INT NOT NULL DEFAULT 10,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_rule_active (is_active, rule_type, category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
