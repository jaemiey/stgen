(function () {
    const state = window.STGEN_TEMPLATES_STATE || { templates: [], entryUrl: '', listUrl: '' };
    const searchInput = document.getElementById('templates-search');
    const countLabel = document.getElementById('templates-count');
    const grid = document.getElementById('templates-grid');

    if (!grid) {
        return;
    }

    function buildUrl(path) {
        const normalized = `/${String(path || '').replace(/^\/+/, '')}`;
        return `${String(state.entryUrl || '').replace(/\/$/, '')}?route=${encodeURIComponent(normalized)}`;
    }

    function updateCount() {
        if (!countLabel) {
            return;
        }
        const cards = grid.querySelectorAll('.template-card');
        const visible = grid.querySelectorAll('.template-card:not(.is-hidden)');
        countLabel.textContent = `${visible.length} of ${cards.length} template${cards.length === 1 ? '' : 's'}`;
    }

    function applyFilter(query) {
        const needle = String(query || '').trim().toLowerCase();
        grid.querySelectorAll('.template-card').forEach((card) => {
            const name = (card.getAttribute('data-template-name') || '').toLowerCase();
            const matches = needle === '' || name.includes(needle);
            card.classList.toggle('is-hidden', !matches);
        });
        updateCount();
    }

    async function callApi(path, options = {}) {
        const response = await fetch(buildUrl(path), options);
        let result = null;
        try {
            result = await response.json();
        } catch (error) {
            throw new Error('Unexpected server response.');
        }
        if (!result || !result.ok) {
            throw new Error((result && result.message) || 'Request failed.');
        }
        return result;
    }

    function removeCardFromDom(templateId) {
        const card = grid.querySelector(`.template-card[data-template-id="${templateId}"]`);
        if (card) {
            card.remove();
        }
    }

    function toast(message, type = 'info') {
        if (window.STGEN && typeof window.STGEN.toast === 'function') {
            window.STGEN.toast(message, type);
        }
    }

    async function duplicateTemplate(templateId, button) {
        const originalLabel = button.textContent;
        button.disabled = true;
        button.textContent = 'Duplicating...';
        try {
            const result = await callApi(`/api/templates/${templateId}/duplicate`, { method: 'POST' });
            const newId = result.template && result.template.id ? result.template.id : null;
            toast('Template duplicated successfully.', 'success');
            if (newId) {
                window.location.href = `${String(state.listUrl || '').replace(/\/$/, '')}?route=/templates/${newId}`;
            } else {
                window.location.reload();
            }
        } catch (error) {
            toast(error.message || 'Could not duplicate template.', 'error');
            button.disabled = false;
            button.textContent = originalLabel;
        }
    }

    async function deleteTemplate(templateId, button) {
        const card = grid.querySelector(`.template-card[data-template-id="${templateId}"]`);
        const name = card ? card.getAttribute('data-template-name') : 'this template';
        const confirmed = window.confirm(`Delete template "${name}"? This also removes its layers and attached PDFs.`);
        if (!confirmed) {
            return;
        }
        const originalLabel = button.textContent;
        button.disabled = true;
        button.textContent = 'Deleting...';
        try {
            await callApi(`/api/templates/${templateId}`, { method: 'DELETE' });
            removeCardFromDom(templateId);
            updateCount();
            toast(`Template "${name}" deleted.`, 'success');
        } catch (error) {
            toast(error.message || 'Could not delete template.', 'error');
            button.disabled = false;
            button.textContent = originalLabel;
        }
    }

    async function renameTemplate(templateId, button) {
        const card = grid.querySelector(`.template-card[data-template-id="${templateId}"]`);
        if (!card) {
            return;
        }
        const currentName = card.getAttribute('data-template-name') || '';
        const nextName = window.prompt('Rename template', currentName);
        if (nextName === null) {
            return;
        }
        const trimmed = nextName.trim();
        if (trimmed === '' || trimmed === currentName) {
            return;
        }
        const originalLabel = button.textContent;
        button.disabled = true;
        button.textContent = 'Renaming...';
        try {
            const result = await callApi(`/api/templates/${templateId}/rename`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ name: trimmed }),
            });
            const newName = result.template && result.template.name ? result.template.name : trimmed;
            card.setAttribute('data-template-name', newName);
            const nameEl = card.querySelector('[data-name-target]');
            if (nameEl) {
                nameEl.textContent = newName;
            }
            applyFilter(searchInput ? searchInput.value : '');
            toast(`Template renamed to "${newName}".`, 'success');
        } catch (error) {
            toast(error.message || 'Could not rename template.', 'error');
        } finally {
            button.disabled = false;
            button.textContent = originalLabel;
        }
    }

    grid.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) {
            return;
        }
        event.preventDefault();
        const action = button.getAttribute('data-action');
        const templateId = button.getAttribute('data-template-id');
        if (!action || !templateId) {
            return;
        }
        if (action === 'duplicate') {
            duplicateTemplate(templateId, button);
        } else if (action === 'delete') {
            deleteTemplate(templateId, button);
        } else if (action === 'rename') {
            renameTemplate(templateId, button);
        }
    });

    if (searchInput) {
        searchInput.addEventListener('input', () => applyFilter(searchInput.value));
    }

    updateCount();
})();
