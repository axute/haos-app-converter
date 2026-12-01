<?php

namespace Tests\Unit;

use App\App;
use App\Tools\Crane;
use App\Tools\ImageReference;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;

class ImageReferenceTest extends AppTestCase
{
    private const string IMAGE = 'registry.local:5000/team/app';

    public static function references(): array
    {
        return [
            'official image'            => ['nginx', 'nginx', null],
            'official image with tag'   => ['nginx:1.25', 'nginx', '1.25'],
            'user image with tag'       => ['fnsys/dockhand:v1.0.17', 'fnsys/dockhand', 'v1.0.17'],
            'registry without port'     => ['ghcr.io/user/app:2.0', 'ghcr.io/user/app', '2.0'],
            'registry with port'        => ['registry:5000/app', 'registry:5000/app', null],
            'registry with port and tag' => ['registry:5000/app:1.0', 'registry:5000/app', '1.0'],
            'nested path with port'     => ['registry.local:5000/team/app:2.1.0', 'registry.local:5000/team/app', '2.1.0'],
            'localhost with port'       => ['localhost:5000/app', 'localhost:5000/app', null],
        ];
    }

    #[DataProvider('references')]
    public function testSplitsNameAndTag(string $reference, string $name, ?string $tag): void
    {
        $this->assertSame([$name, $tag], ImageReference::split($reference));
    }

    public function testCraneKeepsRegistryPortInImageName(): void
    {
        $crane = new Crane(self::IMAGE . ':2.1.0');
        $this->assertSame(self::IMAGE, $crane->image);
        $this->assertSame('2.1.0', $crane->image_tag);

        $withoutTag = new Crane(self::IMAGE);
        $this->assertSame(self::IMAGE, $withoutTag->image);
        $this->assertSame('latest', $withoutTag->image_tag);
    }

    public function testDockerfileParsesRegistryWithPort(): void
    {
        $withTag = self::createApp('port_dockerfile_tag', ['Dockerfile' => 'FROM ' . self::IMAGE . ":2.1.0\n"])->dockerfile;
        $this->assertSame(self::IMAGE, $withTag->image);
        $this->assertSame('2.1.0', $withTag->image_tag);

        $withoutTag = self::createApp('port_dockerfile_no_tag', ['Dockerfile' => 'FROM ' . self::IMAGE . "\n"])->dockerfile;
        $this->assertSame(self::IMAGE, $withoutTag->image);
        $this->assertSame('latest', $withoutTag->image_tag);
    }

    public function testDockerfileSetImageWithPort(): void
    {
        $app = self::createApp('port_set_image');

        $app->dockerfile->setImage(self::IMAGE, '2.1.0');
        $this->assertSame(self::IMAGE, $app->dockerfile->image);
        $this->assertSame('2.1.0', $app->dockerfile->image_tag);

        $app->dockerfile->setImage(self::IMAGE . ':3.0.0');
        $this->assertSame('3.0.0', $app->dockerfile->image_tag);
    }

    public function testGeneratingAppFromRegistryWithPort(): void
    {
        $data = [
            'name'             => 'Port Registry App',
            'image'            => self::IMAGE,
            'image_tag'        => '2.1.0',
            'version_fixation' => true,
        ];

        $app = App::detectOrCreate($data)->update($data)->save();

        $this->assertSame('FROM ' . self::IMAGE . ":2.1.0\n", file_get_contents($app->getAppDir() . '/Dockerfile'));
        $this->assertSame(['amd64', 'aarch64'], $app->config->arch);
        $this->assertSame('2.1.0', $app->config->version, 'version fixation needs the real tag');
        $this->assertSame(self::IMAGE, $app->getData()['image']);
        $this->assertSame('2.1.0', $app->getData()['image_tag']);
    }

    public function testUpdateCheckForRegistryWithPort(): void
    {
        $this->assertSame(
            ['fix' => '2.1.1', 'minor' => '2.2.0', 'major' => '3.0.0'],
            Crane::i(self::IMAGE . ':2.1.0')->getPossibleUpdates()
        );
    }
}
