-- Trunk Lite v13: date-scheduled seasonal visual effects (Nepal seasons + festivals)
-- All start_at / end_at values are Asia/Kathmandu local time.

CREATE TABLE IF NOT EXISTS seasonal_effects (
  effect_id      INT AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(120) NOT NULL,
  effect_type    VARCHAR(30)  NOT NULL,          -- snow, valentine, spring, holi, summer, monsoon, autumn, dashain, tihar, new_year
  start_at       DATETIME     NOT NULL,
  end_at         DATETIME     NOT NULL,
  intensity      ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  accumulate     TINYINT(1)   NOT NULL DEFAULT 1, -- settle on buttons / cards
  show_on_mobile TINYINT(1)   NOT NULL DEFAULT 1,
  priority       INT          NOT NULL DEFAULT 10, -- higher wins when schedules overlap
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_window (is_active, start_at, end_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO site_settings (setting_key, setting_value) VALUES
  ('seasonal_effects_enabled', '1'),
  ('seasonal_override', 'auto')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

-- Default Nepal calendar (approximate dates; edit from Admin > Seasonal Effects)
INSERT INTO seasonal_effects (name, effect_type, start_at, end_at, intensity, accumulate, priority)
SELECT * FROM (
  SELECT 'Hiunde Winter Snow (Poush–Magh)' AS n, 'snow' AS t, '2026-12-15 00:00:00' AS s, '2027-02-12 23:59:59' AS e, 'medium' AS i, 1 AS a, 10 AS p UNION ALL
  SELECT 'English New Year Confetti',          'new_year',  '2026-12-31 18:00:00', '2027-01-01 23:59:59', 'high',   0, 50 UNION ALL
  SELECT 'Valentine Week',                     'valentine', '2027-02-07 00:00:00', '2027-02-14 23:59:59', 'medium', 1, 40 UNION ALL
  SELECT 'Basanta Spring Blossoms (Falgun–Chaitra)', 'spring', '2027-02-15 00:00:00', '2027-04-12 23:59:59', 'medium', 1, 10 UNION ALL
  SELECT 'Holi (Fagu Purnima)',                'holi',      '2027-03-21 00:00:00', '2027-03-22 23:59:59', 'high',   0, 40 UNION ALL
  SELECT 'Nepali New Year (Baisakh 1)',        'new_year',  '2027-04-13 18:00:00', '2027-04-15 23:59:59', 'high',   0, 50 UNION ALL
  SELECT 'Grishma Summer Sun (Baisakh–Jestha)','summer',    '2027-04-16 00:00:00', '2027-06-14 23:59:59', 'low',    0, 10 UNION ALL
  SELECT 'Barkha Monsoon Rain (Asar–Bhadra)',  'monsoon',   '2027-06-15 00:00:00', '2027-09-15 23:59:59', 'medium', 1, 10 UNION ALL
  SELECT 'Sharad Autumn Leaves (Ashoj–Kartik)','autumn',    '2027-09-16 00:00:00', '2027-11-14 23:59:59', 'medium', 1, 10 UNION ALL
  SELECT 'Dashain Kites',                      'dashain',   '2027-09-30 00:00:00', '2027-10-16 23:59:59', 'medium', 0, 40 UNION ALL
  SELECT 'Tihar Lights',                       'tihar',     '2027-10-27 00:00:00', '2027-11-02 23:59:59', 'medium', 0, 40
) seed
WHERE NOT EXISTS (SELECT 1 FROM seasonal_effects LIMIT 1);
