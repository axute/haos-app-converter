// Schalter "MCP server": die Felder erscheinen erst mit dem Schalter, gespeichert wird discovery: [mcp]
// und die Variablen, mit denen run.sh den Server beim Start bei Home Assistant anmeldet.
import { test, expect, appDir, getApp, openStartPage, openSection } from './fixtures.js';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

test('the MCP switch is saved and loaded again', async ({ page, request }) => {
    await openStartPage(page);
    await page.getByRole('button', { name: 'Create New App' }).click();
    await page.locator('#name').fill('E2E MCP App');
    await page.locator('#image').fill('example/webapp');
    await page.locator('#image_tag').fill('1.2.3');

    await openSection(page, 'collapseFeatures');
    await expect(page.locator('#mcp_container')).toBeHidden();
    await page.locator('#mcp_enabled').check();
    await expect(page.locator('#mcp_container')).toBeVisible();
    await page.locator('#mcp_port').fill('5678');
    await page.locator('#mcp_path').fill('/mcp-server/http');
    await page.locator('#generateBtn').click();

    await expect(page.locator('#resultMessage')).toHaveText('App has been created/updated successfully.');
    const configYaml = readFileSync(join(appDir('e2e_mcp_app'), 'config.yaml'), 'utf8');
    expect(configYaml).toMatch(/^discovery:\n {2}- mcp$/m);
    expect(configYaml).toContain("HAOS_CONVERTER_MCP_PORT: '5678'");
    expect(configYaml).toContain('HAOS_CONVERTER_MCP_PATH: /mcp-server/http');
    expect((await getApp(request, 'e2e_mcp_app')).quirks).toBe(true);

    // Neu laden und bearbeiten: der Schalter zeigt die gespeicherten Werte
    await openStartPage(page);
    await page.locator(`button[onclick="editApp('e2e_mcp_app')"]`).click();
    await openSection(page, 'collapseFeatures');
    await expect(page.locator('#mcp_enabled')).toBeChecked();
    await expect(page.locator('#mcp_port')).toHaveValue('5678');
    await expect(page.locator('#mcp_path')).toHaveValue('/mcp-server/http');
});
