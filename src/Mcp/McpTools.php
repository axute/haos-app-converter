<?php

namespace App\Mcp;

use Mcp\Server\Builder;

/**
 * Werkzeuge des MCP-Servers. Sie rufen nur App\Service\* auf – dieselbe Logik und dieselben Prüfungen wie die
 * Oberfläche. Die Werkzeuge selbst kommen in Phase 3 (siehe TODO).
 */
final class McpTools
{
    public static function register(Builder $builder): void
    {
    }
}
