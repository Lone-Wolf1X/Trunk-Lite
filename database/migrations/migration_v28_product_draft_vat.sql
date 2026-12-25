-- Migration v28: Add draft status to products.approval_status and Nepal PAN/VAT tax fields
ALTER TABLE products
  MODIFY COLUMN approval_status ENUM('draft', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS tax_type ENUM('non_vat', 'vat_inclusive', 'vat_exclusive', 'vat_exempt') NOT NULL DEFAULT 'non_vat' AFTER payment_mode,
  ADD COLUMN IF NOT EXISTS vat_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER tax_type;
