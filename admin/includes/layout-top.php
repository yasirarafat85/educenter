<?php
// admin panel এর কমন হেডার/সাইডবার — প্রতিটা admin পেজের শুরুতে include হয়
// এই ফাইল ব্যবহার করার আগে admin_require_login() কল করা থাকতে হবে

require_once __DIR__ . '/entities.php'; // সাইডবার নেভিগেশনের জন্য get_entities() প্রয়োজন
require_once __DIR__ . '/nav.php';     // সাইডবারের লিংক-তালিকা (ডেটা) + ⭐ প্রিয় পিন
require_once __DIR__ . '/page-help.php'; // হেডারের "?" সাহায্য বাটনের টেক্সট

$currentFile = basename($_SERVER['SCRIPT_NAME']);
$currentEntity = $_GET['entity'] ?? '';

function nav_active(string $file, string $currentFile, string $entity = '', string $currentEntity = ''): string
{
    if ($entity !== '') {
        return ($currentFile === $file && $currentEntity === $entity) ? 'active' : '';
    }
    return $currentFile === $file ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="bn" data-theme="indigo" data-skin="classic">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($pageTitle) ? e($pageTitle) . ' - ' : '' ?>Admin Panel</title>
<script>
    // সেভ করা থিম রেন্ডারের আগেই বসিয়ে দেওয়া হয় যাতে পেজ লোডে ঝলক (flash) না হয়।
    // 🌙 সেভ করা কিছু না থাকলে (= কখনো থিম বাছা হয়নি) ফোন/পিসির **সিস্টেম ডার্ক মোড** দেখে
    //    প্রথমবার `midnight` বসে (২০২৬-১০-০৪)।
    // 🔴 এখানে localStorage-এ কিচ্ছু **লেখা হয় না** — অ্যাডমিন নিজে একবার কোনো থিম বাছলে
    //    তারপর থেকে তাঁর পছন্দই চলে, সিস্টেম যা-ই বলুক। (লিখে ফেললে পছন্দটা পিন হয়ে যেত।)
    // 🔴 থিম ঠিক করার জায়গা **এই একটাই ফাংশন** — layout-bottom.php-এর পিকারও এটাই ডাকে,
    //    নাহলে হেড আর পিকার দুই রকম থিম ধরে নিত।
    window.adminTheme = function () {
        var saved = null;
        try { saved = localStorage.getItem('admin_theme'); } catch (e) {}
        if (saved) { return saved; }
        try {
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) { return 'midnight'; }
        } catch (e) {}
        return 'indigo';
    };
    try { document.documentElement.setAttribute('data-theme', window.adminTheme()); } catch (e) {}

    // 🎨 চেহারা (skin) — রঙ থেকে সম্পূর্ণ আলাদা দ্বিতীয় সুইচ (২০২৬-১০-০৫)।
    // 🔴 ডিফল্ট `classic` — ঐ নামের জন্য CSS-এ একটাও নিয়ম নেই, তাই আজকের চেহারাই অবিকল চলে।
    // 🔴 থিমের মতোই: এই একটাই ফাংশন সত্যের উৎস, পিকারও এটাই ডাকে; আলাদা করে localStorage পড়বেন না।
    window.adminSkin = function () {
        var saved = null;
        try { saved = localStorage.getItem('admin_skin'); } catch (e) {}
        return (saved === 'flat' || saved === 'compact') ? saved : 'classic';
    };
    try { document.documentElement.setAttribute('data-skin', window.adminSkin()); } catch (e) {}
</script>
<?php /* 🔤 অডিট A4: ফন্ট নিজের সার্ভার থেকে (পাবলিক সাইটের assets/fonts/ শেয়ার করে) — গুগলে নির্ভরতা নেই */ $admFontDir = dirname(__DIR__, 2) . '/assets/fonts/'; ?>
<link href="../assets/fonts/noto.css?v=<?= @filemtime($admFontDir . 'noto.css') ?: 1 ?>" rel="stylesheet">
<link href="../assets/fonts/admin-latin.css?v=<?= @filemtime($admFontDir . 'admin-latin.css') ?: 1 ?>" rel="stylesheet">
<!-- সেল্ফ-হোস্টেড কম্পাইলড Tailwind (indigo/gray → CSS ভ্যারিয়েবল ম্যাপিং কম্পাইলের সময়ই বেক করা,
     আগের ইনলাইন tailwind.config আর CDN JIT স্ক্রিপ্ট বাদ — এখন স্ট্যাটিক CSS, দ্রুত ও ঝলকমুক্ত) -->
<link rel="stylesheet" href="assets/tailwind.css?v=<?= @filemtime(__DIR__ . '/../assets/tailwind.css') ?: '1' ?>">
<script src="../assets/js/lucide.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/lucide.js') ?: '1' ?>"></script>
<style>
    /* ── থিম টোকেন — প্রতিটা থিম মাত্র কয়েকটা রঙ বদলায় (RGB চ্যানেল, Tailwind opacity ইউটিলিটির জন্য)।
         --c-bg স্পষ্টভাবে tinted (সাদা না), --c-bg-2 দিয়ে ব্যাকগ্রাউন্ডে নরম গ্রেডিয়েন্ট, glow আভা ── */
    [data-theme="indigo"]  { --c-bg:226 231 245; --c-bg-2:234 233 250; --c-surface:255 255 255; --c-surface-2:238 241 250; --c-border:214 221 239; --c-text:26 32 54;  --c-text-muted:88 100 136; --c-primary:79 70 229;  --c-primary-2:124 107 245; --glow:rgba(79,70,229,.20); }
    [data-theme="emerald"] { --c-bg:222 237 230; --c-bg-2:225 240 231; --c-surface:255 255 255; --c-surface-2:236 245 240; --c-border:206 226 216; --c-text:18 36 27;  --c-text-muted:84 112 97;  --c-primary:5 150 105;  --c-primary-2:16 185 129;  --glow:rgba(5,150,105,.18); }
    [data-theme="amber"]   { --c-bg:244 231 216; --c-bg-2:247 233 214; --c-surface:255 253 251; --c-surface-2:246 236 223; --c-border:228 212 191; --c-text:43 31 20;  --c-text-muted:120 98 74;  --c-primary:194 65 12;  --c-primary-2:234 88 12;   --glow:rgba(234,88,12,.18); }
    [data-theme="plum"]    { --c-bg:239 227 238; --c-bg-2:243 228 244; --c-surface:255 255 255; --c-surface-2:246 237 244; --c-border:227 208 223; --c-text:38 22 42;  --c-text-muted:118 90 124; --c-primary:147 51 234; --c-primary-2:192 38 211;  --glow:rgba(147,51,234,.18); }
    [data-theme="kids"]    { --c-bg:255 238 213; --c-bg-2:255 234 210; --c-surface:255 255 255; --c-surface-2:255 240 219; --c-border:250 219 178; --c-text:51 35 15;  --c-text-muted:134 103 65; --c-primary:249 115 22; --c-primary-2:251 146 60;  --glow:rgba(249,115,22,.22); }
    /* ── ডার্ক থিম (beta) — bg-white কার্ডগুলো নিচের override দিয়ে surface-এ বদলায় ── */
    [data-theme="midnight"] { --c-bg:12 16 36;  --c-bg-2:16 20 44; --c-surface:22 27 56;  --c-surface-2:30 37 71; --c-border:44 53 96;  --c-text:230 234 250; --c-text-muted:142 154 200; --c-primary:129 140 248; --c-primary-2:167 139 250; --glow:rgba(129,140,248,.20); }
    [data-theme="teal"]     { --c-bg:6 24 27;   --c-bg-2:9 30 34;  --c-surface:13 42 46;  --c-surface-2:17 52 56; --c-border:29 74 80;  --c-text:223 245 243; --c-text-muted:127 175 173; --c-primary:45 212 191;  --c-primary-2:94 234 212;  --glow:rgba(45,212,191,.18); }
    [data-theme="carbon"]   { --c-bg:22 18 14;  --c-bg-2:28 23 18; --c-surface:34 28 21;  --c-surface-2:44 36 27; --c-border:69 56 40;  --c-text:242 233 220; --c-text-muted:169 150 126; --c-primary:245 158 11;  --c-primary-2:251 191 36;  --glow:rgba(245,158,11,.18); }

    :root {
        --font-body: 'Inter', 'Noto Sans Bengali', system-ui, sans-serif;
        --font-head: 'Plus Jakarta Sans', 'Noto Sans Bengali', sans-serif;
    }
    body {
        font-family: var(--font-body);
        line-height: 1.75;                 /* বাংলার জন্য দরকার (মাত্রা/যুক্তাক্ষরের জায়গা) */
        /* স্পষ্ট থিমড ক্যানভাস — সলিড না, নরম গ্রেডিয়েন্ট */
        background: linear-gradient(155deg, rgb(var(--c-bg-2)) 0%, rgb(var(--c-bg)) 55%);
        background-attachment: fixed;
        color: rgb(var(--c-text));
        -webkit-font-smoothing: antialiased;
    }
    /* ফ্ল্যাট ব্যাকগ্রাউন্ড এড়াতে বড় নরম আলোর আভা (৩টা ব্লব) */
    body::before {
        content: ""; position: fixed; inset: 0; z-index: -1; pointer-events: none;
        background:
            radial-gradient(820px circle at 6% -12%, var(--glow), transparent 55%),
            radial-gradient(720px circle at 100% 2%, var(--glow), transparent 52%),
            radial-gradient(680px circle at 55% 118%, var(--glow), transparent 55%);
    }
    h1, h2, h3, h4 { font-family: var(--font-head); line-height: 1.45; }

    /* ── থিমড সাইডবার — সাদা না, থিমের tinted surface-2 প্যানেল + ডান দিকে নরম শ্যাডো (গভীরতা) ── */
    .admin-sidebar {
        background: linear-gradient(180deg, rgb(var(--c-surface-2)) 0%, rgb(var(--c-bg)) 100%);
        border-right: 1px solid rgb(var(--c-border));
        box-shadow: 8px 0 30px -18px rgba(16,24,64,.35);
    }
    .nav-link { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 10px; color: rgb(var(--c-text-muted)); transition: all .15s; font-size: 14px; font-weight: 500; }
    .nav-link:hover { background: rgb(var(--c-primary) / .08); color: rgb(var(--c-text)); }
    .nav-link.active { background: linear-gradient(135deg, rgb(var(--c-primary)), rgb(var(--c-primary-2))); color: #fff; font-weight: 600; box-shadow: 0 4px 12px rgb(var(--c-primary) / .35); }
    .nav-link.active svg { color: #fff; }
    /* ── ⭐ প্রিয় লিংক সাজানো (২০২৬-০৯-২৩): প্রতিটা সারি = লিংক + লুকানো তারা/তীর বোতাম।
         "সাজান" চাপলে #admin-nav-এ .nav-arrange বসে, তখনই বোতামগুলো দেখা যায় (নাহলে লক)।
         🔴 সাধারণ CSS-ই রাখা হয়েছে (Tailwind ক্লাস নয়) — কম্পাইলড CSS রিবিল্ড এড়াতে। */
    .nav-row { display: flex; align-items: center; gap: 2px; }
    .nav-row > .nav-link { flex: 1 1 auto; min-width: 0; }
    .nav-pin { display: none; flex: 0 0 auto; }
    #admin-nav.nav-arrange .nav-pin { display: block; }
    .nav-pin > button, .nav-pin > span { display: block; padding: 6px 7px; border-radius: 8px; font-size: 13px; line-height: 1; color: rgb(var(--c-text-muted)); }
    .nav-pin > button:hover { background: rgb(var(--c-primary) / .12); color: rgb(var(--c-primary)); }
    .nav-pin > span { opacity: .3; }
    .nav-pin.on > button { color: rgb(var(--c-primary)); }
    #admin-nav.nav-arrange #nav-arrange-btn { background: rgb(var(--c-primary) / .14); color: rgb(var(--c-primary)); }
    .nav-section { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: rgb(var(--c-text-muted)); padding: 16px 16px 4px; opacity: .75; }
    /* ── 🗂️ ১০ মেনু + পাতার উপরের ট্যাব (২০২৬-১১-২১) — সাধারণ CSS, Tailwind রিবিল্ড লাগে না।
         ভেতরের পাতা (.nav-sub) ▸ তীরে, "সাজান"/সার্চ চলাকালে, আর চলতি মেনুতে দেখা যায়; পাতার নিজের ট্যাবের
         (সেটিংস/মাস/মেসেজ) থেকে আলাদা চেনাতে মেনুর ট্যাব সরু, উপরে, নিচে দাগসহ। */
    /* ▸ তীর চাপলে মেনুর পাতাগুলো নিচে খোলে; যে মেনুতে আছেন সেটা সার্ভার থেকেই `.open` (২০২৬-১১-২১)।
       মেনুর সারি তখন হালকা রঙ (`.hub-on`), আর চলতি পাতাটাই পূর্ণ রঙে (`.active`) — দুটো গাঢ় সারি নয়। */
    .nav-hub > .nav-link { padding-right: 6px; }
    .nav-link.hub-on { background: rgb(var(--c-primary) / .1); color: rgb(var(--c-primary)); font-weight: 700; }
    .nav-link.hub-on svg { color: rgb(var(--c-primary)); }
    .nav-hub-tg { flex: 0 0 auto; display: inline-flex; align-items: center; gap: 4px; padding: 6px 8px; border-radius: 9px; color: rgb(var(--c-text-muted)); }
    .nav-hub-tg:hover { background: rgb(var(--c-primary) / .1); color: rgb(var(--c-primary)); }
    .nav-hub-n { font-size: 11px; font-weight: 700; line-height: 1; padding: 3px 7px; border-radius: 999px; background: rgb(var(--c-primary) / .1); color: rgb(var(--c-primary)); }
    .nav-hub-chev { display: inline-block; font-size: 12px; line-height: 1; transition: transform .2s; }
    .nav-hubwrap.open .nav-hub-chev, #admin-nav.nav-arrange .nav-hub-chev, #admin-nav.nav-searching .nav-hub-chev { transform: rotate(90deg); }
    @media (pointer: coarse) { .nav-hub-tg { min-height: 40px; min-width: 52px; justify-content: center; } }
    .nav-sub { display: none; margin: 2px 0 6px 14px; padding-left: 8px; border-left: 2px solid rgb(var(--c-border)); }
    .nav-hubwrap.open > .nav-sub, #admin-nav.nav-arrange .nav-sub, #admin-nav.nav-searching .nav-sub { display: block; }
    .nav-sub .nav-link { padding: 7px 10px; font-size: 13px; }
    .hub-tabs { position: relative; margin: -4px -4px 18px; border-bottom: 1px solid rgb(var(--c-border)); overflow-x: auto; scrollbar-width: none; -webkit-overflow-scrolling: touch; }
    .hub-tabs::-webkit-scrollbar { display: none; }
    .hub-tabs-in { display: flex; gap: 4px; padding: 0 4px; width: max-content; min-width: 100%; }
    .hub-tab { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; padding: 9px 12px 10px; font-size: 13.5px; font-weight: 600; color: rgb(var(--c-text-muted)); border-bottom: 3px solid transparent; margin-bottom: -1px; border-radius: 8px 8px 0 0; }
    .hub-tab > i, .hub-tab > svg { display: inline-block; width: 16px; height: 16px; flex: 0 0 16px; }
    .hub-tab:hover { color: rgb(var(--c-text)); background: rgb(var(--c-primary) / .06); }
    .hub-tab.on { color: rgb(var(--c-primary)); border-bottom-color: rgb(var(--c-primary)); background: rgb(var(--c-primary) / .07); }
    @media (pointer: coarse) { .hub-tab { min-height: 44px; } }
    /* ৭৬৮–১০২৩px-এ সাইডবার স্থায়ী থাকে, হেডারে জায়গা কম — নামটা (সাইডবারের নিচে আছেই) লুকাই, নাহলে পাতা ১৭px উপচে পড়ত */
    @media screen and (max-width: 1023px) { .adm-hname { display: none !important; } }

    /* ── কার্ড গভীরতা — থিমড হালকা বর্ডার + নরম গভীর শ্যাডো (সাদা কার্ড tinted ব্যাকগ্রাউন্ডে ফুটে ওঠে) ── */
    main .bg-white.rounded-2xl, main .bg-white.rounded-xl, main .bg-white.rounded-3xl { border: 1px solid rgb(var(--c-border)); }
    .shadow-sm { box-shadow: 0 1px 2px rgba(16,24,64,.05), 0 1px 3px rgba(16,24,64,.04) !important; }
    .shadow    { box-shadow: 0 10px 26px -8px rgba(16,24,64,.12), 0 2px 6px rgba(16,24,64,.05) !important; }
    .shadow-md { box-shadow: 0 12px 30px -8px rgba(16,24,64,.14), 0 3px 8px rgba(16,24,64,.06) !important; }
    .shadow-lg { box-shadow: 0 18px 40px -10px rgba(16,24,64,.16) !important; }
    .shadow-xl, .shadow-2xl { box-shadow: 0 26px 52px -12px rgba(16,24,64,.22) !important; }
    /* টেবিল হেডার একটু বেশি tinted যাতে আলাদা করা যায় */
    main table thead th, main table thead tr { background: rgb(var(--c-surface-2)); }

    /* ══ গ্লোবাল কম্পোনেন্ট পলিশ (সব পেজে প্রযোজ্য) ══ */

    /* ── ১. রঙিন গ্রেডিয়েন্ট বাটন — বিদ্যমান solid ফিল ক্লাসগুলো (bg-*-600 ইত্যাদি) স্বয়ংক্রিয়ভাবে
         গ্রেডিয়েন্ট হয়ে যায়; text-white মাস্ক হয় না বলে লেখা পড়া যায়। প্রাইমারি (indigo) থিম অনুসরণ করে ── */
    .bg-indigo-600, .bg-indigo-700 { background-image: linear-gradient(135deg, rgb(var(--c-primary)), rgb(var(--c-primary-2))) !important; }
    .bg-green-600, .bg-green-700, .bg-emerald-600 { background-image: linear-gradient(135deg, #34D399, #059669) !important; }
    .bg-red-600, .bg-red-700 { background-image: linear-gradient(135deg, #F87171, #DC2626) !important; }
    .bg-amber-600, .bg-orange-600, .bg-orange-500, .bg-yellow-600 { background-image: linear-gradient(135deg, #FBBF24, #D97706) !important; }
    .bg-blue-600, .bg-blue-700 { background-image: linear-gradient(135deg, #60A5FA, #2563EB) !important; }
    .bg-purple-600, .bg-purple-700, .bg-fuchsia-600 { background-image: linear-gradient(135deg, #A78BFA, #7C3AED) !important; }
    .bg-pink-600, .bg-pink-700 { background-image: linear-gradient(135deg, #F472B6, #DB2777) !important; }
    .bg-gray-800, .bg-gray-900 { background-image: linear-gradient(135deg, rgb(var(--c-text)), rgb(var(--c-text-muted))) !important; }
    /* বাটন/লিংকে (div-এ না) hover ফিডব্যাক */
    a[class*="bg-indigo-6"]:hover, button[class*="bg-indigo-6"]:hover,
    a[class*="bg-green-6"]:hover, button[class*="bg-green-6"]:hover, button[class*="bg-emerald-6"]:hover,
    a[class*="bg-red-6"]:hover, button[class*="bg-red-6"]:hover,
    a[class*="bg-orange-"]:hover, button[class*="bg-orange-"]:hover, button[class*="bg-amber-6"]:hover,
    a[class*="bg-blue-6"]:hover, button[class*="bg-blue-6"]:hover,
    a[class*="bg-purple-6"]:hover, button[class*="bg-purple-6"]:hover,
    a[class*="bg-gray-8"]:hover, button[class*="bg-gray-8"]:hover
    { filter: brightness(1.08); transform: translateY(-1px); }
    /* disabled বাটনে গ্রেডিয়েন্ট বাদ — নাহলে background-image, disabled:bg-* কালারের উপর থেকে যায় ও
       disabled:text-* মিউটেড লেখা গ্রেডিয়েন্টের উপর পড়া যায় না (কিছু থিমে অদৃশ্য হয়ে যেত) */
    button:disabled { background-image: none !important; filter: none !important; transform: none !important; }

    /* ── ৭. কার্ড hover lift ── */
    main .bg-white.rounded-2xl, main .bg-white.rounded-xl, main .bg-white.rounded-3xl { transition: transform .18s ease, box-shadow .18s ease; }
    main .bg-white.rounded-2xl:hover, main .bg-white.rounded-3xl:hover { transform: translateY(-3px); box-shadow: 0 20px 44px -12px rgba(16,24,64,.20) !important; }

    /* ── ১৫. স্মুথ ট্রানজিশন সব ইন্টার‍্যাকটিভ কন্ট্রোলে ── */
    a, button, input, select, textarea, .nav-link { transition: color .15s, background-color .15s, background-image .15s, border-color .15s, box-shadow .15s, filter .15s, transform .1s; }

    /* ── ১৪. ফোকাস রিং — থিম glow ── */
    main input:focus, main select:focus, main textarea:focus { outline: none; border-color: rgb(var(--c-primary)) !important; box-shadow: 0 0 0 3px rgb(var(--c-primary) / .18) !important; }
    :focus-visible { outline-offset: 2px; }

    /* ── ১১. কাস্টম স্ক্রলবার (থিম রঙ) ── */
    * { scrollbar-width: thin; scrollbar-color: rgb(var(--c-primary) / .4) transparent; }
    ::-webkit-scrollbar { width: 10px; height: 10px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: rgb(var(--c-primary) / .35); border-radius: 999px; border: 2px solid transparent; background-clip: padding-box; }
    ::-webkit-scrollbar-thumb:hover { background: rgb(var(--c-primary) / .6); background-clip: padding-box; }

    /* ── ৬. অ্যাভাটার (initial বৃত্ত) ── */
    .avatar { display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; font-weight: 700; color: #fff; background: linear-gradient(135deg, rgb(var(--c-primary)), rgb(var(--c-primary-2))); flex-shrink: 0; font-family: var(--font-head); letter-spacing: .02em; }
    .avatar-sm { width: 30px; height: 30px; font-size: 12px; }
    .avatar-md { width: 40px; height: 40px; font-size: 15px; }

    /* ── ৫. টেবিল zebra + hover + sticky header ── */
    main table tbody tr:nth-child(even) td { background: rgb(var(--c-surface-2) / .45); }
    main table tbody tr:hover td { background: rgb(var(--c-primary) / .06); }

    /* ── 💰 আয়-ব্যয় সারাংশ কার্ডের বড় অঙ্ক (finance.php, ২০২৬-১০-০৪)
          🔴 কম্পাইলড অ্যাডমিন CSS-এ `lg:text-3xl` নেই, তাই সাধারণ CSS — রিবিল্ড লাগে না।
          ৭৬৮px-এ তিন কার্ডের গ্রিডে ৩০px হরফের লম্বা অঙ্ক কার্ড ছাপিয়ে পুরো পাতা উপচে দিত। ── */
    .fin-stats { display: grid; grid-template-columns: 1fr; gap: 1rem; }
    @media (min-width: 1024px) { .fin-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    .fin-stat { font-size: 1.25rem; line-height: 1.75rem; }
    @media (min-width: 1024px) { .fin-stat { font-size: 1.5rem; line-height: 2rem; } }
    @media (min-width: 1280px) { .fin-stat { font-size: 1.875rem; line-height: 2.25rem; } }

    /* ── 🔎 কোর্স → ব্যাচ খোঁজা-যায় এমন পিকার (২০২৬-১০-০৪, layout-bottom.php-এর adminPicker())
          সাধারণ CSS, রঙ থিম-ভ্যারিয়েবল থেকে — Tailwind রিবিল্ড লাগে না। ── */
    .fp-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; }
    @media (max-width: 640px) { .fp-grid { grid-template-columns: 1fr; } }
    .fp-wrap { min-width: 0; }
    .fp-field { position: relative; min-width: 0; }
    .fp-cap { display: block; font-size: 11px; color: rgb(var(--c-text-muted)); margin-bottom: 2px; }
    .fp-input {
        width: 100%; border: 1px solid rgb(var(--c-border)); border-radius: .5rem;
        padding: .5rem .75rem; padding-right: 1.9rem; font-size: 14px; background: #fff;
        color: rgb(var(--c-text));
    }
    .fp-input:focus { outline: none; border-color: rgb(var(--c-primary)); box-shadow: 0 0 0 3px rgb(var(--c-primary) / .15); }
    .fp-field.is-off .fp-input { background: rgb(var(--c-surface-2)); color: rgb(var(--c-text-muted)); cursor: not-allowed; }
    .fp-field.is-set .fp-input { border-color: rgb(var(--c-primary) / .55); font-weight: 600; }
    .fp-clear {
        position: absolute; right: 6px; bottom: 7px; width: 22px; height: 22px; line-height: 20px;
        border-radius: 999px; text-align: center; font-size: 13px; color: rgb(var(--c-text-muted));
        background: rgb(var(--c-surface-2)); border: 0; cursor: pointer; padding: 0;
    }
    .fp-clear:hover { color: #b91c1c; }
    .fp-list {
        position: absolute; z-index: 40; left: 0; right: 0; top: 100%; margin-top: 2px;
        max-height: 260px; overflow-y: auto; background: #fff;
        border: 1px solid rgb(var(--c-border)); border-radius: .6rem; box-shadow: 0 10px 25px rgb(0 0 0 / .12);
    }
    .fp-opt { padding: .5rem .75rem; font-size: 14px; cursor: pointer; }
    .fp-opt + .fp-opt { border-top: 1px solid rgb(var(--c-border) / .5); }
    .fp-opt.on, .fp-opt:hover { background: rgb(var(--c-primary) / .1); }
    .fp-opt small { display: block; font-size: 11px; color: rgb(var(--c-text-muted)); }
    .fp-empty { padding: .6rem .75rem; font-size: 13px; color: rgb(var(--c-text-muted)); }
    /* 🔴🔴 তালিকা খোলা থাকলে পিকারের কার্ডটা একটু উপরে তোলা হয় (JS ক্লাস বসায়, ২০২৬-১০-০৪)।
       কারণ: কার্ডে মাউস গেলে `main .bg-white.rounded-2xl:hover`-এর `transform: translateY(-3px)`
       ঐ কার্ডকে একটা **stacking context** বানিয়ে ফেলে, তখন `.fp-list`-এর `z-index: 40` কার্ডের
       ভেতরেই আটকে যায় — কার্ড নিজে z-index 0-তে দাঁড়ায়, আর DOM-এ পরের কার্ড (নিচের ফিল্টার
       কার্ড, যার `.fp-field` positioned) তার উপরে এঁকে দেয়। ফলে খোলা ড্রপডাউনের মাঝখানে নিচের
       কার্ডের লেখা ভেসে উঠত (ইউজারের স্ক্রিনশটে ধরা)। 🔴 মান **৫** — ইচ্ছাকৃতভাবে ছোট, যাতে
       সাইডবার (z-50) · ব্যাকড্রপ (z-40) · টোস্ট (z-60) কোনোটাই ঢাকা না পড়ে। */
    .fp-raise { position: relative; z-index: 5; }

    /* ── মোবাইলে অ্যাডমিন টেবিল → কার্ড-লেআউট (অনুভূমিক স্ক্রলের বদলে প্রতিটা রো একটা কার্ড;
          প্রতিটা সেলের পাশে কলাম-নাম দেখায় — data-label, layout-bottom.php-এর JS thead থেকে সেট করে)।
          ডেস্কটপে (>৭৬৭px) স্বাভাবিক টেবিলই থাকে। ── */
    /* 🔴🔴 `screen and` **বাদ দেবেন না** (২০২৬-১০-০৪ এ ছাপার PDF-এ ধরা): ছাপার সময় ব্রাউজার
       প্রস্থ মাপে **কাগজের** মাপে — A4-এর ২১০mm থেকে ২×১২mm মার্জিন বাদ দিয়ে ≈ ৭০৩px, অর্থাৎ
       ৭৬৭-এর কম। `screen` না লিখলে প্রতিটা টেবিল কাগজেও কার্ড-লেআউটে ছাপত (এক সারি = এক কার্ড,
       প্রতি ঘরের পাশে লেবেল) — কাগজে যেটা পড়াই যায় না, ওখানে আসল টেবিলই দরকার। */
    @media screen and (max-width: 767px) {
        main .overflow-x-auto { overflow-x: visible; }

        /* 🔴 সার্চ বক্সের হরফ মোবাইলে ১৬px — iOS Safari ১৬px-এর ছোট ইনপুটে ফোকাস করলে
           নিজে থেকেই পাতা জুম করে দেয়, তখন লেখা/কার্সর লাফায় (২০২৬-১০-০৩)। */
        input[data-autosearch], .fp-input, .list-search { font-size: 16px; }

        /* ⚠️ কার্ড-ইন-কার্ড ঠিক করা (২০২৬-০৭-২০, ইউজারের স্ক্রিনশট): টেবিলের মোড়ক
           `.bg-white rounded-2xl shadow` নিজেই একটা সাদা কার্ডের মতো দেখায়, আর ভেতরে প্রতিটা রো-ও
           কার্ড হয়ে যায় — ফলে "একটা কার্ডের ভেতরে আরেকটা কার্ড" দেখাত। মোবাইলে মোড়কটা স্বচ্ছ করে
           দিলে শুধু রো-কার্ডগুলোই পেজের ব্যাকগ্রাউন্ডে ভাসে (ডেস্কটপে টেবিল অপরিবর্তিত)। */
        /* `:has()` আধুনিক ব্রাউজারে চলে; পুরনো ফোনের জন্য layout-bottom.php এর JS একই মোড়কে
           `.table-wrap` ক্লাস বসিয়ে দেয় — দুটোর যেকোনো একটা কাজ করলেই হলো। */
        main .overflow-x-auto:has(> table),
        main .overflow-x-auto.table-wrap {
            background: transparent !important;
            box-shadow: none !important;
            border-radius: 0 !important;
            padding: 0 !important;
        }
        main .overflow-x-auto > table thead { display: none; }
        main .overflow-x-auto > table, main .overflow-x-auto > table tbody { display: block; width: 100%; }
        main .overflow-x-auto > table tr { display: block; border: 1px solid rgb(var(--c-border)); border-radius: 12px; margin: 0 0 12px; padding: 4px 14px; background: rgb(var(--c-surface)); box-shadow: 0 1px 3px rgba(0,0,0,.05); }
        /* 🔴🔴 উপরের `tr { display: block }` নিয়মটা ব্রাউজারের নিজের `[hidden]{display:none}`-কে
           হারিয়ে দিত (ক্লাস/এলিমেন্ট সিলেক্টর UA-স্টাইলশিটের চেয়ে শক্তিশালী) — ফলে **মোবাইলে
           লুকানো সারিগুলো লুকাতই না**। `registrations.php`-এর প্রতিটা সারির নিচে দুটো ভাঁজ-করা
           ড্রয়ার রেন্ডার হয় (টাকার খাতা ~১,১৪৪px + তথ্য ~৪১৬px); ১৯ জনের তালিকায় সেটা
           **২৭,৮৪৮px অদৃশ্য জায়গা** খেয়ে পাতাটাকে ৪৬ স্ক্রিন লম্বা করে দিচ্ছিল, অথচ ডেস্কটপে
           ঠিকই লুকাত (২০২৬-১০-১৫, ইউজারের মোবাইল রিপোর্ট থেকে মেপে ধরা)।
           🔴 ড্রয়ার খোলে `el.hidden = false` দিয়ে (কখনো `style.display` নয়), তাই এই নিয়মে
              খোলা-বন্ধ অক্ষত থাকে; সার্চের `style.display` ইনলাইন বলে সেটাও আগের মতোই চলে। */
        main .overflow-x-auto > table tr[hidden] { display: none; }
        main .overflow-x-auto > table td { display: flex; justify-content: space-between; align-items: center; gap: 14px; padding: 8px 0; border: none !important; text-align: right; background: none !important; min-width: 0; }
        main .overflow-x-auto > table td + td { border-top: 1px solid rgb(var(--c-border) / .5) !important; }
        main .overflow-x-auto > table td::before { content: attr(data-label); font-weight: 600; color: rgb(var(--c-text-muted)); text-align: left; flex-shrink: 0; }
        main .overflow-x-auto > table td:empty { display: none; }
        /* "কোনো ডেটা নেই" ধরনের colspan রো — কার্ড না বানিয়ে স্বাভাবিক কেন্দ্রীভূত রাখি */
        main .overflow-x-auto > table td[colspan] { display: block; text-align: center; }
        main .overflow-x-auto > table td[colspan]::before { content: none; }

        /* ── কার্ডের প্রথম ঘরটা "শিরোনাম" হিসেবে (opt-in: <table class="mcard">) ──
           label:value সারির বদলে বড় বোল্ড টাইটেল — অনেক কার্ডের মধ্যে চোখ বুলিয়ে খুঁজে পাওয়া সহজ হয়।
           ⚠️ opt-in রাখা হয়েছে কারণ কিছু টেবিলের প্রথম ঘর চেকবক্স (courier.php/registrations) —
           সেগুলোতে এটা প্রয়োগ হলে লেআউট ভেঙে যেত। */
        main .overflow-x-auto > table.mcard td:first-child {
            display: block; text-align: left; font-weight: 700; font-size: 15px;
            color: rgb(var(--c-text)); padding: 10px 0 8px; line-height: 1.4;
        }
        main .overflow-x-auto > table.mcard td:first-child::before { content: none; }
        main .overflow-x-auto > table.mcard td:first-child + td { border-top: 1px solid rgb(var(--c-border)) !important; }
        /* অ্যাকশন ঘর (শেষ) — লিংকগুলো বাটনের মতো, ট্যাপ করা সহজ */
        main .overflow-x-auto > table.mcard td:last-child { flex-wrap: wrap; justify-content: flex-end; gap: 8px; padding-top: 10px; }
        main .overflow-x-auto > table.mcard td:last-child a,
        main .overflow-x-auto > table.mcard td:last-child button {
            padding: 6px 14px; border-radius: 8px; background: rgb(var(--c-surface-2)); font-size: 13px;
        }
    }

    /* ── লিস্ট সার্চ (মোবাইলে অনেক আইটেমের মধ্যে দ্রুত খুঁজে বের করতে) ── */
    /* 🔎 হেডারের "সব জায়গায় খুঁজুন" (অডিট A3) */
    .hd-srch { display: none; position: relative; }
    .hd-srch > i, .hd-srch > svg { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); pointer-events: none; color: rgb(var(--c-text-muted)); }
    .hd-srch input { width: 210px; padding: 7px 10px 7px 32px; border: 1px solid rgb(var(--c-border)); border-radius: 10px; background: rgb(var(--c-surface)); color: rgb(var(--c-text)); font-size: 14px; }
    .hd-srch input:focus { outline: none; border-color: rgb(var(--c-primary)); box-shadow: 0 0 0 3px rgb(var(--c-primary) / .15); }
    .hd-srch-ic { display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 10px; color: rgb(var(--c-text-muted)); }
    .hd-srch-ic:hover { background: rgb(var(--c-surface-2)); color: rgb(var(--c-primary)); }
    @media (min-width: 1024px) { .hd-srch { display: block; } .hd-srch-ic { display: none; } }
    .list-search-wrap { position: relative; }
    /* 🔴 `> svg`-ও দরকার — `lucide.createIcons()` `<i data-lucide>`-কে `<svg>` বানিয়ে ফেলে,
       তাই শুধু `> i` লিখলে আইকনটা absolute হতো না আর ইনপুটের **উপরে** আলাদা লাইনে বসত
       (২০২৬-১০-১৩ স্ক্রিনশটে ধরা — জেনেরিক অটো-সার্চের বাক্সেও একই সমস্যা ছিল)। */
    .list-search-wrap > i, .list-search-wrap > svg { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); pointer-events: none; color: rgb(var(--c-text-muted)); }
    .list-search { width: 100%; padding: 11px 14px 11px 38px; border: 1px solid rgb(var(--c-border)); border-radius: 12px; background: rgb(var(--c-surface)); color: rgb(var(--c-text)); font-size: 14px; }
    .list-search:focus { outline: none; border-color: rgb(var(--c-primary)); box-shadow: 0 0 0 3px rgb(var(--c-primary) / .15); }
    /* অ্যাক্সেসিবিলিটি: ডিভাইসে "reduce motion" চালু থাকলে অ্যানিমেশন/ট্রানজিশন প্রায় বন্ধ */
    @media (prefers-reduced-motion: reduce) {
        *, ::before, ::after { animation-duration: .001ms !important; animation-iteration-count: 1 !important; transition-duration: .001ms !important; scroll-behavior: auto !important; }
    }

    /* ── ৪. সুন্দর empty state ── */
    .empty-state { text-align: center; padding: 48px 24px; color: rgb(var(--c-text-muted)); }
    .empty-state .empty-ic { width: 56px; height: 56px; margin: 0 auto 14px; border-radius: 16px; display: grid; place-items: center; background: rgb(var(--c-primary) / .10); color: rgb(var(--c-primary)); }
    .empty-state .empty-ic svg { width: 28px; height: 28px; }

    /* ── ১০. টোস্ট নোটিফিকেশন ── */
    #toast-wrap { position: fixed; top: 18px; right: 18px; z-index: 60; display: flex; flex-direction: column; gap: 10px; max-width: 92vw; }
    .toast { display: flex; align-items: flex-start; gap: 10px; min-width: 260px; max-width: 380px; padding: 13px 15px; border-radius: 12px; background: rgb(var(--c-surface)); border: 1px solid rgb(var(--c-border)); box-shadow: 0 18px 40px -12px rgba(16,24,64,.28); font-size: 14px; color: rgb(var(--c-text)); border-left: 4px solid; animation: toastIn .25s ease; }
    .toast.ok { border-left-color: #059669; } .toast.err { border-left-color: #DC2626; }
    .toast .toast-ic { flex-shrink: 0; margin-top: 1px; } .toast.ok .toast-ic { color: #059669; } .toast.err .toast-ic { color: #DC2626; }
    .toast.hide { animation: toastOut .3s ease forwards; }
    @keyframes toastIn { from { opacity: 0; transform: translateX(24px); } to { opacity: 1; transform: none; } }
    @keyframes toastOut { to { opacity: 0; transform: translateX(24px); } }

    @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; } }

    /* ── ৯. ডার্ক থিম override — সাদা কার্ড/মডাল/হেডার → surface; ছোট গোল knob/dot সাদাই থাকে ── */
    [data-theme="midnight"] .bg-white, [data-theme="teal"] .bg-white, [data-theme="carbon"] .bg-white { background-color: rgb(var(--c-surface)) !important; }
    [data-theme="midnight"] .bg-white.rounded-full, [data-theme="teal"] .bg-white.rounded-full, [data-theme="carbon"] .bg-white.rounded-full { background-color: #fff !important; }
    /* ডার্ক থিমে হালকা-tint ব্যাজ ব্যাকগ্রাউন্ড (bg-*-100/50) একটু গাঢ় করা যাতে টেক্সট পড়া যায় */
    [data-theme="midnight"] [class*="bg-gray-50"], [data-theme="teal"] [class*="bg-gray-50"], [data-theme="carbon"] [class*="bg-gray-50"] { background-color: rgb(var(--c-surface-2)) !important; }
    [data-theme="midnight"] .border, [data-theme="teal"] .border, [data-theme="carbon"] .border { border-color: rgb(var(--c-border)); }

    /* ── 🎨 চেহারা পিকার (skin) — থিম-বিন্দুর পাশে ছোট segmented কন্ট্রোল ── */
    .skin-picker { display: inline-flex; align-items: center; gap: 2px; padding: 2px;
                   border-radius: 999px; background: rgb(var(--c-primary) / .10); }
    .skin-btn { padding: 3px 9px; border: 0; border-radius: 999px; cursor: pointer; background: transparent;
                font-family: var(--font-body); font-size: 11.5px; font-weight: 700; line-height: 1.6;
                color: rgb(var(--c-text-muted)); white-space: nowrap; }
    .skin-btn:hover { color: rgb(var(--c-text)); }
    .skin-btn.on { background: rgb(var(--c-primary)); color: #fff; }

    /* ── 🎨 হেডারের "চেহারা" বোতাম (২০২৬-১২-১০, অডিট A2) ── */
    .hd-look { position: relative; }
    .hd-look > summary { list-style: none; }
    .hd-look > summary::-webkit-details-marker { display: none; }
    .hd-look-btn { display: inline-flex; align-items: center; gap: 6px; cursor: pointer; padding: 6px 10px; border-radius: 999px;
                   font-size: 13px; font-weight: 700; color: rgb(var(--c-text-muted)); background: rgb(var(--c-primary) / .08); user-select: none; }
    .hd-look-btn:hover, .hd-look[open] > .hd-look-btn { color: rgb(var(--c-text)); background: rgb(var(--c-primary) / .16); }
    .hd-look-sw { width: 14px; height: 14px; border-radius: 50%; background: rgb(var(--c-primary)); box-shadow: 0 0 0 2px rgb(var(--c-surface)); }
    .hd-look-pop { position: absolute; right: 0; top: calc(100% + 8px); z-index: 60; width: 290px; padding: 12px;
                   background: rgb(var(--c-surface)); border: 1px solid rgb(var(--c-border)); border-radius: 14px; box-shadow: 0 14px 34px rgba(0,0,0,.18); }
    .hd-look-t { font-size: 12px; font-weight: 800; color: rgb(var(--c-text-muted)); margin: 0 0 6px; }
    .hd-look-t ~ .hd-look-t { margin-top: 12px; }
    .hd-look-pop .theme-picker { flex-wrap: wrap; }
    .hd-look-h { margin-top: 10px; font-size: 11.5px; line-height: 1.5; color: rgb(var(--c-text-muted)); }

    /* ── থিম পিকার ── */
    .theme-picker { display: flex; align-items: center; gap: 6px; }
    .theme-dot { width: 22px; height: 22px; border-radius: 50%; border: 2px solid transparent; cursor: pointer; padding: 0; transition: transform .1s, border-color .15s; }
    .theme-dot:hover { transform: translateY(-1px); }
    .theme-dot.on { border-color: rgb(var(--c-text)); }

    /* ══════════════════════════════════════════════════════════════════════════
       🎨 চেহারা (skin) — রঙ (`data-theme`) থেকে **সম্পূর্ণ আলাদা দ্বিতীয় সুইচ** (২০২৬-১০-০৫)
       `<html data-theme="indigo" data-skin="flat">` — যেকোনো রঙের সাথে যেকোনো চেহারা।

       🔴🔴 "ক্লাসিক" চেহারার জন্য এখানে **একটাও নিয়ম নেই, কখনো লিখবেনও না** — তাহলেই
            উপরের মূল CSS-টাই অবিকল চলে, অর্থাৎ ক্লাসিক = আজকের চেহারার হুবহু নকল।
            এটাই "ফিরে যাওয়ার" নিশ্চয়তা; কোনো শর্ত/ফলব্যাকের উপর ভরসা করতে হয় না।
       🔴 সবই সাধারণ CSS — **Tailwind রিবিল্ড ও মাইগ্রেশন কোনোটাই লাগে না**।
       🔴 ঘন (compact) শান্ত-র (flat) সব নিয়মই পায় — নিচে সিলেক্টরে দুটোই লেখা আছে,
          তাই একটা বদলালে অন্যটাও মিলিয়ে দেখুন।
       ══════════════════════════════════════════════════════════════════════════ */

    /* ── ✍️ শান্ত + 📏 ঘন — দুটোতেই প্রযোজ্য (সমতল চেহারা) ───────────────────── */

    /* ক্যানভাস সমতল — গ্রেডিয়েন্ট ও তিনটা রঙিন আভা বাদ */
    [data-skin="flat"] body, [data-skin="compact"] body { background: rgb(var(--c-bg)); }
    [data-skin="flat"] body::before, [data-skin="compact"] body::before { display: none; }

    /* ছায়া প্রায় বাদ — গভীরতা এখন বর্ডার দিয়ে বোঝানো হয় */
    [data-skin="flat"] .shadow-sm, [data-skin="compact"] .shadow-sm,
    [data-skin="flat"] .shadow,    [data-skin="compact"] .shadow,
    [data-skin="flat"] .shadow-md, [data-skin="compact"] .shadow-md,
    [data-skin="flat"] .shadow-lg, [data-skin="compact"] .shadow-lg { box-shadow: none !important; }
    /* ভাসমান জিনিস (মডাল/টোস্ট/ড্রপডাউন) ছায়া রাখে — নাহলে পেছনের লেখার সাথে মিশে যায় */
    [data-skin="flat"] .shadow-xl, [data-skin="compact"] .shadow-xl,
    [data-skin="flat"] .shadow-2xl, [data-skin="compact"] .shadow-2xl { box-shadow: 0 8px 24px -8px rgba(16,24,64,.28) !important; }

    /* কোণ ১৬px → ৮px */
    [data-skin="flat"] main .bg-white.rounded-2xl, [data-skin="compact"] main .bg-white.rounded-2xl,
    [data-skin="flat"] main .bg-white.rounded-xl,  [data-skin="compact"] main .bg-white.rounded-xl,
    [data-skin="flat"] main .bg-white.rounded-3xl, [data-skin="compact"] main .bg-white.rounded-3xl { border-radius: 8px; }

    /* 🔴 হোভারে কার্ড উঠে আসা বাদ — এটাই ড্রপডাউন ঢেকে যাওয়ার stacking-context বাগের উৎস ছিল */
    [data-skin="flat"] main .bg-white.rounded-2xl:hover, [data-skin="compact"] main .bg-white.rounded-2xl:hover,
    [data-skin="flat"] main .bg-white.rounded-3xl:hover, [data-skin="compact"] main .bg-white.rounded-3xl:hover {
        transform: none; box-shadow: none !important;
    }

    /* বোতাম একরঙা — গ্রেডিয়েন্ট সরালে Tailwind-এর নিজের `background-color`-ই থেকে যায় */
    [data-skin="flat"] [class*="bg-indigo-6"], [data-skin="compact"] [class*="bg-indigo-6"],
    [data-skin="flat"] [class*="bg-indigo-7"], [data-skin="compact"] [class*="bg-indigo-7"],
    [data-skin="flat"] [class*="bg-green-6"], [data-skin="compact"] [class*="bg-green-6"],
    [data-skin="flat"] [class*="bg-emerald-6"], [data-skin="compact"] [class*="bg-emerald-6"],
    [data-skin="flat"] [class*="bg-red-6"], [data-skin="compact"] [class*="bg-red-6"],
    [data-skin="flat"] [class*="bg-amber-6"], [data-skin="compact"] [class*="bg-amber-6"],
    [data-skin="flat"] [class*="bg-orange-"], [data-skin="compact"] [class*="bg-orange-"],
    [data-skin="flat"] [class*="bg-yellow-6"], [data-skin="compact"] [class*="bg-yellow-6"],
    [data-skin="flat"] [class*="bg-blue-6"], [data-skin="compact"] [class*="bg-blue-6"],
    [data-skin="flat"] [class*="bg-purple-6"], [data-skin="compact"] [class*="bg-purple-6"],
    [data-skin="flat"] [class*="bg-fuchsia-6"], [data-skin="compact"] [class*="bg-fuchsia-6"],
    [data-skin="flat"] [class*="bg-pink-6"], [data-skin="compact"] [class*="bg-pink-6"],
    [data-skin="flat"] [class*="bg-gray-8"], [data-skin="compact"] [class*="bg-gray-8"],
    [data-skin="flat"] [class*="bg-gray-9"], [data-skin="compact"] [class*="bg-gray-9"] { background-image: none !important; }
    /* হোভারে লাফানো বাদ, শুধু একটু উজ্জ্বল */
    [data-skin="flat"] a:hover, [data-skin="flat"] button:hover,
    [data-skin="compact"] a:hover, [data-skin="compact"] button:hover { transform: none !important; }

    /* সাইডবার — সমতল প্যানেল, ছায়া নেই */
    [data-skin="flat"] .admin-sidebar, [data-skin="compact"] .admin-sidebar {
        background: rgb(var(--c-surface-2)); box-shadow: none;
    }
    [data-skin="flat"] .nav-link.active, [data-skin="compact"] .nav-link.active {
        background: rgb(var(--c-primary)); box-shadow: none;
    }
    [data-skin="flat"] .nav-link, [data-skin="compact"] .nav-link,
    [data-skin="flat"] .nav-pin > button, [data-skin="compact"] .nav-pin > button { border-radius: 6px; }

    /* ছোট কম্পোনেন্টের কোণও সমান করা */
    [data-skin="flat"] .avatar, [data-skin="compact"] .avatar { background: rgb(var(--c-primary)); }
    [data-skin="flat"] .toast, [data-skin="compact"] .toast,
    [data-skin="flat"] .list-search, [data-skin="compact"] .list-search,
    [data-skin="flat"] .empty-state .empty-ic, [data-skin="compact"] .empty-state .empty-ic,
    [data-skin="flat"] .fp-list, [data-skin="compact"] .fp-list { border-radius: 8px; }

    /* টেবিলে সারি-বিভাজক স্পষ্ট (ছায়া নেই বলে ভরসা এখন রেখার উপর) */
    [data-skin="flat"] main table tbody tr, [data-skin="compact"] main table tbody tr { border-bottom: 1px solid rgb(var(--c-border)); }
    [data-skin="flat"] main table thead th, [data-skin="compact"] main table thead th { border-bottom: 2px solid rgb(var(--c-border)); }

    /* ── 📏 ঘন — শুধু এখানেই বাড়তি (এক পর্দায় বেশি সারি) ──────────────────────── */

    /* 🔴 `line-height` ১.৭৫ → ১.৬-এর নিচে **কখনো নামাবেন না** — বাংলার মাত্রা ও যুক্তাক্ষরের
       জায়গা লাগে, নাহলে অক্ষর একটার উপর আরেকটা চেপে বসে (উপরের body-র কমেন্টও দেখুন)। */
    [data-skin="compact"] body { font-size: 13.5px; line-height: 1.62; }
    [data-skin="compact"] main table { font-size: 13px; }
    [data-skin="compact"] main table th, [data-skin="compact"] main table td { padding-top: .42rem; padding-bottom: .42rem; line-height: 1.5; }
    /* সারির ভেতরের দ্বিতীয়/তৃতীয় লাইন (ফোন · ঠিকানার ইঙ্গিত · ব্যাচ) একটু কাছাকাছি */
    [data-skin="compact"] main table td .text-xs, [data-skin="compact"] main table td .text-\[11px\] { line-height: 1.45; }
    [data-skin="compact"] .nav-link { padding: 7px 11px; font-size: 13px; }
    [data-skin="compact"] .nav-section { padding: 11px 14px 3px; }
    /* কার্ডের ভেতরের ফাঁকা জায়গা — Tailwind-এর p-* ক্লাস ধরে কমানো (একই এলিমেন্টে বসে বলে
       শুধু `[data-skin]` প্রিফিক্সেই specificity জিতে যায়) */
    [data-skin="compact"] main .bg-white.p-6 { padding: 1rem; }
    [data-skin="compact"] main .bg-white.p-5 { padding: .85rem; }
    [data-skin="compact"] main .bg-white.p-4 { padding: .7rem; }
    /* সাইডবার ১৬rem → ১৪rem (মোবাইলে `-translate-x-full` শতকরা হিসাবে, তাই অক্ষত থাকে) */
    @media (min-width: 768px) { [data-skin="compact"] .admin-sidebar { width: 14rem; } }

    /* ══════════════════════════════════════════════════════════════════════════
       🖐️ ছোঁয়া-পর্দা, বেশি কনট্রাস্ট ও ছাপার আলাদা চেহারা (২০২৬-১০-০৪)
       সবই সাধারণ CSS — **Tailwind রিবিল্ড লাগে না**।
       ══════════════════════════════════════════════════════════════════════════ */

    /* ── 🔲 হোভার ইফেক্ট শুধু মাউসে ──
       ফোনে "হোভার" বলে কিছু নেই, কিন্তু ট্যাপ করলে ব্রাউজার **আটকে থাকা হোভার** ধরে রাখে —
       কার্ড উপরে উঠে ওখানেই থেকে যায়, বোতামের রঙও বদলে আটকে থাকে। তাই ছোঁয়া-পর্দায়
       `transform`-ওয়ালা হোভারগুলো বাতিল।
       🔴 গ্লোবাল `*:hover { transform: none }` **কখনো দেবেন না** — সাইডবারের
       `-translate-x-full`/`md:translate-x-0`-ও transform, ছুঁলেই সাইডবার লাফাত। তালিকাটা
       তাই ইচ্ছাকৃতভাবে নির্দিষ্ট, আর নতুন কোনো transform-হোভার লিখলে এখানেও যোগ করুন। */
    @media (hover: none) {
        a[class*="bg-indigo-6"]:hover, button[class*="bg-indigo-6"]:hover,
        a[class*="bg-green-6"]:hover, button[class*="bg-green-6"]:hover, button[class*="bg-emerald-6"]:hover,
        a[class*="bg-red-6"]:hover, button[class*="bg-red-6"]:hover,
        a[class*="bg-orange-"]:hover, button[class*="bg-orange-"]:hover, button[class*="bg-amber-6"]:hover,
        a[class*="bg-blue-6"]:hover, button[class*="bg-blue-6"]:hover,
        a[class*="bg-purple-6"]:hover, button[class*="bg-purple-6"]:hover,
        a[class*="bg-gray-8"]:hover, button[class*="bg-gray-8"]:hover,
        .theme-dot:hover
        { filter: none; transform: none; }
        main .bg-white.rounded-2xl:hover, main .bg-white.rounded-3xl:hover
        { transform: none; box-shadow: 0 1px 3px rgba(0,0,0,.05) !important; }
    }

    /* ── 👆 আঙুলের জন্য বড় ট্যাপ-টার্গেট ──
       🔴 প্রস্থ (`max-width`) দেখে নয়, **pointer** দেখে — তাহলে টাচ-ল্যাপটপ ও ট্যাবলেটও পায়,
       আর মাউসওয়ালা ছোট উইন্ডোতে অযথা বড় হয় না। */
    @media (pointer: coarse) {
        /* ♿ অডিট A5: ছোঁয়া-পর্দায় মূল বোতাম ৪৪px (মেনু খোলা/বন্ধ · লগআউট · সাহায্য) */
        .adm-tap { min-width: 44px; min-height: 44px; } /* display ছোঁয়া হয়নি — md:hidden যেন না ভাঙে */
        .adm-help { position: relative; }
        .adm-help::after { content: ''; position: absolute; inset: -10px; } /* দেখতে ছোট, ছোঁয়ার জায়গা ৪৪px */
        .nav-pin > button { min-width: 40px; min-height: 40px; }
        .fp-clear { min-width: 32px; min-height: 32px; }
        .fp-opt { padding: .7rem .75rem; }
        .theme-dot { width: 32px; height: 32px; }
        main .overflow-x-auto > table.mcard td:last-child a,
        main .overflow-x-auto > table.mcard td:last-child button { padding: 9px 16px; }
    }

    /* ── ♿ "বেশি কনট্রাস্ট" চালু থাকলে ধূসর লেখা গাঢ় ──
       ইঙ্গিতের লাইন/লেবেল রোদে বা কম দৃষ্টিশক্তিতে পড়া কঠিন হয়। */
    @media (prefers-contrast: more) {
        :root { --c-text-muted: var(--c-text); }
        .fp-cap, .empty-state { color: rgb(var(--c-text)); }
        main .border, .toast, .list-search { border-color: rgb(var(--c-text-muted)); }
    }

    /* ── 🖨️ ছাপার চেহারা (কাগজ / "Save as PDF") ──
       কুরিয়ার-পার্সেলের তালিকা, রেজিস্ট্রেশনের বিস্তারিত, আয়-খরচের হিসাব — এগুলো ছাপতে হয়।
       🔴 মোবাইলের কার্ড-লেআউট CSS `@media (max-width: 767px)`-এ, প্রিন্ট আলাদা মিডিয়া বলে
       ওটা এখানে প্রযোজ্য নয় — কাগজে আসল টেবিলই ছাপবে, সেটাই কাম্য।
       🔴 নতুন কোনো বোতাম/ফিল্টার/ভাসমান জিনিস বানালে `.no-print` দিন (নিচের তালিকায়
       যোগ করার চেয়ে সেটাই সহজ ও ভুল কম হয়)। */
    @media print {
        /* কাগজে যা অর্থহীন: নেভিগেশন, ফিল্টার, বোতাম, টোস্ট, মডাল */
        #admin-sidebar, #admin-sidebar-backdrop, header, #toast-wrap,
        #confirm-modal, .theme-picker, .list-search-wrap, .nav-pin,
        .no-print { display: none !important; }

        /* 🔴 ফিল্টার ফর্ম ইচ্ছাকৃতভাবে **লুকানো হয় না** — কাগজে "কোন কোর্স / কোন মাসের তালিকা"
           সেটাই একমাত্র প্রমাণ; সাবমিট বোতামগুলো নিচের নিয়মে এমনিতেই বাদ যায়।
           কিন্তু "নতুন যোগ করুন" ফর্মটা কাগজে নিছক খালি ঘরের সারি — সেটা বাদ (`:has()` না
           চিনলে ফর্মটাই বাদ যায়, কার্ডের খালি বাক্সটা থেকে যায় — ক্ষতি নেই)। */
        main .bg-white:has(form[action*="action=add"]),
        form[action*="action=add"] { display: none !important; }

        /* 🔴 বোতাম/লিংক-বোতাম বাদ, কিন্তু টেবিলের ভেতরের সাধারণ লিংকের লেখা থাকে */
        button, input[type="submit"], a[class*="bg-indigo-6"], a[class*="bg-green-6"],
        a[class*="bg-red-6"], a[class*="bg-blue-6"] { display: none !important; }

        html, body { background: #fff !important; color: #000 !important; }
        body::before { content: none !important; }       /* ব্যাকগ্রাউন্ড আভা */
        .flex.min-h-screen, main { display: block !important; padding: 0 !important; }

        /* কার্ড — ছায়া/গোলাই বাদ, শুধু হালকা দাগ */
        .bg-white, [class*="rounded-"] { background: #fff !important; box-shadow: none !important; }
        main .bg-white { border: 1px solid #ccc !important; border-radius: 0 !important; margin-bottom: 10px; }

        /* টেবিল — স্ক্রল বাদ, বর্ডার দেখা যাক, সারি পাতার মাঝখানে না ভাঙুক */
        .overflow-x-auto { overflow: visible !important; }
        table { width: 100% !important; border-collapse: collapse !important; font-size: 11px; }
        th, td { border: 1px solid #bbb !important; padding: 4px 6px !important; background: #fff !important; color: #000 !important; }
        thead { display: table-header-group; }           /* প্রতি পাতায় কলামের নাম */
        tr, img { break-inside: avoid; page-break-inside: avoid; }

        a { color: #000 !important; text-decoration: none !important; }
        * { animation: none !important; transition: none !important; }

        @page { size: A4; margin: 12mm; }
    }
</style>
<script>
/* 🖼️ ছবির ফাইল হারালে খালি বাক্সের বদলে "No Image" (২০২৬-১২-০৯, অডিট B5) — নিজস্ব onerror থাকা ছবি বাদ */
(function(){var ph='../assets/img/placeholder.svg';function fix(i){if(!i||i.tagName!=='IMG'||i.getAttribute('data-ph')||i.hasAttribute('onerror')||(i.getAttribute('src')||'').indexOf('placeholder')>=0)return;i.setAttribute('data-ph','1');i.src=ph;i.style.objectFit='contain';}
document.addEventListener('error',function(e){fix(e.target);},true);
window.addEventListener('load',function(){var a=document.getElementsByTagName('img');for(var k=0;k<a.length;k++){if(a[k].complete&&a[k].naturalWidth===0&&a[k].getAttribute('src'))fix(a[k]);}});})();
</script>
</head>
<body class="bg-gray-100 min-h-screen">
<div class="flex min-h-screen">
    <!-- মোবাইলে সাইডবার খোলা থাকলে পেছনে অন্ধকার ব্যাকড্রপ, ট্যাপ করলে বন্ধ হয়ে যাবে -->
    <div id="admin-sidebar-backdrop" class="hidden fixed inset-0 bg-black/50 z-40 md:hidden"></div>

    <!-- Sidebar -->
    <aside id="admin-sidebar" class="admin-sidebar w-64 flex-shrink-0 flex flex-col fixed md:static inset-y-0 left-0 z-50 -translate-x-full md:translate-x-0 transition-transform duration-200">
        <div class="p-5 border-b border-gray-200 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl flex items-center justify-center text-white flex-shrink-0" style="background: linear-gradient(135deg, rgb(var(--c-primary)), rgb(var(--c-primary-2)));">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                </span>
                <div>
                    <h1 class="text-base font-bold text-gray-800 leading-tight">EduCenter</h1>
                    <p class="text-xs text-gray-500">Admin Panel</p>
                </div>
            </div>
            <button type="button" id="admin-sidebar-close" class="adm-tap md:hidden p-1.5 rounded-lg hover:bg-gray-100 text-gray-600" aria-label="মেনু বন্ধ করুন" aria-controls="admin-sidebar">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <div class="px-3 pt-3 flex-shrink-0">
            <div class="relative">
                <i data-lucide="search" class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="search" id="sidebar-search" placeholder="পেজ খুঁজুন..." autocomplete="off"
                    class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-200 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>
            <p id="sidebar-search-empty" class="hidden text-xs text-gray-400 text-center mt-2">কিছু পাওয়া যায়নি</p>
        </div>
        <nav id="admin-nav" class="flex-1 p-3 space-y-1 overflow-y-auto">
            <?php
                // ⭐ লিংকগুলো এখন ডেটা থেকে রেন্ডার হয় (admin/includes/nav.php) — তাই "প্রিয়" লিংক
                // উপরে তোলা যায়। নতুন অ্যাডমিন পেজের লিংক **ওখানে** যোগ করুন, এখানে নয়।
                $navGroups = admin_nav_groups();
                $navPins   = nav_pins_get();
                [$navPinned, $navRest] = admin_nav_split($navGroups, $navPins);
                $navHere   = admin_nav_locate($navGroups, $currentFile, (string) $currentEntity);
                $navQs     = (string) ($_SERVER['QUERY_STRING'] ?? '');
                $navReturn = nav_safe_return($currentFile . ($navQs !== '' ? '?' . $navQs : ''));
                $navPinTotal = count($navPinned);

                // একটা সারি = লিংক + (সাজানো মোডে) তারা/তীর বোতাম
                $navRow = function (array $navItem, ?int $navPinIdx = null) use ($currentFile, $currentEntity, $navReturn, $navPinTotal) {
                    ?>
                    <div class="nav-row">
                        <a href="<?= e($navItem['href']) ?>" class="nav-link <?= nav_active($navItem['file'], $currentFile, $navItem['entity'] ?? '', $currentEntity) ?>"><i data-lucide="<?= e($navItem['icon']) ?>" class="w-4 h-4"></i> <?= e($navItem['label']) ?></a>
                        <?php if ($navPinIdx !== null): ?>
                            <?= nav_pin_form('up',   $navItem['key'], '↑', 'উপরে তুলুন',       $navReturn, $navPinIdx === 0) ?>
                            <?= nav_pin_form('down', $navItem['key'], '↓', 'নিচে নামান',       $navReturn, $navPinIdx === $navPinTotal - 1) ?>
                            <?= nav_pin_form('unpin', $navItem['key'], '★', 'প্রিয় থেকে সরান', $navReturn, false, true) ?>
                        <?php else: ?>
                            <?= nav_pin_form('pin', $navItem['key'], '☆', 'প্রিয়তে যোগ করুন', $navReturn) ?>
                        <?php endif; ?>
                    </div>
                    <?php
                };
            ?>

            <div class="flex items-center justify-end px-1.5 pb-1">
                <button type="button" id="nav-arrange-btn" class="text-[11px] font-bold px-2 py-1 rounded-lg bg-gray-100 text-gray-500" title="প্রিয় লিংক সাজান — শেষ হলে আবার চাপুন (লক)">⭐ সাজান</button>
            </div>

            <?php if ($navPinned): ?>
                <p class="nav-section">⭐ প্রিয়</p>
                <?php foreach ($navPinned as $navIdx => $navItem) { $navRow($navItem, $navIdx); } ?>
                <form method="post" action="nav-pins.php" class="nav-pin px-1.5 mt-1">
                    <?= csrf_field() ?>
                    <input type="hidden" name="pin_action" value="reset">
                    <input type="hidden" name="return_url" value="<?= e($navReturn) ?>">
                    <button type="submit" class="text-[11px] text-gray-400" title="শুরুর তালিকায় ফিরে যান">↩ ডিফল্টে ফেরান</button>
                </form>
            <?php endif; ?>

            <?php // 🗂️ ১০টা মেনু — প্রতিটার একটাই লিংক (প্রথম অনুমোদিত পাতায়); ঐ মেনুর বাকি পাতা
                  // পাতার উপরে ট্যাব হয়ে আসে (admin_hub_tabs_html)। ভেতরের পাতাগুলো `.nav-sub`-এ
                  // লুকানো থাকে — শুধু "সাজান" (পিন করতে) বা সার্চ চলাকালে দেখা যায়।
                  // 🔴 পিন করা পাতা মেনু থেকে সরানো হয় না (মেনুর লিংক প্রথম পাতায় যায়, সরালে বদলে যেত)।
            if ($navPinned): ?><p class="nav-section">📂 মেনু</p><?php endif; ?>
            <?php foreach ($navGroups as $navGi => $navGroup):
                $navHubOn = $navHere && $navHere[0] === $navGi; ?>
                <div class="nav-hubwrap<?= $navHubOn ? ' open' : '' ?>">
                <?php if (count($navGroup['items']) === 1): ?>
                    <?php $navRow($navGroup['items'][0]); ?>
                <?php else: ?>
                    <div class="nav-row nav-hub">
                        <a href="<?= e($navGroup['items'][0]['href']) ?>" class="nav-link <?= $navHubOn ? 'hub-on' : '' ?>"><i data-lucide="<?= e($navGroup['icon'] ?? 'folder') ?>" class="w-4 h-4"></i> <span class="flex-1 min-w-0 truncate"><?= e(trim(preg_replace('/^\S+\s/u', '', $navGroup['section']))) ?></span></a>
                        <?php // ▸ তীর = শুধু এই মেনুর পাতাগুলো সাইডবারে খোলা/বন্ধ (পাতা বদলায় না); নামে চাপলে আগের মতোই প্রথম পাতা ?>
                        <button type="button" class="nav-hub-tg" data-hub-toggle aria-expanded="<?= $navHubOn ? 'true' : 'false' ?>" aria-controls="navsub-<?= (int) $navGi ?>" title="এই মেনুর পাতাগুলো দেখুন / লুকান"><span class="nav-hub-n"><?= count($navGroup['items']) ?></span><span class="nav-hub-chev" aria-hidden="true">▸</span><span class="sr-only"> — পাতাগুলো দেখুন</span></button>
                    </div>
                    <div class="nav-sub" id="navsub-<?= (int) $navGi ?>">
                        <?php foreach ($navGroup['items'] as $navItem) {
                            $navPi = array_search($navItem['key'], array_column($navPinned, 'key'), true);
                            if ($navPi === false) { $navRow($navItem); }
                            else { ?><div class="nav-row"><a href="<?= e($navItem['href']) ?>" class="nav-link <?= nav_active($navItem['file'], $currentFile, $navItem['entity'] ?? '', $currentEntity) ?>"><i data-lucide="<?= e($navItem['icon']) ?>" class="w-4 h-4"></i> <?= e($navItem['label']) ?></a><?= nav_pin_form('unpin', $navItem['key'], '★', 'প্রিয় থেকে সরান', $navReturn, false, true) ?></div><?php }
                        } ?>
                    </div>
                <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <?php
            $adminName = current_admin_name();
            $nameParts = preg_split('/\s+/', trim($adminName));
            $adminInitials = mb_strtoupper(mb_substr($nameParts[0] ?? 'A', 0, 1) . (isset($nameParts[1]) ? mb_substr($nameParts[1], 0, 1) : ''), 'UTF-8');
        ?>
        <?php // থিম পিকার সাইডবারেও — মোবাইলে হেডারের ক্লাস্টার লুকানো থাকে (জায়গার অভাবে), তাই
              // মোবাইল ইউজার এখান থেকেই (হ্যামবার্গার মেনু → নিচে) থিম বদলাতে পারেন। md+ এ হেডারেরটাই
              // যথেষ্ট, তাই এটা সেখানে লুকানো (md:hidden)। দুইটা পিকারই একই JS হ্যান্ডলার ব্যবহার করে। ?>
        <div class="p-3 border-t border-gray-200 md:hidden">
            <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wide mb-2 px-1.5">থিম</p>
            <div class="theme-picker flex-wrap gap-2 px-1.5" data-theme-picker title="থিম বেছে নিন">
                <button type="button" class="theme-dot" data-theme-id="indigo"   style="background:#4F46E5" title="Indigo" aria-label="রঙ: Indigo"></button>
                <button type="button" class="theme-dot" data-theme-id="emerald"  style="background:#059669" title="Emerald" aria-label="রঙ: Emerald"></button>
                <button type="button" class="theme-dot" data-theme-id="amber"    style="background:#C2410C" title="Amber" aria-label="রঙ: Amber"></button>
                <button type="button" class="theme-dot" data-theme-id="plum"     style="background:#9333EA" title="Plum" aria-label="রঙ: Plum"></button>
                <button type="button" class="theme-dot" data-theme-id="kids"     style="background:#F97316" title="Kids" aria-label="রঙ: Kids"></button>
                <span class="w-px h-4 bg-gray-300 mx-0.5"></span>
                <button type="button" class="theme-dot" data-theme-id="midnight" style="background:#818CF8" title="Midnight (dark)" aria-label="রঙ: Midnight (dark)"></button>
                <button type="button" class="theme-dot" data-theme-id="teal"     style="background:#2DD4BF" title="Teal (dark)" aria-label="রঙ: Teal (dark)"></button>
                <button type="button" class="theme-dot" data-theme-id="carbon"   style="background:#F59E0B" title="Carbon (dark)" aria-label="রঙ: Carbon (dark)"></button>
            </div>
            <div class="px-1.5 mt-2"><?php // 🎨 চেহারা পিকার — `[data-skin-picker]` দিয়ে চিহ্নিত, দুটো ইনস্ট্যান্স layout-bottom-এর JS একসাথে সিঙ্কে রাখে ?>
<div class="skin-picker" data-skin-picker title="চেহারা বেছে নিন">
    <button type="button" class="skin-btn" data-skin-id="classic" title="আজকের চেহারা — ছায়া, গোল কোণ, গ্রেডিয়েন্ট">ক্লাসিক</button>
    <button type="button" class="skin-btn" data-skin-id="flat"    title="সমতল — ছায়া নেই, একরঙা বোতাম, পড়তে সহজ">শান্ত</button>
    <button type="button" class="skin-btn" data-skin-id="compact" title="ঘন — এক পর্দায় বেশি সারি">ঘন</button>
</div></div>
        </div>
        <div class="p-3 border-t border-gray-200">
            <div class="flex items-center gap-2.5 px-1.5 py-1.5">
                <span class="avatar avatar-md"><?= e($adminInitials) ?></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-gray-800 truncate leading-tight"><?= e($adminName) ?></p>
                    <p class="text-xs text-gray-500">অ্যাডমিন</p>
                </div>
                <?php // 🔴 লগআউট এখন POST + CSRF (অডিট S5) — লিংক নয়, ছোট ফর্ম ?>
                <form method="post" action="logout.php" class="flex-shrink-0" style="margin:0">
                    <?= csrf_field() ?>
                    <button type="submit" title="লগআউট" aria-label="লগআউট" class="adm-tap p-2 rounded-lg text-gray-500 hover:text-red-600 hover:bg-red-50">
                        <i data-lucide="log-out" class="w-4 h-4"></i>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- Main -->
    <div class="flex-1 flex flex-col min-w-0">
        <header class="bg-white border-b border-gray-200 px-4 md:px-6 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" id="admin-sidebar-open" class="adm-tap md:hidden p-2 rounded-lg hover:bg-gray-100 flex-shrink-0" aria-label="মেনু খুলুন" aria-controls="admin-sidebar" aria-expanded="false">
                    <i data-lucide="menu" class="w-5 h-5 text-gray-700"></i>
                </button>
                <div class="min-w-0">
                    <?php if ($currentFile !== 'index.php'): ?>
                    <div class="hidden sm:flex items-center gap-1.5 text-sm text-gray-500 leading-none mb-1">
                        <a href="index.php" class="inline-flex items-center gap-1 hover:text-indigo-600"><i data-lucide="home" class="w-4 h-4"></i> হোম</a>
                        <span>›</span>
                        <span class="text-gray-600 font-semibold truncate"><?= isset($pageTitle) ? e($pageTitle) : '' ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="flex items-center gap-2 min-w-0">
                        <h2 class="font-bold text-gray-800 text-lg sm:text-xl truncate leading-tight"><?= isset($pageTitle) ? e($pageTitle) : '' ?></h2>
                        <?php $pageHelp = admin_page_help($currentFile); if ($pageHelp): ?>
                        <button type="button" onclick="showPageHelp(this)" data-help-title="<?= e($pageHelp[0]) ?>" data-help-text="<?= e($pageHelp[1]) ?>"
                            class="adm-help flex-shrink-0 w-6 h-6 inline-flex items-center justify-center rounded-full bg-indigo-100 text-indigo-600 hover:bg-indigo-200 font-bold text-sm leading-none" title="এই পেজ সম্পর্কে সাহায্য" aria-label="সাহায্য">?</button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <!-- মোবাইলে (sm এর নিচে) পুরো ডান ক্লাস্টার (থিম পিকার + নাম) লুকানো — নাহলে ৮টা রঙের ডট
                 হেডারের জায়গা নিয়ে পেজ টাইটেল চাপা দিত। থিম বদলানো ট্যাবলেট/ডেস্কটপে (sm+) থাকবে। -->
            <div class="flex items-center gap-2 flex-shrink-0">
<?php // 🔎 সব জায়গায় খোঁজা (অডিট A3) — বড় পর্দায় বাক্স, ছোট পর্দায় শুধু আইকন-লিংক ?>
            <form method="get" action="search.php" class="hd-srch no-print" role="search">
                <i data-lucide="search" class="w-4 h-4"></i>
                <input type="search" name="q" placeholder="নম্বর বা নাম খুঁজুন…" aria-label="সব জায়গায় খুঁজুন"
                       value="<?= $currentFile === 'search.php' ? e(trim((string) ($_GET['q'] ?? ''))) : '' ?>">
            </form>
            <a href="search.php" class="hd-srch-ic adm-tap no-print" title="সব জায়গায় খুঁজুন" aria-label="সব জায়গায় খুঁজুন"><i data-lucide="search" class="w-5 h-5"></i></a>
            <div class="hidden sm:flex items-center gap-3 flex-shrink-0">
                <!-- থিম পিকার — রঙের বিন্দুতে ক্লিক করলে পুরো প্যানেলের থিম বদলায় (localStorage এ সেভ হয়) -->
<?php // 🎨 চেহারা ও রঙ — একটা "🎨 চেহারা" বোতামের ভেতরে (২০২৬-১২-১০, অডিট A2)। পিকার দুটো আগের মতোই
      //    `[data-skin-picker]`/`[data-theme-picker]` — layout-bottom-এর JS অপরিবর্তিত; খোলা/বন্ধ নিচের ছোট স্ক্রিপ্টে। ?>
                <details class="hd-look no-print">
                <summary class="hd-look-btn" title="চেহারা ও রঙ বদলান"><span class="hd-look-sw" aria-hidden="true"></span>চেহারা<i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></summary>
                <div class="hd-look-pop">
                <div class="hd-look-t">চেহারা</div>
                <div class="skin-picker" data-skin-picker title="চেহারা বেছে নিন">
                    <button type="button" class="skin-btn" data-skin-id="classic" title="আজকের চেহারা — ছায়া, গোল কোণ, গ্রেডিয়েন্ট">ক্লাসিক</button>
                    <button type="button" class="skin-btn" data-skin-id="flat"    title="সমতল — ছায়া নেই, একরঙা বোতাম, পড়তে সহজ">শান্ত</button>
                    <button type="button" class="skin-btn" data-skin-id="compact" title="ঘন — এক পর্দায় বেশি সারি">ঘন</button>
                </div>
                <div class="hd-look-t">রঙ</div>
                <div class="theme-picker" id="admin-theme-picker" data-theme-picker title="থিম বেছে নিন">
                    <button type="button" class="theme-dot" data-theme-id="indigo"  style="background:#4F46E5" title="Indigo" aria-label="রঙ: Indigo"></button>
                    <button type="button" class="theme-dot" data-theme-id="emerald" style="background:#059669" title="Emerald" aria-label="রঙ: Emerald"></button>
                    <button type="button" class="theme-dot" data-theme-id="amber"   style="background:#C2410C" title="Amber" aria-label="রঙ: Amber"></button>
                    <button type="button" class="theme-dot" data-theme-id="plum"    style="background:#9333EA" title="Plum" aria-label="রঙ: Plum"></button>
                    <button type="button" class="theme-dot" data-theme-id="kids"    style="background:#F97316" title="Kids" aria-label="রঙ: Kids"></button>
                    <span class="w-px h-4 bg-gray-300 mx-0.5"></span>
                    <button type="button" class="theme-dot" data-theme-id="midnight" style="background:#818CF8" title="Midnight (dark)" aria-label="রঙ: Midnight (dark)"></button>
                    <button type="button" class="theme-dot" data-theme-id="teal"     style="background:#2DD4BF" title="Teal (dark)" aria-label="রঙ: Teal (dark)"></button>
                    <button type="button" class="theme-dot" data-theme-id="carbon"   style="background:#F59E0B" title="Carbon (dark)" aria-label="রঙ: Carbon (dark)"></button>
                </div>
                <div class="hd-look-h">বাম পাশে আলো, ডান পাশে অন্ধকার রঙ। এই ব্রাউজারে মনে থাকে।</div>
                </div>
                </details>
                <span class="adm-hname text-sm text-gray-600 hidden sm:inline"><?= e(current_admin_name()) ?></span>
            </div>
            <?php // 🚪 উপরেও লগআউট (২০২৬-১২-০৭, ইউজারের চাওয়া) — সাইডবারের একই POST + CSRF ফর্ম, ফোনেও দেখায় ?>
            <form method="post" action="logout.php" class="no-print flex-shrink-0" style="margin:0">
                <?= csrf_field() ?>
                <button type="submit" title="লগআউট" aria-label="লগআউট" class="adm-tap p-2 rounded-lg text-gray-500 hover:text-red-600 hover:bg-red-50" style="display:inline-flex;align-items:center;gap:.35rem;font-size:.85rem;font-weight:600">
                    <i data-lucide="log-out" class="w-4 h-4"></i><span class="hidden sm:inline">লগআউট</span>
                </button>
            </form>
            </div>
        </header>
        <main class="p-4 md:p-6 flex-1">
        <?= admin_hub_tabs_html($navGroups, $navHere) ?>
        <?php $flash = get_flash(); if ($flash): ?>
            <div id="toast-wrap">
                <div class="toast <?= $flash['type'] === 'error' ? 'err' : 'ok' ?>" data-toast>
                    <span class="toast-ic"><i data-lucide="<?= $flash['type'] === 'error' ? 'alert-circle' : 'check-circle-2' ?>" class="w-5 h-5"></i></span>
                    <span class="flex-1 leading-snug"><?= e($flash['message']) ?></span>
                    <button type="button" onclick="this.closest('.toast').remove()" class="text-gray-400 hover:text-gray-600 flex-shrink-0" aria-label="বন্ধ করুন"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
            </div>
        <?php endif; ?>
