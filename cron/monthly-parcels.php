<?php
// 🤖 মাসিক পার্সেলের অটো খসড়া (অডিট A6) — cPanel Cron Job এটা চালায়।
//
// সেটআপ (cPanel → Cron Jobs → Once Per Day, যেমন রোজ সকাল ৭টা):
//   /usr/local/bin/php /home/<ইউজার>/public_html/cron/monthly-parcels.php
//
// প্রতিটা কোর্স-ব্যাচের প্রথম যে মাসে পার্সেল বাকি, সেই মাসে যাদের এখনো কোনো সারি নেই
// তাদের **খসড়া** বসায় (অঙ্কসহ)। 🔴🔴 কখনো কুরিয়ারে পাঠায় না — পাঠান অ্যাডমিন নিজে।
// আগে থেকে থাকা কোনো সারি ছোঁয়া হয় না। রোজ চালালেও ক্ষতি নেই (দুইবার বসে না)।

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('এই স্ক্রিপ্ট শুধু সার্ভারের নির্ধারিত সময়ে (cron) চলে।');
}

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../admin/includes/parcel-draft.php';

$stamp = date('Y-m-d H:i:s');
try {
    $res = pd_make_drafts(get_db());
    pd_log_result($res, 'cron');
    fwrite(STDOUT, "[$stamp] ✅ {$res['made']} টি খসড়া বানানো হয়েছে ({$res['batches']} টি ব্যাচে)"
        . ($res['skipped_locked'] ? ", {$res['skipped_locked']} টি ব্যাচ তখন ব্যস্ত ছিল — পরের বার" : '') . "\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[$stamp] ❌ ব্যর্থ: " . $e->getMessage() . "\n");
    exit(1);
}
