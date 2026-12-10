<?php
// পাবলিক সাইটের ভিজিটর লগ (includes/site-header.php থেকে প্রতিটা পেজ-লোডে সেভ হয়) — ডাউনলোড লগ থেকে সম্পূর্ণ আলাদা

require_once __DIR__ . '/includes/auth.php';
admin_require_login();

$db = get_db();
$pageTitle = 'ভিজিটর লগ';

// 🤖 বট/ক্রলার বাদ দিয়ে গণনা (২০২৬-০৯-২৪) — গুগল/ফেসবুকের ক্রলার আর আপটাইম-মনিটর
// আগে সব গোনা হতো বলে সংখ্যাটা বাস্তবের চেয়ে অনেক বড় দেখাত। শর্তটা শেয়ার্ড
// (visitor_human_sql) — ড্যাশবোর্ড ও এই পেজ সবসময় একই নিয়মে গোনে।
$totalAll = (int) $db->query('SELECT COUNT(*) c FROM visitor_logs')->fetch()['c'];
$todayAll = (int) $db->query('SELECT COUNT(*) c FROM visitor_logs WHERE DATE(visited_at) = CURDATE()')->fetch()['c'];

$humanSql = visitor_human_sql();
$botFilterOk = true;
try {
    $totalVisits = (int) $db->query("SELECT COUNT(*) c FROM visitor_logs WHERE $humanSql")->fetch()['c'];
    $todayVisits = (int) $db->query("SELECT COUNT(*) c FROM visitor_logs WHERE DATE(visited_at) = CURDATE() AND $humanSql")->fetch()['c'];
    $uniqueIps   = (int) $db->query("SELECT COUNT(DISTINCT ip_address) c FROM visitor_logs WHERE $humanSql")->fetch()['c'];
} catch (PDOException $ex) {
    // পুরনো MySQL/MariaDB-তে REGEXP না চললে আগের মতোই সব গোনা হয় (পেজ ভাঙে না)
    $botFilterOk = false;
    $totalVisits = $totalAll;
    $todayVisits = $todayAll;
    $uniqueIps   = (int) $db->query('SELECT COUNT(DISTINCT ip_address) c FROM visitor_logs')->fetch()['c'];
}
$botTotal = max(0, $totalAll - $totalVisits);
$botToday = max(0, $todayAll - $todayVisits);

// 📄 ফিল্টার + পেজিনেশন (অডিট A8, ২০২৬-১২-১০) — আগে শুধু সাম্প্রতিক ৩০০টা, খোঁজার উপায় ছিল না।
// registrations.php-এর প্যাটার্ন: কেন্দ্রীয় $activeFilters + vl_url(), ২৫/পাতা, সীমার বাইরের পাতা শেষ পাতায়।
// 🔴 উপরের গণনা-কার্ড ইচ্ছাকৃতভাবে ফিল্টার মানে না (সর্বকালের সংখ্যা)।
$fDate = trim((string) ($_GET['date'] ?? ''));
if ($fDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDate)) {
    $fDate = '';
}
$fPage = mb_substr(trim((string) ($_GET['page_q'] ?? '')), 0, 100);
$fIp   = mb_substr(trim((string) ($_GET['ip'] ?? '')), 0, 60);
$fBot  = (string) ($_GET['bot'] ?? '');
if (!in_array($fBot, ['', 'hide', 'only'], true)) {
    $fBot = '';
}
$activeFilters = array_filter(['date' => $fDate, 'page_q' => $fPage, 'ip' => $fIp, 'bot' => $fBot], fn ($v) => $v !== '');
function vl_url(array $over = []): string
{
    global $activeFilters;
    $q = array_filter(array_merge($activeFilters, $over), fn ($v) => $v !== null && $v !== '');
    return 'visitor-logs.php' . ($q ? '?' . http_build_query($q) : '');
}

$where = [];
$params = [];
if ($fDate !== '') {
    // তারিখ পরিসর হিসেবে (DATE() নয় — visited_at-এর ইনডেক্স কাজে লাগে)
    $where[] = 'visited_at >= :d1 AND visited_at < :d2';
    $params['d1'] = $fDate . ' 00:00:00';
    $params['d2'] = date('Y-m-d', strtotime($fDate . ' +1 day')) . ' 00:00:00';
}
$likeEsc = fn (string $v) => '%' . strtr($v, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
if ($fPage !== '') {
    $where[] = "page_url LIKE :pq ESCAPE '!'";
    $params['pq'] = $likeEsc($fPage);
}
if ($fIp !== '') {
    $where[] = "ip_address LIKE :ip ESCAPE '!'";
    $params['ip'] = $likeEsc($fIp);
}
if ($fBot !== '' && $botFilterOk) {
    $where[] = $fBot === 'hide' ? $humanSql : "NOT $humanSql";
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$perPage = 25;
$rows = [];
$filteredTotal = 0;
$page = max(1, (int) ($_GET['p'] ?? 1));
$totalPages = 1;
try {
    $cst = $db->prepare("SELECT COUNT(*) FROM visitor_logs $whereSql");
    $cst->execute($params);
    $filteredTotal = (int) $cst->fetchColumn();
    $totalPages = max(1, (int) ceil($filteredTotal / $perPage));
    $page = min($page, $totalPages);
    $st = $db->prepare("SELECT * FROM visitor_logs $whereSql ORDER BY visited_at DESC, id DESC LIMIT :lim OFFSET :off");
    foreach ($params as $k => $v) {
        $st->bindValue($k, $v);
    }
    $st->bindValue('lim', $perPage, PDO::PARAM_INT);
    $st->bindValue('off', ($page - 1) * $perPage, PDO::PARAM_INT);
    $st->execute();
    $rows = $st->fetchAll();
} catch (PDOException $ex) {
    $rows = [];
}

require __DIR__ . '/includes/layout-top.php';
?>

<div class="grid grid-cols-2 sm:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-2xl shadow p-5">
        <div class="text-3xl font-black text-indigo-600"><?= $todayVisits ?></div>
        <p class="text-gray-500 text-sm mt-1">আজকের ভিজিট<?= $botFilterOk ? ' (বট বাদে)' : '' ?></p>
    </div>
    <div class="bg-white rounded-2xl shadow p-5">
        <div class="text-3xl font-black text-green-600"><?= $totalVisits ?></div>
        <p class="text-gray-500 text-sm mt-1">মোট ভিজিট (সর্বকালের)<?= $botFilterOk ? ' (বট বাদে)' : '' ?></p>
    </div>
    <div class="bg-white rounded-2xl shadow p-5">
        <div class="text-3xl font-black text-purple-600"><?= $uniqueIps ?></div>
        <p class="text-gray-500 text-sm mt-1">ইউনিক IP</p>
    </div>
</div>

<form id="vlFilterForm" method="get" action="visitor-logs.php" class="bg-white rounded-2xl shadow p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
    <label class="block text-sm">
        <span class="text-gray-600 font-semibold">তারিখ</span>
        <input type="date" name="date" value="<?= e($fDate) ?>" class="mt-1 w-full border rounded-lg px-3 py-2" style="min-width:0">
    </label>
    <label class="block text-sm">
        <span class="text-gray-600 font-semibold">পেজ (ঠিকানার অংশ)</span>
        <input type="text" name="page_q" value="<?= e($fPage) ?>" placeholder="যেমন courses" class="mt-1 w-full border rounded-lg px-3 py-2" style="min-width:0">
    </label>
    <label class="block text-sm">
        <span class="text-gray-600 font-semibold">IP</span>
        <input type="text" name="ip" value="<?= e($fIp) ?>" placeholder="IP-এর অংশ" class="mt-1 w-full border rounded-lg px-3 py-2 font-mono" style="min-width:0">
    </label>
    <label class="block text-sm">
        <span class="text-gray-600 font-semibold">বট</span>
        <select name="bot" class="mt-1 w-full border rounded-lg px-3 py-2" style="min-width:0">
            <option value="" <?= $fBot === '' ? 'selected' : '' ?>>সব দেখান</option>
            <option value="hide" <?= $fBot === 'hide' ? 'selected' : '' ?>>বট বাদে (শুধু মানুষ)</option>
            <option value="only" <?= $fBot === 'only' ? 'selected' : '' ?>>শুধু বট 🤖</option>
        </select>
    </label>
    <div class="flex flex-wrap items-center gap-2" style="grid-column:1/-1">
        <button type="submit" class="bg-indigo-600 text-white font-semibold rounded-lg px-4 py-2">🔍 খুঁজুন</button>
        <?php if ($activeFilters): ?><a href="visitor-logs.php" class="text-sm text-gray-500 underline">ফিল্টার মুছুন</a><?php endif; ?>
        <span class="text-sm text-gray-500"><?= $filteredTotal ?> টি ভিজিট<?= $activeFilters ? ' (ফিল্টার অনুযায়ী)' : '' ?> · পাতা <?= $page ?>/<?= $totalPages ?></span>
    </div>
</form>

<p class="text-sm text-gray-500 mb-4">নতুন থেকে পুরনো, প্রতি পাতায় <?= $perPage ?>টি। <?php if ($botFilterOk): ?><span class="text-gray-400">উপরের সংখ্যায় <strong><?= $botTotal ?></strong> টি বট/ক্রলার ভিজিট বাদ দেওয়া হয়েছে (আজ <?= $botToday ?> টি) — নিচের তালিকায় সেগুলো 🤖 চিহ্নে দেখানো হচ্ছে। অ্যাডমিনে লগইন থাকা অবস্থায় আপনার নিজের ভিজিটও আর গোনা হয় না।</span><?php endif; ?></p>

<div class="bg-white rounded-2xl shadow overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-gray-500 border-b bg-gray-50">
                <th class="py-3 px-4">IP</th>
                <th class="py-3 px-4">পেজ</th>
                <th class="py-3 px-4">ব্রাউজার/ডিভাইস</th>
                <th class="py-3 px-4">সময়</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="4" class="py-6 px-4 text-center text-gray-400"><?= $activeFilters ? "এই ফিল্টারে কোনো ভিজিট পাওয়া যায়নি।" : "এখনো কোনো ভিজিট রেকর্ড হয়নি।" ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr class="border-b last:border-0 hover:bg-gray-50">
                <td class="py-2.5 px-4 font-mono text-xs whitespace-nowrap"><?= e(format_ip_display($row['ip_address'])) ?></td>
                <td class="py-2.5 px-4 max-w-xs truncate" title="<?= e($row['page_url']) ?>"><?= e($row['page_url']) ?></td>
                <td class="py-2.5 px-4 max-w-xs truncate text-gray-500 text-xs" title="<?= e($row['user_agent']) ?>"><?php if (is_bot_user_agent($row['user_agent'])): ?><span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-500 text-xs font-semibold" title="বট/ক্রলার — গণনায় ধরা হয়নি">🤖</span><?php endif; ?><?= e($row['user_agent'] ?: '-') ?></td>
                <td class="py-2.5 px-4 whitespace-nowrap"><?= e($row['visited_at']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPages > 1): ?>
<nav class="flex flex-wrap items-center justify-center gap-2 mt-4 text-sm" aria-label="পাতা">
    <?php if ($page > 1): ?><a href="<?= e(vl_url(['p' => $page - 1])) ?>" class="px-3 py-2 rounded-lg bg-white shadow">← আগের</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
        <a href="<?= e(vl_url(['p' => $i])) ?>" class="px-3 py-2 rounded-lg shadow <?= $i === $page ? 'bg-indigo-600 text-white' : 'bg-white' ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?><a href="<?= e(vl_url(['p' => $page + 1])) ?>" class="px-3 py-2 rounded-lg bg-white shadow">পরের →</a><?php endif; ?>
</nav>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
