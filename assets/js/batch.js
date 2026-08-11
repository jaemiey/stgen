(function () {
    const initial = window.STGEN_BATCH_STATE || {};

    const controls = {
        templateSelect: document.getElementById('batch-template-select'),
        templateSummary: document.getElementById('batch-template-summary'),
        csvUpload: document.getElementById('batch-csv-upload'),
        status: document.getElementById('batch-status'),
        sampleTable: document.getElementById('batch-sample-table'),
        emailColumn: document.getElementById('batch-email-column'),
        whatsappColumnWrap: document.getElementById('batch-whatsapp-column-wrap'),
        whatsappColumn: document.getElementById('batch-whatsapp-column'),
        whatsappColumnHelp: document.getElementById('batch-whatsapp-column-help'),
        whatsappComposer: document.getElementById('batch-whatsapp-composer'),
        whatsappBody: document.getElementById('batch-whatsapp-body'),
        whatsappTemplateMeta: document.getElementById('batch-whatsapp-template-meta'),
        mappingList: document.getElementById('batch-mapping-list'),
        previewRow: document.getElementById('batch-preview-row'),
        previewButton: document.getElementById('batch-preview-btn'),
        previewImage: document.getElementById('batch-preview-image'),
        previewEmpty: document.getElementById('batch-preview-empty'),
        createJob: document.getElementById('batch-create-job'),
        generateJob: document.getElementById('batch-generate-job'),
        emailJob: document.getElementById('batch-email-job'),
        whatsappJob: document.getElementById('batch-whatsapp-job'),
        outputList: document.getElementById('batch-output-list'),
    };

    if (!controls.templateSelect) {
        return;
    }

    const state = {
        templates: initial.templates || [],
        selectedTemplate: null,
        csvUpload: null,
        csvHeaders: [],
        sampleRows: [],
        mappings: {},
        emailColumn: '',
        whatsappColumn: '',
        emailSubject: '',
        emailBodyHtml: '',
        whatsappBodyText: '',
        job: null,
        outputs: [],
        initialJob: initial.initialJob || null,
        deliveryMode: normalizeDeliveryMode(initial.deliverySettings?.delivery_mode || 'email'),
    };

    function toast(message, type = 'info') {
        if (window.STGEN && typeof window.STGEN.toast === 'function') {
            window.STGEN.toast(message, type);
        }
    }

    populateTemplates();
    applyDeliveryModeUi();
    bindEvents();
    hydrateInitialJob();

    function populateTemplates() {
        state.templates.forEach((template) => {
            const option = document.createElement('option');
            option.value = String(template.id);
            option.textContent = `${template.name} (${template.canvas_width} x ${template.canvas_height})`;
            controls.templateSelect.appendChild(option);
        });
    }

    function bindEvents() {
        controls.templateSelect.addEventListener('change', async () => {
            const templateId = Number(controls.templateSelect.value || 0);
            const previousTemplate = state.selectedTemplate;
            const previousTemplateId = previousTemplate ? previousTemplate.id : 0;

            state.mappings = {};
            state.job = null;
            state.outputs = [];
            renderMappings();
            renderOutputs();
            controls.templateSummary.textContent = 'Loading template...';
            controls.previewButton.disabled = true;
            resetPreview('Loading template...');

            if (!templateId) {
                state.selectedTemplate = null;
                loadTemplateEmailComposer();
                controls.templateSummary.textContent = 'Pick a saved template to load its placeholders and output size.';
                controls.previewButton.disabled = false;
                setStatus('Template cleared. Pick a saved template to start.');
                toast('Template cleared.', 'info');
                return;
            }

            let result;
            try {
                const response = await fetch(buildUrl(`/api/templates/${templateId}`));
                result = await response.json();
            } catch (error) {
                setStatus(error.message || 'Unable to load template.');
                toast(error.message || 'Unable to load template.', 'error');
                controls.templateSummary.textContent = previousTemplate
                    ? `Failed to load new template. "${previousTemplate.name}" is still selected.`
                    : 'Pick a saved template to load its placeholders and output size.';
                controls.previewButton.disabled = false;
                return;
            }

            if (!result.ok) {
                setStatus(result.message || 'Unable to load template.');
                toast(result.message || 'Unable to load template.', 'error');
                controls.templateSummary.textContent = previousTemplate
                    ? `Failed to load new template. "${previousTemplate.name}" is still selected.`
                    : 'Pick a saved template to load its placeholders and output size.';
                controls.previewButton.disabled = false;
                if (previousTemplateId) {
                    controls.templateSelect.value = String(previousTemplateId);
                }
                return;
            }

            state.selectedTemplate = result.template;
            const placeholders = placeholderLayers();
            controls.templateSummary.textContent = `${result.template.name} loaded. Canvas ${result.template.canvas_width} x ${result.template.canvas_height}. ${placeholders.length} placeholder(s) ready for CSV mapping.`;
            autoMapPlaceholders();
            renderMappings();
            loadTemplateEmailComposer();
            controls.previewButton.disabled = false;
            toast(`Template loaded: ${result.template.name}`, 'success');
            await renderPreview();
        });

        controls.previewButton.addEventListener('click', renderPreview);

        controls.csvUpload.addEventListener('change', async () => {
            const file = controls.csvUpload.files?.[0];
            if (!file) {
                return;
            }

            const formData = new FormData();
            formData.append('file', file);
            setStatus('Uploading CSV and reading headers...');

            const response = await fetch(buildUrl('/api/csv/import'), {
                method: 'POST',
                body: formData,
            });
            const result = await response.json();
            if (!result.ok) {
                setStatus(result.message || 'CSV upload failed.');
                toast(result.message || 'CSV upload failed.', 'error');
                return;
            }

            state.csvUpload = result.upload;
            state.csvHeaders = result.upload.headers || [];
            state.sampleRows = result.upload.sample_rows || [];
            setStatus(`CSV imported with ${result.upload.row_count} rows.`);
            toast(`CSV imported with ${result.upload.row_count} rows.`, 'success');
            renderSampleTable();
            autoMapPlaceholders();
            renderMappings();
            if (state.selectedTemplate) {
                await renderPreview();
            }
        });

        controls.emailColumn.addEventListener('change', () => {
            state.emailColumn = controls.emailColumn.value;
        });
        controls.whatsappColumn?.addEventListener('change', () => {
            state.whatsappColumn = controls.whatsappColumn.value;
        });
        controls.whatsappBody?.addEventListener('input', () => {
            state.whatsappBodyText = controls.whatsappBody.value;
        });

        controls.createJob.addEventListener('click', createJob);
        controls.generateJob.addEventListener('click', generateBatch);
        controls.emailJob.addEventListener('click', () => sendBatchDelivery('email'));
        if (controls.whatsappJob) {
            controls.whatsappJob.addEventListener('click', () => sendBatchDelivery('whatsapp'));
        }
    }

    function hydrateInitialJob() {
        if (!state.initialJob) {
            loadTemplateEmailComposer();
            renderOutputs();
            return;
        }

        state.job = state.initialJob;
        state.selectedTemplate = state.initialJob.template || null;
        state.csvUpload = state.initialJob.csv_upload || null;
        state.csvHeaders = Array.isArray(state.csvUpload?.headers)
            ? state.csvUpload.headers
            : [];
        state.sampleRows = Array.isArray(state.csvUpload?.sample_rows)
            ? state.csvUpload.sample_rows
            : [];
        state.mappings = state.initialJob.mappings || {};
        state.emailColumn = state.initialJob.email_column || '';
        state.whatsappColumn = state.initialJob.whatsapp_column || '';
        state.deliveryMode = normalizeDeliveryMode(state.initialJob.delivery_mode || state.deliveryMode);
        state.outputs = state.initialJob.outputs || [];
        applyDeliveryModeUi();

        if (state.selectedTemplate && controls.templateSelect) {
            controls.templateSelect.value = String(state.selectedTemplate.id || '');
            const placeholders = placeholderLayers();
            controls.templateSummary.textContent = `${state.selectedTemplate.name} loaded. Canvas ${state.selectedTemplate.canvas_width} x ${state.selectedTemplate.canvas_height}. ${placeholders.length} placeholder(s) ready for CSV mapping.`;
        }

        renderSampleTable();
        renderMappings();
        loadTemplateEmailComposer();
        renderOutputs();

        if (state.outputs.length) {
            setStatus(`Loaded saved batch "${state.job.name}" with ${state.outputs.length} generated output(s).`);
            toast(`Loaded saved batch "${state.job.name}".`, 'success');
        } else {
            setStatus(`Loaded saved batch "${state.job.name}". Continue generating outputs or sending deliveries.`);
            toast(`Loaded saved batch "${state.job.name}".`, 'success');
        }

        if (state.selectedTemplate) {
            renderPreview();
        }
    }

    function placeholderLayers() {
        const template = state.selectedTemplate || {};
        const pages = Array.isArray(template.pages) ? template.pages : [];
        const rootLayers = Array.isArray(template.layers) ? template.layers : [];

        const layers = pages.length
            ? pages.flatMap((page) => (Array.isArray(page.layers) ? page.layers : []))
            : rootLayers;

        return layers.filter((layer) => layer.source_mode === 'placeholder');
    }

    function normalizeToken(v) {
        return String(v || '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '');
    }

    function tokenContainsAny(token, needles) {
        if (!token) return false;
        for (let i = 0; i < needles.length; i++) {
            if (token.indexOf(needles[i]) !== -1) return true;
        }
        return false;
    }

    function findHeaderForLayer(layer, headers) {
        if (!headers || !headers.length) return '';
        const placeholderKey = normalizeToken(layer.placeholder_key || '');
        const label = normalizeToken(layer.label || '');
        const searchTokens = [placeholderKey, label].filter(Boolean);

        // 1. Exact match on header normalized (e.g. "nama_pelatih" == "NAMA PELATIH")
        for (let i = 0; i < searchTokens.length; i++) {
            const token = searchTokens[i];
            if (!token) continue;
            for (let j = 0; j < headers.length; j++) {
                if (normalizeToken(headers[j]) === token) return headers[j];
            }
        }

        // 2. Heuristic keyword match by category
        const layerAllText = (placeholderKey + '_' + label).replace(/_+/g, '_');

        // NAME
        const nameNeedles = ['nama_penuh', 'nama_pelatih', 'nama_pelajar', 'full_name', 'fullname', 'student_name', 'pelajar_name', 'pelatih_name'];
        const nameKeywordNeedles = ['nama', 'name', 'full', 'penuh'];
        if (
            nameNeedles.some((n) => layerAllText.indexOf(n) !== -1) ||
            (label === 'nama' && placeholderKey === '') ||
            tokenContainsAny(layerAllText, ['nama', 'name'])
        ) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (
                    nameNeedles.some((n) => hNorm === n) ||
                    (hNorm !== '' && tokenContainsAny(hNorm, nameKeywordNeedles) &&
                     !tokenContainsAny(hNorm, ['email', 'emel', 'telefon', 'phone', 'hp', 'whatsapp', 'ic', 'kad_pengenalan', 'noic', 'no_ic', 'tarikh', 'date', 'sesi', 'lapor', 'diri', 'program', 'mod']))
                ) {
                    return headers[j];
                }
            }
        }

        // NRIC / NO IC
        const nricKeywordNeedles = ['ic', 'kad_pengenalan', 'nric', 'noic', 'nokp', 'mykad', 'nombor_kad'];
        if (tokenContainsAny(layerAllText, ['no_ic', 'noic', 'nric', 'nokp', 'nombor_kad', 'kad_pengenalan', 'mykad']) ||
            layerAllText.indexOf('ic_') !== -1 || layerAllText.indexOf('_ic') !== -1) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (tokenContainsAny(hNorm, nricKeywordNeedles) && hNorm !== '') return headers[j];
            }
        }

        // EMAIL
        const emailKeywordNeedles = ['email', 'emel'];
        if (tokenContainsAny(layerAllText, emailKeywordNeedles)) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (tokenContainsAny(hNorm, emailKeywordNeedles) && hNorm !== '') return headers[j];
            }
        }

        // DATE / TARIKH LAPOR DIRI etc
        const dateKeywordNeedles = ['tarikh', 'date', 'lapor', 'diri'];
        if (
            tokenContainsAny(layerAllText, ['tarikh', 'tarik_lapor', 'lapor', 'diri', 'tarikh_lapor']) ||
            tokenContainsAny(layerAllText, ['date', 'report'])
        ) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (
                    tokenContainsAny(hNorm, dateKeywordNeedles) &&
                    !tokenContainsAny(hNorm, ['nama', 'name', 'email', 'emel', 'phone', 'telefon', 'ic', 'nric']) &&
                    hNorm !== ''
                ) {
                    return headers[j];
                }
            }
        }

        // SESI
        if (tokenContainsAny(layerAllText, ['sesi', 'intake', 'semester', 'sessi'])) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (tokenContainsAny(hNorm, ['sesi', 'intake', 'semester', 'sessi']) && hNorm !== '') return headers[j];
            }
        }

        // PROGRAM / MOD PENGAJIAN
        if (tokenContainsAny(layerAllText, ['program', 'mod', 'pengajian', 'kursus', 'mode'])) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (tokenContainsAny(hNorm, ['program', 'mod', 'pengajian', 'kursus', 'mode', 'study']) && hNorm !== '') return headers[j];
            }
        }

        // TELEFON / WHATSAPP / PHONE
        if (tokenContainsAny(layerAllText, ['telefon', 'whatsapp', 'whats_app', 'phone', 'mobile', 'hp', 'nombor_telefon', 'no_tel'])) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (tokenContainsAny(hNorm, ['telefon', 'whatsapp', 'whats_app', 'phone', 'mobile', 'hp', 'no_tel', 'nombor_telefon']) && hNorm !== '') return headers[j];
            }
        }

        // 3. Loose partial match: placeholder / label substring found inside header normalized (or vice versa)
        for (let i = 0; i < searchTokens.length; i++) {
            const token = searchTokens[i];
            if (!token || token.length < 3) continue;
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (!hNorm) continue;
                if (hNorm.indexOf(token) !== -1 || token.indexOf(hNorm) !== -1) return headers[j];
            }
        }

        return '';
    }

    function autoMapPlaceholders() {
        const headers = Array.isArray(state.csvHeaders) ? state.csvHeaders : [];
        if (!headers.length) return;

        const placeholders = placeholderLayers();
        if (!placeholders.length && !state.emailColumn && !state.whatsappColumn) return;

        let changed = false;

        placeholders.forEach((layer) => {
            const key = layer.placeholder_key || '';
            if (!key) return;
            if (state.mappings[key] && String(state.mappings[key]).trim() !== '') return;
            const header = findHeaderForLayer(layer, headers);
            if (header) {
                state.mappings[key] = header;
                changed = true;
            }
        });

        // Auto-map Email column
        if (!state.emailColumn) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (tokenContainsAny(hNorm, ['email', 'emel']) && !tokenContainsAny(hNorm, ['nama', 'name', 'phone', 'telefon', 'ic'])) {
                    state.emailColumn = headers[j];
                    changed = true;
                    break;
                }
            }
        }

        // Auto-map WhatsApp column
        if (controls.whatsappColumn && !state.whatsappColumn) {
            for (let j = 0; j < headers.length; j++) {
                const hNorm = normalizeToken(headers[j]);
                if (
                    tokenContainsAny(hNorm, ['whatsapp', 'whats_app', 'wa', 'phone', 'telefon', 'mobile', 'hp', 'no_tel', 'nombor_telefon']) &&
                    !tokenContainsAny(hNorm, ['email', 'emel', 'nama', 'name'])
                ) {
                    state.whatsappColumn = headers[j];
                    changed = true;
                    break;
                }
            }
        }

        if (changed) {
            renderMappings();
        }
    }

    function renderMappings() {
        controls.mappingList.innerHTML = '';
        controls.emailColumn.innerHTML = '<option value="">Select email column</option>';
        if (controls.whatsappColumn) {
            controls.whatsappColumn.innerHTML = '<option value="">Select phone number column</option>';
        }

        state.csvHeaders.forEach((header) => {
            const option = document.createElement('option');
            option.value = header;
            option.textContent = header;
            option.selected = header === state.emailColumn;
            controls.emailColumn.appendChild(option);

            if (controls.whatsappColumn) {
                const whatsappOption = document.createElement('option');
                whatsappOption.value = header;
                whatsappOption.textContent = header;
                whatsappOption.selected = header === state.whatsappColumn;
                controls.whatsappColumn.appendChild(whatsappOption);
            }
        });

        const placeholders = placeholderLayers();
        if (!placeholders.length) {
            controls.mappingList.innerHTML = '<div class="empty-card">Select a template with placeholders to map CSV data.</div>';
            return;
        }

        placeholders.forEach((layer) => {
            const row = document.createElement('div');
            row.className = 'mapping-row';

            const meta = document.createElement('div');
            meta.className = 'layer-meta';
            meta.innerHTML = `<strong>${escapeHtml(layer.placeholder_key || layer.label)}</strong><span>${escapeHtml(layer.label)}</span>`;

            const select = document.createElement('select');
            select.innerHTML = '<option value="">Select column</option>';
            state.csvHeaders.forEach((header) => {
                const option = document.createElement('option');
                option.value = header;
                option.textContent = header;
                option.selected = (state.mappings[layer.placeholder_key] || '') === header;
                select.appendChild(option);
            });

            select.addEventListener('change', () => {
                state.mappings[layer.placeholder_key] = select.value;
            });

            row.appendChild(meta);
            row.appendChild(select);
            controls.mappingList.appendChild(row);
        });
    }

    function renderSampleTable() {
        if (!state.csvHeaders.length) {
            controls.sampleTable.innerHTML = '';
            return;
        }

        const head = `<thead><tr>${state.csvHeaders.map((header) => `<th>${escapeHtml(header)}</th>`).join('')}</tr></thead>`;
        const body = state.sampleRows.map((row) => `<tr>${state.csvHeaders.map((header) => `<td>${escapeHtml(row[header] || '')}</td>`).join('')}</tr>`).join('');
        controls.sampleTable.innerHTML = `${head}<tbody>${body}</tbody>`;
    }

    async function createJob() {
        if (!state.selectedTemplate) {
            setStatus('Choose a saved template first.');
            toast('Choose a saved template first.', 'warning');
            return;
        }

        const response = await fetch(buildUrl('/api/jobs'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                template_id: state.selectedTemplate.id,
                csv_upload_id: state.csvUpload ? state.csvUpload.id : null,
                mappings: state.mappings,
                email_column: state.emailColumn,
                whatsapp_column: state.whatsappColumn,
                delivery_mode: state.deliveryMode,
                name: `${state.selectedTemplate.name} Batch`,
            }),
        });
        const result = await response.json();
        if (!result.ok) {
            setStatus(result.message || 'Unable to create batch job.');
            toast(result.message || 'Unable to create batch job.', 'error');
            return;
        }

        state.job = result.job;
        state.outputs = result.job.outputs || [];
        renderOutputs();
        if (state.csvUpload) {
            setStatus(`Batch job saved with ${result.job.total_rows} CSV row(s).`);
            toast(`Batch job saved with ${result.job.total_rows} CSV row(s).`, 'success');
        } else {
            setStatus(`Batch job saved from template "${state.selectedTemplate.name}" (no CSV).`);
            toast(`Batch job saved from template "${state.selectedTemplate.name}".`, 'success');
        }
    }

    async function renderPreview() {
        if (!state.selectedTemplate) {
            setStatus('Choose a saved template first.');
            toast('Choose a saved template first.', 'warning');
            return;
        }

        const rowIndex = Math.max(0, Number(controls.previewRow.value || 1) - 1);
        const csvRow = state.sampleRows[rowIndex] || {};

        const previousSrc = controls.previewImage.src;
        controls.previewImage.removeAttribute('src');
        controls.previewImage.classList.add('hidden');
        controls.previewEmpty.classList.remove('hidden');
        controls.previewEmpty.textContent = 'Rendering preview...';
        controls.previewButton.disabled = true;
        setStatus('Rendering preview...');

        let result;
        try {
            const response = await fetch(buildUrl('/api/templates/preview'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    template: state.selectedTemplate,
                    csv_row: csvRow,
                    row_index: rowIndex,
                }),
            });
            result = await response.json();
        } catch (error) {
            if (previousSrc) {
                controls.previewImage.src = previousSrc;
                controls.previewImage.classList.remove('hidden');
                controls.previewEmpty.classList.add('hidden');
            } else {
                controls.previewEmpty.textContent = 'Choose a template, then click Render Preview even before uploading CSV data.';
            }
            controls.previewButton.disabled = false;
            setStatus(error.message || 'Preview failed.');
            toast(error.message || 'Preview failed.', 'error');
            return;
        }

        if (!result.ok) {
            if (previousSrc) {
                controls.previewImage.src = previousSrc;
                controls.previewImage.classList.remove('hidden');
                controls.previewEmpty.classList.add('hidden');
            } else {
                controls.previewEmpty.textContent = 'Choose a template, then click Render Preview even before uploading CSV data.';
            }
            controls.previewButton.disabled = false;
            setStatus(result.message || 'Preview failed.');
            toast(result.message || 'Preview failed.', 'error');
            return;
        }

        controls.previewImage.src = result.data_url;
        controls.previewImage.classList.remove('hidden');
        controls.previewEmpty.classList.add('hidden');
        controls.previewButton.disabled = false;

        if (state.csvUpload) {
            setStatus(`Preview rendered for row ${rowIndex + 1} using imported CSV data.`);
        } else {
            setStatus(`Preview rendered for template "${state.selectedTemplate.name}" with placeholder defaults.`);
        }
    }

    function resetPreview(message) {
        controls.previewImage.removeAttribute('src');
        controls.previewImage.classList.add('hidden');
        controls.previewEmpty.classList.remove('hidden');
        if (message) {
            controls.previewEmpty.textContent = message;
        }
    }

    async function generateBatch() {
        if (!state.job) {
            setStatus('Create a batch job before generating output.');
            toast('Create a batch job before generating output.', 'warning');
            return;
        }

        const response = await fetch(buildUrl(`/api/jobs/${state.job.id}/generate`), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({}),
        });
        const result = await response.json();
        if (!result.ok) {
            setStatus(result.message || 'Batch generation failed.');
            toast(result.message || 'Batch generation failed.', 'error');
            return;
        }

        state.job = result.job || state.job;
        state.outputs = result.outputs || [];
        renderOutputs();
        setStatus(`Generated ${state.outputs.length} output file(s).`);
        toast(`Generated ${state.outputs.length} output file(s).`, 'success');
    }

    async function sendBatchDelivery(mode) {
        const targetMode = String(mode || 'email').toLowerCase();
        const targetEmail = targetMode === 'email';
        const targetWa = targetMode === 'whatsapp';
        if (!targetEmail && !targetWa) return;

        if (!state.job) {
            setStatus('Create a batch job before sending.');
            toast('Create a batch job before sending.', 'warning');
            return;
        }

        if (!state.csvUpload) {
            setStatus('Batch sending needs a CSV with recipient columns. Upload CSV first.');
            toast('Batch sending needs a CSV with recipient columns. Upload CSV first.', 'warning');
            return;
        }

        if (targetEmail && !state.emailColumn) {
            setStatus('Select an email column before sending Email.');
            toast('Select an email column before sending Email.', 'warning');
            return;
        }

        if (targetWa && !state.whatsappColumn) {
            setStatus('Select a phone number column before sending WhatsApp.');
            toast('Select a phone number column before sending WhatsApp.', 'warning');
            return;
        }

        const subject = String(state.emailSubject || '').trim();
        const body = normalizeEditorHtml(state.emailBodyHtml || '');
        const whatsappBody = String(controls.whatsappBody?.value || state.whatsappBodyText || '').trim();
        if (targetEmail && subject === '' && stripHtml(body) === '') {
            setStatus('Add an email subject or body before sending.');
            toast('Add an email subject or body before sending.', 'warning');
            return;
        }
        if (targetWa && whatsappBody === '') {
            setStatus('Add a WhatsApp message before sending.');
            toast('Add a WhatsApp message before sending.', 'warning');
            return;
        }

        const rowCount = Array.isArray(state.csvUpload?.rows) ? state.csvUpload.rows.length : (state.job?.total_rows || state.sampleRows.length || 0);
        const channelLabel = targetEmail ? 'EMAIL' : 'WHATSAPP';
        const confirmMessage = `Confirm Send Now (${channelLabel})?\n\nThis will IMMEDIATELY send ${channelLabel} to ALL ${rowCount} recipient(s) in the uploaded CSV.\n\nDestination: ${channelLabel}\nTotal recipients: ${rowCount}\n\n⚠️  This action CANNOT be undone. Messages and PDF attachments will be sent directly to real recipients.\n\nAre you sure you want to proceed?`;
        const confirmed = window.confirm(confirmMessage);
        if (!confirmed) {
            setStatus('Send cancelled by user.');
            toast('Send cancelled.', 'info');
            return;
        }

        const response = await fetch(buildUrl(`/api/jobs/${state.job.id}/email`), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                subject,
                body_html: body,
                whatsapp_body: whatsappBody,
                send_email: targetEmail,
                send_whatsapp: targetWa,
            }),
        });
        const result = await response.json();
        if (!result.ok) {
            setStatus(result.message || 'Batch sending failed.');
            toast(result.message || 'Batch sending failed.', 'error');
            return;
        }

        const label = channelLabel + ' batch';
        const sentCount = typeof result.sent === 'number' ? result.sent : (targetEmail ? (result.email_sent || 0) : (result.whatsapp_sent || 0));
        const failedCount = typeof result.failed === 'number' ? result.failed : (targetEmail ? (result.email_failed || 0) : (result.whatsapp_failed || 0));
        setStatus(`${label} completed. Sent: ${sentCount}, Failed: ${failedCount}.`);
        toast(`${label} completed. Sent: ${sentCount}, Failed: ${failedCount}.`, failedCount ? 'warning' : 'success');
    }

    function loadTemplateEmailComposer() {
        const subject = String(state.selectedTemplate?.email_subject || '').trim();
        const bodyHtml = String(state.selectedTemplate?.email_body_html || '').trim();
        const whatsappBody = String(state.selectedTemplate?.whatsapp_body_text || '').trim();
        state.emailSubject = subject || 'Your generated document';
        state.emailBodyHtml = bodyHtml || '<p>Please find your generated document attached.</p>';
        state.whatsappBodyText = whatsappBody || 'Hello {{first_name}}, your document from PMDIUC STGEN is ready.';
        if (controls.whatsappBody) {
            controls.whatsappBody.value = state.whatsappBodyText;
        }
        if (controls.whatsappTemplateMeta) {
            controls.whatsappTemplateMeta.textContent = state.selectedTemplate
                ? `Loaded from template "${state.selectedTemplate.name}". You can adjust the WhatsApp message before sending.`
                : 'Select a template to load its saved WhatsApp message.';
        }
    }

    function renderOutputs() {
        if (!state.outputs.length) {
            controls.outputList.innerHTML = '<div class="empty-card">Generated files will appear here after batch output creation.</div>';
            return;
        }

        controls.outputList.innerHTML = '';
        state.outputs.forEach((output) => {
            const card = document.createElement('div');
            card.className = 'output-card';
            card.innerHTML = `
                <div class="output-meta">
                    <strong>${escapeHtml(output.output_filename || `document-${output.row_index}`)}</strong>
                    <span>${escapeHtml(output.row_identifier || `Row ${Number(output.row_index) + 1}`)}</span>
                </div>
                <a class="btn btn-ghost" target="_blank" href="${buildAssetUrl(output.output_path)}">Open</a>
            `;
            controls.outputList.appendChild(card);
        });
    }

    function buildUrl(path) {
        const normalized = `/${String(path || '').replace(/^\/+/, '')}`;
        return `${String(initial.entryUrl || '').replace(/\/$/, '')}?route=${encodeURIComponent(normalized)}`;
    }

    function buildAssetUrl(relativePath) {
        return `${String(initial.entryUrl || '').replace(/\/$/, '')}?asset=${encodeURIComponent(relativePath)}`;
    }

    function setStatus(message) {
        if (!controls.status) {
            return;
        }
        controls.status.textContent = message;
    }

    function normalizeDeliveryMode(mode) {
        return ['email', 'whatsapp', 'both'].includes(String(mode)) ? String(mode) : 'email';
    }

    function usesEmail() {
        return state.deliveryMode === 'email' || state.deliveryMode === 'both';
    }

    function usesWhatsapp() {
        return state.deliveryMode === 'whatsapp' || state.deliveryMode === 'both';
    }

    function applyDeliveryModeUi() {
        if (controls.emailColumn) {
            controls.emailColumn.closest('.field')?.classList.toggle('hidden', !usesEmail());
        }
        if (controls.whatsappComposer) {
            controls.whatsappComposer.classList.toggle('hidden', !usesWhatsapp());
        }
        if (controls.whatsappColumnWrap) {
            controls.whatsappColumnWrap.classList.remove('hidden');
        }
        if (controls.whatsappColumn) {
            controls.whatsappColumn.disabled = !usesWhatsapp();
        }
        if (controls.whatsappColumnHelp) {
            controls.whatsappColumnHelp.textContent = usesWhatsapp()
                ? 'This selected phone number column is used for the internal WhatsApp payload mapping.'
                : 'Enable WhatsApp or Both in Settings to use the phone number column for WhatsApp sending.';
        }
        if (controls.emailJob) {
            controls.emailJob.disabled = !usesEmail();
            controls.emailJob.textContent = usesEmail() ? 'Send Now (Email)' : 'Send Now (Email — disabled in Settings)';
        }
        if (controls.whatsappJob) {
            controls.whatsappJob.disabled = !usesWhatsapp();
            controls.whatsappJob.textContent = usesWhatsapp() ? 'Send Now (WhatsApp)' : 'Send Now (WhatsApp — disabled in Settings)';
        }
    }

    function normalizeEditorHtml(value) {
        const container = document.createElement('div');
        container.innerHTML = String(value || '').trim();
        return container.innerHTML === '<br>' ? '' : container.innerHTML;
    }

    function stripHtml(value) {
        const container = document.createElement('div');
        container.innerHTML = String(value || '');
        return (container.textContent || container.innerText || '').trim();
    }

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }
})();
