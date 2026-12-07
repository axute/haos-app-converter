<?php

namespace Tests\Unit;

use App\Service\ImageService;
use PHPUnit\Framework\TestCase;

/**
 * ImageService: Angaben zu einem Image aus dem crane-Cache (tests/fixtures/crane). Nicht lesbare Images geben
 * leere Listen bzw. "unknown" zurück statt eines Fehlers.
 */
class ImageServiceTest extends TestCase
{
    public function testTagsAreSorted(): void
    {
        $this->assertSame(['latest', '2.0.0', 'v1.9.9', '1.3.0', '1.2.5-beta', '1.2.4', '1.2.3'], ImageService::tags('example/webapp'));
    }

    public function testUnknownImageHasOnlyLatest(): void
    {
        $this->assertSame(['latest'], ImageService::tags('example/unknown-image'));
    }

    public function testEnvVarsAndPorts(): void
    {
        $this->assertSame(['EMPTY_VALUE' => '', 'TZ' => 'UTC', 'WEBAPP_PORT' => '8080'], ImageService::envVars('example/webapp', '1.2.3'));
        $this->assertSame(['8080' => 'tcp', '5353' => 'udp'], ImageService::ports('example/webapp', '1.2.3'));
        $this->assertSame([], ImageService::ports('example/unknown-image', '1.0'));
    }

    public function testPackageManagerOfAnUnreadableImageIsUnknown(): void
    {
        $this->assertSame(['pm' => 'unknown'], ImageService::packageManager('example/unknown-image', '1.0'));
    }
}
