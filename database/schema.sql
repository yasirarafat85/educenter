-- ============================================================
-- EduCenter Database Schema
-- এই ফাইলটি cPanel -> phpMyAdmin এ Import করুন
-- ধাপ: cPanel -> MySQL Databases -> নতুন ডাটাবেস ও ইউজার বানান
--       -> phpMyAdmin এ ঢুকে ডাটাবেস সিলেক্ট করুন -> Import ট্যাব
--       -> এই schema.sql ফাইলটি আপলোড করে Go চাপুন
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- settings : key-value আকারে সাইটের সাধারণ তথ্য
-- নতুন সেটিং লাগলে শুধু নতুন row insert করলেই হবে, টেবিল পরিবর্তনের দরকার নেই
-- ------------------------------------------------------------
CREATE TABLE settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (setting_key, setting_value) VALUES
('site_name', 'EduCenter'),
('site_tagline', 'শিক্ষার আলো'),
('logo_path', 'https://i.postimg.cc/T3FzJyxM/logo.png'),
('contact_address', 'ঢাকা, বাংলাদেশ'),
('contact_phone', '+৮৮০ ১৭xxxxxxxx'),
('contact_email', 'info@educenter.com'),
('social_facebook', ''),
('social_twitter', ''),
('social_youtube', ''),
('social_instagram', ''),
('footer_text', '© 2025 EduCenter. সকল অধিকার সংরক্ষিত। Made with ❤️ in Bangladesh'),
('courier_active_provider', ''),
('courier_api_key', ''),
('courier_api_secret', ''),
('courier_base_url', '');

-- ------------------------------------------------------------
-- admin_users : admin panel এ লগইন করার জন্য
-- ------------------------------------------------------------
CREATE TABLE admin_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'admin',   -- 'admin' (সব অ্যাক্সেস) / 'moderator' (সীমিত)
    permissions TEXT NULL,                        -- JSON array of section keys (শুধু moderator)
    is_active TINYINT(1) NOT NULL DEFAULT 1,       -- 0 হলে লগইন বন্ধ
    last_login_at DATETIME NULL DEFAULT NULL,      -- শেষ সফল লগইন (2026-09-24)
    last_login_ip VARCHAR(45) DEFAULT NULL,
    last_seen_at  DATETIME NULL DEFAULT NULL,      -- "এখন অনলাইনে" বিন্দুর ভিত্তি
    totp_secret    VARCHAR(64) DEFAULT NULL,       -- ২-ধাপ যাচাইয়ের গোপন চাবি (base32, 2026-12-10)
    totp_enabled   TINYINT(1)  NOT NULL DEFAULT 0, -- ১ = লগইনে অ্যাপের কোড লাগে
    totp_last_step BIGINT      NOT NULL DEFAULT 0, -- শেষ গৃহীত ৩০-সেকেন্ড ধাপ (একই কোড দুইবার নয়)
    backup_codes   TEXT        DEFAULT NULL,       -- JSON: একবার-ব্যবহারযোগ্য রিকভারি কোডের হ্যাশ
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- এই টেবিলে কোনো ডিফল্ট এডমিন seed করা হয়নি (নিরাপত্তার জন্য)।
-- schema import করার পর setup-admin.php ফাইলটি ব্রাউজারে খুলে
-- নিজের ইউজারনেম/পাসওয়ার্ড দিয়ে প্রথম এডমিন অ্যাকাউন্ট বানান, তারপর সেই ফাইল ডিলিট করে দিন।

-- ------------------------------------------------------------
-- admin_webauthn_credentials : অ্যাডমিন ফিঙ্গারপ্রিন্ট/পাসকি লগইন (WebAuthn)
-- পাসওয়ার্ডের পাশাপাশি অতিরিক্ত লগইন পদ্ধতি — প্রতি ডিভাইসে একটা credential।
-- ------------------------------------------------------------
CREATE TABLE admin_webauthn_credentials (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    credential_id VARCHAR(255) NOT NULL UNIQUE,   -- base64url
    public_key TEXT NOT NULL,                      -- PEM (P-256 পাবলিক কী)
    sign_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    device_name VARCHAR(100) NOT NULL DEFAULT 'আমার ডিভাইস',
    is_synced TINYINT(1) DEFAULT NULL,             -- 1 = গুগল/Apple অ্যাকাউন্টে সিঙ্ক হওয়া পাসকি (অন্য ডিভাইসেও কাজ করবে), 0 = শুধু এই ডিভাইসে, NULL = পুরনো এন্ট্রি (জানা নেই)
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_used_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_webauthn_admin FOREIGN KEY (admin_id) REFERENCES admin_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- login_attempts : ব্রুট-ফোর্স প্রতিরোধের জন্য লগইন চেষ্টার লগ
-- ------------------------------------------------------------
CREATE TABLE login_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    username VARCHAR(50) NOT NULL,
    success TINYINT(1) NOT NULL DEFAULT 0,
    method VARCHAR(20) NOT NULL DEFAULT 'password',  -- password / webauthn (2026-09-24)
    admin_id INT UNSIGNED DEFAULT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_time (ip_address, attempted_at),
    INDEX idx_la_user_time (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- phone_lookup_attempts : কোর্স রেজিস্ট্রেশন ফর্মে মোবাইল নম্বর দিয়ে আগের তথ্য
-- অটো-ফিল করার AJAX লুকআপ কেউ যেন স্ক্র্যাপ করতে না পারে সেজন্য রেট-লিমিট লগ
-- ------------------------------------------------------------
CREATE TABLE phone_lookup_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    phone_hash CHAR(64) NULL,  -- নম্বরের sha256 হ্যাশ (নম্বর নিজে নয়) — "কয়টা ভিন্ন নম্বর দেখা হলো" গোনার জন্য
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_time (ip_address, attempted_at),
    INDEX idx_plk_ip_hash (ip_address, phone_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- form_submit_attempts : পাবলিক রেজিস্ট্রেশন/অর্ডার ফর্মে IP রেট-লিমিটের জন্য (স্প্যাম/বট ঠেকাতে)।
-- includes/functions.php এর form_submit_rate_limited()/form_record_submit() ব্যবহার করে।
-- ------------------------------------------------------------
CREATE TABLE form_submit_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- courses (parent — শুধু কোর্সের আইডেন্টিটি/নাম, হালকা টেবিল) ও course_batches (child — আসল
-- বিক্রয়যোগ্য/রেজিস্ট্রেশনযোগ্য ইউনিট, প্রতিটা ব্যাচের নিজস্ব সম্পূর্ণ তথ্য)।
--
-- ⚠️ এটা একটা parent/child পুনর্গঠন (আগে "courses" এক টেবিলেই এক রো = এক কোর্স+ব্যাচ কম্বিনেশন ছিল,
-- নতুন ব্যাচ খুলতে পুরো কোর্স আবার টাইপ করা লাগত)। মূল্য/ইনস্ট্রাক্টর/ডিউরেশন/বিবরণ/ছবি/ফিচার/
-- hide_parcel/registration_open/is_active — সবগুলোই ইচ্ছাকৃতভাবে ব্যাচ-ভিত্তিক (course_batches এ),
-- কোর্স-ভিত্তিক না — কারণ ভিন্ন ব্যাচে দাম/ইনস্ট্রাক্টর ভিন্ন হতে পারে (ইউজারের সিদ্ধান্ত)।
-- ------------------------------------------------------------
CREATE TABLE courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL UNIQUE, -- কোর্সের নাম — একবারই "খোলা" হয়, ব্যাচ যোগ করার সময় এই টাইটেল থেকে বেছে নেওয়া হয়
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE course_batches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    batch_name VARCHAR(100) NOT NULL, -- এই কোর্সের নির্দিষ্ট ব্যাচ (যেমন "৫ম ব্যাচ" বা "July_26") — অ্যাডমিন-অনলি, সাইটে দেখানো হয় না; রেজিস্ট্রেশনের সময় এই মান স্ন্যাপশট হয়ে registrations.batch এ সেভ হয়
    slug VARCHAR(255) NOT NULL UNIQUE,
    image VARCHAR(500),
    age_min DECIMAL(3,1) NULL DEFAULT NULL, -- 👶 শিশুর বয়স থেকে (বছর); NULL = বলা নেই
    age_max DECIMAL(3,1) NULL DEFAULT NULL, -- 👶 বয়স পর্যন্ত; দুটোই NULL = সব বয়সের জন্য
    price VARCHAR(50),
    old_price VARCHAR(50), -- আগের (বেশি) দাম — দিলে সাইটে কাটা দাগ + কত% ছাড় দেখায়; খালি = ছাড় দেখায় না
    secondary_fee_label VARCHAR(100) NOT NULL DEFAULT '', -- দ্বিতীয় ফি'র নাম (যেমন উপকরণ/রেজিস্ট্রেশন ফি) — ডিসপ্লে-only
    secondary_fee VARCHAR(50) NOT NULL DEFAULT '',
    payment_schedule TEXT, -- পেমেন্ট সময়সূচি (কখন কত দিতে হবে) — রেজিস্ট্রেশন সফল কার্ডে দেখায়, ডিসপ্লে-only
    registration_fee DECIMAL(10,2) NOT NULL DEFAULT 0, -- 🔑 খাতার হিসাবের রেজিস্ট্রেশন ফি (সংখ্যা)। secondary_fee ডিসপ্লে-only টেক্সট — ০ থাকলে কোড সেখান থেকে আন্দাজ করে
    course_months INT NOT NULL DEFAULT 0,             -- 🔑 কোর্স কয় মাসের (খাতার কিস্তি-সংখ্যা)। ০ হলে total_parcels → duration থেকে আন্দাজ
    reg_installments INT NOT NULL DEFAULT 0,          -- রেজিস্ট্রেশন ফি কয় কিস্তিতে নেওয়া হয় (০/খালি = একবারে)
    tuition_installments INT NOT NULL DEFAULT 0,      -- বেতন কয় কিস্তিতে নেওয়া হয় (০/খালি = প্রতি মাসে একবার)
    tuition_split_mode VARCHAR(10) NOT NULL DEFAULT '', -- বেতনের ভাগ: ''/'money' = টাকা সমান ভাগ (ডিফল্ট), 'months' = পূর্ণ মাস ধরে
    fee_mode VARCHAR(20) NOT NULL DEFAULT '', -- ফি'র গঠন (পেমেন্ট খাতার কিস্তি অটো তৈরির ভিত্তি): reg_monthly / monthly / onetime; খালি = কোড নিজে আন্দাজ করে (pay_guess_fee_mode)
    duration VARCHAR(100),
    instructor VARCHAR(100),
    description TEXT,
    -- 📝 কার্ডে নামের নিচে দেখানোর নিজের লেখা (খালি হলে description থেকে অটো নেওয়া হয়)
    card_excerpt VARCHAR(300) NOT NULL DEFAULT '',
    fb_group_url VARCHAR(500) DEFAULT NULL,        -- এই কোর্স কেনা অভিভাবক অ্যাকাউন্টে দেখবেন (প্রাইভেট FB গ্রুপ)
    messenger_group_url VARCHAR(500) DEFAULT NULL, -- একইভাবে Messenger গ্রুপ
    total_parcels INT NOT NULL DEFAULT 0, -- এই কোর্স-ব্যাচে মোট কয়বার পার্সেল যাবে (কোর্স ট্র্যাকিং স্লট-সংখ্যা)
    hide_parcel TINYINT(1) NOT NULL DEFAULT 0, -- Yes হলে রেজিস্ট্রেশন ফর্মে রিসিভার নাম/নম্বর/ঠিকানা হাইড থাকবে (ফুল অনলাইন ব্যাচের জন্য)
    registration_open TINYINT(1) NOT NULL DEFAULT 1,
    registration_deadline DATETIME DEFAULT NULL, -- ভর্তির শেষ সময় (ঢাকার সময়); খালি = কাউন্টডাউন নেই, সময় শেষে ঐ ব্যাচের রেজিস্ট্রেশন নিজে থেকেই বন্ধ হয় -- এই নির্দিষ্ট ব্যাচের রেজিস্ট্রেশন চালু/বন্ধ (is_active থেকে আলাদা — বন্ধ হলে ব্যাচ সাইটে দেখাবে কিন্তু রেজিস্ট্রেশন ফর্ম আসবে না)
    is_active TINYINT(1) NOT NULL DEFAULT 1, -- এই ব্যাচ সাইটে দেখাবে কিনা
    sort_order INT NOT NULL DEFAULT 0, -- এই কোর্সের ব্যাচগুলোর মধ্যে ক্রম (কোর্স-স্কোপড, গ্লোবাল না)
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    UNIQUE KEY uq_course_batch (course_id, batch_name) -- একই কোর্সে ডুপ্লিকেট ব্যাচ নাম আটকায় (ভিন্ন কোর্সে একই ব্যাচ-নাম সমস্যা না, যেমন দুই কোর্সেই "May_26" ব্যাচ থাকতে পারে)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 📸 কোর্সের ছবি ও ভিডিও (ব্যাচ-ভিত্তিক)। ছবি এই হোস্টিংয়ে, ভিডিও শুধু লিংক (ইউটিউব/ড্রাইভ)।
CREATE TABLE course_media (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_type VARCHAR(20)  NOT NULL DEFAULT 'course',  -- course / worksheet / product
    owner_id   INT UNSIGNED NOT NULL DEFAULT 0,         -- course হলে course_batches.id, নাহলে worksheets/products.id
    batch_id   INT UNSIGNED NULL,                       -- 🔴 শুধু কোর্সে (FK CASCADE); worksheet/product-এ NULL
    kind       VARCHAR(10)  NOT NULL DEFAULT 'photo',  -- photo / video
    file_path  VARCHAR(255) NOT NULL DEFAULT '',       -- শুধু ছবি: uploads/course-media/xxx.webp
    video_url  VARCHAR(500) NOT NULL DEFAULT '',       -- শুধু ভিডিও: অ্যাডমিন যে লিংকটা পেস্ট করেছেন
    provider   VARCHAR(20)  NOT NULL DEFAULT '',       -- youtube / drive
    video_id   VARCHAR(100) NOT NULL DEFAULT '',       -- লিংক থেকে বের করা আইডি (এমবেড বানাতে লাগে)
    caption    VARCHAR(200) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0,
    is_intro   TINYINT(1) NOT NULL DEFAULT 0,               -- 🎬 পরিচিতি ভিডিও (বিস্তারিত পাতার উপরে), migrate-media-intro.sql
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cm_batch (batch_id, sort_order),
    INDEX idx_cm_owner (owner_type, owner_id, sort_order),
    FOREIGN KEY (batch_id) REFERENCES course_batches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE course_features (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id INT UNSIGNED NOT NULL, -- ফিচারও ব্যাচ-ভিত্তিক (course_batches কে পয়েন্ট করে)
    feature_text VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    FOREIGN KEY (batch_id) REFERENCES course_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO courses (id, title, sort_order) VALUES
(1, 'গণিত মাস্টারি কোর্স', 1),
(2, 'ইংরেজি স্পোকেন কোর্স', 2),
(3, 'বিজ্ঞান অলিম্পিয়াড', 3),
(4, 'প্রোগ্রামিং বেসিক', 4);

INSERT INTO course_batches (id, course_id, batch_name, slug, image, price, duration, instructor, description, sort_order) VALUES
(1, 1, '১ম ব্যাচ', 'math-mastery', 'https://images.unsplash.com/photo-1509228468518-180dd4864904?w=400', '৳২,৫০০', '৩ মাস', 'আহমদ স্যার', 'সম্পূর্ণ গণিত কোর্স যা আপনাকে গণিতে পারদর্শী করে তুলবে। বীজগণিত, জ্যামিতি এবং ত্রিকোণমিতির সম্পূর্ণ কভারেজ।', 1),
(2, 2, '১ম ব্যাচ', 'english-spoken', 'https://images.unsplash.com/photo-1434030216411-0b793f4b4173?w=400', '৳২,০০০', '২ মাস', 'সারা ম্যাম', 'Spoken English এর জন্য সম্পূর্ণ কোর্স। Grammar থেকে শুরু করে fluent speaking পর্যন্ত।', 2),
(3, 3, '১ম ব্যাচ', 'science-olympiad', 'https://images.unsplash.com/photo-1532094349884-543bc11b234d?w=400', '৳৩,০০০', '৪ মাস', 'রহিম স্যার', 'বিজ্ঞান অলিম্পিয়াডের জন্য বিশেষ প্রস্তুতি। পদার্থবিজ্ঞান, রসায়ন এবং জীববিজ্ঞানের গভীর জ্ঞান।', 3),
(4, 4, '১ম ব্যাচ', 'programming-basic', 'https://images.unsplash.com/photo-1461749280684-dccba630e2f6?w=400', '৳৩,৫০০', '৫ মাস', 'তানভীর স্যার', 'Python এবং JavaScript এর মৌলিক বিষয় থেকে শুরু করে advanced programming পর্যন্ত।', 4);

INSERT INTO course_features (batch_id, feature_text, sort_order) VALUES
(1, 'লাইভ ক্লাস', 1), (1, 'রেকর্ডেড ভিডিও', 2), (1, 'প্র্যাকটিস টেস্ট', 3), (1, '১-১ সাপোর্ট', 4),
(2, 'ইন্টারঅ্যাক্টিভ সেশন', 1), (2, 'স্পিকিং প্র্যাকটিস', 2), (2, 'গ্রামার গাইড', 3), (2, 'সার্টিফিকেট', 4),
(3, 'অলিম্পিয়াড প্রশ্ন', 1), (3, 'লাইভ সলভিং', 2), (3, 'মক টেস্ট', 3), (3, 'এক্সপার্ট গাইডেন্স', 4),
(4, 'হ্যান্ডস-অন প্রজেক্ট', 1), (4, 'কোড রিভিউ', 2), (4, 'গিটহাব পোর্টফোলিও', 3), (4, 'ইন্ডাস্ট্রি গাইডেন্স', 4);

-- ------------------------------------------------------------
-- worksheets
-- ------------------------------------------------------------
CREATE TABLE worksheets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    image VARCHAR(500),
    price VARCHAR(50),
    old_price VARCHAR(50),
    pages VARCHAR(100),
    level VARCHAR(100),
    description TEXT,
    -- 📝 কার্ডে নামের নিচে দেখানোর নিজের লেখা (খালি হলে description থেকে অটো নেওয়া হয়)
    card_excerpt VARCHAR(300) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO worksheets (title, image, price, pages, level, description, sort_order) VALUES
('গণিত ওয়ার্কশিট সেট-১', 'https://images.unsplash.com/photo-1635070041078-e363dbe005cb?w=400', '৳৫০০', '৫০ পৃষ্ঠা', 'ক্লাস ৮-১০', 'বিস্তারিত গণিত অনুশীলনের জন্য প্রয়োজনীয় সব ওয়ার্কশিট। সমাধানসহ।', 1),
('ইংরেজি গ্রামার শিট', 'https://images.unsplash.com/photo-1481627834876-b7833e8f5570?w=400', '৳৩০০', '৩০ পৃষ্ঠা', 'সকল ক্লাস', 'ইংরেজি গ্রামারের সম্পূর্ণ গাইড এবং প্র্যাকটিস শিট।', 2),
('বিজ্ঞান প্র্যাকটিস শিট', 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?w=400', '৳৭০০', '৮০ পৃষ্ঠা', 'এসএসসি', 'পদার্থ, রসায়ন ও জীববিজ্ঞানের সম্পূর্ণ প্র্যাকটিস এবং মক টেস্ট।', 3);

-- ------------------------------------------------------------
-- products
-- ------------------------------------------------------------
CREATE TABLE products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    image VARCHAR(500),
    price VARCHAR(50),
    old_price VARCHAR(50),
    description TEXT,
    -- 📝 কার্ডে নামের নিচে দেখানোর নিজের লেখা (খালি হলে description থেকে অটো নেওয়া হয়)
    card_excerpt VARCHAR(300) NOT NULL DEFAULT '',
    -- 📚 ডিজিটাল PDF বই (২০২৬-১২-০৯) — PDF থাকে uploads/ebooks/ (deny-all)
    is_digital TINYINT(1) NOT NULL DEFAULT 0,
    ebook_file VARCHAR(500) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_features (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    feature_text VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO products (id, title, image, price, description, sort_order) VALUES
(1, 'স্মার্ট ক্যালকুলেটর', 'https://images.unsplash.com/photo-1611224923853-80b023f02d71?w=400', '৳১,২০০', 'উন্নত বৈশিষ্ট্যসহ বৈজ্ঞানিক ক্যালকুলেটর।', 1),
(2, 'স্টাডি প্ল্যানার', 'https://images.unsplash.com/photo-1606092195730-5d7b9af1efc5?w=400', '৳৮০০', 'পড়াশোনার জন্য বিশেষভাবে ডিজাইন করা প্ল্যানার।', 2),
(3, 'জিওমেট্রি বক্স সেট', 'https://images.unsplash.com/photo-1513475382585-d06e58bcb0e0?w=400', '৳৪৫০', 'গণিত ও জ্যামিতির জন্য সম্পূর্ণ টুল কিট।', 3);

INSERT INTO product_features (product_id, feature_text, sort_order) VALUES
(1, 'বৈজ্ঞানিক হিসাব', 1), (1, 'গ্রাফিং', 2), (1, 'প্রোগ্রামেবল', 3),
(2, '১২ মাসের প্ল্যানার', 1), (2, 'গোল ট্র্যাকিং', 2), (2, 'প্রিমিয়াম পেপার', 3),
(3, 'কম্পাস', 1), (3, 'প্রোট্রাক্টর', 2), (3, 'রুলার', 3), (3, 'স্কেল', 4);

-- ------------------------------------------------------------
-- teachers
-- ------------------------------------------------------------
CREATE TABLE teachers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    subject VARCHAR(150),
    image VARCHAR(500),
    experience VARCHAR(100),
    quote TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO teachers (name, subject, image, experience, quote, sort_order) VALUES
('আহমদ স্যার', 'গণিত বিশেষজ্ঞ', 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?w=400', '১০ বছর', 'গণিত শুধু সংখ্যা নয়, এটি চিন্তা করার একটি পদ্ধতি', 1),
('সারা ম্যাম', 'ইংরেজি বিশেষজ্ঞ', 'https://images.unsplash.com/photo-1494790108755-2616c2e9b0d0?w=400', '৮ বছর', 'ভাষা শিখুন, বিশ্বকে জয় করুন', 2),
('রহিম স্যার', 'বিজ্ঞান বিশেষজ্ঞ', 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?w=400', '১২ বছর', 'বিজ্ঞান হলো কৌতূহলের চাবিকাঠি', 3);

-- ------------------------------------------------------------
-- reviews
-- ------------------------------------------------------------
CREATE TABLE reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_name VARCHAR(150) NOT NULL,
    course_id INT UNSIGNED NULL, -- courses(parent) কে পয়েন্ট করে (ব্যাচ-নির্দিষ্ট না); বর্তমানে admin UI তে edit করা যায় না, শুধু course_label (ফ্রি-টেক্সট) ব্যবহার হয়
    course_label VARCHAR(150),
    rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
    comment TEXT,
    image VARCHAR(500),
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO reviews (student_name, course_id, course_label, rating, comment, image, sort_order) VALUES
('রাহুল আহমেদ', 1, 'গণিত মাস্টারি', 5, 'অসাধারণ কোর্স! গণিতে আমার দুর্বলতা সম্পূর্ণ দূর হয়েছে। এখন গণিত আমার প্রিয় বিষয়!', 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?w=100', 1),
('ফাতিমা খাতুন', 2, 'ইংরেজি স্পোকেন', 5, 'খুব ভালো শিক্ষা পেয়েছি। এখন আত্মবিশ্বাসের সাথে ইংরেজি বলতে পারি। ধন্যবাদ!', 'https://images.unsplash.com/photo-1494790108755-2616c2e9b0d0?w=100', 2),
('করিম উল্লাহ', 3, 'বিজ্ঞান অলিম্পিয়াড', 5, 'চমৎকার প্রস্তুতি! অলিম্পিয়াডে ভালো ফলাফল করতে পেরেছি। সত্যিই গর্বিত!', 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?w=100', 3);

-- ------------------------------------------------------------
-- notices
-- ------------------------------------------------------------
CREATE TABLE notices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    content TEXT,
    notice_date DATE NOT NULL,
    expires_at DATETIME NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO notices (title, content, notice_date) VALUES
('🎯 নতুন কোর্স রেজিস্ট্রেশন শুরু', 'গণিত মাস্টারি কোর্সের জন্য রেজিস্ট্রেশন শুরু হয়েছে। সীমিত আসন, তাড়াতাড়ি রেজিস্ট্রেশন করুন!', '2025-09-18'),
('🏆 পরীক্ষার ফলাফল প্রকাশ', 'আগস্ট মাসের মডেল টেস্টের ফলাফল প্রকাশ করা হয়েছে। সবাই অসাধারণ ফলাফল করেছে!', '2025-09-15'),
('🏖️ ছুটির দিন ঘোষণা', 'আগামী ২৫ সেপ্টেম্বর সকল ক্লাস বন্ধ থাকবে। পরবর্তী ক্লাসের জন্য প্রস্তুত থাকুন।', '2025-09-10');

-- ------------------------------------------------------------
-- gallery
-- ------------------------------------------------------------
CREATE TABLE gallery (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    image VARCHAR(500) NOT NULL,
    caption VARCHAR(255),
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO gallery (image, caption, sort_order) VALUES
('https://images.unsplash.com/photo-1523050854058-8df90110c9f1?w=400', 'Gallery 1', 1),
('https://images.unsplash.com/photo-1509228468518-180dd4864904?w=400', 'Gallery 2', 2),
('https://images.unsplash.com/photo-1434030216411-0b793f4b4173?w=400', 'Gallery 3', 3),
('https://images.unsplash.com/photo-1532094349884-543bc11b234d?w=400', 'Gallery 4', 4),
('https://images.unsplash.com/photo-1524995997946-a1c2e315a42f?w=400', 'Gallery 5', 5),
('https://images.unsplash.com/photo-1497633762265-9d179a990aa6?w=400', 'Gallery 6', 6);

-- ------------------------------------------------------------
-- faqs
-- ------------------------------------------------------------
CREATE TABLE faqs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question VARCHAR(500) NOT NULL,
    answer TEXT,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO faqs (question, answer, sort_order) VALUES
('কোর্সে রেজিস্ট্রেশন কিভাবে করব?', 'যেকোনো কোর্সের পেজে গিয়ে "Register" বাটনে ক্লিক করুন। এরপর ফর্ম পূরণ করে সাবমিট করুন। আমাদের টিম আপনার সাথে যোগাযোগ করবে।', 1),
('ক্লাস কি অনলাইনে হবে?', 'হ্যাঁ, আমাদের সকল ক্লাস অনলাইনে লাইভ হয়। রেকর্ডেড ভার্সনও পাবেন যাতে মিস করলেও দেখে নিতে পারেন।', 2),
('কোর্স ফি কিভাবে পরিশোধ করব?', 'বিকাশ, নগদ, রকেট অথবা ব্যাংক ট্রান্সফারের মাধ্যমে ফি পরিশোধ করতে পারবেন। সব ধরনের পেমেন্ট মেথড গ্রহণযোগ্য।', 3),
('কোর্স শেষে কি সার্টিফিকেট পাবো?', 'হ্যাঁ, কোর্স সফলভাবে সম্পন্ন করলে অফিসিয়াল সার্টিফিকেট প্রদান করা হবে। এটি আপনার CV তে অনেক কাজে আসবে।', 4);

-- ------------------------------------------------------------
-- registrations : Register/Order ফর্ম থেকে আসা সব তথ্য (Phase 5 এ ব্যবহার হবে)
-- ------------------------------------------------------------
CREATE TABLE registrations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('course', 'worksheet', 'product') NOT NULL,
    order_group VARCHAR(32) NULL DEFAULT NULL, -- 🛒 একই কার্ট-চেকআউটের আইটেমগুলো এক টোকেনে বাঁধে (worksheet/product); NULL = একক অর্ডার
    item_id INT UNSIGNED NOT NULL, -- type='course' হলে course_batches.id কে পয়েন্ট করে (courses parent টেবিলকে না — একটা ব্যাচই আসল রেজিস্ট্রেশনযোগ্য ইউনিট)
    item_title VARCHAR(255) NOT NULL,
    batch VARCHAR(100), -- শুধু কোর্স টাইপের জন্য — রেজিস্ট্রেশনের সময় course_batches.batch_name থেকে স্ন্যাপশট নেওয়া হয় (ব্যাচের নাম পরে বদলালেও পুরনো রেজিস্ট্রেশনের ব্যাচ অপরিবর্তিত থাকে)
    customer_name VARCHAR(150) NOT NULL,  -- কোর্সের ক্ষেত্রে: শিশুর নাম
    phone VARCHAR(30) NOT NULL,           -- কোর্সের ক্ষেত্রে: মায়ের মোবাইল নম্বর
    email VARCHAR(150),
    address VARCHAR(500),                 -- কোর্সের ক্ষেত্রে: রিসিভারের ঠিকানা (hide_parcel হলে NULL)
    district VARCHAR(100),
    thana VARCHAR(100),
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    notes TEXT,
    -- নিচের কলামগুলো শুধু কোর্স রেজিস্ট্রেশন ফর্মের জন্য (শিশুর মেধা বিকাশ ফর্ম)
    date_of_birth DATE NULL,
    facebook_id VARCHAR(150) NULL,
    father_mobile VARCHAR(30) NULL,
    receiver_name VARCHAR(150) NULL,      -- hide_parcel হলে NULL থাকবে
    receiver_phone VARCHAR(30) NULL,      -- hide_parcel হলে NULL থাকবে
    status ENUM('pending', 'confirmed', 'shipped', 'delivered', 'cancelled') NOT NULL DEFAULT 'pending',
    courier_provider VARCHAR(50),
    courier_consignment_id VARCHAR(100),
    courier_active TINYINT(1) NOT NULL DEFAULT 1, -- অ্যাডমিন এটা বন্ধ করলে এই রেজিস্ট্রেশন কুরিয়ার লিস্টে দেখা যাবে (ইতিহাসের জন্য) কিন্তু বাল্ক-সিলেক্ট/পাঠানোর জন্য বাছাই করা যাবে না — যেমন "এটা কুরিয়ারে যাবে না" এমন confirmed অর্ডার
    delivery_zone VARCHAR(10) NOT NULL DEFAULT '',   -- স্থায়ী ডেলিভারি এলাকা (dhaka/near/outside) — কোর্স পার্সেলে একবার সেট, সব মাসে প্রযোজ্য; মাস-ভিত্তিক ব্যতিক্রম courier_batches.delivery_zone-এ
    fb_group_added TINYINT(1) NOT NULL DEFAULT 0, -- Facebook গ্রুপে যোগ হয়েছে? (কোর্স ট্র্যাকিং)
    messenger_group_added TINYINT(1) NOT NULL DEFAULT 0, -- Messenger গ্রুপে যোগ হয়েছে? (কোর্স ট্র্যাকিং)
    fb_group_by VARCHAR(50) NOT NULL DEFAULT '',   -- ফেসবুক গ্রুপ টিক কে দিয়েছে (মডারেটর ট্র্যাকিং)
    fb_group_at DATETIME NULL,                     -- ফেসবুক গ্রুপ টিক কখন
    msgr_group_by VARCHAR(50) NOT NULL DEFAULT '', -- মেসেঞ্জার গ্রুপ টিক কে দিয়েছে
    msgr_group_at DATETIME NULL,                   -- মেসেঞ্জার গ্রুপ টিক কখন
    group_link_at DATETIME NULL,                   -- অভিভাবক প্রথম কবে গ্রুপের লিংক পেলেন (টাকা যাচাইয়ের পর)
    group_link_via VARCHAR(12) NULL,               -- page / messenger
    income_approved TINYINT(1) NOT NULL DEFAULT 0, -- এই অর্ডার থেকে আয় হিসেবে অনুমোদন করা হয়েছে কিনা (income টেবিলে ডুপ্লিকেট এন্ট্রি ঠেকাতে)
    income_amount DECIMAL(10,2) NULL,               -- অনুমোদনের সময় যে পরিমাণ আয় ধরা হয়েছিল
    due_amount DECIMAL(10,2) NOT NULL DEFAULT 0,   -- এখনো কত টাকা বাকি (তালিকা থেকে অ্যাডমিন লেখেন; 🔴 আয়ের হিসাব ছোঁয় না — শুধু স্মরণ/ট্র্যাকিং)
    admin_note VARCHAR(500) DEFAULT NULL,          -- অ্যাডমিনের সাধারণ মন্তব্য (কুরিয়ার নোট registration_courier_notes থেকে আলাদা; notes = গ্রাহকের নিজের মন্তব্য)
    approved_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_phone_type (phone, type),
    -- কোর্স পার্সেল/গ্রুপ মেলানো/কোর্স ডেটা: `WHERE type='course' AND item_id = ?` ও `GROUP BY item_id`
    -- 🔴 `type` আগে — GROUP BY কোয়েরিতে ওটাই একমাত্র সমান-শর্ত (migrate-registrations-indexes.sql)
    INDEX idx_reg_type_item (type, item_id),
    -- অর্ডার তালিকা: `WHERE status = ? ORDER BY created_at DESC LIMIT 25` + স্ট্যাটাস-গণনা
    INDEX idx_reg_status_created (status, created_at),
    -- 🛒 এক চেকআউটের আইটেমগুলো জোড়া লাগাতে (admin ব্যাজ)
    INDEX idx_reg_order_group (order_group)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- finance_categories : আয়/ব্যয়ের ক্যাটেগরি (কোর্স/ওয়ার্কশিট/প্রোডাক্ট ডিফল্ট + অ্যাডমিন নতুন যোগ করতে পারবে)
-- ------------------------------------------------------------
CREATE TABLE finance_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('income', 'expense') NOT NULL,
    name VARCHAR(100) NOT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0, -- system ক্যাটেগরি (কোর্স/ওয়ার্কশিট/প্রোডাক্ট) ডিলিট করা যাবে না
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_type_name (type, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO finance_categories (type, name, is_system) VALUES
('income', 'কোর্স', 1), ('income', 'ওয়ার্কশিট', 1), ('income', 'প্রোডাক্ট', 1),
('expense', 'কোর্স', 1), ('expense', 'ওয়ার্কশিট', 1), ('expense', 'প্রোডাক্ট', 1);

-- ------------------------------------------------------------
-- income : আয়ের হিসাব — রেজিস্ট্রেশন অনুমোদন করলে অটো তৈরি হয়, অথবা ম্যানুয়ালি যোগ করা যায়
-- ------------------------------------------------------------
CREATE TABLE income (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    registration_id INT UNSIGNED NULL, -- কোনো রেজিস্ট্রেশন অনুমোদন থেকে অটো তৈরি হলে লিংক থাকবে, ম্যানুয়াল হলে NULL
    amount DECIMAL(10,2) NOT NULL,
    description VARCHAR(255),
    income_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES finance_categories(id),
    FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE SET NULL,
    -- 🔴 এক অর্ডারে একটাই আয়ের সারি (অডিট D2) — হাতে লেখা আয়ে registration_id NULL, তাই একাধিক চলে
    UNIQUE KEY uq_income_reg (registration_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- expenses : খরচের হিসাব — অ্যাডমিন ম্যানুয়ালি যোগ করবে
-- ------------------------------------------------------------
CREATE TABLE expenses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    description VARCHAR(255),
    expense_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES finance_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- courier_batches : একটা registration থেকে একাধিক স্বতন্ত্র কুরিয়ার "ব্যাচ"/চালান (যেমন প্রতি মাসে
-- ওয়ার্কশিট পাঠানো একটা চলমান কোর্সের জন্য) — প্রতিটা ব্যাচ নিজের item/amount/স্ট্যাটাস/consignment
-- নিয়ে স্বাধীনভাবে ট্র্যাক হয়। পুরনো courier_order_data টেবিলের জায়গা এটাই নিয়েছে (সেই অব্যবহৃত
-- টেবিলটা ২০২৬-১১-১৪-এ সরানো হয়েছে — migrate-drop-courier-order-data.sql)।
-- ------------------------------------------------------------
CREATE TABLE courier_batches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_id INT UNSIGNED NOT NULL,
    period_label VARCHAR(100) NOT NULL DEFAULT '', -- কোন মাস/কিস্তির চালান বোঝাতে অ্যাডমিন নিজে বসান, যেমন "আগস্ট ২০২৬" বা "৩য় কিস্তি"
    recipient_name VARCHAR(150),
    recipient_phone VARCHAR(30),
    recipient_secondary_phone VARCHAR(30),
    recipient_address VARCHAR(500),
    item_description VARCHAR(255),
    item_quantity INT UNSIGNED DEFAULT 1,
    item_weight DECIMAL(5,2) DEFAULT 0.5,
    item_type TINYINT UNSIGNED DEFAULT 2, -- 1 = Document, 2 = Parcel
    delivery_type TINYINT UNSIGNED DEFAULT 48, -- 48 = Normal Delivery, 12 = On Demand Delivery
    special_instruction VARCHAR(500),
    amount_to_collect DECIMAL(10,2) DEFAULT 0,
    collect_parts VARCHAR(255) NOT NULL DEFAULT '', -- 🧾 এই পার্সেলে কোন কোন কিস্তি তোলা হবে (খাতার সারির id / `delivery`, কমা দিয়ে; খালি = সব)
    courier_provider VARCHAR(50),
    courier_consignment_id VARCHAR(100),
    tracking_url VARCHAR(500),
    delivery_fee DECIMAL(10,2) NULL,
    send_status VARCHAR(20) NOT NULL DEFAULT 'draft', -- draft (তৈরি হয়েছে, পাঠানো হয়নি) | sent (সফল) | failed
    sent_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE,
    INDEX idx_registration (registration_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- courier_shipments : কুরিয়ার API রেসপন্সের raw লগ, প্রতিটা পাঠানোর চেষ্টার জন্য একটা রো —
-- এখন courier_batches এর একটা নির্দিষ্ট ব্যাচের সাথে যুক্ত (batch_id), registration_id ডিনরমালাইজড রাখা
-- হলো সহজ কোয়েরির জন্য
-- ------------------------------------------------------------
CREATE TABLE courier_shipments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_id INT UNSIGNED NOT NULL,
    batch_id INT UNSIGNED NULL,
    provider VARCHAR(50) NOT NULL,
    consignment_id VARCHAR(100),
    tracking_url VARCHAR(500),
    delivery_fee DECIMAL(10,2) NULL, -- কুরিয়ার প্রোভাইডার অর্ডার তৈরির সময় যে ডেলিভারি ফি রিটার্ন করে (Pathao দেয়, Steadfast দেয় না — NULL থাকবে)
    status VARCHAR(50),
    raw_response TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE,
    FOREIGN KEY (batch_id) REFERENCES courier_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- confirmation_downloads : register-thanks.php তে "ডাউনলোড করুন" বাটনে ক্লিক করলে (কনফার্মেশন কার্ড
-- ছবি হিসেবে সেভ করার সময়) একটা লগ এন্ট্রি হয় — অ্যাডমিন প্যানেলে কে কবে ডাউনলোড করেছে দেখা যায়
-- ------------------------------------------------------------
CREATE TABLE confirmation_downloads (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_id INT UNSIGNED NOT NULL,
    ip_address VARCHAR(45),
    downloaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- payment_methods : রেজিস্ট্রেশন/অর্ডার সফল হওয়ার পর থ্যাংক-ইউ পেজে দেখানো পেমেন্ট নাম্বার ও WhatsApp
-- বাটন — অ্যাডমিন থেকে নিয়ন্ত্রিত (admin/payment-methods.php)। channel দিয়ে বিকাশ/নগদ/ব্যাংক/WhatsApp আলাদা,
-- scope_all=0 হলে scope_items (JSON) দিয়ে নির্দিষ্ট কোর্স/আইটেমে সীমাবদ্ধ করা যায়।
-- ------------------------------------------------------------
CREATE TABLE payment_methods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    channel VARCHAR(20) NOT NULL DEFAULT 'bkash',   -- bkash / nagad / rocket / bank / whatsapp / other
    value VARCHAR(150) NOT NULL,                     -- নাম্বার অথবা অ্যাকাউন্ট
    instruction VARCHAR(255) DEFAULT NULL,           -- নির্দেশনা/নোট
    qr_image VARCHAR(255) NOT NULL DEFAULT '',        -- অ্যাডমিনের নিজের bKash/নগদ অ্যাপ থেকে নামানো QR ছবি (ঐচ্ছিক)
    scope_all TINYINT(1) NOT NULL DEFAULT 1,         -- 1 = সব আইটেমে; 0 = নির্দিষ্ট আইটেমে
    scope_items TEXT DEFAULT NULL,                   -- JSON টোকেন লিস্ট (scope_all=0 হলে): ["course:5","product:2"]
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- visitor_logs : পাবলিক সাইটের প্রতিটা পেজ-লোডে একটা এন্ট্রি (includes/site-header.php থেকে) —
-- ডাউনলোড লগ থেকে সম্পূর্ণ আলাদা, সাধারণ ভিজিটর ট্র্যাকিং এর জন্য
-- ------------------------------------------------------------
CREATE TABLE visitor_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45),
    page_url VARCHAR(500),
    user_agent VARCHAR(255),
    visited_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_visited_at (visited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- registration_payments : পেমেন্ট খাতা — এক রেজিস্ট্রেশনে একাধিক কিস্তি (রেজিস্ট্রেশন ফি +
-- প্রতি মাসের বেতন), প্রতিটার নিজের প্রাপ্য/ছাড়/জমা। কিস্তির তালিকা ব্যাচের fee_mode +
-- price + secondary_fee + total_parcels দেখে অটো তৈরি হয় (admin/includes/payments.php)।
-- 🔴 ধাপ ১-এ আয়ের হিসাব (income) ছোঁয় না — শুধু ট্র্যাকিং। দ্রষ্টব্য migrate-payment-ledger.sql
-- ------------------------------------------------------------
CREATE TABLE registration_payments (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_id INT UNSIGNED NOT NULL,
    seq             INT          NOT NULL DEFAULT 0,          -- ক্রম (১, ২, ৩...)
    kind            VARCHAR(20)  NOT NULL DEFAULT 'monthly',  -- registration / monthly / onetime / other / legacy
    label           VARCHAR(100) NOT NULL DEFAULT '',         -- "রেজিস্ট্রেশন ফি" / "১ম মাস"
    month_from      SMALLINT UNSIGNED DEFAULT NULL,          -- এই কিস্তি কোন কালেকশন-মাস (কুরিয়ারের ১ম..Nম পার্সেল) থেকে
    month_to        SMALLINT UNSIGNED DEFAULT NULL,          -- ...কোন মাস পর্যন্ত ঢাকে (পুরনো সারিতে NULL — তখন লেবেল পড়ে আন্দাজ)
    amount_due      DECIMAL(10,2) NOT NULL DEFAULT 0,         -- প্রাপ্য (স্ন্যাপশট — ব্যাচের দাম পরে বদলালেও অক্ষত)
    discount_type   VARCHAR(10)  NOT NULL DEFAULT 'fixed',    -- fixed (৳) / percent (%)
    discount_value  DECIMAL(10,2) NOT NULL DEFAULT 0,         -- অ্যাডমিন যা টাইপ করেছেন
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,         -- 🔴 সার্ভারে হিসাব করা ছাড় (টাকায় জমাট)
    amount_paid     DECIMAL(10,2) NOT NULL DEFAULT 0,         -- জমা
    is_skipped      TINYINT(1)   NOT NULL DEFAULT 0,          -- ১ = এই মাসটা বাদ (মাঝপথে ছেড়ে দিয়েছে) — প্রাপ্য/বাকির হিসাবে ধরা হয় না
    paid_at         DATE         DEFAULT NULL,
    method          VARCHAR(30)  NOT NULL DEFAULT '',
    note            VARCHAR(255) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE,
    INDEX idx_rp_reg (registration_id),
    INDEX idx_rp_seq (registration_id, seq)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- আর্কাইভ/রিস্টোর — ডিলিট করা কনটেন্ট (রো + সব child) JSON বান্ডল হিসেবে রাখে, আসল id সহ ফিরিয়ে আনা যায়
CREATE TABLE archived_items (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    entity_type VARCHAR(40)  NOT NULL,
    original_id INT UNSIGNED NOT NULL,
    label       VARCHAR(255) DEFAULT NULL,
    data_json   LONGTEXT     NOT NULL,
    deleted_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_entity (entity_type),
    KEY idx_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- কুরিয়ার কালেকশন রিডিজাইন (COURIER-REDESIGN-PLAN.md) — per-batch breakdown + কাস্টম নোট + প্রিসেট
ALTER TABLE courier_batches
  ADD COLUMN monthly_multiplier DECIMAL(3,1)  NOT NULL DEFAULT 1       AFTER amount_to_collect,
  ADD COLUMN delivery_zone      VARCHAR(20)             DEFAULT 'dhaka' AFTER monthly_multiplier,
  ADD COLUMN weight_extra       TINYINT(1)     NOT NULL DEFAULT 0       AFTER delivery_zone,
  ADD COLUMN adjustment         DECIMAL(10,2)  NOT NULL DEFAULT 0       AFTER weight_extra,
  ADD COLUMN adjustment_reason  VARCHAR(60)             DEFAULT NULL    AFTER adjustment;

CREATE TABLE courier_note_types (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label      VARCHAR(80) NOT NULL,
  color      VARCHAR(20) NOT NULL DEFAULT 'amber',
  sort_order INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE registration_courier_notes (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registration_id INT UNSIGNED NOT NULL,
  note_type_id    INT UNSIGNED NULL,
  custom_text     VARCHAR(120) DEFAULT NULL,
  color           VARCHAR(20)  DEFAULT NULL,
  FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE,
  FOREIGN KEY (note_type_id)    REFERENCES courier_note_types(id) ON DELETE SET NULL,
  INDEX idx_reg (registration_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('courier_dc_dhaka','60'), ('courier_dc_near','80'), ('courier_dc_outside','120'), ('courier_weight_extra','20');


-- ------------------------------------------------------------
-- social_posts : পাবলিক সাইটের "আমাদের ফেসবুকে" সেকশনে দেখানো পোস্ট/রিলের লিংক
-- (ধরন লিংক দেখেই অটো শনাক্ত হয় — includes/functions.php এর fb_link_kind())
-- ------------------------------------------------------------
CREATE TABLE social_posts (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200) DEFAULT NULL,
    image       VARCHAR(255) DEFAULT NULL,
    excerpt     VARCHAR(300) DEFAULT NULL,
    url         VARCHAR(500) NOT NULL,
    is_featured TINYINT(1)   NOT NULL DEFAULT 0,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order  INT          NOT NULL DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_active_order (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- course_interests : রেজিস্ট্রেশন বন্ধ ("আসছে শীঘ্রই") কোর্সে অভিভাবক আগ্রহ জানিয়ে রাখেন —
-- নতুন ব্যাচ খুললে অ্যাডমিন যোগাযোগ করেন (ওয়েটিং লিস্ট / লিড সংগ্রহ)। পাবলিক course-interest.php ফর্ম থেকে।
-- batch_id → course_batches (ব্যাচ ডিলিট হলে SET NULL, স্ন্যাপশট নাম item_title/batch_name-এ থাকে)।
-- একই নাম্বারে আগে জমা থাকলে ফর্মে অটো-ফিল হয় (ajax-lookup-interest.php)।
-- ------------------------------------------------------------
CREATE TABLE course_interests (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id      INT UNSIGNED DEFAULT NULL,           -- course_batches.id (কোন কোর্স-ব্যাচে আগ্রহ)
    item_title    VARCHAR(255) DEFAULT NULL,           -- কোর্স টাইটেল স্ন্যাপশট
    batch_name    VARCHAR(100) DEFAULT NULL,           -- ব্যাচ নাম স্ন্যাপশট
    contact_phone VARCHAR(20)  NOT NULL,               -- যোগাযোগ নাম্বার
    phone_owner   VARCHAR(10)  NOT NULL DEFAULT 'mother', -- 'mother' / 'father'
    child_name    VARCHAR(150) DEFAULT NULL,           -- শিশুর নাম
    child_dob     DATE         DEFAULT NULL,           -- শিশুর জন্ম তারিখ (বয়স অটো হিসাব, "বয়স কম" লিড পরে ডাকতে)
    facebook_name VARCHAR(150) DEFAULT NULL,           -- ফেসবুক আইডির নাম
    remarks       VARCHAR(500) DEFAULT NULL,           -- মন্তব্য
    reason        VARCHAR(20)  NOT NULL DEFAULT '',    -- কেন এখন পারছেন না: age/busy/money/just_looking/other
    start_when    VARCHAR(20)  NOT NULL DEFAULT '',    -- কবে শুরু করতে চান: now/1_3m/6m/unsure
    status        VARCHAR(20)  NOT NULL DEFAULT 'new', -- new / contacted
    ip_address    VARCHAR(45)  DEFAULT NULL,
    source        VARCHAR(12)  DEFAULT NULL,           -- 'messenger' = ফেসবুক ইনবক্স থেকে তোলা; NULL = ওয়েবসাইটের ফর্ম
    meta_contact_id INT UNSIGNED DEFAULT NULL,         -- meta_contacts.id (FK নয়)
    notified_at   DATETIME     DEFAULT NULL,           -- 💬 WhatsApp-এ জানানোর বোতাম চাপার সময় (গ-৯)
    notified_by   VARCHAR(60)  DEFAULT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (batch_id) REFERENCES course_batches(id) ON DELETE SET NULL,
    INDEX idx_ci_meta_contact (meta_contact_id),
    INDEX idx_ci_phone (contact_phone),
    INDEX idx_ci_status (status),
    INDEX idx_ci_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- users : অভিভাবক (পাবলিক) অ্যাকাউন্ট — কোর্স কেনা অভিভাবক লগইন করে নিজের ড্যাশবোর্ড
-- (কেনা কোর্স, খরচ, প্রাইভেট গ্রুপ লিংক) দেখেন। phone = রেজিস্ট্রেশনের মোবাইল (পরিচয়-চাবি)।
-- অ্যাডমিন approve না দিলে লগইন করা যায় না। USER-ACCOUNT-PLAN.md দ্রষ্টব্য।
-- ------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone         VARCHAR(20)  NOT NULL,
    password_hash VARCHAR(255) DEFAULT NULL,
    google_id     VARCHAR(64)  DEFAULT NULL,          -- ধাপ ২ (Google) — এখন NULL
    email         VARCHAR(150) DEFAULT NULL,
    full_name     VARCHAR(100) DEFAULT NULL,
    verify_dob    DATE         NULL DEFAULT NULL,         -- signup-এ দেওয়া শিশুর জন্ম তারিখ (অ্যাডমিনকে মিল/অমিল দেখাতে, 2026-11-13)
    status        VARCHAR(20)  NOT NULL DEFAULT 'pending', -- pending/approved/rejected/blocked
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    approved_at   TIMESTAMP    NULL DEFAULT NULL,
    approved_by   INT UNSIGNED DEFAULT NULL,
    UNIQUE KEY uq_phone (phone),
    UNIQUE KEY uq_google (google_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_address   VARCHAR(45),
    phone        VARCHAR(20),
    success      TINYINT(1) DEFAULT 0,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_phone_time (phone, attempted_at),
    INDEX idx_ula_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- পুরাতন শিক্ষার্থী — পুরনো Excel/CSV ডেটার রেফারেন্স তালিকা (আয়/কুরিয়ার থেকে সম্পূর্ণ আলাদা;
-- শুধু গণনা, খোঁজা, ও ফোন মিলিয়ে অভিভাবকের পুরনো তথ্য দেখানোর জন্য)। দ্রষ্টব্য migrate-legacy-students.sql
CREATE TABLE legacy_students (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    customer_name  VARCHAR(191) NOT NULL DEFAULT '',
    phone          VARCHAR(30)  NOT NULL DEFAULT '',
    father_mobile  VARCHAR(30)  NOT NULL DEFAULT '',
    course_title   VARCHAR(191) NOT NULL DEFAULT '',
    batch          VARCHAR(100) NOT NULL DEFAULT '',
    date_of_birth  VARCHAR(50)  NOT NULL DEFAULT '',
    facebook_id    VARCHAR(191) NOT NULL DEFAULT '',
    receiver_name  VARCHAR(191) NOT NULL DEFAULT '',
    receiver_phone VARCHAR(30)  NOT NULL DEFAULT '',
    address        TEXT,
    notes          TEXT,
    imported_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ls_phone (phone),
    INDEX idx_ls_course (course_title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- রেজিস্ট্রেশন এরর লগ — পাবলিক ফর্মে কেউ আটকালে কারণসহ লগ (ডায়াগনস্টিক)। দ্রষ্টব্য migrate-registration-errors.sql
CREATE TABLE registration_errors (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    form_type     VARCHAR(20)  NOT NULL DEFAULT '',
    error_message VARCHAR(255) NOT NULL DEFAULT '',
    entered_name  VARCHAR(191) NOT NULL DEFAULT '',
    entered_phone VARCHAR(30)  NOT NULL DEFAULT '',
    item_title    VARCHAR(191) NOT NULL DEFAULT '',
    ip_address    VARCHAR(45)  NOT NULL DEFAULT '',
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_re_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- user_requests : parent-submitted correction request / remark (2026-09-24)
-- Admin reads them in admin/user-requests.php. See migrate-user-account-v2.sql
-- ------------------------------------------------------------
CREATE TABLE user_requests (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    phone           VARCHAR(20)  NOT NULL,
    registration_id INT UNSIGNED DEFAULT NULL,
    item_title      VARCHAR(255) DEFAULT NULL,
    kind            VARCHAR(20)  NOT NULL DEFAULT 'remark',
    message         TEXT         NOT NULL,
    status          VARCHAR(20)  NOT NULL DEFAULT 'new',
    created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    handled_at      TIMESTAMP    NULL DEFAULT NULL,
    INDEX idx_status (status),
    INDEX idx_user (user_id),
    CONSTRAINT fk_ureq_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- user_remember_tokens : "remember me" long-lived login (2026-09-24)
-- Cookie holds the raw value, DB only its sha256; rotated on every use.
-- ------------------------------------------------------------
CREATE TABLE user_remember_tokens (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    token_hash   CHAR(64)     NOT NULL,
    expires_at   DATETIME     NOT NULL,
    created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    last_used_at TIMESTAMP    NULL DEFAULT NULL,
    UNIQUE KEY uq_token (token_hash),
    INDEX idx_user (user_id),
    INDEX idx_expires (expires_at),
    CONSTRAINT fk_urem_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- admin_activity_log : who did what, when (2026-09-24)
-- Written from the central guard admin_require_login() on every POST.
-- See admin/includes/activity.php + migrate-admin-visibility.sql
-- ------------------------------------------------------------
CREATE TABLE admin_activity_log (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id   INT UNSIGNED DEFAULT NULL,
    username   VARCHAR(50)  NOT NULL DEFAULT '',
    role       VARCHAR(20)  NOT NULL DEFAULT '',
    page       VARCHAR(60)  NOT NULL DEFAULT '',
    action     VARCHAR(40)  NOT NULL DEFAULT '',
    target_id  INT UNSIGNED DEFAULT NULL,
    context    VARCHAR(255) NOT NULL DEFAULT '',
    ip_address VARCHAR(45)  NOT NULL DEFAULT '',
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created (created_at),
    INDEX idx_admin (admin_id),
    INDEX idx_page (page)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- GROUP MATCH HISTORY -- every scan on admin/group-match.php
-- (pasted member names + what the matching found). Report only:
-- it never changes a registration, group tick, status or payment.
-- No phone numbers are stored -- see migrate-group-match-runs.sql
-- ------------------------------------------------------------
CREATE TABLE `group_match_runs` (
    `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    -- which course batch was matched (snapshot, so renames never break history)
    `item_id`     INT UNSIGNED NOT NULL DEFAULT 0,
    `item_title`  VARCHAR(255) NOT NULL DEFAULT '',
    `batch`       VARCHAR(100) NOT NULL DEFAULT '',

    -- who ran it
    `admin_id`    INT UNSIGNED DEFAULT NULL,
    `admin_name`  VARCHAR(100) NOT NULL DEFAULT '',

    -- exactly what was pasted into the textarea (capped in PHP at GM_MAX_CHARS)
    `raw_names`   MEDIUMTEXT   NOT NULL,

    -- compact snapshot of the report (see gm_snapshot() in
    -- admin/includes/group-match.php). No phone numbers inside.
    `result_json` MEDIUMTEXT   NOT NULL,

    -- denormalised counters so the history list needs no JSON parsing
    `n_group`     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `n_matched`   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `n_unmatched` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `n_missing`   SMALLINT UNSIGNED NOT NULL DEFAULT 0,

    `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX `idx_item` (`item_id`, `batch`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Parcel waiver / discount booked as an expense (2026-09-30).
-- See database/migrate-parcel-waiver.sql for the full explanation.
-- ------------------------------------------------------------
ALTER TABLE courier_batches
    ADD COLUMN waived_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER adjustment_reason,
    ADD COLUMN waived_reason VARCHAR(255) DEFAULT '' AFTER waived_amount;

ALTER TABLE expenses
    ADD COLUMN registration_id INT UNSIGNED NULL AFTER category_id,
    ADD COLUMN period_label VARCHAR(50) NULL AFTER registration_id,
    ADD COLUMN source VARCHAR(30) NOT NULL DEFAULT '' AFTER period_label,
    ADD KEY idx_exp_source (source, registration_id, period_label),
    ADD CONSTRAINT fk_expenses_registration
        FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE;

-- ------------------------------------------------------------
-- আয়-খরচ ↔ কোর্স-ব্যাচ সংযোগ (২০২৬-১০-০৪)।
-- বিস্তারিত ব্যাখ্যা database/migrate-finance-course-link.sql-এ।
-- 🔴 registration_id থাকা সারিতে এই ঘরগুলো ব্যবহার হয় না — কোর্স/ব্যাচ
--    `registrations` থেকে তাজা পড়া হয় (move-course করলেও হিসাব ঠিক থাকে)।
-- ------------------------------------------------------------
ALTER TABLE income
    ADD COLUMN item_type VARCHAR(20) NULL AFTER registration_id,
    ADD COLUMN item_id INT UNSIGNED NULL AFTER item_type,
    ADD COLUMN item_title VARCHAR(255) NULL AFTER item_id,
    ADD COLUMN batch VARCHAR(100) NULL AFTER item_title,
    ADD KEY idx_income_item (item_type, item_id);

ALTER TABLE expenses
    ADD COLUMN item_type VARCHAR(20) NULL AFTER source,
    ADD COLUMN item_id INT UNSIGNED NULL AFTER item_type,
    ADD COLUMN item_title VARCHAR(255) NULL AFTER item_id,
    ADD COLUMN batch VARCHAR(100) NULL AFTER item_title,
    ADD KEY idx_expenses_item (item_type, item_id);

-- ------------------------------------------------------------
-- 📨 SMS-ভিত্তিক অটো পেমেন্ট যাচাই (২০২৬-১০-০৬)।
-- বিস্তারিত ব্যাখ্যা database/migrate-payment-sms.sql ও PAYMENT-SMS-PLAN.md-এ।
-- 🔴 এই তিনটা টেবিল থেকে কখনো `registration_payments`/`income`-এ লেখা হয় না —
--    যাচাই হওয়া দাবি অপেক্ষা করে, অ্যাডমিন এক ট্যাপে খাতায় বসান।
-- 🔴 বাংলা লেবেল (বিল্ট-ইন প্যাটার্নের নাম সহ) PHP-তে — psms_default_patterns()।
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_sms_patterns` (
    `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `label`               VARCHAR(120)  NOT NULL DEFAULT '',
    `provider`            VARCHAR(30)   NOT NULL DEFAULT '',
    `template`            TEXT          NULL,
    `pattern`             TEXT          NOT NULL,
    `fields_json`         TEXT          NULL,
    `sample_sms`          TEXT          NULL,
    `is_customer_payment` TINYINT(1)    NOT NULL DEFAULT 1,
    `is_active`           TINYINT(1)    NOT NULL DEFAULT 1,
    `sort_order`          INT           NOT NULL DEFAULT 0,
    `created_at`          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_psp_active` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_sms` (
    `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `pattern_id`          INT UNSIGNED  NULL,
    `provider`            VARCHAR(30)   NOT NULL DEFAULT '',
    `sender`              VARCHAR(60)   NOT NULL DEFAULT '',
    `raw_text`            TEXT          NOT NULL,
    `raw_hash`            CHAR(64)      NOT NULL,
    `amount`              DECIMAL(10,2) NULL,
    `sender_number`       VARCHAR(20)   NOT NULL DEFAULT '',
    `trxid`               VARCHAR(40)   NOT NULL DEFAULT '',
    `trxid_norm`          VARCHAR(40)   NOT NULL DEFAULT '',
    `fee`                 DECIMAL(10,2) NULL,
    `balance`             DECIMAL(12,2) NULL,
    `ref_text`            VARCHAR(120)  NOT NULL DEFAULT '',
    `sent_at`             DATETIME      NULL,
    `is_customer_payment` TINYINT(1)    NOT NULL DEFAULT 1,
    `parse_status`        VARCHAR(20)   NOT NULL DEFAULT 'unparsed',
    `claim_id`            INT UNSIGNED  NULL,
    `received_at`         TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_psms_hash` (`raw_hash`),
    INDEX `idx_psms_trx` (`trxid_norm`),
    INDEX `idx_psms_recv` (`received_at`),
    INDEX `idx_psms_open` (`claim_id`, `parse_status`),
    CONSTRAINT `fk_psms_pattern` FOREIGN KEY (`pattern_id`)
        REFERENCES `payment_sms_patterns` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_claims` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `registration_id`  INT UNSIGNED  NULL,
    `item_title`       VARCHAR(255)  NOT NULL DEFAULT '',
    `batch`            VARCHAR(100)  NOT NULL DEFAULT '',
    `channel`          VARCHAR(30)   NOT NULL DEFAULT '',
    `phone`            VARCHAR(20)   NOT NULL DEFAULT '',
    `amount`           DECIMAL(10,2) NOT NULL DEFAULT 0,
    `trxid`            VARCHAR(40)   NOT NULL DEFAULT '',
    `trxid_norm`       VARCHAR(40)   NOT NULL DEFAULT '',
    `status`           VARCHAR(20)   NOT NULL DEFAULT 'new',
    `matched_sms_id`   INT UNSIGNED  NULL,
    `auto_confirmed`   TINYINT(1)    NOT NULL DEFAULT 0,
    `posted_at`        DATETIME      NULL,
    `posted_by`        INT UNSIGNED  NULL,
    `admin_note`       VARCHAR(500)  NOT NULL DEFAULT '',
    `client_ip`        VARCHAR(45)   NOT NULL DEFAULT '',
    `created_at`       TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    `updated_at`       TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_pclaim_trx` (`trxid_norm`),
    INDEX `idx_pclaim_reg` (`registration_id`),
    INDEX `idx_pclaim_status` (`status`, `created_at`),
    CONSTRAINT `fk_pclaim_reg` FOREIGN KEY (`registration_id`)
        REFERENCES `registrations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 🔴 payment_sms.claim_id → payment_claims, ON DELETE SET NULL (দুই টেবিল
--    পরস্পরকে দেখায় বলে এই লিংকটা সবার শেষে ALTER দিয়ে)। দাবি মুছে গেলে SMS-টা
--    আবার "অদাবিকৃত টাকা"-য় ফিরে আসে — নাহলে অনাথ id নিয়ে চিরতরে লুকিয়ে যেত।
ALTER TABLE `payment_sms`
    ADD CONSTRAINT `fk_psms_claim` FOREIGN KEY (`claim_id`)
        REFERENCES `payment_claims` (`id`) ON DELETE SET NULL;

-- শিক্ষার্থীর রিপোর্ট কার্ড / ফলাফল (2026-10-26) — বিস্তারিত migrate-student-reports.sql-এ
CREATE TABLE IF NOT EXISTS student_reports (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone        VARCHAR(20)  NOT NULL DEFAULT '',
    student_name VARCHAR(150) NOT NULL DEFAULT '',
    title        VARCHAR(200) NOT NULL DEFAULT '',
    item_id      INT UNSIGNED NULL,
    item_title   VARCHAR(200) NOT NULL DEFAULT '',
    batch        VARCHAR(160) NOT NULL DEFAULT '',
    file_path    VARCHAR(255) NOT NULL DEFAULT '',
    file_name    VARCHAR(255) NOT NULL DEFAULT '',
    uploaded_by  VARCHAR(50)  NOT NULL DEFAULT '',
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rep_phone (phone),
    INDEX idx_rep_item (item_id, batch)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 📌 করণীয় / রিকোয়ারমেন্ট ইনবক্স (2026-10-28) — WhatsApp স্ক্রিনশটের বিকল্প।
-- সম্পূর্ণ আলাদা স্তর, টাকা/খাতা/আয় কিছুই ছোঁয় না। registration_id nullable, FK CASCADE।
CREATE TABLE IF NOT EXISTS registration_tasks (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_id INT UNSIGNED NULL,
    person_name     VARCHAR(150) NOT NULL DEFAULT '',
    person_phone    VARCHAR(20)  NOT NULL DEFAULT '',
    item_id         INT UNSIGNED NULL,
    item_title      VARCHAR(200) NOT NULL DEFAULT '',
    batch           VARCHAR(160) NOT NULL DEFAULT '',
    type_key        VARCHAR(80)  NOT NULL DEFAULT '',
    note            TEXT         NULL,
    target_month    INT          NULL,
    image_path      VARCHAR(255) NOT NULL DEFAULT '',
    status          VARCHAR(20)  NOT NULL DEFAULT 'open',
    created_by      VARCHAR(50)  NOT NULL DEFAULT '',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    done_by         VARCHAR(50)  NOT NULL DEFAULT '',
    done_at         DATETIME     NULL,
    INDEX idx_rtask_status (status, created_at),
    INDEX idx_rtask_reg (registration_id),
    INDEX idx_rtask_item (item_id),
    CONSTRAINT fk_rtask_reg FOREIGN KEY (registration_id)
        REFERENCES registrations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 📨 যোগাযোগ বার্তা (Get in touch, 2026-10-29) — পাবলিক ভিজিটরের লেখা বার্তা।
-- সম্পূর্ণ আলাদা স্তর, কোনো FK নেই, টাকা/খাতা/আয় কিছুই ছোঁয় না।
CREATE TABLE IF NOT EXISTS contact_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL DEFAULT '',
    phone       VARCHAR(20)  NOT NULL DEFAULT '',
    email       VARCHAR(190) NOT NULL DEFAULT '',
    topic       VARCHAR(80)  NOT NULL DEFAULT '',
    message     TEXT         NULL,
    status      VARCHAR(20)  NOT NULL DEFAULT 'new',
    ip_address  VARCHAR(45)  NOT NULL DEFAULT '',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    handled_at  DATETIME     NULL,
    INDEX idx_cmsg_status (status, id),
    INDEX idx_cmsg_topic (topic)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- WhatsApp-এ খবর পাঠানোর হিসাব (migrate-wa-broadcast.sql, ২০২৬-১২-০৭)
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

SET FOREIGN_KEY_CHECKS = 1;

-- তথ্য মুছে ফেলার অনুরোধ (migrate-data-deletion.sql, ২০২৬-১১-১৭)
CREATE TABLE IF NOT EXISTS data_deletion_requests (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_name VARCHAR(150) NOT NULL DEFAULT '',
    phone          VARCHAR(20)  NOT NULL DEFAULT '',
    phone_hash     CHAR(64)     NOT NULL DEFAULT '',
    channel        VARCHAR(30)  NOT NULL DEFAULT '',
    request_note   TEXT         NULL,
    received_on    DATE         NOT NULL,
    status         VARCHAR(20)  NOT NULL DEFAULT 'new',
    identity_note  VARCHAR(255) NOT NULL DEFAULT '',
    result_json    TEXT         NULL,
    created_by     VARCHAR(50)  NOT NULL DEFAULT '',
    created_at     TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    done_by        VARCHAR(50)  NOT NULL DEFAULT '',
    done_at        DATETIME     NULL,
    INDEX idx_ddr_status (status, received_on),
    INDEX idx_ddr_hash (phone_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ফেসবুক পেইজ ইনবক্স (migrate-meta-inbox.sql, ২০২৬-১১-১৭)
CREATE TABLE IF NOT EXISTS meta_contacts (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    psid        VARCHAR(64)  NOT NULL,
    name        VARCHAR(190) NULL,
    last_text   VARCHAR(255) NULL,
    last_at     DATETIME     NULL,
    last_in_at  DATETIME     NULL,
    unread      INT          NOT NULL DEFAULT 0,
    status      VARCHAR(10)  NOT NULL DEFAULT 'open',
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_meta_psid (psid),
    KEY idx_meta_last (last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS meta_messages (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    contact_id  INT          NOT NULL,
    mid         VARCHAR(190) NULL,
    direction   VARCHAR(4)   NOT NULL,
    source      VARCHAR(12)  NOT NULL DEFAULT 'webhook',
    text        TEXT         NULL,
    attach_json TEXT         NULL,
    sent_by     VARCHAR(100) NULL,
    sent_at     DATETIME     NOT NULL,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_meta_mid (mid),
    KEY idx_meta_contact (contact_id, sent_at),
    CONSTRAINT fk_meta_msg_contact FOREIGN KEY (contact_id) REFERENCES meta_contacts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS meta_comments (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    comment_id    VARCHAR(100) NOT NULL,
    post_id       VARCHAR(100) NULL,
    parent_id     VARCHAR(100) NULL,
    from_id       VARCHAR(64)  NULL,
    from_name     VARCHAR(190) NULL,
    is_page       TINYINT      NOT NULL DEFAULT 0,
    message       TEXT         NULL,
    status        VARCHAR(10)  NOT NULL DEFAULT 'new',
    source        VARCHAR(12)  NOT NULL DEFAULT 'webhook',
    sent_by       VARCHAR(100) NULL,
    commented_at  DATETIME     NOT NULL,
    replied_at    DATETIME     NULL,
    private_reply_at DATETIME  NULL,
    private_reply_by VARCHAR(100) NULL,
    hidden_at     DATETIME     NULL,
    hidden_by     VARCHAR(100) NULL,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_meta_comment (comment_id),
    KEY idx_meta_cstatus (status, commented_at),
    KEY idx_meta_cparent (parent_id),
    KEY idx_meta_cpost (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS meta_posts (
    post_id     VARCHAR(100) NOT NULL PRIMARY KEY,
    message     TEXT         NULL,
    permalink   VARCHAR(255) NULL,
    posted_at   DATETIME     NULL,
    fetched_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    batch_id    INT          NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- জ্ঞানভান্ডার: প্রশ্নোত্তর (qa) ও ডকুমেন্ট (doc)। status: active (শেখা হয়েছে) / proposed (অনুমোদনের অপেক্ষায়) / rejected
CREATE TABLE IF NOT EXISTS meta_kb (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    kind         VARCHAR(8)   NOT NULL DEFAULT 'qa',
    status       VARCHAR(10)  NOT NULL DEFAULT 'active',
    title        VARCHAR(190) NULL,
    question     TEXT         NULL,
    answer       MEDIUMTEXT   NULL,
    channel      VARCHAR(8)   NOT NULL DEFAULT 'both',
    source       VARCHAR(12)  NOT NULL DEFAULT 'admin',
    source_ref   VARCHAR(190) NULL,
    created_by   VARCHAR(100) NULL,
    approved_by  VARCHAR(100) NULL,
    approved_at  DATETIME     NULL,
    created_at   DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL,
    UNIQUE KEY uq_meta_kb_ref (source_ref),
    KEY idx_meta_kb (kind, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- নির্দিষ্ট শব্দে ঠিক করা উত্তর। mode: suggest (শুধু প্রস্তাব) / auto (নিজে থেকে পাঠায়)। channel: both / message / comment
CREATE TABLE IF NOT EXISTS meta_rules (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    keywords     TEXT         NOT NULL,
    reply        TEXT         NOT NULL,
    channel      VARCHAR(8)   NOT NULL DEFAULT 'both',
    mode         VARCHAR(8)   NOT NULL DEFAULT 'suggest',
    is_active    TINYINT      NOT NULL DEFAULT 1,
    sort_order   INT          NOT NULL DEFAULT 0,
    hits         INT          NOT NULL DEFAULT 0,
    last_hit_at  DATETIME     NULL,
    created_at   DATETIME     DEFAULT CURRENT_TIMESTAMP,
    image_id     INT          NULL,
    private_reply TEXT        NULL,
    KEY idx_meta_rules (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- অটো-উত্তরের খাতা — কাকে কখন কোন নিয়মে পাঠানো হলো (একই মানুষকে বারবার না পাঠাতে)
CREATE TABLE IF NOT EXISTS meta_auto_log (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    rule_id   INT          NULL,
    channel   VARCHAR(8)   NOT NULL,
    target    VARCHAR(190) NOT NULL,
    ok        TINYINT      NOT NULL DEFAULT 0,
    error     VARCHAR(255) NULL,
    sent_at   DATETIME     NOT NULL,
    KEY idx_meta_auto (channel, target, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 🤖 ফেসবুক ইনবক্সে AI উত্তর (ধাপ ৩) — migrate-meta-ai.sql

CREATE TABLE IF NOT EXISTS meta_ai_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    channel    VARCHAR(8)    NOT NULL,
    target     VARCHAR(190)  NOT NULL,
    ref        VARCHAR(190)  NULL,
    kind       VARCHAR(8)    NOT NULL,
    model      VARCHAR(60)   NULL,
    in_tok     INT           NOT NULL DEFAULT 0,
    out_tok    INT           NOT NULL DEFAULT 0,
    cache_w    INT           NOT NULL DEFAULT 0,
    cache_r    INT           NOT NULL DEFAULT 0,
    cost_usd   DECIMAL(10,6) NOT NULL DEFAULT 0,
    outcome    VARCHAR(10)   NOT NULL,
    error      VARCHAR(255)  NULL,
    created_at DATETIME      NOT NULL,
    KEY idx_mai_time (created_at),
    KEY idx_mai_ref (channel, ref),
    KEY idx_mai_target (channel, target, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS meta_ai_drafts (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    channel     VARCHAR(8)   NOT NULL,
    target      VARCHAR(190) NOT NULL,
    ref         VARCHAR(190) NULL,
    question    TEXT         NULL,
    draft       TEXT         NULL,
    needs_human TINYINT      NOT NULL DEFAULT 0,
    note        VARCHAR(255) NULL,
    status      VARCHAR(10)  NOT NULL DEFAULT 'new',
    created_at  DATETIME     NOT NULL,
    image_id    INT          NULL,
    KEY idx_maid (channel, target, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 🖼️ ছবির সংগ্রহ — migrate-meta-images.sql
CREATE TABLE IF NOT EXISTS meta_images (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(190) NOT NULL,
    when_text   TEXT         NULL,
    file_path   VARCHAR(255) NOT NULL,
    is_active   TINYINT      NOT NULL DEFAULT 1,
    sort_order  INT          NOT NULL DEFAULT 0,
    uses        INT          NOT NULL DEFAULT 0,
    created_by  VARCHAR(100) NULL,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    KEY idx_meta_images (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 🤖 অ্যাডমিন এজেন্ট — রিপোর্টের ইতিহাস (শুধু সংখ্যা, 2026-12-03)
CREATE TABLE IF NOT EXISTS agent_runs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    trigger_src VARCHAR(10)   NOT NULL DEFAULT 'page',
    counts_json TEXT          NOT NULL,
    n_high      INT           NOT NULL DEFAULT 0,
    n_mid       INT           NOT NULL DEFAULT 0,
    n_low       INT           NOT NULL DEFAULT 0,
    ai_text     TEXT          NULL,
    ai_cost     DECIMAL(10,6) NULL,
    created_at  DATETIME      NOT NULL,
    KEY idx_agent_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 🔗 কোন লিংক থেকে ভর্তি + রেফারেল (২০২৬-১২-০৪, migrate-reg-ref-source.sql)
-- ------------------------------------------------------------
ALTER TABLE registrations ADD COLUMN ref_source VARCHAR(70) DEFAULT NULL, ADD INDEX idx_reg_ref_source (ref_source);
ALTER TABLE users ADD COLUMN ref_code VARCHAR(16) DEFAULT NULL, ADD UNIQUE KEY uq_users_ref_code (ref_code);
CREATE TABLE IF NOT EXISTS ref_visits (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref        VARCHAR(70) NOT NULL,
    created_at DATETIME    NOT NULL,
    KEY idx_ref_visits (ref, created_at),
    KEY idx_ref_visits_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 📚 ডিজিটাল বইয়ের ডেলিভারি (২০২৬-১২-০৯) — অর্ডার-প্রতি একটা ডাউনলোড লিংক
CREATE TABLE ebook_deliveries (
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
