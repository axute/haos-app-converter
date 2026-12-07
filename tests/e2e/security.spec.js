// Werte aus gespeicherten oder importierten Apps und Meldungen vom Server dürfen im Browser nie als HTML laufen.
import { test, expect, createApp, getApp, openStartPage, openSection } from './fixtures.js';

const attack = (marker) => `"><img src=x onerror="window.__xss='${marker}'">`;

test('values of a loaded app stay text in the form', async ({ page, request }) => {
    const slug = await createApp(request, {
        name: 'E2E Hostile Values',
        env_vars: [{ key: 'EVIL', value: attack('env'), editable: false }],
        ports_data: { ports: { '8080/tcp': 8080 }, descriptions: { '8080/tcp': attack('port') } },
    });
    await openStartPage(page);

    await page.locator(`button[onclick="editApp('${slug}')"]`).click();
    await expect(page.locator('#name')).toHaveValue('E2E Hostile Values');

    await openSection(page, 'collapseConfig');
    await expect(page.locator('.env-var-row .env-value').last()).toHaveValue(attack('env'));
    await openSection(page, 'collapseIngress');
    await expect(page.locator('.port-mapping-row .port-description').last()).toHaveValue(attack('port'));
    expect(await page.evaluate(() => window.__xss)).toBeUndefined();

    // Unverändert speichern: die Werte kommen genau so zurück
    await page.locator('#updateBtn').click();
    await expect(page.locator('#resultMessage')).toHaveText('App has been created/updated successfully.');
    const app = await getApp(request, slug);
    expect(app.env_vars.find((env) => env.key === 'EVIL').value).toBe(attack('env'));
    expect(app.ports_description['8080/tcp']).toBe(attack('port'));
});

test('error messages from the server are shown as text', async ({ page }) => {
    await openStartPage(page);
    await page.getByRole('button', { name: 'Create New App' }).click();
    await page.locator('#name').fill('E2E Hostile Image');
    // Unbekanntes Image: die Fehlermeldung des Servers enthält den Namen
    const image = `x<img src=x onerror="window.__xss='message'">`;
    await page.locator('#image').fill(image);
    await page.locator('#generateBtn').click();

    await expect(page.locator('#haAlertModal')).toBeVisible();
    await expect(page.locator('#haAlertMessage')).toContainText(image);
    expect(await page.evaluate(() => window.__xss)).toBeUndefined();
});
