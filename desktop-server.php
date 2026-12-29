<?php

/**
 * Router of the desktop app's own web server (see nativephp/electron/electron-plugin/src/server/php.ts).
 * PHP's server sends files without cache headers, so every opened page fetched all its styles, scripts and
 * fonts again, one after the other. Here the window may keep them; the app empties that cache at each start.
 */

$public = getcwd();
$uri    = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

if ($uri !== '/' && file_exists($public . $uri)) {
    $types = [
        'css' => 'text/css; charset=UTF-8', 'js' => 'text/javascript; charset=UTF-8', 'png' => 'image/png', 'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf',
    ];
    $file = realpath($public . $uri);
    $type = $types[strtolower(pathinfo($uri, PATHINFO_EXTENSION))] ?? null;

    if ($type === null || ! $file || ! is_file($file) || ! str_starts_with($file, realpath($public) . DIRECTORY_SEPARATOR)) {
        return false;   // PHP's server deals with it
    }

    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: public, max-age=604800');
    readfile($file);

    return true;
}

require_once $public . '/index.php';
