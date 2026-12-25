-- Migration v27: Track 2-step KYC progress (0% -> 50% docs verified -> 100% categories verified) and return flow
ALTER TABLE vendors
  ADD COLUMN IF NOT EXISTS kyc_progress TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER kyc_status,
  ADD COLUMN IF NOT EXISTS kyc_stage ENUM('submitted', 'docs_verified', 'returned', 'completed', 'rejected') NOT NULL DEFAULT 'submitted' AFTER kyc_progress,
  ADD COLUMN IF NOT EXISTS docs_verified_by INT NULL AFTER kyc_stage,
  ADD COLUMN IF NOT EXISTS docs_verified_at DATETIME NULL AFTER docs_verified_by;

UPDATE vendors SET kyc_progress = 100, kyc_stage = 'completed' WHERE kyc_status = 'verified' AND status = 'approved';
UPDATE vendors SET kyc_progress = 50, kyc_stage = 'docs_verified' WHERE kyc_status = 'verified' AND status != 'approved';
UPDATE vendors SET kyc_progress = 0, kyc_stage = 'rejected' WHERE kyc_status = 'rejected';
