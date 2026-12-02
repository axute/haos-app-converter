<?php

namespace Tests\Snapshot;

use App\App;
use App\Http\Application;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;
use Tests\SnapshotTrait;

/**
 * Zweite Hälfte von tests/js/form-submit.test.js: Die Payloads, die das echte Formular an /apps/generate schickt
 * (tests/__snapshots__/form/*.payload.json), gehen hier durch die Slim-App.
 */
class FormPayloadTest extends AppTestCase
{
    use SnapshotTrait;

    private static function payload(string $name): array
    {
        return json_decode(file_get_contents(TEST_SNAPSHOTS_DIR . "/form/$name.payload.json"), true);
    }

    private static function generate(array $payload): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/apps/generate');
        $request->getBody()->write(json_encode($payload));
        return Application::create()->handle($request);
    }

    public function testNewAppFromTheForm(): void
    {
        $payload = self::payload('new-app');
        $payload['name'] = 'Form New App';

        $response = self::generate($payload);

        $this->assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $this->assertMatchesSnapshot('form/new-app.files', self::dumpDirectory(App::getDataDir() . '/form_new_app'));
    }

    /**
     * Bearbeiten und unverändert speichern: Die App bleibt dieselbe. Gewollt geändert werden nur Formate –
     * "config" wird homeassistant_config mit path /config, original_cmd/original_entrypoint kommen in Anführungszeichen.
     * Der Paketmanager kommt aus dem Formular und wird nicht neu erkannt.
     */
    public function testSavingAnEditedAppWithoutChangesKeepsIt(): void
    {
        $payload = self::payload('dockhand-edit');
        $payload['slug'] = 'form_dockhand';
        $app = self::createAppFromFixture('dockhand', 'form_dockhand');
        $fixture = TEST_FIXTURES_DIR . '/apps/dockhand';

        $response = self::generate($payload);

        $this->assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $this->assertMatchesSnapshot('form/dockhand-edit.files', self::dumpDirectory($app->getAppDir()));

        $before = Yaml::parseFile($fixture . '/config.yaml');
        $after = Yaml::parseFile($app->getAppDir() . '/config.yaml');
        foreach (['name', 'version', 'description', 'url', 'arch', 'environment', 'options', 'schema', 'ports', 'webui', 'watchdog', 'timeout', 'tmpfs', 'backup'] as $key) {
            $this->assertEquals($before[$key] ?? null, $after[$key] ?? null, "config.yaml: $key");
        }
        $this->assertSame([['type' => 'homeassistant_config', 'read_only' => false, 'path' => '/config']], $after['map']);
        $this->assertSame('apk', json_decode(file_get_contents($app->getAppDir() . '/metadata.json'), true)['detected_pm']);
        $this->assertSame(file_get_contents($fixture . '/start.sh'), file_get_contents($app->getAppDir() . '/start.sh'));
        $this->assertSame(file_get_contents($fixture . '/README.md'), file_get_contents($app->getAppDir() . '/README.md'));
        $this->assertSame('FROM fnsys/dockhand:v1.0.17', strtok(file_get_contents($app->getAppDir() . '/Dockerfile'), "\n"));
    }

    public function testRenamingKeepsTheApp(): void
    {
        $payload = self::payload('dockhand-edit');
        $payload['slug'] = 'form_rename';
        $payload['name'] = 'Renamed In Form';
        $app = self::createAppFromFixture('dockhand', 'form_rename');

        self::generate($payload);

        $this->assertSame('Renamed In Form', Yaml::parseFile($app->getAppDir() . '/config.yaml')['name']);
        $this->assertDirectoryDoesNotExist(App::getDataDir() . '/renamed_in_form');
    }
}
