<?php
require_once __DIR__ . '/includes/functions.php';

$type = $_GET['type'] ?? '';
$id = (int) ($_GET['id'] ?? 0);

// কোর্স রেজিস্ট্রেশন এখন নতুন ২-ধাপের ফর্মে হয় (course-register.php)
if ($type === 'course') {
    redirect('course-register.php');
}

// 🛒 ওয়ার্কশিট/প্রোডাক্টে ডাইরেক্ট অর্ডার সরানো হয়েছে — এখন কার্ট (২০২৬-১১-০৭)।
// পুরনো `register?type=..&id=..` লিংক/বুকমার্ক বিস্তারিত পাতায় পাঠানো হয়, যেখানে
// "কার্টে যোগ করুন" বোতাম আছে (GET-এ কার্টে বসানো হয় না — prefetch এড়াতে)।
if ($type === 'worksheet' || $type === 'product') {
    redirect('detail?type=' . urlencode($type) . '&id=' . $id);
}

$orderItem = fetch_item($type, $id);

if (!$orderItem) {
    http_response_code(404);
    $pageTitle = 'পাওয়া যায়নি';
    $activePage = '';
    require __DIR__ . '/includes/site-header.php';
    echo '<div class="text-center text-2xl text-gray-600 py-20">দুঃখিত, এই আইটেমটি পাওয়া যায়নি।</div>';
    require __DIR__ . '/includes/site-footer.php';
    exit;
}

$pageTitle = 'অর্ডার - ' . $orderItem['title'];
// আইটেম-ভিত্তিক SEO/শেয়ার মেটা (detail.php-এর মতোই) — লিংক শেয়ার করলে ঐ আইটেমের ছবি ও বিবরণ দেখাবে
$pageDescription = mb_substr(trim(strip_tags($orderItem['description'] ?? '')), 0, 155)
    ?: ($orderItem['title'] . ' — অনলাইনে অর্ডার করুন, সারা দেশে কুরিয়ারে পৌঁছে দেওয়া হয়।');
$pageOgImage = $orderItem['image'] ?? '';
$activePage = '';
$old = $_SESSION['register_form_old'] ?? [];
unset($_SESSION['register_form_old']);
$unitPrice = parse_price_to_number($orderItem['price'] ?? '');
[$accentGrad, $accentSolid] = item_accent($type); // প্রাইসিং কার্ডের সাথে রঙ মিলানোর জন্য (worksheet=বেগুনি, product=টিল)

require __DIR__ . '/includes/site-header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="colorful-card rounded-2xl shadow-lg p-5 sm:p-6 mb-6 flex items-center gap-4">
        <img src="<?= e($orderItem['image'] ?: placeholder_img()) ?>" alt="<?= e($orderItem['title'] ?? '') ?>" class="w-16 h-16 rounded-xl object-cover" loading="lazy">
        <div>
            <p class="text-xs text-gray-500 uppercase font-semibold">অর্ডার</p>
            <h2 class="font-bold text-gray-900 text-lg"><?= e($orderItem['title']) ?></h2>
            <p class="font-bold" id="order-total" style="color:<?= $accentSolid ?>;"><?= e(price_display($orderItem['price'] ?? '')) ?></p>
        </div>
    </div>

    <div class="colorful-card rounded-2xl shadow-lg p-6 sm:p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-6 flex items-center gap-2">
            <i data-lucide="shopping-cart" class="w-6 h-6" style="color:<?= $accentSolid ?>;"></i> অর্ডার ফর্ম
        </h1>

        <?php $flash = get_flash(); if ($flash): ?>
            <div class="mb-5 p-4 rounded-xl <?= $flash['type'] === 'error' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' ?>">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <?php // 📸 ছবি ও ভিডিও — অর্ডারের আগে দেখে নেওয়ার জন্য (course-register.php-এর মতোই)।
              // 🔴 `?PDO` ফলব্যাক আছে বলে এখানে আলাদা $db লাগে না (detail.php-এর বাগের শিক্ষা)। ?>
        <?= render_course_media(null, (int) $orderItem['id'], $type) ?>

        <form method="post" action="register-submit.php" class="space-y-4 mt-4">
            <?= csrf_field() ?>
            <?= spam_protection_fields() ?>
            <input type="hidden" name="type" value="<?= e($type) ?>">
            <input type="hidden" name="item_id" value="<?= (int) $id ?>">

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">মোবাইল নম্বর *</label>
                <input type="tel" inputmode="numeric" autocomplete="tel" id="phone" name="phone" required placeholder="01XXXXXXXXX" class="form-input" value="<?= e($old['phone'] ?? '') ?>">
                <p class="text-xs text-gray-400 mt-1">আগে অর্ডার করে থাকলে নম্বর দিলে বাকি তথ্য স্বয়ংক্রিয়ভাবে চলে আসবে</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">আপনার নাম *</label>
                <input type="text" autocomplete="name" id="customer_name" name="customer_name" required class="form-input" value="<?= e($old['customer_name'] ?? '') ?>">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">ইমেইল (ঐচ্ছিক)</label>
                <input type="email" autocomplete="email" id="email" name="email" class="form-input" value="<?= e($old['email'] ?? '') ?>">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">সম্পূর্ণ ঠিকানা (থানা ও জেলাসহ) *</label>
                <textarea autocomplete="street-address" id="address" name="address" required rows="2" class="form-input"><?= e($old['address'] ?? '') ?></textarea>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">পরিমাণ</label>
                <input type="number" id="quantity" name="quantity" min="1" value="<?= e($old['quantity'] ?? '1') ?>" class="form-input">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">অতিরিক্ত মন্তব্য (ঐচ্ছিক)</label>
                <textarea name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
            </div>

            <button type="submit" class="w-full text-white py-4 px-6 rounded-xl font-bold text-lg shadow-lg pricing-cta" style="background:<?= $accentGrad ?>;">
                অর্ডার কনফার্ম করুন
            </button>
        </form>
    </div>
</div>

<script>
(function () {
    var phoneInput = document.getElementById('phone');
    if (!phoneInput) return;

    function setIfEmpty(id, val) {
        var el = document.getElementById(id);
        if (el && !el.value && val) el.value = val;
    }

    // 🔴 লুকআপ এখন **POST + ফর্মের টোকেন** দিয়ে হয় (২০২৬-১০-০১ অডিট) — টোকেনটা ফর্মের
    //    হিডেন ঘর থেকেই নেওয়া হয়, তাই আলাদা করে কিছু বসাতে হয়নি। টোকেন না পেলে অনুরোধই
    //    পাঠানো হয় না (সার্ভারও 403 দিত)। ব্যর্থ হলে নিচের .catch() নীরবে ছেড়ে দেয় —
    //    ঘরগুলো নিজে থেকে ভরে না, অভিভাবক হাতে লিখে দেন, ফর্ম কখনো আটকায় না।
    function lookupPost(url, fields) {
        var tok = document.querySelector('input[name="csrf_token"]');
        if (!tok || !tok.value) { return Promise.reject(new Error('no-token')); }
        var body = new URLSearchParams(fields);
        body.set('csrf_token', tok.value);
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        });
    }

    phoneInput.addEventListener('blur', function () {
        var phone = this.value.trim();
        if (!/^01[3-9][0-9]{8}$/.test(phone)) return;

        lookupPost('ajax-lookup-registration.php', { mode: 'general', phone: phone })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.found) return;
                setIfEmpty('customer_name', data.customer_name);
                setIfEmpty('email', data.email);
                setIfEmpty('address', data.address);
            })
            .catch(function () { /* নীরবে উপেক্ষা করা হলো, ফর্ম পূরণে সমস্যা হবে না */ });
    });
})();

(function () {
    var qty = document.getElementById('quantity');
    var totalEl = document.getElementById('order-total');
    var unitPrice = <?= json_encode($unitPrice) ?>;
    if (!qty || !totalEl || !unitPrice) return;

    var bnDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];   // 🔴 English — বাংলা ১/৮/৯ পড়া যায় না
    function toBengaliDigits(str) {
        return str.replace(/[0-9]/g, function (d) { return bnDigits[d]; });
    }
    function updateTotal() {
        var q = Math.max(1, parseInt(qty.value, 10) || 1);
        var total = Math.round(unitPrice * q);
        totalEl.textContent = '৳' + toBengaliDigits(total.toLocaleString('en-US'));
    }
    qty.addEventListener('input', updateTotal);
})();
</script>

<?php require __DIR__ . '/includes/site-footer.php'; ?>
