<?php

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * Schalter "MCP server": run.sh meldet den MCP-Server des Images beim Start per Supervisor-Discovery an
 * (discovery: [mcp]); Home Assistant bindet ihn dann über seine MCP-Client-Integration ein.
 */
class McpSwitchTest extends AppTestCase
{
    private static int $counter = 0;

    private const array BASE = ['name' => 'MCP App', 'image' => 'example/webapp', 'image_tag' => '1.2.3'];

    private static function save(array $fields, array $files = []): array
    {
        $app = self::createApp('mcp_switch_' . ++self::$counter, $files);
        $app->update(self::BASE + $fields)->save();
        return [Yaml::parseFile($app->getAppDir() . '/config.yaml'), $app];
    }

    public function testEnabledWritesDiscoveryEnvironmentAndQuirks(): void
    {
        [$config, $app] = self::save(['mcp_enabled' => true, 'mcp_port' => 5678, 'mcp_path' => '/mcp-server/http', 'mcp_token_var' => 'MCP_TOKEN']);

        $this->assertSame(['mcp'], $config['discovery']);
        $this->assertSame('5678', $config['environment']['HAOS_CONVERTER_MCP_PORT']);
        $this->assertSame('/mcp-server/http', $config['environment']['HAOS_CONVERTER_MCP_PATH']);
        $this->assertSame('MCP_TOKEN', $config['environment']['HAOS_CONVERTER_MCP_TOKEN_VAR']);
        $this->assertTrue($app->metadataJson->quirks, 'run.sh announces the server, so quirks mode is needed');
        $this->assertSame(['enabled' => true, 'port' => 5678, 'path' => '/mcp-server/http', 'token_var' => 'MCP_TOKEN'], $app->getData()['mcp']);
    }

    public function testPathDefaultsToMcpAndTokenIsOptional(): void
    {
        [$config] = self::save(['mcp_enabled' => true, 'mcp_port' => '8080', 'mcp_path' => '', 'mcp_token_var' => '']);

        $this->assertSame('/mcp', $config['environment']['HAOS_CONVERTER_MCP_PATH']);
        $this->assertArrayNotHasKey('HAOS_CONVERTER_MCP_TOKEN_VAR', $config['environment']);
    }

    public function testDisabledRemovesMcpButKeepsOtherDiscoveryServices(): void
    {
        [$config, $app] = self::save(['mcp_enabled' => false], ['config.yaml' => <<<YAML
            name: MCP App
            arch: [amd64]
            discovery: [mqtt, mcp]
            environment:
              HAOS_CONVERTER_MCP_PORT: '5678'
            YAML]);

        $this->assertSame(['mqtt'], $config['discovery']);
        $this->assertArrayNotHasKey('HAOS_CONVERTER_MCP_PORT', $config['environment'] ?? []);
        $this->assertFalse($app->getData()['mcp']['enabled']);
    }

    public function testEnabledKeepsOtherDiscoveryServices(): void
    {
        [$config] = self::save(['mcp_enabled' => true, 'mcp_port' => 80], ['config.yaml' => "name: MCP App\narch: [amd64]\ndiscovery: [mqtt]\n"]);

        $this->assertSame(['mcp', 'mqtt'], $config['discovery']);
    }

    /**
     * Frühere Versionen schrieben den Schalter "discovery" als true – Home Assistant erwartet eine Liste
     */
    public function testDiscoveryTrueFromOlderVersionsIsDropped(): void
    {
        $files = ['config.yaml' => "name: Old\narch: [amd64]\ndiscovery: true\n", 'Dockerfile' => "FROM example/webapp:1.2.3\n"];

        [$config] = self::save([], $files);
        $this->assertArrayNotHasKey('discovery', $config, 'saved through the form');

        $app = self::createApp('mcp_switch_resave', $files);
        $app->save();
        $this->assertArrayNotHasKey('discovery', Yaml::parseFile($app->getAppDir() . '/config.yaml'), 'saved without the form');
    }

    public function testConverterVariablesAreNotPartOfTheEnvironmentList(): void
    {
        [$config, $app] = self::save([
            'mcp_enabled' => true,
            'mcp_port'    => 8080,
            'env_vars'    => [
                ['key' => 'HAOS_CONVERTER_MCP_PORT', 'value' => '1', 'editable' => false],
                ['key' => 'TZ', 'value' => 'UTC', 'editable' => false],
            ],
        ]);

        $this->assertSame('8080', $config['environment']['HAOS_CONVERTER_MCP_PORT'], 'the list cannot override converter variables');
        $this->assertSame([['key' => 'TZ', 'value' => 'UTC', 'editable' => false]], $app->getData()['env_vars']);
    }

    public static function invalidSettings(): array
    {
        return [
            'no port'            => [['mcp_port' => null], 'the port must be a number'],
            'port too high'      => [['mcp_port' => 70000], 'the port must be a number'],
            'path without slash' => [['mcp_port' => 80, 'mcp_path' => 'mcp'], 'the path must start with /'],
            'path with quote'    => [['mcp_port' => 80, 'mcp_path' => '/mcp"x'], 'the path must start with /'],
            'token var with $'   => [['mcp_port' => 80, 'mcp_token_var' => '$(id)'], 'the token variable must be a variable name'],
        ];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsAreRejected(array $fields, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        self::save(['mcp_enabled' => true] + $fields);
    }
}
