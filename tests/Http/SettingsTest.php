<?php

namespace Tests\Http;

use App\App;
use App\File\Repository\ConverterSettingsJson;
use App\File\Repository\RepositoryYaml;
use App\Http\Application;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;

/**
 * Einstellungen (GET/POST /settings): repository.yaml für Home Assistant und .converter.json für den Converter.
 *
 * Beide Dateien und ihre Objekte (instance() hält eines pro Prozess) werden nach jedem Test wiederhergestellt,
 * weil andere Tests sie mitbenutzen.
 */
class SettingsTest extends TestCase
{
    private array $files = [];
    private array $instances = [];

    private static function paths(): array
    {
        return [App::getDataDir() . '/repository.yaml', App::getDataDir() . '/.converter.json'];
    }

    protected function setUp(): void
    {
        foreach (self::paths() as $path) {
            $this->files[$path] = is_file($path) ? file_get_contents($path) : null;
        }
        $this->instances = [RepositoryYaml::instance()->getData(), ConverterSettingsJson::instance()->getData()];
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $path => $content) {
            $content === null ? @unlink($path) : file_put_contents($path, $content);
        }
        RepositoryYaml::instance()->setData($this->instances[0]);
        ConverterSettingsJson::instance()->setData($this->instances[1]);
    }

    private static function request(string $method, ?array $body = null): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, '/settings');
        if ($body !== null) {
            $request->getBody()->write(json_encode($body));
        }
        return Application::create()->handle($request);
    }

    private static function json(ResponseInterface $response): array
    {
        return json_decode((string)$response->getBody(), true);
    }

    public function testSavedSettingsAreReadBack(): void
    {
        // So schickt das Formular in public/js/app.js die Daten
        $response = self::request('POST', [
            'name'           => 'My Apps',
            'maintainer'     => 'Me',
            'url'            => 'https://github.com/me/apps',
            'map_type_names' => 'app',
        ]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['status' => 'success'], self::json($response));
        [$repositoryYaml, $converterJson] = self::paths();
        // Reihenfolge der Schlüssel bleibt wie in einer vorhandenen Datei, deshalb ohne Reihenfolge vergleichen
        $this->assertEqualsCanonicalizing(['name' => 'My Apps', 'url' => 'https://github.com/me/apps', 'maintainer' => 'Me'], Yaml::parseFile($repositoryYaml));
        $this->assertSame(['map_type_names' => 'app'], json_decode(file_get_contents($converterJson), true));

        $settings = self::json(self::request('GET'));
        $this->assertSame('My Apps', $settings['name']);
        $this->assertSame('Me', $settings['maintainer']);
        $this->assertSame('https://github.com/me/apps', $settings['url']);
        $this->assertSame('app', $settings['map_type_names']);
    }

    public function testMissingNameFallsBackToDefaults(): void
    {
        // Ohne "name" lädt Home Assistant das Repository nicht
        self::request('POST', ['map_type_names' => 'legacy']);

        $saved = Yaml::parseFile(self::paths()[0]);
        $this->assertSame('My HAOS App Repository', $saved['name']);
        $this->assertSame('HAOS App Converter', $saved['maintainer']);
        $this->assertArrayNotHasKey('url', $saved);
    }

    public function testInvalidMapTypeNamesAreRejectedAndNothingIsSaved(): void
    {
        [$repositoryYaml] = self::paths();
        $before = is_file($repositoryYaml) ? file_get_contents($repositoryYaml) : null;

        $response = self::request('POST', ['name' => 'Changed', 'map_type_names' => 'modern']);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertStringStartsWith('Invalid map type names', self::json($response)['message']);
        $this->assertSame($before, is_file($repositoryYaml) ? file_get_contents($repositoryYaml) : null);
    }
}
