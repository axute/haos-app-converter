/**
 * Import aus einem GitHub-Repo im Dialog: Vorschau zeigt die Apps, vorhandene sind nicht vorausgewählt,
 * ersetzt wird nur nach Rückfrage. Namen aus dem fremden Repo landen als Text, nie als HTML.
 */
import { test, before, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const modal = readFileSync(new URL('../../templates/fragments/import-modal.html.twig', import.meta.url), 'utf8');
const preview = {
    status: 'success',
    repository: 'Demo Apps',
    apps: [
        { slug: 'alpha', name: 'Alpha <img src=x onerror=alert(1)>', description: 'First app', version: '1.0.0', image: 'example/webapp:1.2.3', exists: false },
        { slug: 'beta', name: 'Beta', description: '', version: '2.0.0', image: 'example/plain:latest', exists: true, local_version: '3.0.0', local_newer: true },
    ],
};

let importer;
let requests;

before(async () => {
    const dom = new JSDOM(`<body>${modal}</body>`);
    globalThis.window = dom.window;
    globalThis.document = dom.window.document;
    globalThis.Event = dom.window.Event;
    globalThis.basePath = '';
    globalThis.alert = () => {};
    globalThis.fetch = async (url, options) => {
        const body = JSON.parse(options.body);
        requests.push({ url, body });
        const result = url === '/apps/import/preview' ? preview : { status: 'success', imported: body.slugs, skipped: [] };
        return { ok: true, json: async () => result };
    };
    importer = await import('../../public/js/modules/import.js');
});

beforeEach(async () => {
    requests = [];
    document.getElementById('importRepoUrl').value = 'https://github.com/example/demo-apps';
    await importer.loadImportPreview();
});

const checkboxes = () => [...document.querySelectorAll('#importAppList .import-app')];

test('preview lists the apps and leaves existing ones unselected', () => {
    assert.deepEqual(requests, [{ url: '/apps/import/preview', body: { url: 'https://github.com/example/demo-apps' } }]);
    assert.equal(document.getElementById('importRepoName').textContent, 'Demo Apps');
    assert.deepEqual(checkboxes().map(el => [el.value, el.checked]), [['alpha', true], ['beta', false]]);
    const listText = document.getElementById('importAppList').textContent;
    assert.ok(listText.includes('exists locally (3.0.0)'));
    assert.ok(listText.includes('local version is newer'));
    assert.equal(document.getElementById('importRunBtn').disabled, false);
});

test('names from the repository are shown as text, not HTML', () => {
    const list = document.getElementById('importAppList');
    assert.equal(list.querySelector('img'), null);
    assert.ok(list.textContent.includes('Alpha <img src=x onerror=alert(1)>'));
});

test('new apps are imported without asking', async () => {
    let asked = false;
    await importer.runImport(() => { asked = true; });

    assert.equal(asked, false);
    assert.deepEqual(requests.at(-1), { url: '/apps/import', body: { url: 'https://github.com/example/demo-apps', slugs: ['alpha'], replace: false } });
});

test('replacing an existing app needs confirmation', async () => {
    checkboxes()[1].checked = true;
    let confirmed;
    await importer.runImport((message, onConfirm) => {
        confirmed = onConfirm;
        assert.ok(message.includes('beta'));
        assert.ok(message.includes('The local version is newer for: <strong>beta</strong>'));
    });

    assert.equal(requests.at(-1).url, '/apps/import/preview', 'nothing is imported before the confirmation');
    await confirmed();
    assert.deepEqual(requests.at(-1).body, { url: 'https://github.com/example/demo-apps', slugs: ['alpha', 'beta'], replace: true });
});
