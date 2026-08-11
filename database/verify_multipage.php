<?php

// Manual .env parser (no composer vendor)
$envPath = __DIR__ . '/../.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        $_ENV[$k] = $v;
        $_SERVER[$k] = $v;
        if (!getenv($k)) {
            putenv("{$k}={$v}");
        }
    }
}

$dbHost = $_ENV['DB_HOST'] ?? 'localhost';
$dbPort = $_ENV['DB_PORT'] ?? '3306';
$dbName = $_ENV['DB_NAME'] ?? 'stgen';
$dbUser = $_ENV['DB_USER'] ?? 'esmp_user';
$dbPass = $_ENV['DB_PASS'] ?? 'smp_25!';

$pdo = new PDO(
    "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
    $dbUser,
    $dbPass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

echo "=== VERIFY MULTIPAGE DATA ===\n\n";

// 1. Find latest template named "Test Multipage 2026-08-05"
$stmt = $pdo->prepare("SELECT * FROM templates WHERE name = ? ORDER BY id DESC LIMIT 1");
$stmt->execute(['Test Multipage 2026-08-05']);
$template = $stmt->fetch();

if (!$template) {
    echo "ERROR: Template not found!\n";
    exit(1);
}

echo "✅ FOUND TEMPLATE: #{$template['id']} - {$template['name']}\n";
echo "   canvas: {$template['canvas_width']}x{$template['canvas_height']}\n\n";

// 2. Check template_pages
$stmt = $pdo->prepare("SELECT * FROM template_pages WHERE template_id = ? ORDER BY page_index ASC");
$stmt->execute([$template['id']]);
$pages = $stmt->fetchAll();

echo "📄 TEMPLATE PAGES (count: " . count($pages) . "):\n";
foreach ($pages as $p) {
    echo "   - Page #{$p['id']} (index {$p['page_index']}): {$p['name']} - {$p['canvas_width']}x{$p['canvas_height']}\n";
}
echo "\n";

if (count($pages) !== 2) {
    echo "ERROR: Expected 2 pages but found " . count($pages) . "!\n";
    exit(1);
}

// 3. Check template_layers with page_id
$stmt = $pdo->prepare("SELECT id, page_id, layer_type, source_mode, label, placeholder_key, pos_x, pos_y FROM template_layers WHERE template_id = ? ORDER BY id ASC");
$stmt->execute([$template['id']]);
$layers = $stmt->fetchAll();

echo "🎨 TEMPLATE LAYERS (count: " . count($layers) . "):\n";
foreach ($layers as $l) {
    $pageName = 'NULL (root)';
    foreach ($pages as $p) {
        if ($p['id'] === (int)$l['page_id']) {
            $pageName = $p['name'];
            break;
        }
    }
    echo "   - Layer #{$l['id']} (page_id: {$l['page_id']} → {$pageName}): {$l['layer_type']}/{$l['source_mode']} \"{$l['label']}\" @ ({$l['pos_x']}, {$l['pos_y']})\n";
}
echo "\n";

$pagesWithLayers = [];
foreach ($layers as $l) {
    $pid = (int)$l['page_id'];
    if ($pid > 0) {
        $pagesWithLayers[$pid] = ($pagesWithLayers[$pid] ?? 0) + 1;
    }
}

$expectedCounts = [];
foreach ($pages as $p) {
    $expectedCounts[$p['id']] = 1;
}

if ($pagesWithLayers === $expectedCounts) {
    echo "✅ LAYER SCOPING CORRECT: Each page has exactly 1 layer scoped to its page_id.\n";
} else {
    echo "ERROR: Layer counts per page mismatch!\n";
    echo "   Expected: " . json_encode($expectedCounts) . "\n";
    echo "   Got:      " . json_encode($pagesWithLayers) . "\n";
    exit(1);
}

echo "\n🎉 ALL MULTIPAGE DATA VERIFICATION PASSED!\n";
exit(0);
