<?php
/* ────────────────────────────────────────────────────────────────────────────
 * 📣 WhatsApp-এ খবর পাঠানো — ইঞ্জিন (২০২৬-১২-০৭, ইউজারের চাওয়া)
 *
 * ডাটাবেসের সবাইকে (রেজিস্ট্রেশন · পুরাতন শিক্ষার্থী · আগ্রহ তালিকা) একই মোবাইল নম্বর ধরে
 * **একজন** মানুষ হিসেবে জোড়া লাগায়, তাঁর কোর্স/ব্যাচ/শিশুর বয়স দেখায়, আর অ্যাডমিনের লেখা
 * বার্তা তাঁর নাম-কোর্স বসিয়ে WhatsApp-এ খোলে।
 *
 * 🔴🔴 কিছুই নিজে থেকে পাঠানো হয় না — প্রতিটা মেসেজ অ্যাডমিন নিজে "Send" চাপেন।
 * 🔴 টাকা/খাতা/আয়/অর্ডার কিছুই ছোঁয় না — শুধু পড়ে, আর "কাকে কবে পাঠানো হলো" লেখে।
 * 🔴 বার্তার ছাঁচ settings-এ (wa_bc_campaigns, JSON) — মাইগ্রেশন লাগে না; শুধু ✓ চিহ্নের
 *    জন্য `wa_campaign_sends` টেবিল (migrate-wa-broadcast.sql), না থাকলেও পাঠানো চলে।
 * ──────────────────────────────────────────────────────────────────────────── */

const BC_SETTING_KEY   = 'wa_bc_campaigns';
const BC_MAX_CAMPAIGNS = 50;
const BC_MAX_MSG       = 1500;
const BC_DAILY_WARN    = 40;
const BC_PER_PAGE      = 40;
const BC_REF           = 'wa-bc';

/** বার্তায় বসানোর চিহ্ন → ব্যাখ্যা (বাটনের লেবেল) */
function bc_placeholders(): array
{
    return [
        '{নাম}'        => 'ফেসবুক নাম, না থাকলে শিশুর নাম',
        '{শিশুর নাম}'  => 'শিশুর নাম',
        '{কোর্স}'      => 'সর্বশেষ কোর্স/আগ্রহের কোর্স',
        '{লিংক}'       => 'এই খবরের লিংক',
    ];
}

/** টেবিল আছে কিনা (✓ চিহ্ন / "পরের জন") */
function bc_log_ready(PDO $db): bool
{
    return db_has_table($db, 'wa_campaign_sends');
}

/* ── খবর (ছাঁচ) — settings JSON ─────────────────────────────────────────── */

function bc_campaigns(): array
{
    $list = json_decode((string) get_setting(BC_SETTING_KEY), true);
    if (!is_array($list)) { return []; }
    $out = [];
    foreach ($list as $c) {
        if (!is_array($c) || !preg_match('/^[a-f0-9]{8}$/', (string) ($c['id'] ?? ''))) { continue; }
        $out[$c['id']] = [
            'id'      => (string) $c['id'],
            'name'    => (string) ($c['name'] ?? ''),
            'msg'     => (string) ($c['msg'] ?? ''),
            'link'    => (string) ($c['link'] ?? ''),
            'created' => (string) ($c['created'] ?? ''),
        ];
    }
    return $out;
}

function bc_campaigns_save(array $list): void
{
    $list = array_slice(array_values($list), -BC_MAX_CAMPAIGNS);
    update_setting(BC_SETTING_KEY, json_encode($list, JSON_UNESCAPED_UNICODE));
}

/** লিংক যাচাই — শুধু http(s), নিজের সাইটের লিংক হলে ?ref=wa-bc জোড়া */
function bc_clean_link(string $url): string
{
    $url = trim($url);
    if ($url === '' || !preg_match('~^https?://[^\s<>"]+$~i', $url)) { return ''; }
    return mb_substr($url, 0, 500);
}

function bc_link_with_ref(string $url): string
{
    if ($url === '') { return ''; }
    $site = (string) parse_url(SITE_URL, PHP_URL_HOST);
    $host = (string) parse_url($url, PHP_URL_HOST);
    if ($site !== '' && strcasecmp($site, $host) === 0 && !preg_match('/[?&]ref=/', $url)) {
        return ref_url($url, BC_REF);
    }
    return $url;
}

/* ── জন্ম তারিখ → বয়স ───────────────────────────────────────────────────── */

/** বিভিন্ন রূপের জন্ম তারিখ (Y-m-d, d/m/Y, d-m-Y, d.m.Y) → 'Y-m-d' বা '' (বিশুদ্ধ) */
function bc_dob_parse(?string $raw): string
{
    $s = trim(strtr((string) $raw, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']));
    if ($s === '' || $s === '0000-00-00') { return ''; }
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('~^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$~', $s, $m)) {
        [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } else {
        return '';
    }
    if (!checkdate($mo, $d, $y)) { return ''; }
    $ymd = sprintf('%04d-%02d-%02d', $y, $mo, $d);
    return $ymd > date('Y-m-d') ? '' : $ymd;
}

/** বয়স বছরে (দশমিক), না জানা থাকলে null (বিশুদ্ধ, $today টেস্টের জন্য) */
function bc_age_years(string $ymd, ?string $today = null): ?float
{
    if ($ymd === '') { return null; }
    try {
        $diff = (new DateTimeImmutable($ymd))->diff(new DateTimeImmutable($today ?? 'today'));
    } catch (Exception $e) { return null; }
    if ($diff->invert) { return null; }
    return $diff->y + $diff->m / 12;
}

/* ── মানুষের তালিকা (তিন উৎস, ফোন ধরে জোড়া) ───────────────────────────── */

/**
 * @return array phone10 => [phone10, phone, wa, child, fb, dob, age, regs[], legacy[], interests[], src[], last_at, latest_course]
 * 🔴 নম্বর মেলানো শেষ ১০ অঙ্কে (phone_last10) — অ্যাকাউন্ট/লুকআপের হুবহু নিয়ম।
 * 🔴 বাতিল অর্ডার বাদ। WhatsApp-এ অচল নম্বর (normalize_bd_whatsapp খালি) বাদ, গোনা হয় `$skipped`-এ।
 */
function bc_people(PDO $db, int &$skipped = 0): array
{
    $people = [];
    $touch = function (string $raw) use (&$people, &$skipped): ?string {
        $k = phone_last10($raw);
        if (strlen($k) !== 10 || normalize_bd_whatsapp('0' . $k) === '') {
            if (trim($raw) !== '') { $skipped++; }
            return null;
        }
        if (!isset($people[$k])) {
            $people[$k] = ['phone10' => $k, 'phone' => '0' . $k, 'wa' => normalize_bd_whatsapp('0' . $k),
                'child' => '', 'fb' => '', 'dob' => '', 'regs' => [], 'legacy' => [], 'interests' => [],
                'src' => [], 'last_at' => '', 'latest_course' => ''];
        }
        return $k;
    };
    $later = function (array &$p, string $at, string $title) {
        if ($at !== '' && $at >= $p['last_at']) {
            $p['last_at'] = $at;
            if ($title !== '') { $p['latest_course'] = $title; }
        } elseif ($p['latest_course'] === '' && $title !== '') {
            $p['latest_course'] = $title;
        }
    };

    try {
        $rows = $db->query("SELECT id, type, item_title, batch, customer_name, phone, facebook_id, date_of_birth, status, due_amount, created_at
                            FROM registrations WHERE status <> 'cancelled' ORDER BY created_at ASC LIMIT 50000")->fetchAll();
    } catch (Throwable $e) {
        $rows = $db->query("SELECT id, type, item_title, batch, customer_name, phone, '' AS facebook_id, NULL AS date_of_birth, status, 0 AS due_amount, created_at
                            FROM registrations WHERE status <> 'cancelled' ORDER BY created_at ASC LIMIT 50000")->fetchAll();
    }
    foreach ($rows as $r) {
        if (($k = $touch((string) $r['phone'])) === null) { continue; }
        $p = &$people[$k];
        $p['src']['reg'] = true;
        $p['regs'][] = ['id' => (int) $r['id'], 'type' => (string) $r['type'], 'title' => (string) $r['item_title'],
            'batch' => (string) ($r['batch'] ?? ''), 'status' => (string) $r['status'], 'due' => (float) ($r['due_amount'] ?? 0)];
        if (trim((string) $r['customer_name']) !== '') { $p['child'] = trim((string) $r['customer_name']); }
        if (trim((string) ($r['facebook_id'] ?? '')) !== '') { $p['fb'] = trim((string) $r['facebook_id']); }
        $dob = bc_dob_parse((string) ($r['date_of_birth'] ?? ''));
        if ($dob !== '') { $p['dob'] = $dob; }
        $later($p, (string) $r['created_at'], (string) $r['item_title']);
        unset($p);
    }

    if (db_has_table($db, 'legacy_students')) {
        try {
            foreach ($db->query('SELECT customer_name, phone, course_title, batch, date_of_birth, facebook_id, imported_at FROM legacy_students LIMIT 50000') as $r) {
                if (($k = $touch((string) $r['phone'])) === null) { continue; }
                $p = &$people[$k];
                $p['src']['legacy'] = true;
                $p['legacy'][] = ['title' => (string) $r['course_title'], 'batch' => (string) $r['batch']];
                if ($p['child'] === '' && trim((string) $r['customer_name']) !== '') { $p['child'] = trim((string) $r['customer_name']); }
                if ($p['fb'] === '' && trim((string) $r['facebook_id']) !== '') { $p['fb'] = trim((string) $r['facebook_id']); }
                if ($p['dob'] === '') { $p['dob'] = bc_dob_parse((string) $r['date_of_birth']); }
                if ($p['latest_course'] === '' && trim((string) $r['course_title']) !== '') { $p['latest_course'] = trim((string) $r['course_title']); }
                unset($p);
            }
        } catch (Throwable $e) {}
    }

    if (db_has_table($db, 'course_interests')) {
        try {
            $sel = 'SELECT contact_phone, child_name, facebook_name, item_title, batch_name, created_at'
                 . (db_has_column($db, 'course_interests', 'child_dob') ? ', child_dob' : ', NULL AS child_dob');
            foreach ($db->query($sel . ' FROM course_interests ORDER BY created_at ASC LIMIT 50000') as $r) {
                if (($k = $touch((string) $r['contact_phone'])) === null) { continue; }
                $p = &$people[$k];
                $p['src']['interest'] = true;
                $p['interests'][] = ['title' => (string) $r['item_title'], 'batch' => (string) $r['batch_name'], 'at' => substr((string) $r['created_at'], 0, 10)];
                if ($p['child'] === '' && trim((string) $r['child_name']) !== '') { $p['child'] = trim((string) $r['child_name']); }
                if ($p['fb'] === '' && trim((string) $r['facebook_name']) !== '') { $p['fb'] = trim((string) $r['facebook_name']); }
                $dob = bc_dob_parse((string) ($r['child_dob'] ?? ''));
                if ($p['dob'] === '' && $dob !== '') { $p['dob'] = $dob; }
                $later($p, (string) $r['created_at'], (string) $r['item_title']);
                unset($p);
            }
        } catch (Throwable $e) {}
    }

    foreach ($people as &$p) {
        $p['age'] = bc_age_years($p['dob']);
    }
    unset($p);
    return $people;
}

/** কোর্স ফিল্টারের অপশন: আইটেমের নাম → ব্যাচের তালিকা (রেজিস্ট্রেশন ও পুরাতন তালিকা থেকে) */
function bc_course_options(array $people): array
{
    $opts = [];
    foreach ($people as $p) {
        foreach ($p['regs'] as $r) {
            if ($r['title'] === '') { continue; }
            $opts[$r['title']][$r['batch']] = true;
        }
        foreach ($p['legacy'] as $r) {
            if ($r['title'] === '') { continue; }
            $opts[$r['title']][$r['batch']] = true;
        }
    }
    ksort($opts);
    foreach ($opts as &$b) { $b = array_values(array_filter(array_keys($b), fn($x) => $x !== '')); sort($b); }
    unset($b);
    return $opts;
}

/** এই মানুষ এই কোর্স (ও চাইলে ব্যাচ) করেছেন কিনা — রেজিস্ট্রেশন বা পুরাতন তালিকায় (বিশুদ্ধ) */
function bc_has_course(array $p, string $title, string $batch = ''): bool
{
    foreach (array_merge($p['regs'], $p['legacy']) as $r) {
        if ($r['title'] === $title && ($batch === '' || $r['batch'] === $batch)) { return true; }
    }
    return false;
}

/**
 * ফিল্টার (বিশুদ্ধ): src (all|reg|legacy|interest), has, hasb, not, amin, amax, q, show (all|pending|done)
 * $sent = phone10 => status (sent|skipped), শুধু show-এর জন্য।
 */
function bc_filter(array $people, array $f, array $sent = []): array
{
    $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
    $qd = preg_replace('/\D/', '', strtr($q, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']));
    $amin = ($f['amin'] ?? '') !== '' ? (float) $f['amin'] : null;
    $amax = ($f['amax'] ?? '') !== '' ? (float) $f['amax'] : null;
    $out = [];
    foreach ($people as $k => $p) {
        $src = (string) ($f['src'] ?? '');
        if ($src !== '' && $src !== 'all' && empty($p['src'][$src])) { continue; }
        if (($f['has'] ?? '') !== '' && !bc_has_course($p, (string) $f['has'], (string) ($f['hasb'] ?? ''))) { continue; }
        if (($f['not'] ?? '') !== '' && bc_has_course($p, (string) $f['not'])) { continue; }
        if ($amin !== null || $amax !== null) {
            if ($p['age'] === null) { continue; }
            if ($amin !== null && $p['age'] < $amin) { continue; }
            // "পর্যন্ত 6" = ৬ বছরের পুরো বছরটা (৬ বছর ১১ মাসও) ধরে
            if ($amax !== null && $p['age'] >= $amax + 1) { continue; }
        }
        $show = (string) ($f['show'] ?? 'all');
        if ($show === 'pending' && isset($sent[$k])) { continue; }
        if ($show === 'done' && !isset($sent[$k])) { continue; }
        if ($q !== '') {
            $hay = mb_strtolower($p['child'] . ' ' . $p['fb'] . ' ' . implode(' ', array_column($p['regs'], 'title'))
                . ' ' . implode(' ', array_column($p['legacy'], 'title')) . ' ' . implode(' ', array_column($p['interests'], 'title')));
            $hit = mb_strpos($hay, $q) !== false || (strlen($qd) >= 3 && strpos($p['phone'], $qd) !== false);
            if (!$hit) { continue; }
        }
        $out[$k] = $p;
    }
    // ক্রম: সবচেয়ে সাম্প্রতিক যোগাযোগ আগে
    uasort($out, fn($a, $b) => strcmp($b['last_at'], $a['last_at']));
    return $out;
}

/** বয়স লেখা — "5 বছর 3 মাস" (English অঙ্ক) */
function bc_age_label(array $p): string
{
    return $p['dob'] !== '' ? interest_age_label($p['dob']) : '';
}

/** একজনের জন্য বার্তা — সার্ভারেই বানানো হয় (POST-এর লেখায় কখনো ভরসা নয়) */
function bc_message(array $camp, array $p): string
{
    $child = $p['child'];
    $vars = [
        '{নাম}'       => $p['fb'] !== '' ? $p['fb'] : $child,
        '{শিশুর নাম}' => $child,
        '{কোর্স}'     => $p['latest_course'],
        '{লিংক}'      => bc_link_with_ref((string) $camp['link']),
    ];
    $msg = strtr((string) $camp['msg'], $vars);
    $msg = preg_replace('/[ \t]{2,}/u', ' ', $msg) ?? $msg;
    return trim($msg);
}

function bc_wa_url(array $camp, array $p): string
{
    return 'https://wa.me/' . $p['wa'] . '?text=' . rawurlencode(bc_message($camp, $p));
}

/* ── পাঠানোর হিসাব (wa_campaign_sends) ─────────────────────────────────── */

/** phone10 => ['status','sent_at','sent_by'] এই খবরের */
function bc_sent_map(PDO $db, string $campId): array
{
    if (!bc_log_ready($db)) { return []; }
    try {
        $st = $db->prepare('SELECT phone10, status, sent_at, sent_by FROM wa_campaign_sends WHERE campaign_key = :c');
        $st->execute(['c' => $campId]);
        $out = [];
        foreach ($st->fetchAll() as $r) { $out[$r['phone10']] = $r; }
        return $out;
    } catch (Throwable $e) { return []; }
}

function bc_mark(PDO $db, string $campId, string $phone10, string $status): void
{
    if (!bc_log_ready($db)) { return; }
    $by = mb_substr((string) ($_SESSION['admin_username'] ?? ''), 0, 60);
    $at = date('Y-m-d H:i:s');
    try {
        $db->prepare('INSERT INTO wa_campaign_sends (campaign_key, phone10, status, sent_by, sent_at) VALUES (:c, :p, :s, :b, :t)')
           ->execute(['c' => $campId, 'p' => $phone10, 's' => $status, 'b' => $by, 't' => $at]);
    } catch (PDOException $e) {
        // একই খবর একই নম্বরে আগে থেকেই আছে (UNIQUE) — হালনাগাদ
        $db->prepare('UPDATE wa_campaign_sends SET status = :s, sent_by = :b, sent_at = :t WHERE campaign_key = :c AND phone10 = :p')
           ->execute(['c' => $campId, 'p' => $phone10, 's' => $status, 'b' => $by, 't' => $at]);
    }
}

function bc_unmark(PDO $db, string $campId, string $phone10): void
{
    if (!bc_log_ready($db)) { return; }
    $db->prepare('DELETE FROM wa_campaign_sends WHERE campaign_key = :c AND phone10 = :p')->execute(['c' => $campId, 'p' => $phone10]);
}

/** আজ কতজনকে পাঠানো হলো (সব খবর মিলিয়ে) */
function bc_today_count(PDO $db): int
{
    if (!bc_log_ready($db)) { return 0; }
    try {
        $st = $db->prepare("SELECT COUNT(*) FROM wa_campaign_sends WHERE status = 'sent' AND sent_at >= :d");
        $st->execute(['d' => date('Y-m-d 00:00:00')]);
        return (int) $st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}
