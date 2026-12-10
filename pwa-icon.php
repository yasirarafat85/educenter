<?php
// 📱 PWA আইকন (U7, ২০২৬-১২-১০) — সাইটের লোগো থেকে চৌকো PNG (১৯২/৫১২)।
// 🔴 শুধু সার্ভারের নিজের ফাইল পড়া হয় — লোগো বাইরের URL হলে কখনো নামানো হয় না, তখন থিমের রঙে
//    সাইটের নামের প্রথম অক্ষর। `m=1` = maskable (চারপাশে বাড়তি ফাঁকা, অ্যান্ড্রয়েড গোল করে কাটে)।
require_once __DIR__ . '/includes/functions.php';

$size  = ((int) ($_GET['s'] ?? 192)) >= 512 ? 512 : 192;
$mask  = !empty($_GET['m']);
$pal   = get_active_site_palette();
[$pr, $pg, $pb] = $pal['primary'];

if (!function_exists('imagecreatetruecolor')) { http_response_code(404); exit; }

$im = imagecreatetruecolor($size, $size);
$white = imagecolorallocate($im, 255, 255, 255);
imagefill($im, 0, 0, $mask ? imagecolorallocate($im, $pr, $pg, $pb) : $white);

$src  = null;
$logo = (string) get_setting('logo_path', '');
if ($logo !== '' && !preg_match('~^[a-z]+:~i', $logo)) {
    $root = realpath(__DIR__);
    $abs  = realpath(__DIR__ . '/' . ltrim($logo, '/'));
    if ($abs && $root && strpos($abs, $root . DIRECTORY_SEPARATOR) === 0 && is_file($abs) && filesize($abs) < 8 * 1024 * 1024) {
        $data = @file_get_contents($abs);
        if ($data !== false) $src = @imagecreatefromstring($data);
    }
}

if ($src) {
    $pad = $mask ? (int) round($size * 0.2) : (int) round($size * 0.06);
    if ($mask) {
        $r = (int) round($size * 0.34);
        imagefilledellipse($im, (int) ($size / 2), (int) ($size / 2), $r * 2 + $pad, $r * 2 + $pad, $white);
    }
    $box = $size - 2 * $pad;
    $w = imagesx($src); $h = imagesy($src);
    $sc = min($box / max(1, $w), $box / max(1, $h));
    $nw = max(1, (int) round($w * $sc)); $nh = max(1, (int) round($h * $sc));
    imagealphablending($im, true);
    imagecopyresampled($im, $src, (int) (($size - $nw) / 2), (int) (($size - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);
} else {
    // লোগো নেই/বাইরের — থিমের রঙের বৃত্তে বড় সাদা ইংরেজি অক্ষর (ফন্ট ছাড়াই GD-র নিজের হরফ বড় করে)
    $bg = imagecolorallocate($im, $pr, $pg, $pb);
    if (!$mask) imagefilledellipse($im, (int) ($size / 2), (int) ($size / 2), $size - 4, $size - 4, $bg);
    $name = (string) get_setting('site_name', 'E');
    $ch = strtoupper(preg_replace('/[^A-Za-z]/', '', $name)[0] ?? 'E');
    $t = imagecreatetruecolor(10, 16);
    imagefill($t, 0, 0, $bg);
    imagestring($t, 5, 1, 0, $ch, $white);
    $g = (int) round($size * 0.45);
    imagecopyresized($im, $t, (int) (($size - $g * 10 / 16) / 2), (int) (($size - $g) / 2), 0, 0, (int) ($g * 10 / 16), $g, 10, 16);
    imagedestroy($t);
}

header('Content-Type: image/png');
header('Cache-Control: public, max-age=604800');
imagepng($im);
imagedestroy($im);
