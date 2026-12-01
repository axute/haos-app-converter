/**
 * Ordner-Mappings beim Bearbeiten einer App: editApp() befüllt das Formular aus GET /apps/{slug},
 * getMapMappings() baut daraus die "map"-Einträge für POST /apps/generate.
 *
 * Als API-Antwort dienen die Snapshots der PHP-Tests (tests/__snapshots__/…/*.webui.txt) –
 * also genau das, was das Backend für diese Apps tatsächlich ausliefert.
 */
import { test, before } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const snapshotsDir = new URL('../__snapshots__/', import.meta.url);
const apiResponses = {
    '/apps/ingress_app': JSON.parse(readFileSync(new URL('generate/ingress.webui.txt', snapshotsDir), 'utf8')),
    '/apps/dockhand': JSON.parse(readFileSync(new URL('existing/dockhand.webui.txt', snapshotsDir), 'utf8')),
    // Typnamen seit Supervisor 2026.07.1 – Antwortformat wie Config::getForWebUi()
    '/apps/new_names': {
        map: [
            { type: 'app_config', read_only: false },
            { type: 'local_apps', read_only: true },
            { type: 'all_app_configs', read_only: true, path: '/configs' },
        ],
    },
};

let form;

before(async () => {
    const dom = new JSDOM('<div id="mapContainer"></div>');
    dom.window.scrollTo = () => {};
    globalThis.window = dom.window;
    globalThis.document = dom.window.document;
    globalThis.basePath = '';
    globalThis.fetch = async (url) => ({
        ok: true,
        json: async () => apiResponses[url] ?? {},
    });
    form = await import('../../public/js/modules/form.js');
});

async function openAndCollectMappings(slug) {
    await form.editApp(slug);
    return form.getMapMappings();
}

test('backend delivers read_only flags for the ingress app', () => {
    assert.deepEqual(apiResponses['/apps/ingress_app'].map, [
        { type: 'share', read_only: false },
        { type: 'ssl', read_only: true },
        { type: 'homeassistant_config', read_only: true, path: '/ha' },
    ]);
});

test('read-only mappings stay read-only when an app is opened and saved', async () => {
    assert.deepEqual(await openAndCollectMappings('ingress_app'), [
        { folder: 'share', mode: 'rw', path: null },
        { folder: 'ssl', mode: 'ro', path: null },
        { folder: 'homeassistant_config', mode: 'ro', path: '/ha' },
    ]);
});

test('new type names (app_config, local_apps, all_app_configs) are kept by the form', async () => {
    assert.deepEqual(await openAndCollectMappings('new_names'), [
        { folder: 'app_config', mode: 'rw', path: null },
        { folder: 'local_apps', mode: 'ro', path: null },
        { folder: 'all_app_configs', mode: 'ro', path: '/configs' },
    ]);
});

test('legacy "config" mapping keeps the Home Assistant config at /config', async () => {
    // dockhand stammt aus einer älteren Version, in der config.yaml steht map: [{type: config, read_only: false}].
    // Laut HA-Doku hängt das alte "config" die HA-Konfiguration unter /config ein; der Ersatz
    // homeassistant_config nutzt /homeassistant – für gleiches Verhalten also mit path: /config
    // (https://contributors.home-assistant.io/apps/reference/configuration/, Abschnitt "Folders").
    // Das Backend liefert es dem Formular bereits umgestellt (Config::getForWebUi).
    assert.deepEqual(apiResponses['/apps/dockhand'].map, [{ type: 'homeassistant_config', read_only: false, path: '/config' }]);

    assert.deepEqual(await openAndCollectMappings('dockhand'), [
        { folder: 'homeassistant_config', mode: 'rw', path: '/config' },
    ]);
});
