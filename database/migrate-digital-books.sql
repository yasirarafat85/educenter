-- 📚 ডিজিটাল PDF বই (২০২৬-১২-০৯)
-- প্রোডাক্টকে "ডিজিটাল বই" করা যায় — অর্ডার কনফার্ম হলে (অ্যাডমিন বা যাচাই হওয়া
-- পেমেন্টে) ক্রেতার ইমেইলে ডাউনলোড লিংক যায়, আর WhatsApp-এ এক চাপে পাঠানো যায়।
--
-- 🔴 না চালালে: প্রোডাক্ট আগের মতোই চলে, ডিজিটাল বইয়ের সব কিছু চুপচাপ বাদ থাকে।

ALTER TABLE products
    ADD COLUMN is_digital TINYINT(1) NOT NULL DEFAULT 0 AFTER card_excerpt,
    ADD COLUMN ebook_file VARCHAR(500) NULL DEFAULT NULL AFTER is_digital;

CREATE TABLE IF NOT EXISTS ebook_deliveries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL DEFAULT NULL,
    nonce VARCHAR(32) NOT NULL,
    email VARCHAR(255) NULL DEFAULT NULL,
    downloads INT UNSIGNED NOT NULL DEFAULT 0,
    max_downloads INT UNSIGNED NOT NULL DEFAULT 5,
    expires_at DATETIME NULL DEFAULT NULL,
    email_sent_at DATETIME NULL DEFAULT NULL,
    email_error VARCHAR(255) NULL DEFAULT NULL,
    wa_sent_at DATETIME NULL DEFAULT NULL,
    last_download_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ebook_reg (registration_id),
    KEY idx_ebook_created (created_at),
    FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
