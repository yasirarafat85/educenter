<?php
// সাধারণ হেল্পার ফাংশন — admin panel ও public site দুটোতেই ব্যবহার হয়

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    // ⏳ সেশনের আয়ু (২০২৬-০৯-২৪): ডিফল্ট মাত্র ২৪ মিনিট (gc_maxlifetime=1440) — কোর্স ফর্ম
    // পূরণ করতে অনেক অভিভাবকের এর চেয়ে বেশি সময় লাগে (জন্ম তারিখ/বাবার নম্বর খুঁজতে হয়),
    // তখন সেশন মুছে গিয়ে "ফর্ম টোকেন মিলছে না" এরর আসত।
    @ini_set('session.gc_maxlifetime', '86400');   // ২৪ ঘণ্টা
    @ini_set('session.use_strict_mode', '1');      // session fixation গার্ড

    // সেশন কুকি হার্ডেনিং — HttpOnly (JS দিয়ে কুকি পড়া যাবে না), SameSite (CSRF ঠেকাতে সাহায্য করে),
    // Secure (HTTPS এ থাকলে শুধু HTTPS এই কুকি পাঠানো হবে)
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * 🔒 HSTS — ব্রাউজারকে বলে রাখা "এই সাইটে আর কখনো তালা-ছাড়া http:// দিয়ে যাবে না"
 * (২০২৬-১০-০১ অডিট)।
 *
 * কেন দরকার: `config.php`-এ http→https রিডাইরেক্ট আগে থেকেই আছে, কিন্তু ফাঁকটা থাকে
 * **প্রথম অনুরোধে** — কেউ শুধু `shishurmedhabikash.com` টাইপ করলে ব্রাউজার প্রথমবার
 * তালা ছাড়াই অনুরোধ পাঠায়। খারাপ WiFi/রাউটারে কেউ ঐ মুহূর্তটা ধরে ভিজিটরকে নকল
 * http পাতায় আটকে রাখতে পারে (SSL stripping) — তখন অ্যাডমিন পাসওয়ার্ড বা অভিভাবকের
 * ফোন নম্বর তালা ছাড়া যায়। HSTS থাকলে প্রথম সফল https ভিজিটের পর ব্রাউজার আর কখনো
 * তালা-ছাড়া অনুরোধই পাঠায় না।
 *
 * 🔴🔴 মেয়াদ ইচ্ছাকৃতভাবে **মাত্র ৭ দিন** — HSTS ব্রাউজারে **আটকে থাকে**, আর ঐ সময়টা
 *    SSL সার্টিফিকেট নষ্ট হলে ব্রাউজার সাইটটা দেখাতেই রাজি হয় না (ভিজিটর "তবু দেখব"
 *    বলেও ঢুকতে পারে না)। তাই প্রথমে ছোট মেয়াদ — কয়েক সপ্তাহ নির্বিঘ্নে চলার পর
 *    ইউজারের অনুমতি নিয়ে ৩১৫৩৬০০০ (১ বছর) করা যাবে। **না জিজ্ঞেস করে বাড়াবেন না।**
 * 🔴 `includeSubDomains` ও `preload` ইচ্ছাকৃতভাবে **দেওয়া হয়নি** — সাবডোমেইনে
 *    (webmail/cpanel ইত্যাদি) SSL না থাকলে সেগুলো অচল হয়ে যেত, আর `preload` একবার
 *    দিলে ব্রাউজারের তালিকা থেকে সরাতে মাসখানেক লাগে।
 * 🔴 শুধু https-এ পাঠানো হয় (স্পেকের নিয়ম) আর শুধু `DEV_MODE=false`-এ — লোকাল
 *    `http://localhost/website/` যেন কখনো আটকে না যায়।
 */
const HSTS_MAX_AGE = 604800;   // ৭ দিন (সেকেন্ডে)

// বেসিক সিকিউরিটি হেডার — সব পেজেই প্রযোজ্য (clickjacking, MIME-sniffing ঠেকাতে)
/**
 * 🛡️ Content-Security-Policy (অডিট S6, ২০২৬-১১-১৩) — "হালকা" নীতি।
 * কাজ: বাইরের কোনো ডোমেইন থেকে স্ক্রিপ্ট চালানো, অচেনা সাইটের ফ্রেম বসানো, ফর্মের ডেটা
 * বাইরে পাঠানো আর <base>/<object> দিয়ে করা কৌশল আটকায়।
 * 🔴 `'unsafe-inline'` ইচ্ছাকৃত — সাইটের প্রায় প্রতিটা পাতায় ইনলাইন <script>/<style>/style=""
 *    আছে; ওটা বাদ দিলে পুরো সাইট ভাঙে। তাই এটা ইনলাইন-XSS আটকায় না (সেটার গার্ড e()),
 *    আটকায় বাইরে থেকে কোড/ফ্রেম টানা।
 * 🔴 নতুন কিছু বাইরের ডোমেইন থেকে আনলে (ফন্ট/ভিডিও-প্রোভাইডার/এমবেড) **এই তালিকায় যোগ করুন**,
 *    নাহলে ব্রাউজার নীরবে আটকে দেবে (কনসোলে "Refused to load…")। বর্তমান তালিকার কারণ:
 *      style/font  → অ্যাডমিনের Google Fonts (পাবলিকে সেল্ফ-হোস্টেড, ফলব্যাকে গুগল)
 *      img         → https: (ইউটিউব/ড্রাইভ থাম্বনেইল, অ্যাডমিনের বসানো বাইরের ছবি) + data:/blob: (QR, html2canvas, OCR)
 *      frame       → ফেসবুক পোস্ট · ইউটিউব · গুগল ড্রাইভ ভিডিও
 *      script      → 'wasm-unsafe-eval' + worker blob: শুধু অ্যাডমিনের OCR-এর (tesseract.js) জন্য
 */
function security_csp_header(): string
{
    return implode('; ', [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' blob:",
        "worker-src 'self' blob:",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "font-src 'self' data: https://fonts.gstatic.com",
        "img-src 'self' data: blob: https:",
        "media-src 'self' data: blob:",
        "connect-src 'self' data: blob:",
        "frame-src 'self' https://www.facebook.com https://web.facebook.com https://www.youtube-nocookie.com https://www.youtube.com https://drive.google.com",
        "object-src 'none'",
        "base-uri 'self'",
        // 🔴 form-action ফর্ম-সাবমিটের পরের redirect-ও আটকায় — "WhatsApp-এ জানান"/"পরের জন"
        //    (POST → 302 wa.me) এজন্যই খালি পাতায় থেমে যাচ্ছিল (২০২৬-১২-০৭)। শুধু WhatsApp-এর হোস্ট।
        "form-action 'self' https://wa.me https://api.whatsapp.com https://web.whatsapp.com",
        "frame-ancestors 'self'",
    ]);
}

if (!headers_sent()) {
    header_remove('X-Powered-By'); // PHP ভার্সন বাইরে জানানোর দরকার নেই (অডিট S6)
    header('Content-Security-Policy: ' . security_csp_header());
    // ক্যামেরা/মাইক/লোকেশন ইত্যাদি এই সাইটের কোনো পাতাই ব্যবহার করে না — এমবেড করা ফ্রেমও পাবে না
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    $overHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if ($overHttps && defined('DEV_MODE') && !DEV_MODE) {
        header('Strict-Transport-Security: max-age=' . HSTS_MAX_AGE);
    }
}

// HTML আউটপুটে নিরাপদভাবে টেক্সট বসানোর শর্টকাট (XSS প্রতিরোধ)
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * অ্যাডমিন-লেখা টেক্সটকে সুন্দর করে দেখানোর জন্য নিরাপদ "হালকা মার্কডাউন" রেন্ডারার।
 * নোটিশ/ঘোষণার মতো জায়গায় **বোল্ড**, *ইটালিক*, লিংক ও লাইন-ব্রেক রেন্ডার করে।
 * 🔴 নিরাপত্তা: আগে e() দিয়ে পুরো টেক্সট escape হয় (XSS বন্ধ), তারপর সীমিত ফরম্যাটিং ট্যাগ বসে —
 *    কাঁচা HTML কখনো পাস হয় না, শুধু আমাদের তৈরি <strong>/<em>/<a>/<br>।
 */
function format_rich_text(?string $text): string
{
    $out = e($text);                                                   // ১) XSS-নিরাপদ ভিত্তি
    $out = preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', $out); // ২) **বোল্ড**
    $out = preg_replace('/\*([^*\r\n]+?)\*/su', '<em>$1</em>', $out);      // ৩) *ইটালিক* (বোল্ডের পর, তাই আর ** নেই)
    $out = preg_replace_callback('~https?://[^\s<]+~u', function ($m) {    // ৪) URL অটো-লিংক
        return '<a href="' . $m[0] . '" target="_blank" rel="noopener noreferrer" '
             . 'style="color:#2563eb;text-decoration:underline;word-break:break-all;">' . $m[0] . '</a>';
    }, $out);
    return nl2br($out);                                                 // ৫) লাইন-ব্রেক
}

/**
 * 🎨 নোটিশ কার্ডের রঙের তালিকা (notice.php)
 *
 * প্রতিটা এন্ট্রিতে দুটো রঙ — `base` (দাগ · হালকা আভা · বর্ডার) আর `deep` (লেখা)।
 * 🔴 **দুটো আলাদা রাখা বাধ্যতামূলক** — হালকা `base` (কমলা/হলুদ) সাদার উপর লেখা হিসেবে
 *    পড়াই যেত না; `deep` গুলো সবকটা সাদার উপর ≥৪.৫:১ কনট্রাস্ট দেয়।
 * 🔴 মান **"r g b"** রূপে (hex নয়) — কার্ডে inline `--n` / `--nd` ভ্যারিয়েবলে বসে, আর
 *    CSS-এ `rgb(var(--n) / .16)` দিয়ে একই রঙের যেকোনো স্বচ্ছতা বানানো যায়।
 * 🔴 ডাইনামিক Tailwind ক্লাস (`border-<rang>-500`) ইচ্ছাকৃতভাবে ব্যবহার করা হয় না —
 *    ওগুলো স্ক্যানার ধরে না, safelist-এ রাখতে হতো আর নতুন রঙে **রিবিল্ড** লাগত।
 */
function notice_palette(): array
{
    return [
        ['base' => '99 102 241',  'deep' => '67 56 202'],   // নীল-বেগুনি
        ['base' => '16 185 129',  'deep' => '4 120 87'],    // সবুজ
        ['base' => '245 158 11',  'deep' => '180 83 9'],    // কমলা
        ['base' => '236 72 153',  'deep' => '190 24 93'],   // গোলাপি
        ['base' => '14 165 233',  'deep' => '3 105 161'],   // আকাশি
        ['base' => '139 92 246',  'deep' => '109 40 217'],  // বেগুনি
    ];
}

/**
 * 😀 শিরোনামের শুরুতে ইমোজি থাকলে সেটা আলাদা করে ফেরায় — `[ইমোজি, বাকি শিরোনাম]`।
 *
 * অ্যাডমিন অনেক সময় শিরোনামের সামনে ইমোজি দেন ("🏆 পরীক্ষার ফলাফল")। সেটা তুলে এনে
 * কার্ডের রঙিন বৃত্তে বসানো হয়, আর শিরোনামে আর দেখানো হয় না (ডুপ্লিকেট নয়)।
 * 🔴 ইমোজি না থাকলে শিরোনাম **হুবহু অপরিবর্তিত** ফেরে — তখন কার্ডে সাধারণ 📣 আইকন বসে।
 * 🔴 শুধু **গ্রাফিম** (`\X`) ধরা হয়, বাইট নয় — নাহলে ZWJ/ত্বকের-রঙওয়ালা ইমোজি বা
 *    বাংলা যুক্তাক্ষর মাঝখান থেকে কেটে mojibake হতো।
 * 🔴 পুরো শিরোনামই যদি একটা ইমোজি হয় তবে কিছুই তোলা হয় না (নাহলে শিরোনাম খালি হয়ে যেত)।
 */
function notice_lead_emoji(string $title): array
{
    $title = trim($title);
    if ($title === '' || !function_exists('mb_ord')) { return ['', $title]; }
    if (!preg_match('/^(\X)[\s\x{FE0F}]*(.*)$/su', $title, $m)) { return ['', $title]; }
    $rest = trim((string) ($m[2] ?? ''));
    if ($rest === '') { return ['', $title]; }
    $cp = mb_ord(mb_substr($m[1], 0, 1, 'UTF-8'), 'UTF-8');
    if ($cp === false) { return ['', $title]; }
    foreach ([[0x1F000, 0x1FAFF], [0x2600, 0x27BF], [0x2B00, 0x2BFF]] as [$lo, $hi]) {
        if ($cp >= $lo && $cp <= $hi) { return [$m[1], $rest]; }
    }
    return ['', $title];
}

/** 🆕 নোটিশটা কি শেষ কয়েক দিনের? (তারিখ ভবিষ্যতে হলেও "নতুন") */
function notice_is_fresh(string $noticeDate, int $days = 7): bool
{
    $ts = strtotime($noticeDate);
    return $ts !== false && $ts >= strtotime('today -' . $days . ' days');
}

/**
 * ⏳ নোটিশের "সময় শেষ" কখন — `notices.expires_at` থেকে (খালি হলে null = কোনো সীমা নেই)।
 *
 * 🔴 হিসাবটা `course_deadline_ts()` দিয়েই হয় (ভর্তির শেষ সময়ের হুবহু একই ইঞ্জিন) — তাই
 *    সময় বাংলাদেশ সময় (Asia/Dhaka) ধরে পড়া হয় অথচ সাইটের বাকি কোনো তারিখ সরে যায় না।
 *    এই নিয়মটা দুই জায়গায় লিখবেন না।
 * 🔴 কলামটা না থাকলেও (মাইগ্রেশনের আগে) `?? ''` দিয়ে চুপচাপ "সীমা নেই" ধরা হয়।
 */
function notice_expires_ts(array $notice): ?int
{
    return course_deadline_ts($notice['expires_at'] ?? '');
}

/** নোটিশটার সময় শেষ হয়ে গেছে কিনা (সীমা না থাকলে কখনোই না) */
function notice_expired(array $notice, ?int $now = null): bool
{
    $ts = notice_expires_ts($notice);
    if ($ts === null) {
        return false;
    }
    return $ts <= ($now ?? time());
}

/**
 * 🔴🔴 পাবলিক সাইটে কোন নোটিশগুলো দেখানো হবে — **একটাই ছাঁকনি**, দুই জায়গা থেকেই
 *      (notice.php ও account.php) এটাই ডাকা হয়। দুই পাতায় দুই নিয়ম রাখলে কোথাও
 *      মেয়াদ-শেষ নোটিশ রয়ে যেত।
 *
 * 🔴 ছাঁকনি **PHP-তে, SQL-এ `NOW()` দিয়ে নয়** — MySQL সার্ভারের টাইমজোন ঢাকার সাথে
 *    না-ও মিলতে পারে (হুবহু `index.php`-এর `course_reg_open()` গণনার নিয়ম), আর
 *    কলামটা না থাকলে (মাইগ্রেশনের আগে) WHERE-এ লিখলে কোয়েরিই ভাঙত।
 *
 * `array_values()` জরুরি — `notice.php`-এ রঙ বসে তালিকার **অবস্থান** ধরে, ফাঁকা
 * ইনডেক্স থাকলে পরপর দুটো কার্ড একই রঙ পেয়ে যেতে পারত।
 */
function notice_filter_live(array $rows, ?int $now = null): array
{
    $now = $now ?? time();
    $out = [];
    foreach ($rows as $r) {
        if (is_array($r) && !notice_expired($r, $now)) {
            $out[] = $r;
        }
    }
    return array_values($out);
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

// ফ্ল্যাশ মেসেজ (এক-বার দেখানোর জন্য, যেমন "সফলভাবে সেভ হয়েছে")
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ============================================================================
//  CSRF টোকেন — সেশন + দীর্ঘমেয়াদি কুকি (double-submit, ২০২৬-০৯-২৪)
// ============================================================================
//  🔴 কেন কুকিও লাগে: টোকেন আগে **শুধু সেশনে** থাকত। শেয়ার্ড হোস্টে সেশন ফাইল অল্প সময়েই
//  (ডিফল্ট gc_maxlifetime=২৪ মিনিট, আর /tmp শেয়ার্ড বলে আরও আগেও) মুছে যেতে পারে — ফর্ম
//  খোলা রেখে ধীরে পূরণ করা অভিভাবক সাবমিট করলে "ফর্ম টোকেন মিলছে না" পেয়ে আটকে যেতেন
//  (২০২৬-০৯-২৪-এ একজন আসল কাস্টমারের কোর্স রেজিস্ট্রেশন ঠিক এভাবে আটকেছিল)। এখন একই
//  টোকেন ৭ দিনের কুকিতেও থাকে, তাই সেশন মুছে গেলেও সাবমিট কাজ করে।
//  🔴 নিরাপত্তা অটুট: কুকিটা **HttpOnly** (JS পড়তে পারে না) **ও SameSite=Lax** — অন্য সাইট
//  থেকে POST করলে ব্রাউজার কুকিটা পাঠায়ই না, আর আক্রমণকারী টোকেনটা পড়তেও পারে না। তাই
//  ফর্ম-ফিল্ড ও কুকিতে একই মান থাকা এখনো "একই ব্রাউজার, আমাদের সাইট" প্রমাণ করে।

const CSRF_COOKIE_NAME = 'edu_csrf';
const CSRF_COOKIE_DAYS = 7;

function csrf_cookie_params(): array
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return [
        'expires'  => time() + CSRF_COOKIE_DAYS * 86400,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function csrf_token(): string
{
    $cookie = (string) ($_COOKIE[CSRF_COOKIE_NAME] ?? '');
    $valid  = (bool) preg_match('/^[a-f0-9]{64}$/', $cookie);

    if (empty($_SESSION['csrf_token'])) {
        // সেশন নতুন/হারানো — কুকির টোকেনটাই ফিরিয়ে আনি, নাহলে আগে খোলা ট্যাবের ফর্মটা অচল হয়ে যেত
        $_SESSION['csrf_token'] = $valid ? $cookie : bin2hex(random_bytes(32));
    }
    $token = $_SESSION['csrf_token'];

    // কুকিতে না থাকলে বা আলাদা হলে বসিয়ে দিই (প্রতিবার মেয়াদও রিফ্রেশ হয়)
    if ($cookie !== $token && !headers_sent()) {
        setcookie(CSRF_COOKIE_NAME, $token, csrf_cookie_params());
        $_COOKIE[CSRF_COOKIE_NAME] = $token;
    }
    return $token;
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * টোকেন যাচাই। $posted না দিলে $_POST থেকে নেওয়া হয় — JSON বডি পাঠানো এন্ডপয়েন্ট
 * (admin/webauthn-*.php) নিজের তোলা মানটা পাস করে।
 *
 * 🔴 খালি টোকেন সবসময় বাতিল — `hash_equals('', '')` **true** ফেরায়, তাই সেশনে টোকেন না
 *    থাকা অবস্থায় কেউ টোকেন ছাড়াই POST করলে সেটা পাস করে যেত (CSRF গার্ড ফাঁকি)।
 */
function csrf_verify(?string $posted = null): bool
{
    $posted = (string) ($posted ?? ($_POST['csrf_token'] ?? ''));
    if ($posted === '') {
        return false;
    }
    $session = (string) ($_SESSION['csrf_token'] ?? '');
    if ($session !== '' && hash_equals($session, $posted)) {
        return true;
    }
    // সেশন হারিয়ে গেছে কিন্তু কুকি মিলছে — গ্রহণ করি এবং সেশনটা মেরামত করে দিই
    $cookie = (string) ($_COOKIE[CSRF_COOKIE_NAME] ?? '');
    if ($cookie !== '' && hash_equals($cookie, $posted)) {
        $_SESSION['csrf_token'] = $cookie;
        return true;
    }
    return false;
}

// সব সেটিংস key-value আকারে লোড করা (ক্যাশ করা হয় একই রিকোয়েস্টে বারবার কোয়েরি এড়াতে)
function get_all_settings(): array
{
    static $settings = null;

    if ($settings === null) {
        $settings = [];
        $stmt = get_db()->query('SELECT setting_key, setting_value FROM settings');
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }

    return $settings;
}

function get_setting(string $key, string $default = ''): string
{
    $settings = get_all_settings();
    return $settings[$key] ?? $default;
}

function update_setting(string $key, string $value): void
{
    $stmt = get_db()->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute(['k' => $key, 'v' => $value]);
}

// about.php এর ডিফল্ট কনটেন্ট (একবারই ডিফাইন করা — about.php ও admin/settings.php দুটোতেই ব্যবহার হয়,
// যাতে setting খালি স্ট্রিং দিয়ে সেভ হয়ে থাকলেও পেজ ফাঁকা না দেখায় এবং অ্যাডমিন ফর্মেও এই টেক্সটই prefill থাকে)
function about_page_defaults(): array
{
    return [
        'about_mission_text'   => 'আমরা বিশ্বাস করি যে প্রতিটি শিক্ষার্থীর মধ্যে অসীম সম্ভাবনা রয়েছে। আমাদের লক্ষ্য হচ্ছে উন্নতমানের শিক্ষার মাধ্যমে সেই সম্ভাবনাকে বাস্তবায়িত করা। আমরা আধুনিক শিক্ষা পদ্ধতি এবং অভিজ্ঞ শিক্ষকদের মাধ্যমে শিক্ষার্থীদের একাডেমিক এবং ব্যক্তিত্ব উভয় ক্ষেত্রে উন্নতি সাধনে সহায়তা করি।',
        'about_vision_text'    => 'গুণগত শিক্ষার মাধ্যমে প্রতিটি শিক্ষার্থীর সম্ভাবনা বিকশিত করা এবং তাদের ভবিষ্যতের জন্য প্রস্তুত করা। আমাদের স্বপ্ন একটি শিক্ষিত ও দক্ষ জাতি গঠন।',
        'about_team_text'      => 'অভিজ্ঞ এবং নিবেদিতপ্রাণ শিক্ষকদের একটি দল যারা প্রতিটি শিক্ষার্থীর সফলতার জন্য প্রতিশ্রুতিবদ্ধ। আমাদের শিক্ষকরা শুধু পড়ান না, স্বপ্ন দেখান।',
        'about_feature1_title' => 'ইন্টারঅ্যাক্টিভ ক্লাস',
        'about_feature1_text'  => 'আধুনিক প্রযুক্তি ব্যবহার করে ইন্টারঅ্যাক্টিভ এবং মজাদার ক্লাস',
        'about_feature2_title' => '24/7 সাপোর্ট',
        'about_feature2_text'  => 'যেকোনো সময় প্রশ্ন করুন, আমাদের টিম সর্বদা প্রস্তুত',
        'about_feature3_title' => 'লক্ষ্যভিত্তিক শিক্ষা',
        'about_feature3_text'  => 'প্রতিটি শিক্ষার্থীর ব্যক্তিগত লক্ষ্য অনুযায়ী কাস্টমাইজড প্ল্যান',
    ];
}

// about_* setting এর মান — সেভ করা থাকলে সেটাই, খালি/না-থাকলে ডিফল্ট টেক্সট
function get_about_setting(string $key): string
{
    $value = get_setting($key);
    return $value !== '' ? $value : (about_page_defaults()[$key] ?? '');
}

// বাংলাদেশি মোবাইল নম্বর ফরম্যাট যাচাই (register-submit.php ও course-register-submit.php দুটোতেই ব্যবহার হয়)
function is_valid_bd_phone(string $phone): bool
{
    return (bool) preg_match('/^01[3-9][0-9]{8}$/', $phone);
}

// ── আগ্রহ ফর্মের (course-interest.php) ড্রপডাউন লেবেল ও বয়স-হিসাব (২০২৬-০৯-২৪)
// 🔴 বাংলা লেবেল ইচ্ছাকৃতভাবে এখানে (SQL-এ নয়) — মাইগ্রেশনে বাংলা লিখলে কিছু টুলে mojibake হয়।
// DB-তে শুধু key ('age'/'busy'/...) যায়; লেবেল বদলাতে চাইলে শুধু এই দুটো অ্যারে বদলান।
// পাবলিক ফর্ম ও admin/course-interests.php দুটোই এখান থেকেই পড়ে (DRY)।
function interest_reasons(): array
{
    return [
        'age'          => 'শিশুর বয়স এখনো কম',
        'busy'         => 'এখন ব্যস্ত / সময় হচ্ছে না',
        'money'        => 'টাকার ব্যবস্থা পরে হবে',
        'just_looking' => 'শুধু জেনে রাখলাম',
        'other'        => 'অন্য কারণ',
    ];
}

function interest_timeframes(): array
{
    return [
        'now'    => 'এখনই শুরু করতে চাই',
        '1_3m'   => '1–3 মাসের মধ্যে',
        '6m'     => '6 মাস বা তার পরে',
        'unsure' => 'এখনো ঠিক করিনি',
    ];
}

// জন্ম তারিখ → "5 বছর 3 মাস" (সংখ্যা English — প্রজেক্টের কনভেনশন, বাংলা অঙ্ক পড়া কঠিন)।
// খালি/ভুল/ভবিষ্যতের তারিখে খালি স্ট্রিং ফেরে (কোথাও "0 বছর" দেখাবে না)।
function interest_age_label(?string $dob): string
{
    $dob = trim((string) $dob);
    if ($dob === '' || $dob === '0000-00-00') {
        return '';
    }
    try {
        $birth = new DateTimeImmutable($dob);
    } catch (Exception $e) {
        return '';
    }
    $now = new DateTimeImmutable('today');
    if ($birth > $now) {
        return '';
    }
    $diff = $birth->diff($now);
    if ($diff->y < 1) {
        return $diff->m . ' মাস';
    }
    return $diff->y . ' বছর' . ($diff->m > 0 ? ' ' . $diff->m . ' মাস' : '');
}

// ফোন নম্বর মেলানোর "চাবি" — শুধু ডিজিট রেখে শেষ ১০ অঙ্ক (স্পেস/ড্যাশ/+৮৮০/লিডিং-জিরো বাদ পড়া সব সামলায়)।
// পুরনো Excel/Google-Form ডেটার নম্বর হুবহু না মিললেও এই চাবিতে মেলে।
function phone_last10(?string $phone): string
{
    // বাংলা সংখ্যা → ইংরেজি (অনেকে বাংলা কিবোর্ডে ০১৭... লেখে; নাহলে খালি হয়ে "সঠিক নয়" এরর দিত)
    $s = strtr((string) $phone, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']);
    $d = preg_replace('/[^0-9]/', '', $s);
    return strlen($d) >= 10 ? substr($d, -10) : $d;
}

// BD মোবাইল নম্বরকে প্রমিত "01XXXXXXXXX" ফরম্যাটে আনা — পুরনো ডেটায় শুরুর ০ বাদ পড়া / +880 / 880
// প্রিফিক্স / স্পেস সব সামলায় (Excel সংখ্যা ধরে ০ ফেলে দেয় বলে এটা দরকার)। না পারলে ডিজিটই ফেরায়।
function bd_phone_canonical(?string $phone): string
{
    $last10 = phone_last10($phone); // শেষ ১০ ডিজিট
    if (strlen($last10) === 10 && $last10[0] === '1') { return '0' . $last10; } // 1XXXXXXXXX → 01XXXXXXXXX
    return preg_replace('/[^0-9]/', '', (string) $phone);
}

// পাবলিক ফর্মে (কোর্স/অর্ডার/আগ্রহ) কেউ আটকালে কারণসহ লগ — অ্যাডমিন দেখে বুঝবে কে কোথায় আটকাচ্ছে।
// নীরব (try/catch) — লগিং কখনো ফর্ম/পেজ ভাঙবে না। মাঝেমধ্যে ৬০ দিনের পুরনো রেকর্ড অটো-মুছে।
function log_registration_error(string $formType, string $message): void
{
    try {
        $name  = trim((string) ($_POST['child_name'] ?? $_POST['customer_name'] ?? $_POST['name'] ?? ''));
        $phone = trim((string) ($_POST['mother_mobile'] ?? $_POST['phone'] ?? $_POST['contact_phone'] ?? ''));
        $item  = trim((string) ($_POST['item_title'] ?? ''));
        $db = get_db();
        $db->prepare('INSERT INTO registration_errors (form_type, error_message, entered_name, entered_phone, item_title, ip_address)
                      VALUES (:f, :m, :n, :p, :i, :ip)')
           ->execute([
               'f' => mb_substr($formType, 0, 20), 'm' => mb_substr($message, 0, 255),
               'n' => mb_substr($name, 0, 191), 'p' => mb_substr($phone, 0, 30),
               'i' => mb_substr($item, 0, 191), 'ip' => function_exists('client_ip') ? client_ip() : ($_SERVER['REMOTE_ADDR'] ?? ''),
           ]);
        if (random_int(1, 20) === 1) { $db->exec("DELETE FROM registration_errors WHERE created_at < (NOW() - INTERVAL 60 DAY)"); }
    } catch (Throwable $e) { /* নীরব */ }
}

// "৳২,৫০০" এর মতো বাংলা/টেক্সট প্রাইস স্ট্রিং থেকে সংখ্যা বের করা (আয়-ব্যয় হিসাবের জন্য)
function parse_price_to_number(?string $price): float
{
    $price = $price ?? '';
    $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $price = str_replace($bn, $en, $price);
    $clean = preg_replace('/[^0-9.]/', '', $price);
    return $clean === '' ? 0.0 : (float) $clean;
}

// 💰 দাম দেখানো (২০২৬-১২-০৯, অডিট B4): অ্যাডমিন দামের ঘরে শুধু সংখ্যা লিখলে ("500" / "২,৫০০")
// নিজে থেকেই "৳500" দেখায়; লেখা থাকলে ("৫০০ টাকা/মাস", "ফ্রি") হুবহু রাখে। 🔴 শুধু দেখানোর জন্য —
// হিসাবে সবসময় parse_price_to_number(), ডেটা কখনো বদলায় না।
function price_display(?string $price): string
{
    $p = trim((string) $price);
    if ($p === '' || !preg_match('/^[0-9০-৯][0-9০-৯,.\s]*$/u', $p)) {
        return $p;
    }
    $n = parse_price_to_number($p);
    return '৳' . number_format($n, (floor($n) == $n) ? 0 : 2);
}

// কুরিয়ার কালেকশন অটো-হিসাব (COURIER-REDESIGN-PLAN.md ধাপ ২):
// মান্থলি ফি (কোর্স-ফি × multiplier) + ডেলিভারি জোন প্রিসেট + (ওজন বেশি হলে) ওজন-এক্সট্রা + সমন্বয়(±)।
// $zone: 'dhaka'|'near'|'outside' (settings key courier_dc_<zone>)। ফলাফল নন-নেগেটিভ, রাউন্ডেড।
function courier_compute_collection(float $courseFee, float $multiplier, string $zone, bool $weightExtra, float $adjustment): float
{
    $monthly  = $courseFee * $multiplier;
    $delivery = (float) (get_setting('courier_dc_' . $zone) ?: 0);
    $weight   = $weightExtra ? (float) (get_setting('courier_weight_extra') ?: 0) : 0.0;
    return max(0.0, round($monthly + $delivery + $weight + $adjustment));
}

// টাইপ (income/expense) অনুযায়ী সব ক্যাটেগরি লোড করা
function get_finance_categories(string $type): array
{
    $stmt = get_db()->prepare('SELECT * FROM finance_categories WHERE type = :type ORDER BY is_system DESC, name ASC');
    $stmt->execute(['type' => $type]);
    return $stmt->fetchAll();
}

// নাম দিয়ে ক্যাটেগরি খোঁজা, না থাকলে নতুন তৈরি করে ID রিটার্ন করা (কেস-ইনসেনসিটিভ)
function find_or_create_finance_category(string $type, string $name): int
{
    $name = trim($name);
    $db = get_db();
    $stmt = $db->prepare('SELECT id FROM finance_categories WHERE type = :type AND name = :name LIMIT 1');
    $stmt->execute(['type' => $type, 'name' => $name]);
    $existing = $stmt->fetch();
    if ($existing) {
        return (int) $existing['id'];
    }
    $ins = $db->prepare('INSERT INTO finance_categories (type, name, is_system) VALUES (:type, :name, 0)');
    $ins->execute(['type' => $type, 'name' => $name]);
    return (int) $db->lastInsertId();
}

// রেজিস্ট্রেশনের type (course/worksheet/product) থেকে সংশ্লিষ্ট system ক্যাটেগরির নাম
function registration_type_to_category_name(string $type): string
{
    return match ($type) {
        'course' => 'কোর্স',
        'worksheet' => 'ওয়ার্কশিট',
        'product' => 'প্রোডাক্ট',
        default => $type,
    };
}

// টাইটেল থেকে URL-friendly slug বানানো (বাংলা টাইটেলেও কাজ করবে)
function make_slug(string $text, int $fallbackId = 0): string
{
    $slug = trim($text);
    // \p{M} যোগ করা জরুরি — নাহলে বাংলা মাত্রা/হসন্তের মতো combining mark গুলো কেটে গিয়ে যুক্তাক্ষর ভেঙে যায়
    $slug = preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '-', $slug);
    $slug = trim($slug, '-');
    $slug = mb_strtolower($slug, 'UTF-8');
    if ($slug === '') {
        $slug = 'item-' . $fallbackId;
    }
    return $slug;
}

function format_date_bn(string $mysqlDate): string
{
    $months = [
        1 => 'জানুয়ারি', 2 => 'ফেব্রুয়ারি', 3 => 'মার্চ', 4 => 'এপ্রিল',
        5 => 'মে', 6 => 'জুন', 7 => 'জুলাই', 8 => 'আগস্ট',
        9 => 'সেপ্টেম্বর', 10 => 'অক্টোবর', 11 => 'নভেম্বর', 12 => 'ডিসেম্বর',
    ];
    $ts = strtotime($mysqlDate);
    if (!$ts) {
        return $mysqlDate;
    }
    return (int) date('d', $ts) . ' ' . $months[(int) date('n', $ts)] . ', ' . date('Y', $ts);
}

// প্রতিটা পাবলিক পেজের উপরের শিরোনাম অংশ — eyebrow badge + টাইটেল + সাবটাইটেল, সব পেজে একই প্যাটার্ন
// 🔴 U6 (২০২৬-১১-১৪): `$tag` — পাতার মূল শিরোনাম হলে 'h1' (ডিফল্ট); অন্য পাতার ভেতরের
//    সেকশন হলে (যেমন হোমপেজের ফেসবুক অংশ) 'h2', যাতে পাতায় একটাই <h1> থাকে।
function render_page_header(string $icon, string $eyebrow, string $title, string $subtitle, string $accentClass = 'text-gray-800', string $tag = 'h1'): string
{
    $tag = $tag === 'h2' ? 'h2' : 'h1';
    return '
    <div class="text-center mt-3 sm:mt-6 mb-12 sm:mb-16 section-heading">
        <span class="eyebrow-badge"><i data-lucide="' . e($icon) . '" class="w-4 h-4"></i> ' . e($eyebrow) . '</span>
        <' . $tag . ' class="text-2xl sm:text-5xl font-black mb-3 sm:mb-4 ' . e($accentClass) . '">' . e($title) . '</' . $tag . '>
        <p class="text-base sm:text-2xl text-gray-600 max-w-3xl mx-auto">' . e($subtitle) . '</p>
    </div>';
}

// ============================================================
// সাইট থিম ইঞ্জিন — অ্যাডমিন-নিয়ন্ত্রিত site-wide থিম (settings: site_theme / site_custom_primary / site_font)।
// একটা থিম = একটা প্রাইমারি রঙ; বাকি সব শেড (গ্রেডিয়েন্ট-এন্ড/টিন্ট/বর্ডার/গাঢ়) এখানে অটো-ডিরাইভ হয় —
// তাই রেডিমেড থিম আর কাস্টম রঙ দুটোই একই ইঞ্জিনে চলে।
// ============================================================

// রেডিমেড থিম প্রিসেট — [id => [label, primary hex]]
function get_site_themes(): array
{
    return [
        'green'  => ['label' => 'Fresh Green', 'primary' => '#16a34a'],
        'blue'   => ['label' => 'Trust Blue',  'primary' => '#2563eb'],
        'indigo' => ['label' => 'Indigo',      'primary' => '#4f46e5'],
        'purple' => ['label' => 'Royal Purple','primary' => '#7c3aed'],
        'teal'   => ['label' => 'Ocean Teal',  'primary' => '#0d9488'],
        'orange' => ['label' => 'Warm Orange', 'primary' => '#ea580c'],
        'rose'   => ['label' => 'Rose Pink',   'primary' => '#e11d48'],
        'cyan'   => ['label' => 'Sky Cyan',    'primary' => '#0891b2'],
    ];
}

// পাবলিক ফন্ট অপশন — [id => [label, google family param, css stack]]
function get_site_fonts(): array
{
    return [
        'hind'  => ['label' => 'Hind Siliguri (পরিষ্কার)', 'google' => 'Hind+Siliguri:wght@400;500;600;700', 'stack' => "'Hind Siliguri', sans-serif"],
        'noto'  => ['label' => 'Noto Sans Bengali (ডিফল্ট)', 'google' => 'Noto+Sans+Bengali:wght@400;500;600;700;800', 'stack' => "'Noto Sans Bengali', sans-serif"],
        'anek'  => ['label' => 'Anek Bangla (আধুনিক)', 'google' => 'Anek+Bangla:wght@400;500;600;700;800', 'stack' => "'Anek Bangla', sans-serif"],
        'baloo' => ['label' => 'Baloo Da 2 (গোল/কিডস)', 'google' => 'Baloo+Da+2:wght@400;500;600;700;800', 'stack' => "'Baloo Da 2', sans-serif"],
        'tiro'  => ['label' => 'Tiro Bangla (মার্জিত)', 'google' => 'Tiro+Bangla:ital@0;1', 'stack' => "'Tiro Bangla', serif"],
    ];
}

// hex → HSL (H 0-360, S/L 0-100)
function site_hex_to_hsl(string $hex): array
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $r = hexdec(substr($hex, 0, 2)) / 255;
    $g = hexdec(substr($hex, 2, 2)) / 255;
    $b = hexdec(substr($hex, 4, 2)) / 255;
    $max = max($r, $g, $b);
    $min = min($r, $g, $b);
    $l = ($max + $min) / 2;
    if ($max == $min) {
        $h = $s = 0;
    } else {
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        if ($max == $r) {
            $h = ($g - $b) / $d + ($g < $b ? 6 : 0);
        } elseif ($max == $g) {
            $h = ($b - $r) / $d + 2;
        } else {
            $h = ($r - $g) / $d + 4;
        }
        $h /= 6;
    }
    return [$h * 360, $s * 100, $l * 100];
}

// HSL → RGB চ্যানেল ট্রিপলেট [r, g, b] (0-255)
function site_hsl_to_rgb(float $h, float $s, float $l): array
{
    $h /= 360;
    $s = max(0, min(100, $s)) / 100;
    $l = max(0, min(100, $l)) / 100;
    if ($s == 0) {
        $r = $g = $b = $l;
    } else {
        $hue2rgb = function ($p, $q, $t) {
            if ($t < 0) $t += 1;
            if ($t > 1) $t -= 1;
            if ($t < 1 / 6) return $p + ($q - $p) * 6 * $t;
            if ($t < 1 / 2) return $q;
            if ($t < 2 / 3) return $p + ($q - $p) * (2 / 3 - $t) * 6;
            return $p;
        };
        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;
        $r = $hue2rgb($p, $q, $h + 1 / 3);
        $g = $hue2rgb($p, $q, $h);
        $b = $hue2rgb($p, $q, $h - 1 / 3);
    }
    return [(int) round($r * 255), (int) round($g * 255), (int) round($b * 255)];
}

// একটা প্রাইমারি hex থেকে পুরো প্যালেট ডিরাইভ — প্রতিটা কী [r,g,b] চ্যানেল
function derive_site_palette(string $hex): array
{
    [$h, $s, $l] = site_hex_to_hsl($hex);
    return [
        'primary'  => site_hsl_to_rgb($h, $s, $l),
        'primary2' => site_hsl_to_rgb($h, $s, min($l + 12, 64)),   // গ্রেডিয়েন্টের হালকা মাথা
        'tint'     => site_hsl_to_rgb($h, min($s, 62), 96),        // খুব হালকা ব্যাকগ্রাউন্ড শেড
        'border'   => site_hsl_to_rgb($h, min($s, 58), 82),        // হালকা বর্ডার
        'deep'     => site_hsl_to_rgb($h, $s, max($l - 12, 24)),   // গাঢ় টেক্সট
    ];
}

// বর্তমানে সক্রিয় সাইট প্যালেট — কাস্টম রঙ থাকলে সেটা, নাহলে বাছাই করা প্রিসেট (ডিফল্ট green)।
// প্রতি রিকোয়েস্টে একবার হিসাব করে ক্যাশ করা হয়।
function get_active_site_palette(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $custom = trim((string) get_setting('site_custom_primary', ''));
    if ($custom !== '' && preg_match('/^#?[0-9a-fA-F]{6}$/', $custom)) {
        $hex = '#' . ltrim($custom, '#');
    } else {
        $themes = get_site_themes();
        $themeId = get_setting('site_theme') ?: 'green';
        $hex = $themes[$themeId]['primary'] ?? '#16a34a';
    }
    return $cached = derive_site_palette($hex);
}

// একটা [r,g,b] কে "rgb(r g b)" স্ট্রিং এ পরিণত করা (ঐচ্ছিক alpha সহ)
function site_rgb(array $c, ?float $alpha = null): string
{
    return $alpha === null
        ? 'rgb(' . $c[0] . ' ' . $c[1] . ' ' . $c[2] . ')'
        : 'rgb(' . $c[0] . ' ' . $c[1] . ' ' . $c[2] . ' / ' . $alpha . ')';
}

// পাবলিক কার্ড/ফর্ম/থ্যাংক-ইউ পেজের অ্যাকসেন্ট — এখন সক্রিয় সাইট থিম থেকে আসে (আগে হার্ডকোড সবুজ ছিল)।
// রিটার্ন: [gradient, solid, tint-bg, deep-text, border]। $type রাখা আছে ভবিষ্যতের জন্য।
function item_accent(string $type = ''): array
{
    $p = get_active_site_palette();
    return [
        'linear-gradient(135deg,' . site_rgb($p['primary2']) . ' 0%,' . site_rgb($p['primary']) . ' 100%)',
        site_rgb($p['primary']),
        site_rgb($p['tint']),
        site_rgb($p['deep']),
        site_rgb($p['border']),
    ];
}

// ফি বক্স — মূল/মাসিক ফি + (থাকলে) দ্বিতীয় ফি (উপকরণ/রেজিস্ট্রেশন) গোছানো বক্সে।
// দ্বিতীয় ফি না থাকলে আগের মতোই বড় দাম দেখায় (বক্স ছাড়া)। লেবেলের "(...)" অংশ ছোট/আলাদা লাইনে যায়।
// কার্ড ও রেজিস্ট্রেশন ব্রাউজ-লিস্ট দুই জায়গায় রিইউজ (DRY)।
// ডিসকাউন্ট প্রদর্শন: old_price (আগের/বেশি দাম) থাকলে ও বর্তমান দামের চেয়ে বেশি হলে
// কাটা-দাগ দেওয়া আগের দাম + "কত% ছাড়" ব্যাজ ফেরত দেয় (নাহলে খালি স্ট্রিং)।
// price/old_price দুটোই VARCHAR (ফ্রি-টেক্সট), তাই parse_price_to_number() দিয়ে সংখ্যা তুলনা।
function render_discount_html(?string $oldPrice, ?string $price): string
{
    $oldPrice = trim((string) $oldPrice);
    $price = trim((string) $price);
    if ($oldPrice === '' || $price === '') {
        return '';
    }
    $oldNum = parse_price_to_number($oldPrice);
    $newNum = parse_price_to_number($price);
    if ($oldNum <= 0 || $newNum <= 0 || $oldNum <= $newNum) {
        return ''; // আগের দাম বর্তমানের সমান/কম হলে ডিসকাউন্ট দেখানোর মানে নেই
    }
    $pct = (int) round((($oldNum - $newNum) / $oldNum) * 100);
    $html = '<span class="text-lg font-semibold" style="color:#9ca3af;text-decoration:line-through">' . e($oldPrice) . '</span>';
    if ($pct > 0) {
        $html .= '<span class="text-xs font-black px-2 py-0.5 rounded-full" style="background:#ef4444;color:#fff;">' . $pct . '% ছাড়</span>';
    }
    return $html;
}

function render_fee_box(?string $price, ?string $secLabel, ?string $secAmount, string $accent, ?string $oldPrice = ''): string
{
    $price = trim((string) $price);
    $secAmount = trim((string) $secAmount);

    // ডিসকাউন্ট চিপ: old_price থাকলে ও price-এর চেয়ে বেশি হলে কাটা দাম + কত% ছাড় (inline স্টাইল)
    $discountHtml = render_discount_html($oldPrice, $price);

    if ($secAmount === '') {
        return '<div class="flex items-baseline flex-wrap gap-2 mb-4"><span class="text-3xl font-black" style="color:' . $accent . '">' . e(price_display($price)) . '</span>' . $discountHtml . '</div>';
    }
    $label = trim((string) $secLabel);
    $main = $label; $desc = '';
    if ($label !== '' && ($p = mb_strpos($label, '(')) !== false) {
        $main = trim(mb_substr($label, 0, $p));
        $desc = trim(mb_substr($label, $p)); // "(...)" অংশ
    }
    if ($main === '') { $main = 'অতিরিক্ত ফি'; }
    return '<div class="rounded-xl border border-gray-100 bg-gray-50 p-3 mb-4">'
        . '<div class="flex items-baseline flex-wrap gap-2"><span class="text-2xl font-black leading-tight" style="color:' . $accent . '">' . e(price_display($price)) . '</span>' . $discountHtml . '</div>'
        . '<div class="border-t border-gray-200 my-2"></div>'
        . '<div class="flex items-center justify-between gap-3">'
        . '<div class="min-w-0">'
        . '<div class="text-sm font-bold text-gray-800">' . e($main) . '</div>'
        . ($desc !== '' ? '<div class="text-xs font-bold text-gray-600 mt-1">' . e($desc) . '</div>' : '')
        . '</div>'
        . '<span class="text-lg font-black text-gray-900 whitespace-nowrap flex-shrink-0">' . e($secAmount) . '</span>'
        . '</div>'
        . '</div>';
}
// ============================================================================
//  🪪 Signup-এ শিশুর জন্ম তারিখ — ফোনের মালিকানার হালকা প্রমাণ (২০২৬-১১-১৩, অডিট S3)
// ============================================================================
//  গ্রাহকের নম্বর জানলেই অন্য কেউ ঐ নম্বরে অ্যাকাউন্টের আবেদন করতে পারে; একমাত্র বাধা
//  অ্যাডমিনের approve। তাই আবেদনকারীর দেওয়া জন্ম তারিখ users.verify_dob-এ রাখা হয় আর
//  admin/users.php রেজিস্ট্রেশনের তারিখের সাথে মিলিয়ে চিহ্ন দেখায়।
//  🔴 এটা **শুধু অ্যাডমিনকে সতর্ক করে — আবেদন কখনো আটকায় না** (ইউজারের সিদ্ধান্ত: অনেকে
//     রেজিস্ট্রেশনে ভুল তারিখ দিয়ে থাকতে পারেন)।
//  🔴 মিল/অমিল **কখনো আবেদনকারীকে জানানো হয় না** — সব অবস্থায় একই সফল-বার্তা; নাহলে
//     ফর্মটা "এই নম্বরের শিশুর জন্ম তারিখ কত" খোঁজার যন্ত্র হয়ে যেত।
//  🔴 রায় জমানো হয় না, **পড়ার সময় হিসাব হয়** (রেজিস্ট্রেশনের তারিখ পরে ঠিক করলে সাথে সাথে বদলায়)।

// ফর্মের লেখা → 'Y-m-d' অথবা null (খালি / অবৈধ / ভবিষ্যৎ / 30 বছরের বেশি পুরনো)
/**
 * 📅 জন্ম তারিখের দিন/মাস/বছর ড্রপডাউন (অডিট U4) — `<input type="date" data-dob-select>`
 * ঘরগুলোকে বদলায় (assets/js/dob-select.js)। পাতায় একবারই বসে (static)।
 */
function dob_select_script(): string
{
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;
    $v = @filemtime(dirname(__DIR__) . '/assets/js/dob-select.js') ?: '1';
    return '<script src="assets/js/dob-select.js?v=' . e((string) $v) . '"></script>';
}

function signup_dob_clean($raw): ?string
{
    $raw = trim((string) $raw);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return null;
    }
    $ts = strtotime($raw);
    if ($ts === false || $ts > time() || $ts < strtotime('-30 years')) {
        return null;
    }
    return $raw;
}

// রায়: 'match' | 'mismatch' | 'nodata' (রেজিস্ট্রেশনে তারিখই নেই) | 'none' (আবেদনকারী দেননি)
// $regDobs = ঐ ফোনের রেজিস্ট্রেশনগুলোর date_of_birth (যেকোনো একটার সাথে মিললেই match — একাধিক সন্তান থাকতে পারে)
function signup_dob_verdict(?string $given, array $regDobs): string
{
    $given = substr(trim((string) $given), 0, 10);
    if ($given === '' || $given === '0000-00-00') {
        return 'none';
    }
    $known = [];
    foreach ($regDobs as $d) {
        $d = substr(trim((string) $d), 0, 10);
        if ($d !== '' && $d !== '0000-00-00') {
            $known[$d] = true;
        }
    }
    if (!$known) {
        return 'nodata';
    }
    return isset($known[$given]) ? 'match' : 'mismatch';
}

/**
 * 👪 অভিভাবক অ্যাকাউন্ট অটো-approve (অডিট A7, ২০২৬-১২-১০)
 * সুইচ settings `user_auto_approve` === '1' (ডিফল্ট বন্ধ)। দুটো শর্তই লাগে:
 *   (১) এই ফোনে অন্তত একটা confirmed/shipped/delivered রেজিস্ট্রেশন,
 *   (২) দেওয়া জন্ম তারিখ ঐ কনফার্মড রেজিস্ট্রেশনগুলোর কোনোটার সাথে হুবহু মেলে।
 * 🔴 শুধু এইমাত্র বসানো `pending` সারি ছোঁয় (blocked/rejected কখনো নয়)। approved_by = 0
 *    (অ্যাডমিনের id ১ থেকে শুরু, তাই ০ = "🤖 অটো" চিহ্ন; FK নেই)। মিল না হলে কিছুই বলা হয় না।
 * ফেরে true = এখনই চালু হলো।
 */
function user_auto_approve_try(PDO $db, string $phone, ?string $dob): bool
{
    if ((string) get_setting('user_auto_approve') !== '1' || $dob === null || $dob === '') {
        return false;
    }
    try {
        $st = $db->prepare("SELECT date_of_birth FROM registrations
                            WHERE phone = :p AND status IN ('confirmed','shipped','delivered')");
        $st->execute(['p' => $phone]);
        $dobs = $st->fetchAll(PDO::FETCH_COLUMN);
        if (!$dobs || signup_dob_verdict($dob, $dobs) !== 'match') {
            return false;
        }
        $up = $db->prepare("UPDATE users SET status = 'approved', approved_at = NOW(), approved_by = 0
                            WHERE phone = :p AND status = 'pending'");
        $up->execute(['p' => $phone]);
        return $up->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}



// কোর্স/ওয়ার্কশিট/প্রোডাক্ট কার্ড রেন্ডার — courses.php, worksheets.php, products.php, index.php এ ব্যবহার হয়
// AI Master Bangladesh সাইটের মতো প্রাইসিং-কার্ড স্টাইল: প্রমিনেন্ট দাম, ✓ ফিচার লিস্ট, ফুল-উইডথ CTA
// ─────────────────────────────────────────────────────────────────────────────
// 🔎 কোনো কলাম DB-তে আছে কিনা (২০২৬-০৯-২৭) — মাইগ্রেশনের আগেও কোড যেন না ভাঙে।
//
// এই প্রজেক্টে ফাইল আগে ডিপ্লয় হয়, SQL মাইগ্রেশন ইউজার পরে phpMyAdmin-এ চালান —
// তাই "কলামটা এখনো নেই" অবস্থাটা স্বাভাবিক, ব্যতিক্রম নয়। চেকটা আগে
// `admin/course-batches.php`-এ হাতে লেখা ছিল, এখন শেয়ার্ড।
//
// 🔴 টেবিল/কলামের নাম **সবসময় কোডে লেখা ধ্রুবক** — কখনো GET/POST থেকে নয়
//    (নামদুটো সরাসরি SQL-এ বসে, প্রিপেয়ার করা যায় না)।
// 🔴 `SHOW COLUMNS` নয়, `SELECT <col> … LIMIT 0` — MySQL ও SQLite দুটোতেই চলে
//    (isolated টেস্টের কপি SQLite-এ চলে), আর কোনো সারি পড়ে না বলে খরচও নেই।
// ফল স্ট্যাটিক ক্যাশে — এক রিকোয়েস্টে একবারই কোয়েরি হয়।
//
// 🔎 `db_has_table()` একই জিনিসের টেবিল-সংস্করণ (২০২৬-১০-১৫, "🩺 সিস্টেম চেক"
//    পাতার জন্য) — একই তিনটা নিয়ম মানে: নাম কোডে লেখা ধ্রুবক, `SHOW TABLES` নয়,
//    ফল স্ট্যাটিক ক্যাশড।
function db_has_table(?PDO $db, string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }
    try {
        ($db ?: get_db())->query("SELECT 1 FROM `$table` LIMIT 0");
        return $cache[$table] = true;
    } catch (Throwable $e) {
        return $cache[$table] = false;
    }
}

function db_has_column(?PDO $db, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    try {
        ($db ?: get_db())->query("SELECT `$column` FROM `$table` LIMIT 0");
        return $cache[$key] = true;
    } catch (Throwable $e) {
        return $cache[$key] = false;
    }
}

// ─── শিক্ষার্থীর রিপোর্ট কার্ড / ফলাফল (2026-10-26) ───────────────────────────
// অ্যাডমিন PDF রিপোর্ট আপলোড করেন, অভিভাবক লগইন করে নিজের মোবাইলেরটা দেখেন।
// 🔑 মোবাইল canonical রূপে (`01XXXXXXXXX`) সেভ ও মেলানো হয় — তাই plain equality
//    চলে (REGEXP_REPLACE লাগে না, index কাজে লাগে, MySQL ও SQLite দুটোতেই চলে)।

// student_reports টেবিল আছে কিনা (মাইগ্রেশনের আগে চুপচাপ বাদ দেওয়ার গার্ড)
function report_reports_ready(?PDO $db = null): bool
{
    return db_has_table($db, 'student_reports');
}

// PDF রাখার ফোল্ডার — db_backup_dir()-এর হুবহু প্যাটার্ন: mkdir + deny-all .htaccess
// (সরাসরি URL দিয়ে খোলা যাবে না — রিপোর্ট কার্ডে শিশুর নাম/ফল থাকে, প্রাইভেট) + index.html।
function report_upload_dir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'reports';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @chmod($dir, 0755);
    }
    $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nDeny from all\n");
    }
    if (!is_file($dir . DIRECTORY_SEPARATOR . 'index.html')) {
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'index.html', '');
    }
    return $dir;
}

// এক অভিভাবকের (ফোন ধরে) সব রিপোর্ট — নতুন আগে। মাইগ্রেশনের আগে/ব্যর্থ হলে [] (পেজ ভাঙে না)।
function report_fetch_for_phone(?PDO $db, string $phone): array
{
    $canon = bd_phone_canonical($phone);
    if ($canon === '') { return []; }
    try {
        $db = $db ?: get_db();
        $stmt = $db->prepare(
            'SELECT id, student_name, title, item_title, batch, file_name, created_at
             FROM student_reports WHERE phone = :p ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute(['p' => $canon]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

// সেভ করা file_path (`uploads/reports/xxx.pdf`) → ডিস্কের absolute পাথ, কিন্তু realpath
// দিয়ে যাচাই করে সেটা সত্যিই uploads/reports/-এর ভেতরে কিনা (path-traversal গার্ড)।
// বাইরে/অস্তিত্বহীন হলে খালি স্ট্রিং।
function report_pdf_abs_path(string $filePath): string
{
    $base = realpath(report_upload_dir());
    $abs  = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['\\', '..'], ['/', ''], $filePath));
    if ($base === false || $abs === false) { return ''; }
    if (strncmp($abs, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) !== 0) { return ''; }
    return is_file($abs) ? $abs : '';
}

// ─────────────────────────────────────────────────────────────────────────────
// ✂️ কার্ড/তালিকায় দেখানোর জন্য বিবরণের সংক্ষিপ্ত রূপ (২০২৬-০৯-২৭)
//
// আগে `mb_strimwidth($desc, 0, 90, '...')` ছিল — ওটা **ঠিক ৯০ প্রস্থে কাঁচি চালায়**,
// শব্দ বা বাক্য কোথায় শেষ হলো দেখে না। ফলে কার্ডে "…আরবি ভাষার সঙ্গে ত..." /
// "…কোর্স শেষ..." জাতীয় আধখানা শব্দ দেখাচ্ছিল (ইউজারের স্ক্রিনশটে ধরা)।
//
// এখন দুই ধাপ:
//   (১) সীমার ভেতরে কোনো **বাক্য-শেষ** (। ? ! .) থাকলে সেখানেই থামি — লাইনটা পুরো শেষ হয়,
//       কোনো "…"-ও লাগে না।
//   (২) না থাকলে অন্তত **শব্দের মাঝখানে কাটি না** — শেষ স্পেস পর্যন্ত পিছিয়ে এসে "…"।
//
// 🔴 বাক্য-শেষ ধরা হয় শুধু তখনই যখন তার পরে স্পেস/শেষ — নাহলে "বয়স: ৩.৫ বছর"-এর
//    দশমিক বিন্দুতেই থেমে যেত ("৩." )।
// 🔴 `rtrim()`-এর চরিত্র-তালিকায় কখনো মাল্টিবাইট অক্ষর (।, —) দেবেন না — ওটা
//    বাইট ধরে ছাঁটে, বাংলা অক্ষর ভেঙে mojibake হয়ে যাবে। শুধু ASCII।
// 🔴 অর্ধেকের কম জায়গায় বাক্য/শব্দ শেষ হলে পিছিয়ে আসি না (নাহলে গ্রিডে কোনো কার্ডে
//    এক-দুই শব্দ, কোনোটায় তিন লাইন — দেখতে এলোমেলো লাগত)।
// ─────────────────────────────────────────────────────────────────────────────
function text_excerpt(?string $text, int $maxChars = 110): string
{
    // নতুন লাইন/একাধিক স্পেস এক স্পেসে — কার্ডে বিবরণ এক অনুচ্ছেদ হিসেবেই দেখানো হয়
    $t = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $text)));
    if ($t === '' || $maxChars < 1) {
        return $t;
    }
    if (mb_strlen($t, 'UTF-8') <= $maxChars) {
        return $t;   // ছোট বিবরণে কিছুই কাটা হয় না, "…"-ও বসে না
    }

    $cut = mb_substr($t, 0, $maxChars, 'UTF-8');
    // কতটুকুর আগে পিছিয়ে আসা চলবে না (বাইটে, কারণ নিচের খোঁজাগুলো বাইট-অফসেটে)
    $minBytes = strlen(mb_substr($cut, 0, (int) ($maxChars * 0.45), 'UTF-8'));

    // (১) বাক্য-শেষ — দাঁড়ি/প্রশ্ন/বিস্ময়/ফুলস্টপ, পরে স্পেস বা লেখার শেষ
    if (preg_match_all('/(?:।|\?|!|\.)(?=\s|$)/u', $cut, $m, PREG_OFFSET_CAPTURE)) {
        $last = end($m[0]);
        if ($last[1] >= $minBytes) {
            return rtrim(substr($cut, 0, $last[1] + strlen($last[0])));
        }
    }

    // (২) শব্দ-সীমা
    $sp = strrpos($cut, ' ');
    if ($sp !== false && $sp >= $minBytes) {
        $cut = substr($cut, 0, $sp);
    }
    return rtrim($cut, " \t\n,;:-") . '…';
}

// ------------------------------------------------------------
// ⏳ ভর্তির কাউন্টডাউন — `course_batches.registration_deadline` (২০২৬-০৯-২৮)
// ------------------------------------------------------------
// 🔴 টাইমজোন ইচ্ছাকৃতভাবে **গ্লোবালি সেট করা হয়নি** (`date_default_timezone_set()`) — তাতে
// সাইটের বাকি সব তারিখ (অর্ডার/আয়/লগ/ব্যাকআপের নাম) ৬ ঘণ্টা সরে যেত। বদলে শুধু এই
// হিসাবটাই ঢাকার সময়ে বাঁধা। হোস্টিং সার্ভার সাধারণত UTC-তে চলে, তাই এটা না করলে
// অ্যাডমিনের দেওয়া "রাত ১২টা" আসলে বাংলাদেশ সময় **সকাল ৬টায়** কার্যকর হতো।
const COURSE_DEADLINE_TZ = 'Asia/Dhaka';

/** "2026-10-15 23:59:00" (ঢাকার সময়) → ইউনিক্স টাইমস্ট্যাম্প; খালি/অবৈধ হলে null */
function course_deadline_ts($raw): ?int
{
    $raw = trim((string) ($raw ?? ''));
    // খালি, MySQL-এর zero-date, বা '0' — কিছুই সেট করা নেই ধরে নেওয়া হয়
    if ($raw === '' || $raw === '0' || strncmp($raw, '0000', 4) === 0) {
        return null;
    }
    $raw = str_replace('T', ' ', $raw);   // datetime-local ইনপুট "Y-m-dTH:i" ফরম্যাটে পাঠায়
    try {
        $dt = new DateTime($raw, new DateTimeZone(COURSE_DEADLINE_TZ));
    } catch (Exception $e) {
        return null;   // আজেবাজে মান সেভ থাকলেও পেজ ভাঙবে না — ডেডলাইন নেই ধরে নেওয়া হয়
    }
    return $dt->getTimestamp();
}

/**
 * অ্যাডমিন ফর্মের datetime-local মান ("2026-10-15T23:59") → DB-তে সেভ করার "Y-m-d H:i:s";
 * খালি/অবৈধ হলে **null** (কলামটা NULL, অর্থাৎ কোনো ডেডলাইন নেই)।
 * 🔴 কাঁচা POST মান সরাসরি DATETIME কলামে দেবেন না — 'T' সেপারেটর নিয়ে MySQL গোলমাল করে।
 */
function course_deadline_sql($raw): ?string
{
    $ts = course_deadline_ts($raw);
    if ($ts === null) {
        return null;
    }
    $dt = new DateTime('@' . $ts);
    $dt->setTimezone(new DateTimeZone(COURSE_DEADLINE_TZ));
    return $dt->format('Y-m-d H:i:s');
}

/**
 * অ্যাডমিনে দেখানোর জন্য ("15 Oct 2026, 11:59 pm")।
 * 🔴 সাধারণ `date()` ব্যবহার করবেন না — সার্ভার UTC-তে চললে ৬ ঘণ্টা কম দেখাবে।
 */
function course_deadline_display(?int $ts): string
{
    if ($ts === null) {
        return '';
    }
    $dt = new DateTime('@' . $ts);
    $dt->setTimezone(new DateTimeZone(COURSE_DEADLINE_TZ));
    return $dt->format('d M Y, g:i a');
}

/** ভর্তির সময় পেরিয়ে গেছে কিনা। ডেডলাইন সেট না থাকলে **কখনো** true নয় (backward-compatible) */
function course_deadline_passed(array $item): bool
{
    $ts = course_deadline_ts($item['registration_deadline'] ?? '');
    return $ts !== null && $ts <= time();
}

/**
 * এই ব্যাচে এখন ভর্তি নেওয়া যাবে কিনা — 🔴 পাবলিক সাইটে "রেজিস্ট্রেশন খোলা?" যাচাইয়ের
 * **একমাত্র জায়গা** (কার্ড · কোর্স পাতা · বিস্তারিত · ফর্ম · সাবমিট · JSON-LD সবগুলোই এটাই ডাকে)।
 * 🔴 অ্যাডমিনের হাতের সুইচ সবসময় জেতে — ডেডলাইন শুধু **বন্ধ** করতে পারে, কখনো খুলতে পারে না।
 */
function course_reg_open(array $item): bool
{
    return !empty($item['registration_open']) && !course_deadline_passed($item);
}

// ── 🆕 সদ্য খোলা ব্যাচ (২০২৬-১১-১৯, ইউজারের চাওয়া) ─────────────────────────────
// কোর্স পাতার "চলমান কোর্স"-এ নতুন ব্যাচ আগে আসে, আর শেষ COURSE_NEW_DAYS দিনে যোগ হওয়া
// খোলা ব্যাচের কার্ডে "🆕 নতুন" ব্যাজ বসে। 🔴 ভিত্তি `course_batches.created_at` (ব্যাচটা
// সাইটে কবে যোগ হয়েছে) — পুরনো ব্যাচ আবার খুললে "নতুন" হয় না (ইচ্ছাকৃত)।
const COURSE_NEW_DAYS = 14;

function course_batch_ts(array $item): int
{
    $t = strtotime((string) ($item['created_at'] ?? ''));
    return $t ? (int) $t : 0;
}

function course_is_new(array $item): bool
{
    $t = course_batch_ts($item);
    return $t > 0 && course_reg_open($item) && $t >= time() - COURSE_NEW_DAYS * 86400;
}

/** চলমান কোর্সের ক্রম: নতুন ব্যাচ আগে (created_at, তারপর id — দুটোই বড় আগে) */
function course_sort_newest(array $rows): array
{
    usort($rows, function ($a, $b) {
        return [course_batch_ts($b), (int) $b['id']] <=> [course_batch_ts($a), (int) $a['id']];
    });
    return $rows;
}

/** কোর্স পাতার সূচি: এক কোর্সের একাধিক ব্যাচ → একটাই (প্রথমটা), চাবি = কোর্সের নাম (ছোট হাতের) */
function cix_unique(array $rows): array
{
    $out = [];
    foreach ($rows as $r) {
        $k = mb_strtolower(trim((string) ($r['title'] ?? '')));
        if ($k !== '' && !isset($out[$k])) { $out[$k] = $r; }
    }
    return $out;
}

// ── 🔜 বন্ধ কোর্সে ফি ও সময় না দেখানো (২০২৬-১১-১৯, ইউজারের চাওয়া) ──────────────
// রেজিস্ট্রেশন বন্ধ ব্যাচে আগের ব্যাচের ফি/ছাড়/মেয়াদ/সময়সূচি নতুন ব্যাচে মিলবে না, তাই
// পাবলিক সাইটে (কার্ড · বিস্তারিত পাতা · JSON-LD) আর AI-র প্রসঙ্গে ওগুলো লুকানো হয়।
// 🔴 ডেটা মোছা হয় না — আবার চালু করলে সব নিজে থেকেই ফেরে। গেট একটাই: course_reg_open()।
function course_hide_terms(array $item, string $type = 'course'): bool
{
    return $type === 'course' && !course_reg_open($item);
}

function course_closed_terms_note(): string
{
    return 'ফি ও ক্লাসের সময় নতুন ব্যাচ খোলার সময় জানানো হবে';
}

// ── 👶 বয়স অনুযায়ী কোর্স (২০২৬-১১-২৭, ২০২৬-১১-২৮-এ "বয়সের চিপ") ────────────────────
// ব্যাচে `age_min`/`age_max` (বছর, NULL = বলা নেই) — মাইগ্রেশন migrate-course-age.sql
// (+ দশমিকের জন্য migrate-course-age-half.sql)।
// চিপ = শিশুর বয়স (এক বছর করে: "6 বছর" = ৬ পূর্ণ, ৭ হয়নি) — ভাগ (3–5) নয়, তাই কোনো সীমা নিয়ে গরমিল নেই।
// 🔴 কড়া নিয়ম (ইউজারের সিদ্ধান্ত): কোর্স "a বছর" চিপে আসে শুধু যখন থেকে ≤ a < পর্যন্ত।
//    অর্থাৎ 3.5–6 কোর্স ৩ বছরের চিপে আসে না (তখনো ৩.৫ হয়নি) আর ৬-এও না (৬-এ শেষ)।
// 🔴 বয়স না দেওয়া কোর্স **সব চিপেই দেখায়** (কোনো ফিল্টারে লুকায় না)।
// 🔴 সংখ্যা English অঙ্কে (পাবলিক সাইটের নিয়ম)। মাইগ্রেশনের আগে কলাম নেই → সব null → কিছুই দেখায় না।
const COURSE_AGE_MAX = 18;

/**
 * অ্যাডমিনের লেখা → 0..18, দশমিকের এক ঘর পর্যন্ত (3.8), খালি/অবৈধ = null।
 * বাংলা অঙ্ক ও কমা-দশমিক (৩,৮) দুটোই চলে; দুই ঘর লিখলে এক ঘরে গোল হয়।
 */
function course_age_num($v): ?float
{
    $v = trim(strtr((string) $v, bn_digit_map()));
    $v = str_replace(',', '.', $v);
    if ($v === '' || !preg_match('/^\d{1,2}(\.\d{1,2})?$/', $v)) { return null; }
    $n = round((float) $v, 1);
    return $n <= COURSE_AGE_MAX ? $n : null;
}

/** 3.8 → "3.8", 4.0 → "4" */
function course_age_fmt(float $n): string
{
    return (floor($n) == $n) ? (string) (int) $n : rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
}

/** কোর্সের বয়স-সীমা [min, max] (একটা না থাকলে 0 / 18 ধরে), কিছুই না থাকলে null */
function course_age_range(array $item): ?array
{
    $lo = course_age_num($item['age_min'] ?? '');
    $hi = course_age_num($item['age_max'] ?? '');
    if ($lo === null && $hi === null) { return null; }
    $lo = $lo ?? 0.0;
    $hi = $hi ?? (float) COURSE_AGE_MAX;
    if ($lo > $hi) { [$lo, $hi] = [$hi, $lo]; }
    return [$lo, $hi];
}

/** কার্ডের লেখা: "3.5–6 বছর" / "4+ বছর" / "7 বছর পর্যন্ত" / একই হলে "5 বছর" */
function course_age_text(array $item): string
{
    $lo = course_age_num($item['age_min'] ?? '');
    $hi = course_age_num($item['age_max'] ?? '');
    if ($lo !== null && $hi !== null) {
        if ($lo > $hi) { [$lo, $hi] = [$hi, $lo]; }
        return $lo == $hi ? course_age_fmt($lo) . ' বছর' : course_age_fmt($lo) . '–' . course_age_fmt($hi) . ' বছর';
    }
    if ($lo !== null) { return course_age_fmt($lo) . '+ বছর'; }
    if ($hi !== null) { return course_age_fmt($hi) . ' বছর পর্যন্ত'; }
    return '';
}

/** DB-র age কলাম দশমিক নেয় কিনা (migrate-course-age-half.sql চলেছে কিনা) — static ক্যাশড, ব্যর্থ হলে false */
function course_age_decimal_ready(?PDO $db = null): bool
{
    static $ok = null;
    if ($ok !== null) { return $ok; }
    $db = $db ?: get_db();
    try {
        $t = $db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'course_batches' AND COLUMN_NAME = 'age_min'")->fetchColumn();
        $ok = in_array(strtolower((string) $t), ['decimal', 'float', 'double'], true);
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

/**
 * কোর্সটা কোন কোন বয়সের চিপে আসে — [3, 4, 5] (পূর্ণ বছর); বয়স না থাকলে null (= সব চিপে)।
 * নিয়ম: থেকে ≤ a < পর্যন্ত। এক বয়সের কোর্স (6–6) → [6]।
 * কোনো পূর্ণ বছর না পড়লে (যেমন 3.5–3.9) কোর্সটা যেন হারিয়ে না যায় → ঐ বছরের চিপে ([3])।
 */
function course_age_years(array $item): ?array
{
    $r = course_age_range($item);
    if ($r === null) { return null; }
    [$lo, $hi] = $r;
    if ($lo == $hi) { return [(int) floor($lo)]; }
    $out = [];
    for ($a = (int) ceil($lo); $a < $hi && $a < COURSE_AGE_MAX; $a++) { $out[] = $a; }
    return $out ?: [(int) floor($lo)];
}

/** চিপের চাবি: 'y6' — ?age=y6 */
function course_age_key(int $a): string
{
    return 'y' . $a;
}

/**
 * 🧒 আধা বছরের চিপ (২০২৬-১২-০৭, ইউজারের সিদ্ধান্ত — "৩.৫ থেকে শুরু কোর্স ৪-এ গেলে ঝামেলা")।
 * ভেতরে বয়স "অর্ধেক-একক"-এ (h = বয়স × 2): 7 = 3.5 বছর, 8 = 4 বছর। চিপ h মানে বয়স [h/2, h/2 + 0.5)।
 * নিয়ম: থেকে ≤ h/2 < পর্যন্ত — 3.5–6 কোর্স আসে 3.5, 4, 4.5, 5, 5.5-এ (3-এ নয়)।
 * 🔴 পূর্ণ বছরের চাবি আগের মতোই 'y4' (পুরনো ?age=y4 লিংক ভাঙে না), আধা বছর 'y3.5'।
 * 🔴 মেসেঞ্জারের বয়সের বোতাম (meta-growth.php) পূর্ণ বছরের course_age_years()-ই ব্যবহার করে — ওটা অপরিবর্তিত।
 */
function course_age_halves(array $item): ?array
{
    $r = course_age_range($item);
    if ($r === null) { return null; }
    [$lo, $hi] = $r;
    if ($lo == $hi) { return [(int) floor($lo * 2)]; }
    $out = [];
    for ($h = (int) ceil($lo * 2 - 1e-9); $h < $hi * 2 - 1e-9 && $h < COURSE_AGE_MAX * 2; $h++) { $out[] = $h; }
    return $out ?: [(int) floor($lo * 2)];
}

/** অর্ধেক-একক → চাবি: 8 → 'y4', 7 → 'y3.5' */
function course_age_hkey(int $h): string
{
    return 'y' . intdiv($h, 2) . ($h % 2 ? '.5' : '');
}

/** অর্ধেক-একক → চিপের লেখা: "4 বছর" / "3.5 বছর" */
function course_age_hlabel(int $h): string
{
    return intdiv($h, 2) . ($h % 2 ? '.5' : '') . ' বছর';
}

/** ?age= থেকে আসা চাবি বৈধ কিনা (হোয়াইটলিস্ট) */
function course_age_key_valid(string $k): bool
{
    return (bool) preg_match('/^y([0-9]|1[0-7])(\.5)?$/', $k);
}

/** কার্ডের মোড়কে বসানোর অ্যাট্রিবিউট — courses.php-এর ফিল্টার JS এটা পড়ে (বয়সহীন = 'all', শুধু "সব বয়স"-এ দেখায়) */
function course_age_attr(array $item): string
{
    $hs = course_age_halves($item);
    $v = $hs === null ? 'all' : implode(' ', array_map('course_age_hkey', $hs));
    return ' data-age="' . e($v) . '"';
}

/** অন্তত একটা কোর্সে বয়স দেওয়া আছে কিনা (না থাকলে চিপ-সারিই দেখানো হয় না) */
function course_age_any(array $rows): bool
{
    foreach ($rows as $r) {
        if (course_age_range($r) !== null) { return true; }
    }
    return false;
}

/**
 * কোন কোন বয়সের চিপ দেখাবে — শুধু যে বয়সে অন্তত একটা কোর্স আছে।
 * 🔴 "4+ বছর" (পর্যন্ত খালি) কোর্স 17 পর্যন্ত চিপ বানালে সারি অকারণে লম্বা হতো — তাই চিপের শেষ
 *    সীমা = বাকি কোর্সগুলোর সবচেয়ে বড় "পর্যন্ত" (কোর্সটা অবশ্য ঐ সব চিপেই থাকে)।
 */
function course_age_chip_years(array $rows): array
{
    $cap = 0;
    foreach ($rows as $r) {
        $hi = course_age_num($r['age_max'] ?? '');
        $lo = course_age_num($r['age_min'] ?? '');
        if ($hi !== null) { $cap = max($cap, (int) ceil($hi) - 1, (int) floor($lo ?? $hi)); }
        elseif ($lo !== null) { $cap = max($cap, (int) floor($lo)); }
    }
    $used = [];
    foreach ($rows as $r) {
        $ys = course_age_years($r);
        if ($ys === null) { continue; }
        foreach ($ys as $a) { if ($a <= $cap) { $used[$a] = true; } }
    }
    $used = array_keys($used);
    sort($used);
    return $used;
}

/**
 * ওয়েবসাইটের চিপ — অর্ধেক-এককে। পূর্ণ বছরের চিপ যেখানে কোর্স আছে সেখানেই; আধা বছরের চিপ (3.5)
 * শুধু তখনই যখন তার কোর্সের তালিকা আগের পূর্ণ বছরের (3) থেকে আলাদা — নাহলে একই ফলের দুটো চিপ হতো।
 * শেষ সীমা course_age_chip_years()-এর একই নিয়মে ("4+" কোর্স 17 পর্যন্ত চিপ বানায় না)।
 */
function course_age_chip_halves(array $rows): array
{
    $cap = 0;
    foreach ($rows as $r) {
        $hi = course_age_num($r['age_max'] ?? '');
        $lo = course_age_num($r['age_min'] ?? '');
        if ($hi !== null) { $cap = max($cap, (int) ceil($hi * 2 - 1e-9) - 1, (int) floor(($lo ?? $hi) * 2)); }
        elseif ($lo !== null) { $cap = max($cap, (int) floor($lo * 2)); }
    }
    $sets = [];
    foreach (array_values($rows) as $i => $r) {
        $hs = course_age_halves($r);
        if ($hs === null) { continue; }
        foreach ($hs as $h) { if ($h <= $cap) { $sets[$h][$i] = true; } }
    }
    ksort($sets);
    $out = [];
    foreach ($sets as $h => $set) {
        if ($h % 2) {
            $prev = $sets[$h - 1] ?? null;
            if ($prev !== null && array_keys($prev) == array_keys($set)) { continue; }
        }
        $out[] = (int) $h;
    }
    return $out;
}

/**
 * "আপনার সন্তানের বয়স কত?" — চিপ-সারি (আড়াআড়ি সরানো যায়, পাশে ‹ › তীর) + ড্রপডাউন।
 * $mode = 'filter' → কোর্স পাতায় (পাতার JS ছাঁকে); 'link' → হোমপেজে courses?age=… লিংক।
 * 🔴 চিপ ও ড্রপডাউন একই চাবি পাঠায় (একই data-age-pick / value) — দুটো আলাদা নিয়ম নয়।
 */
function render_age_chips(array $rows, string $mode = 'filter', string $active = ''): string
{
    if (!course_age_any($rows)) { return ''; }
    $halves = course_age_chip_halves($rows);
    if (!$halves) { return ''; }
    $mk = function (string $key, string $label) use ($mode, $active) {
        if ($mode === 'link') {
            $href = $key === '' ? 'courses' : 'courses?age=' . rawurlencode($key) . '#cix-age';
            return '<a href="' . e($href) . '" class="age-chip">' . e($label) . '</a>';
        }
        $on = $active === $key;
        return '<button type="button" class="age-chip' . ($on ? ' on' : '') . '" data-age-pick="' . e($key) . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . e($label) . '</button>';
    };
    $chips = [$mk('', 'সব বয়স')];
    $opts = '<option value="">সব বয়স</option>';
    foreach ($halves as $h) {
        $k = course_age_hkey($h);
        $lb = course_age_hlabel($h);
        $chips[] = $mk($k, $lb);
        $opts .= '<option value="' . e($k) . '"' . ($active === $k ? ' selected' : '') . '>' . e($lb) . '</option>';
    }
    $selAttr = $mode === 'link' ? ' data-age-go' : ' data-age-select';
    $html = '<div class="age-bar" id="cix-age">'
        . '<div class="age-top"><div class="age-q">👶 আপনার সন্তানের বয়স কত?</div>'
        . '<label class="age-sel-wrap"><span class="age-sr">বয়স বেছে নিন</span>'
        . '<select class="age-sel"' . $selAttr . ' aria-label="বয়স বেছে নিন">' . $opts . '</select></label></div>'
        . '<div class="age-scroll">'
        . '<button type="button" class="age-arrow age-prev" aria-label="আগের বয়স" hidden>‹</button>'
        . '<div class="age-chips" role="group" aria-label="বয়স অনুযায়ী কোর্স">' . implode('', $chips) . '</div>'
        . '<button type="button" class="age-arrow age-next" aria-label="পরের বয়স" hidden>›</button>'
        . '</div>'
        . '<p class="age-hint">চিপ সরিয়ে বা উপরের তালিকা থেকে বয়স বেছে নিন — "6 বছর" মানে ৬ পূর্ণ হয়েছে, ৭ হয়নি; "3.5 বছর" মানে সাড়ে তিন।</p>'
        . '</div>';
    return $html . age_chips_script();
}

/** চিপ-সারির তীর ও হোমপেজের ড্রপডাউন — পাতায় একবারই বসে */
function age_chips_script(): string
{
    static $done = false;
    if ($done) { return ''; }
    $done = true;
    return <<<'JS'
<script>
(function () {
    document.querySelectorAll('.age-scroll').forEach(function (wrap) {
        var row = wrap.querySelector('.age-chips');
        var prev = wrap.querySelector('.age-prev'), next = wrap.querySelector('.age-next');
        if (!row || !prev || !next) return;
        function upd() {
            var over = row.scrollWidth > row.clientWidth + 2;
            // উপচে পড়লে দুটো তীরই থাকে (শুরু/শেষে শুধু ঝাপসা) — লুকালে সারির চওড়া বদলে চিপের মাপ নড়ত
            prev.hidden = next.hidden = !over;
            prev.disabled = row.scrollLeft < 4;
            next.disabled = row.scrollLeft + row.clientWidth >= row.scrollWidth - 4;
            wrap.classList.toggle('age-over', over);
        }
        prev.addEventListener('click', function () { row.scrollBy({ left: -(row.clientWidth + 8), behavior: 'smooth' }); });
        next.addEventListener('click', function () { row.scrollBy({ left: row.clientWidth + 8, behavior: 'smooth' }); });
        row.addEventListener('scroll', upd, { passive: true });
        window.addEventListener('resize', upd);
        upd();
        var on = row.querySelector('.age-chip.on');
        if (on && on.scrollIntoView) { row.scrollLeft = on.offsetLeft - row.clientWidth / 2 + on.offsetWidth / 2; upd(); }
    });
    document.querySelectorAll('select[data-age-go]').forEach(function (s) {
        s.addEventListener('change', function () {
            location.href = s.value ? 'courses?age=' + encodeURIComponent(s.value) + '#cix-age' : 'courses';
        });
    });
})();
</script>
JS;
}

// ── 🔑 বিশেষ (গোপন) রেজিস্ট্রেশন লিংক (২০২৬-০৯-৩০, ইউজারের চাওয়া) ────────────────
//
// সাইটে ভর্তি বন্ধ, অথচ দু-একজনের রেজিস্ট্রেশন বাকি (যেমন গ্রুপে আছেন কিন্তু ফর্ম পূরণ করেননি)।
// তাঁদের এই লিংকটা পাঠালে **শুধু ঐ লিংক দিয়েই** ফর্মটা খোলে — সাইট সবার জন্য বন্ধই থাকে।
//
// 🔴 চাবিটা `settings` টেবিলে key-value হিসেবে রাখা, তাই **কোনো মাইগ্রেশন লাগে না**
//    (`admin_nav_pins_<admin_id>`-এর মতোই প্রতিষ্ঠিত প্যাটার্ন)।
// 🔴 চাবি **শুধু "ভর্তি খোলা/বন্ধ" সুইচ ও ভর্তির শেষ সময়** — এই দুটো গেটই খোলে।
//    ব্যাচ নিষ্ক্রিয় (`is_active = 0`) হলে কোনো লিংকেই কিছু খুলবে না (কোয়েরিতেই আটকায়),
//    আর CSRF/স্প্যাম/রেট-লিমিট সব গার্ড আগের মতোই বহাল থাকে।
const COURSE_REG_KEY_PREFIX = 'course_reg_key_';

function course_reg_key_name(int $batchId): string
{
    return COURSE_REG_KEY_PREFIX . $batchId;
}

/** এই ব্যাচের চালু চাবি (না থাকলে খালি স্ট্রিং = বিশেষ লিংক বন্ধ) */
function course_reg_key_get(int $batchId): string
{
    return $batchId > 0 ? trim(get_setting(course_reg_key_name($batchId))) : '';
}

/** নতুন চাবি — ১৬ হেক্স অক্ষর (আন্দাজ করা অসম্ভব, তবু লিংকটা হাতে পাঠানোর মতো ছোট) */
function course_reg_key_make(): string
{
    return bin2hex(random_bytes(8));
}

function course_reg_key_valid(int $batchId, string $given): bool
{
    $given = trim($given);
    $real  = course_reg_key_get($batchId);
    // 🔴 চাবি সেট না থাকলে কোনো মানই পাস করবে না — খালি ↔ খালি মিলে যেন সবার জন্য খুলে না যায়
    if ($given === '' || $real === '') {
        return false;
    }
    return hash_equals($real, $given);   // timing-safe তুলনা
}

/**
 * পাবলিক ফর্মটা খুলবে কিনা — সাধারণ গেট **অথবা** সঠিক বিশেষ লিংক।
 * 🔴 নিয়ম: ফর্ম দেখানো ও সাবমিট — দুই জায়গাতেই এই একটাই ফাংশন ডাকুন।
 */
function course_reg_allowed(array $item, string $key = ''): bool
{
    return course_reg_open($item) || course_reg_key_valid((int) ($item['id'] ?? 0), $key);
}

/** অ্যাডমিনকে দেখানোর/কপি করার পুরো লিংক */
function course_reg_key_url(int $batchId, string $key): string
{
    return SITE_URL . '/course-register?course_id=' . $batchId . '&k=' . rawurlencode($key);
}

/** কত সময় বাকি → "3 দিন 14 ঘণ্টা 22 মিনিট" (🔴 English অঙ্ক — পাবলিক সাইটের নিয়ম) */
function course_deadline_remaining_text(int $seconds): string
{
    if ($seconds <= 0) {
        return '';
    }
    $d = intdiv($seconds, 86400);
    $h = intdiv($seconds % 86400, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    if ($d > 0) {
        return $d . ' দিন ' . $h . ' ঘণ্টা ' . $m . ' মিনিট';
    }
    if ($h > 0) {
        return $h . ' ঘণ্টা ' . $m . ' মিনিট ' . $s . ' সেকেন্ড';
    }
    return $m . ' মিনিট ' . $s . ' সেকেন্ড';
}

/** বাকি সেকেন্ড → ['d'=>, 'h'=>, 'm'=>, 's'=>] (ঋণাত্মক হলে সব শূন্য) */
function course_deadline_parts(int $seconds): array
{
    $seconds = max(0, $seconds);
    return [
        'd' => intdiv($seconds, 86400),
        'h' => intdiv($seconds % 86400, 3600),
        'm' => intdiv($seconds % 3600, 60),
        's' => $seconds % 60,
    ];
}

/**
 * কাউন্টডাউন ঘড়ি — শুধু কোর্সে, ডেডলাইন সেট **ও** এখনো ভর্তি খোলা থাকলে।
 * দিন/ঘণ্টা/মিনিট/সেকেন্ড আলাদা বাক্সে (২০২৬-০৯-২৮ সন্ধ্যায় রিডিজাইন — আগে এক লাইনের
 * টেক্সট ছিল, ইউজার: "আরও সুন্দর করা যায় কিনা")। দিন ০ হলে ঐ বাক্সটা লুকানো থাকে।
 * `data-countdown` = **মিলিসেকেন্ড epoch**; 🔴 টাইমজোন-নিরপেক্ষ, তাই দর্শকের ফোনের ঘড়ি
 * অন্য দেশে সেট থাকলেও ঠিক সময়ই গোনে (`site-footer.php`-এর আলাদা ছোট স্ক্রিপ্ট প্রতি সেকেন্ডে আপডেট করে)।
 * 🔴 স্ক্রিন-রিডারের জন্য `aria-label`-এ পুরো বাক্য (আলগা সংখ্যাগুলো একা অর্থহীন শোনায়)।
 */
function render_countdown_html(array $item, string $type = 'course', string $size = 'sm'): string
{
    if ($type !== 'course' || !course_reg_open($item)) {
        return '';
    }
    $ts = course_deadline_ts($item['registration_deadline'] ?? '');
    if ($ts === null) {
        return '';
    }
    // 🔴 এই ফ্ল্যাগ দেখে `site-footer.php` কাউন্টডাউনের স্ক্রিপ্টটা বসায় — যে পাতায় কোনো ঘড়ি
    // নেই (ওয়ার্কশিট/প্রোডাক্ট/বন্ধ কোর্স) সেখানে স্ক্রিপ্টটাই যায় না।
    $GLOBALS['edu_has_countdown'] = true;
    $left   = $ts - time();
    $parts  = course_deadline_parts($left);
    $urgent = $left <= 86400 ? ' cd-urgent' : '';   // শেষ ২৪ ঘণ্টায় লাল + মৃদু স্পন্দন
    $cls    = $size === 'lg' ? ' cd-lg' : '';

    $boxes = '';
    foreach (['d' => 'দিন', 'h' => 'ঘণ্টা', 'm' => 'মিনিট', 's' => 'সেকেন্ড'] as $unit => $label) {
        // দিন বাকি না থাকলে ঐ বাক্সটা লুকানো (JS-ও এই ক্লাসটাই তোলে/বসায়)
        $off = ($unit === 'd' && $parts['d'] === 0) ? ' cd-off' : '';
        // 🔴 ঘণ্টা/মিনিট/সেকেন্ডে শূন্য বসানো (08) — নাহলে বাক্সের প্রস্থ বদলে নড়াচড়া করে
        $val = $unit === 'd' ? (string) $parts['d'] : str_pad((string) $parts[$unit], 2, '0', STR_PAD_LEFT);
        $boxes .= '<span class="cd-box' . $off . '" data-cd-box="' . $unit . '">'
            . '<b data-cd="' . $unit . '">' . $val . '</b><i>' . $label . '</i></span>';
    }

    return '<div class="cd-chip' . $urgent . $cls . '" data-countdown="' . ($ts * 1000) . '"'
        . ' role="timer" aria-label="ভর্তির সময় বাকি ' . e(course_deadline_remaining_text($left)) . '">'
        . '<div class="cd-head"><span aria-hidden="true">⏳</span> <span class="cd-lbl">ভর্তির সময় বাকি</span></div>'
        . '<div class="cd-boxes">' . $boxes . '</div>'
        . '</div>';
}

const CC_FEAT_MOBILE = 3;

function render_item_card(array $item, string $type): string
{
    [$grad, $solid, $tint, $deep, $border] = item_accent($type);
    $id = (int) $item['id'];

    // 📝 কার্ডে নামের নিচে যে লেখাটা দেখাবে (২০২৬-০৯-২৭)
    // অ্যাডমিন চাইলে আইটেমের "কার্ডে যা দেখাবে" ঘরটা ভরে নিজের মতো দুই লাইন লিখতে পারেন।
    // 🔴 খালি রাখলে আগের মতোই বিবরণের শুরু থেকে `text_excerpt()` নেয় — তাই পুরনো সব
    //    আইটেম অপরিবর্তিত, আর মাইগ্রেশনের আগে কী-টাই থাকে না বলে `?? ''`-ই যথেষ্ট।
    // ⚠️ নিজের লেখা হলেও এক লাইনে আনা ও লম্বা হলে ছাঁটা হয় (সীমা একটু বড়, ১৬০) —
    //    নাহলে কেউ পুরো অনুচ্ছেদ বসিয়ে দিলে কার্ডের উচ্চতা এলোমেলো হয়ে গ্রিড ভাঙত।
    $cardText = trim((string) ($item['card_excerpt'] ?? '')) !== ''
        ? text_excerpt($item['card_excerpt'], 160)
        : text_excerpt($item['description'] ?? '');

    // মেটা চিপ (কোর্স: মেয়াদ/প্রশিক্ষক · ওয়ার্কশিট: পৃষ্ঠা/লেভেল)
    $meta = '';
    $metaChip = function (string $icon, string $text) {
        return '<span class="inline-flex items-center gap-1 text-xs font-semibold text-gray-600 bg-gray-100 px-2.5 py-1 rounded-full"><i data-lucide="' . e($icon) . '" class="w-3.5 h-3.5"></i>' . e($text) . '</span>';
    };
    // মেয়াদ (যেমন "২ মাস") হাইলাইট করা চিপ — চোখে পড়ার জন্য থিম-রঙে (ধূসর না)
    $durationChip = function (string $text) use ($tint, $deep, $border) {
        return '<span class="inline-flex items-center gap-1.5 text-sm font-black px-3 py-1 rounded-full" style="background:' . $tint . ';color:' . $deep . ';border:1px solid ' . $border . ';"><i data-lucide="clock" class="w-4 h-4"></i>' . e($text) . '</span>';
    };
    if ($type === 'course') {
        if (!empty($item['duration']) && !course_hide_terms($item)) $meta .= $durationChip($item['duration']);
        if (!empty($item['instructor'])) $meta .= $metaChip('user', $item['instructor']);
    } elseif ($type === 'worksheet') {
        if (!empty($item['pages'])) $meta .= $metaChip('file-text', $item['pages']);
        if (!empty($item['level'])) $meta .= $metaChip('target', $item['level']);
    }

    // ফিচার চেকমার্ক লিস্ট (কোর্স/প্রোডাক্টের নিজস্ব features টেবিল থেকে, সর্বোচ্চ ১০টা)
    $features = [];
    if ($type === 'course') {
        $fs = get_db()->prepare('SELECT feature_text FROM course_features WHERE batch_id = :id ORDER BY sort_order ASC LIMIT 10');
        $fs->execute(['id' => $id]);
        $features = array_column($fs->fetchAll(), 'feature_text');
    } elseif ($type === 'product') {
        $fs = get_db()->prepare('SELECT feature_text FROM product_features WHERE product_id = :id ORDER BY sort_order ASC LIMIT 10');
        $fs->execute(['id' => $id]);
        $features = array_column($fs->fetchAll(), 'feature_text');
    }
    // 📱 ফোনে প্রথম CC_FEAT_MOBILE টা সুবিধাই দেখায় (২০২৬-১২-১০, অডিট U1) — বাকিগুলো `.cc-fx`
    //    (শুধু ছোট পর্দায় লুকানো, CSS-এ), আর নিচে "+N আরও সুবিধা" লিংক। ডেস্কটপ অপরিবর্তিত।
    $featureList = '';
    foreach ($features as $fi => $f) {
        $featureList .= '<li class="' . ($fi >= CC_FEAT_MOBILE ? 'cc-fx ' : '') . 'flex items-start gap-2 text-sm text-gray-600"><svg viewBox="0 0 24 24" fill="none" stroke="' . $solid . '" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 mt-0.5 flex-shrink-0"><polyline points="20 6 9 17 4 12"/></svg><span>' . e($f) . '</span></li>';
    }
    if (count($features) > CC_FEAT_MOBILE) {
        $featureList .= '<li class="cc-fmore"><a href="' . e(item_url($item, $type)) . '" style="color:' . $deep . '">+' . (count($features) - CC_FEAT_MOBILE) . ' আরও সুবিধা — বিস্তারিত দেখুন</a></li>';
    }
    $featuresHtml = $featureList ? '<ul class="cc-feats space-y-2 mb-5">' . $featureList . '</ul>' : '';

    $registrationClosed = $type === 'course' && !course_reg_open($item);
    $actionLabel = $registrationClosed ? 'রেজিস্ট্রেশন বন্ধ' : ($type === 'course' ? 'রেজিস্ট্রেশন করুন' : 'অর্ডার করুন');
    $actionUrl = $type === 'course' ? 'course-register?course_id=' . $id : 'register?type=' . e($type) . '&id=' . $id;
    $image = $item['image'] ?: placeholder_img();
    $closedBadge = $registrationClosed ? '<div class="card-ribbon">🔜 আসছে</div>' : '';
    // চলমান কোর্সে সবুজ "ভর্তি চলছে" ব্যাজ — এখন কোর্সের নামের পাশে (ছবিতে না, ইউজারের চাওয়া)
    $openBadge = ($type === 'course' && course_reg_open($item))
        ? '<span class="inline-flex items-center gap-1 text-xs font-bold text-green-700 bg-green-100 px-2 py-0.5 rounded-full whitespace-nowrap"><span style="width:7px;height:7px;border-radius:50%;background:#16a34a;display:inline-block;"></span> ভর্তি চলছে</span>' : '';
    // 🆕 সদ্য যোগ হওয়া খোলা ব্যাচ (course_is_new())
    if ($type === 'course' && course_is_new($item)) {
        $openBadge .= '<span class="inline-flex items-center text-xs font-bold px-2 py-0.5 rounded-full whitespace-nowrap" style="background:#fef3c7;color:#b45309;">🆕 নতুন</span>';
    }
    // 👶 বয়সের ব্যাজ (২০২৬-১১-২৭) — শুধু কোর্সে, বয়স দেওয়া থাকলে
    if ($type === 'course' && ($ageTxt = course_age_text($item)) !== '') {
        $openBadge .= '<span class="inline-flex items-center text-xs font-bold px-2 py-0.5 rounded-full whitespace-nowrap" style="background:#e0f2fe;color:#0369a1;">👶 বয়স: ' . e($ageTxt) . '</span>';
    }
    // মূল ফি + (থাকলে) দ্বিতীয় ফি — গোছানো ফি বক্স
    // 🔜 বন্ধ কোর্সে আগের ব্যাচের ফি নয়, একটা ছোট নোট (course_hide_terms())
    $feeBox = course_hide_terms($item, $type)
        ? '<p class="text-center text-sm font-semibold text-gray-600 rounded-xl px-3 py-2.5 mb-3" style="background:' . $tint . ';border:1px dashed ' . $border . ';">🗓️ ' . e(course_closed_terms_note()) . '</p>'
        : render_fee_box($item['price'] ?? '', $item['secondary_fee_label'] ?? '', $item['secondary_fee'] ?? '', $solid, $item['old_price'] ?? '');

    $ctaBtn = $registrationClosed
        ? '<a href="course-interest?course_id=' . $id . '" class="pricing-cta block w-full text-center py-3 px-4 rounded-xl font-bold text-white shadow-lg" style="background:' . $grad . '">জানিয়ে রাখুন</a>'
            . '<p class="text-center text-xs text-gray-500 mt-1.5">নতুন ব্যাচ খুললে আপনাকে জানাবো</p>'
        : ($type === 'course'
            ? '<a href="' . $actionUrl . '" class="pricing-cta block w-full text-center py-3 px-4 rounded-xl font-bold text-white shadow-lg" style="background:' . $grad . '">' . $actionLabel . '</a>'
            // 🛒 ওয়ার্কশিট/প্রোডাক্ট — ডাইরেক্ট অর্ডার নয়, কার্টে যোগ (২০২৬-১১-০৭)
            : (($type === 'product' && !empty($item['is_digital']))   // 📚 ডিজিটাল বই (২০২৬-১২-০৯)
                ? '<p class="text-center text-xs font-bold mb-1.5" style="color:#1d4ed8;">📄 PDF বই — ইমেইলে পাবেন</p>' : '')
              . cart_add_button_html($type, $id, 'কার্টে যোগ করুন', 'pricing-cta block w-full text-center py-3 px-4 rounded-xl font-bold text-white shadow-lg', 'background:' . $grad));

    // 🔴 চলমান কোর্সের কার্ডেই "আগ্রহ জানিয়ে রাখুন" (২০২৬-০৯-২৪, ইউজার: "সবাই তো বিস্তারিততে
    // নাও যেতে পারে")। কার্ড একটাই ফাংশন থেকে রেন্ডার হয় বলে **কোর্স পেজ ও হোমপেজ দুটোতেই**
    // একসাথে আসে। ⚠️ শুধু কোর্সে — ওয়ার্কশিট/প্রোডাক্টে আগ্রহ-ফর্ম নেই।
    // ⚠️ ইচ্ছাকৃতভাবে ছোট ধূসর টেক্সট, বোতাম নয় — সমান বড় করলে যিনি আজই ভর্তি হতেন
    // তিনিও ওয়েটিং লিস্টে চলে যেতে পারেন (ডিটেইল পেজেও একই নীতি)।
    // ২০২৬-০৯-২৫: এখন এটা দুই বোতামের **নিচে** বসে (আগে CTA-র ঠিক নিচে ছিল, ভিড় লাগত)।
    $interestLine = (!$registrationClosed && $type === 'course')
        ? '<p class="text-center text-xs text-gray-500 mt-2.5">এখন ভর্তি না হতে চাইলে? <a href="course-interest?course_id=' . $id . '" class="font-semibold underline" style="color:' . $deep . '">আগ্রহ জানিয়ে রাখুন</a></p>'
        : '';

    // 📸 ছবি/ভিডিও — কার্ডে আউটলাইন বোতাম, "বিস্তারিত দেখুন"-এর পাশে
    // (২০২৬-০৯-২৫, ইউজারের নিজের মকআপ)। 🔴 সংখ্যা দেখানো হয় না (ইউজারের স্পষ্ট চাওয়া —
    // "৬টি ছবি" লিখলে কার্ডে ভিড় লাগে)। কার্ডে ওভারলে বসানো হয়নি — গ্রিডে ১০টা কার্ড মানে
    // ১০টা লুকানো গ্যালারি, পেজ ভারী হতো; বদলে ডিটেইল পেজের `#cm-photos` হ্যাশে পাঠানো হয়,
    // ওখানে পৌঁছেই গ্যালারি খুলে যায় (site-footer.php-এর JS)।
    // 🔴 ছবি ও ভিডিও এখন **আলাদা দুটো বোতাম** (২০২৬-০৯-২৭, ইউজার: "ভিডিওটা বিস্তারিতে গিয়ে
    //    দেখতে হয় — এটা সমস্যা, সামনে থাকা উচিত")। আগে দুটো থাকলেও কার্ডে শুধু ছবির বোতামটাই
    //    বসত, ফলে ভিডিও আছে সেটা কার্ড থেকে বোঝারই উপায় ছিল না।
    $mediaBtns = [];
    if (media_owner_valid($type)) {   // ২০২৬-০৯-২৬ থেকে ওয়ার্কশিট/প্রোডাক্টেও (আগে শুধু কোর্স)
        $mc = course_media_all_counts()[$type . ':' . $id] ?? [];
        // 🔴 লেবেল **একটাই উৎস** থেকে (`course_media_labels()`) — কার্ড আর ডিটেইল পেজে
        // হুবহু একই লেখা দেখাতে হবে (ইউজারের চাওয়া); অ্যাডমিন একবার বদলালে দুই জায়গাতেই বদলায়।
        $cmLabels = course_media_labels();
        foreach ([['photos', '#cm-photos', 'photo'], ['videos', '#cm-videos', 'video']] as [$cKey, $hash, $lKey]) {
            if ((int) ($mc[$cKey] ?? 0) > 0) {
                $mediaBtns[] = '<a href="' . e(item_url($item, $type, $hash)) . '" class="cc-btn">'
                    . e($cmLabels[$lKey]) . '</a>';
            }
        }
    }
    // 🔴 "বিস্তারিত দেখুন" এখন **নিজের সারিতে পুরো চওড়া** যখন দুটো মিডিয়া বোতাম আছে
    //    (২০২৬-০৯-২৭, ইউজার: "বিস্তারিততে অনেকে ক্লিক করছে না")। তিনটা বোতাম এক সারিতে
    //    দিলে ৩২০px পর্দায় প্রতিটা ~৯০px হয়ে বাংলা লেখা কেটে যেত, আর সবচেয়ে দরকারি
    //    বোতামটাই সবচেয়ে ছোট হতো। এক-সারির হিসাব সার্ভারেই (`:has()`-এ ভরসা না করে)।
    $moreBtn = '<a href="' . e(item_url($item, $type)) . '" class="cc-btn cc-btn-go">বিস্তারিত দেখুন →</a>';
    if (count($mediaBtns) >= 2) {
        $cardBtns = '<div class="cc-btns" style="grid-template-columns:repeat(2,minmax(0,1fr))">'
            . implode('', $mediaBtns) . '</div>'
            . '<div class="cc-btns" style="grid-template-columns:minmax(0,1fr)">' . $moreBtn . '</div>';
    } else {
        $cardBtns = '<div class="cc-btns" style="grid-template-columns:repeat(' . (count($mediaBtns) + 1) . ',minmax(0,1fr))">'
            . implode('', $mediaBtns) . $moreBtn . '</div>';
    }

    return '
    <div class="pricing-card bg-white rounded-2xl shadow-lg overflow-hidden flex flex-col h-full" style="border:2px solid ' . $border . ';">
        <div class="relative">
            <a href="' . e(item_url($item, $type)) . '" class="cc-imglink">
                <img src="' . e($image) . '" alt="' . e($item['title']) . '" class="cc-img w-full object-cover bg-white" style="aspect-ratio:4/3;" loading="lazy">
            </a>
            ' . $closedBadge . '
        </div>
        <div class="cc-body p-5 sm:p-6 flex flex-col flex-1">
            <div class="flex items-center gap-2 flex-wrap mb-1.5">
                <h3 class="text-lg font-black text-gray-900 leading-snug"><a href="' . e(item_url($item, $type)) . '" class="cc-titlelink">' . e($item['title']) . '</a></h3>
                ' . $openBadge . '
            </div>
            <p class="cc-desc text-gray-500 text-sm mb-3 leading-relaxed">' . e($cardText) . '</p>
            ' . ($meta ? '<div class="flex flex-wrap gap-1.5 mb-4">' . $meta . '</div>' : '') . '
            ' . $featuresHtml . '
            <div class="mt-auto pt-2">
                ' . $feeBox . '
                ' . render_countdown_html($item, $type) . '
                ' . $ctaBtn . '
                ' . $cardBtns . '
                ' . $interestLine . '
            </div>
        </div>
    </div>';
}

// "নাম্বার | লেবেল" ফরম্যাটের প্রতি-লাইন টেক্সট পার্স করে [{value, label}, ...] বানায়
// (অ্যাডমিন সেটিংসে পেমেন্ট নাম্বার ও WhatsApp নাম্বার একাধিক লাইনে রাখা যায়)
function parse_payment_lines(string $raw): array
{
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $parts = explode('|', $line, 2);
        $value = trim($parts[0]);
        if ($value === '') {
            continue;
        }
        $out[] = ['value' => $value, 'label' => isset($parts[1]) ? trim($parts[1]) : ''];
    }
    return $out;
}

// পেমেন্ট চ্যানেলের প্রদর্শন-তথ্য: [বাংলা লেবেল, ব্র্যান্ড রঙ]
function payment_channel_meta(string $channel): array
{
    switch ($channel) {
        case 'bkash':    return ['বিকাশ', '#e2136e'];
        case 'nagad':    return ['নগদ', '#ec1c24'];
        case 'rocket':   return ['রকেট', '#8c3494'];
        case 'bank':     return ['ব্যাংক', '#1d4ed8'];
        case 'whatsapp': return ['WhatsApp', '#128c7e'];
        default:         return ['পেমেন্ট', '#374151'];
    }
}

// বাংলাদেশি নাম্বারকে WhatsApp-এর জন্য আন্তর্জাতিক ফরম্যাটে (দেশকোড ৮৮০ সহ) নরমালাইজ করা —
// লোকাল 01... নাম্বার WhatsApp রিজলভ করতে পারে না, ৮৮০ প্রিফিক্স দরকার (এটাই আগের বাগ ছিল)
function normalize_bd_whatsapp(string $raw): string
{
    $d = preg_replace('/[^0-9]/', '', $raw);
    if ($d === '') {
        return '';
    }
    // ৮৮০ প্রিফিক্স থাকলে সরিয়ে দিই — নিচে একই যাচাইয়ে পাঠানোর জন্য
    if (substr($d, 0, 3) === '880') {
        $d = substr($d, 3);
    } elseif ($d[0] === '0') {
        $d = substr($d, 1);     // 01... → 1...
    }
    // ⚠️ বাংলাদেশি মোবাইল সবসময় `1` দিয়ে শুরু, ঠিক ১০ ডিজিট (যেমন 1685793049)।
    // এর বাইরে হলে (টাইপো — বাড়তি/কম সংখ্যা) খালি ফেরে, যাতে ভুল নম্বরে বাটন না দেখায়।
    // (২০২৬-০৭-২১: ইউজার ভুলে ১২-ডিজিট নম্বর দিয়েছিলেন, আগে সেটা চুপচাপ পাস হয়ে "isn't on
    //  WhatsApp" এররে ঠেকত — এখন আগেই ধরা পড়ে।)
    if (!preg_match('/^1[3-9][0-9]{8}$/', $d)) {
        return '';
    }
    return '880' . $d;
}

/* ────────────────────────────────────────────────────────────────────────────
 * 🙏 থ্যাংক-ইউ কার্ডের নিচের লেখা + "সরাসরি জানান" বোতাম  (২০২৬-১০-২০)
 *
 * আগে `register-thanks.php`-এ হার্ডকোড ছিল "📞 আমাদের টিম শীঘ্রই … যোগাযোগ করবে" —
 * অ্যাডমিন বদলাতে পারতেন না, আর কথাটা বাস্তবের সাথে মিলত না (এখন অভিভাবক নিজেই
 * TrxID দিয়ে যাচাই করিয়ে নিতে পারেন, কারো ফোনের অপেক্ষা লাগে না)।
 *
 * 🔴 কোর্স ও ওয়ার্কশিট/প্রোডাক্টে **আলাদা লেখা** — একই কার্ড তিন ধরনের অর্ডারেই
 *    দেখায়, তাই "কোর্স ফি" লেখাটা প্রোডাক্ট কেনা কাউকে দেখালে ভুল হতো।
 * 🔴 ডিফল্ট লেখায় **কোনো নির্দিষ্ট বোতামের নাম নেই** — পেমেন্ট নাম্বার সেট না
 *    থাকলে/SMS-যাচাই বন্ধ থাকলে ঐ বোতামটা রেন্ডারই হয় না (`$payReady`), তখন
 *    "নিচের 💳 বোতামে TrxID দিন" লেখাটা মিথ্যা হয়ে যেত। কোন পথে জানাবেন সেটা
 *    নিচের অংশগুলো নিজেরাই বলে।
 * 🔴 `get_setting(...) ?: ডিফল্ট` — তৃতীয় প্যারামিটারে ভরসা করা যায় না (একবার
 *    খালি সেভ হলে ডিফল্ট আর ফিরত না, About পেজে এই ফাঁদে পড়া হয়েছিল)।
 *    `settings` key-value, তাই **মাইগ্রেশন লাগে না**।
 * ──────────────────────────────────────────────────────────────────────────── */
function thanks_note_defaults(): array
{
    return [
        'course' => 'শিশুর মেধা বিকাশে রেজিস্ট্রেশন করার জন্য ধন্যবাদ। 🙏 কোর্স ফি না দিয়ে থাকলে ফি পরিশোধ করে আমাদের জানিয়ে দিন — নিচে পেমেন্ট ও জানানোর সব ব্যবস্থা দেওয়া আছে।',
        'order'  => 'শিশুর মেধা বিকাশে অর্ডার করার জন্য ধন্যবাদ। 🙏 টাকা না দিয়ে থাকলে পরিশোধ করে আমাদের জানিয়ে দিন — নিচে পেমেন্ট ও জানানোর সব ব্যবস্থা দেওয়া আছে।',
    ];
}

function thanks_note_text(bool $isCourse): string
{
    $key = $isCourse ? 'course' : 'order';
    $own = trim((string) get_setting('thanks_note_' . $key));
    return $own !== '' ? $own : thanks_note_defaults()[$key];
}

/**
 * 💬 WhatsApp চ্যাটের লিংক — নম্বর `contact_whatsapp` সেটিং থেকেই (ফুটারের ভাসমান
 * বোতাম ও `pclaim_whatsapp_url()`-এর সাথে একই নম্বর)।
 * 🔴 `normalize_bd_whatsapp()` ভুল/খালি নম্বরে খালি স্ট্রিং ফেরায় — তখন কলার
 *    বোতামটাই রেন্ডার করে না (ভুল নম্বরে "isn't on WhatsApp" এরর দেখানোর চেয়ে ভালো)।
 */
function wa_chat_url(string $message = ''): string
{
    $wa = normalize_bd_whatsapp((string) get_setting('contact_whatsapp'));
    if ($wa === '') {
        return '';
    }
    return 'https://wa.me/' . $wa . ($message === '' ? '' : '?text=' . rawurlencode($message));
}

/* ────────────────────────────────────────────────────────────────────────────
 * 📋 "রেজিস্ট্রেশনের পর করণীয়" — ধাপের বাক্স  (২০২৬-১০-২২, ইউজারের চাওয়া)
 *
 * ইউজার: *"টাকা প্রেরণ করলে গ্রুপ লিংক দেয়া হবে এবং ভেরিফাই করে গ্রুপে অ্যাড করা
 * হবে, গ্রুপে যুক্ত হওয়া নিশ্চিত করবেন নিজ দায়িত্বে — সেটা না হলে ক্লাস শুরু হলে
 * ক্লাসের আপডেট পাবেন না।"*
 *
 * 🔴 **শুধু কোর্সে** দেখায় — ওয়ার্কশিট/প্রোডাক্ট অর্ডারে গ্রুপ-ক্লাসের ব্যাপারই নেই,
 *    ওখানে দেখালে লেখাটা মিথ্যা হতো (`thanks_note_text()`-এর একই নীতি)।
 * 🔴🔴 **গ্রুপের আসল লিংক এখানে কখনো দেখানো হয় না** — সেটা অ্যাডমিন টাকা যাচাই
 *      করার পরে নিজে পাঠান (গ্রুপ-লিংক থাকে `course_batches.fb_group_url`/
 *      `messenger_group_url`-এ, আর অভিভাবক সেটা **অনুমোদিত অ্যাকাউন্টে লগইন করে**
 *      `account.php`-তে দেখেন)। এই বাক্সে বসালে টাকা না দিয়েই সবাই ঢুকে যেত।
 * 🔴 ডিফল্ট লেখায় **কোনো নির্দিষ্ট বোতামের নাম নেই** — পেমেন্ট নাম্বার সেট না থাকলে
 *    💳 বোতামটা রেন্ডারই হয় না, তখন "উপরের 💳 বোতামে TrxID দিন" মিথ্যা হয়ে যেত
 *    (`thanks_note_defaults()`-এর ঘরে একই নিয়ম লেখা আছে)।
 * 🔴 সব লেখা সেটিংস key-value-তে, তাই **মাইগ্রেশন লাগে না**।
 * ──────────────────────────────────────────────────────────────────────────── */

function after_reg_defaults(): array
{
    return [
        'steps' => "কোর্স ফি পরিশোধ করে আমাদের জানিয়ে দিন।\n"
                 . "আমরা যাচাই করে আপনাকে কোর্সের গ্রুপের লিংক পাঠিয়ে দেব।\n"
                 . "লিংক পেয়ে নিজে গ্রুপে যুক্ত হয়ে যান।",
        'warn'  => 'গ্রুপে যুক্ত হওয়া নিজ দায়িত্বে নিশ্চিত করুন — যুক্ত না হলে ক্লাস শুরু হলে ক্লাসের কোনো আপডেট পাবেন না।',
    ];
}

/** ধাপগুলো — প্রতি লাইনে একটা; খালি লাইন বাদ, সর্বোচ্চ AFTER_REG_MAX_STEPS টা */
const AFTER_REG_MAX_STEPS = 8;

function after_reg_steps(): array
{
    $raw = trim((string) get_setting('after_reg_steps')) ?: after_reg_defaults()['steps'];
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        // 🔴 সামনে বসানো "1." / "১)" / "-" ছেঁটে ফেলা হয় — নম্বর আমরা নিজেরাই বসাই,
        //    নাহলে অ্যাডমিন নম্বর লিখে দিলে "1. 1. …" হয়ে যেত
        $line = trim(preg_replace('/^\s*(?:[0-9\x{09E6}-\x{09EF}]+\s*[.)\x{0964}]|[-–—•*])\s*/u', '', (string) $line));
        if ($line !== '') {
            $out[] = $line;
        }
        if (count($out) >= AFTER_REG_MAX_STEPS) {
            break;
        }
    }
    return $out;
}

function after_reg_warn_text(): string
{
    return trim((string) get_setting('after_reg_warn')) ?: after_reg_defaults()['warn'];
}

/**
 * বাক্সটার মার্কআপ। স্টাইল `.ars-*` **সাধারণ CSS-এ** (`assets/css/style.css`) —
 * Tailwind রিবিল্ড লাগে না। 🔴 নম্বর **নিজে বসানো হয়, `<ol>`-এর কাউন্টার নয়**
 * (পাবলিক সাইটে সংখ্যা সবসময় English অঙ্কে — ব্রাউজারের নিজের কাউন্টারে ভরসা নেই)।
 */
function after_reg_steps_html(bool $isCourse): string
{
    if (!$isCourse || (string) get_setting('after_reg_on') === '0') {
        return '';
    }
    $steps = after_reg_steps();
    if (!$steps) {
        return '';
    }
    $warn = after_reg_warn_text();

    $h  = '<div class="ars">';
    $h .= '<p class="ars-h">📋 রেজিস্ট্রেশনের পর করণীয়</p>';
    $h .= '<div class="ars-list">';
    foreach ($steps as $i => $step) {
        $h .= '<div class="ars-row"><span class="ars-n" aria-hidden="true">' . ($i + 1) . '</span>'
            . '<span class="ars-t">' . e($step) . '</span></div>';
    }
    $h .= '</div>';
    if ($warn !== '') {
        $h .= '<p class="ars-warn">⚠️ ' . e($warn) . '</p>';
    }
    $h .= '</div>';

    return $h;
}

/* ────────────────────────────────────────────────────────────────────────────
 * 📨 মেসেঞ্জার ইনবক্সের লিংক  (২০২৬-১০-২২ এ সহজ করা)
 *
 * আগে অ্যাডমিনকে পুরো `https://m.me/...` লিংকটা নিজে খুঁজে বসাতে হতো, আর
 * **কোথাও কিছু না বসালে বোতামটা আসতই না** — ইউজার জানতেনই না কী লাগবে।
 * এখন তিন পথ, উপর থেকে নিচে:
 *   ১. `contact_messenger`-এ পুরো লিংক (আগের মতোই)
 *   ২. `contact_messenger`-এ **শুধু পেজের নাম** ("kids3535")
 *   ৩. খালি থাকলে **ফেসবুক পেজের লিংক থেকে নিজে থেকেই** — কিন্তু শুধু তখনই
 *      যখন ঠিকানাটা পরিষ্কার `facebook.com/<নাম>` রূপের।
 *
 * 🔴🔴 আগের নিয়ম ছিল "কখনো অনুমান করা হয় না" — কারণ `facebook.com/profile.php?id=…`
 *      বা `/share/17vk…/` রূপের ঠিকানা থেকে বানানো লিংক ভেঙে যেত। সেই ঝুঁকিটা
 *      এখনো আছে, তাই `fb_page_username()` **শুধু একটাই পাথ-সেগমেন্ট** মানে, আর
 *      `.php` · সংরক্ষিত শব্দ (share/profile/groups/pages/people…) · নিছক সংখ্যা —
 *      সবই বাদ দেয়। অর্থাৎ অনুমান করা হয় **একমাত্র সেই রূপে যেটা নিশ্চিতভাবে কাজ করে**।
 * 🔴 হোস্ট সবসময় **`parse_url()` দিয়ে** যাচাই (`is_facebook_url()`-এর হুবহু নীতি) —
 *    `strpos` দিয়ে করলে `https://evil.com/?m.me` পাস করে যেত।
 * ──────────────────────────────────────────────────────────────────────────── */

/** ফেসবুকের পাথে যেসব শব্দ কখনো পেজের নাম নয় */
function fb_reserved_paths(): array
{
    return ['profile', 'share', 'pages', 'page', 'people', 'groups', 'group', 'watch',
            'events', 'event', 'marketplace', 'login', 'permalink', 'photo', 'photos',
            'videos', 'video', 'reel', 'reels', 'story', 'stories', 'posts', 'post',
            'media', 'home', 'gaming', 'messages', 'settings', 'help', 'about',
            'privacy', 'terms', 'search', 'notes', 'live'];
}

/** পেজের নাম হিসেবে গ্রহণযোগ্য? (ফেসবুকের নিজের নিয়ম — অক্ষর, সংখ্যা ও বিন্দু) */
function messenger_username_valid(string $name): bool
{
    $name = trim($name);
    if (!preg_match('/^[A-Za-z0-9.]{5,50}$/', $name)) {
        return false;
    }
    if (ctype_digit($name)) {
        return false;          // 🔴 নিছক আইডি — ওটা দিয়ে m.me নির্ভরযোগ্য নয়
    }
    if (strpos($name, '..') !== false) {
        return false;
    }
    return !in_array(strtolower($name), fb_reserved_paths(), true);
}

/**
 * ফেসবুক পেজের ঠিকানা থেকে পেজের নাম — **শুধু পরিষ্কার রূপে**, নাহলে খালি।
 * `facebook.com/kids3535` → `kids3535`;  `/profile.php?id=…` · `/share/17vk…/` → ''
 */
function fb_page_username(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (strpos($url, '://') === false) {
        $url = 'https://' . ltrim($url, '/');
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($host === '') {
        return '';
    }
    $okHost = false;
    foreach (['facebook.com', 'fb.com'] as $h) {
        if ($host === $h || substr($host, -strlen('.' . $h)) === '.' . $h) {
            $okHost = true;
            break;
        }
    }
    if (!$okHost) {
        return '';
    }
    $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
    // 🔴 একটাই সেগমেন্ট হতে হবে — `/share/17vk…/` বা `/people/x/123` কখনো নয়
    if ($path === '' || strpos($path, '/') !== false || stripos($path, '.php') !== false) {
        return '';
    }
    $path = rawurldecode($path);

    return messenger_username_valid($path) ? $path : '';
}

/** মেসেঞ্জারের ইনবক্স লিংক — খালি হলে বোতামটাই রেন্ডার হয় না */
function messenger_chat_url(): string
{
    $raw = trim((string) get_setting('contact_messenger'));

    if ($raw !== '') {
        // ২. শুধু পেজের নাম লেখা হয়েছে (কোনো স্ল্যাশ/কোলন নেই)
        if (strpos($raw, '/') === false && strpos($raw, ':') === false) {
            return messenger_username_valid($raw) ? 'https://m.me/' . $raw : '';
        }
        // ১. পুরো লিংক — স্কিম না লিখলেও চলে
        $try    = (strpos($raw, '://') === false) ? 'https://' . ltrim($raw, '/') : $raw;
        $scheme = strtolower((string) parse_url($try, PHP_URL_SCHEME));
        $host   = strtolower((string) parse_url($try, PHP_URL_HOST));
        if (($scheme !== 'https' && $scheme !== 'http') || $host === '') {
            return '';
        }
        foreach (['m.me', 'messenger.com', 'facebook.com', 'fb.com'] as $allowed) {
            if ($host === $allowed || substr($host, -strlen('.' . $allowed)) === '.' . $allowed) {
                return $try;
            }
        }
        return '';
    }

    // ৩. কিছু বসানো না থাকলে ফেসবুক পেজের ঠিকানা থেকে
    return messenger_auto_url();
}

/**
 * ফেসবুকের দুটো সেটিং দেখে নিজে থেকে বানানো লিংক (না পারলে খালি)।
 * 🔴 অ্যাডমিন সেটিংস পাতাতেও এটাই দেখানো হয় — "এখন কোনটা কাজ করছে" বোঝাতে।
 */
function messenger_auto_url(): string
{
    foreach (['facebook_page_url', 'social_facebook'] as $key) {
        $name = fb_page_username((string) get_setting($key));
        if ($name !== '') {
            return 'https://m.me/' . $name;
        }
    }
    return '';
}

/**
 * 👍 "পেইজটি ফলো করুন" বক্স (২০২৬-১২-০৭; ২০২৬-১২-০৮ থেকে ফেসবুকের iframe ছাড়া) —
 * লোগো + সাইটের নাম + "ফলো করুন" বোতাম, পুরো কার্ড এক ট্যাপে ফেসবুক পেইজ খোলে
 * (মোবাইলে ফেসবুক অ্যাপে)। বসে রেজিস্ট্রেশনের পরের পাতায় ও অভিভাবকের অ্যাকাউন্ট পাতায়।
 * সুইচ `fb_follow_on` (শুধু '0' = বন্ধ)।
 */
/** 👍 হোমপেজ হিরোর চার বোতামের নিচে ছোট "ফেসবুক পেইজ ফলো করুন" বোতাম (২০২৬-১২-০৮) — একই সুইচ ও পেজ। */
function fb_follow_hero_html(): string
{
    if (get_setting('fb_follow_on') === '0') {
        return '';
    }
    $url = fb_follow_page_url();
    if ($url === '') {
        return '';
    }
    return '<div class="hb-fbwrap"><a class="hb-fb" href="' . e($url) . '" target="_blank" rel="noopener noreferrer">'
        . '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z"/></svg>'
        . '<span>ফেসবুক পেইজ ফলো করুন</span></a></div>';
}

function fb_follow_page_url(): string
{
    foreach (['facebook_page_url', 'social_facebook'] as $key) {
        $u = trim((string) get_setting($key));
        if ($u !== '' && is_facebook_url($u)) {
            return $u;
        }
    }
    return '';
}

function fb_follow_box_html(): string
{
    if (get_setting('fb_follow_on') === '0') {
        return '';
    }
    $url = fb_follow_page_url();
    if ($url === '') {
        return '';
    }
    $text = get_setting('fb_follow_text') ?: 'নতুন কোর্স, ক্লাসের খবর ও নোটিশ সবার আগে পেতে আমাদের ফেসবুক পেইজটি ফলো করে রাখুন।';
    $site = (string) (get_setting('site_name') ?: 'আমাদের পেইজ');
    $logo = (string) get_setting('logo_path');
    $ic = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z"/></svg>';
    // 🔴 ফেসবুকের page-plugin iframe ইচ্ছাকৃতভাবে নেই (২০২৬-১২-০৮) — অনেক ফোনে ফাঁকা সাদা
    //    জায়গা দেখাত (ফেসবুক কনটেন্ট দেয়নি)। নিজের কার্ড: লোগো + নাম + এক ট্যাপে পেইজ।
    return '<div class="fbf no-print">'
        . '<p class="fbf-h">👍 আমাদের ফেসবুক পেইজ ফলো করুন</p>'
        . '<p class="fbf-t">' . e($text) . '</p>'
        . '<a class="fbf-card" href="' . e($url) . '" target="_blank" rel="noopener noreferrer">'
        . ($logo !== '' ? '<img class="fbf-logo" src="' . e($logo) . '" alt="" loading="lazy" onerror="this.style.visibility=\'hidden\'">' : '<span class="fbf-logo fbf-logo-ic">' . $ic . '</span>')
        . '<span class="fbf-name">' . e($site) . '<small>Facebook Page</small></span>'
        . '<span class="fbf-btn">' . $ic . 'ফলো করুন</span>'
        . '</a>'
        . '</div>';
}

/* ────────────────────────────────────────────────────────────────────────────
 * 💬📱 "কোন নম্বর থেকে টাকা পাঠিয়েছেন?" — WhatsApp-এর বার্তায় নম্বরটা বসানো
 *      (২০২৬-১০-২১, ইউজারের চাওয়া)
 *
 * সমস্যা: অভিভাবক যে WhatsApp থেকে জানান আর যে bKash/নগদ/ব্যাংক অ্যাকাউন্ট থেকে
 * টাকা পাঠান — দুটো প্রায়ই আলাদা (বাবার bKash, দোকানের নম্বর, আত্মীয়ের অ্যাকাউন্ট)।
 * আগের বার্তায় শুধু রেজিস্ট্রেশনের নম্বরটা যেত, তাই অ্যাডমিন SMS-এর তালিকায়
 * "কোন টাকাটা এঁর" সেটা মেলাতেই পারতেন না।
 *
 * 🔴🔴 **স্ক্রিনশট আগে থেকে জুড়ে দেওয়া অসম্ভব** — `wa.me/?text=` শুধু **লেখা** নেয়
 *      (এটা WhatsApp-এর সীমা, আমাদের কোডের নয়)। তাই ইঙ্গিতে স্পষ্ট করে বলা হয়
 *      WhatsApp খোলার পর 📎 দিয়ে ছবিটা যোগ করতে। **বার্তায় "স্ক্রিনশট পাঠালাম"
 *      জাতীয় কিছু লিখবেন না** — মিথ্যা হয়ে যাবে।
 *
 * 🔴 ঘরটা **ঐচ্ছিক ও সম্পূর্ণ ব্রাউজারে** — কিছুই সংরক্ষণ হয় না, তাই **মাইগ্রেশন
 *    লাগে না** (`payment_claims`-এ এই নামে ঘর নেই, বানানোও হয়নি; আসল পাঠানো
 *    নম্বরটা অ্যাডমিন SMS থেকেই দেখেন — `payment_sms.sender_number`)।
 * 🔴 JS না চললেও বোতাম আগের মতোই কাজ করে — মূল বার্তা `href`-এ আগে থেকেই আছে,
 *    JS শুধু একটা লাইন **যোগ** করে (প্রগ্রেসিভ এনহ্যান্সমেন্ট)।
 * ──────────────────────────────────────────────────────────────────────────── */

/** বার্তায় যে লেখাটা বসে — 🔴 একটাই জায়গা, নাহলে দুই পাতায় দুই রকম হয়ে যেত */
function wa_sender_prefix(): string
{
    return 'যে নম্বর/অ্যাকাউন্ট থেকে টাকা পাঠিয়েছি: ';
}

/**
 * WhatsApp `<a>`-তে বসানোর অ্যাট্রিবিউট। কলার `href`-এ যে URL দিচ্ছে **ঠিক সেটাই**
 * এখানেও পাস করে — নম্বর ও মূল বার্তা দুটোই ওখান থেকে তোলা হয়, তাই লিংক আর
 * JS-এর বার্তা আলাদা হয়ে যাওয়ার উপায় নেই।
 *
 * 🔴 মূল বার্তাটা **percent-encoded রূপেই** রাখা হয় (`data-wa-base`) — কাঁচা লেখায়
 *    newline থাকে, অ্যাট্রিবিউটে নিউলাইন রাখার ঝুঁকি নেওয়ার দরকার নেই।
 * 🔴 নম্বর না পাওয়া গেলে খালি স্ট্রিং — তখন কলার ঘরটাই রেন্ডার করে না।
 */
function wa_sender_attrs(string $anchorId, string $waUrl): string
{
    if ($anchorId === '' || $waUrl === '') {
        return '';
    }
    $num = preg_replace('/[^0-9]/', '', (string) parse_url($waUrl, PHP_URL_PATH));
    if ($num === '') {
        return '';
    }
    $qs = [];
    parse_str((string) parse_url($waUrl, PHP_URL_QUERY), $qs);

    return ' id="' . e($anchorId) . '"'
        . ' data-wa-num="' . e($num) . '"'
        . ' data-wa-base="' . e(rawurlencode((string) ($qs['text'] ?? ''))) . '"';
}

/** ঐচ্ছিক ঘরটার মার্কআপ — স্টাইল `.wa-send*` **সাধারণ CSS-এ** (Tailwind রিবিল্ড লাগে না) */
function wa_sender_box_html(string $anchorId): string
{
    if ($anchorId === '') {
        return '';
    }
    $id = $anchorId . '-num';

    return '<div class="wa-send">'
        . '<label class="wa-send-l" for="' . e($id) . '">কোন নম্বর থেকে টাকা পাঠিয়েছেন? <span>(ঐচ্ছিক)</span></label>'
        . '<input type="text" id="' . e($id) . '" class="wa-send-i" inputmode="numeric" maxlength="40"'
        . ' autocomplete="off" placeholder="01XXXXXXXXX"'
        . ' data-wa-sender="' . e($anchorId) . '" data-wa-prefix="' . e(wa_sender_prefix()) . '">'
        /* 🔴 ইঙ্গিতটা ইচ্ছাকৃতভাবে ছোট — আগে ৩ বাক্যে ৪ লাইন হতো, পাতা নিচে নামত।
         * 🔴 স্ক্রিনশটের কথাটা বাদ দেবেন না — `wa.me/?text=` শুধু **লেখা** নেয়, ছবি
         *    আগে থেকে জুড়ে দেওয়া অসম্ভব; তাই এখানে বলে দেওয়াই একমাত্র উপায়। */
        . '<p class="wa-send-h">WhatsApp নম্বর আলাদা হলেও টাকাটা মিলিয়ে নিতে পারব।'
        . ' 📎 স্ক্রিনশট দিতে চাইলে WhatsApp-এ যোগ করুন।</p>'
        . '</div>';
}

/**
 * 💬 পুরো "WhatsApp-এ জানান" ব্লক একসাথে — ঐচ্ছিক নম্বরের ঘর + বোতাম + JS।
 *
 * 🔴 তিন জায়গা এটাই ডাকে — `pay_result_box()` আর `pay.php`/`payment.php`-এর
 *    "যাচাই এখনো চালু হয়নি" শাখা (ঐ শাখায় WhatsApp-ই একমাত্র পথ, তাই নম্বরের
 *    ঘরটা ওখানে সবচেয়ে বেশি দরকার)। আলাদা করে লিখলে কোথাও ঘরটা বসানো ভুলে
 *    যাওয়ার ঝুঁকি থাকত।
 * 🔴 নম্বর/বার্তা তোলা না গেলে ঘর ও JS দুটোই বাদ যায়, বোতামটা আগের মতোই থাকে।
 */
function wa_notify_block_html(string $waUrl, string $anchorId, string $label, string $linkClass = 'pay-wa'): string
{
    if ($waUrl === '') {
        return '';
    }
    $attrs = wa_sender_attrs($anchorId, $waUrl);

    $h  = ($attrs !== '') ? wa_sender_box_html($anchorId) : '';
    $h .= '<a href="' . e($waUrl) . '"' . $attrs . ' target="_blank" rel="noopener"'
        . ' class="' . e($linkClass) . '">' . e($label) . '</a>';
    if ($attrs !== '') {
        $h .= wa_sender_scripts();
    }
    return $h;
}

/**
 * 🔴 এক পাতায় একবারই — static গার্ড (দুই জায়গা থেকে ডাকা হয়)।
 * 🔴 স্ক্রিপ্টটা ইচ্ছাকৃতভাবে `site-footer.php`-এর বড় ব্লকের **বাইরে** — ওখানে কিছু
 *    ভাঙলে আইকন/মেনু/গ্যালারি সব একসাথে মরে (`eduIcons()` নিয়ম)।
 */
function wa_sender_scripts(): string
{
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;

    return <<<'HTML'
<script>
(function () {
  function clean(v) {
    /* বাংলা অঙ্কে লিখলেও চলবে (চার্কোড ধরে, কোনো বাংলা লিটারেল ছাড়াই) */
    v = String(v || '').replace(/[০-৯]/g, function (d) {
      return String(d.charCodeAt(0) - 0x09E6);
    });
    return v.replace(/\s+/g, ' ').trim().slice(0, 40);
  }
  function sync(inp) {
    var a = document.getElementById(inp.getAttribute('data-wa-sender') || '');
    if (!a) { return; }
    var num  = a.getAttribute('data-wa-num') || '';
    var base = a.getAttribute('data-wa-base') || '';
    var v    = clean(inp.value);
    /* 🔴 base আগে থেকেই percent-encoded — শুধু শেষে একটা লাইন যোগ হয় */
    a.href = 'https://wa.me/' + num + '?text=' + base
      + (v ? '%0A' + encodeURIComponent((inp.getAttribute('data-wa-prefix') || '') + v) : '');
  }
  document.addEventListener('input', function (e) {
    var t = e.target;
    if (t && t.getAttribute && t.getAttribute('data-wa-sender')) { sync(t); }
  });
})();
</script>
HTML;
}

// রেজিস্ট্রেশন/অর্ডার সফল হওয়ার পর দেখানো পেমেন্ট বক্স — সম্পূর্ণ অ্যাডমিন-নিয়ন্ত্রিত (admin/payment-methods.php,
// payment_methods টেবিল)। $itemType+$itemId দিলে শুধু সেই আইটেমে প্রযোজ্য (scope_all=1 বা scope_items-এ থাকা)
// পেমেন্ট নাম্বার/WhatsApp দেখায়। কিছু না মিললে খালি স্ট্রিং রিটার্ন করে (কোনো বক্স দেখায় না)।
function render_payment_box(string $itemType = '', int $itemId = 0): string
{
    try {
        $rows = get_db()->query('SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    } catch (Throwable $e) {
        return ''; // টেবিল না থাকলে (পুরনো ইনস্টল) চুপচাপ কিছু দেখায় না
    }

    $token = ($itemType !== '' && $itemId > 0) ? $itemType . ':' . $itemId : '';
    $numbers = [];
    $whatsapps = [];
    foreach ($rows as $r) {
        if (!$r['scope_all']) {
            $items = json_decode($r['scope_items'] ?? '[]', true) ?: [];
            if ($token === '' || !in_array($token, $items, true)) {
                continue; // এই আইটেমে দেখাবে না
            }
        }
        if ($r['channel'] === 'whatsapp') {
            $whatsapps[] = $r;
        } else {
            $numbers[] = $r;
        }
    }
    if (!$numbers && !$whatsapps) {
        return '';
    }

    $title = get_setting('payment_title') ?: 'এখনই পেমেন্ট করতে চান?';
    $note = get_setting('payment_note') ?: '';

    $numbersHtml = '';
    foreach ($numbers as $n) {
        [$chLabel, $chColor] = payment_channel_meta($n['channel']);
        $numbersHtml .= '
        <div class="bg-white border border-gray-200 rounded-xl p-2.5">
            <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                <div class="flex items-center gap-2 min-w-0 flex-1">
                    <span class="flex-shrink-0 text-white text-xs font-bold px-2.5 py-1 rounded-lg" style="background:' . $chColor . ';">' . e($chLabel) . '</span>
                    <div class="min-w-0">
                        <p class="font-black text-gray-900 text-lg tracking-wide break-all">' . e($n['value']) . '</p>
                        ' . ($n['instruction'] ? '<p class="text-xs text-gray-500 leading-snug">' . e($n['instruction']) . '</p>' : '') . '
                    </div>
                </div>
                <button type="button" onclick="copyPaymentNumber(this, \'' . e(preg_replace('/[^0-9]/', '', $n['value'])) . '\')" class="w-full sm:w-auto flex-shrink-0 inline-flex items-center justify-center gap-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold px-3 py-2 rounded-lg text-sm">
                    <i data-lucide="copy" class="w-4 h-4"></i> <span>কপি করুন</span>
                </button>
            </div>
        </div>';
    }

    $waIcon = '<svg viewBox="0 0 24 24" fill="currentColor" class="w-5 h-5 flex-shrink-0"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.149-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51l-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.71.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.548 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>';
    $whatsappHtml = '';
    foreach ($whatsapps as $w) {
        $intl = normalize_bd_whatsapp($w['value']);
        $waUrl = 'https://wa.me/' . $intl; // canonical click-to-chat লিংক (সবচেয়ে নির্ভরযোগ্য)
        $lbl = $w['instruction'] ?: 'WhatsApp এ পাঠান';
        $whatsappHtml .= '
        <a href="' . e($waUrl) . '" target="_blank" rel="noopener" class="flex items-center justify-center gap-2 text-white font-bold py-3 px-4 rounded-xl shadow-lg" style="background:linear-gradient(135deg,#25D366 0%,#128C7E 100%);">
            ' . $waIcon . '<span class="min-w-0 break-words text-center text-sm sm:text-base">' . e($lbl) . ' — ' . e($w['value']) . '</span>
        </a>';
    }

    return '
    <div class="max-w-xl mx-auto mt-5">
        <div class="rounded-2xl p-5 sm:p-6" style="background:rgb(var(--c-tint));border:1px solid rgb(var(--c-border));">
            <h3 class="font-black text-gray-900 text-lg mb-1">' . e($title) . '</h3>
            ' . ($note ? '<p class="text-gray-500 text-sm mb-4">' . e($note) . '</p>' : '<div class="mb-4"></div>') . '
            ' . ($numbersHtml ? '<div class="space-y-2.5 mb-4">' . $numbersHtml . '</div>' : '') . '
            ' . ($whatsappHtml ? '<div class="space-y-2.5">' . $whatsappHtml . '</div>' : '') . '
        </div>
    </div>
    <script>
    function copyPaymentNumber(btn, num) {
        navigator.clipboard.writeText(num).then(function () {
            var span = btn.querySelector("span");
            var old = span ? span.textContent : "";
            if (span) span.textContent = "কপি হয়েছে ✓";
            btn.classList.add("bg-green-100", "text-green-700");
            setTimeout(function () { if (span) span.textContent = old; btn.classList.remove("bg-green-100", "text-green-700"); }, 1800);
        });
    }
    </script>';
}

// ============================================================
// 🛒 কার্ট সিস্টেম — শুধু worksheet ও product (কোর্স নয়, ২০২৬-১১-০৭)
//
// ইউজারের চাওয়া: Products ও Worksheet-এ ডাইরেক্ট অর্ডার নয়, কার্ট — একজন একসাথে
// একাধিক আইটেম নিয়ে এক চেকআউটে অর্ডার করতে পারবেন। কোর্স আগের মতোই (আলাদা ফর্ম)।
//
// 🔴 কার্ট সেশনে — লগইন লাগে না (প্রোডাক্ট/ওয়ার্কশিট ক্রেতা লগইন করেন না)।
//    $_SESSION['cart'] = [ "type:id" => qty, ... ]।
// 🔴 দাম/শিরোনাম সবসময় সার্ভার থেকে (fetch_item) — সেশনে কখনো দাম রাখা হয় না,
//    তাই সেশন বিষিয়ে দিলেও দাম বদলানো যায় না।
// 🔴 চেকআউটে প্রতিটা আইটেম একটা করে registrations সারি হয় (একই order_group) —
//    আয়/কুরিয়ার/অ্যাডমিন সব আগের যন্ত্রেই চলে, নতুন টাকার কোড লেখা লাগে না।
// ============================================================
const CART_TYPES     = ['worksheet', 'product'];
const CART_MAX_QTY   = 99;   // এক আইটেমের সর্বোচ্চ পরিমাণ
const CART_MAX_LINES = 30;   // কার্টে সর্বোচ্চ ভিন্ন আইটেম

function cart_type_ok(string $type): bool
{
    return in_array($type, CART_TYPES, true);
}

function cart_key(string $type, int $id): string
{
    return $type . ':' . $id;
}

// কাঁচা সেশন-কার্ট (সবসময় অ্যারে)
function cart_raw(): array
{
    $c = $_SESSION['cart'] ?? [];
    return is_array($c) ? $c : [];
}

// হেডারের ব্যাজে দেখানোর মোট পরিমাণ (সব লাইনের qty যোগফল)
function cart_count(): int
{
    $n = 0;
    foreach (cart_raw() as $qty) {
        $n += max(0, (int) $qty);
    }
    return $n;
}

// আইটেম যোগ (আগে থাকলে পরিমাণ বাড়ায়)। সার্ভারে আইটেম সত্যিই আছে কিনা যাচাই করে।
function cart_add(string $type, int $id, int $qty = 1): bool
{
    if (!cart_type_ok($type) || $id <= 0) {
        return false;
    }
    if (!fetch_item($type, $id)) {
        return false;  // অস্তিত্বহীন/নিষ্ক্রিয় আইটেম
    }
    $c   = cart_raw();
    $k   = cart_key($type, $id);
    $cur = (int) ($c[$k] ?? 0);
    if ($cur === 0 && count($c) >= CART_MAX_LINES) {
        return false;  // নতুন লাইনের সীমা (আগে থাকা আইটেম বাড়ানো আটকায় না)
    }
    $c[$k]           = max(1, min(CART_MAX_QTY, $cur + max(1, $qty)));
    $_SESSION['cart'] = $c;
    return true;
}

// পরিমাণ সেট (০ বা কম হলে লাইনটা বাদ)
function cart_set(string $type, int $id, int $qty): void
{
    $c = cart_raw();
    $k = cart_key($type, $id);
    if ($qty <= 0) {
        unset($c[$k]);
    } else {
        $c[$k] = min(CART_MAX_QTY, $qty);
    }
    $_SESSION['cart'] = $c;
}

function cart_clear(): void
{
    unset($_SESSION['cart']);
}

// সার্ভার থেকে দাম মিলিয়ে কার্টের লাইন বানায়; মুছে ফেলা/নিষ্ক্রিয় আইটেম নীরবে বাদ
// (এবং সেশন থেকেও সরিয়ে দেয়, যাতে পরে আর না দেখায়)।
function cart_contents(): array
{
    $lines   = [];
    $c       = cart_raw();
    $changed = false;
    foreach ($c as $k => $qty) {
        $qty = (int) $qty;
        [$type, $idRaw] = array_pad(explode(':', (string) $k, 2), 2, '');
        $id = (int) $idRaw;
        if (!cart_type_ok($type) || $id <= 0 || $qty < 1) {
            unset($c[$k]);
            $changed = true;
            continue;
        }
        $item = fetch_item($type, $id);
        if (!$item) {
            unset($c[$k]);
            $changed = true;
            continue;
        }
        $qty  = min(CART_MAX_QTY, $qty);
        $unit = parse_price_to_number($item['price'] ?? '');
        $lines[] = [
            'key'        => (string) $k,
            'type'       => $type,
            'id'         => $id,
            'qty'        => $qty,
            'title'      => $item['title'] ?? '',
            'image'      => $item['image'] ?? '',
            'price_text' => $item['price'] ?? '',
            'unit'       => $unit,
            'line'       => $unit * $qty,
            // 📚 ডিজিটাল PDF বই (২০২৬-১২-০৯) — মাইগ্রেশনের আগে কলামই নেই, তাই false
            'digital'    => $type === 'product' && !empty($item['is_digital']),
        ];
    }
    if ($changed) {
        $_SESSION['cart'] = $c;
    }
    return $lines;
}

function cart_total(array $lines): float
{
    $t = 0.0;
    foreach ($lines as $l) {
        $t += (float) ($l['line'] ?? 0);
    }
    return $t;
}

// 🔴 শেয়ার্ড "কার্টে যোগ করুন" বোতাম — কার্ড · ডিটেইল · (পুরনো) register তিন জায়গায়
//    এই একটাই পথ (CLAUDE.md: একই কাজ দুই পথে নয়)। ছোট POST ফর্ম → cart-add.php, CSRF সহ।
//    GET লিংক নয় — নাহলে prefetch/crawler নীরবে কার্টে আইটেম বসাত।
function cart_add_button_html(string $type, int $id, string $label, string $btnClass, string $btnStyle = ''): string
{
    return '<form method="post" action="cart-add.php" class="cart-add-form">'
        . csrf_field()
        . '<input type="hidden" name="type" value="' . e($type) . '">'
        . '<input type="hidden" name="id" value="' . (int) $id . '">'
        . '<input type="hidden" name="qty" value="1">'
        . '<button type="submit" class="' . e($btnClass) . '"' . ($btnStyle !== '' ? ' style="' . e($btnStyle) . '"' : '') . '>'
        . '<i data-lucide="shopping-cart" class="w-5 h-5 inline-block align-text-bottom"></i> ' . e($label) . '</button>'
        . '</form>';
}

// ============================================================
// পাবলিক ফর্ম স্প্যাম-প্রোটেকশন — রেজিস্ট্রেশন/অর্ডার ফর্মে বট/স্প্যাম ঠেকানোর জন্য:
// (১) honeypot (লুকানো ফিল্ড — মানুষ দেখে না, বট পূরণ করে), (২) টাইমিং (খুব দ্রুত সাবমিট = বট),
// (৩) IP রেট-লিমিট (অল্প সময়ে বেশি সাবমিট)। phone_lookup_attempts এর মতোই প্যাটার্ন।
// ============================================================
const FORM_MAX_PER_WINDOW = 8;    // একই IP থেকে উইন্ডোতে সর্বোচ্চ সাবমিট
const FORM_WINDOW_MINUTES  = 10;
const FORM_MIN_FILL_SECONDS = 3;  // ফর্ম খোলার এত সেকেন্ডের কমে সাবমিট = বট সন্দেহ

// পাবলিক ক্লায়েন্ট IP (REMOTE_ADDR — X-Forwarded-For স্পুফযোগ্য বলে নিরাপত্তার জন্য ব্যবহার করা হয় না)
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

// honeypot + টাইমিং যাচাই — true মানে স্প্যাম (নীরবে বাতিল করা উচিত)
function is_spam_submission(array $post): bool
{
    if (trim($post['website'] ?? '') !== '') {
        return true; // honeypot ভরা = বট
    }
    $ts = (int) ($post['form_ts'] ?? 0);
    if ($ts <= 0) {
        return true; // টাইমস্ট্যাম্প নেই = সরাসরি স্ক্রিপ্টেড POST
    }
    $elapsed = time() - $ts;
    return $elapsed < FORM_MIN_FILL_SECONDS || $elapsed > 7200; // খুব দ্রুত অথবা ২ ঘণ্টার বেশি বাসি
}

// IP রেট-লিমিট চেক (form_submit_attempts টেবিল)। টেবিল না থাকলে নীরবে false (ব্লক করে না)।
function form_submit_rate_limited(PDO $db, string $ip): bool
{
    try {
        $stmt = $db->prepare('SELECT COUNT(*) c FROM form_submit_attempts WHERE ip_address = :ip AND attempted_at > (NOW() - INTERVAL :m MINUTE)');
        $stmt->bindValue('ip', $ip);
        $stmt->bindValue('m', FORM_WINDOW_MINUTES, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetch()['c'] >= FORM_MAX_PER_WINDOW;
    } catch (Throwable $e) {
        return false;
    }
}

// সফল সাবমিট রেকর্ড (রেট-লিমিটের হিসাবের জন্য) + পুরনো এন্ট্রি পরিষ্কার
function form_record_submit(PDO $db, string $ip): void
{
    try {
        $db->prepare('INSERT INTO form_submit_attempts (ip_address) VALUES (:ip)')->execute(['ip' => $ip]);
        $db->exec('DELETE FROM form_submit_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    } catch (Throwable $e) {
        // টেবিল না থাকলে চুপচাপ
    }
}

/* ════════════════════════════════════════════════════════════════════════════
 * 📞 ফোন-লুকআপ রেট-লিমিট (২০২৬-১০-০১ অডিট — গোপনীয়তা)
 *
 * `ajax-lookup-registration.php` ও `ajax-lookup-interest.php` একটা মোবাইল নম্বর
 * পেলে ঐ পরিবারের শিশুর নাম · জন্ম তারিখ · ফেসবুক নাম · বাবার মোবাইল · **ঠিকানা**
 * ফেরত দেয় (রেজিস্ট্রেশন ফর্মের অটো-ফিল)। এন্ডপয়েন্টটা পাবলিক, তাই কেউ একজন
 * অভিভাবকের নম্বর জানলে এক ক্লিকেই ঐ তথ্য পেয়ে যেতে পারত।
 *
 * 🔴 আগের নিয়ম ছিল শুধু "IP-প্রতি ১০ মিনিটে ২০টা অনুরোধ" — দুই দিকেই দুর্বল:
 *    (ক) আসল অভিভাবক নম্বরের ঘরে কয়েকবার ঢুকে-বেরোলেই কোটা পুড়ত (একই নম্বর, কোনো
 *        তথ্য ফাঁস হচ্ছে না, তবু গোনা হচ্ছিল), আর
 *    (খ) মোবাইল ডেটায় (GP/Robi) **অনেক অভিভাবক একই IP শেয়ার করেন** — তাই IP-ভিত্তিক
 *        কড়া সীমা আসল মানুষকেই আটকে দিতে পারে।
 *
 * 🔑 **এখনকার মূল ধারণা: গোনা হয় "কয়টা *ভিন্ন* নম্বর দেখা হলো", কতবার দেখা হলো তা নয়।**
 *    আসল অভিভাবক একটাই নম্বর দেখেন (যতবার খুশি, ফ্রি); স্ক্র্যাপার একটার পর একটা
 *    **ভিন্ন** নম্বর দেয় — এই একটা হিসাবই দুই দলকে নিখুঁতভাবে আলাদা করে।
 *
 * তিনটা গেট:
 *   A. **একই ব্রাউজারে** (সেশন) ৪টা ভিন্ন নম্বর — আসল অ্যান্টি-স্ক্র্যাপ গেট।
 *      🔴 হিসাবটা DB-তে নয়, **সেশনেই** রাখা — তাই (১) কোনো মাইগ্রেশন ছাড়াই চলে, আর
 *      (২) শত অভিভাবক একই মোবাইল-IP শেয়ার করলেও প্রত্যেকের নিজের সেশন, কেউ
 *      আরেকজনের কোটা খায় না (CGNAT সমস্যার আসল সমাধান এটাই)।
 *   B. **একই কানেকশনে** (IP) ১২টা ভিন্ন নম্বর — কেউ বারবার নতুন সেশন নিয়ে এলে ধরে।
 *      ১২ রাখা হয়েছে যাতে ভর্তির দিন একই অপারেটরের পেছনে থাকা আসল অভিভাবকদের ভিড়েও
 *      সীমা না ছোঁয়।
 *   C. **মোট অনুরোধ** ৪০ — নিছক flood গার্ড (একই নম্বর বারবার দিলেও এখানে গোনা হয়)।
 *
 * 🔴 ব্লক হলে কী হয়: এন্ডপয়েন্ট `found: false` + HTTP 429 ফেরায়, আর পাতার JS সেটা
 *    **নীরবে উপেক্ষা** করে — ঘরগুলো নিজে থেকে ভরে না, অভিভাবক হাতে লিখে দেন,
 *    রেজিস্ট্রেশন আগের মতোই হয়। **কখনো ফর্ম আটকায় না, টাইপ করা লেখাও হারায় না।**
 *
 * 🔴 নম্বরটা কখনো `phone_lookup_attempts`-এ জমা হয় না — শুধু তার **sha256 হ্যাশ**
 *    (`phone_lookup_hash()`)। "একই নম্বর কিনা" বোঝার জন্য হ্যাশই যথেষ্ট, আর তাতে
 *    একই PII দুই টেবিলে ছড়ায় না (group_match_runs-এর মতোই নীতি)।
 * 🔴 মাইগ্রেশনের আগে (`phone_hash` কলাম না থাকলে) গেট B চুপচাপ বাদ যায়, গেট A ও C
 *    আগের মতোই চলে — **এই ফলব্যাক সরাবেন না** (এই প্রজেক্টে ফাইল আগে ডিপ্লয় হয়,
 *    SQL পরে চলে)। মাইগ্রেশন `database/migrate-phone-lookup-hash.sql`।
 * ════════════════════════════════════════════════════════════════════════════ */
const PHONE_LOOKUP_WINDOW_MINUTES = 10;
const PHONE_LOOKUP_MAX_PER_SESSION = 4;    // একই ব্রাউজারে কয়টা **ভিন্ন** নম্বর
const PHONE_LOOKUP_MAX_PER_IP = 12;        // একই কানেকশনে কয়টা **ভিন্ন** নম্বর
const PHONE_LOOKUP_MAX_REQUESTS = 40;      // মোট অনুরোধ (flood গার্ড)
const PHONE_LOOKUP_SESSION_CAP = 60;       // সেশনে সর্বোচ্চ কত হ্যাশ রাখা হবে (স্মৃতি-গার্ড)

// নম্বরের পরিচয়-হ্যাশ — শেষ ১০ ডিজিট ধরে, তাই "01712..." আর "+88017১২..." একই গোনা হয়
function phone_lookup_hash(string $phone): string
{
    return hash('sha256', 'edu-plk|' . phone_last10($phone));
}

// সেশনে রাখা পুরনো এন্ট্রি ছেঁটে এই জানালার হ্যাশ-তালিকা ফেরায় (রেফারেন্সে, যাতে caller লিখতে পারে)
function &phone_lookup_session_store(): array
{
    if (!isset($_SESSION['plk']) || !is_array($_SESSION['plk'])) {
        $_SESSION['plk'] = [];
    }
    $cutoff = time() - (PHONE_LOOKUP_WINDOW_MINUTES * 60);
    foreach ($_SESSION['plk'] as $h => $ts) {
        if (!is_int($ts) || $ts < $cutoff) {
            unset($_SESSION['plk'][$h]);
        }
    }
    return $_SESSION['plk'];
}

/**
 * এই নম্বরটা এখন দেখতে দেওয়া যাবে কি? true = আটকান (429)।
 * 🔴 একই নম্বর আগে দেখা থাকলে কোনো গেটেই নতুন করে গোনা হয় না — শুধু flood গার্ড ছাড়া।
 */
function phone_lookup_rate_limited(PDO $db, string $ip, string $phone): bool
{
    $hash = phone_lookup_hash($phone);

    // ── গেট C: মোট অনুরোধ (একই নম্বর হলেও গোনা হয়) ──
    try {
        $stmt = $db->prepare('SELECT COUNT(*) c FROM phone_lookup_attempts WHERE ip_address = :ip AND attempted_at > (NOW() - INTERVAL :m MINUTE)');
        $stmt->bindValue('ip', $ip);
        $stmt->bindValue('m', PHONE_LOOKUP_WINDOW_MINUTES, PDO::PARAM_INT);
        $stmt->execute();
        if ((int) $stmt->fetch()['c'] >= PHONE_LOOKUP_MAX_REQUESTS) {
            return true;
        }
    } catch (Throwable $e) {
        // টেবিল না থাকলে এই গেটটা বাদ (পেজ ভাঙে না)
    }

    // ── গেট A: একই ব্রাউজারে ভিন্ন নম্বরের সংখ্যা (সেশন, মাইগ্রেশন লাগে না) ──
    $seen = &phone_lookup_session_store();
    if (!isset($seen[$hash]) && count($seen) >= PHONE_LOOKUP_MAX_PER_SESSION) {
        return true;
    }

    // ── গেট B: একই IP-তে ভিন্ন নম্বরের সংখ্যা (phone_hash কলাম থাকলে) ──
    if (db_has_column($db, 'phone_lookup_attempts', 'phone_hash')) {
        try {
            $stmt = $db->prepare(
                'SELECT COUNT(DISTINCT phone_hash) c FROM phone_lookup_attempts
                 WHERE ip_address = :ip AND phone_hash IS NOT NULL
                   AND phone_hash <> :h AND attempted_at > (NOW() - INTERVAL :m MINUTE)'
            );
            $stmt->bindValue('ip', $ip);
            $stmt->bindValue('h', $hash);
            $stmt->bindValue('m', PHONE_LOOKUP_WINDOW_MINUTES, PDO::PARAM_INT);
            $stmt->execute();
            // এই নম্বরটা বাদ দিয়ে গোনা হলো — তাই আগে দেখা নম্বর আবার দেখলে কখনো আটকায় না
            if ((int) $stmt->fetch()['c'] >= PHONE_LOOKUP_MAX_PER_IP) {
                return true;
            }
        } catch (Throwable $e) {
            // কলাম/টেবিল না থাকলে চুপচাপ বাদ
        }
    }

    return false;
}

// লুকআপটা রেকর্ড করা (হিসাবের জন্য) + পুরনো এন্ট্রি পরিষ্কার
function phone_lookup_record(PDO $db, string $ip, string $phone): void
{
    $hash = phone_lookup_hash($phone);

    $seen = &phone_lookup_session_store();
    $seen[$hash] = time();
    if (count($seen) > PHONE_LOOKUP_SESSION_CAP) {
        $seen = array_slice($seen, -PHONE_LOOKUP_SESSION_CAP, null, true);
        $_SESSION['plk'] = $seen;
    }

    try {
        if (db_has_column($db, 'phone_lookup_attempts', 'phone_hash')) {
            $db->prepare('INSERT INTO phone_lookup_attempts (ip_address, phone_hash) VALUES (:ip, :h)')
               ->execute(['ip' => $ip, 'h' => $hash]);
        } else {
            $db->prepare('INSERT INTO phone_lookup_attempts (ip_address) VALUES (:ip)')->execute(['ip' => $ip]);
        }
        $db->exec('DELETE FROM phone_lookup_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    } catch (Throwable $e) {
        // টেবিল না থাকলে চুপচাপ
    }
}

// ফর্মে বসানোর হিডেন স্প্যাম-প্রোটেকশন ফিল্ড (honeypot + রেন্ডার টাইমস্ট্যাম্প) — csrf_field() এর পাশে বসান
function spam_protection_fields(): string
{
    return '<input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;opacity:0;pointer-events:none;">'
        . '<input type="hidden" name="form_ts" value="' . time() . '">';
}

// একটা টাইপ+আইডি দিয়ে আইটেম লোড করা (courses/worksheets/products এর জন্য কমন)
function fetch_item(string $type, int $id): ?array
{
    if ($type === 'course') {
        // course_batches.id (child) — 'course_id' নামের প্যারামিটার এখনো ব্যবহার হয় কিন্তু বাস্তবে
        // এটা একটা নির্দিষ্ট ব্যাচকে বোঝায়, title parent courses টেবিল থেকে জয়েন করে আনা হয়
        $stmt = get_db()->prepare(
            'SELECT cb.*, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id WHERE cb.id = :id AND cb.is_active = 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $f = get_db()->prepare('SELECT feature_text FROM course_features WHERE batch_id = :id ORDER BY sort_order');
        $f->execute(['id' => $id]);
        $row['features'] = array_column($f->fetchAll(), 'feature_text');
        return $row;
    }

    $tableMap = ['worksheet' => 'worksheets', 'product' => 'products'];
    if (!isset($tableMap[$type])) {
        return null;
    }
    $stmt = get_db()->prepare("SELECT * FROM `{$tableMap[$type]}` WHERE id = :id AND is_active = 1");
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    if ($type === 'product') {
        $f = get_db()->prepare('SELECT feature_text FROM product_features WHERE product_id = :id ORDER BY sort_order');
        $f->execute(['id' => $id]);
        $row['features'] = array_column($f->fetchAll(), 'feature_text');
    }

    return $row;
}

// 🔗 ডিটেইল পেজের নিচে "আরও কোর্স / সম্পর্কিত আইটেম" (২০২৬-০৯-২৭) — একই `$type`-এর
// সক্রিয় আইটেম, নিজেকে বাদ দিয়ে। কার্ড আঁকা হয় বিদ্যমান `render_item_card()` দিয়েই, তাই
// দাম/ফিচার/প্রিভিউ বোতাম সবই তালিকা-পেজের মতোই দেখায়।
//
// 🔴 ক্রম: কোর্সে **একই কোর্সের অন্য ব্যাচ আগে** (এক কোর্সের দুই ব্যাচই সবচেয়ে
//    প্রাসঙ্গিক পরামর্শ), তারপর চলমান (`registration_open`) ব্যাচ, তারপর `sort_order`।
// 🔴 `$limit`/`$cid` ইচ্ছাকৃতভাবে int-কাস্ট করে সরাসরি SQL-এ বসানো — `LIMIT :n` non-emulated
//    prepare-এ স্ট্রিং গেলে সিনট্যাক্স এরর দেয়, আর ORDER BY-র ভেতরে প্লেসহোল্ডার সব
//    ড্রাইভারে এক আচরণ করে না। দুটোই কোড-নিয়ন্ত্রিত সংখ্যা, ইউজার-ইনপুট নয়।
// 🔴 পুরো ব্লক try/catch-এ — কোয়েরি ব্যর্থ হলে সেকশনটা চুপচাপ বাদ যায়, ডিটেইল পেজ ভাঙে না।
/**
 * ⭐ কোর্সের বিস্তারিত পাতার রিভিউ (U4, ২০২৬-১২-১০)। `reviews.course_id` (courses = parent)
 * দিয়ে জোড়া — তাই কোর্সের সব ব্যাচে একই রিভিউ। ঐ কোর্সের সক্রিয় রিভিউ না থাকলে
 * সাধারণ সেরা রিভিউ (রেটিং বেশি আগে) — 🔴 তখন `own = false`, আর পাতায় স্পষ্ট লেখা
 * থাকে "সব কোর্স মিলিয়ে", যাতে অন্য কোর্সের মতামত এই কোর্সের বলে মনে না হয়।
 * ব্যর্থ হলে খালি (পাতা ভাঙে না)। ফেরে ['rows' => [...], 'own' => bool]।
 */
function fetch_course_reviews(int $courseId, int $limit = 3): array
{
    $limit = max(1, min(6, $limit));
    try {
        $db = get_db();
        if ($courseId > 0) {
            $st = $db->prepare('SELECT * FROM reviews WHERE is_active = 1 AND course_id = :c
                                ORDER BY sort_order ASC, id DESC LIMIT ' . $limit);
            $st->execute(['c' => $courseId]);
            $rows = $st->fetchAll();
            if ($rows) {
                return ['rows' => $rows, 'own' => true];
            }
        }
        $rows = $db->query('SELECT * FROM reviews WHERE is_active = 1
                            ORDER BY rating DESC, sort_order ASC, id DESC LIMIT ' . $limit)->fetchAll();
        return ['rows' => $rows, 'own' => false];
    } catch (Throwable $e) {
        return ['rows' => [], 'own' => false];
    }
}

function fetch_related_items(string $type, array $item, int $limit = 3): array
{
    $id = (int) ($item['id'] ?? 0);
    if ($id < 1 || $limit < 1) {
        return [];
    }
    $limit = min($limit, 12);
    try {
        $db = get_db();
        if ($type === 'course') {
            $cid = (int) ($item['course_id'] ?? 0);
            $stmt = $db->prepare(
                'SELECT cb.*, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id
                  WHERE cb.is_active = 1 AND cb.id <> :id
                  ORDER BY CASE WHEN cb.course_id = ' . $cid . ' THEN 0 ELSE 1 END,
                           cb.registration_open DESC, cb.sort_order ASC, cb.id ASC
                  LIMIT ' . $limit
            );
            $stmt->execute(['id' => $id]);
            return $stmt->fetchAll();
        }

        // টেবিলের নাম সবসময় হোয়াইটলিস্ট থেকে (কখনো $type সরাসরি SQL-এ নয়)
        $tableMap = ['worksheet' => 'worksheets', 'product' => 'products'];
        if (!isset($tableMap[$type])) {
            return [];
        }
        $stmt = $db->prepare(
            "SELECT * FROM `{$tableMap[$type]}` WHERE is_active = 1 AND id <> :id
              ORDER BY sort_order ASC, id ASC LIMIT " . $limit
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

// অ্যাডমিন কনটেক্সটে item এর দাম/টাইটেল বের করার জন্য — fetch_item() এর মতো is_active ফিল্টার করে না,
// কারণ ডিঅ্যাক্টিভেটেড আইটেমের পুরনো রেজিস্ট্রেশনেও (income/courier হিসাবের জন্য) দাম লাগে
function get_item_details(string $type, int $itemId): ?array
{
    if ($type === 'course') {
        $stmt = get_db()->prepare(
            'SELECT c.title, cb.price FROM course_batches cb JOIN courses c ON c.id = cb.course_id WHERE cb.id = :id'
        );
        $stmt->execute(['id' => $itemId]);
        return $stmt->fetch() ?: null;
    }

    $tableMap = ['worksheet' => 'worksheets', 'product' => 'products'];
    if (!isset($tableMap[$type])) {
        return null;
    }
    $stmt = get_db()->prepare("SELECT title, price FROM `{$tableMap[$type]}` WHERE id = :id");
    $stmt->execute(['id' => $itemId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// IP অ্যাড্রেস অ্যাডমিন প্যানেলে বোঝার মতো করে দেখানো — ::1 (IPv6 loopback, লোকাল টেস্টে REMOTE_ADDR এটাই হয়)
// ও ::ffff:x.x.x.x (IPv6-mapped IPv4) ফরম্যাট সাধারণ ইউজারের কাছে বিভ্রান্তিকর লাগে
function format_ip_display(?string $ip): string
{
    if (!$ip) {
        return '-';
    }
    if ($ip === '::1') {
        return '127.0.0.1 (localhost)';
    }
    if (strpos($ip, '::ffff:') === 0) {
        return substr($ip, 7);
    }
    return $ip;
}

// প্রতিটা পাবলিক পেজ লোডে একটা ভিজিটর লগ এন্ট্রি সেভ করে (includes/site-header.php থেকে কল হয়) —
// ব্যর্থ হলেও (DB সমস্যা ইত্যাদি) নীরবে উপেক্ষা করে, পেজ লোড কখনো আটকাবে না
// ── বট/ক্রলার শনাক্তকরণ (২০২৬-০৯-২৪) ──────────────────────────────────────
// গুগল/ফেসবুক/বিং-এর ক্রলার, আপটাইম-মনিটর, curl/wget স্ক্রিপ্ট ইত্যাদি user-agent দেখে চেনা যায়।
// 🔴 প্যাটার্নে কোনো ব্যাকস্ল্যাশ/কোট রাখবেন না — একই স্ট্রিং PHP preg_match() আর MySQL REGEXP
// দুই জায়গাতেই বসে, ব্যাকস্ল্যাশ দিলে দুই ইঞ্জিনে দুই অর্থ হয়ে যায়।
function visitor_bot_pattern(): string
{
    return 'bot|crawl|spider|slurp|facebookexternalhit|preview|monitor|uptime|pingdom|curl|wget'
         . '|python|scrapy|headless|phantom|lighthouse|semrush|ahrefs|mj12|dotbot|yandex|baidu'
         . '|duckduck|archiver|feedfetch|okhttp|postman|http-client|go-http|java/|libwww|apache-httpclient';
}

// একটা user-agent বট কিনা (খালি/অনুপস্থিত UA-ও বট ধরা হয় — আসল ব্রাউজার সবসময় UA পাঠায়)
function is_bot_user_agent(?string $ua): bool
{
    $ua = trim((string) $ua);
    if ($ua === '') {
        return true;
    }
    return (bool) preg_match('~' . visitor_bot_pattern() . '~i', $ua);
}

// "আসল মানুষের ভিজিট" গোনার SQL শর্ত — ড্যাশবোর্ড ও ভিজিটর লগ দুই জায়গাতেই এটাই ব্যবহার হয়
// (গণনার নিয়ম এক জায়গায় থাকে, দুই পেজে দুই সংখ্যা দেখানোর ঝুঁকি নেই)।
// ⚠️ REGEXP কিছু পুরনো MySQL/MariaDB-তে না চললে কলার try/catch-এ সাধারণ গণনায় ফিরে যায়।
function visitor_human_sql(string $col = 'user_agent'): string
{
    return "($col IS NOT NULL AND $col <> '' AND LOWER($col) NOT REGEXP '" . visitor_bot_pattern() . "')";
}

const VISITOR_LOG_KEEP_DAYS = 180;   // ভিজিটর লগ কত দিন রাখা হবে (অ্যাডমিনের লগইন লগ ৯০, কার্যকলাপ ১৮০)

/* ────────────────────────────────────────────────────────────────────────────
 * 🔗 কোন লিংক থেকে ভর্তি এলো + রেফারেল (META-GROWTH গ-১১/১২, ২০২৬-১২-০৪)
 *
 * পাঠানো লিংকে `?ref=<চিহ্ন>` (মেসেঞ্জার/কমেন্ট/AI/WhatsApp) বা `?r=<কোড>` (অভিভাবকের রেফারেল)।
 * site-header.php প্রতিটা পাবলিক পাতায় ref_capture() ডাকে → সেশনে রাখে (শেষ চিহ্নটাই জেতে)
 * → course-register-submit.php রেজিস্ট্রেশনের ref_source-এ বসায়।
 * 🔴 চিহ্ন সবসময় হোয়াইটলিস্ট রেগেক্সে; অচেনা হলে বাদ। টাকা/ছাড় কিছুই এখানে নেই।
 * ──────────────────────────────────────────────────────────────────────────── */

/** ?ref= চিহ্ন বৈধ কিনা — ছোট হাতের অক্ষর/সংখ্যা/_/-, ১–৬০ */
function ref_valid(string $r): bool
{
    return (bool) preg_match('/^[a-z0-9_-]{1,60}$/', $r);
}

/** রেফারেল কোড বৈধ কিনা (users.ref_code) */
function ref_code_valid(string $c): bool
{
    return (bool) preg_match('/^[a-z0-9]{6,16}$/', $c);
}

/** লিংকে চিহ্ন জোড়া (?ref= বা &ref=); চিহ্ন অবৈধ হলে লিংক অপরিবর্তিত */
function ref_url(string $url, string $ref): string
{
    $ref = strtolower($ref);
    if (!ref_valid($ref)) { return $url; }
    $hash = '';
    if (($p = strpos($url, '#')) !== false) { $hash = substr($url, $p); $url = substr($url, 0, $p); }
    return $url . (str_contains($url, '?') ? '&' : '?') . 'ref=' . $ref . $hash;
}

/** ফেসবুক পোস্টের চিহ্ন: fb-<post_id> (অবৈধ অক্ষর বাদ, ৬০-এ কাটা) */
function ref_fb_post(string $postId): string
{
    $id = strtolower(preg_replace('/[^A-Za-z0-9_]/', '', $postId) ?? '');
    return $id === '' ? 'fb' : substr('fb-' . $id, 0, 60);
}

/** লিংক-চিহ্নের টেবিল আছে কিনা (migrate-reg-ref-source.sql) */
function ref_ready(?PDO $db = null): bool
{
    static $ok = null;
    if ($ok !== null) { return $ok; }
    $db = $db ?: get_db();
    return $ok = db_has_column($db, 'registrations', 'ref_source') && db_has_table($db, 'ref_visits');
}

/**
 * পাবলিক পাতায় ঢোকার সময় চিহ্ন ধরা (site-header.php থেকে)। একই সেশনে একই চিহ্নে ভিজিট একবারই গোনা হয়।
 * 🔴 অ্যাডমিনের নিজের ভিজিট গোনা হয় না। কখনো পাতা ভাঙে না (try/catch)।
 */
function ref_capture(): void
{
    $src = '';
    $r = strtolower(trim((string) ($_GET['ref'] ?? '')));
    $c = strtolower(trim((string) ($_GET['r'] ?? '')));
    if ($c !== '' && ref_code_valid($c)) { $src = 'u:' . $c; }
    elseif ($r !== '' && ref_valid($r)) { $src = $r; }
    if ($src === '' || !empty($_SESSION['admin_id'])) { return; }
    $_SESSION['ref_source'] = $src;
    $_SESSION['ref_source_at'] = time();
    if (!empty($_SESSION['ref_seen'][$src])) { return; }
    $_SESSION['ref_seen'][$src] = 1;
    try {
        $db = get_db();
        if (!ref_ready($db) || is_bot_user_agent((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) { return; }
        $db->prepare('INSERT INTO ref_visits (ref, created_at) VALUES (:r, :at)')->execute(['r' => $src, 'at' => date('Y-m-d H:i:s')]);
        if (random_int(1, 100) === 1) {
            $db->prepare('DELETE FROM ref_visits WHERE created_at < :c')->execute(['c' => date('Y-m-d H:i:s', time() - 400 * 86400)]);
        }
    } catch (Throwable $e) {}
}

/** চিহ্নের সহজ নাম (অ্যাডমিনে দেখানোর জন্য) — রিপোর্ট ও অর্ডারের তথ্য-ড্রয়ার দুটোই এটা ডাকে */
function ref_label(PDO $db, string $ref): string
{
    static $fixed = [
        'msg' => '💬 মেসেঞ্জারের উত্তর (নিয়ম/প্রস্তাব)', 'cmt' => '🗨️ কমেন্টের উত্তর (প্রস্তাব)', 'ai' => '🤖 AI-র উত্তর',
        'msg-age' => '👶 বয়সের বোতাম', 'wa-int' => '💚 আগ্রহীদের WhatsApp', 'wa-bc' => '📣 WhatsApp খবর', 'fbpost' => '✍️ AI খসড়ার পোস্ট', 'fb' => '📌 ফেসবুক পোস্ট',
    ];
    if (isset($fixed[$ref])) { return $fixed[$ref]; }
    try {
        if (str_starts_with($ref, 'fb-') && db_has_table($db, 'meta_posts')) {
            $st = $db->prepare('SELECT message FROM meta_posts WHERE LOWER(post_id) = :p');
            $st->execute(['p' => substr($ref, 3)]);
            $m = trim(preg_replace('/\s+/u', ' ', (string) ($st->fetchColumn() ?: '')) ?? '');
            return '📌 পোস্ট: ' . ($m !== '' ? (mb_strlen($m) > 60 ? mb_substr($m, 0, 60) . '…' : $m) : '#' . substr($ref, 3));
        }
        if (str_starts_with($ref, 'u:') && db_has_column($db, 'users', 'ref_code')) {
            $st = $db->prepare('SELECT full_name, phone FROM users WHERE ref_code = :c');
            $st->execute(['c' => substr($ref, 2)]);
            $u = $st->fetch();
            return '👥 রেফারেল: ' . ($u ? trim((string) $u['full_name']) . ' (' . $u['phone'] . ')' : 'অজানা অভিভাবক');
        }
    } catch (Throwable $e) {}
    return $ref;
}

/**
 * অভিভাবকের রেফারেল কোড — না থাকলে বানায় ($create)। কলাম না থাকলে খালি।
 * 🔴 কোড র‍্যান্ডম (ফোন/id থেকে নয় — অনুমান করা যাবে না)।
 */
function ref_code_for_user(PDO $db, int $userId, bool $create = true): string
{
    try {
        if ($userId < 1 || !db_has_column($db, 'users', 'ref_code')) { return ''; }
        $st = $db->prepare('SELECT ref_code FROM users WHERE id = :id');
        $st->execute(['id' => $userId]);
        $code = (string) ($st->fetchColumn() ?: '');
        if ($code !== '' || !$create) { return $code; }
        for ($i = 0; $i < 5; $i++) {
            $try = strtolower(substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(9))), 0, 8));
            if (!ref_code_valid($try)) { continue; }
            try {
                $up = $db->prepare('UPDATE users SET ref_code = :c WHERE id = :id AND ref_code IS NULL');
                $up->execute(['c' => $try, 'id' => $userId]);
                if ($up->rowCount() === 1) { return $try; }
                $st->execute(['id' => $userId]);
                return (string) ($st->fetchColumn() ?: '');
            } catch (PDOException $e) { /* একই কোড অন্য কারও — আবার চেষ্টা */ }
        }
    } catch (Throwable $e) {}
    return '';
}

/* ── 💬 আগ্রহীদের WhatsApp-এ জানানো (META-GROWTH গ-৯) — বার্তার ছাঁচ ── */

/** ডিফল্ট ছাঁচ (সেটিংস খালি থাকলে) — {নাম} {শিশুর নাম} {কোর্স} {লিংক} {শেষ সময়} */
function interest_notify_default(): string
{
    return "আসসালামু আলাইকুম {নাম} 🌸\nআপনি \"{কোর্স}\" কোর্সে আগ্রহ জানিয়েছিলেন — নতুন ব্যাচে ভর্তি শুরু হয়েছে 🎉\n"
        . "ভর্তির শেষ সময়: {শেষ সময়}\nভর্তির লিংক: {লিংক}\n\nকিছু জানতে চাইলে এখানেই লিখুন।";
}

/** ছাঁচ ভরা বার্তা। $vars: name/child/course/link/deadline */
function interest_notify_message(array $vars): string
{
    $tpl = trim((string) get_setting('interest_notify_text')) ?: interest_notify_default();
    $map = [
        '{নাম}'       => trim((string) ($vars['name'] ?? '')) ?: 'অভিভাবক',
        '{শিশুর নাম}' => trim((string) ($vars['child'] ?? '')),
        '{কোর্স}'      => trim((string) ($vars['course'] ?? '')),
        '{লিংক}'       => (string) ($vars['link'] ?? ''),
        '{শেষ সময়}'   => trim((string) ($vars['deadline'] ?? '')) ?: 'শীঘ্রই — আসন সীমিত',
    ];
    $out = strtr(str_replace(["\r\n", "\r"], "\n", $tpl), $map);
    return trim(preg_replace("/\n{3,}/", "\n\n", $out) ?? $out);
}

/** সেশনের চিহ্ন (৩০ দিনের পুরনো হলে বাদ) — রেজিস্ট্রেশন জমার সময় */
function ref_current(): string
{
    $s = (string) ($_SESSION['ref_source'] ?? '');
    if ($s === '' || (int) ($_SESSION['ref_source_at'] ?? 0) < time() - 30 * 86400) { return ''; }
    return (str_starts_with($s, 'u:') ? ref_code_valid(substr($s, 2)) : ref_valid($s)) ? $s : '';
}


function log_visitor(): void
{
    // 🔴 অ্যাডমিন প্যানেলে লগইন থাকা অবস্থায় নিজের সাইট ঘুরে দেখলে সেটা আর ভিজিট হিসেবে গোনা হয় না
    // (নাহলে কাজ করতে গিয়ে নিজের ভিজিটেই আজকের সংখ্যা ফুলে যেত)
    if (!empty($_SESSION['admin_id'])) {
        return;
    }
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $page = $_SERVER['REQUEST_URI'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $db = get_db();
        $db->prepare('INSERT INTO visitor_logs (ip_address, page_url, user_agent) VALUES (:ip, :page, :ua)')
            ->execute([
                'ip' => $ip,
                'page' => mb_substr($page, 0, 500),
                'ua' => mb_substr($ua, 0, 255),
            ]);
        // 🔴 পুরনো সারি ছাঁটাই (২০২৬-১০-০১) — এই টেবিলে **প্রতিটা পাবলিক পেজ-লোডে** একটা সারি বসে,
        //    অথচ আগে কিছুই মোছা হতো না; বছর ঘুরতে কয়েক লাখ সারি জমে শেয়ার্ড হোস্টের ডিস্ক কোটা খেত,
        //    আর ড্যাশবোর্ড/ভিজিটর-লগের COUNT(*) + REGEXP প্রতিবার পুরো টেবিল স্ক্যান করত।
        //    registration_errors-এর মতোই probabilistic (প্রতি ~১০০ ভিজিটে একবার) — প্রতি রিকোয়েস্টে
        //    একটা বাড়তি DELETE চালানোর দরকার নেই।
        if (random_int(1, 100) === 1) {
            $db->exec('DELETE FROM visitor_logs WHERE visited_at < (NOW() - INTERVAL ' . (int) VISITOR_LOG_KEEP_DAYS . ' DAY)');
        }
    } catch (Throwable $e) {
        // নীরবে উপেক্ষা
    }
}

// ============================================================================
//  ফেসবুক পোস্ট/রিল সেকশন (২০২৬-০৭-২০)
// ============================================================================
//  অ্যাডমিন শুধু ফেসবুক লিংক পেস্ট করেন (admin → "ফেসবুক পোস্ট"), এখানে সেটা
//  অফিসিয়াল Facebook embed iframe-এ রূপান্তরিত হয়। কোনো API key/টোকেন লাগে না।
//  ⚠️ পোস্টটি অবশ্যই **পাবলিক** হতে হবে, নাহলে ফেসবুক এমবেড দেখাবে না।

/**
 * লিংক দেখে ধরন শনাক্ত: 'video' (রিল/ভিডিও/watch) নাকি 'post'।
 * ইউজারকে আলাদা করে ধরন বাছতে হয় না — শুধু লিংক পেস্ট করলেই হয়।
 */
function fb_link_kind(string $url): string
{
    $u = strtolower(trim($url));
    // fb.watch হলো ফেসবুকের ভিডিও শর্ট-লিংক — পুরো হোস্টটাই ভিডিও বোঝায়
    $host = (string) parse_url($u, PHP_URL_HOST);
    if ($host === 'fb.watch' || substr($host, -9) === '.fb.watch') {
        return 'video';
    }
    // `/share/r/...` = রিলের নতুন শেয়ার-লিংক ফরম্যাট, `/share/v/...` = ভিডিও
    foreach (['/reel/', '/reels/', '/videos/', '/video.php', '/watch', '/share/r/', '/share/v/'] as $needle) {
        if (strpos($u, $needle) !== false) {
            return 'video';
        }
    }
    return 'post';
}

/** লিংকটা আদৌ ফেসবুকের কিনা (অন্য সাইটের লিংক এমবেড করার চেষ্টা ঠেকাতে) */
function is_facebook_url(string $url): bool
{
    $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
    if ($host === '') {
        return false;
    }
    foreach (['facebook.com', 'fb.com', 'fb.watch', 'm.facebook.com', 'web.facebook.com'] as $allowed) {
        if ($host === $allowed || substr($host, -strlen('.' . $allowed)) === '.' . $allowed) {
            return true;
        }
    }
    return false;
}

/**
 * এমবেড iframe-এর src বানায়। ব্যর্থ হলে (ফেসবুকের লিংক না হলে) null।
 * `plugins/post.php` ও `plugins/video.php` — দুটোই ফেসবুকের অফিসিয়াল, কী ছাড়াই চলে।
 */
/**
 * ধরন অনুযায়ী কার্ডের ব্যাজ: [লেবেল, lucide আইকন]।
 */
function fb_kind_badge(string $url): array
{
    $u = strtolower($url);
    if (strpos($u, "/reel") !== false || strpos($u, "/share/r/") !== false) {
        return ["রিল", "clapperboard"];
    }
    if (fb_link_kind($url) === "video") {
        return ["ভিডিও", "play-circle"];
    }
    return ["পোস্ট", "image"];
}

/** সক্রিয় ফেসবুক পোস্টগুলো (গুরুত্বপূর্ণগুলো আগে) */
function get_social_posts(): array
{
    try {
        return get_db()->query(
            'SELECT * FROM social_posts WHERE is_active = 1 ORDER BY is_featured DESC, sort_order ASC, id DESC'
        )->fetchAll();
    } catch (Throwable $e) {
        return []; // টেবিল না থাকলে (মাইগ্রেশন চালানো হয়নি) সেকশনটা নীরবে বাদ যাবে
    }
}

/**
 * পুরো "আমাদের ফেসবুকে" সেকশন রেন্ডার করে। কিছু না থাকলে খালি স্ট্রিং (সেকশনই দেখাবে না)।
 *
 * ⚠️ পারফরম্যান্স: প্রতিটা iframe ফেসবুক থেকে লোড হয় বলে ভারী — তাই `data-fb-src` এ রেখে
 * **lazy-load** করা হয় (site-footer.php এর IntersectionObserver স্ক্রল করে কাছে গেলে তবেই
 * আসল `src` বসায়)। নাহলে হোমপেজ অনেক ধীর হয়ে যেত।
 */
function render_facebook_section(): string
{
    if (get_setting('facebook_section_on', '1') !== '1') {
        return '';
    }
    $posts   = get_social_posts();
    $pageUrl = trim((string) get_setting('facebook_page_url', ''));
    $hasPage = $pageUrl !== '' && is_facebook_url($pageUrl);
    if (!$posts) {
        return '';
    }

    $title = get_setting('facebook_section_title') ?: 'আমাদের ফেসবুকে';
    $out  = '<section class="mb-4">';
    $out .= render_page_header('thumbs-up', 'সোশ্যাল মিডিয়া', $title,
        'ফেসবুকে আমাদের সর্বশেষ খবর, ছবি ও ভিডিও', 'text-blue-700', 'h2');
    $out .= '<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">';
    $noImgIndex = 0; // ছবিহীন কার্ডের রঙ ঘোরানোর জন্য

    foreach ($posts as $p) {
        $url = trim((string) $p['url']);
        if (!is_facebook_url($url)) {
            continue; // ফেসবুকের লিংক না — বাদ
        }
        [$kindLabel, $kindIcon] = fb_kind_badge($url);
        $feat = (int) $p['is_featured'] === 1;

        // পুরো কার্ডটাই একটা লিংক — মোবাইলে ট্যাপ করলে OS নিজেই ফেসবুক অ্যাপে খুলে দেয়
        // (Android App Links / iOS Universal Links), অ্যাপ না থাকলে ব্রাউজারে।
        $out .= '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer" '
             .  'class="fb-card' . ($feat ? ' fb-card-feat' : '') . '">';

        // ছবি থাকলে ৪:৩ অনুপাতে; **না থাকলে** রঙিন গ্রেডিয়েন্ট + হালকা নকশার উপর
        // শিরোনামটাই বড় করে বসে (খবরের সাইটের ছবিহীন খবরের মতো) — ফাঁকা/ভাঙা লাগে না।
        // রঙ কার্ডভেদে ঘুরে যায় (৫টা), তাই পাশাপাশি কয়েকটা থাকলেও একঘেয়ে লাগে না।
        $hasImg = !empty($p['image']);
        $out .= '<div class="fb-card-media' . ($hasImg ? '' : ' fb-card-noimg c' . ($noImgIndex++ % 5)) . '">';
        if ($hasImg) {
            $out .= '<img src="' . e($p['image']) . '" alt="" loading="lazy">';
        } else {
            $out .= '<span class="fb-card-ph-title">' . e((string) $p['title']) . '</span>';
        }
        $out .= '<span class="fb-card-kind"><i data-lucide="' . e($kindIcon) . '"></i> ' . e($kindLabel) . '</span>';
        if ($feat) {
            $out .= '<span class="fb-card-star">★ গুরুত্বপূর্ণ</span>';
        }
        $out .= '</div>';

        $out .= '<div class="fb-card-body">';
        if ($hasImg && !empty($p['title'])) { // ছবিহীন কার্ডে শিরোনাম উপরে দেখানো হয়েছে
            $out .= '<h3 class="fb-card-title">' . e($p['title']) . '</h3>';
        }
        if (!empty($p['excerpt'])) {
            $out .= '<p class="fb-card-text">' . e($p['excerpt']) . '</p>';
        }
        $out .= '<span class="fb-card-cta">'
             .  '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z"/></svg>'
             .  'ফেসবুকে দেখুন <span class="arr" aria-hidden="true">&rarr;</span></span>';
        $out .= '</div></a>';
    }
    $out .= '</div>';

    if ($hasPage) {
        $out .= '<div class="text-center mt-6"><a href="' . e($pageUrl) . '" target="_blank" rel="noopener noreferrer" '
             .  'class="fb-open-link">আমাদের ফেসবুক পেজে যান <span aria-hidden="true">&rarr;</span></a></div>';
    }
    $out .= '</section>';
    return $out;
}

// ─────────────────────────────────────────────────────────────
// 📸 কোর্সের ছবি ও ভিডিও (`course_media`, ২০২৬-০৯-২৫)
//
// ছবি এই হোস্টিংয়ে (uploads/course-media/, অটো ৪:৩ + WebP), ভিডিও **কখনো আপলোড নয়** —
// শুধু ইউটিউব/গুগল-ড্রাইভের লিংক রাখা হয় (শেয়ার্ড হোস্টে ভিডিও রাখলে কোটা ও
// ব্যান্ডউইথ কয়েকটাতেই শেষ, আর PHP-র আপলোড সীমাতেও আটকায়)।
// ─────────────────────────────────────────────────────────────

// বোতাম দুটোর নাম — অ্যাডমিন সাইট সেটিংস থেকে বদলাতে পারেন (settings key-value, মাইগ্রেশন লাগে না)।
// ⚠️ `get_setting($k, $default)` খালি স্ট্রিং কভার করে না, তাই `?:` ব্যবহার করা হয়েছে।
function course_media_labels(): array
{
    return [
        'photo' => get_setting('course_media_photo_label') ?: '📸 প্রিভিউ দেখুন',
        // 🔴 "কোর্স ভিডিও" নয় — ওয়ার্কশিট/প্রোডাক্টেও একই বোতাম বসে (২০২৬-০৯-২৭, ইউজার)
        'video' => get_setting('course_media_video_label') ?: '▶️ ভিডিও দেখুন',
    ];
}

// গ্যালারির ছবির উপরের ওয়াটারমার্কের লেখা — খালি স্ট্রিং মানে ওয়াটারমার্ক বন্ধ।
// 🔴 স্ক্রিনশট আটকানো ওয়েবে **অসম্ভব** (কোনো ব্রাউজার API নেই) — তাই আসল সুরক্ষা এটাই:
// স্ক্রিনশট নিলেও ছবির উপর প্রতিষ্ঠানের নাম বসে থাকে।
function course_media_watermark_text(): string
{
    if (get_setting('course_media_watermark') === '0') {
        return '';
    }
    return trim((string) (get_setting('course_media_watermark_text') ?: get_setting('site_name') ?: ''));
}

// ভিডিও লিংক → [provider, id, embed, thumb]; চেনা না গেলে null।
// 🔴 হোস্ট **parse_url() দিয়ে** যাচাই করা হয় — `strpos($url,'youtube.com')` দিয়ে করলে
// `https://evil.com/?youtube.com` পাস করে যেত (ফেসবুক এমবেডে এই বাগ একবার ধরা পড়েছিল)।
function course_video_parse(string $url): ?array
{
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 500) {
        return null;
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $host = preg_replace('/^www\./', '', $host);
    $path = (string) parse_url($url, PHP_URL_PATH);
    $query = [];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    $id = '';
    $provider = '';

    if ($host === 'youtu.be') {
        $provider = 'youtube';
        $id = trim($path, '/');
    } elseif (in_array($host, ['youtube.com', 'm.youtube.com', 'youtube-nocookie.com'], true)) {
        $provider = 'youtube';
        if (!empty($query['v'])) {
            $id = (string) $query['v'];
        } elseif (preg_match('~^/(?:embed|shorts|v|live)/([^/?#]+)~', $path, $m)) {
            $id = $m[1];
        }
    } elseif ($host === 'drive.google.com') {
        $provider = 'drive';
        // ⚠️ ডেলিমিটার `~` — `#` দিলে ক্লাসের ভেতরের `#`-এ প্যাটার্ন শেষ হয়ে যেত (টেস্টে ধরা)
        if (preg_match('~/file/d/([^/?#]+)~', $path, $m)) {
            $id = $m[1];
        } elseif (!empty($query['id'])) {
            $id = (string) $query['id'];
        }
    }

    if ($provider === '' || $id === '') {
        return null;
    }
    // আইডিতে শুধু নিরাপদ ক্যারেক্টার — এই আইডি দিয়েই এমবেড URL বানানো হয়
    if (!preg_match('/^[A-Za-z0-9_-]{6,100}$/', $id)) {
        return null;
    }

    return $provider === 'youtube'
        ? [
            'provider' => 'youtube',
            'id'       => $id,
            // nocookie — ট্র্যাকিং কম, আর `rel=0` শেষে অন্য চ্যানেলের ভিডিও দেখায় না
            'embed'    => 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0&autoplay=1',
            'thumb'    => 'https://img.youtube.com/vi/' . $id . '/hqdefault.jpg',
        ]
        : [
            'provider' => 'drive',
            'id'       => $id,
            'embed'    => 'https://drive.google.com/file/d/' . $id . '/preview',
            // ⚠️ ফাইল "Anyone with the link" না হলে এই থাম্বনেইল আসবে না — CSS ফলব্যাক আছে
            'thumb'    => 'https://drive.google.com/thumbnail?id=' . $id . '&sz=w640',
        ];
}

function course_media_provider_label(string $provider): string
{
    return $provider === 'drive' ? 'গুগল ড্রাইভ' : 'ইউটিউব';
}

// একটা ব্যাচের ছবি+ভিডিও → ['photos' => [...], 'videos' => [...]]
// টেবিল না থাকলে (মাইগ্রেশন চালানো হয়নি) চুপচাপ খালি — পেজ ভাঙে না।
// কোন কোন আইটেমে ছবি/ভিডিও দেওয়া যায় (২০২৬-০৯-২৬ থেকে ওয়ার্কশিট/প্রোডাক্টেও)।
// 🔴 course-এ owner_id = course_batches.id (ব্যাচ-ভিত্তিক), বাকিদের নিজের টেবিলের id।
function media_owner_types(): array
{
    return ['course' => 'কোর্স', 'worksheet' => 'ওয়ার্কশিট', 'product' => 'প্রোডাক্ট'];
}
function media_owner_valid(string $t): bool
{
    return isset(media_owner_types()[$t]);
}

// 🔴 `owner_type`/`owner_id` কলাম দুটো `migrate-media-owner.sql`-এ যোগ হয়। মাইগ্রেশনের
// **আগে** ওগুলো নেই, তাই প্রতিটা কোয়েরি try/catch-এ ও ব্যর্থ হলে পুরনো `batch_id`
// কোয়েরিতে ফলব্যাক — কোর্সের ছবি তখনো দেখায়, শুধু ওয়ার্কশিট/প্রোডাক্ট খালি থাকে।
function course_media_fetch(PDO $db, int $ownerId, string $ownerType = 'course'): array
{
    $out = ['photos' => [], 'videos' => []];
    if ($ownerId < 1 || !media_owner_valid($ownerType)) {
        return $out;
    }
    $rows = [];
    try {
        $stmt = $db->prepare('SELECT * FROM course_media WHERE owner_type = :t AND owner_id = :b ORDER BY sort_order ASC, id ASC');
        $stmt->execute(['t' => $ownerType, 'b' => $ownerId]);
        $rows = $stmt->fetchAll();
    } catch (PDOException $ex) {
        if ($ownerType !== 'course') {
            return $out; // মাইগ্রেশনের আগে ওয়ার্কশিট/প্রোডাক্টের ছবি থাকতেই পারে না
        }
        try {
            $stmt = $db->prepare('SELECT * FROM course_media WHERE batch_id = :b ORDER BY sort_order ASC, id ASC');
            $stmt->execute(['b' => $ownerId]);
            $rows = $stmt->fetchAll();
        } catch (PDOException $ex2) {
            return $out;
        }
    }
    foreach ($rows as $row) {
        $out[($row['kind'] ?? '') === 'video' ? 'videos' : 'photos'][] = $row;
    }
    return $out;
}

// একাধিক ব্যাচের গণনা একবারে (তালিকায় N+1 এড়াতে) → [batchId => ['photos'=>n, 'videos'=>n]]
// অ্যাডমিন তালিকার জন্য — কয়েকটা আইটেমের গণনা এক কোয়েরিতে (কী = আইটেমের id)
function course_media_counts(PDO $db, array $ownerIds, string $ownerType = 'course'): array
{
    $ownerIds = array_values(array_unique(array_map('intval', $ownerIds)));
    if (!$ownerIds || !media_owner_valid($ownerType)) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ownerIds), '?'));
    $out = [];
    try {
        $stmt = $db->prepare("SELECT owner_id, kind, COUNT(*) c FROM course_media WHERE owner_type = ? AND owner_id IN ($in) GROUP BY owner_id, kind");
        $stmt->execute(array_merge([$ownerType], $ownerIds));
        foreach ($stmt->fetchAll() as $r) {
            $key = ((string) $r['kind'] === 'video') ? 'videos' : 'photos';
            $out[(int) $r['owner_id']][$key] = (int) $r['c'];
        }
        return $out;
    } catch (PDOException $ex) {
        if ($ownerType !== 'course') {
            return []; // মাইগ্রেশনের আগে — ওয়ার্কশিট/প্রোডাক্টে কিছু থাকতেই পারে না
        }
    }
    try {   // মাইগ্রেশনের আগের ফলব্যাক (কোর্স)
        $stmt = $db->prepare("SELECT batch_id, kind, COUNT(*) c FROM course_media WHERE batch_id IN ($in) GROUP BY batch_id, kind");
        $stmt->execute($ownerIds);
        foreach ($stmt->fetchAll() as $r) {
            $key = ((string) $r['kind'] === 'video') ? 'videos' : 'photos';
            $out[(int) $r['batch_id']][$key] = (int) $r['c'];
        }
    } catch (PDOException $ex) {
        return [];
    }
    return $out;
}

// কার্ড-গ্রিডের জন্য **এক কোয়েরিতে সব ব্যাচের** গণনা, প্রতি রিকোয়েস্টে একবারই।
// 🔴 `render_item_card()` প্রতি কার্ডে একবার চলে — ওখান থেকে আলাদা কোয়েরি করলে
// হোমপেজে/কোর্স পেজে কার্ড-প্রতি একটা করে কোয়েরি হতো (N+1)। টেবিলটা ছোট, তাই
// পুরোটা একবারে তুলে static-এ রাখা সবচেয়ে সস্তা।
// পুরো টেবিলের গণনা **এক কোয়েরিতে**, static ক্যাশে — কার্ড-প্রতি কোয়েরি (N+1) এড়াতে।
// 🔴 কী এখন `"<type>:<id>"` (আগে শুধু id ছিল) — কারণ ওয়ার্কশিট ৫ আর কোর্স-ব্যাচ ৫ আলাদা।
function course_media_all_counts(?PDO $db = null): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    $pdo = $db instanceof PDO ? $db : get_db();
    try {
        $stmt = $pdo->query('SELECT owner_type, owner_id, kind, COUNT(*) c FROM course_media GROUP BY owner_type, owner_id, kind');
        foreach ($stmt->fetchAll() as $r) {
            $key = ((string) $r['kind'] === 'video') ? 'videos' : 'photos';
            $cache[(string) $r['owner_type'] . ':' . (int) $r['owner_id']][$key] = (int) $r['c'];
        }
        return $cache;
    } catch (PDOException $ex) {
        // মাইগ্রেশনের আগে owner_* কলাম নেই — পুরনো batch_id দিয়েই কোর্সের গণনা
    }
    try {
        $stmt = $pdo->query('SELECT batch_id, kind, COUNT(*) c FROM course_media GROUP BY batch_id, kind');
        foreach ($stmt->fetchAll() as $r) {
            $key = ((string) $r['kind'] === 'video') ? 'videos' : 'photos';
            $cache['course:' . (int) $r['batch_id']][$key] = (int) $r['c'];
        }
    } catch (PDOException $ex) {
        $cache = []; // টেবিলই নেই — কার্ডে কিছু দেখাবে না
    }
    return $cache;
}

// ─────────────────────────────────────────────────────────────────────────────
// 🔍 Structured data (JSON-LD) — গুগলের "রিচ রেজাল্ট" (২০২৬-০৯-২৭)
//
// গুগল/ফেসবুক পেজের লেখা পড়ে অনুমান করার বদলে এই ব্লক থেকে **নিশ্চিতভাবে** জানে —
// এটা কোন প্রতিষ্ঠান, কোনটা কোর্স, দাম কত, প্রশ্নোত্তর কী। ফলে সার্চে দাম/তারা/
// ভাঁজ-করা প্রশ্ন সহ বড় করে দেখাতে পারে।
//
// 🔴 নিরাপত্তা: `JSON_HEX_TAG` বাধ্যতামূলক — নাহলে কোনো কোর্সের নামে `</script>` থাকলে
//    স্ক্রিপ্ট ট্যাগটা ওখানেই শেষ হয়ে বাকিটা HTML হিসেবে চলত (XSS)। `JSON_UNESCAPED_UNICODE`
//    রাখা হয়েছে যাতে বাংলা `\uXXXX` না হয়ে পড়ার মতো থাকে (গুগল দুটোই বোঝে, ফাইল ছোট হয়)।
// 🔴 খালি মান কখনো পাঠাবেন না — `jsonld_clean()` খালি স্ট্রিং/অ্যারে ছেঁটে দেয়,
//    কারণ `"telephone": ""` থাকলে গুগল সেটাকে ত্রুটি হিসেবে দেখায়।
// ─────────────────────────────────────────────────────────────────────────────

// খালি মান (null / '' / খালি অ্যারে) বাদ দিয়ে দেয়, recursive
function jsonld_clean(array $data): array
{
    $out = [];
    foreach ($data as $k => $v) {
        if (is_array($v)) {
            $v = jsonld_clean($v);
        }
        if ($v === null || $v === '' || $v === []) {
            continue;
        }
        // 🔢 structured data গুগল সার্চে দেখায়, আর এটা `<script>`-এর ভেতরে বসে বলে
        // আউটপুট-ফিল্টার ছোঁয় না — তাই এখানেই অঙ্ক English করা হয় (URL-এ বাংলা অঙ্ক
        // থাকে না, item_url() rawurlencode করে, তাই লিংক অক্ষত থাকে)।
        $out[$k] = is_string($v) ? en_digits($v) : $v;
    }
    return $out;
}

function render_jsonld(array $data): string
{
    $data = jsonld_clean($data);
    if (!$data) {
        return '';
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    if ($json === false) {
        return '';   // এনকোড না হলে চুপচাপ বাদ — পেজ কখনো ভাঙবে না
    }
    return '<script type="application/ld+json">' . $json . "</script>\n";
}

// রিলেটিভ পাথ → সম্পূর্ণ URL (structured data-য় absolute URL লাগে)
function jsonld_abs(string $path): string
{
    $path = trim($path);
    if ($path === '' || preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $base = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
    return $base . '/' . ltrim($path, '/');
}

// প্রতিষ্ঠানের পরিচয় — **সব পাবলিক পেজে** একবার (site-header.php থেকে)
function jsonld_organization(): string
{
    $sameAs = [];
    foreach (['social_facebook', 'social_youtube', 'social_instagram', 'social_twitter'] as $k) {
        $u = trim((string) get_setting($k));
        if ($u !== '') {
            $sameAs[] = $u;
        }
    }
    return render_jsonld([
        '@context'    => 'https://schema.org',
        '@type'       => 'EducationalOrganization',
        'name'        => get_setting('site_name', 'EduCenter'),
        'description' => get_setting('site_meta_description') ?: get_setting('site_tagline'),
        'url'         => defined('SITE_URL') ? rtrim(SITE_URL, '/') . '/' : '',
        'logo'        => jsonld_abs((string) get_setting('logo_path')),
        'telephone'   => trim((string) get_setting('contact_phone')),
        'email'       => trim((string) get_setting('contact_email')),
        'address'     => array_filter([
            '@type'           => 'PostalAddress',
            'streetAddress'   => trim((string) get_setting('contact_address')),
            'addressCountry'  => 'BD',
        ]),
        'sameAs'      => $sameAs,
    ]);
}

// একটা আইটেমের (কোর্স / ওয়ার্কশিট / প্রোডাক্ট) structured data — detail.php থেকে
// 🔴 কোর্স = schema.org/Course, বাকি দুটো = Product (গুগলের আলাদা নিয়ম, গুলিয়ে ফেলবেন না)
function jsonld_item(array $item, string $type, string $url): string
{
    $price = parse_price_to_number($item['price'] ?? '');
    $name  = (string) ($item['title'] ?? '');
    $desc  = mb_substr(trim(strip_tags((string) ($item['description'] ?? ''))), 0, 500);
    $img   = jsonld_abs((string) ($item['image'] ?? ''));
    $org   = get_setting('site_name', 'EduCenter');

    if ($type === 'course') {
        $data = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Course',
            'name'        => $name,
            'description' => $desc,
            'image'       => $img,
            'url'         => $url,
            'inLanguage'  => 'bn',
            'provider'    => ['@type' => 'EducationalOrganization', 'name' => $org],
        ];
        // 🔴 গুগল Course-এ `hasCourseInstance` চায় (নাহলে ওয়ার্নিং); আমাদের ক্লাস অনলাইন/ব্যাচভিত্তিক
        $hideTerms = isset($item['registration_open']) && course_hide_terms($item);
        $data['hasCourseInstance'] = jsonld_clean([
            '@type'              => 'CourseInstance',
            'courseMode'         => 'online',
            'courseWorkload'     => $hideTerms ? '' : trim((string) ($item['duration'] ?? '')),
            'name'               => trim((string) ($item['batch_name'] ?? '')),
        ]);
        // 🔜 বন্ধ ব্যাচে আগের দাম গুগলকেও বলা হয় না (নতুন ব্যাচে বদলাতে পারে)
        if ($price > 0 && !$hideTerms) {
            $data['offers'] = [
                '@type'         => 'Offer',
                'price'         => (string) $price,
                'priceCurrency' => 'BDT',
                'category'      => 'Paid',
                'url'           => $url,
                // 🔴 ডেডলাইন পেরোলে গুগলের চোখেও কোর্সটা আর "কেনা যায়" নয় (course_reg_open())
                'availability'  => (isset($item['registration_open']) && !course_reg_open($item))
                    ? 'https://schema.org/PreOrder' : 'https://schema.org/InStock',
            ];
        }
        return render_jsonld($data);
    }

    $data = [
        '@context'    => 'https://schema.org',
        '@type'       => 'Product',
        'name'        => $name,
        'description' => $desc,
        'image'       => $img,
        'url'         => $url,
        'brand'       => ['@type' => 'Brand', 'name' => $org],
    ];
    if ($price > 0) {
        $data['offers'] = [
            '@type'         => 'Offer',
            'price'         => (string) $price,
            'priceCurrency' => 'BDT',
            'url'           => $url,
            'availability'  => 'https://schema.org/InStock',
        ];
    }
    return render_jsonld($data);
}

// FAQ পেজ — গুগলে প্রশ্নগুলো ভাঁজ-করা অবস্থায় দেখাতে পারে
function jsonld_faq(array $faqs): string
{
    $items = [];
    foreach ($faqs as $f) {
        $q = trim((string) ($f['question'] ?? ''));
        $a = trim(strip_tags((string) ($f['answer'] ?? '')));
        if ($q === '' || $a === '') {
            continue;
        }
        $items[] = [
            '@type'          => 'Question',
            'name'           => $q,
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a],
        ];
    }
    return $items ? render_jsonld([
        '@context'   => 'https://schema.org',
        '@type'      => 'FAQPage',
        'mainEntity' => $items,
    ]) : '';
}

// ব্রেডক্রাম্ব — সার্চ ফলাফলে "হোম › কোর্স › নাম" পথটা দেখায়
// $trail = [['name' => 'কোর্স', 'url' => '.../courses'], ...]  (হোম নিজে থেকেই যোগ হয়)
function jsonld_breadcrumb(array $trail): string
{
    $base = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
    $list = [['@type' => 'ListItem', 'position' => 1, 'name' => 'হোম', 'item' => $base . '/']];
    $pos = 2;
    foreach ($trail as $t) {
        if (empty($t['name'])) {
            continue;
        }
        $list[] = jsonld_clean([
            '@type'    => 'ListItem',
            'position' => $pos++,
            'name'     => (string) $t['name'],
            'item'     => isset($t['url']) ? jsonld_abs((string) $t['url']) : '',
        ]);
    }
    return count($list) > 1 ? render_jsonld([
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $list,
    ]) : '';
}

// ─────────────────────────────────────────────────────────────────────────────
// 🔗 আইটেমের পড়ার-মতো URL (২০২৬-০৯-২৭)
//
// আগে সব আইটেম `detail?type=course&id=12` — গুগলে দুর্বল, আর শেয়ার করলে পড়ে কিছু বোঝা যেত না।
// এখন `course/12-হাতের-লেখা-৫ম-ব্যাচ`।
//
// 🔴 **আইডিটাই আসল চাবি, নামটা শুধু পড়ার জন্য** — ইচ্ছাকৃত সিদ্ধান্ত:
//    (ক) অ্যাডমিন কোর্স/ব্যাচের নাম বদলালে পুরনো শেয়ার করা লিংক **কখনো ভাঙে না**
//        (নাম না মিললেও আইডি দিয়েই খুঁজে পাওয়া যায়);
//    (খ) ওয়ার্কশিট/প্রোডাক্টে `slug` কলাম নেই — এভাবে **কোনো DB মাইগ্রেশন লাগে না**;
//    (গ) দুটো আইটেমের নাম এক হলেও সংঘর্ষ হয় না।
// 🔴 পুরনো `detail?type=..&id=..` লিংক **চিরকাল চলতে থাকবে** (detail.php অপরিবর্তিত) —
//    শুধু canonical নতুন URL-এ দেখায়, তাই গুগল ধীরে ধীরে নতুনটাতেই সরে যায়।
//    ইচ্ছাকৃতভাবে 301 রিডাইরেক্ট দেওয়া হয়নি: mod_rewrite কোনো কারণে বন্ধ থাকলে
//    301 পাঠালে পুরনো লিংকগুলো ৪০৪-এ গিয়ে পড়ত (এখন সবচেয়ে খারাপ ক্ষেত্রেও কাজ করে)।
// ⚠️ পাথ **রিলেটিভ** (leading `/` ছাড়া) — সাবডিরেক্টরি ইনস্টলেও (`/website`) চলে।
// ─────────────────────────────────────────────────────────────────────────────
function item_url(array $item, string $type, string $hash = ''): string
{
    $id = (int) ($item['id'] ?? 0);
    $seg = ['course' => 'course', 'worksheet' => 'worksheet', 'product' => 'product'][$type] ?? '';
    if ($seg === '' || $id < 1) {
        return 'detail?type=' . rawurlencode($type) . '&id=' . $id . $hash;   // অজানা টাইপ → পুরনো রূপ
    }
    // কোর্সে ব্যাচের নামও জুড়ে দিই — এক কোর্সের ভিন্ন ব্যাচ URL দেখেই আলাদা করা যায়
    $name = trim((string) ($item['title'] ?? ''));
    if ($type === 'course' && !empty($item['batch_name'])) {
        $name .= ' ' . $item['batch_name'];
    }
    $slug = make_slug($name);
    // ⚠️ খুব লম্বা নাম URL-এ বিশ্রী লাগে ও কিছু টুলে কাটা পড়ে — ৬০ অক্ষরে ছাঁটা
    if (mb_strlen($slug, 'UTF-8') > 60) {
        $slug = rtrim(mb_substr($slug, 0, 60, 'UTF-8'), '-');
    }
    // 🔴🔴 স্ল্যাশ **নয়**, হাইফেন (২০২৬-০৯-২৭ সন্ধ্যায় লাইভে ধরা পড়ার পর বদলানো):
    //    `course/12-নাম` ঠিকানাটা ব্রাউজারের চোখে **এক ফোল্ডার গভীরে**, আর এই সাইটের
    //    প্রতিটা অ্যাসেট/নেভ-লিংক ইচ্ছাকৃতভাবে রিলেটিভ (`assets/css/style.css`, `href="courses"`
    //    — সাবডিরেক্টরি ইনস্টল সাপোর্ট করতে)। ফলে ঐ পাতা থেকে ব্রাউজার
    //    `/course/assets/css/style.css` খুঁজত → ৪০৪ → **পুরো পেজ স্টাইলহীন** (ইউজারের
    //    স্ক্রিনশটে ধরা: কাঁচা নীল লিংক আর দৈত্যাকার ✓ আইকন), নেভ-লিংকও সব ৪০৪।
    //    সমতল `course-12-নাম` রাখায় গভীরতা বাড়ে না, তাই সব রিলেটিভ লিংক আগের মতোই চলে।
    return $seg . '-' . $id . ($slug !== '' ? '-' . rawurlencode($slug) : '') . $hash;
}

// 🔗 শেয়ার করার **ছোট** ঠিকানা — `https://সাইট/course-15` (২০২৬-০৯-২৭)।
//
// 🔴 কেন নামটা বাদ: URL-এ বাংলা অক্ষর সরাসরি বসে না, ব্রাউজার প্রতিটাকে `%E0%A6%AC`
//    রূপে লেখে — **এক বাংলা অক্ষর = ৯ ক্যারেক্টার**। ফলে কপি করলে ইউজার একটা
//    দৈত্যাকার লিংক পান (ইউজার নিজে ধরিয়ে দিয়েছেন)। আইডিই একমাত্র চাবি, নামের
//    অংশটা `.htaccess`-এর রুল (C2)-তে ঐচ্ছিক — তাই নাম বাদ দিলেও ঠিক একই পাতা খোলে।
// ⚠️ পাতার canonical/OG/JSON-LD-তে **নামসহ রূপটাই** থাকে (`item_url()`), তাই গুগলের
//    কাছে ঠিকানা একটাই — এটা শুধু মানুষের শেয়ার করার জন্য।
function item_share_url(array $item, string $type): string
{
    $id   = (int) ($item['id'] ?? 0);
    $seg  = ['course' => 'course', 'worksheet' => 'worksheet', 'product' => 'product'][$type] ?? '';
    $base = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
    if ($seg === '' || $id < 1) {
        return $base . '/detail?type=' . rawurlencode($type) . '&id=' . $id;
    }
    return $base . '/' . $seg . '-' . $id;
}

// ─────────────────────────────────────────────────────────────────────────────
// 📄 পাবলিক তালিকার পেজিনেশন (২০২৬-০৯-২৭)
//
// worksheets/products/gallery আগে **সব রো একসাথে** তুলত (`LIMIT` ছিল না) — ৫০-৬০টা
// হয়ে গেলে পেজ ভারী হতো ও মোবাইলে দেরিতে খুলত।
//
// 🔴 অ্যাডমিনের `$activeFilters`+`reg_url()` প্যাটার্নের হালকা সংস্করণ — পাবলিক পেজে
//    ফিল্টার নেই বলে শুধু `page` বয়ে নিলেই চলে।
// 🔴 সীমার বাইরের `page` **শেষ পাতায় ক্ল্যাম্প** হয় (users.php-এর মতোই) — নাহলে
//    `?page=999` খালি পাতা দেখাত আর গুগল ওটাই ইনডেক্স করত।
// ─────────────────────────────────────────────────────────────────────────────

const PUBLIC_PER_PAGE = 12;   // কার্ড-গ্রিড ৩ কলাম, তাই ১২ = ৪ সারি (গ্যালারিও একই)

// মোট রো থেকে পাতার হিসাব → ['page','pages','offset','per','total']
function public_paginate(int $total, int $perPage = PUBLIC_PER_PAGE): array
{
    $per   = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $per));
    $page  = max(1, (int) ($_GET['page'] ?? 1));
    if ($page > $pages) {
        $page = $pages;   // সীমার বাইরে হলে শেষ পাতা (খালি পাতা দেখানো হয় না)
    }
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $per, 'per' => $per, 'total' => $total];
}

// পেজিনেশনের লিংক-বার। কিছু না থাকলে (১ পাতা) খালি স্ট্রিং — অর্থাৎ মার্কআপে গার্ড লাগে না।
// $baseUrl = extensionless রিলেটিভ পাথ (যেমন 'worksheets') — ক্লিন-URL নিয়ম।
function render_pagination(array $pg, string $baseUrl): string
{
    if ($pg['pages'] < 2) {
        return '';
    }
    $url = static function (int $n) use ($baseUrl): string {
        return e($baseUrl) . ($n > 1 ? '?page=' . $n : '');
    };
    $out = '<nav class="pg-bar" aria-label="পাতা নির্বাচন">';

    // ← আগের
    $out .= $pg['page'] > 1
        ? '<a href="' . $url($pg['page'] - 1) . '" class="pg-link" rel="prev">← আগের</a>'
        : '<span class="pg-link pg-off">← আগের</span>';

    // 🔴 অনেক পাতা হলে সব নম্বর দেখানো হয় না — বর্তমানের দুই পাশে ২টা করে, মাঝে "…"
    $win = 2;
    $last = 0;
    for ($i = 1; $i <= $pg['pages']; $i++) {
        $near = ($i === 1 || $i === $pg['pages'] || abs($i - $pg['page']) <= $win);
        if (!$near) {
            continue;
        }
        if ($last && $i - $last > 1) {
            $out .= '<span class="pg-gap">…</span>';
        }
        $out .= $i === $pg['page']
            ? '<span class="pg-link pg-on" aria-current="page">' . e(bn_digits($i)) . '</span>'
            : '<a href="' . $url($i) . '" class="pg-link">' . e(bn_digits($i)) . '</a>';
        $last = $i;
    }

    // পরের →
    $out .= $pg['page'] < $pg['pages']
        ? '<a href="' . $url($pg['page'] + 1) . '" class="pg-link" rel="next">পরের →</a>'
        : '<span class="pg-link pg-off">পরের →</span>';

    $out .= '</nav>';
    return $out;
}

// ছবি না থাকলে যে প্লেসহোল্ডার বসে (২০২৬-০৯-২৭)। আগে বাইরের `placehold.co` ব্যবহার হতো —
// ৬টা পাবলিক পেজে, অর্থাৎ ছবিবিহীন প্রতিটা আইটেমে বাইরের সার্ভারে একটা করে হিট, আর সার্ভিসটা
// ডাউন/ব্লক হলে ভাঙা ছবি। এখন লোকাল SVG (কয়েকশ বাইট, ক্যাশেবল, সবসময় চলে)।
// 🔴 পাথ **রিলেটিভ** — ক্লিন-URL নিয়ম অনুযায়ী (সাবডিরেক্টরি `/website`-এ absolute `/` ভাঙে)।
function placeholder_img(string $kind = 'item'): string
{
    return $kind === 'user' ? 'assets/img/placeholder-user.svg' : 'assets/img/placeholder.svg';
}

// সংখ্যা বাংলা অঙ্কে (পাবলিক সাইটের জন্য; অ্যাডমিনে ইংরেজিই থাকে — প্রজেক্ট কনভেনশন)
// ─────────────────────────────────────────────────────────────────────────────
// 🔢 বাংলা অঙ্ক → English অঙ্ক (২০২৬-০৯-২৭ সন্ধ্যা, ইউজারের ২য় স্ক্রিনশটের পর)
//
// প্রথমে শুধু **কোডের লেখা** সংখ্যা English করা হয়েছিল, আর অ্যাডমিনের টাইপ করা
// কনটেন্ট ছোঁয়া হয়নি — কিন্তু কার্ডে দেখানো সংখ্যার প্রায় সবই তো ঐ কনটেন্টেই
// ("১২টি Vibrant Colors", "১২ রঙ + Silver")। তাই ইউজারের কাছে কিছুই বদলায়নি।
// এখন **দেখানোর সময়** রূপান্তর হয় (নিচের `digits_filter_html()` পুরো পেজে চালায়),
// অর্থাৎ অ্যাডমিন যা-ই টাইপ করুন — পুরনো লেখা, নতুন লেখা — সাইটে English অঙ্কেই দেখায়।
// 🔴 DB-তে লেখা অপরিবর্তিত থাকে (ডেটা ইউজারের, আমরা শুধু দেখানোর রূপ বদলাই)।
//
// 🔴 **ক্রমবাচক সংখ্যা ছোঁয়া হয় না** — "৫ম ব্যাচ" · "১ম মাস" · "৬ষ্ঠ ব্যাচ" · "১লা বৈশাখ"।
//    "5ম ব্যাচ" দেখতে বিশ্রী, আর "১ম মাস" তো `courier_batches.period_label`-এর
//    ডেটা-চাবিও। তাই অঙ্কের পরেই বাংলা ক্রম-প্রত্যয় (ম/য়/র্থ/ষ্ঠ/লা/রা/ঠা/শে/ই)
//    থাকলে ঐ অঙ্কগুলো বাংলাই থাকে।
// ─────────────────────────────────────────────────────────────────────────────
function en_digits(?string $text): string
{
    $text = (string) $text;
    if ($text === '' || !preg_match('/[০-৯]/u', $text)) {
        return $text;
    }
    return (string) preg_replace_callback(
        '~(?>[০-৯]+)(?!' . bn_ordinal_pattern() . ')~u',
        static fn(array $m) => strtr($m[0], bn_digit_map()),
        $text
    ) ?: $text;
}

// বাংলা ক্রমবাচক প্রত্যয় — এগুলোর আগের অঙ্ক বাংলাই থাকে ("৫ম", "৬ষ্ঠ", "১লা", "৭ই")
function bn_ordinal_suffixes(): array
{
    return ['ম', 'য়', 'র্থ', 'ষ্ঠ', 'লা', 'রা', 'ঠা', 'শে', 'ই'];
}

function bn_ordinal_pattern(): string
{
    static $p = null;
    if ($p === null) {
        $p = implode('|', array_map(static fn($x) => preg_quote($x, '~'), bn_ordinal_suffixes()));
    }
    return $p;
}

function bn_digit_map(): array
{
    return ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];
}

// 🔴 পুরো রেন্ডার-করা HTML-এ **শুধু দৃশ্যমান লেখায়** অঙ্ক বদলায়।
//
// কেন আউটপুট-ফিল্টার, প্রতিটা `e()`-তে নয়:
//   • `e()` ফর্মের `value="…"`-তেও বসে — ওখানে বদলালে অ্যাডমিন "৫ম ব্যাচ" এডিট করে
//     সেভ করলে DB-তে "5ম ব্যাচ" লেখা হয়ে যেত (ডেটা নষ্ট)।
//   • এখানে **ট্যাগের ভেতরের সবকিছু (অ্যাট্রিবিউট) বাদ** যায় — alternation-এ
//     `<[^>]*>` আগে মেলে, তাই `value`/`href`/`data-*` কখনো ছোঁয়া হয় না।
// 🔴 `<script>`/`<style>`/`<textarea>`ও বাদ — textarea-র ভেতরের লেখা সাবমিট হয়ে
//    DB-তে ফেরত যায়, বদলালে সেই একই ডেটা-নষ্টের ফাঁদ।
// 🔴 **atomic গ্রুপ বাধ্যতামূলক** (নিচের regex-এ) — সাধারণ `[০-৯]+` হলে "১০ম"-এ
//    ব্যাকট্র্যাক করে "১" আলাদা ধরে ফেলত আর "1০ম" লিখত (টেস্টে ধরা পড়েছিল)।
// 🔴🔴 এই ফাইলের কোনো `//` কমেন্টে **প্রশ্নবোধক+বড়-চিহ্ন একসাথে লিখবেন না** —
//    PHP ওটাকে ক্লোজিং ট্যাগ ধরে ঐখানেই PHP মোড বন্ধ করে দেয়, ফলে নিচের সব ফাংশন
//    আর সংজ্ঞায়িতই হয় না (lint পাস করে, কিন্তু সাইট নীরবে ভাঙে — ২০২৬-০৯-২৭ এ ধরা)।
function digits_filter_html(string $html): string
{
    if (!preg_match('/[০-৯]/u', $html)) {
        return $html;
    }
    $out = preg_replace_callback(
        '~<script\b[^>]*>.*?</script>'
      . '|<style\b[^>]*>.*?</style>'
      . '|<textarea\b[^>]*>.*?</textarea>'
      . '|<[^>]*>'
      . '|(?>[০-৯]+)(?!' . bn_ordinal_pattern() . ')~su',
        static function (array $m) {
            // ট্যাগ / script / style / textarea হলে প্রথম অক্ষর '<' — অপরিবর্তিত
            if ($m[0] !== '' && $m[0][0] === '<') {
                return $m[0];
            }
            return strtr($m[0], bn_digit_map());
        },
        $html
    );
    // 🔴 regex ব্যর্থ হলে (খুব বড় ইনপুটে backtrack-limit) মূল HTML-ই ফেরত — পেজ ভাঙা যাবে না
    return is_string($out) ? $out : $html;
}

// 🔴🔴 পাবলিক সাইটে সংখ্যা এখন **English অঙ্কে** (২০২৬-০৯-২৭, ইউজারের স্ক্রিনশট থেকে)।
//
// কারণ: বাংলা **১ · ৮ · ৯ প্রায় একই আকৃতির** — সাইটের পাঁচটা ফন্টের (Hind Siliguri ·
// Noto Sans Bengali · Anek Bangla · Baloo Da 2 · Tiro Bangla) প্রতিটার গ্লিফ ১৫px-এ
// এঁকে মিলিয়ে দেখা হয়েছে, **কোনোটাই "১২টি" আর "৮২টি" আলাদা করে বোঝায় না**।
// অর্থাৎ এটা কোনো একটা খারাপ ফন্টের সমস্যা নয়, বাংলা অঙ্কের আকৃতিরই সমস্যা —
// ফন্ট বদলে সমাধান হয় না। অ্যাডমিন প্যানেলে ইউজার এই সিদ্ধান্ত আগেই নিয়েছেন
// ("সব সংখ্যা English", course-parcel v3, ২০২৬-০৮-১৬); এখন পাবলিক সাইটও একই নিয়মে।
//
// ⚠️ ফাংশনটা ইচ্ছাকৃতভাবে **রেখে দেওয়া হয়েছে** (মুছলে ৬ জায়গায় কল ভাঙত, আর
//    ভবিষ্যতে নীতি বদলালে এক জায়গাতেই ফেরানো যাবে)।
// 🔴 `pay_month_label()`/`cp_month_label()` ("১ম মাস") এটা ব্যবহার **করে না** এবং
//    করবেও না — ওগুলো `courier_batches.period_label`-এ সেভ হওয়া **ডেটা-চাবি**,
//    স্ট্রিং মিলিয়ে মাস ↔ কিস্তি জোড়া লাগে; বদলালে পুরনো সব পার্সেল-হিসাব ভাঙবে।
function bn_digits($n): string
{
    return (string) $n;
}

// পাবলিক পেজে বোতাম দুটো + ওভারলে। কিছু না থাকলে খালি স্ট্রিং (বোতামই দেখায় না)।
// 🔴 স্টাইল সাধারণ CSS-এ (`assets/css/style.css`-এর `.cm-*`) — Tailwind রিবিল্ড লাগে না।
/**
 * 🎬 পরিচিতি ভিডিও (U3, ২০২৬-১২-১০) — `course_media.is_intro = 1` চিহ্ন দেওয়া প্রথম
 * ভিডিওর `course_video_parse()` ফল (+ 'caption'), নাহলে null। কলাম না থাকলে
 * (মাইগ্রেশনের আগে) `is_intro` ঘরটাই আসে না → null, পাতা আগের মতো ছবি দেখায়।
 */
function course_intro_video(?PDO $db, int $ownerId, string $ownerType = 'course'): ?array
{
    $db = $db instanceof PDO ? $db : get_db();
    foreach (course_media_fetch($db, $ownerId, $ownerType)['videos'] as $v) {
        if ((int) ($v['is_intro'] ?? 0) !== 1) {
            continue;
        }
        $meta = course_video_parse((string) $v['video_url']);
        if ($meta) {
            $meta['caption'] = trim((string) $v['caption']);
            return $meta;
        }
    }
    return null;
}

/**
 * পরিচিতি ভিডিওর ব্লক — থাম্বনেইল + বড় ▶ বোতাম; ট্যাপ করলে তবেই `<iframe>` বসে
 * (🔴 আগে থেকে বসানো নয় — পাতা ভারী হতো, গ্যালারির একই নিয়ম)। থাম্বনেইল না এলে
 * আইটেমের নিজের ছবি। JS `intro_video_script()` (static, একবার)।
 */
function render_intro_video(array $meta, string $fallbackImg, string $alt): string
{
    $thumb = (string) ($meta['thumb'] ?? '');
    $fb = $fallbackImg !== '' ? $fallbackImg : placeholder_img();
    $cap = (string) ($meta['caption'] ?? '');
    return '<div class="iv-wrap mb-6" data-iv-embed="' . e((string) $meta['embed']) . '">'
        . '<img src="' . e($thumb !== '' ? $thumb : $fb) . '" alt="' . e($alt) . '" class="iv-thumb"'
        . ' data-fb="' . e($fb) . '" onerror="this.onerror=null;this.src=this.getAttribute(\'data-fb\')">'
        . '<button type="button" class="iv-play" aria-label="পরিচিতি ভিডিও চালান">'
        . '<span class="iv-tri" aria-hidden="true"></span></button>'
        . '<span class="iv-tag">🎬 ' . e($cap !== '' ? $cap : 'পরিচিতি ভিডিও') . '</span>'
        . '</div>' . intro_video_script();
}

function intro_video_script(): string
{
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;
    return <<<'JS'
<script>
(function () {
    document.addEventListener('click', function (ev) {
        var w = ev.target.closest && ev.target.closest('.iv-wrap');
        if (!w || w.classList.contains('iv-on')) return;
        var src = w.getAttribute('data-iv-embed') || '';
        if (!/^https:\/\/(www\.youtube-nocookie\.com|drive\.google\.com)\//.test(src)) return;
        var f = document.createElement('iframe');
        f.src = src;
        f.title = 'পরিচিতি ভিডিও';
        f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        f.allowFullscreen = true;
        f.className = 'iv-frame';
        w.classList.add('iv-on');
        w.appendChild(f);
    });
})();
</script>
JS;
}

function render_course_media(?PDO $db, int $ownerId, string $ownerType = 'course'): string
{
    // 🔴 `?PDO` ইচ্ছাকৃত — পাবলিক পেজে $db না থাকলে আগে TypeError-এ পুরো পেজ ভেঙে যেত
    // (detail.php-এ ঠিক এটাই হয়েছিল, ২০২৬-০৯-২৫)। এখন নিজেই কানেকশন নিয়ে নেয়।
    $db = $db instanceof PDO ? $db : get_db();
    $media = course_media_fetch($db, $ownerId, $ownerType);
    if (!$media['photos'] && !$media['videos']) {
        return '';
    }
    $labels = course_media_labels();
    // একটাই বোতাম হলে সেটা পুরো চওড়া — `:has()` CSS-এ ভরসা না করে সার্ভারেই ঠিক করা
    // (পুরনো ব্রাউজারে `:has()` নেই, তখন একা বোতামটা অর্ধেক চওড়ায় ঝুলে থাকত)
    $btnCount = ($media['photos'] ? 1 : 0) + ($media['videos'] ? 1 : 0);
    $out = '<div class="cm-btns" style="grid-template-columns:repeat(' . $btnCount . ',minmax(0,1fr))">';

    if ($media['photos']) {
        // 🔴 সংখ্যা দেখানো হয় না (২০২৬-০৯-২৫, ইউজারের স্পষ্ট চাওয়া — কার্ড ও এখানে দুই জায়গাতেই
        // শুধু বোতামের নাম; গ্যালারির ভেতরে "৩ / ৮" গণনা আগের মতোই আছে)
        $out .= '<button type="button" class="cm-btn" data-cm-open="cm-photos">'
             .  '<span class="cm-btn-t">' . e($labels['photo']) . '</span></button>';
    }
    if ($media['videos']) {
        $out .= '<button type="button" class="cm-btn" data-cm-open="cm-videos">'
             .  '<span class="cm-btn-t">' . e($labels['video']) . '</span></button>';
    }
    $out .= '</div>';

    // ── ছবির ওভারলে ──
    if ($media['photos']) {
        $total = count($media['photos']);
        // 🔒 ছবি **`<img>` নয়, CSS background** — মোবাইলে ছবির উপর চেপে ধরলে ক্রোমের
        // "Download image / Copy image" মেনুটা আর আসে না (ইউজারের চাওয়া, ২০২৬-০৯-২৬)।
        // ⚠️ এটা ডাউনলোড **কঠিন** করে, অসম্ভব নয় — ফাইলের URL জানলে যে কেউ নামাতে পারে।
        $wm = course_media_watermark_text();
        $out .= '<div class="cm-ov" id="cm-photos" hidden>'
             .  '<div class="cm-hdr"><span>' . e($labels['photo']) . '</span>'
             .  '<button type="button" class="cm-x" data-cm-close aria-label="বন্ধ করুন">&times;</button></div>'
             .  '<div class="cm-stage">'
             .  '<button type="button" class="cm-arw" data-cm-prev aria-label="আগের ছবি">&lsaquo;</button>'
             .  '<div class="cm-shot" role="img" aria-label="">'
             .  ($wm !== '' ? '<span class="cm-wm">' . e($wm) . '</span><span class="cm-wm2">' . e($wm) . '</span>' : '')
             .  '</div>'
             .  '<button type="button" class="cm-arw" data-cm-next aria-label="পরের ছবি">&rsaquo;</button>'
             .  '</div>'
             .  '<p class="cm-cap"></p><p class="cm-count"></p><div class="cm-strip">';
        foreach ($media['photos'] as $i => $p) {
            $src = (string) $p['file_path'];
            $out .= '<button type="button" class="cm-th" data-cm-i="' . (int) $i . '"'
                 .  ' data-src="' . e($src) . '" data-cap="' . e((string) $p['caption']) . '"'
                 .  ' aria-label="ছবি ' . e(bn_digits($i + 1)) . '">'
                 .  '<span class="cm-thimg" style="background-image:url(' . e($src) . ')"></span></button>';
        }
        $out .= '</div><p class="cm-total" hidden>' . (int) $total . '</p></div>';
    }

    // ── ভিডিওর ওভারলে ──
    if ($media['videos']) {
        $out .= '<div class="cm-ov" id="cm-videos" hidden>'
             .  '<div class="cm-hdr"><span>' . e($labels['video']) . '</span>'
             .  '<button type="button" class="cm-x" data-cm-close aria-label="বন্ধ করুন">&times;</button></div>'
             .  '<div class="cm-vlist">';
        foreach ($media['videos'] as $v) {
            $meta = course_video_parse((string) $v['video_url']);
            if (!$meta) {
                continue; // লিংক নষ্ট/অচেনা — নীরবে বাদ, ভাঙা কার্ড দেখানোর চেয়ে ভালো
            }
            $name = trim((string) $v['caption']) !== '' ? (string) $v['caption'] : 'ভিডিও';
            $out .= '<button type="button" class="cm-vcard" data-embed="' . e($meta['embed']) . '" data-name="' . e($name) . '">'
                 .  '<span class="cm-vthumb"><img src="' . e($meta['thumb']) . '" alt="" loading="lazy"'
                 .  ' onerror="this.style.display=\'none\'"></span>'
                 .  '<span class="cm-vmeta"><span class="cm-vname">' . e($name) . '</span>'
                 .  '<span class="cm-vsrc">' . e(course_media_provider_label((string) $meta['provider'])) . '</span></span></button>';
        }
        $out .= '</div>'
             .  '<div class="cm-vplay" hidden>'
             .  '<button type="button" class="cm-back">&lsaquo; সব ভিডিও</button>'
             .  '<div class="cm-frame"></div><p class="cm-cap cm-vcap"></p></div>'
             .  '</div>';
    }

    return $out;
}

// ─────────────────────────────────────────────────────────────────────────────
// 🦶 ফুটারের শেয়ার্ড হেল্পার (২০২৬-১০-০৫)
//
// ফুটারে দেখানো লেখা/সংখ্যা যাতে কোডে হার্ডকোড না থাকে — অ্যাডমিন সেটিংস থেকেই আসে,
// আর খালি থাকলে এখানকার ডিফল্ট দেখায় (🔴 `?:` দিয়ে — `get_setting()`-এর তৃতীয়
// প্যারামিটার খালি স্ট্রিং কভার করে না, উপরের "get_setting" ঘরের নিয়ম)।
// সবগুলোই `settings` key-value থেকে, তাই **কোনো মাইগ্রেশন লাগে না**।
// ─────────────────────────────────────────────────────────────────────────────

/**
 * ফুটারের একদম নিচের কপিরাইট লাইন (HTML, escape করা **নয়** — নিচে দেখুন)।
 *
 * 🔴 `{year}` ও `{site}` প্লেসহোল্ডার সাপোর্ট করে — অ্যাডমিন একবার লিখে রাখলে
 *    প্রতি বছর সাল নিজে থেকেই বদলায়, হাতে কিছু করতে হয় না।
 * 🔴 `schema.sql`-এর বসানো নমুনা লেখাটা ("© 2025 EduCenter …") অ্যাডমিন নিজে কিছু
 *    না লিখলে DB-তেই পড়ে থাকে — ফলে লাইভ সাইটে সাল পুরনো আর নামও ভুল দেখাত।
 *    তাই ঐ নমুনাটা চিনে নিয়ে অটো-লেখায় ফিরিয়ে দেওয়া হয় (SQL চালাতে হয় না)।
 * 🔴 আউটপুট ইচ্ছাকৃতভাবে escape করা হয় না (আগের আচরণই অপরিবর্তিত) — অ্যাডমিন
 *    `&copy;` জাতীয় এন্টিটি লিখতে পারেন; তাই `{site}`-এর মানটা আলাদা করে `e()`-তে।
 */
function footer_text_html(): string
{
    $raw = trim((string) get_setting('footer_text'));

    if ($raw === '' || preg_match('~^(?:©|&copy;)\s*20\d\d\s+EduCenter~iu', $raw)) {
        $raw = '© {year} {site}. সকল অধিকার সংরক্ষিত।';
    }

    $name = trim((string) get_setting('site_name')) ?: 'EduCenter';

    return str_replace(['{year}', '{site}'], [date('Y'), e($name)], $raw);
}

/** ফুটারের ব্র্যান্ড-ব্লকের ছোট বর্ণনা (আগে কোডে হার্ডকোড ছিল)। */
function footer_about_text(): string
{
    return get_setting('footer_about')
        ?: 'গুণগত শিক্ষার মাধ্যমে উন্নত ভবিষ্যৎ গড়ি। আমাদের লক্ষ্য প্রতিটি শিক্ষার্থীর সম্ভাবনা বিকশিত করা।';
}

/**
 * "সংখ্যায় সাফল্য" স্ট্যাট — `[value, label, icon, color]`।
 *
 * 🔴 হোমপেজের বড় সেকশন (`index.php`) **ও** ফুটারের ট্রাস্ট-সারি দুটোই এই একটাই
 *    ফাংশন পড়ে — দুই জায়গায় আলাদা ডিফল্ট রাখলে সময়ের সাথে সংখ্যা দুরকম হয়ে যেত।
 * ⚠️ icon/color ইচ্ছাকৃতভাবে কোডে (decorative, থিম-নিরপেক্ষ — CLAUDE.md-এর রঙের নিয়ম)।
 */
function site_stats(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $defaults = [
        ['500+', 'সফল শিক্ষার্থী',    'users',           'blue'],
        ['50+',  'কোর্স সমূহ',         'book-open',       'green'],
        ['20+',  'অভিজ্ঞ শিক্ষক',     'graduation-cap',  'purple'],
        ['98%',  'সন্তুষ্ট শিক্ষার্থী', 'heart-handshake', 'red'],
    ];

    $out = [];
    foreach ($defaults as $si => $sd) {
        $sn = $si + 1;
        $out[] = [
            'value' => get_setting("stat{$sn}_value") ?: $sd[0],
            'label' => get_setting("stat{$sn}_label") ?: $sd[1],
            'icon'  => $sd[2],
            'color' => $sd[3],
        ];
    }

    return $cache = $out;
}

/**
 * এখন কয়টা কোর্সে ভর্তি চলছে (ফুটারের চিপে)।
 *
 * 🔴 গণনা SQL-এ নয়, PHP-তে `course_reg_open()` দিয়ে — ভর্তির শেষ সময় পেরিয়ে যাওয়া
 *    ব্যাচও DB-তে `registration_open = 1` থাকে, SQL-এ গুনলে সংখ্যাটা বেশি দেখাত
 *    (`index.php`-এর হুবহু একই নিয়ম; SQL-এ `NOW()` দেওয়া যায় না — MySQL সার্ভারের
 *    টাইমজোন ঢাকার সাথে না-ও মিলতে পারে)।
 * 🔴 `SELECT *` — `registration_deadline` মাইগ্রেশনের আগেও যেন কোয়েরিটা না ভাঙে।
 * 🔴 পুরোটা try/catch-এ + রিকোয়েস্ট-প্রতি একবার (static) — ফুটার **সব** পাবলিক পাতায়
 *    বসে, তাই এটা ভাঙলে পুরো সাইট ভাঙত।
 */
function open_course_count(?PDO $db = null): int
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = 0;
    try {
        $db   = $db ?: get_db();
        // 🔴 কোর্স ধরে গোনা (ব্যাচ নয়) — হোমপেজের হিরো-বোতামের cix_unique()-এর হুবহু নিয়ম (২০২৬-১২-০৯)
        $rows = $db->query('SELECT cb.*, c.title FROM course_batches cb JOIN courses c ON c.id = cb.course_id WHERE cb.is_active = 1')->fetchAll();
        $cache = count(cix_unique(array_values(array_filter($rows, fn($ocRow) => course_reg_open($ocRow)))));
    } catch (Throwable $e) {
        $cache = 0;
    }

    return $cache;
}
