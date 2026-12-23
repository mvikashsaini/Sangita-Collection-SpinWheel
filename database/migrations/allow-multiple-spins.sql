-- Allow multiple spins per browser/phone (removes one-spin limit)
-- Run once on existing databases that were created with the unique campaign/browser/phone constraints.

ALTER TABLE spins DROP INDEX uq_spins_campaign_phone;
ALTER TABLE spins DROP INDEX uq_spins_campaign_browser;
CREATE INDEX idx_spins_campaign_phone ON spins (campaign, phone);
CREATE INDEX idx_spins_campaign_browser ON spins (campaign, browser_key_hash);
