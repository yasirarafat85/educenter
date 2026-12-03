-- ফেসবুক কমেন্ট অটোমেশন (২০২৬-১২-০৩)
--   ১. পোস্ট ↔ কোর্স জোড়া        → meta_posts.batch_id
--   ২. কমেন্ট → ইনবক্সে বিস্তারিত  → meta_rules.private_reply
--   ৩. স্প্যাম লুকানো              → meta_comments.hidden_at / hidden_by
-- সবগুলো ঐচ্ছিক ঘর — না চালালেও সাইট ও ইনবক্স আগের মতোই চলে (ঐ সুবিধাগুলো শুধু দেখা যায় না)।
-- 🔴 কোনো সারি মোছে বা বদলায় না।

ALTER TABLE meta_posts    ADD COLUMN batch_id      INT          NULL;
ALTER TABLE meta_rules    ADD COLUMN private_reply TEXT         NULL;
ALTER TABLE meta_comments ADD COLUMN hidden_at     DATETIME     NULL;
ALTER TABLE meta_comments ADD COLUMN hidden_by     VARCHAR(100) NULL;
