<?php
// ─────────────────────────────────────────────────────────────────────────────
// 📊 পার্সেল রিপোর্ট (২০২৬-১২-১০, ইউজারের চাওয়া) — কোর্স পার্সেল · গ্রুপ মিলানো ·
//    "অন্য কোর্সেও আছে" — তিনটা এক পাতায়, রিপোর্ট আকারে।
//
// 🔴🔴 পাতাটা কিছুই লেখে না — একটাও POST/DB-লেখা নেই (permissions: parcel/orders view)।
// 🔴 হিসাবের নিয়ম course-parcel.php-এর প্রতিধ্বনি:
//    • শুধু hide_parcel = 0 ব্যাচ, confirmed রেজিস্ট্রেশন;
//    • "বাকি" = সক্রিয় শিক্ষার্থীর ঐ মাসে sent/declined ছাড়া সবকিছু (খসড়া/ব্যর্থ/তৈরিই হয়নি);
//    • মাস-লেবেল `pay_month_label()` (courier_batches.period_label এটাই)।
//    ওগুলো বদলালে এখানেও বদলান।
// 🔴 গ্রুপ মিল = group-match.php-এর সর্বশেষ সেভ করা স্ক্যান (group_match_runs) — এখানে নতুন
//    করে কিছু মেলানো হয় না; স্ন্যাপশটে ফোন নেই, ফোন দরকার হলে registrations থেকে তাজা।
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/nav.php';
require_once __DIR__ . '/includes/payments.php'; // pay_month_label(), pay_fetch_many()
admin_require_login();

$db        = get_db();
$pageTitle = 'পার্সেল রিপোর্ট';
$itemId    = (int) ($_GET['item_id'] ?? 0);

/** সর্বশেষ গ্রুপ-মিল স্ন্যাপশট, item_id ধরে (ব্যাচের নাম মিললে সেটা আগে)। */
function prep_gm_latest(PDO $db, int $itemId, string $batch): ?array
{
    try {
        $st = $db->prepare('SELECT id, batch, created_at, result_json FROM group_match_runs
                            WHERE item_id = :i ORDER BY created_at DESC, id DESC LIMIT 20');
        $st->execute(['i' => $itemId]);
        $rows = $st->fetchAll();
    } catch (\Throwable $e) { return null; }
    $pick = null;
    foreach ($rows as $r) { if ((string) $r['batch'] === $batch) { $pick = $r; break; } }
    if (!$pick && $rows) { $pick = $rows[0]; }
    if (!$pick) { return null; }
    $snap = json_decode((string) $pick['result_json'], true);
    if (!is_array($snap)) { return null; }
    $snap['_id'] = (int) $pick['id'];
    $snap['_at'] = (string) $pick['created_at'];
    return $snap;
}

/** স্ন্যাপশট → তিন বালতি: missing / near / noreg (course-parcel-এর পিকারের হুবহু নিয়ম)। */
function prep_gm_split(?array $snap): array
{
    $out = ['missing' => [], 'near' => [], 'noreg' => []];
    if (!$snap) { return $out; }
    foreach ($snap['entries'] ?? [] as $en) {
        $ms   = $en['matches'] ?? [];
        $hows = array_map(fn($m) => (string) ($m['how'] ?? ''), $ms);
        if (!$hows) { $out['noreg'][] = (string) ($en['name'] ?? ''); continue; }
        if (!array_intersect($hows, ['fb', 'name'])) {
            $out['near'][] = ['name' => (string) ($en['name'] ?? ''),
                              'cands' => array_map(fn($m) => (string) ($m['name'] ?? ''), $ms)];
        }
    }
    foreach ($snap['missing'] ?? [] as $m) { $out['missing'][] = $m; }
    return $out;
}

/** একই মোবাইলের (শেষ ১০ অঙ্ক) অন্য পার্সেল-কোর্স — phone10 => [item_id => ['t' => title, 'n' => শিশুর নাম]]। */
function prep_multi_map(PDO $db): array
{
    $map = [];
    try {
        $rows = $db->query("SELECT r.item_id, r.phone, r.item_title, r.customer_name FROM registrations r
                            JOIN course_batches cb ON cb.id = r.item_id AND cb.hide_parcel = 0
                            WHERE r.type = 'course' AND r.status = 'confirmed' AND r.courier_active = 1")->fetchAll();
        foreach ($rows as $r) {
            $p = phone_last10((string) $r['phone']);
            if ($p !== '') { $map[$p][(int) $r['item_id']] = ['t' => (string) $r['item_title'], 'n' => (string) $r['customer_name']]; }
        }
    } catch (\Throwable $e) { return []; }
    return $map;
}

/** অন্য কোর্সের লেখা — শিশুর নাম আলাদা হলে (ভাই/বোন) বন্ধনীতে। */
function prep_others_text(array $others, string $name): string
{
    $out = [];
    foreach ($others as $o) {
        $n = trim((string) ($o['n'] ?? ''));
        $out[] = (string) ($o['t'] ?? '') . (($n !== '' && mb_strtolower($n) !== mb_strtolower(trim($name))) ? ' (শিশু: ' . $n . ')' : '');
    }
    return implode(', ', $out);
}

$multiMap = prep_multi_map($db);

require __DIR__ . '/includes/layout-top.php';
?>
<style>
.pr-cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:16px}
@media(min-width:768px){.pr-cards{grid-template-columns:repeat(4,minmax(0,1fr))}}
.pr-card{background:rgb(var(--c-surface,255 255 255));border-radius:14px;padding:12px 14px;box-shadow:0 1px 3px rgba(0,0,0,.08);min-width:0}
.pr-card b{display:block;font-size:24px;line-height:1.3}
.pr-card span{font-size:12.5px;color:rgb(var(--c-text-muted,100 116 139))}
.pr-sec{background:rgb(var(--c-surface,255 255 255));border-radius:16px;box-shadow:0 1px 3px rgba(0,0,0,.08);padding:14px 16px;margin-bottom:14px;min-width:0}
.pr-sec h2{font-weight:700;font-size:16px;margin-bottom:8px}
.pr-list{display:flex;flex-wrap:wrap;gap:6px}
.pr-chip{display:inline-block;padding:3px 10px;border-radius:999px;font-size:13px;line-height:1.6;overflow-wrap:anywhere}
.pr-row{padding:7px 0;border-top:1px dashed #e5e7eb;font-size:14px;line-height:1.6;overflow-wrap:anywhere}
.pr-row:first-of-type{border-top:0}
.pr-ok{color:#15803d;font-weight:600}
.pr-mon{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px}
.pr-m{border:1px solid #e5e7eb;border-radius:12px;padding:8px 10px;font-size:13px;line-height:1.6}
.pr-m.due{border-color:#fcd34d;background:#fffbeb}
.pr-m.done{border-color:#86efac;background:#f0fdf4}
@media print{.pr-sec,.pr-card{box-shadow:none;border:1px solid #999;break-inside:avoid}}
</style>
<?php

// ───────────────────────── সব ব্যাচের সারাংশ ─────────────────────────
if (!$itemId) {
    $batches = $db->query(
        "SELECT r.item_id, r.item_title, r.batch, cb.total_parcels,
                COUNT(DISTINCT CASE WHEN r.courier_active = 1 THEN r.id END) act_cnt,
                COUNT(DISTINCT CASE WHEN r.courier_active = 0 THEN r.id END) inact_cnt,
                SUM(CASE WHEN r.courier_active = 1 AND cbz.send_status = 'sent' THEN 1 ELSE 0 END) sent_cnt,
                SUM(CASE WHEN r.courier_active = 1 AND cbz.send_status IN ('sent','declined') THEN 1 ELSE 0 END) done_cnt
         FROM registrations r
         JOIN course_batches cb ON cb.id = r.item_id AND cb.hide_parcel = 0
         LEFT JOIN courier_batches cbz ON cbz.registration_id = r.id
         WHERE r.type = 'course' AND r.status = 'confirmed'
         GROUP BY r.item_id, r.item_title, r.batch, cb.total_parcels
         ORDER BY r.item_title, r.batch"
    )->fetchAll();

    // প্রতি item_id-এর অন্য-কোর্স গণনা
    $multiCnt = [];
    try {
        $rs = $db->query("SELECT r.item_id, r.phone FROM registrations r
                          JOIN course_batches cb ON cb.id = r.item_id AND cb.hide_parcel = 0
                          WHERE r.type='course' AND r.status='confirmed' AND r.courier_active = 1")->fetchAll();
        foreach ($rs as $r) {
            $p = phone_last10((string) $r['phone']);
            if ($p !== '' && count($multiMap[$p] ?? []) >= 2) { $multiCnt[(int) $r['item_id']] = ($multiCnt[(int) $r['item_id']] ?? 0) + 1; }
        }
    } catch (\Throwable $e) { $multiCnt = []; }

    $tot = ['act' => 0, 'left' => 0, 'miss' => 0, 'multi' => 0];
    $rowsOut = [];
    foreach ($batches as $b) {
        $iid   = (int) $b['item_id'];
        $slots = (int) $b['total_parcels'] * (int) $b['act_cnt'];
        $left  = $slots > 0 ? max(0, $slots - (int) $b['done_cnt']) : -1;
        $snapB = prep_gm_latest($db, $iid, (string) $b['batch']);
        $gm    = prep_gm_split($snapB);
        $hasGm = $snapB !== null;
        $rowsOut[] = $b + ['left' => $left, 'gm' => $gm, 'has_gm' => $hasGm, 'multi' => $multiCnt[$iid] ?? 0];
        $tot['act']  += (int) $b['act_cnt'];
        $tot['left'] += max(0, $left);
        $tot['miss'] += count($gm['missing']);
        $tot['multi'] += $multiCnt[$iid] ?? 0;
    }
    ?>
    <div class="mb-4">
        <h1 class="text-2xl font-bold text-gray-800">📊 পার্সেল রিপোর্ট</h1>
        <p class="text-sm text-gray-500 mt-1">সব পার্সেল-কোর্স এক নজরে — কতজন, কত পার্সেল বাকি, গ্রুপে কে নেই, কার আরও কোর্স আছে। কোর্সের নামে চাপলে বিস্তারিত রিপোর্ট। এখান থেকে কিছু বদলায় না।</p>
        <a href="course-compare.php" class="no-print inline-block mt-2 px-3 py-2 rounded-xl bg-indigo-50 text-indigo-700 text-sm font-semibold">🔀 ২-৩টা কোর্স মিলিয়ে দেখুন — কারা একাধিক কোর্সে</a>
    </div>
    <div class="pr-cards">
        <div class="pr-card"><b><?= $tot['act'] ?></b><span>সক্রিয় শিক্ষার্থী</span></div>
        <div class="pr-card"><b class="<?= $tot['left'] ? 'text-amber-700' : 'text-green-700' ?>"><?= $tot['left'] ?></b><span>📦 পার্সেল পাঠানো বাকি</span></div>
        <div class="pr-card"><b class="<?= $tot['miss'] ? 'text-red-700' : 'text-green-700' ?>"><?= $tot['miss'] ?></b><span>👥 গ্রুপে নেই (শেষ স্ক্যান)</span></div>
        <div class="pr-card"><b class="text-indigo-700"><?= $tot['multi'] ?></b><span>👪 আরও কোর্সে আছেন</span></div>
    </div>
    <?php if (!$rowsOut): ?>
        <div class="bg-white rounded-2xl shadow empty-state"><div class="empty-ic"><i data-lucide="bar-chart-3" class="w-8 h-8"></i></div>পার্সেল যায় এমন কোনো confirmed কোর্স রেজিস্ট্রেশন নেই।</div>
    <?php else: ?>
        <div class="bg-white rounded-2xl shadow overflow-x-auto"><table class="w-full text-sm mcard">
            <thead><tr class="text-left text-gray-500 border-b bg-gray-50">
                <th class="py-3 px-4">কোর্স</th><th class="py-3 px-4">ব্যাচ</th><th class="py-3 px-4">শিক্ষার্থী</th>
                <th class="py-3 px-4">পার্সেল বাকি</th><th class="py-3 px-4">গ্রুপে নেই</th>
                <th class="py-3 px-4">কাছাকাছি নাম</th><th class="py-3 px-4">আরও কোর্স</th><th class="py-3 px-4">রিপোর্ট</th>
            </tr></thead>
            <tbody>
            <?php foreach ($rowsOut as $b): ?>
                <tr class="border-b last:border-0">
                    <td class="py-2.5 px-4 font-semibold text-gray-800"><a href="parcel-report.php?item_id=<?= (int) $b['item_id'] ?>" class="hover:underline"><?= e($b['item_title']) ?></a></td>
                    <td class="py-2.5 px-4"><?= e($b['batch'] ?: '—') ?></td>
                    <td class="py-2.5 px-4"><?= (int) $b['act_cnt'] ?> জন<?php if ((int) $b['inact_cnt']): ?> <span class="text-gray-400 text-xs">(+<?= (int) $b['inact_cnt'] ?> নিষ্ক্রিয়)</span><?php endif; ?></td>
                    <td class="py-2.5 px-4"><?= $b['left'] < 0 ? '<span class="text-gray-400">—</span>' : ($b['left'] ? '<span class="text-amber-700 font-bold">' . (int) $b['left'] . ' টি</span>' : '<span class="pr-ok">✓ নেই</span>') ?></td>
                    <td class="py-2.5 px-4"><?= !$b['has_gm'] ? '<span class="text-gray-400 text-xs">মেলানো হয়নি</span>' : (count($b['gm']['missing']) ? '<span class="text-red-700 font-bold">' . count($b['gm']['missing']) . ' জন</span>' : '<span class="pr-ok">✓ সবাই আছে</span>') ?></td>
                    <td class="py-2.5 px-4"><?= $b['has_gm'] && count($b['gm']['near']) ? '<span class="text-amber-700">' . count($b['gm']['near']) . ' টি</span>' : '—' ?></td>
                    <td class="py-2.5 px-4"><?= $b['multi'] ? '<span class="text-indigo-700">' . (int) $b['multi'] . ' জন</span>' : '—' ?></td>
                    <td class="py-2.5 px-4"><a href="parcel-report.php?item_id=<?= (int) $b['item_id'] ?>" class="text-indigo-600 font-semibold inline-block py-1">বিস্তারিত →</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif;
    require __DIR__ . '/includes/layout-bottom.php';
    return;
}

// ───────────────────────── এক ব্যাচের বিস্তারিত রিপোর্ট ─────────────────────────
$cStmt = $db->prepare('SELECT cb.*, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id WHERE cb.id = :id');
$cStmt->execute(['id' => $itemId]);
$course = $cStmt->fetch();
if (!$course) {
    echo '<div class="bg-white rounded-2xl shadow empty-state">কোর্স-ব্যাচটি পাওয়া যায়নি। <a class="text-indigo-600" href="parcel-report.php">← ফিরে যান</a></div>';
    require __DIR__ . '/includes/layout-bottom.php';
    return;
}
$months = max((int) ($course['total_parcels'] ?? 0), 0);

$rq = $db->prepare("SELECT id, customer_name, phone, facebook_id, courier_active, fb_group_added, messenger_group_added
                    FROM registrations WHERE type='course' AND item_id = :i AND status='confirmed' ORDER BY customer_name");
$rq->execute(['i' => $itemId]);
$regs   = $rq->fetchAll();
$active = array_values(array_filter($regs, fn($r) => (int) $r['courier_active'] === 1));
$inact  = array_values(array_filter($regs, fn($r) => (int) $r['courier_active'] !== 1));

// courier_batches: reg_id => period_label => status
$cbMap = [];
if ($regs) {
    $ids = implode(',', array_map(fn($r) => (int) $r['id'], $regs));
    foreach ($db->query("SELECT registration_id, period_label, send_status FROM courier_batches WHERE registration_id IN ($ids)")->fetchAll() as $c) {
        $cbMap[(int) $c['registration_id']][(string) $c['period_label']] = (string) $c['send_status'];
    }
}
$monthStat = [];
for ($m = 1; $m <= $months; $m++) {
    $lbl = pay_month_label($m);
    $s = ['sent' => 0, 'no' => 0, 'due' => []];
    foreach ($active as $r) {
        $st = $cbMap[(int) $r['id']][$lbl] ?? '';
        if ($st === 'sent') { $s['sent']++; }
        elseif ($st === 'declined') { $s['no']++; }
        else { $s['due'][] = (string) $r['customer_name']; }
    }
    $monthStat[$m] = $s;
}
$leftAll = array_sum(array_map(fn($s) => count($s['due']), $monthStat));
$curMonth = 0;
foreach ($monthStat as $m => $s) { if ($s['due']) { $curMonth = $m; break; } }

$snap = prep_gm_latest($db, $itemId, (string) ($course['batch_name'] ?? ''));
$gm   = prep_gm_split($snap);

// অন্য কোর্সেও আছেন
$multi = [];
foreach ($active as $r) {
    $p = phone_last10((string) $r['phone']);
    $others = $multiMap[$p] ?? [];
    unset($others[$itemId]);
    if ($p !== '' && $others) { $multi[] = ['id' => (int) $r['id'], 'name' => (string) $r['customer_name'], 'fb' => (string) ($r['facebook_id'] ?? ''), 'others' => array_values($others)]; }
}
// নিষ্ক্রিয় অথচ গ্রুপে টিক
$removeFromGroup = array_values(array_filter($inact, fn($r) => !empty($r['fb_group_added']) || !empty($r['messenger_group_added'])));
// রেজিস্ট্রেশন id → ফোন (missing তালিকার জন্য, তাজা)
$phoneById = [];
foreach ($regs as $r) { $phoneById[(int) $r['id']] = (string) $r['phone']; }
?>
<div class="mb-4 flex flex-wrap items-start justify-between gap-2">
    <div class="min-w-0">
        <a href="parcel-report.php" class="text-sm text-indigo-600 no-print">← সব কোর্সের রিপোর্ট</a>
        <h1 class="text-2xl font-bold text-gray-800 mt-1">📊 <?= e($course['title']) ?> <span class="text-base text-gray-500">· <?= e($course['batch_name'] ?? '') ?></span></h1>
        <p class="text-sm text-gray-500">তৈরি: <?= e(date('d M Y, h:i A')) ?> · এখান থেকে কিছু বদলায় না।</p>
    </div>
    <div class="flex flex-wrap gap-2 no-print">
        <button type="button" onclick="window.print()" class="px-3 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">🖨️ প্রিন্ট</button>
        <a href="course-parcel.php?item_id=<?= $itemId ?>" class="px-3 py-2 rounded-xl bg-gray-100 text-gray-700 text-sm font-semibold">📦 কোর্স পার্সেল</a>
        <a href="group-match.php?b=<?= e(rawurlencode($itemId . '|' . ($course['batch_name'] ?? ''))) ?><?= $snap ? '&run=' . (int) $snap['_id'] : '' ?>" class="px-3 py-2 rounded-xl bg-gray-100 text-gray-700 text-sm font-semibold">👥 গ্রুপ মিলানো</a>
    </div>
</div>

<div class="pr-cards">
    <div class="pr-card"><b><?= count($active) ?></b><span>সক্রিয় শিক্ষার্থী<?= $inact ? ' (+' . count($inact) . ' নিষ্ক্রিয়)' : '' ?></span></div>
    <div class="pr-card"><b class="<?= $leftAll ? 'text-amber-700' : 'text-green-700' ?>"><?= $months ? $leftAll : '—' ?></b><span>📦 পার্সেল বাকি<?= $curMonth ? ' · এখন মাস ' . $curMonth : '' ?></span></div>
    <div class="pr-card"><b class="<?= $gm['missing'] ? 'text-red-700' : 'text-green-700' ?>"><?= $snap ? count($gm['missing']) : '—' ?></b><span>👥 গ্রুপে নেই</span></div>
    <div class="pr-card"><b class="text-indigo-700"><?= count($multi) ?></b><span>👪 আরও কোর্সে আছেন</span></div>
</div>

<div class="pr-sec">
    <h2>📦 মাস অনুযায়ী পার্সেল</h2>
    <?php if (!$months): ?>
        <p class="text-sm text-gray-500">"মোট কয়বার পার্সেল যাবে" সেট করা হয়নি — কোর্স পার্সেল পাতা থেকে সেট করুন।</p>
    <?php else: ?>
        <div class="pr-mon">
        <?php foreach ($monthStat as $m => $s): $due = count($s['due']); ?>
            <div class="pr-m <?= $due ? 'due' : 'done' ?>">
                <div class="font-bold">মাস <?= $m ?> <?= $due ? '' : '✓' ?></div>
                <div>✓ পাঠানো: <?= $s['sent'] ?></div>
                <?php if ($s['no']): ?><div>⊘ যাবে না: <?= $s['no'] ?></div><?php endif; ?>
                <div class="<?= $due ? 'text-amber-800 font-semibold' : 'text-gray-400' ?>">📦 বাকি: <?= $due ?></div>
            </div>
        <?php endforeach; ?>
        </div>
        <?php if ($curMonth): ?>
            <p class="text-sm mt-3"><b>মাস <?= $curMonth ?>-এ যাঁদের পার্সেল এখনো যায়নি:</b></p>
            <div class="pr-list mt-1"><?php foreach ($monthStat[$curMonth]['due'] as $n): ?><span class="pr-chip bg-amber-50 text-amber-800"><?= e($n) ?></span><?php endforeach; ?></div>
        <?php else: ?>
            <p class="pr-ok text-sm mt-3">✓ সব মাসের পার্সেল হয়ে গেছে।</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="pr-sec">
    <h2>👥 গ্রুপ মিলানো <?php if ($snap): ?><span class="text-xs font-normal text-gray-400">· শেষ স্ক্যান <?= e(date('d M Y', strtotime($snap['_at']))) ?></span><?php endif; ?></h2>
    <?php if (!$snap): ?>
        <p class="text-sm text-gray-500">এই ব্যাচের গ্রুপ এখনো মেলানো হয়নি — উপরের "👥 গ্রুপ মিলানো" বোতাম থেকে স্ক্রিনশট দিন।</p>
    <?php else: ?>
        <p class="text-sm font-semibold text-red-700 mb-1">রেজিস্ট্রেশন আছে কিন্তু গ্রুপে পাইনি (<?= count($gm['missing']) ?>) — এঁদের গ্রুপে যোগ করা বাকি</p>
        <?php if ($gm['missing']): ?>
            <div><?php foreach ($gm['missing'] as $ms): $pid = (int) ($ms['id'] ?? 0); ?>
                <div class="pr-row"><b><?= e($ms['name'] ?? '') ?></b>
                    <?php if (($ms['fb'] ?? '') !== ''): ?> <span class="text-gray-500">· যোগাযোগ নাম: <?= e($ms['fb']) ?></span><?php endif; ?>
                    <?php if (isset($phoneById[$pid])): ?> <span class="text-gray-500">· <?= e($phoneById[$pid]) ?></span><?php endif; ?>
                </div>
            <?php endforeach; ?></div>
        <?php else: ?><p class="pr-ok text-sm">✓ কেউ বাদ নেই।</p><?php endif; ?>

        <?php if ($gm['near']): ?>
            <p class="text-sm font-semibold text-amber-800 mt-4 mb-1">≈ কাছাকাছি নাম — নিশ্চিত নয়, যাচাই করে নিন (<?= count($gm['near']) ?>)</p>
            <div><?php foreach ($gm['near'] as $nr): ?>
                <div class="pr-row">গ্রুপে: <b><?= e($nr['name']) ?></b> <span class="text-gray-500">→ সম্ভবত: <?= e(implode(', ', $nr['cands'])) ?></span></div>
            <?php endforeach; ?></div>
        <?php endif; ?>

        <?php if ($gm['noreg']): ?>
            <p class="text-sm font-semibold text-gray-700 mt-4 mb-1">গ্রুপে আছেন কিন্তু রেজিস্ট্রেশন পাইনি (<?= count($gm['noreg']) ?>)</p>
            <div class="pr-list"><?php foreach ($gm['noreg'] as $n): ?><span class="pr-chip bg-gray-100 text-gray-700"><?= e($n) ?></span><?php endforeach; ?></div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="pr-sec">
    <h2>👪 অন্য কোর্সেও আছেন (<?= count($multi) ?>)</h2>
    <?php if (!$multi): ?>
        <p class="text-sm text-gray-500">এই ব্যাচের কোনো অভিভাবকের (একই মোবাইল) অন্য পার্সেল-কোর্স নেই।</p>
    <?php else: ?>
        <p class="text-xs text-gray-500 mb-1">একই মোবাইল নম্বর দিয়ে মেলানো — পার্সেল একসাথে পাঠানো যায় কিনা ভাবতে কাজে লাগবে।</p>
        <?php foreach ($multi as $mu): ?>
            <div class="pr-row"><span class="text-gray-500">শিশু:</span> <a href="student.php?reg=<?= $mu['id'] ?>" target="_blank" rel="noopener" class="font-semibold text-indigo-700 hover:underline"><?= e($mu['name'] !== '' ? $mu['name'] : ('#' . $mu['id'])) ?></a>
                <span class="text-gray-500">· ফেসবুক আইডি: <b class="text-gray-700"><?= e($mu['fb'] !== '' ? $mu['fb'] : '—') ?></b></span>
                <span class="text-gray-500 block">আরও: <?= e(prep_others_text($mu['others'], $mu['name'])) ?></span></div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if ($removeFromGroup): ?>
<div class="pr-sec">
    <h2>⚠️ নিষ্ক্রিয়, কিন্তু এখনো গ্রুপে টিক দেওয়া (<?= count($removeFromGroup) ?>)</h2>
    <p class="text-xs text-gray-500 mb-1">এঁদের পার্সেল আর যায় না — গ্রুপ থেকে বাদ দেওয়ার কথা ভাবুন।</p>
    <div class="pr-list"><?php foreach ($removeFromGroup as $r): ?><span class="pr-chip bg-red-50 text-red-700"><?= e($r['customer_name']) ?></span><?php endforeach; ?></div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout-bottom.php';
