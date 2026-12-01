<?php

namespace Tests\Snapshot;

use App\File\App\Defaults\Dockerfile as Defaults;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;
use Tests\SnapshotTrait;

/**
 * Verhalten gegenüber bereits vorhandenen Apps (Fixture: tests/fixtures/apps/dockhand).
 */
class ExistingAppTest extends AppTestCase
{
    use SnapshotTrait;

    public function testLoadsExistingAppForWebUi(): void
    {
        $app = self::createAppFromFixture('dockhand', 'dockhand_load');

        $this->assertMatchesSnapshot('existing/dockhand.webui', self::toJson($app->getData()));
    }

    public function testResavingRewritesFilesInCurrentFormat(): void
    {
        $app = self::createAppFromFixture('dockhand', 'dockhand_resave')->save();

        $this->assertMatchesSnapshot('existing/dockhand.resaved', self::dumpDirectory($app->getAppDir()));
    }

    public static function lineEndings(): array
    {
        return [
            'LF'   => ["\n"],
            'CRLF' => ["\r\n"],
        ];
    }

    /**
     * Das Dockerfile der Fixture stammt aus einer Converter-Version vor 450536c (Leerzeilen, andere Kommentare,
     * gomplate ohne Kommentar). Ein Tag-Update wie in AppController::convert() muss alle Blöcke erhalten.
     */
    #[DataProvider('lineEndings')]
    public function testConvertingAppWithOlderDockerfileFormatKeepsAllBlocks(string $eol): void
    {
        $files = self::fixtureFiles('dockhand');
        $files['Dockerfile'] = str_replace("\n", $eol, $files['Dockerfile']);
        $app = self::createApp('dockhand_convert_' . bin2hex($eol), $files);
        $dockerfile = $app->getAppDir() . '/Dockerfile';

        $app->dockerfile->image_tag = 'v1.0.18';
        $app->increaseVersion();

        $this->assertSame(
            "FROM fnsys/dockhand:v1.0.18\n" . Defaults::ALLOW_USER_ENV . "\n" . Defaults::STARTUP_SCRIPT . "\n" . Defaults::NEED_RUN_SH . "\n",
            file_get_contents($dockerfile)
        );
    }

    public function testMigratesConfigJsonToYaml(): void
    {
        $app = self::createApp('legacy_json', [
            'config.json' => json_encode(['name' => 'Legacy', 'version' => '0.9.0', 'slug' => 'legacy_json', 'arch' => ['amd64']]),
        ]);

        $this->assertFileDoesNotExist($app->getAppDir() . '/config.json');
        $this->assertFileExists($app->getAppDir() . '/config.yaml');
        $this->assertSame('Legacy', $app->config->name);
        $this->assertSame('0.9.0', $app->config->version);
    }

    public function testIncreaseVersionBumpsPatch(): void
    {
        $app = self::createApp('version_bump', ['config.yaml' => "name: Bump\nversion: 1.4.9\n"]);

        $app->increaseVersion();

        $this->assertSame('1.4.10', $app->config->version);
    }

    public function testIncreaseVersionAppendsToNonSemver(): void
    {
        $app = self::createApp('version_append', ['config.yaml' => "name: Append\nversion: '2024'\n"]);

        $app->increaseVersion();

        $this->assertSame('2024.1', $app->config->version);
    }

    public function testIncreaseVersionWithFixationFollowsImageTag(): void
    {
        $app = self::createApp('version_fixed', [
            'config.yaml'   => "name: Fixed\nversion: 1.0.0\n",
            'Dockerfile'    => "FROM fnsys/dockhand:v1.0.18\n",
            'metadata.json' => json_encode(['version_fixation' => true]),
        ]);

        $app->increaseVersion();

        $this->assertSame('1.0.18', $app->config->version);
    }
}
