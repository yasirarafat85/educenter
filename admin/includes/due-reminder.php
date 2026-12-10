<?php
/**
 * 💬 "টাকা বাকি" → এক-ট্যাপ WhatsApp তাগাদা  (২০২৬-১২-১০, অডিট A5 / AUTOMATION-PLAN ধাপ ৩)
 *
 * অর্ডারের তালিকা (registrations.php) ও "এই মাসের কাজ" (month-work.php) — দুই জায়গাতেই
 * **এই একটাই হেল্পার**, তাই বার্তা কখনো দুই রকম হয় না।
 *
 * 🔴🔴 কিছুই সংরক্ষণ হয় না, কিছুই নিজে পাঠানো হয় না — নিছক একটা `wa.me` লিংক।
 *      অ্যাডমিন চাপলে WhatsApp খোলে, তিনি নিজে Send চাপেন। খাতা/আয়/স্ট্যাটাস অস্পৃশ্য।
 * 🔴 নম্বর ভুল/খালি হলে `normalize_bd_whatsapp()` খালি দেয় → বোতামটাই আসে না।
 * 🔴 বাকির অঙ্ক নতুন করে হিসাব করা হয় না — খাতা থাকলে `pay_summary()['balance']`,
 *    নাহলে `due_amount` (দুটোই আগে থেকে দেখানো অঙ্ক)।
 */

require_once __DIR__ . '/payments.php';
require_once dirname(__DIR__, 2) . '/includes/payment-claim.php'; // pay_link_url()

function due_reminder_default(): string
{
    return "আসসালামু আলাইকুম 🌸\n{নাম}-এর «{কোর্স}» — {কিস্তি} বাবদ ৳{বাকি} এখনো বাকি আছে।\n"
        . "এই লিংকে বিকাশ/নগদে পাঠিয়ে TrxID দিলেই যাচাই হয়ে যাবে:\n{লিংক}\n\nধন্যবাদ — {সাইট}";
}

// 🔴 `?:` — খালি স্ট্রিং সেভ হয়ে থাকলেও ডিফল্টে ফেরে (প্রজেক্টের নিয়ম)
function due_reminder_template(): string
{
    return trim((string) get_setting('due_reminder_text')) ?: due_reminder_default();
}

// প্রথম যে কিস্তিতে এখনো বাকি (⊘ বাদ নয়) — তার নাম; না পেলে খালি
function due_reminder_next_label(array $ledger): string
{
    foreach ($ledger as $r) {
        if (pay_is_skipped($r)) {
            continue;
        }
        if (pay_net($r) - (float) ($r['amount_paid'] ?? 0) > 0.009) {
            return trim((string) ($r['label'] ?? ''));
        }
    }
    return '';
}

// এখন মোট কত বাকি — খাতা থাকলে খাতা, নাহলে ডিনরমালাইজড due_amount
function due_reminder_amount(array $reg, array $ledger): float
{
    if (($reg['status'] ?? '') === 'cancelled') {
        return 0.0;
    }
    return $ledger ? (float) pay_summary($ledger)['balance'] : (float) ($reg['due_amount'] ?? 0);
}

function due_reminder_message(array $reg, array $ledger): string
{
    $amt  = due_reminder_amount($reg, $ledger);
    $link = '';
    $rel  = pay_link_url((int) ($reg['id'] ?? 0));
    if ($rel !== '') {
        $link = rtrim(SITE_URL, '/') . '/' . $rel;
    }
    $label = due_reminder_next_label($ledger) ?: 'ফি';
    $map = [
        '{নাম}'    => trim((string) ($reg['customer_name'] ?? '')) ?: 'শিক্ষার্থী',
        '{কোর্স}'  => trim((string) ($reg['item_title'] ?? '')),
        '{কিস্তি}' => $label,
        '{বাকি}'   => number_format($amt, (fmod($amt, 1) == 0.0) ? 0 : 2),
        '{লিংক}'   => $link,
        '{সাইট}'   => (string) (get_setting('site_name') ?: ''),
    ];
    $msg = strtr(due_reminder_template(), $map);
    // লিংক বানানো না গেলে খালি লাইন পড়ে না থাকুক
    return trim(preg_replace("/\n{3,}/", "\n\n", $msg));
}

// '' = বোতাম দেখাবেন না (বাকি নেই / নম্বর অবৈধ / বাতিল)
function due_reminder_url(array $reg, array $ledger): string
{
    if (due_reminder_amount($reg, $ledger) <= 0.009) {
        return '';
    }
    $wa = normalize_bd_whatsapp((string) ($reg['phone'] ?? ''));
    if ($wa === '') {
        return '';
    }
    return 'https://wa.me/' . $wa . '?text=' . rawurlencode(due_reminder_message($reg, $ledger));
}

function due_reminder_link_html(array $reg, array $ledger, string $class = ''): string
{
    $url = due_reminder_url($reg, $ledger);
    if ($url === '') {
        return '';
    }
    $cls = $class !== '' ? $class
        : 'inline-flex items-center gap-1 text-[11px] font-semibold text-green-700 bg-green-50 border border-green-200 rounded-full px-2 py-0.5 whitespace-nowrap mt-1 no-print';
    return '<a href="' . e($url) . '" target="_blank" rel="noopener" class="' . e($cls)
        . '" title="WhatsApp-এ বাকির কথা মনে করিয়ে দিন — বার্তা লেখা থাকবে, আপনি শুধু Send চাপবেন">💬 তাগাদা</a>';
}
