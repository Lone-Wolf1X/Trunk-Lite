-- Migration v25: Review images + verified delivered purchase linkage
ALTER TABLE product_reviews
  ADD COLUMN customer_id INT UNSIGNED NULL AFTER order_id,
  ADD COLUMN images_json TEXT NULL AFTER review,
  ADD COLUMN is_verified_purchase TINYINT(1) NOT NULL DEFAULT 0 AFTER status;

CREATE INDEX idx_pr_customer_prod ON product_reviews (customer_id, product_id);
CREATE INDEX idx_pr_order_prod ON product_reviews (order_id, product_id);
