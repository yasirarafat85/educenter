<?php
/**
 * 👤 শিক্ষার্থীর এক-পাতার প্রোফাইল  (২০২৬-১২-১০, অডিট A4)
 *
 * একটা মোবাইল নম্বর (বা ?reg=<id>) দিলে — অর্ডার · টাকার খাতা · পার্সেল · গ্রুপ · টাকার দাবি ·
 * রিপোর্ট · করণীয় · আগ্রহ · পুরাতন শিক্ষার্থী · অভিভাবক অ্যাকাউন্ট · অনুরোধ · যোগাযোগ বার্তা ·
 * ফেসবুক ইনবক্স — সব এক পাতায়।
 *
 * 🔴🔴 পাতাটা কিছুই লেখে না (GET-only, কোনো POST হ্যান্ডলার নেই) — প্রতিটা বোতাম বিদ্যমান পাতায় যায়।
 *      তাই admin_always_allowed_pages()-এ, কিন্তু প্রতিটা অংশ নিজের সেকশনের অনুমতি দেখে।
 * 🔴 নম্বর মেলানো শেষ ১০ অঙ্কে (phone_last10()), মা ও বাবার নম্বর দুটোতেই; অর্ডারে পাওয়া
 *    অন্য নম্বরগুলোও (এক ধাপ) যোগ হয়, যাতে মা/বাবা যে নম্বরই দিন পুরো পরিবার আসে।
 * 🔴 টাকার কোনো হিসাব এখানে লেখা হয়নি — খাতা pay_fetch_many() + pay_summary() থেকে।
 * 🔴 প্রতিটা প্লেসহোল্ডার একবারই (HY093), প্রতিটা কোয়েরি try/catch-এ (টেবিল না থাকলে অংশটা বাদ)।
 */
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/payments.php';
require_once __DIR__ . '/includes/due-reminder.php';

$db = get_db();
const SP_LIMIT = 50;

function sp_run(PDO $db, string $sql, array $params): array
{
    try {
        $st = $db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('student profile: ' . $e->getMessage());
        return [];
    }
}

// "RIGHT(REGEXP_REPLACE(col,…),10) IN (:x0,:x1…)" — প্রতি ডাকে নতুন প্রিফিক্স (প্লেসহোল্ডার একবারই)
function sp_phone_in(string $col, array $keys, string $prefix, array &$params): string
{
    $in = [];
    foreach (array_values($keys) as $i => $k) {
        $params[$prefix . $i] = $k;
        $in[] = ':' . $prefix . $i;
    }
    return "RIGHT(REGEXP_REPLACE(COALESCE($col, ''), '[^0-9]', ''), 10) IN (" . implode(',', $in) . ')';
}

function sp_int_list(array $ids): string
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    return $ids ? implode(',', $ids) : '0';
}

function sp_date(?string $d, string $fmt = 'd M Y'): string
{
    $t = $d ? strtotime($d) : false;
    return $t ? date($fmt, $t) : '';
}

function sp_wa(string $phone): string
{
    $w = normalize_bd_whatsapp($phone);
    return $w !== '' ? 'https://wa.me/' . $w : '';
}

$statusLabels = ['pending' => 'পেন্ডিং', 'confirmed' => 'কনফার্ম', 'shipped' => 'পাঠানো হয়েছে', 'delivered' => 'পৌঁছেছে', 'cancelled' => 'বাতিল'];
$statusColor  = ['pending' => '#B45309', 'confirmed' => '#15803D', 'shipped' => '#1D4ED8', 'delivered' => '#0F766E', 'cancelled' => '#B91C1C'];
$typeLabels   = ['course' => 'কোর্স', 'worksheet' => 'ওয়ার্কশিট', 'product' => 'প্রোডাক্ট'];

// ── ইনপুট: ?phone= অথবা ?reg= (অর্ডারের id → তার মোবাইল)
$inPhone = trim((string) ($_GET['phone'] ?? ''));
$inReg   = (int) ($_GET['reg'] ?? 0);
if ($inPhone === '' && $inReg > 0 && admin_can('orders')) {
    $r = sp_run($db, 'SELECT phone FROM registrations WHERE id = :id', ['id' => $inReg]);
    $inPhone = (string) ($r[0]['phone'] ?? '');
}
$key = phone_last10($inPhone);
$badInput = $inPhone !== '' && strlen($key) !== 10;

$keys = [];
$regs = [];
$ledgers = [];
$canMoney = admin_can('orders', 'edit');

if (!$badInput && $key !== '') {
    $keys = [$key];

    if (admin_can('orders')) {
        // ধাপ ১: এই নম্বরের অর্ডার (মা বা বাবার নম্বর হিসেবে)
        $p = [];
        $sql = 'SELECT * FROM registrations WHERE ' . sp_phone_in('phone', $keys, 'a', $p)
             . ' OR ' . sp_phone_in('father_mobile', $keys, 'b', $p) . ' ORDER BY id DESC LIMIT ' . SP_LIMIT;
        $first = sp_run($db, $sql, $p);
        // ধাপ ২ (এক ধাপ): ঐ অর্ডারে লেখা অন্য নম্বরগুলোও চাবিতে যোগ
        foreach ($first as $r) {
            foreach (['phone', 'father_mobile'] as $c) {
                $k = phone_last10((string) ($r[$c] ?? ''));
                if (strlen($k) === 10 && !in_array($k, $keys, true)) {
                    $keys[] = $k;
                }
            }
        }
        $keys = array_slice($keys, 0, 6);
        if (count($keys) > 1) {
            $p = [];
            $sql = 'SELECT * FROM registrations WHERE ' . sp_phone_in('phone', $keys, 'a', $p)
                 . ' OR ' . sp_phone_in('father_mobile', $keys, 'b', $p) . ' ORDER BY id DESC LIMIT ' . SP_LIMIT;
            $regs = sp_run($db, $sql, $p);
        } else {
            $regs = $first;
        }
        if ($canMoney && $regs) {
            try {
                $ledgers = pay_fetch_many($db, array_column($regs, 'id'));
            } catch (Throwable $e) {
                $ledgers = [];
            }
        }
    }
}
$regIds   = array_map('intval', array_column($regs, 'id'));
$canonKeys = array_map(fn($k) => '0' . $k, array_filter($keys, fn($k) => $k[0] === '1'));

// ── মাথার তথ্য: নাম, শিশুর নাম, নম্বরগুলো
$names = $phones = [];
foreach ($regs as $r) {
    $n = trim((string) $r['customer_name']);
    if ($n !== '') { $names[$n] = true; }
    foreach (['phone' => ($r['type'] === 'course' ? 'মা' : 'ফোন'), 'father_mobile' => 'বাবা'] as $c => $lbl) {
        $k = phone_last10((string) ($r[$c] ?? ''));
        if (strlen($k) !== 10) { continue; }
        $phones[$k] ??= [[], (string) $r[$c]];
        $phones[$k][0][$lbl] = true;
    }
}
// একই নম্বর কোনো অর্ডারে মা, কোনোটায় বাবা হলে দুটোই লেখা থাকে ("মা/বাবা")
foreach ($phones as $k => $v) {
    $phones[$k] = [implode('/', array_keys($v[0])), $v[1]];
}
if ($key !== '' && !$badInput && !isset($phones[$key])) {
    $phones = [$key => ['নম্বর', $inPhone]] + $phones;
}

$sec = []; // অংশ-প্রতি সারি

if ($keys) {
    // 👪 অভিভাবক অ্যাকাউন্ট
    if (admin_can('users') && db_has_table($db, 'users')) {
        $p = [];
        $sec['users'] = sp_run($db, 'SELECT id, full_name, phone, status, created_at FROM users WHERE '
            . sp_phone_in('phone', $keys, 'u', $p) . ' LIMIT 5', $p);
    }
    // 🚚 পার্সেল
    if ((admin_can('parcel') || admin_can('courier')) && $regIds) {
        $sec['parcels'] = sp_run($db, 'SELECT id, registration_id, period_label, send_status, amount_to_collect,
                tracking_url, courier_consignment_id, sent_at, created_at FROM courier_batches
                WHERE registration_id IN (' . sp_int_list($regIds) . ') ORDER BY registration_id DESC, id ASC LIMIT 200', []);
    }
    // 💳 টাকার দাবি (TrxID)
    if (admin_can('orders') && db_has_table($db, 'payment_claims')) {
        $p = [];
        $sec['claims'] = sp_run($db, 'SELECT id, registration_id, channel, amount, trxid, status, created_at FROM payment_claims
                WHERE registration_id IN (' . sp_int_list($regIds) . ') OR ' . sp_phone_in('phone', $keys, 'c', $p)
                . ' ORDER BY id DESC LIMIT ' . SP_LIMIT, $p);
    }
    // 📄 রিপোর্ট
    if (admin_can('reports') && function_exists('report_reports_ready') && report_reports_ready($db) && $canonKeys) {
        $p = [];
        $sec['reports'] = sp_run($db, 'SELECT id, student_name, title, item_title, batch, created_at FROM student_reports WHERE '
            . sp_phone_in('phone', $keys, 'r', $p) . ' ORDER BY id DESC LIMIT ' . SP_LIMIT, $p);
    }
    // 📌 করণীয়
    if (admin_can('tasks') && db_has_table($db, 'registration_tasks')) {
        $p = [];
        $sec['tasks'] = sp_run($db, 'SELECT id, registration_id, person_name, type_key, note, target_month, status, created_at, done_by, done_at
                FROM registration_tasks WHERE registration_id IN (' . sp_int_list($regIds) . ') OR '
                . sp_phone_in('person_phone', $keys, 't', $p) . " ORDER BY (status = 'open') DESC, id DESC LIMIT " . SP_LIMIT, $p);
    }
    // 💚 আগ্রহ তালিকা
    if (admin_can('orders') && db_has_table($db, 'course_interests')) {
        $p = [];
        $sec['interests'] = sp_run($db, 'SELECT id, child_name, item_title, batch_name, reason, start_when, status, created_at
                FROM course_interests WHERE ' . sp_phone_in('contact_phone', $keys, 'i', $p) . ' ORDER BY id DESC LIMIT ' . SP_LIMIT, $p);
    }
    // 📂 পুরাতন শিক্ষার্থী
    if (admin_can('orders') && db_has_table($db, 'legacy_students')) {
        $p = [];
        $sec['legacy'] = sp_run($db, 'SELECT id, customer_name, phone, course_title, batch FROM legacy_students WHERE '
            . sp_phone_in('phone', $keys, 'l', $p) . ' OR ' . sp_phone_in('father_mobile', $keys, 'lf', $p)
            . ' ORDER BY id DESC LIMIT ' . SP_LIMIT, $p);
    }
    // ✍️ অভিভাবকের অনুরোধ/মন্তব্য
    if (admin_can('users') && db_has_table($db, 'user_requests')) {
        $p = [];
        $sec['requests'] = sp_run($db, 'SELECT id, item_title, kind, message, status, created_at FROM user_requests WHERE '
            . sp_phone_in('phone', $keys, 'q', $p) . ' ORDER BY id DESC LIMIT ' . SP_LIMIT, $p);
    }
    // ✉️ যোগাযোগ বার্তা
    if (admin_can('contact') && db_has_table($db, 'contact_messages')) {
        $p = [];
        $sec['contact'] = sp_run($db, 'SELECT id, name, topic, message, status, created_at FROM contact_messages WHERE '
            . sp_phone_in('phone', $keys, 'm', $p) . ' ORDER BY id DESC LIMIT ' . SP_LIMIT, $p);
    }
    // 📨 ফেসবুক ইনবক্স — অভিভাবকের লেখা মেসেজে এই নম্বর (শেষ ১০ অঙ্ক) আছে
    if (admin_can('meta') && db_has_table($db, 'meta_contacts') && db_has_table($db, 'meta_messages')) {
        $p = [];
        $or = [];
        foreach ($keys as $i => $k) {
            $p['f' . $i] = '%' . $k . '%';
            $or[] = 'm.text LIKE :f' . $i;
        }
        $sec['inbox'] = sp_run($db, 'SELECT c.id, c.name, c.last_text, c.last_at FROM meta_contacts c
                WHERE EXISTS (SELECT 1 FROM meta_messages m WHERE m.contact_id = c.id AND m.direction = \'in\' AND ('
                . implode(' OR ', $or) . ')) ORDER BY c.last_at DESC LIMIT 10', $p);
    }
}

// পার্সেল অর্ডার-প্রতি সাজানো
$parcelsByReg = [];
foreach ($sec['parcels'] ?? [] as $pc) {
    $parcelsByReg[(int) $pc['registration_id']][] = $pc;
}

// সব অর্ডার মিলিয়ে মোট বাকি (শুধু দেখার — বাতিল বাদ)
$totalBalance = 0.0;
if ($canMoney) {
    foreach ($regs as $r) {
        if ($r['status'] === 'cancelled') { continue; }
        $lg = $ledgers[(int) $r['id']] ?? [];
        $totalBalance += $lg ? pay_summary($lg)['balance'] : (float) ($r['due_amount'] ?? 0);
    }
}

$sendLabels = ['draft' => ['প্রস্তুত', '#B45309'], 'sent' => ['পাঠানো', '#15803D'], 'failed' => ['ব্যর্থ', '#C2410C'], 'declined' => ['এই মাসে নয়', '#6B7280']];
$claimLabels = ['new' => ['যাচাই চলছে', '#B45309'], 'verified' => ['যাচাই হয়েছে', '#15803D'], 'posted' => ['খাতায় বসানো', '#0F766E'], 'rejected' => ['বাতিল', '#B91C1C']];

$pageTitle = 'শিক্ষার্থীর প্রোফাইল';
require __DIR__ . '/includes/layout-top.php';

$chip = function (string $label, string $color): string {
    return '<span class="sp-chip" style="color:' . e($color) . ';border-color:' . e($color) . '33;background:' . e($color) . '12">' . e($label) . '</span>';
};
?>
<style>
    .sp-card { padding: 14px 16px; }
    .sp-h { display: flex; align-items: center; gap: 8px; font-weight: 700; margin: 18px 0 8px; color: rgb(var(--c-text)); }
    .sp-n { font-size: 12px; font-weight: 700; background: rgb(var(--c-surface-2)); border-radius: 999px; padding: 1px 8px; }
    .sp-chip { display: inline-block; font-size: 12px; font-weight: 700; border: 1px solid; border-radius: 999px; padding: 1px 8px; white-space: nowrap; }
    .sp-row { padding: 10px 14px; border-bottom: 1px solid rgb(var(--c-border)); min-width: 0; }
    .sp-row:last-child { border-bottom: 0; }
    .sp-t { font-weight: 600; color: rgb(var(--c-text)); overflow-wrap: anywhere; }
    .sp-s { font-size: 13px; color: rgb(var(--c-text-muted)); overflow-wrap: anywhere; }
    .sp-meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-top: 6px; }
    .sp-money { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; margin-top: 8px; }
    .sp-money div { background: rgb(var(--c-surface-2)); border-radius: 10px; padding: 6px 8px; font-size: 12px; color: rgb(var(--c-text-muted)); }
    .sp-money b { display: block; font-size: 15px; color: rgb(var(--c-text)); }
    .sp-pc { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .sp-pc span { font-size: 12px; border: 1px solid rgb(var(--c-border)); border-radius: 8px; padding: 3px 8px; }
    .sp-links { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 8px; font-size: 13px; font-weight: 600; }
    .sp-ph { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .sp-ph a { display: inline-flex; align-items: center; gap: 4px; font-size: 13px; font-weight: 600; border-radius: 999px; padding: 4px 10px; border: 1px solid rgb(var(--c-border)); }
    .sp-big { font-size: 20px; font-weight: 800; color: rgb(var(--c-text)); overflow-wrap: anywhere; }
</style>

<form method="get" action="student.php" class="bg-white rounded-2xl shadow p-4 flex gap-2" role="search">
    <input type="search" name="phone" value="<?= e($inPhone) ?>" placeholder="মোবাইল নম্বর লিখুন (মা বা বাবার)…" inputmode="tel"
           class="list-search flex-1 min-w-0" style="padding-left:14px" aria-label="মোবাইল নম্বর" <?= $inPhone === '' ? 'autofocus' : '' ?>>
    <button type="submit" class="bg-indigo-600 text-white rounded-xl px-4 font-semibold whitespace-nowrap">👤 দেখুন</button>
</form>

<?php if ($inPhone === ''): ?>
    <p class="text-sm text-gray-500 mt-3">একটা মোবাইল নম্বর দিলে ঐ পরিবারের অর্ডার, টাকা, পার্সেল, গ্রুপ, রিপোর্ট, করণীয় ও বার্তা — সব এক পাতায় দেখাবে। শুধু দেখার পাতা, এখান থেকে কিছু বদলায় না।</p>
<?php elseif ($badInput): ?>
    <p class="text-sm text-amber-700 mt-3">পুরো ১১ অঙ্কের মোবাইল নম্বর লিখুন (যেমন 01711000000)। নাম দিয়ে খুঁজতে <a class="text-indigo-600 font-semibold" href="search.php?q=<?= rawurlencode($inPhone) ?>">সব জায়গায় খুঁজুন</a>।</p>
<?php else:
    $anyFound = $regs || array_filter($sec);
?>
    <div class="bg-white rounded-2xl shadow sp-card mt-4">
        <div class="sp-big"><?= $names ? e(implode(' · ', array_keys($names))) : 'এই নম্বরে কোনো অর্ডার নেই' ?></div>
        <div class="sp-s mt-1">
            <?= count($regs) ?>টি অর্ডার
            <?php if ($canMoney && $regs): ?> · মোট বাকি <b style="color:<?= $totalBalance > 0.009 ? '#B91C1C' : '#15803D' ?>">৳<?= number_format($totalBalance) ?></b><?php endif; ?>
            <?php foreach ($sec['users'] ?? [] as $u): ?>
                · অভিভাবক অ্যাকাউন্ট: <?= e(['pending' => 'অপেক্ষায়', 'approved' => 'চালু', 'rejected' => 'বাতিল', 'blocked' => 'বন্ধ'][$u['status']] ?? $u['status']) ?>
            <?php endforeach; ?>
        </div>
        <div class="sp-ph">
            <?php foreach ($phones as $k => [$lbl, $raw]): $wa = sp_wa($raw); ?>
                <a href="tel:<?= e(bd_phone_canonical($raw)) ?>" class="text-gray-700">📞 <?= e($lbl) ?> · <?= e(bd_phone_canonical($raw)) ?></a>
                <?php if ($wa !== ''): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="text-green-700">💬 WhatsApp</a><?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php if (count($keys) > 1): ?>
            <p class="sp-s mt-2">অর্ডারে লেখা মা ও বাবার সব নম্বর মিলিয়ে দেখানো হচ্ছে।</p>
        <?php endif; ?>
    </div>

    <?php if (!$anyFound): ?>
        <div class="empty-state mt-4"><div class="empty-ic"><i data-lucide="search-x"></i></div>
            <p>এই নম্বরে কোথাও কিছু পাওয়া যায়নি।</p></div>
    <?php endif; ?>

    <?php if ($regs): ?>
    <div class="sp-h"><i data-lucide="clipboard-list" class="w-4 h-4"></i>অর্ডার · টাকা · পার্সেল · গ্রুপ <span class="sp-n"><?= count($regs) ?></span></div>
    <?php foreach ($regs as $r):
        $rid = (int) $r['id'];
        $lg  = $ledgers[$rid] ?? [];
        $sum = $lg ? pay_summary($lg) : null;
        $pcs = $parcelsByReg[$rid] ?? [];
    ?>
    <div class="bg-white rounded-2xl shadow sp-card mt-2" id="reg-<?= $rid ?>">
        <div class="sp-t"><?= e($r['item_title']) ?><?= $r['batch'] ? ' (' . e($r['batch']) . ')' : '' ?></div>
        <div class="sp-s">#<?= $rid ?> · <?= e($typeLabels[$r['type']] ?? $r['type']) ?> · <?= e($r['customer_name'] ?: '—') ?> · <?= e(sp_date($r['created_at'])) ?></div>
        <div class="sp-meta">
            <?= $chip($statusLabels[$r['status']] ?? $r['status'], $statusColor[$r['status']] ?? '#6B7280') ?>
            <?php if ($r['type'] === 'course'): ?>
                <?= $chip(!empty($r['fb_group_added']) ? '✓ ফেসবুক গ্রুপ' : '✕ ফেসবুক গ্রুপ', !empty($r['fb_group_added']) ? '#15803D' : '#6B7280') ?>
                <?= $chip(!empty($r['messenger_group_added']) ? '✓ মেসেঞ্জার গ্রুপ' : '✕ মেসেঞ্জার গ্রুপ', !empty($r['messenger_group_added']) ? '#15803D' : '#6B7280') ?>
                <?php if (isset($r['courier_active']) && (int) $r['courier_active'] === 0): ?><?= $chip('কুরিয়ারে নিষ্ক্রিয়', '#B91C1C') ?><?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ($canMoney): ?>
            <?php if ($sum): ?>
            <div class="sp-money">
                <div>প্রাপ্য<b>৳<?= number_format($sum['net']) ?></b></div>
                <div>জমা<b style="color:#15803D">৳<?= number_format($sum['paid']) ?></b></div>
                <div>বাকি<b style="color:<?= $sum['balance'] > 0.009 ? '#B91C1C' : '#15803D' ?>">৳<?= number_format($sum['balance']) ?></b></div>
            </div>
            <?php else: ?>
                <p class="sp-s mt-2">টাকার খাতা এখনো বসানো হয়নি।</p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($pcs): ?>
        <div class="sp-pc">
            <?php foreach ($pcs as $pc): [$sl, $sc] = $sendLabels[$pc['send_status']] ?? [$pc['send_status'], '#6B7280']; ?>
                <span style="border-color:<?= e($sc) ?>55">📦 <?= e($pc['period_label'] ?: '—') ?> · <b style="color:<?= e($sc) ?>"><?= e($sl) ?></b>
                    <?php if ((float) $pc['amount_to_collect'] > 0): ?> · ৳<?= number_format((float) $pc['amount_to_collect']) ?><?php endif; ?>
                    <?php if (!empty($pc['tracking_url']) && preg_match('~^https?://~i', $pc['tracking_url'])): ?> · <a href="<?= e($pc['tracking_url']) ?>" target="_blank" rel="noopener" class="text-indigo-600">ট্র্যাক</a><?php endif; ?>
                </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php $notes = trim((string) ($r['admin_note'] ?? '')); if ($notes !== ''): ?>
            <p class="sp-s mt-2" style="background:#FFFBEB;border-left:3px solid #F59E0B;padding:4px 8px;border-radius:6px">📝 <?= e(text_excerpt($notes, 160)) ?></p>
        <?php endif; ?>
        <div class="sp-links">
            <a href="registrations.php?action=view&id=<?= $rid ?>" class="text-indigo-600">বিস্তারিত →</a>
            <?php if ($r['type'] === 'course' && (admin_can('parcel') || admin_can('courier'))): ?>
                <a href="course-parcel.php?item_id=<?= (int) $r['item_id'] ?>" class="text-indigo-600">কোর্স পার্সেল →</a>
            <?php endif; ?>
            <?php if ($canMoney): ?><?= due_reminder_link_html($r, $lg, 'text-green-700') ?><?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <?php
    // ছোট অংশগুলো — একই গঠন
    $blocks = [
        'claims' => ['credit-card', 'টাকার দাবি (TrxID)', 'payment-inbox.php', function ($c) use ($chip, $claimLabels) {
            [$l, $col] = $claimLabels[$c['status']] ?? [$c['status'], '#6B7280'];
            return ['TrxID ' . $c['trxid'] . ($c['amount'] !== null ? ' · ৳' . number_format((float) $c['amount']) : ''),
                    strtoupper((string) $c['channel']) . ' · ' . sp_date($c['created_at'], 'd M Y, h:i A') . ($c['registration_id'] ? ' · অর্ডার #' . (int) $c['registration_id'] : ''),
                    $chip($l, $col), ''];
        }],
        'reports' => ['file-text', 'রিপোর্ট / ফলাফল', 'reports.php', fn($x) => [
            $x['title'], trim($x['student_name'] . ' · ' . $x['item_title'] . ' ' . $x['batch']) . ' · ' . sp_date($x['created_at']),
            '', '../report-view.php?id=' . (int) $x['id']]],
        'tasks' => ['pin', 'করণীয়', 'tasks.php', function ($t) use ($chip) {
            $open = $t['status'] === 'open';
            return [$t['type_key'] ?: 'করণীয়', trim(text_excerpt((string) $t['note'], 120) . ($t['target_month'] ? ' · ' . $t['target_month'] : '')),
                    $chip($open ? 'খোলা' : '✓ হয়ে গেছে' . ($t['done_by'] ? ' · ' . $t['done_by'] : ''), $open ? '#B45309' : '#15803D'),
                    $t['registration_id'] ? 'tasks.php?reg=' . (int) $t['registration_id'] : 'tasks.php'];
        }],
        'interests' => ['heart', 'আগ্রহ তালিকা', 'course-interests.php', fn($x) => [
            trim($x['item_title'] . ' ' . ($x['batch_name'] ?? '')), ($x['child_name'] ?: '—') . ' · ' . sp_date($x['created_at']),
            $chip($x['status'] === 'new' ? 'নতুন' : 'যোগাযোগ হয়েছে', $x['status'] === 'new' ? '#B45309' : '#15803D'), '']],
        'legacy' => ['archive', 'পুরাতন শিক্ষার্থী', '', fn($x) => [
            ($x['customer_name'] ?: '—'), trim(($x['course_title'] ?? '') . ' ' . ($x['batch'] ?? '')), '',
            'legacy-students.php?q=' . rawurlencode((string) ($x['phone'] ?: $x['customer_name']))]],
        'requests' => ['message-square', 'অভিভাবকের অনুরোধ / মন্তব্য', 'user-requests.php', fn($x) => [
            text_excerpt((string) $x['message'], 140), ($x['item_title'] ?: '') . ' · ' . sp_date($x['created_at']),
            $chip($x['status'] === 'new' ? 'নতুন' : '✓ হয়েছে', $x['status'] === 'new' ? '#B45309' : '#15803D'), '']],
        'contact' => ['mail', 'যোগাযোগ বার্তা', '', fn($x) => [
            text_excerpt((string) $x['message'], 140), ($x['topic'] ? $x['topic'] . ' · ' : '') . sp_date($x['created_at']),
            $chip($x['status'] === 'new' ? 'নতুন' : '✓ দেখা হয়েছে', $x['status'] === 'new' ? '#B45309' : '#15803D'),
            'contact-messages.php?q=' . rawurlencode((string) ($phones ? bd_phone_canonical(reset($phones)[1]) : ''))]],
        'inbox' => ['message-circle', 'ফেসবুক ইনবক্স', '', fn($x) => [
            $x['name'] ?: 'নাম জানা নেই', text_excerpt((string) $x['last_text'], 100) . ' · ' . sp_date($x['last_at']),
            '', 'meta-inbox.php?c=' . (int) $x['id']]],
    ];
    foreach ($blocks as $bk => [$icon, $title, $more, $fmt]):
        $rows = $sec[$bk] ?? [];
        if (!$rows) { continue; }
    ?>
    <div class="sp-h"><i data-lucide="<?= e($icon) ?>" class="w-4 h-4"></i><?= e($title) ?> <span class="sp-n"><?= count($rows) ?></span>
        <?php if ($more !== ''): ?><a href="<?= e($more) ?>" class="ml-auto text-sm text-indigo-600 font-semibold">পাতায় যান →</a><?php endif; ?>
    </div>
    <div class="bg-white rounded-2xl shadow">
        <?php foreach ($rows as $row): [$t, $s, $c, $url] = $fmt($row); ?>
        <div class="sp-row">
            <div class="sp-t"><?php if ($url !== ''): ?><a href="<?= e($url) ?>" class="text-indigo-600"<?= str_starts_with($url, '../') ? ' target="_blank" rel="noopener"' : '' ?>><?= e($t) ?></a><?php else: ?><?= e($t) ?><?php endif; ?></div>
            <?php if ($s !== '' || $c !== ''): ?><div class="sp-meta"><?= $c ?><span class="sp-s"><?= e($s) ?></span></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
