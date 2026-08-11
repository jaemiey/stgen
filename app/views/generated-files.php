<?php

declare(strict_types=1);

/** @var array $generatedOutputs */
/** @var array $generatedCategories */
/** @var array $generatedPagination */
/** @var int $selectedGeneratedCategory */
/** @var string $generatedSearch */
/** @var bool $dbReady */
$generatedOutputs = $generatedOutputs ?? [];
$generatedCategories = $generatedCategories ?? [];
$generatedPagination = $generatedPagination ?? [];
$selectedGeneratedCategory = (int) ($selectedGeneratedCategory ?? 0);
$generatedSearch = trim((string) ($generatedSearch ?? ''));
$groupedOutputs = [];

foreach ($generatedOutputs as $output) {
    $templateId = (int) ($output['template_id'] ?? 0);
    $groupKey = $templateId > 0 ? (string) $templateId : ('template-' . md5((string) ($output['template_name'] ?? '')));

    if (!isset($groupedOutputs[$groupKey])) {
        $groupedOutputs[$groupKey] = [
            'template_id' => $templateId,
            'template_name' => (string) ($output['template_name'] ?? 'Untitled Template'),
            'outputs' => [],
        ];
    }

    $output['file_url'] = !empty($output['output_path'])
        ? app_entry_url() . '?asset=' . rawurlencode((string) $output['output_path'])
        : '';
    $groupedOutputs[$groupKey]['outputs'][] = $output;
}

$templateCount = count($groupedOutputs);
$fileCount = count($generatedOutputs);
$currentPage = max(1, (int) ($generatedPagination['page'] ?? 1));
$totalPages = max(1, (int) ($generatedPagination['total_pages'] ?? 1));
$totalItems = max(0, (int) ($generatedPagination['total_items'] ?? $fileCount));
$startItem = $totalItems > 0 ? (($currentPage - 1) * (int) ($generatedPagination['per_page'] ?? $fileCount)) + 1 : 0;
$endItem = $totalItems > 0 ? min($totalItems, $startItem + $fileCount - 1) : 0;
$pageWindowStart = max(1, $currentPage - 2);
$pageWindowEnd = min($totalPages, $currentPage + 2);
$buildGeneratedFilesUrl = static function (int $pageNumber = 1) use ($selectedGeneratedCategory, $generatedSearch): string {
    $query = ['page' => max(1, $pageNumber)];
    if ($selectedGeneratedCategory > 0) {
        $query['category'] = $selectedGeneratedCategory;
    }
    if ($generatedSearch !== '') {
        $query['search'] = $generatedSearch;
    }

    return app_url('/generated-files?' . http_build_query($query));
};
?>
<main class="dashboard-shell">
    <?php if (!$dbReady): ?>
        <section class="setup-banner">
            <strong>Database setup required.</strong>
            <span>Import `database/schema.sql`, check `.env`, then refresh. <?= app_xml((string) ($dbError ?? '')) ?></span>
        </section>
    <?php endif; ?>

    <section class="stats-grid">
        <article class="stat-card">
            <span>Templates On This Page</span>
            <strong><?= $templateCount ?></strong>
        </article>
        <article class="stat-card">
            <span>Files On This Page</span>
            <strong><?= $fileCount ?></strong>
        </article>
        <article class="stat-card">
            <span>No. Of Categories</span>
            <strong><?= $templateCount ?></strong>
        </article>
    </section>

    <section class="panel generated-filter-panel">
        <div class="panel-head">
            <h2>Category Filter</h2>
        </div>
        <form class="generated-filter-form" method="get" action="<?= app_entry_url() ?>">
            <input type="hidden" name="route" value="/generated-files">
            <label class="field">
                <span>Template Category</span>
                <select name="category">
                    <option value="0">All Categories</option>
                    <?php foreach ($generatedCategories as $category): ?>
                        <?php $categoryId = (int) ($category['template_id'] ?? 0); ?>
                        <option value="<?= $categoryId ?>" <?= $selectedGeneratedCategory === $categoryId ? 'selected' : '' ?>>
                            <?= app_xml((string) ($category['template_name'] ?? 'Untitled Template')) ?> (<?= (int) ($category['file_count'] ?? 0) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span>Document Name Search</span>
                <input type="search" name="search" value="<?= app_xml($generatedSearch) ?>" placeholder="Search document name">
            </label>
            <div class="generated-filter-actions">
                <button class="btn btn-secondary" type="submit">Apply Filter</button>
                <?php if ($selectedGeneratedCategory > 0 || $generatedSearch !== ''): ?>
                    <a class="btn btn-ghost" href="<?= app_url('/generated-files') ?>">Clear Filter</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <?php if ($totalItems > 0): ?>
        <section class="panel generated-pagination-panel">
            <div class="generated-pagination-summary">
                Showing <?= $startItem ?>-<?= $endItem ?> of <?= $totalItems ?> generated file(s)
                <?= $selectedGeneratedCategory > 0 ? ' in the selected category' : ', grouped by template' ?>
                <?= $generatedSearch !== '' ? ' matching "' . app_xml($generatedSearch) . '"' : '' ?>.
            </div>
            <?php if ($totalPages > 1): ?>
                <div class="generated-pagination-links">
                    <?php if ($currentPage > 1): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= $buildGeneratedFilesUrl($currentPage - 1) ?>">Previous</a>
                    <?php endif; ?>

                    <?php for ($pageNumber = $pageWindowStart; $pageNumber <= $pageWindowEnd; $pageNumber++): ?>
                        <a class="btn btn-sm <?= $pageNumber === $currentPage ? '' : 'btn-ghost' ?>" href="<?= $buildGeneratedFilesUrl($pageNumber) ?>">
                            <?= $pageNumber ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($currentPage < $totalPages): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= $buildGeneratedFilesUrl($currentPage + 1) ?>">Next</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="generated-groups">
        <?php if ($groupedOutputs): ?>
            <?php foreach ($groupedOutputs as $group): ?>
                <article class="panel generated-group-panel">
                    <div class="panel-head">
                        <h2><?= app_xml((string) $group['template_name']) ?></h2>
                        <div class="panel-head-actions">
                            <?php if (!empty($group['template_id'])): ?>
                                <a class="btn btn-secondary btn-sm" href="<?= app_url('/templates/' . (int) $group['template_id']) ?>">Edit Template</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="helper-text" style="margin-bottom: 10px;"><?= count($group['outputs']) ?> generated file(s) on this page under this template.</div>

                    <div class="output-list">
                        <?php foreach ($group['outputs'] as $output): ?>
                            <div class="output-card generated-output-row">
                                <div class="output-meta generated-output-meta">
                                    <strong><?= app_xml((string) ($output['output_filename'] ?? 'document.pdf')) ?></strong>
                                    <div class="generated-output-summary">
                                        <span>Batch: <?= app_xml((string) ($output['job_name'] ?? 'Saved Job')) ?></span>
                                        <span>Row <?= (int) (($output['row_index'] ?? 0) + 1) ?></span>
                                        <?php if (!empty($output['created_at'])): ?>
                                            <span><?= app_xml((string) $output['created_at']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="panel-head-actions generated-output-actions">
                                    <?php if (!empty($output['job_id'])): ?>
                                        <a class="btn btn-ghost btn-sm" href="<?= app_url('/jobs/' . (int) $output['job_id']) ?>">View Batch</a>
                                    <?php endif; ?>
                                    <?php if (!empty($output['file_url'])): ?>
                                        <a class="btn btn-secondary btn-sm" href="<?= app_xml((string) $output['file_url']) ?>" target="_blank">Open File</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <article class="panel">
                <div class="empty-card">No generated files yet. Create a batch, generate outputs, then they will appear here grouped by template.</div>
            </article>
        <?php endif; ?>
    </section>

    <?php if ($totalItems > 0 && $totalPages > 1): ?>
        <section class="panel generated-pagination-panel">
            <div class="generated-pagination-summary">
                Page <?= $currentPage ?> of <?= $totalPages ?>
            </div>
            <div class="generated-pagination-links">
                <?php if ($currentPage > 1): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= $buildGeneratedFilesUrl($currentPage - 1) ?>">Previous</a>
                <?php endif; ?>
                <?php if ($currentPage < $totalPages): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= $buildGeneratedFilesUrl($currentPage + 1) ?>">Next</a>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</main>
