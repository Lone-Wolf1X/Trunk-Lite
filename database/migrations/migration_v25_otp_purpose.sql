-- Trunk Lite v25: Add 'seller_verify' to customer_otps.purpose ENUM

ALTER TABLE customer_otps
  MODIFY COLUMN purpose ENUM('email_verify','password_reset','seller_verify') NOT NULL DEFAULT 'email_verify';
