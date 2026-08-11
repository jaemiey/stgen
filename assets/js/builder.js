(function () {
    const initial = window.STGEN_INITIAL_STATE || {};
    const templateSurface = document.getElementById('template-surface');
    const previewSurface = document.getElementById('preview-surface');
    const sizePresets = {
        a1: { width: 2245, height: 3178 },
        a2: { width: 1587, height: 2245 },
        a3: { width: 1123, height: 1587 },
        a4: { width: 794, height: 1123 },
        a5: { width: 559, height: 794 },
    };

    if (!templateSurface || !previewSurface) {
        return;
    }

    const state = {
        mode: 'edit',
        selectedLayerId: null,
        selectedPageIndex: 0,
        template: normalizeTemplate(initial.template),
        drag: null,
        interactionLockUntil: 0,
        scale: 1,
        autoFit: true,
        startWithSample: new URLSearchParams(window.location.search).get('sample') === 'letter',
    };

    ensureAtLeastOnePage(state.template);

    const controls = {
        canvasStage: document.getElementById('canvas-stage'),
        canvasViewport: document.getElementById('canvas-viewport'),
        canvasFitMeta: document.getElementById('canvas-fit-meta'),
        zoomIn: document.getElementById('zoom-in-btn'),
        zoomOut: document.getElementById('zoom-out-btn'),
        zoomReset: document.getElementById('zoom-reset-btn'),
        templateName: document.getElementById('template-name'),
        templateCategory: document.getElementById('template-category'),
        pageName: document.getElementById('page-name'),
        addPageBtn: document.getElementById('add-page-btn'),
        duplicatePageBtn: document.getElementById('duplicate-page-btn'),
        deletePageBtn: document.getElementById('delete-page-btn'),
        pageList: document.getElementById('page-list'),
        canvasSizePreset: document.getElementById('canvas-size-preset'),
        canvasWidth: document.getElementById('canvas-width'),
        canvasHeight: document.getElementById('canvas-height'),
        backgroundUpload: document.getElementById('background-upload'),
        backgroundStatus: document.getElementById('background-status'),
        emailTemplateSummary: document.getElementById('email-template-summary'),
        editEmailTemplate: document.getElementById('edit-email-template-btn'),
        emailTemplateModal: document.getElementById('email-template-modal'),
        emailTemplateSubject: document.getElementById('email-template-subject'),
        emailTemplateBody: document.getElementById('email-template-body'),
        emailTemplateSave: document.getElementById('save-email-template-btn'),
        emailTemplateToolbar: document.getElementById('email-editor-toolbar'),
        whatsappTemplateSummary: document.getElementById('whatsapp-template-summary'),
        editWhatsappTemplate: document.getElementById('edit-whatsapp-template-btn'),
        whatsappTemplateModal: document.getElementById('whatsapp-template-modal'),
        whatsappTemplateBody: document.getElementById('whatsapp-template-body'),
        whatsappTemplateSave: document.getElementById('save-whatsapp-template-btn'),
        layerList: document.getElementById('layer-list'),
        attachmentUpload: document.getElementById('attachment-upload'),
        attachmentStatus: document.getElementById('attachment-status'),
        attachmentList: document.getElementById('attachment-list'),
        previewRow: document.getElementById('preview-row'),
        statusMessage: document.getElementById('status-message'),
        selectionState: document.getElementById('selection-state'),
        saveTemplate: document.getElementById('save-template-btn'),
        removeLayer: document.getElementById('remove-layer-btn'),
        useSample: document.getElementById('use-sample-template-btn'),
        previewRender: document.getElementById('preview-render-btn'),
        layerLabel: document.getElementById('layer-label'),
        layerPlaceholder: document.getElementById('layer-placeholder'),
        layerText: document.getElementById('layer-text'),
        layerImageUpload: document.getElementById('layer-image-upload'),
        layerX: document.getElementById('layer-x'),
        layerY: document.getElementById('layer-y'),
        layerWidth: document.getElementById('layer-width'),
        layerHeight: document.getElementById('layer-height'),
        layerRotation: document.getElementById('layer-rotation'),
        layerOpacity: document.getElementById('layer-opacity'),
        layerFontSize: document.getElementById('layer-font-size'),
        layerFontWeight: document.getElementById('layer-font-weight'),
        layerFontFamily: document.getElementById('layer-font-family'),
        layerColor: document.getElementById('layer-color'),
        layerAlign: document.getElementById('layer-align'),
        layerLetterSpacing: document.getElementById('layer-letter-spacing'),
    };

    bindStaticActions();
    bindResponsiveCanvas();
    loadActiveCategories();
    syncFormFromState();
    renderAll();

    function ensureAtLeastOnePage(template) {
        if (!Array.isArray(template.pages) || template.pages.length === 0) {
            template.pages = [{
                id: null,
                name: 'Page 1',
                page_index: 0,
                background_path: template.background_path || '',
                canvas_width: template.canvas_width || 1200,
                canvas_height: template.canvas_height || 675,
                layers: template.layers || [],
            }];
            template.layers = [];
        }
        const rootLayers = template.layers || [];
        if (rootLayers.length > 0 && template.pages.length > 0 && (template.pages[0].layers || []).length === 0) {
            template.pages[0].layers = rootLayers.slice();
            template.layers = [];
        }
        state.selectedPageIndex = Math.min(state.selectedPageIndex || 0, template.pages.length - 1);
    }

    function currentPage() {
        return state.template.pages[state.selectedPageIndex] || state.template.pages[0] || null;
    }

    function pageLayers(pageIdx) {
        const idx = pageIdx === undefined ? state.selectedPageIndex : pageIdx;
        const page = state.template.pages[idx];
        if (!page) return [];
        if (!Array.isArray(page.layers)) page.layers = [];
        return page.layers;
    }

    function normalizeLayer(layer, index) {
        const id = layer.id || `layer-${Date.now()}-${index}-${Math.round(Math.random() * 1000)}`;
        return {
            id: id,
            page_id: layer.page_id || null,
            layer_type: layer.layer_type || layer.type || 'text',
            source_mode: layer.source_mode || 'static',
            label: layer.label || `Layer ${index + 1}`,
            placeholder_key: layer.placeholder_key || '',
            pos_x: Number(layer.pos_x ?? layer.x ?? 32),
            pos_y: Number(layer.pos_y ?? layer.y ?? 32),
            box_width: layer.box_width === null || layer.box_width === undefined ? 240 : Number(layer.box_width),
            box_height: layer.box_height === null || layer.box_height === undefined ? 80 : Number(layer.box_height),
            rotation_deg: Number(layer.rotation_deg ?? layer.rotation ?? 0),
            z_index: Number(layer.z_index ?? index + 1),
            opacity: Number(layer.opacity ?? 1),
            is_visible: Number(layer.is_visible ?? layer.visible ?? 1),
            text_content: layer.text_content || layer.content || 'Sample Text',
            image_path: layer.image_path || '',
            style: Object.assign({
                fontSize: 32,
                fontWeight: '700',
                fontFamily: 'Helvetica, Arial, sans-serif',
                color: '#111111',
                textAlign: 'left',
                letterSpacing: 0,
            }, layer.style || {}),
        };
    }

    function normalizePage(page, index) {
        const rawLayers = page.layers || [];
        const layers = rawLayers.map((l, i) => normalizeLayer(l, i));
        return {
            id: page.id || null,
            name: page.name || `Page ${index + 1}`,
            page_index: Number(page.page_index ?? index),
            background_path: page.background_path || '',
            canvas_width: Math.max(320, Number(page.canvas_width ?? 1200)),
            canvas_height: Math.max(200, Number(page.canvas_height ?? 675)),
            layers: layers,
        };
    }

    function normalizeTemplate(template) {
        const fallback = {
            id: null,
            name: 'Untitled Template',
            category_id: null,
            background_path: '',
            canvas_width: 1200,
            canvas_height: 675,
            email_subject: '',
            email_body_html: '',
            whatsapp_body_text: '',
            layers: [],
            pages: [],
        };

        if (!template) {
            const tpl = Object.assign({}, fallback);
            tpl.pages = [normalizePage({
                id: null,
                name: 'Page 1',
                page_index: 0,
                background_path: '',
                canvas_width: 1200,
                canvas_height: 675,
                layers: [],
            }, 0)];
            return tpl;
        }

        const tpl = Object.assign({}, fallback);
        tpl.id = template.id || fallback.id;
        tpl.name = template.name || fallback.name;
        if (template.category_id === 0 || template.category_id === '0' || !template.category_id) {
            tpl.category_id = null;
        } else {
            tpl.category_id = Number(template.category_id);
        }

        const rawPages = Array.isArray(template.pages) && template.pages.length > 0
            ? template.pages
            : [{
                id: null,
                name: 'Page 1',
                page_index: 0,
                background_path: template.background_path || '',
                canvas_width: template.canvas_width || 1200,
                canvas_height: template.canvas_height || 675,
                layers: template.layers || [],
            }];

        const pages = rawPages.map((p, i) => normalizePage(p, i));
        const rootLayers = (template.layers || []).filter((l) => {
            const inPages = pages.some((p) => (p.layers || []).some((pl) => String(pl.id) === String(l.id)));
            return !inPages;
        }).map((l, i) => normalizeLayer(l, i));

        if (rootLayers.length > 0 && pages.length > 0) {
            pages[0].layers = pages[0].layers.concat(rootLayers);
        }

        return Object.assign({}, fallback, template, {
            email_subject: template.email_subject || '',
            email_body_html: template.email_body_html || '',
            whatsapp_body_text: template.whatsapp_body_text || '',
            attachments: template.attachments || [],
            layers: [],
            pages: pages,
        });
    }

    function bindStaticActions() {
        controls.templateName.addEventListener('input', () => {
            state.template.name = controls.templateName.value.trim() || 'Untitled Template';
        });

        if (controls.templateCategory) {
            controls.templateCategory.addEventListener('change', () => {
                const val = controls.templateCategory.value;
                state.template.category_id = val && val !== '' ? Number(val) : null;
            });
        }

        if (controls.pageName) {
            controls.pageName.addEventListener('input', () => {
                const page = currentPage();
                if (!page) return;
                page.name = controls.pageName.value.trim() || `Page ${state.selectedPageIndex + 1}`;
                renderPageList();
            });
        }

        controls.addPageBtn?.addEventListener('click', addNewPage);
        controls.duplicatePageBtn?.addEventListener('click', duplicateCurrentPage);
        controls.deletePageBtn?.addEventListener('click', deleteCurrentPage);

        controls.canvasSizePreset?.addEventListener('change', () => {
            applySizePreset(controls.canvasSizePreset.value);
        });

        if (state.startWithSample) {
            loadSampleTemplate();
        }

        controls.canvasWidth.addEventListener('input', () => {
            const page = currentPage();
            if (!page) return;
            page.canvas_width = Math.max(320, Number(controls.canvasWidth.value || 1200));
            syncSizePresetControl();
            renderCanvas();
        });

        controls.canvasHeight.addEventListener('input', () => {
            const page = currentPage();
            if (!page) return;
            page.canvas_height = Math.max(200, Number(controls.canvasHeight.value || 675));
            syncSizePresetControl();
            renderCanvas();
        });

        controls.editEmailTemplate?.addEventListener('click', openEmailTemplateModal);
        controls.emailTemplateSave?.addEventListener('click', saveEmailTemplateModal);
        controls.emailTemplateToolbar?.addEventListener('click', handleEditorToolbarClick);
        controls.editWhatsappTemplate?.addEventListener('click', openWhatsappTemplateModal);
        controls.whatsappTemplateSave?.addEventListener('click', saveWhatsappTemplateModal);
        controls.emailTemplateModal?.addEventListener('click', (event) => {
            if (event.target.closest('[data-close-email-modal]')) {
                closeEmailTemplateModal();
            }
        });
        controls.whatsappTemplateModal?.addEventListener('click', (event) => {
            if (event.target.closest('[data-close-whatsapp-modal]')) {
                closeWhatsappTemplateModal();
            }
        });
        window.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && controls.emailTemplateModal && !controls.emailTemplateModal.classList.contains('hidden')) {
                closeEmailTemplateModal();
            }
            if (event.key === 'Escape' && controls.whatsappTemplateModal && !controls.whatsappTemplateModal.classList.contains('hidden')) {
                closeWhatsappTemplateModal();
            }
        });

        document.getElementById('add-static-text').addEventListener('click', () => addLayer('text', 'static'));
        document.getElementById('add-static-image').addEventListener('click', () => addLayer('image', 'static'));
        document.getElementById('add-dynamic-text').addEventListener('click', () => addLayer('text', 'placeholder'));
        document.getElementById('add-date-text').addEventListener('click', () => addLayer('text', 'sent_date'));
        var addSerialBtn = document.getElementById('add-serial-text');
        if (addSerialBtn) addSerialBtn.addEventListener('click', () => addLayer('text', 'serial_number'));
        document.getElementById('add-dynamic-image').addEventListener('click', () => addLayer('image', 'placeholder'));

        document.querySelectorAll('[data-mode]').forEach((button) => {
            button.addEventListener('click', () => {
                state.mode = button.dataset.mode;
                document.querySelectorAll('[data-mode]').forEach((item) => item.classList.toggle('is-active', item === button));
                renderCanvas();
            });
        });

        controls.zoomIn?.addEventListener('click', () => setManualScale(state.scale * 1.2));
        controls.zoomOut?.addEventListener('click', () => setManualScale(state.scale / 1.2));
        controls.zoomReset?.addEventListener('click', () => updateCanvasScale({ autoFit: true }));

        controls.backgroundUpload.addEventListener('change', async () => {
            const file = controls.backgroundUpload.files?.[0];
            if (!file) {
                return;
            }

            controls.backgroundStatus.textContent = 'Uploading background...';
            try {
                const uploaded = await uploadFile(file, 'background');
                const page = currentPage();
                if (page) {
                    page.background_path = uploaded.relative_path;
                }
                state.template.background_path = uploaded.relative_path;
                controls.backgroundStatus.textContent = uploaded.original_name;
                toast(`Background uploaded: ${uploaded.original_name}`, 'success');
                renderCanvas();
            } catch (error) {
                controls.backgroundStatus.textContent = error.message || 'Upload failed.';
                toast(error.message || 'Upload failed.', 'error');
            }
        });

        if (controls.attachmentUpload) {
            controls.attachmentUpload.addEventListener('change', async () => {
                const file = controls.attachmentUpload.files?.[0];
                if (!file) {
                    return;
                }
                if (!state.template.id) {
                    setStatus('Save the template first, then add attachments.');
                    toast('Save the template first, then add attachments.', 'warning');
                    controls.attachmentUpload.value = '';
                    return;
                }
                controls.attachmentStatus.textContent = `Uploading ${file.name}...`;
                try {
                    await uploadAttachment(file);
                    controls.attachmentStatus.textContent = `${file.name} attached.`;
                    toast(`${file.name} attached successfully.`, 'success');
                } catch (error) {
                    controls.attachmentStatus.textContent = error.message || 'Upload failed.';
                    toast(error.message || 'Upload failed.', 'error');
                } finally {
                    controls.attachmentUpload.value = '';
                }
            });
        }

        controls.saveTemplate.addEventListener('click', saveTemplate);
        controls.removeLayer?.addEventListener('click', removeSelectedLayer);
        controls.useSample?.addEventListener('click', loadSampleTemplate);
        controls.previewRender.addEventListener('click', renderPreview);

        controls.layerImageUpload.addEventListener('change', async () => {
            const layer = selectedLayer();
            const file = controls.layerImageUpload.files?.[0];
            if (!layer || !file) {
                return;
            }

            try {
                const uploaded = await uploadFile(file, 'asset');
                layer.image_path = uploaded.relative_path;
                toast(`Layer image uploaded: ${uploaded.original_name}`, 'success');
                renderCanvas();
            } catch (error) {
                setStatus(error.message || 'Upload failed.');
                toast(error.message || 'Upload failed.', 'error');
            }
        });

        [
            ['layerLabel', 'label'],
            ['layerPlaceholder', 'placeholder_key'],
            ['layerText', 'text_content'],
            ['layerX', 'pos_x', Number],
            ['layerY', 'pos_y', Number],
            ['layerWidth', 'box_width', Number],
            ['layerHeight', 'box_height', Number],
            ['layerRotation', 'rotation_deg', Number],
            ['layerOpacity', 'opacity', Number],
        ].forEach(([controlKey, layerKey, transform]) => {
            controls[controlKey].addEventListener('input', () => {
                const layer = selectedLayer();
                if (!layer) {
                    return;
                }

                const raw = controls[controlKey].value;
                layer[layerKey] = transform ? transform(raw || 0) : raw;
                renderAll();
            });
        });

        [
            ['layerFontSize', 'fontSize', Number],
            ['layerFontWeight', 'fontWeight'],
            ['layerFontFamily', 'fontFamily'],
            ['layerColor', 'color'],
            ['layerAlign', 'textAlign'],
            ['layerLetterSpacing', 'letterSpacing', Number],
        ].forEach(([controlKey, styleKey, transform]) => {
            controls[controlKey].addEventListener('input', () => {
                const layer = selectedLayer();
                if (!layer) {
                    return;
                }

                const value = controls[controlKey].value;
                layer.style[styleKey] = transform ? transform(value || 0) : value;
                renderCanvas();
            });
        });
    }

    function bindResponsiveCanvas() {
        if (typeof ResizeObserver === 'function' && controls.canvasStage) {
            const observer = new ResizeObserver(() => {
                updateCanvasScale();
            });
            observer.observe(controls.canvasStage);
        } else {
            window.addEventListener('resize', updateCanvasScale);
        }
    }

    function addNewPage() {
        const ref = currentPage() || {};
        const idx = state.template.pages.length;
        const newPage = {
            id: null,
            name: `Page ${idx + 1}`,
            page_index: idx,
            background_path: '',
            canvas_width: ref.canvas_width || 1200,
            canvas_height: ref.canvas_height || 675,
            layers: [],
        };
        state.template.pages.push(newPage);
        state.selectedPageIndex = state.template.pages.length - 1;
        state.selectedLayerId = null;
        renderAll();
        setStatus(`Added ${newPage.name}.`);
        toast(`Added ${newPage.name}.`, 'success');
    }

    function duplicateCurrentPage() {
        const src = currentPage();
        if (!src) return;
        const idx = state.template.pages.length;
        const dupLayers = src.layers.map((l, i) => Object.assign({}, normalizeLayer(l, i), {
            id: `layer-${Date.now()}-${i}-${Math.round(Math.random() * 100000)}`,
            pos_x: (Number(l.pos_x) || 0) + 24,
            pos_y: (Number(l.pos_y) || 0) + 24,
        }));
        const newPage = {
            id: null,
            name: `${src.name} Copy`,
            page_index: idx,
            background_path: src.background_path || '',
            canvas_width: src.canvas_width || 1200,
            canvas_height: src.canvas_height || 675,
            layers: dupLayers,
        };
        state.template.pages.push(newPage);
        state.selectedPageIndex = state.template.pages.length - 1;
        state.selectedLayerId = dupLayers[0]?.id || null;
        renderAll();
        setStatus(`Duplicated page "${src.name}".`);
        toast(`Duplicated page "${src.name}".`, 'success');
    }

    function deleteCurrentPage() {
        if (state.template.pages.length <= 1) {
            toast('Template must have at least one page.', 'warning');
            return;
        }
        const page = currentPage();
        const confirmed = window.confirm(`Delete page "${page?.name || 'current'}" and its layers? This cannot be undone until you save.`);
        if (!confirmed) return;

        state.template.pages.splice(state.selectedPageIndex, 1);
        state.selectedPageIndex = Math.max(0, state.selectedPageIndex - 1);
        state.selectedLayerId = null;
        state.template.pages.forEach((p, i) => { p.page_index = i; });
        renderAll();
        setStatus(`Page deleted. Now on ${currentPage()?.name || 'Page 1'}.`);
        toast('Page deleted.', 'success');
    }

    function addLayer(type, sourceMode) {
        const page = currentPage();
        if (!page) return;
        const layers = pageLayers();
        const boxWidth = type === 'text' ? 320 : 180;
        const boxHeight = type === 'text' ? 90 : 180;
        const offset = layers.length * 18;
        const centeredX = Math.max(24, Math.round(((page.canvas_width || 1200) - boxWidth) / 2) + offset);
        const centeredY = Math.max(24, Math.round(((page.canvas_height || 675) - boxHeight) / 2) + offset);
        const isAutoDate = sourceMode === 'sent_date' && type === 'text';
        const isSerial = sourceMode === 'serial_number' && type === 'text';
        const layer = {
            id: `layer-${Date.now()}-${Math.round(Math.random() * 1000)}`,
            page_id: page.id || null,
            layer_type: type,
            source_mode: sourceMode,
            label: isAutoDate
                ? 'Sent Date'
                : (isSerial
                    ? 'Siri Number'
                    : `${sourceMode === 'placeholder' ? 'Dynamic' : 'Fixed'} ${type === 'text' ? 'Text' : 'Image'}`),
            placeholder_key: sourceMode === 'placeholder' ? `field_${layers.length + 1}` : '',
            pos_x: centeredX,
            pos_y: centeredY,
            box_width: boxWidth,
            box_height: boxHeight,
            rotation_deg: 0,
            z_index: layers.length + 1,
            opacity: 1,
            is_visible: 1,
            text_content: type === 'text'
                ? (isAutoDate
                    ? 'Auto Date'
                    : (isSerial
                        ? 'SERIAL'
                        : 'Sample Text'))
                : '',
            image_path: '',
            style: {
                fontSize: 32,
                fontWeight: '700',
                fontFamily: 'Helvetica, Arial, sans-serif',
                color: '#111111',
                textAlign: 'left',
                letterSpacing: 0,
            },
        };

        layers.push(layer);
        state.selectedLayerId = layer.id;
        renderAll();

        if (!state.template.id && state.mode === 'edit' && state.scale < 0.65) {
            setManualScale(0.65);
        }

        focusLayerInViewport(layer);
    }

    function renderAll() {
        syncFormFromState();
        renderPageList();
        renderLayerList();
        renderAttachmentList();
        renderEmailTemplateSummary();
        renderCanvas();
    }

    function syncFormFromState() {
        controls.templateName.value = state.template.name || '';
        if (controls.templateCategory) {
            const desired = state.template.category_id;
            if (desired === null || desired === undefined || desired === 0) {
                controls.templateCategory.value = '';
            } else {
                controls.templateCategory.value = String(desired);
            }
        }
        const page = currentPage();
        if (controls.pageName && page) {
            controls.pageName.value = page.name || '';
        }
        controls.canvasWidth.value = String(page?.canvas_width || 1200);
        controls.canvasHeight.value = String(page?.canvas_height || 675);
        if (controls.backgroundStatus && page) {
            if (page.background_path) {
                controls.backgroundStatus.textContent = page.background_path.split('/').pop() || 'Uploaded';
            } else {
                controls.backgroundStatus.textContent = 'Upload a base template or background image for the selected page.';
            }
        }
        syncSizePresetControl();

        if (controls.duplicatePageBtn) controls.duplicatePageBtn.disabled = state.template.pages.length === 0;
        if (controls.deletePageBtn) controls.deletePageBtn.disabled = state.template.pages.length <= 1;

        const layer = selectedLayer();
        const isAutoDateLayer = layer?.source_mode === 'sent_date' && layer?.layer_type === 'text';
        const isSerialLayer = layer?.source_mode === 'serial_number' && layer?.layer_type === 'text';
        const disablePlaceholderOrText = !!isAutoDateLayer || !!isSerialLayer;
        controls.selectionState.textContent = layer ? `${layer.label} selected` : 'Select a layer to edit its formatting and placement.';
        if (controls.removeLayer) {
            controls.removeLayer.disabled = !layer;
        }
        controls.layerLabel.value = layer?.label || '';
        controls.layerPlaceholder.value = layer?.placeholder_key || '';
        controls.layerText.value = isAutoDateLayer
            ? 'Auto append send date (DD-MM-YYYY)'
            : (isSerialLayer
                ? 'Auto increment serial number from category settings'
                : (layer?.text_content || ''));
        controls.layerX.value = layer ? String(layer.pos_x) : '';
        controls.layerY.value = layer ? String(layer.pos_y) : '';
        controls.layerWidth.value = layer ? String(layer.box_width || '') : '';
        controls.layerHeight.value = layer ? String(layer.box_height || '') : '';
        controls.layerRotation.value = layer ? String(layer.rotation_deg || 0) : '0';
        controls.layerOpacity.value = layer ? String(layer.opacity || 1) : '1';
        controls.layerFontSize.value = layer ? String(layer.style.fontSize || 32) : '32';
        controls.layerFontWeight.value = layer?.style.fontWeight || '700';
        controls.layerFontFamily.value = layer?.style.fontFamily || 'Helvetica, Arial, sans-serif';
        controls.layerColor.value = layer?.style.color || '#ffffff';
        controls.layerAlign.value = layer?.style.textAlign || 'left';
        controls.layerLetterSpacing.value = layer ? String(layer.style.letterSpacing || 0) : '0';
        controls.layerPlaceholder.disabled = disablePlaceholderOrText;
        controls.layerText.disabled = disablePlaceholderOrText;
        controls.layerPlaceholder.placeholder = isAutoDateLayer
            ? 'Auto date layer does not use CSV mapping'
            : (isSerialLayer
                ? 'Siri layer does not use CSV mapping'
                : 'first_name');
    }

    function syncSizePresetControl() {
        if (!controls.canvasSizePreset) {
            return;
        }
        const page = currentPage();
        controls.canvasSizePreset.value = getMatchingSizePreset(
            Number(page?.canvas_width || 0),
            Number(page?.canvas_height || 0)
        );
    }

    function getMatchingSizePreset(width, height) {
        const found = Object.entries(sizePresets).find(([, preset]) =>
            preset.width === width && preset.height === height
        );
        return found ? found[0] : 'custom';
    }

    function applySizePreset(presetKey) {
        const preset = sizePresets[presetKey];
        const page = currentPage();
        if (!preset || !page) {
            syncSizePresetControl();
            return;
        }
        page.canvas_width = preset.width;
        page.canvas_height = preset.height;
        controls.canvasWidth.value = String(preset.width);
        controls.canvasHeight.value = String(preset.height);
        renderCanvas();
    }

    function renderPageList() {
        if (!controls.pageList) return;
        controls.pageList.innerHTML = '';
        state.template.pages.forEach((page, idx) => {
            const layerCount = (page.layers || []).length;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `page-row ${idx === state.selectedPageIndex ? 'is-selected' : ''}`;
            btn.innerHTML = `
                <span class="page-index">${idx + 1}</span>
                <div class="page-meta">
                    <strong>${escapeHtml(page.name || `Page ${idx + 1}`)}</strong>
                    <span>${page.canvas_width} × ${page.canvas_height} · ${layerCount} layer${layerCount === 1 ? '' : 's'}</span>
                </div>
            `;
            btn.addEventListener('click', () => {
                state.selectedPageIndex = idx;
                state.selectedLayerId = null;
                renderAll();
            });
            controls.pageList.appendChild(btn);
        });
    }

    function renderEmailTemplateSummary() {
        if (!controls.emailTemplateSummary || !controls.editEmailTemplate) {
            return;
        }

        const hasEmailTemplate = !!(state.template.email_subject || stripHtml(state.template.email_body_html));
        controls.editEmailTemplate.textContent = hasEmailTemplate ? 'Edit Email Template' : 'Add Email Template';
        if (!hasEmailTemplate) {
            controls.emailTemplateSummary.textContent = 'No email template yet. Add a subject and message for batch email sending.';
            renderWhatsappTemplateSummary();
            return;
        }

        const bodyText = stripHtml(state.template.email_body_html || '');
        const preview = bodyText.length > 88 ? `${bodyText.slice(0, 88)}...` : bodyText;
        controls.emailTemplateSummary.textContent = state.template.email_subject
            ? `Subject: ${state.template.email_subject}${preview ? ` | ${preview}` : ''}`
            : preview;
        renderWhatsappTemplateSummary();
    }

    function renderWhatsappTemplateSummary() {
        if (!controls.whatsappTemplateSummary || !controls.editWhatsappTemplate) {
            return;
        }

        const whatsappText = String(state.template.whatsapp_body_text || '').trim();
        controls.editWhatsappTemplate.textContent = whatsappText ? 'Edit WhatsApp Template' : 'Add WhatsApp Template';
        controls.whatsappTemplateSummary.textContent = whatsappText
            ? (whatsappText.length > 110 ? `${whatsappText.slice(0, 110)}...` : whatsappText)
            : 'No WhatsApp template yet. Add a message for batch WhatsApp sending.';
    }

    function renderLayerList() {
        controls.layerList.innerHTML = '';
        const layers = pageLayers();
        if (!layers.length) {
            const empty = document.createElement('div');
            empty.className = 'empty-card';
            empty.textContent = 'Add layers using the buttons above to start building.';
            controls.layerList.appendChild(empty);
            return;
        }

        layers
            .slice()
            .sort((a, b) => a.z_index - b.z_index)
            .forEach((layer) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = `layer-row ${layer.id === state.selectedLayerId ? 'is-selected' : ''}`;
                button.innerHTML = `
                    <div class="layer-meta">
                        <strong>${escapeHtml(layer.label)}</strong>
                        <span>${escapeHtml(layer.source_mode)} / ${escapeHtml(layer.layer_type)}${layer.placeholder_key ? ` / ${escapeHtml(layer.placeholder_key)}` : ''}</span>
                    </div>
                    <span class="layer-coord">${Math.round(layer.pos_x)}, ${Math.round(layer.pos_y)}</span>
                `;
                button.addEventListener('click', (event) => {
                    if (event.target.closest('.layer-row-remove')) {
                        return;
                    }
                    state.selectedLayerId = layer.id;
                    renderAll();
                });

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'layer-row-remove';
                removeBtn.title = 'Remove layer';
                removeBtn.setAttribute('aria-label', `Remove ${layer.label}`);
                removeBtn.textContent = '×';
                removeBtn.addEventListener('click', (event) => {
                    event.stopPropagation();
                    removeLayer(layer.id);
                });
                button.appendChild(removeBtn);

                controls.layerList.appendChild(button);
            });
    }

    function renderCanvas() {
        const page = currentPage();
        if (!page) return;
        const canvasWidth = page.canvas_width;
        const canvasHeight = page.canvas_height;
        templateSurface.style.width = `${canvasWidth}px`;
        templateSurface.style.height = `${canvasHeight}px`;
        templateSurface.style.backgroundImage = page.background_path
            ? `url(${buildAssetUrl(page.background_path)})`
            : 'none';
        previewSurface.style.width = `${canvasWidth}px`;
        previewSurface.style.height = `${canvasHeight}px`;

        if (state.mode === 'preview') {
            templateSurface.classList.add('hidden');
            previewSurface.classList.remove('hidden');
            updateCanvasScale();
            return;
        }

        previewSurface.classList.add('hidden');
        templateSurface.classList.remove('hidden');
        templateSurface.innerHTML = '';

        const layers = pageLayers();
        const hasContent = layers.length > 0 || !!page.background_path;
        templateSurface.classList.toggle('is-empty', !hasContent);

        layers.forEach((layer) => {
            if (!layer.is_visible) {
                return;
            }

            const element = document.createElement('div');
            element.className = `canvas-layer ${layer.layer_type}-layer ${layer.id === state.selectedLayerId ? 'is-selected' : ''}`;
            element.dataset.id = layer.id;
            element.style.left = `${layer.pos_x}px`;
            element.style.top = `${layer.pos_y}px`;
            element.style.width = `${layer.box_width || 120}px`;
            element.style.height = `${layer.box_height || 60}px`;
            element.style.opacity = layer.opacity;
            element.style.zIndex = layer.z_index;
            element.style.transform = `rotate(${layer.rotation_deg}deg)`;

            if (layer.layer_type === 'text') {
                if (layer.source_mode === 'sent_date') {
                    element.textContent = getCurrentDatePreview();
                } else if (layer.source_mode === 'serial_number') {
                    element.textContent = layer.label && layer.label.trim() !== '' ? layer.label : 'SERIAL';
                } else {
                    element.textContent = layer.text_content || layer.placeholder_key || 'Text';
                }
                element.style.fontSize = `${layer.style.fontSize || 32}px`;
                element.style.fontWeight = layer.style.fontWeight || '700';
                element.style.fontFamily = layer.style.fontFamily || 'Helvetica, Arial, sans-serif';
                element.style.color = layer.style.color || '#111111';
                element.style.textAlign = layer.style.textAlign || 'left';
                element.style.letterSpacing = `${layer.style.letterSpacing || 0}px`;
            } else if (layer.image_path) {
                element.style.backgroundImage = `url(${buildAssetUrl(layer.image_path)})`;
            } else {
                element.textContent = layer.placeholder_key || 'Image';
                element.style.display = 'grid';
                element.style.placeItems = 'center';
                element.style.color = '#7a8aa3';
                element.style.background = 'rgba(45, 108, 223, 0.06)';
                element.style.border = '1px dashed rgba(45, 108, 223, 0.3)';
            }

            element.addEventListener('mousedown', (event) => {
                markLayerInteraction();
                startDrag(event);
            });
            element.addEventListener('click', (event) => {
                event.stopPropagation();
                markLayerInteraction();
                state.selectedLayerId = layer.id;
                renderAll();
            });
            templateSurface.appendChild(element);
        });

        templateSurface.onclick = (event) => {
            if (event.target !== templateSurface || Date.now() < state.interactionLockUntil) {
                return;
            }
            state.selectedLayerId = null;
            renderAll();
        };

        updateCanvasScale();
    }

    function startDrag(event) {
        if (state.mode !== 'edit') {
            return;
        }

        const layerId = event.currentTarget.dataset.id;
        const layer = pageLayers().find((item) => String(item.id) === String(layerId));
        if (!layer) {
            return;
        }

        state.selectedLayerId = layer.id;
        state.drag = {
            layerId: layer.id,
            startX: event.clientX,
            startY: event.clientY,
            originX: layer.pos_x,
            originY: layer.pos_y,
        };
        syncFormFromState();
        renderLayerList();

        window.addEventListener('mousemove', onDrag);
        window.addEventListener('mouseup', stopDrag, { once: true });
    }

    function onDrag(event) {
        if (!state.drag) {
            return;
        }

        const layer = selectedLayer();
        if (!layer) {
            return;
        }

        const dx = event.clientX - state.drag.startX;
        const dy = event.clientY - state.drag.startY;
        const scale = state.scale || 1;
        layer.pos_x = Math.max(0, Math.round(state.drag.originX + dx / scale));
        layer.pos_y = Math.max(0, Math.round(state.drag.originY + dy / scale));
        syncFormFromState();
        renderCanvas();
    }

    function stopDrag() {
        state.drag = null;
        window.removeEventListener('mousemove', onDrag);
        renderAll();
    }

    function markLayerInteraction() {
        state.interactionLockUntil = Date.now() + 180;
    }

    function focusLayerInViewport(layer) {
        if (!layer || !controls.canvasStage) {
            return;
        }

        window.requestAnimationFrame(() => {
            const scale = Number(state.scale) || 1;
            const targetLeft = Math.max(0, ((layer.pos_x + ((layer.box_width || 120) / 2)) * scale) - (controls.canvasStage.clientWidth / 2));
            const targetTop = Math.max(0, ((layer.pos_y + ((layer.box_height || 60) / 2)) * scale) - (controls.canvasStage.clientHeight / 2));
            controls.canvasStage.scrollTo({
                left: targetLeft,
                top: targetTop,
                behavior: 'smooth',
            });
        });
    }

    async function loadSampleTemplate() {
        const layersCount = state.template.pages.reduce((sum, p) => sum + (p.layers || []).length, 0);
        const confirmed = layersCount > 0
            ? window.confirm('Replace the current template with the sample letter? Unsaved changes will be lost.')
            : true;
        if (!confirmed) {
            return;
        }

        try {
            const response = await fetch(buildUrl('/api/samples/letter-template'));
            const result = await response.json();
            if (!result.ok) {
                setStatus(result.message || 'Could not load sample template.');
                toast(result.message || 'Could not load sample template.', 'error');
                return;
            }

            state.template = normalizeTemplate(result.template);
            ensureAtLeastOnePage(state.template);
            state.selectedPageIndex = 0;
            const firstLayers = pageLayers(0);
            state.selectedLayerId = firstLayers[0]?.id || null;
            setStatus(`Sample letter template loaded. Click Save Template to store it.`);
            toast('Sample letter template loaded.', 'success');
            renderAll();
        } catch (error) {
            setStatus(error.message || 'Could not load sample template.');
            toast(error.message || 'Could not load sample template.', 'error');
        }
    }

    async function loadActiveCategories() {
        if (!controls.templateCategory) return;
        try {
            const res = await fetch(buildUrl('/api/letter-categories/active'), {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
            });
            if (!res.ok) return;
            const result = await res.json();
            if (!result || !result.ok || !Array.isArray(result.categories)) return;
            const currentVal = controls.templateCategory.value;
            controls.templateCategory.innerHTML = '';
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = '— No Category —';
            controls.templateCategory.appendChild(emptyOpt);
            result.categories.forEach((cat) => {
                const opt = document.createElement('option');
                opt.value = String(cat.id);
                const startPart = typeof cat.starting_number === 'number' || (typeof cat.starting_number === 'string' && cat.starting_number !== '')
                    ? ` (Start: ${cat.starting_number})`
                    : '';
                opt.textContent = cat.name + startPart;
                controls.templateCategory.appendChild(opt);
            });
            if (currentVal && Array.from(controls.templateCategory.options).some(o => String(o.value) === String(currentVal))) {
                controls.templateCategory.value = currentVal;
            } else {
                const desired = state.template.category_id;
                controls.templateCategory.value = desired ? String(desired) : '';
            }
        } catch (_e) {
            // ignore
        }
    }

    async function saveTemplate() {
        setStatus('Saving template...');
        state.template.pages.forEach((p, i) => {
            p.page_index = i;
            if (Array.isArray(p.layers)) {
                p.layers.forEach((l) => { l.page_id = p.id || null; });
            }
        });
        const firstPage = state.template.pages[0] || {};
        const payload = {
            id: state.template.id,
            name: state.template.name,
            category_id: state.template.category_id && state.template.category_id !== 0 ? Number(state.template.category_id) : null,
            background_path: firstPage.background_path || state.template.background_path || '',
            canvas_width: firstPage.canvas_width || state.template.canvas_width || 1200,
            canvas_height: firstPage.canvas_height || state.template.canvas_height || 675,
            email_subject: state.template.email_subject,
            email_body_html: state.template.email_body_html,
            whatsapp_body_text: state.template.whatsapp_body_text,
            pages: state.template.pages.map((p) => ({
                id: p.id || null,
                name: p.name,
                page_index: p.page_index,
                background_path: p.background_path || '',
                canvas_width: p.canvas_width,
                canvas_height: p.canvas_height,
                layers: p.layers || [],
            })),
            layers: [],
        };

        try {
            const response = await fetch(buildUrl(state.template.id ? `/api/templates/${state.template.id}` : '/api/templates'), {
                method: state.template.id ? 'PUT' : 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const result = await response.json();

            if (!result.ok) {
                setStatus(result.message || 'Template save failed.');
                return;
            }

            state.template = normalizeTemplate(result.template);
            ensureAtLeastOnePage(state.template);
            state.selectedPageIndex = Math.min(state.selectedPageIndex, state.template.pages.length - 1);
            setStatus(`Template saved: ${state.template.name} (${state.template.pages.length} page${state.template.pages.length === 1 ? '' : 's'})`);
            toast(`Template saved: ${state.template.name}`, 'success');
            renderAll();
        } catch (error) {
            setStatus(error.message || 'Template save failed.');
            toast(error.message || 'Template save failed.', 'error');
        }
    }

    async function renderPreview() {
        setStatus('Rendering preview...');
        const rowIndex = Math.max(0, Number(controls.previewRow.value || 1) - 1);

        try {
            const response = await fetch(buildUrl('/api/templates/preview'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    template: state.template,
                    row_index: rowIndex,
                }),
            });
            const result = await response.json();

            if (!result.ok) {
                setStatus(result.message || 'Preview failed.');
                return;
            }

            state.mode = 'preview';
            document.querySelectorAll('[data-mode]').forEach((item) => item.classList.toggle('is-active', item.dataset.mode === 'preview'));
            previewSurface.src = result.data_url;
            previewSurface.alt = `Preview row ${rowIndex + 1}`;
            renderCanvas();
            setStatus(`Preview rendered for row ${rowIndex + 1}.`);
            toast(`Preview rendered for row ${rowIndex + 1}.`, 'success');
        } catch (error) {
            setStatus(error.message || 'Preview failed.');
            toast(error.message || 'Preview failed.', 'error');
        }
    }

    async function uploadFile(file, kind) {
        const formData = new FormData();
        formData.append('file', file);
        formData.append('kind', kind);

        const response = await fetch(buildUrl('/api/upload-image'), {
            method: 'POST',
            body: formData,
        });
        const result = await response.json();

        if (!result.ok) {
            throw new Error(result.message || 'Upload failed.');
        }

        return result.file;
    }

    async function uploadAttachment(file) {
        const formData = new FormData();
        formData.append('file', file);

        const response = await fetch(buildUrl(`/api/templates/${state.template.id}/attachments`), {
            method: 'POST',
            body: formData,
        });
        const result = await response.json();

        if (!result.ok) {
            throw new Error(result.message || 'Upload failed.');
        }

        if (!Array.isArray(state.template.attachments)) {
            state.template.attachments = [];
        }
        state.template.attachments.push(result.attachment);
        renderAttachmentList();
    }

    async function removeAttachment(attachmentId) {
        if (!state.template.id || !attachmentId) {
            return;
        }
        const confirmed = window.confirm('Remove this attachment? It will no longer be sent with emails.');
        if (!confirmed) {
            return;
        }
        try {
            const response = await fetch(buildUrl(`/api/templates/${state.template.id}/attachments/${attachmentId}`), {
                method: 'DELETE',
            });
            const result = await response.json();
            if (!result.ok) {
                throw new Error(result.message || 'Remove failed.');
            }
            state.template.attachments = (state.template.attachments || []).filter(
                (att) => String(att.id) !== String(attachmentId)
            );
            renderAttachmentList();
            toast('Attachment removed.', 'success');
        } catch (error) {
            setStatus(error.message || 'Remove failed.');
            toast(error.message || 'Remove failed.', 'error');
        }
    }

    function renderAttachmentList() {
        if (!controls.attachmentList) {
            return;
        }
        controls.attachmentList.innerHTML = '';
        const items = state.template.attachments || [];
        if (!items.length) {
            const empty = document.createElement('div');
            empty.className = 'empty-card';
            empty.textContent = 'No attachments yet. PDFs uploaded here will be sent with every email.';
            controls.attachmentList.appendChild(empty);
            return;
        }
        items.forEach((att) => {
            const row = document.createElement('div');
            row.className = 'layer-row';
            row.style.cursor = 'default';
            const sizeKb = Math.max(1, Math.round((att.file_size || 0) / 1024));
            row.innerHTML = `
                <div class="layer-meta">
                    <strong>${escapeHtml(att.original_name || 'attachment.pdf')}</strong>
                    <span>${sizeKb} KB · PDF</span>
                </div>
            `;
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'layer-row-remove';
            removeBtn.title = 'Remove attachment';
            removeBtn.setAttribute('aria-label', `Remove ${att.original_name || 'attachment'}`);
            removeBtn.textContent = '×';
            removeBtn.addEventListener('click', (event) => {
                event.stopPropagation();
                removeAttachment(att.id);
            });
            row.appendChild(removeBtn);
            controls.attachmentList.appendChild(row);
        });
    }

    function selectedLayer() {
        const layers = pageLayers();
        return layers.find((layer) => String(layer.id) === String(state.selectedLayerId)) || null;
    }

    function removeLayer(layerId) {
        const layers = pageLayers();
        const index = layers.findIndex((layer) => String(layer.id) === String(layerId));
        if (index < 0) {
            return;
        }

        const removed = layers[index];
        layers.splice(index, 1);

        if (String(state.selectedLayerId) === String(layerId)) {
            state.selectedLayerId = layers[Math.max(0, index - 1)]?.id || null;
        }

        setStatus(`Removed layer: ${removed.label}`);
        toast(`Removed layer: ${removed.label}`, 'success');
        renderAll();
    }

    function removeSelectedLayer() {
        const layer = selectedLayer();
        if (!layer) {
            return;
        }

        const confirmed = window.confirm(`Remove layer "${layer.label}"? This cannot be undone until you save.`);
        if (!confirmed) {
            return;
        }

        removeLayer(layer.id);
    }

    function setStatus(message) {
        controls.statusMessage.textContent = message;
    }

    function toast(message, type = 'info') {
        if (window.STGEN && typeof window.STGEN.toast === 'function') {
            window.STGEN.toast(message, type);
        }
    }

    function updateCanvasScale(options = {}) {
        if (!controls.canvasStage || !controls.canvasViewport) {
            return;
        }

        if (options.autoFit) {
            state.autoFit = true;
        }

        const page = currentPage();
        const canvasWidth = Number(page?.canvas_width || 1200);
        const canvasHeight = Number(page?.canvas_height || 675);

        let safeScale = Number(state.scale) || 1;
        if (state.autoFit) {
            const availableWidth = Math.max(240, controls.canvasStage.clientWidth - 24);
            const availableHeight = Math.max(240, controls.canvasStage.clientHeight - 24);
            const widthScale = availableWidth / canvasWidth;
            const heightScale = availableHeight / canvasHeight;
            const fitScale = Math.min(widthScale, heightScale, 1);
            safeScale = Number.isFinite(fitScale) && fitScale > 0 ? fitScale : 1;
            state.scale = safeScale;
        }

        safeScale = Math.max(0.1, Math.min(safeScale, 4));

        controls.canvasViewport.style.width = `${Math.round(canvasWidth * safeScale)}px`;
        controls.canvasViewport.style.height = `${Math.round(canvasHeight * safeScale)}px`;

        [templateSurface, previewSurface].forEach((surface) => {
            surface.style.transformOrigin = 'top left';
            surface.style.transform = `scale(${safeScale})`;
        });

        if (controls.canvasFitMeta) {
            controls.canvasFitMeta.textContent = `${Math.round(safeScale * 100)}%`;
        }
    }

    function setManualScale(targetScale) {
        state.autoFit = false;
        const baseScale = Number(state.scale) || 1;
        const next = Number.isFinite(targetScale) ? targetScale : baseScale;
        state.scale = Math.max(0.1, Math.min(next, 4));
        updateCanvasScale();
    }

    function buildUrl(path) {
        const normalized = `/${String(path || '').replace(/^\/+/, '')}`;
        return `${String(initial.entryUrl || '').replace(/\/$/, '')}?route=${encodeURIComponent(normalized)}`;
    }

    function buildAssetUrl(relativePath) {
        return `${String(initial.entryUrl || '').replace(/\/$/, '')}?asset=${encodeURIComponent(relativePath)}`;
    }

    function openEmailTemplateModal() {
        if (!controls.emailTemplateModal || !controls.emailTemplateSubject || !controls.emailTemplateBody) {
            return;
        }
        controls.emailTemplateSubject.value = state.template.email_subject || '';
        controls.emailTemplateBody.innerHTML = state.template.email_body_html || '<p>Please find your generated document attached.</p>';
        controls.emailTemplateModal.classList.remove('hidden');
        controls.emailTemplateModal.setAttribute('aria-hidden', 'false');
    }

    function closeEmailTemplateModal() {
        if (!controls.emailTemplateModal) {
            return;
        }
        controls.emailTemplateModal.classList.add('hidden');
        controls.emailTemplateModal.setAttribute('aria-hidden', 'true');
    }

    function openWhatsappTemplateModal() {
        if (!controls.whatsappTemplateModal || !controls.whatsappTemplateBody) {
            return;
        }
        controls.whatsappTemplateBody.value = state.template.whatsapp_body_text || 'Hello {{first_name}}, your document from PMDIUC STGEN is ready.';
        controls.whatsappTemplateModal.classList.remove('hidden');
        controls.whatsappTemplateModal.setAttribute('aria-hidden', 'false');
    }

    function closeWhatsappTemplateModal() {
        if (!controls.whatsappTemplateModal) {
            return;
        }
        controls.whatsappTemplateModal.classList.add('hidden');
        controls.whatsappTemplateModal.setAttribute('aria-hidden', 'true');
    }

    function saveEmailTemplateModal() {
        const subject = controls.emailTemplateSubject?.value.trim() || '';
        const bodyHtml = normalizeEditorHtml(controls.emailTemplateBody?.innerHTML || '');
        state.template.email_subject = subject;
        state.template.email_body_html = bodyHtml;
        renderEmailTemplateSummary();
        closeEmailTemplateModal();
        setStatus(subject || stripHtml(bodyHtml)
            ? 'Email template updated for this template.'
            : 'Email template cleared for this template.');
        toast(subject || stripHtml(bodyHtml)
            ? 'Email template updated.'
            : 'Email template cleared.', 'success');
    }

    function saveWhatsappTemplateModal() {
        const bodyText = String(controls.whatsappTemplateBody?.value || '').trim();
        state.template.whatsapp_body_text = bodyText;
        renderEmailTemplateSummary();
        closeWhatsappTemplateModal();
        setStatus(bodyText ? 'WhatsApp template updated for this template.' : 'WhatsApp template cleared for this template.');
        toast(bodyText ? 'WhatsApp template updated.' : 'WhatsApp template cleared.', 'success');
    }

    function handleEditorToolbarClick(event) {
        const button = event.target.closest('[data-editor-action]');
        if (!button) {
            return;
        }
        event.preventDefault();
        controls.emailTemplateBody?.focus();
        const action = button.getAttribute('data-editor-action');
        if (action === 'createLink') {
            const url = window.prompt('Enter URL', 'https://');
            if (!url) {
                return;
            }
            document.execCommand('createLink', false, url);
            return;
        }
        document.execCommand(action || '', false);
    }

    function getCurrentDatePreview() {
        const now = new Date();
        const day = String(now.getDate()).padStart(2, '0');
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const year = String(now.getFullYear());
        return `${day}-${month}-${year}`;
    }

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function stripHtml(value) {
        const container = document.createElement('div');
        container.innerHTML = String(value || '');
        return (container.textContent || container.innerText || '').trim();
    }

    function normalizeEditorHtml(value) {
        const container = document.createElement('div');
        container.innerHTML = String(value || '').trim();
        return container.innerHTML === '<br>' ? '' : container.innerHTML;
    }
})();
