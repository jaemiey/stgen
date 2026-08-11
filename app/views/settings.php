<?php

declare(strict_types=1);

/** @var bool $dbReady */
/** @var array $deliverySettings */
?>
<main class="dashboard-shell">
    <?php if (!$dbReady): ?>
        <section class="setup-banner">
            <strong>Database setup required.</strong>
            <span>Import `database/schema.sql`, check `.env`, then refresh. <?= app_xml((string) ($dbError ?? '')) ?></span>
        </section>
    <?php endif; ?>

    <section class="settings-grid">
        <aside class="panel settings-sidebar">
            <div class="panel-head">
                <h2>Settings</h2>
            </div>
            <div class="settings-tab-list" role="tablist" aria-label="Settings tabs">
                <button class="settings-tab is-active" type="button" role="tab" aria-selected="true" data-settings-tab="smtp">SMTP</button>
                <button class="settings-tab" type="button" role="tab" aria-selected="false" data-settings-tab="whatsapp">WhatsApp</button>
                <button class="settings-tab" type="button" role="tab" aria-selected="false" data-settings-tab="categories">Letter Categories</button>
            </div>
            <div class="helper-text" id="settings-status">Loading delivery settings...</div>
            <div class="helper-text">Configure email, WhatsApp, or both from inside the app.</div>
        </aside>

        <section class="panel panel-large settings-panel">
            <div class="settings-pane is-active" data-settings-pane="smtp">
                <div class="panel-head">
                    <h2>SMTP Settings</h2>
                </div>

                <div class="mapping-guide-list" style="margin-bottom: 16px;">
                    <div class="empty-card"><strong>1.</strong> Choose whether Batch should send by email, WhatsApp, or both.</div>
                    <div class="empty-card"><strong>2.</strong> Fill in SMTP details for email sending.</div>
                    <div class="empty-card"><strong>3.</strong> Save the SMTP settings, then run a test email.</div>
                </div>

                <div class="settings-form-grid">
                    <label class="field field-span-2">
                        <span>Delivery Mode</span>
                        <select id="delivery-mode">
                            <option value="email">Email only</option>
                            <option value="whatsapp">WhatsApp only</option>
                            <option value="both">Email and WhatsApp</option>
                        </select>
                    </label>

                    <label class="field">
                        <span>SMTP Host</span>
                        <input id="smtp-host" type="text" placeholder="smtp.gmail.com">
                    </label>

                    <label class="field">
                        <span>SMTP Port</span>
                        <input id="smtp-port" type="number" min="1" placeholder="587">
                    </label>

                    <label class="field">
                        <span>Encryption</span>
                        <select id="smtp-encryption">
                            <option value="tls">TLS</option>
                            <option value="ssl">SSL</option>
                            <option value="none">None</option>
                        </select>
                    </label>

                    <label class="field">
                        <span>SMTP Username</span>
                        <input id="smtp-username" type="text" placeholder="your-email@example.com">
                    </label>

                    <label class="field">
                        <span>SMTP Password</span>
                        <input id="smtp-password" type="password" placeholder="App password or SMTP password">
                    </label>

                    <label class="field">
                        <span>From Email</span>
                        <input id="smtp-from-email" type="email" placeholder="noreply@example.com">
                    </label>

                    <label class="field field-span-2">
                        <span>From Name</span>
                        <input id="smtp-from-name" type="text" placeholder="PMDIUC STGEN">
                    </label>
                </div>

                <div class="workspace-actions" style="margin-top: 18px;">
                    <button class="btn btn-primary" id="smtp-save-btn" type="button">Save Delivery Settings</button>
                </div>

                <div class="panel" style="margin-top: 20px;">
                    <div class="panel-head">
                        <h2>Test Send Email</h2>
                    </div>
                    <div class="helper-text">Send a test email using the saved SMTP setup.</div>
                    <div class="settings-form-grid" style="margin-top: 14px;">
                        <label class="field field-span-2">
                            <span>Test Recipient Email</span>
                            <input id="smtp-test-email" type="email" placeholder="recipient@example.com">
                        </label>
                    </div>
                    <div class="workspace-actions" style="margin-top: 16px;">
                        <button class="btn btn-secondary" id="smtp-test-btn" type="button">Send Test Email</button>
                    </div>
                </div>
            </div>

            <div class="settings-pane" data-settings-pane="whatsapp">
                <div class="panel-head">
                    <h2>WhatsApp Settings</h2>
                </div>

                <div class="mapping-guide-list" style="margin-bottom: 16px;">
                    <div class="empty-card"><strong>1.</strong> Fill in device ID, token, and endpoint.</div>
                    <div class="empty-card"><strong>2.</strong> Save the WhatsApp settings.</div>
                    <div class="empty-card"><strong>3.</strong> Send a WhatsApp test message using the saved setup.</div>
                </div>

                <div class="helper-text">These values are used when delivery mode includes WhatsApp. Message mapping is handled internally during sending.</div>
                <div class="settings-form-grid" style="margin-top: 14px;">
                    <label class="field">
                        <span>Device ID</span>
                        <input id="whatsapp-device-id" type="text" placeholder="dev_c8854cd92cfd">
                    </label>
                    <label class="field">
                        <span>API Token</span>
                        <input id="whatsapp-token" type="text" placeholder="tk_42858483883ad9634ec050789f3c">
                    </label>
                    <label class="field field-span-2">
                        <span>Endpoint URL (POST)</span>
                        <input id="whatsapp-endpoint" type="url" placeholder="https://upnow.live/gerilabot/api.php">
                    </label>
                </div>
                <div class="helper-text" style="margin-top: 12px;">The app now builds the WhatsApp request payload internally from the selected template message, recipient phone, output URL, and filename.</div>

                <div class="workspace-actions" style="margin-top: 18px;">
                    <button class="btn btn-primary" id="whatsapp-save-btn" type="button">Save WhatsApp Settings</button>
                </div>

                <div class="panel" style="margin-top: 20px;">
                    <div class="panel-head">
                        <h2>Test Send WhatsApp</h2>
                    </div>
                    <div class="helper-text">Send a test WhatsApp message using the saved WhatsApp setup.</div>
                    <div class="settings-form-grid" style="margin-top: 14px;">
                        <label class="field">
                            <span>Test Phone Number</span>
                            <input id="whatsapp-test-phone" type="text" placeholder="60123456789">
                        </label>
                        <label class="field field-span-2">
                            <span>Test Message</span>
                            <textarea id="whatsapp-test-message" rows="5" placeholder="This is a WhatsApp test message from PMDIUC STGEN."></textarea>
                        </label>
                    </div>
                    <div class="workspace-actions" style="margin-top: 16px;">
                        <button class="btn btn-secondary" id="whatsapp-test-btn" type="button">Send Test WhatsApp</button>
                    </div>
                </div>
            </div>

            <div class="settings-pane" data-settings-pane="categories">
                <div class="panel-head">
                    <h2>Letter Categories &amp; Starting Numbers</h2>
                </div>
                <div class="mapping-guide-list" style="margin-bottom: 16px;">
                    <div class="empty-card"><strong>1.</strong> Create a letter category and set its starting number.</div>
                    <div class="empty-card"><strong>2.</strong> Assign the category to a template in the Builder.</div>
                    <div class="empty-card"><strong>3.</strong> Add a "Siri Number - Dynamic" layer. Each generated letter increments by 1.</div>
                </div>

                <div class="panel" style="margin-bottom: 18px;">
                    <div class="panel-head">
                        <h3 id="category-form-title">Add New Category</h3>
                    </div>
                    <div class="settings-form-grid" style="margin-top: 14px;">
                        <label class="field field-span-2">
                            <span>Category Name</span>
                            <input id="category-name" type="text" placeholder="Offer Letter, Warning Letter, Confirmation Letter...">
                        </label>
                        <label class="field">
                            <span>Starting Number</span>
                            <input id="category-starting-number" type="number" min="0" value="1">
                        </label>
                        <label class="field">
                            <span>Current Number (Optional)</span>
                            <input id="category-current-number" type="number" min="0" placeholder="Leave empty to auto">
                        </label>
                        <label class="field">
                            <span>Status</span>
                            <select id="category-status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </label>
                        <input type="hidden" id="category-edit-id" value="">
                    </div>
                    <div class="workspace-actions" style="margin-top: 16px;">
                        <button class="btn btn-primary" id="category-save-btn" type="button">Save Category</button>
                        <button class="btn btn-secondary" id="category-reset-btn" type="button">Reset Form</button>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <h3>Category List</h3>
                    </div>
                    <div class="helper-text">Categories marked Active will appear in the Builder template dropdown.</div>
                    <div id="category-list-wrap" style="margin-top: 10px;">
                        <div class="empty-card">Loading categories...</div>
                    </div>
                </div>
            </div>
        </section>
    </section>
</main>

<script>
window.STGEN_SETTINGS_STATE = {
    entryUrl: <?= json_encode(app_entry_url(), JSON_UNESCAPED_SLASHES) ?>,
    deliverySettings: <?= json_encode($deliverySettings ?? [], JSON_UNESCAPED_SLASHES) ?>,
};
</script>
<script src="<?= app_asset('assets/js/settings.js') ?>"></script>
