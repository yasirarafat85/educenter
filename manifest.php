<?php
// 📱 PWA manifest (U7, ২০২৬-১২-১০) — "হোম স্ক্রিনে যোগ করুন"। নাম/রঙ সেটিংস থেকে, তাই অ্যাডমিন
// সাইটের নাম বা থিম বদলালে এটাও বদলায়। কিছুই লেখে না।
require_once __DIR__ . '/includes/functions.php';

$name  = trim((string) get_setting('site_name', 'EduCenter')) ?: 'EduCenter';
$short = mb_strlen($name) > 14 ? mb_substr($name, 0, 14) : $name;
$pal   = get_active_site_palette();
$color = sprintf('#%02x%02x%02x', $pal['primary'][0], $pal['primary'][1], $pal['primary'][2]);
$v     = substr(md5((string) get_setting('logo_path', '')), 0, 8);

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo json_encode([
    'name'             => $name,
    'short_name'       => $short,
    'lang'             => 'bn',
    'start_url'        => './?src=pwa',
    'scope'            => './',
    'display'          => 'standalone',
    'background_color' => '#ffffff',
    'theme_color'      => $color,
    'icons'            => [
        ['src' => 'pwa-icon?s=192&v=' . $v, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'pwa-icon?s=512&v=' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'pwa-icon?s=512&m=1&v=' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
