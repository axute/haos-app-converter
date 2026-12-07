<?php

namespace App\Mcp;

use App\Tools\Converter;
use Composer\InstalledVersions;
use Mcp\Server\Builder;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * MCP-Server des Converters unter /mcp (Streamable HTTP, Paket mcp/sdk).
 *
 * Das SDK ist vor 1.0 und kann seine API ändern – es wird nur hier benutzt. Ohne Sitzungen gebaut: PHP beginnt jede
 * Anfrage neu, jede Anfrage steht für sich (kein Mcp-Session-Id).
 */
final class McpServer
{
    public const string INSTRUCTIONS = 'Converts Docker images into Home Assistant apps and manages the apps in the converter\'s repository.';

    public static function handle(ServerRequestInterface $request): ResponseInterface
    {
        $responses = new ResponseFactory();
        $streams = new StreamFactory();
        $transport = new StreamableHttpTransport(
            $request,
            $responses,
            $streams,
            middleware: [
                new CorsMiddleware(),
                // Home Assistant ruft die App über ihren Hostnamen im internen Netz auf (Slug mit - statt _)
                new DnsRebindingProtectionMiddleware(self::allowedHosts(), [], $responses, $streams),
            ],
        );
        return self::builder()->build()->run($transport);
    }

    public static function builder(): Builder
    {
        $builder = Server::builder()
            ->setServerInfo(Converter::NAME, self::version())
            ->setInstructions(self::INSTRUCTIONS);
        McpTools::register($builder);
        return $builder;
    }

    /**
     * @return list<string>
     */
    public static function allowedHosts(): array
    {
        $hosts = ['localhost', '127.0.0.1', '[::1]'];
        $hostname = gethostname();
        if (is_string($hostname) && $hostname !== '') {
            $hosts[] = strtolower($hostname);
        }
        return array_values(array_unique($hosts));
    }

    private static function version(): string
    {
        // Im Docker-Image aus dem Release-Tag (Dockerfile), sonst die Version, die Composer kennt
        $version = getenv('CONVERTER_VERSION') ?: (InstalledVersions::getRootPackage()['pretty_version'] ?? '');
        return $version !== '' ? $version : 'dev';
    }
}
