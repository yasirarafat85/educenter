<?php
/* ════════════════════════════════════════════════════════════════════════════
 * 📚 ডিজিটাল বই  (২০২৬-১২-০৯)
 *
 * তিন অংশ: (১) কোন প্রোডাক্ট PDF বই + তার PDF আপলোড, (২) কাকে কাকে বই গেছে —
 * ইমেইল আবার পাঠানো / WhatsApp এক চাপে / নতুন লিংক, (৩) ইমেইল (SMTP) সেটআপ ও
 * পরীক্ষার মেইল (শুধু মূল অ্যাডমিন) + লেখাগুলো।
 *
 * 🔴 টাকা/খাতা/আয় এই পাতা ছোঁয় না।
 * 🔴 SMTP পাসওয়ার্ড কখনো পর্দায় ফেরত আসে না (খালি রেখে সেভ = আগেরটাই থাকে)।
 * ════════════════════════════════════════════════════════════════════════════ */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ebook.php';
require_once __DIR__ . '/includes/nav.php';
admin_require_login();

/** File Manager-এ রাখা PDF-এর নাম নিরাপদ কিনা — স্পেস/বাংলা চলে; স্ল্যাশ, '..', কন্ট্রোল-অক্ষর, শুরুর ডট নয়। (ভেতরে আছে কিনা ebook_file_abs() আলাদা করে দেখে।) */
function ebk_pdf_name_ok(string $fn): bool
{
    return $fn !== '' && mb_strlen($fn) <= 150 && $fn === basename($fn) && $fn[0] !== '.'
        && strpos($fn, '..') === false && !preg_match('/[\x00-\x1F\x7F\/\\\\]/', $fn)
        && (bool) preg_match('/\.pdf$/i', $fn) && mb_check_encoding($fn, 'UTF-8');
}

$db        = get_db();
$pageTitle = 'ডিজিটাল বই';
$ready     = ebook_ready($db);
$isSuper   = admin_is_super();
$canSend   = $isSuper || admin_can('orders', 'edit');
$canBooks  = $isSuper || admin_can('content:products', 'edit');
$back      = 'ebooks.php';

// 🔴 ফাইল post_max_size-এর চেয়ে বড় হলে PHP পুরো $_POST/$_FILES ফাঁকা করে দেয় —
//    তখন টোকেনও হারায়, তাই আগেই আলাদা করে বলা হয় (নাহলে "টোকেন মিলছে না" দেখাত)।
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    set_flash('error', 'ফাইলটা সার্ভারের সীমার (' . ini_get('post_max_size') . ') চেয়ে বড়। নিচের "📁 File Manager দিয়ে" পথটা ব্যবহার করুন।');
    redirect($back . '#ebk-books');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        set_flash('error', 'ফর্ম টোকেন মিলছে না — আবার চেষ্টা করুন।');
        redirect($back);
    }
    $action = (string) ($_POST['action'] ?? '');

    // ── ✉️ SMTP সেটআপ — শুধু মূল অ্যাডমিন ────────────────────────────────────
    if ($action === 'mail-save') {
        if (!$isSuper) { set_flash('error', 'ইমেইল সেটআপ শুধু মূল অ্যাডমিন বদলাতে পারেন।'); redirect($back . '#ebk-mail'); }
        $sec = (string) ($_POST['smtp_secure'] ?? 'ssl');
        if (!in_array($sec, ['ssl', 'tls', 'none'], true)) { $sec = 'ssl'; }
        update_setting('smtp_host', mb_substr(trim((string) ($_POST['smtp_host'] ?? '')), 0, 190));
        update_setting('smtp_port', (string) max(0, min(65535, (int) ($_POST['smtp_port'] ?? 0))));
        update_setting('smtp_secure', $sec);
        update_setting('smtp_user', mb_substr(trim((string) ($_POST['smtp_user'] ?? '')), 0, 190));
        $pass = (string) ($_POST['smtp_pass'] ?? '');
        if ($pass !== '') { update_setting('smtp_pass', $pass); }
        $from = trim((string) ($_POST['mail_from'] ?? ''));
        update_setting('mail_from', filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : '');
        update_setting('mail_from_name', mb_substr(trim((string) ($_POST['mail_from_name'] ?? '')), 0, 120));
        update_setting('smtp_noverify', !empty($_POST['smtp_noverify']) ? '1' : '0');
        set_flash('success', 'ইমেইল সেটআপ সংরক্ষণ হয়েছে। এখন নিচে "পরীক্ষার মেইল পাঠান" দিয়ে দেখে নিন।');
        redirect($back . '#ebk-mail');
    }
    if ($action === 'mail-test') {
        if (!$isSuper) { set_flash('error', 'শুধু মূল অ্যাডমিন।'); redirect($back . '#ebk-mail'); }
        $to = trim((string) ($_POST['test_to'] ?? ''));
        $site = get_setting('site_name') ?: 'EduCenter';
        $res = mailer_send($to, '✅ পরীক্ষার মেইল — ' . $site,
            '<p>এই মেইলটা পৌঁছেছে মানে ওয়েবসাইট থেকে ইমেইল পাঠানো ঠিকঠাক চলছে। 🎉</p>');
        set_flash($res['ok'] ? 'success' : 'error', $res['ok']
            ? '✅ পরীক্ষার মেইল পাঠানো হয়েছে — ' . $to . '-এর ইনবক্স (না পেলে Spam ফোল্ডার) দেখুন।'
            : '⚠️ মেইল যায়নি: ' . $res['error']);
        redirect($back . '#ebk-mail');
    }

    if (!$ready) {
        set_flash('error', 'আগে SQL মাইগ্রেশন চালাতে হবে (উপরের হলুদ ইঙ্গিত দেখুন)।');
        redirect($back);
    }

    // ── লেখা ও সীমা ────────────────────────────────────────────────────────
    if ($action === 'text-save') {
        if (!$canSend) { set_flash('error', 'অনুমতি নেই।'); redirect($back); }
        update_setting('ebook_mail_subject', mb_substr(trim((string) ($_POST['ebook_mail_subject'] ?? '')), 0, 200));
        update_setting('ebook_mail_text', mb_substr(trim((string) ($_POST['ebook_mail_text'] ?? '')), 0, 4000));
        update_setting('ebook_wa_text', mb_substr(trim((string) ($_POST['ebook_wa_text'] ?? '')), 0, 2000));
        update_setting('ebook_ask_text', mb_substr(trim((string) ($_POST['ebook_ask_text'] ?? '')), 0, 2000));
        update_setting('ebook_max_downloads', (string) max(1, min(100, (int) ($_POST['ebook_max_downloads'] ?? 5))));
        update_setting('ebook_link_days', (string) max(1, min(3650, (int) ($_POST['ebook_link_days'] ?? 30))));
        if ($isSuper) {
            update_setting('ebook_auto_confirm', !empty($_POST['ebook_auto_confirm']) ? '1' : '0');
        }
        set_flash('success', 'সংরক্ষণ হয়েছে। (আগে পাঠানো লিংকের সীমা বদলায় না — "নতুন লিংক" চাপলে নতুন সীমা বসে।)');
        redirect($back . '#ebk-text');
    }

    // ── 📚 বই (প্রোডাক্ট ↔ PDF) ─────────────────────────────────────────────
    if ($action === 'book-save') {
        if (!$canBooks) { set_flash('error', 'প্রোডাক্ট বদলানোর অনুমতি নেই।'); redirect($back . '#ebk-books'); }
        $pid = (int) ($_POST['product_id'] ?? 0);
        $st = $db->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $st->execute(['id' => $pid]);
        $prod = $st->fetch();
        if (!$prod) { set_flash('error', 'প্রোডাক্ট পাওয়া যায়নি।'); redirect($back . '#ebk-books'); }
        $isDig = !empty($_POST['is_digital']) ? 1 : 0;
        $file  = (string) ($prod['ebook_file'] ?? '');
        $msg   = [];
        $up    = $_FILES['pdf'] ?? null;
        if ($up && (int) ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int) $up['error'] !== UPLOAD_ERR_OK) {
                $ec = (int) $up['error'];
                set_flash('error', in_array($ec, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                    ? 'ফাইলটা সার্ভারের আপলোড-সীমার (' . ini_get('upload_max_filesize') . ') চেয়ে বড়। নিচের "📁 File Manager দিয়ে" পথে PDF বসান।'
                    : 'ফাইল আপলোড হয়নি (কোড ' . $ec . ') — আবার চেষ্টা করুন।');
                redirect($back . '#ebk-books');
            }
            if ((int) $up['size'] > EBOOK_MAX_BYTES) {
                set_flash('error', 'ফাইল খুব বড় — সর্বোচ্চ ৫০ MB।');
                redirect($back . '#ebk-books');
            }
            $head = (string) @file_get_contents((string) $up['tmp_name'], false, null, 0, 5);
            $mime = function_exists('finfo_open') ? (string) @finfo_file(finfo_open(FILEINFO_MIME_TYPE), (string) $up['tmp_name']) : 'application/pdf';
            if ($head !== '%PDF-' || !in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
                set_flash('error', 'এটা PDF ফাইল নয়।');
                redirect($back . '#ebk-books');
            }
            $dir  = ebook_upload_dir();
            $name = 'book-' . $pid . '-' . date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.pdf';
            if (!@move_uploaded_file((string) $up['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
                set_flash('error', 'ফাইল সংরক্ষণ করা যায়নি (uploads/ebooks ফোল্ডারের অনুমতি দেখুন)।');
                redirect($back . '#ebk-books');
            }
            $file = 'uploads/ebooks/' . $name;
            $msg[] = 'নতুন PDF বসানো হয়েছে';
        } elseif (($pick = (string) ($_POST['existing'] ?? '')) !== '') {
            // 📁 File Manager দিয়ে uploads/ebooks-এ রাখা PDF — নাম কড়া যাচাই, তারপর ভেতরে আছে কিনা ও সত্যিই PDF কিনা
            if (!ebk_pdf_name_ok($pick) || ebook_file_abs('uploads/ebooks/' . $pick) === ''
                || (string) @file_get_contents(ebook_file_abs('uploads/ebooks/' . $pick), false, null, 0, 5) !== '%PDF-') {
                set_flash('error', 'বেছে নেওয়া ফাইলটা পাওয়া যায়নি বা PDF নয়।');
                redirect($back . '#ebk-books');
            }
            $file = 'uploads/ebooks/' . $pick;
            $msg[] = 'PDF বসানো হয়েছে (' . $pick . ')';
        }
        // পুরনো ফাইল মোছা — শুধু যদি বদলেছে আর অন্য কোনো প্রোডাক্ট সেটা ব্যবহার না করে
        $prevFile = (string) ($prod['ebook_file'] ?? '');
        if ($prevFile !== '' && $prevFile !== $file && ($prevAbs = ebook_file_abs($prevFile)) !== '') {
            $ck = $db->prepare('SELECT COUNT(*) FROM products WHERE ebook_file = :f AND id <> :id');
            $ck->execute(['f' => $prevFile, 'id' => $pid]);
            if ((int) $ck->fetchColumn() === 0) { @unlink($prevAbs); }
        }
        if ($isDig && ebook_file_abs($file) === '') {
            $msg[] = '⚠️ PDF এখনো নেই — না দিলে বই পাঠানো যাবে না';
        }
        $db->prepare('UPDATE products SET is_digital = :d, ebook_file = :f WHERE id = :id')
           ->execute(['d' => $isDig, 'f' => $file !== '' ? $file : null, 'id' => $pid]);
        set_flash('success', '"' . $prod['title'] . '" সংরক্ষণ হয়েছে।' . ($msg ? ' ' . implode(' · ', $msg) : ''));
        redirect($back . '#ebk-books');
    }

    // ── 💬 পেন্ডিং অর্ডারে "টাকা দিয়েছেন?" জিজ্ঞাসা — wa.me-তে পাঠায়, কিছুই বদলায় না ──
    if ($action === 'wa-ask') {
        if (!$canSend) { set_flash('error', 'অনুমতি নেই।'); redirect($back); }
        $st = $db->prepare("SELECT * FROM registrations WHERE id = :id AND status = 'pending' LIMIT 1");
        $st->execute(['id' => (int) ($_POST['reg_id'] ?? 0)]);
        $reg = $st->fetch();
        if (!$reg || !ebook_product_for_reg($db, $reg)) { set_flash('error', 'অর্ডারটা আর পেন্ডিং নেই।'); redirect($back . '#ebk-list'); }
        $url = ebook_ask_url($db, $reg);
        if ($url === '') { set_flash('error', 'মোবাইল নম্বরটা WhatsApp-এর উপযোগী নয়।'); redirect($back . '#ebk-list'); }
        try { ebook_asked_mark((int) $reg['id']); } catch (Throwable $e) {}
        header('Location: ' . $url, true, 302);
        exit;
    }

    // ── 📤 পাঠানো ───────────────────────────────────────────────────────────
    if (in_array($action, ['send', 'wa', 'relink'], true)) {
        if (!$canSend) { set_flash('error', 'অনুমতি নেই।'); redirect($back); }
        $regId = (int) ($_POST['reg_id'] ?? 0);
        $st = $db->prepare('SELECT * FROM registrations WHERE id = :id LIMIT 1');
        $st->execute(['id' => $regId]);
        $reg = $st->fetch();
        $prod = $reg ? ebook_product_for_reg($db, $reg) : null;
        if (!$reg || !$prod) { set_flash('error', 'অর্ডারটা ডিজিটাল বইয়ের নয়।'); redirect($back . '#ebk-list'); }
        if (!ebook_status_ok($reg)) { set_flash('error', 'আগে অর্ডারটা কনফার্ম করুন — তারপর বই পাঠানো যাবে।'); redirect($back . '#ebk-list'); }

        if ($action === 'relink') {
            $d = ebook_ensure($db, $reg, $prod);
            if ($d && ebook_relink($db, (int) $d['id'])) {
                $res = ebook_deliver($db, $regId, true);
                set_flash('success', '🔄 নতুন লিংক তৈরি — পুরনোটা আর কাজ করবে না।'
                    . ($res['state'] === 'sent' ? ' ইমেইলেও পাঠানো হয়েছে।' : ' এখন WhatsApp-এ পাঠিয়ে দিন।'));
            } else {
                set_flash('error', 'নতুন লিংক তৈরি করা যায়নি।');
            }
            redirect($back . '#ebk-list');
        }
        if ($action === 'send') {
            $res = ebook_deliver($db, $regId, true);
            $txt = [
                'sent'     => '✅ ইমেইলে বই পাঠানো হয়েছে।',
                'no_email' => '⚠️ এই অর্ডারে ইমেইল নেই — WhatsApp বোতাম ব্যবহার করুন।',
                'no_file'  => '⚠️ এই বইয়ের PDF আপলোড করা নেই।',
            ][$res['state']] ?? ('⚠️ মেইল যায়নি: ' . $res['error']);
            set_flash($res['state'] === 'sent' ? 'success' : 'error', $txt);
            redirect($back . '#ebk-list');
        }
        // wa — চিহ্ন দিয়ে wa.me-তে পাঠানো (ফর্ম নতুন ট্যাবে খোলে)
        if (ebook_file_abs((string) ($prod['ebook_file'] ?? '')) === '') {
            set_flash('error', 'এই বইয়ের PDF আপলোড করা নেই।');
            redirect($back . '#ebk-list');
        }
        $d = ebook_ensure($db, $reg, $prod);
        $url = $d ? ebook_wa_url($reg, $prod, $d) : '';
        if ($url === '') { set_flash('error', 'মোবাইল নম্বরটা WhatsApp-এর উপযোগী নয়।'); redirect($back . '#ebk-list'); }
        try {
            $db->prepare('UPDATE ebook_deliveries SET wa_sent_at = NOW() WHERE id = :id')->execute(['id' => (int) $d['id']]);
        } catch (Throwable $e) {}
        header('Location: ' . $url, true, 302);
        exit;
    }
    redirect($back);
}

// ---------------- ডেটা ----------------
$cfg      = mailer_cfg();
$mailOk   = mailer_configured();
$books    = [];
$rows     = [];
$filter   = (string) ($_GET['f'] ?? 'all');
if (!in_array($filter, ['all', 'todo', 'noemail', 'err'], true)) { $filter = 'all'; }
$q        = trim((string) ($_GET['q'] ?? ''));
$pdfFiles = [];
$askedMap = ebook_asked_map();
if ($ready) {
    try {
        $pdfFiles = [];
        foreach ((array) @scandir(ebook_upload_dir()) as $fn) {
            if (is_string($fn) && ebk_pdf_name_ok($fn)) { $pdfFiles[] = $fn; }
        }
        sort($pdfFiles);
        $books = $db->query('SELECT id, title, price, is_active, is_digital, ebook_file FROM products ORDER BY is_digital DESC, sort_order, id')->fetchAll();
    } catch (Throwable $e) { $books = []; }
    try {
        $where = ["r.type = 'product'", 'p.is_digital = 1', "r.status <> 'cancelled'"];
        $params = [];
        if ($q !== '') {
            $where[] = "CONCAT_WS(' ', r.customer_name, r.phone, r.email, r.item_title, r.id) LIKE :q ESCAPE '!'";
            $params['q'] = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        $sql = 'SELECT r.id, r.customer_name, r.phone, r.email, r.item_title, r.status, r.created_at, r.order_group,
                       p.ebook_file,
                       d.id AS d_id, d.downloads, d.max_downloads, d.expires_at, d.email_sent_at, d.email_error, d.wa_sent_at, d.last_download_at
                FROM registrations r
                JOIN products p ON p.id = r.item_id
                LEFT JOIN ebook_deliveries d ON d.registration_id = r.id
                WHERE ' . implode(' AND ', $where) . ' ORDER BY r.id DESC LIMIT 300';
        $st = $db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();
    } catch (Throwable $e) { $rows = []; }
}
$counts = ['all' => count($rows), 'todo' => 0, 'noemail' => 0, 'err' => 0];
foreach ($rows as $r) {
    $conf = in_array($r['status'], EBOOK_OK_STATUSES, true);
    if ($conf && empty($r['email_sent_at']) && empty($r['wa_sent_at'])) { $counts['todo']++; }
    if (trim((string) $r['email']) === '') { $counts['noemail']++; }
    if (!empty($r['email_error'])) { $counts['err']++; }
}
$rows = array_values(array_filter($rows, static function ($r) use ($filter) {
    $conf = in_array($r['status'], EBOOK_OK_STATUSES, true);
    switch ($filter) {
        case 'todo':    return $conf && empty($r['email_sent_at']) && empty($r['wa_sent_at']);
        case 'noemail': return trim((string) $r['email']) === '';
        case 'err':     return !empty($r['email_error']);
    }
    return true;
}));
$def = ebook_text_defaults();
$statusLabels = ['pending' => 'পেন্ডিং', 'confirmed' => 'কনফার্ম', 'shipped' => 'পাঠানো', 'delivered' => 'ডেলিভার্ড', 'cancelled' => 'বাতিল'];

require __DIR__ . '/includes/layout-top.php';
?>
<style>
.ebk-card{background:#fff;border:1px solid rgb(var(--c-border));border-radius:16px;padding:16px;margin-bottom:18px}
.ebk-h{font-weight:800;font-size:17px;margin:0 0 4px;color:rgb(var(--c-text))}
.ebk-sub{font-size:13px;color:rgb(var(--c-text-muted));margin:0 0 12px;line-height:1.7}
.ebk-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px}
.ebk-in{width:100%;min-width:0;border:1px solid rgb(var(--c-border));border-radius:10px;padding:9px 11px;font-size:15px;background:#fff}
.ebk-lab{display:block;font-size:13px;font-weight:700;color:rgb(var(--c-text));margin-bottom:4px}
.ebk-btn{display:inline-flex;align-items:center;gap:6px;border-radius:10px;padding:8px 13px;font-weight:700;font-size:13.5px;border:1px solid transparent;cursor:pointer;text-decoration:none;line-height:1.4}
.ebk-b1{background:#16a34a;color:#fff}.ebk-b2{background:#fff;border-color:rgb(var(--c-border));color:rgb(var(--c-text))}
.ebk-wa{background:#25D366;color:#fff}.ebk-b3{background:#1d4ed8;color:#fff}
.ebk-row{border:1px solid rgb(var(--c-border));border-radius:14px;padding:12px;margin-bottom:10px;background:#fff}
.ebk-chip{display:inline-block;font-size:12px;font-weight:700;border-radius:999px;padding:2px 9px;margin:2px 4px 2px 0}
.ebk-ok{background:#dcfce7;color:#166534}.ebk-no{background:#fee2e2;color:#991b1b}.ebk-mid{background:#fef3c7;color:#92400e}.ebk-gray{background:#f3f4f6;color:#374151}
.ebk-acts{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
.ebk-acts form{margin:0}
.ebk-pills{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}
.ebk-pill{border:1px solid rgb(var(--c-border));border-radius:999px;padding:5px 12px;font-size:13px;font-weight:700;color:rgb(var(--c-text));text-decoration:none;background:#fff}
.ebk-pill.on{background:rgb(var(--c-primary));border-color:rgb(var(--c-primary));color:#fff}
.ebk-book{display:flex;flex-wrap:wrap;align-items:center;gap:10px;border-top:1px solid rgb(var(--c-border));padding:10px 0}
.ebk-book:first-of-type{border-top:0}
.ebk-book .t{flex:1 1 200px;min-width:0;font-weight:700;word-break:break-word}
.ebk-book input[type=file]{max-width:100%;font-size:13px}
.ebk-steps-a{margin:0;padding-left:20px;font-size:14px;line-height:1.85}
</style>

<div class="max-w-5xl">
    <h1 class="text-2xl font-black text-gray-800 mb-1">📚 ডিজিটাল বই</h1>
    <p class="text-sm text-gray-500 mb-5">অর্ডার কনফার্ম হলে (আপনি চাপলে, বা TrxID যাচাই হয়ে অটো) ক্রেতার ইমেইলে বইয়ের ডাউনলোড লিংক চলে যায়। WhatsApp-এ এক চাপে পাঠাতে পারেন।</p>

    <?php if (!$ready): ?>
        <div class="p-4 mb-5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
            ⚠️ আগে phpMyAdmin-এ <b>database/migrate-digital-books.sql</b> চালাতে হবে (সেটিংস → সিস্টেম চেক দেখুন)। ইমেইল সেটআপ এখনই করে রাখা যায়।
        </div>
    <?php endif; ?>
    <?php if (!$mailOk): ?>
        <div class="p-4 mb-5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
            ✉️ ইমেইল সেটআপ এখনো হয়নি — নিচের "ইমেইল সেটআপ" অংশে cPanel-এর ইমেইল অ্যাকাউন্টের তথ্য বসান। ততদিন WhatsApp বোতাম দিয়ে পাঠানো যাবে।
        </div>
    <?php endif; ?>

    <?php if ($ready): ?>
    <!-- 📤 তালিকা -->
    <div class="ebk-card" id="ebk-list">
        <p class="ebk-h">📤 কাকে কাকে বই গেছে</p>
        <p class="ebk-sub">শুধু "ডিজিটাল বই" প্রোডাক্টের অর্ডার। পেন্ডিং অর্ডারে বই যায় না — আগে কনফার্ম করুন (অর্ডার তালিকা থেকে), বা TrxID যাচাই হলে নিজেই কনফার্ম হয়।</p>
        <div class="ebk-pills">
            <?php foreach (['all' => 'সব', 'todo' => '📦 এখনো পাঠানো হয়নি', 'noemail' => '✉️ ইমেইল নেই', 'err' => '⚠️ মেইল যায়নি'] as $k => $lab): ?>
                <a class="ebk-pill<?= $filter === $k ? ' on' : '' ?>" href="ebooks.php?f=<?= $k ?><?= $q !== '' ? '&q=' . rawurlencode($q) : '' ?>#ebk-list"><?= e($lab) ?> (<?= (int) $counts[$k] ?>)</a>
            <?php endforeach; ?>
        </div>
        <form method="get" id="ebkFilterForm" class="flex gap-2 mb-3">
            <input type="hidden" name="f" value="<?= e($filter) ?>">
            <input type="search" name="q" value="<?= e($q) ?>" class="ebk-in" placeholder="নাম / মোবাইল / ইমেইল / বই / রেফারেন্স" data-autosearch="ebkFilterForm">
            <button class="ebk-btn ebk-b2" type="submit">🔍 খুঁজুন</button>
        </form>

        <?php if (!$rows): ?>
            <p class="text-sm text-gray-500 py-4 text-center">কিছু নেই।</p>
        <?php endif; ?>
        <?php foreach ($rows as $r):
            $conf = in_array($r['status'], EBOOK_OK_STATUSES, true);
            $exp  = !empty($r['expires_at']) && strtotime((string) $r['expires_at']) < time();
            $hasFile = ebook_file_abs((string) $r['ebook_file']) !== '';
        ?>
            <div class="ebk-row">
                <div class="flex flex-wrap justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-bold text-gray-800 break-words"><?= e($r['customer_name']) ?> <span class="text-xs text-gray-400">#<?= (int) $r['id'] ?></span></p>
                        <p class="text-sm text-gray-600 break-words">📚 <?= e($r['item_title']) ?></p>
                        <p class="text-sm text-gray-600 break-all">📱 <?= e($r['phone']) ?> · ✉️ <?= $r['email'] ? e($r['email']) : '<span class="text-red-600">ইমেইল নেই</span>' ?></p>
                    </div>
                    <div class="text-right text-xs text-gray-500"><?= e(date('d M Y', strtotime((string) $r['created_at']))) ?></div>
                </div>
                <div class="mt-1">
                    <span class="ebk-chip <?= $conf ? 'ebk-ok' : 'ebk-mid' ?>"><?= e($statusLabels[$r['status']] ?? $r['status']) ?></span>
                    <?php if (!empty($r['email_sent_at'])): ?><span class="ebk-chip ebk-ok">✉️ ইমেইল গেছে <?= e(date('d M, h:i A', strtotime((string) $r['email_sent_at']))) ?></span><?php endif; ?>
                    <?php if (!empty($r['email_error'])): ?><span class="ebk-chip ebk-no" title="<?= e($r['email_error']) ?>">⚠️ মেইল যায়নি: <?= e(mb_substr((string) $r['email_error'], 0, 60)) ?></span><?php endif; ?>
                    <?php if (!$conf && !empty($askedMap[(string) $r['id']])): ?><span class="ebk-chip ebk-gray">💬 টাকার কথা জিজ্ঞেস করা হয়েছিল <?= e(date('d M, h:i A', (int) $askedMap[(string) $r['id']])) ?></span><?php endif; ?>
                    <?php if (!empty($r['wa_sent_at'])): ?><span class="ebk-chip ebk-ok">💬 WhatsApp খোলা হয়েছিল <?= e(date('d M', strtotime((string) $r['wa_sent_at']))) ?></span><?php endif; ?>
                    <?php if (!empty($r['d_id'])): ?>
                        <span class="ebk-chip ebk-gray">📥 নামানো <?= (int) $r['downloads'] ?>/<?= (int) $r['max_downloads'] ?></span>
                        <?php if ($exp): ?><span class="ebk-chip ebk-no">⏳ মেয়াদ শেষ</span><?php elseif (!empty($r['expires_at'])): ?><span class="ebk-chip ebk-gray">⏳ <?= e(date('d M Y', strtotime((string) $r['expires_at']))) ?> পর্যন্ত</span><?php endif; ?>
                    <?php endif; ?>
                    <?php if (!$hasFile): ?><span class="ebk-chip ebk-no">PDF আপলোড নেই</span><?php endif; ?>
                </div>
                <div class="ebk-acts">
                    <?php if (!$conf): ?>
                        <?php if ($canSend && $r['status'] === 'pending' && normalize_bd_whatsapp((string) $r['phone']) !== ''): ?>
                        <form method="post" target="_blank"><?= csrf_field() ?><input type="hidden" name="action" value="wa-ask"><input type="hidden" name="reg_id" value="<?= (int) $r['id'] ?>">
                            <button class="ebk-btn ebk-wa" type="submit">💬 টাকা দিয়েছেন কিনা জিজ্ঞেস করুন</button></form>
                        <?php endif; ?>
                        <a class="ebk-btn ebk-b2" href="registrations.php?action=view&id=<?= (int) $r['id'] ?>">অর্ডার দেখুন / কনফার্ম করুন</a>
                    <?php elseif ($canSend && $hasFile): ?>
                        <?php if ($r['email']): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send"><input type="hidden" name="reg_id" value="<?= (int) $r['id'] ?>">
                            <button class="ebk-btn ebk-b1" type="submit"><?= !empty($r['email_sent_at']) ? '✉️ আবার ইমেইল' : '✉️ ইমেইলে পাঠান' ?></button></form>
                        <?php endif; ?>
                        <form method="post" target="_blank"><?= csrf_field() ?><input type="hidden" name="action" value="wa"><input type="hidden" name="reg_id" value="<?= (int) $r['id'] ?>">
                            <button class="ebk-btn ebk-wa" type="submit">💬 WhatsApp-এ পাঠান</button></form>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="relink"><input type="hidden" name="reg_id" value="<?= (int) $r['id'] ?>">
                            <button class="ebk-btn ebk-b2" type="submit" onclick="return confirmSubmit(this, 'নতুন লিংক বানালে পুরনো লিংক আর কাজ করবে না, আর ডাউনলোডের গণনা শূন্য থেকে শুরু হবে। চালিয়ে যাবেন?')">🔄 নতুন লিংক</button></form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- 📚 বই -->
    <div class="ebk-card" id="ebk-books">
        <p class="ebk-h">📚 কোন প্রোডাক্ট PDF বই</p>
        <p class="ebk-sub">"ডিজিটাল বই" চালু করে PDF দিন। প্রোডাক্টের নাম/দাম/ছবি আগের মতোই "প্রোডাক্ট" পাতা থেকে বদলাবেন। PDF সর্বোচ্চ ৫০ MB (সার্ভারের সীমা এখন <?= e((string) ini_get('upload_max_filesize')) ?>)। PDF সরাসরি লিংকে খোলা যায় না — শুধু ক্রেতার লিংক দিয়ে।</p>
        <details class="text-sm mb-3"<?= $pdfFiles ? " open" : "" ?> style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;padding:8px 12px">
            <summary class="font-semibold cursor-pointer">📁 বড় PDF (সীমার বেশি)? File Manager দিয়ে বসান</summary>
            <ol class="mt-2 space-y-1" style="padding-inline-start:18px;list-style:decimal">
                <li>cPanel → <b>File Manager</b> → <b>public_html/uploads/ebooks</b> ফোল্ডার খুলুন।</li>
                <li>উপরে <b>Upload</b> চেপে PDF তুলুন (যেকোনো নাম চলে, শেষে <code>.pdf</code> থাকতে হবে)।</li>
                <li>এই পাতা রিফ্রেশ করুন → বইয়ের সারিতে "📁 File Manager-এ রাখা PDF" থেকে নামটা বেছে <b>সংরক্ষণ</b> চাপুন।</li>
            </ol>
            <p class="mt-2 text-gray-600">ফোল্ডারটা বাইরে থেকে খোলা যায় না, তাই ফাইল সুরক্ষিত থাকে।</p>
            <?php if ($pdfFiles): ?>
                <p class="mt-2 font-semibold" style="color:#15803d">✅ ফোল্ডারে পাওয়া PDF (<?= count($pdfFiles) ?>টি): <?= e(implode(' · ', $pdfFiles)) ?></p>
            <?php else: ?>
                <p class="mt-2 font-semibold" style="color:#b45309">⚠️ uploads/ebooks ফোল্ডারে এখনো কোনো PDF পাওয়া যায়নি।</p>
            <?php endif; ?>
        </details>
        <?php if (!$books): ?><p class="text-sm text-gray-500">কোনো প্রোডাক্ট নেই — আগে "প্রোডাক্ট" পাতায় যোগ করুন।</p><?php endif; ?>
        <?php foreach ($books as $b): $has = ebook_file_abs((string) $b['ebook_file']) !== ''; ?>
            <form method="post" enctype="multipart/form-data" class="ebk-book">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="book-save">
                <input type="hidden" name="product_id" value="<?= (int) $b['id'] ?>">
                <span class="t"><?= e($b['title']) ?> <span class="text-xs text-gray-400 font-normal"><?= e((string) $b['price']) ?><?= !$b['is_active'] ? ' · লুকানো' : '' ?></span>
                    <?php if ($b['is_digital']): ?><span class="ebk-chip <?= $has ? 'ebk-ok' : 'ebk-no' ?>"><?= $has ? '📄 PDF আছে' : 'PDF নেই' ?></span><?php endif; ?></span>
                <label class="text-sm font-semibold flex items-center gap-1"><input type="checkbox" name="is_digital" value="1" <?= $b['is_digital'] ? 'checked' : '' ?> <?= $canBooks ? '' : 'disabled' ?>> ডিজিটাল বই</label>
                <?php if ($canBooks): ?>
                    <input type="file" name="pdf" accept="application/pdf,.pdf" style="max-width:100%">
                    <?php if ($pdfFiles): ?>
                        <select name="existing" class="ebk-in" style="max-width:100%;width:auto">
                            <option value="">📁 অথবা File Manager-এ রাখা PDF বেছে নিন</option>
                            <?php foreach ($pdfFiles as $pf): ?><option value="<?= e($pf) ?>" <?= $b['ebook_file'] === 'uploads/ebooks/' . $pf ? 'selected' : '' ?>><?= e($pf) ?></option><?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <button class="ebk-btn ebk-b3" type="submit">সংরক্ষণ</button>
                <?php endif; ?>
            </form>
        <?php endforeach; ?>
    </div>

    <!-- ✍️ লেখা -->
    <div class="ebk-card" id="ebk-text">
        <p class="ebk-h">✍️ ইমেইল ও WhatsApp-এর লেখা</p>
        <p class="ebk-sub">চিহ্নগুলো নিজে থেকে বসে: <b>{name}</b> নাম · <b>{book}</b> বইয়ের নাম · <b>{link}</b> ডাউনলোড লিংক · <b>{days}</b> কত দিন চলবে · <b>{count}</b> কতবার নামানো যাবে · <b>{site}</b> সাইটের নাম।</p>
        <form method="post" class="space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="text-save">
            <div><label class="ebk-lab">ইমেইলের বিষয়</label><input class="ebk-in" name="ebook_mail_subject" value="<?= e(get_setting('ebook_mail_subject') ?: $def['subject']) ?>"></div>
            <div><label class="ebk-lab">ইমেইলের লেখা</label><textarea class="ebk-in" name="ebook_mail_text" rows="7"><?= e(get_setting('ebook_mail_text') ?: $def['mail']) ?></textarea></div>
            <div><label class="ebk-lab">WhatsApp-এর লেখা</label><textarea class="ebk-in" name="ebook_wa_text" rows="4"><?= e(get_setting('ebook_wa_text') ?: $def['wa']) ?></textarea></div>
            <div><label class="ebk-lab">পেন্ডিং অর্ডারে "টাকা দিয়েছেন?" — WhatsApp-এর লেখা</label><textarea class="ebk-in" name="ebook_ask_text" rows="5"><?= e(get_setting('ebook_ask_text') ?: ebook_ask_default()) ?></textarea>
                <p class="text-xs text-gray-500 mt-1">চিহ্ন: <b>{name}</b> · <b>{book}</b> · <b>{ref}</b> রেফারেন্স · <b>{price}</b> মোট টাকা · <b>{link}</b> পেমেন্ট জানানোর পাতা · <b>{site}</b></p></div>
            <div class="ebk-grid">
                <div><label class="ebk-lab">একটা লিংকে কতবার নামানো যাবে</label><input class="ebk-in" type="number" min="1" max="100" name="ebook_max_downloads" value="<?= ebook_max_downloads() ?>"></div>
                <div><label class="ebk-lab">লিংক কত দিন চলবে</label><input class="ebk-in" type="number" min="1" max="3650" name="ebook_link_days" value="<?= ebook_link_days() ?>"></div>
            </div>
            <?php if ($isSuper): ?>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="ebook_auto_confirm" value="1" <?= ebook_auto_confirm_on() ? 'checked' : '' ?> style="margin-top:4px">
                    <span><b>TrxID যাচাই হলে নিজে থেকেই কনফার্ম ও বই পাঠান</b> — যাচাই হওয়া টাকা পুরো অর্ডারের দামের সমান বা বেশি হলে তবেই (কম হলে আপনি দেখে কনফার্ম করবেন)।</span></label>
            <?php endif; ?>
            <button class="ebk-btn ebk-b3" type="submit">সংরক্ষণ</button>
        </form>
    </div>
    <?php endif; ?>

    <!-- ✉️ SMTP -->
    <div class="ebk-card" id="ebk-mail">
        <p class="ebk-h">✉️ ইমেইল সেটআপ <?= $mailOk ? '<span class="ebk-chip ebk-ok">✓ বসানো আছে</span>' : '<span class="ebk-chip ebk-mid">বসানো হয়নি</span>' ?></p>
        <ol class="ebk-steps-a mb-3 text-gray-700">
            <li>cPanel → <b>Email Accounts</b> → <b>Create</b> — যেমন <code>books@আপনার-ডোমেইন</code>, একটা শক্ত পাসওয়ার্ড দিন।</li>
            <li>ঐ অ্যাকাউন্টের পাশে <b>Connect Devices</b> চাপুন — "Outgoing Server" (SMTP) ও পোর্ট দেখাবে (সাধারণত <code>mail.আপনার-ডোমেইন</code>, পোর্ট 465, SSL)।</li>
            <li>নিচে সেগুলো বসিয়ে সংরক্ষণ করুন, তারপর নিজের Gmail-এ একটা পরীক্ষার মেইল পাঠিয়ে দেখুন (না পেলে Spam ফোল্ডার)।</li>
        </ol>
        <?php if ($isSuper): ?>
        <form method="post" class="space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mail-save">
            <div class="ebk-grid">
                <div><label class="ebk-lab">SMTP সার্ভার (Outgoing Server)</label><input class="ebk-in" name="smtp_host" value="<?= e($cfg['host']) ?>" placeholder="mail.example.com" autocomplete="off"></div>
                <div><label class="ebk-lab">পোর্ট</label><input class="ebk-in" type="number" name="smtp_port" value="<?= (int) $cfg['port'] ?>"></div>
                <div><label class="ebk-lab">নিরাপত্তা</label>
                    <select class="ebk-in" name="smtp_secure">
                        <?php foreach (['ssl' => 'SSL (পোর্ট 465)', 'tls' => 'TLS / STARTTLS (পোর্ট 587)', 'none' => 'কিছু না (পোর্ট 25)'] as $k => $lab): ?>
                            <option value="<?= $k ?>" <?= $cfg['secure'] === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div><label class="ebk-lab">ইউজারনেম (পুরো ইমেইল ঠিকানা)</label><input class="ebk-in" name="smtp_user" value="<?= e($cfg['user']) ?>" autocomplete="off"></div>
                <div><label class="ebk-lab">পাসওয়ার্ড</label><input class="ebk-in" type="password" name="smtp_pass" value="" autocomplete="new-password" placeholder="<?= $cfg['pass'] !== '' ? '•••••• (বদলাতে চাইলে লিখুন)' : 'ইমেইল অ্যাকাউন্টের পাসওয়ার্ড' ?>"></div>
                <div><label class="ebk-lab">প্রেরকের ঠিকানা (খালি = ইউজারনেম)</label><input class="ebk-in" type="email" name="mail_from" value="<?= e((string) get_setting('mail_from')) ?>"></div>
                <div><label class="ebk-lab">প্রেরকের নাম</label><input class="ebk-in" name="mail_from_name" value="<?= e((string) get_setting('mail_from_name')) ?>" placeholder="<?= e($cfg['name']) ?>"></div>
            </div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="smtp_noverify" value="1" <?= $cfg['noverify'] ? 'checked' : '' ?> style="margin-top:4px">
                <span>সার্টিফিকেট যাচাই বন্ধ — শুধু তখনই টিক দিন যখন পরীক্ষার মেইলে "সংযোগ হয়নি / সার্টিফিকেট" এরর আসে (কিছু শেয়ার্ড হোস্টে সার্ভারের নাম মেলে না)।</span></label>
            <button class="ebk-btn ebk-b3" type="submit">সংরক্ষণ</button>
        </form>
        <form method="post" class="flex flex-wrap gap-2 mt-4 pt-4" style="border-top:1px solid rgb(var(--c-border));">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mail-test">
            <input class="ebk-in" style="flex:1 1 220px" type="email" name="test_to" required placeholder="আপনার নিজের ইমেইল">
            <button class="ebk-btn ebk-b1" type="submit">📨 পরীক্ষার মেইল পাঠান</button>
        </form>
        <?php else: ?>
            <p class="text-sm text-gray-500">ইমেইল সেটআপ শুধু মূল অ্যাডমিন বদলাতে পারেন।</p>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
