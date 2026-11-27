-- 👶 বয়সে আধা বছর (যেমন 3.5 থেকে 6) — ২০২৬-১১-২৭
-- migrate-course-age.sql আগের রূপে (পূর্ণ সংখ্যা) চালানো হয়ে থাকলে এটা চালান।
-- আগে বসানো বয়সগুলো অক্ষত থাকে (4 → 4.0)। দুইবার চালালেও ক্ষতি নেই।
ALTER TABLE course_batches
    MODIFY COLUMN age_min DECIMAL(3,1) NULL DEFAULT NULL,
    MODIFY COLUMN age_max DECIMAL(3,1) NULL DEFAULT NULL;
