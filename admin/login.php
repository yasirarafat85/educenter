<?php
require_once __DIR__ . '/includes/auth.php';

if (admin_logged_in()) {
    redirect('index.php');
}

$error = '';
// নিষ্ক্রিয়তা টাইমআউটে লগআউট হলে (auth.php → login.php?expired=1) নীল নোটিশ দেখানো হয়
$notice = isset($_GET['expired']) ? 'অনেকক্ষণ নিষ্ক্রিয় থাকায় নিরাপত্তার জন্য লগআউট হয়েছে। আবার লগইন করুন।' : '';
$ip = admin_client_ip();

// 🔐 ২-ধাপ যাচাই (অডিট A10): পাসওয়ার্ড ঠিক হলে কোডের ধাপ
if (isset($_GET['cancel2fa'])) {
    unset($_SESSION['admin_2fa_pending']);
    redirect('login.php');
}
$pending2fa = admin_2fa_pending();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['step'] ?? '') === '2fa') {
    $useBackup = !empty($_POST['use_backup']);
    $code = (string) ($useBackup ? ($_POST['backup_code'] ?? '') : ($_POST['totp_code'] ?? ''));
    $uName = (string) ($pending2fa['u'] ?? '');
    if (!csrf_verify()) {
        $error = 'ফর্ম টোকেন মিলছে না, আবার চেষ্টা করুন।';
    } elseif ($pending2fa === null) {
        $error = 'সময় পেরিয়ে গেছে — আবার ইউজারনেম ও পাসওয়ার্ড দিন।';
    } elseif (admin_is_rate_limited($ip) || admin_username_rate_limited($uName)) {
        unset($_SESSION['admin_2fa_pending']);
        $pending2fa = null;
        $error = 'অনেকবার ভুল লগইন চেষ্টা হয়েছে। নিরাপত্তার জন্য ' . ADMIN_LOGIN_WINDOW_MINUTES . ' মিনিট পর আবার চেষ্টা করুন।';
    } else {
        $res = admin_complete_2fa($code, $useBackup);
        if ($res === 'totp' || $res === 'backup') {
            admin_record_login_attempt($ip, $uName, true, $res === 'backup' ? 'pw+backup' : 'pw+totp', (int) ($_SESSION['admin_id'] ?? 0));
            if ($res === 'backup') {
                set_flash('success', 'একটা রিকভারি কোড দিয়ে ঢুকেছেন — ঐ কোডটা আর চলবে না। কোড ফুরিয়ে আসলে "নিরাপত্তা" পাতা থেকে নতুন বানিয়ে নিন।');
            }
            redirect('index.php');
        }
        admin_record_login_attempt($ip, $uName, false, $useBackup ? 'pw+backup' : 'pw+totp', null);
        $pending2fa = admin_2fa_pending();
        $error = $res === 'expired' ? 'সময় পেরিয়ে গেছে — আবার ইউজারনেম ও পাসওয়ার্ড দিন।'
               : ($res === 'locked' ? 'অনেকবার ভুল কোড — আবার ইউজারনেম ও পাসওয়ার্ড দিয়ে শুরু করুন।'
               : ($useBackup ? 'রিকভারি কোড মেলেনি বা আগেই ব্যবহার হয়েছে।' : 'কোড মেলেনি। অ্যাপে এখন যে ৬ অঙ্ক দেখাচ্ছে সেটা দিন।'));
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'ফর্ম টোকেন মিলছে না, আবার চেষ্টা করুন।';
    } elseif (admin_is_rate_limited($ip)) {
        $error = 'অনেকবার ভুল লগইন চেষ্টা হয়েছে। নিরাপত্তার জন্য ' . ADMIN_LOGIN_WINDOW_MINUTES . ' মিনিট পর আবার চেষ্টা করুন।';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'ইউজারনেম ও পাসওয়ার্ড দিন।';
        } elseif (admin_username_rate_limited($username)) {
            // 🔴 বার্তা IP-সীমার বার্তার হুবহু এক — ইউজারনেমটা আসল কিনা যেন বোঝা না যায়
            $error = 'অনেকবার ভুল লগইন চেষ্টা হয়েছে। নিরাপত্তার জন্য ' . ADMIN_LOGIN_WINDOW_MINUTES . ' মিনিট পর আবার চেষ্টা করুন।';
        } else {
            $ok = admin_attempt_login($username, $password);
            if ($ok === '2fa') {
                // 🔐 পাসওয়ার্ড ঠিক — এখনো লগইন নয়, তাই লগে সফল হিসেবে লেখা হয় না (কোডের পরে লেখা হবে)
                redirect('login.php');
            }
            // সফল হলে সেশনে admin_id বসে গেছে — লগে ঐ id-টাও রাখি (কে ঢুকল স্পষ্ট হয়)
            admin_record_login_attempt($ip, $username, $ok === true, 'password', $ok === true ? (int) ($_SESSION['admin_id'] ?? 0) : null);

            if ($ok === true) {
                redirect('index.php');
            }
            $error = 'ভুল ইউজারনেম অথবা পাসওয়ার্ড।';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login - EduCenter</title>
<?php /* 🔤 অডিট A4: ফন্ট নিজের সার্ভার থেকে (পাবলিক সাইটের assets/fonts/ শেয়ার করে) — গুগলে নির্ভরতা নেই */ $admFontDir = dirname(__DIR__) . '/assets/fonts/'; ?>
<link href="../assets/fonts/noto.css?v=<?= @filemtime($admFontDir . 'noto.css') ?: 1 ?>" rel="stylesheet">
<link href="../assets/fonts/admin-latin.css?v=<?= @filemtime($admFontDir . 'admin-latin.css') ?: 1 ?>" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/tailwind.css?v=<?= @filemtime(__DIR__ . '/../assets/css/tailwind.css') ?: '1' ?>">
<style>
    body { font-family: 'Inter', 'Noto Sans Bengali', system-ui, sans-serif; line-height: 1.75; background: linear-gradient(135deg, #4F46E5, #7C6BF5, #6366F1); }
    h1 { font-family: 'Plus Jakarta Sans', 'Noto Sans Bengali', sans-serif; }
    #fp-login-btn:hover { background: #EEF2FF; } /* indigo-50 — hover ক্লাস কম্পাইলড CSS-এ নেই বলে ইনলাইন */
</style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">
<div class="bg-white rounded-2xl shadow-2xl p-8 w-full max-w-sm">
    <div class="text-center mb-6">
        <span class="inline-flex w-14 h-14 rounded-2xl items-center justify-center text-white mb-3" style="background: linear-gradient(135deg, #4F46E5, #7C6BF5);">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-7 h-7"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
        </span>
        <h1 class="text-2xl font-black text-gray-800">EduCenter</h1>
        <p class="text-gray-500 text-sm mt-1">Admin Panel এ লগইন করুন</p>
    </div>
    <?php if ($notice): ?>
        <div class="bg-blue-100 text-blue-800 text-sm p-3 rounded-xl mb-4"><?= e($notice) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="bg-red-100 text-red-800 text-sm p-3 rounded-xl mb-4"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($pending2fa): ?>
    <!-- 🔐 ২-ধাপ যাচাই (অডিট A10) — পাসওয়ার্ড মিলেছে, এখন অ্যাপের কোড -->
    <div class="text-sm text-gray-600 mb-4 leading-relaxed">
        <span class="font-semibold text-gray-800">ধাপ ২:</span> ফোনের অথেন্টিকেটর অ্যাপে (Google Authenticator / Authy) এই সাইটের নামে যে <b>৬ অঙ্কের কোড</b> দেখাচ্ছে সেটা দিন।
    </div>
    <form method="post" class="space-y-4" id="tf-form" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="step" value="2fa">
        <input type="hidden" name="use_backup" id="tf-use-backup" value="">
        <div id="tf-app">
            <label for="tf-code" class="block text-sm font-semibold text-gray-700 mb-1">৬ অঙ্কের কোড</label>
            <input type="text" name="totp_code" id="tf-code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" autofocus
                   class="w-full border rounded-xl px-4 py-3 text-center font-mono focus:ring-2 focus:ring-indigo-500 outline-none" style="font-size:22px;letter-spacing:.3em" placeholder="000000">
        </div>
        <div id="tf-bk" style="display:none">
            <label for="tf-bcode" class="block text-sm font-semibold text-gray-700 mb-1">রিকভারি কোড (যেমন ab12-cd34)</label>
            <input type="text" name="backup_code" id="tf-bcode" maxlength="20" autocapitalize="off" spellcheck="false"
                   class="w-full border rounded-xl px-4 py-2.5 font-mono focus:ring-2 focus:ring-indigo-500 outline-none" style="font-size:16px">
        </div>
        <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 rounded-xl transition-colors">যাচাই করে ঢুকুন</button>
    </form>
    <div class="mt-4 text-center text-sm space-y-2">
        <button type="button" id="tf-toggle" class="text-indigo-700 font-semibold underline">ফোন হাতে নেই? রিকভারি কোড দিন</button>
        <div><a href="login.php?cancel2fa=1" class="text-gray-500 underline">বাতিল — আবার শুরু করুন</a></div>
    </div>
    <script>
    (function(){
        var t = document.getElementById('tf-toggle'), app = document.getElementById('tf-app'), bk = document.getElementById('tf-bk'), use = document.getElementById('tf-use-backup');
        if (!t) { return; }
        t.addEventListener('click', function(){
            var on = bk.style.display === 'none';
            bk.style.display = on ? '' : 'none'; app.style.display = on ? 'none' : '';
            use.value = on ? '1' : '';
            t.textContent = on ? 'অ্যাপের ৬ অঙ্কের কোড দিন' : 'ফোন হাতে নেই? রিকভারি কোড দিন';
            (on ? document.getElementById('tf-bcode') : document.getElementById('tf-code')).focus();
        });
    })();
    </script>
    <?php else: ?>
    <form method="post" class="space-y-4">
        <?= csrf_field() ?>
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">ইউজারনেম</label>
            <input type="text" name="username" required class="w-full border rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-indigo-500 outline-none" value="<?= e($_POST['username'] ?? '') ?>">
        </div>
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">পাসওয়ার্ড</label>
            <div style="position:relative">
                <input type="password" name="password" id="login-pw" required class="w-full border rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-indigo-500 outline-none" style="padding-right:2.8rem">
                <button type="button" id="login-pw-eye" tabindex="-1" aria-label="পাসওয়ার্ড দেখান" style="position:absolute;top:0;bottom:0;right:0;padding:0 .8rem;color:#9ca3af">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
            </div>
        </div>
        <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 rounded-xl transition-colors">লগইন</button>
    </form>

    <!-- ফিঙ্গারপ্রিন্ট লগইন (ব্রাউজার সাপোর্ট করলে JS দেখায়) -->
    <div id="fp-wrap" class="mt-5" style="display:none;">
        <div class="flex items-center gap-3 mb-4">
            <span class="flex-1 h-px bg-gray-200"></span>
            <span class="text-xs text-gray-400">অথবা</span>
            <span class="flex-1 h-px bg-gray-200"></span>
        </div>
        <button type="button" id="fp-login-btn" class="w-full flex items-center justify-center gap-2 border-2 border-indigo-200 text-indigo-700 font-bold py-2.5 rounded-xl transition-colors">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><path d="M12 11c0 3-1 5-1 8"/><path d="M2 12a10 10 0 0 1 18-6"/><path d="M2 16.5A5 5 0 0 1 7 12a5 5 0 0 1 5 5c0 1.5 0 3-.5 4.5"/><path d="M17 11a5 5 0 0 0-10 0c0 2-.5 3.5-1 5"/><path d="M22 13c0 3-1 6-1 6"/></svg>
            ফিঙ্গারপ্রিন্ট দিয়ে লগইন
        </button>
        <p id="fp-msg" class="text-sm text-red-600 mt-3 text-center" style="display:none;"></p>
    </div>
    <?php endif; ?>
</div>
<script>
(function(){
    var eye = document.getElementById('login-pw-eye'), pw = document.getElementById('login-pw');
    if (eye && pw) { eye.addEventListener('click', function(){ pw.type = (pw.type === 'password') ? 'text' : 'password'; }); }
})();
(function(){
    const CSRF = '<?= e(csrf_token()) ?>';
    const fpBtn = document.getElementById('fp-login-btn');
    if (!window.PublicKeyCredential || !fpBtn) { return; }
    document.getElementById('fp-wrap').style.display = '';

    function b64urlToBuf(s){ s=s.replace(/-/g,'+').replace(/_/g,'/'); const p=s.length%4; if(p)s+='='.repeat(4-p); const b=atob(s); const a=new Uint8Array(b.length); for(let i=0;i<b.length;i++)a[i]=b.charCodeAt(i); return a.buffer; }
    function bufToB64url(buf){ const a=new Uint8Array(buf); let s=''; for(let i=0;i<a.length;i++)s+=String.fromCharCode(a[i]); return btoa(s).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,''); }
    function setMsg(m){ const el=document.getElementById('fp-msg'); el.textContent=m||''; el.style.display=m?'':'none'; }
    async function postJSON(url, data){ const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)}); return r.json(); }

    fpBtn.addEventListener('click', async function(){
        setMsg(''); fpBtn.disabled=true;
        try {
            const opt = await postJSON('webauthn-login-options.php', {csrf_token:CSRF});
            if (opt.error) { setMsg(opt.error); return; }
            if (!opt.hasCredentials) { setMsg('এই সাইটে এখনো কোনো ফিঙ্গারপ্রিন্ট যোগ করা নেই। প্রথমে পাসওয়ার্ড দিয়ে লগইন করে নিরাপত্তা পেজ থেকে যোগ করুন।'); return; }
            const pub = {
                challenge: b64urlToBuf(opt.challenge),
                rpId: opt.rpId,
                userVerification: opt.userVerification,
                timeout: opt.timeout,
                allowCredentials: (opt.allowCredentials||[]).map(c=>({type:'public-key', id:b64urlToBuf(c.id)}))
            };
            const cred = await navigator.credentials.get({publicKey: pub});
            const res = await postJSON('webauthn-login.php', {
                csrf_token: CSRF,
                id: cred.id,
                authenticatorData: bufToB64url(cred.response.authenticatorData),
                clientDataJSON: bufToB64url(cred.response.clientDataJSON),
                signature: bufToB64url(cred.response.signature)
            });
            if (res.ok) { window.location.href = res.redirect || 'index.php'; }
            else { setMsg(res.error || 'লগইন ব্যর্থ হয়েছে'); }
        } catch(e) {
            setMsg('ফিঙ্গারপ্রিন্ট বাতিল বা ব্যর্থ হয়েছে।');
        } finally { fpBtn.disabled=false; }
    });
})();
</script>
</body>
</html>
