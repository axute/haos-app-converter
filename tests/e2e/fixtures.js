// Gemeinsame Helfer der E2E-Tests: Datenverzeichnis des PHP-Servers und ein page-Fixture, das bei
// JavaScript-Fehlern im Browser fehlschlägt.
import { test as base, expect } from '@playwright/test';
import { createHash } from 'node:crypto';
import { cpSync, existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

export { expect };

export const dataDir = process.env.E2E_DATA_DIR;

export const appDir = (slug) => join(dataDir, slug);

export const appExists = (slug) => existsSync(join(appDir(slug), 'config.yaml'));

export const readJson = (slug, file) => JSON.parse(readFileSync(join(appDir(slug), file), 'utf8'));

export const test = base.extend({
    page: async ({ page }, use) => {
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await use(page);
        expect(errors, 'JavaScript errors in the browser').toEqual([]);
    },
});

/** App über die API anlegen – schneller als über das Formular, für Tests, die eine vorhandene App brauchen */
export async function createApp(request, data) {
    const response = await request.post('/apps/generate', {
        data: { image: 'example/webapp', image_tag: '1.2.3', version: '1.0.0', ...data },
    });
    expect(response.ok(), await response.text()).toBeTruthy();
    return (await response.json()).slug;
}

/** App so lesen, wie das Formular sie bekommt */
export async function getApp(request, slug) {
    const response = await request.get(`/apps/${slug}`);
    expect(response.ok()).toBeTruthy();
    return response.json();
}

/** Startseite öffnen und warten, bis htmx die App-Liste geladen hat */
export async function openStartPage(page) {
    await page.goto('/');
    await expect(page.locator('#appList')).toBeVisible();
}

/** Eintrag einer App in der Liste */
export const listEntry = (page, slug) => page.locator('#appList .list-group-item').filter({ has: page.locator(`#app-info-${slug}`) });

export const snapshotsDir = new URL('../__snapshots__/', import.meta.url);

/** Snapshot-Datei aus tests/__snapshots__, z. B. 'form/new-app.files' */
export const readSnapshot = (name) => readFileSync(new URL(`${name}.txt`, snapshotsDir), 'utf8').replaceAll('\r\n', '\n');

/** Fixture-App aus tests/fixtures/apps unter dem Slug ins Datenverzeichnis kopieren */
export function copyFixtureApp(fixture, slug) {
    cpSync(new URL(`../fixtures/apps/${fixture}`, import.meta.url), appDir(slug), { recursive: true });
}

/** Alle Dateien eines App-Verzeichnisses als ein Text – genau wie SnapshotTrait::dumpDirectory() in PHP */
export function dumpDirectory(slug) {
    const dir = appDir(slug);
    const files = readdirSync(dir).filter((file) => statSync(join(dir, file)).isFile()).sort();
    return files.map((file) => {
        const bytes = readFileSync(join(dir, file));
        const content = file.endsWith('.png')
            ? 'binary, md5: ' + createHash('md5').update(bytes).digest('hex')
            : bytes.toString('utf8').replaceAll('\r\n', '\n').replace(/\n+$/, '');
        return `===== ${file} =====\n${content}`;
    }).join('\n\n') + '\n';
}

/** Abschnitt des Formular-Akkordeons öffnen (z. B. 'collapseConfig'), falls er zu ist */
export async function openSection(page, id) {
    const section = page.locator(`#${id}`);
    if (!(await section.evaluate((el) => el.classList.contains('show')))) {
        await page.locator(`[data-bs-target="#${id}"]`).click();
    }
    await expect(section).toHaveClass(/\bshow\b/);
}
