/**
 * Der MCP-Server des Converters (/mcp) mit dem offiziellen MCP-Client (@modelcontextprotocol/sdk) – so wie Home
 * Assistant oder eine KI-App ihn nutzt. Die PHPUnit-Tests prüfen JSON-RPC von Hand; hier zählt, dass ein echter
 * Client sich verbindet und die Antworten versteht. Braucht PHP (php -S); ohne PHP wird übersprungen.
 */
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { Client } from '@modelcontextprotocol/sdk/client/index.js';
import { StreamableHTTPClientTransport } from '@modelcontextprotocol/sdk/client/streamableHttp.js';
import { hasPhp, MCP_TOKEN, startPhpServer } from '../support/php-server.js';

const skip = hasPhp ? false : 'needs PHP 8.5 with zip for php -S';
let server;

async function connect(token = MCP_TOKEN) {
    const client = new Client({ name: 'converter-test', version: '1.0.0' });
    const transport = new StreamableHTTPClientTransport(new URL('/mcp', server.url), {
        requestInit: { headers: { Authorization: `Bearer ${token}` } },
    });
    await client.connect(transport);
    return client;
}

before(async () => {
    if (hasPhp) server = await startPhpServer(Number(process.env.MCP_TEST_PORT ?? 8766));
});

after(async () => {
    await server?.stop();
});

test('a real MCP client connects and lists the tools', { skip }, async () => {
    const client = await connect();
    try {
        assert.equal(client.getServerVersion().name, 'HAOS App Converter');
        assert.ok(client.getServerCapabilities().tools, 'tools capability, required by Home Assistant');

        const { tools } = await client.listTools();
        const byName = Object.fromEntries(tools.map((tool) => [tool.name, tool]));
        assert.deepEqual(Object.keys(byName), [
            'list_apps', 'get_app', 'get_image_tags', 'inspect_image', 'check_app_update',
            'create_app', 'update_app', 'set_app_image_tag', 'set_version_fixation', 'delete_app',
        ]);
        assert.equal(byName.list_apps.annotations.readOnlyHint, true);
        assert.equal(byName.delete_app.annotations.destructiveHint, true);
    } finally {
        await client.close();
    }
});

test('tools return structured results and tool errors', { skip }, async () => {
    const client = await connect();
    try {
        const created = await client.callTool({ name: 'create_app', arguments: { name: 'Client App', image: 'example/webapp', image_tag: '1.2.3' } });
        assert.equal(created.isError, false, JSON.stringify(created));
        assert.equal(created.structuredContent.slug, 'client_app');

        const listed = await client.callTool({ name: 'list_apps', arguments: {} });
        assert.ok(listed.structuredContent.apps.some((app) => app.slug === 'client_app'));

        const image = await client.callTool({ name: 'inspect_image', arguments: { image: 'example/webapp', tag: '1.2.3' } });
        assert.deepEqual(image.structuredContent.architectures, ['amd64', 'aarch64']);

        const missing = await client.callTool({ name: 'get_app', arguments: { slug: 'no_such_app' } });
        assert.equal(missing.isError, true);
        assert.equal(missing.content[0].text, "App 'no_such_app' not found");
    } finally {
        await client.close();
    }
});

test('a client without the right token is refused', { skip }, async () => {
    await assert.rejects(connect('wrong-token'), /401|Unauthorized|invalid_token|Missing or wrong/i);
});
