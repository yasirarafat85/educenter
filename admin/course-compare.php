<?php
// ─────────────────────────────────────────────────────────────────────────────
// 🔀 কোর্স মিলিয়ে দেখা (২০২৬-১২-১১, ইউজারের চাওয়া) — ২-৩টা কোর্স-ব্যাচ বেছে নিলে
//    কোন অভিভাবক/শিক্ষার্থী একাধিক বাছা কোর্সে আছেন, এক ছকে।
//
// 🔴🔴 পাতাটা কিছুই লেখে না — শুধু GET, কোনো POST/DB-লেখা নেই (permissions: parcel/orders view)।
// 🔴 মেলানো হয় মোবাইলের শেষ ১০ অঙ্কে (`phone_last10()`) — মায়ের নম্বর (`phone`), আর
//    কারও না মিললে বাবার মোবাইল (`father_mobile`) দিয়েও; নম্বর না থাকলে নাম (ছোট হাতের)।
// 🔴 বাতিল অর্ডার বাদ, বাকি সব স্ট্যাটাস দেখায় (পেন্ডিং হলে চিহ্নসহ)।
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/nav.php';
admin_require_login();

$db        = get_db();
$pageTitle = 'কোর্স মিলিয়ে দেখা';
const CC_MAX = 3;

// ── ব্যাচের তালিকা (যেগুলোয় অন্তত একটা রেজিস্ট্রেশন আছে) ──
$batches = [];
try {
    $batches = $db->query("SELECT cb.id, c.title, cb.batch_name, cb.is_active,
                                  (SELECT COUNT(*) FROM registrations r WHERE r.type = 'course' AND r.item_id = cb.id AND r.status <> 'cancelled') AS n
                           FROM course_batches cb JOIN courses c ON c.id = cb.course_id
                           ORDER BY c.sort_order, c.title, cb.sort_order, cb.id")->fetchAll();
} catch (\Throwable $e) { $batches = []; }
$batches = array_values(array_filter($batches, fn($b) => (int) $b['n'] > 0));
$byId = [];
foreach ($batches as $b) { $byId[(int) $b['id']] = $b; }

// ── বাছাই ──
$sel = [];
foreach ((array) ($_GET['b'] ?? []) as $v) {
    $v = (int) $v;
    if ($v > 0 && isset($byId[$v]) && !in_array($v, $sel, true)) { $sel[] = $v; }
    if (count($sel) >= CC_MAX) { break; }
}
$show = (string) ($_GET['show'] ?? 'common');
if (!in_array($show, ['common', 'every', 'all'], true)) { $show = 'common'; }

function cc_label(array $b): string
{
    return (string) $b['title'] . ' — ' . (string) $b['batch_name'];
}

// ── মানুষ জোড়া ──
$people = [];   // key => ['phones'=>[], 'fb'=>[], 'in'=>[batchId => [rows]]]
if (count($sel) >= 2) {
    try {
        $in = implode(',', array_map('intval', $sel));   // int-কাস্ট করা, কোড-নিয়ন্ত্রিত
        $rows = $db->query("SELECT id, item_id, customer_name, phone, father_mobile, facebook_id, receiver_name, receiver_phone, status
                            FROM registrations
                            WHERE type = 'course' AND status <> 'cancelled' AND item_id IN ($in)
                            ORDER BY customer_name, id")->fetchAll();
    } catch (\Throwable $e) { $rows = []; }

    // ধাপ ১: মায়ের নম্বরের চাবি
    $alias = [];   // phone10 => key
    $pc = [];      // phone10 => কয়টা সারিতে
    foreach ($rows as $r) {
        $p = phone_last10((string) $r['phone']);
        if ($p !== '' && !isset($alias[$p])) { $alias[$p] = 'p' . $p; }
        if ($p !== '') { $pc[$p] = ($pc[$p] ?? 0) + 1; }
    }
    foreach ($rows as $r) {
        $p  = phone_last10((string) $r['phone']);
        $fm = phone_last10((string) ($r['father_mobile'] ?? ''));
        if ($p !== '' && !(($pc[$p] ?? 0) === 1 && $fm !== '' && $fm !== $p && isset($alias[$fm]))) {
            $key = $alias[$p];
        } elseif ($fm !== '' && isset($alias[$fm])) {   // নিজের নম্বর আর কারও নেই, বাবার নম্বর অন্যের মায়ের নম্বর
            $key = $alias[$fm];
        } else {
            $key = 'n' . mb_strtolower(trim((string) $r['customer_name']));
        }
        if (!isset($people[$key])) { $people[$key] = ['phones' => [], 'fb' => [], 'rcv' => [], 'in' => []]; }
        if ($p !== '') { $people[$key]['phones'][$p] = (string) $r['phone']; }
        $fb = trim((string) ($r['facebook_id'] ?? ''));
        if ($fb !== '') { $people[$key]['fb'][mb_strtolower($fb)] = $fb; }
        $rn = trim((string) ($r['receiver_name'] ?? '')); $rp = trim((string) ($r['receiver_phone'] ?? ''));
        if ($rn !== '' || $rp !== '') { $people[$key]['rcv'][mb_strtolower($rn) . '|' . phone_last10($rp)] = [$rn, $rp]; }
        $people[$key]['in'][(int) $r['item_id']][] = $r;
    }
}

// গণনা
$cntIn = array_fill_keys($sel, 0);
$cntCommon = 0; $cntEvery = 0;
foreach ($people as $pp) {
    foreach (array_keys($pp['in']) as $bid) { $cntIn[$bid] = ($cntIn[$bid] ?? 0) + 1; }
    $k = count($pp['in']);
    if ($k >= 2) { $cntCommon++; }
    if ($k === count($sel)) { $cntEvery++; }
}
$list = array_filter($people, function ($pp) use ($show, $sel) {
    $k = count($pp['in']);
    if ($show === 'every')  { return $k === count($sel); }
    if ($show === 'common') { return $k >= 2; }
    return true;
});
uasort($list, function ($a, $b) {
    $d = count($b['in']) <=> count($a['in']);
    if ($d) { return $d; }
    $na = (string) (reset($a['in'])[0]['customer_name'] ?? '');
    $nb = (string) (reset($b['in'])[0]['customer_name'] ?? '');
    return strcmp($na, $nb);
});

$qs = function (array $over) use ($sel, $show) {
    $q = ['b' => $sel, 'show' => $show];
    foreach ($over as $k => $v) { $q[$k] = $v; }
    return 'course-compare.php?' . http_build_query($q);
};

require __DIR__ . '/includes/layout-top.php';
?>
<style>
.ccp-who{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:6px 14px;width:100%;min-width:0}
.ccp-rcv{margin-left:auto;text-align:right;min-width:0;max-width:100%}
.ccp-rcv-one{font-size:12px;line-height:1.5;color:#4b5563;overflow-wrap:anywhere}
.ccp-rcv-one+.ccp-rcv-one{margin-top:4px;padding-top:4px;border-top:1px dashed #e5e7eb}
.ccp-rcv-one span{display:block}.ccp-rcv-one b{color:#111827;font-weight:600}.ccp-rcv-one a{color:inherit}
.ccp-cv{user-select:all;-webkit-user-select:all}
.ccp-cp{display:inline-block;margin-left:6px;padding:2px 8px;border:1px solid #c7d2fe;border-radius:8px;background:#eef2ff;color:#4338ca;font-size:12px;line-height:1.5;cursor:pointer;text-decoration:none;vertical-align:middle}
.ccp-cp.ok{background:#dcfce7;border-color:#86efac;color:#166534}
.ccp-card{background:#fff;border-radius:14px;padding:12px 14px;box-shadow:0 1px 3px rgba(0,0,0,.08);min-width:0}
.ccp-card b{display:block;font-size:22px;line-height:1.3}
.ccp-card span{font-size:12.5px;color:rgb(var(--c-text-muted,100 116 139));display:block;word-break:break-word}
.ccp-cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
@media (min-width:1024px){.ccp-cards{grid-template-columns:repeat(4,minmax(0,1fr))}}
.ccp-sel{display:grid;grid-template-columns:1fr;gap:10px}
.ccp-slot{min-width:0;border:1px solid rgb(var(--c-border,226 232 240));border-radius:12px;padding:10px 12px}
.ccp-sel select{width:100%;min-width:0;font-size:16px;padding:9px 10px;border:1px solid rgb(var(--c-border,226 232 240));border-radius:10px;background:#fff}
.ccp-pill{display:inline-block;padding:6px 12px;border-radius:999px;font-size:13px;font-weight:600;background:rgb(var(--c-surface-2,241 245 249));color:rgb(var(--c-text,30 41 59))}
.ccp-pill.on{background:rgb(var(--c-primary,79 70 229));color:#fff}
.ccp-yes{display:block;color:#15803d;font-weight:600;word-break:break-word}
.ccp-no{color:#cbd5e1}
.ccp-pend{display:inline-block;font-size:11px;padding:1px 6px;border-radius:999px;background:#fef3c7;color:#92400e;margin-left:4px}
@media print{.ccp-card{box-shadow:none;border:1px solid #999}}
</style>

<div class="max-w-6xl">
    <div class="mb-4">
        <h1 class="text-2xl font-bold text-gray-800">🔀 কোর্স মিলিয়ে দেখা</h1>
        <p class="text-sm text-gray-500">২টা বা ৩টা কোর্স-ব্যাচ বেছে নিন — কোন শিক্ষার্থী (একই মোবাইল) একাধিক কোর্সে আছেন, এক ছকে দেখাবে। এখান থেকে কিছুই বদলায় না।</p>
    </div>

    <form method="get" class="bg-white rounded-2xl shadow p-4 mb-5 no-print" id="ccpForm">
        <div class="ccp-sel">
            <?php for ($i = 0; $i < CC_MAX; $i++): $cur = $sel[$i] ?? 0; ?>
            <div class="ccp-slot">
                <div class="text-xs font-semibold text-gray-600 mb-1">কোর্স-ব্যাচ <?= $i + 1 ?><?= $i === 2 ? ' (ঐচ্ছিক)' : '' ?></div>
                <select name="b[]" data-picker>
                    <option value="">— বেছে নিন —</option>
                    <?php $lastT = null; foreach ($batches as $b):
                        if ($lastT !== $b['title']) { if ($lastT !== null) { echo '</optgroup>'; } echo '<optgroup label="' . e($b['title']) . '">'; $lastT = $b['title']; } ?>
                        <option value="<?= (int) $b['id'] ?>" <?= $cur === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['batch_name']) ?> (<?= (int) $b['n'] ?> জন<?= (int) $b['is_active'] ? '' : ' · বন্ধ' ?>)</option>
                    <?php endforeach; if ($lastT !== null) { echo '</optgroup>'; } ?>
                </select>
            </div>
            <?php endfor; ?>
        </div>
        <input type="hidden" name="show" value="<?= e($show) ?>">
        <div class="mt-3 flex flex-wrap gap-2 items-center">
            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">🔀 মিলিয়ে দেখুন</button>
            <?php if ($sel): ?><a href="course-compare.php" class="text-sm text-gray-500 hover:underline">সব মুছুন</a><?php endif; ?>
        </div>
    </form>

    <?php if (count($sel) < 2): ?>
        <div class="bg-white rounded-2xl shadow p-6 text-center text-gray-500">কমপক্ষে ২টা কোর্স-ব্যাচ বেছে নিয়ে "মিলিয়ে দেখুন" চাপুন।</div>
    <?php else: ?>
        <div class="ccp-cards mb-4">
            <?php foreach ($sel as $bid): ?>
                <div class="ccp-card"><b><?= (int) ($cntIn[$bid] ?? 0) ?></b><span><?= e(cc_label($byId[$bid])) ?></span></div>
            <?php endforeach; ?>
            <div class="ccp-card"><b class="text-indigo-700"><?= $cntCommon ?></b><span>👪 একাধিক কোর্সে<?= count($sel) === 3 ? ' · তিনটাতেই ' . $cntEvery : '' ?></span></div>
        </div>

        <div class="flex flex-wrap gap-2 mb-3 no-print">
            <a class="ccp-pill <?= $show === 'common' ? 'on' : '' ?>" href="<?= e($qs(['show' => 'common'])) ?>">একাধিক কোর্সে (<?= $cntCommon ?>)</a>
            <?php if (count($sel) === 3): ?><a class="ccp-pill <?= $show === 'every' ? 'on' : '' ?>" href="<?= e($qs(['show' => 'every'])) ?>">তিনটাতেই (<?= $cntEvery ?>)</a><?php endif; ?>
            <a class="ccp-pill <?= $show === 'all' ? 'on' : '' ?>" href="<?= e($qs(['show' => 'all'])) ?>">সবাই (<?= count($people) ?>)</a>
            <button type="button" onclick="window.print()" class="ccp-pill">🖨️ প্রিন্ট</button>
        </div>

        <?php if (!$list): ?>
            <div class="bg-white rounded-2xl shadow p-6 text-center text-gray-500">এই বাছাইয়ে কেউ নেই।</div>
        <?php else: ?>
        <div class="bg-white rounded-2xl shadow overflow-x-auto"><table class="w-full text-sm mcard">
            <thead class="bg-gray-50 text-gray-600 text-xs">
                <tr>
                    <th class="py-2.5 px-4 text-left">অভিভাবক (মোবাইল · ফেসবুক আইডি)</th>
                    <?php foreach ($sel as $bid): ?><th class="py-2.5 px-4 text-left"><?= e(cc_label($byId[$bid])) ?></th><?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($list as $pp):
                $first = reset($pp['in'])[0]; ?>
                <tr class="border-t">
                    <td class="py-2.5 px-4"><div class="ccp-who"><div class="min-w-0">
                        <a href="student.php?reg=<?= (int) $first['id'] ?>" target="_blank" rel="noopener" class="font-semibold text-indigo-700 hover:underline break-words"><?= e($pp['fb'] ? implode(' / ', $pp['fb']) : (string) $first['customer_name']) ?></a>
                        <span class="block text-xs text-gray-500 break-all"><?= e($pp['phones'] ? implode(', ', $pp['phones']) : 'নম্বর নেই — নাম দিয়ে মেলানো') ?></span>
                        <span class="block text-xs text-indigo-600"><?= count($pp['in']) ?>টা কোর্সে</span>
                    </div>
                    <?php if ($pp['rcv']): ?><div class="ccp-rcv">
                        <?php foreach ($pp['rcv'] as [$rn, $rp]): ?><div class="ccp-rcv-one">
                            <span>রিসিভার নাম: <?php if ($rn !== ''): ?><b class="ccp-cv"><?= e($rn) ?></b><button type="button" class="ccp-cp no-print" data-cp="<?= e($rn) ?>">📋 কপি</button><?php else: ?><b>—</b><?php endif; ?></span>
                            <span>রিসিভার নাম্বার: <?php if ($rp !== ''): ?><b class="ccp-cv"><?= e($rp) ?></b><button type="button" class="ccp-cp no-print" data-cp="<?= e($rp) ?>">📋 কপি</button><a class="ccp-cp no-print" href="tel:<?= e($rp) ?>">📞</a><?php else: ?><b>—</b><?php endif; ?></span>
                        </div><?php endforeach; ?>
                    </div><?php endif; ?>
                    </div></td>
                    <?php foreach ($sel as $bid): $rs = $pp['in'][$bid] ?? []; ?>
                    <td class="py-2.5 px-4"><div class="min-w-0">
                        <?php if (!$rs): ?><span class="ccp-no">—</span>
                        <?php else: foreach ($rs as $r): ?>
                            <a class="ccp-yes hover:underline" href="registrations.php?action=view&id=<?= (int) $r['id'] ?>" target="_blank" rel="noopener">✓ <?= e((string) $r['customer_name']) ?><?php if ($r['status'] === 'pending'): ?><span class="ccp-pend">পেন্ডিং</span><?php endif; ?></a>
                        <?php endforeach; endif; ?>
                    </div></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="text-xs text-gray-400 mt-2">মেলানো হয় মোবাইলের শেষ ১০ অঙ্কে (মায়ের নম্বর, না মিললে বাবার নম্বর); বাতিল অর্ডার বাদ। ✓-এর পাশে শিশুর নাম — অভিভাবকের নামে চাপলে পুরো প্রোফাইল।</p>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script>
document.addEventListener('click', function (ev) {
    var b = ev.target.closest('button[data-cp]'); if (!b) return;
    var t = b.getAttribute('data-cp'), old = b.textContent;
    function done(ok) { b.textContent = ok ? '✓ কপি হয়েছে' : 'কপি হয়নি'; b.classList.toggle('ok', ok); setTimeout(function () { b.textContent = old; b.classList.remove('ok'); }, 1500); }
    function fallback() { var a = document.createElement('textarea'); a.value = t; a.setAttribute('readonly', ''); a.style.position = 'fixed'; a.style.opacity = '0'; document.body.appendChild(a); a.select(); var ok = false; try { ok = document.execCommand('copy'); } catch (e) {} document.body.removeChild(a); done(ok); }
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(function () { done(true); }, fallback); } else { fallback(); }
});
</script>
<?php require __DIR__ . '/includes/layout-bottom.php';
