-- Trunk Lite v23: Explicit Consent, Age Confirmation, Marketing Opt-in & Unsubscribe

ALTER TABLE customers
  ADD COLUMN IF NOT EXISTS consent_terms_at DATETIME NULL AFTER email_verified_at,
  ADD COLUMN IF NOT EXISTS consent_age_confirmed TINYINT(1) NOT NULL DEFAULT 0 AFTER consent_terms_at,
  ADD COLUMN IF NOT EXISTS marketing_opt_in TINYINT(1) NOT NULL DEFAULT 0 AFTER consent_age_confirmed,
  ADD COLUMN IF NOT EXISTS unsubscribed_at DATETIME NULL AFTER marketing_opt_in;
