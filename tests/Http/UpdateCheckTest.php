<?php

namespace Tests\Http;

use App\Http\Application;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\AppTestCase;

/**
 * Update-Prüfung (GET /fragments/check-update/{slug}): Sie muss neue Tags der Registry sehen,
 * auch wenn der crane-Tag-Cache noch die alte Liste enthält.
 */
class UpdateCheckTest extends AppTestCase
{
    private string $stubDir = '';
    private string|false $path = false;

    protected function setUp(): void
    {
        // crane-Stub, der für "ls" neuere Tags liefert als der Cache (tests/fixtures/crane/tags.json: nur 1.0.0)
        $this->stubDir = TEST_DATA_DIR . '/stub-' . bin2hex(random_bytes(4));
        mkdir($this->stubDir);
        file_put_contents($this->stubDir . '/crane', "#!/bin/sh\nif [ \"\$1\" = ls ]; then printf '1.0.0\\n1.0.1\\n1.1.0\\n2.0.0\\n'; exit 0; fi\nexit 1\n");
        chmod($this->stubDir . '/crane', 0755);
        $this->path = getenv('PATH');
        putenv('PATH=' . $this->stubDir . PATH_SEPARATOR . $this->path);
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->path);
    }

    public function testFindsTagsThatAreNotInTheCacheYet(): void
    {
        self::createApp('update_check_refresh', [
            'config.yaml' => "name: Refresh\narch: [amd64]\n",
            'Dockerfile'  => "FROM example/refresh:1.0.0\n",
        ]);

        $request = (new ServerRequestFactory())->createServerRequest('GET', '/fragments/check-update/update_check_refresh');
        $response = Application::create()->handle($request);
        $html = (string)$response->getBody();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Fix: 1.0.1', $html);
        $this->assertStringContainsString('Minor: 1.1.0', $html);
        $this->assertStringContainsString('Major: 2.0.0', $html);
        // Die Badges heben den Tag genau dieser App an
        $this->assertStringContainsString("updateAppTag('update_check_refresh','1.0.1')", $html);
        $this->assertStringNotContainsString('Up to date', $html);
    }
}
