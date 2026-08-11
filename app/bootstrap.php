<?php

declare(strict_types=1);

require_once __DIR__ . '/Support.php';
require_once __DIR__ . '/Repository.php';
require_once __DIR__ . '/SvgDocumentService.php';
require_once __DIR__ . '/PdfDocumentService.php';
require_once __DIR__ . '/SmtpMailer.php';

$envPath = app_base_path('.env');
$env = [];

if (is_file($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $trimmed, 2);
        $env[trim($key)] = trim($value, " \t\n\r\0\x0B\"'");
    }
}

$GLOBALS['app_env'] = $env;
$GLOBALS['app_db'] = null;

$storageDirs = [
    '',
    'csv',
    'generated',
    'logs',
    'uploads',
    'uploads/backgrounds',
    'uploads/assets',
    'attachments',
];

foreach ($storageDirs as $dir) {
    $target = app_storage_path($dir);
    if (!is_dir($target)) {
        mkdir($target, 0775, true);
    }
}

$dbHost = (string) app_env('DB_HOST', '');
$dbName = (string) app_env('DB_NAME', '');
$dbUser = (string) app_env('DB_USER', '');

if ($dbHost !== '' && $dbName !== '' && $dbUser !== '') {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        app_env('DB_HOST', 'localhost'),
        app_env('DB_PORT', '3306'),
        app_env('DB_NAME', '')
    );

    try {
        $GLOBALS['app_db'] = new PDO(
            $dsn,
            (string) app_env('DB_USER', ''),
            (string) app_env('DB_PASS', ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    } catch (Throwable $exception) {
        $GLOBALS['app_boot_error'] = $exception->getMessage();
    }
}

$GLOBALS['app_repository'] = new AppRepository(app_db());
$GLOBALS['app_svg'] = new SvgDocumentService();
$GLOBALS['app_pdf'] = new PdfDocumentService();
$GLOBALS['app_mailer'] = new SmtpMailer([
    'host' => (string) app_env('SMTP_HOST', ''),
    'port' => (int) app_env('SMTP_PORT', 587),
    'username' => (string) app_env('SMTP_USERNAME', ''),
    'password' => (string) app_env('SMTP_PASSWORD', ''),
    'encryption' => (string) app_env('SMTP_ENCRYPTION', 'tls'),
    'from_email' => (string) app_env('SMTP_FROM_EMAIL', ''),
    'from_name' => (string) app_env('SMTP_FROM_NAME', 'PMDIUC STGEN'),
]);
