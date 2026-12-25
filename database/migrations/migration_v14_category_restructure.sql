-- Trunk Lite v14: Category Restructure (Retail + Wholesale + Season + Subcategories)
-- Safe & idempotent: keeps old categories inactive (is_active=0), migrates existing 90 products & vendor_categories.

ALTER TABLE categories
  ADD COLUMN IF NOT EXISTS short_description VARCHAR(255) NULL AFTER name,
  ADD COLUMN IF NOT EXISTS meta_title VARCHAR(200) NULL AFTER short_description,
  ADD COLUMN IF NOT EXISTS meta_description TEXT NULL AFTER meta_title,
  ADD COLUMN IF NOT EXISTS banner_path VARCHAR(255) NULL AFTER icon_path,
  ADD COLUMN IF NOT EXISTS featured TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active,
  ADD COLUMN IF NOT EXISTS show_in_navbar TINYINT(1) NOT NULL DEFAULT 1 AFTER featured,
  ADD COLUMN IF NOT EXISTS requires_logo TINYINT(1) NOT NULL DEFAULT 1 AFTER show_in_navbar,
  ADD COLUMN IF NOT EXISTS default_commission_pct DECIMAL(5,2) NOT NULL DEFAULT 10.00 AFTER requires_logo,
  ADD COLUMN IF NOT EXISTS min_price_npr DECIMAL(10,2) NULL AFTER default_commission_pct,
  ADD COLUMN IF NOT EXISTS max_price_npr DECIMAL(10,2) NULL AFTER min_price_npr;

-- Mark legacy 9 root categories inactive before inserting restructured tree
-- (Note: we preserve their rows so historical references remain intact)
UPDATE categories
SET is_active = 0, featured = 0, show_in_navbar = 0
WHERE slug IN ('hampers','beauty','grooming','perfumes','chocolates','watches','belts-wallets','purses','bouquets')
  AND parent_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM (SELECT category_id FROM categories WHERE slug = 'clothing') AS chk);

-- 1. Retail Parent Categories (10)
INSERT INTO categories (parent_id, name, short_description, slug, sort_order, commission_pct, default_commission_pct, category_type, is_seasonal, season_tag, featured, show_in_navbar, is_active)
VALUES
  (NULL, 'Clothing', 'Made in Nepal & curated fashion for men, women & kids', 'clothing', 1, 10.00, 10.00, 'both', 0, 'dashain', 1, 1, 1),
  (NULL, 'Electronics', 'Mobiles, laptops, audio & smart accessories', 'electronics', 2, 8.00, 8.00, 'both', 0, 'new_year', 1, 1, 1),
  (NULL, 'Home Appliances', 'Kitchen, living room, bedroom & bathroom essentials', 'home-appliances', 3, 8.00, 8.00, 'both', 0, 'dashain', 1, 1, 1),
  (NULL, 'Beauty & Personal Care', 'Skincare, makeup, grooming & fine fragrances', 'beauty-personal-care', 4, 12.00, 12.00, 'both', 0, 'valentine', 1, 1, 1),
  (NULL, 'Gifts & Hampers', 'Curated gift hampers, cards & fresh bouquets', 'gifts-hampers', 5, 10.00, 10.00, 'both', 0, 'valentine', 1, 1, 1),
  (NULL, 'Fashion Accessories', 'Watches, bags, wallets, belts & jewelry', 'fashion-accessories', 6, 10.00, 10.00, 'both', 0, NULL, 1, 1, 1),
  (NULL, 'Food & Beverages', 'Artisanal chocolates, tea, coffee, snacks & spices', 'food-beverages', 7, 10.00, 10.00, 'both', 0, 'dashain', 1, 1, 1),
  (NULL, 'Health & Fitness', 'Supplements, home gym gear & wellness essentials', 'health-fitness', 8, 12.00, 12.00, 'both', 0, 'new_year', 1, 1, 1),
  (NULL, 'Kids & Baby', 'Toys, kids clothing & gentle baby care', 'kids-baby', 9, 10.00, 10.00, 'both', 0, NULL, 1, 1, 1),
  (NULL, 'Sports & Outdoors', 'Trekking, sports gear & outdoor equipment', 'sports-outdoors', 10, 10.00, 10.00, 'both', 0, NULL, 1, 1, 1),
  -- Season Special Categories (4)
  (NULL, 'New Year Special', 'Curated New Year gift picks & festive deals', 'new-year-special', 11, 10.00, 10.00, 'both', 1, 'new_year', 1, 1, 1),
  (NULL, 'Valentine Special', 'Romantic hampers, roses, perfumes & couple gifts', 'valentine-special', 12, 10.00, 10.00, 'both', 1, 'valentine', 1, 1, 1),
  (NULL, 'Dashain Special', 'Festive clothing, appliances & family gift boxes', 'dashain-special', 13, 10.00, 10.00, 'both', 1, 'dashain', 1, 1, 1),
  (NULL, 'Tihar Special', 'Bhai Tika hampers, lights, sweets & festive gifts', 'tihar-special', 14, 10.00, 10.00, 'both', 1, 'tihar', 1, 1, 1),
  -- Wholesale Categories (6)
  (NULL, 'Wholesale Clothing', 'Bulk apparel supply for Nepali retailers', 'wholesale-clothing', 15, 8.00, 8.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 'Wholesale Electronics', 'Bulk electronics & accessories supply', 'wholesale-electronics', 16, 6.00, 6.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 'Wholesale Home Appliances', 'Bulk home & kitchen appliances', 'wholesale-home-appliances', 17, 6.00, 6.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 'Wholesale Beauty', 'Bulk skincare, cosmetics & grooming', 'wholesale-beauty', 18, 10.00, 10.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 'Wholesale Gifts', 'Corporate & bulk gift hampers', 'wholesale-gifts', 19, 8.00, 8.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 'Wholesale Food', 'Bulk tea, coffee, spices & snacks', 'wholesale-food', 20, 8.00, 8.00, 'wholesale', 0, NULL, 0, 0, 1)
ON DUPLICATE KEY UPDATE
  name = VALUES(name),
  short_description = VALUES(short_description),
  featured = VALUES(featured),
  show_in_navbar = VALUES(show_in_navbar),
  is_active = 1;

-- 2. Subcategories
INSERT INTO categories (parent_id, name, slug, sort_order, commission_pct, default_commission_pct, category_type, is_active, featured, show_in_navbar)
SELECT p.category_id, sub.name, sub.slug, sub.ord, p.commission_pct, p.commission_pct, 'both', 1, 0, 1
FROM categories p
JOIN (
  SELECT 'clothing' AS pslug, 'Men''s Clothing' AS name, 'mens-clothing' AS slug, 1 AS ord UNION ALL
  SELECT 'clothing', 'Women''s Clothing', 'womens-clothing', 2 UNION ALL
  SELECT 'clothing', 'Kids Clothing', 'kids-clothing', 3 UNION ALL
  SELECT 'clothing', 'Traditional Wear', 'traditional-wear', 4 UNION ALL
  SELECT 'electronics', 'Mobile Phones', 'mobile-phones', 1 UNION ALL
  SELECT 'electronics', 'Laptops', 'laptops', 2 UNION ALL
  SELECT 'electronics', 'TV & Audio', 'tv-audio', 3 UNION ALL
  SELECT 'electronics', 'Accessories', 'electronics-accessories', 4 UNION ALL
  SELECT 'home-appliances', 'Kitchen Appliances', 'kitchen-appliances', 1 UNION ALL
  SELECT 'home-appliances', 'Living Room', 'living-room-appliances', 2 UNION ALL
  SELECT 'home-appliances', 'Bedroom', 'bedroom-appliances', 3 UNION ALL
  SELECT 'home-appliances', 'Bathroom', 'bathroom-appliances', 4 UNION ALL
  SELECT 'beauty-personal-care', 'Skincare', 'skincare', 1 UNION ALL
  SELECT 'beauty-personal-care', 'Makeup', 'makeup', 2 UNION ALL
  SELECT 'beauty-personal-care', 'Haircare', 'haircare', 3 UNION ALL
  SELECT 'beauty-personal-care', 'Grooming', 'grooming-care', 4 UNION ALL
  SELECT 'beauty-personal-care', 'Fragrance', 'fragrance', 5 UNION ALL
  SELECT 'gifts-hampers', 'Gift Sets', 'gift-sets', 1 UNION ALL
  SELECT 'gifts-hampers', 'Hampers', 'gift-hampers', 2 UNION ALL
  SELECT 'gifts-hampers', 'Cards', 'cards', 3 UNION ALL
  SELECT 'gifts-hampers', 'Flowers', 'flowers', 4 UNION ALL
  SELECT 'fashion-accessories', 'Watches', 'fashion-watches', 1 UNION ALL
  SELECT 'fashion-accessories', 'Bags', 'bags', 2 UNION ALL
  SELECT 'fashion-accessories', 'Wallets', 'wallets', 3 UNION ALL
  SELECT 'fashion-accessories', 'Belts', 'belts', 4 UNION ALL
  SELECT 'fashion-accessories', 'Jewelry', 'jewelry', 5 UNION ALL
  SELECT 'food-beverages', 'Snacks', 'snacks', 1 UNION ALL
  SELECT 'food-beverages', 'Chocolates', 'food-chocolates', 2 UNION ALL
  SELECT 'food-beverages', 'Tea & Coffee', 'tea-coffee', 3 UNION ALL
  SELECT 'food-beverages', 'Spices', 'spices', 4 UNION ALL
  SELECT 'health-fitness', 'Supplements', 'supplements', 1 UNION ALL
  SELECT 'health-fitness', 'Fitness Equipment', 'fitness-equipment', 2 UNION ALL
  SELECT 'health-fitness', 'Wellness', 'wellness', 3 UNION ALL
  SELECT 'kids-baby', 'Toys', 'toys', 1 UNION ALL
  SELECT 'kids-baby', 'Baby Clothing', 'baby-clothing', 2 UNION ALL
  SELECT 'kids-baby', 'Baby Care', 'baby-care', 3 UNION ALL
  SELECT 'sports-outdoors', 'Sports Gear', 'sports-gear', 1 UNION ALL
  SELECT 'sports-outdoors', 'Fitness', 'sports-fitness', 2 UNION ALL
  SELECT 'sports-outdoors', 'Outdoor', 'outdoor', 3
) sub ON p.slug = sub.pslug
ON DUPLICATE KEY UPDATE parent_id = VALUES(parent_id), name = VALUES(name), is_active = 1;

-- 3. Migrate existing 90 products from legacy categories to new subcategories
UPDATE products p
JOIN categories oldc ON p.category_id = oldc.category_id
JOIN categories newc ON newc.slug = CASE oldc.slug
  WHEN 'hampers'       THEN 'gift-hampers'
  WHEN 'beauty'        THEN 'skincare'
  WHEN 'grooming'      THEN 'grooming-care'
  WHEN 'perfumes'      THEN 'fragrance'
  WHEN 'chocolates'    THEN 'food-chocolates'
  WHEN 'watches'       THEN 'fashion-watches'
  WHEN 'belts-wallets' THEN 'belts'
  WHEN 'purses'        THEN 'bags'
  WHEN 'bouquets'      THEN 'flowers'
  ELSE oldc.slug
END
SET p.category_id = newc.category_id
WHERE oldc.slug IN ('hampers','beauty','grooming','perfumes','chocolates','watches','belts-wallets','purses','bouquets');

-- 4. Map legacy vendor_categories to new parent/sub categories (keep existing if already mapped)
INSERT IGNORE INTO vendor_categories (vendor_id, category_id, allowed_type, max_products, max_wholesale_products, deal_participation)
SELECT vc.vendor_id, newc.category_id, vc.allowed_type, vc.max_products, vc.max_wholesale_products, vc.deal_participation
FROM vendor_categories vc
JOIN categories oldc ON vc.category_id = oldc.category_id
JOIN categories newc ON newc.slug = CASE oldc.slug
  WHEN 'hampers'       THEN 'gifts-hampers'
  WHEN 'beauty'        THEN 'beauty-personal-care'
  WHEN 'grooming'      THEN 'beauty-personal-care'
  WHEN 'perfumes'      THEN 'beauty-personal-care'
  WHEN 'chocolates'    THEN 'food-beverages'
  WHEN 'watches'       THEN 'fashion-accessories'
  WHEN 'belts-wallets' THEN 'fashion-accessories'
  WHEN 'purses'        THEN 'fashion-accessories'
  WHEN 'bouquets'      THEN 'gifts-hampers'
  ELSE NULL
END;
