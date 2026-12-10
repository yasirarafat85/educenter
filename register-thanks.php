<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/payment-claim.php';
require_once __DIR__ . '/includes/registration-card.php';

/* 🔴🔴 আগে এখানে `unset($_SESSION['registration_success'])` ছিল — পাতাটা একবারই
 *      খুলত। অভিভাবক পেমেন্ট করতে bKash অ্যাপে গিয়ে ফিরে এসে রিফ্রেশ দিলেই
 *      হোমপেজে ছিটকে যেতেন। এখন সেশনে থেকেই যায় (ব্রাউজার বন্ধ হলে মুছবে), আর
 *      আসল স্থায়ী ঠিকানা হলো `pay?r=…&k=…` (HMAC চাবি, মাইগ্রেশন লাগে না)। */
$success = $_SESSION['registration_success'] ?? null;

if (!$success) {
    redirect('index.php');
}

$regRef  = (int) ($success['ref'] ?? 0);
$payUrl  = pay_link_url($regRef);

/* 🪪 কার্ডের সব তথ্য একটাই জায়গা থেকে (`includes/registration-card.php`) —
 *    এই পাতা, `pay.php` ও `my-registration.php` তিনটাতেই হুবহু একই কার্ড।
 * 🔴 রেজিস্ট্রেশনটা কোনো কারণে DB-তে না পেলে সেশনের তথ্য দিয়েই কার্ড আঁকা হয়
 *    (পাতাটা কখনো ফাঁকা দেখাবে না) — আগের আচরণ হুবহু। */
$card = reg_card_fetch(get_db(), $regRef) ?: [
    'ref'        => $regRef,
    'type'       => (string) ($success['type'] ?? ''),
    'item_title' => (string) ($success['item_title'] ?? ''),
    'batch'      => '',
    'is_course'  => ($success['type'] ?? '') === 'course',
    'schedule'   => '',
];

$isCourse   = !empty($card['is_course']);
$pageTitle  = 'ধন্যবাদ';
$activePage = '';

require __DIR__ . '/includes/site-header.php';
?>

<div class="max-w-xl mx-auto">
    <?= reg_card_html($card) ?>

    <?php
        /* 💳 পেমেন্টের ধাপ — এখন একটা আলাদা পাতায় (`pay.php`): চ্যানেল বাছা →
         * নম্বর/QR → TrxID দিয়ে যাচাই। এখানে শুধু একটা বড় বোতাম।
         * 🔴 পুরনো `render_payment_box()` ফলব্যাক হিসেবে থেকেই যায় — SMS-যাচাই
         *    চালু না থাকলে (বা কোনো bKash/নগদ নাম্বার সেট না থাকলে) অভিভাবক যেন
         *    অন্তত নাম্বারগুলো দেখতে পান। **এই ফলব্যাক সরাবেন না।** */
        $payReg = get_db()->prepare('SELECT type, item_id, phone FROM registrations WHERE id = :id');
        $payReg->execute(['id' => $regRef]);
        $payRow = $payReg->fetch() ?: [];

        $payReady = $payUrl !== ''
            && psms_ready(get_db())
            && pclaim_methods(get_db(), (string) ($payRow['type'] ?? ''), (int) ($payRow['item_id'] ?? 0));

        /* 💬 "ফি দিয়ে ফেলেছেন? সরাসরি জানান" — WhatsApp ও (লিংক সেট থাকলে) ইনবক্স।
         * 🔴 নম্বর/লিংক সেট না থাকলে (বা নম্বর ভুল হলে) সারিটাই রেন্ডার হয় না। */
        $thxLines = [$isCourse ? 'কোর্স ফি পরিশোধ করেছি — জানাতে চাই।' : 'অর্ডারের টাকা পরিশোধ করেছি — জানাতে চাই।'];
        $thxLines[] = 'রেফারেন্স নম্বর: #' . $regRef;
        $thxLines[] = ($isCourse ? 'কোর্স: ' : 'আইটেম: ') . (string) ($success['item_title'] ?? '');
        if (!empty($payRow['phone'])) {
            $thxLines[] = 'মোবাইল: ' . $payRow['phone'];
        }
        $thxWa   = wa_chat_url(implode("\n", $thxLines));
        $thxMsg  = messenger_chat_url();
        $thxBoth = ($thxWa !== '' && $thxMsg !== '');

        /* 📱 "কোন নম্বর থেকে টাকা পাঠিয়েছেন?" — ঐচ্ছিক ঘর (`wa_sender_*()`)।
         * 🔴 WhatsApp বোতামই না থাকলে ঘরটার মানে নেই — ইনবক্সের লিংকে লেখা আগে
         *    থেকে বসানো যায় না (মেসেঞ্জারে `?text=` জাতীয় কিছু নেই)। */
        $thxAttrs = wa_sender_attrs('thx-wa', $thxWa);

        /* 🪪 কার্ড নামানো ও লিংক কপি — দুটোই গৌণ কাজ, তাই একই সারিতে আউটলাইন বোতামে */
        $thxCopy = reg_card_save_link_btn($payUrl, 'rtx-b rtx-b-out');
    ?>

    <?php if (!$payReady): ?>
        <?= render_payment_box($payRow['type'] ?? '', (int) ($payRow['item_id'] ?? 0)) ?>
    <?php endif; ?>

    <?php
        /* 🎛️🎛️ কাজের প্যানেল — ২০২৬-১০-২২ (ইউজার: "এত নিচে নিচে যেতে না দিয়ে
         *      বাটন আকারে বিষয় গুলো সাজাতে পারলে ভালো হয়")।
         *
         * আগে এগুলো **চারটা আলাদা বাক্স** ছিল (হোম/ডাউনলোড সারি · পেমেন্ট · জানান ·
         * লিংক সেভ), প্রতিটার নিজের প্যাডিং ও বহু-লাইনের ব্যাখ্যা — ৩৯০px পর্দায়
         * কার্ডের নিচে ১,২০০px+ জায়গা খেত। এখন একটাই বাক্স, সবই বোতাম।
         *
         * 🔴🔴 পুরো প্যানেলটা `#confirmation-card`-এর **বাইরে** — ঐ কার্ডটাই
         *      html2canvas দিয়ে ছবি হয়ে ডাউনলোড হয়; ভেতরে কোনো বোতাম দিলে ডাউনলোড
         *      করা ছবিতে অচল বোতাম ছাপা থাকত। **কার্ডের ভেতরে কিছু বসাবেন না।**
         * 🔴 ক্রম = গুরুত্বের ক্রম: পেমেন্ট → জানানো → কার্ড/লিংক → হোম। "হোমে
         *    ফিরে যান" আগে বড় গ্রেডিয়েন্ট বোতাম ছিল (ডাউনলোডের সমান ওজনে) —
         *    রেজিস্ট্রেশনের পরপর ওটা কারও মূল কাজ নয়, তাই এখন শান্ত টেক্সট-লিংক।
         * 🔴 স্টাইল `.rtx-*` **সাধারণ CSS-এ** (`assets/css/style.css`) — Tailwind
         *    রিবিল্ড লাগে না। */
    ?>
    <div class="rtx">
        <p class="rtx-h">এখন কী করবেন?</p>

        <?php if ($payReady): ?>
            <a href="<?= e($payUrl) ?>" class="rtx-b rtx-b-pay">💳 এখনই পেমেন্ট করুন</a>
            <p class="rtx-hint">বিকাশ/নগদে টাকা পাঠিয়ে TrxID দিলেই সাথে সাথে যাচাই হয়ে যাবে।</p>
        <?php endif; ?>

        <?php if ($thxWa !== '' || $thxMsg !== ''): ?>
            <?php if ($payReady): ?><hr class="rtx-sep"><?php endif; ?>
            <p class="rtx-lead">ফি দিয়ে ফেলেছেন? <b>সরাসরি জানিয়ে দিন</b> —</p>
            <?php if ($thxAttrs !== ''): ?><?= wa_sender_box_html('thx-wa') ?><?php endif; ?>
            <div class="rtx-grid<?= $thxBoth ? '' : ' rtx-grid-1' ?>">
                <?php if ($thxWa !== ''): ?>
                <a href="<?= e($thxWa) ?>"<?= $thxAttrs ?> target="_blank" rel="noopener" class="rtx-b rtx-b-wa">
                    <?php /* 🔴 ব্র্যান্ড লোগো সবসময় inline SVG — `data-lucide="whatsapp"` নেই, খালি বসত */ ?>
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.149-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51l-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.71.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.548 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                    <span class="min-w-0">WhatsApp-এ জানান</span>
                </a>
                <?php endif; ?>
                <?php if ($thxMsg !== ''): ?>
                <a href="<?= e($thxMsg) ?>" target="_blank" rel="noopener" class="rtx-b rtx-b-msg">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.36 2 2 6.13 2 11.7c0 2.91 1.19 5.44 3.14 7.17.16.14.26.34.27.55l.05 1.78a.8.8 0 0 0 1.15.69l1.99-.88a.8.8 0 0 1 .53-.04c.91.25 1.88.38 2.87.38 5.64 0 10-4.13 10-9.7S17.64 2 12 2m6 7.46-2.94 4.67a1.53 1.53 0 0 1-2.2.41l-2.34-1.75a.6.6 0 0 0-.72 0l-3.16 2.4c-.42.32-.97-.18-.69-.63l2.94-4.67a1.53 1.53 0 0 1 2.2-.41l2.34 1.75a.6.6 0 0 0 .72 0l3.16-2.4c.42-.32.97.18.69.63"/></svg>
                    <span class="min-w-0">ইনবক্সে জানান</span>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <hr class="rtx-sep">
        <div class="rtx-grid<?= $thxCopy !== '' ? '' : ' rtx-grid-1' ?>">
            <?= reg_card_download_btn('কার্ড নামান', 'rtx-b rtx-b-out') ?>
            <?= $thxCopy ?>
        </div>
        <?= reg_card_save_link_html($payUrl) ?>

        <a href="my-registration" class="rtx-home">🪪 কার্ড হারালে — মোবাইল ও রেফারেন্স দিয়ে আবার খুঁজুন</a>
        <a href="./" class="rtx-home">🏠 হোমে ফিরে যান</a>
    </div>

    <?php
        /* 📋 "রেজিস্ট্রেশনের পর করণীয়" — ধাপের বাক্স (শুধু কোর্সে)।
         * 🔴 কাজের প্যানেলের **পরে** — এটা পথনির্দেশ, কাজের বোতাম নয়; আগে বসালে
         *    "এখনই পেমেন্ট করুন" অনেক নিচে চলে যেত।
         * 🔴 কার্ডের বাইরে (ডাউনলোড করা ছবিতে আসবে না)। */
    ?>
    <?= after_reg_steps_html($isCourse) ?>
    <?= fb_follow_box_html() ?>
</div>

<?php /* 📱 নম্বরের ঘরটার JS — static গার্ড থাকায় একবারই বসে */ ?>
<?php if ($thxAttrs !== ''): ?><?= wa_sender_scripts() ?><?php endif; ?>

<?= reg_card_scripts($regRef) ?>
<?= reg_card_save_link_scripts() ?>

<?php require __DIR__ . '/includes/site-footer.php'; ?>
