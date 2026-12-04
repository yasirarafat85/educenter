-- ============================================================================
-- migrate-interest-notify.sql — আগ্রহীদের WhatsApp-এ জানানো (২০২৬-১২-০৪, META-GROWTH-PLAN গ-৯)
--   notified_at : কবে "💬 WhatsApp-এ জানান" চাপা হয়েছে (আসলে পাঠানো হলো কিনা জানার উপায় নেই — শুধু WhatsApp খোলা হয়েছে)
--   notified_by : কে চেপেছেন (অ্যাডমিনের ইউজারনেম)
-- না চালালে বোতাম চলে, শুধু "✓ জানানো হয়েছে" মনে থাকে না।
-- ============================================================================
ALTER TABLE course_interests
    ADD COLUMN notified_at DATETIME DEFAULT NULL,
    ADD COLUMN notified_by VARCHAR(60) DEFAULT NULL;
