-- Non-destructive V4 -> V5 upgrade
-- Run only after backup/restore test and inspection of actual V4 schema.

ALTER TABLE prizes ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE prizes ADD COLUMN IF NOT EXISTS updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE spins ADD COLUMN IF NOT EXISTS browser_key_hash CHAR(64) NULL AFTER phone;
ALTER TABLE spins ADD COLUMN IF NOT EXISTS eligible_bill_paise INT UNSIGNED NULL AFTER min_spend;
ALTER TABLE spins ADD COLUMN IF NOT EXISTS redeemed_by VARCHAR(190) NULL AFTER eligible_bill_paise;
ALTER TABLE spins ADD COLUMN IF NOT EXISTS terms_snapshot TEXT NULL AFTER redeemed_by;
ALTER TABLE spins ADD COLUMN IF NOT EXISTS config_revision INT UNSIGNED NOT NULL DEFAULT 1 AFTER terms_snapshot;

-- Create indexes if missing (MySQL 8 does not support IF NOT EXISTS for INDEX; run manually if already present).
-- CREATE UNIQUE INDEX uq_spins_campaign_browser ON spins(campaign,browser_key_hash);
-- CREATE INDEX idx_spins_campaign_created ON spins(campaign,created_at);
-- CREATE INDEX idx_spins_redeemed ON spins(redeemed_at);
-- CREATE INDEX idx_spins_expires ON spins(expires_at);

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

-- settings JSON gets new keys on first load; no destructive update.
