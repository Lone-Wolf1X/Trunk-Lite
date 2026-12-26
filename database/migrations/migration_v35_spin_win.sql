-- Migration v35: 3-Day Streak Spin & Win Rewards

ALTER TABLE customers
    ADD COLUMN last_spin_streak INT NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS spin_wins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    streak_milestone INT NOT NULL DEFAULT 3,
    reward_type ENUM('points', 'voucher') NOT NULL DEFAULT 'points',
    reward_label VARCHAR(150) NOT NULL,
    points_awarded INT NOT NULL DEFAULT 0,
    voucher_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_spin_cust (customer_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
