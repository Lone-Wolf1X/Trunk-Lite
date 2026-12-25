-- Trunk Lite v18: 16 Master Categories + 3-Level Hierarchy (Nepal Super Marketplace)
-- Safe & idempotent: adds level & full_path, seeds 16 L1 + L2 + L3 + 4 Season + 6 Wholesale,
-- remaps existing 90 products, and deactivates superseded v14 categories without deleting rows.

ALTER TABLE categories
  ADD COLUMN IF NOT EXISTS level TINYINT NOT NULL DEFAULT 1 AFTER parent_id,
  ADD COLUMN IF NOT EXISTS full_path VARCHAR(500) NULL AFTER level;

-- Deactivate superseded v14 categories before inserting v18 16-master tree
UPDATE categories
SET is_active = 0, featured = 0, show_in_navbar = 0
WHERE slug IN (
  'clothing','electronics','gifts-hampers','fashion-accessories','food-beverages',
  'health-fitness','kids-baby','sports-outdoors','wholesale-clothing',
  'wholesale-home-appliances','wholesale-food'
);

-- 1. 16 Master Categories (Level 1) + 4 Season + 6 Wholesale
INSERT INTO categories (parent_id, level, name, short_description, slug, sort_order, commission_pct, default_commission_pct, category_type, is_seasonal, season_tag, featured, show_in_navbar, is_active)
VALUES
  (NULL, 1, 'Fashion & Apparel',             'Men, women, kids clothing, ethnic wear, shoes & bags', 'fashion-apparel',             1, 10.00, 10.00, 'both', 0, 'dashain',   1, 1, 1),
  (NULL, 1, 'Electronics & Gadgets',         'Mobiles, laptops, tablets, audio, cameras & gaming',   'electronics-gadgets',         2,  8.00,  8.00, 'both', 0, 'new_year',  1, 1, 1),
  (NULL, 1, 'Home, Furniture & Living',      'Furniture, decor, kitchen, appliances & bedding',      'home-furniture-living',       3,  8.00,  8.00, 'both', 0, 'dashain',   1, 1, 1),
  (NULL, 1, 'Beauty & Personal Care',        'Skincare, makeup, hair care, fragrances & grooming',   'beauty-personal-care',        4, 12.00, 12.00, 'both', 0, 'valentine', 1, 1, 1),
  (NULL, 1, 'Grocery & Food',                'Fresh produce, dairy, snacks, grains, spices & organic','grocery-food',               5, 10.00, 10.00, 'both', 0, 'dashain',   1, 1, 1),
  (NULL, 1, 'Sports & Fitness',              'Gym equipment, sportswear, yoga, cycling & trekking',  'sports-fitness',              6, 10.00, 10.00, 'both', 0, NULL,        1, 1, 1),
  (NULL, 1, 'Baby, Kids & Toys',             'Baby care, clothing, feeding, strollers & toys',       'baby-kids-toys',              7, 10.00, 10.00, 'both', 0, NULL,        1, 1, 1),
  (NULL, 1, 'Automotive & Accessories',      'Car & bike accessories, parts, tyres & vehicle care',  'automotive-accessories',      8,  8.00,  8.00, 'both', 0, NULL,        1, 1, 1),
  (NULL, 1, 'Books, Stationery & Office',    'Books, school & office supplies, art & craft',         'books-stationery-office',     9, 10.00, 10.00, 'both', 0, NULL,        1, 1, 1),
  (NULL, 1, 'Hardware, Tools & Construction','Hand & power tools, electrical, plumbing & paints',    'hardware-tools-construction',10,  8.00,  8.00, 'both', 0, NULL,        1, 1, 1),
  (NULL, 1, 'Jewellery & Accessories',       'Gold, silver, artificial jewellery & sunglasses',      'jewellery-accessories',      11, 12.00, 12.00, 'both', 0, 'valentine', 1, 1, 1),
  (NULL, 1, 'Pet Supplies',                  'Dog & cat supplies, pet food, toys & grooming',        'pet-supplies',               12, 10.00, 10.00, 'both', 0, NULL,        1, 1, 1),
  (NULL, 1, 'Musical Instruments',           'Guitars, keyboards, drums & studio audio',             'musical-instruments',        13, 10.00, 10.00, 'both', 0, NULL,        1, 1, 1),
  (NULL, 1, 'Travel & Luggage',              'Suitcases, backpacks, organizers & luggage bags',      'travel-luggage',             14, 10.00, 10.00, 'both', 0, NULL,        1, 1, 1),
  (NULL, 1, 'Gifts, Crafts & Handmade',      'Made in Nepal handicrafts, gifts, cards & hampers',    'gifts-crafts-handmade',      15, 10.00, 10.00, 'both', 0, 'valentine', 1, 1, 1),
  (NULL, 1, 'Garden & Outdoor',              'Plants, seeds, tools, pots & outdoor furniture',       'garden-outdoor',             16, 10.00, 10.00, 'both', 0, NULL,        1, 1, 1),
  -- Season Categories (4)
  (NULL, 1, 'New Year Special',  'New Year hampers, gadgets & celebration deals',  'new-year-special',  17, 10.00, 10.00, 'both', 1, 'new_year',  1, 1, 1),
  (NULL, 1, 'Valentine Special', 'Romantic gifts, roses, fragrances & hampers',    'valentine-special', 18, 10.00, 10.00, 'both', 1, 'valentine', 1, 1, 1),
  (NULL, 1, 'Dashain Special',   'Dashain clothing, appliances & family gifts',    'dashain-special',   19, 10.00, 10.00, 'both', 1, 'dashain',   1, 1, 1),
  (NULL, 1, 'Tihar Special',     'Bhai Tika hampers, lights, sweets & decor',      'tihar-special',     20, 10.00, 10.00, 'both', 1, 'tihar',     1, 1, 1),
  -- Wholesale Categories (6)
  (NULL, 1, 'Wholesale Fashion',     'Bulk apparel & footwear for Nepali retailers',   'wholesale-fashion',     21,  8.00,  8.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 1, 'Wholesale Electronics', 'Bulk electronics & gadgets supply',            'wholesale-electronics', 22,  6.00,  6.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 1, 'Wholesale Home',        'Bulk home, kitchen & furniture supply',        'wholesale-home',        23,  6.00,  6.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 1, 'Wholesale Beauty',      'Bulk skincare, cosmetics & grooming',          'wholesale-beauty',      24, 10.00, 10.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 1, 'Wholesale Grocery',     'Bulk grains, spices, tea & packaged foods',    'wholesale-grocery',     25,  8.00,  8.00, 'wholesale', 0, NULL, 0, 0, 1),
  (NULL, 1, 'Wholesale Gifts',       'Corporate & bulk Made in Nepal gift hampers',  'wholesale-gifts',       26,  8.00,  8.00, 'wholesale', 0, NULL, 0, 0, 1)
ON DUPLICATE KEY UPDATE
  parent_id = NULL,
  level = 1,
  name = VALUES(name),
  short_description = VALUES(short_description),
  featured = VALUES(featured),
  show_in_navbar = VALUES(show_in_navbar),
  is_active = 1;

-- 2. Level 2 Subcategories under the 16 Master Categories
INSERT INTO categories (parent_id, level, name, slug, sort_order, commission_pct, default_commission_pct, category_type, is_active, featured, show_in_navbar)
SELECT p.category_id, 2, sub.name, sub.slug, sub.ord, p.commission_pct, p.commission_pct, 'both', 1, 0, 1
FROM categories p
JOIN (
  -- 1. Fashion & Apparel
  SELECT 'fashion-apparel' AS pslug, 'Men''s Clothing' AS name, 'mens-clothing' AS slug, 1 AS ord UNION ALL
  SELECT 'fashion-apparel', 'Women''s Clothing', 'womens-clothing', 2 UNION ALL
  SELECT 'fashion-apparel', 'Kids'' Clothing', 'kids-clothing', 3 UNION ALL
  SELECT 'fashion-apparel', 'Sarees & Ethnic Wear', 'sarees-ethnic', 4 UNION ALL
  SELECT 'fashion-apparel', 'Shoes & Footwear', 'shoes-footwear', 5 UNION ALL
  SELECT 'fashion-apparel', 'Bags & Wallets', 'bags-wallets', 6 UNION ALL
  SELECT 'fashion-apparel', 'Watches', 'watches', 7 UNION ALL
  SELECT 'fashion-apparel', 'Fashion Accessories', 'fashion-accessories-sub', 8 UNION ALL
  -- 2. Electronics & Gadgets
  SELECT 'electronics-gadgets', 'Mobiles & Smartphones', 'mobiles-smartphones', 1 UNION ALL
  SELECT 'electronics-gadgets', 'Laptops & Computers', 'laptops-computers', 2 UNION ALL
  SELECT 'electronics-gadgets', 'Tablets', 'tablets', 3 UNION ALL
  SELECT 'electronics-gadgets', 'Headphones & Speakers', 'headphones-speakers', 4 UNION ALL
  SELECT 'electronics-gadgets', 'Cameras', 'cameras', 5 UNION ALL
  SELECT 'electronics-gadgets', 'Smart Watches', 'smart-watches', 6 UNION ALL
  SELECT 'electronics-gadgets', 'Computer Accessories', 'computer-accessories', 7 UNION ALL
  SELECT 'electronics-gadgets', 'Gaming & Consoles', 'gaming-consoles', 8 UNION ALL
  -- 3. Home, Furniture & Living
  SELECT 'home-furniture-living', 'Furniture', 'furniture', 1 UNION ALL
  SELECT 'home-furniture-living', 'Home Decor', 'home-decor', 2 UNION ALL
  SELECT 'home-furniture-living', 'Kitchen & Dining', 'kitchen-dining', 3 UNION ALL
  SELECT 'home-furniture-living', 'Home Appliances', 'home-appliances', 4 UNION ALL
  SELECT 'home-furniture-living', 'Bedding & Mattress', 'bedding-mattress', 5 UNION ALL
  SELECT 'home-furniture-living', 'Lighting', 'lighting', 6 UNION ALL
  SELECT 'home-furniture-living', 'Bathroom Accessories', 'bathroom-accessories', 7 UNION ALL
  SELECT 'home-furniture-living', 'Storage & Organization', 'storage-organization', 8 UNION ALL
  -- 4. Beauty & Personal Care
  SELECT 'beauty-personal-care', 'Skincare', 'skincare', 1 UNION ALL
  SELECT 'beauty-personal-care', 'Makeup & Cosmetics', 'makeup-cosmetics', 2 UNION ALL
  SELECT 'beauty-personal-care', 'Hair Care', 'hair-care', 3 UNION ALL
  SELECT 'beauty-personal-care', 'Fragrances', 'fragrances', 4 UNION ALL
  SELECT 'beauty-personal-care', 'Men''s Grooming', 'mens-grooming', 5 UNION ALL
  SELECT 'beauty-personal-care', 'Bath & Body', 'bath-body', 6 UNION ALL
  SELECT 'beauty-personal-care', 'Beauty Tools', 'beauty-tools', 7 UNION ALL
  -- 5. Grocery & Food
  SELECT 'grocery-food', 'Fruits & Vegetables', 'fruits-vegetables', 1 UNION ALL
  SELECT 'grocery-food', 'Dairy Products', 'dairy-products', 2 UNION ALL
  SELECT 'grocery-food', 'Snacks & Beverages', 'snacks-beverages', 3 UNION ALL
  SELECT 'grocery-food', 'Rice, Pulses & Grains', 'rice-pulses-grains', 4 UNION ALL
  SELECT 'grocery-food', 'Spices & Masala', 'spices-masala', 5 UNION ALL
  SELECT 'grocery-food', 'Bakery Products', 'bakery-products', 6 UNION ALL
  SELECT 'grocery-food', 'Packaged Foods', 'packaged-foods', 7 UNION ALL
  SELECT 'grocery-food', 'Organic Products', 'organic-products', 8 UNION ALL
  -- 6. Sports & Fitness
  SELECT 'sports-fitness', 'Gym Equipment', 'gym-equipment', 1 UNION ALL
  SELECT 'sports-fitness', 'Fitness Accessories', 'fitness-accessories', 2 UNION ALL
  SELECT 'sports-fitness', 'Sportswear', 'sportswear', 3 UNION ALL
  SELECT 'sports-fitness', 'Outdoor Sports', 'outdoor-sports', 4 UNION ALL
  SELECT 'sports-fitness', 'Cycling', 'cycling', 5 UNION ALL
  SELECT 'sports-fitness', 'Yoga & Meditation', 'yoga-meditation', 6 UNION ALL
  SELECT 'sports-fitness', 'Camping & Hiking', 'camping-hiking', 7 UNION ALL
  -- 7. Baby, Kids & Toys
  SELECT 'baby-kids-toys', 'Baby Care', 'baby-care', 1 UNION ALL
  SELECT 'baby-kids-toys', 'Baby Clothing', 'baby-clothing', 2 UNION ALL
  SELECT 'baby-kids-toys', 'Baby Feeding', 'baby-feeding', 3 UNION ALL
  SELECT 'baby-kids-toys', 'Baby Toys', 'baby-toys', 4 UNION ALL
  SELECT 'baby-kids-toys', 'Educational Toys', 'educational-toys', 5 UNION ALL
  SELECT 'baby-kids-toys', 'Kids'' Accessories', 'kids-accessories', 6 UNION ALL
  SELECT 'baby-kids-toys', 'Strollers & Baby Gear', 'strollers-baby-gear', 7 UNION ALL
  -- 8. Automotive & Accessories
  SELECT 'automotive-accessories', 'Car Accessories', 'car-accessories', 1 UNION ALL
  SELECT 'automotive-accessories', 'Bike Accessories', 'bike-accessories', 2 UNION ALL
  SELECT 'automotive-accessories', 'Spare Parts', 'spare-parts', 3 UNION ALL
  SELECT 'automotive-accessories', 'Tyres & Wheels', 'tyres-wheels', 4 UNION ALL
  SELECT 'automotive-accessories', 'Car Electronics', 'car-electronics', 5 UNION ALL
  SELECT 'automotive-accessories', 'Vehicle Care', 'vehicle-care', 6 UNION ALL
  SELECT 'automotive-accessories', 'Tools & Equipment', 'automotive-tools', 7 UNION ALL
  -- 9. Books, Stationery & Office
  SELECT 'books-stationery-office', 'Books & Novels', 'books-novels', 1 UNION ALL
  SELECT 'books-stationery-office', 'Educational Books', 'educational-books', 2 UNION ALL
  SELECT 'books-stationery-office', 'School Supplies', 'school-supplies', 3 UNION ALL
  SELECT 'books-stationery-office', 'Office Supplies', 'office-supplies', 4 UNION ALL
  SELECT 'books-stationery-office', 'Art & Craft', 'art-craft', 5 UNION ALL
  SELECT 'books-stationery-office', 'Printing Supplies', 'printing-supplies', 6 UNION ALL
  -- 10. Hardware, Tools & Construction
  SELECT 'hardware-tools-construction', 'Hand Tools', 'hand-tools', 1 UNION ALL
  SELECT 'hardware-tools-construction', 'Power Tools', 'power-tools', 2 UNION ALL
  SELECT 'hardware-tools-construction', 'Electrical Supplies', 'electrical-supplies', 3 UNION ALL
  SELECT 'hardware-tools-construction', 'Plumbing Supplies', 'plumbing-supplies', 4 UNION ALL
  SELECT 'hardware-tools-construction', 'Building Materials', 'building-materials', 5 UNION ALL
  SELECT 'hardware-tools-construction', 'Paints & Accessories', 'paints-accessories', 6 UNION ALL
  SELECT 'hardware-tools-construction', 'Safety Equipment', 'safety-equipment', 7 UNION ALL
  -- 11. Jewellery & Accessories
  SELECT 'jewellery-accessories', 'Gold Jewellery', 'gold-jewellery', 1 UNION ALL
  SELECT 'jewellery-accessories', 'Silver Jewellery', 'silver-jewellery', 2 UNION ALL
  SELECT 'jewellery-accessories', 'Artificial Jewellery', 'artificial-jewellery', 3 UNION ALL
  SELECT 'jewellery-accessories', 'Rings & Earrings', 'rings-earrings', 4 UNION ALL
  SELECT 'jewellery-accessories', 'Necklaces', 'necklaces', 5 UNION ALL
  SELECT 'jewellery-accessories', 'Bracelets', 'bracelets', 6 UNION ALL
  SELECT 'jewellery-accessories', 'Sunglasses', 'sunglasses', 7 UNION ALL
  -- 12. Pet Supplies
  SELECT 'pet-supplies', 'Dog Supplies', 'dog-supplies', 1 UNION ALL
  SELECT 'pet-supplies', 'Cat Supplies', 'cat-supplies', 2 UNION ALL
  SELECT 'pet-supplies', 'Pet Food', 'pet-food', 3 UNION ALL
  SELECT 'pet-supplies', 'Pet Toys', 'pet-toys', 4 UNION ALL
  SELECT 'pet-supplies', 'Pet Grooming', 'pet-grooming', 5 UNION ALL
  SELECT 'pet-supplies', 'Pet Accessories', 'pet-accessories', 6 UNION ALL
  -- 13. Musical Instruments
  SELECT 'musical-instruments', 'Guitars', 'guitars', 1 UNION ALL
  SELECT 'musical-instruments', 'Keyboards', 'keyboards', 2 UNION ALL
  SELECT 'musical-instruments', 'Drums', 'drums', 3 UNION ALL
  SELECT 'musical-instruments', 'Audio Equipment', 'audio-equipment', 4 UNION ALL
  SELECT 'musical-instruments', 'Musical Accessories', 'musical-accessories', 5 UNION ALL
  -- 14. Travel & Luggage
  SELECT 'travel-luggage', 'Suitcases', 'suitcases', 1 UNION ALL
  SELECT 'travel-luggage', 'Backpacks', 'backpacks', 2 UNION ALL
  SELECT 'travel-luggage', 'Travel Accessories', 'travel-accessories', 3 UNION ALL
  SELECT 'travel-luggage', 'Travel Organizers', 'travel-organizers', 4 UNION ALL
  SELECT 'travel-luggage', 'Luggage Bags', 'luggage-bags', 5 UNION ALL
  -- 15. Gifts, Crafts & Handmade
  SELECT 'gifts-crafts-handmade', 'Gift Items', 'gift-items', 1 UNION ALL
  SELECT 'gifts-crafts-handmade', 'Handmade Products', 'handmade-products', 2 UNION ALL
  SELECT 'gifts-crafts-handmade', 'Art & Crafts', 'art-crafts', 3 UNION ALL
  SELECT 'gifts-crafts-handmade', 'Greeting Cards', 'greeting-cards', 4 UNION ALL
  SELECT 'gifts-crafts-handmade', 'Festival & Celebration', 'festival-celebration', 5 UNION ALL
  SELECT 'gifts-crafts-handmade', 'Customized Gifts', 'customized-gifts', 6 UNION ALL
  -- 16. Garden & Outdoor
  SELECT 'garden-outdoor', 'Plants & Seeds', 'plants-seeds', 1 UNION ALL
  SELECT 'garden-outdoor', 'Gardening Tools', 'gardening-tools', 2 UNION ALL
  SELECT 'garden-outdoor', 'Pots & Planters', 'pots-planters', 3 UNION ALL
  SELECT 'garden-outdoor', 'Outdoor Furniture', 'outdoor-furniture', 4 UNION ALL
  SELECT 'garden-outdoor', 'Irrigation Supplies', 'irrigation-supplies', 5
) sub ON p.slug = sub.pslug
ON DUPLICATE KEY UPDATE
  parent_id = VALUES(parent_id),
  level = 2,
  name = VALUES(name),
  is_active = 1;

-- 3. Level 3 Child Categories (example 3rd-level tree)
INSERT INTO categories (parent_id, level, name, slug, sort_order, commission_pct, default_commission_pct, category_type, is_active, featured, show_in_navbar)
SELECT p.category_id, 3, sub.name, sub.slug, sub.ord, p.commission_pct, p.commission_pct, 'both', 1, 0, 1
FROM categories p
JOIN (
  SELECT 'mens-clothing' AS pslug, 'T-Shirts' AS name, 'mens-t-shirts' AS slug, 1 AS ord UNION ALL
  SELECT 'mens-clothing', 'Shirts', 'mens-shirts', 2 UNION ALL
  SELECT 'mens-clothing', 'Pants', 'mens-pants', 3 UNION ALL
  SELECT 'mens-clothing', 'Jackets', 'mens-jackets', 4 UNION ALL
  SELECT 'womens-clothing', 'Sarees', 'womens-sarees', 1 UNION ALL
  SELECT 'womens-clothing', 'Kurtas', 'womens-kurtas', 2 UNION ALL
  SELECT 'womens-clothing', 'Tops', 'womens-tops', 3 UNION ALL
  SELECT 'kids-clothing', 'Boys', 'kids-boys', 1 UNION ALL
  SELECT 'kids-clothing', 'Girls', 'kids-girls', 2 UNION ALL
  SELECT 'bags-wallets', 'Handbags & Purses', 'handbags-purses', 1 UNION ALL
  SELECT 'bags-wallets', 'Belts & Wallets', 'mens-belts-wallets', 2 UNION ALL
  SELECT 'gift-items', 'Curated Gift Hampers', 'curated-gift-hampers', 1 UNION ALL
  SELECT 'gift-items', 'Bouquets & Flowers', 'bouquets-flowers', 2 UNION ALL
  SELECT 'snacks-beverages', 'Artisanal Chocolates', 'artisanal-chocolates', 1 UNION ALL
  SELECT 'snacks-beverages', 'Nepali Tea & Coffee', 'nepali-tea-coffee', 2
) sub ON p.slug = sub.pslug
ON DUPLICATE KEY UPDATE
  parent_id = VALUES(parent_id),
  level = 3,
  name = VALUES(name),
  is_active = 1;

-- 4. Remap existing 90 products from old v14 slugs into the new 16-master L2/L3 tree
UPDATE products pr
JOIN categories oldc ON pr.category_id = oldc.category_id
JOIN categories newc ON newc.slug = CASE oldc.slug
  WHEN 'gift-hampers'    THEN 'curated-gift-hampers'
  WHEN 'hampers'         THEN 'curated-gift-hampers'
  WHEN 'flowers'         THEN 'bouquets-flowers'
  WHEN 'bouquets'        THEN 'bouquets-flowers'
  WHEN 'grooming-care'   THEN 'mens-grooming'
  WHEN 'grooming'        THEN 'mens-grooming'
  WHEN 'fragrance'       THEN 'fragrances'
  WHEN 'perfumes'        THEN 'fragrances'
  WHEN 'food-chocolates' THEN 'artisanal-chocolates'
  WHEN 'chocolates'      THEN 'artisanal-chocolates'
  WHEN 'fashion-watches' THEN 'watches'
  WHEN 'belts'           THEN 'mens-belts-wallets'
  WHEN 'belts-wallets'   THEN 'mens-belts-wallets'
  WHEN 'bags'            THEN 'handbags-purses'
  WHEN 'purses'          THEN 'handbags-purses'
  WHEN 'beauty'          THEN 'skincare'
  ELSE NULL
END
SET pr.category_id = newc.category_id
WHERE oldc.slug IN (
  'gift-hampers','hampers','flowers','bouquets','grooming-care','grooming',
  'fragrance','perfumes','food-chocolates','chocolates','fashion-watches',
  'belts','belts-wallets','bags','purses','beauty'
);

-- 5. Compute full_path & level across all 3 levels
UPDATE categories SET level = 1, full_path = name WHERE parent_id IS NULL;

UPDATE categories c
JOIN categories p ON c.parent_id = p.category_id
SET c.level = 2, c.full_path = CONCAT(p.name, ' > ', c.name)
WHERE p.parent_id IS NULL;

UPDATE categories c
JOIN categories p ON c.parent_id = p.category_id
JOIN categories gp ON p.parent_id = gp.category_id
SET c.level = 3, c.full_path = CONCAT(gp.name, ' > ', p.name, ' > ', c.name);
