<?php
/**
 * 🤖 মাসিক পার্সেলের অটো খসড়া (অডিট A6, ২০২৬-১২-১০)
 *
 * প্রতিটা কোর্স-ব্যাচের **প্রথম যে মাসে পার্সেল বাকি** (course-parcel.php-এর `$cpMonthStat`-এর
 * হুবহু সংজ্ঞা), সেই মাসে যে সক্রিয় শিক্ষার্থীর এখনো কোনো সারিই নেই তার জন্য একটা
 * `send_status='draft'` সারি বসানো — অঙ্কসহ।
 *
 * 🔴🔴 কখনো কুরিয়ারে পাঠায় না। `send_courier_batch()` এখানে ডাকা নিষেধ।
 * 🔴 সারি আগে থেকে থাকলে (খসড়া/পাঠানো/"না এই মাসে"/ব্যর্থ) **কিছুই করে না** —
 *    অ্যাডমিনের হাতে বদলানো অঙ্ক কখনো মোছে না।
 * 🔴 হিসাব নতুন করে লেখা হয়নি — course-parcel.php-এর round-save-এর ডিফল্ট পথ:
 *    ভিত্তি = খাতা থাকলে `pay_month_outstanding(খাতা, মাস, total_parcels)`, নাহলে ব্যাচের দাম;
 *    এলাকা = শিক্ষার্থীর স্থায়ী এলাকা, নাহলে ঢাকা; ওজন/সমন্বয়/ছাড় ০;
 *    অঙ্ক = `courier_compute_collection(ভিত্তি, 1, এলাকা, false, 0)`।
 *    ঐ পাতার নিয়ম বদলালে এখানেও বদলান।
 * 🔴 শুধু status='confirmed' + courier_active=1 (round-save-এর `$regMap`-এর হুবহু শর্ত),
 *    আর ব্যাচ is_active=1 · hide_parcel=0 · total_parcels > 0।
 * ⚠️ অঙ্কটা তখনকার বাকি ধরে বসে — পরে টাকা এলে পুরনো হয়; কোর্স পার্সেল পাতার
 *    "🔄 অঙ্ক নতুন করে বসান" বোতাম চলতি খাতা থেকে আবার বসায় (সেভ চাপলে তবেই জমা হয়)।
 */

require_once __DIR__ . '/payments.php';

const PD_LOG_KEY = 'parcel_auto_draft_last';

/**
 * @param int $onlyItemId ০ = সব ব্যাচ
 * @return array{made:int, batches:int, skipped_locked:int, detail:array}
 */
function pd_make_drafts(PDO $db, int $onlyItemId = 0): array
{
    $out = ['made' => 0, 'batches' => 0, 'skipped_locked' => 0, 'detail' => []];

    $sql = 'SELECT id, price, total_parcels FROM course_batches
            WHERE is_active = 1 AND hide_parcel = 0 AND total_parcels > 0';
    $params = [];
    if ($onlyItemId > 0) { $sql .= ' AND id = :id'; $params['id'] = $onlyItemId; }
    $st = $db->prepare($sql . ' ORDER BY id');
    $st->execute($params);
    $batches = $st->fetchAll();

    $insDraft = $db->prepare(
        'INSERT INTO courier_batches
            (registration_id, period_label, item_description, item_quantity, amount_to_collect,
             monthly_multiplier, delivery_zone, weight_extra, adjustment, adjustment_reason, recipient_address, send_status)
         VALUES (:r, :p, NULL, 1, :amt, 1, :z, 0, 0, NULL, NULL, "draft")'
    );
    $findBatch = $db->prepare('SELECT id FROM courier_batches WHERE registration_id = :r AND period_label = :p LIMIT 1');

    foreach ($batches as $b) {
        $itemId  = (int) $b['id'];
        $months  = max(0, (int) $b['total_parcels']);
        if ($months < 1) { continue; }

        $rs = $db->prepare("SELECT * FROM registrations WHERE type='course' AND item_id = :id
                            AND status='confirmed' AND courier_active = 1 ORDER BY id");
        $rs->execute(['id' => $itemId]);
        $regs = $rs->fetchAll();
        if (!$regs) { continue; }

        // 🔒 round-save-এর একই তালা — অ্যাডমিন ঠিক এই মুহূর্তে সেভ করলে দুটো সারি যেন না বসে
        $lockName = 'edu_cp_' . substr(md5((string) DB_NAME), 0, 10) . '_' . $itemId;
        $locked = false;
        try {
            $lk = $db->prepare('SELECT GET_LOCK(:n, 5)');
            $lk->execute(['n' => $lockName]);
            if ((string) $lk->fetchColumn() !== '1') { $out['skipped_locked']++; continue; }
            $locked = true;
        } catch (PDOException $e) { /* তালা নেই — আগের মতো চলুক */ }

        try {
            $ids = array_map(fn($r) => (int) $r['id'], $regs);
            $in  = implode(',', array_fill(0, count($ids), '?'));
            $cs  = $db->prepare("SELECT registration_id, period_label, send_status FROM courier_batches
                                 WHERE registration_id IN ($in)");
            $cs->execute($ids);
            $have = [];
            foreach ($cs->fetchAll() as $c) {
                $have[(int) $c['registration_id']][(string) $c['period_label']] = (string) $c['send_status'];
            }

            // প্রথম যে মাসে কাজ বাকি (sent/declined ছাড়া সবই বাকি)
            $month = 0;
            for ($i = 1; $i <= $months; $i++) {
                $lbl = pay_month_label($i);
                foreach ($ids as $rid) {
                    $ss = $have[$rid][$lbl] ?? '';
                    if ($ss !== 'sent' && $ss !== 'declined') { $month = $i; break 2; }
                }
            }
            if ($month < 1) { continue; }
            $period = pay_month_label($month);

            $ledgers   = pay_fetch_many($db, $ids);
            $courseFee = parse_price_to_number((string) ($b['price'] ?? '0'));
            $madeHere  = 0;
            foreach ($regs as $r) {
                $rid = (int) $r['id'];
                if (isset($have[$rid][$period])) { continue; }   // 🔴 আগে থেকে আছে — ছোঁয়া হবে না
                $findBatch->execute(['r' => $rid, 'p' => $period]);   // শেষ মুহূর্তের দ্বিতীয় যাচাই
                if ($findBatch->fetch()) { continue; }

                $regZone = (string) ($r['delivery_zone'] ?? '');
                $zone  = in_array($regZone, ['dhaka', 'near', 'outside'], true) ? $regZone : 'dhaka';
                $rows  = $ledgers[$rid] ?? [];
                $basis = $rows ? pay_month_outstanding($rows, $month, $months) : $courseFee;
                $amt   = courier_compute_collection($basis, 1, $zone, false, 0);
                $insDraft->execute(['r' => $rid, 'p' => $period, 'amt' => max(0, $amt), 'z' => $zone]);
                $madeHere++;
            }
            if ($madeHere > 0) {
                $out['made'] += $madeHere;
                $out['batches']++;
                $out['detail'][] = ['item_id' => $itemId, 'month' => $month, 'made' => $madeHere];
            }
        } finally {
            if ($locked) {
                try { $db->prepare('SELECT RELEASE_LOCK(:n)')->execute(['n' => $lockName]); } catch (PDOException $e) {}
            }
        }
    }
    return $out;
}

/** ফলটা settings-এ লেখা (কোর্স পার্সেল ও সিস্টেম চেক এটাই দেখায়)। */
function pd_log_result(array $res, string $via): void
{
    $data = ['at' => date('Y-m-d H:i:s'), 'via' => $via, 'made' => (int) $res['made'],
             'batches' => (int) $res['batches'], 'locked' => (int) $res['skipped_locked']];
    try { update_setting(PD_LOG_KEY, json_encode($data, JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {}
}

/** শেষ চালানোর তথ্য, না থাকলে null */
function pd_last_run(): ?array
{
    $raw = (string) (get_setting(PD_LOG_KEY) ?? '');
    $d = $raw !== '' ? json_decode($raw, true) : null;
    return is_array($d) && !empty($d['at']) ? $d : null;
}

/** এক লাইনের বাংলা বর্ণনা: "🤖 cron 2 Dec-এ 14টা খসড়া বানিয়েছে" */
function pd_last_run_text(?array $d): string
{
    if (!$d) { return ''; }
    $ts = strtotime((string) $d['at']);
    $when = $ts ? date('j M, g:i A', $ts) : (string) $d['at'];
    $who = ($d['via'] ?? '') === 'cron' ? '🤖 cron' : '🖐️ হাতে চালানো';
    return $who . ' ' . $when . '-এ ' . ((int) $d['made'] > 0
        ? (int) $d['made'] . ' টি খসড়া বানিয়েছে (' . (int) $d['batches'] . ' টি ব্যাচে)'
        : 'চলেছে — নতুন খসড়া বানানোর কিছু ছিল না');
}
