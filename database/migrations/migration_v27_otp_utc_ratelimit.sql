-- Migration v27: UTC OTP expiry accuracy + per-IP & per-email rate limiting
ALTER TABLE customer_otps
  ADD COLUMN ip_address VARCHAR(45) NULL AFTER email;

CREATE INDEX idx_otp_ip_created ON customer_otps (ip_address, created_at);
CREATE INDEX idx_otp_email_created ON customer_otps (email, created_at);

-- Invalidate any old pre-UTC pending OTP rows to avoid stale drift
UPDATE customer_otps SET used_at = UTC_TIMESTAMP() WHERE used_at IS NULL;
