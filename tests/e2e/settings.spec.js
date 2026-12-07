// Einstellungen im Browser speichern: repository.yaml für Home Assistant, .converter.json für den Converter.
import { test, expect, dataDir, openStartPage } from './fixtures.js';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

test.afterAll(async ({ request }) => {
    // Andere Tests erwarten die Standard-Typnamen
    await request.post('/settings', { data: { name: 'My HAOS App Repository', maintainer: 'HAOS App Converter', map_type_names: 'legacy' } });
});

test('settings are saved and shown again', async ({ page }) => {
    await openStartPage(page);
    await page.getByRole('button', { name: 'Settings' }).click();
    await expect(page.locator('#settingsView')).toBeVisible();

    await page.locator('#repo_name').fill('E2E Repository');
    await page.locator('#repo_maintainer').fill('E2E Maintainer');
    await page.locator('#repo_url').fill('https://github.com/example/e2e');
    await page.locator('#map_type_names').selectOption('app');
    await page.getByRole('button', { name: 'Save Settings' }).click();

    await expect(page.locator('#settingsResult')).toBeVisible();
    const repositoryYaml = readFileSync(join(dataDir, 'repository.yaml'), 'utf8');
    expect(repositoryYaml).toContain('E2E Repository');
    expect(repositoryYaml).toContain('E2E Maintainer');
    expect(repositoryYaml).toContain('https://github.com/example/e2e');
    expect(JSON.parse(readFileSync(join(dataDir, '.converter.json'), 'utf8'))).toEqual({ map_type_names: 'app' });

    // Neu laden: das Formular zeigt die gespeicherten Werte
    await openStartPage(page);
    await page.getByRole('button', { name: 'Settings' }).click();
    await expect(page.locator('#repo_name')).toHaveValue('E2E Repository');
    await expect(page.locator('#map_type_names')).toHaveValue('app');
});
