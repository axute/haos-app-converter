// E2E-Tests im echten Browser: npm run test:e2e (einmalig vorher: npx playwright install chromium,
// unter Linux mit --with-deps). Der PHP-Server läuft mit eigenem Datenverzeichnis und dem crane-Stub,
// wie tests/bootstrap.php – ohne Netz und ohne Registry.
import { defineConfig, devices } from '@playwright/test';
import { prepareDataDir, serverCommand, serverEnv } from './tests/support/php-server.js';

const port = Number(process.env.E2E_PORT ?? 8765);

// Ein Datenverzeichnis pro Lauf. Die Config wird auch in den Test-Workern geladen – dort das des Hauptprozesses nehmen.
if (!process.env.E2E_DATA_DIR) {
    process.env.E2E_DATA_DIR = prepareDataDir('haos-converter-e2e-');
}
const [command, args] = serverCommand(port);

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
        command: [command, ...args].join(' '),
        url: `http://127.0.0.1:${port}/`,
        reuseExistingServer: false,
        timeout: 30_000,
        env: serverEnv(process.env.E2E_DATA_DIR),
    },
});
