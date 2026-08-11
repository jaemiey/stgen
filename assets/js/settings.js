(function () {
    const initial = window.STGEN_SETTINGS_STATE || {};
    const controls = {
        status: document.getElementById('settings-status'),
        deliveryMode: document.getElementById('delivery-mode'),
        host: document.getElementById('smtp-host'),
        port: document.getElementById('smtp-port'),
        encryption: document.getElementById('smtp-encryption'),
        username: document.getElementById('smtp-username'),
        password: document.getElementById('smtp-password'),
        fromEmail: document.getElementById('smtp-from-email'),
        fromName: document.getElementById('smtp-from-name'),
        whatsappDeviceId: document.getElementById('whatsapp-device-id'),
        whatsappToken: document.getElementById('whatsapp-token'),
        whatsappEndpoint: document.getElementById('whatsapp-endpoint'),
        testEmail: document.getElementById('smtp-test-email'),
        testPhone: document.getElementById('whatsapp-test-phone'),
        testMessage: document.getElementById('whatsapp-test-message'),
        smtpSave: document.getElementById('smtp-save-btn'),
        whatsappSave: document.getElementById('whatsapp-save-btn'),
        smtpTest: document.getElementById('smtp-test-btn'),
        whatsappTest: document.getElementById('whatsapp-test-btn'),
        tabs: document.querySelectorAll('[data-settings-tab]'),
        panes: document.querySelectorAll('[data-settings-pane]'),
        categoryName: document.getElementById('category-name'),
        categoryStartingNumber: document.getElementById('category-starting-number'),
        categoryCurrentNumber: document.getElementById('category-current-number'),
        categoryStatus: document.getElementById('category-status'),
        categoryEditId: document.getElementById('category-edit-id'),
        categoryFormTitle: document.getElementById('category-form-title'),
        categorySave: document.getElementById('category-save-btn'),
        categoryReset: document.getElementById('category-reset-btn'),
        categoryListWrap: document.getElementById('category-list-wrap'),
    };

    if (!controls.smtpSave) {
        return;
    }

    bindTabs();
    loadSmtpSettings();
    loadCategories();
    controls.smtpSave.addEventListener('click', saveDeliverySettings);
    controls.whatsappSave?.addEventListener('click', saveDeliverySettings);
    controls.smtpTest?.addEventListener('click', sendTestEmail);
    controls.whatsappTest?.addEventListener('click', sendTestWhatsapp);
    controls.categorySave?.addEventListener('click', saveCategory);
    controls.categoryReset?.addEventListener('click', resetCategoryForm);

    function bindTabs() {
        controls.tabs.forEach((tab) => {
            tab.addEventListener('click', () => {
                if (tab.disabled) {
                    return;
                }
                const target = tab.dataset.settingsTab || '';
                controls.tabs.forEach((item) => {
                    const active = item === tab;
                    item.classList.toggle('is-active', active);
                    item.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                controls.panes.forEach((pane) => {
                    pane.classList.toggle('is-active', pane.dataset.settingsPane === target);
                });
            });
        });
    }

    async function loadSmtpSettings() {
        setStatus('Loading delivery settings...');
        try {
            const response = await fetch(buildUrl('/api/settings/smtp'));
            const result = await response.json();
            if (!result.ok) {
                throw new Error(result.message || 'Unable to load delivery settings.');
            }

            controls.deliveryMode.value = result.delivery_mode || 'email';
            const smtp = result.smtp || {};
            controls.host.value = smtp.host || '';
            controls.port.value = smtp.port || '587';
            controls.encryption.value = smtp.encryption || 'tls';
            controls.username.value = smtp.username || '';
            controls.password.value = smtp.password || '';
            controls.fromEmail.value = smtp.from_email || '';
            controls.fromName.value = smtp.from_name || 'PMDIUC STGEN';
            const whatsapp = result.whatsapp || {};
            controls.whatsappDeviceId.value = whatsapp.device_id || '';
            controls.whatsappToken.value = whatsapp.token || '';
            controls.whatsappEndpoint.value = whatsapp.endpoint || 'https://upnow.live/gerilabot/api.php';
            if (controls.testEmail && !controls.testEmail.value) {
                controls.testEmail.value = smtp.from_email || '';
            }
            if (controls.testMessage && !controls.testMessage.value) {
                controls.testMessage.value = 'This is a WhatsApp test message from PMDIUC STGEN.';
            }
            setStatus('Delivery settings loaded.');
        } catch (error) {
            setStatus(error.message || 'Unable to load delivery settings.');
            toast(error.message || 'Unable to load delivery settings.', 'error');
        }
    }

    async function saveDeliverySettings(event) {
        const trigger = event?.currentTarget || null;
        toggleSaveButtons(true);
        setStatus(trigger === controls.whatsappSave ? 'Saving WhatsApp settings...' : 'Saving delivery settings...');
        try {
            const response = await fetch(buildUrl('/api/settings/smtp'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    delivery_mode: controls.deliveryMode.value,
                    host: controls.host.value.trim(),
                    port: controls.port.value.trim(),
                    encryption: controls.encryption.value,
                    username: controls.username.value.trim(),
                    password: controls.password.value,
                    from_email: controls.fromEmail.value.trim(),
                    from_name: controls.fromName.value.trim(),
                    whatsapp_device_id: controls.whatsappDeviceId.value.trim(),
                    whatsapp_token: controls.whatsappToken.value.trim(),
                    whatsapp_endpoint: controls.whatsappEndpoint.value.trim(),
                }),
            });
            const result = await response.json();
            if (!result.ok) {
                throw new Error(result.message || 'Unable to save delivery settings.');
            }
            const message = trigger === controls.whatsappSave
                ? 'WhatsApp settings saved successfully.'
                : (result.message || 'Delivery settings saved successfully.');
            setStatus(message);
            toast(message, 'success');
        } catch (error) {
            setStatus(error.message || 'Unable to save delivery settings.');
            toast(error.message || 'Unable to save delivery settings.', 'error');
        } finally {
            toggleSaveButtons(false);
        }
    }

    async function sendTestEmail() {
        const toEmail = controls.testEmail?.value.trim() || '';
        if (!toEmail) {
            const message = 'Enter a test recipient email first.';
            setStatus(message);
            toast(message, 'warning');
            return;
        }

        if (controls.smtpTest) {
            controls.smtpTest.disabled = true;
        }
        setStatus('Sending test email...');

        try {
            const response = await fetch(buildUrl('/api/settings/smtp/test'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ to_email: toEmail }),
            });
            const result = await response.json();
            if (!result.ok) {
                throw new Error(result.message || 'Unable to send test email.');
            }
            setStatus(result.message || 'Test email sent successfully.');
            toast(result.message || 'Test email sent successfully.', 'success');
        } catch (error) {
            setStatus(error.message || 'Unable to send test email.');
            toast(error.message || 'Unable to send test email.', 'error');
        } finally {
            if (controls.smtpTest) {
                controls.smtpTest.disabled = false;
            }
        }
    }

    async function sendTestWhatsapp() {
        const phone = controls.testPhone?.value.trim() || '';
        const message = controls.testMessage?.value.trim() || '';
        if (!phone) {
            setStatus('Enter a test phone number first.');
            toast('Enter a test phone number first.', 'warning');
            return;
        }
        if (!message) {
            setStatus('Enter a test WhatsApp message first.');
            toast('Enter a test WhatsApp message first.', 'warning');
            return;
        }

        if (controls.whatsappTest) {
            controls.whatsappTest.disabled = true;
        }
        setStatus('Sending test WhatsApp...');

        try {
            const response = await fetch(buildUrl('/api/settings/whatsapp/test'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    phone,
                    message,
                }),
            });
            const result = await response.json();
            if (!result.ok) {
                throw new Error(result.message || 'Unable to send test WhatsApp.');
            }
            setStatus(result.message || 'Test WhatsApp sent successfully.');
            toast(result.message || 'Test WhatsApp sent successfully.', 'success');
        } catch (error) {
            setStatus(error.message || 'Unable to send test WhatsApp.');
            toast(error.message || 'Unable to send test WhatsApp.', 'error');
        } finally {
            if (controls.whatsappTest) {
                controls.whatsappTest.disabled = false;
            }
        }
    }

    function toggleSaveButtons(disabled) {
        if (controls.smtpSave) {
            controls.smtpSave.disabled = disabled;
        }
        if (controls.whatsappSave) {
            controls.whatsappSave.disabled = disabled;
        }
    }

    function buildUrl(path) {
        const normalized = `/${String(path || '').replace(/^\/+/, '')}`;
        return `${String(initial.entryUrl || '').replace(/\/$/, '')}?route=${encodeURIComponent(normalized)}`;
    }

    function setStatus(message) {
        if (controls.status) {
            controls.status.textContent = message;
        }
    }

    function toast(message, type) {
        if (window.STGEN && typeof window.STGEN.toast === 'function') {
            window.STGEN.toast(message, type);
        }
    }

    async function loadCategories() {
        if (!controls.categoryListWrap) return;
        try {
            const res = await fetch(buildUrl('/api/letter-categories'));
            const data = await res.json();
            if (!data.ok) throw new Error(data.message || 'Failed to load categories.');
            renderCategoryList(data.categories || []);
        } catch (e) {
            if (controls.categoryListWrap) {
                controls.categoryListWrap.innerHTML = `<div class="empty-card">${escapeHtml(e.message || 'Failed to load categories.')}</div>`;
            }
            toast(e.message || 'Failed to load categories.', 'error');
        }
    }

    function renderCategoryList(categories) {
        if (!controls.categoryListWrap) return;
        if (!Array.isArray(categories) || categories.length === 0) {
            controls.categoryListWrap.innerHTML = '<div class="empty-card">No categories yet. Add your first letter category above.</div>';
            return;
        }
        const table = document.createElement('table');
        table.className = 'data-table';
        table.style.width = '100%';
        const thead = document.createElement('thead');
        thead.innerHTML = `<tr><th>Name</th><th>Starting</th><th>Current</th><th>Status</th><th style="width:160px">Actions</th></tr>`;
        const tbody = document.createElement('tbody');
        categories.forEach((cat) => {
            const tr = document.createElement('tr');
            const starting = cat.starting_number ?? 1;
            const current = cat.current_number === null || cat.current_number === '' ? '—' : String(cat.current_number);
            const statusBadge = (cat.status === 'active')
                ? '<span class="badge badge-ok">Active</span>'
                : '<span class="badge badge-warn">Inactive</span>';
            tr.innerHTML = `
                <td><strong>${escapeHtml(String(cat.name || ''))}</strong></td>
                <td>${escapeHtml(String(starting))}</td>
                <td>${escapeHtml(current)}</td>
                <td>${statusBadge}</td>
                <td>
                    <button type="button" class="btn btn-secondary btn-small" data-action="edit" data-id="${cat.id}">Edit</button>
                    <button type="button" class="btn btn-ghost btn-small" data-action="delete" data-id="${cat.id}" style="color:#b42318">Delete</button>
                </td>
            `;
            tbody.appendChild(tr);
        });
        table.appendChild(thead);
        table.appendChild(tbody);
        controls.categoryListWrap.innerHTML = '';
        controls.categoryListWrap.appendChild(table);
        controls.categoryListWrap.querySelectorAll('[data-action="edit"]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.dataset.id || 0);
                const cat = categories.find((c) => Number(c.id) === id);
                if (cat) populateCategoryForm(cat);
            });
        });
        controls.categoryListWrap.querySelectorAll('[data-action="delete"]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.dataset.id || 0);
                if (!id) return;
                const ok = window.confirm('Delete this letter category? Templates linked to it may no longer have serial number generation.');
                if (!ok) return;
                try {
                    const res = await fetch(buildUrl(`/api/letter-categories/${id}/delete`), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: '{}',
                    });
                    const data = await res.json();
                    if (!data.ok) throw new Error(data.message || 'Failed to delete category.');
                    toast('Category deleted.', 'success');
                    loadCategories();
                } catch (e) {
                    toast(e.message || 'Failed to delete category.', 'error');
                }
            });
        });
    }

    function populateCategoryForm(cat) {
        if (!controls.categoryName) return;
        if (controls.categoryFormTitle) controls.categoryFormTitle.textContent = 'Edit Category';
        if (controls.categoryEditId) controls.categoryEditId.value = String(cat.id ?? '');
        controls.categoryName.value = String(cat.name ?? '');
        controls.categoryStartingNumber.value = String(cat.starting_number ?? 1);
        controls.categoryCurrentNumber.value = (cat.current_number === null || cat.current_number === '') ? '' : String(cat.current_number);
        controls.categoryStatus.value = String(cat.status || 'active');
        if (controls.categoryName) controls.categoryName.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function resetCategoryForm() {
        if (!controls.categoryName) return;
        if (controls.categoryFormTitle) controls.categoryFormTitle.textContent = 'Add New Category';
        if (controls.categoryEditId) controls.categoryEditId.value = '';
        controls.categoryName.value = '';
        controls.categoryStartingNumber.value = '1';
        controls.categoryCurrentNumber.value = '';
        controls.categoryStatus.value = 'active';
    }

    async function saveCategory() {
        if (!controls.categoryName) return;
        const name = controls.categoryName.value.trim();
        if (!name) {
            toast('Category name is required.', 'warning');
            return;
        }
        const startingNum = Number(controls.categoryStartingNumber?.value || 0);
        const currentStr = controls.categoryCurrentNumber?.value ?? '';
        const currentNumber = currentStr === '' ? null : Number(currentStr);
        const status = String(controls.categoryStatus?.value || 'active');
        const editId = controls.categoryEditId?.value ? Number(controls.categoryEditId.value) : null;
        const payload = {
            name,
            starting_number: startingNum,
            current_number: currentNumber,
            status,
        };
        if (editId) payload.id = editId;
        if (controls.categorySave) controls.categorySave.disabled = true;
        try {
            const res = await fetch(buildUrl('/api/letter-categories'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!data.ok) throw new Error(data.message || 'Failed to save category.');
            toast(editId ? 'Category updated.' : 'Category created.', 'success');
            resetCategoryForm();
            loadCategories();
        } catch (e) {
            toast(e.message || 'Failed to save category.', 'error');
        } finally {
            if (controls.categorySave) controls.categorySave.disabled = false;
        }
    }

    function escapeHtml(value) {
        const s = String(value ?? '');
        return s
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
})();
