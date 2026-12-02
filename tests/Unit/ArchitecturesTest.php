<?php

namespace Tests\Unit;

use App\App;
use App\File\App\Config;
use App\Tools\Crane;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * Nur Architekturen, die Home Assistant noch unterstützt: aarch64 und amd64 (arm64 heißt dort aarch64).
 * armhf, armv7 und i386 führt der Supervisor als veraltet und warnt beim Laden.
 */
class ArchitecturesTest extends AppTestCase
{
    private string|false $path = false;

    protected function setUp(): void
    {
        $this->path = getenv('PATH');
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->path);
    }

    public function testMultiArchImageKeepsOnlySupportedArchitectures(): void
    {
        // crane-Stub, der für "manifest" einen Index mit vier Plattformen liefert
        $manifest = json_encode(['manifests' => [
            ['platform' => ['os' => 'linux', 'architecture' => 'amd64']],
            ['platform' => ['os' => 'linux', 'architecture' => 'arm64', 'variant' => 'v8']],
            ['platform' => ['os' => 'linux', 'architecture' => 'arm', 'variant' => 'v7']],
            ['platform' => ['os' => 'linux', 'architecture' => '386']],
        ]]);
        $dir = TEST_DATA_DIR . '/stub-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/crane", "#!/bin/sh\nif [ \"\$1\" = manifest ]; then echo '$manifest'; exit 0; fi\nexit 1\n");
        chmod("$dir/crane", 0755);
        putenv("PATH=$dir" . PATH_SEPARATOR . $this->path);

        $this->assertSame(['amd64', 'aarch64'], Crane::i('example/multiarch:1.0.0')->getArchitectures());
    }

    public function testOldCacheEntriesAreFiltered(): void
    {
        // tests/fixtures/crane/manifest.json: ["amd64", "armv7", "aarch64", "i386"]
        $this->assertSame(['amd64', 'aarch64'], Crane::i('example/oldcache:1.0.0')->getArchitectures());
    }

    public function testRenamesArm64AndDropsDeprecated(): void
    {
        $this->assertSame(['aarch64', 'amd64'], Config::supportedArchitectures(['arm64', 'armv7', 'amd64', 'aarch64', 'i386', 'armhf']));
    }

    public function testSavingAnExistingAppDropsDeprecatedArchitectures(): void
    {
        $app = self::createApp('arch_existing', ['config.yaml' => "name: Old\narch: [armv7, amd64, armhf, aarch64, i386]\n"]);

        $app->save();

        $this->assertSame(['amd64', 'aarch64'], Yaml::parseFile($app->getAppDir() . '/config.yaml')['arch']);
    }

    public function testAppWithOnlyDeprecatedArchitecturesKeepsThem(): void
    {
        // Eine leere Liste wäre schlechter: Home Assistant böte die App dann gar nicht an
        $app = self::createApp('arch_only_armv7', ['config.yaml' => "name: Armv7\narch: [armv7]\n"]);

        $app->save();

        $this->assertSame(['armv7'], Yaml::parseFile($app->getAppDir() . '/config.yaml')['arch']);
    }
}
