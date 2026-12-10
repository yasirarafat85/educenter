-- অ্যাডমিন ২-ধাপ যাচাই (TOTP — Google Authenticator / Authy), অডিট A10, ২০২৬-১২-১০
-- non-destructive: শুধু নতুন কলাম। না চালালে ২-ধাপ যাচাই চুপচাপ বন্ধ থাকে, লগইন আগের মতোই চলে।
-- 🔑 লকআউট হলে শেষ উপায়: UPDATE admin_users SET totp_enabled = 0 WHERE username = 'আপনার_ইউজারনেম';
ALTER TABLE admin_users
  ADD COLUMN totp_secret    VARCHAR(64) DEFAULT NULL,
  ADD COLUMN totp_enabled   TINYINT(1)  NOT NULL DEFAULT 0,
  ADD COLUMN totp_last_step BIGINT      NOT NULL DEFAULT 0,
  ADD COLUMN backup_codes   TEXT        DEFAULT NULL;
