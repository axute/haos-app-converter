/**
 * Backup-Modus im Formular: Home Assistant kennt nur hot (Standard ohne Angabe) und cold.
 * Das Formular muss beim Öffnen einer App anzeigen, was HA tatsächlich tut.
 */
import { test, before } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const formTemplate = readFileSync(new URL('../../templates/fragments/converter-form.html.twig', import.meta.url), 'utf8');
const apiResponses = {
    '/apps/no_backup': {},
    '/apps/hot_backup': { backup: 'hot' },
    '/apps/cold_backup': { backup: 'cold' },
};

let form;

before(async () => {
    // Nur der Backup-Block aus dem echten Template – der Rest braucht Twig
    const backupBlock = formTemplate.match(/<label class="form-label">Backup Mode<\/label>[\s\S]*?<div class="form-text">/)[0];
    const dom = new JSDOM(`<form id="converterForm"><div>${backupBlock}</div></div></form>`);
    dom.window.scrollTo = () => {};
    globalThis.window = dom.window;
    globalThis.document = dom.window.document;
    globalThis.basePath = '';
    globalThis.fetch = async (url) => ({ ok: true, json: async () => apiResponses[url] ?? {} });
    form = await import('../../public/js/modules/form.js');
});

const checkedBackup = () => document.querySelector('input[name="backup"]:checked')?.value;

test('form offers only the backup modes Home Assistant knows', () => {
    const values = [...document.querySelectorAll('input[name="backup"]')].map(el => el.value);
    assert.deepEqual(values, ['hot', 'cold']);
    assert.equal(checkedBackup(), 'hot', 'hot is preselected for new apps');
});

test('app without backup key shows hot, because that is what Home Assistant does', async () => {
    await form.editApp('no_backup');
    assert.equal(checkedBackup(), 'hot');
});

test('stored backup modes are shown', async () => {
    await form.editApp('cold_backup');
    assert.equal(checkedBackup(), 'cold');
    await form.editApp('hot_backup');
    assert.equal(checkedBackup(), 'hot');
});
