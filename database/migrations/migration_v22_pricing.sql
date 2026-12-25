-- Trunk Lite v22: Dynamic Pricing Enhancements (Loyalty, Rule Fields, Price History Roles, Price Ceiling)

ALTER TABLE pricing_tiers
  ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER label,
  ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;

ALTER TABLE price_history
  ADD COLUMN IF NOT EXISTS old_offer_price DECIMAL(10,2) NULL AFTER new_mrp,
  ADD COLUMN IF NOT EXISTS new_offer_price DECIMAL(10,2) NULL AFTER old_offer_price,
  ADD COLUMN IF NOT EXISTS changed_by_role ENUM('seller','admin','system') NOT NULL DEFAULT 'seller' AFTER changed_by;

ALTER TABLE pricing_rules
  ADD COLUMN IF NOT EXISTS flat_discount_npr DECIMAL(10,2) NULL AFTER discount_pct,
  ADD COLUMN IF NOT EXISTS min_order_npr DECIMAL(10,2) NULL AFTER max_qty,
  ADD COLUMN IF NOT EXISTS created_by INT UNSIGNED NULL AFTER priority;

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS max_price_npr DECIMAL(10,2) NULL AFTER min_price_npr;

CREATE TABLE IF NOT EXISTS customer_loyalty (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id     INT UNSIGNED NOT NULL UNIQUE,
  total_orders    INT NOT NULL DEFAULT 0,
  total_spent_npr DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  loyalty_points  INT NOT NULL DEFAULT 0,
  tier            ENUM('bronze','silver','gold','platinum') NOT NULL DEFAULT 'bronze',
  last_order_at   DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
