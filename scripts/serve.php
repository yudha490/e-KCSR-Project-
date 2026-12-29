<?php
/**
 * Dev server launcher for `composer serve`.
 *
 * Laravel's `artisan serve` is fine, but it gives no way to hand the child
 * server extra `-d` flags, and its router script resolves the public path
 * from getcwd() — which Composer sets to the project root. This script does
 * both: it chdir's into public/ and starts the built-in server with the
 * project's opcache settings.
 *
 * Why opcache matters here: without it every request re-parses the whole
 * framework from disk. The full sign-in chain measured on this machine:
 *   1.39s  ->  0.29s
 *
 * The production equivalent lives in public/.user.ini, which PHP-FPM and
 * Apache read without any of this.
 */

$root = dirname(__DIR__);
$public = $root . DIRECTORY_SEPARATOR . 'public';

$flags = [
    'zend_extension=opcache',
    'opcache.enable=1',
    'opcache.memory_consumption=192',
    'opcache.interned_strings_buffer=16',
    'opcache.max_accelerated_files=20000',
    // dev: pick up edits without restarting. Set 0 in production.
    'opcache.validate_timestamps=1',
    'opcache.revalidate_freq=2',
];

$args = '';
foreach ($flags as $flag) {
    $args .= ' -d ' . escapeshellarg($flag);
}

$router = $root . '/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
/* The framework's router ends with `return false` for any real file, handing
   it to PHP's built-in server — which sends Content-Type and Content-Length
   only, no Cache-Control, and does so before Laravel runs, so no middleware
   can add one. The rail's 4KB mark was therefore re-downloaded from the
   network on EVERY navigation (measured transferSize 4051, not 0) and the
   browser painted its alt text while it loaded. dev-router.php is that same
   emulation plus a day of cache on images and fonts; the deployment gets the
   identical rule from public/.htaccess. Swap back to the framework router if
   this file is ever removed. */
if (is_file($root . '/dev-router.php')) {
    $router = $root . '/dev-router.php';
}

// The router script reads getcwd() for the docroot, so the working
// directory has to be public/, not the project root.
chdir($public);

$cmd = escapeshellarg(PHP_BINARY) . $args
     . ' -S 127.0.0.1:8000'
     . ' -t ' . escapeshellarg($public)
     . ' ' . escapeshellarg($router);

passthru($cmd, $code);
exit($code);
