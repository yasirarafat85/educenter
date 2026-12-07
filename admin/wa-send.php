<?php
// 📣 WhatsApp-এ খবর পাঠানো (২০২৬-১২-০৭) — ইঞ্জিন admin/includes/broadcast.php
// 🔴 কিছুই নিজে পাঠানো হয় না: প্রতিটা বোতাম WhatsApp খোলে বার্তা বসিয়ে, Send চাপেন অ্যাডমিন।
// 🔴 টাকা/খাতা/অর্ডার কিছুই ছোঁয় না।
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/broadcast.php';

$db = get_db();
$logReady = bc_log_ready($db);
$campaigns = bc_campaigns();

$fKeys = ['src', 'has', 'hasb', 'not', 'amin', 'amax', 'q', 'show'];
function bc_filters_from(array $src): array
{
    $f = [];
    foreach (['src', 'has', 'hasb', 'not', 'q'] as $k) { $f[$k] = mb_substr(trim((string) ($src[$k] ?? '')), 0, 200); }
    foreach (['amin', 'amax'] as $k) {
        $v = trim((string) ($src[$k] ?? ''));
        $f[$k] = ($v !== '' && is_numeric($v) && (float) $v >= 0 && (float) $v <= 40) ? (string) (float) $v : '';
    }
    if (!in_array($f['src'], ['', 'all', 'reg', 'legacy', 'interest'], true)) { $f['src'] = ''; }
    $show = (string) ($src['show'] ?? '');
    $f['show'] = in_array($show, ['all', 'pending', 'done'], true) ? $show : 'pending';
    if ($f['has'] === '') { $f['hasb'] = ''; }
    return $f;
}
function bc_url(array $over = []): string
{
    global $activeFilters;
    $q = array_filter(array_merge($activeFilters, $over), fn($v) => $v !== null && $v !== '');
    return 'wa-send.php' . ($q ? '?' . http_build_query($q) : '');
}

$action = $_GET['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
    if (!csrf_verify()) {
        set_flash('error', 'ফর্ম টোকেন মিলছে না — পাতাটা আবার খুলে চেষ্টা করুন।');
        redirect('wa-send.php');
    }
    $campId = (string) ($_POST['c'] ?? '');
    $f = bc_filters_from($_POST);
    $back = 'wa-send.php?' . http_build_query(array_filter(['c' => $campId] + $f, fn($v) => $v !== ''));

    if ($action === 'camp-save') {
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80);
        $msg  = mb_substr(str_replace("\r\n", "\n", trim((string) ($_POST['msg'] ?? ''))), 0, BC_MAX_MSG);
        $link = bc_clean_link((string) ($_POST['link'] ?? ''));
        if ($name === '' || $msg === '') {
            set_flash('error', 'খবরের নাম আর বার্তা দুটোই লিখুন।');
            redirect($back);
        }
        if (trim((string) ($_POST['link'] ?? '')) !== '' && $link === '') {
            set_flash('error', 'লিংকটা ঠিক নয় — https:// দিয়ে শুরু হওয়া পুরো লিংক দিন।');
            redirect($back);
        }
        $list = $campaigns;
        if ($campId !== '' && isset($list[$campId])) {
            $list[$campId] = array_merge($list[$campId], ['name' => $name, 'msg' => $msg, 'link' => $link]);
        } else {
            $campId = bin2hex(random_bytes(4));
            $list[$campId] = ['id' => $campId, 'name' => $name, 'msg' => $msg, 'link' => $link, 'created' => date('Y-m-d H:i')];
        }
        bc_campaigns_save($list);
        set_flash('success', '✅ "' . $name . '" সেভ হলো — এখন নিচের তালিকা থেকে পাঠান।');
        redirect('wa-send.php?' . http_build_query(array_filter(['c' => $campId] + $f, fn($v) => $v !== '')));
    }

    if (!isset($campaigns[$campId])) {
        set_flash('error', 'খবরটা পাওয়া যায়নি — আগে একটা খবর বেছে নিন।');
        redirect('wa-send.php');
    }
    $camp = $campaigns[$campId];

    if ($action === 'delete' && ($_POST['what'] ?? '') === 'camp') {
        unset($campaigns[$campId]);
        bc_campaigns_save($campaigns);
        if ($logReady) {
            try { $db->prepare('DELETE FROM wa_campaign_sends WHERE campaign_key = :c')->execute(['c' => $campId]); } catch (Throwable $e) {}
        }
        set_flash('success', 'খবরটা মুছে ফেলা হলো।');
        redirect('wa-send.php');
    }

    $people = bc_people($db);
    $sent = bc_sent_map($db, $campId);

    if ($action === 'next') {
        if (!$logReady) {
            set_flash('error', '"পরের জন" চালাতে আগে SQL চালান (সিস্টেম চেক দেখুন)।');
            redirect($back);
        }
        $f['show'] = 'pending';
        $list = bc_filter($people, $f, $sent);
        $p = reset($list);
        if (!$p) {
            set_flash('success', '🎉 এই তালিকায় আর কেউ বাকি নেই।');
            redirect($back);
        }
        bc_mark($db, $campId, $p['phone10'], 'sent');
        header('Location: ' . bc_wa_url($camp, $p));
        exit;
    }

    $ph = phone_last10((string) ($_POST['p'] ?? ''));
    if (!isset($people[$ph])) {
        set_flash('error', 'এই নম্বরটা তালিকায় নেই।');
        redirect($back);
    }
    $p = $people[$ph];

    if ($action === 'send') {
        if (isset($sent[$ph]) && $sent[$ph]['status'] === 'sent' && empty($_POST['again'])) {
            set_flash('error', 'এঁকে এই খবর আগেই পাঠানো হয়েছে — আবার পাঠাতে "আবার পাঠান" চাপুন।');
            redirect($back);
        }
        bc_mark($db, $campId, $ph, 'sent');
        header('Location: ' . bc_wa_url($camp, $p));
        exit;
    }
    if ($action === 'skip') {
        bc_mark($db, $campId, $ph, 'skipped');
        set_flash('success', '⏭ বাদ দেওয়া হলো — আর তালিকায় আসবে না।');
        redirect($back);
    }
    if ($action === 'unmark') {
        bc_unmark($db, $campId, $ph);
        set_flash('success', '↩ চিহ্ন তুলে দেওয়া হলো — আবার বাকি তালিকায় এসেছে।');
        redirect($back);
    }
    redirect($back);
}

/* ── দেখানো ─────────────────────────────────────────────────────────────── */
$campId = (string) ($_GET['c'] ?? '');
if (!isset($campaigns[$campId])) { $campId = ''; }
$camp = $campId !== '' ? $campaigns[$campId] : null;
$editing = isset($_GET['new']) ? null : $camp;

$activeFilters = ['c' => $campId] + bc_filters_from($_GET);
$f = $activeFilters;
$skippedNums = 0;
$people = bc_people($db, $skippedNums);
$courseOpts = bc_course_options($people);
$sent = $camp ? bc_sent_map($db, $campId) : [];
$list = bc_filter($people, $camp ? $f : ['show' => 'all'] + $f, $sent);
$total = count($list);
$perPage = BC_PER_PAGE;
$pages = max(1, (int) ceil($total / $perPage));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$shown = array_slice($list, ($page - 1) * $perPage, $perPage, true);
$todayCount = bc_today_count($db);
$sentCount = count(array_filter($sent, fn($r) => $r['status'] === 'sent'));

// খোলা কোর্সের লিংক (লিংকের ঘরে বেছে বসানোর জন্য)
$openLinks = [];
try {
    foreach ($db->query('SELECT cb.*, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id WHERE cb.is_active = 1 ORDER BY cb.sort_order, cb.id') as $b) {
        if (course_reg_open($b)) {
            $openLinks[] = ['label' => $b['title'] . ($b['batch_name'] !== '' ? ' — ' . $b['batch_name'] : ''), 'url' => item_share_url($b, 'course')];
        }
    }
} catch (Throwable $e) {}

$srcLabels = ['all' => 'সবাই', 'reg' => '🎓 রেজিস্ট্রেশন', 'legacy' => '📜 পুরাতন', 'interest' => '💚 আগ্রহী'];
$statusLabels = ['pending' => 'অপেক্ষমাণ', 'confirmed' => 'কনফার্ম', 'shipped' => 'পাঠানো', 'delivered' => 'পৌঁছেছে'];
$typeLabels = ['course' => 'কোর্স', 'worksheet' => 'ওয়ার্কশিট', 'product' => 'প্রোডাক্ট'];

$pageTitle = 'WhatsApp-এ খবর পাঠান';
require __DIR__ . '/includes/layout-top.php';
?>
<style>
.bc-card{background:#fff;border:1px solid rgb(var(--c-border,229 231 235));border-radius:14px;padding:14px}
.bc-grid{display:grid;gap:12px}
.bc-in{width:100%;min-width:0;border:1px solid #d1d5db;border-radius:10px;padding:9px 11px;font-size:16px;background:#fff;color:inherit}
.bc-chip{display:inline-flex;align-items:center;gap:4px;border:1px solid #d1d5db;border-radius:999px;padding:4px 10px;font-size:13px;background:#f9fafb;cursor:pointer}
.bc-chip:hover{background:#eef2ff}
.bc-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.bc-fl{display:grid;gap:8px;grid-template-columns:repeat(auto-fill,minmax(150px,1fr))}
.bc-fl label{font-size:12px;color:#6b7280;display:block;margin-bottom:2px}
.bc-p{border:1px solid #e5e7eb;border-radius:14px;padding:12px;background:#fff;box-shadow:inset 4px 0 0 var(--bc-c,#9ca3af);min-width:0}
.bc-p.done{--bc-c:#16a34a;background:#f0fdf4}
.bc-p.skip{--bc-c:#9ca3af;background:#f9fafb;opacity:.8}
.bc-p.wait{--bc-c:#f59e0b}
.bc-tag{display:inline-block;font-size:12px;border-radius:8px;padding:2px 8px;margin:2px 4px 2px 0;background:#f3f4f6;color:#374151;word-break:break-word}
.bc-tag.reg{background:#eef2ff;color:#3730a3}.bc-tag.leg{background:#fef3c7;color:#92400e}.bc-tag.int{background:#dcfce7;color:#166534}
.bc-prev{white-space:pre-wrap;font-size:13px;background:#f0fdf4;border:1px dashed #86efac;border-radius:10px;padding:8px;margin-top:8px;word-break:break-word}
.bc-btn{display:inline-flex;align-items:center;gap:6px;border-radius:10px;padding:8px 14px;font-weight:600;font-size:14px;border:0;cursor:pointer}
.bc-wa{background:#16a34a;color:#fff}.bc-wa:hover{background:#15803d}
.bc-gh{background:#f3f4f6;color:#374151}.bc-gh:hover{background:#e5e7eb}
.bc-next{background:#16a34a;color:#fff;font-size:16px;padding:12px 20px;border-radius:12px}
.bc-warn{background:#fef3c7;border:1px solid #fcd34d;color:#92400e;border-radius:12px;padding:10px 12px;font-size:14px}
.bc-list{display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(300px,1fr))}
@media (max-width:400px){.bc-list{grid-template-columns:1fr}}
.bc-pg a,.bc-pg span{display:inline-block;padding:6px 11px;border-radius:8px;margin:2px;border:1px solid #e5e7eb;font-size:14px}
.bc-pg span{background:#4f46e5;color:#fff;border-color:#4f46e5}
</style>

<div class="flex flex-wrap items-center justify-between gap-2 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">📣 WhatsApp-এ খবর পাঠান</h1>
        <p class="text-sm text-gray-500">রেজিস্ট্রেশন · পুরাতন শিক্ষার্থী · আগ্রহী — সবাই একসাথে, একই নম্বর একজন। কিছুই নিজে যায় না — প্রতিবার আপনি WhatsApp-এ Send চাপেন।</p>
    </div>
</div>

<?php if (!$logReady): ?>
<div class="bc-warn mb-4">⚠️ কাকে পাঠানো হয়েছে সেটা মনে রাখতে <b>database/migrate-wa-broadcast.sql</b> চালানো বাকি (সেটিংস → সিস্টেম চেক)। ততক্ষণ পাঠানো যায়, কিন্তু ✓ চিহ্ন ও "▶ পরের জন" কাজ করবে না।</div>
<?php endif; ?>

<?php if ($todayCount >= BC_DAILY_WARN): ?>
<div class="bc-warn mb-4">⚠️ আজ <b><?= (int) $todayCount ?></b> জনকে পাঠানো হয়েছে। একদিনে খুব বেশি অচেনা নম্বরে পাঠালে WhatsApp নম্বরটা সাময়িক আটকে দিতে পারে — আজ এখানে থামা ভালো, বাকিটা কাল। (WhatsApp Business অ্যাপ ব্যবহার করা নিরাপদ।)</div>
<?php endif; ?>

<!-- ধাপ ১: খবর -->
<div class="bc-card mb-4">
    <div class="bc-row mb-3" style="justify-content:space-between">
        <h2 class="font-bold text-gray-800">ধাপ ১ — কী লিখবেন</h2>
        <?php if ($campaigns): ?>
        <form method="get" action="wa-send.php" class="bc-row" id="bcCampPick">
            <select name="c" class="bc-in" style="width:auto;max-width:100%" onchange="this.form.submit()">
                <option value="">— আগের খবর বেছে নিন —</option>
                <?php foreach (array_reverse($campaigns, true) as $cid => $c): ?>
                <option value="<?= e($cid) ?>" <?= $cid === $campId ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e(substr($c['created'], 0, 10)) ?>)</option>
                <?php endforeach; ?>
            </select>
            <?php if ($camp): ?><a href="wa-send.php?new=1" class="bc-btn bc-gh">＋ নতুন খবর</a><?php endif; ?>
        </form>
        <?php endif; ?>
    </div>
    <form method="post" action="wa-send.php?action=camp-save" class="bc-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="c" value="<?= e($editing['id'] ?? '') ?>">
        <div>
            <label class="text-sm font-semibold text-gray-700">খবরের নাম <span class="text-gray-400 font-normal">(শুধু আপনার জন্য, যেমন "জানুয়ারি ব্যাচ ভর্তি")</span></label>
            <input type="text" name="name" class="bc-in" maxlength="80" required value="<?= e($editing['name'] ?? '') ?>">
        </div>
        <div>
            <label class="text-sm font-semibold text-gray-700">বার্তা</label>
            <div class="bc-row my-1">
                <?php foreach (bc_placeholders() as $ph => $hint): ?>
                <button type="button" class="bc-chip" data-bc-ins="<?= e($ph) ?>" title="<?= e($hint) ?>"><?= e($ph) ?></button>
                <?php endforeach; ?>
            </div>
            <textarea name="msg" id="bcMsg" rows="6" class="bc-in" maxlength="<?= BC_MAX_MSG ?>" required placeholder="আসসালামু আলাইকুম {নাম}, {শিশুর নাম}-এর জন্য নতুন ব্যাচে ভর্তি চলছে… {লিংক}"><?= e($editing['msg'] ?? '') ?></textarea>
            <p class="text-xs text-gray-500 mt-1">বোতাম চাপলে চিহ্নটা লেখায় বসে; পাঠানোর সময় প্রত্যেকের নিজের নাম/কোর্স বসে যায়।</p>
        </div>
        <div>
            <label class="text-sm font-semibold text-gray-700">লিংক <span class="text-gray-400 font-normal">(ঐচ্ছিক — {লিংক}-এর জায়গায় বসবে)</span></label>
            <input type="url" name="link" id="bcLink" class="bc-in" maxlength="500" placeholder="https://…" value="<?= e($editing['link'] ?? '') ?>">
            <?php if ($openLinks): ?>
            <select class="bc-in mt-2" onchange="if(this.value){document.getElementById('bcLink').value=this.value;}this.selectedIndex=0;">
                <option value="">— ভর্তি চলছে এমন কোর্সের লিংক বসান —</option>
                <?php foreach ($openLinks as $ol): ?><option value="<?= e($ol['url']) ?>"><?= e($ol['label']) ?></option><?php endforeach; ?>
            </select>
            <?php endif; ?>
        </div>
        <div class="bc-row">
            <button type="submit" class="bc-btn bc-wa">💾 <?= $editing ? 'বার্তা হালনাগাদ করুন' : 'খবর সেভ করুন' ?></button>
        </div>
    </form>
    <?php if ($camp && admin_can('broadcast', 'delete')): ?>
    <form method="post" action="wa-send.php?action=delete" class="mt-2" onsubmit="return confirmSubmit(this, 'এই খবর আর কাকে কাকে পাঠানো হয়েছে তার হিসাব মুছে যাবে। নিশ্চিত?')">
        <?= csrf_field() ?><input type="hidden" name="what" value="camp"><input type="hidden" name="c" value="<?= e($campId) ?>">
        <button type="submit" class="text-xs text-red-600 hover:underline">🗑️ এই খবর মুছে ফেলুন</button>
    </form>
    <?php endif; ?>
</div>

<!-- ধাপ ২: কাকে -->
<form method="get" action="wa-send.php" id="bcFilterForm" class="bc-card mb-4">
    <input type="hidden" name="c" value="<?= e($campId) ?>">
    <h2 class="font-bold text-gray-800 mb-2">ধাপ ২ — কাকে পাঠাবেন</h2>
    <div class="bc-fl">
        <div><label>কোথা থেকে</label>
            <select name="src" class="bc-in"><?php foreach ($srcLabels as $k => $l): ?><option value="<?= $k ?>" <?= ($f['src'] ?: 'all') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div><label>এই কোর্স করেছেন</label>
            <select name="has" class="bc-in" onchange="this.form.hasb.value='';this.form.submit()"><option value="">— যেকোনো —</option>
                <?php foreach ($courseOpts as $t => $bs): ?><option value="<?= e($t) ?>" <?= $f['has'] === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div><label>ব্যাচ</label>
            <select name="hasb" class="bc-in"><option value="">— সব ব্যাচ —</option>
                <?php foreach (($courseOpts[$f['has']] ?? []) as $b): ?><option value="<?= e($b) ?>" <?= $f['hasb'] === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select></div>
        <div><label>এই কোর্স করেননি</label>
            <select name="not" class="bc-in"><option value="">— বাদ নেই —</option>
                <?php foreach ($courseOpts as $t => $bs): ?><option value="<?= e($t) ?>" <?= $f['not'] === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div><label>শিশুর বয়স (বছর) — থেকে</label><input type="number" name="amin" min="0" max="40" step="0.5" class="bc-in" value="<?= e($f['amin']) ?>"></div>
        <div><label>পর্যন্ত</label><input type="number" name="amax" min="0" max="40" step="0.5" class="bc-in" value="<?= e($f['amax']) ?>"></div>
        <?php if ($camp): ?>
        <div><label>পাঠানো</label>
            <select name="show" class="bc-in">
                <option value="pending" <?= $f['show'] === 'pending' ? 'selected' : '' ?>>এখনো পাঠানো হয়নি</option>
                <option value="done" <?= $f['show'] === 'done' ? 'selected' : '' ?>>পাঠানো / বাদ</option>
                <option value="all" <?= $f['show'] === 'all' ? 'selected' : '' ?>>সবাই</option>
            </select></div>
        <?php endif; ?>
        <div><label>নাম / নম্বর খুঁজুন</label><input type="search" name="q" class="bc-in" value="<?= e($f['q']) ?>"></div>
    </div>
    <div class="bc-row mt-3">
        <button type="submit" class="bc-btn bc-gh">🔍 দেখান</button>
        <a href="<?= e('wa-send.php' . ($campId ? '?c=' . rawurlencode($campId) : '')) ?>" class="text-sm text-gray-500 hover:underline">ফিল্টার মুছুন</a>
        <span class="text-sm text-gray-600"><b><?= (int) $total ?></b> জন
            <?php if ($camp): ?>· এই খবর পাঠানো <b><?= (int) $sentCount ?></b> জনকে<?php endif; ?>
            · আজ মোট <b><?= (int) $todayCount ?></b></span>
    </div>
    <?php if ($skippedNums): ?><p class="text-xs text-gray-400 mt-1"><?= (int) $skippedNums ?>টা এন্ট্রির নম্বর WhatsApp-এ চলবে না বলে বাদ।</p><?php endif; ?>
</form>

<!-- ধাপ ৩: পাঠানো -->
<?php if (!$camp): ?>
<div class="bc-warn mb-4">👆 পাঠাতে আগে ধাপ ১-এ একটা খবর সেভ করুন বা বেছে নিন। নিচে শুধু তালিকা দেখানো হচ্ছে।</div>
<?php else: ?>
<div class="bc-card mb-4" style="background:#f0fdf4;border-color:#86efac">
    <h2 class="font-bold text-gray-800 mb-1">ধাপ ৩ — পাঠান</h2>
    <p class="text-sm text-gray-600 mb-2">"▶ পরের জন" চাপলে তালিকার প্রথম বাকি জনের WhatsApp খোলে, বার্তা বসানো থাকে — আপনি Send চাপুন, তারপর এই পাতায় ফিরে আবার চাপুন। একই খবর একজনকে দুইবার যায় না।</p>
    <?php if ($logReady): ?>
    <form method="post" action="wa-send.php?action=next" target="_blank" onsubmit="setTimeout(function(){location.reload();},1500);">
        <?= csrf_field() ?><input type="hidden" name="c" value="<?= e($campId) ?>">
        <?php foreach ($fKeys as $k): if ($k === 'show') continue; ?><input type="hidden" name="<?= $k ?>" value="<?= e($f[$k]) ?>"><?php endforeach; ?>
        <button type="submit" class="bc-btn bc-next">▶ পরের জন</button>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!$shown): ?>
<div class="bc-card text-center text-gray-500">এই ফিল্টারে কেউ নেই।</div>
<?php else: ?>
<div class="bc-list">
<?php foreach ($shown as $k => $p):
    $st = $sent[$k]['status'] ?? '';
    $cls = $st === 'sent' ? 'done' : ($st === 'skipped' ? 'skip' : 'wait');
    $hidden = '';
    foreach ($fKeys as $fk) { $hidden .= '<input type="hidden" name="' . $fk . '" value="' . e($f[$fk]) . '">'; }
    $hidden .= '<input type="hidden" name="c" value="' . e($campId) . '"><input type="hidden" name="p" value="' . e($k) . '">' . csrf_field();
?>
    <div class="bc-p <?= $camp ? $cls : '' ?>">
        <div class="font-bold text-gray-800" style="word-break:break-word"><?= e($p['child'] !== '' ? $p['child'] : '(নাম নেই)') ?>
            <?php if ($p['age'] !== null): ?><span class="text-xs font-normal text-gray-500">· 🎂 <?= e(bc_age_label($p)) ?></span><?php endif; ?></div>
        <div class="text-sm text-gray-600" style="word-break:break-word">📱 <?= e($p['phone']) ?><?php if ($p['fb'] !== ''): ?> · 👤 <?= e($p['fb']) ?><?php endif; ?></div>
        <div class="mt-1">
            <?php foreach ($p['regs'] as $r): ?>
            <span class="bc-tag reg">🎓 <?= e($r['title']) ?><?= $r['batch'] !== '' ? ' · ' . e($r['batch']) : '' ?><?= $r['type'] !== 'course' ? ' (' . e($typeLabels[$r['type']] ?? $r['type']) . ')' : '' ?> · <?= e($statusLabels[$r['status']] ?? $r['status']) ?><?= $r['due'] > 0.009 ? ' · বাকি ৳' . number_format($r['due']) : '' ?></span>
            <?php endforeach; ?>
            <?php foreach ($p['legacy'] as $r): ?><span class="bc-tag leg">📜 <?= e($r['title'] ?: 'পুরাতন') ?><?= $r['batch'] !== '' ? ' · ' . e($r['batch']) : '' ?></span><?php endforeach; ?>
            <?php foreach ($p['interests'] as $r): ?><span class="bc-tag int">💚 আগ্রহ: <?= e($r['title']) ?></span><?php endforeach; ?>
        </div>
        <?php if ($camp): ?>
            <?php if ($st !== ''): ?>
            <div class="text-xs mt-1 <?= $st === 'sent' ? 'text-green-700' : 'text-gray-500' ?>"><?= $st === 'sent' ? '✓ পাঠানো' : '⏭ বাদ দেওয়া' ?> · <?= e(date('d M, h:i A', strtotime($sent[$k]['sent_at']))) ?><?= $sent[$k]['sent_by'] ? ' · ' . e($sent[$k]['sent_by']) : '' ?></div>
            <?php endif; ?>
            <details class="mt-1"><summary class="text-xs text-indigo-600 cursor-pointer">বার্তাটা দেখুন</summary><div class="bc-prev"><?= e(bc_message($camp, $p)) ?></div></details>
            <div class="bc-row mt-2">
                <form method="post" action="wa-send.php?action=send" target="_blank" onsubmit="<?= $st === 'sent' ? "return confirmSubmit(this, 'এঁকে এই খবর আগেই পাঠানো হয়েছে। আবার পাঠাবেন?');" : 'setTimeout(function(){location.reload();},1500);' ?>">
                    <?= $hidden ?><?php if ($st === 'sent'): ?><input type="hidden" name="again" value="1"><?php endif; ?>
                    <button type="submit" class="bc-btn <?= $st === 'sent' ? 'bc-gh' : 'bc-wa' ?>">💬 <?= $st === 'sent' ? 'আবার পাঠান' : 'WhatsApp-এ পাঠান' ?></button>
                </form>
                <?php if ($logReady && $st === ''): ?>
                <form method="post" action="wa-send.php?action=skip"><?= $hidden ?><button type="submit" class="bc-btn bc-gh">⏭ বাদ দিন</button></form>
                <?php elseif ($logReady): ?>
                <form method="post" action="wa-send.php?action=unmark"><?= $hidden ?><button type="submit" class="text-xs text-gray-500 hover:underline">↩ চিহ্ন তুলুন</button></form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>
<?php if ($pages > 1): ?>
<div class="bc-pg mt-4 text-center">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
        <?php if ($i === $page): ?><span><?= $i ?></span><?php elseif ($i <= 3 || $i > $pages - 2 || abs($i - $page) <= 2): ?><a href="<?= e(bc_url(['page' => $i])) ?>"><?= $i ?></a><?php elseif ($i === 4 || $i === $pages - 2): ?>…<?php endif; ?>
    <?php endfor; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<script>
(function(){
    var ta = document.getElementById('bcMsg');
    document.querySelectorAll('[data-bc-ins]').forEach(function(b){
        b.addEventListener('click', function(){
            if (!ta) return;
            var t = b.getAttribute('data-bc-ins'), s = ta.selectionStart || ta.value.length, en = ta.selectionEnd || s;
            ta.value = ta.value.slice(0, s) + t + ta.value.slice(en);
            ta.focus(); ta.selectionStart = ta.selectionEnd = s + t.length;
        });
    });
})();
</script>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
