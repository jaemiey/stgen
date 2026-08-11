<?php

declare(strict_types=1);

/** @var array $templates */
/** @var bool $dbReady */
$templatesPayload = json_encode($templates ?? [], JSON_UNESCAPED_SLASHES);
?>
<main class="dashboard-shell">
    <?php if (!$dbReady): ?>
        <section class="setup-banner">
            <strong>Database setup required.</strong>
            <span>Import `database/schema.sql`, check `.env`, then refresh. <?= app_xml((string) ($dbError ?? '')) ?></span>
        </section>
    <?php endif; ?>

    <section class="templates-toolbar">
        <label class="field inline search-field">
            <span class="visually-hidden">Search templates</span>
            <input id="templates-search" type="search" placeholder="Search by name...">
        </label>
        <span class="helper-text" id="templates-count"></span>
        <div class="templates-toolbar-actions">
            <a class="btn btn-secondary btn-sm" href="<?= app_url('/templates/new?sample=letter') ?>">Use Sample</a>
            <a class="btn btn-primary btn-sm" href="<?= app_url('/templates/new') ?>">New Template</a>
        </div>
    </section>

    <section class="templates-grid" id="templates-grid">
        <?php if (!empty($templates)): ?>
            <?php foreach ($templates as $template): ?>
                <?php
                $tid = (int) $template['id'];
                $tname = (string) ($template['name'] ?? 'Untitled');
                $width = (int) ($template['canvas_width'] ?? 1200);
                $height = (int) ($template['canvas_height'] ?? 675);
                $layerCount = count($template['layers'] ?? []);
                $attachmentCount = count($template['attachments'] ?? []);
                $hasBackground = !empty($template['background_path']);
                $updated = (string) ($template['updated_at'] ?? '');
                $editUrl = app_url('/templates/' . $tid);
                $thumbUrl = $hasBackground
                    ? app_entry_url() . '?asset=' . rawurlencode((string) $template['background_path'])
                    : '';
                ?>
                <article class="template-card" data-template-id="<?= $tid ?>" data-template-name="<?= app_xml($tname) ?>">
                    <a class="template-card-preview" href="<?= $editUrl ?>" style="background-image: <?= $thumbUrl ? 'url(' . $thumbUrl . ')' : 'none' ?>;">
                        <?php if (!$hasBackground): ?>
                            <span class="template-card-preview-empty">No background</span>
                        <?php endif; ?>
                        <span class="template-card-dims"><?= $width ?> x <?= $height ?></span>
                    </a>
                    <div class="template-card-body">
                        <h3 class="template-card-name" data-name-target><?= app_xml($tname) ?></h3>
                        <div class="template-card-meta">
                            <span><?= $layerCount ?> layer<?= $layerCount === 1 ? '' : 's' ?></span>
                            <span><?= $attachmentCount ?> attachment<?= $attachmentCount === 1 ? '' : 's' ?></span>
                            <span title="<?= app_xml($updated) ?>"><?= app_xml($updated) ?></span>
                        </div>
                        <div class="template-card-actions">
                            <a class="btn btn-primary btn-sm" href="<?= $editUrl ?>">Edit</a>
                            <button class="btn btn-secondary btn-sm" type="button" data-action="duplicate" data-template-id="<?= $tid ?>">Duplicate</button>
                            <button class="btn btn-secondary btn-sm" type="button" data-action="rename" data-template-id="<?= $tid ?>">Rename</button>
                            <button class="btn btn-danger btn-sm" type="button" data-action="delete" data-template-id="<?= $tid ?>">Delete</button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-card empty-card-wide">No templates yet. Create your first one with the New Template button above.</div>
        <?php endif; ?>
    </section>
</main>

<script>
window.STGEN_TEMPLATES_STATE = {
    templates: <?= $templatesPayload ?: '[]' ?>,
    entryUrl: <?= json_encode(app_entry_url(), JSON_UNESCAPED_SLASHES) ?>,
    listUrl: <?= json_encode(app_url('/templates'), JSON_UNESCAPED_SLASHES) ?>,
};
</script>
<script src="<?= app_asset('assets/js/templates.js') ?>"></script>
