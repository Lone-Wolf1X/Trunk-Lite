-- TRUNK V9 Migration: Season Campaigns, Campaign Categories & Product Deals
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS season_campaigns (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL UNIQUE,
    season_tag VARCHAR(50) NOT NULL,
    description TEXT NULL,
    banner_url VARCHAR(255) NULL,
    banner_webp VARCHAR(255) NULL,
    video_url VARCHAR(255) NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    theme_color VARCHAR(20) NOT NULL DEFAULT '#2E8B57',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sc_active (is_active, start_at, end_at),
    INDEX idx_sc_season (season_tag)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS campaign_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    FOREIGN KEY (campaign_id) REFERENCES season_campaigns(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE CASCADE,
    UNIQUE KEY uniq_camp_cat (campaign_id, category_id)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS campaign_deals (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    deal_type ENUM('percent', 'flat', 'price_override') NOT NULL DEFAULT 'percent',
    deal_value DECIMAL(10, 2) NOT NULL,
    deal_price_npr DECIMAL(10, 2) NULL,
    max_qty_per_customer INT UNSIGNED NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (campaign_id) REFERENCES season_campaigns(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    UNIQUE KEY uniq_camp_prod (campaign_id, product_id),
    INDEX idx_cd_active (is_active, start_at, end_at)
) ENGINE = InnoDB;
