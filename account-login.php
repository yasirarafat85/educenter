<?php
// অভিভাবক অ্যাকাউন্ট — লগইন ফর্ম
require_once __DIR__ . '/includes/user-auth.php';
require_once __DIR__ . '/includes/google-oauth.php';

if (user_logged_in()) {
    redirect('account');
}

$pageTitle = 'লগইন';
$pageDescription = 'অভিভাবক লগইন — কোর্সের কিস্তি, জমা-বাকি ও পাঠানো পার্সেলের তথ্য নিজের ড্যাশবোর্ডে দেখুন।';
$activePage = 'account';   // উপরের মেনু ও নিচের স্টিকি বারে "অ্যাকাউন্ট/লগইন" হাইলাইট হয়
$old = $_SESSION['account_login_old'] ?? [];
unset($_SESSION['account_login_old']);

require __DIR__ . '/includes/site-header.php';
?>
<div class="max-w-md mx-auto px-1 sm:px-0">
    <div class="rounded-2xl sm:rounded-3xl shadow-2xl p-5 sm:p-8 relative overflow-hidden" style="background: linear-gradient(150deg, rgb(var(--c-deep)) 0%, rgb(var(--c-primary)) 55%, rgb(var(--c-primary-2)) 100%);">
        <div class="absolute inset-0 bg-black/10 pointer-events-none"></div>
        <div class="relative z-10">
            <div class="text-center mb-6">
                <div class="inline-flex w-14 h-14 items-center justify-center rounded-full bg-white/20 mb-3"><i data-lucide="log-in" class="w-7 h-7 text-white"></i></div>
                <h1 class="text-xl sm:text-2xl font-black text-white">অভিভাবক লগইন</h1>
            </div>

            <?php $flash = get_flash(); if ($flash): ?>
                <div class="mb-5 p-4 rounded-xl text-sm <?= $flash['type'] === 'error' ? 'bg-red-500/40 text-white' : 'bg-green-500/40 text-white' ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <form method="post" action="account-login-submit.php" class="space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label class="block text-white font-semibold mb-1.5 text-sm">মোবাইল নাম্বার *</label>
                    <input type="tel" inputmode="numeric" autocomplete="username" name="phone" required placeholder="01XXXXXXXXX" value="<?= e($old['phone'] ?? '') ?>"
                        class="w-full bg-white/15 text-white placeholder-white/60 border border-white/30 rounded-xl px-4 py-3 text-base focus:bg-white/25 focus:ring-2 focus:ring-fuchsia-300 outline-none">
                </div>
                <div>
                    <label class="block text-white font-semibold mb-1.5 text-sm">পাসওয়ার্ড *</label>
                    <input type="password" autocomplete="current-password" name="password" required placeholder="আপনার পাসওয়ার্ড"
                        class="w-full bg-white/15 text-white placeholder-white/60 border border-white/30 rounded-xl px-4 py-3 text-base focus:bg-white/25 focus:ring-2 focus:ring-fuchsia-300 outline-none">
                </div>
                <label class="flex items-center gap-2.5 text-white text-sm font-semibold cursor-pointer">
                    <input type="checkbox" name="remember" value="1" checked class="w-4 h-4 rounded">
                    <span>এই ডিভাইসে আমাকে মনে রাখুন (30 দিন)</span>
                </label>

                <button type="submit" class="w-full py-3.5 rounded-xl font-bold text-base text-white shadow-lg active:scale-[0.98] transition-transform" style="background: linear-gradient(135deg, rgb(var(--c-primary-2)) 0%, rgb(var(--c-primary)) 100%);">
                    লগইন করুন
                </button>
                <p class="text-fuchsia-100 text-xs text-center">পাসওয়ার্ড ভুলে গেছেন? অ্যাডমিনের সাথে যোগাযোগ করুন।</p>
            </form>

            <?php if (google_oauth_enabled()): ?>
            <div class="flex items-center gap-3 my-4"><span class="flex-1 h-px bg-white/25"></span><span class="text-white/70 text-xs">অথবা</span><span class="flex-1 h-px bg-white/25"></span></div>
            <a href="account-google-start" class="flex items-center justify-center gap-2.5 w-full bg-white text-gray-700 font-semibold py-3 rounded-xl shadow hover:bg-gray-50">
                <svg viewBox="0 0 24 24" class="w-5 h-5"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>
                Google দিয়ে লগইন
            </a>
            <?php endif; ?>

            <div class="text-center mt-5 pt-4 border-t border-white/20">
                <a href="account-signup" class="text-white text-sm font-semibold">অ্যাকাউন্ট নেই? তৈরি করুন →</a>
                <a href="my-registration" class="block mt-3 text-white/85 text-xs font-semibold hover:underline">🪪 লগইন ছাড়াই রেজিস্ট্রেশনের কার্ড খুঁজুন (মোবাইল + রেফারেন্স)</a>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/site-footer.php'; ?>
