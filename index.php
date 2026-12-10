<?php
require_once __DIR__ . '/includes/functions.php';

$pageTitle = ''; // হোম পেজে ব্রাউজার-ট্যাবে শুধু সাইটের নাম দেখাবে (আগে "হোম - " prefix ছিল)
$activePage = 'home';
$pageDescription = get_setting('site_meta_description') ?: (get_setting('site_name', 'EduCenter') . ' — উন্নতমানের কোর্স, ওয়ার্কশিট ও শিক্ষা উপকরণ। বিশেষজ্ঞ শিক্ষকদের তত্ত্বাবধানে আধুনিক শিক্ষা পদ্ধতি।');

$db = get_db();
// 🔴 সব সক্রিয় ব্যাচ একবারেই তোলা হয় — নিচের তিনটা জিনিস (গণনা · "সময় শেষ হয়ে আসছে" পট্টি ·
//    হোমপেজের ৩টা কার্ড) এই একটা ফলাফল থেকেই হয়, তিনটা আলাদা কোয়েরি নয়।
//    `cb.*` রাখা হয়েছে যাতে registration_deadline মাইগ্রেশনের আগেও কোয়েরিটা না ভাঙে।
$allBatches = $db->query(
    'SELECT cb.*, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id
     WHERE cb.is_active = 1 ORDER BY cb.sort_order ASC, cb.id ASC'
)->fetchAll();

// এখন কয়টা কোর্সে ভর্তি চলছে — হোমপেজে হাইলাইট করার জন্য।
// 🔴 গণনা SQL-এ নয়, PHP-তে course_reg_open() দিয়ে — ভর্তির শেষ সময় (registration_deadline)
// পেরিয়ে যাওয়া ব্যাচও SQL-এ registration_open = 1 থাকে, ওটা গুনলে সংখ্যাটা বেশি দেখাত।
// (SQL-এ NOW() দিয়ে করা যেত না — MySQL সার্ভারের টাইমজোন ঢাকার সাথে না-ও মিলতে পারে।)
$openCourseCount = 0;
// ⏳ যেসব ব্যাচে ঘড়ি চলছে — হোমপেজের উপরের পট্টিতে (ইউজার: "কাউন্টডাউন চলছে এমন কোর্স
//    ওয়েবসাইটে এসেই যেন নজরে পড়ে")। শেষ হওয়ার সময় যত কাছে, তত আগে।
$deadlineCourses = [];
foreach ($allBatches as $cbRow) {
    if (!course_reg_open($cbRow)) {
        continue;
    }
    $cbTs = course_deadline_ts($cbRow['registration_deadline'] ?? '');
    if ($cbTs !== null) {
        $cbRow['_deadline_ts'] = $cbTs;
        $deadlineCourses[] = $cbRow;
    }
}
usort($deadlineCourses, fn($a, $b) => $a['_deadline_ts'] <=> $b['_deadline_ts']);
// 🧭 হিরোর বোতামের সংখ্যা — কোর্স পাতার সারাংশের হুবহু নিয়ম (cix_unique(): এক কোর্সের একাধিক ব্যাচ একবার;
//    খোলা ব্যাচ আছে এমন কোর্স "আগ্রহ জানান"-এ নয়)। ব্যাচের নাম কোথাও দেখানো হয় না।
$heroOpen = cix_unique(array_values(array_filter($allBatches, fn($c) => course_reg_open($c))));
$heroSoon = array_diff_key(cix_unique(array_values(array_filter($allBatches, fn($c) => !course_reg_open($c)))), $heroOpen);
$heroAll  = count($heroOpen) + count($heroSoon);
// 🔴 চিপ/ফুটারের "এখন N টি কোর্সে ভর্তি চলছে" — হিরোর বোতামের সাথে একই সংখ্যা (কোর্স ধরে, ব্যাচ নয়; ২০২৬-১২-০৯)
$openCourseCount = count($heroOpen);
$deadlineCourses = array_slice($deadlineCourses, 0, 3);   // পট্টিতে সর্বোচ্চ ৩টা, নাহলে হিরোকেই ঢেকে দিত

// হোমপেজের ৩টা কার্ড — 🔴 ঘড়ি-চলা ব্যাচ সবার আগে (সময় যত কাছে তত আগে), তারপর আগের
// নিয়মেই খোলা ভর্তি আগে, তারপর অ্যাডমিনের নিজের ক্রম।
$featuredCourses = $allBatches;
// 🔴 ২০২৬-১১-১৯: কোর্স পাতার একই নিয়ম — ঘড়ি-চলা ব্যাচ আগে (সময় যত কাছে তত আগে), তারপর বাকি
// খোলা ব্যাচ নতুন আগে (course_sort_newest()), তারপর বন্ধ। আগে কাঁচা registration_open আর
// কোর্স-ভিত্তিক sort_order দেখত, তাই ডেডলাইন পেরোনো ব্যাচও উপরে থাকত আর ক্রম এলোমেলো লাগত।
$fcOpen  = course_sort_newest(array_values(array_filter($featuredCourses, fn($c) => course_reg_open($c))));
$fcShut  = course_sort_newest(array_values(array_filter($featuredCourses, fn($c) => !course_reg_open($c))));
$fcClock = array_values(array_filter($fcOpen, fn($c) => course_deadline_ts($c['registration_deadline'] ?? '') !== null));
usort($fcClock, fn($a, $b) => course_deadline_ts($a['registration_deadline'] ?? '') <=> course_deadline_ts($b['registration_deadline'] ?? ''));
$fcRest  = array_values(array_filter($fcOpen, fn($c) => course_deadline_ts($c['registration_deadline'] ?? '') === null));
$featuredCourses = array_merge($fcClock, $fcRest, $fcShut);
$featuredCourses = array_slice($featuredCourses, 0, 3);
// 🔴 ওয়ার্কশিট ও প্রোডাক্টও হোমপেজে (২০২৬-০৯-২৭, ইউজার: "প্রোডাক্ট পেইজে মেনু থেকে খুঁজতে
//    হয়, যেটা অনেকেই করবে না")। নিচের স্টিকি বারে ঠিক ৫টা স্লট বলে ওখানে জায়গা নেই
//    (CLAUDE.md-এর নিয়ম) — তাই স্ক্রল করলেই সামনে পড়ে, এভাবেই সমাধান।
//    ⚠️ তালিকা-পেজের হুবহু একই ক্রম (`sort_order ASC, id ASC`), শুধু LIMIT 3।
$featuredWorksheets = $db->query('SELECT * FROM worksheets WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 3')->fetchAll();
$featuredProducts   = $db->query('SELECT * FROM products   WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 3')->fetchAll();
$siteName = get_setting('site_name', 'EduCenter');

// হোমপেজ "সংখ্যায় সাফল্য" স্ট্যাট — অ্যাডমিন সেটিংস থেকে (খালি হলে ডিফল্ট)।
// 🔴 তালিকা ও ডিফল্ট এখন শেয়ার্ড `site_stats()`-এ (functions.php) — ফুটারের ট্রাস্ট-সারিও
//    এটাই পড়ে, তাই দুই জায়গার সংখ্যা কখনো আলাদা হয়ে যায় না।
$stats = site_stats();

require __DIR__ . '/includes/site-header.php';
?>

<div class="space-y-12 sm:space-y-20">
    <section class="hero-main relative text-center gradient-bg text-white py-14 sm:py-20 rounded-3xl shadow-2xl overflow-hidden">
        <div class="absolute inset-0 bg-black/10"></div>
        <div class="hero-blob w-72 h-72 -top-20 -right-16"></div>
        <div class="hero-blob w-72 h-72 -bottom-24 -left-20"></div>
        <div class="relative z-10 px-4">
            <span class="eyebrow-badge on-dark">
                <i data-lucide="graduation-cap" class="w-4 h-4"></i> বিশ্বস্ত শিক্ষা প্ল্যাটফর্ম
            </span>
            <h1 class="hero-h1 text-4xl sm:text-6xl font-black mb-6 hero-text leading-tight">শিক্ষার নতুন দিগন্ত</h1>
            <p class="hero-sub text-lg sm:text-2xl mb-6 max-w-3xl mx-auto font-light leading-relaxed opacity-95">আমাদের সাথে যুক্ত হয়ে পেয়ে যান উন্নতমানের শিক্ষা এবং দক্ষতা উন্নয়নের সুযোগ</p>
            <?php // 🧭 হিরোর চারটা বোতাম (২০২৬-১১-২০) — কোর্স পাতার .cix বোতামের ধাঁচে, একটু চিকন; স্টাইল .hb-* (style.css)। ?>
            <?php $loggedIn = !empty($_SESSION['user_id']); ?>
            <div class="hb-grid">
                <a href="courses" class="hb-btn hb-all"><i data-lucide="layout-grid" class="w-5 h-5"></i><span>সব কোর্স</span><?php if ($heroAll): ?><em class="hb-n"><?= (int) $heroAll ?>টি</em><?php endif; ?></a>
                <?php if ($heroOpen): ?>
                <a href="courses#cix-open" class="hb-btn hb-open"><i data-lucide="book-open" class="w-5 h-5"></i><span>ভর্তি চলছে</span><em class="hb-n"><?= count($heroOpen) ?>টি কোর্স</em></a>
                <?php endif; ?>
                <?php if ($heroSoon): ?>
                <a href="courses#cix-closed" class="hb-btn hb-soon"><i data-lucide="bell" class="w-5 h-5"></i><span>আগ্রহ জানান</span><em class="hb-n"><?= count($heroSoon) ?>টি কোর্স</em></a>
                <?php endif; ?>
                <a href="<?= $loggedIn ? 'account' : 'account-login' ?>" class="hb-btn hb-login"><i data-lucide="<?= $loggedIn ? 'layout-dashboard' : 'log-in' ?>" class="w-5 h-5"></i><span><?= $loggedIn ? 'আপনার ড্যাশবোর্ড' : 'অভিভাবক লগইন' ?></span></a>
            </div>
            <?= fb_follow_hero_html() ?>
        </div>
    </section>

    <?php // ⏳ "ভর্তির সময় শেষ হয়ে আসছে" — হিরোর ঠিক নিচে, স্ক্রল না করেই চোখে পড়ে।
          // 🔴 কার্ড নয়, সরু সারি — নিচের কোর্স-গ্রিডে একই কোর্স আবার আসবে, পুরো কার্ড
          //    দিলে হোমপেজে একই জিনিস দুইবার দেখাত। কিছু না থাকলে পুরো অংশটাই রেন্ডার হয় না। ?>
    <?php if ($deadlineCourses): ?>
    <section class="cd-strip">
        <div class="cd-strip-head">⏳ ভর্তির সময় শেষ হয়ে আসছে</div>
        <div class="cd-strip-sub">সময় শেষ হলে এই ব্যাচে আর ভর্তি নেওয়া যাবে না</div>
        <div class="cd-strip-list">
            <?php foreach ($deadlineCourses as $dc): ?>
            <a href="course-register?course_id=<?= (int) $dc['id'] ?>" class="cd-row">
                <span class="cd-row-main">
                    <span class="cd-row-title"><?= e($dc['title']) ?></span>
                    <?php // 🔴 ব্যাচের নাম পাবলিক সাইটে দেখানো হয় না (২০২৬-১১-১৯) ?>
                </span>
                <?= render_countdown_html($dc, 'course') ?>
                <span class="cd-row-go">ভর্তি হন →</span>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <section>
        <div class="text-center mb-14 sm:mb-16 section-heading home-head">
            <span class="eyebrow-badge">
                <i data-lucide="flame" class="w-4 h-4"></i> জনপ্রিয় কোর্স
            </span>
            <h2 class="text-3xl sm:text-5xl font-black mb-4 text-gray-800">সেরা মানের কোর্স সমূহ</h2>
            <p class="text-lg sm:text-xl text-gray-600 max-w-2xl mx-auto">বিশেষজ্ঞ শিক্ষকদের তত্বাবধানে প্রস্তুতকৃত পাঠক্রম</p>
            <?php if ($openCourseCount > 0): ?>
                <div class="inline-flex items-center gap-2 mt-5 bg-green-50 text-green-700 border border-green-200 px-4 py-2 rounded-full font-bold text-sm sm:text-base">
                    <span class="cro-dot" style="width:9px;height:9px;border-radius:50%;background:#16a34a;display:inline-block;"></span>
                    এখন <?= (int) $openCourseCount ?> টি কোর্সে ভর্তি চলছে
                </div>
            <?php endif; ?>
        </div>
        <?php // 👶 বয়সের চিপ (২০২৬-১১-২৭) — চাপলে ঐ বয়সের ফিল্টার চালু অবস্থায় কোর্স পাতা খোলে ?>
        <?= render_age_chips($allBatches, 'link') ?>
        <?php if ($featuredCourses): ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-8">
            <?= implode('', array_map(fn($c) => render_item_card($c, 'course'), $featuredCourses)) ?>
        </div>
        <div class="text-center mt-12">
            <a href="courses" class="inline-flex items-center gap-2 text-indigo-600 font-bold text-lg hover:gap-3 transition-all">
                সব কোর্স দেখুন <i data-lucide="arrow-right" class="w-5 h-5"></i>
            </a>
        </div>
        <?php else: ?>
            <p class="text-center text-gray-500">এখনো কোনো কোর্স যোগ করা হয়নি।</p>
        <?php endif; ?>
    </section>

    <?php
    // 📝🛍️ ওয়ার্কশিট ও প্রোডাক্ট — কোর্স সেকশনের হুবহু একই কাঠামো (eyebrow + হেডিং + ৩টা কার্ড
    //    + "সব ... দেখুন" লিংক)। 🔴 কিছু না থাকলে সেকশনটাই দেখায় না (খালি শিরোনাম ঝুলবে না)।
    //    কার্ড বিদ্যমান `render_item_card()` থেকেই, তাই নতুন কোনো CSS/Tailwind ক্লাস লাগেনি।
    $homeRows = [
        ['items' => $featuredWorksheets, 'type' => 'worksheet', 'icon' => 'file-text', 'eyebrow' => 'অনুশীলন',
         'title' => 'ওয়ার্কশিট সমূহ', 'sub' => 'ঘরে বসেই শিশুর হাতের লেখা ও অঙ্কের অনুশীলন',
         'url' => 'worksheets', 'more' => 'সব ওয়ার্কশিট দেখুন'],
        ['items' => $featuredProducts, 'type' => 'product', 'icon' => 'shopping-bag', 'eyebrow' => 'শিক্ষা উপকরণ',
         'title' => 'আমাদের প্রোডাক্ট', 'sub' => 'শিশুর শেখার সঙ্গী — বই, রঙ ও শিক্ষা উপকরণ',
         'url' => 'products', 'more' => 'সব প্রোডাক্ট দেখুন'],
    ];
    foreach ($homeRows as $hr):
        if (!$hr['items']) continue;
    ?>
    <section>
        <div class="text-center mb-14 sm:mb-16 section-heading">
            <span class="eyebrow-badge">
                <i data-lucide="<?= e($hr['icon']) ?>" class="w-4 h-4"></i> <?= e($hr['eyebrow']) ?>
            </span>
            <h2 class="text-3xl sm:text-5xl font-black mb-4 text-gray-800"><?= e($hr['title']) ?></h2>
            <p class="text-lg sm:text-xl text-gray-600 max-w-2xl mx-auto"><?= e($hr['sub']) ?></p>
        </div>
        <?php // 📱 U3 (২০২৬-১১-১৪): ফোনে কার্ডগুলো নিচে-নিচে না সাজিয়ে পাশাপাশি সোয়াইপ-সারিতে
              // (`.home-rail`, style.css) — হোমপেজ অনেক ছোট হয়, কার্ড সবই থাকে। ট্যাবলেট/ডেস্কটপে আগের গ্রিড। ?>
        <div class="home-rail grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-8">
            <?= implode('', array_map(fn($it) => render_item_card($it, $hr['type']), $hr['items'])) ?>
        </div>
        <?php if (count($hr['items']) > 1): ?>
            <p class="home-rail-hint">← পাশে সরিয়ে আরও দেখুন →</p>
        <?php endif; ?>
        <div class="text-center mt-8 sm:mt-12">
            <a href="<?= e($hr['url']) ?>" class="inline-flex items-center gap-2 text-indigo-600 font-bold text-lg hover:gap-3 transition-all">
                <?= e($hr['more']) ?> <i data-lucide="arrow-right" class="w-5 h-5"></i>
            </a>
        </div>
    </section>
    <?php endforeach; ?>

    <section class="relative gradient-bg py-12 sm:py-16 rounded-3xl text-white shadow-2xl overflow-hidden">
        <div class="hero-blob w-64 h-64 -top-16 -left-16"></div>
        <div class="text-center mb-10 px-4 relative z-10">
            <span class="eyebrow-badge on-dark">
                <i data-lucide="bar-chart-3" class="w-4 h-4"></i> আমাদের অর্জন
            </span>
            <h2 class="text-3xl sm:text-4xl font-bold mb-3">সংখ্যায় সাফল্যের গল্প</h2>
            <p class="text-lg sm:text-xl opacity-90"><?= e($siteName) ?> এর সাথে হাজারো শিক্ষার্থীর যাত্রা</p>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-8 px-4 relative z-10">
            <?php foreach ($stats as $s): ?>
            <div class="text-center stats-card p-6 sm:p-8 rounded-2xl">
                <div class="icon-circle mx-auto mb-4 bg-<?= $s['color'] ?>-100 text-<?= $s['color'] ?>-600"><i data-lucide="<?= e($s['icon']) ?>" class="w-6 h-6"></i></div>
                <div class="text-3xl sm:text-5xl font-black text-<?= $s['color'] ?>-600 mb-2" data-countup="<?= e($s['value']) ?>"><?= e($s['value']) ?></div>
                <p class="text-gray-700 font-semibold text-sm sm:text-lg"><?= e($s['label']) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
        <!-- ট্রাস্ট/ফিচার স্ট্রিপ -->
        <div class="mt-9 sm:mt-10 flex flex-wrap justify-center gap-x-6 gap-y-3 px-4 relative z-10 text-white">
            <span class="inline-flex items-center gap-2 text-sm sm:text-base font-semibold"><i data-lucide="shield-check" class="w-5 h-5"></i> নিরাপদ পেমেন্ট</span>
            <span class="inline-flex items-center gap-2 text-sm sm:text-base font-semibold"><i data-lucide="truck" class="w-5 h-5"></i> হোম ডেলিভারি</span>
            <span class="inline-flex items-center gap-2 text-sm sm:text-base font-semibold"><i data-lucide="user-check" class="w-5 h-5"></i> অভিজ্ঞ শিক্ষক</span>
            <span class="inline-flex items-center gap-2 text-sm sm:text-base font-semibold"><i data-lucide="headphones" class="w-5 h-5"></i> সবসময় সাপোর্ট</span>
        </div>
    </section>

    <!-- CTA ব্যানার -->
    <section class="text-center rounded-3xl px-6 py-12 sm:py-14" style="background:rgb(var(--c-tint));border:1px solid rgb(var(--c-border));">
        <h2 class="text-2xl sm:text-3xl font-black text-gray-800 mb-3">আজই আপনার সন্তানকে যুক্ত করুন</h2>
        <p class="text-gray-600 mb-6 max-w-xl mx-auto">সেরা শিক্ষকদের তত্ত্বাবধানে আনন্দময় শেখার যাত্রা শুরু হোক আজ থেকেই।</p>
        <a href="courses" class="btn-primary inline-flex items-center gap-2 text-white px-8 py-4 rounded-2xl font-bold text-lg shadow-lg">
            <i data-lucide="rocket" class="w-5 h-5"></i> কোর্স দেখুন
        </a>
    </section>
</div>

<!-- স্ট্যাট সংখ্যা count-up অ্যানিমেশন — স্ক্রলে দৃশ্যমান হলে 0 থেকে গুনে গুনে ওঠে।
     🔴 সংখ্যা English অঙ্কেই থাকে (বাংলা ১/৮/৯ পড়া যায় না — functions.php-এর bn_digits() দেখুন) -->
<script>
(function () {
    // পুরনো লেখায় বাংলা অঙ্ক থেকে গেলেও যেন চলে — শুধু পড়ার জন্য রূপান্তর, দেখানো হয় English-এ
    var bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
    function toEn(s) { return String(s).replace(/[০-৯]/g, function (d) { return bn.indexOf(d); }); }
    function run(el) {
        var en = toEn(el.getAttribute('data-countup') || '');
        var m = en.match(/(\d[\d,]*)/);
        if (!m) { return; } // সংখ্যা না থাকলে যেমন আছে তেমন থাকুক
        var target = parseInt(m[1].replace(/,/g, ''), 10);
        var prefix = en.slice(0, m.index), suffix = en.slice(m.index + m[1].length);
        var dur = 1400, start = null;
        function step(ts) {
            if (!start) start = ts;
            var p = Math.min((ts - start) / dur, 1);
            var eased = 1 - Math.pow(1 - p, 3);
            el.textContent = prefix + Math.round(target * eased) + suffix;
            if (p < 1) requestAnimationFrame(step);
            else el.textContent = prefix + target + suffix;
        }
        requestAnimationFrame(step);
    }
    var els = Array.prototype.slice.call(document.querySelectorAll('[data-countup]'));
    // reduce-motion চালু থাকলে অ্যানিমেশন বাদ — HTML-এর চূড়ান্ত সংখ্যাগুলোই দেখায় (অ্যাক্সেসিবিলিটি)
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
    if (!('IntersectionObserver' in window)) { els.forEach(run); return; }
    els.forEach(function (el) { if (/\d/.test(toEn(el.getAttribute('data-countup') || ''))) el.textContent = '0'; });
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { run(e.target); io.unobserve(e.target); } });
    }, { threshold: 0.3 });
    els.forEach(function (el) { io.observe(el); });
})();
</script>

<?php // ফেসবুক পোস্ট/রিল সেকশন — অ্যাডমিনে কোনো পোস্ট না থাকলে ও পেজ-লিংক না দিলে কিছুই দেখাবে না ?>
<?= render_facebook_section() ?>

<?php require __DIR__ . '/includes/site-footer.php'; ?>
