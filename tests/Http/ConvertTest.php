<?php

namespace Tests\Http;

use App\Http\Application;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * Image-Tag einer App anheben (GET /apps/{slug}/convert/{tag}), wie es die Update-Badges der App-Liste tun.
 */
class ConvertTest extends AppTestCase
{
    private static function convert(string $slug, string $tag): array
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', "/apps/$slug/convert/$tag");
        $response = Application::create()->handle($request);
        self::assertSame(200, $response->getStatusCode());
        return json_decode((string)$response->getBody(), true);
    }

    public function testNewTagIsSavedAndVersionIncreased(): void
    {
        $app = self::createApp('convert_with_version', [
            'config.yaml' => "name: With Version\nversion: 1.0.0\narch: [amd64]\n",
            'Dockerfile'  => "FROM example/webapp:1.2.3\n",
        ]);

        $this->assertSame('success', self::convert('convert_with_version', '1.3.0')['status']);

        $this->assertStringContainsString('FROM example/webapp:1.3.0', file_get_contents($app->getAppDir() . '/Dockerfile'));
        $this->assertSame('1.0.1', Yaml::parseFile($app->getAppDir() . '/config.yaml')['version']);
    }

    public function testNewTagIsSavedForAppWithoutVersion(): void
    {
        $app = self::createApp('convert_without_version', [
            'config.yaml' => "name: Without Version\narch: [amd64]\n",
            'Dockerfile'  => "FROM example/webapp:1.2.3\n",
        ]);

        $this->assertSame('success', self::convert('convert_without_version', '1.3.0')['status']);

        $this->assertStringContainsString('FROM example/webapp:1.3.0', file_get_contents($app->getAppDir() . '/Dockerfile'));
    }
}
