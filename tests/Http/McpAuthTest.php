<?php

namespace Tests\Http;

use App\Http\Application;
use App\Mcp\McpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * /mcp nur mit dem Token, das der Converter bei Home Assistant angemeldet hat (siehe entrypoint.sh, McpToken).
 */
class McpAuthTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv(McpToken::FILE_ENV . '=' . TEST_DATA_DIR . '/.cache/mcp_token');
    }

    private static function ping(?string $authorization, string $method = 'POST'): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, 'http://localhost/mcp')
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json, text/event-stream')
            ->withHeader('MCP-Protocol-Version', '2025-06-18');
        if ($authorization !== null) {
            $request = $request->withHeader('Authorization', $authorization);
        }
        $request->getBody()->write('{"jsonrpc":"2.0","id":1,"method":"ping"}');
        $request->getBody()->rewind();
        return Application::create()->handle($request);
    }

    public static function rejected(): array
    {
        return [
            'no header'    => [null],
            'wrong token'  => ['Bearer not-the-token'],
            'other scheme' => ['Basic ' . base64_encode('user:' . TEST_MCP_TOKEN)],
            'token only'   => [TEST_MCP_TOKEN],
        ];
    }

    #[DataProvider('rejected')]
    public function testRequestsWithoutTheTokenAreRejected(?string $authorization): void
    {
        $response = self::ping($authorization);

        $this->assertSame(401, $response->getStatusCode());
        $this->assertStringStartsWith('Bearer', $response->getHeaderLine('WWW-Authenticate'));
        $this->assertStringNotContainsString(TEST_MCP_TOKEN, (string)$response->getBody());
    }

    public function testTheTokenIsAccepted(): void
    {
        $this->assertSame(200, self::ping('Bearer ' . TEST_MCP_TOKEN)->getStatusCode());
        $this->assertSame(200, self::ping('bearer ' . TEST_MCP_TOKEN)->getStatusCode(), 'the scheme is case-insensitive');
    }

    public function testWithoutTokenFileTheServerStaysClosed(): void
    {
        putenv(McpToken::FILE_ENV . '=' . TEST_DATA_DIR . '/.cache/no-such-token');

        $response = self::ping('Bearer anything');

        $this->assertSame(503, $response->getStatusCode());
    }

    public function testCorsPreflightNeedsNoToken(): void
    {
        $this->assertNotSame(401, self::ping(null, 'OPTIONS')->getStatusCode());
    }
}
