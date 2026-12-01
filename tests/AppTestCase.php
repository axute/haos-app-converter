<?php

namespace Tests;

use App\App;
use PHPUnit\Framework\TestCase;

/**
 * Basis für Tests, die mit echten App-Verzeichnissen im temporären Datenverzeichnis arbeiten.
 *
 * App::get() hält Instanzen statisch pro Slug – jeder Test braucht daher einen eigenen Slug.
 */
abstract class AppTestCase extends TestCase
{
    /**
     * Legt ein App-Verzeichnis mit den angegebenen Dateien an und gibt die App zurück.
     *
     * @param array<string,string> $files Dateiname => Inhalt
     */
    protected static function createApp(string $slug, array $files = []): App
    {
        $dir = App::getDataDir() . '/' . $slug;
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        foreach ($files as $name => $content) {
            file_put_contents($dir . '/' . $name, $content);
        }
        return App::get($slug);
    }

    /**
     * Kopiert eine Fixture-App aus tests/fixtures/apps unter dem angegebenen Slug ins Datenverzeichnis.
     */
    protected static function createAppFromFixture(string $fixture, string $slug): App
    {
        return self::createApp($slug, self::fixtureFiles($fixture));
    }

    /**
     * @return array<string,string> Dateiname => Inhalt einer Fixture-App aus tests/fixtures/apps
     */
    protected static function fixtureFiles(string $fixture): array
    {
        $source = TEST_FIXTURES_DIR . '/apps/' . $fixture;
        $files = [];
        foreach (array_diff(scandir($source), ['.', '..']) as $file) {
            $files[$file] = file_get_contents($source . '/' . $file);
        }
        return $files;
    }
}
