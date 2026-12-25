-- Migration v29: Add 'returned' status to products.approval_status for fixable seller revisions
ALTER TABLE products
  MODIFY COLUMN approval_status ENUM('draft', 'pending', 'returned', 'approved', 'rejected') NOT NULL DEFAULT 'pending';
