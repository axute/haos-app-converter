<?php

namespace Tests\Http;

use App\App;
use App\Http\Application;
use App\Tools\Converter;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * Der Converter als App im eigenen Repository: "Export Converter" (GET /apps/haos_app_converter/convert/{tag})
 * und die Tags zur Auswahl (GET /converter/tags, aus tests/fixtures/crane/tags.json).
 */
class ConverterSelfTest extends AppTestCase
{
    private static function get(string $path): ResponseInterface
    {
        return Application::create()->handle((new ServerRequestFactory())->createServerRequest('GET', $path));
    }

    private static function json(ResponseInterface $response): array
    {
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        return json_decode((string)$response->getBody(), true);
    }

    private static function appFile(string $name): string
    {
        return App::getDataDir() . '/' . Converter::SLUG . '/' . $name;
    }

    public function testTagsAreLatestAndVersionsNewestFirst(): void
    {
        $tags = self::json(self::get('/converter/tags'));

        $this->assertSame(['latest', '1.10.0', '1.10.0-rc.1', 'v1.9.1', '1.2.0'], $tags);
    }

    public function testExportWritesTheConverterApp(): void
    {
        $result = self::json(self::get('/apps/' . Converter::SLUG . '/convert/1.10.0'));

        $this->assertSame('success', $result['status']);
        $config = Yaml::parseFile(self::appFile('config.yaml'));
        $this->assertSame('HAOS App Converter', $config['name']);
        $this->assertSame('1.10.0', $config['version'], 'version follows the image tag');
        $this->assertTrue($config['ingress']);
        $this->assertSame(80, $config['ingress_port']);
        $this->assertSame('hot', $config['backup']);
        $this->assertSame([['type' => 'addons', 'read_only' => false]], $config['map'], 'needs write access to the apps folder');
        $this->assertSame('/addons', $config['environment']['CONVERTER_DATA_DIR']);
        $this->assertStringStartsWith('FROM ' . Converter::PUBLIC_IMAGE_NAME . ":1.10.0\n", file_get_contents(self::appFile('Dockerfile')));
        $this->assertFileEquals(__DIR__ . '/../../icon.png', self::appFile('icon.png'));
        $this->assertTrue(json_decode(file_get_contents(self::appFile('metadata.json')), true)['version_fixation']);
        $this->assertSame(['mcp'], $config['discovery'], 'entrypoint.sh announces the MCP server');
        $readme = file_get_contents(self::appFile('README.md'));
        $this->assertStringContainsString('## MCP server', $readme, 'the app page in Home Assistant explains how to turn it on');
        $this->assertStringContainsString('Settings → Devices & services → Discovered', $readme);
        $this->assertFileDoesNotExist(self::appFile('run.sh'), 'no quirks mode: the image starts as it is');
        $this->assertArrayNotHasKey('HAOS_CONVERTER_MCP_PORT', $config['environment']);
    }

    public function testExportingAnotherTagUpdatesTheVersion(): void
    {
        self::get('/apps/' . Converter::SLUG . '/convert/1.10.0');

        self::json(self::get('/apps/' . Converter::SLUG . '/convert/v1.9.1'));

        $this->assertSame('1.9.1', Yaml::parseFile(self::appFile('config.yaml'))['version']);
        $this->assertStringStartsWith('FROM ' . Converter::PUBLIC_IMAGE_NAME . ":v1.9.1\n", file_get_contents(self::appFile('Dockerfile')));
    }
}
