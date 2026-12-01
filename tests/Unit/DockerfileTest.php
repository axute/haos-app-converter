<?php

namespace Tests\Unit;

use App\File\App\Defaults\Dockerfile as Defaults;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;

class DockerfileTest extends AppTestCase
{
    public function testDefaultsWithoutFile(): void
    {
        $dockerfile = self::createApp('dockerfile_defaults')->dockerfile;

        $this->assertSame('alpine', $dockerfile->image);
        $this->assertSame('latest', $dockerfile->image_tag);
        $this->assertFalse($dockerfile->needRunSh);
        $this->assertSame("FROM alpine:latest\n", (string)$dockerfile);
    }

    public function testParsesExistingDockerfile(): void
    {
        $dockerfile = self::createApp('dockerfile_parse', [
            'Dockerfile' => "FROM ghcr.io/user/app:2.1.0\n" . Defaults::ALLOW_USER_ENV . "\n" . Defaults::STARTUP_SCRIPT . "\n" . Defaults::NEED_RUN_SH . "\n",
        ])->dockerfile;

        $this->assertSame('ghcr.io/user/app', $dockerfile->image);
        $this->assertSame('2.1.0', $dockerfile->image_tag);
        $this->assertTrue($dockerfile->allowUserEnv);
        $this->assertTrue($dockerfile->startupScript);
        $this->assertTrue($dockerfile->needRunSh);
    }

    public static function legacyBlocks(): array
    {
        // Schreibweisen von Converter-Versionen vor 450536c
        return [
            'gomplate without comment' => [
                "COPY --from=hairyhenderson/gomplate:stable /gomplate /bin/gomplate",
                [true, false, false],
            ],
            'startup script' => [
                "# Add startup script\nCOPY start.sh /start.sh\nRUN chmod +x /start.sh",
                [false, true, false],
            ],
            'split wrapper block' => [
                "# Add wrapper script\nCOPY run.sh /run.sh\nRUN chmod +x /run.sh\n\n# Add stored original entrypoint/cmd\nCOPY original_entrypoint /run/original_entrypoint\nCOPY original_cmd /run/original_cmd\n\nENTRYPOINT [\"/run.sh\"]\nCMD []",
                [false, false, true],
            ],
            'plain dockerfile' => [
                "",
                [false, false, false],
            ],
        ];
    }

    #[DataProvider('legacyBlocks')]
    public function testDetectsBlocksOfOlderFormatsAndCrlf(string $block, array $expected): void
    {
        foreach (["\n" => 'lf', "\r\n" => 'crlf'] as $eol => $name) {
            $content = str_replace("\n", $eol, "FROM example/plain:latest\n" . $block . "\n");
            $dockerfile = self::createApp('dockerfile_legacy_' . md5($block) . '_' . $name, ['Dockerfile' => $content])->dockerfile;

            $this->assertSame(
                $expected,
                [$dockerfile->allowUserEnv, $dockerfile->startupScript, $dockerfile->needRunSh],
                "allowUserEnv/startupScript/needRunSh ($name)"
            );
            $this->assertSame('example/plain', $dockerfile->image, "image ($name)");
            $this->assertSame('latest', $dockerfile->image_tag, "tag ($name)");
        }
    }

    public function testParsesImageWithoutTag(): void
    {
        $dockerfile = self::createApp('dockerfile_no_tag', ['Dockerfile' => "FROM example/plain\n"])->dockerfile;

        $this->assertSame('example/plain', $dockerfile->image);
        $this->assertSame('latest', $dockerfile->image_tag);
    }

    public function testRendersQuirksBlocksInFixedOrder(): void
    {
        $dockerfile = self::createApp('dockerfile_render')->dockerfile;
        $dockerfile->image = 'nginx';
        $dockerfile->image_tag = '1.25';
        $dockerfile->startupScript = true;
        $dockerfile->allowUserEnv = true;

        $this->assertSame(
            "FROM nginx:1.25\n" . Defaults::ALLOW_USER_ENV . "\n" . Defaults::STARTUP_SCRIPT . "\n" . Defaults::NEED_RUN_SH . "\n",
            (string)$dockerfile
        );
    }

    public function testRendersWithoutTagWhenEmpty(): void
    {
        $dockerfile = self::createApp('dockerfile_empty_tag')->dockerfile;
        $dockerfile->image = 'nginx';
        $dockerfile->image_tag = '';

        $this->assertSame("FROM nginx\n", (string)$dockerfile);
    }

    public function testSetImageSplitsTagAndSaves(): void
    {
        $app = self::createApp('dockerfile_set_image');

        $app->dockerfile->setImage('nginx:1.25');
        $this->assertSame('1.25', $app->dockerfile->image_tag);

        $app->dockerfile->setImage('redis', '7');
        $this->assertSame('redis', $app->dockerfile->image);
        $this->assertSame('7', $app->dockerfile->image_tag);

        $app->dockerfile->setImage('postgres');
        $this->assertSame('latest', $app->dockerfile->image_tag);
        $this->assertSame("FROM postgres:latest\n", file_get_contents($app->getAppDir() . '/Dockerfile'));
    }

    public function testImageUrl(): void
    {
        $dockerfile = self::createApp('dockerfile_url')->dockerfile;

        $dockerfile->image = 'nginx';
        $this->assertSame('https://hub.docker.com/_/nginx', $dockerfile->getImageUrl());

        $dockerfile->image = 'fnsys/dockhand';
        $this->assertSame('https://hub.docker.com/r/fnsys/dockhand', $dockerfile->getImageUrl());

        $dockerfile->image = 'ghcr.io/axute/haos-app-converter';
        $this->assertSame('https://ghcr.io/axute/haos-app-converter', $dockerfile->getImageUrl());
    }
}
