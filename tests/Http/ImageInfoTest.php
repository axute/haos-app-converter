<?php

namespace Tests\Http;

use App\Http\Application;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Umgebungsvariablen und Ports eines Images (GET /image/{image}/env-vars/{tag} und /ports/{tag}),
 * gelesen aus der Image-Konfiguration in tests/fixtures/crane/config.json.
 */
class ImageInfoTest extends TestCase
{
    private static function get(string $path): ResponseInterface
    {
        // Mit Host, sonst hält parse_url "registry.local:5000" in einem reinen Pfad für ungültig
        return Application::create()->handle((new ServerRequestFactory())->createServerRequest('GET', 'http://localhost' . $path));
    }

    private static function json(ResponseInterface $response): array
    {
        self::assertSame(200, $response->getStatusCode());
        return json_decode((string)$response->getBody(), true);
    }

    public function testEnvVarsAreSortedByNameWithoutPath(): void
    {
        // PATH gehört zum Image und wird in der App nicht als Option angeboten
        $envVars = self::json(self::get('/image/example/webapp/env-vars/1.2.3'));

        $this->assertSame([
            'EMPTY_VALUE' => '',
            'TZ'          => 'UTC',
            'WEBAPP_PORT' => '8080',
        ], $envVars);
    }

    public function testPortsWithProtocol(): void
    {
        $this->assertSame(['8080' => 'tcp', '5353' => 'udp'], self::json(self::get('/image/example/webapp/ports/1.2.3')));
    }

    public function testRegistryWithPortInImageName(): void
    {
        $this->assertSame(['9000' => 'tcp'], self::json(self::get('/image/registry.local:5000/team/app/ports/2.1.0')));
    }

    public function testUnreadableImageGivesEmptyLists(): void
    {
        // Nicht im Cache: der crane-Stub schlägt fehl, die Oberfläche bekommt leere Listen statt eines Fehlers
        $this->assertSame([], self::json(self::get('/image/example/unknown/env-vars/1.0')));
        $this->assertSame([], self::json(self::get('/image/example/unknown/ports/1.0')));
    }
}
