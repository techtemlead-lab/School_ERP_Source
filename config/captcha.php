<?php
/**
 * config/captcha.php
 * -----------------------------------------------------------
 * Verification Code (Captcha) হেল্পার।
 * - প্রোডাকশনে (এবং যেখানে GD আছে) র‍্যাস্টার PNG ইমেজ রেন্ডার করে, যাতে HTML থেকে
 *   সহজে <text> পার্স করে বট ক্যাপচা পড়তে না পারে।
 * - APP_ENV=local (অথবা GD না থাকলে) SVG fallback রেন্ডার হয়।
 * - প্রতিটা ক্যাপচা এক-বার ব্যবহারযোগ্য ও সর্বোচ্চ ৫ মিনিট মেয়াদী।
 */

function captcha_new(string $session_key, int $digits = 6): string
{
    $min = (int) str_pad('1', $digits, '0');
    $max = (int) str_pad('', $digits, '9');
    $code = (string) random_int($min, $max);
    $_SESSION[$session_key] = [
        'code' => $code,
        'exp'  => time() + 300,
    ];
    return $code;
}

function captcha_verify(string $session_key, ?string $input): bool
{
    $stored = $_SESSION[$session_key] ?? null;
    unset($_SESSION[$session_key]); // এক-বার ব্যবহারযোগ্য — যাচাই করার সাথে সাথেই মুছে ফেলা হয়
    $input = trim((string) $input);
    if ($input === '') {
        return false;
    }
    if (is_array($stored)) {
        $expected = (string) ($stored['code'] ?? '');
        $exp = (int) ($stored['exp'] ?? 0);
        if ($exp > 0 && time() > $exp) {
            return false;
        }
    } else {
        $expected = (string) ($stored ?? '');
    }
    return $expected !== '' && hash_equals($expected, $input);
}

function captcha_png_markup(string $code): ?string
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
        return null;
    }
    $len = strlen($code);
    $width = 220;
    $height = 60;
    $img = @imagecreatetruecolor($width, $height);
    if (!$img) {
        return null;
    }
    $bg = imagecolorallocate($img, 253, 253, 253);
    $border = imagecolorallocate($img, 229, 231, 235);
    imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, $bg);
    imagerectangle($img, 0, 0, $width - 1, $height - 1, $border);

    $palette = [
        [37, 99, 235], [234, 88, 12], [124, 58, 237],
        [8, 145, 178], [219, 39, 119], [22, 163, 74],
    ];
    $noiseColor = imagecolorallocate($img, 199, 204, 214);
    for ($i = 0; $i < 80; $i++) {
        imagesetpixel($img, random_int(2, $width - 3), random_int(2, $height - 3), $noiseColor);
    }
    for ($i = 0; $i < 4; $i++) {
        $lc = imagecolorallocate($img, random_int(140, 210), random_int(140, 210), random_int(140, 210));
        imageline($img, 0, random_int(5, $height - 5), $width, random_int(5, $height - 5), $lc);
    }

    $step = (int) floor(($width - 32) / max(1, $len));
    $chars = str_split($code);
    foreach ($chars as $i => $ch) {
        [$r, $g, $b] = $palette[array_rand($palette)];
        $c = imagecolorallocate($img, $r, $g, $b);
        $x = 18 + $i * $step + random_int(-2, 3);
        $y = random_int(10, 20);
        // 5x5 বড় স্কেল বিটম্যাপে কাস্টম গ্লিফ এঁকে সামান্য জ্যামিতিক ডিস্টর্শন (FreeType ফন্ট ছাড়াই স্পষ্ট)
        $charImg = imagecreatetruecolor(12, 18);
        $cBg = imagecolorallocate($charImg, 253, 253, 253);
        imagefill($charImg, 0, 0, $cBg);
        imagecolortransparent($charImg, $cBg);
        $cFg = imagecolorallocate($charImg, $r, $g, $b);
        imagestring($charImg, 5, 1, 1, $ch, $cFg);
        $dstW = random_int(22, 26);
        $dstH = random_int(30, 36);
        imagecopyresized($img, $charImg, $x, $y, 0, 0, $dstW, $dstH, 11, 17);
        imagedestroy($charImg);
    }

    ob_start();
    imagepng($img);
    $png = ob_get_clean();
    imagedestroy($img);
    if (!$png) {
        return null;
    }
    return '<img src="data:image/png;base64,' . base64_encode($png) . '" width="' . $width . '" height="' . $height . '" alt="verification code" style="display:block;max-width:260px;height:auto;margin:0 auto;border-radius:10px;">';
}

function captcha_svg_markup(string $code): string
{
    $isLocal = function_exists('erp_env') && erp_env('APP_ENV') === 'local';
    if (!$isLocal) {
        $pngMarkup = captcha_png_markup($code);
        if ($pngMarkup !== null) {
            return $pngMarkup;
        }
    }

    $len    = strlen($code);
    $width  = 40 + $len * 30;
    $height = 60;
    $colors = ['#2563eb', '#ea580c', '#7c3aed', '#0891b2', '#db2777', '#16a34a'];

    $svg  = '<svg width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="verification code">';
    $svg .= '<rect x="0.5" y="0.5" width="' . ($width - 1) . '" height="' . ($height - 1) . '" rx="10" fill="#fdfdfd" stroke="#e5e7eb"/>';

    for ($i = 0; $i < 36; $i++) {
        $cx = random_int(4, $width - 4);
        $cy = random_int(4, $height - 4);
        $r  = random_int(1, 2) / 2;
        $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="#c7ccd6" opacity="0.9"/>';
    }

    $chars = str_split($code);
    $step  = ($width - 44) / max(1, $len - 1);
    $baseX = [];
    $baseY = [];
    $x = 22;
    foreach ($chars as $ch) {
        $baseX[] = $x;
        $baseY[] = random_int($height - 34, $height - 22);
        $x += $step * 0.86;
    }

    for ($i = 0; $i < count($baseX) - 1; $i++) {
        $mx = ($baseX[$i] + $baseX[$i + 1]) / 2;
        $my = min($baseY[$i], $baseY[$i + 1]) - random_int(6, 14);
        $svg .= '<path d="M' . $baseX[$i] . ',' . $baseY[$i] . ' Q ' . $mx . ',' . $my . ' ' . $baseX[$i + 1] . ',' . $baseY[$i + 1] . '" fill="none" stroke="#94a3b8" stroke-width="1.1" opacity="0.8"/>';
    }

    $wave_colors = ['#c084fc', '#f0abfc', '#93c5fd', '#fca5a5', '#67e8f9'];
    for ($i = 0; $i < 3; $i++) {
        $wy1 = random_int(10, $height - 10);
        $wy2 = random_int(10, $height - 10);
        $wcolor = $wave_colors[array_rand($wave_colors)];
        $svg .= '<path d="M0,' . $wy1 . ' Q ' . ($width * 0.5) . ',' . random_int(10, $height - 10) . ' ' . $width . ',' . $wy2 . '" fill="none" stroke="' . $wcolor . '" stroke-width="1.4" opacity="0.75"/>';
    }

    $hx = random_int(6, (int) ($width * 0.3));
    $hy = random_int(6, (int) ($height * 0.4));
    for ($i = 0; $i < 5; $i++) {
        $lx1 = $hx + $i * 5; $ly1 = $hy;
        $lx2 = $lx1 - 6;     $ly2 = $hy + 12;
        $svg .= '<line x1="' . $lx1 . '" y1="' . $ly1 . '" x2="' . $lx2 . '" y2="' . $ly2 . '" stroke="#d1d5db" stroke-width="1"/>';
    }

    foreach ($chars as $i => $ch) {
        $rot   = random_int(-28, 28);
        $skew  = random_int(-12, 12);
        $color = $colors[array_rand($colors)];
        $fs    = random_int(24, 32);
        $svg  .= '<text x="0" y="0" font-family="Arial, sans-serif" font-weight="800" font-size="' . $fs . '" fill="' . $color . '" transform="translate(' . $baseX[$i] . ',' . $baseY[$i] . ') rotate(' . $rot . ') skewX(' . $skew . ')">' . htmlspecialchars($ch, ENT_QUOTES, 'UTF-8') . '</text>';
    }
    $svg .= '</svg>';
    return $svg;
}
