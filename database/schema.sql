-- Sangita Spin & Win V5 schema (fresh install)
-- MySQL 8+ / InnoDB / utf8mb4

CREATE TABLE IF NOT EXISTS settings (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  data_json JSON NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prizes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(100) NOT NULL,
  details VARCHAR(255) NOT NULL DEFAULT '',
  weight INT UNSIGNED NOT NULL DEFAULT 0,
  color CHAR(7) NOT NULL DEFAULT '#E5BD75',
  stock INT UNSIGNED NULL DEFAULT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  position INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_prizes_active (enabled, position),
  INDEX idx_prizes_position (position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS spins (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  campaign VARCHAR(80) NOT NULL,
  phone VARCHAR(10) NULL,
  browser_key_hash CHAR(64) NULL,
  customer_name VARCHAR(100) NOT NULL DEFAULT '',
  prize_id INT UNSIGNED NULL,
  prize_label VARCHAR(100) NOT NULL,
  prize_details VARCHAR(255) NOT NULL DEFAULT '',
  code VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  redeemed_at DATETIME NULL,
  min_spend_paise INT UNSIGNED NOT NULL DEFAULT 150000,
  eligible_bill_paise INT UNSIGNED NULL,
  redeemed_by VARCHAR(190) NULL,
  terms_snapshot TEXT NULL,
  config_revision INT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE KEY uq_spins_code (code),
  UNIQUE KEY uq_spins_campaign_phone (campaign, phone),
  UNIQUE KEY uq_spins_campaign_browser (campaign, browser_key_hash),
  INDEX idx_spins_campaign_created (campaign, created_at),
  INDEX idx_spins_redeemed (redeemed_at),
  INDEX idx_spins_expires (expires_at),
  CONSTRAINT fk_spins_prize FOREIGN KEY (prize_id) REFERENCES prizes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_email VARCHAR(190) NOT NULL,
  action VARCHAR(60) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id VARCHAR(80) NULL,
  meta_json JSON NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_audit_created (created_at),
  INDEX idx_audit_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (id, data_json) VALUES (1, JSON_OBJECT(
  'config_revision', 1,
  'brand_name', 'Sangita Collection',
  'tagline', 'Fashion for Everyone',
  'hero_eyebrow', 'Nawalgarh, Rajasthan',
  'hero_headline', 'Spin & Win a Special In-Store Reward',
  'hero_subtitle', 'Try your luck for a discount coupon on your next visit. Rewards are valid on eligible in-store purchases only.',
  'cta_label', 'Spin to Win',
  'store_address', 'Sangita Collection, Nawalgarh, Rajasthan',
  'store_phone', '',
  'campaign_id', 'default-2026',
  'campaign_name', 'Launch Campaign',
  'is_active', true,
  'min_spend_paise', 150000,
  'coupon_validity_days', 7,
  'end_at_utc', NULL,
  'show_countdown', true,
  'countdown_label', 'Offer ends in',
  'show_banner', true,
  'banner_text', 'Coupon eligible on shopping of {minimum} and above.',
  'banner_mode', 'static',
  'show_terms', true,
  'terms_text', 'Participation is free; no purchase is necessary to spin.\nOne spin per browser and, if supplied, per mobile number per campaign, subject to availability.\nCoupon eligible on shopping of ₹{minimum} and above.\nCoupon is valid at Sangita Collection on eligible in-store purchases only until the displayed expiry.\nCoupon is single-use; show the coupon code and verify the eligible bill before redemption.\nNot exchangeable for cash; offers cannot be combined unless explicitly stated by the store.\nPrize availability and effective chances are disclosed before participation.\nName and mobile number are optional. Providing details, following pages, or leaving a review is not required to participate.\nCampaign deadline controls new spins, not the validity of an already issued coupon.\nFor assistance, contact the store.',
  'privacy_text', 'We collect only the information you choose to provide (name and/or mobile number) and a browser identifier cookie to manage one spin per browser per campaign. This information is used for coupon verification and campaign administration. Contact the store to request correction or deletion where applicable.',
  'footer_note', 'In-store rewards only. Terms apply.',
  'sound_enabled', true,
  'social', JSON_OBJECT('instagram','https://www.instagram.com/sangitacollection_/','facebook','','whatsapp','','review','','map',''),
  'social_enabled', JSON_OBJECT('instagram',true,'facebook',true,'whatsapp',true,'review',true,'map',true),
  'theme', JSON_OBJECT('bg','#100E0C','surface','#171411','surface2','#28221C','gold','#E5BD75','ivory','#F8EDDA','antique','#96703E','bronze','#815C30','muted','#D8C5AA'),
  'seo_title', 'Sangita Collection | Spin & Win',
  'seo_description', 'Spin the wheel at Sangita Collection and win an in-store reward coupon. Fashion for everyone.'
))
ON DUPLICATE KEY UPDATE id = id;

INSERT INTO prizes (label, details, weight, color, stock, enabled, position) VALUES
('5% OFF',  'On eligible in-store purchase', 3000, '#E5BD75', NULL, 1, 1),
('10% OFF', 'On eligible in-store purchase', 3000, '#D8C5AA', NULL, 1, 2),
('15% OFF', 'On eligible in-store purchase', 2000, '#CFA968', NULL, 1, 3),
('20% OFF', 'On eligible in-store purchase', 1200, '#B98A4E', NULL, 1, 4),
('25% OFF', 'On eligible in-store purchase',  700, '#96703E', NULL, 1, 5),
('30% OFF', 'On eligible in-store purchase',  100, '#815C30', 10,   1, 6);
