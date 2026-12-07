<?php

namespace Tests\Http;

use App\Http\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Unter Home Assistant ist die Oberfläche nur über Ingress (Supervisor, 172.30.32.2) erreichbar, /mcp auch direkt.
 */
class IngressOnlyTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('SUPERVISOR_TOKEN');
    }

    private static function get(string $path, string $from, string $method = 'GET'): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, "http://converter$path", ['REMOTE_ADDR' => $from]);
        return Application::create()->handle($request);
    }

    public static function paths(): array
    {
        return [
            'page'      => ['/'],
            'app list'  => ['/apps/list'],
            'settings'  => ['/settings'],
            'fragment'  => ['/fragments/app-list'],
        ];
    }

    #[DataProvider('paths')]
    public function testOtherContainersAreBlockedUnderHomeAssistant(string $path): void
    {
        putenv('SUPERVISOR_TOKEN=x');

        $this->assertSame(403, self::get($path, '172.30.33.5')->getStatusCode());
        $this->assertSame(200, self::get($path, '172.30.32.2')->getStatusCode(), 'ingress (Supervisor)');
        $this->assertSame(200, self::get($path, '127.0.0.1')->getStatusCode(), 'inside the container');
    }

    public function testWritingIsBlockedToo(): void
    {
        putenv('SUPERVISOR_TOKEN=x');

        $this->assertSame(403, self::get('/apps/some_app', '172.30.33.5', 'DELETE')->getStatusCode());
    }

    public function testMcpStaysReachableForHomeAssistantCore(): void
    {
        putenv('SUPERVISOR_TOKEN=x');

        // Kein 403 der Sperre: ohne Token antwortet der MCP-Server selbst mit 401
        $this->assertSame(401, self::get('/mcp', '172.30.32.1', 'POST')->getStatusCode());
    }

    public function testNoBlockOutsideHomeAssistant(): void
    {
        $this->assertSame(200, self::get('/apps/list', '192.168.1.20')->getStatusCode());
    }
}
