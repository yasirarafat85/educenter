<?php
// ─────────────────────────────────────────────────────────────────────────────
// 🤖 এজেন্ট রিপোর্ট (২০২৬-১২-০৩, AGENT-PLAN.md) — অ্যাডমিন প্যানেলের "কী বাকি · কী ভুল"
//
// ধাপ ১: চেকার (admin/includes/agent.php) — প্রতিটা চেক কোডে লেখা নিয়ম, AI নয়।
//   পাতা খুললেই নতুন করে হিসাব হয়; রোজ cron (cron/agent-check.php) ইতিহাসে সংখ্যা রাখে।
//
// 🔴 পাতাটা `admin_always_allowed_pages()`-এ — কিন্তু প্রতিটা চেক নিজের সেকশন দেখে
//    ছাঁকা (agent_can()), তাই মডারেটর শুধু নিজের অনুমতির চেকই দেখেন।
// 🔴 এই পাতার নিজের POST শুধু `snapshot` (ইতিহাসে সংখ্যা রাখা) — টাকা/অর্ডার কিছুই বদলায় না।
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/nav.php';
require_once __DIR__ . '/includes/agent.php';
admin_require_login();

$db        = get_db();
$pageTitle = 'এজেন্ট রিপোর্ট';
$ready     = agent_ready($db);

// ---------------- POST ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_GET['action'] ?? '';
    if (!csrf_verify()) {
        set_flash('error', 'ফর্ম টোকেন মিলছে না।');
        redirect('agent.php');
    }
    if ($act === 'snapshot') {
        if (!$ready) {
            set_flash('error', 'ইতিহাস রাখার টেবিল নেই — database/migrate-agent.sql চালান।');
            redirect('agent.php');
        }
        // 🔴 সব চেক (অনুমতি না দেখে) — কারণ জমা হয় শুধু সংখ্যা, আর ইতিহাস সবার জন্য একটাই
        agent_save_run($db, agent_counts(agent_run($db, true)), 'page');
        set_flash('success', '📌 এখনকার অবস্থা ইতিহাসে রাখা হলো।');
        redirect('agent.php');
    }
    /* 🤖 ধাপ ৩ — AI সারসংক্ষেপ। 🔴 দুটোই শুধু মূল অ্যাডমিন (হ্যান্ডলারেই গার্ড, শুধু UI-তে নয়):
     *    খরচ জড়িত, আর চাবি/সীমা মূল অ্যাডমিনের নিয়ন্ত্রণে। */
    if ($act === 'ai-switch' || $act === 'ai-write') {
        if (!admin_is_super()) {
            set_flash('error', 'AI সারসংক্ষেপ শুধু মূল অ্যাডমিন চালু/বন্ধ বা চালাতে পারেন।');
            redirect('agent.php');
        }
        if ($act === 'ai-switch') {
            update_setting('agent_ai_on', !empty($_POST['on']) ? '1' : '0');
            set_flash('success', !empty($_POST['on'])
                ? '🤖 রোজের অটো চেকের সাথে AI সারসংক্ষেপ চালু হলো।'
                : 'AI সারসংক্ষেপ বন্ধ — চেকগুলো আগের মতোই চলবে।');
            redirect('agent.php');
        }
        // ai-write: আগে এখনকার অবস্থা ইতিহাসে, তারপর ঐ রানের জন্য AI-লেখা
        $prevRun = agent_recent_runs($db, 1)[0]['counts'] ?? null;
        $counts  = agent_counts(agent_run($db, true));
        $runId   = agent_save_run($db, $counts, 'ai');
        $ai = $runId > 0 ? agent_ai_write($db, $runId, $counts, $prevRun) : ['ok' => false, 'error' => 'ইতিহাসের টেবিল নেই — database/migrate-agent.sql চালান।', 'cost' => 0];
        set_flash($ai['ok'] ? 'success' : 'error', $ai['ok']
            ? '🤖 AI সারসংক্ষেপ লেখা হয়েছে (খরচ প্রায় $' . number_format((float) $ai['cost'], 4) . ')।'
            : '🤖 AI লেখা হয়নি: ' . $ai['error']);
        redirect('agent.php');
    }
    redirect('agent.php');
}

// ---------------- ডেটা ----------------
$results  = agent_run($db);
$groups   = agent_groups();
$levels   = agent_levels();
$runs     = $ready ? agent_recent_runs($db, 10) : [];
$prev     = $runs[0]['counts'] ?? null;   // শেষ রেকর্ড — "আগের চেয়ে বাড়ল/কমল"

$problems = $okList = $errList = [];
foreach ($results as $k => $r) {
    if ($r['error']) { $errList[] = $r; }
    elseif ($r['count'] > 0) { $problems[$r['group']][] = $r; }
    else { $okList[] = $r; }
}
foreach ($problems as &$list) {
    usort($list, fn($a, $b) => $levels[$a['level']][2] <=> $levels[$b['level']][2]);
}
unset($list);
$visibleDefs = array_map(fn($r) => $r, $results);
$totals = agent_level_totals(agent_counts($results), $visibleDefs);

function ag_delta(?array $prev, string $key, int $now): string
{
    if ($prev === null || !isset($prev[$key]) || (int) $prev[$key] < 0) { return ''; }
    $d = $now - (int) $prev[$key];
    if ($d > 0) { return '<span class="ag-dl up">▲ +' . $d . ' গতবারের চেয়ে</span>'; }
    if ($d < 0) { return '<span class="ag-dl down">▼ ' . $d . ' গতবারের চেয়ে</span>'; }
    return '<span class="ag-dl same">গতবারের মতোই</span>';
}

// ─────────────── ধাপ ২: "✅ করুন" বোতাম ───────────────
// 🔴 এই পাতা নিজে কোনো কাজ করে না — প্রতিটা বোতাম **আগের প্রমাণিত হ্যান্ডলারেই** POST করে,
//    কাজ শেষে এখানে ফেরে। টাকার নিয়ম নতুন করে লেখা হয়নি, হ্যান্ডলার নিজেই আবার অনুমতি/নিয়ম যাচাই করে।
//    বোতাম দেখায় শুধু যাঁর ঐ কাজের অনুমতি আছে।
$canDo = [
    'claim'   => admin_can_action('payment-inbox.php', 'edit'),
    'confirm' => admin_can_action('registrations.php', 'edit') || admin_task_allows('registrations.php', 'update-status'),
    'group'   => admin_can_action('registrations.php', 'edit') || admin_task_allows('registrations.php', 'quick-group'),
    'ensure'  => admin_can_action('income-fix.php', 'edit'),
];

function ag_action_html(?array $act, array $canDo, string $who): string
{
    if (!$act || empty($canDo[$act['type']] ?? false)) {
        return '';
    }
    $csrf = csrf_field();
    $btn = 'class="px-3 py-1.5 rounded-lg text-sm font-semibold text-white bg-green-600 whitespace-nowrap"';
    $id = (int) $act['id'];
    switch ($act['type']) {
        case 'claim':
            $amt = number_format((float) $act['amount'], 2, '.', '');
            $msg = e(json_encode('৳' . $amt . ' টাকা ' . $who . '-এর অর্ডারের খাতায় জমা বসবে (SMS-এর আসল অঙ্ক), আয়েও যাবে।'
                . (!empty($act['pending']) ? ' অর্ডারটা পেন্ডিং — সাথে কনফার্মও হবে।' : ''), JSON_UNESCAPED_UNICODE));
            return '<form method="post" action="payment-inbox.php?action=claim-post" onsubmit="return confirmSubmit(this, ' . $msg . ', \'💰 খাতায় বসান\')">'
                . $csrf . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="amount" value="' . e($amt) . '">'
                . (!empty($act['pending']) ? '<input type="hidden" name="confirm_order" value="1">' : '')
                . '<input type="hidden" name="return_to" value="agent">'
                . '<button type="submit" ' . $btn . '>💰 ৳' . e(number_format((float) $act['amount'])) . ' খাতায় বসান</button></form>';
        case 'confirm':
            $msg = e(json_encode($who . '-এর অর্ডার কনফার্ম হবে (খাতাও বসে যাবে, জমা ০ — টাকা এলে আলাদা করে বসাবেন)।', JSON_UNESCAPED_UNICODE));
            return '<form method="post" action="registrations.php?action=update-status" onsubmit="return confirmSubmit(this, ' . $msg . ', \'✅ কনফার্ম\')">'
                . $csrf . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="status" value="confirmed">'
                . '<input type="hidden" name="return_url" value="agent.php">'
                . '<button type="submit" ' . $btn . '>✅ কনফার্ম</button></form>';
        case 'group':
            $out = '<div class="flex flex-wrap gap-1.5">';
            foreach (['messenger' => 'মেসেঞ্জার', 'fb' => 'ফেসবুক'] as $f => $fl) {
                $msg = e(json_encode($who . '-কে ' . $fl . ' গ্রুপে যোগ করেছেন? তাহলেই টিক দিন — টিক তোলা শুধু মূল অ্যাডমিন পারেন।', JSON_UNESCAPED_UNICODE));
                $out .= '<form method="post" action="registrations.php?action=quick-group" onsubmit="return confirmSubmit(this, ' . $msg . ', \'✓ গ্রুপে যোগ\')">'
                    . $csrf . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="field" value="' . $f . '">'
                    . '<input type="hidden" name="value" value="1"><input type="hidden" name="return_url" value="agent.php">'
                    . '<button type="submit" ' . $btn . '>✓ ' . $fl . '-এ যোগ হয়েছে</button></form>';
            }
            return $out . '</div>';
    }
    return '';
}

require __DIR__ . '/includes/layout-top.php';
?>
<style>
    .ag-sum { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
    .ag-sum .b { border-radius: 14px; padding: 12px; min-width: 0; color: #fff; }
    .ag-sum .b .n { font-size: 26px; font-weight: 800; line-height: 1.2; }
    .ag-sum .b .l { font-size: 12px; opacity: .95; }
    .ag-card { border-radius: 14px; padding: 14px 14px 12px; min-width: 0; }
    .ag-head { display: flex; gap: 10px; align-items: flex-start; flex-wrap: wrap; }
    .ag-num { font-size: 13px; font-weight: 800; color: #fff; border-radius: 999px; padding: 2px 10px; white-space: nowrap; }
    .ag-items { margin: 8px 0 0; padding: 0; list-style: none; }
    .ag-items li { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; justify-content: space-between;
                   padding: 7px 0; border-top: 1px dashed rgb(var(--c-border, 229 231 235)); }
    .ag-items li .t { min-width: 0; flex: 1 1 200px; overflow-wrap: anywhere; }
    .ag-items li .t small { display: block; opacity: .75; }
    .ag-dl { font-size: 11px; font-weight: 600; border-radius: 999px; padding: 1px 8px; white-space: nowrap; }
    .ag-dl.up { background: #FEE2E2; color: #B91C1C; }
    .ag-dl.down { background: #DCFCE7; color: #15803D; }
    .ag-dl.same { background: #F3F4F6; color: #4B5563; }
    .ag-hist { display: grid; grid-template-columns: 1fr auto auto auto; gap: 4px 12px; font-size: 13px; }
    .ag-hist .h { font-weight: 700; opacity: .7; }
    @media (max-width: 479px) { .ag-sum .b .n { font-size: 22px; } }
</style>

<div class="mb-4">
    <h1 class="text-2xl font-bold text-gray-800">🤖 এজেন্ট রিপোর্ট</h1>
    <p class="text-sm text-gray-500 mt-1">কী বাকি, কী ভুল, কী করতে হবে — পুরো অ্যাডমিন প্যানেল খুঁজে এক জায়গায়।
        প্রতিটা চেক সাইটের নিজের নিয়মে চলে (AI নয়), তাই খরচ নেই আর উত্তর নির্ভুল। পাতা খুললেই নতুন করে হিসাব হয়।</p>
</div>

<div class="ag-sum mb-4">
    <?php foreach ($levels as $lk => $lv): ?>
        <div class="b" style="background: <?= e($lv[1]) ?>">
            <div class="n"><?= (int) $totals[$lk] ?></div>
            <div class="l"><?= e($lv[0]) ?></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="bg-white rounded-2xl shadow p-4 mb-5 text-sm flex flex-wrap gap-3 items-center justify-between">
    <div class="min-w-0">
        <?php if (!$ready): ?>
            <span class="text-amber-700">⚠️ ইতিহাস রাখা বন্ধ — phpMyAdmin-এ <b>database/migrate-agent.sql</b> চালালে "আগের চেয়ে বাড়ল/কমল" দেখা যাবে। চেকগুলো তবু চলছে।</span>
        <?php elseif ($runs): ?>
            শেষ রেকর্ড: <b><?= e(date('d M Y, h:i A', strtotime($runs[0]['created_at']))) ?></b>
            (<?= $runs[0]['trigger_src'] === 'cron' ? 'রোজের অটো চেক' : 'হাতে রাখা' ?>) — নিচের ▲▼ চিহ্ন এর সাথে তুলনা।
        <?php else: ?>
            এখনো কোনো রেকর্ড নেই — নিচের বোতামে চাপলে আজকের অবস্থা রাখা হবে, পরে তুলনা করা যাবে।
        <?php endif; ?>
    </div>
    <?php if ($ready): ?>
        <form method="post" action="agent.php?action=snapshot" class="no-print">
            <?= csrf_field() ?>
            <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-semibold">📌 এখনকার অবস্থা ইতিহাসে রাখুন</button>
        </form>
    <?php endif; ?>
</div>

<?php
// ---------------- 🤖 AI সারসংক্ষেপ (ধাপ ৩) ----------------
$aiLast = agent_latest_ai($db);
$aiOn   = agent_ai_on();
$isSuper = admin_is_super();
// 🔴 শুধু মূল অ্যাডমিন দেখেন — লেখাটা সব চেকের সংখ্যা থেকে বানানো (মডারেটরের অনুমতির বাইরের অংশও)
if ($isSuper):
    [$aiCan, $aiWhy] = agent_ai_possible($db);
?>
    <div class="bg-white rounded-2xl shadow p-4 mb-5" id="ag-ai">
        <div class="flex flex-wrap gap-2 items-center justify-between mb-2">
            <div class="font-bold text-gray-800">🤖 AI সারসংক্ষেপ</div>
            <?php if ($aiLast): ?>
                <div class="text-xs text-gray-500"><?= e(date('d M Y, h:i A', strtotime($aiLast['created_at']))) ?>
                    <?php if ($aiLast['ai_cost'] !== null): ?> · খরচ প্রায় $<?= e(number_format((float) $aiLast['ai_cost'], 4)) ?><?php endif; ?></div>
            <?php endif; ?>
        </div>
        <?php if ($aiLast): ?>
            <div class="text-sm text-gray-800" style="white-space: pre-line; line-height: 1.75; overflow-wrap: anywhere;"><?= e($aiLast['ai_text']) ?></div>
            <a href="<?= e('https://wa.me/?text=' . rawurlencode("🤖 এজেন্ট রিপোর্ট — " . date('d M Y', strtotime($aiLast['created_at'])) . "\n\n" . $aiLast['ai_text'])) ?>"
               target="_blank" rel="noopener" class="no-print inline-block mt-3 px-3 py-1.5 rounded-lg text-sm font-semibold text-white bg-green-600">💬 WhatsApp-এ শেয়ার</a>
            <p class="text-xs text-gray-400 mt-2">AI শুধু উপরের সংখ্যাগুলো দেখে লেখে — কোনো নাম, ফোন বা টাকার অঙ্ক তাকে দেওয়া হয় না। নিচের তালিকাটাই আসল হিসাব।</p>
        <?php else: ?>
            <p class="text-sm text-gray-500">এখনো কোনো AI সারসংক্ষেপ লেখা হয়নি।</p>
        <?php endif; ?>
            <div class="no-print border-t mt-3 pt-3 flex flex-wrap gap-3 items-center">
                <form method="post" action="agent.php?action=ai-switch" class="flex flex-wrap gap-2 items-center"
                      onsubmit="return confirmSubmit(this, <?= e(json_encode($aiOn ? 'রোজের AI সারসংক্ষেপ বন্ধ হবে। চেকগুলো আগের মতোই চলবে।' : 'রোজের অটো চেকের সাথে সবচেয়ে সস্তা AI (Haiku) একটা ছোট সারসংক্ষেপ লিখবে — মাসে আনুমানিক কয়েক সেন্ট, ফেসবুক AI-এর মাসিক সীমার ভেতরে। AI-কে শুধু সংখ্যা দেওয়া হয়।', JSON_UNESCAPED_UNICODE)) ?>, '🤖 AI সারসংক্ষেপ')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="on" value="<?= $aiOn ? '' : '1' ?>">
                    <span class="text-sm">রোজের অটো সারসংক্ষেপ: <b class="<?= $aiOn ? 'text-green-600' : 'text-gray-500' ?>"><?= $aiOn ? 'চালু' : 'বন্ধ' ?></b></span>
                    <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700"><?= $aiOn ? 'বন্ধ করুন' : 'চালু করুন' ?></button>
                </form>
                <?php if ($aiCan): ?>
                    <form method="post" action="agent.php?action=ai-write">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-semibold text-white bg-indigo-600">🤖 এখন লিখুন</button>
                    </form>
                <?php else: ?>
                    <span class="text-xs text-amber-700">⚠️ <?= e($aiWhy) ?></span>
                <?php endif; ?>
            </div>
    </div>
<?php endif; ?>

<?php if (!$problems && !$errList): ?>
    <div class="empty-state bg-white rounded-2xl shadow mb-5">
        <div class="empty-ic"><i data-lucide="party-popper"></i></div>
        <p class="font-semibold text-gray-700">সব ঠিক আছে — কোনো কাজ বাকি নেই, কোনো ভুলও পাওয়া যায়নি। 🎉</p>
    </div>
<?php endif; ?>

<?php foreach ($groups as $gk => $gl): if (empty($problems[$gk])) { continue; } ?>
    <h2 class="text-lg font-bold text-gray-800 mt-5 mb-2"><?= e($gl) ?></h2>
    <div class="space-y-3">
    <?php foreach ($problems[$gk] as $r): $col = $levels[$r['level']][1]; ?>
        <div class="ag-card bg-white shadow" style="box-shadow: inset 4px 0 0 <?= e($col) ?>;" id="ag-<?= e($r['key']) ?>">
            <div class="ag-head">
                <span class="ag-num" style="background: <?= e($col) ?>"><?= (int) $r['count'] ?></span>
                <div class="min-w-0" style="flex: 1 1 220px">
                    <div class="font-bold text-gray-800"><?= e($r['label']) ?></div>
                    <div class="text-xs text-gray-500 mt-0.5"><?= e($r['hint']) ?></div>
                    <div class="mt-1"><?= ag_delta($prev, $r['key'], (int) $r['count']) ?></div>
                </div>
                <a href="<?= e($r['url']) ?>" class="text-sm font-semibold text-indigo-600 whitespace-nowrap">সব দেখুন →</a>
            </div>
            <?php if (($r['bulk'] ?? '') === 'ensure_ledger' && $canDo['ensure']): ?>
                <form method="post" action="income-fix.php?action=ensure-ledger" class="mt-2"
                      onsubmit="return confirmSubmit(this, <?= e(json_encode('খাতা নেই এমন ' . (int) $r['count'] . 'টি কনফার্ম অর্ডারে কোর্সের সেটিংস দেখে কিস্তির খাতা বসবে। জমা ০ থাকবে — বইয়ের আয় এক পয়সাও বদলাবে না। টাকা এলে প্রতিটায় আলাদা করে বসাবেন।', JSON_UNESCAPED_UNICODE)) ?>, '📒 সবার খাতা বসান')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="agent.php">
                    <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-semibold text-white bg-green-600">📒 সবার খাতা বসান (জমা ০)</button>
                </form>
            <?php endif; ?>
            <?php if ($r['items']): ?>
                <ul class="ag-items">
                    <?php foreach ($r['items'] as $it): ?>
                        <li>
                            <div class="t">
                                <a href="<?= e($it['url']) ?>" class="font-semibold text-gray-800 hover:underline"><?= e($it['title']) ?></a>
                                <?php if (($it['sub'] ?? '') !== ''): ?><small class="text-gray-500"><?= e($it['sub']) ?></small><?php endif; ?>
                            </div>
                            <?= ag_action_html($it['act'] ?? null, $canDo, (string) $it['title']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($r['count'] > count($r['items'])): ?>
                    <div class="text-xs text-gray-500 mt-1">… আরও <?= (int) ($r['count'] - count($r['items'])) ?> টি — "সব দেখুন" চাপুন।</div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>
<?php endforeach; ?>

<?php if ($errList): ?>
    <div class="bg-white rounded-2xl shadow p-4 mt-5 text-sm">
        <div class="font-bold text-gray-700 mb-1">⚪ দেখা যায়নি (<?= count($errList) ?>)</div>
        <p class="text-xs text-gray-500 mb-2">এই চেকগুলো চালানো যায়নি — সাধারণত কোনো SQL এখনো চালানো হয়নি বলে। "সিস্টেম চেক" পাতা দেখুন।</p>
        <ul class="list-disc pl-5 text-gray-600"><?php foreach ($errList as $r): ?><li><?= e($r['label']) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if ($okList): ?>
    <details class="bg-white rounded-2xl shadow p-4 mt-5 text-sm">
        <summary class="font-bold text-green-700 cursor-pointer">✅ ঠিক আছে (<?= count($okList) ?>টি চেক)</summary>
        <ul class="list-disc pl-5 text-gray-600 mt-2"><?php foreach ($okList as $r): ?><li><?= e($r['label']) ?></li><?php endforeach; ?></ul>
    </details>
<?php endif; ?>

<?php if ($runs): ?>
    <div class="bg-white rounded-2xl shadow p-4 mt-5">
        <div class="font-bold text-gray-800 mb-2">🕘 আগের রেকর্ড (কয়টা বিষয়ে সমস্যা ছিল)</div>
        <div class="ag-hist">
            <div class="h">সময়</div><div class="h">🔴</div><div class="h">🟠</div><div class="h">🔵</div>
            <?php foreach ($runs as $run):
                // মডারেটর শুধু নিজের দেখা চেকগুলোর হিসাব দেখেন
                $t = agent_level_totals(array_intersect_key($run['counts'], $results), $visibleDefs); ?>
                <div><?= e(date('d M, h:i A', strtotime($run['created_at']))) ?> <span class="text-xs text-gray-400"><?= $run['trigger_src'] === 'cron' ? 'অটো' : 'হাতে' ?></span></div>
                <div><?= (int) $t['high'] ?></div><div><?= (int) $t['mid'] ?></div><div><?= (int) $t['low'] ?></div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
