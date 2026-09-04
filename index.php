<?php
declare(strict_types=1);

/**
 * LiteNote root entry.
 */
define('APP_START', microtime(true));
define('BASE_PATH', __DIR__);

// 静态资源分支跑在 bootstrap 注册自动加载之前，依赖类必须手动引入，
// 否则每个 css/js 请求都会因 PublishedAsset 未定义而致命错误。
require_once BASE_PATH . '/core/app/Core/Config.php';
require_once BASE_PATH . '/core/app/Services/PublishedAsset.php';
require_once BASE_PATH . '/core/app/Core/StaticAssetServer.php';
\App\Core\Config::load('config');

$__rawRequestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$__adminRequest = $__rawRequestPath === '/admin' || str_starts_with($__rawRequestPath, '/admin/');

// StaticAssetServer owns the one and only URL-decoding pass. Routing keeps the
// raw path, matching Request::path and preventing cross-layer double decoding.
if ($__rawRequestPath !== '/' && \App\Core\StaticAssetServer::serve(BASE_PATH, $__rawRequestPath)) {
    exit;
}
if (\App\Core\StaticAssetServer::mustBlockRequest(BASE_PATH, $__rawRequestPath)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

if ($__adminRequest) {
    define('IS_ADMIN', true);
    require BASE_PATH . '/core/app/bootstrap.php';

    $request = new \App\Core\Request();
    $router = new \App\Core\Router();
    require BASE_PATH . '/core/routes/admin.php';
    $router->dispatch($request);
    exit;
}

require BASE_PATH . '/core/app/bootstrap.php';

$request = new \App\Core\Request();
$router = new \App\Core\Router();

$routeFile = BASE_PATH . '/core/routes/web.php';
if (is_file($routeFile)) {
    require $routeFile;
}

$router->dispatch($request);
