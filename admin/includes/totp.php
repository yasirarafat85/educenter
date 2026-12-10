<?php
// 🔐 অ্যাডমিন ২-ধাপ যাচাই — TOTP (RFC 6238, Google Authenticator / Authy), অডিট A10, ২০২৬-১২-১০
// উপরের অংশ বিশুদ্ধ ফাংশন (DB/সেশন নেই), নিচে DB-ছোঁয়া হেল্পার।
// 🔑 লকআউট হলে শেষ উপায়: phpMyAdmin → UPDATE admin_users SET totp_enabled = 0 WHERE username = '…';

const TOTP_PERIOD = 30;          // সেকেন্ড
const TOTP_DIGITS = 6;
const TOTP_WINDOW = 1;           // ±১ ধাপ (ঘড়ির সামান্য পার্থক্য)
const TOTP_PENDING_SECONDS = 300; // পাসওয়ার্ডের পর কোড দেওয়ার সময় (৫ মিনিট)
const TOTP_BACKUP_COUNT = 8;

function totp_base32_encode(string $bin): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alpha[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
    }
    return $out;
}

function totp_base32_decode(string $b32): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32));
    $bits = '';
    foreach (str_split($b32) as $c) {
        $i = strpos($alpha, $c);
        if ($i === false) {
            continue;
        }
        $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_generate_secret(int $bytes = 20): string
{
    return totp_base32_encode(random_bytes($bytes));
}

function totp_step(?int $time = null): int
{
    return intdiv($time ?? time(), TOTP_PERIOD);
}

// HMAC-SHA1(চাবি, ধাপ) → ৬ অঙ্ক (RFC 4226 dynamic truncation)
function totp_code(string $secret, int $step): string
{
    $key = totp_base32_decode($secret);
    $msg = pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
    $h = hash_hmac('sha1', $msg, $key, true);
    $o = ord($h[19]) & 0x0F;
    $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % (10 ** TOTP_DIGITS)), TOTP_DIGITS, '0', STR_PAD_LEFT);
}

// কোড মিললে কোন ধাপে মিলেছে সেটা ফেরায় (একই কোড দুইবার ঠেকাতে), না মিললে null
function totp_match(string $secret, string $code, ?int $time = null, int $window = TOTP_WINDOW): ?int
{
    $code = totp_clean_code($code);
    if ($secret === '' || strlen($code) !== TOTP_DIGITS) {
        return null;
    }
    $now = totp_step($time);
    for ($d = -$window; $d <= $window; $d++) {
        if (hash_equals(totp_code($secret, $now + $d), $code)) {
            return $now + $d;
        }
    }
    return null;
}

// বাংলা অঙ্ক/ফাঁকা সহ লেখা কোড → শুধু English অঙ্ক
function totp_clean_code(string $code): string
{
    $code = strtr($code, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    return preg_replace('/\D/', '', $code);
}

function totp_uri(string $secret, string $user, string $issuer): string
{
    $label = rawurlencode($issuer) . ':' . rawurlencode($user);
    return 'otpauth://totp/' . $label . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer)
        . '&algorithm=SHA1&digits=' . TOTP_DIGITS . '&period=' . TOTP_PERIOD;
}

// পড়তে সহজ করে ৪ অক্ষর করে ভাগ
function totp_secret_display(string $secret): string
{
    return trim(chunk_split($secret, 4, ' '));
}

// রিকভারি কোড: xxxx-xxxx (ছোট হাতের hex) — [দেখানোর কোড, হ্যাশ] জোড়া
function totp_backup_generate(int $n = TOTP_BACKUP_COUNT): array
{
    $plain = [];
    $hashes = [];
    for ($i = 0; $i < $n; $i++) {
        $c = bin2hex(random_bytes(4));
        $plain[] = substr($c, 0, 4) . '-' . substr($c, 4);
        $hashes[] = password_hash($c, PASSWORD_DEFAULT);
    }
    return [$plain, $hashes];
}

function totp_backup_clean(string $code): string
{
    return strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code));
}

// মিললে ঐ হ্যাশটা বাদ দিয়ে বাকি তালিকা ফেরায়, না মিললে null
function totp_backup_consume(array $hashes, string $code): ?array
{
    $code = totp_backup_clean($code);
    if (strlen($code) !== 8) {
        return null;
    }
    foreach ($hashes as $i => $h) {
        if (is_string($h) && password_verify($code, $h)) {
            unset($hashes[$i]);
            return array_values($hashes);
        }
    }
    return null;
}

/* ─────────────── DB-ছোঁয়া হেল্পার ─────────────── */

// মাইগ্রেশন চলেছে কিনা (না চললে ২-ধাপ পুরো বন্ধ — লগইন আগের মতোই)
function totp_ready(?PDO $db = null): bool
{
    static $ok = null;
    if ($ok === null) {
        $ok = db_has_column($db ?? get_db(), 'admin_users', 'totp_enabled')
            && db_has_column($db ?? get_db(), 'admin_users', 'totp_last_step');
    }
    return $ok;
}

function totp_admin_enabled(array $admin): bool
{
    return totp_ready() && (int) ($admin['totp_enabled'] ?? 0) === 1 && (string) ($admin['totp_secret'] ?? '') !== '';
}

function totp_backup_list(array $admin): array
{
    $l = json_decode((string) ($admin['backup_codes'] ?? ''), true);
    return is_array($l) ? array_values(array_filter($l, 'is_string')) : [];
}

// লগইনের সময় কোড যাচাই — অ্যাপের কোড বা রিকভারি কোড। সফল হলে 'totp'/'backup', নাহলে ''।
// 🔴 একই অ্যাপ-কোড দুইবার নয় (totp_last_step-এর শর্তে UPDATE), রিকভারি কোড একবারই।
function totp_verify_login(PDO $db, array $admin, string $code, bool $isBackup): string
{
    if (!totp_admin_enabled($admin)) {
        return '';
    }
    if ($isBackup) {
        $rest = totp_backup_consume(totp_backup_list($admin), $code);
        if ($rest === null) {
            return '';
        }
        $st = $db->prepare('UPDATE admin_users SET backup_codes = :b WHERE id = :id AND backup_codes = :old');
        $st->execute(['b' => json_encode($rest), 'id' => (int) $admin['id'], 'old' => (string) $admin['backup_codes']]);
        return $st->rowCount() > 0 ? 'backup' : '';
    }
    $step = totp_match((string) $admin['totp_secret'], $code);
    if ($step === null) {
        return '';
    }
    $st = $db->prepare('UPDATE admin_users SET totp_last_step = :s WHERE id = :id AND totp_last_step < :s2');
    $st->execute(['s' => $step, 's2' => $step, 'id' => (int) $admin['id']]);
    return $st->rowCount() > 0 ? 'totp' : '';
}
