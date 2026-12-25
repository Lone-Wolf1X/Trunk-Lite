-- Migration v29: Android APK Releases & In-App Update Metadata
CREATE TABLE IF NOT EXISTS app_releases (
  release_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  app_key ENUM('customer', 'seller') NOT NULL DEFAULT 'customer',
  version_code INT NOT NULL,
  version_name VARCHAR(32) NOT NULL,
  apk_path VARCHAR(255) NOT NULL,
  file_size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256_hash CHAR(64) NOT NULL,
  release_notes TEXT NULL,
  force_update TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  uploaded_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (release_id),
  KEY idx_release_lookup (app_key, is_active, version_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
