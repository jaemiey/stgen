<?php

declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$documentRoot = __DIR__;
$target = realpath($documentRoot . $uri);

if ($target && str_starts_with($target, $documentRoot) && is_file($target)) {
    return false;
}

require __DIR__ . '/index.php';
