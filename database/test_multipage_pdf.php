<?php

// Use app bootstrap to load all classes and env properly
require_once __DIR__ . '/../app/bootstrap.php';

// Use global instances created by bootstrap
$repository = $GLOBALS['app_repository'];
$svgService = $GLOBALS['app_svg'];
$pdfService = $GLOBALS['app_pdf'];

if (!$repository->available()) {
    echo "ERROR: DB not available: " . $repository->dbError() . "\n";
    exit(1);
}

echo "=== TEST MULTIPAGE PDF OUTPUT ===\n\n";

// Find template #15
$templateId = 15;
$template = $repository->findTemplate($templateId);

if (!$template) {
    echo "ERROR: Template #{$templateId} not found!\n";
    exit(1);
}

echo "✅ Loaded template: #{$template['id']} - {$template['name']}\n";
echo "   Pages count in template: " . count($template['pages'] ?? []) . "\n";
foreach ($template['pages'] ?? [] as $idx => $p) {
    $count = is_countable($p['layers'] ?? null) ? count($p['layers']) : 0;
    echo "   - Page {$idx}: {$p['name']} ({$p['canvas_width']}x{$p['canvas_height']}) with {$count} layers\n";
}
echo "\n";

// Generate PDF
$csvRow = [];
$mappings = [];
try {
    $pdfData = $pdfService->renderTemplate($template, $csvRow, $mappings, $template['name'] ?? 'Test PDF');
} catch (Throwable $e) {
    echo "ERROR in renderTemplate: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}

$pdfSize = strlen($pdfData);
echo "📄 PDF generated: {$pdfSize} bytes\n\n";

// Verify PDF structure by parsing key markers
echo "🔎 PDF STRUCTURE ANALYSIS:\n";

// Count Pages nodes
$catalogMatches = preg_match_all('#/Catalog#', $pdfData, $m);
echo "   - /Catalog entries: {$catalogMatches} (expected: 1)\n";

$pagesNodes = preg_match_all('#/Type\s*/Pages\b#', $pdfData, $m);
echo "   - /Type /Pages entries: {$pagesNodes} (expected: 1)\n";

$pageNodes = preg_match_all('#/Type\s*/Page\b#', $pdfData, $m);
echo "   - /Type /Page entries: {$pageNodes} (expected: 2)\n";

// Extract Kids array count
$kidsMatch = [];
if (preg_match('#/Kids\s*\[\s*((?:\d+\s+0\s+R\s+)+)\]#', $pdfData, $kidsMatch)) {
    $kidsRefs = trim($kidsMatch[1]);
    $kidCount = preg_match_all('#\d+\s+0\s+R#', $kidsRefs, $rm);
    echo "   - /Kids array entries: {$kidCount} (expected: 2)\n";
    echo "   - Kids refs: {$kidsRefs}\n";
}

// Extract Count
if (preg_match('#/Count\s+(\d+)#', $pdfData, $cm)) {
    echo "   - /Count value: {$cm[1]} (expected: 2)\n";
}

// Check for MediaBox entries (one per page)
$mediaBoxCount = preg_match_all('#/MediaBox\s*\[#', $pdfData, $m);
echo "   - /MediaBox entries: {$mediaBoxCount} (expected: 2)\n";

echo "\n";

// Save PDF to disk for manual inspection
$outputPath = __DIR__ . '/test_multipage_output.pdf';
file_put_contents($outputPath, $pdfData);
echo "💾 PDF saved to: {$outputPath}\n";

if ($pageNodes === 2 && $mediaBoxCount === 2) {
    echo "\n🎉 MULTIPAGE PDF VERIFICATION PASSED: 2-page PDF generated correctly!\n";
    exit(0);
} else {
    echo "\n❌ MULTIPAGE PDF VERIFICATION FAILED: Expected 2 pages, got {$pageNodes} /Type /Page entries\n";
    exit(1);
}
