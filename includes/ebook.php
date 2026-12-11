<?php
/* ════════════════════════════════════════════════════════════════════════════
 * 📚 ডিজিটাল PDF বই — ডেলিভারি ইঞ্জিন  (২০২৬-১২-০৯)
 *
 * একটা প্রোডাক্টকে "ডিজিটাল বই" করা যায় (`products.is_digital` + `ebook_file`)।
 * অর্ডার **কনফার্ম** হলে (অ্যাডমিন চাপলে, অথবা TrxID যাচাই হয়ে অটো) ক্রেতার
 * ইমেইলে একটা **ডাউনলোড লিংক** যায়; WhatsApp-এ অ্যাডমিন এক চাপে পাঠান।
 *
 * 🔴🔴 PDF ফাইল কখনো সরাসরি URL-এ খোলা যায় না — `uploads/ebooks/` deny-all,
 *      ডাউনলোড শুধু `ebook.php`-এর HMAC-লিংক দিয়ে, সংখ্যা ও মেয়াদ সীমিত।
 * 🔴 লিংক অর্ডার-প্রতি (`ebook_deliveries`, registration_id UNIQUE) — অর্ডার
 *    বাতিল হলে লিংক নিজে থেকেই অচল (স্ট্যাটাস প্রতিবার দেখা হয়)।
 * 🔴 টাকা/খাতা/আয় এখানে কেউ ছোঁয় না — অটো-কনফার্ম শুধু স্ট্যাটাস
 *    pending → confirmed (`pclaim_maybe_confirm()`-এর হুবহু নীতি)।
 * 🔴 মাইগ্রেশনের আগে (`ebook_ready()` false) সব চুপচাপ বাদ।
 * ════════════════════════════════════════════════════════════════════════════ */

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/payment-claim.php';

const EBOOK_OK_STATUSES = ['confirmed', 'shipped', 'delivered'];
const EBOOK_MAX_BYTES   = 50 * 1024 * 1024;   // ৫০ MB

function ebook_ready(?PDO $db = null): bool
{
    static $ok = null;
    if ($ok !== null) { return $ok; }
    $db = $db ?: get_db();
    return $ok = db_has_column($db, 'products', 'is_digital')
        && db_has_column($db, 'products', 'ebook_file')
        && db_has_table($db, 'ebook_deliveries');
}

function ebook_upload_dir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'ebooks';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @chmod($dir, 0755);
    }
    $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nDeny from all\n");
    }
    if (!is_file($dir . DIRECTORY_SEPARATOR . 'index.html')) {
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'index.html', '');
    }
    return $dir;
}

/** DB-র ফাইল-পাথ → ডিস্কের পাথ; 🔴 uploads/ebooks-এর বাইরে হলে খালি (path-traversal গার্ড) */
function ebook_file_abs(string $filePath): string
{
    if ($filePath === '') { return ''; }
    $base = realpath(ebook_upload_dir());
    $abs  = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['\\', '..'], ['/', ''], $filePath));
    if ($base === false || $abs === false) { return ''; }
    if (strncmp($abs, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) !== 0) { return ''; }
    return is_file($abs) ? $abs : '';
}

function ebook_max_downloads(): int
{
    $n = (int) get_setting('ebook_max_downloads');
    return $n <= 0 ? 5 : min(100, $n);
}

function ebook_link_days(): int
{
    $n = (int) get_setting('ebook_link_days');
    return $n <= 0 ? 30 : min(3650, $n);
}

/** TrxID যাচাই হলে ডিজিটাল অর্ডার নিজে থেকে কনফার্ম — ডিফল্ট চালু, শুধু '0' = বন্ধ */
function ebook_auto_confirm_on(): bool
{
    return get_setting('ebook_auto_confirm') !== '0';
}

function ebook_token(int $id, string $nonce): string
{
    $secret = pay_link_secret();
    if ($secret === '' || $id <= 0 || $nonce === '') { return ''; }
    return substr(hash_hmac('sha256', 'ebook:' . $id . ':' . $nonce, $secret), 0, 24);
}

function ebook_token_valid(int $id, string $nonce, string $given): bool
{
    $want = ebook_token($id, $nonce);
    return $want !== '' && $given !== '' && hash_equals($want, $given);
}

/** ডাউনলোড লিংক — $abs হলে পুরো ঠিকানা (ইমেইল/WhatsApp-এর জন্য) */
function ebook_url(array $d, bool $abs = true): string
{
    $t = ebook_token((int) $d['id'], (string) $d['nonce']);
    if ($t === '') { return ''; }
    $rel = 'ebook?d=' . (int) $d['id'] . '&k=' . $t;
    return $abs ? rtrim((string) SITE_URL, '/') . '/' . $rel : $rel;
}

/** রেজিস্ট্রেশনের প্রোডাক্ট ডিজিটাল বই হলে প্রোডাক্টের সারি, নাহলে null
 *  🔴 is_active দেখা হয় না — প্রোডাক্ট পরে লুকালেও কেনা বই পাওয়া যায় */
function ebook_product_for_reg(PDO $db, array $reg): ?array
{
    if (($reg['type'] ?? '') !== 'product' || !ebook_ready($db)) { return null; }
    try {
        $st = $db->prepare('SELECT * FROM products WHERE id = :id AND is_digital = 1 LIMIT 1');
        $st->execute(['id' => (int) $reg['item_id']]);
        $p = $st->fetch();
    } catch (Throwable $e) {
        return null;
    }
    return $p ?: null;
}

function ebook_status_ok(array $reg): bool
{
    return in_array((string) ($reg['status'] ?? ''), EBOOK_OK_STATUSES, true);
}

function ebook_fetch_delivery(PDO $db, int $regId): ?array
{
    try {
        $st = $db->prepare('SELECT * FROM ebook_deliveries WHERE registration_id = :r LIMIT 1');
        $st->execute(['r' => $regId]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** ডেলিভারির সারি — না থাকলে বানায় (অর্ডার-প্রতি একটাই, UNIQUE) */
function ebook_ensure(PDO $db, array $reg, array $product): ?array
{
    $d = ebook_fetch_delivery($db, (int) $reg['id']);
    if ($d) { return $d; }
    try {
        $db->prepare('INSERT INTO ebook_deliveries (registration_id, product_id, nonce, email, max_downloads, expires_at)
                      VALUES (:r, :p, :n, :e, :m, :x)')
           ->execute([
               'r' => (int) $reg['id'],
               'p' => (int) $product['id'],
               'n' => bin2hex(random_bytes(8)),
               'e' => trim((string) ($reg['email'] ?? '')) ?: null,
               'm' => ebook_max_downloads(),
               'x' => date('Y-m-d H:i:s', time() + ebook_link_days() * 86400),
           ]);
    } catch (Throwable $e) {
        // দুই প্রসেস একসাথে বানালে UNIQUE ধরে — যেটা বসেছে সেটাই নিন
    }
    return ebook_fetch_delivery($db, (int) $reg['id']);
}

/** নতুন লিংক — পুরনোটা অচল, ডাউনলোড-গণনা ও মেয়াদ নতুন করে */
function ebook_relink(PDO $db, int $deliveryId): bool
{
    try {
        $st = $db->prepare('UPDATE ebook_deliveries SET nonce = :n, downloads = 0, max_downloads = :m, expires_at = :x WHERE id = :id');
        $st->execute([
            'n'  => bin2hex(random_bytes(8)),
            'm'  => ebook_max_downloads(),
            'x'  => date('Y-m-d H:i:s', time() + ebook_link_days() * 86400),
            'id' => $deliveryId,
        ]);
        return $st->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/** {name} {book} {link} {days} {count} {site} — বাংলা নামেও চলে */
function ebook_fill(string $tpl, array $v): string
{
    $map = [
        '{name}' => $v['name'], '{নাম}' => $v['name'],
        '{book}' => $v['book'], '{বই}' => $v['book'],
        '{link}' => $v['link'], '{লিংক}' => $v['link'],
        '{days}' => $v['days'], '{দিন}' => $v['days'],
        '{count}' => $v['count'], '{বার}' => $v['count'],
        '{site}' => $v['site'], '{সাইট}' => $v['site'],
        '{ref}' => $v['ref'] ?? '', '{রেফারেন্স}' => $v['ref'] ?? '',
        '{price}' => $v['price'] ?? '', '{টাকা}' => $v['price'] ?? '',
    ];
    return strtr($tpl, $map);
}

function ebook_text_defaults(): array
{
    return [
        'subject' => '📚 আপনার বই: {book}',
        'mail'    => "আসসালামু আলাইকুম {name},\n\nআপনার কেনা বই \"{book}\" তৈরি। নিচের লিংকে চাপলেই PDF নামবে:\n\n{link}\n\nলিংকটা {days} দিন চলবে, সর্বোচ্চ {count} বার নামানো যাবে। ফাইলটা নিজের ফোন/কম্পিউটারে রেখে দিন।\n\nধন্যবাদ,\n{site}",
        'wa'      => "আসসালামু আলাইকুম {name}, আপনার কেনা বই \"{book}\"-এর ডাউনলোড লিংক:\n{link}\n\n({days} দিন চলবে, সর্বোচ্চ {count} বার নামানো যাবে) — {site}",
    ];
}

function ebook_vars(array $reg, array $product, array $d): array
{
    return [
        'name'  => trim((string) ($reg['customer_name'] ?? '')) ?: 'অভিভাবক',
        'book'  => (string) ($product['title'] ?? $reg['item_title'] ?? ''),
        'link'  => ebook_url($d),
        'days'  => (string) ebook_link_days(),
        'count' => (string) (int) ($d['max_downloads'] ?? ebook_max_downloads()),
        'site'  => (string) (get_setting('site_name') ?: 'EduCenter'),
    ];
}

function ebook_wa_url(array $reg, array $product, array $d): string
{
    $num = normalize_bd_whatsapp((string) ($reg['phone'] ?? ''));
    if ($num === '') { return ''; }
    $tpl = get_setting('ebook_wa_text') ?: ebook_text_defaults()['wa'];
    return 'https://wa.me/' . $num . '?text=' . rawurlencode(ebook_fill($tpl, ebook_vars($reg, $product, $d)));
}

/* 💬 পেন্ডিং অর্ডার — "টাকা দিয়েছেন?" জিজ্ঞাসা (WhatsApp, অ্যাডমিন নিজে পাঠান; কিছুই নিজে যায় না) */
function ebook_ask_default(): string
{
    return "আসসালামু আলাইকুম {name}, আপনি \"{book}\" অর্ডার করেছিলেন (রেফারেন্স #{ref}, মোট ৳{price})। এখনো পেমেন্ট আমাদের কাছে জমা হয়নি।\n\nটাকা পাঠিয়ে থাকলে TrxID-টা এই লিংকে দিন — যাচাই হলেই বই আপনার ইমেইলে চলে যাবে:\n{link}\n\nকোনো সমস্যা হলে এখানেই জানান। — {site}";
}

/** ফেরত wa.me লিংক; নম্বর ভুল হলে খালি। দাম = গোটা চেকআউটের বর্তমান দাম, লিংক = স্থায়ী পেমেন্ট পাতা। */
function ebook_ask_url(PDO $db, array $reg): string
{
    $num = normalize_bd_whatsapp((string) ($reg['phone'] ?? ''));
    if ($num === '') { return ''; }
    $regs  = ebook_group_regs($db, $reg);
    $books = [];
    foreach ($regs as $r) { $books[] = (string) ($r['item_title'] ?? ''); }
    $rel  = pay_link_url((int) $reg['id']);
    $base = defined('SITE_URL') ? rtrim((string) SITE_URL, '/') : '';
    $v = [
        'name'  => trim((string) ($reg['customer_name'] ?? '')) ?: 'অভিভাবক',
        'book'  => implode(', ', array_filter(array_unique($books))) ?: (string) ($reg['item_title'] ?? ''),
        'ref'   => (string) (int) $reg['id'],
        'price' => rtrim(rtrim(number_format(ebook_group_total($db, $regs), 2, '.', ''), '0'), '.'),
        'days'  => (string) ebook_link_days(),
        'count' => (string) ebook_max_downloads(),
        'link'  => $rel !== '' ? ($base !== '' ? $base . '/' . $rel : $rel) : ($base . '/payment'),
        'site'  => (string) (get_setting('site_name') ?: 'EduCenter'),
    ];
    $tpl = get_setting('ebook_ask_text') ?: ebook_ask_default();
    return 'https://wa.me/' . $num . '?text=' . rawurlencode(ebook_fill($tpl, $v));
}

/** কবে জিজ্ঞেস করা হয়েছিল — settings `ebook_asked` (JSON id => unix time, সর্বোচ্চ ৫০০) */
function ebook_asked_map(): array
{
    $m = json_decode((string) get_setting('ebook_asked'), true);
    return is_array($m) ? $m : [];
}

function ebook_asked_mark(int $regId): void
{
    $m = ebook_asked_map();
    $m[(string) $regId] = time();
    arsort($m);
    update_setting('ebook_asked', json_encode(array_slice($m, 0, 500, true)));
}

/** ইমেইলের বিষয় + HTML + সাধারণ লেখা */
function ebook_mail_parts(array $reg, array $product, array $d): array
{
    $def  = ebook_text_defaults();
    $v    = ebook_vars($reg, $product, $d);
    $subj = ebook_fill(get_setting('ebook_mail_subject') ?: $def['subject'], $v);
    $text = ebook_fill(get_setting('ebook_mail_text') ?: $def['mail'], $v);
    // HTML: লেখাটা escape করে, লিংকটা বোতাম হিসেবে
    $esc  = nl2br(e($text));
    $esc  = str_replace(e($v['link']), '<a href="' . e($v['link']) . '" style="color:#16a34a;">' . e($v['link']) . '</a>', $esc);
    $html = '<!doctype html><html><body style="font-family:Arial,sans-serif;font-size:15px;line-height:1.7;color:#1f2937;">'
        . '<div style="max-width:560px;margin:0 auto;padding:20px;">' . $esc
        . '<p style="margin:24px 0;"><a href="' . e($v['link']) . '" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:10px;">📥 বই ডাউনলোড করুন</a></p>'
        . '</div></body></html>';
    return [$subj, $html, $text];
}

/**
 * একটা অর্ডারের বই পাঠানো।
 * ফেরত ['state' => not_digital|not_confirmed|no_file|no_email|sent|already|error, 'error' => string]
 * $force = আগে পাঠানো থাকলেও আবার ইমেইল (অ্যাডমিনের "আবার পাঠান")
 */
function ebook_deliver(PDO $db, int $regId, bool $force = false): array
{
    if ($regId <= 0 || !ebook_ready($db)) { return ['state' => 'not_digital', 'error' => '']; }
    try {
        $st = $db->prepare('SELECT * FROM registrations WHERE id = :id LIMIT 1');
        $st->execute(['id' => $regId]);
        $reg = $st->fetch();
    } catch (Throwable $e) {
        return ['state' => 'error', 'error' => 'অর্ডার পড়া যায়নি'];
    }
    if (!$reg) { return ['state' => 'error', 'error' => 'অর্ডার নেই']; }
    $product = ebook_product_for_reg($db, $reg);
    if (!$product) { return ['state' => 'not_digital', 'error' => '']; }
    if (!ebook_status_ok($reg)) { return ['state' => 'not_confirmed', 'error' => '']; }
    if (ebook_file_abs((string) ($product['ebook_file'] ?? '')) === '') {
        return ['state' => 'no_file', 'error' => 'এই বইয়ের PDF আপলোড করা নেই'];
    }
    $d = ebook_ensure($db, $reg, $product);
    if (!$d) { return ['state' => 'error', 'error' => 'ডেলিভারি সারি বসানো যায়নি']; }

    $email = trim((string) ($d['email'] ?? '')) ?: trim((string) ($reg['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['state' => 'no_email', 'error' => ''];
    }
    if (!$force && !empty($d['email_sent_at'])) {
        return ['state' => 'already', 'error' => ''];
    }
    [$subj, $html, $text] = ebook_mail_parts($reg, $product, $d);
    $res = mailer_send($email, $subj, $html, $text);
    try {
        if ($res['ok']) {
            $db->prepare('UPDATE ebook_deliveries SET email = :e, email_sent_at = NOW(), email_error = NULL WHERE id = :id')
               ->execute(['e' => $email, 'id' => (int) $d['id']]);
        } else {
            $db->prepare('UPDATE ebook_deliveries SET email = :e, email_error = :x WHERE id = :id')
               ->execute(['e' => $email, 'x' => mb_substr((string) $res['error'], 0, 250), 'id' => (int) $d['id']]);
        }
    } catch (Throwable $e) {
        // লগ না বসলেও মেইল তো গেছেই
    }
    return $res['ok'] ? ['state' => 'sent', 'error' => ''] : ['state' => 'error', 'error' => (string) $res['error']];
}

/** একই চেকআউটের (order_group) সব রেজিস্ট্রেশনের id — না থাকলে শুধু নিজেরটা */
function ebook_group_regs(PDO $db, array $reg): array
{
    $grp = (string) ($reg['order_group'] ?? '');
    if ($grp === '') { return [$reg]; }
    try {
        $st = $db->prepare("SELECT * FROM registrations WHERE order_group = :g AND status <> 'cancelled' ORDER BY id");
        $st->execute(['g' => $grp]);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return [$reg];
    }
    return $rows ?: [$reg];
}

/** পুরো অর্ডারের প্রাপ্য (আইটেমের বর্তমান দাম × পরিমাণ) — বাতিল বাদ */
function ebook_group_total(PDO $db, array $regs): float
{
    $sum = 0.0;
    foreach ($regs as $r) {
        if (($r['status'] ?? '') === 'cancelled') { continue; }
        $tbl = ['product' => 'products', 'worksheet' => 'worksheets'][$r['type'] ?? ''] ?? '';
        if ($tbl === '') { continue; }
        try {
            $st = $db->prepare("SELECT price FROM `$tbl` WHERE id = :id LIMIT 1");
            $st->execute(['id' => (int) $r['item_id']]);
            $price = parse_price_to_number((string) ($st->fetchColumn() ?: ''));
        } catch (Throwable $e) {
            $price = 0.0;
        }
        $sum += $price * max(1, (int) ($r['quantity'] ?? 1));
    }
    return round($sum, 2);
}

/** এই অর্ডারের (গোটা গ্রুপ) যাচাই হওয়া SMS-এর মোট টাকা */
function ebook_group_paid(PDO $db, array $regs): float
{
    $ids = array_values(array_filter(array_map(static function ($r) { return (int) $r['id']; }, $regs)));
    if (!$ids) { return 0.0; }
    $in = implode(',', $ids);   // int-কাস্ট করা, কোড-নিয়ন্ত্রিত
    try {
        $v = $db->query("SELECT COALESCE(SUM(s.amount), 0) FROM payment_claims c
                         JOIN payment_sms s ON s.id = c.matched_sms_id
                         WHERE c.registration_id IN ($in) AND c.status IN ('verified','posted')")->fetchColumn();
    } catch (Throwable $e) {
        return 0.0;
    }
    return round((float) $v, 2);
}

/**
 * TrxID যাচাই হওয়ার পর (`pclaim_after_verified()` থেকে):
 *   (১) সুইচ চালু থাকলে — অর্ডারের যাচাই হওয়া টাকা ≥ পুরো অর্ডারের দাম হলে
 *       গ্রুপের **ডিজিটাল** pending আইটেমগুলো confirmed (🔴 শুধু স্ট্যাটাস),
 *   (২) গ্রুপের প্রতিটা কনফার্মড ডিজিটাল আইটেমের বই পাঠানো।
 * 🔴 কম টাকা এলে কিছুই কনফার্ম হয় না — অ্যাডমিন দেখে ঠিক করবেন।
 */
function ebook_on_verified(PDO $db, int $regId): array
{
    $out = ['confirmed' => 0, 'sent' => 0];
    if ($regId <= 0 || !ebook_ready($db)) { return $out; }
    try {
        $st = $db->prepare('SELECT * FROM registrations WHERE id = :id LIMIT 1');
        $st->execute(['id' => $regId]);
        $reg = $st->fetch();
    } catch (Throwable $e) {
        return $out;
    }
    if (!$reg) { return $out; }
    $regs = ebook_group_regs($db, $reg);
    $digital = [];
    foreach ($regs as $r) {
        if (ebook_product_for_reg($db, $r)) { $digital[] = $r; }
    }
    if (!$digital) { return $out; }

    if (ebook_auto_confirm_on()) {
        $need = ebook_group_total($db, $regs);
        $paid = ebook_group_paid($db, $regs);
        if ($need > 0.009 && $paid + 0.009 >= $need) {
            foreach ($digital as $r) {
                if (($r['status'] ?? '') !== 'pending') { continue; }
                try {
                    $u = $db->prepare("UPDATE registrations SET status = 'confirmed' WHERE id = :id AND status = 'pending'");
                    $u->execute(['id' => (int) $r['id']]);
                    $out['confirmed'] += $u->rowCount();
                } catch (Throwable $e) {
                    // পরের আইটেম
                }
            }
        }
    }
    foreach ($digital as $r) {
        $res = ebook_deliver($db, (int) $r['id']);
        if ($res['state'] === 'sent') { $out['sent']++; }
    }
    return $out;
}

/** গ্রাহকের পাতায় দেখানোর জন্য — এই অর্ডারের (গ্রুপের) কনফার্মড ডিজিটাল বইয়ের লিংক
 *  🔴 কলার আগেই HMAC-যাচাই করা পাতা থেকে ডাকে (pay.php / pay-status.php) */
function ebook_public_links(PDO $db, array $reg): array
{
    if (!ebook_ready($db)) { return []; }
    $links = [];
    foreach (ebook_group_regs($db, $reg) as $r) {
        $p = ebook_product_for_reg($db, $r);
        if (!$p || !ebook_status_ok($r) || ebook_file_abs((string) ($p['ebook_file'] ?? '')) === '') { continue; }
        $d = ebook_ensure($db, $r, $p);
        if (!$d) { continue; }
        $left = max(0, (int) $d['max_downloads'] - (int) $d['downloads']);
        $exp  = !empty($d['expires_at']) && strtotime((string) $d['expires_at']) < time();
        $links[] = ['title' => (string) $p['title'], 'url' => ebook_url($d, false), 'left' => $left, 'expired' => $exp];
    }
    return $links;
}

function ebook_public_html(array $links): string
{
    if (!$links) { return ''; }
    $h = '<div class="pay-grp ebk-box"><p class="pay-grp-t">📚 আপনার বই তৈরি — নিচে চাপলেই PDF নামবে</p><div class="pay-grp-b">';
    foreach ($links as $l) {
        if ($l['expired'] || $l['left'] <= 0) {
            $h .= '<span class="pay-grp-a ebk-off">📕 ' . e($l['title']) . ' — লিংকের মেয়াদ/সীমা শেষ</span>';
        } else {
            $h .= '<a class="pay-grp-a pay-grp-fb" href="' . e($l['url']) . '">📥 ' . e($l['title']) . '</a>';
        }
    }
    $h .= '</div><p class="pay-grp-n">লিংকটা ইমেইলেও পাঠানো হয়েছে। মেয়াদ শেষ হলে WhatsApp-এ জানালে নতুন লিংক দেওয়া হবে।</p></div>';
    return $h;
}

/** কার্টের লাইনগুলোর কোনটা ডিজিটাল বই (চেকআউট) — মাইগ্রেশনের আগে সব false */
function ebook_is_digital_item(string $type, array $item): bool
{
    return $type === 'product' && !empty($item['is_digital']);
}
