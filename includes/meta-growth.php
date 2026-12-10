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
            if ($isOpen && !isset($general[$title])) { $general[$title] = '• ' . $title . "\n  " . ref_url(item_share_url($r, 'course'), 'msg-age'); }
        } elseif ($isOpen) {
            if (!isset($open[$title])) { $open[$title] = '• ' . $title . "\n  " . ref_url(item_share_url($r, 'course'), 'msg-age'); }
        } elseif (!isset($closed[$title])) {
            $closed[$title] = '• ' . $title . "\n  " . ref_url($site . '/course-interest?course_id=' . (int) $r['id'], 'msg-age');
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

/* ───────────────────────── ১১/১২) কোন লিংক থেকে কত ভর্তি ───────────────────────── */

/**
 * চিহ্ন ধরে: কতবার লিংক খোলা হলো · কতজন রেজিস্ট্রেশন করলেন · তার কতজন কনফার্ম।
 * ফেরত: [['ref','label','visits','regs','confirmed'], ...] — রেজিস্ট্রেশন বেশি আগে।
 */
function mgr_ref_report(PDO $db, int $days = 30): array
{
    if (!ref_ready($db)) { return []; }
    $since = date('Y-m-d H:i:s', time() - $days * 86400);
    $out = [];
    try {
        $st = $db->prepare('SELECT ref, COUNT(*) n FROM ref_visits WHERE created_at >= :s GROUP BY ref');
        $st->execute(['s' => $since]);
        foreach ($st->fetchAll() as $r) { $out[$r['ref']] = ['ref' => $r['ref'], 'visits' => (int) $r['n'], 'regs' => 0, 'confirmed' => 0]; }
        $st = $db->prepare("SELECT ref_source, COUNT(*) n, SUM(CASE WHEN status IN ('confirmed','shipped','delivered') THEN 1 ELSE 0 END) c
                            FROM registrations WHERE ref_source IS NOT NULL AND ref_source <> '' AND created_at >= :s GROUP BY ref_source");
        $st->execute(['s' => $since]);
        foreach ($st->fetchAll() as $r) {
            $k = (string) $r['ref_source'];
            $out[$k] = ($out[$k] ?? ['ref' => $k, 'visits' => 0]) + ['regs' => 0, 'confirmed' => 0];
            $out[$k]['regs'] = (int) $r['n'];
            $out[$k]['confirmed'] = (int) $r['c'];
        }
    } catch (Throwable $e) {
        return [];
    }
    foreach ($out as &$o) { $o['label'] = ref_label($db, (string) $o['ref']); }
    unset($o);
    usort($out, fn($a, $b) => [$b['regs'], $b['visits']] <=> [$a['regs'], $a['visits']]);
    return array_slice($out, 0, 50);
}

/* ───────────────────────── ১০) AI দিয়ে ফেসবুক পোস্টের খসড়া ───────────────────────── */

/** পোস্টের খসড়া লেখা যাবে কিনা — [bool, কারণ] */
function mgr_post_possible(PDO $db): array
{
    if (!function_exists('mai_has_key')) { return [false, 'AI-র অংশ লোড হয়নি।']; }
    if (!db_has_table($db, 'meta_ai_log')) { return [false, 'AI-র খরচের হিসাব রাখার টেবিল নেই — database/migrate-meta-ai.sql চালান।']; }
    if (!mai_any_key('post')) { return [false, 'AI-র চাবি (API key) বসানো হয়নি — "🤖 AI" ট্যাবে Claude বা 🆓 FreeAI-এর চাবি বসান।']; }
    if (!function_exists('curl_init')) { return [false, 'সার্ভারে curl নেই।']; }
    if (!ai_free_on('post') && mai_cap_reached($db)) { return [false, 'এই মাসের AI খরচের সীমা শেষ।']; }
    return [true, ''];
}

/**
 * AI-কে যা যায় — 🔴 শুধু সাইটে আগেই দেখা যায় এমন পাবলিক তথ্য: কোর্সের নাম/বিবরণ/ফিচার/দাম/বয়স/শেষ সময়/লিংক
 * আর ২-৩টা রিভিউর লেখা (রিভিউদাতার নাম নয়)। কোনো রেজিস্ট্রেশন/ফোন/টাকার হিসাব নয়।
 */
function mgr_post_input(PDO $db, array $b): string
{
    $L = [];
    $L[] = 'কোর্সের নাম: ' . trim((string) $b['title']);
    $open = course_reg_open($b);
    $L[] = 'অবস্থা: ' . ($open ? 'ভর্তি চলছে' : 'এখন ভর্তি বন্ধ — আগ্রহ জানিয়ে রাখার ফর্ম আছে');
    if ($open && ($ts = course_deadline_ts($b['registration_deadline'] ?? null))) { $L[] = 'ভর্তির শেষ সময়: ' . course_deadline_display($ts); }
    if (!course_hide_terms($b, 'course')) {
        foreach (['price' => 'দাম', 'old_price' => 'আগের দাম', 'duration' => 'মেয়াদ', 'payment_schedule' => 'টাকা দেওয়ার নিয়ম'] as $k => $lb) {
            if (trim((string) ($b[$k] ?? '')) !== '') { $L[] = $lb . ': ' . trim((string) $b[$k]); }
        }
    }
    if (($yrs = course_age_years($b)) !== null) { $L[] = 'শিশুর বয়স: ' . min($yrs) . '–' . max($yrs) . ' বছর'; }
    if (trim((string) ($b['instructor'] ?? '')) !== '') { $L[] = 'শিক্ষক: ' . trim((string) $b['instructor']); }
    $desc = trim(strip_tags((string) ($b['description'] ?? '')));
    if ($desc !== '') { $L[] = "বিবরণ:\n" . mb_substr($desc, 0, 1500); }
    try {
        $st = $db->prepare('SELECT feature_text FROM course_features WHERE batch_id = :b ORDER BY sort_order, id LIMIT 12');
        $st->execute(['b' => (int) $b['id']]);
        $f = $st->fetchAll(PDO::FETCH_COLUMN);
        if ($f) { $L[] = "যা যা থাকছে:\n- " . implode("\n- ", $f); }
    } catch (Throwable $e) {}
    try {
        $st = $db->prepare("SELECT comment FROM reviews WHERE is_active = 1 AND comment IS NOT NULL AND comment <> ''
                            AND (course_id = :c OR course_label LIKE :t ESCAPE '!') ORDER BY rating DESC, sort_order, id DESC LIMIT 3");
        $st->execute(['c' => (int) ($b['course_id'] ?? 0), 't' => '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim((string) $b['title'])) . '%']);
        $rv = $st->fetchAll(PDO::FETCH_COLUMN);
        if (!$rv) {
            $rv = $db->query("SELECT comment FROM reviews WHERE is_active = 1 AND comment IS NOT NULL AND comment <> '' ORDER BY rating DESC, sort_order, id DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
        }
        if ($rv) { $L[] = "অভিভাবকদের মতামত (নাম ছাড়া):\n- " . implode("\n- ", array_map(fn($x) => mb_substr(trim(strip_tags((string) $x)), 0, 300), $rv)); }
    } catch (Throwable $e) {}
    $link = $open ? ref_url(item_share_url($b, 'course'), 'fbpost')
                  : ref_url(rtrim(SITE_URL, '/') . '/course-interest?course_id=' . (int) $b['id'], 'fbpost');
    $L[] = 'লিংক (পোস্টে হুবহু এটাই দিন): ' . $link;
    return implode("\n", $L);
}

/** খসড়ার নির্দেশনা */
function mgr_post_system(): string
{
    $site = trim((string) get_setting('site_name')) ?: 'আমাদের প্রতিষ্ঠান';
    return "তুমি \"$site\" নামের বাংলা শিশু-শিক্ষা প্রতিষ্ঠানের ফেসবুক পেইজের জন্য পোস্ট লেখো। পাঠক মূলত মায়েরা।\n"
        . "নিয়ম:\n"
        . "1. শুধু দেওয়া তথ্য ব্যবহার করবে — কোনো দাম, তারিখ, ছাড়, ফল বা প্রতিশ্রুতি বানাবে না। তথ্য না থাকলে সেটা বাদ দাও।\n"
        . "2. সহজ, উষ্ণ বাংলা; সংখ্যা English অঙ্কে; অল্প কিছু মানানসই ইমোজি; শেষে লিংকটা হুবহু।\n"
        . "3. ঠিক ৩টা আলাদা ধাঁচের খসড়া: (ক) ছোট — ৩-৫ লাইন; (খ) বিস্তারিত — সুবিধাগুলো তালিকায়; (গ) একটা প্রশ্ন দিয়ে শুরু (মায়ের চিন্তা ছুঁয়ে)।\n"
        . "4. প্রতিটা খসড়ার আগে আলাদা লাইনে লিখবে: ===১=== / ===২=== / ===৩=== — আর কিছু (ভূমিকা/ব্যাখ্যা) লিখবে না।\n"
        . "5. হ্যাশট্যাগ সর্বোচ্চ ৩টা, শেষে।";
}

/** AI-র লেখা → ৩টা খসড়া (চিহ্ন না মিললে পুরো লেখাটা একটাই খসড়া) */
function mgr_post_split(string $text): array
{
    $parts = preg_split('/^\s*===\s*[১২৩123]\s*===\s*$/mu', $text);
    $out = [];
    foreach ((array) $parts as $p) { $p = trim($p); if ($p !== '') { $out[] = mb_substr($p, 0, 3000); } }
    return array_slice($out ?: [trim($text)], 0, 3);
}

/** খসড়া লেখা। ফেরত: ['ok', 'drafts', 'error', 'cost'] — 🔴 কিছুই ফেসবুকে পোস্ট হয় না, অ্যাডমিন কপি করেন */
function mgr_post_drafts(PDO $db, int $batchId): array
{
    [$can, $why] = mgr_post_possible($db);
    if (!$can) { return ['ok' => false, 'drafts' => [], 'error' => $why, 'cost' => 0.0]; }
    $st = $db->prepare('SELECT cb.*, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id WHERE cb.id = :id AND cb.is_active = 1');
    $st->execute(['id' => $batchId]);
    $b = $st->fetch();
    if (!$b) { return ['ok' => false, 'drafts' => [], 'error' => 'কোর্সটা পাওয়া যায়নি (সক্রিয় কোর্স বেছে নিন)।', 'cost' => 0.0]; }
    $r = mai_simple_call($db, mai_cfg()['model'], mgr_post_system(), "এই কোর্সের জন্য ৩টা পোস্টের খসড়া লেখো:\n\n" . mgr_post_input($db, $b),
                         2000, 'post', 'batch:' . $batchId, 'post', 'post');
    if (!$r['ok']) { return ['ok' => false, 'drafts' => [], 'error' => $r['error'], 'cost' => (float) $r['cost']]; }
    return ['ok' => true, 'drafts' => mgr_post_split($r['text']), 'error' => '', 'cost' => (float) $r['cost']];
}

/* ───────────────────────── ১৪) সাপ্তাহিক সারসংক্ষেপ ───────────────────────── */

/**
 * এক সময়-জানালার সংখ্যাগুলো [$since, $until)। 🔴 নিছক পড়া — কিছুই লেখে না, নতুন কিছু জমা হয় না।
 * প্রতিটা অংশ নিজের try-তে: টেবিল না থাকলে ঐ সংখ্যা null (পাতায় "—"), বাকিটা চলে।
 */
function mgr_week_window(PDO $db, string $since, string $until): array
{
    $w = ['msgs_in' => null, 'people' => null, 'comments' => null, 'rule_auto' => null,
          'ai_sent' => null, 'ai_cost' => null, 'regs' => null, 'confirmed' => null, 'from_fb' => null];
    $one = function (string $sql, array $p) use ($db) {
        $st = $db->prepare($sql);
        $st->execute($p);
        return $st->fetch(PDO::FETCH_NUM);
    };
    try {
        $r = $one("SELECT COUNT(*), COUNT(DISTINCT contact_id) FROM meta_messages WHERE direction = 'in' AND sent_at >= :s AND sent_at < :u", ['s' => $since, 'u' => $until]);
        $w['msgs_in'] = (int) $r[0]; $w['people'] = (int) $r[1];
        $r = $one('SELECT COUNT(*) FROM meta_comments WHERE is_page = 0 AND commented_at >= :s AND commented_at < :u', ['s' => $since, 'u' => $until]);
        $w['comments'] = (int) $r[0];
    } catch (Throwable $e) {}
    try {
        $r = $one('SELECT COUNT(*) FROM meta_auto_log WHERE ok = 1 AND rule_id IS NOT NULL AND sent_at >= :s AND sent_at < :u', ['s' => $since, 'u' => $until]);
        $w['rule_auto'] = (int) $r[0];
    } catch (Throwable $e) {}
    try {
        $r = $one("SELECT (SELECT COUNT(*) FROM meta_messages WHERE source = 'ai' AND sent_at >= :s1 AND sent_at < :u1)
                        + (SELECT COUNT(*) FROM meta_comments WHERE source = 'ai' AND commented_at >= :s2 AND commented_at < :u2)",
                  ['s1' => $since, 'u1' => $until, 's2' => $since, 'u2' => $until]);
        $w['ai_sent'] = (int) $r[0];
        $r = $one('SELECT COALESCE(SUM(cost_usd), 0) FROM meta_ai_log WHERE created_at >= :s AND created_at < :u', ['s' => $since, 'u' => $until]);
        $w['ai_cost'] = (float) $r[0];
    } catch (Throwable $e) {}
    try {
        $r = $one("SELECT COUNT(*), SUM(CASE WHEN status IN ('confirmed','shipped','delivered') THEN 1 ELSE 0 END)
                   FROM registrations WHERE type = 'course' AND created_at >= :s AND created_at < :u", ['s' => $since, 'u' => $until]);
        $w['regs'] = (int) $r[0]; $w['confirmed'] = (int) $r[1];
    } catch (Throwable $e) {}
    if (function_exists('ref_ready') && ref_ready($db)) {
        try {
            // ফেসবুক থেকে আসা চিহ্ন: মেসেঞ্জার · কমেন্ট · পোস্ট · AI · বয়সের বোতাম
            $r = $one("SELECT COUNT(*) FROM registrations WHERE type = 'course' AND created_at >= :s AND created_at < :u
                       AND (ref_source IN ('msg','cmt','ai','msg-age','fbpost') OR ref_source LIKE 'fb-%')", ['s' => $since, 'u' => $until]);
            $w['from_fb'] = (int) $r[0];
        } catch (Throwable $e) {}
    }
    return $w;
}

/** এই সপ্তাহ বনাম আগের সপ্তাহ + এখন কী বাকি + AI যা পারেনি (শীর্ষ ৫) + কোন লিংক থেকে ভর্তি */
function mgr_week_summary(PDO $db, int $days = 7): array
{
    $days = $days === 30 ? 30 : 7;
    $now = time();
    $cur = mgr_week_window($db, date('Y-m-d H:i:s', $now - $days * 86400), date('Y-m-d H:i:s', $now + 60));
    $prev = mgr_week_window($db, date('Y-m-d H:i:s', $now - 2 * $days * 86400), date('Y-m-d H:i:s', $now - $days * 86400));
    $open = meta_open_counts($db);
    $unknown = [];
    if (function_exists('mai_report') && function_exists('mai_ready') && mai_ready($db)) {
        $unknown = array_slice(mai_report($db, $days)['unknown'] ?? [], 0, 5);
    }
    $refs = array_slice(array_values(array_filter(mgr_ref_report($db, $days), fn($r) => $r['regs'] > 0)), 0, 5);
    return ['days' => $days, 'cur' => $cur, 'prev' => $prev, 'open' => $open, 'unknown' => $unknown, 'refs' => $refs,
            'from' => date('d M', $now - $days * 86400), 'to' => date('d M', $now)];
}

/** সারসংক্ষেপের লেখা (কপি/WhatsApp-এ শেয়ারের জন্য) — 🔴 কারও নাম/ফোন নেই, শুধু সংখ্যা ও AI-র না-জানা প্রশ্ন */
function mgr_week_text(array $s, string $site): string
{
    $c = $s['cur'];
    $n = fn($v) => $v === null ? '—' : (string) $v;
    $L = [];
    $L[] = '📅 ' . $site . ' — সারসংক্ষেপ (' . $s['from'] . ' – ' . $s['to'] . ')';
    $L[] = '💬 মেসেজ: ' . $n($c['msgs_in']) . ' (' . $n($c['people']) . ' জন) · 🗨️ কমেন্ট: ' . $n($c['comments']);
    $L[] = '⚡ নিয়মে উত্তর: ' . $n($c['rule_auto']) . ' · 🤖 AI-র উত্তর: ' . $n($c['ai_sent']);
    $L[] = '⏳ এখন উত্তরের অপেক্ষায়: ' . (int) $s['open']['contacts'] . ' জন মেসেজে, ' . (int) $s['open']['comments'] . 'টি কমেন্ট';
    $L[] = '🎓 নতুন রেজিস্ট্রেশন: ' . $n($c['regs']) . ' (কনফার্ম ' . $n($c['confirmed']) . ')'
         . ($c['from_fb'] !== null ? ' · ফেসবুক থেকে ' . $c['from_fb'] : '');
    if ($c['ai_cost'] !== null) { $L[] = '💵 AI খরচ: $' . number_format($c['ai_cost'], 2); }
    if ($s['unknown']) {
        $L[] = '❓ AI যা জানত না:';
        foreach ($s['unknown'] as $i => $u) { $L[] = ($i + 1) . '. ' . meta_snippet((string) $u['q'], 90) . ' (' . (int) $u['n'] . ' বার)'; }
    }
    return implode("\n", $L);
}
