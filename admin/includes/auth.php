<?php
// এডমিন লগইন যাচাই, সেশন ম্যানেজমেন্ট ও ব্রুট-ফোর্স প্রতিরোধ

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/activity.php';
require_once __DIR__ . '/totp.php';

const ADMIN_MAX_LOGIN_ATTEMPTS = 5;
const ADMIN_LOGIN_WINDOW_MINUTES = 15;
// নিষ্ক্রিয়তা টাইমআউট — এত মিনিট কোনো অ্যাডমিন অনুরোধ (পেজ লোড/অ্যাকশন) না এলে অটো-লগআউট
const ADMIN_IDLE_TIMEOUT_MINUTES = 30;

function admin_client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// 🔒 ইউজারনেম-ভিত্তিক সীমা (২০২৬-১১-১৩, অডিট S2): একই ইউজারনেমে **যেকোনো IP মিলিয়ে** এতগুলো ভুল
// হলে ঐ ইউজারনেমের পাসওয়ার্ড-লগইন সাময়িক বন্ধ। আগে শুধু IP-প্রতি সীমা ছিল, তাই অনেক IP থেকে
// ধীরে ধীরে চেষ্টা করলে আটকাত না। ⚠️ ফিঙ্গারপ্রিন্ট লগইন এই সীমায় পড়ে না (webauthn-login.php
// শুধু IP দেখে) — তাই কেউ ইচ্ছে করে লক করালেও আসল অ্যাডমিন ফিঙ্গার দিয়ে ঢুকতে পারেন।
const ADMIN_MAX_USERNAME_ATTEMPTS = 10;
// অ্যাডমিন/মডারেটরের **নতুন** পাসওয়ার্ডের ন্যূনতম দৈর্ঘ্য (পুরনো পাসওয়ার্ড বদলানো পর্যন্ত চলবে)
const ADMIN_MIN_PASSWORD_LENGTH = 10;

function admin_username_rate_limited(string $username): bool
{
    if ($username === '') {
        return false;
    }
    $stmt = get_db()->prepare(
        'SELECT COUNT(*) c FROM login_attempts
         WHERE username = :u AND success = 0 AND attempted_at > (NOW() - INTERVAL :mins MINUTE)'
    );
    $stmt->bindValue('u', $username);
    $stmt->bindValue('mins', ADMIN_LOGIN_WINDOW_MINUTES, PDO::PARAM_INT);
    $stmt->execute();
    return (int) $stmt->fetch()['c'] >= ADMIN_MAX_USERNAME_ATTEMPTS;
}

// এই IP থেকে সাম্প্রতিক সময়ে অনেক বেশি ভুল লগইন চেষ্টা হয়েছে কিনা
function admin_is_rate_limited(string $ip): bool
{
    $stmt = get_db()->prepare(
        'SELECT COUNT(*) c FROM login_attempts
         WHERE ip_address = :ip AND success = 0 AND attempted_at > (NOW() - INTERVAL :mins MINUTE)'
    );
    $stmt->bindValue('ip', $ip);
    $stmt->bindValue('mins', ADMIN_LOGIN_WINDOW_MINUTES, PDO::PARAM_INT);
    $stmt->execute();
    return (int) $stmt->fetch()['c'] >= ADMIN_MAX_LOGIN_ATTEMPTS;
}

// কত দিনের লগইন-ইতিহাস রাখা হবে (আগে ১ দিন ছিল — শুধু brute-force ঠেকাতে; এখন
// admin/login-logs.php-এ দেখা যায় বলে ৯০ দিন)
const ADMIN_LOGIN_LOG_KEEP_DAYS = 90;

function admin_record_login_attempt(string $ip, string $username, bool $success, string $method = 'password', ?int $adminId = null): void
{
    $db = get_db();
    try {
        $db->prepare('INSERT INTO login_attempts (ip_address, username, success, method, admin_id) VALUES (:ip, :u, :s, :m, :aid)')
            ->execute(['ip' => $ip, 'u' => $username, 's' => $success ? 1 : 0, 'm' => $method, 'aid' => $adminId]);
    } catch (PDOException $ex) {
        // 🔴 মাইগ্রেশন (migrate-admin-visibility.sql) চালানো না থাকলেও লগইন যেন কখনো না ভাঙে
        $db->prepare('INSERT INTO login_attempts (ip_address, username, success) VALUES (:ip, :u, :s)')
            ->execute(['ip' => $ip, 'u' => $username, 's' => $success ? 1 : 0]);
    }

    // পুরনো লগ ছাঁটাই — রেট-লিমিট শুধু শেষ ১৫ মিনিট দেখে, তাই মেয়াদ বাড়ালে কিছু ভাঙে না
    $db->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL ' . (int) ADMIN_LOGIN_LOG_KEEP_DAYS . ' DAY)');
}

// ফেরায়: true = লগইন হয়ে গেছে · '2fa' = পাসওয়ার্ড ঠিক, এখন অ্যাপের কোড লাগবে · false = ভুল
// 🔐 ২-ধাপ চালু থাকলে (অডিট A10) পাসওয়ার্ডে আসল সেশন বসে না — শুধু অপেক্ষার চিহ্ন
// (admin_2fa_pending); admin_logged_in() তখনো false, তাই কোনো অ্যাডমিন পাতা খোলে না।
function admin_attempt_login(string $username, string $password)
{
    $stmt = get_db()->prepare('SELECT * FROM admin_users WHERE username = :u LIMIT 1');
    $stmt->execute(['u' => $username]);
    $admin = $stmt->fetch();

    // is_active=0 (নিষ্ক্রিয় করা) অ্যাকাউন্ট লগইন করতে পারবে না
    if ($admin && (int) ($admin['is_active'] ?? 1) === 1 && password_verify($password, $admin['password_hash'])) {
        if (totp_admin_enabled($admin)) {
            session_regenerate_id(true);
            $_SESSION['admin_2fa_pending'] = ['id' => (int) $admin['id'], 'u' => (string) $admin['username'], 'at' => time(), 'fails' => 0];
            return '2fa';
        }
        admin_establish_session($admin);
        return true;
    }

    return false;
}

// অপেক্ষমাণ ২-ধাপ লগইন (পাসওয়ার্ড ঠিক, কোড বাকি) — মেয়াদ পেরোলে মুছে null
function admin_2fa_pending(): ?array
{
    $p = $_SESSION['admin_2fa_pending'] ?? null;
    if (!is_array($p) || empty($p['id'])) {
        return null;
    }
    if (time() - (int) ($p['at'] ?? 0) > TOTP_PENDING_SECONDS) {
        unset($_SESSION['admin_2fa_pending']);
        return null;
    }
    return $p;
}

// দ্বিতীয় ধাপ: কোড মিললে আসল সেশন বসে। ফেরায় 'totp'/'backup' (সফল), 'expired', 'locked' বা '' (ভুল)।
// 🔴 এক পাসওয়ার্ড-ধাপে সর্বোচ্চ ৫টা ভুল কোড — তারপর আবার পাসওয়ার্ড দিতে হয়।
function admin_complete_2fa(string $code, bool $isBackup): string
{
    $p = admin_2fa_pending();
    if ($p === null) {
        return 'expired';
    }
    $db = get_db();
    $st = $db->prepare('SELECT * FROM admin_users WHERE id = :id LIMIT 1');
    $st->execute(['id' => (int) $p['id']]);
    $admin = $st->fetch();
    if (!$admin || (int) ($admin['is_active'] ?? 1) !== 1) {
        unset($_SESSION['admin_2fa_pending']);
        return 'expired';
    }
    if (!totp_admin_enabled($admin)) {
        // মাঝপথে ২-ধাপ বন্ধ করা হয়েছে (রিকভারি) — পাসওয়ার্ড তো আগেই মিলেছে
        unset($_SESSION['admin_2fa_pending']);
        admin_establish_session($admin);
        return 'totp';
    }
    $how = totp_verify_login($db, $admin, $code, $isBackup);
    if ($how === '') {
        $_SESSION['admin_2fa_pending']['fails'] = (int) ($p['fails'] ?? 0) + 1;
        if ($_SESSION['admin_2fa_pending']['fails'] >= 5) {
            unset($_SESSION['admin_2fa_pending']);
            return 'locked';
        }
        return '';
    }
    unset($_SESSION['admin_2fa_pending']);
    admin_establish_session($admin);
    return $how;
}

// লগইন সফল হলে সেশন-কী বসানো (পাসওয়ার্ড ও ফিঙ্গারপ্রিন্ট দুই পথেই ব্যবহার হয় — DRY)
function admin_establish_session(array $admin): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_name'] = $admin['full_name'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_role'] = $admin['role'] ?? 'admin';
    $decoded = json_decode($admin['permissions'] ?? '[]', true);
    $_SESSION['admin_permissions'] = admin_normalize_permissions($decoded); // সেকশন=>caps[] ম্যাপ
    $_SESSION['admin_last_activity'] = time(); // নিষ্ক্রিয়তা টাইমআউটের ভিত্তি
    unset($_SESSION['admin_seen_written']);    // নতুন সেশনে last_seen থ্রটল রিসেট

    // শেষ সফল লগইন কবে ও কোন IP থেকে (team.php ও লগইন লগে দেখানো হয়)
    try {
        get_db()->prepare('UPDATE admin_users SET last_login_at = NOW(), last_login_ip = :ip, last_seen_at = NOW() WHERE id = :id')
                ->execute(['ip' => admin_client_ip(), 'id' => (int) $admin['id']]);
    } catch (Throwable $e) {
        // কলাম নেই (মাইগ্রেশন বাকি) — লগইন তবু হবে
    }
}

function admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']);
}

function admin_require_login(): void
{
    if (!admin_logged_in()) {
        redirect('login.php');
    }

    // নিষ্ক্রিয়তা টাইমআউট: শেষ কার্যকলাপের পর নির্দিষ্ট সময় পার হলে সেশন শেষ করে লগইনে ফেরত।
    // প্রতিটা অ্যাডমিন পেজ/অ্যাকশন admin_require_login() ডাকে বলে প্রতিবার টাইমার রিফ্রেশ হয় (sliding)।
    $now = time();
    $last = $_SESSION['admin_last_activity'] ?? $now; // পুরনো সেশন (এই ফিচারের আগের) হলে graceful
    if ($now - $last > ADMIN_IDLE_TIMEOUT_MINUTES * 60) {
        admin_logout();
        redirect('login.php?expired=1');
    }
    $_SESSION['admin_last_activity'] = $now;
    admin_touch_last_seen();   // "এখন অনলাইনে" (৬০ সেকেন্ডে একবার লেখে)

    // 🔑 কার্যকলাপ লগ — প্রতিটা পরিবর্তন (POST) এখানেই ধরা পড়ে, তাই আলাদা পেজে কোড লাগে না।
    // অনুমতি-চেকের **আগে** লগ করা হয় ইচ্ছাকৃতভাবে: অনুমতি ছাড়া কেউ কিছু করার চেষ্টা করলেও
    // সেটা রেকর্ড থাকে (নিরাপত্তার দিক থেকে ঐ চেষ্টাটা জানা বেশি জরুরি)।
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_log_activity(basename($_SERVER['SCRIPT_NAME'] ?? ''));
    }

    // রোল-ভিত্তিক অ্যাক্সেস: এই পেজে মডারেটরের অনুমতি আছে কিনা (মূল অ্যাডমিন সবসময় পায়)
    $script = basename($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '');
    if ($script === '' || admin_is_super()) {
        return; // super সব পায়, বাকি চেক লাগে না
    }
    // (ক) পেজ খোলার (view) অনুমতি
    if (!admin_can_page($script)) {
        set_flash('error', 'দুঃখিত, এই অংশে আপনার অ্যাক্সেস নেই।');
        redirect('index.php');
    }
    // (খ) কোনো পরিবর্তন (POST) হলে — সেটা ডিলিট নাকি এডিট বুঝে সেই অনুমতি চেক
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $act = $_POST['action'] ?? ($_GET['action'] ?? '');
        $cap = in_array($act, admin_delete_actions(), true) ? 'delete' : 'edit';
        // 🧩 স্টাফ-কাজ ঠিক এই (পেজ, অ্যাকশন) খুললে এডিট/ডিলিট cap না থাকলেও ছাড় —
        //    আসল সীমা (যেমন "শুধু confirmed, pending থেকে") সংশ্লিষ্ট হ্যান্ডলারে যাচাই হয়।
        if (!admin_can_action($script, $cap) && !admin_task_allows($script, $act)) {
            set_flash('error', $cap === 'delete' ? 'দুঃখিত, এখানে ডিলিট করার অনুমতি নেই।' : 'দুঃখিত, এখানে পরিবর্তন করার অনুমতি নেই।');
            $ref = $_SERVER['HTTP_REFERER'] ?? '';
            $host = $_SERVER['HTTP_HOST'] ?? '';
            redirect(($ref !== '' && $host !== '' && strpos($ref, '://' . $host . '/') !== false) ? $ref : 'index.php');
        }
    }
}

function admin_logout(): void
{
    $_SESSION = [];
    session_destroy();
}

function current_admin_name(): string
{
    return $_SESSION['admin_name'] ?? '';
}
