<?php

declare(strict_types=1);

/** @var array $jobs */
/** @var array $deliveries */
/** @var bool $dbReady */
$completedJobs = array_values(array_filter($jobs ?? [], static fn (array $job): bool => in_array((string) ($job['status'] ?? ''), ['generated', 'completed'], true)));
$failedJobs = array_values(array_filter($jobs ?? [], static fn (array $job): bool => (string) ($job['status'] ?? '') === 'failed'));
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
            <span>Saved Batch Jobs</span>
            <strong><?= count($jobs ?? []) ?></strong>
        </article>
        <article class="stat-card">
            <span>Completed Jobs</span>
            <strong><?= count($completedJobs) ?></strong>
        </article>
        <article class="stat-card">
            <span>Recent Deliveries</span>
            <strong><?= count($deliveries ?? []) ?></strong>
        </article>
    </section>

    <section class="dashboard-grid jobs-grid">
        <article class="panel panel-large">
            <div class="panel-head">
                <h2>Saved Batch Operations</h2>
                <div class="panel-head-actions">
                    <a class="btn btn-primary btn-sm" href="<?= app_url('/batch') ?>">Create Batch</a>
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
                            <small>
                                <span class="badge badge-<?= app_xml((string) ($job['status'] ?? 'draft')) ?>"><?= app_xml((string) ($job['status'] ?? 'draft')) ?></span>
                            </small>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-card">No batch jobs yet. Create one from the Batch Create & Send page.</div>
                <?php endif; ?>
            </div>
        </article>

        <article class="panel">
            <div class="panel-head">
                <h2>Recent Jobs Done</h2>
            </div>
            <div class="card-list">
                <?php if (!empty($completedJobs)): ?>
                    <?php foreach ($completedJobs as $job): ?>
                        <a class="record-card" href="<?= app_url('/jobs/' . (int) $job['id']) ?>">
                            <div>
                                <strong><?= app_xml((string) $job['name']) ?></strong>
                                <span><?= app_xml((string) ($job['template_name'] ?? 'Template')) ?></span>
                            </div>
                            <small><?= app_xml((string) ($job['status'] ?? 'generated')) ?></small>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-card">Completed jobs will appear here after output generation.</div>
                <?php endif; ?>
            </div>
        </article>

        <article class="panel">
            <div class="panel-head">
                <h2>Recent Email Activity</h2>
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
                    <div class="empty-card">Email sending history will appear here.</div>
                <?php endif; ?>
            </div>
        </article>
    </section>
</main>
