<?php
/* 💳 একটা দাবির অবস্থা (JSON) — অপেক্ষমাণ পাতা নিজে থেকে কয়েকবার দেখে নেয়।
 * 🔴 আইডি + HMAC চাবি দুটোই লাগে, আর উত্তরে **শুধু অবস্থা** যায় —
 *    কোনো TrxID/অঙ্ক/নাম নয় (চাবি ফাঁস হলেও লেনদেনের তথ্য পড়া যাবে না)। */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/payment-claim.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$id = (int) ($_GET['c'] ?? 0);
$k  = (string) ($_GET['k'] ?? '');

if ($id <= 0 || !pclaim_token_valid($id, $k)) {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit;
}

$db    = get_db();
$state = pclaim_state($db, $id);
$out   = ['ok' => true, 'state' => $state];
/* 🔗 যাচাই হলে গ্রুপের লিংক (২০২৬-১২-০৬) — 🔴 চাবিটা এই দাবিরই (HMAC), আর লিংক
 *    শুধু ঐ দাবির রেজিস্ট্রেশনের কোর্স-ব্যাচের, গেট `pclaim_group_links()`-এ। */
if ($state === 'verified') {
    $reg = pclaim_claim_reg($db, $id);
    $links = $reg ? pclaim_group_links($db, $reg) : [];
    if ($links) {
        $out['groups'] = $links;
        pclaim_group_mark($db, (int) $reg['id'], 'page');
    }
}
/* 📚 যাচাই হলে ডিজিটাল বইয়ের লিংক (২০২৬-১২-০৯) — 🔴 শুধু এই দাবির অর্ডারের (গ্রুপের) */
if ($state === 'verified') {
    try {
        require_once __DIR__ . '/includes/ebook.php';
        $breg = $reg ?? pclaim_claim_reg($db, $id);
        $books = $breg ? ebook_public_links($db, $breg) : [];
        if ($books) {
            $out['books'] = array_values(array_filter($books, static function ($b) { return !$b['expired'] && $b['left'] > 0; }));
        }
    } catch (Throwable $e) {
        // বইয়ের লিংক না এলেও অবস্থা ঠিকই যায়
    }
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
