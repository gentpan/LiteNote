<?php
declare(strict_types=1);

/**
 * 可选 Web 根目录入口：把站点 root 指到 public/ 时，
 * runtime、.env、SQLite 都在上一级，静态服务器即使误开 file_server 也拿不到库文件。
 */
define('APP_START', microtime(true));
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/index.php';
