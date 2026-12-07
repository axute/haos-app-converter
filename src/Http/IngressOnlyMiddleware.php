<?php

namespace App\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/**
 * Unter Home Assistant (SUPERVISOR_TOKEN gesetzt) ist die Oberfläche nur über Ingress erreichbar: Anfragen kommen
 * dann vom Supervisor (172.30.32.2), auch die des Watchdogs. Ohne diese Sperre könnte jeder Container im internen
 * Netz Apps anlegen und löschen. /mcp ruft Home Assistant Core direkt auf – dort schützt das Token (McpToken).
 *
 * @see https://contributors.home-assistant.io/apps/guides/presentation/ (Ingress: nur 172.30.32.2 zulassen)
 */
final class IngressOnlyMiddleware implements MiddlewareInterface
{
    public const array ALLOWED_ADDRESSES = ['172.30.32.2', '127.0.0.1', '::1'];

    public const array OPEN_PATHS = ['/mcp'];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!self::underHomeAssistant() || in_array($request->getUri()->getPath(), self::OPEN_PATHS, true)) {
            return $handler->handle($request);
        }
        $address = (string)($request->getServerParams()['REMOTE_ADDR'] ?? '');
        if (in_array($address, self::ALLOWED_ADDRESSES, true)) {
            return $handler->handle($request);
        }
        $response = new Response(403);
        $response->getBody()->write('Only available through Home Assistant (ingress)');
        return $response->withHeader('Content-Type', 'text/plain');
    }

    private static function underHomeAssistant(): bool
    {
        $token = getenv('SUPERVISOR_TOKEN');
        return is_string($token) && $token !== '';
    }
}
