<?php
/* ════════════════════════════════════════════════════════════════════════════
 * 💳 অভিভাবকের পেমেন্ট দাবি — ইঞ্জিন  (২০২৬-১০-০৬, ধাপ ২)
 *
 * অভিভাবক bKash/নগদে Send Money করে TrxID লিখে দেন; আমরা সেটা ফোন থেকে আসা
 * আসল SMS-এর (`payment_sms`) সাথে মিলিয়ে দেখি। পুরো নকশা → PAYMENT-SMS-PLAN.md
 *
 * 🔴🔴 সবচেয়ে বড় নিয়ম (ধাপ ১-এর মতোই): এই ফাইল **কখনো** `registration_payments`
 *      বা `income`-এ লেখে না। যাচাই হওয়া দাবি `payment_claims`-এ অপেক্ষা করে,
 *      অ্যাডমিন এক ট্যাপে খাতায় বসাবেন (ধাপ ৩)। কারণ `sync_income_for_status()`
 *      খাতা পেলেই আয় = মোট জমা বসায় আর ওটা ৭ জায়গা থেকে ডাকা হয়।
 *
 * 🔴 এই ফাইল পাবলিক পাতা থেকে require করা হয়, তাই **`admin/includes/*` ছোঁয় না**
 *    (একমাত্র ব্যতিক্রম `payments.php` — ওটা বিশুদ্ধ, auth/সাইড-ইফেক্ট নেই, আর
 *    `account.php` আগে থেকেই ওভাবেই ব্যবহার করে)।
 * ════════════════════════════════════════════════════════════════════════════ */

require_once __DIR__ . '/payment-sms.php';

const PCLAIM_MIN_TRX      = 6;    // TrxID-র ন্যূনতম দৈর্ঘ্য
const PCLAIM_MAX_AMOUNT   = 500000; // টাইপো-গার্ড
const PCLAIM_TRY_PER_HOUR = 10;   // এক IP থেকে ঘণ্টায় সর্বোচ্চ কয়টা দাবি
const PCLAIM_REMATCH_MAX  = 50;   // নতুন SMS এলে কয়টা অপেক্ষমাণ দাবি মিলিয়ে দেখা হবে
const PCLAIM_REMATCH_DAYS = 90;   // তার চেয়ে পুরনো দাবি আর মেলানো হয় না
/* 🔴 কাঁচা লেখায় খোঁজার জন্য TrxID-টা অন্তত এত লম্বা হতে হবে **ও** তাতে অন্তত
 *    একটা অক্ষর থাকতে হবে — নিছক সংখ্যা (`123456`) কোনো বার্তার টাকার অঙ্ক/
 *    ব্যালান্স/তারিখের সাথে কাকতালীয়ভাবে মিলে যেতে পারত। bKash/নগদের আসল
 *    TrxID সবসময়ই ১০ অক্ষরের, তাতে অক্ষর-সংখ্যা দুটোই থাকে। */
const PCLAIM_RAW_MIN_TRX  = 8;    // কাঁচা লেখায় খোঁজার ন্যূনতম দৈর্ঘ্য
const PCLAIM_RAW_SCAN     = 200;  // কয়টা সাম্প্রতিক দাবিহীন বার্তা ঘেঁটে দেখা হবে

/* ────────────────────────────────────────────────────────────────────────────
 * 🔗 স্থায়ী পেমেন্ট লিংক
 *
 * 🔴🔴 কেন দরকার: অভিভাবক TrxID দিতে গেলে **ব্রাউজার ছেড়ে bKash অ্যাপে যান**,
 *      তারপর ফিরে আসেন। পুরনো `register-thanks.php` সেশন থেকে পড়ে সাথে সাথে
 *      `unset()` করত — ফিরে এসে রিফ্রেশ দিলেই হোমপেজে ছিটকে যেতেন, সব হারাত।
 *      এখন লিংকটা স্থায়ী, যতবার খুশি খোলা যায়।
 *
 * 🔴 আইডি অনুমান করে অন্যের পাতা খোলা আটকাতে HMAC — চাবি `settings`-এ
 *    (key-value, তাই **মাইগ্রেশন লাগে না**), একবার নিজে থেকেই তৈরি হয়।
 * ──────────────────────────────────────────────────────────────────────────── */
function pay_link_secret(): string
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $s = trim(get_setting('pay_link_secret'));
    if ($s === '') {
        try {
            $s = bin2hex(random_bytes(16));
            update_setting('pay_link_secret', $s);
            // ⚠️ `get_all_settings()` স্ট্যাটিক-ক্যাশড, তাই এই রিকোয়েস্টে আর DB-তে
            //    যাবে না — নিজের static-এ রেখে দেওয়াই যথেষ্ট (নিচে `$cache`)।
        } catch (Throwable $e) {
            $s = '';
        }
    }
    return $cache = $s;
}

function pay_link_token(int $regId): string
{
    $secret = pay_link_secret();
    if ($secret === '' || $regId <= 0) {
        return '';
    }
    return substr(hash_hmac('sha256', 'pay:' . $regId, $secret), 0, 20);
}

// 🔴 `hash_equals()` timing-safe, আর **খালি টোকেন কখনো পাস করে না**
//    (`hash_equals('','')` → true, ২০২৬-১০-০১ অডিটের ফাঁদ)
function pay_link_valid(int $regId, string $token): bool
{
    $want = pay_link_token($regId);
    return $want !== '' && $token !== '' && hash_equals($want, $token);
}

function pay_link_url(int $regId): string
{
    $t = pay_link_token($regId);
    return $t === '' ? '' : 'pay?r=' . $regId . '&k=' . $t;
}

/* ────────────────────────────────────────────────────────────────────────────
 * অভিভাবককে যে লেখাগুলো দেখানো হয় — সবই অ্যাডমিন বদলাতে পারেন
 * 🔴 `get_setting($k) ?: $default` (তৃতীয় প্যারামিটারে ভরসা নয় — খালি স্ট্রিং
 *    সেভ হয়ে থাকলে ডিফল্ট আর আসত না; প্রজেক্টের নিয়ম)
 * ⚠️ `settings` key-value বলে **মাইগ্রেশন লাগে না**।
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_messages(): array
{
    return [
        'verified'  => get_setting('pay_msg_verified')  ?: '✅ পেমেন্ট যাচাই হয়েছে — ধন্যবাদ!',
        'pending'   => get_setting('pay_msg_pending')   ?: '⏳ আপনার তথ্য জমা হয়েছে। মিলিয়ে দেখা হচ্ছে — সাধারণত কয়েক মিনিট সময় লাগে।',
        'duplicate' => get_setting('pay_msg_duplicate') ?: '⚠️ এই TrxID আগে একবার ব্যবহার করা হয়েছে।',
        // ✅ আগেই যাচাই হয়ে গেছে — একই TrxID আবার দিলে এটাই দেখানো হয়
        'already'   => get_setting('pay_msg_already')   ?: '✅ এই পেমেন্টটি আগেই যাচাই হয়ে গেছে — নতুন করে কিছু করতে হবে না।',
        // ⏱️ ৪৫ সেকেন্ড অপেক্ষার পরেও না মিললে
        'timeout'   => get_setting('pay_msg_timeout')   ?: '⚠️ এখনো মেলানো যায়নি। আপনার তথ্য জমা আছে — আমরা নিজে দেখে যোগাযোগ করব।',
        'notfound'  => get_setting('pay_msg_notfound')  ?: 'এই নম্বরে কোনো রেজিস্ট্রেশন খুঁজে পাইনি। রেজিস্ট্রেশনের সময় যে নম্বরটি দিয়েছিলেন সেটিই দিন।',
        'extra'     => get_setting('pay_msg_extra')     ?: '',
    ];
}

// 🔴 bKash/নগদ ছাড়া অন্য কিছু এই পাতায় দেখানো হয় না (ইউজারের সিদ্ধান্ত — ব্যাংকের
//    SMS-এ প্রায়ই TrxID-ই থাকে না, তাই মেলানো যায় না)। নতুন সেবা যোগ করতে হলে
//    এখানে একটা লাইন + `psms_default_patterns()`-এ একটা ছাঁচ।
function pclaim_channels(): array
{
    return ['bkash', 'nagad'];
}

/* ────────────────────────────────────────────────────────────────────────────
 * এই আইটেমে প্রযোজ্য পেমেন্ট নাম্বারগুলো (payment_methods-এর scope নিয়ম হুবহু
 * `render_payment_box()`-এর মতোই — দুই জায়গায় দুই রকম হতে পারে না)
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_methods(?PDO $db, string $itemType = '', int $itemId = 0): array
{
    $db = $db ?: get_db();
    try {
        $rows = $db->query('SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $token = ($itemType !== '' && $itemId > 0) ? $itemType . ':' . $itemId : '';
    $out = [];
    foreach ($rows as $r) {
        if (!in_array((string) $r['channel'], pclaim_channels(), true)) {
            continue;
        }
        if (!$r['scope_all']) {
            $items = json_decode((string) ($r['scope_items'] ?? '[]'), true) ?: [];
            if ($token === '' || !in_array($token, $items, true)) {
                continue;
            }
        }
        $out[] = $r;
    }
    return $out;
}

/* ────────────────────────────────────────────────────────────────────────────
 * "এখন কত দিতে হবে" — খাতার প্রথম জমা-হীন কিস্তির নিট
 *
 * 🔴 অভিভাবককে কখনো "মোট খরচ" যোগফল দেখানো হয় না (প্রজেক্টের স্পষ্ট নিয়ম) —
 *    শুধু এই একটা কিস্তির অঙ্ক। খাতা না থাকলে ব্যাচের রেজিস্ট্রেশন ফি।
 * ⚠️ এটা নিছক **ইঙ্গিত** — আসল সত্য SMS-এর অঙ্কটাই।
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_due_hint(PDO $db, array $reg): float
{
    try {
        require_once __DIR__ . '/../admin/includes/payments.php';
        $byReg = pay_fetch_many($db, [(int) $reg['id']]);
        $rows  = $byReg[(int) $reg['id']] ?? [];
        if (!$rows) {
            $rows = pay_build_plan($db, $reg);
        }
        foreach ($rows as $row) {
            if (!empty($row['is_skipped'])) {
                continue;
            }
            $out = pay_row_outstanding($row);
            if ($out > 0.009) {
                return round($out, 2);
            }
        }
    } catch (Throwable $e) {
        // খাতা পড়া না গেলে ইঙ্গিত ছাড়াই চলবে
    }
    return 0.0;
}

/* ════════════════════════════════════════════════════════════════════════════
 * মেলানো
 * ════════════════════════════════════════════════════════════════════════════ */

/* একটা দাবি ও তার সম্ভাব্য SMS — অটো-যাচাইয়ের সব শর্ত এক জায়গায়।
 *
 * 🔴🔴 এই **দুটো** শর্তের একটাও শিথিল করবেন না:
 *   ১. SMS-টা বিশ্বস্ত প্রেরক থেকে (`psms_sender_status() === 'trusted'`) —
 *      নাহলে যে কেউ নিজের ফোন থেকে নকল "বার্তা" পাঠিয়ে টাকা দাবি করতে পারত।
 *   ২. SMS-টা আগে অন্য দাবিতে জোড়া লাগেনি (`claim_id IS NULL`) — এক টাকা
 *      দুইবার দাবি করা ঠেকায় (`UNIQUE(trxid_norm)`-এর সাথে জোড়ায়)।
 *
 * ℹ️ আর তিনটে জিনিস **শুধু নোট** — কখনো আটকায় না (২০২৬-১০-০৭, ইউজারের
 *    স্পষ্ট সিদ্ধান্ত): ক্যাশ-ইন কিনা · অঙ্ক মিলেছে কিনা · কোন নম্বর থেকে
 *    এসেছে। কারণ TrxID কেবল ঐ লেনদেনের SMS-এই থাকে, তাই "এই TrxID
 *    আমাদের অ্যাকাউন্টে সত্যিই আছে কিনা" — এটাই আসল যাচাই।
 *
 * ফেরে ['ok' => bool, 'note' => '…']  — ok=false মানে "ফেলে দাও" নয়,
 * মানে "অ্যাডমিন দেখবেন" (দাবিটা জমা থাকে, শুধু verified হয় না)।
 */
function pclaim_evaluate(array $claim, array $sms): array
{
    // 🔴🔴 এই দুটো **আটকায়** — একটাও শিথিল করবেন না
    $block = [];
    // 🔑 ভুয়া SMS ঠেকানোর একমাত্র শক্ত গার্ড (অপারেটরের নিবন্ধিত নাম-মাস্ক)
    if (psms_sender_status((string) ($sms['sender'] ?? '')) !== 'trusted') {
        $block[] = 'প্রেরক বিশ্বস্ত নয়';
    }
    // 🔑 এক টাকা দুইবার দাবি করা ঠেকায়
    if (!empty($sms['claim_id'])) {
        $block[] = 'এই SMS আগেই অন্য দাবিতে জোড়া লেগেছে';
    }

    /* ℹ️ নিচের তিনটে **শুধু অ্যাডমিনকে জানানোর জন্য — কখনো আটকায় না**
     * (২০২৬-১০-০৭, ইউজারের স্পষ্ট সিদ্ধান্ত: "যেকোনো বিকাশ থেকেই দিতে পারবে",
     *  আর "কেউ ভেরিফাই করলে ক্যাশ ইন হলেও হবে")।
     * 🔴 কেন নিরাপদ: TrxID কেবল ঐ লেনদেনের SMS-এই থাকে, আর সেটা মিলছে
     *    **আমাদের নিজের অ্যাকাউন্টে সত্যিই আসা** একটা বার্তার সাথে; উপরের
     *    দুটো গার্ড + `UNIQUE(trxid_norm)` মিলে একই টাকা দুইবার দাবি করা
     *    আটকায়। বাস্তবে অভিভাবকেরা প্রায়ই বাবার/দোকানের bKash থেকে পাঠান,
     *    আর অঙ্কের ঘরে ভুল লেখেন — ওগুলো আটকালে প্রায় প্রতিটা দাবি হাতে
     *    অনুমোদন করতে হতো। টাকার আসল অঙ্ক সবসময় SMS-এর অঙ্কই, আর খাতায়
     *    বসানো অ্যাডমিনের হাতেই (ধাপ ৩)।
     */
    $note = [];
    /* 🏪 ক্যাশ-ইন — দোকান (এজেন্ট) থেকে পাঠালে বার্তাটা `Cash In … successful`
     * হয়ে আসে, আর সেটা অ্যাডমিনের **নিজের** টাকা তোলার বার্তার হুবহু যমজ —
     * লেখা দেখে আলাদা করার উপায় নেই। 🔴 তাই এটা আর আটকায় না: দাবি তখনই হয়
     * যখন কেউ **ঐ হুবহু TrxID** টাইপ করেন, আর ঐ নম্বর ঐ লেনদেনের SMS ছাড়া
     * কোথাও থাকে না। ⚠️ `is_customer_payment` তবু জরুরি — "দাবি হয়নি এমন
     * টাকা" তালিকা ঐ ঘর দেখেই নিজের ক্যাশ-ইনগুলো বাদ দেয় (নাহলে ভিড় হতো)। */
    if (empty($sms['is_customer_payment'])) {
        $note[] = 'ক্যাশ-ইন / নিজের টাকার বার্তা (দোকান থেকে পাঠানো হতে পারে)';
    }
    $said = (float) ($claim['amount'] ?? 0);
    $got  = (float) ($sms['amount'] ?? 0);
    if ($said > 0.009 && abs($said - $got) > 0.5) {
        $note[] = 'অঙ্ক মেলেনি (লেখা ' . number_format($said, 2) . ', SMS-এ ' . number_format($got, 2) . ')';
    }
    $claimPhone = psms_phone_norm((string) ($claim['phone'] ?? ''));
    $smsPhone   = psms_phone_norm((string) ($sms['sender_number'] ?? ''));
    if ($claimPhone !== '' && $smsPhone !== '' && $claimPhone !== $smsPhone) {
        $note[] = 'টাকা এসেছে অন্য নম্বর থেকে';
    }
    /* 📄 বার্তাটা কোনো ছাঁচে পড়া যায়নি, TrxID মিলেছে কাঁচা লেখার ভেতরে —
     *    আটকায় না, কিন্তু অ্যাডমিন যেন জানেন কোন পথে মিলেছে */
    if (!empty($sms['_raw_match'])) {
        $note[] = 'বার্তাটা ছাঁচে পড়া যায়নি — কাঁচা লেখায় TrxID হুবহু মিলেছে';
    }

    /* 🔴 `block` ও `notes` আলাদা করে ফেরত যায় যাতে অ্যাডমিন ইনবক্স **আসল
     *    কারণটাই** দেখাতে পারে। আগে শুধু জোড়া-লাগানো `note` ছিল, আর
     *    payment-inbox.php নিজে অনুমান করে লিখত "দুটো নম্বর আলাদা, তাই নিজে
     *    থেকে যাচাই হয়নি" — ২০২৬-১০-০৭-এ নিয়ম বদলের পর ওটা **মিথ্যা** হয়ে
     *    গিয়েছিল, আর অ্যাডমিন ঐ লেখা পড়ে ভাবতেন নম্বর মেলানো বাধ্যতামূলক।
     * 🔴 নিয়ম: "কেন যাচাই হয়নি" কোথাও দেখাতে হলে এই `block` কী-ই পড়ুন,
     *    নিজে শর্ত লিখে অনুমান করবেন না। */
    return [
        'ok'    => !$block,
        'note'  => implode(' · ', array_merge($block, $note)),
        'block' => $block,
        'notes' => $note,
    ];
}

// TrxID ধরে SMS খোঁজা (হুবহু মিল — 🔴 O↔0 কখনো অনুমান করা হয় না)
function pclaim_find_sms(PDO $db, string $trxNorm): ?array
{
    if ($trxNorm === '') {
        return null;
    }

    // ── ধাপ ১ — ছাঁচে পড়া বার্তায় হুবহু মিল (আগের আচরণ, অপরিবর্তিত) ─────────
    try {
        $st = $db->prepare('SELECT * FROM payment_sms WHERE trxid_norm = :t AND parse_status = \'parsed\' ORDER BY id DESC LIMIT 1');
        $st->execute(['t' => $trxNorm]);
        $hit = $st->fetch();
        if ($hit) {
            return $hit;
        }
    } catch (Throwable $e) {
        return null;
    }

    /* ── ধাপ ২ — কাঁচা লেখার ভেতরে হুবহু TrxID (২০২৬-১০-২২) ──────────────────
     * ইউজার: *"পেমেন্ট ইনবক্সে যদি ওই TrxID থাকে ... তাহলে ভেরিফাই হবে"*।
     * আগে শুধু `parse_status = 'parsed'` সারিতে খোঁজা হতো, তাই বার্তাটা কোনো
     * ছাঁচে না মিললে (`unparsed`) `trxid_norm` খালি থাকত আর **TrxID ইনবক্সে
     * থাকা সত্ত্বেও** অটো-যাচাই সেটা দেখতেই পেত না (ইউজারের প্রথম আসল টেস্টে
     * ঠিক এটাই হয়েছিল)।
     *
     * 🔴 মিল **হুবহু** — `psms_trx_norm()` (শুধু বড় হাতের + অক্ষর/সংখ্যা),
     *    কখনো `psms_trx_loose()` নয়। O↔0 / I↔1 অনুমান টাকার সিদ্ধান্তে
     *    নিষিদ্ধ; ঝাপসা মিল শুধু অ্যাডমিনকে ইঙ্গিত দেখানোর জন্য
     *    (`pclaim_near_matches()`), অটো-যাচাইয়ে কখনো নয়।
     * 🔴 আগেই অন্য দাবিতে জোড়া লাগা বার্তা এখানে **ছাঁকা হয় না** (ইচ্ছাকৃত) —
     *    ওটা `pclaim_evaluate()` আটকায়, আর তখন অ্যাডমিন নোটে আসল কারণটা
     *    ("এই SMS আগেই অন্য দাবিতে জোড়া লেগেছে") লেখা হয়। এখানে ছেঁকে দিলে
     *    বার্তাটা নীরবে উধাও হয়ে যেত আর অ্যাডমিন কারণ জানতেন না — ছাঁচে-পড়া
     *    পথটাও (ধাপ ১) ঠিক এভাবেই চলে, দুটো পথ এক রাখা হলো।
     * 🔴 প্রেরক-যাচাইও এখানে করা হয় না — ওটাও `pclaim_evaluate()`-এ, তাই
     *    অবিশ্বস্ত প্রেরকের বার্তা এই পথেও অটো-অনুমোদন পায় না।
     * 🔴 ফেরত আসা সারিতে `_raw_match` বসানো হয় যাতে অ্যাডমিন নোটে লেখা যায়
     *    "ছাঁচে পড়া যায়নি, কাঁচা লেখায় মিলেছে" (কলাম নয়, নিছক ইঙ্গিত)। */
    if (strlen($trxNorm) < PCLAIM_RAW_MIN_TRX || !preg_match('/[A-Z]/', $trxNorm)) {
        return null;
    }
    // ধাপ ২ক — পুরো টেবিলে LIKE দিয়ে (সাম্প্রতিক ২০০-র বাইরের পুরনো বার্তাও ধরা পড়ে);
    //    TrxID শুধু A-Z0-9 তাই % / _ escape-এর প্রশ্ন নেই; তারপর হুবহু মিল আবার যাচাই।
    try {
        $st = $db->prepare('SELECT * FROM payment_sms WHERE raw_text LIKE :p ORDER BY id DESC LIMIT 20');
        $st->execute(['p' => '%' . $trxNorm . '%']);
        foreach ($st->fetchAll() as $row) {
            if (strpos(psms_trx_norm((string) ($row['raw_text'] ?? '')), $trxNorm) !== false) {
                $row['_raw_match'] = true;
                return $row;
            }
        }
    } catch (Throwable $e) {
        // চুপচাপ — নিচের সাম্প্রতিক-বার্তা খোঁজা চলবে
    }
    try {
        $st = $db->prepare('SELECT * FROM payment_sms ORDER BY id DESC LIMIT ' . (int) PCLAIM_RAW_SCAN);
        $st->execute();
        foreach ($st->fetchAll() as $row) {
            if (strpos(psms_trx_norm((string) ($row['raw_text'] ?? '')), $trxNorm) !== false) {
                $row['_raw_match'] = true;
                return $row;
            }
        }
    } catch (Throwable $e) {
        // চুপচাপ — কাঁচা-লেখার খোঁজা ব্যর্থ হলে আগের আচরণই থাকে
    }
    return null;
}

// দাবি ↔ SMS জোড়া লাগানো (দুই টেবিলেই)
function pclaim_link(PDO $db, int $claimId, array $sms, array $verdict): bool
{
    try {
        $db->prepare('UPDATE payment_claims SET matched_sms_id = :s, status = :st,
                          admin_note = CASE WHEN :n2 = \'\' THEN admin_note ELSE :n END
                      WHERE id = :id')
           ->execute([
               's'  => (int) $sms['id'],
               'st' => $verdict['ok'] ? 'verified' : 'new',
               'n'  => mb_substr($verdict['note'], 0, 500),
               'n2' => $verdict['note'],
               'id' => $claimId,
           ]);
        // 🔴 SMS-টা শুধু **নিশ্চিত** হলে দাবির সাথে বাঁধা হয় — নাহলে ওটা
        //    "দাবি হয়নি এমন টাকা" তালিকাতেই থাকবে, অ্যাডমিন দেখতে পাবেন
        if ($verdict['ok']) {
            $db->prepare('UPDATE payment_sms SET claim_id = :c WHERE id = :s AND claim_id IS NULL')
               ->execute(['c' => $claimId, 's' => (int) $sms['id']]);
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/* ────────────────────────────────────────────────────────────────────────────
 * ফোন নম্বর ধরে রেজিস্ট্রেশন খোঁজা (আলাদা `payment` পাতার জন্য)
 * 🔴 সবচেয়ে সাম্প্রতিক কোর্স-রেজিস্ট্রেশন, বাতিল বাদ
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_reg_by_phone(PDO $db, string $phone): ?array
{
    $p = bd_phone_canonical($phone);
    if ($p === '') {
        return null;
    }
    try {
        $st = $db->prepare("SELECT * FROM registrations
                            WHERE phone = :p AND status <> 'cancelled'
                            ORDER BY (type = 'course') DESC, id DESC LIMIT 1");
        $st->execute(['p' => $p]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/* ════════════════════════════════════════════════════════════════════════════
 * দাবি জমা দেওয়া — পাবলিক ফর্মের একমাত্র প্রবেশপথ
 *
 * ফেরে ['state' => 'verified'|'pending'|'duplicate'|'notfound'|'invalid'|'blocked',
 *       'message' => '…', 'claim_id' => int]
 *
 * 🔴🔴 ব্যর্থ ফলাফলে **কখনো টাকার অঙ্ক/তারিখ/নাম ফাঁস করা হয় না** — পাবলিক ফর্মটা
 *      নাহলে "কোন TrxID আসল" খুঁজে বের করার যন্ত্র হয়ে যেত, আর কেউ অন্যের
 *      পেমেন্ট নিজের নামে দাবি করতে পারত।
 * ════════════════════════════════════════════════════════════════════════════ */
function pclaim_submit(PDO $db, array $in): array
{
    $msg  = pclaim_messages();
    $fail = static fn(string $state, string $m): array => ['state' => $state, 'message' => $m, 'claim_id' => 0];

    if (!psms_ready($db)) {
        return $fail('invalid', 'পেমেন্ট যাচাই এখনো চালু হয়নি। সরাসরি যোগাযোগ করুন।');
    }

    $trxRaw = trim((string) ($in['trxid'] ?? ''));
    $trx    = psms_trx_norm($trxRaw);
    if (strlen($trx) < PCLAIM_MIN_TRX) {
        return $fail('invalid', 'TrxID ঠিকভাবে লিখুন (অন্তত ' . PCLAIM_MIN_TRX . ' অক্ষর/সংখ্যা)।');
    }

    $phone = bd_phone_canonical((string) ($in['phone'] ?? ''));
    if (!preg_match('/^01[3-9][0-9]{8}$/', $phone)) {
        return $fail('invalid', 'মোবাইল নম্বরটি ঠিকভাবে লিখুন (১১ ডিজিট, 01 দিয়ে শুরু)।');
    }

    $amount = (float) (psms_num((string) ($in['amount'] ?? '')) ?? 0);
    if ($amount < 0 || $amount > PCLAIM_MAX_AMOUNT) {
        $amount = 0;
    }

    $channel = (string) ($in['channel'] ?? '');
    if (!in_array($channel, pclaim_channels(), true)) {
        $channel = '';
    }

    // ── রেট-লিমিট (🔴 TrxID অনুমান করে করে খোঁজা ঠেকাতে) ──────────────────────
    $ip = client_ip();
    try {
        $st = $db->prepare('SELECT COUNT(*) c FROM payment_claims
                            WHERE client_ip = :ip AND created_at > (NOW() - INTERVAL 1 HOUR)');
        $st->execute(['ip' => $ip]);
        if ((int) $st->fetch()['c'] >= PCLAIM_TRY_PER_HOUR) {
            return $fail('blocked', 'একটু বেশি চেষ্টা হয়ে গেছে। কিছুক্ষণ পরে আবার চেষ্টা করুন, অথবা সরাসরি যোগাযোগ করুন।');
        }
    } catch (Throwable $e) {
        // গোনা না গেলে আটকানো হয় না
    }

    // ── রেজিস্ট্রেশন ঠিক করা ──────────────────────────────────────────────────
    $reg = null;
    $regId = (int) ($in['registration_id'] ?? 0);
    if ($regId > 0) {
        try {
            $st = $db->prepare('SELECT * FROM registrations WHERE id = :id LIMIT 1');
            $st->execute(['id' => $regId]);
            $reg = $st->fetch() ?: null;
        } catch (Throwable $e) {
            $reg = null;
        }
    }
    if (!$reg) {
        $reg = pclaim_reg_by_phone($db, $phone);
    }
    // 🔴 নম্বরটা সত্যিই কোনো রেজিস্ট্রেশনের — এটাই অচেনা লোকের TrxID-অনুসন্ধান ঠেকায়
    if (!$reg) {
        return $fail('notfound', $msg['notfound']);
    }

    // ── আগে থেকেই আছে? (🔴 UNIQUE(trxid_norm) — এক TrxID একবারই) ──────────────
    try {
        $st = $db->prepare('SELECT * FROM payment_claims WHERE trxid_norm = :t LIMIT 1');
        $st->execute(['t' => $trx]);
        $prev = $st->fetch();
    } catch (Throwable $e) {
        $prev = null;
    }
    if ($prev) {
        $done = in_array((string) $prev['status'], ['verified', 'posted'], true);
        /* ✅ আগেই যাচাই হয়ে গেছে — ইউজারের স্পষ্ট চাওয়া (২০২৬-১০-০৭):
         *    "একবার ভেরিফাই করা ট্রানজেকশন নাম্বার আবার দিলে দেখাবে আগে ভেরিফাই হয়েছে"।
         * 🔴 এই বার্তায় টাকার অঙ্ক/কোর্সের নাম/তারিখ কিছুই যায় না — অন্য নম্বর
         *    থেকে দিলেও একই লেখা, তাই TrxID-অনুসন্ধানে বাড়তি কিছু জানা যায় না। */
        if ($done) {
            /* 🔗 গ্রুপের লিংক দেখাতে দাবির id লাগে — 🔴 কিন্তু শুধু যখন একই মানুষ
             *    (দাবির নম্বর বা ঐ রেজিস্ট্রেশনের নম্বর মেলে); নাহলে অন্যের TrxID
             *    জানা কেউ অন্যের কোর্সের গ্রুপ-লিংক পেয়ে যেত। বার্তা দুই ক্ষেত্রেই এক। */
            $same = bd_phone_canonical((string) $prev['phone']) === $phone
                || ((int) ($prev['registration_id'] ?? 0) > 0 && (int) $prev['registration_id'] === (int) $reg['id']);
            return ['state' => 'already', 'message' => $msg['already'], 'claim_id' => $same ? (int) $prev['id'] : 0];
        }
        // এখনো অপেক্ষমাণ — একই ফোন হলে অবস্থাটাই জানানো হয় (পোলিং আবার চালু হয়)
        if (bd_phone_canonical((string) $prev['phone']) === $phone) {
            return ['state' => 'pending', 'message' => $msg['pending'], 'claim_id' => (int) $prev['id']];
        }
        return $fail('duplicate', $msg['duplicate']);
    }

    // ── দাবি বসানো ────────────────────────────────────────────────────────────
    try {
        $db->prepare('INSERT INTO payment_claims
                (registration_id, item_title, batch, channel, phone, amount, trxid, trxid_norm, status, client_ip)
              VALUES (:rid, :it, :ba, :ch, :ph, :am, :tx, :tn, \'new\', :ip)')
           ->execute([
               'rid' => (int) $reg['id'],
               'it'  => mb_substr((string) ($reg['item_title'] ?? ''), 0, 255),
               'ba'  => mb_substr((string) ($reg['batch'] ?? ''), 0, 100),
               'ch'  => $channel,
               'ph'  => $phone,
               'am'  => $amount,
               'tx'  => mb_substr($trxRaw, 0, 40),
               'tn'  => $trx,
               'ip'  => $ip,
           ]);
        $claimId = (int) $db->lastInsertId();
    } catch (Throwable $e) {
        // UNIQUE-এ ধাক্কা খেলে (দুটো সমান্তরাল সাবমিট) — ডুপ্লিকেটই
        return $fail('duplicate', $msg['duplicate']);
    }

    // ── SMS এসে থাকলে এখনই মিলিয়ে দেখা ────────────────────────────────────────
    $claim = ['id' => $claimId, 'phone' => $phone, 'amount' => $amount];
    $sms = pclaim_find_sms($db, $trx);
    if ($sms) {
        $verdict = pclaim_evaluate($claim, $sms);
        pclaim_link($db, $claimId, $sms, $verdict);
        if ($verdict['ok']) {
            pclaim_maybe_confirm($db, $reg, $claimId);
            pclaim_after_verified($db, (int) $reg['id']);
            return ['state' => 'verified', 'message' => $msg['verified'], 'claim_id' => $claimId];
        }
    }

    // ⏳ এখনো মেলেনি — 🔴 "ভুল TrxID" **বলা হয় না**: SMS কয়েক মিনিট পরেও আসতে
    //    পারে (ফোন ঘুমিয়ে থাকলে), আর সত্যিই টাকা দেওয়া অভিভাবক ভয় পেয়ে আবার
    //    টাকা পাঠাতেন।
    return ['state' => 'pending', 'message' => $msg['pending'], 'claim_id' => $claimId];
}

/* ────────────────────────────────────────────────────────────────────────────
 * অটো-কনফার্ম — 🔴 ডিফল্টে **বন্ধ** (settings `pay_auto_confirm` = '1' হলে চালু)
 *
 * 🔴🔴 এখানেও খাতা/আয় ছোঁয়া হয় না — শুধু `registrations.status` pending → confirmed।
 *      খাতা না থাকলে কনফার্মে এমনিতেও আয় বসে না (২০২৬-০৯-২৯-এর নিয়ম), তাই এটা
 *      টাকার হিসাবের দিক থেকে নিরাপদ। টাকা খাতায় বসানো ধাপ ৩-এর কাজ।
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_maybe_confirm(PDO $db, array $reg, int $claimId): bool
{
    if (get_setting('pay_auto_confirm') !== '1') {
        return false;
    }
    if ((string) ($reg['status'] ?? '') !== 'pending') {
        return false;
    }
    try {
        $db->prepare("UPDATE registrations SET status = 'confirmed' WHERE id = :id AND status = 'pending'")
           ->execute(['id' => (int) $reg['id']]);
        $db->prepare('UPDATE payment_claims SET auto_confirmed = 1 WHERE id = :id')->execute(['id' => $claimId]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/* ════════════════════════════════════════════════════════════════════════════
 * 🔗 টাকা যাচাই হলেই গ্রুপের লিংক  (২০২৬-১২-০৬, AUTOMATION-PLAN ধাপ ১ / META-GROWTH ঘ-১৩)
 *
 * 🔑 TrxID যাচাই হওয়াটাই টাকা আসার প্রমাণ — তাই এখন লিংকটা অভিভাবক নিজেই পান:
 *    (১) পেমেন্টের ফলাফলের বাক্সে (verified/already), (২) স্থায়ী পেমেন্ট লিংকে
 *    (`pay?r=..&k=..`), (৩) চাইলে মেসেঞ্জারে (সুইচ, ডিফল্ট বন্ধ)।
 *
 * 🔴🔴 গেট-যাচাই **একটাই ফাংশনে** — `pclaim_group_links()`। দুই জায়গায় দুই শর্ত
 *      রাখলে একদিকে লিংক দেখাত অন্যদিকে না।
 * 🔴 শুধু ঐ রেজিস্ট্রেশনের নিজের কোর্স-ব্যাচের লিংক — রেজিস্ট্রেশন ধরে DB থেকে,
 *    কখনো GET/POST থেকে নয়।
 * 🔴 "করণীয়" বাক্সে (`after_reg_steps_html()`) লিংক বসে না — ওটা সবাই দেখে।
 * 🔴 গ্রুপের লিংক কখনো AI-এর প্রম্পটে নয় (`mai_thread_messages()` source='group'
 *    সারির লেখা ঢেকে দেয়)।
 * 🔴 টাকা/খাতা/আয় কিছুই ছোঁয় না।
 * ════════════════════════════════════════════════════════════════════════════ */

/** গেট: 'any' (যেকোনো যাচাই হওয়া পেমেন্ট, ডিফল্ট) · 'regfee' (রেজি ফি পুরোটা খাতায় জমা) · 'off' */
function pclaim_group_gate(): string
{
    $g = strtolower(trim((string) get_setting('pay_group_gate')));
    if ($g === 'off' || $g === '0') { return 'off'; }
    return $g === 'regfee' ? 'regfee' : 'any';
}

/** শুধু http/https লিংক (অ্যাডমিনের লেখা হলেও — `javascript:` জাতীয় কিছু যেন বোতামে না বসে) */
function pclaim_safe_url(string $u): string
{
    $u = trim($u);
    if ($u === '' || preg_match('/[\s<>"\'\x00-\x1F]/', $u)) { return ''; }
    $scheme = strtolower((string) parse_url($u, PHP_URL_SCHEME));
    $host   = (string) parse_url($u, PHP_URL_HOST);
    return (in_array($scheme, ['http', 'https'], true) && $host !== '') ? $u : '';
}

/** গেটের শর্ত পূরণ হয়েছে কিনা (বিশুদ্ধ নয় — DB পড়ে) */
function pclaim_group_gate_passed(PDO $db, array $reg, string $gate): bool
{
    $rid = (int) ($reg['id'] ?? 0);
    if ($rid <= 0 || $gate === 'off') { return false; }

    // ধাপ ক — যেকোনো যাচাই হওয়া (বা খাতায় বসানো) পেমেন্ট
    $verified = false;
    try {
        $st = $db->prepare("SELECT 1 FROM payment_claims WHERE registration_id = :r AND status IN ('verified','posted') LIMIT 1");
        $st->execute(['r' => $rid]);
        $verified = (bool) $st->fetchColumn();
    } catch (Throwable $e) {
        $verified = false;
    }
    if ($gate === 'any') { return $verified; }

    // ধাপ খ — রেজি ফি-র প্রতিটা (বাদ না দেওয়া) কিস্তি খাতায় পুরো জমা
    require_once dirname(__DIR__) . '/admin/includes/payments.php';
    try {
        $rows = pay_fetch_many($db, [$rid])[$rid] ?? [];
    } catch (Throwable $e) {
        return false;
    }
    $regRows = array_values(array_filter($rows, static fn($r) => ($r['kind'] ?? '') === 'registration' && !pay_is_skipped($r)));
    if (!$regRows) {
        // রেজি ফি-র কিস্তিই নেই (শুধু মাসিক/এককালীন ছক) → প্রথম কিস্তিটা পুরো জমা হলেই
        $live = array_values(array_filter($rows, static fn($r) => !pay_is_skipped($r) && pay_net($r) > 0.009));
        if (!$live) { return false; }
        $regRows = [$live[0]];
    }
    foreach ($regRows as $r) {
        if ((float) ($r['amount_paid'] ?? 0) + 0.009 < pay_net($r)) { return false; }
    }
    return true;
}

/**
 * এই রেজিস্ট্রেশনের গ্রুপ-লিংক — গেট পেরোলে তবেই।
 * ফেরে [['kind' => 'fb'|'ms', 'url' => …, 'label' => …], …] — না পেরোলে/লিংক না থাকলে []
 */
function pclaim_group_links(PDO $db, array $reg): array
{
    if (($reg['type'] ?? '') !== 'course' || ($reg['status'] ?? '') === 'cancelled') { return []; }
    $gate = pclaim_group_gate();
    if (!pclaim_group_gate_passed($db, $reg, $gate)) { return []; }
    try {
        $st = $db->prepare('SELECT fb_group_url, messenger_group_url FROM course_batches WHERE id = :id LIMIT 1');
        $st->execute(['id' => (int) ($reg['item_id'] ?? 0)]);
        $b = $st->fetch();
    } catch (Throwable $e) {
        $b = null;
    }
    if (!$b) { return []; }
    $out = [];
    $fb = pclaim_safe_url((string) ($b['fb_group_url'] ?? ''));
    $ms = pclaim_safe_url((string) ($b['messenger_group_url'] ?? ''));
    if ($fb !== '') { $out[] = ['kind' => 'fb', 'url' => $fb, 'label' => 'ফেসবুক গ্রুপে যোগ দিন']; }
    if ($ms !== '') { $out[] = ['kind' => 'ms', 'url' => $ms, 'label' => 'মেসেঞ্জার গ্রুপে যোগ দিন']; }
    return $out;
}

/** দাবি ধরে রেজিস্ট্রেশন (দাবিটা যাচাই হওয়া হলে তবেই) */
function pclaim_claim_reg(PDO $db, int $claimId): ?array
{
    if ($claimId <= 0) { return null; }
    try {
        $st = $db->prepare("SELECT r.* FROM payment_claims c JOIN registrations r ON r.id = c.registration_id
                            WHERE c.id = :id AND c.status IN ('verified','posted') LIMIT 1");
        $st->execute(['id' => $claimId]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** "লিংক পেয়েছেন" — প্রথমবারের সময়টা রেজিস্ট্রেশনে (মাইগ্রেশনের আগে চুপচাপ বাদ) */
function pclaim_group_mark(PDO $db, int $regId, string $via): void
{
    if ($regId <= 0 || !db_has_column($db, 'registrations', 'group_link_at')) { return; }
    try {
        $db->prepare('UPDATE registrations SET group_link_at = NOW(), group_link_via = :v
                      WHERE id = :id AND group_link_at IS NULL')
           ->execute(['v' => mb_substr($via, 0, 12), 'id' => $regId]);
    } catch (Throwable $e) {
        // রেকর্ড না হলেও লিংক দেখানো আটকায় না
    }
}

/** বোতামের মার্কআপ — 🔴 শুধু পেমেন্টের ফলাফল/স্থায়ী লিংকে; কার্ডের (`#confirmation-card`) ভেতরে কখনো নয় */
function pclaim_group_html(array $links, string $title = ''): string
{
    if (!$links) { return ''; }
    $h = '<div class="pay-grp">';
    $h .= '<p class="pay-grp-t">' . e($title !== '' ? $title : '🎉 পেমেন্ট যাচাই হয়েছে — এখন গ্রুপে যোগ দিন') . '</p>';
    $h .= '<div class="pay-grp-b">';
    foreach ($links as $l) {
        $cls = $l['kind'] === 'fb' ? 'pay-grp-fb' : 'pay-grp-ms';
        $h .= '<a class="pay-grp-a ' . $cls . '" href="' . e($l['url']) . '" target="_blank" rel="noopener">'
            . ($l['kind'] === 'fb' ? '👥 ' : '💬 ') . e($l['label']) . '</a>';
    }
    $h .= '</div>';
    $h .= '<p class="pay-grp-n">গ্রুপে অনুরোধ পাঠালে আমরা যাচাই করে যোগ করে নেব। এই পাতার লিংকটা সেভ করে রাখলে পরে আবার পাবেন।</p>';
    $h .= '</div>';
    return $h;
}

/* ── 💬 মেসেঞ্জারেও লিংক (সুইচ `pay_group_messenger` = '1', ডিফল্ট বন্ধ) ─────────
 *
 * 🔴 শর্ত (সবগুলো): গেট পেরিয়েছে · এই রেজিস্ট্রেশনের নম্বর (মা/নিজের বা বাবার)
 *    ঠিক **একজন** মেসেঞ্জার-কন্টাক্ট নিজের মেসেজে লিখেছেন (দুজন হলে কাউকেই নয়) ·
 *    ঐ কন্টাক্টের ২৪ ঘণ্টার জানালা খোলা (`meta_send_message()` নিজেও তাজা দেখে) ·
 *    এই রেজিস্ট্রেশনে আগে পাঠানো হয়নি (`meta_auto_log` channel 'group', target 'reg:<id>',
 *    🔴 পাঠানোর **আগে** লগ বসে — দুই প্রসেস একসাথে এলেও একবারই)।
 * 🔴 কিছু না মিললে চুপচাপ বাদ — লিংক তো পেমেন্ট পাতাতেই আছে।
 */
function pclaim_group_messenger_on(): bool
{
    return get_setting('pay_group_messenger') === '1';
}

function pclaim_group_messenger_text(array $reg, array $links): string
{
    $lines = ['✅ আপনার পেমেন্ট যাচাই হয়েছে (রেফারেন্স #' . (int) $reg['id']
        . (($reg['item_title'] ?? '') !== '' ? ', ' . $reg['item_title'] : '') . ')।', '', 'গ্রুপে যোগ দিন:'];
    foreach ($links as $l) {
        $lines[] = ($l['kind'] === 'fb' ? '👥 ফেসবুক গ্রুপ: ' : '💬 মেসেঞ্জার গ্রুপ: ') . $l['url'];
    }
    $lines[] = '';
    $lines[] = 'অনুরোধ পাঠালে আমরা যাচাই করে যোগ করে নেব।';
    return implode("\n", $lines);
}

/** ফেরে: 'sent' | 'off' | 'gate' | 'nomatch' | 'many' | 'closed' | 'done' | 'error' */
function pclaim_group_messenger(PDO $db, array $reg): string
{
    if (!pclaim_group_messenger_on()) { return 'off'; }
    $metaFile = __DIR__ . '/meta.php';
    if (!is_file($metaFile)) { return 'off'; }
    require_once $metaFile;
    if (!function_exists('meta_ready') || !meta_ready($db) || !meta_configured() || !meta_feature_on()) { return 'off'; }
    if (!db_has_table($db, 'meta_auto_log')) { return 'off'; }   // একবারই পাঠানোর তালা এই টেবিলে

    $links = pclaim_group_links($db, $reg);
    if (!$links) { return 'gate'; }

    $rid = (int) $reg['id'];
    $target = 'reg:' . $rid;
    try {
        $st = $db->prepare("SELECT 1 FROM meta_auto_log WHERE channel = 'group' AND target = :t LIMIT 1");
        $st->execute(['t' => $target]);
        if ($st->fetchColumn()) { return 'done'; }
    } catch (Throwable $e) {
        return 'error';
    }

    $want = [];
    foreach ([(string) ($reg['phone'] ?? ''), (string) ($reg['father_mobile'] ?? '')] as $p) {
        $k = phone_last10($p);
        if (strlen($k) === 10) { $want[$k] = true; }
    }
    if (!$want) { return 'nomatch'; }

    // শুধু শেষ ২৪ ঘণ্টায় লিখেছেন এমন কন্টাক্ট (জানালা খোলা) — ছোট তালিকা
    $since = date('Y-m-d H:i:s', time() - META_REPLY_WINDOW_HOURS * 3600);
    try {
        $st = $db->prepare('SELECT * FROM meta_contacts WHERE last_in_at >= :s ORDER BY last_in_at DESC LIMIT 300');
        $st->execute(['s' => $since]);
        $contacts = $st->fetchAll();
    } catch (Throwable $e) {
        return 'error';
    }
    $hits = [];
    foreach ($contacts as $c) {
        foreach (mgr_contact_phones($db, (int) $c['id']) as $ph) {
            if (isset($want[phone_last10($ph)])) { $hits[] = $c; break; }
        }
    }
    if (!$hits) { return 'nomatch'; }
    if (count($hits) > 1) { return 'many'; }
    $contact = $hits[0];
    if (!meta_contact_window_open($db, $contact)) { return 'closed'; }

    // 🔴 আগে লগ বসে (তালা) — দুইবার পাঠানো ঠেকাতে; ব্যর্থ হলে সারিটা ok=0 থাকে, আবার চেষ্টা হয় না
    try {
        $ins = $db->prepare("INSERT INTO meta_auto_log (rule_id, channel, target, ok, error, sent_at)
                             SELECT NULL, 'group', :t, 0, NULL, NOW() FROM DUAL
                             WHERE NOT EXISTS (SELECT 1 FROM meta_auto_log WHERE channel = 'group' AND target = :t2)");
        $ins->execute(['t' => $target, 't2' => $target]);
        if ($ins->rowCount() < 1) { return 'done'; }
        $logId = (int) $db->lastInsertId();
    } catch (Throwable $e) {
        return 'error';
    }
    $res = meta_send_message($db, $contact, pclaim_group_messenger_text($reg, $links), '🔗 গ্রুপ লিংক', 'group');
    try {
        $db->prepare('UPDATE meta_auto_log SET ok = :o, error = :e WHERE id = :id')
           ->execute(['o' => !empty($res['ok']) ? 1 : 0, 'e' => empty($res['ok']) ? mb_substr((string) ($res['error'] ?? ''), 0, 250) : null, 'id' => $logId]);
    } catch (Throwable $e) {
        // লগ হালনাগাদ না হলেও চলে
    }
    if (!empty($res['ok'])) {
        pclaim_group_mark($db, $rid, 'messenger');
        return 'sent';
    }
    return 'error';
}

/** যাচাই/খাতায় বসানোর পরের এক জায়গা — 🔴 কখনো যাচাই বা টাকার কাজ ভাঙে না */
function pclaim_after_verified(PDO $db, int $regId): void
{
    if ($regId <= 0) { return; }
    try {
        $st = $db->prepare('SELECT * FROM registrations WHERE id = :id LIMIT 1');
        $st->execute(['id' => $regId]);
        $reg = $st->fetch();
        if ($reg) { pclaim_group_messenger($db, $reg); }
    } catch (Throwable $e) {
        error_log('pclaim_after_verified: ' . $e->getMessage());
    }
    /* 📚 ডিজিটাল বই (২০২৬-১২-০৯) — টাকা পুরো এলে ডিজিটাল আইটেম কনফার্ম ও বই
     *    ইমেইলে। 🔴 আলাদা try — বই/মেইল ব্যর্থ হলেও যাচাই কখনো ভাঙে না। */
    try {
        require_once __DIR__ . '/ebook.php';
        ebook_on_verified($db, $regId);
    } catch (Throwable $e) {
        error_log('ebook_on_verified: ' . $e->getMessage());
    }
}

/* ────────────────────────────────────────────────────────────────────────────
 * দেরিতে আসা SMS — অপেক্ষমাণ দাবিগুলো আবার মিলিয়ে দেখা
 * 🔑 `psms_store()` প্রতিটা নতুন SMS জমা হওয়ার পর এটা ডাকে, তাই অভিভাবক আগে
 *    TrxID দিলেও SMS আসা মাত্রই দাবিটা নিজে থেকেই ✅ হয়ে যায়।
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_rematch(PDO $db, ?string $trxNorm = null): int
{
    if (!psms_ready($db)) {
        return 0;
    }
    $done = 0;
    try {
        $sql = "SELECT * FROM payment_claims
                WHERE status = 'new' AND matched_sms_id IS NULL
                  AND created_at > (NOW() - INTERVAL " . (int) PCLAIM_REMATCH_DAYS . " DAY)";
        $params = [];
        if ($trxNorm !== null && $trxNorm !== '') {
            $sql .= ' AND trxid_norm = :t';
            $params['t'] = $trxNorm;
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . (int) PCLAIM_REMATCH_MAX;
        $st = $db->prepare($sql);
        $st->execute($params);
        foreach ($st->fetchAll() as $claim) {
            $sms = pclaim_find_sms($db, (string) $claim['trxid_norm']);
            if (!$sms) {
                continue;
            }
            $verdict = pclaim_evaluate($claim, $sms);
            pclaim_link($db, (int) $claim['id'], $sms, $verdict);
            if ($verdict['ok'] && !empty($claim['registration_id'])) {
                $r = $db->prepare('SELECT * FROM registrations WHERE id = :id LIMIT 1');
                $r->execute(['id' => (int) $claim['registration_id']]);
                $reg = $r->fetch();
                if ($reg) {
                    pclaim_maybe_confirm($db, $reg, (int) $claim['id']);
                    pclaim_after_verified($db, (int) $reg['id']);
                }
            }
            $done++;
        }
    } catch (Throwable $e) {
        // চুপচাপ — মেলানো কখনো SMS জমা হওয়া ভাঙবে না
    }
    return $done;
}

// একটা দাবির বর্তমান অবস্থা (পাতা নিজে থেকে কয়েকবার দেখে নেয়)
function pclaim_state(PDO $db, int $claimId): string
{
    try {
        $st = $db->prepare('SELECT status FROM payment_claims WHERE id = :id LIMIT 1');
        $st->execute(['id' => $claimId]);
        $s = (string) ($st->fetchColumn() ?: '');
    } catch (Throwable $e) {
        return 'pending';
    }
    return ($s === 'verified' || $s === 'posted') ? 'verified' : 'pending';
}

// একটা দাবির অবস্থা পাতা থেকে দেখে নেওয়ার চাবি (pay-status.php) — 🔴 আইডি
// অনুমান করে অন্যের দাবির অবস্থা পড়া আটকাতে, পেমেন্ট লিংকের মতোই HMAC
function pclaim_token(int $claimId): string
{
    $secret = pay_link_secret();
    return ($secret === '' || $claimId <= 0) ? '' : substr(hash_hmac('sha256', 'claim:' . $claimId, $secret), 0, 20);
}

function pclaim_token_valid(int $claimId, string $token): bool
{
    $want = pclaim_token($claimId);
    return $want !== '' && $token !== '' && hash_equals($want, $token);
}

/* ────────────────────────────────────────────────────────────────────────────
 * 💬 "মিলছে না? সরাসরি জানান" — WhatsApp বোতাম
 * 🔴 নম্বরটা `contact_whatsapp` সেটিং থেকেই (ফুটারের ভাসমান বোতামের সাথে এক),
 *    আর `normalize_bd_whatsapp()` দিয়ে যাচাই — ভুল নম্বরে বোতামই দেখায় না।
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_whatsapp_url(array $ctx = []): string
{
    $wa = normalize_bd_whatsapp(get_setting('contact_whatsapp'));
    if ($wa === '') {
        return '';
    }
    $lines = ['পেমেন্ট যাচাই নিয়ে সাহায্য দরকার।'];
    if (!empty($ctx['ref'])) {
        $lines[] = 'রেজিস্ট্রেশন নম্বর: #' . (int) $ctx['ref'];
    }
    if (!empty($ctx['item'])) {
        $lines[] = 'কোর্স: ' . $ctx['item'];
    }
    if (!empty($ctx['phone'])) {
        $lines[] = 'মোবাইল: ' . $ctx['phone'];
    }
    if (!empty($ctx['trxid'])) {
        $lines[] = 'TrxID: ' . $ctx['trxid'];
    }
    return 'https://wa.me/' . $wa . '?text=' . rawurlencode(implode("\n", $lines));
}

/* ────────────────────────────────────────────────────────────────────────────
 * 🔎 "প্রায় মিলেছে" ইঙ্গিত — অ্যাডমিন-কিউয়ের জন্য  (২০২৬-১০-০৬)
 *
 * 🔴🔴 শুধু **দেখানোর** জন্য — অটো-অনুমোদনে এটা কখনো ব্যবহার করা যাবে না।
 *      টাকার হিসাবে O↔0 / I↔1 অনুমান করা নিষিদ্ধ (`psms_trx_norm()` হুবহু রাখে);
 *      `psms_trx_loose()` আছে ঠিক এই একটাই কাজের জন্য।
 *
 * কেন দরকার (২০২৬-১০-০৬ এ ইউজারের প্রথম আসল টেস্টেই ধরা পড়েছে): অভিভাবক SMS
 * দেখে TrxID টাইপ করেন, আর `DJ69I7LWRJ`-এর বড় হাতের **I** প্রায় সব ফন্টে
 * **1**-এর মতো দেখায় — তিনি লিখলেন `DJ6917LWRJ`। হুবহু না মেলায় দাবিটা
 * "⏳ যাচাই চলছে"-তেই বসে রইল, অথচ টাকাটা সত্যিই এসেছে — আর অ্যাডমিনের পক্ষে
 * দুই তালিকা চোখে মিলিয়ে ধরা প্রায় অসম্ভব।
 *
 * 🔑 **পড়া যায়নি এমন বার্তাও খোঁজা হয়** — ঐ টেস্টে বার্তাটা কোনো ছাঁচে মেলেনি
 *    (ব্যাংক থেকে Add Money), তাই `trxid_norm` খালিই ছিল; কাঁচা লেখার ভেতরে
 *    খুঁজলে তবেই পাওয়া যায়। এই অংশটা সরাবেন না।
 *
 * ফেরত: [claim_id => [ ['sms' => <row>, 'why' => 'loose'|'raw'], … ], …]
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_near_matches(PDO $db, array $claims, int $scan = 200): array
{
    // যেসব দাবি এখনো কোনো SMS-এর সাথে জোড়া লাগেনি, শুধু সেগুলোই
    $want = [];
    foreach ($claims as $c) {
        if (!empty($c['matched_sms_id'])) {
            continue;
        }
        $key = psms_trx_loose((string) ($c['trxid_norm'] ?? ''));
        if ($key !== '' && strlen($key) >= PCLAIM_MIN_TRX) {
            $want[(int) $c['id']] = $key;
        }
    }
    if (!$want) {
        return [];
    }

    try {
        $st = $db->prepare('SELECT * FROM payment_sms WHERE claim_id IS NULL
                            ORDER BY id DESC LIMIT ' . max(1, min(500, $scan)));
        $st->execute();
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }

    $out = [];
    foreach ($rows as $sms) {
        $exact = psms_trx_loose((string) ($sms['trxid_norm'] ?? ''));
        $body  = psms_trx_loose((string) ($sms['raw_text'] ?? ''));
        foreach ($want as $cid => $key) {
            if ($exact !== '' && $exact === $key) {
                $out[$cid][] = ['sms' => $sms, 'why' => 'loose'];
            } elseif ($body !== '' && strpos($body, $key) !== false) {
                $out[$cid][] = ['sms' => $sms, 'why' => 'raw'];
            }
        }
    }

    // শক্ত মিল আগে, আর দাবিপ্রতি সর্বোচ্চ ৩টা (তালিকা যেন ভরে না যায়)
    foreach ($out as $cid => $list) {
        usort($list, static fn($a, $b) => ($a['why'] === 'loose' ? 0 : 1) <=> ($b['why'] === 'loose' ? 0 : 1));
        $out[$cid] = array_slice($list, 0, 3);
    }
    return $out;
}

/* ────────────────────────────────────────────────────────────────────────────
 * 🔗 "মিলেছে কিন্তু গরমিল আছে" — দাবির সাথে যে বার্তাটা মিলেছিল  (২০২৬-১০-০৬)
 *
 * `pclaim_link()` TrxID মিলে গেলে `matched_sms_id` **সবসময়** বসায়, কিন্তু
 * `payment_sms.claim_id` শুধু **নিশ্চিত** হলে। অর্থাৎ দুটো শর্তের একটা ফেল
 * করলে (সবচেয়ে সাধারণ কারণ: প্রেরক বিশ্বস্ত নয়) দাবিটা "⏳ যাচাই চলছে"-তেই থাকে আর
 * বার্তাটা "দাবি হয়নি এমন টাকা" তালিকায় পড়ে থাকে — অ্যাডমিনের পক্ষে **কোন
 * বার্তাটার কথা বলা হচ্ছে সেটা বোঝার উপায় ছিল না**, আর হাতে "মিলিয়ে দিলাম"
 * চাপলে বার্তাটা অদাবিকৃতই থেকে যেত (এক টাকা দুইবার গোনার ঝুঁকি)।
 *
 * এই হেল্পার ঐ বার্তাটা ফিরিয়ে আনে, যাতে ইনবক্সে পাশাপাশি দেখানো যায় ও
 * অনুমোদনের সময় `sms_id` সহ জোড়া লাগানো যায়।
 * ফেরত: [claim_id => <payment_sms row>, …]
 * ──────────────────────────────────────────────────────────────────────────── */
function pclaim_matched_sms(PDO $db, array $claims): array
{
    $ids = [];
    foreach ($claims as $c) {
        $sid = (int) ($c['matched_sms_id'] ?? 0);
        if ($sid > 0) {
            $ids[$sid] = $sid;
        }
    }
    if (!$ids) {
        return [];
    }
    try {
        // 🔴 আইডিগুলো int-কাস্ট করে সরাসরি SQL-এ (IN-এ প্লেসহোল্ডারের সংখ্যা
        //    বদলায়, আর এগুলো DB থেকেই আসা সংখ্যা — ইউজার-ইনপুট নয়)
        $rows = $db->query('SELECT * FROM payment_sms WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $byId = [];
    foreach ($rows as $r) {
        $byId[(int) $r['id']] = $r;
    }
    $out = [];
    foreach ($claims as $c) {
        $sid = (int) ($c['matched_sms_id'] ?? 0);
        if ($sid > 0 && isset($byId[$sid])) {
            $out[(int) $c['id']] = $byId[$sid];
        }
    }
    return $out;
}
