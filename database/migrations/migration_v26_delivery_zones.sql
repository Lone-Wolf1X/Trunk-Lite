-- Migration v26: Configurable Delivery Locations, Free-Delivery Rules (NPR 5,000+ default) & Social Links
CREATE TABLE IF NOT EXISTS delivery_zones (
  zone_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  province VARCHAR(150) NOT NULL,
  district VARCHAR(150) NOT NULL DEFAULT '',
  municipality VARCHAR(180) NOT NULL DEFAULT '',
  label VARCHAR(150) DEFAULT NULL,
  charge_npr DECIMAL(10, 2) NOT NULL DEFAULT 150.00,
  free_rule ENUM('always_free', 'free_above', 'always_paid') NOT NULL DEFAULT 'free_above',
  free_above_npr DECIMAL(10, 2) NULL DEFAULT 5000.00,
  free_start_date DATE NULL,
  free_end_date DATE NULL,
  is_allowed TINYINT(1) NOT NULL DEFAULT 1,
  notes VARCHAR(255) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (zone_id),
  UNIQUE KEY uniq_delivery_loc (province(100), district(100), municipality(100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO site_settings (setting_key, setting_value) VALUES
  ('free_delivery_threshold', '5000'),
  ('default_delivery_fee', '150'),
  ('restrict_delivery_to_zones', '1')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

INSERT IGNORE INTO delivery_zones (province, district, municipality, label, charge_npr, free_rule, free_above_npr, is_allowed, notes) VALUES
  ('Bagmati Province', 'Kathmandu', '', 'Kathmandu District', 120.00, 'free_above', 5000.00, 1, 'Initial serviceable zone — Free on orders NPR 5,000+'),
  ('Bagmati Province', 'Lalitpur', '', 'Lalitpur District', 120.00, 'free_above', 5000.00, 1, 'Initial serviceable zone — Free on orders NPR 5,000+'),
  ('Bagmati Province', 'Bhaktapur', '', 'Bhaktapur District', 120.00, 'free_above', 5000.00, 1, 'Initial serviceable zone — Free on orders NPR 5,000+');
