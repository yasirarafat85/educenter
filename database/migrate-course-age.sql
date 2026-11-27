-- 👶 বয়স অনুযায়ী কোর্স (২০২৬-১১-২৭)
-- ব্যাচে শিশুর বয়স-সীমা (বছর, আধা বছরও — যেমন 3.5)। খালি (NULL) = সব বয়সের জন্য।
-- না চালালেও সাইট ভাঙে না: বয়সের ঘর ও চিপ শুধু দেখা যায় না।
ALTER TABLE course_batches
    ADD COLUMN age_min DECIMAL(3,1) NULL DEFAULT NULL AFTER image,
    ADD COLUMN age_max DECIMAL(3,1) NULL DEFAULT NULL AFTER age_min;
