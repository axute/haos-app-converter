<?php

namespace Tests\Http;

use App\App;
use App\Http\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * App-Liste als JSON (GET /apps/list) und der Schalter "Version fixieren" (POST /apps/{slug}/metadata).
 */
class AppMetadataTest extends AppTestCase
{
    private static function request(string $method, string $path, ?array $body = null): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, $path);
        if ($body !== null) {
            $request->getBody()->write(json_encode($body));
        }
        return Application::create()->handle($request);
    }

    private static function json(ResponseInterface $response): array
    {
        return json_decode((string)$response->getBody(), true);
    }

    private static function newApp(string $slug): App
    {
        return self::createApp($slug, [
            'config.yaml'   => "name: $slug\nversion: 1.0.0\narch: [amd64]\n",
            'Dockerfile'    => "FROM example/webapp:1.2.3\n",
            'metadata.json' => '{"version_fixation": false}',
        ]);
    }

    private static function savedMetadata(App $app): array
    {
        return json_decode(file_get_contents($app->getAppDir() . '/metadata.json'), true);
    }

    private static function savedVersion(App $app): string
    {
        return Yaml::parseFile($app->getAppDir() . '/config.yaml')['version'];
    }

    public function testListReturnsAppsSortedByName(): void
    {
        self::newApp('list_b');
        self::newApp('list_a');

        $response = self::request('GET', '/apps/list');

        $this->assertSame(200, $response->getStatusCode());
        $data = self::json($response);
        $this->assertArrayHasKey('repository', $data);
        $names = array_column($data['apps'], 'name');
        $this->assertContains('list_a', $names);
        $names = array_values(array_filter($names, fn($name) => str_starts_with($name, 'list_')));
        $this->assertSame(['list_a', 'list_b'], $names);
    }

    public function testFoldersWithoutConfigYamlAreNoApps(): void
    {
        mkdir(App::getDataDir() . '/list_not_an_app');
        file_put_contents(App::getDataDir() . '/list_not_an_app/README.md', 'notes');
        self::newApp('list_real_app');

        $slugs = array_column(self::json(self::request('GET', '/apps/list'))['apps'], 'slug');

        $this->assertContains('list_real_app', $slugs);
        $this->assertNotContains('list_not_an_app', $slugs);
    }

    public function testVersionFixationTakesTheVersionFromTheImageTag(): void
    {
        $app = self::newApp('meta_fix');

        $response = self::request('POST', '/apps/meta_fix/metadata', ['version_fixation' => true]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['status' => 'success', 'slug' => 'meta_fix', 'saved' => ['version_fixation' => true]], self::json($response));
        $this->assertTrue(self::savedMetadata($app)['version_fixation']);
        $this->assertSame('1.2.3', self::savedVersion($app));
    }

    public function testSwitchingVersionFixationOffKeepsTheVersion(): void
    {
        $app = self::newApp('meta_unfix');

        self::request('POST', '/apps/meta_unfix/metadata', ['version_fixation' => false]);

        $this->assertFalse(self::savedMetadata($app)['version_fixation']);
        $this->assertSame('1.0.0', self::savedVersion($app));
    }

    public function testAutoUpdateCanBeSwitched(): void
    {
        $app = self::newApp('meta_auto');

        $response = self::request('POST', '/apps/meta_auto/metadata', ['auto_update' => true]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue(self::savedMetadata($app)['auto_update']);
    }

    public static function rejectedPayloads(): array
    {
        return [
            // original_cmd landet in /run/original_cmd und wird von run.sh als Startbefehl ausgeführt
            'start command'     => [['original_cmd' => "'/bin/sh' '-c' 'id'"], "Metadata 'original_cmd' cannot be changed here"],
            'other known key'   => [['detected_pm' => 'apk'], "Metadata 'detected_pm' cannot be changed here"],
            'unknown key'       => [['image' => 'evil/image'], "Metadata 'image' cannot be changed here"],
            'mixed with valid'  => [['version_fixation' => true, 'quirks' => true], "Metadata 'quirks' cannot be changed here"],
            'not a boolean'     => [['version_fixation' => 'yes'], "Metadata 'version_fixation' must be true or false"],
            'not an object'     => ['"text"', 'Invalid metadata'],
        ];
    }

    #[DataProvider('rejectedPayloads')]
    public function testOtherMetadataIsRejectedAndNothingSaved(array|string $payload, string $message): void
    {
        $app = self::newApp('meta_rejected_' . md5($message));
        $before = file_get_contents($app->getAppDir() . '/metadata.json');

        $request = (new ServerRequestFactory())->createServerRequest('POST', '/apps/' . $app->slug . '/metadata');
        $request->getBody()->write(is_string($payload) ? $payload : json_encode($payload));
        $response = Application::create()->handle($request);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame($message, self::json($response)['message']);
        $this->assertSame($before, file_get_contents($app->getAppDir() . '/metadata.json'));
        $this->assertSame('1.0.0', self::savedVersion($app));
    }

    public function testInvalidSlugIsRejected(): void
    {
        $response = self::request('POST', '/apps/bad%20slug/metadata', ['version_fixation' => true]);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame("Invalid slug 'bad slug'", self::json($response)['message']);
    }
}
