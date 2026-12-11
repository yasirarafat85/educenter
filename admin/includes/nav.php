<?php
// ── সাইডবার নেভিগেশন: লিংকের তালিকা (ডেটা) + ⭐ "প্রিয়" পিন ব্যবস্থাপনা
//
// কেন ডেটা-চালিত (২০২৬-০৯-২৩): আগে প্রতিটা লিংক layout-top.php-এ হাতে লেখা <a> ছিল, তাই
// "বেশি দরকারি লিংক উপরে তুলুন" বানানো যেত না। এখন একটা অ্যারে থেকে রেন্ডার হয় — ফলে পিন করা
// লিংকগুলো উপরে "⭐ প্রিয়" সেকশনে তুলে দেওয়া যায়।
//
// 🔴 নতুন অ্যাডমিন পেজ যোগ করলে এখানেই একটা এন্ট্রি যোগ করুন (layout-top.php-এ নয়) — সাথে
// permissions.php-এর ম্যাপ/সেকশনও (নাহলে গার্ড fail-closed করে পেজটা আটকে দেবে)।
//
// 🔴 পিন কোথায় সেভ হয়: `settings` টেবিলে `admin_nav_pins_<admin_id>` কী-তে JSON array।
// ইচ্ছাকৃতভাবে localStorage নয় — ইউজার ফোন ও পিসি দুটোতেই কাজ করেন, পিন দুই জায়গায় এক থাকা চাই।
// `settings` আগে থেকেই key-value টেবিল বলে **কোনো DB মাইগ্রেশন লাগে না**।

require_once __DIR__ . '/entities.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/tasks.php'; // task_feature_ready() — 📌 করণীয় ইনবক্স লিংকের গার্ড
require_once dirname(__DIR__, 2) . '/includes/meta.php'; // meta_feature_on() — 📨 ফেসবুক ইনবক্স লিংকের গার্ড
require_once dirname(__DIR__, 2) . '/includes/contact.php'; // contact_feature_ready() — 📨 যোগাযোগ বার্তা লিংকের গার্ড

// সেট করা না থাকলে এই চারটা পিন করা অবস্থায় শুরু হয় (ইউজারের নিজের বলা "রোজ যেগুলো বেশি লাগে")।
// ⚠️ খালি অ্যারে সেভ করা আর "কখনো সেভ করাই হয়নি" — দুটো আলাদা: সেটিং-কী না থাকলেই কেবল
// এই ডিফল্ট ফেরে, একবার সেভ হয়ে গেলে (এমনকি খালি হলেও) ইউজারের নিজের তালিকাই চলে।
function nav_default_pins(): array
{
    return ['registrations', 'course-parcel', 'courier', 'finance'];
}

function nav_pins_setting_key(): string
{
    return 'admin_nav_pins_' . (int) ($_SESSION['admin_id'] ?? 0);
}

function nav_pins_get(): array
{
    $raw = get_setting(nav_pins_setting_key());
    if ($raw === '') {
        return nav_default_pins();     // এখনো একবারও সাজানো হয়নি
    }
    $list = json_decode($raw, true);
    if (!is_array($list)) {
        return nav_default_pins();     // করাপ্ট মান — ডিফল্টেই ফিরে যাই, পেজ ভাঙি না
    }
    $out = [];
    foreach ($list as $k) {
        if (is_string($k) && $k !== '' && !in_array($k, $out, true)) {
            $out[] = $k;
        }
    }
    return $out;
}

function nav_pins_save(array $pins): void
{
    update_setting(nav_pins_setting_key(), json_encode(array_values($pins), JSON_UNESCAPED_UNICODE));
}

// pin / unpin / up / down — অজানা key বা অ্যাকশন নীরবে উপেক্ষা করে (কিছু ভাঙে না)
function nav_pins_apply(string $action, string $key): void
{
    $pins = nav_pins_get();
    $i    = array_search($key, $pins, true);

    if ($action === 'pin') {
        if ($i === false) { $pins[] = $key; }
    } elseif ($action === 'unpin') {
        if ($i !== false) { array_splice($pins, $i, 1); }
    } elseif (($action === 'up' || $action === 'down') && $i !== false) {
        $j = $action === 'up' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < count($pins)) {
            [$pins[$i], $pins[$j]] = [$pins[$j], $pins[$i]];
        }
    } elseif ($action === 'reset') {
        $pins = nav_default_pins();
    } else {
        return;
    }
    nav_pins_save($pins);
}

// ── সব নেভ লিংক, সেকশন অনুযায়ী সাজানো। প্রতিটা এন্ট্রি:
//    key (স্থায়ী পরিচয়, পিনে এটাই সেভ হয়) / href / file+entity (nav_active-এর জন্য) / icon / label
// শুধু সেই লিংকগুলোই থাকে যেগুলো এই অ্যাডমিন দেখার অনুমতি পান — তাই পিন দিয়ে কেউ
// লুকানো পেজে পৌঁছাতে পারে না (পিন করা key অনুমতি-তালিকায় না থাকলে এমনিতেই রেন্ডার হয় না)।
function admin_nav_groups(): array
{
    $groups  = [];
    $content = [];
    foreach (get_entities() as $navEntityKey => $navEntityConf) {
        if (admin_can('content:' . $navEntityKey)) {
            $content[] = [
                'key'    => 'manage:' . $navEntityKey,
                'href'   => 'manage.php?entity=' . rawurlencode($navEntityKey),
                'file'   => 'manage.php',
                'entity' => $navEntityKey,
                'icon'   => 'file-text',
                'label'  => $navEntityConf['label_plural'],
            ];
        }
    }

    /* ────────────────────────────────────────────────────────────────────
     * 📅 রোজকার কাজ — মাসের আসল কাজটা যে চারটা পাতায় হয় (২০২৬-১০-১৫, ধাপ ৩)
     *
     * 🔴 গোছানোটা নিছক **দেখানোর** ব্যবস্থা — প্রতিটা আইটেমের `key` ও
     *    `admin_can()` গার্ড হুবহু আগের মতোই আছে। কোনো পাতা, হ্যান্ডলার বা
     *    অনুমতি বদলায়নি; পিন করা লিংকও (`nav_pins_*`) আগের মতো উপরেই বসে
     *    (ওগুলো `key` ধরে মেলে, গ্রুপ ধরে নয়)।
     * ──────────────────────────────────────────────────────────────────── */
    $daily = [];
    // 🔴 month-work-এর গার্ড `permissions.php`-এর ম্যাপের হুবহু প্রতিধ্বনি
    //    (`['parcel', 'orders']` = যেকোনো একটা) — আগে শুধু `orders` দেখা হতো, তাই
    //    শুধু `parcel` পাওয়া মডারেটর পাতাটা খুলতে পারতেন অথচ লিংকটাই দেখতেন না।
    if (admin_can('parcel') || admin_can('orders')) {
        $daily[] = ['key' => 'month-work', 'href' => 'month-work.php', 'file' => 'month-work.php', 'icon' => 'calendar-check', 'label' => 'এই মাসের কাজ'];
    }
    // 🧩 স্টাফ-কাজ (শুধু কনফার্ম / গ্রুপে টিক) পাওয়া মডারেটরও লিংকটা দেখেন — নাহলে পাতা
    //    খোলার অনুমতি থাকলেও মেনুতে পৌঁছানোর পথ থাকত না (admin_task_opens_page = গার্ডের প্রতিধ্বনি)
    if (admin_can('orders') || admin_task_opens_page('registrations.php')) {
        $daily[] = ['key' => 'registrations', 'href' => 'registrations.php', 'file' => 'registrations.php', 'icon' => 'clipboard-list', 'label' => 'রেজিস্ট্রেশন/অর্ডার'];
    }
    if (admin_can('parcel') || admin_task_opens_page('course-parcel.php')) {
        $daily[] = ['key' => 'course-parcel', 'href' => 'course-parcel.php', 'file' => 'course-parcel.php', 'icon' => 'package-check', 'label' => 'কোর্স পার্সেল'];
    }
    // 🖨️ পার্সেল লেবেল — permissions.php-এর ম্যাপের হুবহু প্রতিধ্বনি (parcel বা orders)
    if (admin_can('parcel') || admin_can('orders')) {
        $daily[] = ['key' => 'parcel-labels', 'href' => 'parcel-labels.php', 'file' => 'parcel-labels.php', 'icon' => 'printer', 'label' => 'পার্সেল লেবেল'];
        // 📊 পার্সেল রিপোর্ট (২০২৬-১২-১০) — একই গার্ড
        $daily[] = ['key' => 'parcel-report', 'href' => 'parcel-report.php', 'file' => 'parcel-report.php', 'icon' => 'bar-chart-3', 'label' => 'পার্সেল রিপোর্ট'];
        $daily[] = ['key' => 'course-compare', 'href' => 'course-compare.php', 'file' => 'course-compare.php', 'icon' => 'git-compare', 'label' => 'কোর্স মিলিয়ে দেখা'];
    }
    if (admin_can('orders')) {
        $daily[] = ['key' => 'payment-inbox', 'href' => 'payment-inbox.php', 'file' => 'payment-inbox.php', 'icon' => 'inbox', 'label' => 'পেমেন্ট ইনবক্স'];
    }
    // 📚 ডিজিটাল বই (২০২৬-১২-০৯)
    if (admin_can('orders')) {
        $daily[] = ['key' => 'ebooks', 'href' => 'ebooks.php', 'file' => 'ebooks.php', 'icon' => 'book-open', 'label' => 'ডিজিটাল বই'];
    }
    // 📌 করণীয় ইনবক্স — WhatsApp স্ক্রিনশটের বিকল্প। টেবিল আছে ও সুইচ চালু থাকলেই দেখায়
    //    (task_feature_ready); অ্যাডমিন সেটিংসে ০ দিলে নীরবে লুকায়, ডেটা থাকে।
    if (admin_can('tasks') && task_feature_ready()) {
        $daily[] = ['key' => 'tasks', 'href' => 'tasks.php', 'file' => 'tasks.php', 'icon' => 'clipboard-check', 'label' => 'করণীয় ইনবক্স'];
    }
    // 📨 ফেসবুক ইনবক্স — নরম সুইচ বন্ধ থাকলে লুকায় (মূল অ্যাডমিন সবসময় দেখেন, যাতে আবার চালু করা যায়)
    if (admin_can('meta') && (meta_feature_on() || admin_is_super())) {
        $daily[] = ['key' => 'meta-inbox', 'href' => 'meta-inbox.php', 'file' => 'meta-inbox.php', 'icon' => 'message-circle', 'label' => 'ফেসবুক ইনবক্স'];
        $daily[] = ['key' => 'meta-knowledge', 'href' => 'meta-knowledge.php', 'file' => 'meta-knowledge.php', 'icon' => 'book-open', 'label' => 'ফেসবুক উত্তর-ভান্ডার'];
    }

    // 💰 টাকা মেলানো — "আয় মেলানো" আর বইয়ের তিন পাতা একসাথে (আগে দুই আলাদা গ্রুপে ছিল,
    //    অথচ কাজটা একটাই: টাকার হিসাব মেলানো)
    $money = [];
    if (admin_can('orders')) {
        $money[] = ['key' => 'income-fix', 'href' => 'income-fix.php', 'file' => 'income-fix.php', 'icon' => 'scale', 'label' => 'আয় মেলানো'];
    }
    if (admin_can('finance')) {
        $money[] = ['key' => 'income',   'href' => 'income.php',   'file' => 'income.php',   'icon' => 'trending-up',   'label' => 'আয়'];
        $money[] = ['key' => 'expenses', 'href' => 'expenses.php', 'file' => 'expenses.php', 'icon' => 'trending-down', 'label' => 'খরচ'];
        $money[] = ['key' => 'finance',  'href' => 'finance.php',  'file' => 'finance.php',  'icon' => 'pie-chart',     'label' => 'আয়-ব্যয় ড্যাশবোর্ড'];
    }

    // 🚚 কুরিয়ার — পাঠানো · ট্র্যাকিং · শিপমেন্ট লগ (লগটা আগে "লগ" গ্রুপে একা পড়ে থাকত,
    //    অথচ কুরিয়ার নিয়ে কাজ করতে করতেই ওটা দেখতে হয়)
    $courier = [];
    if (admin_can('courier')) {
        $courier[] = ['key' => 'courier',              'href' => 'courier.php',              'file' => 'courier.php',              'icon' => 'truck',          'label' => 'কুরিয়ার'];
        $courier[] = ['key' => 'courier-shipment-logs','href' => 'courier-shipment-logs.php','file' => 'courier-shipment-logs.php','icon' => 'history',        'label' => 'কুরিয়ার শিপমেন্ট লগ'];
    }

    // 🔎 মাঝেমধ্যে — দরকার পড়ে, কিন্তু রোজ নয়
    $sometimes = [];
    if (admin_can('orders')) {
    }
    // 👥 গ্রুপ মিলিয়ে দেখা — parcel বা orders, যেকোনো একটা থাকলেই (permissions.php-এর ম্যাপের সাথে মিল)
    if (admin_can('parcel') || admin_can('orders') || admin_task_opens_page('group-match.php')) {
        $sometimes[] = ['key' => 'group-match', 'href' => 'group-match.php', 'file' => 'group-match.php', 'icon' => 'users-round', 'label' => 'গ্রুপ মিলিয়ে দেখা'];
    }
    if (admin_can('orders')) {
        $sometimes[] = ['key' => 'course-interests', 'href' => 'course-interests.php', 'file' => 'course-interests.php', 'icon' => 'heart-handshake',   'label' => 'আগ্রহ তালিকা'];
        $sometimes[] = ['key' => 'legacy-students',  'href' => 'legacy-students.php',  'file' => 'legacy-students.php',  'icon' => 'user-round-search', 'label' => 'পুরাতন শিক্ষার্থী'];
    }
    if (admin_can('broadcast')) {
        $sometimes[] = ['key' => 'wa-send', 'href' => 'wa-send.php', 'file' => 'wa-send.php', 'icon' => 'megaphone', 'label' => 'WhatsApp-এ খবর'];
    }
    if (admin_can('reports')) {
        $sometimes[] = ['key' => 'reports', 'href' => 'reports.php', 'file' => 'reports.php', 'icon' => 'file-text', 'label' => 'রিপোর্ট / ফলাফল'];
    }
    if (admin_can('users')) {
        $sometimes[] = ['key' => 'users',         'href' => 'users.php',         'file' => 'users.php',         'icon' => 'users',          'label' => 'অভিভাবক অ্যাকাউন্ট'];
        $sometimes[] = ['key' => 'user-requests', 'href' => 'user-requests.php', 'file' => 'user-requests.php', 'icon' => 'message-square', 'label' => 'অনুরোধ / মন্তব্য'];
    }
    // 📨 যোগাযোগ বার্তা (Get in touch) — ফিচার চালু থাকলেই (টেবিল আছে ও সুইচ চালু)
    if (admin_can('contact') && contact_feature_ready()) {
        $sometimes[] = ['key' => 'contact-messages', 'href' => 'contact-messages.php', 'file' => 'contact-messages.php', 'icon' => 'mail', 'label' => 'যোগাযোগ বার্তা'];
    }

    $logs = [];
    if (admin_can('logs')) {
        $logs[] = ['key' => 'login-logs',          'href' => 'login-logs.php',          'file' => 'login-logs.php',          'icon' => 'log-in',         'label' => 'লগইন লগ'];
        $logs[] = ['key' => 'activity-log',        'href' => 'activity-log.php',        'file' => 'activity-log.php',        'icon' => 'list-checks',    'label' => 'কার্যকলাপ লগ'];
        $logs[] = ['key' => 'registration-errors', 'href' => 'registration-errors.php', 'file' => 'registration-errors.php', 'icon' => 'alert-triangle', 'label' => 'রেজিস্ট্রেশন এরর'];
        $logs[] = ['key' => 'download-logs',       'href' => 'download-logs.php',       'file' => 'download-logs.php',       'icon' => 'download',       'label' => 'ডাউনলোড লগ'];
        $logs[] = ['key' => 'visitor-logs',        'href' => 'visitor-logs.php',        'file' => 'visitor-logs.php',        'icon' => 'footprints',     'label' => 'ভিজিটর লগ'];
    }

    $settings = [];
    if (admin_can('settings')) {
        $settings[] = ['key' => 'settings', 'href' => 'settings.php', 'file' => 'settings.php', 'icon' => 'settings', 'label' => 'সাইট সেটিংস'];
        $settings[] = ['key' => 'system-check', 'href' => 'system-check.php', 'file' => 'system-check.php', 'icon' => 'stethoscope', 'label' => 'সিস্টেম চেক'];
        $settings[] = ['key' => 'sms-patterns', 'href' => 'sms-patterns.php', 'file' => 'sms-patterns.php', 'icon' => 'message-square-code', 'label' => 'SMS ছাঁচ (প্যাটার্ন)'];
    }
    if (admin_can('payment')) {
        $settings[] = ['key' => 'payment-methods', 'href' => 'payment-methods.php', 'file' => 'payment-methods.php', 'icon' => 'wallet', 'label' => 'পেমেন্ট মেথড'];
    }
    if (admin_is_super()) {
        $settings[] = ['key' => 'team', 'href' => 'team.php', 'file' => 'team.php', 'icon' => 'user-cog', 'label' => 'টিম / মডারেটর'];
    }
    $settings[] = ['key' => 'change-password', 'href' => 'change-password.php', 'file' => 'change-password.php', 'icon' => 'key',         'label' => 'পাসওয়ার্ড পরিবর্তন'];
    $settings[] = ['key' => 'security',        'href' => 'security.php',        'file' => 'security.php',        'icon' => 'fingerprint', 'label' => 'নিরাপত্তা / ফিঙ্গারপ্রিন্ট'];
    if (admin_is_super()) { // 🔴 ব্যাকআপ শুধু মূল অ্যাডমিন (অডিট S7)
        $settings[] = ['key' => 'backup', 'href' => 'backup.php', 'file' => 'backup.php', 'icon' => 'hard-drive-download', 'label' => 'ব্যাকআপ ও ডাউনলোড'];
    }
    if (admin_is_super()) { // 🔴 তথ্য মুছে ফেলা ফেরানো যায় না — শুধু মূল অ্যাডমিন
        $settings[] = ['key' => 'data-requests', 'href' => 'data-requests.php', 'file' => 'data-requests.php', 'icon' => 'user-x', 'label' => 'তথ্য মুছে ফেলার অনুরোধ'];
    }
    if (admin_can('archive')) {
        $settings[] = ['key' => 'archive', 'href' => 'archive.php', 'file' => 'archive.php', 'icon' => 'archive', 'label' => 'আর্কাইভ (রিস্টোর)'];
    }

    /* ────────────────────────────────────────────────────────────────────
     * 🗂️ ১০টা মেনু (হাব) — প্রতিটার পাতাগুলো পাতার উপরে ট্যাব হয়ে আসে (২০২৬-১১-২১)
     *
     * 🔴 নিছক **দেখানোর** ব্যবস্থা: কোনো পাতার ফাইল, URL, হ্যান্ডলার বা অনুমতি
     *    বদলায়নি; প্রতিটা আইটেমের `key` ও `admin_can()` গার্ড হুবহু আগের মতো (পিনও
     *    `key` ধরে মেলে)। সাইডবারে প্রতি মেনুর একটাই লিংক (প্রথম অনুমোদিত পাতায়),
     *    আর পাতার উপরে `admin_hub_tabs_html()` ঐ মেনুর বাকি পাতার ট্যাব বসায়।
     * 🔴 প্রতিটা গ্রুপে `hub` (স্থায়ী চাবি) · `icon` · `section` (মেনুর নাম) — `section`
     *    নামটা রাখা হয়েছে কারণ menu.php/activity-log.php/nav-pins.php ওটাই পড়ে।
     * 🔴 নতুন পাতা কোন মেনুতে যাবে সেটা নিচের তালিকায় ঠিক করুন — ক্রম = ট্যাবের ক্রম,
     *    আর প্রথম অনুমোদিত পাতাই মেনুর লিংক।
     * ──────────────────────────────────────────────────────────────────── */
    $byKey = [];
    foreach (array_merge($daily, $money, $courier, $sometimes, $logs, $settings) as $it) { $byKey[$it['key']] = $it; }
    $pick = function (array $keys) use (&$byKey): array {
        $out = [];
        foreach ($keys as $k) { if (isset($byKey[$k])) { $out[] = $byKey[$k]; } }
        return $out;
    };
    // কুরিয়ার নোট-টাইপ আসলে একটা সেটিং — কনটেন্ট থেকে সেটিংসে
    $noteTypes = array_values(array_filter($content, fn($it) => $it['key'] === 'manage:courier_note_types'));
    $content   = array_values(array_filter($content, fn($it) => $it['key'] !== 'manage:courier_note_types'));
    foreach ($noteTypes as $it) { $byKey[$it['key']] = $it; }

    $groups[] = ['hub' => 'home', 'icon' => 'layout-dashboard', 'section' => '🏠 ড্যাশবোর্ড', 'items' => [
        ['key' => 'index', 'href' => 'index.php', 'file' => 'index.php', 'icon' => 'layout-dashboard', 'label' => 'ড্যাশবোর্ড'],
        ['key' => 'agent', 'href' => 'agent.php', 'file' => 'agent.php', 'icon' => 'bot',              'label' => 'এজেন্ট রিপোর্ট'],
        ['key' => 'work-map', 'href' => 'work-map.php', 'file' => 'work-map.php', 'icon' => 'map',     'label' => 'কাজের ম্যাপ'],
        ['key' => 'menu',  'href' => 'menu.php',  'file' => 'menu.php',  'icon' => 'layout-grid',      'label' => 'সব মেনু'],
        ['key' => 'guide', 'href' => 'guide.php', 'file' => 'guide.php', 'icon' => 'help-circle',      'label' => 'গাইড / সাহায্য'],
    ]];
    $groups[] = ['hub' => 'orders',   'icon' => 'clipboard-list', 'section' => '📋 অর্ডার',
        'items' => $pick(['registrations', 'month-work', 'tasks', 'course-interests', 'ebooks'])];
    $groups[] = ['hub' => 'parcel',   'icon' => 'package-check',  'section' => '📦 পার্সেল ও কুরিয়ার',
        'items' => $pick(['course-parcel', 'parcel-report', 'course-compare', 'parcel-labels', 'courier', 'courier-shipment-logs', 'group-match'])];
    $groups[] = ['hub' => 'money',    'icon' => 'pie-chart',      'section' => '💰 টাকা',
        'items' => $pick(['payment-inbox', 'income-fix', 'income', 'expenses', 'finance'])];
    $groups[] = ['hub' => 'parents',  'icon' => 'users',          'section' => '👪 অভিভাবক',
        'items' => $pick(['users', 'user-requests', 'contact-messages', 'wa-send', 'reports', 'legacy-students'])];
    $groups[] = ['hub' => 'facebook', 'icon' => 'message-circle', 'section' => '💬 ফেসবুক',
        'items' => $pick(['meta-inbox', 'meta-knowledge'])];
    $groups[] = ['hub' => 'content',  'icon' => 'file-text',      'section' => '🗂️ কনটেন্ট', 'items' => $content];
    $groups[] = ['hub' => 'logs',     'icon' => 'history',        'section' => '🕘 লগ', 'items' => $logs];
    $groups[] = ['hub' => 'settings', 'icon' => 'settings',       'section' => '⚙️ সেটিংস',
        'items' => $pick(['settings', 'payment-methods', 'sms-patterns', 'manage:courier_note_types', 'team', 'backup', 'archive', 'data-requests', 'system-check'])];
    $groups[] = ['hub' => 'account',  'icon' => 'fingerprint',    'section' => '🔐 আমার অ্যাকাউন্ট',
        'items' => $pick(['change-password', 'security'])];

    return array_values(array_filter($groups, fn($g) => !empty($g['items'])));
}

// পিন করা লিংকগুলো আলাদা করে ফেরায়: [পিন-করা (পিনের ক্রমে), বাকি গ্রুপগুলো (পিন বাদ দিয়ে)]
function admin_nav_split(array $groups, array $pins): array
{
    $byKey = [];
    foreach ($groups as $g) {
        foreach ($g['items'] as $it) { $byKey[$it['key']] = $it; }
    }
    $pinned = [];
    foreach ($pins as $k) {
        if (isset($byKey[$k])) { $pinned[] = $byKey[$k]; }   // অনুমতি নেই এমন key এখানেই বাদ পড়ে
    }
    $rest = [];
    foreach ($groups as $g) {
        $items = array_values(array_filter($g['items'], fn($it) => !in_array($it['key'], $pins, true)));
        if ($items) { $rest[] = ['section' => $g['section'], 'items' => $items]; }
    }
    return [$pinned, $rest];
}

// ── এই পাতাটা কোন মেনুর কোন ট্যাব: [গ্রুপের ইনডেক্স, আইটেমের key] অথবা null।
// সাইডবারে নেই এমন কয়েকটা পাতা (ব্যাচ/মিডিয়া/নোট/একক পাঠানো) তাদের মূল পাতার ট্যাব ধরে।
function admin_nav_alias(string $file): string
{
    if ($file === 'course-media.php') {
        $t = (string) ($_GET['type'] ?? '');
        return $t === 'worksheet' ? 'manage:worksheets' : ($t === 'product' ? 'manage:products' : 'manage:courses');
    }
    $map = [
        'course-batches.php'      => 'manage:courses',
        'search.php'              => 'index',
        'student.php'             => 'registrations',
        'courier-note-assign.php' => 'course-parcel',
        'send-to-courier.php'     => 'courier',
        'account-preview.php'     => 'users',
        // 🔁 ধাপ ২ (২০২৬-১১-২১): জোড়া লাগানো পাতা — ফাইল শুধু রিডাইরেক্ট করে
        'course-data.php'         => 'registrations',
        'courier-tracking.php'    => 'course-parcel',
    ];
    return $map[$file] ?? '';
}

function admin_nav_locate(array $groups, string $file, string $entity = ''): ?array
{
    $alias = admin_nav_alias($file);
    foreach ($groups as $gi => $g) {
        foreach ($g['items'] as $it) {
            if ($alias !== '') {
                if ($it['key'] === $alias) { return [$gi, $it['key']]; }
                continue;
            }
            if ($it['file'] !== $file) { continue; }
            if (isset($it['entity']) && $it['entity'] !== $entity) { continue; }
            return [$gi, $it['key']];
        }
    }
    return null;
}

// পাতার উপরের ট্যাবের সারি — এই মেনুতে অন্তত দুটো (অনুমোদিত) পাতা থাকলেই
function admin_hub_tabs_html(array $groups, ?array $here): string
{
    if (!$here) { return ''; }
    $g = $groups[$here[0]] ?? null;
    if (!$g || count($g['items']) < 2) { return ''; }
    $h = '<nav class="hub-tabs no-print" aria-label="' . e(trim(preg_replace('/^\S+\s/u', '', $g['section']))) . ' — পাতা"><div class="hub-tabs-in">';
    foreach ($g['items'] as $it) {
        $on = $it['key'] === $here[1];
        $h .= '<a href="' . e($it['href']) . '" class="hub-tab' . ($on ? ' on' : '') . '"' . ($on ? ' aria-current="page"' : '') . '>'
            . '<i data-lucide="' . e($it['icon']) . '" class="w-4 h-4"></i><span>' . e($it['label']) . '</span></a>';
    }
    return $h . '</div></nav>';
}

// অ্যাডমিন প্যানেলের ভেতরের রিলেটিভ URL ছাড়া কোথাও রিডাইরেক্ট করা যাবে না
// (খোলা রিডাইরেক্ট ঠেকাতে — স্কিম/প্রোটোকল-রিলেটিভ/ব্যাকস্ল্যাশ সবই বাদ)
function nav_safe_return(string $url, string $fallback = 'index.php'): string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 300) { return $fallback; }
    if (preg_match('/[\x00-\x1F\x7F]/', $url)) { return $fallback; }   // হেডার-ইনজেকশন (newline) ঠেকাতে
    if ($url[0] === '/' || strpos($url, '\\') !== false || strpos($url, '//') !== false) { return $fallback; }
    if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*:#', $url)) { return $fallback; }
    if (!preg_match('#^[A-Za-z0-9_-]+\.php(\?.*)?$#', $url)) { return $fallback; }
    return $url;
}

// একটা ★/☆/↑/↓ বোতাম = একটা ছোট POST ফর্ম (এই কোডবেসে AJAX নেই — গ্রুপের টিকের মতোই)।
// $disabled হলে বোতামের বদলে ফিকে <span> বসে (তালিকার প্রথম/শেষে ↑/↓ অর্থহীন)।
function nav_pin_form(string $action, string $key, string $glyph, string $title, string $returnUrl, bool $disabled = false, bool $on = false): string
{
    if ($disabled) {
        return '<span class="nav-pin"><span>' . e($glyph) . '</span></span>';
    }
    return '<form method="post" action="nav-pins.php" class="nav-pin' . ($on ? ' on' : '') . '">'
        . csrf_field()
        . '<input type="hidden" name="pin_action" value="' . e($action) . '">'
        . '<input type="hidden" name="key" value="' . e($key) . '">'
        . '<input type="hidden" name="return_url" value="' . e($returnUrl) . '">'
        . '<button type="submit" title="' . e($title) . '">' . e($glyph) . '</button>'
        . '</form>';
}
