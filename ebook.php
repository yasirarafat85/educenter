<?php
/* ════════════════════════════════════════════════════════════════════════════
 * 📥 ডিজিটাল বইয়ের ডাউনলোড  (২০২৬-১২-০৯)
 *
 * `ebook?d=<ডেলিভারি id>&k=<HMAC>` — চাবি ছাড়া কিছুই খোলে না (আইডি অনুমান করে
 * অন্যের বই নামানো যায় না)। প্রতিবার দেখা হয়: অর্ডার এখনো কনফার্মড কিনা,
 * মেয়াদ আছে কিনা, কয়বার নামানো হয়েছে।
 * 🔴 PDF সরাসরি URL-এ খোলা যায় না (uploads/ebooks deny-all) — শুধু এখান দিয়ে।
 * ════════════════════════════════════════════════════════════════════════════ */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/ebook.php';

$db  = get_db();
$id  = (int) ($_GET['d'] ?? 0);
$key = (string) ($_GET['k'] ?? '');

function ebook_fail_page(string $title, string $msg, int $code = 410): void
{
    http_response_code($code);
    $pageTitle   = $title;
    $pageNoIndex = true;
    $activePage  = '';
    require __DIR__ . '/includes/site-header.php';
    $wa = wa_chat_url('আমার কেনা বইয়ের ডাউনলোড লিংক কাজ করছে না — নতুন লিংক দরকার।');
    echo '<div class="max-w-xl mx-auto"><div class="colorful-card rounded-2xl shadow-lg p-6 sm:p-8 text-center">'
        . '<div class="text-5xl mb-3">📕</div><h1 class="text-xl font-black text-gray-900 mb-2">' . e($title) . '</h1>'
        . '<p class="text-gray-600 mb-5">' . e($msg) . '</p>';
    if ($wa !== '') {
        echo '<a href="' . e($wa) . '" target="_blank" rel="noopener" class="inline-block text-white font-bold py-3 px-6 rounded-xl" style="background:#16a34a;">💬 WhatsApp-এ জানান</a>';
    }
    echo '</div></div>';
    require __DIR__ . '/includes/site-footer.php';
    exit;
}

$d = null;
if ($id > 0 && ebook_ready($db)) {
    try {
        $st = $db->prepare('SELECT * FROM ebook_deliveries WHERE id = :id LIMIT 1');
        $st->execute(['id' => $id]);
        $d = $st->fetch() ?: null;
    } catch (Throwable $e) {
        $d = null;
    }
}
// 🔴 ভুল চাবি / নেই — একই বার্তা (কোনটা আসল আইডি ফাঁস হয় না)
if (!$d || !ebook_token_valid((int) $d['id'], (string) $d['nonce'], $key)) {
    ebook_fail_page('লিংকটা কাজ করছে না', 'লিংকটা ভুল বা পুরনো হয়ে গেছে। নতুন লিংকের জন্য আমাদের জানান।', 404);
}

$st = $db->prepare('SELECT * FROM registrations WHERE id = :id LIMIT 1');
$st->execute(['id' => (int) $d['registration_id']]);
$reg = $st->fetch() ?: null;
$product = $reg ? ebook_product_for_reg($db, $reg) : null;
if (!$reg || !$product || !ebook_status_ok($reg)) {
    ebook_fail_page('বইটা এখন পাওয়া যাচ্ছে না', 'এই অর্ডারটি এখন সক্রিয় নেই। বিস্তারিত জানতে আমাদের জানান।');
}
if (!empty($d['expires_at']) && strtotime((string) $d['expires_at']) < time()) {
    ebook_fail_page('লিংকের মেয়াদ শেষ', 'এই লিংকের মেয়াদ শেষ হয়ে গেছে। WhatsApp-এ জানালে নতুন লিংক পাঠানো হবে।');
}
$file = ebook_file_abs((string) ($product['ebook_file'] ?? ''));
if ($file === '') {
    ebook_fail_page('বইটা এখন পাওয়া যাচ্ছে না', 'ফাইলটা এখন পাওয়া যাচ্ছে না। আমাদের জানান, ঠিক করে দেওয়া হবে।', 503);
}

/* গণনা — 🔴 Range (মাঝখান থেকে আবার চাওয়া) গোনা হয় না, নাহলে কিছু ফোনের
 *    ব্রাউজার এক ডাউনলোডেই দুই-তিনবার গুনে ফেলত। শর্তটা UPDATE-এর ভেতরেই,
 *    তাই দুই অনুরোধ একসাথে এলেও সীমা পেরোয় না। */
$isRange = isset($_SERVER['HTTP_RANGE']) && !preg_match('/^bytes=0-/', (string) $_SERVER['HTTP_RANGE']);
if (!$isRange) {
    $u = $db->prepare('UPDATE ebook_deliveries SET downloads = downloads + 1, last_download_at = NOW()
                       WHERE id = :id AND downloads < max_downloads');
    $u->execute(['id' => (int) $d['id']]);
    if ($u->rowCount() < 1) {
        ebook_fail_page('ডাউনলোডের সীমা শেষ', 'এই লিংকে যতবার নামানো যায় তা শেষ হয়ে গেছে। WhatsApp-এ জানালে নতুন লিংক পাঠানো হবে।');
    }
}

// ফাইলের নাম — ASCII-নিরাপদ + বাংলা নাম filename*-এ
$title = trim((string) $product['title']) ?: 'book';
$ascii = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $title), '-') ?: 'book-' . (int) $product['id'];
while (ob_get_level() > 0) { ob_end_clean(); }
header_remove('Content-Security-Policy');
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($file));
header('Content-Disposition: attachment; filename="' . $ascii . '.pdf"; filename*=UTF-8\'\'' . rawurlencode($title . '.pdf'));
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
readfile($file);
exit;
