<?php
if (PHP_SAPI !== 'cli' && str_ends_with(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/landing/i18n.php')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/runtime.php';

function landing_language(): string
{
    static $language = null;
    if ($language !== null) {
        return $language;
    }
    $language = in_array($_GET['lang'] ?? '', ['en', 'bn'], true)
        ? $_GET['lang']
        : (in_array($_COOKIE['erp_public_lang'] ?? '', ['en', 'bn'], true) ? $_COOKIE['erp_public_lang'] : 'en');
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'bn'], true)) {
        setcookie('erp_public_lang', $language, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => erp_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    return $language;
}

function landing_dictionary(): array
{
    static $dictionary = null;
    return $dictionary ??= json_decode(file_get_contents(__DIR__ . '/bn.json'), true, 512, JSON_THROW_ON_ERROR);
}

function landing_t(string $text): string
{
    if (landing_language() !== 'bn') {
        return $text;
    }
    $dictionary = landing_dictionary();
    if (isset($dictionary[$text])) {
        return $dictionary[$text];
    }
    if (preg_match('/^([\s✓]*)(.*?)([\s→↗\x{001a}]*)$/u', $text, $parts) && isset($dictionary[$parts[2]])) {
        return $parts[1] . $dictionary[$parts[2]] . $parts[3];
    }
    return $text;
}

function landing_language_url(string $language): string
{
    $params = $_GET;
    unset($params['_landing_route'], $params['_route']);
    $params['lang'] = $language;
    $rawPath = rawurldecode((string) (explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]));
    $segments = [];
    foreach (explode('/', (string) preg_replace('#/+#', '/', $rawPath)) as $seg) {
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..') {
            array_pop($segments);
            continue;
        }
        $segments[] = $seg;
    }
    $path = '/' . implode('/', $segments);
    if ($path === '/index.php') {
        $path = '/';
    } elseif ($path === '/demo') {
        $path = '/demo/';
    }
    return $path . '?' . http_build_query($params);
}

function landing_translate_html(string $html): string
{
    if (landing_language() !== 'bn') {
        return $html;
    }
    $pieces = preg_split('~(<script\b[^>]*>.*?</script>|<style\b[^>]*>.*?</style>|<textarea\b[^>]*>.*?</textarea>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($pieces as $index => &$piece) {
        if ($index % 2) {
            continue;
        }
        $piece = preg_replace_callback('~>([^<>]+)<~u', function ($match) {
            $text = trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $translated = landing_t($text);
            if ($translated === $text) {
                return $match[0];
            }
            preg_match('/^\s*/u', $match[1], $before);
            preg_match('/\s*$/u', $match[1], $after);
            return '>' . $before[0] . erp_e($translated) . $after[0] . '<';
        }, $piece);
    }
    unset($piece);
    return implode('', $pieces);
}
