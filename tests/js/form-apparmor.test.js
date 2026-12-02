/**
 * AppArmor-Schalter im Formular: ohne apparmor-Key ist AppArmor in Home Assistant an, der Schalter zeigt das an.
 * Aus nur bei apparmor: false; ein eigener Profilname zählt als an.
 */
import { test, before } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const formTemplate = readFileSync(new URL('../../templates/fragments/converter-form.html.twig', import.meta.url), 'utf8');
const apiResponses = {
    '/apps/no_key': {},
    '/apps/switched_off': { apparmor: false },
    '/apps/custom_profile': { apparmor: 'my_profile' },
};

let form;

before(async () => {
    // Der AppArmor-Schalter und der Block für das eigene Profil aus dem echten Template
    const block = formTemplate.match(/<input class="form-check-input" type="checkbox" id="apparmor"[\s\S]*?id="apparmor_name"[^>]*>/)[0];
    const dom = new JSDOM(`<form id="converterForm"><div><div><div>${block}</div></div></div></form>`);
    dom.window.scrollTo = () => {};
    globalThis.window = dom.window;
    globalThis.document = dom.window.document;
    globalThis.basePath = '';
    globalThis.fetch = async (url) => ({ ok: true, json: async () => apiResponses[url] ?? {} });
    form = await import('../../public/js/modules/form.js');
});

const apparmor = () => document.getElementById('apparmor');

test('the template renders the switch on', () => {
    assert.equal(apparmor().checked, true);
});

test('app without apparmor key shows AppArmor on', async () => {
    apparmor().checked = false;
    await form.editApp('no_key');
    assert.equal(apparmor().checked, true);
});

test('apparmor: false shows the switch off', async () => {
    await form.editApp('switched_off');
    assert.equal(apparmor().checked, false);
});

test('a custom profile counts as on', async () => {
    await form.editApp('custom_profile');
    assert.equal(apparmor().checked, true);
    assert.equal(document.getElementById('apparmor_custom').checked, true);
    assert.equal(document.getElementById('apparmor_name').value, 'my_profile');
});
