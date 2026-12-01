# HAOS App Converter

## Projektstruktur
- Das Projekt verwendet Slim Framework 4, Javascript und Twig Templates
- `/data` beinhaltet generierte Apps
- `converter` ist das Projekt/Tool selber
- `/src/` ist der PHP-8.3 Teil
- `/public/` ist der Ressourcen root
- `/src/Http/Application.php` erzeugt die Slim-App mit Middleware, Fehlerbehandlung und allen Routen; `/public/index.php` startet sie nur
- Nicht abgefangene Fehler: 404/405 mit ihrem Status, sonst 500 mit allgemeiner Meldung – Details nur im Log, in der Antwort nur mit `HAOS_DEBUG=1`
- `/docs/` enthält weiterführende Dokumentation
- `/helper/` beinhaltet Hilfsdateien, die vom Projekt gebraucht werden, um Apps zu generieren
- `/templates/` beinhaltet die Twig Templates der Converter-Oberfläche (`layout`, `index`, htmx-`fragments`); die Dateien der generierten Apps werden in `/src/File/App/` erzeugt

## Code-Stil
- Bitte verwende immer neueste PHP 8.3 Features, in der Version wurde einiges vereinfacht
- Versuche neue Routen möglichst zu gruppieren, wie bereits vorhanden

## Tests
- PHPUnit 12, ausführen mit `D:\Tools\Entwicklung\php-8.3.37-Win32-vs16-x64\php.exe vendor/bin/phpunit`
- `tests/Unit/` testet einzelne Klassen, `tests/Snapshot/` vergleicht erzeugte App-Dateien mit Referenzen in `tests/__snapshots__/`, `tests/Http/` schickt Requests durch die echte Slim-App (`Application::create()->handle()`)
- Snapshots nach gewollten Änderungen am Generator neu schreiben: `UPDATE_SNAPSHOTS=1` setzen, Tests laufen lassen und den Diff in `tests/__snapshots__/` prüfen
- Frontend-Tests (Node + jsdom) in `tests/js/`: `npm install`, dann `npm test`. Sie nutzen die PHP-Snapshots `*.webui.txt` als API-Antwort – nach Änderungen dort beide Suiten laufen lassen
- Tests laufen offline: `tests/bootstrap.php` nutzt ein temporäres Datenverzeichnis, belegt den crane-Cache aus `tests/fixtures/crane/` vor und hängt einen `crane`-Stub in den `PATH`. Neue Test-Images dort in `tags.json`, `config.json` und `manifest.json` eintragen

## Umgebung
- Lokal verwende ich Windows zum Entwickeln, die Applikation läuft aber auf einem anderen Server
- `docker` zeigt auf den Unraid-Server, nicht auf einen lokalen Dienst – nicht für lokale Tests verwenden
- Lokale Tools:
  - PHP 8.3 (Zielversion): `D:\Tools\Entwicklung\php-8.3.37-Win32-vs16-x64\php.exe`
  - PHP 8.5: `D:\Tools\Entwicklung\php-8.5.13-Win32-vs17-x64\php.exe`
  - git-bash: `C:\Program Files\Git\bin\git-bash.exe` (symlink)
  - crane: `C:\Users\micro\.cargo\bin\crane.exe`
  - jq: `C:\Users\micro\AppData\Local\Microsoft\WinGet\Packages\jqlang.jq_Microsoft.Winget.Source_8wekyb3d8bbwe\jq.exe`
