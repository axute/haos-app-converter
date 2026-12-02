<?php

namespace Tests\Unit;

use App\Tools\Crane;
use PHPUnit\Framework\TestCase;

/**
 * Crane liest aus dem crane-Cache, der im Bootstrap aus tests/fixtures/crane vorbelegt wird.
 */
class CraneTest extends TestCase
{
    public function testSplitsImageAndTag(): void
    {
        $crane = new Crane('example/webapp:1.2.3');

        $this->assertSame('example/webapp', $crane->image);
        $this->assertSame('1.2.3', $crane->image_tag);
        $this->assertSame('example/webapp:1.2.3', (string)$crane);
        $this->assertTrue($crane->isValid());
    }

    public function testDefaultsToLatest(): void
    {
        $this->assertSame('example/plain:latest', (string)new Crane('example/plain'));
    }

    public function testTemplatedImageIsInvalid(): void
    {
        $this->assertFalse((new Crane('ghcr.io/user/{arch}-app:1.0.0'))->isValid());
    }

    public function testReadsTags(): void
    {
        $this->assertSame(
            ['latest', '1.2.3', '1.2.4', '1.2.5-beta', '1.3.0', '2.0.0', 'v1.9.9'],
            Crane::i('example/webapp:1.2.3')->getTags()
        );
    }

    public function testReadsEnvVarsWithoutPath(): void
    {
        $this->assertSame(
            ['EMPTY_VALUE' => '', 'TZ' => 'UTC', 'WEBAPP_PORT' => '8080'],
            Crane::i('example/webapp:1.2.3')->getEnvVars()
        );
    }

    public function testReadsExposedPorts(): void
    {
        $this->assertSame(['8080' => 'tcp', '5353' => 'udp'], Crane::i('example/webapp:1.2.3')->getPorts());
        $this->assertSame([], Crane::i('example/plain')->getPorts());
    }

    public function testReadsEntrypointAndCmdAsStrings(): void
    {
        $crane = Crane::i('example/webapp:1.2.3');
        $this->assertSame('/docker-entrypoint.sh', $crane->getEntryPoint());
        $this->assertSame('webapp --serve', $crane->getCmd());

        $plain = Crane::i('example/plain');
        $this->assertSame('/bin/sh', $plain->getCmd());
        // Image ohne Entrypoint: der Default des Aufrufers greift (früher übergab load() $force als Default → '')
        $this->assertSame('fallback', $plain->getEntryPoint('fallback'));
        $this->assertNull($plain->getEntryPoint());
        $this->assertNull(Crane::i('unreachable/cmd:1.0.0')->getCmd());
        $this->assertSame('fallback', Crane::i('unreachable/cmd:1.0.0')->getCmd('fallback'));
    }

    public function testReadsArchitectures(): void
    {
        $this->assertSame(['amd64', 'aarch64'], Crane::i('example/webapp:1.2.3')->getArchitectures());
    }

    public function testFindsUpdatesWithinSameTagSchema(): void
    {
        // 1.2.5-beta (Pre-Release) und v1.9.9 (v-Präfix) haben ein anderes Schema und zählen nicht
        $this->assertSame(
            ['fix' => '1.2.4', 'minor' => '1.3.0', 'major' => '2.0.0'],
            Crane::i('example/webapp:1.2.3')->getPossibleUpdates()
        );
    }

    public function testFindsUpdatesForVPrefixedTags(): void
    {
        $this->assertSame(
            ['fix' => 'v1.0.18', 'minor' => 'v1.1.0', 'major' => 'v2.0.0'],
            Crane::i('fnsys/dockhand:v1.0.17')->getPossibleUpdates()
        );
    }

    public function testNoUpdatesForNonSemverTag(): void
    {
        $this->assertSame(
            ['fix' => null, 'minor' => null, 'major' => null],
            Crane::i('example/plain:latest')->getPossibleUpdates()
        );
    }

    public function testPicksHighestUpdateRegardlessOfTagOrder(): void
    {
        // crane ls liefert Tags oft alphabetisch (1.10.0 vor 1.9.0) – entscheidend ist die höchste Version
        $this->assertSame(
            ['fix' => '1.2.5', 'minor' => '1.10.0', 'major' => '3.0.0'],
            Crane::i('example/unordered:1.2.0')->getPossibleUpdates()
        );
    }

    public function testRefreshKeepsKnownTagsWhenCraneFails(): void
    {
        // Der Test-Stub für crane schlägt immer fehl
        $this->assertSame(
            ['latest', '1.2.3', '1.2.4', '1.2.5-beta', '1.3.0', '2.0.0', 'v1.9.9'],
            Crane::i('example/webapp:1.2.3')->getTags(force: true)
        );
    }
}
