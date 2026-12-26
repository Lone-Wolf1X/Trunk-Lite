-- Migration v30: All-Nepal Delivery Default, Product Delivery Scope, Seller Delegation Flag, Returns & Reconciliation, Instant Seller Settlement Requests

ALTER TABLE products
  ADD COLUMN delivery_scope ENUM('global', 'zones_only') NOT NULL DEFAULT 'global' AFTER payment_mode;

CREATE TABLE IF NOT EXISTS product_delivery_zones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  zone_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_prod_zone (product_id, zone_id),
  KEY idx_pdz_zone (zone_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_returns (
  return_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT UNSIGNED NOT NULL,
  vendor_id INT UNSIGNED NULL,
  customer_id INT UNSIGNED NULL,
  return_type ENUM('customer_return', 'rto') NOT NULL DEFAULT 'customer_return',
  reason VARCHAR(255) NOT NULL,
  item_condition ENUM('pending_inspection', 'resellable', 'damaged', 'not_returned', 'invalid_claim') NOT NULL DEFAULT 'pending_inspection',
  status ENUM('requested', 'approved', 'item_received', 'rejected', 'refunded', 'closed') NOT NULL DEFAULT 'requested',
  refund_amount_npr DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  refund_status ENUM('none', 'pending', 'processed', 'rejected') NOT NULL DEFAULT 'none',
  refund_ref VARCHAR(120) NULL DEFAULT NULL,
  inventory_restocked TINYINT(1) NOT NULL DEFAULT 0,
  seller_earning_reversed TINYINT(1) NOT NULL DEFAULT 0,
  admin_notes TEXT NULL,
  inspected_by INT UNSIGNED NULL,
  inspected_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (return_id),
  KEY idx_ret_order (order_id),
  KEY idx_ret_status (status, item_condition)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settlement_requests (
  request_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  vendor_id INT UNSIGNED NOT NULL,
  amount_npr DECIMAL(10, 2) NOT NULL,
  medium VARCHAR(40) NOT NULL DEFAULT 'bank_transfer',
  notes TEXT NULL,
  status ENUM('pending', 'approved', 'paid', 'rejected') NOT NULL DEFAULT 'pending',
  settlement_id INT UNSIGNED NULL,
  admin_notes TEXT NULL,
  processed_by INT UNSIGNED NULL,
  processed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id),
  KEY idx_sr_vendor (vendor_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default Operations Flags:
-- 1. All-Nepal delivery open right now (restrict_delivery_to_zones = 0)
-- 2. Product-level zone enforcement disabled until logistics ready (enforce_product_delivery_zones = 0)
-- 3. Seller order delegation disabled right now — Admin drives all orders (delegate_orders_to_sellers = 0)
-- 4. Instant seller settlement requests enabled (zero waiting days)
INSERT INTO site_settings (setting_key, setting_value) VALUES
  ('restrict_delivery_to_zones', '0'),
  ('enforce_product_delivery_zones', '0'),
  ('delegate_orders_to_sellers', '0'),
  ('seller_instant_settlement_request', '1')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);
