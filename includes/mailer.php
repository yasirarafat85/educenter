<?php
/* ════════════════════════════════════════════════════════════════════════════
 * ✉️ ইমেইল পাঠানো — খাঁটি PHP-তে ছোট SMTP ক্লায়েন্ট  (২০২৬-১২-০৯, ডিজিটাল বই)
 *
 * কেন নিজের লেখা: শেয়ার্ড হোস্টে Composer নেই, তাই PHPMailer বসানো যায় না।
 * cPanel-এ একটা ইমেইল অ্যাকাউন্ট (যেমন books@ডোমেইন) বানিয়ে তার SMTP তথ্য
 * অ্যাডমিন → "ডিজিটাল বই" পাতায় বসালে এখান থেকেই মেইল যায়।
 *
 * সেটিংস (key-value, মাইগ্রেশন লাগে না): smtp_host · smtp_port · smtp_secure
 * (ssl|tls|none) · smtp_user · smtp_pass · smtp_noverify ('1' = সার্টিফিকেট যাচাই
 * বন্ধ) · mail_from · mail_from_name।
 *
 * 🔴🔴 পাসওয়ার্ড কখনো এরর/লগ/পর্দায় নয় — এররে শুধু সার্ভারের উত্তরের কোড ও
 *      ছোট বর্ণনা যায়, আমাদের পাঠানো কমান্ড নয়।
 * 🔴 smtp_host খালি থাকলে PHP-র `mail()` দিয়ে চেষ্টা (অনেক হোস্টে স্প্যামে যায়,
 *    তাই পাতায় SMTP বসানোর পরামর্শ দেওয়া আছে)।
 * ════════════════════════════════════════════════════════════════════════════ */

function mailer_cfg(): array
{
    $sec = strtolower(trim(get_setting('smtp_secure')));
    if (!in_array($sec, ['ssl', 'tls', 'none'], true)) {
        $sec = 'ssl';
    }
    $port = (int) get_setting('smtp_port');
    if ($port <= 0 || $port > 65535) {
        $port = $sec === 'ssl' ? 465 : ($sec === 'tls' ? 587 : 25);
    }
    $user = trim(get_setting('smtp_user'));
    $from = trim(get_setting('mail_from')) ?: $user;
    return [
        'host'     => trim(get_setting('smtp_host')),
        'port'     => $port,
        'secure'   => $sec,
        'user'     => $user,
        'pass'     => (string) get_setting('smtp_pass'),
        'noverify' => get_setting('smtp_noverify') === '1',
        'from'     => $from,
        'name'     => trim(get_setting('mail_from_name')) ?: (get_setting('site_name') ?: 'EduCenter'),
    ];
}

function mailer_configured(): bool
{
    $c = mailer_cfg();
    return $c['host'] !== '' && $c['user'] !== '' && $c['pass'] !== '' && filter_var($c['from'], FILTER_VALIDATE_EMAIL);
}

/** হেডারে বসানোর আগে লাইন-ভাঙা ছাঁটা (হেডার-ইনজেকশন গার্ড) */
function mailer_clean_header(string $s): string
{
    return trim(preg_replace('/[\r\n\x00]+/', ' ', $s));
}

function mailer_encode_header(string $s): string
{
    $s = mailer_clean_header($s);
    return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

/** পুরো বার্তা (হেডার + মাল্টিপার্ট বডি) — SMTP ও mail() দুই পথেই এটাই */
function mailer_build(array $c, string $to, string $subject, string $html, string $text): array
{
    $boundary = 'b_' . bin2hex(random_bytes(12));
    $host = parse_url((string) (defined('SITE_URL') ? SITE_URL : ''), PHP_URL_HOST) ?: 'localhost';
    $headers = [
        'Date: ' . date('r'),
        'From: ' . mailer_encode_header($c['name']) . ' <' . mailer_clean_header($c['from']) . '>',
        'To: <' . mailer_clean_header($to) . '>',
        'Subject: ' . mailer_encode_header($subject),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $host . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $body  = '--' . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text)) . "\r\n";
    $body .= '--' . $boundary . "\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html)) . "\r\n";
    $body .= '--' . $boundary . "--\r\n";
    return [$headers, $body];
}

/**
 * একটা মেইল পাঠানো। ফেরত: ['ok' => bool, 'error' => string]
 * 🔴 এরর-লেখায় কখনো পাসওয়ার্ড/ইউজারনেমের base64 থাকে না।
 */
function mailer_send(string $to, string $subject, string $html, string $text = ''): array
{
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'ইমেইল ঠিকানাটা সঠিক নয়'];
    }
    if ($text === '') {
        $text = trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</p>~i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
    }
    $c = mailer_cfg();
    if ($c['host'] === '') {
        return mailer_send_php($c, $to, $subject, $html, $text);
    }
    if ($c['user'] === '' || $c['pass'] === '') {
        return ['ok' => false, 'error' => 'SMTP-এর ইউজারনেম/পাসওয়ার্ড বসানো নেই'];
    }
    if (!filter_var($c['from'], FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'প্রেরকের ইমেইল ঠিকানা সঠিক নয়'];
    }
    return mailer_send_smtp($c, $to, $subject, $html, $text);
}

function mailer_send_php(array $c, string $to, string $subject, string $html, string $text): array
{
    if (!function_exists('mail') || !filter_var($c['from'], FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'SMTP বসানো নেই'];
    }
    [$headers, $body] = mailer_build($c, $to, $subject, $html, $text);
    // mail() নিজে To ও Subject বসায় — হেডার থেকে বাদ
    $h = array_values(array_filter($headers, static function ($l) {
        return stripos($l, 'To:') !== 0 && stripos($l, 'Subject:') !== 0;
    }));
    $ok = @mail($to, mailer_encode_header($subject), $body, implode("\r\n", $h), '-f' . $c['from']);
    return ['ok' => (bool) $ok, 'error' => $ok ? '' : 'সার্ভারের mail() পাঠাতে পারেনি'];
}

function mailer_send_smtp(array $c, string $to, string $subject, string $html, string $text): array
{
    $ctx = stream_context_create(['ssl' => [
        'verify_peer'       => !$c['noverify'],
        'verify_peer_name'  => !$c['noverify'],
        'allow_self_signed' => $c['noverify'],
        'SNI_enabled'       => true,
        'peer_name'         => $c['host'],
    ]]);
    $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'];
    $errno = 0; $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        $hint = $c['secure'] === 'ssl' ? ' (পোর্ট/সার্টিফিকেট মিলিয়ে দেখুন)' : '';
        return ['ok' => false, 'error' => 'সার্ভারে সংযোগ হয়নি: ' . mb_substr((string) $errstr, 0, 80) . $hint];
    }
    stream_set_timeout($fp, 20);

    $read = static function () use ($fp): array {
        $all = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $all .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') { break; }
        }
        return [(int) substr($all, 0, 3), trim($all)];
    };
    $cmd = static function (string $line) use ($fp, $read): array {
        fwrite($fp, $line . "\r\n");
        return $read();
    };
    // 🔴 এররে শুধু ধাপের নাম + সার্ভারের কোড/লেখা (আমাদের পাঠানো লাইন নয়)
    $fail = static function (string $step, array $r) use ($fp): array {
        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        return ['ok' => false, 'error' => $step . ' ব্যর্থ (' . $r[0] . ' ' . mb_substr(preg_replace('/\s+/', ' ', $r[1]), 4, 90) . ')'];
    };

    $r = $read();
    if ($r[0] !== 220) { return $fail('সংযোগ', $r); }
    $me = parse_url((string) (defined('SITE_URL') ? SITE_URL : ''), PHP_URL_HOST) ?: 'localhost';
    $r = $cmd('EHLO ' . $me);
    if ($r[0] !== 250) { return $fail('EHLO', $r); }
    if ($c['secure'] === 'tls') {
        $r = $cmd('STARTTLS');
        if ($r[0] !== 220) { return $fail('STARTTLS', $r); }
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return $fail('TLS', [0, '    সার্টিফিকেট মেলেনি']);
        }
        $r = $cmd('EHLO ' . $me);
        if ($r[0] !== 250) { return $fail('EHLO', $r); }
    }
    $r = $cmd('AUTH LOGIN');
    if ($r[0] !== 334) { return $fail('লগইন', $r); }
    $r = $cmd(base64_encode($c['user']));
    if ($r[0] !== 334) { return $fail('লগইন', $r); }
    $r = $cmd(base64_encode($c['pass']));
    if ($r[0] !== 235) { return $fail('লগইন (ইউজারনেম/পাসওয়ার্ড)', $r); }
    $r = $cmd('MAIL FROM:<' . mailer_clean_header($c['from']) . '>');
    if ($r[0] !== 250) { return $fail('প্রেরক', $r); }
    $r = $cmd('RCPT TO:<' . mailer_clean_header($to) . '>');
    if ($r[0] !== 250 && $r[0] !== 251) { return $fail('প্রাপক', $r); }
    $r = $cmd('DATA');
    if ($r[0] !== 354) { return $fail('DATA', $r); }
    [$headers, $body] = mailer_build($c, $to, $subject, $html, $text);
    $msg = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    // ডট-স্টাফিং: লাইনের শুরুর '.' দ্বিগুণ
    $msg = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $msg));
    $msg = str_replace("\n", "\r\n", $msg);
    $r = $cmd($msg . "\r\n.");
    if ($r[0] !== 250) { return $fail('পাঠানো', $r); }
    @fwrite($fp, "QUIT\r\n");
    @fclose($fp);
    return ['ok' => true, 'error' => ''];
}
