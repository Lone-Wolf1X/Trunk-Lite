-- Migration v34: Voucher Usage Rules (customer_scope, min_streak_days, payment_rule)

ALTER TABLE vouchers
    ADD COLUMN customer_scope ENUM('all', 'new_users', 'min_streak') NOT NULL DEFAULT 'all',
    ADD COLUMN min_streak_days INT NOT NULL DEFAULT 0,
    ADD COLUMN payment_rule ENUM('any', 'prepaid_only', 'cod_only') NOT NULL DEFAULT 'any';
