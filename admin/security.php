<?php
// নিরাপত্তা / ফিঙ্গারপ্রিন্ট — ডিভাইস যোগ, তালিকা ও মুছে ফেলা (WebAuthn credential ম্যানেজমেন্ট)
require_once __DIR__ . '/includes/auth.php';
admin_require_login();

$pageTitle = 'নিরাপত্তা / ২-ধাপ যাচাই';
$db = get_db();

// একটা ডিভাইস মুছে ফেলা (revoke) — শুধু নিজের credential
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify() && ($_POST['action'] ?? '') === 'delete') {
    $db->prepare('DELETE FROM admin_webauthn_credentials WHERE id = :id AND admin_id = :a')
        ->execute(['id' => (int) ($_POST['id'] ?? 0), 'a' => $_SESSION['admin_id']]);
    set_flash('success', 'ডিভাইসটি সরিয়ে ফেলা হয়েছে — এখন থেকে ওখান থেকে ফিঙ্গারপ্রিন্টে লগইন করা যাবে না।');
    redirect('security.php');
}

// 🔐 ২-ধাপ যাচাই (TOTP, অডিট A10) — নিজের অ্যাকাউন্টের জন্য চালু/বন্ধ/রিকভারি কোড
$tfReady = totp_ready($db);
$meSt = $db->prepare('SELECT * FROM admin_users WHERE id = :id');
$meSt->execute(['id' => (int) $_SESSION['admin_id']]);
$me = $meSt->fetch() ?: [];
$tfOn = $tfReady && totp_admin_enabled($me);
$tfAct = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tfReady && in_array($tfAct, ['tf-start', 'tf-enable', 'tf-disable', 'tf-backup', 'tf-cancel'], true)) {
    if (!csrf_verify()) {
        set_flash('error', 'ফর্ম টোকেন মিলছে না, আবার চেষ্টা করুন।');
        redirect('security.php#tf');
    }
    if ($tfAct === 'tf-start' && !$tfOn) {
        // 🔴 চাবি আগে শুধু সেশনে — কোড মিলিয়ে দেখার পরেই DB-তে বসে (ভুল স্ক্যানে লকআউট নয়)
        $_SESSION['tf_setup_secret'] = totp_generate_secret();
        redirect('security.php#tf');
    }
    if ($tfAct === 'tf-cancel') {
        unset($_SESSION['tf_setup_secret']);
        redirect('security.php#tf');
    }
    if ($tfAct === 'tf-enable' && !$tfOn) {
        $sec = (string) ($_SESSION['tf_setup_secret'] ?? '');
        $step = $sec !== '' ? totp_match($sec, (string) ($_POST['code'] ?? '')) : null;
        if ($step === null) {
            set_flash('error', 'কোড মেলেনি। অ্যাপে এই মুহূর্তে যে ৬ অঙ্ক দেখাচ্ছে সেটা দিন (ফোনের সময় ঠিক আছে কিনা দেখে নিন)।');
            redirect('security.php#tf');
        }
        [$plain, $hashes] = totp_backup_generate();
        $db->prepare('UPDATE admin_users SET totp_secret = :s, totp_enabled = 1, totp_last_step = :st, backup_codes = :b WHERE id = :id')
           ->execute(['s' => $sec, 'st' => $step, 'b' => json_encode($hashes), 'id' => (int) $_SESSION['admin_id']]);
        unset($_SESSION['tf_setup_secret']);
        $_SESSION['tf_show_codes'] = $plain;
        set_flash('success', '২-ধাপ যাচাই চালু হয়েছে। নিচের রিকভারি কোডগুলো এখনই লিখে রাখুন — এগুলো আর দেখানো হবে না।');
        redirect('security.php#tf');
    }
    if (($tfAct === 'tf-disable' || $tfAct === 'tf-backup') && $tfOn) {
        // 🔴 বন্ধ করা বা নতুন রিকভারি কোড — দুটোতেই নিজের পাসওয়ার্ড লাগে
        if (!password_verify((string) ($_POST['password'] ?? ''), (string) ($me['password_hash'] ?? ''))) {
            set_flash('error', 'পাসওয়ার্ড মেলেনি।');
            redirect('security.php#tf');
        }
        if ($tfAct === 'tf-disable') {
            $db->prepare('UPDATE admin_users SET totp_enabled = 0, totp_secret = NULL, backup_codes = NULL, totp_last_step = 0 WHERE id = :id')
               ->execute(['id' => (int) $_SESSION['admin_id']]);
            set_flash('success', '২-ধাপ যাচাই বন্ধ করা হয়েছে। এখন শুধু পাসওয়ার্ডেই লগইন হবে। অ্যাপ থেকে এই সাইটের এন্ট্রিটাও মুছে দিতে পারেন।');
        } else {
            [$plain, $hashes] = totp_backup_generate();
            $db->prepare('UPDATE admin_users SET backup_codes = :b WHERE id = :id')
               ->execute(['b' => json_encode($hashes), 'id' => (int) $_SESSION['admin_id']]);
            $_SESSION['tf_show_codes'] = $plain;
            set_flash('success', 'নতুন রিকভারি কোড তৈরি হয়েছে — আগের সব কোড এখন অচল।');
        }
        redirect('security.php#tf');
    }
    redirect('security.php#tf');
}
$tfSetupSecret = (!$tfOn && $tfReady) ? (string) ($_SESSION['tf_setup_secret'] ?? '') : '';
$tfShowCodes = $_SESSION['tf_show_codes'] ?? null;
unset($_SESSION['tf_show_codes']);
$tfBackupLeft = $tfOn ? count(totp_backup_list($me)) : 0;
$tfUri = $tfSetupSecret !== '' ? totp_uri($tfSetupSecret, (string) ($me['username'] ?? 'admin'), (string) (get_setting('site_name') ?: 'EduCenter')) : '';

$rows = $db->prepare('SELECT * FROM admin_webauthn_credentials WHERE admin_id = :a ORDER BY created_at DESC');
$rows->execute(['a' => $_SESSION['admin_id']]);
$devices = $rows->fetchAll();

require __DIR__ . '/includes/layout-top.php';
?>
<div class="max-w-2xl space-y-6">

    <!-- 🔐 ২-ধাপ যাচাই (অডিট A10) -->
    <div class="bg-white rounded-2xl shadow p-6" id="tf">
        <h3 class="font-bold text-gray-800 mb-1">🔐 ২-ধাপ যাচাই (অ্যাপের কোড)
            <?php if ($tfOn): ?><span class="ml-1 text-xs font-bold px-2 py-0.5 rounded-full bg-green-100 text-green-800">চালু</span>
            <?php elseif ($tfReady): ?><span class="ml-1 text-xs font-bold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">বন্ধ</span><?php endif; ?>
        </h3>
        <p class="text-sm text-gray-500 mb-4 leading-relaxed">চালু করলে পাসওয়ার্ডের পরে ফোনের অ্যাপের (Google Authenticator / Authy) ৬ অঙ্কের কোডও লাগবে — তাই পাসওয়ার্ড কেউ জেনে গেলেও ঢুকতে পারবে না। ফিঙ্গারপ্রিন্ট লগইনে কোড লাগে না।</p>

        <?php if (!$tfReady): ?>
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800">
                এটা চালু করতে আগে phpMyAdmin-এ <b class="font-mono">database/migrate-2fa.sql</b> চালাতে হবে (সাইডবার → সেটিংস → সিস্টেম চেক-এ কপি করার বোতাম আছে)।
            </div>

        <?php elseif ($tfShowCodes): ?>
            <div class="bg-amber-50 border-2 border-amber-300 rounded-xl p-4">
                <p class="font-bold text-amber-900 mb-1">🔑 রিকভারি কোড — এখনই লিখে রাখুন</p>
                <p class="text-sm text-amber-800 mb-3">ফোন হারালে বা অ্যাপ মুছে গেলে এর যেকোনো একটা দিয়ে ঢোকা যাবে। প্রতিটা <b>একবারই</b> চলে। এই পাতা ছাড়লে আর দেখানো হবে না।</p>
                <div class="grid grid-cols-2 gap-2 font-mono text-base text-gray-900" id="tf-codes">
                    <?php foreach ($tfShowCodes as $c): ?><div class="bg-white border rounded-lg px-3 py-2 text-center"><?= e($c) ?></div><?php endforeach; ?>
                </div>
                <button type="button" id="tf-copy" class="mt-3 text-sm font-semibold text-indigo-700 underline">📋 কোডগুলো কপি করুন</button>
            </div>

        <?php elseif ($tfOn): ?>
            <p class="text-sm text-gray-700 mb-4">বাকি রিকভারি কোড: <b><?= (int) $tfBackupLeft ?></b> টি<?= $tfBackupLeft <= 2 ? ' — <span class="text-red-600 font-semibold">কমে এসেছে, নতুন বানিয়ে নিন</span>' : '' ?></p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <form method="post" class="border rounded-xl p-4 space-y-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="tf-backup">
                    <p class="text-sm font-semibold text-gray-800">নতুন রিকভারি কোড</p>
                    <input type="password" name="password" required placeholder="আপনার পাসওয়ার্ড" autocomplete="current-password" class="w-full border rounded-lg px-3 py-2" style="font-size:16px;min-width:0">
                    <button type="submit" class="w-full bg-indigo-600 text-white font-semibold rounded-lg px-4 py-2 text-sm">বানান (আগেরগুলো অচল হবে)</button>
                </form>
                <form method="post" class="border border-red-200 rounded-xl p-4 space-y-2" onsubmit="return confirmSubmit(this, '২-ধাপ যাচাই বন্ধ করবেন? এরপর শুধু পাসওয়ার্ড জানলেই কেউ ঢুকতে পারবে।', '২-ধাপ যাচাই বন্ধ')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="tf-disable">
                    <p class="text-sm font-semibold text-red-700">বন্ধ করুন</p>
                    <input type="password" name="password" required placeholder="আপনার পাসওয়ার্ড" autocomplete="current-password" class="w-full border rounded-lg px-3 py-2" style="font-size:16px;min-width:0">
                    <button type="submit" class="w-full bg-red-600 text-white font-semibold rounded-lg px-4 py-2 text-sm">২-ধাপ যাচাই বন্ধ</button>
                </form>
            </div>

        <?php elseif ($tfSetupSecret !== ''): ?>
            <ol class="text-sm text-gray-700 space-y-3 mb-4" style="list-style:none;padding:0">
                <li><b>ধাপ ১:</b> ফোনে <b>Google Authenticator</b> বা <b>Authy</b> অ্যাপ খুলে "+" চেপে নিচের QR কোড স্ক্যান করুন।</li>
            </ol>
            <div class="flex flex-col items-center gap-2 mb-4">
                <div id="tf-qr" class="bg-white border rounded-xl p-2" style="width:208px;height:208px" data-uri="<?= e($tfUri) ?>"></div>
                <a href="<?= e($tfUri) ?>" class="text-sm text-indigo-700 underline">এই ফোনেই অ্যাপ? এখানে চাপুন</a>
            </div>
            <p class="text-sm text-gray-600 mb-1">স্ক্যান না হলে অ্যাপে "Enter a setup key" বেছে এই চাবিটা লিখুন:</p>
            <p class="font-mono text-sm bg-gray-50 border rounded-lg px-3 py-2 mb-4 break-all" style="letter-spacing:.05em"><?= e(totp_secret_display($tfSetupSecret)) ?></p>
            <form method="post" class="space-y-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="tf-enable">
                <label class="block text-sm text-gray-700"><b>ধাপ ২:</b> অ্যাপে যে ৬ অঙ্কের কোড দেখাচ্ছে সেটা দিন</label>
                <div class="flex flex-wrap gap-2">
                    <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="10" placeholder="000000"
                           class="flex-1 border rounded-xl px-4 py-2.5 font-mono text-center" style="font-size:20px;letter-spacing:.25em;min-width:0">
                    <button type="submit" class="bg-green-600 text-white font-bold rounded-xl px-5 py-2.5">চালু করুন</button>
                </div>
            </form>
            <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="action" value="tf-cancel"><button type="submit" class="text-sm text-gray-500 underline">বাতিল</button></form>
            <script src="assets/qrcode.js?v=<?= @filemtime(__DIR__ . '/assets/qrcode.js') ?: 1 ?>"></script>
            <script>
            (function(){
                var box = document.getElementById('tf-qr');
                if (!box || typeof qrcode !== 'function') { if (box) { box.style.display = 'none'; } return; }
                try { var q = qrcode(0, 'M'); q.addData(box.getAttribute('data-uri')); q.make(); box.innerHTML = q.createSvgTag(4, 2); var sv = box.querySelector('svg'); if (sv) { sv.setAttribute('width', '190'); sv.setAttribute('height', '190'); } }
                catch (e) { box.style.display = 'none'; }
            })();
            </script>

        <?php else: ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="tf-start">
                <button type="submit" class="bg-indigo-600 text-white font-bold rounded-xl px-5 py-2.5">২-ধাপ যাচাই চালু করুন</button>
            </form>
        <?php endif; ?>
        <?php if ($tfReady): ?>
        <details class="mt-4 text-xs text-gray-500"><summary class="cursor-pointer">ফোন ও রিকভারি কোড দুটোই হারালে?</summary>
            <p class="mt-2 leading-relaxed">মূল অ্যাডমিন "টিম / মডারেটর" পাতা থেকে মডারেটরের ২-ধাপ বন্ধ করতে পারেন। মূল অ্যাডমিনের নিজের জন্য শেষ উপায়: cPanel → phpMyAdmin → <span class="font-mono">admin_users</span> টেবিলে আপনার সারির <span class="font-mono">totp_enabled</span> ০ করে দিন।</p>
        </details>
        <?php endif; ?>
    </div>

    <!-- পরিচিতি -->
    <div class="bg-indigo-50 border border-indigo-100 rounded-2xl p-5 text-sm text-gray-700 leading-relaxed">
        <p class="font-bold text-indigo-800 mb-1">ফিঙ্গারপ্রিন্ট দিয়ে সহজ লগইন</p>
        পাসওয়ার্ডের পাশাপাশি ফিঙ্গারপ্রিন্ট বা Face/PIN দিয়ে লগইন করতে পারবেন।
        <span class="font-semibold">আপনার ফিঙ্গারপ্রিন্ট কখনো সার্ভারে যায় না</span> — ডিভাইস নিজে যাচাই করে।
        পাসওয়ার্ড সবসময় ব্যাকআপ হিসেবে থাকবে।
    </div>

    <!-- ☁️ সিঙ্ক-পাসকি ব্যাখ্যা — "অন্য ডিভাইসেও খুলে গেল কেন?" এই প্রশ্নের উত্তর -->
    <div class="bg-amber-50 border border-amber-200 rounded-2xl p-5 text-sm text-gray-700 leading-relaxed">
        <p class="font-bold text-amber-800 mb-1">☁️ অন্য ডিভাইসেও খুলে যাচ্ছে? — এটা স্বাভাবিক</p>
        অ্যান্ড্রয়েড/Chrome-এ ফিঙ্গারপ্রিন্ট যোগ করার সময় যদি <span class="font-semibold">গুগল অ্যাকাউন্ট ও PIN</span> চায়,
        তাহলে চাবিটা ফোনের ভেতরে আটকে থাকে না — <span class="font-semibold">আপনার গুগল অ্যাকাউন্টে সেভ হয়ে সব ডিভাইসে সিঙ্ক হয়ে যায়</span>
        (Apple-এ iCloud Keychain একইভাবে কাজ করে)। তাই একই গুগল অ্যাকাউন্টে লগইন করা <span class="font-semibold">যেকোনো ডিভাইসে</span>
        আপনার আঙুল দিলে খুলে যাবে — নতুন করে যোগ করতে হয় না।
        <div class="mt-2 pt-2 border-t border-amber-200">
            <span class="font-semibold">তাহলে নিরাপত্তা কীসে?</span> দুটোই লাগে —
            (১) আপনার গুগল অ্যাকাউন্টে লগইন করা ডিভাইস, <span class="font-semibold">এবং</span>
            (২) সেই ডিভাইসের নিজের ফিঙ্গারপ্রিন্ট/PIN। অন্য কারো ফোনে আপনার আঙুল দিলে কিছুই হবে না।
            <span class="font-semibold text-amber-800">তাই গুগল অ্যাকাউন্টে অবশ্যই 2-Step Verification চালু রাখুন</span> —
            এখন ওটাই আপনার অ্যাডমিন প্যানেলের চাবি পাহারা দিচ্ছে।
        </div>
    </div>

    <!-- এই ডিভাইস যোগ -->
    <div class="bg-white rounded-2xl shadow p-6">
        <h3 class="font-bold text-gray-800 mb-1">এই ডিভাইসে ফিঙ্গারপ্রিন্ট যোগ করুন</h3>
        <p class="text-sm text-gray-500 mb-4">একটা নাম দিন (যেমন "আমার ফোন") যাতে পরে চিনতে পারেন।</p>
        <div class="flex flex-wrap gap-3">
            <input type="text" id="fp-device-name" maxlength="100" placeholder="ডিভাইসের নাম" class="flex-1 border rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-indigo-500 outline-none">
            <button type="button" id="fp-add-btn" class="inline-flex items-center justify-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-5 py-2.5 rounded-xl transition-colors">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><path d="M12 11c0 3-1 5-1 8"/><path d="M2 12a10 10 0 0 1 18-6"/><path d="M17 11a5 5 0 0 0-10 0c0 2-.5 3.5-1 5"/></svg>
                যোগ করুন
            </button>
        </div>
        <p id="fp-add-msg" class="text-sm mt-3" style="display:none;"></p>
        <p id="fp-unsupported" class="text-sm text-amber-600 mt-3" style="display:none;">এই ব্রাউজার/ডিভাইস ফিঙ্গারপ্রিন্ট (WebAuthn) সাপোর্ট করে না। মোবাইলে Chrome/Safari দিয়ে চেষ্টা করুন।</p>
    </div>

    <!-- যুক্ত ডিভাইস তালিকা -->
    <div>
        <h3 class="font-bold text-gray-800 mb-3">যুক্ত ডিভাইস (<?= count($devices) ?>)</h3>
        <?php if (!$devices): ?>
            <div class="bg-white rounded-2xl shadow p-6 text-center text-gray-500 text-sm">এখনো কোনো ডিভাইস যোগ করা হয়নি।</div>
        <?php else: ?>
            <div class="bg-white rounded-2xl shadow overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 border-b">
                            <th class="px-4 py-3 font-semibold">ডিভাইস</th>
                            <th class="px-4 py-3 font-semibold">ধরন</th>
                            <th class="px-4 py-3 font-semibold">যোগ হয়েছে</th>
                            <th class="px-4 py-3 font-semibold">শেষ ব্যবহার</th>
                            <th class="px-4 py-3 font-semibold text-right">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($devices as $dv): ?>
                            <tr class="border-b last:border-0">
                                <td class="px-4 py-3 font-semibold text-gray-800"><?= e($dv['device_name']) ?></td>
                                <td class="px-4 py-3">
                                    <?php $sync = $dv['is_synced'] ?? null; ?>
                                    <?php if ($sync === null): ?>
                                        <span class="text-gray-400 text-xs">অজানা</span>
                                    <?php elseif ((int) $sync === 1): ?>
                                        <span class="inline-block px-2 py-1 rounded-lg text-xs font-semibold bg-amber-100 text-amber-800" title="গুগল/Apple অ্যাকাউন্টে সিঙ্ক — একই অ্যাকাউন্টে লগইন করা অন্য ডিভাইসেও কাজ করবে">☁️ সব ডিভাইসে</span>
                                    <?php else: ?>
                                        <span class="inline-block px-2 py-1 rounded-lg text-xs font-semibold bg-green-100 text-green-800" title="চাবিটা শুধু এই ডিভাইসেই আছে, কোথাও সিঙ্ক হয় না">📱 শুধু এই ডিভাইসে</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-gray-600"><?= e(date('Y-m-d H:i', strtotime($dv['created_at']))) ?></td>
                                <td class="px-4 py-3 text-gray-600"><?= $dv['last_used_at'] ? e(date('Y-m-d H:i', strtotime($dv['last_used_at']))) : '—' ?></td>
                                <td class="px-4 py-3 text-right">
                                    <form method="post" class="inline" onsubmit="return confirmSubmit(this, 'এই ডিভাইসটি সরিয়ে ফেলবেন? এরপর ওখান থেকে ফিঙ্গারপ্রিন্টে লগইন করা যাবে না।', 'ডিভাইস সরান')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $dv['id'] ?>">
                                        <button type="submit" class="text-red-600 hover:text-red-800 font-semibold">সরান</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function(){
    var b = document.getElementById('tf-copy'), box = document.getElementById('tf-codes');
    if (!b || !box) { return; }
    b.addEventListener('click', function(){
        var t = Array.prototype.map.call(box.children, function(d){ return d.textContent.trim(); }).join('\n');
        var done = function(){ b.textContent = '✓ কপি হয়েছে'; };
        if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t).then(done, function(){}); }
        else { var ta = document.createElement('textarea'); ta.value = t; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); done(); } catch (e) {} ta.remove(); }
    });
})();
</script>
<script>
(function(){
    const CSRF = '<?= e(csrf_token()) ?>';
    const addBtn = document.getElementById('fp-add-btn');
    if (!window.PublicKeyCredential) {
        document.getElementById('fp-unsupported').style.display = '';
        if (addBtn) { addBtn.disabled = true; }
        return;
    }
    function b64urlToBuf(s){ s=s.replace(/-/g,'+').replace(/_/g,'/'); const p=s.length%4; if(p)s+='='.repeat(4-p); const b=atob(s); const a=new Uint8Array(b.length); for(let i=0;i<b.length;i++)a[i]=b.charCodeAt(i); return a.buffer; }
    function bufToB64url(buf){ const a=new Uint8Array(buf); let s=''; for(let i=0;i<a.length;i++)s+=String.fromCharCode(a[i]); return btoa(s).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,''); }
    function msg(m, ok){ const el=document.getElementById('fp-add-msg'); el.textContent=m||''; el.style.display=m?'':'none'; el.className='text-sm mt-3 '+(ok?'text-green-600':'text-red-600'); }
    async function postJSON(url, data){ const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)}); return r.json(); }

    addBtn.addEventListener('click', async function(){
        msg(''); addBtn.disabled=true;
        try {
            const opt = await postJSON('webauthn-register-options.php', {csrf_token:CSRF});
            if (opt.error) { msg(opt.error); return; }
            const pub = {
                challenge: b64urlToBuf(opt.challenge),
                rp: opt.rp,
                user: { id: b64urlToBuf(opt.user.id), name: opt.user.name, displayName: opt.user.displayName },
                pubKeyCredParams: opt.pubKeyCredParams,
                authenticatorSelection: opt.authenticatorSelection,
                attestation: opt.attestation,
                timeout: opt.timeout,
                excludeCredentials: (opt.excludeCredentials||[]).map(c=>({type:'public-key', id:b64urlToBuf(c.id)}))
            };
            const cred = await navigator.credentials.create({publicKey: pub});
            const res = await postJSON('webauthn-register.php', {
                csrf_token: CSRF,
                device_name: document.getElementById('fp-device-name').value,
                attestationObject: bufToB64url(cred.response.attestationObject),
                clientDataJSON: bufToB64url(cred.response.clientDataJSON)
            });
            if (res.ok) { msg('✓ যোগ হয়েছে!', true); setTimeout(()=>location.reload(), 700); }
            else { msg(res.error || 'যোগ করা ব্যর্থ হয়েছে'); }
        } catch(e) {
            msg('বাতিল বা ব্যর্থ হয়েছে। আবার চেষ্টা করুন।');
        } finally { addBtn.disabled=false; }
    });
})();
</script>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
