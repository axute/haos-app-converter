<?php

namespace Tests\Http;

use App\Http\Application;
use App\Mcp\McpServer;
use App\Tools\Converter;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * MCP-Endpunkt /mcp (Streamable HTTP, ohne Sitzungen) über die echte Slim-App.
 */
class McpEndpointTest extends TestCase
{
    private const string PROTOCOL = '2025-06-18';

    private static function post(mixed $body, string $host = 'localhost', array $headers = []): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', "http://$host/mcp")
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json, text/event-stream')
            ->withHeader('Authorization', 'Bearer ' . TEST_MCP_TOKEN);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        $request->getBody()->write(is_string($body) ? $body : json_encode($body));
        $request->getBody()->rewind();
        return Application::create()->handle($request);
    }

    private static function rpc(string $method, array $params = [], int $id = 1): array
    {
        $body = ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method] + ($params === [] ? [] : ['params' => $params]);
        $response = self::post($body, headers: $method === 'initialize' ? [] : ['MCP-Protocol-Version' => self::PROTOCOL]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        return json_decode((string)$response->getBody(), true);
    }

    public function testInitializeWithoutSession(): void
    {
        $response = self::post(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => self::PROTOCOL,
            'capabilities'    => new \stdClass(),
            'clientInfo'      => ['name' => 'test', 'version' => '1'],
        ]]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('', $response->getHeaderLine('Mcp-Session-Id'), 'every request stands alone');
        $result = json_decode((string)$response->getBody(), true)['result'];
        $this->assertSame(self::PROTOCOL, $result['protocolVersion']);
        $this->assertSame(Converter::NAME, $result['serverInfo']['name']);
        $this->assertSame(McpServer::INSTRUCTIONS, $result['instructions']);
    }

    public function testRequestsWorkWithoutAPreviousInitialize(): void
    {
        $this->assertArrayHasKey('tools', self::rpc('tools/list')['result']);
        $this->assertSame([], self::rpc('ping')['result']);
    }

    public function testNotificationsAreAccepted(): void
    {
        $response = self::post(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], headers: ['MCP-Protocol-Version' => self::PROTOCOL]);

        $this->assertSame(202, $response->getStatusCode());
    }

    public function testUnknownMethodIsAJsonRpcError(): void
    {
        // Welcher Code (-32600 oder -32601) ist Sache des SDK
        $this->assertContains(self::rpc('no/such/method')['error']['code'], [-32600, -32601]);
    }

    public function testInvalidJsonIsAParseError(): void
    {
        $response = self::post('{not json', headers: ['MCP-Protocol-Version' => self::PROTOCOL]);

        $this->assertSame(-32700, json_decode((string)$response->getBody(), true)['error']['code']);
    }

    public function testOtherHostsAreRejected(): void
    {
        // Schutz vor DNS-Rebinding: nur localhost und der eigene Hostname (so ruft Home Assistant die App auf)
        $this->assertSame(403, self::post(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], host: 'evil.example')->getStatusCode());
    }

    public function testOwnHostnameIsAllowed(): void
    {
        $hostname = gethostname();
        $this->assertContains(strtolower($hostname), McpServer::allowedHosts());

        $response = self::post(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], host: $hostname, headers: ['MCP-Protocol-Version' => self::PROTOCOL]);
        $this->assertSame(200, $response->getStatusCode(), (string)$response->getBody());
    }
}
