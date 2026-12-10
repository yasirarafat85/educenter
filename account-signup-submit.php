<?php
// অভিভাবক signup সাবমিট হ্যান্ডলার
require_once __DIR__ . '/includes/user-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('account-signup');
}

function signup_fail(string $msg): void
{
    set_flash('error', $msg);
    $post = $_POST;
    unset($post['password'], $post['password_confirm']); // পাসওয়ার্ড সেশনে রাখব না
    $_SESSION['account_signup_old'] = $post;
    redirect('account-signup');
}

if (!csrf_verify()) {
    signup_fail('ফর্ম টোকেন মিলছে না, আবার চেষ্টা করুন।');
}
if (is_spam_submission($_POST)) {
    redirect('index.php');
}

$db = get_db();
$ip = client_ip();
if (form_submit_rate_limited($db, $ip)) {
    signup_fail('অল্প সময়ে অনেকবার চেষ্টা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
}

$phone = trim($_POST['phone'] ?? '');
$fullName = trim($_POST['full_name'] ?? '');
$password = (string) ($_POST['password'] ?? '');
$confirm = (string) ($_POST['password_confirm'] ?? '');

if (!is_valid_bd_phone($phone)) {
    signup_fail('সঠিক মোবাইল নাম্বার দিন (যেমন: 017xxxxxxxx)।');
}
// আসল কাস্টমার যাচাই — এই ফোনে অন্তত একটা রেজিস্ট্রেশন থাকতে হবে।
$stmt = $db->prepare('SELECT COUNT(*) c FROM registrations WHERE phone = :p');
$stmt->execute(['p' => $phone]);
$found = (int) $stmt->fetch()['c'] > 0;
// 🔴 পুরাতন শিক্ষার্থী (legacy_students — Excel/CSV দিয়ে আনা) registrations-এ থাকে না,
//    তাই না পেলে ঐ তালিকাও মিলিয়ে দেখি — নাহলে তাঁরা "রেজিস্ট্রেশন পাওয়া যায়নি" এরর পেতেন।
//    account.php/ajax-lookup-registration.php-এর হুবহু শেষ-১০-ডিজিট প্যাটার্ন (ফরম্যাট ভিন্ন হলেও মেলে),
//    try/catch-এ — টেবিল না থাকলে চুপচাপ বাদ, আগের মতোই শুধু registrations যাচাই হয়।
if (!$found) {
    try {
        $lg = $db->prepare("SELECT COUNT(*) c FROM legacy_students
                             WHERE RIGHT(REGEXP_REPLACE(phone, '[^0-9]', ''), 10) = :k");
        $lg->execute(['k' => phone_last10($phone)]);
        $found = (int) $lg->fetch()['c'] > 0;
    } catch (Throwable $e) { /* legacy_students টেবিল নেই — এড়িয়ে যাই */ }
}
if (!$found) {
    signup_fail('এই নাম্বারে কোনো রেজিস্ট্রেশন পাওয়া যায়নি। কোর্সে রেজিস্ট্রেশনের সময় দেওয়া নাম্বারটি দিন।');
}
// ইতিমধ্যে অ্যাকাউন্ট আছে কিনা
$stmt = $db->prepare('SELECT COUNT(*) c FROM users WHERE phone = :p');
$stmt->execute(['p' => $phone]);
if ((int) $stmt->fetch()['c'] > 0) {
    signup_fail('এই নাম্বারে ইতিমধ্যে একটি অ্যাকাউন্ট আছে। লগইন করুন অথবা অ্যাডমিনের সাথে যোগাযোগ করুন।');
}
if (mb_strlen($password) < 6) {
    signup_fail('পাসওয়ার্ড কমপক্ষে 6 অক্ষরের দিন।');
}
if ($password !== $confirm) {
    signup_fail('দুটি পাসওয়ার্ড মিলছে না।');
}

$db->prepare('INSERT INTO users (phone, password_hash, full_name, status) VALUES (:p, :h, :n, "pending")')
   ->execute(['p' => $phone, 'h' => password_hash($password, PASSWORD_DEFAULT), 'n' => $fullName ?: null]);

// 🪪 শিশুর জন্ম তারিখ (ঐচ্ছিক) — আলাদা UPDATE, try/catch-এ: মাইগ্রেশন (migrate-user-verify-dob.sql)
//    না চললেও অ্যাকাউন্ট তৈরি কখনো ভাঙে না। 🔴 মিল/অমিল এখানে যাচাই বা জানানো হয় না (functions.php-এর ঘর)।
$verifyDob = signup_dob_clean($_POST['child_dob'] ?? '');
if ($verifyDob !== null && db_has_column($db, 'users', 'verify_dob')) {
    try {
        $db->prepare('UPDATE users SET verify_dob = :d WHERE phone = :p')->execute(['d' => $verifyDob, 'p' => $phone]);
    } catch (Throwable $e) { /* চুপচাপ বাদ */ }
}

form_record_submit($db, $ip);
unset($_SESSION['account_signup_old']);

// 👪 অটো-approve (A7) — সুইচ চালু + কনফার্মড অর্ডার + জন্ম তারিখ হুবহু মিললে তবেই।
// 🔴 না মিললে আগের হুবহু একই বার্তা (মিল/অমিল ফাঁস নয়)।
if (user_auto_approve_try($db, $phone, $verifyDob)) {
    set_flash('success', 'অ্যাকাউন্ট চালু হয়েছে! এখন মোবাইল নাম্বার ও পাসওয়ার্ড দিয়ে লগইন করুন।');
    redirect('account-login');
}

set_flash('success', 'অ্যাকাউন্ট তৈরি হয়েছে! অ্যাডমিন যাচাই করে approve করলে আপনি লগইন করতে পারবেন।');
redirect('account-login');
