// E2E-Tests im echten Browser: npm run test:e2e (einmalig vorher: npx playwright install chromium,
// unter Linux mit --with-deps). Der PHP-Server läuft mit eigenem Datenverzeichnis und dem crane-Stub,
// wie tests/bootstrap.php – ohne Netz und ohne Registry.
import { defineConfig, devices } from '@playwright/test';
import { copyFileSync, mkdirSync, mkdtempSync, readdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { delimiter, join, resolve } from 'node:path';

const root = resolve(import.meta.dirname);
const port = Number(process.env.E2E_PORT ?? 8765);

// Ein Datenverzeichnis pro Lauf. Die Config wird auch in den Test-Workern geladen – dort das des Hauptprozesses nehmen.
if (!process.env.E2E_DATA_DIR) {
    const dataDir = mkdtempSync(join(tmpdir(), 'haos-converter-e2e-'));
    mkdirSync(join(dataDir, '.cache'));
    const craneFixtures = join(root, 'tests/fixtures/crane');
    for (const file of readdirSync(craneFixtures).filter((name) => name.endsWith('.json'))) {
        copyFileSync(join(craneFixtures, file), join(dataDir, '.cache', `crane.${file}`));
    }
    // bashio-Versionen wie im jsdom-Test (tests/js/form-submit.test.js) – sonst fragt der Server GitHub
    writeFileSync(join(dataDir, '.cache', 'bashio_versions.json'), JSON.stringify(['0.17.5', '0.16.3']));
    process.env.E2E_DATA_DIR = dataDir;
}

const stubs = join(root, 'tests/stubs');

export default defineConfig({
    testDir: 'tests/e2e',
    globalTeardown: './tests/e2e/teardown.js',
    // Alle Tests teilen sich Server und Datenverzeichnis
    workers: 1,
    fullyParallel: false,
    retries: 0,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        trace: 'retain-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        command: `php -q -S 127.0.0.1:${port} -t public tests/e2e/router.php`,
        url: `http://127.0.0.1:${port}/`,
        reuseExistingServer: false,
        timeout: 30_000,
        env: {
            CONVERTER_DATA_DIR: process.env.E2E_DATA_DIR,
            CRANE: join(stubs, process.platform === 'win32' ? 'crane.bat' : 'crane'),
            PATH: stubs + delimiter + process.env.PATH,
        },
    },
});
