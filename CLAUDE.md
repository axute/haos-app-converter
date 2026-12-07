# HAOS App Converter

## Projektstruktur
- Das Projekt verwendet Slim Framework 4, Javascript und Twig Templates
- `/data` beinhaltet generierte Apps
- `converter` ist das Projekt/Tool selber
- `/src/` ist der PHP-8.5 Teil
- `/public/` ist der Ressourcen root
- `/src/Service/` enthält die Logik für Apps und Images (`AppService`, `ImageService`); Controller und MCP-Werkzeuge rufen nur diese auf
- `/src/Mcp/` ist der MCP-Server unter `/mcp` (Paket `mcp/sdk`, vor 1.0 – nur dort benutzen), ohne Sitzungen
- `/src/Http/Application.php` erzeugt die Slim-App mit Middleware, Fehlerbehandlung und allen Routen; `/public/index.php` startet sie nur
- Nicht abgefangene Fehler: 404/405 mit ihrem Status, sonst 500 mit allgemeiner Meldung – Details nur im Log, in der Antwort nur mit `HAOS_DEBUG=1`
- `/docs/` enthält weiterführende Dokumentation
- `/helper/` beinhaltet Hilfsdateien, die vom Projekt gebraucht werden, um Apps zu generieren
- `/templates/` beinhaltet die Twig Templates der Converter-Oberfläche (`layout`, `index`, htmx-`fragments`); die Dateien der generierten Apps werden in `/src/File/App/` erzeugt

## Code-Stil
- Bitte verwende immer neueste PHP 8.5 Features, in der Version wurde einiges vereinfacht
- Versuche neue Routen möglichst zu gruppieren, wie bereits vorhanden

## Tests
- PHPUnit 12, ausführen mit `php vendor/bin/phpunit` (PHP 8.5)
- `tests/Unit/` testet einzelne Klassen, `tests/Snapshot/` vergleicht erzeugte App-Dateien mit Referenzen in `tests/__snapshots__/`, `tests/Http/` schickt Requests durch die echte Slim-App (`Application::create()->handle()`)
- Snapshots nach gewollten Änderungen am Generator neu schreiben: `UPDATE_SNAPSHOTS=1` setzen, Tests laufen lassen und den Diff in `tests/__snapshots__/` prüfen
- Frontend-Tests (Node + jsdom) in `tests/js/`: `npm install`, dann `npm test`. Sie nutzen die PHP-Snapshots `*.webui.txt` als API-Antwort – nach Änderungen dort beide Suiten laufen lassen
- Umgekehrt schreibt `tests/js/form-submit.test.js` die Payloads des echten Formulars nach `tests/__snapshots__/form/*.payload.json`, `tests/Snapshot/FormPayloadTest.php` schickt sie durch `/apps/generate` und schreibt die Dateien als `form/*.files.txt`. Die E2E-Tests erwarten im echten Browser genau diese Dateien. `src/Service/AppForm.php` bildet in PHP nach, was das Formular nach "Bearbeiten" schickt (für das MCP-Werkzeug `update_app`); `tests/Unit/AppFormTest.php` vergleicht mit `form/dockhand-edit.payload.json` – ändert sich das Formular, `AppForm` mitziehen. Nach Änderungen am Formular: erst `UPDATE_SNAPSHOTS=1 npm test`, dann die PHP-Tests (ebenfalls mit `UPDATE_SNAPSHOTS=1`), dann `npm run test:e2e`
- `tests/js/mcp-client.test.js` prüft `/mcp` mit dem offiziellen MCP-Client (`@modelcontextprotocol/sdk`) gegen `php -S`; ohne PHP 8.5 mit zip wird er übersprungen (z. B. auf Unraid), in CI läuft er im Job `frontend`. Den Server dafür startet `tests/support/php-server.js`, den auch die E2E-Tests nutzen
- E2E-Tests im echten Browser (Playwright) in `tests/e2e/`: einmalig `npx playwright install chromium` (Linux: `--with-deps`), dann `npm run test:e2e`. `playwright.config.js` startet `php -S` mit eigenem Datenverzeichnis und crane-Stub. Wo Playwright keinen Browser installieren kann, das Image aus `tests/e2e/Dockerfile` nehmen (Aufruf steht dort)
- Tests laufen offline: `tests/bootstrap.php` nutzt ein temporäres Datenverzeichnis, belegt den crane-Cache aus `tests/fixtures/crane/` vor und hängt einen `crane`-Stub in den `PATH`. Neue Test-Images dort in `tags.json`, `config.json` und `manifest.json` eintragen

## Umgebung
- Zielversion ist PHP 8.5; die Applikation läuft im Docker-Container (siehe `Dockerfile`), nicht auf dem Entwicklungsrechner
- Benötigte Tools für die Entwicklung: PHP 8.5 mit Composer, `npm` (Frontend-Tests), `crane` und `jq` (im Container enthalten)
- Die Tests brauchen weder Docker noch Netzwerk; nur die E2E-Tests brauchen einmalig den Browser-Download
- Rechnerspezifische Pfade und Einstellungen gehören in die eigene `~/.claude/CLAUDE.md`, nicht ins Repo
