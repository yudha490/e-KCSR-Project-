<?php

/**
 * Router for `php artisan serve --router=dev-router.php`.
 *
 * Laravel's own `server.php` ends with `return false` for any file that exists
 * under `public/`, which hands the request to the PHP development server
 * itself. That server sends the file with Content-Type and Content-Length and
 * nothing else — no `Cache-Control` — and the hand-off happens before any
 * middleware runs, so the app cannot add the header either.
 *
 * The visible cost was the rail's mark: `kurita-mark.png` was answered 200
 * with no cache instruction, so every navigation re-downloaded all 4KB
 * (measured `transferSize` 4051, not 0) and the browser painted the `<img>`'s
 * alt text in the rail for the ~23ms that took. That is the "icon turns into
 * the word Kurita" blink.
 *
 * This script is the same emulation Laravel ships, with one addition: image
 * and font files get a day of cache before being handed off. A real web server
 * uses `public/.htaccess`, which carries the same rule — this exists only so
 * the dev site behaves like the deployed one.
 */
$publicPath = getcwd();

$uri = urldecode(
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? ''
);

// Same rule as Laravel's: an existing file is served as-is, not routed.
if ($uri !== '/' && file_exists($publicPath.$uri)) {
    // ...but not before saying how long it may be kept. These files are not
    // fingerprinted, so a day — long enough to stop the per-click re-fetch,
    // short enough that a replaced logo cannot linger.
    $extension = strtolower(pathinfo($uri, PATHINFO_EXTENSION));
    if (in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'avif', 'ico', 'woff', 'woff2'], true)) {
        header('Cache-Control: public, max-age=86400');
        // Let the caller keep the Content-Type the static handler sets.
        $mime = [
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp',
            'avif' => 'image/avif', 'ico' => 'image/x-icon',
            'woff' => 'font/woff', 'woff2' => 'font/woff2',
        ][$extension] ?? null;
        if ($mime) {
            header('Content-Type: '.$mime);
        }
        header('Content-Length: '.filesize($publicPath.$uri));
        readfile($publicPath.$uri);

        return true;
    }

    return false;
}

$formattedDateTime = date('D M j H:i:s Y');

$requestMethod = $_SERVER['REQUEST_METHOD'];
$remoteAddress = $_SERVER['REMOTE_ADDR'].':'.$_SERVER['REMOTE_PORT'];

file_put_contents('php://stdout', "[$formattedDateTime] $remoteAddress [$requestMethod] URI: $uri\n");

require_once $publicPath.'/index.php';
