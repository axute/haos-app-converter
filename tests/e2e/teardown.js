// Datenverzeichnis des Laufs wegräumen (angelegt in playwright.config.js)
import { rmSync } from 'node:fs';

export default function teardown() {
    if (process.env.E2E_DATA_DIR) {
        rmSync(process.env.E2E_DATA_DIR, { recursive: true, force: true });
    }
}
