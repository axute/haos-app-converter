<?php

namespace Tests\Http;

use App\Http\Application;
use App\Tools\Scripts;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Paketmanager-Erkennung (GET /image/{image}/pm/{tag}) über helper/detect_pm.sh und crane.
 */
class PackageManagerTest extends TestCase
{
    private string|false $crane = false;

    protected function setUp(): void
    {
        $this->crane = getenv('CRANE');
    }

    protected function tearDown(): void
    {
        putenv('CRANE=' . $this->crane);
    }

    /** crane-Stub, dessen "config" eine History mit apk liefert (Alpine-Image) */
    private static function useAlpineCrane(): void
    {
        $stub = TEST_DATA_DIR . '/crane-alpine-' . bin2hex(random_bytes(4));
        file_put_contents($stub, "#!/bin/sh\nif [ \"\$1\" = config ]; then echo '{\"history\":[{\"created_by\":\"/bin/sh -c apk add curl\"}]}'; exit 0; fi\nexit 1\n");
        chmod($stub, 0755);
        putenv('CRANE=' . $stub);
    }

    private static function detect(string $path): array
    {
        $response = Application::create()->handle((new ServerRequestFactory())->createServerRequest('GET', $path));
        self::assertSame(200, $response->getStatusCode());
        return json_decode((string)$response->getBody(), true);
    }

    public function testUnreadableImageIsNotCached(): void
    {
        // Standard-Stub: crane schlägt immer fehl
        $this->assertSame('unknown', self::detect('/image/example/unreadable/pm/1.0.0')['pm']);
        $this->assertArrayNotHasKey('example/unreadable:1.0.0', Scripts::getDetectPMCache());

        // Sobald das Image lesbar ist, wird neu erkannt statt "unknown" aus dem Cache zu liefern
        self::useAlpineCrane();
        $this->assertSame(['pm' => 'apk'], self::detect('/image/example/unreadable/pm/1.0.0'));
        $this->assertSame('apk', Scripts::getDetectPMCache()['example/unreadable:1.0.0']);
    }

    public function testForceBypassesStoredResult(): void
    {
        // Ein früher gespeicherter Fehlschlag
        Scripts::setDetectPmCache(['example/stale:1.0.0' => 'unknown'] + Scripts::getDetectPMCache());
        $this->assertSame(['pm' => 'unknown', 'cached' => true], self::detect('/image/example/stale/pm/1.0.0'));

        self::useAlpineCrane();
        $this->assertSame(['pm' => 'apk'], self::detect('/image/example/stale/pm/1.0.0?force=1'));
    }
}
