<?php

declare(strict_types=1);

/** @var array|null $initialTemplate */
/** @var bool $dbReady */
$templatePayload = json_encode($initialTemplate, JSON_UNESCAPED_SLASHES);
?>
<main class="builder-shell">
    <?php if (!$dbReady): ?>
        <section class="setup-banner">
            <strong>Database connection unavailable.</strong>
            <span>Import `database/schema.sql` and confirm `.env` values before saving templates. <?= app_xml((string) ($dbError ?? '')) ?></span>
        </section>
    <?php endif; ?>

    <section class="workspace-grid" id="builder-app">
        <aside class="side-panel left" id="left-panel">
            <section class="panel-section">
                <div class="section-head">
                    <h2>Pages</h2>
                </div>
                <div class="button-stack">
                    <button class="btn btn-secondary" type="button" id="add-page-btn">Add New Page</button>
                    <button class="btn btn-secondary" type="button" id="duplicate-page-btn" disabled>Duplicate Page</button>
                    <button class="btn btn-secondary" type="button" id="delete-page-btn" disabled>Delete Page</button>
                </div>
                <div class="page-list" id="page-list"></div>
                <div class="helper-text" style="margin-top: 8px;">Each page can have its own background, size, text, and image layers.</div>
            </section>

            <section class="panel-section">
                <div class="section-head">
                    <h2>Template</h2>
                </div>
                <label class="field">
                    <span>Template Name</span>
                    <input id="template-name" type="text" placeholder="Certificate / Voucher / Badge">
                </label>
                <label class="field">
                    <span>Letter Category (for dynamic serial number)</span>
                    <select id="template-category">
                        <option value="">— No Category —</option>
                    </select>
                </label>
                <div class="helper-text" id="category-status">To use Siri Number, create a Letter Category first in Settings.</div>
                <div class="page-settings-wrap" id="page-settings-wrap">
                    <label class="field">
                        <span>Page Name</span>
                        <input id="page-name" type="text" placeholder="Page 1">
                    </label>
                    <label class="field">
                        <span>Preset Size</span>
                        <select id="canvas-size-preset">
                            <option value="custom">Custom</option>
                            <option value="a1">A1</option>
                            <option value="a2">A2</option>
                            <option value="a3">A3</option>
                            <option value="a4">A4</option>
                            <option value="a5">A5</option>
                        </select>
                    </label>
                    <div class="field-row">
                        <label class="field">
                            <span>Width</span>
                            <input id="canvas-width" type="number" min="320" value="1200">
                        </label>
                        <label class="field">
                            <span>Height</span>
                            <input id="canvas-height" type="number" min="200" value="675">
                        </label>
                    </div>
                    <div class="helper-text">Paper presets use portrait A-series proportions and auto-fill the canvas size for the selected page.</div>
                    <label class="field">
                        <span>Page Background</span>
                        <input id="background-upload" type="file" accept="image/*">
                    </label>
                    <div class="helper-text" id="background-status">Upload a base template or background image for the selected page.</div>
                </div>
            </section>

            <section class="panel-section">
                <div class="section-head">
                    <h2>Layers</h2>
                </div>
                <div class="button-stack">
                    <button class="btn btn-secondary" type="button" id="add-static-text">Add Fixed Text</button>
                    <button class="btn btn-secondary" type="button" id="add-static-image">Add Fixed Image</button>
                    <button class="btn btn-secondary" type="button" id="add-dynamic-text">Add Dynamic Text</button>
                    <button class="btn btn-secondary" type="button" id="add-date-text">Add Date</button>
                    <button class="btn btn-secondary" type="button" id="add-serial-text">Add Siri Number - Dynamic</button>
                    <button class="btn btn-secondary" type="button" id="add-dynamic-image">Add Dynamic Image</button>
                </div>
                <div class="layer-list" id="layer-list"></div>
            </section>

            <section class="panel-section">
                <div class="email-template-card">
                    <div class="section-head">
                        <h2>Email Template</h2>
                    </div>
                    <div class="helper-text" id="email-template-summary">No email template yet. Add a subject and message for batch email sending.</div>
                    <div class="field-row" style="margin-top: 10px;">
                        <button class="btn btn-secondary" id="edit-email-template-btn" type="button">Add Email Template</button>
                    </div>
                </div>
                <div class="email-template-card">
                    <div class="section-head">
                        <h2>WhatsApp Template</h2>
                    </div>
                    <div class="helper-text" id="whatsapp-template-summary">No WhatsApp template yet. Add a message for batch WhatsApp sending.</div>
                    <div class="field-row" style="margin-top: 10px;">
                        <button class="btn btn-secondary" id="edit-whatsapp-template-btn" type="button">Add WhatsApp Template</button>
                    </div>
                </div>
            </section>

            <section class="panel-section">
                <div class="section-head">
                    <h2>Email attachments</h2>
                </div>
                <p class="helper-text">Attach extra PDF files (terms, brochures, statements, etc.) to send with every generated email. Unlimited.</p>
                <div class="field-row" style="margin-top: 10px;">
                    <label class="btn btn-secondary" for="attachment-upload">Add PDF attachment</label>
                    <input id="attachment-upload" type="file" accept="application/pdf,.pdf" hidden>
                </div>
                <div class="helper-text" id="attachment-status" style="margin-top: 8px;"></div>
                <div class="layer-list" id="attachment-list" style="margin-top: 12px;"></div>
            </section>

            <section class="panel-section">
                <div class="section-head">
                    <h2>CSV Mapping Guide</h2>
                </div>
                <div class="mapping-guide-list">
                    <div class="empty-card"><strong>1.</strong> Add a Dynamic Text or Dynamic Image layer.</div>
                    <div class="empty-card"><strong>2.</strong> Set a unique Placeholder Key such as <code>first_name</code> or <code>invoice_no</code>.</div>
                    <div class="empty-card"><strong>3.</strong> In Batch Create & Send, map that Placeholder Key to a CSV column with the same data.</div>
                    <div class="empty-card"><strong>Date.</strong> Use <code>Add Date</code> to insert the document sent date automatically in <code>DD-MM-YYYY</code> format. No CSV mapping needed.</div>
                    <div class="empty-card"><strong>Tip.</strong> Use short, clear keys and avoid duplicates so each field maps correctly.</div>
                </div>
            </section>
        </aside>

        <section class="canvas-column">
            <div class="canvas-toolbar">
                <div class="workspace-actions builder-toolbar-actions">
                    <button class="btn btn-secondary" id="use-sample-template-btn" type="button">Use Sample Letter</button>
                    <button class="btn btn-primary" id="save-template-btn" type="button">Save Template</button>
                </div>
                <div class="mode-switch">
                    <button class="mode-chip is-active" data-mode="edit" type="button">Edit</button>
                    <button class="mode-chip" data-mode="preview" type="button">Preview</button>
                </div>
                <div class="zoom-controls" role="group" aria-label="Canvas zoom">
                    <button class="zoom-btn" type="button" id="zoom-out-btn" title="Zoom out" aria-label="Zoom out">&minus;</button>
                    <div class="canvas-fit-meta" id="canvas-fit-meta">100%</div>
                    <button class="zoom-btn" type="button" id="zoom-in-btn" title="Zoom in" aria-label="Zoom in">+</button>
                    <button class="zoom-btn ghost" type="button" id="zoom-reset-btn" title="Reset zoom" aria-label="Reset zoom">Reset</button>
                </div>
                <div class="preview-controls">
                    <label class="field inline">
                        <span>Row</span>
                        <input id="preview-row" type="number" min="1" value="1">
                    </label>
                    <button class="btn btn-secondary" id="preview-render-btn" type="button">Render Preview</button>
                </div>
            </div>

            <div class="canvas-stage-wrap">
                <div class="canvas-stage" id="canvas-stage">
                    <div class="canvas-viewport" id="canvas-viewport">
                        <div class="template-surface" id="template-surface"></div>
                        <img class="preview-surface hidden" id="preview-surface" alt="Generated preview">
                    </div>
                </div>
            </div>

            <div class="status-rail">
                <div id="status-message">Ready to design a template.</div>
            </div>
        </section>

        <aside class="side-panel right" id="right-panel">
            <section class="panel-section inspector-section">
                <div class="section-head">
                    <h2>Selected Layer</h2>
                </div>
                <div class="helper-text" id="selection-state">Select a layer to edit its formatting and placement.</div>
                <div class="layer-toolbar">
                    <button class="btn btn-danger" id="remove-layer-btn" type="button" disabled>Remove Layer</button>
                </div>
                <label class="field">
                    <span>Label</span>
                    <input id="layer-label" type="text">
                </label>
                <label class="field">
                    <span>Placeholder Key</span>
                    <input id="layer-placeholder" type="text" placeholder="first_name">
                </label>
                <label class="field">
                    <span>Text Content</span>
                    <textarea id="layer-text" rows="3"></textarea>
                </label>
                <label class="field">
                    <span>Layer Image</span>
                    <input id="layer-image-upload" type="file" accept="image/*">
                </label>
                <div class="field-row">
                    <label class="field">
                        <span>X</span>
                        <input id="layer-x" type="number">
                    </label>
                    <label class="field">
                        <span>Y</span>
                        <input id="layer-y" type="number">
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span>Width</span>
                        <input id="layer-width" type="number">
                    </label>
                    <label class="field">
                        <span>Height</span>
                        <input id="layer-height" type="number">
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span>Rotation</span>
                        <input id="layer-rotation" type="number">
                    </label>
                    <label class="field">
                        <span>Opacity</span>
                        <input id="layer-opacity" type="number" min="0" max="1" step="0.1">
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span>Font Size</span>
                        <input id="layer-font-size" type="number" min="8" value="32">
                    </label>
                    <label class="field">
                        <span>Weight</span>
                        <select id="layer-font-weight">
                            <option value="400">400</option>
                            <option value="500">500</option>
                            <option value="700" selected>700</option>
                            <option value="800">800</option>
                        </select>
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span>Font Family</span>
                        <input id="layer-font-family" type="text" value="Helvetica, Arial, sans-serif">
                    </label>
                    <label class="field">
                        <span>Color</span>
                        <input id="layer-color" type="color" value="#ffffff">
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span>Align</span>
                        <select id="layer-align">
                            <option value="left">Left</option>
                            <option value="center">Center</option>
                            <option value="right">Right</option>
                        </select>
                    </label>
                    <label class="field">
                        <span>Letter Spacing</span>
                        <input id="layer-letter-spacing" type="number" step="0.1" value="0">
                    </label>
                </div>
            </section>
        </aside>
    </section>
</main>

<div class="modal-shell hidden" id="email-template-modal" aria-hidden="true">
    <div class="modal-backdrop" data-close-email-modal></div>
    <div class="modal-card modal-card-lg" role="dialog" aria-modal="true" aria-labelledby="email-template-title">
        <div class="modal-head">
            <h2 id="email-template-title">Template Email Editor</h2>
            <button class="modal-close" type="button" aria-label="Close" data-close-email-modal>&times;</button>
        </div>

        <label class="field">
            <span>Subject</span>
            <input id="email-template-subject" type="text" placeholder="Your generated document from PMDIUC STGEN">
        </label>

        <div class="field">
            <span>Body</span>
            <div class="editor-toolbar" id="email-editor-toolbar">
                <button type="button" class="btn btn-ghost btn-sm" data-editor-action="bold"><strong>B</strong></button>
                <button type="button" class="btn btn-ghost btn-sm" data-editor-action="italic"><em>I</em></button>
                <button type="button" class="btn btn-ghost btn-sm" data-editor-action="underline"><u>U</u></button>
                <button type="button" class="btn btn-ghost btn-sm" data-editor-action="insertUnorderedList">List</button>
                <button type="button" class="btn btn-ghost btn-sm" data-editor-action="createLink">Link</button>
                <button type="button" class="btn btn-ghost btn-sm" data-editor-action="removeFormat">Clear</button>
            </div>
            <div id="email-template-body" class="rich-editor" contenteditable="true" spellcheck="true"></div>
            <div class="helper-text">HTML formatting is supported. This saved template will load automatically in Batch Create & Send.</div>
        </div>

        <div class="modal-actions">
            <button class="btn btn-secondary" id="cancel-email-template-btn" type="button" data-close-email-modal>Cancel</button>
            <button class="btn btn-primary" id="save-email-template-btn" type="button">Use This Email Template</button>
        </div>
    </div>
</div>

<div class="modal-shell hidden" id="whatsapp-template-modal" aria-hidden="true">
    <div class="modal-backdrop" data-close-whatsapp-modal></div>
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="whatsapp-template-title">
        <div class="modal-head">
            <h2 id="whatsapp-template-title">Template WhatsApp Editor</h2>
            <button class="modal-close" type="button" aria-label="Close" data-close-whatsapp-modal>&times;</button>
        </div>

        <label class="field">
            <span>Message</span>
            <textarea id="whatsapp-template-body" rows="10" placeholder="Hello {{first_name}}, your document from PMDIUC STGEN is ready."></textarea>
        </label>
        <div class="helper-text">Use placeholders like <code>{{first_name}}</code>, <code>{{reference_no}}</code>, or <code>{{output_url}}</code>.</div>

        <div class="modal-actions">
            <button class="btn btn-secondary" type="button" data-close-whatsapp-modal>Cancel</button>
            <button class="btn btn-primary" id="save-whatsapp-template-btn" type="button">Use This WhatsApp Template</button>
        </div>
    </div>
</div>

<script>
window.STGEN_INITIAL_STATE = {
    template: <?= $templatePayload ?: 'null' ?>,
    baseUrl: <?= json_encode(app_base_url(), JSON_UNESCAPED_SLASHES) ?>,
    entryUrl: <?= json_encode(app_entry_url(), JSON_UNESCAPED_SLASHES) ?>,
    dbReady: <?= json_encode((bool) $dbReady) ?>,
};
</script>
<script src="<?= app_asset('assets/js/builder.js') ?>"></script>
