/**
 * Formular → Backend: Was schickt handleConverterSubmit an /apps/generate?
 *
 * Läuft auf dem echten Formular-Template. Die Payloads landen als Snapshots in tests/__snapshots__/form/ –
 * tests/Snapshot/FormPayloadTest.php schickt genau diese Payloads durch die Slim-App und prüft die erzeugten Dateien.
 * Nach gewollten Änderungen: UPDATE_SNAPSHOTS=1 npm test, dann die PHP-Tests laufen lassen.
 */
import { test, before, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { JSDOM } from 'jsdom';

const root = new URL('../../', import.meta.url);
const formTemplate = readFileSync(new URL('templates/fragments/converter-form.html.twig', root), 'utf8');
// So liefert GET /apps/dockhand die App (Snapshot aus tests/Snapshot/ExistingAppTest.php)
const dockhand = JSON.parse(readFileSync(new URL('tests/__snapshots__/existing/dockhand.webui.txt', root), 'utf8'));

let form;
let api;
let sent = null;
const requested = [];

// Stellvertreter für EasyMDE und CodeMirror (in app.js aus dem CDN geladen)
const easyMDE = { text: '', value(v) { if (v === undefined) return this.text; this.text = v; }, codemirror: { refresh() {} } };
const startupScriptEditor = { text: '', getValue() { return this.text; }, setValue(v) { this.text = v; }, refresh() {} };

function assertMatchesSnapshot(name, actual) {
    const file = fileURLToPath(new URL(`tests/__snapshots__/form/${name}.json`, root));
    const json = JSON.stringify(actual, null, 4) + '\n';
    if (!existsSync(file) || process.env.UPDATE_SNAPSHOTS === '1') {
        mkdirSync(dirname(file), { recursive: true });
        writeFileSync(file, json);
        return;
    }
    assert.equal(json, readFileSync(file, 'utf8').replaceAll('\r\n', '\n'), `Snapshot form/${name} differs`);
}

before(async () => {
    const dom = new JSDOM(`<div id="appSelection"></div><button id="cancelBtn"></button>${formTemplate}`);
    dom.window.scrollTo = () => {};
    dom.window.bashioVersions = [];
    globalThis.window = dom.window;
    globalThis.document = dom.window.document;
    globalThis.Event = dom.window.Event;
    globalThis.basePath = '';
    globalThis.bootstrap = { Collapse: { getOrCreateInstance: () => ({ show() {}, hide() {} }) } };
    globalThis.fetch = async (url, options = {}) => {
        if (url === '/apps/generate') {
            sent = JSON.parse(options.body);
            return { ok: true, json: async () => ({ status: 'success', slug: sent.slug || 'new', path: '/data/x' }) };
        }
        requested.push(url);
        const answers = {
            '/apps/dockhand': dockhand,
            '/apps/with_mcp': { ...dockhand, mcp: { enabled: true, port: 5678, path: '/mcp-server/http', token_var: 'MCP_TOKEN' } },
            '/bashio-versions': ['0.17.5', '0.16.3'],
            '/image/example/debian-based/pm/v1.0.17': { pm: 'apt' },
        };
        return { ok: true, json: async () => structuredClone(answers[url] ?? {}) };
    };
    form = await import('../../public/js/modules/form.js');
    // app.js lädt die bashio-Versionen beim Start
    api = await import('../../public/js/modules/api.js');
    await api.fetchBashioVersions();
});

beforeEach(() => {
    sent = null;
    requested.length = 0;
});

const field = (id) => document.getElementById(id);

async function submit() {
    await form.handleConverterSubmit(easyMDE, startupScriptEditor);
    assert.ok(sent, 'the form was sent to /apps/generate');
    return sent;
}

test('a new app sends what was entered', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    form.startNew(easyMDE, startupScriptEditor);
    field('name').value = 'My New App';
    field('description').value = 'Entered in the form';
    field('image').value = 'example/webapp';
    field('image_tag').value = '1.2.3';
    form.addPortMapping('8080', '8080', 'tcp', 'Web');
    form.addEnvVar('TZ', 'Europe/Berlin', true);

    const payload = await submit();

    assert.equal(payload.slug, '', 'a new app gets its slug from the name');
    assertMatchesSnapshot('new-app.payload', payload);
});

test('editing an app without changes sends the app as loaded', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    await form.editApp('dockhand', easyMDE, startupScriptEditor);

    const payload = await submit();

    assert.equal(payload.slug, 'dockhand');
    assertMatchesSnapshot('dockhand-edit.payload', payload);
});

test('renaming an app while editing keeps its slug', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    await form.editApp('dockhand', easyMDE, startupScriptEditor);
    field('name').value = 'Dockhand Renamed';

    const payload = await submit();

    assert.equal(payload.name, 'Dockhand Renamed');
    assert.equal(payload.slug, 'dockhand', 'otherwise the backend creates a new app "dockhand_renamed"');
});

test('the package manager of the loaded app is not detected again', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    await form.editApp('dockhand', easyMDE, startupScriptEditor);

    await api.detectPM();

    assert.equal(field('detected_pm').value, 'apk');
    assert.ok(!requested.some((url) => url.includes('/pm/')), 'no detection for the same image');
});

test('another image gets its package manager detected and sent', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    await form.editApp('dockhand', easyMDE, startupScriptEditor);
    field('image').value = 'example/debian-based';

    // So ruft das Formular es beim Ändern des Images auf (onchange im Template)
    await api.detectPM();
    const payload = await submit();

    assert.equal(payload.detected_pm, 'apt', 'the old "apk" of fnsys/dockhand must not be kept');
});

test('the MCP switch sends port, path and token variable', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    form.startNew(easyMDE, startupScriptEditor);
    assert.equal(field('mcp_enabled').checked, false);
    assert.equal(field('mcp_container').style.display, 'none', 'fields hidden while the switch is off');
    field('name').value = 'MCP App';
    field('image').value = 'example/webapp';
    field('mcp_enabled').checked = true;
    form.syncMcp();
    field('mcp_port').value = '5678';
    field('mcp_path').value = '/mcp-server/http';
    field('mcp_token_var').value = 'MCP_TOKEN';

    const payload = await submit();

    assert.equal(field('mcp_container').style.display, '');
    assert.deepEqual(
        { enabled: payload.mcp_enabled, port: payload.mcp_port, path: payload.mcp_path, token: payload.mcp_token_var },
        { enabled: true, port: 5678, path: '/mcp-server/http', token: 'MCP_TOKEN' },
    );
    assert.equal('discovery' in payload, false, 'discovery is no longer a plain switch');
});

test('editing an app shows its MCP settings', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    await form.editApp('with_mcp', easyMDE, startupScriptEditor);

    assert.equal(field('mcp_enabled').checked, true);
    assert.equal(field('mcp_port').value, '5678');
    assert.equal(field('mcp_path').value, '/mcp-server/http');
    assert.equal(field('mcp_token_var').value, 'MCP_TOKEN');

    await form.editApp('dockhand', easyMDE, startupScriptEditor);
    assert.equal(field('mcp_enabled').checked, false, 'an app without MCP resets the switch');
});
