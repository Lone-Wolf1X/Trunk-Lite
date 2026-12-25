-- Migration v26: Track seller enrollment source (self vs admin) and introducer/agent details
ALTER TABLE vendors
  ADD COLUMN IF NOT EXISTS onboarding_source ENUM('self', 'admin') NOT NULL DEFAULT 'self' AFTER kyc_status,
  ADD COLUMN IF NOT EXISTS onboarded_by_admin_id INT NULL AFTER onboarding_source,
  ADD COLUMN IF NOT EXISTS introducer_name VARCHAR(120) NULL AFTER onboarded_by_admin_id,
  ADD COLUMN IF NOT EXISTS introducer_agent_id VARCHAR(60) NULL AFTER introducer_name;
