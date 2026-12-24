-- TRUNK V7 Migration: Category Redesign (Retail/Wholesale/Season) + Product Wholesale & Deal Pricing
SET NAMES utf8mb4;

ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS parent_id INT UNSIGNED NULL AFTER category_id,
    ADD COLUMN IF NOT EXISTS category_type ENUM('retail', 'wholesale', 'both') NOT NULL DEFAULT 'both' AFTER commission_pct,
    ADD COLUMN IF NOT EXISTS is_seasonal TINYINT(1) NOT NULL DEFAULT 0 AFTER category_type,
    ADD COLUMN IF NOT EXISTS season_tag VARCHAR(50) NULL AFTER is_seasonal,
    ADD COLUMN IF NOT EXISTS wholesale_min_qty INT UNSIGNED NOT NULL DEFAULT 10 AFTER season_tag,
    ADD COLUMN IF NOT EXISTS wholesale_discount_pct DECIMAL(5, 2) NOT NULL DEFAULT 0.00 AFTER wholesale_min_qty,
    ADD COLUMN IF NOT EXISTS requires_kyc TINYINT(1) NOT NULL DEFAULT 1 AFTER wholesale_discount_pct;

ALTER TABLE categories
    ADD CONSTRAINT fk_categories_parent
    FOREIGN KEY (parent_id) REFERENCES categories(category_id) ON DELETE SET NULL;

ALTER TABLE products
    ADD COLUMN IF NOT EXISTS is_wholesale TINYINT(1) NOT NULL DEFAULT 0 AFTER offer_end,
    ADD COLUMN IF NOT EXISTS wholesale_price_npr DECIMAL(10, 2) NULL AFTER is_wholesale,
    ADD COLUMN IF NOT EXISTS wholesale_min_qty INT UNSIGNED NOT NULL DEFAULT 10 AFTER wholesale_price_npr,
    ADD COLUMN IF NOT EXISTS deal_tag VARCHAR(50) NULL AFTER wholesale_min_qty,
    ADD COLUMN IF NOT EXISTS deal_ends_at DATETIME NULL AFTER deal_tag;

ALTER TABLE vendor_categories
    ADD COLUMN IF NOT EXISTS allowed_type ENUM('retail', 'wholesale', 'both') NOT NULL DEFAULT 'both' AFTER max_products,
    ADD COLUMN IF NOT EXISTS max_wholesale_products INT UNSIGNED NOT NULL DEFAULT 10 AFTER allowed_type,
    ADD COLUMN IF NOT EXISTS deal_participation TINYINT(1) NOT NULL DEFAULT 0 AFTER max_wholesale_products;

-- Tag existing seasonal categories cleanly
UPDATE categories SET is_seasonal = 1, season_tag = 'valentine' WHERE slug IN ('beauty', 'perfumes', 'chocolates', 'bouquets');
