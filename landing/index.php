<?php
if (!defined('ERP_LANDING_ENTRY')) {
    http_response_code(404);
    exit;
}

$rawPath = rawurldecode((string) (explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]));
$segments = [];
foreach (explode('/', str_replace('\\', '/', $rawPath)) as $seg) {
    if ($seg === '' || $seg === '.') {
        continue;
    }
    if ($seg === '..') {
        array_pop($segments);
        continue;
    }
    $segments[] = $seg;
}
$routePath = '/' . implode('/', $segments);
if ($routePath === '/index.php') {
    $routePath = '/';
}

$routeMap = [
    '/'         => __DIR__ . '/home.php',
    '/features' => __DIR__ . '/features.php',
    '/plans'    => __DIR__ . '/plans_page.php',
    '/why-us'   => __DIR__ . '/why_us.php',
    '/download' => __DIR__ . '/download.php',
    '/contact'  => __DIR__ . '/contact.php',
];

if (isset($routeMap[$routePath])) {
    require $routeMap[$routePath];
    return;
}

http_response_code(404);
require_once __DIR__ . '/layout.php';
landing_header('Page not found', 'The requested page could not be found on School ERP.', '/404');
?>
<main id="main" class="wrap section">
  <div class="surface-card">
    <span class="page-kicker">404</span>
    <h1>Page not found</h1>
    <p class="lead">The page you requested does not exist or may have moved.</p>
    <div class="actions">
      <a class="btn" href="/">Back to home</a>
      <a class="btn secondary" href="/demo/">Explore the public demo</a>
    </div>
  </div>
</main>
<?php landing_footer(); ?>
