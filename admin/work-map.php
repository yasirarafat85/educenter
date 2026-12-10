<?php
// ─────────────────────────────────────────────────────────────────────────────
// 🧭 কাজের ম্যাপ (২০২৬-১২-০৯) — "কোন কাজের জন্য কোন পাতা", কাজ ধরে সাজানো।
//
// কেন: মেনু অনেক বেড়েছে; ইউজার মনে রাখতে পারছেন না কোথায় কী (ইউজারের চাওয়া)।
// "সব মেনু" (menu.php) পাতার **নাম** ধরে সাজানো; এই পাতা **কাজ** ধরে — "টাকা এসেছে,
// এখন কী করব?" → ধাপে ধাপে কোন পাতায় যেতে হবে, আর সেটা সাইডবারের কোন মেনুতে।
// সাথে একজন শিক্ষার্থীর পুরো যাত্রার ছবি (রেজিস্ট্রেশন → টাকা → কনফার্ম → গ্রুপ → পার্সেল → হিসাব)।
//
// 🔴🔴 এই পাতা কিছুই লেখে না — কোনো POST/DB-লেখা নেই, কোনো ডেটাও দেখায় না, শুধু লিংক।
//    তাই admin_always_allowed_pages()-এ। অনুমতিহীন পাতা লিংক হয় না (ধূসর লেখা)।
// 🔴 "কোন মেনুতে" লেখাটা হাতে লেখা নয় — admin_nav_groups() + admin_nav_locate() থেকে,
//    তাই মেনু বদলালে এটাও নিজে বদলায়। নতুন কাজ যোগ করতে শুধু $wmTasks-এ একটা এন্ট্রি।
// স্টাইল নিচের <style>-এ সাধারণ CSS — Tailwind রিবিল্ড ও মাইগ্রেশন লাগে না।
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/nav.php';
admin_require_login();

$pageTitle = 'কাজের ম্যাপ';
$wmGroups  = admin_nav_groups();

// পাতা → [লিংক করা যাবে?, "মেনু → পাতা" লেখা]
function wm_page(array $groups, string $href): array
{
    $file   = (string) parse_url($href, PHP_URL_PATH);
    $entity = '';
    $q      = (string) parse_url($href, PHP_URL_QUERY);
    if ($q !== '') { parse_str($q, $qs); $entity = (string) ($qs['entity'] ?? ''); }

    if ($file === 'manage.php') {
        $ok = $entity !== '' && admin_can('content:' . $entity);
    } else {
        $ok = admin_can_page($file);
    }
    $where = '';
    $loc   = admin_nav_locate($groups, $file, $entity);
    if ($loc) {
        [$gi, $key] = $loc;
        $g = $groups[$gi];
        foreach ($g['items'] as $it) {
            if ($it['key'] === $key) {
                $sec   = trim((string) preg_replace('/^\S+\s/u', '', $g['section']));
                $where = $sec === $it['label'] ? $sec : $sec . ' → ' . $it['label'];
                break;
            }
        }
    }
    return [$ok, $where];
}

// কাজের তালিকা: [দল, শিরোনাম, খোঁজার বাড়তি শব্দ, [[পাতা, কী করবেন], …]]
$wmTasks = [
    ['রোজকার কাজ', '👤 কেউ ফোন করেছেন — তাঁর সব তথ্য এক নজরে দেখব', 'প্রোফাইল ফোন নম্বর অভিভাবক শিক্ষার্থী সব তথ্য', [
        ['student.php', 'মোবাইল নম্বর লিখে "দেখুন" চাপুন — অর্ডার, বাকি টাকা, পার্সেল, গ্রুপ, রিপোর্ট, করণীয় ও বার্তা সব এক পাতায়।'],
    ]],
    ['রোজকার কাজ', '📚 কেউ PDF বই কিনেছেন — বই পাঠাব', 'ডিজিটাল বই pdf ইমেইল ebook', [
        ['registrations.php?status=pending', 'TrxID যাচাই হলে নিজেই কনফার্ম হয়ে বই চলে যায়; না হলে অর্ডারটা কনফার্ম করুন — কনফার্ম করলেই ইমেইলে লিংক যায়।'],
        ['ebooks.php?f=todo', '"এখনো পাঠানো হয়নি" দেখুন — ইমেইল না থাকলে "WhatsApp-এ পাঠান" চাপুন।'],
    ]],
    ['রোজকার কাজ', '📥 নতুন রেজিস্ট্রেশন এসেছে — ভর্তি নিশ্চিত করব', 'অর্ডার কনফার্ম pending নতুন ভর্তি', [
        ['registrations.php?status=pending', 'উপরে "পেন্ডিং" কার্ড চাপুন, অর্ডার দেখে স্ট্যাটাস "কনফার্ম" করুন (অনেকগুলো হলে টিক দিয়ে একসাথে)।'],
    ]],
    ['রোজকার কাজ', '💰 অভিভাবক bKash/নগদে টাকা পাঠিয়ে TrxID দিয়েছেন', 'টাকা পেমেন্ট বিকাশ নগদ trxid sms যাচাই', [
        ['payment-inbox.php', 'যাচাই হওয়া দাবির পাশে "💰 খাতায় বসান" চাপুন (চাইলে "সবগুলো একসাথে")। টাকা খাতায় ও আয়ে নিজে থেকে বসে।'],
        ['registrations.php', 'দরকার হলে অর্ডারের "টাকা" চিপ খুলে মিলিয়ে নিন কত জমা, কত বাকি।'],
    ]],
    ['রোজকার কাজ', '💵 হাতে/ক্যাশে বা অন্যভাবে টাকা পেয়েছি', 'টাকা জমা ক্যাশ নগদ হাতে', [
        ['registrations.php', 'অর্ডারের সারিতে "টাকা" চিপ চাপুন → উপরে "💰 নতুন টাকা জমা নিন" ঘরে অঙ্ক লিখে "✅ জমা বসান"।'],
        ['month-work.php', 'অথবা এখানে কোর্স-ব্যাচ ও মাস বেছে সারির ঘরে অঙ্ক লিখে ✅ চাপুন — একই কাজ।'],
    ]],
    ['রোজকার কাজ', '👥 ফেসবুক/মেসেঞ্জার গ্রুপে যোগ করব', 'গ্রুপ group messenger facebook যোগ টিক', [
        ['registrations.php', 'অর্ডারের সারিতে F (ফেসবুক) / M (মেসেঞ্জার) বৃত্তে টিক দিন — যোগ করার পর।'],
        ['group-match.php', 'কে বাদ পড়েছেন জানতে গ্রুপের মেম্বার লিস্টের স্ক্রিনশট দিন — "রেজিস্ট্রেশন আছে, গ্রুপে নেই" তালিকা পাবেন।'],
    ]],
    ['রোজকার কাজ', '💬 ফেসবুকের মেসেজ/কমেন্টের উত্তর দেব', 'facebook messenger মেসেজ কমেন্ট উত্তর inbox', [
        ['meta-inbox.php?tab=messages', 'মেসেজ বা কমেন্ট খুলে নিচে উত্তর লিখে "পাঠান"। AI বা নিয়মের প্রস্তাব থাকলে এক চাপে বসানো যায়।'],
        ['meta-knowledge.php?tab=rules', 'একই প্রশ্ন বারবার এলে এখানে নিয়ম/প্রশ্নোত্তর লিখে রাখুন — পরেরবার নিজে থেকে উত্তর হবে।'],
    ]],
    ['রোজকার কাজ', '📝 কেউ বললেন ঠিকানা বদল / টাকা পরে দেবেন / পার্সেল পরে যাবে', 'করণীয় ঠিকানা পরে মনে রাখা', [
        ['tasks.php#tasksAddForm', 'এখানে লিখে রাখুন; কাজটা হয়ে গেলে "✅ হয়ে গেছে" টিক দিন।'],
    ]],
    ['রোজকার কাজ', '✉️ ওয়েবসাইটের "যোগাযোগ করুন" থেকে কেউ প্রশ্ন পাঠিয়েছেন', 'যোগাযোগ বার্তা প্রশ্ন contact', [
        ['contact-messages.php?status=new', 'পড়ে 📞 কল বা 💬 WhatsApp বোতামে উত্তর দিন, তারপর "✓ দেখা হয়েছে"।'],
    ]],
    ['রোজকার কাজ', '🤖 এক নজরে — আজ কী কী বাকি আছে?', 'বাকি এজেন্ট রিপোর্ট সব কাজ', [
        ['agent.php', 'পুরো প্যানেল খুঁজে বাকি/ভুল কাজের তালিকা দেয়; উপর থেকে একটা একটা করে সারুন।'],
        ['index.php', 'ড্যাশবোর্ডের "আজ কী করতে হবে" কার্ডগুলোও একই কাজ দেখায়।'],
    ]],

    ['প্রতি মাসের কাজ', '📦 এই মাসের পার্সেল পাঠাব', 'পার্সেল কুরিয়ার মাস পাঠানো parcel', [
        ['month-work.php', 'কোর্স-ব্যাচ ও মাস বেছে দেখুন কার পার্সেল বাকি, কার টাকা বাকি।'],
        ['course-parcel.php', 'মাসের ট্যাব খুলে প্রতিজন "যাবে" বা "না এই মাসে" ঠিক করে "সেভ" বা "কুরিয়ারে পাঠান"।'],
        ['parcel-labels.php', 'লেবেল প্রিন্ট করে পার্সেলের গায়ে লাগান।'],
        ['courier.php', 'পাঠানো চালানগুলো দেখুন, ব্যর্থ হলে আবার পাঠান।'],
    ]],
    ['প্রতি মাসের কাজ', '💸 কার কত টাকা বাকি দেখব', 'বাকি due ডিউ টাকা', [
        ['registrations.php?due=1', 'উপরের "মোট বাকি" কার্ড চাপুন — যাঁদের বাকি আছে শুধু তাঁরা, বেশি বাকি আগে।'],
        ['month-work.php', 'নির্দিষ্ট ব্যাচের এই মাসের বাকি দেখতে এখানে।'],
    ]],
    ['প্রতি মাসের কাজ', '🧾 খরচ লিখব / লাভ-ক্ষতি দেখব', 'খরচ আয় লাভ ক্ষতি হিসাব finance', [
        ['expenses.php#expCategory', 'খরচ যোগ করুন (কোন কোর্সের খরচ সেটাও বেছে দিতে পারেন)।'],
        ['finance.php', 'মোট আয়, খরচ, লাভ আর কোর্স-ব্যাচ অনুযায়ী লাভ-ক্ষতি।'],
        ['income.php', 'আয়ের তালিকা — অর্ডারের আয় খাতায় টাকা বসালেই নিজে থেকে আসে।'],
    ]],
    ['প্রতি মাসের কাজ', '📄 শিক্ষার্থীর রিপোর্ট কার্ড দেব', 'রিপোর্ট ফলাফল pdf', [
        ['reports.php', 'ব্যাচ ও শিক্ষার্থী বেছে PDF আপলোড করুন — অভিভাবক নিজের অ্যাকাউন্টে দেখবেন।'],
    ]],

    ['মাঝেমধ্যের কাজ', '🎓 নতুন কোর্স বা নতুন ব্যাচ খুলব', 'কোর্স ব্যাচ নতুন দাম ভর্তি খোলা', [
        ['manage.php?entity=courses', 'কোর্স যোগ করুন (বা আগেরটা রাখুন), তারপর কোর্সের "ব্যাচ" বোতামে ঢুকুন।'],
        ['course-batches.php', 'ব্যাচের দাম, টাকার ছক, ছবি, গ্রুপ লিংক আর "রেজিস্ট্রেশন খোলা" ঠিক করুন।'],
        ['course-interests.php?status=new', 'যাঁরা আগ্রহ জানিয়েছিলেন তাঁদের WhatsApp-এ খবর দিন।'],
    ]],
    ['মাঝেমধ্যের কাজ', '🔑 ভর্তি বন্ধ, কিন্তু একজনকে ভর্তি করাতে হবে', 'বিশেষ লিংক গোপন রেজিস্ট্রেশন বন্ধ', [
        ['manage.php?entity=courses', 'কোর্সের "ব্যাচ" বোতামে ঢুকুন।'],
        ['course-batches.php', 'ঐ ব্যাচের "🔑 বিশেষ লিংক" তৈরি করে কপি করে তাঁকে পাঠান।'],
    ]],
    ['মাঝেমধ্যের কাজ', '📣 পুরনো সবাইকে / আগ্রহীদের খবর দেব', 'whatsapp খবর প্রচার বার্তা', [
        ['wa-send.php', 'বার্তা লিখে কাকে পাঠাবেন বেছে নিন, তারপর "▶ পরের জন" চেপে একজন একজন করে।'],
    ]],
    ['মাঝেমধ্যের কাজ', '👪 অভিভাবকের অ্যাকাউন্ট অনুমোদন', 'অভিভাবক অ্যাকাউন্ট লগইন approve পাসওয়ার্ড', [
        ['users.php?status=pending', '"অপেক্ষমাণ" অ্যাকাউন্টে ✓ approve দিন; পাসওয়ার্ড ভুলে গেলে রিসেট।'],
    ]],
    ['মাঝেমধ্যের কাজ', '✍️ সাইটের নোটিশ / ছবি / লেখা বদলাব', 'নোটিশ গ্যালারি সেটিংস সাইট লেখা', [
        ['manage.php?entity=notices&action=form', 'নোটিশ যোগ বা বন্ধ করুন।'],
        ['manage.php?entity=gallery', 'গ্যালারির ছবি।'],
        ['settings.php', 'ফোন নম্বর, রঙ, About পেজ — সাইটের সাধারণ লেখা ও সুইচ।'],
    ]],
    ['মাঝেমধ্যের কাজ', '👩‍💼 নতুন স্টাফকে কিছু কাজের অনুমতি দেব', 'মডারেটর স্টাফ টিম অনুমতি', [
        ['team.php', 'স্টাফের অ্যাকাউন্ট বানিয়ে শুধু দরকারি কাজে টিক দিন।'],
    ]],

    ['সমস্যা হলে', '⚠️ নতুন কিছু দেখাচ্ছে না / কাজ করছে না', 'সমস্যা sql মাইগ্রেশন চলছে না', [
        ['system-check.php', 'কোন SQL এখনো চালানো হয়নি দেখায় — কপি করে phpMyAdmin-এ চালান।'],
    ]],
    ['সমস্যা হলে', '🗑️ ভুলে কিছু ডিলিট করে ফেলেছি', 'ডিলিট ফেরত রিস্টোর আর্কাইভ', [
        ['archive.php', 'এখান থেকে হুবহু ফিরিয়ে আনুন।'],
    ]],
    ['সমস্যা হলে', '🧮 আয়ের হিসাব মিলছে না', 'আয় ভুল মেলানো খাতা', [
        ['income-fix.php', 'যেসব অর্ডারে আয় আর খাতা মেলে না সেগুলোর তালিকা — আসল অঙ্ক লিখে ঠিক করুন।'],
    ]],
    ['সমস্যা হলে', '📵 টাকার SMS আসছে না / যাচাই হচ্ছে না', 'sms ফোন macrodroid আসছে না', [
        ['payment-inbox.php', 'উপরে দেখুন ফোন শেষ কখন SMS পাঠিয়েছে; লাল হলে ফোন/অ্যাপ চালু আছে কিনা দেখুন।'],
        ['sms-patterns.php', 'বার্তার লেখা বদলে গেলে এখানে নতুন ছাঁচ শেখান।'],
    ]],
    ['সমস্যা হলে', '💾 সব তথ্যের ব্যাকআপ রাখব', 'ব্যাকআপ backup ডাউনলোড', [
        ['backup.php', 'ডাটাবেস ও ফাইল নামিয়ে রাখুন।'],
    ]],
];

// একজন শিক্ষার্থীর যাত্রা — [শিরোনাম, ব্যাখ্যা, [পাতা…]]
$wmFlow = [
    ['🌐 রেজিস্ট্রেশন', 'অভিভাবক ওয়েবসাইটে ফর্ম পূরণ করেন — অর্ডার "পেন্ডিং" হয়ে আসে।', ['registrations.php']],
    ['💰 টাকা', 'bKash/নগদের SMS মিলিয়ে বা হাতে — টাকা অর্ডারের খাতায় জমা হয়।', ['payment-inbox.php', 'registrations.php']],
    ['✅ কনফার্ম', 'অর্ডার "কনফার্ম" করলে ভর্তি নিশ্চিত।', ['registrations.php']],
    ['👥 গ্রুপ', 'ফেসবুক/মেসেঞ্জার গ্রুপে যোগ করে টিক দিন।', ['registrations.php', 'group-match.php']],
    ['📦 প্রতি মাসে পার্সেল', 'মাস ধরে পার্সেল ঠিক করে কুরিয়ারে পাঠান, কালেকশনের টাকাও খাতায়।', ['month-work.php', 'course-parcel.php', 'courier.php']],
    ['📊 হিসাব', 'খাতার জমা থেকেই আয় নিজে বসে; খরচ লিখলে লাভ-ক্ষতি দেখা যায়।', ['finance.php', 'expenses.php']],
];

// মেনু → এক লাইনে কী কাজে লাগে
$wmHubNotes = [
    'home'     => 'শুরু — সারাংশ, বাকি কাজ (এজেন্ট), সব মেনু, এই ম্যাপ।',
    'orders'   => 'রেজিস্ট্রেশন/অর্ডার, এই মাসের কাজ, করণীয়, আগ্রহ।',
    'parcel'   => 'মাসের পার্সেল, লেবেল, কুরিয়ারে পাঠানো, গ্রুপ মেলানো।',
    'money'    => 'টাকা আসা (SMS), আয় মেলানো, আয়, খরচ, লাভ-ক্ষতি।',
    'parents'  => 'অভিভাবকের অ্যাকাউন্ট, অনুরোধ, যোগাযোগ, WhatsApp খবর, রিপোর্ট।',
    'facebook' => 'ফেসবুক পেইজের মেসেজ-কমেন্ট ও অটো/AI উত্তর।',
    'content'  => 'সাইটে যা দেখায় — কোর্স, ওয়ার্কশিট, নোটিশ, গ্যালারি…',
    'logs'     => 'কে কবে কী করেছে / এসেছে তার রেকর্ড।',
    'settings' => 'সাইট সেটিংস, পেমেন্ট নম্বর, স্টাফ, ব্যাকআপ, সিস্টেম চেক।',
    'account'  => 'নিজের পাসওয়ার্ড ও ফিঙ্গারপ্রিন্ট।',
];

$wmCache = [];
$wmLink = function (string $href) use ($wmGroups, &$wmCache): array {
    return $wmCache[$href] ??= wm_page($wmGroups, $href);
};
$wmLabel = function (string $href) use ($wmGroups): string {
    $file = (string) parse_url($href, PHP_URL_PATH);
    $q = (string) parse_url($href, PHP_URL_QUERY);
    $entity = '';
    if ($q !== '') { parse_str($q, $qs); $entity = (string) ($qs['entity'] ?? ''); }
    $loc = admin_nav_locate($wmGroups, $file, $entity);
    if ($loc) {
        foreach ($wmGroups[$loc[0]]['items'] as $it) {
            if ($it['key'] === $loc[1]) {
                return $file === 'course-batches.php' ? 'কোর্স ব্যাচ' : $it['label'];
            }
        }
    }
    return $file === 'course-batches.php' ? 'কোর্স ব্যাচ' : $file;
};

require __DIR__ . '/includes/layout-top.php';
?>
<style>
    .wm-sec-title { font-size: 13px; font-weight: 800; color: rgb(var(--c-text-muted)); margin: 22px 0 10px; letter-spacing: .02em; }
    .wm-search { width: 100%; max-width: 560px; padding: 12px 14px; font-size: 16px; border: 1px solid rgb(var(--c-border)); border-radius: 12px; background: rgb(var(--c-surface)); color: rgb(var(--c-text)); }
    .wm-flow { display: flex; flex-wrap: wrap; align-items: stretch; gap: 6px; }
    .wm-step { flex: 1 1 140px; min-width: 0; border: 1px solid rgb(var(--c-border)); border-radius: 14px; padding: 10px 12px; position: relative; }
    .wm-step b { display: block; font-size: 14px; color: rgb(var(--c-text)); }
    .wm-step p { font-size: 12px; color: rgb(var(--c-text-muted)); line-height: 1.6; margin: 4px 0 6px; }
    .wm-arrow { align-self: center; color: rgb(var(--c-primary)); font-weight: 900; font-size: 18px; }
    .wm-chip { display: inline-block; font-size: 11.5px; padding: 2px 8px; margin: 2px 2px 0 0; border-radius: 9999px; background: rgb(var(--c-primary) / .1); color: rgb(var(--c-primary)); text-decoration: none; font-weight: 700; }
    .wm-chip.off { background: rgb(var(--c-surface-2)); color: rgb(var(--c-text-muted)); }
    .wm-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 12px; }
    .wm-card { border-radius: 16px; padding: 14px 16px; min-width: 0; }
    .wm-card h3 { font-size: 15px; font-weight: 800; color: rgb(var(--c-text)); margin-bottom: 8px; line-height: 1.5; }
    .wm-card ol { list-style: none; padding: 0; margin: 0; }
    .wm-card li { display: flex; gap: 8px; margin-top: 8px; min-width: 0; }
    .wm-n { flex: 0 0 22px; height: 22px; border-radius: 9999px; background: rgb(var(--c-primary)); color: #fff; font-size: 12px; font-weight: 800; display: flex; align-items: center; justify-content: center; margin-top: 2px; }
    .wm-li { min-width: 0; font-size: 13px; line-height: 1.65; color: rgb(var(--c-text)); overflow-wrap: anywhere; }
    .wm-li a.wm-go { font-weight: 800; color: rgb(var(--c-primary)); text-decoration: none; }
    .wm-li a.wm-go:hover { text-decoration: underline; }
    .wm-where { display: block; font-size: 11.5px; color: rgb(var(--c-text-muted)); }
    .wm-start { display: flex; align-items: center; justify-content: center; min-height: 44px; margin-top: 12px; padding: 8px 12px; border-radius: 12px; background: rgb(var(--c-primary)); color: #fff; font-weight: 800; font-size: 14px; text-decoration: none; text-align: center; line-height: 1.4; }
    .wm-start:hover { filter: brightness(1.08); }
    .wm-hubs { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 8px; }
    .wm-hub { border-radius: 12px; padding: 10px 12px; font-size: 13px; line-height: 1.6; min-width: 0; }
    .wm-hub b { color: rgb(var(--c-text)); }
    .wm-hub span { color: rgb(var(--c-text-muted)); }
    .wm-empty { display: none; padding: 16px; color: rgb(var(--c-text-muted)); }
    @media screen and (max-width: 640px) {
        .wm-arrow { flex: 0 0 100%; text-align: center; transform: rotate(90deg); line-height: 1; }
        .wm-step { flex: 1 1 100%; }
        .wm-grid { grid-template-columns: 1fr; }
    }
</style>

<div class="bg-white rounded-2xl shadow p-5 sm:p-6 mb-4">
    <h1 class="text-xl sm:text-2xl font-black text-gray-800 mb-1 flex items-center gap-2"><i data-lucide="map" class="w-6 h-6 text-indigo-600"></i> কাজের ম্যাপ</h1>
    <p class="text-gray-500 text-sm">কোন কাজের জন্য কোন পাতা — কাজ ধরে সাজানো। নিচে লিখে খুঁজুন ("টাকা", "পার্সেল", "গ্রুপ"…), তারপর ধাপগুলো মেনে চলুন। প্রতিটা কার্ডের "▶ কাজটা শুরু করুন" চাপলে সরাসরি কাজের জায়গাটা খোলে (দরকারি ছাঁকনি বসানো অবস্থায়), আর নীল লেখায় চাপলে ঐ ধাপের পাতা, নিচের ছোট লেখা বলে দেয় সাইডবারের কোন মেনুতে আছে।</p>
    <input type="text" id="wmSearch" class="wm-search mt-4" placeholder="কী করতে চান? যেমন: টাকা, পার্সেল, গ্রুপ, নোটিশ…" autocomplete="off" aria-label="কাজ খুঁজুন">
</div>

<div id="wmFlowBox">
    <div class="wm-sec-title">🧭 একজন শিক্ষার্থীর পুরো যাত্রা — কোন ধাপে কোন পাতা</div>
    <div class="bg-white rounded-2xl shadow p-4">
        <div class="wm-flow">
            <?php foreach ($wmFlow as $i => [$t, $d, $pages]): ?>
                <?php if ($i > 0): ?><span class="wm-arrow" aria-hidden="true">→</span><?php endif; ?>
                <div class="wm-step">
                    <b><?= e($t) ?></b>
                    <p><?= e($d) ?></p>
                    <?php foreach ($pages as $pg): [$ok] = $wmLink($pg); ?>
                        <?php if ($ok): ?><a class="wm-chip" href="<?= e($pg) ?>"><?= e($wmLabel($pg)) ?></a><?php else: ?><span class="wm-chip off"><?= e($wmLabel($pg)) ?></span><?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php
$wmBySec = [];
foreach ($wmTasks as $t) { $wmBySec[$t[0]][] = $t; }
foreach ($wmBySec as $sec => $tasks): ?>
<section data-wm-sec>
    <div class="wm-sec-title"><?= e($sec) ?></div>
    <div class="wm-grid">
        <?php foreach ($tasks as [$_s, $title, $kw, $steps]):
            $hay = $title . ' ' . $kw;
            foreach ($steps as $st) { $hay .= ' ' . $st[1] . ' ' . $wmLabel($st[0]); }
        ?>
        <div class="wm-card bg-white shadow" data-wm="<?= e(mb_strtolower($hay)) ?>">
            <h3><?= e($title) ?></h3>
            <ol>
                <?php foreach ($steps as $n => [$pg, $what]): [$ok, $where] = $wmLink($pg); ?>
                <li>
                    <span class="wm-n"><?= $n + 1 ?></span>
                    <span class="wm-li">
                        <?php if ($ok): ?>
                            <a class="wm-go" href="<?= e($pg) ?>"><?= e($wmLabel($pg)) ?></a> —
                        <?php else: ?>
                            <b><?= e($wmLabel($pg)) ?></b> <span class="wm-where" style="display:inline">(আপনার অনুমতি নেই)</span> —
                        <?php endif; ?>
                        <?= e($what) ?>
                        <?php if ($where !== ''): ?><span class="wm-where">📍 মেনু: <?= e($where) ?></span><?php endif; ?>
                    </span>
                </li>
                <?php endforeach; ?>
            </ol>
            <?php [$goOk] = $wmLink($steps[0][0]); if ($goOk): ?>
            <a class="wm-start" href="<?= e($steps[0][0]) ?>">▶ কাজটা শুরু করুন — <?= e($wmLabel($steps[0][0])) ?></a>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>

<p class="wm-empty" id="wmEmpty">কিছু মিলল না। অন্য শব্দ লিখে দেখুন, অথবা <a href="menu.php" class="text-indigo-600 font-bold">সব মেনু</a> খুলুন।</p>

<div id="wmHubBox">
    <div class="wm-sec-title">🗂️ সাইডবারের কোন মেনুতে কী কাজ</div>
    <div class="wm-hubs">
        <?php foreach ($wmGroups as $g):
            if (empty($g['items'])) { continue; }
            $note = $wmHubNotes[$g['hub'] ?? ''] ?? '';
        ?>
        <div class="wm-hub bg-white shadow"><b><?= e($g['section']) ?></b><?php if ($note !== ''): ?><br><span><?= e($note) ?></span><?php endif; ?></div>
        <?php endforeach; ?>
    </div>
</div>

<script>
(function () {
    var box = document.getElementById('wmSearch');
    if (!box) { return; }
    var cards = [].slice.call(document.querySelectorAll('[data-wm]'));
    var secs  = [].slice.call(document.querySelectorAll('[data-wm-sec]'));
    var extra = [document.getElementById('wmFlowBox'), document.getElementById('wmHubBox')];
    var empty = document.getElementById('wmEmpty');
    function apply() {
        var words = box.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        var any = false;
        cards.forEach(function (c) {
            var h = c.getAttribute('data-wm') || '';
            var hit = words.every(function (w) { return h.indexOf(w) !== -1; });
            c.style.display = hit ? '' : 'none';
            if (hit) { any = true; }
        });
        secs.forEach(function (s) {
            var vis = [].some.call(s.querySelectorAll('[data-wm]'), function (c) { return c.style.display !== 'none'; });
            s.style.display = vis ? '' : 'none';
        });
        extra.forEach(function (x) { if (x) { x.style.display = words.length ? 'none' : ''; } });
        empty.style.display = any ? 'none' : 'block';
    }
    box.addEventListener('input', apply);
    box.addEventListener('keydown', function (e) { if (e.key === 'Escape') { box.value = ''; apply(); } });
})();
</script>

<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
