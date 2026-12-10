<?php
/**
 * 🔎 সব জায়গায় খুঁজুন  (২০২৬-১২-১০, অডিট A3)
 *
 * হেডারের সার্চ বাক্স থেকে — একটা মোবাইল নম্বর বা নাম লিখলে অর্ডার · অভিভাবক অ্যাকাউন্ট ·
 * আগ্রহ তালিকা · পুরাতন শিক্ষার্থী · যোগাযোগ বার্তা · ফেসবুক ইনবক্স — সব একসাথে।
 *
 * 🔴🔴 পাতাটা কিছুই লেখে না (GET-only, কোনো ফর্ম-হ্যান্ডলার নেই) — তাই admin_always_allowed_pages()-এ;
 *      কিন্তু প্রতিটা অংশ নিজের সেকশনের view অনুমতি দেখে, অনুমতি না থাকলে ঐ অংশ রেন্ডারই হয় না।
 * 🔴 প্রতিটা LIKE-এ `%`/`_` escape (ESCAPE '!'), আর প্রতিটা প্লেসহোল্ডার একবারই (HY093 নিয়ম)।
 * 🔴 নতুন কোনো টেবিলে নাম/ফোন জমা শুরু করলে এখানে একটা অংশ যোগ করার কথা ভাবুন।
 */
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/permissions.php';

$db = get_db();
$q  = trim((string) ($_GET['q'] ?? ''));
if (function_exists('mb_substr')) {
    $q = mb_substr($q, 0, 80);
}
const GS_LIMIT = 20;

// খোঁজার রূপগুলো: কাঁচা লেখা · বাংলা অঙ্কের English রূপ · লম্বা নম্বর হলে শেষ ১০ অঙ্ক
// (+880 / 880 দিয়ে লিখলেও DB-র 01… নম্বর মেলে)
function gs_terms(string $q): array
{
    $t = [$q];
    $en = strtr($q, bn_digit_map());
    $t[] = $en;
    $digits = preg_replace('/\D+/', '', $en);
    if (strlen($digits) >= 10 && strlen($digits) === strlen(preg_replace('/[\s+\-()]/', '', $en))) {
        $t[] = substr($digits, -10);
    }
    return array_values(array_unique(array_filter($t, fn($x) => $x !== '')));
}

// এক গাদা (CONCAT_WS) × কয়েকটা রূপ → "(h LIKE :p0 ESCAPE '!' OR h LIKE :p1 …)"
function gs_like(string $hay, array $terms, string $prefix, array &$params): string
{
    $or = [];
    foreach ($terms as $i => $t) {
        $k = $prefix . $i;
        $params[$k] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $t) . '%';
        $or[] = "$hay LIKE :$k ESCAPE '!'";
    }
    return '(' . implode(' OR ', $or) . ')';
}

function gs_run(PDO $db, string $sql, array $params): array
{
    try {
        $st = $db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('admin search: ' . $e->getMessage());
        return [];
    }
}

$sections = [];
$gsStatus = ['pending' => 'পেন্ডিং', 'confirmed' => 'কনফার্ম', 'shipped' => 'পাঠানো হয়েছে', 'delivered' => 'পৌঁছেছে', 'cancelled' => 'বাতিল',
             'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল', 'blocked' => 'বন্ধ'];
$tooShort = $q !== '' && mb_strlen($q) < 2;

if ($q !== '' && !$tooShort) {
    $terms = gs_terms($q);

    // 📋 অর্ডার / রেজিস্ট্রেশন
    if (admin_can('orders')) {
        $p = [];
        $hay = "CONCAT_WS(' ', id, customer_name, phone, father_mobile, receiver_name, receiver_phone,"
             . " facebook_id, email, item_title, batch, address, courier_consignment_id)";
        $rows = gs_run($db, "SELECT id, type, customer_name, phone, item_title, batch, status, created_at
                               FROM registrations WHERE " . gs_like($hay, $terms, 'o', $p)
                          . " ORDER BY id DESC LIMIT " . GS_LIMIT, $p);
        $sections[] = ['icon' => 'clipboard-list', 'title' => 'অর্ডার / রেজিস্ট্রেশন',
            'more' => 'registrations.php?q=' . rawurlencode($q),
            'items' => array_map(fn($r) => [
                'url'   => 'registrations.php?action=view&id=' . (int) $r['id'],
                'title' => ($r['customer_name'] ?: '—') . ' · ' . $r['phone'],
                'sub'   => '#' . $r['id'] . ' · ' . $r['item_title'] . ($r['batch'] ? ' (' . $r['batch'] . ')' : '')
                         . ' · ' . ($gsStatus[$r['status']] ?? $r['status']) . ' · ' . date('d M Y', strtotime((string) $r['created_at'])),
            ], $rows)];
    }

    // 👪 অভিভাবক অ্যাকাউন্ট
    if (admin_can('users') && db_has_table($db, 'users')) {
        $p = [];
        $rows = gs_run($db, "SELECT id, full_name, phone, status FROM users WHERE "
            . gs_like("CONCAT_WS(' ', full_name, phone, email)", $terms, 'u', $p)
            . " ORDER BY id DESC LIMIT " . GS_LIMIT, $p);
        $sections[] = ['icon' => 'user-check', 'title' => 'অভিভাবক অ্যাকাউন্ট', 'more' => '',
            'items' => array_map(fn($r) => [
                'url'   => 'users.php?q=' . rawurlencode((string) $r['phone']),
                'title' => ($r['full_name'] ?: '—') . ' · ' . $r['phone'],
                'sub'   => 'অবস্থা: ' . ($gsStatus[$r['status']] ?? $r['status']),
            ], $rows)];
    }

    // 💚 আগ্রহ তালিকা
    if (admin_can('orders') && db_has_table($db, 'course_interests')) {
        $p = [];
        $rows = gs_run($db, "SELECT id, child_name, contact_phone, facebook_name, item_title, batch_name, status, created_at
                               FROM course_interests WHERE "
            . gs_like("CONCAT_WS(' ', child_name, contact_phone, facebook_name, item_title, remarks)", $terms, 'i', $p)
            . " ORDER BY id DESC LIMIT " . GS_LIMIT, $p);
        $sections[] = ['icon' => 'heart', 'title' => 'আগ্রহ তালিকা', 'more' => '',
            'items' => array_map(fn($r) => [
                'url'   => 'course-interests.php',
                'title' => ($r['child_name'] ?: '—') . ' · ' . $r['contact_phone'],
                'sub'   => trim($r['item_title'] . ' ' . ($r['batch_name'] ?? '')) . ' · '
                         . ($r['status'] === 'new' ? 'নতুন' : 'যোগাযোগ হয়েছে')
                         . ' · ' . date('d M Y', strtotime((string) $r['created_at'])),
            ], $rows)];
    }

    // 📂 পুরাতন শিক্ষার্থী
    if (admin_can('orders') && db_has_table($db, 'legacy_students')) {
        $p = [];
        $rows = gs_run($db, "SELECT id, customer_name, phone, course_title, batch FROM legacy_students WHERE "
            . gs_like("CONCAT_WS(' ', customer_name, phone, father_mobile, facebook_id, course_title, batch)", $terms, 'l', $p)
            . " ORDER BY id DESC LIMIT " . GS_LIMIT, $p);
        $sections[] = ['icon' => 'archive', 'title' => 'পুরাতন শিক্ষার্থী',
            'more' => 'legacy-students.php?q=' . rawurlencode($q),
            'items' => array_map(fn($r) => [
                'url'   => 'legacy-students.php?q=' . rawurlencode((string) ($r['phone'] ?: $r['customer_name'])),
                'title' => ($r['customer_name'] ?: '—') . ($r['phone'] ? ' · ' . $r['phone'] : ''),
                'sub'   => trim(($r['course_title'] ?? '') . ' ' . ($r['batch'] ?? '')),
            ], $rows)];
    }

    // ✉️ যোগাযোগ বার্তা
    if (admin_can('contact') && db_has_table($db, 'contact_messages')) {
        $p = [];
        $rows = gs_run($db, "SELECT id, name, phone, topic, message, created_at FROM contact_messages WHERE "
            . gs_like("CONCAT_WS(' ', name, phone, email, message)", $terms, 'c', $p)
            . " ORDER BY id DESC LIMIT " . GS_LIMIT, $p);
        $sections[] = ['icon' => 'mail', 'title' => 'যোগাযোগ বার্তা',
            'more' => 'contact-messages.php?q=' . rawurlencode($q),
            'items' => array_map(fn($r) => [
                'url'   => 'contact-messages.php?q=' . rawurlencode((string) $r['phone']),
                'title' => ($r['name'] ?: '—') . ' · ' . $r['phone'],
                'sub'   => ($r['topic'] ? $r['topic'] . ' · ' : '') . text_excerpt((string) $r['message'], 80),
            ], $rows)];
    }

    // 📨 ফেসবুক ইনবক্স — নাম, অথবা অভিভাবকের লেখা মেসেজে নম্বর/শব্দ
    if (admin_can('meta') && db_has_table($db, 'meta_contacts') && db_has_table($db, 'meta_messages')) {
        $p = [];
        $byName = gs_like("COALESCE(c.name, '')", $terms, 'mn', $p);
        $byText = gs_like("COALESCE(m.text, '')", $terms, 'mt', $p);
        $rows = gs_run($db, "SELECT c.id, c.name, c.last_text, c.last_at FROM meta_contacts c
                              WHERE $byName OR EXISTS (SELECT 1 FROM meta_messages m
                                     WHERE m.contact_id = c.id AND m.direction = 'in' AND $byText)
                              ORDER BY c.last_at DESC LIMIT " . GS_LIMIT, $p);
        $sections[] = ['icon' => 'message-circle', 'title' => 'ফেসবুক ইনবক্স', 'more' => '',
            'items' => array_map(fn($r) => [
                'url'   => 'meta-inbox.php?c=' . (int) $r['id'],
                'title' => $r['name'] ?: 'নাম জানা নেই',
                'sub'   => text_excerpt((string) $r['last_text'], 80),
            ], $rows)];
    }
}

$total = array_sum(array_map(fn($s) => count($s['items']), $sections));
$pageTitle = 'সব জায়গায় খুঁজুন';
require __DIR__ . '/includes/layout-top.php';
?>
<style>
    .gs-sec { margin-top: 14px; }
    .gs-head { display: flex; align-items: center; gap: 8px; font-weight: 700; margin-bottom: 6px; color: rgb(var(--c-text)); }
    .gs-n { font-size: 12px; font-weight: 700; background: rgb(var(--c-surface-2)); border-radius: 999px; padding: 1px 8px; }
    .gs-list a { display: block; padding: 10px 14px; border-bottom: 1px solid rgb(var(--c-border)); min-width: 0; }
    .gs-list a:last-child { border-bottom: 0; }
    .gs-list a:hover { background: rgb(var(--c-surface-2)); }
    .gs-t { font-weight: 600; color: rgb(var(--c-text)); overflow-wrap: anywhere; }
    .gs-s { font-size: 13px; color: rgb(var(--c-text-muted)); overflow-wrap: anywhere; }
</style>

<form method="get" action="search.php" class="bg-white rounded-2xl shadow p-4 flex gap-2" role="search">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="মোবাইল নম্বর বা নাম লিখুন…" autofocus
           class="list-search flex-1 min-w-0" style="padding-left:14px" aria-label="খুঁজুন">
    <button type="submit" class="bg-indigo-600 text-white rounded-xl px-4 font-semibold whitespace-nowrap">🔍 খুঁজুন</button>
</form>

<?php if ($q === ''): ?>
    <p class="text-sm text-gray-500 mt-3">অর্ডার, অভিভাবক অ্যাকাউন্ট, আগ্রহ তালিকা, পুরাতন শিক্ষার্থী, যোগাযোগ বার্তা ও ফেসবুক ইনবক্স — সব একসাথে খোঁজা হয়। নম্বরের অংশ লিখলেও চলে (যেমন 1711)।</p>
<?php elseif ($tooShort): ?>
    <p class="text-sm text-amber-700 mt-3">অন্তত ২ অক্ষর লিখুন।</p>
<?php elseif (!$total): ?>
    <div class="empty-state mt-4"><div class="empty-ic"><i data-lucide="search-x"></i></div>
        <p>"<?= e($q) ?>" — কোথাও কিছু পাওয়া যায়নি।</p></div>
<?php else: ?>
    <?php if (strlen(phone_last10($q)) === 10): ?>
    <a href="student.php?phone=<?= rawurlencode($q) ?>" class="mt-3 flex items-center gap-2 bg-indigo-50 border border-indigo-200 text-indigo-700 rounded-xl px-4 py-3 font-semibold">👤 এই নম্বরের সব তথ্য এক পাতায় দেখুন →</a>
    <?php endif; ?>
    <p class="text-sm text-gray-500 mt-3">"<?= e($q) ?>" — মোট <?= (int) $total ?>টি মিল<?= $total >= GS_LIMIT ? ' (প্রতি অংশে সর্বোচ্চ ' . GS_LIMIT . 'টি)' : '' ?>।</p>
    <?php foreach ($sections as $sec): if (!$sec['items']) continue; ?>
    <div class="gs-sec">
        <div class="gs-head"><i data-lucide="<?= e($sec['icon']) ?>" class="w-4 h-4"></i><?= e($sec['title']) ?>
            <span class="gs-n"><?= count($sec['items']) ?></span>
            <?php if ($sec['more']): ?><a href="<?= e($sec['more']) ?>" class="ml-auto text-sm text-indigo-600 font-semibold">সব দেখুন →</a><?php endif; ?>
        </div>
        <div class="bg-white rounded-2xl shadow gs-list">
            <?php foreach ($sec['items'] as $it): ?>
            <a href="<?= e($it['url']) ?>"><div class="gs-t"><?= e($it['title']) ?></div><?php if ($it['sub'] !== ''): ?><div class="gs-s"><?= e($it['sub']) ?></div><?php endif; ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
