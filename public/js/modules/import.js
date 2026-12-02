// Apps aus einem GitHub-Repo importieren: Vorschau laden, Apps wählen, importieren.
// Namen und Beschreibungen kommen aus einem fremden Repo – nur als Text einsetzen, nie als HTML.
import { haAlert, haConfirm } from './ui.js';

let previewUrl = '';

const escapeHtml = (text) => String(text).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));

function setBusy(busy) {
    document.getElementById('importProgress')?.classList.toggle('d-none', !busy);
    const loadBtn = document.getElementById('importLoadBtn');
    if (loadBtn) loadBtn.disabled = busy;
}

function renderApps(apps) {
    const list = document.getElementById('importAppList');
    list.replaceChildren();
    apps.forEach(app => {
        const label = document.createElement('label');
        label.className = 'list-group-item d-flex gap-2 align-items-start';

        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.className = 'form-check-input mt-1 import-app';
        checkbox.value = app.slug;
        checkbox.checked = !app.exists;
        checkbox.dataset.exists = app.exists ? '1' : '0';
        checkbox.dataset.localNewer = app.local_newer ? '1' : '0';

        const text = document.createElement('div');
        const title = document.createElement('div');
        const name = document.createElement('strong');
        name.textContent = app.name;
        const meta = document.createElement('span');
        meta.className = 'text-muted small ms-2';
        meta.textContent = [app.slug, app.version, app.image].filter(Boolean).join(' · ');
        title.append(name, meta);
        if (app.exists) {
            const badge = document.createElement('span');
            badge.className = 'badge bg-warning text-dark ms-2';
            badge.textContent = app.local_version ? `exists locally (${app.local_version})` : 'exists locally';
            title.append(badge);
            if (app.local_newer) {
                const newer = document.createElement('span');
                newer.className = 'badge bg-danger ms-1';
                newer.textContent = 'local version is newer';
                newer.title = `Replacing would go back from ${app.local_version} to ${app.version}`;
                title.append(newer);
            }
        }
        text.append(title);
        if (app.description) {
            const description = document.createElement('div');
            description.className = 'small text-muted';
            description.textContent = app.description;
            text.append(description);
        }

        label.append(checkbox, text);
        list.append(label);
    });
    document.getElementById('importExistsHint')?.classList.toggle('d-none', !apps.some(app => app.exists));
    document.getElementById('importRunBtn').disabled = apps.length === 0;
}

export async function loadImportPreview() {
    const url = document.getElementById('importRepoUrl').value.trim();
    document.getElementById('importRepoName').textContent = '';
    renderApps([]);
    previewUrl = '';
    if (!url) return;

    setBusy(true);
    try {
        const response = await fetch(`${basePath}/apps/import/preview`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ url })
        });
        const result = await response.json();
        if (result.status !== 'success') {
            haAlert('Could not load the repository: ' + escapeHtml(result.message), 'Error');
            return;
        }
        previewUrl = url;
        document.getElementById('importRepoName').textContent = result.repository || url;
        if (result.apps.length === 0) {
            haAlert('No apps found in this repository.', 'Info');
        }
        renderApps(result.apps);
    } catch (e) {
        haAlert('An error occurred: ' + escapeHtml(e.message), 'Error');
    } finally {
        setBusy(false);
    }
}

async function postImport(slugs, replace) {
    setBusy(true);
    try {
        const response = await fetch(`${basePath}/apps/import`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ url: previewUrl, slugs, replace })
        });
        const result = await response.json();
        if (result.status !== 'success') {
            haAlert('Import failed: ' + escapeHtml(result.message), 'Error');
            return;
        }
        let message = result.imported.length
            ? `Imported: ${result.imported.map(escapeHtml).join(', ')}`
            : 'No app was imported.';
        if (result.skipped.length) {
            message += '<br>Skipped:<br>' + result.skipped.map(s => escapeHtml(`${s.slug}: ${s.message}`)).join('<br>');
        }
        if (result.imported.length) {
            const modalEl = document.getElementById('importModal');
            if (typeof bootstrap !== 'undefined' && modalEl) bootstrap.Modal.getInstance(modalEl)?.hide();
            document.body.dispatchEvent(new Event('reload'));
        }
        haAlert(message, result.skipped.length ? 'Import finished with warnings' : 'Success');
    } catch (e) {
        haAlert('An error occurred: ' + escapeHtml(e.message), 'Error');
    } finally {
        setBusy(false);
    }
}

// confirm ist für Tests austauschbar
export async function runImport(confirm = haConfirm) {
    const selected = [...document.querySelectorAll('#importAppList .import-app:checked')];
    if (selected.length === 0) {
        haAlert('Please select at least one app.', 'Warning');
        return;
    }
    const slugs = selected.map(el => el.value);
    const existing = selected.filter(el => el.dataset.exists === '1').map(el => el.value);
    const downgrades = selected.filter(el => el.dataset.localNewer === '1').map(el => el.value);
    if (existing.length === 0) {
        return postImport(slugs, false);
    }
    const downgradeNote = downgrades.length
        ? `<br><br>The local version is newer for: <strong>${downgrades.map(escapeHtml).join(', ')}</strong>`
        : '';
    confirm(
        `These apps already exist and will be replaced by the version from the repository. Local changes are lost:<br><strong>${existing.map(escapeHtml).join(', ')}</strong>${downgradeNote}`,
        () => postImport(slugs, true),
        'Replace existing apps',
        'Replace',
        'btn-danger'
    );
}
