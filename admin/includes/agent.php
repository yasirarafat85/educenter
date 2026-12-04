<?php
/**
 * 🤖 অ্যাডমিন এজেন্ট — "কী বাকি · কী ভুল · কী করতে হবে" (২০২৬-১২-০৩, পরিকল্পনা AGENT-PLAN.md)
 *
 * ধাপ ১ (এই ফাইলের মূল অংশ): চেকার — প্রতিটা চেক একটা নির্দিষ্ট SQL/হেল্পার, AI নয়।
 *   খরচ ০, উত্তর প্রতিবার একই।
 *
 * 🔴 নিয়ম:
 *  - প্রতিটা চেক নিজের try/catch-এ (agent_run()) — টেবিল/কলাম না থাকলে ঐ চেকটা
 *    'error' হয়, বাকিগুলো চলে, পাতা কখনো ভাঙে না।
 *  - এই ফাইল **কিছুই বদলায় না** — শুধু পড়ে। একমাত্র লেখা agent_save_run() (শুধু সংখ্যা,
 *    কোনো নাম/ফোন নয়) আর ধাপ ৩-এর AI-লেখা।
 *  - টাকার কোনো হিসাব নতুন করে লেখা হয়নি — শর্তগুলো ড্যাশবোর্ড/income-fix.php/
 *    registrations.php-এর বিদ্যমান শর্তের প্রতিধ্বনি (মন্তব্যে উৎস লেখা)।
 *  - auth.php require করা হয় না (cron থেকেও চলে) — অনুমতি দেখা হয় শুধু
 *    agent_can()-এ, আর ঐ ফাংশন না থাকলে (cron) কিছুই ছাঁকা হয় না।
 */

require_once dirname(__DIR__, 2) . '/includes/functions.php';

const AGENT_SAMPLE      = 10;     // প্রতি চেকে কয়টা উদাহরণ দেখানো হয়
const AGENT_KEEP_RUNS   = 120;    // ইতিহাসে সর্বোচ্চ কয়টা রান
const AGENT_PENDING_HRS = 48;     // এর বেশি পুরনো পেন্ডিং = কাজ বাকি
const AGENT_CLAIM_HRS   = 1;      // এর বেশি পুরনো অমীমাংসিত দাবি
const AGENT_DRAFT_DAYS  = 7;      // এর বেশি পুরনো খসড়া পার্সেল
const AGENT_BACKUP_HRS  = 48;     // শেষ অটো-ব্যাকআপ এর বেশি পুরনো হলে

/** মাত্রা: চাবি → [লেবেল, রঙ (ইনলাইন), ক্রম] */
function agent_levels(): array
{
    return [
        'high' => ['🔴 জরুরি / ভুল', '#DC2626', 1],
        'mid'  => ['🟠 কাজ বাকি', '#EA580C', 2],
        'low'  => ['🔵 মনে রাখার মতো', '#2563EB', 3],
    ];
}

/** দল: চাবি → লেবেল (দেখানোর ক্রম এটাই) */
function agent_groups(): array
{
    return [
        'money'   => '💰 টাকা',
        'orders'  => '📋 অর্ডার',
        'parcel'  => '👥 গ্রুপ ও পার্সেল',
        'contact' => '💬 যোগাযোগ',
        'system'  => '⚙️ সিস্টেম',
    ];
}

/**
 * ইতিহাসের টেবিল আছে কিনা (মাইগ্রেশন migrate-agent.sql)। না থাকলে ইতিহাস ও AI-লেখা
 * চুপচাপ বাদ — চেকার আগের মতোই চলে।
 */
function agent_ready(?PDO $db = null): bool
{
    return db_has_table($db ?: get_db(), 'agent_runs');
}

/** এই চেক এই অ্যাডমিন দেখতে পারবেন কিনা। cron (admin_can নেই) = সব। */
function agent_can(array $def): bool
{
    if (!function_exists('admin_can')) {
        return true;
    }
    if (admin_is_super()) {
        return true;
    }
    if (!empty($def['super'])) {
        return false;
    }
    // 🧩 স্টাফ-কাজ (যেমন "শুধু কনফার্ম") পাওয়া মডারেটর ঐ কাজের চেকটা দেখেন — হ্যান্ডলার
    //    নিজেই আবার সীমা যাচাই করে (permissions.php-এর admin_staff_tasks())
    if (!empty($def['task']) && function_exists('admin_task_granted') && admin_task_granted($def['task'])) {
        return true;
    }
    foreach ($def['sec'] as $s) {
        if (admin_can($s)) {
            return true;
        }
    }
    return false;
}

/**
 * একটা SQL-এর গণনা + প্রথম AGENT_SAMPLE টা সারি। $sql-এ ORDER BY থাকতে পারে, LIMIT নয়।
 * 🔴 কোনো প্লেসহোল্ডার দুইবার নয় (HY093) — প্রতিটা চেক নিজের নামে প্যারাম দেয়।
 */
function agent_sql(PDO $db, string $sql, array $params = []): array
{
    $c = $db->prepare('SELECT COUNT(*) FROM (' . $sql . ') agent_t');
    $c->execute($params);
    $n = (int) $c->fetchColumn();
    $rows = [];
    if ($n > 0) {
        $s = $db->prepare($sql . ' LIMIT ' . (int) AGENT_SAMPLE);
        $s->execute($params);
        $rows = $s->fetchAll();
    }
    return [$n, $rows];
}

/** অর্ডারের বিস্তারিত পাতার লিংক */
function agent_reg_url(int $id): string
{
    return 'registrations.php?action=view&id=' . $id;
}

/** একটা সারির সাধারণ লেখা: "নাম — কোর্স · ব্যাচ" */
function agent_reg_title(array $r): string
{
    $name = trim((string) ($r['customer_name'] ?? '')) ?: ('#' . (int) ($r['id'] ?? 0));
    return $name;
}

function agent_reg_sub(array $r): string
{
    $parts = array_filter([trim((string) ($r['item_title'] ?? '')), trim((string) ($r['batch'] ?? ''))]);
    return implode(' · ', $parts);
}

/**
 * সব চেকের সংজ্ঞা। প্রতিটা:
 *   key, group, level, label, hint, url (সব দেখুন), sec (যেকোনো একটা সেকশন), super (ঐচ্ছিক),
 *   run => fn(PDO): ['count' => int, 'items' => [['title','sub','url', 'act' => [...]?], ...]]
 *
 * 'act' = ধাপ ২-এর "✅ করুন" বোতামের তথ্য (কোন হ্যান্ডলার, কোন id) — পাতা সেটা দেখে
 *         বোতাম আঁকে; চেকার নিজে কিছু করে না।
 */
function agent_checks(): array
{
    $regItems = function (array $rows, ?callable $act = null): array {
        $out = [];
        foreach ($rows as $r) {
            $it = ['title' => agent_reg_title($r), 'sub' => agent_reg_sub($r), 'url' => agent_reg_url((int) $r['id'])];
            if ($act) {
                $it['act'] = $act($r);
            }
            $out[] = $it;
        }
        return $out;
    };
    $simple = function (PDO $db, string $sql, array $params = [], ?callable $act = null) use ($regItems): array {
        [$n, $rows] = agent_sql($db, $sql, $params);
        return ['count' => $n, 'items' => $regItems($rows, $act)];
    };

    return [
        /* ───────────── 💰 টাকা ───────────── */
        [
            'key' => 'claim_unposted', 'group' => 'money', 'level' => 'high', 'sec' => ['orders'],
            'label' => 'যাচাই হওয়া পেমেন্ট এখনো খাতায় বসেনি',
            'hint'  => 'TrxID মিলে গেছে, কিন্তু টাকাটা অর্ডারের খাতায় ও আয়ে যায়নি।',
            'url'   => 'payment-inbox.php',
            'run'   => function (PDO $db): array {
                if (!function_exists('psms_ready')) {
                    require_once dirname(__DIR__, 2) . '/includes/payment-sms.php';
                }
                if (!psms_ready($db)) {
                    return ['count' => 0, 'items' => []];
                }
                // 🔴 অঙ্ক = SMS-এর আসল অঙ্ক (অভিভাবকের টাইপ নয়) — pclaim_auto_sweep()-এর একই নিয়ম
                [$n, $rows] = agent_sql($db,
                    "SELECT c.id cid, c.trxid, r.id, r.customer_name, r.item_title, r.batch, r.status reg_status,
                            s.amount sms_amount
                       FROM payment_claims c
                       JOIN registrations r ON r.id = c.registration_id
                       LEFT JOIN payment_sms s ON s.id = c.matched_sms_id
                      WHERE c.status = 'verified'
                      ORDER BY c.id");
                $items = [];
                foreach ($rows as $r) {
                    $amt = round((float) ($r['sms_amount'] ?? 0), 2);
                    $items[] = [
                        'title' => agent_reg_title($r),
                        'sub'   => agent_reg_sub($r) . ($amt > 0 ? ' · ৳' . number_format($amt, 2) : '') . ' · TrxID ' . $r['trxid'],
                        'url'   => 'payment-inbox.php',
                        'act'   => $amt > 0 ? ['type' => 'claim', 'id' => (int) $r['cid'], 'amount' => $amt,
                                               'pending' => ($r['reg_status'] ?? '') === 'pending'] : null,
                    ];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'income_mismatch', 'group' => 'money', 'level' => 'high', 'sec' => ['orders'],
            'label' => 'খাতার জমা আর বইয়ের আয় মিলছে না',
            'hint'  => 'অর্ডারের খাতায় যত জমা, আয়ের বইয়ে তত নেই (বা উল্টো)। অর্ডারটা খুলে খাতা একবার সেভ করলেই সাধারণত মেলে।',
            'url'   => 'income-fix.php',
            'run'   => function (PDO $db) use ($regItems): array {
                // আয় = খাতার মোট জমা, শুধু আয়-যোগ্য স্ট্যাটাসে (sync_income_for_status()-এর নিয়ম)
                [$n, $rows] = agent_sql($db,
                    "SELECT r.id, r.customer_name, r.item_title, r.batch, lp.p paid, COALESCE(ii.s, 0) booked
                       FROM registrations r
                       JOIN (SELECT registration_id, SUM(amount_paid) p FROM registration_payments GROUP BY registration_id) lp
                            ON lp.registration_id = r.id
                       LEFT JOIN (SELECT registration_id, SUM(amount) s FROM income
                                   WHERE registration_id IS NOT NULL GROUP BY registration_id) ii
                            ON ii.registration_id = r.id
                      WHERE ABS((CASE WHEN r.status IN ('confirmed', 'shipped', 'delivered') THEN lp.p ELSE 0 END)
                                - COALESCE(ii.s, 0)) > 0.009
                      ORDER BY r.id");
                $items = $regItems($rows);
                foreach ($rows as $i => $r) {
                    $items[$i]['sub'] .= ' · খাতায় ৳' . number_format((float) $r['paid'], 2)
                        . ' / বইয়ে ৳' . number_format((float) $r['booked'], 2);
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'income_orphan', 'group' => 'money', 'level' => 'high', 'sec' => ['orders'],
            'label' => 'আয় বসানো আছে, কিন্তু টাকার খাতা নেই',
            'hint'  => 'পুরনো নিয়মে বসা আয় — অঙ্কটা যাচাই করা হয়নি। "আয় মেলানো" পাতায় আসলে কত এসেছে লিখুন।',
            'url'   => 'income-fix.php',
            // ড্যাশবোর্ডের "আয় মেলানো বাকি"-র হুবহু শর্ত
            'run'   => fn(PDO $db) => $simple($db,
                "SELECT r.id, r.customer_name, r.item_title, r.batch FROM registrations r
                  WHERE r.status IN ('confirmed', 'shipped', 'delivered')
                    AND (r.income_approved = 1 OR EXISTS (SELECT 1 FROM income i WHERE i.registration_id = r.id))
                    AND NOT EXISTS (SELECT 1 FROM registration_payments rp WHERE rp.registration_id = r.id)
                  ORDER BY r.id"),
        ],
        [
            'key' => 'no_ledger', 'group' => 'money', 'level' => 'mid', 'sec' => ['orders'],
            'label' => 'কনফার্ম হয়েছে, কিন্তু টাকার খাতা নেই',
            'hint'  => 'খাতা না থাকলে কালেকশন ও বাকি ঠিকমতো হিসাব হয় না। খাতা বসালে জমা ০ থাকে — আয় নড়ে না।',
            'url'   => 'income-fix.php?g=noledger',
            // income-fix.php-এর `ensure-ledger`-এর হুবহু শর্ত (ঐ বোতামটাই ধাপ ২-এ এখানে আসে)
            'run'   => fn(PDO $db) => $simple($db,
                "SELECT r.id, r.customer_name, r.item_title, r.batch FROM registrations r
                  WHERE r.status IN ('confirmed', 'shipped', 'delivered')
                    AND r.income_approved = 0
                    AND NOT EXISTS (SELECT 1 FROM registration_payments rp WHERE rp.registration_id = r.id)
                    AND NOT EXISTS (SELECT 1 FROM income i WHERE i.registration_id = r.id)
                  ORDER BY r.id"),
            'bulk'  => 'ensure_ledger',
        ],
        [
            'key' => 'claim_waiting', 'group' => 'money', 'level' => 'mid', 'sec' => ['orders'],
            'label' => 'পেমেন্টের দাবি অমীমাংসিত (১ ঘণ্টার বেশি)',
            'hint'  => 'অভিভাবক TrxID দিয়েছেন, কিন্তু নিজে থেকে মেলেনি। পেমেন্ট ইনবক্সে দেখে মিলিয়ে দিন বা মুছুন।',
            'url'   => 'payment-inbox.php',
            'run'   => function (PDO $db): array {
                if (!function_exists('psms_ready')) {
                    require_once dirname(__DIR__, 2) . '/includes/payment-sms.php';
                }
                if (!psms_ready($db)) {
                    return ['count' => 0, 'items' => []];
                }
                [$n, $rows] = agent_sql($db,
                    "SELECT c.id, c.trxid, c.amount, c.item_title, c.batch, c.created_at,
                            COALESCE(r.customer_name, '') customer_name
                       FROM payment_claims c LEFT JOIN registrations r ON r.id = c.registration_id
                      WHERE c.status = 'new' AND c.created_at < NOW() - INTERVAL " . (int) AGENT_CLAIM_HRS . " HOUR
                      ORDER BY c.id");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => trim((string) $r['customer_name']) ?: ('দাবি #' . (int) $r['id']),
                                'sub'   => agent_reg_sub($r) . ' · TrxID ' . $r['trxid'],
                                'url'   => 'payment-inbox.php'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'sms_stale', 'group' => 'money', 'level' => 'high', 'sec' => ['orders'],
            'label' => 'টাকার SMS আসা বন্ধ হয়ে আছে',
            'hint'  => 'অনেকক্ষণ কোনো SMS আসেনি — পুরনো ফোনটা চালু/চার্জে/নেটে আছে কিনা আর MacroDroid চলছে কিনা দেখুন।',
            'url'   => 'payment-inbox.php',
            'run'   => function (PDO $db): array {
                if (!function_exists('psms_ready')) {
                    require_once dirname(__DIR__, 2) . '/includes/payment-sms.php';
                }
                if (!psms_ready($db) || !psms_heartbeat_stale($db)) {
                    return ['count' => 0, 'items' => []];
                }
                return ['count' => 1, 'items' => [['title' => 'শেষ SMS এসেছে: ' . (string) psms_last_received($db),
                                                     'sub' => '', 'url' => 'payment-inbox.php']]];
            },
        ],

        /* ───────────── 📋 অর্ডার ───────────── */
        [
            'key' => 'pending_old', 'group' => 'orders', 'level' => 'mid', 'sec' => ['orders'], 'task' => 'order-confirm',
            'label' => '২ দিনের বেশি পেন্ডিং অর্ডার',
            'hint'  => 'অনেক দিন ধরে কনফার্ম/বাতিল কিছুই করা হয়নি।',
            'url'   => 'registrations.php?status=pending',
            'run'   => fn(PDO $db) => $simple($db,
                "SELECT id, customer_name, item_title, batch FROM registrations
                  WHERE status = 'pending' AND created_at < NOW() - INTERVAL " . (int) AGENT_PENDING_HRS . " HOUR
                  ORDER BY created_at", [], fn($r) => ['type' => 'confirm', 'id' => (int) $r['id']]),
        ],
        [
            'key' => 'dupes', 'group' => 'orders', 'level' => 'low', 'sec' => ['orders'],
            'label' => 'একই শিক্ষার্থী একই ব্যাচে একাধিকবার',
            'hint'  => 'একই কোর্স-ব্যাচে একই নাম ও মোবাইলে দুই বা তার বেশি রেজিস্ট্রেশন। কোনটা রাখবেন নিজে দেখে ঠিক করুন।',
            'url'   => 'registrations.php?type=course&dupes=1',
            'run'   => function (PDO $db): array {
                [$n, $rows] = agent_sql($db,
                    "SELECT MAX(customer_name) customer_name, MAX(item_title) item_title, batch, COUNT(*) c
                       FROM registrations
                      WHERE type = 'course' AND status <> 'cancelled'
                      GROUP BY item_id, batch, customer_name, phone
                     HAVING COUNT(*) > 1
                      ORDER BY MAX(id)");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => (string) $r['customer_name'], 'sub' => agent_reg_sub($r) . ' · ' . (int) $r['c'] . ' বার',
                                'url' => 'registrations.php?type=course&dupes=1'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'due_open', 'group' => 'orders', 'level' => 'low', 'sec' => ['orders'],
            'label' => 'টাকা বাকি আছে',
            'hint'  => 'এঁদের কাছে টাকা পাওয়া বাকি (সবচেয়ে বেশি বাকি আগে)।',
            'url'   => 'registrations.php?due=1',
            // registrations.php-এর REG_DUE_WHERE-এর হুবহু প্রতিধ্বনি
            'run'   => function (PDO $db) use ($regItems): array {
                if (!db_has_column($db, 'registrations', 'due_amount')) {
                    return ['count' => 0, 'items' => []];
                }
                [$n, $rows] = agent_sql($db,
                    "SELECT id, customer_name, item_title, batch, due_amount FROM registrations
                      WHERE COALESCE(due_amount, 0) > 0.009 AND status <> 'cancelled'
                      ORDER BY due_amount DESC, id");
                $items = $regItems($rows);
                foreach ($rows as $i => $r) {
                    $items[$i]['sub'] .= ' · বাকি ৳' . number_format((float) $r['due_amount'], 2);
                }
                return ['count' => $n, 'items' => $items];
            },
        ],

        /* ───────────── 👥 গ্রুপ ও পার্সেল ───────────── */
        [
            'key' => 'group_missing', 'group' => 'parcel', 'level' => 'mid', 'sec' => ['parcel', 'orders'], 'task' => 'group-add',
            'label' => 'টাকা দিয়েছেন, অথচ কোনো গ্রুপে যোগ হয়নি',
            'hint'  => 'খাতায় জমা আছে, কিন্তু ফেসবুক বা মেসেঞ্জার কোনো গ্রুপের টিক নেই। যোগ করে টিক দিন।',
            'url'   => 'course-parcel.php',
            'run'   => fn(PDO $db) => $simple($db,
                "SELECT r.id, r.customer_name, r.item_title, r.batch FROM registrations r
                  WHERE r.type = 'course' AND r.status = 'confirmed' AND r.courier_active = 1
                    AND r.fb_group_added = 0 AND r.messenger_group_added = 0
                    AND EXISTS (SELECT 1 FROM registration_payments rp
                                 WHERE rp.registration_id = r.id AND rp.amount_paid > 0.009)
                  ORDER BY r.id", [], fn($r) => ['type' => 'group', 'id' => (int) $r['id']]),
        ],
        [
            'key' => 'inactive_in_group', 'group' => 'parcel', 'level' => 'mid', 'sec' => ['parcel', 'orders'],
            'label' => 'নিষ্ক্রিয় করা হয়েছে, অথচ এখনো গ্রুপে',
            'hint'  => 'কোর্স ছেড়ে দিয়েছেন — গ্রুপ থেকে বাদ দিয়ে টিক তুলে দিন (টিক তোলা শুধু মূল অ্যাডমিন পারেন)।',
            'url'   => 'course-parcel.php',
            'run'   => fn(PDO $db) => $simple($db,
                "SELECT id, customer_name, item_title, batch FROM registrations
                  WHERE courier_active = 0 AND (fb_group_added = 1 OR messenger_group_added = 1)
                  ORDER BY id"),
        ],
        [
            'key' => 'no_address', 'group' => 'parcel', 'level' => 'mid', 'sec' => ['parcel', 'orders'],
            'label' => 'পার্সেল যায় এমন কোর্স, অথচ ঠিকানা খালি',
            'hint'  => 'ঠিকানা না থাকলে পার্সেল পাঠানো যাবে না। অভিভাবকের কাছ থেকে নিয়ে অর্ডারে বসান।',
            'url'   => 'course-parcel.php',
            'run'   => fn(PDO $db) => $simple($db,
                "SELECT r.id, r.customer_name, r.item_title, r.batch FROM registrations r
                  WHERE r.type = 'course' AND r.status = 'confirmed' AND r.courier_active = 1
                    AND (r.address IS NULL OR TRIM(r.address) = '')
                    AND EXISTS (SELECT 1 FROM course_batches cb WHERE cb.id = r.item_id AND cb.hide_parcel = 0)
                  ORDER BY r.id"),
        ],
        [
            'key' => 'courier_failed', 'group' => 'parcel', 'level' => 'high', 'sec' => ['courier'],
            'label' => 'কুরিয়ারে পাঠানো ব্যর্থ হয়েছে',
            'hint'  => 'চালান তৈরি হয়নি — কারণ দেখে আবার পাঠান (পাঠানোটা আপনি নিজে করবেন)।',
            'url'   => 'courier.php?batch_status=failed',
            'run'   => function (PDO $db): array {
                [$n, $rows] = agent_sql($db,
                    "SELECT cb.id bid, cb.period_label, r.id, r.customer_name, r.item_title, r.batch
                       FROM courier_batches cb JOIN registrations r ON r.id = cb.registration_id
                      WHERE cb.send_status = 'failed'
                      ORDER BY cb.id");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => agent_reg_title($r), 'sub' => agent_reg_sub($r) . ' · ' . $r['period_label'],
                                'url' => 'courier.php?batch_status=failed'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'draft_old', 'group' => 'parcel', 'level' => 'low', 'sec' => ['parcel'],
            'label' => '৭ দিনের বেশি পুরনো খসড়া পার্সেল',
            'hint'  => 'পার্সেল প্রস্তুত করা হয়েছিল, কিন্তু এখনো পাঠানো হয়নি।',
            'url'   => 'course-parcel.php',
            'run'   => function (PDO $db): array {
                [$n, $rows] = agent_sql($db,
                    "SELECT cb.id bid, cb.period_label, r.id, r.item_id, r.customer_name, r.item_title, r.batch
                       FROM courier_batches cb JOIN registrations r ON r.id = cb.registration_id
                      WHERE cb.send_status = 'draft' AND r.status = 'confirmed' AND r.courier_active = 1
                        AND cb.created_at < NOW() - INTERVAL " . (int) AGENT_DRAFT_DAYS . " DAY
                      ORDER BY cb.id");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => agent_reg_title($r), 'sub' => agent_reg_sub($r) . ' · ' . $r['period_label'],
                                'url' => 'course-parcel.php?item_id=' . (int) $r['item_id']];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],

        /* ───────────── 💬 যোগাযোগ ───────────── */
        [
            'key' => 'fb_unread', 'group' => 'contact', 'level' => 'mid', 'sec' => ['meta'],
            'label' => 'ফেসবুকে উত্তর বাকি মেসেজ',
            'hint'  => 'অভিভাবক লিখেছেন, এখনো পড়া/উত্তর হয়নি। ২৪ ঘণ্টা পেরোলে আর উত্তর পাঠানো যায় না।',
            'url'   => 'meta-inbox.php?tab=messages',
            'run'   => function (PDO $db): array {
                require_once dirname(__DIR__, 2) . '/includes/meta.php';
                if (!meta_feature_on() || !meta_ready($db)) {
                    return ['count' => 0, 'items' => []];
                }
                [$n, $rows] = agent_sql($db,
                    "SELECT id, name, unread FROM meta_contacts WHERE unread > 0 ORDER BY last_in_at DESC");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => trim((string) $r['name']) ?: 'নাম জানা নেই', 'sub' => (int) $r['unread'] . ' টি নতুন',
                                'url' => 'meta-inbox.php?tab=messages&c=' . (int) $r['id']];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'fb_expiring', 'group' => 'contact', 'level' => 'mid', 'sec' => ['meta'],
            'label' => 'ফেসবুকে উত্তরের সময় শেষ হয়ে আসছে',
            'hint'  => 'উত্তর পেয়েছেন কিন্তু তারপর কিছু বলেননি, অর্ডারও নেই — ২৪ ঘণ্টা পেরোলে আর লেখা যাবে না। শেষবার নিজে মনে করিয়ে দিন (কিছুই নিজে থেকে যায় না)।',
            'url'   => 'meta-inbox.php?tab=messages',
            'run'   => function (PDO $db): array {
                require_once dirname(__DIR__, 2) . '/includes/meta.php';
                if (!meta_feature_on() || !meta_ready($db)) {
                    return ['count' => 0, 'items' => []];
                }
                $rows = mgr_expiring_contacts($db, 100);
                $items = [];
                foreach (array_slice($rows, 0, AGENT_SAMPLE) as $r) {
                    $items[] = ['title' => trim((string) $r['name']) ?: 'নাম জানা নেই',
                                'sub' => 'বাকি ' . mgr_left_label((float) $r['hours_left']) . ($r['priced'] ? ' · সম্ভবত দাম জেনেছেন' : ''),
                                'url' => 'meta-inbox.php?tab=messages&c=' . (int) $r['id']];
                }
                return ['count' => count($rows), 'items' => $items];
            },
        ],
        [
            'key' => 'fb_comments', 'group' => 'contact', 'level' => 'mid', 'sec' => ['meta'],
            'label' => 'ফেসবুকে নতুন কমেন্ট',
            'hint'  => 'পেইজের পোস্টে — উত্তর দিন বা "দেখা হয়েছে" করুন।',
            'url'   => 'meta-inbox.php?tab=comments',
            'run'   => function (PDO $db): array {
                require_once dirname(__DIR__, 2) . '/includes/meta.php';
                if (!meta_feature_on() || !meta_ready($db)) {
                    return ['count' => 0, 'items' => []];
                }
                [$n, $rows] = agent_sql($db,
                    "SELECT id, from_name, message FROM meta_comments WHERE status = 'new' AND is_page = 0 ORDER BY id DESC");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => trim((string) $r['from_name']) ?: 'নাম জানা নেই',
                                'sub' => meta_snippet((string) $r['message'], 70), 'url' => 'meta-inbox.php?tab=comments'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'contact_new', 'group' => 'contact', 'level' => 'mid', 'sec' => ['contact'],
            'label' => 'নতুন যোগাযোগ বার্তা',
            'hint'  => 'ভিজিটর সাইটের "যোগাযোগ করুন" ফর্মে লিখেছেন।',
            'url'   => 'contact-messages.php',
            'run'   => function (PDO $db): array {
                require_once dirname(__DIR__, 2) . '/includes/contact.php';
                if (!contact_feature_ready($db)) {
                    return ['count' => 0, 'items' => []];
                }
                [$n, $rows] = agent_sql($db, "SELECT id, name, topic FROM contact_messages WHERE status = 'new' ORDER BY id DESC");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => (string) $r['name'], 'sub' => (string) $r['topic'], 'url' => 'contact-messages.php'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'user_requests', 'group' => 'contact', 'level' => 'mid', 'sec' => ['users'],
            'label' => 'অভিভাবকের অনুরোধ / মন্তব্য',
            'hint'  => 'অ্যাকাউন্ট থেকে পাঠানো — পড়ে অর্ডারে নিজে ঠিক করুন।',
            'url'   => 'user-requests.php?status=new',
            'run'   => function (PDO $db): array {
                [$n, $rows] = agent_sql($db, "SELECT id, item_title, kind FROM user_requests WHERE status = 'new' ORDER BY id DESC");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => trim((string) $r['item_title']) ?: ('অনুরোধ #' . (int) $r['id']),
                                'sub' => ($r['kind'] ?? '') === 'correction' ? 'তথ্য সংশোধন' : 'মন্তব্য', 'url' => 'user-requests.php?status=new'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'users_pending', 'group' => 'contact', 'level' => 'mid', 'sec' => ['users'],
            'label' => 'নতুন অভিভাবক অ্যাকাউন্ট (অনুমোদন বাকি)',
            'hint'  => 'approve না করলে অভিভাবক লগইন করতে পারবেন না।',
            'url'   => 'users.php?status=pending',
            'run'   => function (PDO $db): array {
                [$n, $rows] = agent_sql($db, "SELECT id, full_name FROM users WHERE status = 'pending' ORDER BY id DESC");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => trim((string) $r['full_name']) ?: ('#' . (int) $r['id']), 'sub' => '', 'url' => 'users.php?status=pending'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'interest_new', 'group' => 'contact', 'level' => 'low', 'sec' => ['orders'],
            'label' => 'নতুন আগ্রহ (যোগাযোগ হয়নি)',
            'hint'  => 'কোর্সে আগ্রহ জানিয়েছেন — নতুন ব্যাচ খুললে বা এখনই যোগাযোগ করুন।',
            'url'   => 'course-interests.php?status=new',
            'run'   => function (PDO $db): array {
                [$n, $rows] = agent_sql($db, "SELECT id, child_name, item_title, batch_name batch FROM course_interests WHERE status = 'new' ORDER BY id DESC");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => (string) $r['child_name'], 'sub' => agent_reg_sub($r), 'url' => 'course-interests.php?status=new'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
        [
            'key' => 'tasks_open', 'group' => 'contact', 'level' => 'low', 'sec' => ['tasks'],
            'label' => 'খোলা করণীয়',
            'hint'  => 'রিকোয়ারমেন্ট — হয়ে গেলে "✅ হয়ে গেছে" টিক দিন।',
            'url'   => 'tasks.php',
            'run'   => function (PDO $db): array {
                require_once __DIR__ . '/tasks.php';
                if (!task_feature_ready($db)) {
                    return ['count' => 0, 'items' => []];
                }
                [$n, $rows] = agent_sql($db, "SELECT id, person_name, type_key FROM registration_tasks WHERE status = 'open' ORDER BY id DESC");
                $items = [];
                foreach ($rows as $r) {
                    $items[] = ['title' => trim((string) $r['person_name']) ?: ('#' . (int) $r['id']), 'sub' => (string) $r['type_key'], 'url' => 'tasks.php'];
                }
                return ['count' => $n, 'items' => $items];
            },
        ],

        /* ───────────── ⚙️ সিস্টেম ───────────── */
        [
            'key' => 'migrations', 'group' => 'system', 'level' => 'high', 'sec' => ['settings'],
            'label' => 'phpMyAdmin-এ এখনো না-চালানো SQL',
            'hint'  => 'নতুন টেবিল/কলাম বসেনি — ঐ ফিচারগুলো চুপচাপ বন্ধ আছে। "সিস্টেম চেক" পাতা থেকে SQL কপি করে চালান।',
            'url'   => 'system-check.php',
            'run'   => function (PDO $db): array {
                require_once __DIR__ . '/schema-check.php';
                $dir = dirname(__DIR__, 2) . '/database';
                if (!is_dir($dir)) {
                    return ['count' => 0, 'items' => []];
                }
                $skip = sc_skip_files();
                $items = [];
                $total = 0;
                $paths = glob($dir . '/migrate-*.sql') ?: [];
                sort($paths);
                foreach ($paths as $path) {
                    $base = basename($path);
                    if (isset($skip[$base])) { continue; }
                    $p = sc_parse_migration((string) @file_get_contents($path));
                    $need = 0;
                    foreach ($p['tables'] as $t) {
                        if (!db_has_table($db, $t)) { $need++; }
                    }
                    foreach ($p['columns'] as [$t, $c]) {
                        if (db_has_table($db, $t) && !db_has_column($db, $t, $c)) { $need++; }
                    }
                    if ($need > 0) {
                        $total++;
                        if (count($items) < AGENT_SAMPLE) {
                            $items[] = ['title' => $base, 'sub' => $need . ' টি টেবিল/কলাম বাকি', 'url' => 'system-check.php'];
                        }
                    }
                }
                return ['count' => $total, 'items' => $items];
            },
        ],
        [
            'key' => 'backup_old', 'group' => 'system', 'level' => 'mid', 'sec' => [], 'super' => true,
            'label' => 'অটো-ব্যাকআপ পুরনো বা নেই',
            'hint'  => 'রোজের অটো-ব্যাকআপ (cPanel Cron) ঠিকমতো চলছে না মনে হচ্ছে। "ব্যাকআপ ও ডাউনলোড" পাতা দেখুন।',
            'url'   => 'backup.php',
            'run'   => function (PDO $db): array {
                require_once __DIR__ . '/db-dump.php';
                $files = glob(db_backup_dir() . '/educenter-db-*.sql') ?: [];
                $newest = 0;
                foreach ($files as $f) {
                    $newest = max($newest, (int) @filemtime($f));
                }
                if ($newest > 0 && (time() - $newest) <= AGENT_BACKUP_HRS * 3600) {
                    return ['count' => 0, 'items' => []];
                }
                return ['count' => 1, 'items' => [[
                    'title' => $newest > 0 ? ('শেষ অটো-ব্যাকআপ: ' . date('d M Y, h:i A', $newest)) : 'এখনো কোনো অটো-ব্যাকআপ হয়নি',
                    'sub' => '', 'url' => 'backup.php']]];
            },
        ],
        [
            'key' => 'deadline_open', 'group' => 'system', 'level' => 'low', 'sec' => ['content:courses'],
            'label' => 'ভর্তির শেষ সময় পেরিয়েছে, অথচ সুইচ খোলা',
            'hint'  => 'সাইটে এমনিতেই "বন্ধ" দেখায় — কিন্তু সুইচটাও বন্ধ করে দিলে বিভ্রান্তি থাকে না। নতুন তারিখ দিতে চাইলে সেটাও করা যায়।',
            'url'   => 'manage.php?entity=courses',
            'run'   => function (PDO $db): array {
                if (!db_has_column($db, 'course_batches', 'registration_deadline')) {
                    return ['count' => 0, 'items' => []];
                }
                // 🔴 PHP-তে course_deadline_passed() দিয়ে (ঢাকার সময়) — SQL-এর NOW() নয়
                $rows = $db->query("SELECT cb.*, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id
                                     WHERE cb.is_active = 1 AND cb.registration_open = 1
                                     ORDER BY cb.id")->fetchAll();
                $items = [];
                $n = 0;
                foreach ($rows as $r) {
                    if (!course_deadline_passed($r)) { continue; }
                    $n++;
                    if (count($items) < AGENT_SAMPLE) {
                        $items[] = ['title' => (string) $r['title'], 'sub' => (string) $r['batch_name'],
                                    'url' => 'course-batches.php?course_id=' . (int) $r['course_id']];
                    }
                }
                return ['count' => $n, 'items' => $items];
            },
        ],
    ];
}

/**
 * সব (দেখার অনুমতি থাকা) চেক চালানো।
 * @param bool $all true = অনুমতি না দেখে সব (cron / ইতিহাসের রেকর্ড)
 * @return array key => def + ['count', 'items', 'error']
 */
function agent_run(PDO $db, bool $all = false): array
{
    $out = [];
    foreach (agent_checks() as $def) {
        if (!$all && !agent_can($def)) {
            continue;
        }
        $res = ['count' => 0, 'items' => [], 'error' => false];
        try {
            $r = ($def['run'])($db);
            $res['count'] = (int) ($r['count'] ?? 0);
            $res['items'] = (array) ($r['items'] ?? []);
        } catch (Throwable $e) {
            $res['error'] = true;
            error_log('agent check ' . $def['key'] . ': ' . $e->getMessage());
        }
        unset($def['run']);
        $out[$def['key']] = $def + $res;
    }
    return $out;
}

/** ফলাফল থেকে শুধু সংখ্যা (ইতিহাস ও AI-এর জন্য — কোনো নাম নয়) */
function agent_counts(array $results): array
{
    $c = [];
    foreach ($results as $k => $r) {
        $c[$k] = $r['error'] ? -1 : (int) $r['count'];
    }
    return $c;
}

/** মাত্রা-অনুযায়ী মোট (শুধু যে চেক দেখা যায়, -1 বাদ) */
function agent_level_totals(array $counts, array $defsByKey): array
{
    $t = ['high' => 0, 'mid' => 0, 'low' => 0];
    foreach ($counts as $k => $n) {
        if (!isset($defsByKey[$k]) || $n < 1) { continue; }
        $t[$defsByKey[$k]['level']] += 1;   // কয়টা চেকে সমস্যা (মোট সারি নয়)
    }
    return $t;
}

/** সব চেকের সংজ্ঞা key ধরে (run ছাড়া) */
function agent_defs_by_key(): array
{
    $o = [];
    foreach (agent_checks() as $d) {
        unset($d['run']);
        $o[$d['key']] = $d;
    }
    return $o;
}

/** ইতিহাসে একটা রান রাখা — শুধু সংখ্যা। ফেরত: নতুন id বা 0 */
function agent_save_run(PDO $db, array $counts, string $trigger): int
{
    if (!agent_ready($db)) {
        return 0;
    }
    $t = agent_level_totals($counts, agent_defs_by_key());
    $db->prepare('INSERT INTO agent_runs (trigger_src, counts_json, n_high, n_mid, n_low, created_at)
                  VALUES (:t, :j, :h, :m, :l, :at)')
       ->execute(['t' => substr($trigger, 0, 10), 'j' => json_encode($counts), 'h' => $t['high'], 'm' => $t['mid'],
                  'l' => $t['low'], 'at' => date('Y-m-d H:i:s')]);
    $id = (int) $db->lastInsertId();
    // ছাঁটাই — সর্বশেষ AGENT_KEEP_RUNS টা রাখা (OFFSET কোডের ধ্রুবক, প্লেসহোল্ডার নয়)
    $cut = $db->query('SELECT id FROM agent_runs ORDER BY id DESC LIMIT 1 OFFSET ' . (int) AGENT_KEEP_RUNS)->fetchColumn();
    if ($cut) {
        $db->prepare('DELETE FROM agent_runs WHERE id <= :c')->execute(['c' => (int) $cut]);
    }
    return $id;
}

/** সাম্প্রতিক রান (নতুন আগে) */
function agent_recent_runs(PDO $db, int $n = 10): array
{
    if (!agent_ready($db)) {
        return [];
    }
    try {
        $rows = $db->query('SELECT * FROM agent_runs ORDER BY id DESC LIMIT ' . max(1, min(60, $n)))->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    foreach ($rows as &$r) {
        $r['counts'] = json_decode((string) $r['counts_json'], true) ?: [];
    }
    unset($r);
    return $rows;
}

/* ═══════════════════════ ধাপ ৩: AI সারসংক্ষেপ (ঐচ্ছিক) ═══════════════════════
 * 🔴 মডেল সবসময় Haiku (সবচেয়ে সস্তা) — ফেসবুক ইনবক্সের মডেল-সেটিং যা-ই হোক।
 * 🔴🔴 AI-কে যায় শুধু চেকের নাম + সংখ্যা + গতবারের সংখ্যা — কোনো নাম/ফোন/টাকার অঙ্ক
 *      কখনো নয় (agent_ai_input() একমাত্র উৎস; নতুন কিছু যোগ করলে privacy.php দেখুন)।
 * 🔴 খরচ ফেসবুক AI-এর মাসিক সীমার ভেতরেই গোনা হয় (meta_ai_log, channel/kind = 'agent');
 *      সীমা পেরোলে AI বন্ধ, চেকার চলে। চাবিও একই (meta_ai_key)।
 * 🔴 সুইচ `agent_ai_on` — শুধু '1' = চালু (ডিফল্ট বন্ধ), বদলানো শুধু মূল অ্যাডমিন। */

const AGENT_AI_MODEL      = 'claude-haiku-5-5';
const AGENT_AI_MAX_TOKENS = 1200;

function agent_ai_on(): bool
{
    return get_setting('agent_ai_on') === '1';
}

/** AI চালানো সম্ভব কিনা: [bool, কারণ] — চাবি, লগ-টেবিল, মাসিক সীমা */
function agent_ai_possible(PDO $db): array
{
    if (!agent_ready($db)) {
        return [false, 'ইতিহাসের টেবিল নেই — database/migrate-agent.sql চালান।'];
    }
    if (!db_has_table($db, 'meta_ai_log')) {
        return [false, 'AI-র খরচের হিসাব রাখার টেবিল নেই — database/migrate-meta-ai.sql চালান।'];
    }
    require_once dirname(__DIR__, 2) . '/includes/meta-ai.php';
    if (!mai_has_key()) {
        return [false, 'AI-র চাবি (API key) বসানো হয়নি — ফেসবুক জ্ঞানভান্ডারের "AI" ট্যাবে যেটা বসানো হয়, এখানেও সেটাই লাগে।'];
    }
    if (!function_exists('curl_init')) {
        return [false, 'সার্ভারে curl নেই।'];
    }
    if (mai_cap_reached($db)) {
        return [false, 'এই মাসের AI খরচের সীমা শেষ — পরের মাসে আবার চলবে (চেকগুলো তবু চলছে)।'];
    }
    return [true, ''];
}

/**
 * AI-কে যা পাঠানো হবে — **শুধু সংখ্যা** (বিশুদ্ধ ফাংশন, টেস্টযোগ্য)।
 * @param array $counts key => সংখ্যা (-1 = দেখা যায়নি)
 * @param array|null $prev গতবারের key => সংখ্যা
 */
function agent_ai_input(array $counts, ?array $prev, array $defsByKey): string
{
    $levels = agent_levels();
    $groups = agent_groups();
    $lines = [];
    foreach ($defsByKey as $k => $d) {
        $n = (int) ($counts[$k] ?? 0);
        $p = $prev !== null && isset($prev[$k]) ? (int) $prev[$k] : null;
        if ($n === 0 && ($p === null || $p <= 0)) {
            continue;   // শূন্য ও অপরিবর্তিত — বাদ (টোকেন বাঁচাতে)
        }
        $lines[] = '- [' . $levels[$d['level']][0] . '] ' . ($groups[$d['group']] ?? '') . ' › ' . $d['label']
            . ': এখন ' . ($n < 0 ? 'দেখা যায়নি' : $n)
            . ($p === null ? '' : ' (গতবার ' . ($p < 0 ? 'দেখা যায়নি' : $p) . ')');
    }
    return $lines ? implode("\n", $lines) : '(সব চেক শূন্য — কোনো কাজ বাকি নেই)';
}

function agent_ai_system(): string
{
    return "তুমি একটা বাংলা শিক্ষা প্রতিষ্ঠানের ওয়েবসাইটের অ্যাডমিন প্যানেলের সহকারী। "
        . "নিচে প্যানেলের স্বয়ংক্রিয় চেকের ফল দেওয়া হবে (শুধু কোন চেকে কতটা)। এটা দেখে মালিকের জন্য আজকের ছোট রিপোর্ট লেখো।\n"
        . "নিয়ম:\n"
        . "1. সহজ বাংলায়, সর্বোচ্চ ১২০ শব্দ। সংখ্যা English অঙ্কে (1, 2, 3)।\n"
        . "2. শুরুতে এক লাইনে সার্বিক অবস্থা, তারপর \"আজ আগে এই ৩টা\" — সবচেয়ে জরুরি তিনটা কাজ, ক্রমিক নম্বরসহ, প্রতিটা এক লাইনে।\n"
        . "3. 🔴 জরুরি/ভুল আগে, তারপর 🟠 কাজ বাকি; বেড়ে যাওয়া সংখ্যা থাকলে উল্লেখ করো, কমে গেলে এক লাইনে প্রশংসা।\n"
        . "4. শুধু দেওয়া সংখ্যা ব্যবহার করো — কোনো সংখ্যা, নাম, টাকার অঙ্ক বা কারণ বানিয়ে লিখবে না।\n"
        . "5. মার্কডাউন শিরোনাম (#) বা টেবিল নয় — সাধারণ লেখা, প্রয়োজনে ইমোজি।";
}

/**
 * একটা রানের জন্য AI-লেখা বানিয়ে agent_runs-এ বসানো।
 * ফেরত: ['ok' => bool, 'text' => string, 'error' => string, 'cost' => float]
 */
function agent_ai_write(PDO $db, int $runId, array $counts, ?array $prev): array
{
    $fail = fn(string $e) => ['ok' => false, 'text' => '', 'error' => $e, 'cost' => 0.0];
    [$can, $why] = agent_ai_possible($db);
    if (!$can) {
        return $fail($why);
    }
    $cfg = mai_cfg();
    $body = [
        'model'         => AGENT_AI_MODEL,
        'max_tokens'    => AGENT_AI_MAX_TOKENS,
        'system'        => agent_ai_system(),
        'messages'      => [['role' => 'user', 'content' => "আজকের চেকের ফল (" . date('d M Y') . "):\n"
                                . agent_ai_input($counts, $prev, agent_defs_by_key())]],
        'output_config' => ['effort' => 'low'],
    ];
    $ch = curl_init(mai_api_base() . '/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-api-key: ' . $cfg['key'], 'anthropic-version: ' . MAI_API_VERSION],
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    $r = ['usage' => [], 'model' => AGENT_AI_MODEL, 'error' => ''];
    $data = is_string($resp) ? json_decode($resp, true) : null;
    $text = '';
    if ($resp === false) {
        $r['error'] = 'AI-র সার্ভারে সংযোগ হয়নি (' . $cerr . ')';
    } elseif ($status < 200 || $status >= 300 || !is_array($data) || ($data['type'] ?? '') === 'error') {
        $msg = is_array($data) && isset($data['error']['message']) ? (string) $data['error']['message'] : ('HTTP ' . $status);
        if ($status === 401) { $msg = 'চাবিটা (API key) সঠিক নয় বা বাতিল হয়েছে। ' . $msg; }
        $r['error'] = meta_snippet(str_replace($cfg['key'], '***', $msg), 250);   // 🔴 চাবি কখনো এররে নয়
    } else {
        $r['usage'] = (array) ($data['usage'] ?? []);
        foreach ((array) ($data['content'] ?? []) as $b) {
            if (($b['type'] ?? '') === 'text') { $text .= (string) ($b['text'] ?? ''); }
        }
        $text = trim($text);
        if (($data['stop_reason'] ?? '') === 'refusal' || $text === '') {
            $r['error'] = 'AI কিছু লেখেনি।';
        }
    }
    $ok = $r['error'] === '';
    mai_log($db, 'agent', 'agent', 'run:' . $runId, 'agent', $r, $ok ? 'ok' : 'error');
    $cost = round(mai_cost(AGENT_AI_MODEL, $r['usage']), 6);
    if (!$ok) {
        return $fail($r['error']);
    }
    $text = mb_substr($text, 0, 3000);
    $db->prepare('UPDATE agent_runs SET ai_text = :t, ai_cost = :c WHERE id = :id')
       ->execute(['t' => $text, 'c' => $cost, 'id' => $runId]);
    return ['ok' => true, 'text' => $text, 'error' => '', 'cost' => $cost];
}

/** সর্বশেষ AI-লেখা রান */
function agent_latest_ai(PDO $db): ?array
{
    if (!agent_ready($db)) {
        return null;
    }
    try {
        $r = $db->query("SELECT id, ai_text, ai_cost, created_at FROM agent_runs WHERE ai_text IS NOT NULL AND ai_text <> '' ORDER BY id DESC LIMIT 1")->fetch();
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}
