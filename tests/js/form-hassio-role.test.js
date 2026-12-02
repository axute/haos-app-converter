/**
 * hassio_role im Formular: Auswahl neben hassio_api, nur mit hassio_api wählbar.
 * Ohne hassio_role-Key nimmt Home Assistant "default" – das Formular zeigt genau das an.
 */
import { test, before } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const formTemplate = readFileSync(new URL('../../templates/fragments/converter-form.html.twig', import.meta.url), 'utf8');
const apiResponses = {
    '/apps/no_role': { hassio_api: true },
    '/apps/manager_role': { hassio_api: true, hassio_role: 'manager' },
    '/apps/no_api': {},
};

let form;

before(async () => {
    // Nur hassio_api und die Rollen-Auswahl aus dem echten Template – der Rest braucht Twig
    const block = formTemplate.match(/<input class="form-check-input" type="checkbox" id="hassio_api">[\s\S]*?<select[\s\S]*?<\/select>/)[0];
    const dom = new JSDOM(`<form id="converterForm"><div><div>${block}</div></div></form>`);
    dom.window.scrollTo = () => {};
    globalThis.window = dom.window;
    globalThis.document = dom.window.document;
    globalThis.basePath = '';
    globalThis.fetch = async (url) => ({ ok: true, json: async () => apiResponses[url] ?? {} });
    form = await import('../../public/js/modules/form.js');
});

const role = () => document.getElementById('hassio_role');

test('form offers exactly the roles Home Assistant knows', () => {
    const values = [...role().options].map(o => o.value);
    assert.deepEqual(values, ['default', 'homeassistant', 'backup', 'manager', 'admin']);
    assert.equal(role().value, 'default', 'default is preselected for new apps');
});

test('app without hassio_role shows default', async () => {
    await form.editApp('no_role');
    assert.equal(role().value, 'default');
    assert.equal(role().disabled, false);
});

test('stored role is shown', async () => {
    await form.editApp('manager_role');
    assert.equal(role().value, 'manager');
});

test('role is locked without hassio_api', async () => {
    await form.editApp('no_api');
    assert.equal(role().disabled, true);

    document.getElementById('hassio_api').checked = true;
    form.syncHassioRole();
    assert.equal(role().disabled, false);
});
