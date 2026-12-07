<?php

namespace Tests\Http;

use App\App;
use App\Http\Application;
use App\Tools\Converter;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;
use Tests\RestoresRepositoryYaml;

/**
 * Werkzeuge des MCP-Servers über JSON-RPC an /mcp. Sie nutzen App\Service\* – hier steht, was ein MCP-Client sieht:
 * Ergebnisse als structuredContent, fachliche Fehler als Werkzeug-Fehler (isError) mit Meldung.
 */
class McpToolsTest extends AppTestCase
{
    use RestoresRepositoryYaml;

    private static function rpc(string $method, array $params = []): array
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', 'http://localhost/mcp')
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json, text/event-stream')
            ->withHeader('Authorization', 'Bearer ' . TEST_MCP_TOKEN)
            ->withHeader('MCP-Protocol-Version', '2025-06-18');
        $request->getBody()->write(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method] + ($params === [] ? [] : ['params' => $params])));
        $request->getBody()->rewind();
        $response = Application::create()->handle($request);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        return json_decode((string)$response->getBody(), true);
    }

    /** Ergebnis eines erfolgreichen Werkzeugaufrufs (structuredContent) */
    private static function call(string $tool, array $arguments = []): array
    {
        $result = self::rpc('tools/call', ['name' => $tool, 'arguments' => (object)$arguments])['result'] ?? null;
        self::assertIsArray($result);
        self::assertFalse($result['isError'], json_encode($result));
        return $result['structuredContent'];
    }

    /** Meldung eines fehlgeschlagenen Werkzeugaufrufs */
    private static function fails(string $tool, array $arguments): string
    {
        $result = self::rpc('tools/call', ['name' => $tool, 'arguments' => (object)$arguments])['result'];
        self::assertTrue($result['isError'], json_encode($result));
        return $result['content'][0]['text'];
    }

    private static function newApp(string $slug): App
    {
        return self::createApp($slug, ['config.yaml' => "name: $slug\nversion: 1.0.0\narch: [amd64]\n", 'Dockerfile' => "FROM example/webapp:1.2.3\n"]);
    }

    public function testToolsAreListedWithHints(): void
    {
        $tools = array_column(self::rpc('tools/list')['result']['tools'], null, 'name');

        $this->assertSame(
            ['list_apps', 'get_app', 'get_image_tags', 'inspect_image', 'check_app_update', 'create_app', 'update_app', 'set_app_image_tag', 'set_version_fixation', 'delete_app'],
            array_keys($tools)
        );
        foreach (['list_apps', 'get_app', 'get_image_tags', 'inspect_image', 'check_app_update'] as $name) {
            $this->assertTrue($tools[$name]['annotations']['readOnlyHint'], "$name only reads");
        }
        $this->assertTrue($tools['delete_app']['annotations']['destructiveHint']);
        $this->assertFalse($tools['create_app']['annotations']['destructiveHint']);
        $this->assertSame(['name', 'image'], $tools['create_app']['inputSchema']['required']);
    }

    public function testInitializeAnnouncesTools(): void
    {
        // Home Assistant bindet nur Server mit der Fähigkeit "tools" ein
        $result = self::rpc('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']])['result'];

        $this->assertArrayHasKey('tools', $result['capabilities']);
    }

    public function testListAndGetApps(): void
    {
        self::newApp('mcp_list');

        $apps = array_column(self::call('list_apps')['apps'], null, 'slug');
        $this->assertSame(['slug' => 'mcp_list', 'name' => 'mcp_list', 'description' => null, 'version' => '1.0.0', 'image' => 'example/webapp', 'image_tag' => '1.2.3', 'security_rating' => 7, 'system' => false], $apps['mcp_list']);

        $app = self::call('get_app', ['slug' => 'mcp_list']);
        $this->assertSame('example/webapp', $app['image']);
        $this->assertArrayNotHasKey('icon_file', $app, 'no base64 images');

        $this->assertSame("App 'mcp_missing' not found", self::fails('get_app', ['slug' => 'mcp_missing']));
        $this->assertSame("Invalid slug '../etc'", self::fails('get_app', ['slug' => '../etc']));
    }

    public function testImageTools(): void
    {
        $this->assertSame(['image' => 'example/webapp', 'tags' => ['latest', '2.0.0'], 'total' => 7], self::call('get_image_tags', ['image' => 'example/webapp', 'limit' => 2]));

        $this->assertSame([
            'image'           => 'example/webapp',
            'tag'             => '1.2.3',
            'architectures'   => ['amd64', 'aarch64'],
            'environment'     => ['EMPTY_VALUE' => '', 'TZ' => 'UTC', 'WEBAPP_PORT' => '8080'],
            'ports'           => ['8080' => 'tcp', '5353' => 'udp'],
            'package_manager' => null,
        ], self::call('inspect_image', ['image' => 'example/webapp', 'tag' => '1.2.3']));
    }

    public function testCheckAppUpdate(): void
    {
        self::newApp('mcp_update');

        $result = self::call('check_app_update', ['slug' => 'mcp_update', 'force' => true]);

        $this->assertSame(['1.2.4', '1.3.0', '2.0.0'], [$result['fix'], $result['minor'], $result['major']]);
    }

    public function testCreateApp(): void
    {
        $result = self::call('create_app', [
            'name'         => 'MCP Created',
            'image'        => 'example/webapp',
            'image_tag'    => '1.2.3',
            'ports'        => ['8080/tcp' => 8080],
            'environment'  => ['TZ' => 'Europe/Berlin'],
            'ingress_port' => 8080,
        ]);

        $this->assertSame(['created', 'mcp_created'], [$result['status'], $result['slug']]);
        $config = Yaml::parseFile(App::getDataDir() . '/mcp_created/config.yaml');
        $this->assertSame('MCP Created', $config['name']);
        $this->assertSame(['8080/tcp' => 8080], $config['ports']);
        $this->assertSame('Europe/Berlin', $config['environment']['TZ']);
        $this->assertTrue($config['ingress']);
        $this->assertSame(8080, $config['ingress_port']);
        $this->assertStringStartsWith("FROM example/webapp:1.2.3\n", file_get_contents(App::getDataDir() . '/mcp_created/Dockerfile'));

        $this->assertSame("App 'mcp_created' already exists", self::fails('create_app', ['name' => 'MCP Created', 'image' => 'example/webapp']));
    }

    public function testCreateAppNeedsNameAndImage(): void
    {
        // Fehlt ein Pflichtargument, antwortet schon das SDK mit "invalid params"
        $response = self::rpc('tools/call', ['name' => 'create_app', 'arguments' => ['name' => 'No Image']]);

        $this->assertSame(-32602, $response['error']['code']);
    }

    public function testUpdateAppChangesOnlyWhatIsGiven(): void
    {
        AppServiceForMcp::create();

        $result = self::call('update_app', ['slug' => 'mcp_update_app', 'changes' => [
            'description' => 'Changed by MCP',
            'environment' => ['TZ' => 'Europe/Berlin'],
            'features'    => ['host_network' => true],
        ]]);

        $this->assertSame(['updated', 'mcp_update_app'], [$result['status'], $result['slug']]);
        $config = Yaml::parseFile(App::getDataDir() . '/mcp_update_app/config.yaml');
        $this->assertSame('Changed by MCP', $config['description']);
        $this->assertSame('Europe/Berlin', $config['environment']['TZ']);
        $this->assertTrue($config['host_network']);
        $this->assertSame(['8080/tcp' => 8080], $config['ports'], 'unchanged');
        $this->assertSame('Update App', $config['name'], 'unchanged');
    }

    public function testUpdateAppRejectsUnknownSettings(): void
    {
        AppServiceForMcp::create();

        $response = self::rpc('tools/call', ['name' => 'update_app', 'arguments' => ['slug' => 'mcp_update_app', 'changes' => ['version' => '9.9.9']]]);

        // Das Schema erlaubt nur bekannte Felder – Prüfung durch das SDK oder durch AppService::update()
        $this->assertTrue(isset($response['error']) || ($response['result']['isError'] ?? false), json_encode($response));
        $this->assertSame("App 'mcp_missing' not found", self::fails('update_app', ['slug' => 'mcp_missing', 'changes' => ['description' => 'x']]));
    }

    public function testSetImageTagAndVersionFixation(): void
    {
        self::newApp('mcp_tag');

        $this->assertSame(['status' => 'updated', 'slug' => 'mcp_tag', 'image_tag' => '1.3.0', 'version' => '1.0.1'], self::call('set_app_image_tag', ['slug' => 'mcp_tag', 'tag' => '1.3.0']));
        $this->assertSame(['status' => 'updated', 'slug' => 'mcp_tag', 'version_fixation' => true, 'version' => '1.3.0'], self::call('set_version_fixation', ['slug' => 'mcp_tag', 'enabled' => true]));
    }

    public function testDeleteApp(): void
    {
        $app = self::newApp('mcp_delete');

        $this->assertSame(['status' => 'deleted', 'slug' => 'mcp_delete'], self::call('delete_app', ['slug' => 'mcp_delete']));
        $this->assertDirectoryDoesNotExist($app->getAppDir());

        self::createApp(Converter::SLUG, ['config.yaml' => "name: HAOS App Converter\narch: [amd64]\n"]);
        $this->assertSame('System app cannot be deleted', self::fails('delete_app', ['slug' => Converter::SLUG]));
    }
}

/**
 * Eine App, wie die Oberfläche sie anlegt (vollständige Formulardaten)
 */
final class AppServiceForMcp
{
    public static function create(): void
    {
        \App\Service\AppService::save([
            'name'       => 'Update App',
            'slug'       => 'mcp_update_app',
            'image'      => 'example/webapp',
            'image_tag'  => '1.2.3',
            'version'    => '1.0.0',
            'ports_data' => ['ports' => ['8080/tcp' => 8080], 'descriptions' => []],
            'env_vars'   => [['key' => 'TZ', 'value' => 'UTC', 'editable' => false], ['key' => 'LEVEL', 'value' => 'info', 'editable' => true]],
            'allow_user_env' => true,
        ]);
    }
}
