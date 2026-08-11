<?php

declare(strict_types=1);

function app_base_path(string $path = ''): string
{
    $base = dirname(__DIR__);
    return $path ? $base . DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR) : $base;
}

function app_storage_path(string $path = ''): string
{
    $base = app_base_path('storage');
    return $path ? $base . DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR) : $base;
}

function app_env(string $key, mixed $default = null): mixed
{
    return $GLOBALS['app_env'][$key] ?? $default;
}

function app_save_env_values(array $updates): void
{
    $envPath = app_base_path('.env');
    $existingLines = is_file($envPath)
        ? (file($envPath, FILE_IGNORE_NEW_LINES) ?: [])
        : [];

    $pending = [];
    foreach ($updates as $key => $value) {
        $pending[(string) $key] = app_format_env_value($value);
    }

    $writtenKeys = [];
    $outputLines = [];

    foreach ($existingLines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($line, '=')) {
            $outputLines[] = $line;
            continue;
        }

        [$key] = explode('=', $line, 2);
        $key = trim($key);

        if (array_key_exists($key, $pending)) {
            $outputLines[] = $key . '=' . $pending[$key];
            $writtenKeys[$key] = true;
            continue;
        }

        $outputLines[] = $line;
    }

    foreach ($pending as $key => $formattedValue) {
        if (!isset($writtenKeys[$key])) {
            $outputLines[] = $key . '=' . $formattedValue;
        }
    }

    $content = implode(PHP_EOL, $outputLines);
    if ($content !== '' && !str_ends_with($content, PHP_EOL)) {
        $content .= PHP_EOL;
    }

    if (@file_put_contents($envPath, $content) === false) {
        throw new RuntimeException('Unable to save .env settings. Check file permissions.');
    }

    foreach ($updates as $key => $value) {
        $GLOBALS['app_env'][(string) $key] = (string) $value;
    }
}

function app_format_env_value(mixed $value): string
{
    $string = (string) $value;
    if ($string === '') {
        return '';
    }

    if (preg_match('/[\s#"\']/', $string) === 1) {
        return '"' . addcslashes($string, "\\\"") . '"';
    }

    return $string;
}

function app_db(): ?PDO
{
    return $GLOBALS['app_db'] ?? null;
}

function app_request_method(): string
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    return $method === 'HEAD' ? 'GET' : $method;
}

function app_normalize_url_path(string $path): string
{
    $normalized = str_replace('\\', '/', trim($path));
    $normalized = preg_replace('#/+#', '/', $normalized) ?? $normalized;

    if ($normalized === '' || $normalized === '.' || $normalized === '/') {
        return '';
    }

    return '/' . trim($normalized, '/');
}

function app_base_url(): string
{
    if (!empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $basePath = app_normalize_url_path(dirname($scriptName));

        return $scheme . '://' . $host . $basePath;
    }

    $configured = (string) app_env('APP_URL', '');
    return $configured !== '' ? rtrim($configured, '/') : 'http://localhost';
}

function app_asset(string $path): string
{
    $normalized = ltrim($path, '/');
    $fullPath = app_base_path($normalized);
    $version = is_file($fullPath) ? (string) filemtime($fullPath) : (string) time();
    $separator = str_contains($normalized, '?') ? '&' : '?';

    return app_base_url() . '/' . $normalized . $separator . 'v=' . rawurlencode($version);
}

function app_entry_url(): string
{
    return app_base_url() . '/index.php';
}

function app_url(string $path = '/'): string
{
    $rawPath = trim($path, '/');
    $query = '';

    if (str_contains($rawPath, '?')) {
        [$rawPath, $query] = explode('?', $rawPath, 2);
    }

    $normalized = '/' . trim($rawPath, '/');

    if ($normalized === '/') {
        $base = rtrim(app_base_url(), '/');
        return $query !== '' ? $base . '?' . $query : $base;
    }

    $url = app_entry_url() . '?route=' . rawurlencode($normalized);
    if ($query !== '') {
        $url .= '&' . $query;
    }

    return $url;
}

function app_route_path(): string
{
    if (isset($_GET['route'])) {
        return '/' . trim((string) $_GET['route'], '/');
    }

    $requestUri = $_SERVER['REQUEST_URI'] ?? '/';
    $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
    $basePath = trim(str_replace('\\', '/', (string) (parse_url(app_base_url(), PHP_URL_PATH) ?: '')), '/');

    if ($basePath !== '' && str_starts_with(trim($path, '/'), $basePath)) {
        $path = substr(trim($path, '/'), strlen($basePath));
        $path = '/' . ltrim((string) $path, '/');
    }

    return '/' . trim($path, '/');
}

function app_render(string $view, array $data = []): void
{
    $viewPath = app_base_path('app/views/' . $view . '.php');
    if (!is_file($viewPath)) {
        http_response_code(500);
        echo 'View not found.';
        return;
    }

    extract($data, EXTR_SKIP);
    $pageView = $viewPath;
    include app_base_path('app/views/layout.php');
}

function app_json(array $payload, int $status = 200): void
{
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
}

function app_request_json(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function app_upload_file(string $fieldName, string $subDir): array
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        throw new RuntimeException('No file uploaded.');
    }

    $file = $_FILES[$fieldName];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed.');
    }

    $original = (string) ($file['name'] ?? 'upload.bin');
    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $safeExtension = preg_replace('/[^a-z0-9]+/', '', $extension) ?: 'bin';
    $filename = date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $safeExtension;
    $relative = trim($subDir, '/') . '/' . $filename;
    $target = app_storage_path($relative);

    $dir = dirname($target);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
        throw new RuntimeException('Unable to store uploaded file.');
    }

    return [
        'original_name' => $original,
        'relative_path' => $relative,
        'full_path' => $target,
        'mime_type' => mime_content_type($target) ?: 'application/octet-stream',
        'size' => filesize($target) ?: 0,
        'url' => app_entry_url() . '?asset=' . rawurlencode($relative),
    ];
}

function app_stream_asset(string $relativePath): void
{
    $relativePath = trim($relativePath, '/');
    $fullPath = app_storage_path($relativePath);
    $storageRoot = realpath(app_storage_path()) ?: app_storage_path();
    $resolvedPath = realpath($fullPath);

    if (!$resolvedPath || !str_starts_with($resolvedPath, $storageRoot) || !is_file($resolvedPath)) {
        http_response_code(404);
        echo 'Asset not found.';
        return;
    }

    $mime = mime_content_type($resolvedPath) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($resolvedPath));
    readfile($resolvedPath);
}

function app_delivery_settings(): array
{
    $mode = strtolower((string) app_env('DELIVERY_CHANNEL', 'email'));
    if (!in_array($mode, ['email', 'whatsapp', 'both'], true)) {
        $mode = 'email';
    }

    return [
        'delivery_mode' => $mode,
        'smtp' => [
            'host' => (string) app_env('SMTP_HOST', ''),
            'port' => (string) app_env('SMTP_PORT', '587'),
            'username' => (string) app_env('SMTP_USERNAME', ''),
            'password' => (string) app_env('SMTP_PASSWORD', ''),
            'encryption' => (string) app_env('SMTP_ENCRYPTION', 'tls'),
            'from_email' => (string) app_env('SMTP_FROM_EMAIL', ''),
            'from_name' => (string) app_env('SMTP_FROM_NAME', 'PMDIUC STGEN'),
        ],
        'whatsapp' => [
            'device_id' => (string) app_env('WHATSAPP_DEVICE_ID', ''),
            'token' => (string) app_env('WHATSAPP_TOKEN', ''),
            'endpoint' => (string) app_env('WHATSAPP_ENDPOINT', 'https://upnow.live/gerilabot/api.php'),
        ],
    ];
}

function app_whatsapp_request_payload(
    string $deviceId,
    string $token,
    string $phone,
    string $message,
    string $outputUrl = '',
    string $filename = ''
): array {
    return [
        'device_id' => $deviceId,
        'api_token' => $token,
        'action' => 'send_message',
        'phone' => $phone,
        'message' => $message,
        'output_url' => $outputUrl,
        'filename' => $filename,
    ];
}

function app_document_date(?int $timestamp = null): string
{
    return date('d-m-Y', $timestamp ?? time());
}

function app_template_layer_uses_sent_date(iterable $layers): bool
{
    foreach ($layers as $layer) {
        if (($layer['layer_type'] ?? 'text') === 'text' && ($layer['source_mode'] ?? 'static') === 'sent_date') {
            return true;
        }
    }

    return false;
}

function app_template_uses_sent_date(array $template): bool
{
    if (app_template_layer_uses_sent_date($template['layers'] ?? [])) {
        return true;
    }

    foreach (($template['pages'] ?? []) as $page) {
        if (app_template_layer_uses_sent_date($page['layers'] ?? [])) {
            return true;
        }
    }

    return false;
}

function app_template_placeholder_keys(array $template): array
{
    $keys = [];

    $collect = static function (iterable $layers) use (&$keys): void {
        foreach ($layers as $layer) {
            $key = trim((string) ($layer['placeholder_key'] ?? ''));
            if ($key !== '') {
                $keys[$key] = true;
            }
        }
    };

    $collect($template['layers'] ?? []);
    foreach (($template['pages'] ?? []) as $page) {
        $collect($page['layers'] ?? []);
    }

    return array_keys($keys);
}

function app_replace_tokens(string $content, array $row = [], array $mappings = [], array $extra = []): string
{
    return (string) preg_replace_callback('/\{\{\s*([A-Za-z0-9_.-]+)\s*\}\}/', static function (array $matches) use ($row, $mappings, $extra): string {
        $key = (string) ($matches[1] ?? '');
        if ($key !== '' && array_key_exists($key, $extra)) {
            return (string) $extra[$key];
        }
        if ($key !== '' && array_key_exists($key, $row)) {
            return (string) $row[$key];
        }
        if ($key !== '' && isset($mappings[$key]) && array_key_exists((string) $mappings[$key], $row)) {
            return (string) $row[(string) $mappings[$key]];
        }
        return '';
    }, $content);
}

function app_post_json(string $url, array $payload, array $headers = []): array
{
    $headerLines = array_merge([
        'Content-Type: application/json',
        'Accept: application/json',
    ], $headers);

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headerLines),
            'content' => json_encode($payload, JSON_UNESCAPED_SLASHES),
            'ignore_errors' => true,
            'timeout' => 20,
        ],
    ]);

    $result = @file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $statusLine = $responseHeaders[0] ?? '';
    preg_match('/\s(\d{3})\s/', $statusLine, $matches);
    $status = isset($matches[1]) ? (int) $matches[1] : 0;

    return [
        'status' => $status,
        'body' => $result === false ? '' : $result,
        'headers' => $responseHeaders,
    ];
}

function app_embed_file_data_uri(?string $relativePath): ?string
{
    if (!$relativePath) {
        return null;
    }

    $fullPath = app_storage_path($relativePath);
    if (!is_file($fullPath)) {
        return null;
    }

    $mime = mime_content_type($fullPath) ?: 'application/octet-stream';
    $content = file_get_contents($fullPath);

    if ($content === false) {
        return null;
    }

    return 'data:' . $mime . ';base64,' . base64_encode($content);
}

function app_csv_rows(string $relativePath): array
{
    $fullPath = app_storage_path($relativePath);
    if (!is_file($fullPath)) {
        return [];
    }

    $handle = fopen($fullPath, 'rb');
    if (!$handle) {
        return [];
    }

    $headers = fgetcsv($handle) ?: [];
    $rows = [];

    while (($data = fgetcsv($handle)) !== false) {
        $rows[] = array_combine($headers, array_pad($data, count($headers), '')) ?: [];
    }

    fclose($handle);

    return $rows;
}

function app_xml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}
