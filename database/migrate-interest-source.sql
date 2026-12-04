-- ============================================================================
-- migrate-interest-source.sql — আগ্রহ তালিকার উৎস (২০২৬-১২-০৩, META-GROWTH-PLAN.md খ-৫)
-- ফেসবুক ইনবক্স থেকে "💚 আগ্রহ তালিকায় তুলুন" চাপলে কোন উৎস থেকে এলো সেটা মনে রাখা হয়।
--   source          : 'messenger' = মেসেঞ্জার থেকে অ্যাডমিন তুলেছেন; খালি (NULL) = ওয়েবসাইটের ফর্ম
--   meta_contact_id : meta_contacts.id (ঐচ্ছিক, FK নয় — কথোপকথন মুছলেও আগ্রহ থাকে)
-- না চালালেও তোলা যায় (উৎস ছাড়া) — শুধু "📨 মেসেঞ্জার থেকে" ব্যাজ আসে না।
-- ============================================================================
ALTER TABLE course_interests
    ADD COLUMN source VARCHAR(12) DEFAULT NULL,
    ADD COLUMN meta_contact_id INT UNSIGNED DEFAULT NULL,
    ADD INDEX idx_ci_meta_contact (meta_contact_id);
