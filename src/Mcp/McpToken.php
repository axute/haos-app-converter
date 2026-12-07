<?php

namespace App\Mcp;

use App\App;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Token für /mcp. entrypoint.sh erzeugt es beim ersten Start und meldet es mit der Discovery an Home Assistant,
 * das es dann als "Authorization: Bearer …" mitschickt. PHP liest es nur.
 *
 * Ablage: CONVERTER_MCP_TOKEN_FILE (setzt entrypoint.sh), sonst /data/mcp_token – das private Verzeichnis der App in
 * Home Assistant –, außerhalb davon .cache/mcp_token im Datenverzeichnis.
 */
final class McpToken
{
    public const string FILE_ENV = 'CONVERTER_MCP_TOKEN_FILE';

    public static function file(): string
    {
        $file = getenv(self::FILE_ENV);
        if (is_string($file) && $file !== '') {
            return $file;
        }
        return is_dir('/data') ? '/data/mcp_token' : App::getDataDir() . '/.cache/mcp_token';
    }

    /**
     * @return string|null null, wenn es (noch) kein Token gibt – dann ist /mcp gesperrt
     */
    public static function read(): ?string
    {
        $file = self::file();
        $token = is_readable($file) ? trim((string)file_get_contents($file)) : '';
        return $token !== '' ? $token : null;
    }

    public static function matches(ServerRequestInterface $request, string $token): bool
    {
        $header = $request->getHeaderLine('Authorization');
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $m) !== 1) {
            return false;
        }
        return hash_equals($token, $m[1]);
    }
}
