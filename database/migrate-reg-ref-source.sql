-- ============================================================================
-- migrate-reg-ref-source.sql — কোন লিংক থেকে ভর্তি + রেফারেল (২০২৬-১২-০৪, META-GROWTH-PLAN গ-১১/১২)
--   registrations.ref_source : রেজিস্ট্রেশনের সময় সেশনের চিহ্ন — 'msg' / 'fb-<post_id>' / 'ai' / 'wa-int' / 'u:<রেফারেল কোড>'
--   ref_visits               : চিহ্নওয়ালা লিংক কতবার খোলা হলো (সেশনে একবার; শুধু চিহ্ন ও সময়, কোনো IP/ব্যক্তিগত তথ্য নয়)
--   users.ref_code           : অভিভাবকের নিজের রেফারেল কোড (র‍্যান্ডম — ফোন/id থেকে বানানো নয়)
-- না চালালেও সাইট চলে — শুধু "কোন লিংক থেকে ভর্তি" রিপোর্ট ও রেফারেল লিংক আসে না।
-- ============================================================================
ALTER TABLE registrations
    ADD COLUMN ref_source VARCHAR(70) DEFAULT NULL,
    ADD INDEX idx_reg_ref_source (ref_source);

CREATE TABLE IF NOT EXISTS ref_visits (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref        VARCHAR(70) NOT NULL,
    created_at DATETIME    NOT NULL,
    KEY idx_ref_visits (ref, created_at),
    KEY idx_ref_visits_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
    ADD COLUMN ref_code VARCHAR(16) DEFAULT NULL,
    ADD UNIQUE KEY uq_users_ref_code (ref_code);
