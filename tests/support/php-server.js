// PHP-Server für Tests, die die echte App über HTTP brauchen (E2E mit Playwright, MCP-Client-Test): eigenes
// Datenverzeichnis mit crane- und bashio-Cache, crane-Stub im PATH und ein MCP-Token – wie tests/bootstrap.php,
// ohne Netz und ohne Registry.
import { spawn, spawnSync } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { delimiter, join, resolve } from 'node:path';

export const root = resolve(import.meta.dirname, '../..');

export const MCP_TOKEN = 'test-mcp-token';

/** Gibt es ein PHP, das die App ausführen kann (8.5 mit zip)? Sonst werden Tests mit Server übersprungen */
export const hasPhp = spawnSync('php', ['-r', 'exit(PHP_VERSION_ID >= 80500 && extension_loaded("zip") ? 0 : 1);']).status === 0;

export function prepareDataDir(prefix = 'haos-converter-') {
    const dataDir = mkdtempSync(join(tmpdir(), prefix));
    mkdirSync(join(dataDir, '.cache'));
    const craneFixtures = join(root, 'tests/fixtures/crane');
    for (const file of readdirSync(craneFixtures).filter((name) => name.endsWith('.json'))) {
        copyFileSync(join(craneFixtures, file), join(dataDir, '.cache', `crane.${file}`));
    }
    // bashio-Versionen wie im jsdom-Test (tests/js/form-submit.test.js) – sonst fragt der Server GitHub
    writeFileSync(join(dataDir, '.cache', 'bashio_versions.json'), JSON.stringify(['0.17.5', '0.16.3']));
    writeFileSync(join(dataDir, '.cache', 'mcp_token'), MCP_TOKEN);
    return dataDir;
}

/** Umgebung für php -S */
export function serverEnv(dataDir) {
    const stubs = join(root, 'tests/stubs');
    return {
        CONVERTER_DATA_DIR: dataDir,
        CONVERTER_MCP_TOKEN_FILE: join(dataDir, '.cache', 'mcp_token'),
        CRANE: join(stubs, process.platform === 'win32' ? 'crane.bat' : 'crane'),
        PATH: stubs + delimiter + process.env.PATH,
    };
}

export function serverCommand(port) {
    return ['php', ['-q', '-S', `127.0.0.1:${port}`, '-t', 'public', 'tests/e2e/router.php']];
}

/** php -S starten und warten, bis er antwortet; stop() beendet ihn und räumt das Datenverzeichnis weg */
export async function startPhpServer(port) {
    const dataDir = prepareDataDir();
    const [command, args] = serverCommand(port);
    const server = spawn(command, args, { cwd: root, env: { ...process.env, ...serverEnv(dataDir) }, stdio: 'ignore' });
    const url = `http://127.0.0.1:${port}`;
    for (let i = 0; i < 100; i++) {
        try {
            // Antwort auslesen, sonst bleibt die Verbindung offen und stört nach stop()
            await (await fetch(url + '/', { headers: { Connection: 'close' } })).arrayBuffer();
            break;
        } catch {
            await new Promise((done) => setTimeout(done, 100));
        }
    }
    return {
        url,
        dataDir,
        async stop() {
            const exited = new Promise((done) => server.once('exit', done));
            server.kill();
            await exited;
            rmSync(dataDir, { recursive: true, force: true });
        },
    };
}
