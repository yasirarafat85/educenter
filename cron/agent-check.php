<?php
// 🤖 এজেন্ট — রোজের অটো চেক (২০২৬-১২-০৩, AGENT-PLAN.md)
//
// সেটআপ (cPanel → Cron Jobs → Once a day → Command):
//   php /home/<ইউজার>/public_html/cron/agent-check.php
//
// কী করে: সব চেক চালিয়ে "কোন চেকে কত" সংখ্যাটা ইতিহাসে (agent_runs) রাখে —
// অ্যাডমিন "🤖 এজেন্ট রিপোর্ট" পাতায় আগের দিনের সাথে তুলনা দেখেন।
// 🔴 শুধু পড়ে আর সংখ্যা লেখে — টাকা/অর্ডার/পার্সেল কিছুই বদলায় না।
// 🔴 শুধু CLI — ব্রাউজার থেকে চালানো যায় না।
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('এই স্ক্রিপ্ট শুধু সার্ভারের নির্ধারিত সময়ে (cron) চলে।');
}

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../admin/includes/agent.php';

$db = get_db();
$stamp = date('Y-m-d H:i:s');
if (!agent_ready($db)) {
    fwrite(STDERR, "[$stamp] ❌ agent_runs টেবিল নেই — database/migrate-agent.sql চালান।\n");
    exit(1);
}
$results = agent_run($db, true);
$counts  = agent_counts($results);
$id      = agent_save_run($db, $counts, 'cron');
$t       = agent_level_totals($counts, agent_defs_by_key());
fwrite(STDOUT, "[$stamp] ✅ এজেন্ট চেক #$id — জরুরি {$t['high']} · কাজ বাকি {$t['mid']} · মনে রাখার মতো {$t['low']}\n");
exit(0);
