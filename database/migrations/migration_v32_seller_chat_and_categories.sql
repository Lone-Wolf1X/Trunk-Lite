-- Migration v32: Customer <-> Seller Chat + Master Category Icon Images

CREATE TABLE IF NOT EXISTS seller_messages (
  message_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  vendor_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  sender_role ENUM('customer', 'seller') NOT NULL DEFAULT 'customer',
  product_id INT UNSIGNED NULL DEFAULT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (message_id),
  KEY idx_sm_thread (vendor_id, customer_id, created_at),
  KEY idx_sm_unread (vendor_id, sender_role, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE categories
SET icon_path = CONCAT('assets/images/categories/', slug, '.png')
WHERE slug IN (
  'fashion-apparel','electronics-gadgets','home-furniture-living','beauty-personal-care',
  'grocery-food','sports-fitness','baby-kids-toys','automotive-accessories',
  'books-stationery-office','hardware-tools-construction','jewellery-accessories','pet-supplies',
  'musical-instruments','travel-luggage','gifts-crafts-handmade','garden-outdoor',
  'new-year-special','valentine-special','dashain-special','tihar-special'
);
