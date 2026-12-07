// Apps anlegen, bearbeiten, Version fixieren und löschen – im echten Browser gegen den PHP-Server.
import {
    test, expect, appDir, readJson, createApp, getApp, openStartPage, listEntry,
    copyFixtureApp, dumpDirectory, openSection, readSnapshot,
} from './fixtures.js';
import { existsSync } from 'node:fs';

// Dieselben Eingaben wie in tests/js/form-submit.test.js: Der echte Browser muss genau die Dateien erzeugen,
// die tests/Snapshot/FormPayloadTest.php aus dem jsdom-Payload erzeugt (Snapshot form/new-app.files).
test('a new app is created through the form with the same files as the jsdom payload', async ({ page }) => {
    await openStartPage(page);
    await page.getByRole('button', { name: 'Create New App' }).click();

    await page.locator('#name').fill('Form New App');
    await page.locator('#description').fill('Entered in the form');
    await page.locator('#image').fill('example/webapp');
    await page.locator('#image_tag').fill('1.2.3');

    await openSection(page, 'collapseIngress');
    await page.locator('button[onclick="addPortMapping()"]').click();
    const port = page.locator('.port-mapping-row').last();
    await port.locator('.port-container').fill('8080');
    await port.locator('.port-protocol').selectOption('tcp');
    await port.locator('.port-host').fill('8080');
    await port.locator('.port-description').fill('Web');

    await openSection(page, 'collapseConfig');
    await page.locator('button[onclick="addEnvVar()"]').click();
    const env = page.locator('.env-var-row').last();
    await env.locator('.env-key').fill('TZ');
    await env.locator('.env-value').fill('Europe/Berlin');
    await env.locator('.env-editable').check();

    await page.locator('#generateBtn').click();

    await expect(page.locator('#resultMessage')).toHaveText('App has been created/updated successfully.');
    expect(dumpDirectory('form_new_app')).toBe(readSnapshot('form/new-app.files'));
    // Nach dem Speichern lädt htmx die Liste neu
    await expect(listEntry(page, 'form_new_app')).toContainText('Form New App');
});

// Bearbeiten und unverändert speichern: dieselben Dateien wie aus dem jsdom-Payload (Snapshot form/dockhand-edit.files)
test('saving an edited app without changes writes the same files as the jsdom payload', async ({ page }) => {
    copyFixtureApp('dockhand', 'form_dockhand');
    await openStartPage(page);

    await page.locator(`button[onclick="editApp('form_dockhand')"]`).click();
    await expect(page.locator('#name')).toHaveValue('dockhand');
    await page.locator('#updateBtn').click();

    await expect(page.locator('#resultMessage')).toHaveText('App has been created/updated successfully.');
    expect(dumpDirectory('form_dockhand')).toBe(readSnapshot('form/dockhand-edit.files'));
});

test('renaming an app while editing keeps the app', async ({ page, request }) => {
    const slug = await createApp(request, { name: 'E2E Edit Me' });
    await openStartPage(page);

    await page.locator(`button[onclick="editApp('${slug}')"]`).click();
    await expect(page.locator('#name')).toHaveValue('E2E Edit Me');
    await page.locator('#name').fill('E2E Renamed');
    await page.locator('#updateBtn').click();

    await expect(page.locator('#resultMessage')).toHaveText('App has been created/updated successfully.');
    expect((await getApp(request, slug)).name).toBe('E2E Renamed');
    expect(existsSync(appDir('e2e_renamed')), 'no second app').toBeFalsy();
});

test('version fixation in the list takes the version from the image tag', async ({ page, request }) => {
    const slug = await createApp(request, { name: 'E2E Fixation' });
    await openStartPage(page);

    const saved = page.waitForResponse((response) => response.url().endsWith(`/apps/${slug}/metadata`));
    await page.locator(`#vf_${slug}`).check();
    expect((await saved).ok()).toBeTruthy();

    expect(readJson(slug, 'metadata.json').version_fixation).toBe(true);
    expect((await getApp(request, slug)).version).toBe('1.2.3');
});

test('an app is deleted after confirming', async ({ page, request }) => {
    const slug = await createApp(request, { name: 'E2E Delete Me' });
    await openStartPage(page);

    await listEntry(page, slug).locator(`button[onclick="deleteApp('${slug}')"]`).click();
    await expect(page.locator('#haConfirmModal')).toBeVisible();
    await expect(page.locator('#haConfirmMessage')).toContainText(slug);
    await page.locator('#haConfirmBtn').click();

    await expect(listEntry(page, slug)).toHaveCount(0);
    expect(existsSync(appDir(slug))).toBeFalsy();
});

test('the exported converter is a system app without delete button', async ({ page, request }) => {
    const response = await request.get('/apps/haos_app_converter/convert/1.10.0');
    expect(response.ok(), await response.text()).toBeTruthy();
    await openStartPage(page);

    const entry = listEntry(page, 'haos_app_converter');
    await expect(entry).toContainText('System');
    await expect(entry.locator('button[onclick^="deleteApp("]')).toHaveCount(0);
});
