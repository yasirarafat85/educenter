<?php
/* ════════════════════════════════════════════════════════════════════════════
 * 📣 ফেসবুক ইনবক্স থেকে ভর্তি বাড়ানো (META-GROWTH-PLAN.md — খ: আইডিয়া ৫–৮, ২০২৬-১২-০৩)
 *
 *  ৮  মেসেজে নম্বর → রেজিস্ট্রেশন/টাকা/পার্সেল চেনা  — 🔴 শুধু অ্যাডমিন দেখেন, AI-তে কখনো যায় না
 *  ৫  মেসেঞ্জারের মানুষকে "আগ্রহ তালিকা"-য় তোলা     — বিদ্যমান course_interests টেবিল
 *  ৬  "২৪ ঘণ্টা শেষ হচ্ছে" তালিকা                     — 🔴 কোনো মেসেজ নিজে থেকে যায় না
 *  ৭  বয়সের বোতাম (Quick Reply)                       — কোর্স পাতার হুবহু বয়সের নিয়ম
 *
 * includes/meta.php নিজেই এই ফাইল require করে। 🔴 টাকা/খাতা/আয় কিছুই লেখে না (শুধু পড়ে দেখায়)।
 * ════════════════════════════════════════════════════════════════════════════ */

/** কয়টা নম্বর পর্যন্ত মেলানো হবে (একটা থ্রেডে) */
const MGR_MAX_PHONES = 5;
/** "২৪ ঘণ্টা শেষ হচ্ছে" — শেষ মেসেজের কত ঘণ্টা পর থেকে তালিকায় আসবে */
const MGR_EXPIRE_FROM_HOURS = 18;
/** মেসেঞ্জারে একসাথে সর্বোচ্চ ১৩টা quick reply */
const MGR_MAX_AGE_BUTTONS = 13;
/** বয়সের উত্তরে সর্বোচ্চ কয়টা কোর্স */
const MGR_MAX_AGE_COURSES = 6;
/** মেসেজের লেখায় এই চিহ্ন থাকলে নিচে বয়সের বোতাম বসে (চিহ্নটা নিজে যায় না) */
const MGR_AGE_TOKENS = ['{বয়সের বোতাম}', '{age_buttons}'];

/* ───────────────────────── ৮) নম্বর চেনা — বিশুদ্ধ ───────────────────────── */

/**
 * লেখাগুলো থেকে বাংলাদেশি মোবাইল নম্বর (01XXXXXXXXX রূপে, ডুপ্লিকেট ছাড়া, প্রথম দেখা আগে)।
 * বাংলা অঙ্ক · +880/880 · মাঝে স্পেস/ড্যাশ — সবই চলে।
 */
function mgr_extract_phones(array $texts): array
{
    $out = [];
    foreach ($texts as $t) {
        $s = strtr((string) $t, bn_digit_map());
        if (!preg_match_all('/(?<![0-9])(?:\+?880[\s-]?|0)?1[3-9](?:[\s-]?[0-9]){8}(?![0-9])/', $s, $m)) { continue; }
        foreach ($m[0] as $raw) {
            $d = preg_replace('/[^0-9]/', '', $raw);
            $last = substr($d, -10);
            if (strlen($last) !== 10 || !preg_match('/^1[3-9][0-9]{8}$/', $last)) { continue; }
            $out['0' . $last] = true;
            if (count($out) >= MGR_MAX_PHONES) { break 2; }
        }
    }
    return array_keys($out);
}

/** একটা কথোপকথনের অভিভাবকের মেসেজ থেকে নম্বর (পুরনো থেকে নতুন — শেষ ১৫০টা) */
function mgr_contact_phones(PDO $db, int $contactId): array
{
    try {
        $st = $db->prepare("SELECT text FROM meta_messages WHERE contact_id = :c AND direction = 'in' ORDER BY sent_at DESC, id DESC LIMIT 150");
        $st->execute(['c' => $contactId]);
        return mgr_extract_phones(array_reverse($st->fetchAll(PDO::FETCH_COLUMN)));
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * নম্বরগুলোর রেজিস্ট্রেশন (মা/নিজের ফোন বা বাবার মোবাইল, শেষ ১০ অঙ্কে মেলানো) + শেষ পার্সেল।
 * 🔴 শুধু অ্যাডমিনের চোখের জন্য — এই ফাংশনের ফল কখনো AI-এর প্রম্পটে বা কোনো উত্তরে বসাবেন না।
 */
function mgr_phone_orders(PDO $db, array $phones): array
{
    $keys = [];
    foreach ($phones as $p) { $k = phone_last10($p); if (strlen($k) === 10) { $keys[$k] = true; } }
    $keys = array_slice(array_keys($keys), 0, MGR_MAX_PHONES);
    if (!$keys) { return []; }
    // 🔴 প্রতিটা প্লেসহোল্ডার একবারই (HY093) — ফোন ও বাবার মোবাইলের জন্য আলাদা নাম
    $pA = []; $pB = []; $params = [];
    foreach ($keys as $i => $k) { $pA[] = ":a$i"; $pB[] = ":b$i"; $params["a$i"] = $k; $params["b$i"] = $k; }
    try {
        $st = $db->prepare("SELECT id, type, item_title, batch, customer_name, phone, father_mobile, status, due_amount, created_at
                            FROM registrations
                            WHERE RIGHT(REGEXP_REPLACE(phone, '[^0-9]', ''), 10) IN (" . implode(',', $pA) . ")
                               OR RIGHT(REGEXP_REPLACE(COALESCE(father_mobile, ''), '[^0-9]', ''), 10) IN (" . implode(',', $pB) . ")
                            ORDER BY created_at DESC, id DESC LIMIT 20");
        $st->execute($params);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    if (!$rows) { return []; }
    $ids = array_map('intval', array_column($rows, 'id'));
    $parcel = [];
    try {
        $st = $db->query('SELECT registration_id, period_label, send_status, tracking_url, courier_consignment_id, sent_at
                          FROM courier_batches WHERE registration_id IN (' . implode(',', $ids) . ') ORDER BY id DESC');
        foreach ($st->fetchAll() as $b) {
            $rid = (int) $b['registration_id'];
            if (!isset($parcel[$rid])) { $parcel[$rid] = $b; }
        }
    } catch (Throwable $e) {}
    foreach ($rows as &$r) { $r['_parcel'] = $parcel[(int) $r['id']] ?? null; }
    unset($r);
    return $rows;
}

/* ───────────────────────── ৫) আগ্রহ তালিকা ───────────────────────── */

/** উৎস চেনার দুটো ঘর আছে কিনা (migrate-interest-source.sql) */
function mgr_interest_ready(?PDO $db = null): bool
{
    static $ok = null;
    if ($ok !== null) { return $ok; }
    $db = $db ?: get_db();
    return $ok = db_has_column($db, 'course_interests', 'source') && db_has_column($db, 'course_interests', 'meta_contact_id');
}

/** এই কথোপকথনের মানুষ আগে থেকে আগ্রহ তালিকায় আছেন কিনা (কন্টাক্ট বা নম্বর দিয়ে) */
function mgr_contact_interests(PDO $db, int $contactId, array $phones): array
{
    $where = []; $params = [];
    if (mgr_interest_ready($db)) { $where[] = 'meta_contact_id = :cid'; $params['cid'] = $contactId; }
    foreach (array_slice($phones, 0, MGR_MAX_PHONES) as $i => $p) { $where[] = "contact_phone = :p$i"; $params["p$i"] = bd_phone_canonical($p); }
    if (!$where) { return []; }
    try {
        $st = $db->prepare('SELECT id, item_title, batch_name, contact_phone, status, created_at FROM course_interests WHERE '
                           . implode(' OR ', $where) . ' ORDER BY created_at DESC LIMIT 10');
        $st->execute($params);
        return $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * মেসেঞ্জার থেকে আগ্রহ তালিকায় তোলা। ফেরত: ['ok', 'dup', 'error']
 * 🔴 ব্যাচ সবসময় DB থেকে যাচাই · ফোন বাধ্যতামূলক ও প্রমিত রূপে · একই নম্বর একই ব্যাচে দুইবার নয়।
 */
function mgr_add_interest(PDO $db, array $contact, int $batchId, string $phone, string $child, string $remarks, string $owner = 'mother'): array
{
    $phone = bd_phone_canonical($phone);
    if (!is_valid_bd_phone($phone)) { return ['ok' => false, 'dup' => false, 'error' => 'সঠিক মোবাইল নম্বর লিখুন (01 দিয়ে শুরু, ১১ অঙ্ক)।']; }
    $st = $db->prepare('SELECT cb.id, cb.batch_name, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id WHERE cb.id = :id AND cb.is_active = 1');
    $st->execute(['id' => $batchId]);
    $b = $st->fetch();
    if (!$b) { return ['ok' => false, 'dup' => false, 'error' => 'কোর্সটা পাওয়া যায়নি (সক্রিয় কোর্স বেছে নিন)।']; }
    $st = $db->prepare('SELECT COUNT(*) FROM course_interests WHERE contact_phone = :p AND batch_id = :b');
    $st->execute(['p' => $phone, 'b' => $batchId]);
    if ((int) $st->fetchColumn() > 0) { return ['ok' => false, 'dup' => true, 'error' => 'এই নম্বর এই কোর্সের আগ্রহ তালিকায় আগেই আছে।']; }

    $row = [
        'batch_id' => $batchId, 'item_title' => (string) $b['title'], 'batch_name' => (string) $b['batch_name'],
        'contact_phone' => $phone, 'phone_owner' => $owner === 'father' ? 'father' : 'mother',
        'child_name' => mb_substr(trim($child), 0, 150) ?: null,
        'facebook_name' => mb_substr(trim((string) ($contact['name'] ?? '')), 0, 150) ?: null,
        'remarks' => mb_substr(trim($remarks), 0, 500) ?: null,
    ];
    if (mgr_interest_ready($db)) { $row['source'] = 'messenger'; $row['meta_contact_id'] = (int) $contact['id']; }
    $cols = array_keys($row);
    $db->prepare('INSERT INTO course_interests (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')')->execute($row);
    return ['ok' => true, 'dup' => false, 'error' => ''];
}

/* ───────────────────────── ৬) ২৪ ঘণ্টা শেষ হচ্ছে ───────────────────────── */

/**
 * যাঁদের উত্তরের সময় শেষ হয়ে আসছে: শেষ মেসেজ ১৮–২৪ ঘণ্টা আগে, তারপর পেইজ উত্তর দিয়েছে (শেষ মেসেজটা আমাদের),
 * আর মেসেজে থাকা কোনো নম্বর কোনো রেজিস্ট্রেশনে মেলে না। প্রতিটায় 'hours_left', 'priced' (সম্ভবত দাম জেনেছেন)।
 * 🔴 শুধু তালিকা — কোনো মেসেজ নিজে থেকে পাঠানো হয় না।
 */
function mgr_expiring_contacts(PDO $db, int $limit = 30, ?int $now = null): array
{
    if (!meta_ready($db)) { return []; }
    $now = $now ?? time();
    $from = date('Y-m-d H:i:s', $now - META_REPLY_WINDOW_HOURS * 3600);
    $to = date('Y-m-d H:i:s', $now - MGR_EXPIRE_FROM_HOURS * 3600);
    try {
        $st = $db->prepare('SELECT * FROM meta_contacts WHERE last_in_at > :f AND last_in_at <= :t AND last_at > last_in_at ORDER BY last_in_at ASC LIMIT 100');
        $st->execute(['f' => $from, 't' => $to]);
        $cands = $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($cands as $c) {
        $phones = mgr_contact_phones($db, (int) $c['id']);
        if ($phones && mgr_phone_orders($db, $phones)) { continue; } // আগেই ভর্তি/অর্ডার করেছেন
        $priced = false;
        try {
            $st = $db->prepare("SELECT text FROM meta_messages WHERE contact_id = :c AND direction = 'out' ORDER BY id DESC LIMIT 20");
            $st->execute(['c' => (int) $c['id']]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $t) {
                if (preg_match('~course-register|course-[0-9]+|৳|টাকা|\bTk\b|দাম~ui', (string) $t)) { $priced = true; break; }
            }
        } catch (Throwable $e) {}
        $left = META_REPLY_WINDOW_HOURS * 3600 - ($now - (int) strtotime((string) $c['last_in_at']));
        $c['hours_left'] = max(0, $left) / 3600;
        $c['priced'] = $priced;
        $out[] = $c;
        if (count($out) >= $limit) { break; }
    }
    return $out;
}

/** "৩ ঘণ্টা ২০ মিনিট" জাতীয় বাকি সময় (English অঙ্ক) */
function mgr_left_label(float $hours): string
{
    $m = (int) round($hours * 60);
    $h = intdiv($m, 60); $m %= 60;
    return ($h ? $h . ' ঘণ্টা ' : '') . $m . ' মিনিট';
}

/* ───────────────────────── ৭) বয়সের বোতাম ───────────────────────── */

/** সুইচ — শুধু '1' = চালু (ডিফল্ট বন্ধ) */
function mgr_age_picker_on(): bool
{
    return get_setting('meta_age_picker_on') === '1';
}

/** বোতামের সাথের প্রশ্ন */
function mgr_age_question(): string
{
    return trim((string) get_setting('meta_age_picker_text')) ?: 'আপনার সন্তানের বয়স কত? নিচের বোতামে চাপুন 👇';
}

/** সক্রিয় কোর্স-ব্যাচ (কোর্সের নামসহ) — বয়সের হিসাবের জন্য, রিকোয়েস্টে একবার */
function mgr_active_batches(PDO $db): array
{
    static $rows = null;
    if ($rows !== null) { return $rows; }
    try {
        $rows = $db->query('SELECT cb.*, c.title, c.sort_order AS c_sort FROM course_batches cb JOIN courses c ON c.id = cb.course_id
                            WHERE cb.is_active = 1 ORDER BY c.sort_order ASC, c.id ASC, cb.sort_order ASC, cb.id ASC')->fetchAll();
    } catch (Throwable $e) {
        $rows = [];
    }
    return $rows;
}

/** কোন কোন বয়সের বোতাম হবে — কোর্স পাতার চিপের হুবহু নিয়ম (course_age_chip_years), সর্বোচ্চ ১৩টা */
function mgr_age_buttons(PDO $db): array
{
    return array_slice(course_age_chip_years(mgr_active_batches($db)), 0, MGR_MAX_AGE_BUTTONS);
}

/** লেখায় বয়সের-বোতামের চিহ্ন আছে কিনা; চিহ্নটা ছেঁটে বাকি লেখা ফেরায় */
function mgr_age_token_strip(string $text, ?bool &$found = null): string
{
    $found = false;
    foreach (MGR_AGE_TOKENS as $t) {
        if (str_contains($text, $t)) { $found = true; $text = str_replace($t, '', $text); }
    }
    return $found ? trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text) : $text;
}

/** মেসেঞ্জারের quick_replies অ্যারে (খালি = বোতাম বসানো যাবে না) */
function mgr_quick_replies(PDO $db): array
{
    $out = [];
    foreach (mgr_age_buttons($db) as $a) {
        $out[] = ['content_type' => 'text', 'title' => $a . ' বছর', 'payload' => 'AGE_' . $a];
    }
    return $out;
}

/** quick reply-র payload থেকে বয়স (AGE_4 → 4), না মিললে null */
function mgr_age_from_payload(string $payload): ?int
{
    return preg_match('/^AGE_([0-9]{1,2})$/', $payload, $m) && (int) $m[1] <= 17 ? (int) $m[1] : null;
}

/**
 * বয়স → উত্তর।
 * 🔴 কোন কোর্স কোন বয়সের — কোর্স পাতার হুবহু নিয়ম (course_age_years), খোলা কিনা course_reg_open()।
 * সাজানো (মেসেঞ্জারে ছোট রাখতে): ঐ বয়স লেখা ভর্তি-চলা কোর্স → না থাকলে ঐ বয়সের বন্ধ কোর্সের আগ্রহ-লিংক
 * → না থাকলে বয়স-না-লেখা (সব বয়সের) ভর্তি-চলা কোর্স → নাহলে সব কোর্সের পাতা।
 * 🔴 ব্যাচের নাম দেখানো হয় না (পাবলিক নিয়ম), এক কোর্সের একাধিক ব্যাচ একবারই।
 */
function mgr_age_reply_text(PDO $db, int $age): string
{
    $site = rtrim(SITE_URL, '/');
    $open = []; $closed = []; $general = [];
    foreach (mgr_active_batches($db) as $r) {
        $ys = course_age_years($r);
        if ($ys !== null && !in_array($age, $ys, true)) { continue; }
        $title = trim((string) $r['title']);
        $isOpen = course_reg_open($r);
        if ($ys === null) {
            if ($isOpen && !isset($general[$title])) { $general[$title] = '• ' . $title . "\n  " . item_share_url($r, 'course'); }
        } elseif ($isOpen) {
            if (!isset($open[$title])) { $open[$title] = '• ' . $title . "\n  " . item_share_url($r, 'course'); }
        } elseif (!isset($closed[$title])) {
            $closed[$title] = '• ' . $title . "\n  " . $site . '/course-interest?course_id=' . (int) $r['id'];
        }
    }
    $tail = "\n\nসব কোর্স: " . $site . "/courses\nকিছু জানতে চাইলে এখানেই লিখুন 🙂";
    if ($open) {
        return $age . " বছরের শিশুর জন্য এখন ভর্তি চলছে 👇\n\n" . implode("\n", array_slice($open, 0, MGR_MAX_AGE_COURSES)) . $tail;
    }
    if ($closed) {
        return $age . " বছরের শিশুর কোর্সে এই মুহূর্তে ভর্তি চলছে না। আগ্রহ জানিয়ে রাখলে নতুন ব্যাচ খুললে আমরা জানাবো 👇\n\n"
            . implode("\n", array_slice($closed, 0, MGR_MAX_AGE_COURSES)) . $tail;
    }
    if ($general) {
        return "এই কোর্সগুলোতে এখন ভর্তি চলছে 👇\n\n" . implode("\n", array_slice($general, 0, MGR_MAX_AGE_COURSES)) . $tail;
    }
    return $age . " বছরের শিশুর জন্য এখন কোনো কোর্স নেই।" . $tail;
}

/**
 * ওয়েবহুকে আসা বয়সের-বোতামের ট্যাপের উত্তর। $items = meta_ingest()-এর 'fresh'।
 * ফেরত: নতুন fresh — উত্তর দেওয়া ট্যাপগুলো বাদ, সুইচ বন্ধ/ব্যর্থ হলে সাধারণ মেসেজ হিসেবে ফেরে (নিয়ম/AI দেখবে)।
 */
function mgr_age_respond(PDO $db, array $items): array
{
    $rest = []; $sent = 0;
    foreach ($items as $it) {
        if (($it['type'] ?? '') !== 'quick') { $rest[] = $it; continue; }
        $age = mgr_age_from_payload((string) ($it['payload'] ?? ''));
        $done = false;
        if ($age !== null && mgr_age_picker_on() && meta_configured() && $sent < 5) {
            try {
                $st = $db->prepare('SELECT * FROM meta_contacts WHERE psid = :p');
                $st->execute(['p' => (string) $it['psid']]);
                $contact = $st->fetch();
                if ($contact) {
                    $r = meta_send_message($db, $contact, mgr_age_reply_text($db, $age), '🤖 বয়সের বোতাম', 'auto');
                    if (function_exists('mkb_log') && db_has_table($db, 'meta_auto_log')) {
                        mkb_log($db, null, 'age', (string) $contact['psid'], $r['ok'], $r['error']);
                    }
                    $done = $r['ok'];
                    if ($done) { $sent++; }
                }
            } catch (Throwable $e) {
                error_log('meta age: ' . $e->getMessage());
            }
        }
        if (!$done) { $rest[] = ['type' => 'message', 'psid' => $it['psid'] ?? '', 'text' => (string) ($it['text'] ?? '')]; }
    }
    return $rest;
}
