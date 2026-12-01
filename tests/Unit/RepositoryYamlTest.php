<?php

namespace Tests\Unit;

use App\App;
use App\File\Repository\RepositoryYaml;
use App\Http\Application;
use App\Repository;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * repository.yaml liegt im Datenverzeichnis, das als Repository veröffentlicht wird – sie darf sich nur ändern,
 * wenn jemand etwas ändert. Home Assistant lädt das Repository nur mit gültiger Datei ("name" ist Pflicht).
 */
class RepositoryYamlTest extends AppTestCase
{
    // Reihenfolge wie in der echten data/repository.yaml – bewusst nicht alphabetisch
    private const string EXISTING = "name: \"Axute's converted apps\"\nmaintainer: 'HAOS App Converter'\nurl: 'https://github.com/axute/hassio-addons-converted'\n";

    private static function file(): string
    {
        return App::getDataDir() . '/repository.yaml';
    }

    /**
     * Frisches Objekt wie in einem neuen Request (instance() hält eines pro Prozess).
     */
    private static function load(): RepositoryYaml
    {
        return new RepositoryYaml(new Repository());
    }

    protected function setUp(): void
    {
        if (is_file(self::file())) {
            unlink(self::file());
        }
    }

    protected function tearDown(): void
    {
        $this->setUp();
    }

    public function testReadingDoesNotTouchTheFile(): void
    {
        file_put_contents(self::file(), self::EXISTING);
        touch(self::file(), strtotime('2026-01-01 12:00'));
        clearstatcache();

        $repository = self::load();
        $this->assertSame("Axute's converted apps", $repository->getData()['name']);
        unset($repository);
        gc_collect_cycles();

        clearstatcache();
        $this->assertSame(self::EXISTING, file_get_contents(self::file()));
        $this->assertSame(strtotime('2026-01-01 12:00'), filemtime(self::file()));
    }

    public function testReadingWithoutFileCreatesNothing(): void
    {
        $repository = self::load();
        $repository->getData();
        unset($repository);
        gc_collect_cycles();

        $this->assertFileDoesNotExist(self::file());
    }

    public function testSavingKeepsTheKeyOrderOfTheFile(): void
    {
        file_put_contents(self::file(), self::EXISTING);

        $repository = self::load();
        $repository->name = 'Renamed';
        $repository->saveFileContent();

        $this->assertSame(
            "name: Renamed\nmaintainer: 'HAOS App Converter'\nurl: 'https://github.com/axute/hassio-addons-converted'\n",
            file_get_contents(self::file())
        );
    }

    public function testEnsureExistsCreatesValidFileOnce(): void
    {
        self::load()->ensureExists();

        $this->assertSame(['name' => 'My HAOS App Repository', 'maintainer' => 'HAOS App Converter'], Yaml::parseFile(self::file()));

        // vorhandene Datei bleibt unangetastet
        file_put_contents(self::file(), self::EXISTING);
        self::load()->ensureExists();
        $this->assertSame(self::EXISTING, file_get_contents(self::file()));
    }

    public function testEnsureExistsKeepsSettingsSavedInTheSameRequest(): void
    {
        $repository = self::load();
        $repository->name = 'Saved Before';
        $repository->saveFileContent();

        $repository->ensureExists();

        $this->assertSame('Saved Before', Yaml::parseFile(self::file())['name']);
    }

    public function testFirstGeneratedAppCreatesRepositoryYaml(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/apps/generate');
        $request->getBody()->write(json_encode(['name' => 'First App', 'image' => 'example/plain']));

        $response = Application::create()->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('My HAOS App Repository', Yaml::parseFile(self::file())['name']);
    }
}
