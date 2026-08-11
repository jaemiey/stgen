<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

@ini_set('display_errors', '0');
@ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ob_start();

$repository = $GLOBALS['app_repository'];
$svgService = $GLOBALS['app_svg'];
$pdfService = $GLOBALS['app_pdf'];
$mailer = $GLOBALS['app_mailer'];

if (isset($_GET['asset'])) {
    app_stream_asset((string) $_GET['asset']);
    exit;
}

$route = app_route_path();
$method = app_request_method();

$normalizeLayer = static function (array $layer): array {
    return [
        'id' => isset($layer['id']) ? (string) $layer['id'] : null,
        'page_id' => !empty($layer['page_id']) ? (int) $layer['page_id'] : null,
        'layer_type' => $layer['layer_type'] ?? 'text',
        'source_mode' => $layer['source_mode'] ?? 'static',
        'label' => trim((string) ($layer['label'] ?? 'Layer')),
        'placeholder_key' => trim((string) ($layer['placeholder_key'] ?? '')),
        'pos_x' => (float) ($layer['pos_x'] ?? 0),
        'pos_y' => (float) ($layer['pos_y'] ?? 0),
        'box_width' => isset($layer['box_width']) && $layer['box_width'] !== '' ? (float) $layer['box_width'] : null,
        'box_height' => isset($layer['box_height']) && $layer['box_height'] !== '' ? (float) $layer['box_height'] : null,
        'rotation_deg' => (float) ($layer['rotation_deg'] ?? 0),
        'z_index' => (int) ($layer['z_index'] ?? 1),
        'opacity' => (float) ($layer['opacity'] ?? 1),
        'is_visible' => !empty($layer['is_visible']) ? 1 : 0,
        'text_content' => $layer['text_content'] ?? '',
        'image_path' => $layer['image_path'] ?? null,
        'style' => is_array($layer['style'] ?? null) ? $layer['style'] : [],
    ];
};

$filterLayer = static fn (array $layer): bool => trim((string) ($layer['label'] ?? '')) !== '';

$resolveOutputFullName = static function (array $row, int $rowIndex): string {
    if (!$row) {
        return '';
    }

    $valueLooksLikeDate = static function (string $value): bool {
        $v = trim($value);
        if ($v === '') {
            return true;
        }
        $normalized = preg_replace('/[\.\,]/', '/', $v);
        if (preg_match('/\b(AM|PM)\b/i', $v)) {
            return true;
        }
        if (preg_match('#(\d{1,2})\s*[\-/]\s*(\d{1,2})\s*[\-/]\s*(\d{2,4})#', $normalized)) {
            return true;
        }
        if (preg_match('#(\d{4})\s*[\-/]\s*(\d{1,2})\s*[\-/]\s*(\d{1,2})#', $normalized)) {
            return true;
        }
        if (preg_match('/^\s*\d{1,2}\s*:\s*\d{2}(\s*:\s*\d{2})?\s*$/', $v)) {
            return true;
        }
        $digitOnly = preg_replace('/[^0-9]/', '', $v);
        if (strlen($digitOnly) >= 8 && preg_match('/(19|20)\d{2}/', $digitOnly)) {
            return true;
        }
        $formats = ['d/m/Y', 'd-m-Y', 'd/m/Y H:i:s', 'd/m/Y h:i A', 'd M Y', 'Y-m-d', 'Y-m-d H:i:s', 'j/n/Y', 'd/n/Y'];
        foreach ($formats as $fmt) {
            $dt = DateTime::createFromFormat('!' . $fmt, $v);
            if ($dt !== false) {
                $errors = DateTime::getLastErrors();
                if (empty($errors['warning_count']) && empty($errors['error_count'])) {
                    return true;
                }
            }
        }
        return false;
    };

    $isPureNumericOrId = static function (string $value): bool {
        $v = trim($value);
        if ($v === '') {
            return true;
        }
        $stripped = preg_replace('/[\s\-]/', '', $v);
        if (preg_match('/^\d{6,}$/', $stripped)) {
            return true;
        }
        if (preg_match('/^[0-9+\-\s()]{7,}$/', $v)) {
            return true;
        }
        if (preg_match('/^[A-Za-z0-9\-]{8,20}$/', $stripped) && preg_match('/\d/', $stripped) && preg_match('/[A-Za-z]/', $stripped) === 0) {
            return true;
        }
        return false;
    };

    $keyIsDateColumn = static function (string $key): bool {
        $k = strtolower(trim($key));
        if ($k === '') {
            return false;
        }
        return (strpos($k, 'tarikh') !== false)
            || (strpos($k, 'date') !== false)
            || (strpos($k, 'masa') !== false)
            || (strpos($k, 'time') !== false)
            || (strpos($k, 'timestamp') !== false)
            || (strpos($k, 'created') !== false)
            || (strpos($k, 'updated') !== false)
            || (strpos($k, 'upload') !== false);
    };

    $keyIsNameLike = static function (string $key): bool {
        $k = strtolower(trim($key));
        if ($k === '') {
            return false;
        }
        if (strpos($k, 'nama') !== false && strpos($k, 'tarikh') === false && strpos($k, 'date') === false) {
            return true;
        }
        if (strpos($k, 'name') !== false && strpos($k, 'date') === false) {
            return true;
        }
        return false;
    };

    $preferredKeys = ['nama_penuh', 'nama penuh', 'full_name', 'fullname', 'name', 'nama', 'pelajar_name', 'student_name', 'nama_pelajar', 'nama_pelatih', 'pelatih_name'];
    $rowKeys = [];
    foreach (array_keys($row) as $k) {
        $rowKeys[strtolower(trim((string) $k))] = $k;
    }
    foreach ($preferredKeys as $preferred) {
        if (isset($rowKeys[$preferred])) {
            $val = trim((string) ($row[$rowKeys[$preferred]] ?? ''));
            if ($val !== '' && !$valueLooksLikeDate($val) && !$isPureNumericOrId($val)) {
                return $val;
            }
        }
    }

    foreach ($row as $k => $value) {
        $key = (string) $k;
        $val = trim((string) $value);
        if ($val === '' || $keyIsDateColumn($key)) {
            continue;
        }
        if ($keyIsNameLike($key)) {
            if (!$valueLooksLikeDate($val) && !$isPureNumericOrId($val)) {
                return $val;
            }
        }
    }

    $fallback = '';
    foreach ($row as $k => $value) {
        $key = (string) $k;
        $val = trim((string) $value);
        if ($val === '') {
            continue;
        }
        if ($keyIsDateColumn($key)) {
            continue;
        }
        if ($valueLooksLikeDate($val)) {
            continue;
        }
        if ($isPureNumericOrId($val)) {
            if ($fallback === '') {
                $fallback = $val;
            }
            continue;
        }
        return $val;
    }

    if ($fallback !== '') {
        return $fallback;
    }

    foreach ($row as $value) {
        $val = trim((string) $value);
        if ($val !== '') {
            return $val;
        }
    }
    return '';
};

$resolveProgramCode = static function (array $row): string {
    if (!$row) {
        return '';
    }

    $keyIsProgramColumn = static function (string $key): bool {
        $k = strtolower(trim($key));
        if ($k === '') {
            return false;
        }
        $needles = ['program', 'mod', 'jenis pengajian', 'pengajian', 'kursus', 'mode', 'mod pengajian', 'study mode', 'jenis program'];
        foreach ($needles as $needle) {
            if (strpos($k, $needle) !== false) {
                return true;
            }
        }
        if ($k === 'kod' || $k === 'code') {
            return true;
        }
        return false;
    };

    $classifyProgramValue = static function (string $value): string {
        $v = strtolower(trim($value));
        if ($v === '') {
            return '';
        }
        if (preg_match('/\b(sepenuh)\s*masa\b/', $v) || preg_match('/\bpenuh\s*masa\b/', $v) || strpos($v, 'fulltime') !== false || preg_match('/\bfull\s*time\b/', $v) || $v === 'ft') {
            return 'FT';
        }
        if (preg_match('/\b(separuh)\s*masa\b/', $v) || strpos($v, 'pjj') !== false || preg_match('/\bpart\s*time\b/', $v) || strpos($v, 'parttime') !== false || strpos($v, 'jarak jauh') !== false || preg_match('/\bjarak\s*jauh\b/', $v)) {
            return 'PJJ';
        }
        return '';
    };

    $preferredKeys = ['mod_pengajian', 'mod pengajian', 'jenis_pengajian', 'jenis pengajian', 'program', 'kod_program', 'kod program', 'jenis program', 'study_mode', 'study mode', 'mode', 'kursus'];
    $rowKeys = [];
    foreach (array_keys($row) as $k) {
        $rowKeys[strtolower(trim((string) $k))] = $k;
    }
    foreach ($preferredKeys as $preferred) {
        if (isset($rowKeys[$preferred])) {
            $val = trim((string) ($row[$rowKeys[$preferred]] ?? ''));
            $classified = $classifyProgramValue($val);
            if ($classified !== '') {
                return $classified;
            }
        }
    }

    foreach ($row as $k => $value) {
        $key = (string) $k;
        $val = trim((string) $value);
        if ($val === '') {
            continue;
        }
        if ($keyIsProgramColumn($key)) {
            $classified = $classifyProgramValue($val);
            if ($classified !== '') {
                return $classified;
            }
        }
    }

    foreach ($row as $value) {
        $val = trim((string) $value);
        $classified = $classifyProgramValue($val);
        if ($classified !== '') {
            return $classified;
        }
    }

    return '';
};

$resolveOutputIcNumber = static function (array $row): string {
    if (!$row) {
        return '';
    }

    $preferredKeys = [
        'no_ic',
        'no ic',
        'nric',
        'nokp',
        'kad_pengenalan',
        'kad pengenalan',
        'mykad',
        'nombor_kad',
        'nombor kad',
        'ic',
    ];
    $rowKeys = [];
    foreach (array_keys($row) as $k) {
        $rowKeys[strtolower(trim((string) $k))] = $k;
    }

    $normalizeIc = static function (string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/\s+/', '', $value);
        $value = preg_replace('/[\\/:*?"<>|]+/', '', $value);
        $value = preg_replace('/[^A-Za-z0-9\-]/', '', $value);
        return trim((string) $value, '-');
    };

    foreach ($preferredKeys as $preferred) {
        if (!isset($rowKeys[$preferred])) {
            continue;
        }
        $candidate = $normalizeIc((string) ($row[$rowKeys[$preferred]] ?? ''));
        if ($candidate !== '') {
            return strtoupper($candidate);
        }
    }

    foreach ($row as $key => $value) {
        $keyNorm = strtolower(trim((string) $key));
        if ($keyNorm === '') {
            continue;
        }
        if (
            strpos($keyNorm, 'ic') !== false
            || strpos($keyNorm, 'nric') !== false
            || strpos($keyNorm, 'nokp') !== false
            || strpos($keyNorm, 'mykad') !== false
            || strpos($keyNorm, 'kad') !== false
        ) {
            $candidate = $normalizeIc((string) $value);
            if ($candidate !== '') {
                return strtoupper($candidate);
            }
        }
    }

    return '';
};

$normalizeTemplatePayload = static function (array $payload) use ($normalizeLayer, $filterLayer): array {
    $rawPages = array_values($payload['pages'] ?? []);
    $pages = [];
    foreach ($rawPages as $index => $rawPage) {
        if (!is_array($rawPage)) {
            continue;
        }
        $layers = array_values(array_filter(array_map(static fn (array $layer) => $normalizeLayer($layer), $rawPage['layers'] ?? []), $filterLayer));
        $name = trim((string) ($rawPage['name'] ?? ''));
        $pages[] = [
            'id' => !empty($rawPage['id']) ? (int) $rawPage['id'] : null,
            'name' => $name !== '' ? $name : ('Page ' . ($index + 1)),
            'page_index' => (int) ($rawPage['page_index'] ?? $index),
            'background_path' => trim((string) ($rawPage['background_path'] ?? '')),
            'canvas_width' => max(320, (int) ($rawPage['canvas_width'] ?? 1200)),
            'canvas_height' => max(200, (int) ($rawPage['canvas_height'] ?? 675)),
            'layers' => $layers,
        ];
    }

    $layers = array_values(array_filter(array_map(static fn (array $layer) => $normalizeLayer($layer), $payload['layers'] ?? []), $filterLayer));

    $defaultPage = null;
    if (!$pages) {
        $defaultPage = [
            'id' => null,
            'name' => 'Page 1',
            'page_index' => 0,
            'background_path' => trim((string) ($payload['background_path'] ?? '')),
            'canvas_width' => max(320, (int) ($payload['canvas_width'] ?? 1200)),
            'canvas_height' => max(200, (int) ($payload['canvas_height'] ?? 675)),
            'layers' => $layers,
        ];
        $pages = [$defaultPage];
        $layers = [];
    }

    return [
        'id' => isset($payload['id']) ? (int) $payload['id'] : null,
        'name' => trim((string) ($payload['name'] ?? 'Untitled Template')),
        'background_path' => trim((string) ($payload['background_path'] ?? ($pages[0]['background_path'] ?? ''))),
        'canvas_width' => max(320, (int) ($payload['canvas_width'] ?? ($pages[0]['canvas_width'] ?? 1200))),
        'canvas_height' => max(200, (int) ($payload['canvas_height'] ?? ($pages[0]['canvas_height'] ?? 675))),
        'email_subject' => trim((string) ($payload['email_subject'] ?? '')),
        'email_body_html' => (string) ($payload['email_body_html'] ?? ''),
        'whatsapp_body_text' => trim((string) ($payload['whatsapp_body_text'] ?? '')),
        'category_id' => isset($payload['category_id']) && $payload['category_id'] !== '' && $payload['category_id'] !== null
            ? (int) $payload['category_id']
            : null,
        'pages' => $pages,
        'layers' => $layers,
    ];
};

$respondError = static function (Throwable $exception, int $status = 422): void {
    app_json([
        'ok' => false,
        'message' => $exception->getMessage(),
    ], $status);
};

try {
    if ($method === 'GET' && $route === '/') {
        app_render('dashboard', [
            'pageTitle' => 'PMDIUC STGEN',
            'templates' => $repository->allTemplates(),
            'jobs' => $repository->allJobs(),
            'deliveries' => $repository->allDeliveries(),
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'dashboard',
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/deliveries') {
        app_render('dashboard', [
            'pageTitle' => 'Deliveries',
            'templates' => $repository->allTemplates(),
            'jobs' => $repository->allJobs(),
            'deliveries' => $repository->allDeliveries(),
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeSection' => 'deliveries',
            'activeNav' => 'dashboard',
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/batch') {
        $deliverySettings = app_delivery_settings();
        app_render('batch', [
            'pageTitle' => 'Batch Create & Send',
            'templates' => $repository->allTemplates(),
            'jobs' => $repository->allJobs(),
            'initialJob' => null,
            'deliverySettings' => $deliverySettings,
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'batch',
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/jobs') {
        app_render('jobs', [
            'pageTitle' => 'Batch Jobs',
            'jobs' => $repository->allJobs(),
            'deliveries' => $repository->allDeliveries(),
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'jobs',
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/generated-files') {
        $selectedTemplateId = max(0, (int) ($_GET['category'] ?? 0));
        $generatedSearch = trim((string) ($_GET['search'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 30;
        $totalGeneratedFiles = $repository->countGeneratedOutputs($selectedTemplateId ?: null, $generatedSearch);
        $totalPages = max(1, (int) ceil($totalGeneratedFiles / $perPage));
        $page = min($page, $totalPages);

        app_render('generated-files', [
            'pageTitle' => 'Generated Files',
            'generatedOutputs' => $repository->allGeneratedOutputs($perPage, ($page - 1) * $perPage, $selectedTemplateId ?: null, $generatedSearch),
            'generatedCategories' => $repository->generatedOutputCategories(),
            'selectedGeneratedCategory' => $selectedTemplateId,
            'generatedSearch' => $generatedSearch,
            'generatedPagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalGeneratedFiles,
                'total_pages' => $totalPages,
            ],
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'generated',
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/settings') {
        app_render('settings', [
            'pageTitle' => 'Settings',
            'deliverySettings' => app_delivery_settings(),
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'settings',
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/templates/new') {
        app_render('builder', [
            'pageTitle' => 'New Template',
            'initialTemplate' => null,
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'template',
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/templates') {
        $allTemplates = $repository->allTemplates();
        $detailed = [];
        foreach ($allTemplates as $row) {
            $full = $repository->findTemplate((int) $row['id']);
            if ($full) {
                $detailed[] = $full;
            }
        }
        app_render('templates', [
            'pageTitle' => 'Templates',
            'templates' => $detailed,
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'templates',
        ]);
        exit;
    }

    if ($method === 'GET' && preg_match('#^/templates/(\d+)$#', $route, $matches) === 1) {
        $template = $repository->findTemplate((int) $matches[1]);
        if (!$template) {
            throw new RuntimeException('Template not found.');
        }

        app_render('builder', [
            'pageTitle' => $template['name'],
            'initialTemplate' => $template,
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'template',
        ]);
        exit;
    }

    if ($method === 'GET' && preg_match('#^/jobs/(\d+)$#', $route, $matches) === 1) {
        $job = $repository->findJob((int) $matches[1]);
        if (!$job) {
            throw new RuntimeException('Job not found.');
        }

        if (!empty($job['csv_upload']['stored_path'])) {
            $rows = app_csv_rows((string) $job['csv_upload']['stored_path']);
            $job['csv_upload']['headers'] = $rows ? array_keys($rows[0]) : [];
            $job['csv_upload']['sample_rows'] = array_slice($rows, 0, 5);
        } else {
            $job['csv_upload']['headers'] = [];
            $job['csv_upload']['sample_rows'] = [];
        }

        app_render('batch', [
            'pageTitle' => $job['name'],
            'templates' => $repository->allTemplates(),
            'jobs' => $repository->allJobs(),
            'initialJob' => $job,
            'deliverySettings' => app_delivery_settings(),
            'dbReady' => $repository->available(),
            'dbError' => $repository->dbError(),
            'activeNav' => 'jobs',
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/api/templates') {
        app_json([
            'ok' => true,
            'templates' => $repository->allTemplates(),
        ]);
        exit;
    }

    if ($method === 'GET' && preg_match('#^/api/templates/(\d+)$#', $route, $matches) === 1) {
        $template = $repository->findTemplate((int) $matches[1]);
        app_json([
            'ok' => (bool) $template,
            'template' => $template,
        ], $template ? 200 : 404);
        exit;
    }

    if ($method === 'GET' && preg_match('#^/api/jobs/(\d+)$#', $route, $matches) === 1) {
        $job = $repository->findJob((int) $matches[1]);
        app_json([
            'ok' => (bool) $job,
            'job' => $job,
        ], $job ? 200 : 404);
        exit;
    }

    if ($method === 'GET' && $route === '/api/settings/smtp') {
        $settings = app_delivery_settings();
        app_json([
            'ok' => true,
            'delivery_mode' => $settings['delivery_mode'],
            'smtp' => $settings['smtp'],
            'whatsapp' => $settings['whatsapp'],
        ]);
        exit;
    }

    if ($method === 'POST' && $route === '/api/settings/smtp') {
        try {
            $payload = app_request_json();
            $port = trim((string) ($payload['port'] ?? '587'));
            if ($port === '' || preg_match('/^\d+$/', $port) !== 1) {
                throw new RuntimeException('SMTP port must be a valid number.');
            }

            $encryption = strtolower(trim((string) ($payload['encryption'] ?? 'tls')));
            if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
                throw new RuntimeException('Encryption must be tls, ssl, or none.');
            }

            $deliveryMode = strtolower(trim((string) ($payload['delivery_mode'] ?? 'email')));
            if (!in_array($deliveryMode, ['email', 'whatsapp', 'both'], true)) {
                throw new RuntimeException('Delivery mode must be email, whatsapp, or both.');
            }

            app_save_env_values([
                'DELIVERY_CHANNEL' => $deliveryMode,
                'SMTP_HOST' => trim((string) ($payload['host'] ?? '')),
                'SMTP_PORT' => $port,
                'SMTP_USERNAME' => trim((string) ($payload['username'] ?? '')),
                'SMTP_PASSWORD' => (string) ($payload['password'] ?? ''),
                'SMTP_ENCRYPTION' => $encryption,
                'SMTP_FROM_EMAIL' => trim((string) ($payload['from_email'] ?? '')),
                'SMTP_FROM_NAME' => trim((string) ($payload['from_name'] ?? 'PMDIUC STGEN')),
                'WHATSAPP_DEVICE_ID' => trim((string) ($payload['whatsapp_device_id'] ?? '')),
                'WHATSAPP_TOKEN' => trim((string) ($payload['whatsapp_token'] ?? '')),
                'WHATSAPP_ENDPOINT' => trim((string) ($payload['whatsapp_endpoint'] ?? 'https://upnow.live/gerilabot/api.php')),
            ]);

            app_json([
                'ok' => true,
                'message' => 'SMTP settings saved successfully.',
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && $route === '/api/settings/smtp/test') {
        try {
            $payload = app_request_json();
            $toEmail = trim((string) ($payload['to_email'] ?? ''));
            if ($toEmail === '' || filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Enter a valid test recipient email.');
            }

            if (!$mailer->configured()) {
                throw new RuntimeException('SMTP is not configured yet. Save valid SMTP settings first.');
            }

            $mailer->send(
                $toEmail,
                'SMTP Test Email - PMDIUC STGEN',
                '<p>This is a test email from <strong>PMDIUC STGEN</strong>.</p><p>Your SMTP configuration is working.</p>',
                []
            );

            app_json([
                'ok' => true,
                'message' => 'Test email sent successfully to ' . $toEmail . '.',
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && $route === '/api/settings/whatsapp/test') {
        try {
            $payload = app_request_json();
            $phone = preg_replace('/\s+/', '', trim((string) ($payload['phone'] ?? '')));
            $message = trim((string) ($payload['message'] ?? ''));
            if ($phone === '') {
                throw new RuntimeException('Enter a valid test phone number.');
            }
            if ($message === '') {
                throw new RuntimeException('Enter a test WhatsApp message.');
            }

            $deliverySettings = app_delivery_settings();
            $whatsappConfig = $deliverySettings['whatsapp'] ?? [];
            $deviceId = trim((string) ($whatsappConfig['device_id'] ?? ''));
            $token = trim((string) ($whatsappConfig['token'] ?? ''));
            $endpoint = trim((string) ($whatsappConfig['endpoint'] ?? ''));

            if ($deviceId === '') {
                throw new RuntimeException('WhatsApp device ID is not configured yet. Save valid WhatsApp settings first.');
            }
            if ($token === '') {
                throw new RuntimeException('WhatsApp token is not configured yet. Save valid WhatsApp settings first.');
            }
            if ($endpoint === '') {
                throw new RuntimeException('WhatsApp endpoint is not configured yet. Save valid WhatsApp settings first.');
            }
            $requestPayload = app_whatsapp_request_payload($deviceId, $token, $phone, $message, '', 'test-message');

            $response = app_post_json($endpoint, $requestPayload);
            if ($response['status'] < 200 || $response['status'] >= 300) {
                throw new RuntimeException(trim((string) $response['body']) ?: 'WhatsApp test send failed.');
            }

            app_json([
                'ok' => true,
                'message' => 'Test WhatsApp sent successfully to ' . $phone . '.',
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'GET' && $route === '/api/letter-categories') {
        app_json([
            'ok' => true,
            'categories' => $repository->allLetterCategories(),
        ]);
        exit;
    }

    if ($method === 'GET' && $route === '/api/letter-categories/active') {
        app_json([
            'ok' => true,
            'categories' => $repository->activeLetterCategories(),
        ]);
        exit;
    }

    if ($method === 'POST' && $route === '/api/letter-categories') {
        try {
            $payload = app_request_json();
            $saved = $repository->saveLetterCategory($payload);
            app_json([
                'ok' => true,
                'category' => $saved,
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && preg_match('#^/api/letter-categories/(\d+)/delete$#', $route, $matches) === 1) {
        try {
            $id = (int) $matches[1];
            $deleted = $repository->deleteLetterCategory($id);
            app_json([
                'ok' => $deleted,
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && $route === '/api/upload-image') {
        try {
            $kind = ($_POST['kind'] ?? 'asset') === 'background' ? 'uploads/backgrounds' : 'uploads/assets';
            $file = app_upload_file('file', $kind);
            app_json(['ok' => true, 'file' => $file]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && $route === '/api/csv/import') {
        try {
            $file = app_upload_file('file', 'csv');
            $upload = $repository->createCsvUpload($file);
            app_json(['ok' => true, 'upload' => $upload]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'GET' && preg_match('#^/api/templates/(\d+)/attachments$#', $route, $matches) === 1) {
        try {
            $templateId = (int) $matches[1];
            if (!$repository->findTemplate($templateId)) {
                throw new RuntimeException('Template not found.');
            }
            app_json([
                'ok' => true,
                'attachments' => array_map(static function (array $att): array {
                    return $att + [
                        'url' => app_entry_url() . '?asset=' . rawurlencode((string) $att['relative_path']),
                    ];
                }, $repository->listAttachments($templateId)),
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && preg_match('#^/api/templates/(\d+)/attachments$#', $route, $matches) === 1) {
        try {
            $templateId = (int) $matches[1];
            if (!$repository->findTemplate($templateId)) {
                throw new RuntimeException('Template not found.');
            }
            $uploaded = $_FILES['file'] ?? null;
            if (!is_array($uploaded) || ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Please choose a PDF file to attach.');
            }
            $original = (string) ($uploaded['name'] ?? 'attachment.pdf');
            $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            if ($extension !== 'pdf') {
                throw new RuntimeException('Only PDF files are supported as attachments.');
            }
            $tmp = (string) $uploaded['tmp_name'];
            $size = (int) ($uploaded['size'] ?? filesize($tmp) ?: 0);
            $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($original, PATHINFO_FILENAME)) ?: 'attachment';
            $filename = date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '-' . $safeName . '.pdf';
            $relative = 'attachments/' . $templateId . '/' . $filename;
            $target = app_storage_path($relative);
            $dir = dirname($target);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            if (!move_uploaded_file($tmp, $target)) {
                throw new RuntimeException('Unable to store the uploaded attachment.');
            }
            $attachment = $repository->addAttachment($templateId, [
                'original_name' => $original,
                'relative_path' => $relative,
                'mime_type' => 'application/pdf',
                'size' => $size,
            ]);
            $attachment['url'] = app_entry_url() . '?asset=' . rawurlencode($relative);
            app_json(['ok' => true, 'attachment' => $attachment]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'DELETE' && preg_match('#^/api/templates/(\d+)/attachments/(\d+)$#', $route, $matches) === 1) {
        try {
            $templateId = (int) $matches[1];
            $attachmentId = (int) $matches[2];
            $ok = $repository->removeAttachment($templateId, $attachmentId);
            if (!$ok) {
                throw new RuntimeException('Attachment not found.');
            }
            app_json(['ok' => true]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'GET' && $route === '/api/samples/letter-csv') {
        $sample = [
            ['first_name', 'last_name', 'address_line1', 'address_line2', 'city', 'postal_code', 'country', 'reference_no', 'issue_date', 'body_paragraph', 'email', 'phone'],
            ['Anna', 'Wijaya', 'Jl. Sudirman No. 12', 'Kuningan', 'Jakarta', '12950', 'Indonesia', 'REF-2026-0001', '2026-07-09', 'Thank you for your continued partnership. Please find your July statement attached.', 'anna@example.com', '60123456789'],
            ['Budi', 'Santoso', 'Jl. Asia Afrika No. 8', 'Senayan', 'Jakarta', '10270', 'Indonesia', 'REF-2026-0002', '2026-07-09', 'We are pleased to share your updated membership details with you.', 'budi@example.com', '60129876543'],
            ['Clara', 'Tan', '21 Orchard Road', '#08-01', 'Singapore', '238000', 'Singapore', 'REF-2026-0003', '2026-07-09', 'Your annual certificate is now ready. Please retain it for your records.', 'clara@example.com', '6591234567'],
        ];

        $handle = fopen('php://temp', 'w+');
        foreach ($sample as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="sample-letter.csv"');
        echo $csv;
        exit;
    }

    if ($method === 'GET' && $route === '/api/samples/letter-template') {
        $template = [
            'name' => 'Sample Letter to a Person',
            'background_path' => '',
            'canvas_width' => 1200,
            'canvas_height' => 675,
            'email_subject' => 'Your updated document from PMDIUC STGEN',
            'email_body_html' => '<p>Dear <strong>{{first_name}}</strong>,</p><p>Please find your generated document attached.</p><p>Thank you.</p>',
            'whatsapp_body_text' => "Hello {{first_name}}, your document from PMDIUC STGEN is ready.",
            'layers' => [
                ['layer_type' => 'text', 'source_mode' => 'static', 'label' => 'Sender', 'placeholder_key' => '', 'pos_x' => 60, 'pos_y' => 60, 'box_width' => 480, 'box_height' => 32, 'rotation_deg' => 0, 'z_index' => 1, 'opacity' => 1, 'is_visible' => 1, 'text_content' => 'PMDIUC STGEN', 'style' => ['fontSize' => 22, 'fontWeight' => '700', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#0f172a', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'static', 'label' => 'Sender Sub', 'placeholder_key' => '', 'pos_x' => 60, 'pos_y' => 92, 'box_width' => 480, 'box_height' => 24, 'rotation_deg' => 0, 'z_index' => 1, 'opacity' => 1, 'is_visible' => 1, 'text_content' => '1 Sample Street, Sample City', 'style' => ['fontSize' => 14, 'fontWeight' => '400', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#475569', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'placeholder', 'label' => 'Recipient Name', 'placeholder_key' => 'first_name', 'pos_x' => 60, 'pos_y' => 180, 'box_width' => 600, 'box_height' => 48, 'rotation_deg' => 0, 'z_index' => 2, 'opacity' => 1, 'is_visible' => 1, 'text_content' => ' ', 'style' => ['fontSize' => 28, 'fontWeight' => '700', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#0f172a', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'placeholder', 'label' => 'Address', 'placeholder_key' => 'address_line1', 'pos_x' => 60, 'pos_y' => 230, 'box_width' => 600, 'box_height' => 32, 'rotation_deg' => 0, 'z_index' => 2, 'opacity' => 1, 'is_visible' => 1, 'text_content' => ' ', 'style' => ['fontSize' => 16, 'fontWeight' => '400', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#0f172a', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'placeholder', 'label' => 'Address 2', 'placeholder_key' => 'address_line2', 'pos_x' => 60, 'pos_y' => 256, 'box_width' => 600, 'box_height' => 32, 'rotation_deg' => 0, 'z_index' => 2, 'opacity' => 1, 'is_visible' => 1, 'text_content' => ' ', 'style' => ['fontSize' => 16, 'fontWeight' => '400', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#0f172a', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'placeholder', 'label' => 'City', 'placeholder_key' => 'city', 'pos_x' => 60, 'pos_y' => 282, 'box_width' => 600, 'box_height' => 32, 'rotation_deg' => 0, 'z_index' => 2, 'opacity' => 1, 'is_visible' => 1, 'text_content' => ' ', 'style' => ['fontSize' => 16, 'fontWeight' => '400', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#0f172a', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'placeholder', 'label' => 'Country', 'placeholder_key' => 'country', 'pos_x' => 60, 'pos_y' => 308, 'box_width' => 600, 'box_height' => 32, 'rotation_deg' => 0, 'z_index' => 2, 'opacity' => 1, 'is_visible' => 1, 'text_content' => ' ', 'style' => ['fontSize' => 16, 'fontWeight' => '400', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#0f172a', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'placeholder', 'label' => 'Reference', 'placeholder_key' => 'reference_no', 'pos_x' => 60, 'pos_y' => 380, 'box_width' => 600, 'box_height' => 28, 'rotation_deg' => 0, 'z_index' => 2, 'opacity' => 1, 'is_visible' => 1, 'text_content' => ' ', 'style' => ['fontSize' => 14, 'fontWeight' => '700', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#475569', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'placeholder', 'label' => 'Issue Date', 'placeholder_key' => 'issue_date', 'pos_x' => 60, 'pos_y' => 410, 'box_width' => 600, 'box_height' => 28, 'rotation_deg' => 0, 'z_index' => 2, 'opacity' => 1, 'is_visible' => 1, 'text_content' => ' ', 'style' => ['fontSize' => 14, 'fontWeight' => '400', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#475569', 'textAlign' => 'left', 'letterSpacing' => 0]],
                ['layer_type' => 'text', 'source_mode' => 'placeholder', 'label' => 'Body', 'placeholder_key' => 'body_paragraph', 'pos_x' => 60, 'pos_y' => 470, 'box_width' => 1080, 'box_height' => 120, 'rotation_deg' => 0, 'z_index' => 2, 'opacity' => 1, 'is_visible' => 1, 'text_content' => ' ', 'style' => ['fontSize' => 16, 'fontWeight' => '400', 'fontFamily' => 'Helvetica, Arial, sans-serif', 'color' => '#0f172a', 'textAlign' => 'left', 'letterSpacing' => 0]],
            ],
        ];
        app_json(['ok' => true, 'template' => $template]);
        exit;
    }

    if ($method === 'POST' && $route === '/api/templates') {
        try {
            $template = $repository->saveTemplate($normalizeTemplatePayload(app_request_json()));
            app_json(['ok' => true, 'template' => $template]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'PUT' && preg_match('#^/api/templates/(\d+)$#', $route, $matches) === 1) {
        try {
            $payload = app_request_json();
            $payload['id'] = (int) $matches[1];
            $template = $repository->saveTemplate($normalizeTemplatePayload($payload));
            app_json(['ok' => true, 'template' => $template]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'DELETE' && preg_match('#^/api/templates/(\d+)$#', $route, $matches) === 1) {
        try {
            $templateId = (int) $matches[1];
            $ok = $repository->deleteTemplate($templateId);
            if (!$ok) {
                throw new RuntimeException('Template not found.');
            }
            app_json(['ok' => true]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && preg_match('#^/api/templates/(\d+)/duplicate$#', $route, $matches) === 1) {
        try {
            $template = $repository->duplicateTemplate((int) $matches[1]);
            app_json(['ok' => true, 'template' => $template]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && preg_match('#^/api/templates/(\d+)/rename$#', $route, $matches) === 1) {
        try {
            $templateId = (int) $matches[1];
            $payload = app_request_json();
            $name = trim((string) ($payload['name'] ?? ''));
            if ($name === '') {
                throw new RuntimeException('Name is required.');
            }
            $existing = $repository->findTemplate($templateId);
            if (!$existing) {
                throw new RuntimeException('Template not found.');
            }
            $statement = $GLOBALS['app_db']->prepare(
                'UPDATE templates SET name = :name WHERE id = :id'
            );
            $statement->execute(['name' => $name, 'id' => $templateId]);
            app_json(['ok' => true, 'template' => $repository->findTemplate($templateId)]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && $route === '/api/jobs') {
        try {
            $payload = app_request_json();
            $template = $repository->findTemplate((int) ($payload['template_id'] ?? 0));
            if (!$template) {
                throw new RuntimeException('Template not found.');
            }

            $csvUploadId = (int) ($payload['csv_upload_id'] ?? 0);
            $upload = $csvUploadId ? $repository->findCsvUpload($csvUploadId) : null;
            $rows = $upload ? app_csv_rows((string) ($upload['stored_path'] ?? '')) : [];

            $job = $repository->createJob([
                'template_id' => (int) $payload['template_id'],
                'csv_upload_id' => $upload ? (int) $upload['id'] : null,
                'name' => trim((string) ($payload['name'] ?? ('Job ' . date('Y-m-d H:i')))),
                'mappings' => is_array($payload['mappings'] ?? null) ? $payload['mappings'] : [],
                'email_column' => trim((string) ($payload['email_column'] ?? '')),
                'whatsapp_column' => trim((string) ($payload['whatsapp_column'] ?? '')),
                'delivery_mode' => trim((string) ($payload['delivery_mode'] ?? app_delivery_settings()['delivery_mode'])),
                'total_rows' => count($rows),
            ]);

            app_json(['ok' => true, 'job' => $job]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && $route === '/api/templates/preview') {
        try {
            $payload = app_request_json();
            $template = $normalizeTemplatePayload((array) ($payload['template'] ?? []));
            $mappings = is_array($payload['mappings'] ?? null) ? $payload['mappings'] : [];
            $csvRow = is_array($payload['csv_row'] ?? null) ? $payload['csv_row'] : [];
            $serialForPreview = null;
            if (!empty($template['category_id']) && $repository->templateUsesSerialNumber($template)) {
                $peek = $repository->peekNextSerialNumber((int) $template['category_id']);
                if ($peek !== null) {
                    $serialForPreview = (int) $peek;
                }
            }
            $svg = $svgService->render($template, $csvRow, $mappings, $serialForPreview);
            $pdf = $pdfService->renderTemplate($template, $csvRow, $mappings, (string) ($template['name'] ?? 'Document'), $serialForPreview);
            app_json([
                'ok' => true,
                'svg' => $svg,
                'data_url' => 'data:image/svg+xml;base64,' . base64_encode($svg),
                'pdf_data_url' => 'data:application/pdf;base64,' . base64_encode($pdf),
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && $route === '/api/preview/render') {
        try {
            $payload = app_request_json();
            $job = $repository->findJob((int) ($payload['job_id'] ?? 0));
            if (!$job) {
                throw new RuntimeException('Job not found.');
            }

            $rows = !empty($job['csv_upload']['stored_path'])
                ? app_csv_rows((string) $job['csv_upload']['stored_path'])
                : [];
            $rowIndex = max(0, (int) ($payload['row_index'] ?? 0));
            $row = $rows[$rowIndex] ?? ($rows ? null : []);

            if ($rows && !$row) {
                throw new RuntimeException('Preview row not found.');
            }

            $serialForPreview = null;
            $tpl = $job['template'] ?: [];
            $catId = !empty($tpl['category_id']) ? (int) $tpl['category_id'] : null;
            $existingOutput = null;
            foreach (($job['outputs'] ?? []) as $out) {
                if ((int) ($out['row_index'] ?? -1) === $rowIndex) {
                    $existingOutput = $out;
                    break;
                }
            }
            if ($existingOutput && isset($existingOutput['serial_number']) && $existingOutput['serial_number'] !== null && $existingOutput['serial_number'] !== '') {
                $serialForPreview = (int) $existingOutput['serial_number'];
            } elseif ($catId !== null && $repository->templateUsesSerialNumber($tpl)) {
                $peek = $repository->peekNextSerialNumber($catId);
                if ($peek !== null) {
                    $serialForPreview = (int) $peek;
                }
            }

            $svg = $svgService->render($job['template'], $row ?? [], $job['mappings'], $serialForPreview);
            $pdf = $pdfService->renderTemplate($job['template'], $row ?? [], $job['mappings'], (string) ($job['template']['name'] ?? 'Document'), $serialForPreview);
            app_json([
                'ok' => true,
                'svg' => $svg,
                'data_url' => 'data:image/svg+xml;base64,' . base64_encode($svg),
                'pdf_data_url' => 'data:application/pdf;base64,' . base64_encode($pdf),
                'row' => $row,
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && preg_match('#^/api/jobs/(\d+)/generate$#', $route, $matches) === 1) {
        try {
            $job = $repository->findJob((int) $matches[1]);
            if (!$job) {
                throw new RuntimeException('Job not found.');
            }

            $rows = !empty($job['csv_upload']['stored_path'])
                ? app_csv_rows((string) $job['csv_upload']['stored_path'])
                : [];
            $rowCount = max(1, count($rows));
            $outputs = [];
            $tpl = $job['template'] ?: [];
            $catId = !empty($tpl['category_id']) ? (int) $tpl['category_id'] : null;
            $needsSerial = $catId !== null && $repository->templateUsesSerialNumber($tpl);

            for ($rowIndex = 0; $rowIndex < $rowCount; $rowIndex++) {
                $row = $rows[$rowIndex] ?? [];
                $assignedSerial = null;
                if ($needsSerial) {
                    $assignedSerial = $repository->reserveNextSerialNumber($catId);
                }
                $svg = $svgService->render($job['template'], $row, $job['mappings'], $assignedSerial);
                $pdf = $pdfService->renderTemplate($job['template'], $row, $job['mappings'], (string) ($job['template']['name'] ?? 'Document'), $assignedSerial);
                $outputYear = (int) date('Y');
                $outputProgramCode = $resolveProgramCode($row);
                $outputFullName = $resolveOutputFullName($row, $rowIndex);
                $outputIcNumber = $resolveOutputIcNumber($row);
                $saved = $pdfService->saveOutput((int) $job['id'], $rowIndex, $pdf, $outputYear, $outputProgramCode, $assignedSerial, $outputFullName, $outputIcNumber);
                $identifier = $row ? (reset($row) ?: 'Row ' . ($rowIndex + 1)) : ('Template Preview ' . ($rowIndex + 1));

                $output = [
                    'row_index' => $rowIndex,
                    'row_identifier' => (string) $identifier,
                    'output_path' => $saved['output_path'],
                    'output_filename' => $saved['output_filename'],
                    'status' => 'generated',
                    'error_message' => null,
                ];
                if ($needsSerial) {
                    $output['category_id'] = $catId;
                    $output['serial_number'] = $assignedSerial;
                }
                $outputs[] = $output;
            }

            $repository->replaceOutputsWithSerials((int) $job['id'], $outputs, $catId);
            $job = $repository->findJob((int) $job['id']);

            app_json([
                'ok' => true,
                'outputs' => array_map(
                    static fn (array $output): array => $output + [
                        'url' => app_entry_url() . '?asset=' . rawurlencode((string) $output['output_path']),
                    ],
                    $job['outputs'] ?? []
                ),
                'job' => $job,
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    if ($method === 'POST' && preg_match('#^/api/jobs/(\d+)/email$#', $route, $matches) === 1) {
        try {
            $payload = app_request_json();
            $job = $repository->findJob((int) $matches[1]);
            if (!$job) {
                throw new RuntimeException('Job not found.');
            }

            if (empty($job['csv_upload']['stored_path'])) {
                throw new RuntimeException('Batch sending needs a CSV with recipient columns. Upload CSV first.');
            }

            $rows = app_csv_rows((string) $job['csv_upload']['stored_path']);
            $selectedIndexes = array_map('intval', $payload['row_indexes'] ?? array_keys($rows));
            $outputMap = [];

            foreach ($job['outputs'] as $output) {
                $outputMap[(int) $output['row_index']] = $output;
            }

            $subjectTemplate = trim((string) ($payload['subject'] ?? 'Generated Document'));
            $bodyHtmlTemplate = (string) ($payload['body_html'] ?? '<p>Please find your generated document attached.</p>');
            $whatsappBodyTemplate = trim((string) ($payload['whatsapp_body'] ?? ''));
            $emailColumn = (string) ($job['email_column'] ?? '');
            $whatsappColumn = (string) ($job['whatsapp_column'] ?? '');
            $deliveryMode = strtolower((string) ($job['delivery_mode'] ?? app_delivery_settings()['delivery_mode']));
            if (!in_array($deliveryMode, ['email', 'whatsapp', 'both'], true)) {
                $deliveryMode = 'email';
            }

            $requestSendEmail = null;
            if (array_key_exists('send_email', $payload) && $payload['send_email'] !== null) {
                $requestSendEmail = (bool) $payload['send_email'];
            }
            $requestSendWhatsapp = null;
            if (array_key_exists('send_whatsapp', $payload) && $payload['send_whatsapp'] !== null) {
                $requestSendWhatsapp = (bool) $payload['send_whatsapp'];
            }

            $sendEmailChannel = $requestSendEmail !== null
                ? $requestSendEmail
                : in_array($deliveryMode, ['email', 'both'], true);
            $sendWhatsappChannel = $requestSendWhatsapp !== null
                ? $requestSendWhatsapp
                : in_array($deliveryMode, ['whatsapp', 'both'], true);

            if (!$sendEmailChannel && !$sendWhatsappChannel) {
                throw new RuntimeException('At least one delivery channel (Email or WhatsApp) must be selected.');
            }

            if ($sendEmailChannel && $emailColumn === '') {
                throw new RuntimeException('No email column mapped for this job.');
            }
            if ($sendWhatsappChannel && $whatsappColumn === '') {
                throw new RuntimeException('No WhatsApp column mapped for this job.');
            }

            $deliverySettings = app_delivery_settings();
            $whatsappConfig = $deliverySettings['whatsapp'];
            if ($sendEmailChannel && !$mailer->configured()) {
                throw new RuntimeException('SMTP is not configured in Settings.');
            }
            if ($sendWhatsappChannel) {
                if (trim((string) ($whatsappConfig['device_id'] ?? '')) === '') {
                    throw new RuntimeException('WhatsApp device ID is not configured in Settings.');
                }
                if (trim((string) ($whatsappConfig['token'] ?? '')) === '') {
                    throw new RuntimeException('WhatsApp token is not configured in Settings.');
                }
                if (trim((string) ($whatsappConfig['endpoint'] ?? '')) === '') {
                    throw new RuntimeException('WhatsApp endpoint is not configured in Settings.');
                }
            }
            $sent = 0;
            $failed = 0;
            $emailSent = 0;
            $emailFailed = 0;
            $whatsappSent = 0;
            $whatsappFailed = 0;
            $refreshOutputOnSend = app_template_uses_sent_date((array) ($job['template'] ?? []));
            $tpl = $job['template'] ?: [];
            $catId = !empty($tpl['category_id']) ? (int) $tpl['category_id'] : null;
            $needsSerial = $catId !== null && $repository->templateUsesSerialNumber($tpl);

            foreach ($selectedIndexes as $rowIndex) {
                $row = $rows[$rowIndex] ?? null;
                if (!$row) {
                    continue;
                }

                $output = $outputMap[$rowIndex] ?? null;
                $svg = '';
                $outputId = $output['id'] ?? null;
                $filename = $output['output_filename'] ?? sprintf('document-%04d.pdf', $rowIndex + 1);
                $outputUrl = $output && !empty($output['output_path'])
                    ? app_entry_url() . '?asset=' . rawurlencode((string) $output['output_path'])
                    : '';

                $assignedSerial = null;
                $needsSerialPersistence = false;
                $attachments = [];
                if (
                    !$refreshOutputOnSend
                    && ($sendEmailChannel || $outputUrl === '')
                    && $output
                    && is_file(app_storage_path((string) $output['output_path']))
                ) {
                    $pdf = (string) file_get_contents(app_storage_path((string) $output['output_path']));
                    if ($needsSerial && isset($output['serial_number']) && $output['serial_number'] !== null && $output['serial_number'] !== '') {
                        $assignedSerial = (int) $output['serial_number'];
                    }
                } else {
                    if ($needsSerial) {
                        if ($output && isset($output['serial_number']) && $output['serial_number'] !== null && $output['serial_number'] !== '') {
                            $assignedSerial = (int) $output['serial_number'];
                        } else {
                            $assignedSerial = $repository->reserveNextSerialNumber($catId);
                            $needsSerialPersistence = true;
                        }
                    }
                    $svg = $svgService->render($job['template'], $row, $job['mappings'], $assignedSerial);
                    $pdf = $pdfService->renderTemplate($job['template'], $row, $job['mappings'], (string) ($job['template']['name'] ?? 'Document'), $assignedSerial);
                    $outputYear = (int) date('Y');
                    $outputProgramCode = $resolveProgramCode($row);
                    $outputFullName = $resolveOutputFullName($row, $rowIndex);
                    $outputIcNumber = $resolveOutputIcNumber($row);
                    $saved = $pdfService->saveOutput((int) $job['id'], $rowIndex, $pdf, $outputYear, $outputProgramCode, $assignedSerial, $outputFullName, $outputIcNumber);
                    $filename = $saved['output_filename'];
                    $outputUrl = app_entry_url() . '?asset=' . rawurlencode((string) $saved['output_path']);
                    if ($needsSerialPersistence && $needsSerial) {
                        try {
                            $upd = $GLOBALS['app_db']->prepare(
                                'UPDATE generation_outputs SET category_id = :cat, serial_number = :sn WHERE job_id = :jid AND row_index = :ri'
                            );
                            $upd->execute([
                                'cat' => $catId,
                                'sn' => $assignedSerial,
                                'jid' => $job['id'],
                                'ri' => $rowIndex,
                            ]);
                            if ($upd->rowCount() === 0) {
                                $ins = $GLOBALS['app_db']->prepare(
                                    'INSERT INTO generation_outputs (job_id, row_index, row_identifier, output_path, output_filename, status, category_id, serial_number)
                                     VALUES (:jid, :ri, :rid, :opath, :ofile, :status, :cat, :sn)'
                                );
                                $ins->execute([
                                    'jid' => $job['id'],
                                    'ri' => $rowIndex,
                                    'rid' => (string) ($row ? (reset($row) ?: ('Row ' . ($rowIndex + 1))) : ('Row ' . ($rowIndex + 1))),
                                    'opath' => $saved['output_path'],
                                    'ofile' => $saved['output_filename'],
                                    'status' => 'generated',
                                    'cat' => $catId,
                                    'sn' => $assignedSerial,
                                ]);
                            }
                        } catch (Throwable $_e) {
                            // ignore non-critical persistence error here; delivery still proceeds
                        }
                    }
                }
                $extraTokens = [
                    'output_url' => $outputUrl,
                    'filename' => $filename,
                    'sent_date' => app_document_date(),
                ];

                if ($sendEmailChannel) {
                    $recipient = trim((string) ($row[$emailColumn] ?? ''));
                    $subject = app_replace_tokens($subjectTemplate, $row, $job['mappings'], $extraTokens);
                    $bodyHtml = app_replace_tokens($bodyHtmlTemplate, $row, $job['mappings'], $extraTokens);

                    if ($recipient === '') {
                        $repository->saveDelivery([
                            'job_id' => $job['id'],
                            'output_id' => null,
                            'row_index' => $rowIndex,
                            'recipient_email' => '',
                            'channel' => 'email',
                            'subject_line' => $subject,
                            'status' => 'failed',
                            'error_message' => 'Missing email value in mapped column.',
                            'sent_at' => null,
                        ]);
                        $failed++;
                        $emailFailed++;
                    } else {
                        $attachments[] = [
                            'name' => $filename,
                            'content' => $pdf,
                            'mime' => 'application/pdf',
                        ];

                        foreach (($job['template']['attachments'] ?? []) as $attachment) {
                            $relative = (string) ($attachment['relative_path'] ?? '');
                            if ($relative === '') {
                                continue;
                            }
                            $fullPath = app_storage_path($relative);
                            if (!is_file($fullPath)) {
                                continue;
                            }
                            $attachments[] = [
                                'name' => (string) ($attachment['original_name'] ?? basename($relative)),
                                'content' => (string) file_get_contents($fullPath),
                                'mime' => (string) ($attachment['mime_type'] ?? 'application/pdf'),
                            ];
                        }

                        try {
                            $mailer->send($recipient, $subject, $bodyHtml, $attachments);
                            $repository->saveDelivery([
                                'job_id' => $job['id'],
                                'output_id' => $outputId,
                                'row_index' => $rowIndex,
                                'recipient_email' => $recipient,
                                'channel' => 'email',
                                'subject_line' => $subject,
                                'status' => 'sent',
                                'error_message' => null,
                                'sent_at' => date('Y-m-d H:i:s'),
                            ]);
                            $sent++;
                            $emailSent++;
                        } catch (Throwable $exception) {
                            $repository->saveDelivery([
                                'job_id' => $job['id'],
                                'output_id' => $outputId,
                                'row_index' => $rowIndex,
                                'recipient_email' => $recipient,
                                'channel' => 'email',
                                'subject_line' => $subject,
                                'status' => 'failed',
                                'error_message' => $exception->getMessage(),
                                'sent_at' => null,
                            ]);
                            $failed++;
                            $emailFailed++;
                        }
                    }
                }

                if ($sendWhatsappChannel) {
                    $phone = preg_replace('/\s+/', '', trim((string) ($row[$whatsappColumn] ?? '')));
                    $whatsappBody = app_replace_tokens($whatsappBodyTemplate, $row, $job['mappings'], $extraTokens);
                    $whatsappSubject = 'WhatsApp';

                    if ($phone === '') {
                        $repository->saveDelivery([
                            'job_id' => $job['id'],
                            'output_id' => $outputId,
                            'row_index' => $rowIndex,
                            'recipient_email' => '',
                            'channel' => 'whatsapp',
                            'subject_line' => $whatsappSubject,
                            'status' => 'failed',
                            'error_message' => 'Missing WhatsApp value in mapped column.',
                            'sent_at' => null,
                        ]);
                        $failed++;
                        $whatsappFailed++;
                    } else {
                        try {
                            $requestPayload = app_whatsapp_request_payload(
                                (string) ($whatsappConfig['device_id'] ?? ''),
                                (string) ($whatsappConfig['token'] ?? ''),
                                $phone,
                                $whatsappBody,
                                $outputUrl,
                                $filename
                            );
                            $response = app_post_json((string) ($whatsappConfig['endpoint'] ?? ''), $requestPayload);
                            $responseOk = $response['status'] >= 200 && $response['status'] < 300;
                            $errorMessage = $responseOk ? null : trim((string) $response['body']);
                        } catch (Throwable $exception) {
                            $responseOk = false;
                            $errorMessage = $exception->getMessage();
                        }

                        $repository->saveDelivery([
                            'job_id' => $job['id'],
                            'output_id' => $outputId,
                            'row_index' => $rowIndex,
                            'recipient_email' => $phone,
                            'channel' => 'whatsapp',
                            'subject_line' => $whatsappSubject,
                            'status' => $responseOk ? 'sent' : 'failed',
                            'error_message' => $errorMessage,
                            'sent_at' => $responseOk ? date('Y-m-d H:i:s') : null,
                        ]);

                        if ($responseOk) {
                            $sent++;
                            $whatsappSent++;
                        } else {
                            $failed++;
                            $whatsappFailed++;
                        }
                    }
                }
            }

            app_json([
                'ok' => true,
                'sent' => $sent,
                'failed' => $failed,
                'delivery_mode' => $deliveryMode,
                'email_sent' => $emailSent,
                'email_failed' => $emailFailed,
                'whatsapp_sent' => $whatsappSent,
                'whatsapp_failed' => $whatsappFailed,
            ]);
        } catch (Throwable $exception) {
            $respondError($exception);
        }
        exit;
    }

    http_response_code(404);
    echo 'Route not found.';
} catch (Throwable $exception) {
    http_response_code(500);
    echo app_env('APP_DEBUG', 'false') === 'true'
        ? nl2br(app_xml($exception->getMessage() . PHP_EOL . $exception->getTraceAsString()))
        : 'Application error.';
}
