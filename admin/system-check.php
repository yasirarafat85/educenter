<?php
// ─────────────────────────────────────────────────────────────────────────────
// 🩺 সিস্টেম চেক (২০২৬-১০-১৫) — "কোন SQL এখনো চালানো হয়নি" সেটা দেখায়।
//
// 🔴🔴 এই পাতা **কিছুই লেখে না** — একটাও INSERT/UPDATE/DELETE/ALTER নেই, কোনো
//    POST হ্যান্ডলারও নেই। শুধু `database/migrate-*.sql` ফাইলগুলো পড়ে আর DB-তে
//    সেগুলোর টেবিল/কলাম আছে কিনা মিলিয়ে দেখে। **এখানে কখনো লেখার কোড যোগ
//    করবেন না** — মাইগ্রেশন ইউজার নিজে phpMyAdmin-এ চালান (AI/PHP থেকে
//    `ALTER TABLE` চালালে ভুল হলে ফেরানোর উপায় থাকে না)।
//
// কেন দরকার: git শুধু ফাইল নেয়, টেবিল/কলাম নয়। কোডবেসে ৪৬ জায়গায়
// `db_has_column()`/`psms_ready()` জাতীয় গার্ড আছে যেগুলো কলাম না থাকলে ঐ ঘরটা
// **চুপচাপ উধাও** করে দেয় (সাইট ভাঙে না, কিন্তু ফিচারটাও চলে না)। ফলে কিছু কাজ
// না করলে "বাগ" আর "SQL চলেনি" আলাদা করা যেত না — এই পাতাই সেই অনুমানটা বন্ধ করে।
//
// ইঞ্জিন (বিশুদ্ধ পার্সার) `admin/includes/schema-check.php`-এ।
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/nav.php';
require_once __DIR__ . '/includes/schema-check.php';
require_once __DIR__ . '/includes/php-check.php';
require_once __DIR__ . '/includes/parcel-draft.php'; // 🤖 মাসিক অটো খসড়ার শেষ চালানো (A6)
admin_require_login();

$db        = get_db();
$pageTitle = 'সিস্টেম চেক';

// 🔴 ফোল্ডারটা লাইভে থাকতেই হবে। আগে `.cpanel.yml` ডিপ্লয়ের সময় `database/`
//    মুছে ফেলত (SQL লাইভে দরকার নেই ভেবে) — তাতে এই পাতার পড়ার কিছুই থাকত না,
//    আর "SQL কপি করুন" বোতামও দেওয়া যেত না। এখন ফোল্ডারটা কপি হয় আর ভেতরের
//    deny-all `.htaccess` ফাইলগুলো বাইরে থেকে পড়া বন্ধ করে।
$sqlDir   = dirname(__DIR__) . '/database';
$dirReady = is_dir($sqlDir);

$files   = [];   // প্রতিটা মাইগ্রেশন ফাইলের ফল
$okCount = 0;    // মোট কতগুলো টেবিল/কলাম ঠিক আছে
$missing = 0;    // মোট কতগুলো বাকি
$skipped = sc_skip_files();

if ($dirReady) {
    $paths = glob($sqlDir . '/migrate-*.sql') ?: [];
    sort($paths);
    foreach ($paths as $path) {
        $base = basename($path);
        if (isset($skipped[$base])) { continue; }

        $sql = (string) @file_get_contents($path);
        if ($sql === '') { continue; }

        $parsed = sc_parse_migration($sql);
        $need   = [];   // এই ফাইলের বাকি থাকা জিনিস
        $fine   = 0;

        foreach ($parsed['tables'] as $t) {
            if (db_has_table($db, $t)) { $fine++; }
            else { $need[] = ['kind' => 'table', 'label' => $t]; }
        }
        foreach ($parsed['columns'] as [$t, $c]) {
            // 🔴 টেবিলই না থাকলে তার কলামগুলো আলাদা করে বলা হয় না — তালিকা
            //    অকারণে লম্বা হতো, আর টেবিল বসালে কলামও একসাথেই বসে।
            if (!db_has_table($db, $t)) { continue; }
            if (db_has_column($db, $t, $c)) { $fine++; }
            else { $need[] = ['kind' => 'column', 'label' => $t . '.' . $c]; }
        }

        $okCount += $fine;
        $missing += count($need);

        $files[] = [
            'name'  => $base,
            'ok'    => $fine,
            'need'  => $need,
            'note'  => sc_file_notes()[$base] ?? '',
            'sql'   => $sql,
            'total' => count($parsed['tables']) + count($parsed['columns']),
        ];
    }
}

$pending = array_values(array_filter($files, fn($f) => $f['need'] !== []));
$clean   = array_values(array_filter($files, fn($f) => $f['need'] === [] && $f['total'] > 0));
// ⚪ যেসব ফাইলে একটাও নতুন টেবিল/কলাম নেই (শুধু INDEX যোগ করে) — মিলিয়ে দেখার
//    কিছু নেই। **তবু তালিকায় দেখানো হয়**, নাহলে "সব সবুজ" দেখে ইউজার ভাবতেন
//    ওগুলোও যাচাই হয়েছে। না চালালে কিছু ভাঙে না, শুধু পাতা ধীরে খোলে।
$unknown = array_values(array_filter($files, fn($f) => $f['total'] === 0));

// কোন ডাটাবেসে দেখা হচ্ছে — ইউজার যেন phpMyAdmin-এ ঠিক ঐটাই খোলেন
$dbName = '';
try { $dbName = (string) $db->query('SELECT DATABASE()')->fetchColumn(); } catch (Throwable $e) { $dbName = ''; }

// ── 🔒 PHP ভার্সনের নিরাপত্তা (২০২৬-১০-২২) ───────────────────────────────────
// 🔴 `PHP_VERSION` এখানে পড়া হচ্ছে **একটা ওয়েব রিকোয়েস্টের ভেতর থেকে**, তাই এটা
//    ঠিক ঐ PHP যেটা সাইটের পাতাগুলো পরিবেশন করে। cPanel-এ কমান্ড-লাইনের PHP
//    (`php -v`) আলাদা হতে পারে — এবারের অ্যাডভাইজরিগুলোতেও সেটাই বলা আছে,
//    আর ২০২৬-১০-২২-এ এই ফাঁদেই আমার নোটে ভুল ভার্সন লেখা ছিল।
// 🔴 ইঞ্জিন বিশুদ্ধ (php-check.php) — ini/ভার্সন এখান থেকে তুলে পাস করা হয়।
$phpStat = php_security_status(PHP_VERSION);
$upStat  = php_upload_progress_status(ini_get('session.upload_progress.enabled'), $phpStat['state'] === 'ok');
$phpSapi = php_sapi_name();

require __DIR__ . '/includes/layout-top.php';
?>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2">🩺 সিস্টেম চেক</h1>
    <p class="text-sm text-gray-500 mt-1">
        PHP ভার্সনটা নিরাপদ কিনা, আর নতুন ফিচারের কোন SQL এখনো phpMyAdmin-এ চালানো হয়নি —
        দুটোই এখানে এক নজরে।
        <span class="font-semibold text-gray-700">এই পাতা নিজে কিছুই বদলায় না।</span>
    </p>
</div>

<?php
// 🔴 কার্ডটা `$dirReady` শাখার **বাইরে/আগে** — `database/` ফোল্ডার না থাকলেও
//    (পুরনো ডিপ্লয়) PHP-র অবস্থাটা দেখা যেতেই হবে, ওটা SQL-এর উপর নির্ভর করে না।
$phpTone = [
    // 🔴 'eol'-ও লাল: "ঝুঁকিতে" দাবি করা হচ্ছে না (লেখাটা সৎ), কিন্তু করণীয়
    //    কাজটা একই — শাখা সরানো; অ্যাম্বার দিলে কাজটা ফেলে রাখা হতো।
    'ok'      => ['bg-green-50', 'border-green-200', 'text-green-800', '✅'],
    'old'     => ['bg-red-50',   'border-red-200',   'text-red-800',   '🔴'],
    'eol'     => ['bg-red-50',   'border-red-200',   'text-red-800',   '🔴'],
    'unknown' => ['bg-amber-50', 'border-amber-200', 'text-amber-800', '⚠️'],
][$phpStat['state']];
?>
<div class="<?= $phpTone[0] ?> border <?= $phpTone[1] ?> rounded-2xl p-5 mb-6">
    <p class="<?= $phpTone[2] ?> font-bold text-lg break-all">
        <?= $phpTone[3] ?> <?= e($phpStat['label']) ?>
    </p>
    <p class="text-sm <?= $phpTone[2] ?> mt-1"><?= e($phpStat['detail']) ?></p>

    <div class="text-xs text-gray-600 mt-3 space-y-1">
        <div>
            🧩 সাইটের পাতাগুলো চলছে <b class="break-all"><?= e(PHP_VERSION) ?></b>
            (হ্যান্ডলার <code><?= e($phpSapi) ?></code>)
        </div>
        <?php if ($phpStat['fixed'] !== ''): ?>
            <div>🩹 এই শাখার প্যাচ করা ভার্সন <b><?= e($phpStat['fixed']) ?></b></div>
        <?php endif; ?>
        <div>
            <?= $upStat['ok'] ? '🛡️' : '🔓' ?> <b><?= e($upStat['label']) ?></b> — <?= e($upStat['detail']) ?>
        </div>
    </div>

    <?php if ($phpStat['state'] !== 'ok'): ?>
        <?php /* 🔴 এখান থেকে কিছু বদলানো যায় না — PHP প্যাকেজ হোস্ট আপডেট করে,
                  cPanel-এর MultiPHP Manager শুধু "কোন ডোমেইন কোন শাখায় চলবে"
                  ঠিক করে। তাই করণীয়টা লেখা আছে, কোনো বোতাম নেই। */ ?>
        <div class="text-sm <?= $phpTone[2] ?> mt-3">
            <p class="font-semibold mb-1">কী করবেন:</p>
            <ol class="space-y-1" style="padding-inline-start:1.3rem; list-style:decimal;">
                <li>cPanel → <b>MultiPHP Manager</b> → ডোমেইনের পাশে টিক →
                    <b>PHP <?= e(php_recommended_branch()) ?></b> বেছে <b>Apply</b></li>
                <li>ড্রপডাউনে সংখ্যাটা <b><?= e(php_fixed_versions()[php_recommended_branch()]) ?></b>-এর
                    চেয়ে কম দেখালে হোস্ট এখনো প্যাচ করেনি — তাদের টিকিট দিন
                    (<code>CVE-2026-109618</code> / <code>CVE-2026-109619</code>)</li>
                <li>সরানোর পর এই পাতাটা রিফ্রেশ করুন — উপরের লাইনটা সবুজ হলে কাজ শেষ</li>
            </ol>
            <p class="text-xs mt-2">
                🔴 এটা আমাদের কোডের বাগ নয় — PHP সফটওয়্যারের নিজের ভেতরের, তাই কোড দিয়ে ঠিক করা যায় না।
            </p>
        </div>
    <?php endif; ?>
</div>

<?php // 🤖 মাসিক পার্সেলের অটো খসড়া (A6) — শেষ কবে চলেছে; নিছক পড়া
$pdLast = pd_last_run();
$pdOld  = $pdLast && (time() - (int) strtotime((string) $pdLast['at'])) > 3 * 86400; ?>
<div class="<?= $pdLast && !$pdOld ? 'bg-green-50 border-green-200 text-green-800' : 'bg-amber-50 border-amber-200 text-amber-800' ?> border rounded-2xl p-4 mb-6 text-sm">
    <p class="font-bold mb-1">📦 মাসিক পার্সেলের অটো খসড়া</p>
    <p><?= $pdLast ? e(pd_last_run_text($pdLast)) : 'এখনো একবারও চলেনি।' ?>
       <?= $pdOld ? ' — ৩ দিনের বেশি আগে; cron বন্ধ হয়ে থাকতে পারে।' : '' ?></p>
    <p class="text-xs mt-2 text-gray-600">cPanel → <b>Cron Jobs</b> → Once Per Day → Command:<br>
        <code class="break-all">/usr/local/bin/php <?= e(dirname(__DIR__) . '/cron/monthly-parcels.php') ?></code><br>
        🔴 শুধু খসড়া বানায় — কুরিয়ারে কিছুই পাঠায় না।</p>
</div>

<?php if (!$dirReady): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 mb-6 text-sm text-amber-800">
        <p class="font-bold mb-1">⚠️ <code>database/</code> ফোল্ডারটা সার্ভারে পাওয়া যায়নি</p>
        <p>আগের ডিপ্লয়ে এই ফোল্ডারটা বাদ পড়ত। cPanel → Git Version Control → <b>Update from Remote</b> →
           <b>Deploy HEAD Commit</b> একবার চাপলেই ফোল্ডারটা চলে আসবে, তারপর এই পাতা কাজ করবে।</p>
    </div>
<?php else: ?>

    <?php /* সারাংশ — দুটো কার্ড */ ?>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-2xl shadow p-4">
            <div class="text-xs text-gray-500 mb-1">ঠিক আছে</div>
            <div class="text-2xl font-bold text-green-600"><?= (int) $okCount ?> টি</div>
            <div class="text-xs text-gray-400 mt-1">টেবিল ও কলাম</div>
        </div>
        <div class="bg-white rounded-2xl shadow p-4">
            <div class="text-xs text-gray-500 mb-1">বাকি আছে</div>
            <div class="text-2xl font-bold <?= $missing > 0 ? 'text-red-600' : 'text-green-600' ?>"><?= (int) $missing ?> টি</div>
            <div class="text-xs text-gray-400 mt-1"><?= count($pending) ?> টি ফাইল চালাতে হবে</div>
        </div>
        <div class="bg-white rounded-2xl shadow p-4">
            <div class="text-xs text-gray-500 mb-1">ডাটাবেস</div>
            <div class="text-base font-bold text-gray-800 break-all"><?= e($dbName !== '' ? $dbName : '—') ?></div>
            <div class="text-xs text-gray-400 mt-1"><?= DEV_MODE ? '🟡 লোকাল (DEV_MODE)' : '🟢 লাইভ সার্ভার' ?></div>
        </div>
    </div>

    <?php if ($missing === 0): ?>
        <div class="bg-green-50 border border-green-200 rounded-2xl p-5 mb-6">
            <p class="text-green-800 font-bold text-lg">✅ সব SQL চালানো হয়ে গেছে — কিছুই বাকি নেই।</p>
            <p class="text-sm text-green-700 mt-1">
                অর্থাৎ কোনো ফিচার কাজ না করলে সেটা <b>মাইগ্রেশনের কারণে নয়</b> — আমাকে বাগ হিসেবে জানান।
            </p>
        </div>
    <?php else: ?>
        <div class="bg-red-50 border border-red-200 rounded-2xl p-5 mb-6">
            <p class="text-red-800 font-bold text-lg mb-2">⚠️ <?= count($pending) ?> টি SQL ফাইল এখনো চালানো হয়নি</p>
            <p class="text-sm text-red-700 mb-3">নিচের প্রতিটা ফাইলের জন্য এই ৩ ধাপ:</p>
            <ol class="text-sm text-red-800 list-decimal space-y-1" style="padding-inline-start:1.3rem;">
                <li><b>📋 SQL কপি করুন</b> বোতামে চাপুন</li>
                <li>cPanel → <b>phpMyAdmin</b> → বাঁ পাশে <code><?= e($dbName !== '' ? $dbName : 'আপনার ডাটাবেস') ?></code> বেছে নিন → উপরের <b>SQL</b> ট্যাব</li>
                <li>বড় ঘরে পেস্ট করে <b>Go</b> চাপুন → তারপর এই পাতায় ফিরে এসে রিফ্রেশ করুন</li>
            </ol>
            <p class="text-xs text-red-600 mt-3">
                🔴 এগুলো <b>কিছু মুছে না</b> — শুধু নতুন টেবিল/কলাম যোগ করে। একই ফাইল দুইবার চালালে
                "already exists" লেখা আসতে পারে, তাতে কোনো ক্ষতি নেই।
            </p>
        </div>

        <?php foreach ($pending as $f): ?>
            <div class="bg-white rounded-2xl shadow p-4 mb-4" style="box-shadow: inset 3px 0 0 #DC2626;">
                <div class="font-bold text-gray-800 break-all">📄 database/<?= e($f['name']) ?></div>
                <?php if ($f['note'] !== ''): ?>
                    <div class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 mt-2">
                        <b>না চালালে কাজ করবে না:</b> <?= e($f['note']) ?>
                    </div>
                <?php endif; ?>

                <div class="text-sm text-gray-600 mt-3">
                    <b><?= count($f['need']) ?> টি জিনিস নেই</b><?= $f['ok'] > 0 ? ' (' . (int) $f['ok'] . ' টি আগেই আছে)' : '' ?>:
                </div>
                <ul class="text-xs text-gray-600 mt-1 space-y-0.5">
                    <?php foreach ($f['need'] as $n): ?>
                        <li><?= $n['kind'] === 'table' ? '🗃️ টেবিল' : '🔹 কলাম' ?>
                            <code class="break-all"><?= e($n['label']) ?></code></li>
                    <?php endforeach; ?>
                </ul>

                <div class="flex flex-wrap gap-2 mt-3">
                    <button type="button" class="sc-copy bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold">
                        📋 SQL কপি করুন
                    </button>
                    <button type="button" class="sc-show bg-gray-100 text-gray-700 px-4 py-2 rounded-lg text-sm">
                        ▸ SQL দেখুন
                    </button>
                </div>
                <?php /* 🔴 লেখাটা <textarea>-তে, যাতে কপি-ফলব্যাক (execCommand) কাজ করে
                          আর ব্রাউজার ভেতরের `<` `>` ট্যাগ ভেবে না বসে। */ ?>
                <textarea class="sc-sql w-full mt-3 text-xs font-mono border rounded-lg p-2"
                          rows="12" readonly style="display:none;"><?= e($f['sql']) ?></textarea>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($clean): ?>
        <details class="bg-white rounded-2xl shadow p-4">
            <summary class="cursor-pointer font-semibold text-gray-700">
                ✅ চালানো হয়ে গেছে — <?= count($clean) ?> টি ফাইল
            </summary>
            <ul class="mt-3 space-y-1 text-sm text-gray-600">
                <?php foreach ($clean as $f): ?>
                    <li class="flex items-start gap-2">
                        <span class="text-green-600">✓</span>
                        <span class="min-w-0">
                            <code class="break-all"><?= e($f['name']) ?></code>
                            <span class="text-xs text-gray-400">(<?= (int) $f['ok'] ?> টি)</span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <?php if ($unknown): ?>
        <details class="bg-white rounded-2xl shadow p-4 mt-4">
            <summary class="cursor-pointer font-semibold text-gray-700">
                ⚪ মিলিয়ে দেখা যায় না — <?= count($unknown) ?> টি ফাইল (শুধু গতি বাড়ায়)
            </summary>
            <p class="text-xs text-gray-500 mt-2">
                এই ফাইলগুলো নতুন কোনো টেবিল/কলাম বানায় না — শুধু ইনডেক্স যোগ করে, অর্থাৎ পাতা দ্রুত খোলে।
                চালানো হয়েছে কিনা কোড থেকে বোঝার উপায় নেই, কিন্তু <b>না চালালে কিছুই ভাঙে না</b>।
                নিশ্চিত হতে চাইলে একবার চালিয়ে নিতে পারেন (দুইবার চালালেও ক্ষতি নেই)।
            </p>
            <ul class="mt-2 space-y-1 text-sm text-gray-600">
                <?php foreach ($unknown as $f): ?>
                    <li><code class="break-all"><?= e($f['name']) ?></code></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

<?php endif; ?>

<?php /* 🔴 নিজের আলাদা স্ক্রিপ্ট-ব্লক — layout-bottom-এর বড় স্ক্রিপ্টের ভেতরে নয়
          (ওখানে কিছু ভাঙলে সাইডবার/মডাল/টোস্ট সব একসাথে মরে)। */ ?>
<script>
(function () {
    document.querySelectorAll('.sc-show').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var ta = btn.closest('.bg-white').querySelector('.sc-sql');
            if (!ta) { return; }
            var open = ta.style.display !== 'none';
            ta.style.display = open ? 'none' : 'block';
            btn.textContent = open ? '▸ SQL দেখুন' : '▾ লুকান';
        });
    });

    document.querySelectorAll('.sc-copy').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var ta = btn.closest('.bg-white').querySelector('.sc-sql');
            if (!ta) { return; }
            var done = function () { btn.textContent = '✅ কপি হয়েছে'; setTimeout(function () { btn.textContent = '📋 SQL কপি করুন'; }, 2500); };
            // navigator.clipboard শুধু HTTPS-এ চলে — না পারলে পুরনো পথে
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(ta.value).then(done, function () { legacy(); });
            } else { legacy(); }
            function legacy() {
                var vis = ta.style.display;
                ta.style.display = 'block';
                ta.select();
                try { document.execCommand('copy'); done(); }
                catch (e) { btn.textContent = '⚠️ কপি হয়নি — "SQL দেখুন" চেপে হাতে কপি করুন'; }
                ta.style.display = vis;
            }
        });
    });
})();
</script>

<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
