-- 👶 বয়স অনুযায়ী কোর্স (২০২৬-১১-২৭)
-- ব্যাচে শিশুর বয়স-সীমা (বছর)। খালি (NULL) = সব বয়সের জন্য — পুরনো কোনো কোর্স বদলায় না।
-- না চালালেও সাইট ভাঙে না: বয়সের ঘর ও চিপ শুধু দেখা যায় না।
ALTER TABLE course_batches
    ADD COLUMN age_min TINYINT UNSIGNED NULL DEFAULT NULL AFTER image,
    ADD COLUMN age_max TINYINT UNSIGNED NULL DEFAULT NULL AFTER age_min;
