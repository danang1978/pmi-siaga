<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

function generate_captcha_code(string $key = 'login', int $length = 5): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max   = strlen($chars) - 1;
    $code  = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= $chars[random_int(0, $max)];
    }

    if (!isset($_SESSION['_captcha']) || !is_array($_SESSION['_captcha'])) {
        $_SESSION['_captcha'] = [];
    }
    $_SESSION['_captcha'][$key] = [
        'code' => strtolower($code),
        'ts'   => time(),
    ];

    return $code;
}

function verify_captcha_code(string $input, string $key = 'login', int $ttlSeconds = 300): bool
{
    $entry = $_SESSION['_captcha'][$key] ?? null;
    unset($_SESSION['_captcha'][$key]); // Single-use: hapus segera agar tidak bisa di-replay

    if (!is_array($entry) || empty($entry['code']) || empty($entry['ts'])) {
        return false;
    }

    if ((time() - (int) $entry['ts']) > $ttlSeconds) {
        return false;
    }

    $normalized = strtolower(trim($input));
    if ($normalized === '') {
        return false;
    }

    return hash_equals((string) $entry['code'], $normalized);
}

function render_captcha_svg(string $code): string
{
    $w = 160;
    $h = 48;
    $len = strlen($code);
    $palette = ['#011E41', '#C8102E', '#0F4C81', '#991B1B'];

    $lines = '';
    for ($i = 0; $i < 4; $i++) {
        $x1 = random_int(0, 30);
        $y1 = random_int(6, $h - 6);
        $cx = random_int(45, 115);
        $cy = random_int(4, $h - 4);
        $x2 = random_int($w - 30, $w);
        $y2 = random_int(6, $h - 6);
        $clr = $i % 2 === 0 ? '#94A3B8' : '#FCA5A5';
        $lines .= '<path d="M' . $x1 . ' ' . $y1 . ' Q ' . $cx . ' ' . $cy . ' ' . $x2 . ' ' . $y2 . '" stroke="' . $clr . '" stroke-width="1.3" fill="none" opacity="0.7"/>';
    }

    $dots = '';
    for ($i = 0; $i < 22; $i++) {
        $dx = random_int(4, $w - 4);
        $dy = random_int(4, $h - 4);
        $r  = random_int(1, 2);
        $clr = $i % 3 === 0 ? '#EE2436' : '#64748B';
        $dots .= '<circle cx="' . $dx . '" cy="' . $dy . '" r="' . $r . '" fill="' . $clr . '" opacity="0.35"/>';
    }

    $charsSvg = '';
    $step = (int) floor(($w - 28) / max(1, $len));
    for ($i = 0; $i < $len; $i++) {
        $ch  = htmlspecialchars($code[$i], ENT_QUOTES, 'UTF-8');
        $x   = 18 + ($i * $step) + random_int(-2, 3);
        $y   = random_int(30, 36);
        $rot = random_int(-16, 16);
        $clr = $palette[array_rand($palette)];
        $charsSvg .= '<text x="' . $x . '" y="' . $y . '" fill="' . $clr . '" font-family="monospace, sans-serif" font-size="24" font-weight="800" transform="rotate(' . $rot . ' ' . $x . ' ' . $y . ')">' . $ch . '</text>';
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">'
        . '<rect width="100%" height="100%" rx="8" fill="#EEF3F8"/>'
        . $lines
        . $dots
        . $charsSvg
        . '</svg>';
}
