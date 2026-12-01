<?php

namespace Tests\Unit;

use App\Tools\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VersionTest extends TestCase
{
    public static function validTags(): array
    {
        return [
            'plain'                => ['1.2.3', '1.2.3', 'v1.2.3', true],
            'v-prefix'             => ['v1.2.3', '1.2.3', 'v1.2.3', true],
            'pre-release'          => ['1.2.3-beta.1', '1.2.3-beta.1', 'v1.2.3-beta.1', false],
            'build metadata'       => ['1.2.3+build.5', '1.2.3+build.5', 'v1.2.3+build.5', true],
            'pre-release and meta' => ['v2.0.0-rc.1+abc', '2.0.0-rc.1+abc', 'v2.0.0-rc.1+abc', false],
            'zeros'                => ['0.0.0', '0.0.0', 'v0.0.0', true],
        ];
    }

    #[DataProvider('validTags')]
    public function testParsesSemverTags(string $tag, string $string, string $vTag, bool $stable): void
    {
        $version = Version::fromSemverTag($tag);

        $this->assertNotNull($version);
        $this->assertSame($string, (string)$version);
        $this->assertSame($vTag, $version->getTag());
        $this->assertSame($stable, $version->isStable());
    }

    public static function invalidTags(): array
    {
        return [
            ['latest'],
            ['1.2'],
            ['1'],
            ['01.2.3'],
            ['1.2.3.4'],
            ['V1.2.3'],
            ['main'],
            [''],
        ];
    }

    #[DataProvider('invalidTags')]
    public function testRejectsNonSemverTags(string $tag): void
    {
        $this->assertNull(Version::fromSemverTag($tag));
    }

    public function testExposesParts(): void
    {
        $version = Version::fromSemverTag('v3.14.15-alpha+exp');

        $this->assertSame(3, $version->major);
        $this->assertSame(14, $version->minor);
        $this->assertSame(15, $version->patch);
        $this->assertSame('alpha', $version->preRelease);
        $this->assertSame('exp', $version->buildMetadata);
        $this->assertTrue($version->hasMetadata());
        $this->assertSame([
            'major'         => 3,
            'minor'         => 14,
            'patch'         => 15,
            'prerelease'    => 'alpha',
            'buildmetadata' => 'exp',
        ], $version->jsonSerialize());
    }

    public function testCompares(): void
    {
        $v123 = Version::fromSemverTag('1.2.3');
        $v124 = Version::fromSemverTag('1.2.4');
        $v130 = Version::fromSemverTag('1.3.0');

        $this->assertTrue($v124->isNewerThan($v123));
        $this->assertFalse($v123->isNewerThan($v124));
        $this->assertFalse($v123->isNewerThan($v123));
        $this->assertSame(-1, $v123->compare($v130));
        $this->assertSame(0, $v123->compare(Version::fromSemverTag('v1.2.3')));
        $this->assertTrue($v130->compare($v124, '>'));
    }

    public function testPreReleaseIsOlderThanRelease(): void
    {
        $this->assertTrue(Version::fromSemverTag('1.2.3')->isNewerThan(Version::fromSemverTag('1.2.3-beta')));
    }
}
