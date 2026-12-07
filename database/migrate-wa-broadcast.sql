-- WhatsApp broadcast: who received which campaign (2026-12-07)
-- Campaign texts live in settings (wa_bc_campaigns); this table only records sends.
CREATE TABLE IF NOT EXISTS wa_campaign_sends (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_key  VARCHAR(20)  NOT NULL,
    phone10       VARCHAR(10)  NOT NULL,
    status        VARCHAR(10)  NOT NULL DEFAULT 'sent',
    sent_by       VARCHAR(60)  NOT NULL DEFAULT '',
    sent_at       DATETIME     NOT NULL,
    UNIQUE KEY uq_wa_camp_phone (campaign_key, phone10),
    INDEX idx_wa_sent_at (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
