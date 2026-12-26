<?php

/**
 * Router for the PHP built-in web server.
 *
 * Usage (from the application root):
 *   php -S 127.0.0.1:8000 -t public router.php
 *
 * Serves existing static files directly and hands everything else to
 * Laravel's front controller - the same behaviour as `artisan serve`.
 */

$publicPath = getcwd() . DIRECTORY_SEPARATOR . 'public';

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');

if ($uri !== '/' && file_exists($publicPath . $uri) && !is_dir($publicPath . $uri)) {
    return false; // let the built-in server serve the static file
}

$_SERVER['SCRIPT_NAME'] = '/index.php';

require $publicPath . DIRECTORY_SEPARATOR . 'index.php';
