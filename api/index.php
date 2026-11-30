<?php
declare(strict_types=1);

/**
 * Vercel serverless PHP entrypoint.
 * Dispatches /api/*.php, /actions/*.php, and all front-controller page routes
 * to the corresponding scripts inside /public.
 */

$rootDir = dirname(__DIR__);
$publicDir = $rootDir . "/public";

require_once $rootDir . "/config/env.php";
require_once $rootDir . "/src/Core/Database.php";
require_once $rootDir . "/src/Core/DatabaseSessionHandler.php";
\App\Core\DatabaseSessionHandler::registerIfNeeded();

$requestPath = (string) parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH);
$requestPath = "/" . ltrim($requestPath, "/");

if (preg_match('#^/(\.env|config/|src/|views/|database/|migrations/)#i', $requestPath) === 1) {
    http_response_code(403);
    exit("Forbidden");
}

if (preg_match('#^/api/([a-zA-Z0-9_-]+\.php)$#', $requestPath, $matches) === 1) {
    $target = $publicDir . "/api/" . $matches[1];
    if (is_file($target)) {
        $_SERVER["SCRIPT_NAME"] = "/api/" . $matches[1];
        chdir($publicDir . "/api");
        require $target;
        exit;
    }
}

if (preg_match('#^/actions/([a-zA-Z0-9_-]+\.php)$#', $requestPath, $matches) === 1) {
    $target = $publicDir . "/actions/" . $matches[1];
    if (is_file($target)) {
        $_SERVER["SCRIPT_NAME"] = "/actions/" . $matches[1];
        chdir($publicDir . "/actions");
        require $target;
        exit;
    }
}

$_SERVER["SCRIPT_NAME"] = "/index.php";
chdir($publicDir);
require $publicDir . "/index.php";
