/**
 * AppArmor-Schalter im Formular: ohne apparmor-Key ist AppArmor in Home Assistant an, der Schalter zeigt das an.
 * Aus nur bei apparmor: false. Eigenes Profil: apparmor_profile (frühere Versionen: Profilname in apparmor).
 */
import { test, before } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const formTemplate = readFileSync(new URL('../../templates/fragments/converter-form.html.twig', import.meta.url), 'utf8');
const apiResponses = {
    '/apps/no_key': {},
    '/apps/switched_off': { apparmor: false },
    '/apps/custom_profile': { apparmor_profile: true },
    '/apps/old_profile_name': { apparmor: 'my_profile' },
    '/apps/profile_but_off': { apparmor: false, apparmor_profile: true },
};

let form;

before(async () => {
    // Der AppArmor-Schalter und der Block für das eigene Profil aus dem echten Template
    const block = formTemplate.match(/<input class="form-check-input" type="checkbox" id="apparmor"[\s\S]*?id="apparmor_custom"[^>]*>/)[0];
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

const custom = () => document.getElementById('apparmor_custom');

test('an own profile is shown with AppArmor on', async () => {
    await form.editApp('custom_profile');
    assert.equal(apparmor().checked, true);
    assert.equal(custom().checked, true);
});

test('a profile name of older versions counts as own profile', async () => {
    await form.editApp('old_profile_name');
    assert.equal(apparmor().checked, true);
    assert.equal(custom().checked, true);
});

test('AppArmor off wins over the profile flag', async () => {
    await form.editApp('profile_but_off');
    assert.equal(apparmor().checked, false);
    assert.equal(custom().checked, false);
});

test('the form has no profile name field any more', () => {
    assert.equal(document.getElementById('apparmor_name'), null);
});
