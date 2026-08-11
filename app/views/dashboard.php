<?php

declare(strict_types=1);

/** @var bool $dbReady */
$activeSection = $activeSection ?? 'overview';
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
            <span>Saved Templates</span>
            <strong><?= count($templates ?? []) ?></strong>
        </article>
        <article class="stat-card">
            <span>Batch Jobs</span>
            <strong><?= count($jobs ?? []) ?></strong>
        </article>
        <article class="stat-card">
            <span>Deliveries</span>
            <strong><?= count($deliveries ?? []) ?></strong>
        </article>
    </section>

    <section class="dashboard-grid">
        <article class="panel panel-large">
            <div class="panel-head">
                <h2>Saved Templates</h2>
                <div class="panel-head-actions">
                    <a class="btn btn-ghost" href="<?= app_url('/templates') ?>">Manage</a>
                    <a class="btn btn-ghost" href="<?= app_url('/templates/new') ?>">+ New</a>
                </div>
            </div>
            <div class="card-list">
                <?php if (!empty($templates)): ?>
                    <?php foreach ($templates as $template): ?>
                        <a class="record-card" href="<?= app_url('/templates/' . (int) $template['id']) ?>">
                            <div>
                                <strong><?= app_xml((string) $template['name']) ?></strong>
                                <span><?= (int) $template['canvas_width'] ?> x <?= (int) $template['canvas_height'] ?></span>
                            </div>
                            <small><?= app_xml((string) $template['updated_at']) ?></small>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-card">No templates yet. Start with a background image and place fixed or dynamic layers on the canvas.</div>
                <?php endif; ?>
            </div>
        </article>

        <article class="panel">
            <div class="panel-head">
                <h2>Batch Jobs</h2>
                <div class="panel-head-actions">
                    <a class="btn btn-ghost" href="<?= app_url('/jobs') ?>">View All</a>
                    <a class="btn btn-ghost" href="<?= app_url('/batch') ?>">Create</a>
                </div>
            </div>
            <div class="card-list">
                <?php if (!empty($jobs)): ?>
                    <?php foreach ($jobs as $job): ?>
                        <a class="record-card" href="<?= app_url('/jobs/' . (int) $job['id']) ?>">
                            <div>
                                <strong><?= app_xml((string) $job['name']) ?></strong>
                                <span><?= app_xml((string) ($job['template_name'] ?? 'Template')) ?></span>
                            </div>
                            <small><?= app_xml((string) $job['status']) ?></small>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-card">No jobs yet. Use the Batch Create & Send page to map CSV data to a template.</div>
                <?php endif; ?>
            </div>
        </article>

        <article class="panel">
            <div class="panel-head">
                <h2>Delivery Log</h2>
            </div>
            <div class="delivery-list">
                <?php if (!empty($deliveries)): ?>
                    <?php foreach ($deliveries as $delivery): ?>
                        <div class="delivery-row">
                            <div>
                                <strong><?= app_xml((string) $delivery['recipient_email']) ?></strong>
                                <span><?= app_xml((string) ($delivery['job_name'] ?? 'Job')) ?></span>
                            </div>
                            <span class="badge badge-<?= app_xml((string) $delivery['status']) ?>"><?= app_xml((string) $delivery['status']) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-card">SMTP history will appear here after you send generated documents.</div>
                <?php endif; ?>
            </div>
        </article>
    </section>
</main>
