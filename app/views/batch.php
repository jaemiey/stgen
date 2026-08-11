<?php

declare(strict_types=1);

/** @var bool $dbReady */
/** @var array|null $initialJob */
/** @var array $deliverySettings */
$templatesPayload = json_encode($templates ?? [], JSON_UNESCAPED_SLASHES);
$jobsPayload = json_encode($jobs ?? [], JSON_UNESCAPED_SLASHES);
$initialJobPayload = json_encode($initialJob ?? null, JSON_UNESCAPED_SLASHES);
?>
<main class="dashboard-shell">
    <?php if (!$dbReady): ?>
        <section class="setup-banner">
            <strong>Database setup required.</strong>
            <span>Import `database/schema.sql`, check `.env`, then refresh. <?= app_xml((string) ($dbError ?? '')) ?></span>
        </section>
    <?php endif; ?>

    <section class="panel batch-flow-guide">
        <div class="panel-head">
            <h2>Create & Send Flow</h2>
        </div>
        <div class="flow-guide-grid">
            <div class="empty-card"><strong>1.</strong> Choose a saved template that already has placeholder keys.</div>
            <div class="empty-card"><strong>2.</strong> Upload a CSV, then map each placeholder key to a CSV column.</div>
            <div class="empty-card"><strong>3.</strong> Save the batch, generate PDFs, then send by email, WhatsApp, or both based on Settings.</div>
        </div>
    </section>

    <section class="batch-grid">
        <article class="panel">
            <div class="panel-head">
                <h2>Batch Setup</h2>
            </div>

            <label class="field">
                <span>Saved Template</span>
                <select id="batch-template-select">
                    <option value="">Select a template</option>
                </select>
            </label>

            <div class="template-summary" id="batch-template-summary">
                Pick a saved template to load its placeholders and output size.
            </div>

            <label class="field">
                <span>Upload CSV</span>
                <input id="batch-csv-upload" type="file" accept=".csv,text/csv">
            </label>
            <div class="workspace-actions" style="margin-top: 10px;">
                <a class="btn btn-secondary" href="<?= app_url('/api/samples/letter-csv') ?>">Download Sample CSV</a>
            </div>

            <div class="sample-table-wrap">
                <table class="sample-table" id="batch-sample-table"></table>
            </div>

            <label class="field">
                <span>Email Column</span>
                <select id="batch-email-column">
                    <option value="">Select email column</option>
                </select>
            </label>

            <label class="field" id="batch-whatsapp-column-wrap">
                <span>Phone Number Column</span>
                <select id="batch-whatsapp-column">
                    <option value="">Select phone number column</option>
                </select>
            </label>
            <div class="helper-text" id="batch-whatsapp-column-help">This selected phone number column is used for the internal WhatsApp payload mapping.</div>

            <div class="mapping-list" id="batch-mapping-list"></div>

            <section class="email-composer-card" id="batch-whatsapp-composer">
                <div class="section-head">
                    <h2>WhatsApp Composer</h2>
                </div>
                <div class="helper-text" id="batch-whatsapp-template-meta">Select a template to load its saved WhatsApp message.</div>
                <label class="field">
                    <span>WhatsApp Message</span>
                    <textarea id="batch-whatsapp-body" rows="8" placeholder="Hello {{first_name}}, your document is ready."></textarea>
                </label>
                <div class="helper-text">You can use placeholders and <code>{{output_url}}</code> to include a generated file link.</div>
            </section>

            <div class="button-stack batch-action-stack">
                <button class="btn btn-primary" id="batch-create-job" type="button">Save Batch Job</button>
                <button class="btn btn-secondary" id="batch-generate-job" type="button">Generate Outputs</button>
                <button class="btn btn-danger" id="batch-email-job" type="button">Send Now (Email)</button>
                <button class="btn btn-danger" id="batch-whatsapp-job" type="button">Send Now (WhatsApp)</button>
            </div>
        </article>

        <article class="panel panel-large">
            <div class="panel-head">
                <h2>Preview & Outputs</h2>
            </div>

            <div class="preview-controls">
                <label class="field inline">
                    <span>Row</span>
                    <input id="batch-preview-row" type="number" min="1" value="1">
                </label>
                <button class="btn btn-secondary" id="batch-preview-btn" type="button">Render Preview</button>
            </div>

            <div class="batch-preview-stage">
                <img class="batch-preview-image hidden" id="batch-preview-image" alt="Batch preview">
                <div class="empty-card" id="batch-preview-empty">Choose a template, then click Render Preview even before uploading CSV data.</div>
            </div>

            <div class="section-head">
                <h2>Generated Outputs</h2>
            </div>
            <div class="output-list" id="batch-output-list">
                <div class="empty-card">Generated files will appear here after batch output creation.</div>
            </div>
        </article>
    </section>
</main>

<script>
window.STGEN_BATCH_STATE = {
    templates: <?= $templatesPayload ?: '[]' ?>,
    jobs: <?= $jobsPayload ?: '[]' ?>,
    initialJob: <?= $initialJobPayload ?: 'null' ?>,
    deliverySettings: <?= json_encode($deliverySettings ?? [], JSON_UNESCAPED_SLASHES) ?>,
    entryUrl: <?= json_encode(app_entry_url(), JSON_UNESCAPED_SLASHES) ?>,
};
</script>
<script src="<?= app_asset('assets/js/batch.js') ?>"></script>
