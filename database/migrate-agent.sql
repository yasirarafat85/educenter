-- 🤖 অ্যাডমিন এজেন্ট — রিপোর্টের ইতিহাস (2026-12-03, AGENT-PLAN.md)
-- phpMyAdmin → SQL ট্যাবে পুরোটা চালান। বারবার চালালেও ক্ষতি নেই (IF NOT EXISTS)।
-- 🔴 শুধু সংখ্যা জমা হয় ("কোন চেকে কত") — কোনো নাম/ফোন/টাকার অঙ্ক নয়।
-- 🔴 টাকা/খাতা/আয় কিছুই ছোঁয় না। না চালালেও এজেন্ট পাতা চলে, শুধু ইতিহাস ও AI-লেখা বাদ যায়।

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
