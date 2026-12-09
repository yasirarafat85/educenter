<?php
/* ════════════════════════════════════════════════════════════════════════════
 * 💳 পেমেন্ট পাতা — রেজিস্ট্রেশনের পরের ধাপ  (২০২৬-১০-০৬)
 *
 * `pay?r=<রেজিস্ট্রেশন আইডি>&k=<চাবি>` — চাবিটা HMAC (`pay_link_token()`),
 * তাই আইডি অনুমান করে অন্যের পাতা খোলা যায় না।
 *
 * 🔴🔴 লিংকটা **স্থায়ী ও বারবার খোলা যায়** — এটাই এই পাতার মূল শর্ত। অভিভাবক
 *      TrxID দিতে গেলে ব্রাউজার ছেড়ে bKash অ্যাপে যান, তারপর ফিরে আসেন; পুরনো
 *      "ধন্যবাদ" পাতা সেশন থেকে পড়ে সাথে সাথে `unset()` করত বলে ফিরে এসে
 *      রিফ্রেশ দিলেই সব হারাত।
 *
 * 🔴 এই পাতা টাকার খাতায় কিছুই লেখে না — শুধু `payment_claims`-এ একটা দাবি বসে।
 * ════════════════════════════════════════════════════════════════════════════ */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/payment-claim.php';
require_once __DIR__ . '/includes/registration-card.php';

$db    = get_db();
$regId = (int) ($_GET['r'] ?? 0);
$key   = (string) ($_GET['k'] ?? '');

if ($regId <= 0 || !pay_link_valid($regId, $key)) {
    // 🔴 "ভুল চাবি" বলে আলাদা বার্তা দেওয়া হয় না — আইডি অনুমান করে দেখার সুযোগ থাকত
    redirect('payment');
}

try {
    $st = $db->prepare('SELECT * FROM registrations WHERE id = :id LIMIT 1');
    $st->execute(['id' => $regId]);
    $reg = $st->fetch() ?: null;
} catch (Throwable $e) {
    $reg = null;
}
if (!$reg) {
    redirect('payment');
}

$ready    = psms_ready($db);
$methods  = pclaim_methods($db, (string) $reg['type'], (int) $reg['item_id']);
$due      = pclaim_due_hint($db, $reg);
$msgs     = pclaim_messages();
$result   = $_SESSION['pay_result'] ?? null;
unset($_SESSION['pay_result']);

$waUrl = pclaim_whatsapp_url([
    'ref'   => $regId,
    'item'  => (string) $reg['item_title'],
    'phone' => (string) $reg['phone'],
    'trxid' => $result['trxid'] ?? '',
]);

/* 🪪 রেজিস্ট্রেশন কার্ড — এই লিংকটা **স্থায়ী**, তাই অভিভাবক পরে যেকোনো দিন
 *    এখানে এসে কার্ডটা আবার নামাতে পারেন (২০২৬-১০-২১)।
 * 🔴 চাবি আগেই যাচাই হয়ে গেছে (`pay_link_valid()`), তাই এখানে কার্ড দেখানো
 *    নিরাপদ — আইডি অনুমান করে কেউ অন্যের কার্ড দেখতে পারবে না। */
$card = reg_card_fetch($db, $regId);

/* 🔗 টাকা যাচাই হলেই গ্রুপের লিংক (২০২৬-১২-০৬) — 🔴 এই স্থায়ী লিংকেও দেখায়,
 *    নাহলে অভিভাবক হারিয়ে ফেলে আবার ফোন করতেন। চাবি আগেই যাচাই হয়েছে।
 *    গেট একটাই জায়গায় — `pclaim_group_links()`। */
$groupLinks = pclaim_group_links($db, $reg);
if ($groupLinks) { pclaim_group_mark($db, $regId, 'page'); }
/* 📚 ডিজিটাল বই (২০২৬-১২-০৯) — অর্ডার কনফার্ম হলেই এই স্থায়ী লিংকে ডাউনলোড বোতাম
 *    (একই চেকআউটের সব বই)। চাবি আগেই যাচাই হয়েছে (`pay_link_valid()`)। */
require_once __DIR__ . '/includes/ebook.php';
$bookLinks  = ebook_public_links($db, $reg);
$resState   = (string) ($result['state'] ?? '');
$groupInBox = $groupLinks && in_array($resState, ['verified', 'already'], true);

$pageTitle       = 'পেমেন্ট';
$pageDescription = 'রেজিস্ট্রেশনের পেমেন্ট সম্পন্ন করুন ও TrxID দিয়ে যাচাই করে নিন।';
$pageNoIndex     = true;   // 🔴 ব্যক্তিগত পাতা — গুগল যেন কখনো ইনডেক্স না করে
$activePage      = '';

require __DIR__ . '/includes/site-header.php';
require __DIR__ . '/includes/payment-ui.php';
?>

<div class="max-w-xl mx-auto">

    <?= pay_result_box($result, $msgs, $waUrl, (int) ($result['claim_id'] ?? 0), $groupInBox ? $groupLinks : []) ?>

    <?= ebook_public_html($bookLinks) ?>

    <?php if ($groupLinks && !$groupInBox): ?>
        <?= pclaim_group_html($groupLinks, '✅ পেমেন্ট যাচাই হয়েছে — আপনার কোর্সের গ্রুপ') ?>
    <?php endif; ?>

    <div class="bg-white rounded-2xl shadow-lg overflow-hidden" style="border:1px solid rgb(var(--c-border));">
        <div class="h-1.5" style="background:linear-gradient(90deg, rgb(var(--c-deep)), rgb(var(--c-primary)), rgb(var(--c-primary-2)));"></div>

        <!-- অর্ডারের সারাংশ -->
        <div class="p-5 sm:p-6 border-b" style="border-color:rgb(var(--c-border));background:rgb(var(--c-tint));">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs text-gray-500">রেফারেন্স</p>
                    <p class="text-xl font-black text-gray-900">#<?= $regId ?></p>
                </div>
                <div class="min-w-0 text-right">
                    <p class="text-xs text-gray-500">যার জন্য</p>
                    <p class="font-bold text-gray-800 break-words"><?= e($reg['item_title']) ?></p>
                    <?php if (!empty($reg['batch'])): ?>
                        <p class="text-xs text-gray-500"><?= e($reg['batch']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($due > 0.009): ?>
                <div class="mt-4 pt-4 border-t" style="border-color:rgb(var(--c-border));">
                    <p class="text-xs text-gray-500">এখন দিতে হবে</p>
                    <p class="text-3xl font-black" style="color:rgb(var(--c-deep));">৳<?= number_format($due, 2) ?></p>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!$ready || !$methods): ?>
            <div class="p-6 text-center text-gray-600">
                <p>অনলাইনে পেমেন্ট যাচাই এখনো চালু হয়নি।</p>
                <?php /* 📱 এই শাখায় WhatsApp-ই একমাত্র পথ, তাই "কোন নম্বর থেকে
                         পাঠিয়েছেন?" ঘরটা এখানে সবচেয়ে দরকারি */ ?>
                <?= wa_notify_block_html($waUrl, 'pay-wa-off', '💬 WhatsApp-এ জানান', 'pay-wa mt-4') ?>
            </div>
        <?php else: ?>
            <form method="post" action="pay-submit.php" class="p-5 sm:p-6" id="payForm">
                <?= csrf_field() ?>
                <?= spam_protection_fields() ?>
                <input type="hidden" name="r" value="<?= $regId ?>">
                <input type="hidden" name="k" value="<?= e($key) ?>">
                <?= pay_steps_html($methods, (string) $reg['phone'], $due) ?>
            </form>
        <?php endif; ?>
    </div>

    <?php
        /* 📋 "রেজিস্ট্রেশনের পর করণীয়" — পেমেন্টের ফর্মের ঠিক পরে (শুধু কোর্সে)।
         * 🔴 `$card` না পেলেও যেন চলে, তাই টাইপটা `$reg` থেকেও দেখা হয়। */
        $arsCourse = $card ? !empty($card['is_course']) : (($reg['type'] ?? '') === 'course');
    ?>
    <?= after_reg_steps_html($arsCourse) ?>

    <?php if ($card): ?>
    <?php /* 🔴 ভাঁজ-করা (`<details>`) ইচ্ছাকৃত — এই পাতার আসল কাজ পেমেন্ট জানানো,
             কার্ডটা খুলে রাখলে উপরের সারাংশের সাথে রেফারেন্স/নাম দুইবার দেখাত।
             ⚠️ বোতামটা দেখতেই ভাঁজ খুলতে হয়, তাই html2canvas সবসময় দৃশ্যমান
             কার্ডই পায় (লুকানো এলিমেন্টের ছবি ঠিকমতো ওঠে না)। */ ?>
    <details class="mt-5">
        <summary class="cursor-pointer rounded-2xl px-5 py-4 text-sm font-bold text-center"
                 style="background:rgb(var(--c-tint));border:1px solid rgb(var(--c-border));color:rgb(var(--c-deep));user-select:none;">
            📄 আপনার রেজিস্ট্রেশন কার্ড দেখুন / আবার ডাউনলোড করুন
        </summary>
        <div class="mt-4">
            <?= reg_card_html($card) ?>
            <div class="flex justify-center mt-4">
                <?= reg_card_download_btn('কার্ড ডাউনলোড করুন') ?>
            </div>
        </div>
    </details>
    <?php endif; ?>

    <p class="text-center mt-5">
        <a href="./" class="text-sm text-gray-500 hover:underline">পরে দিতে চাই — হোমপেজে ফিরে যান</a>
    </p>
    <p class="text-center mt-2 text-xs text-gray-400">
        পেমেন্ট না করলেও আপনার রেজিস্ট্রেশন বাতিল হবে না — আমরা নিজেরাই যোগাযোগ করব।
    </p>
</div>

<?= pay_scripts_html() ?>
<?php if ($card): ?><?= reg_card_scripts($regId) ?><?php endif; ?>

<?php require __DIR__ . '/includes/site-footer.php'; ?>
