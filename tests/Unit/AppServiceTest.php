<?php

namespace Tests\Unit;

use App\App;
use App\File\Repository\RepositoryYaml;
use App\Service\ActionNotAllowedException;
use App\Service\AppService;
use App\Tools\Converter;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * AppService: gemeinsame Logik für die Oberfläche und den MCP-Server. Die HTTP-Tests prüfen dasselbe über die
 * Controller; hier steht, worauf sich die MCP-Werkzeuge verlassen.
 */
class AppServiceTest extends AppTestCase
{
    private ?string $repositoryYaml = null;
    private array $repositoryData = [];

    // save() legt repository.yaml über RepositoryYaml::instance() an – das Objekt teilen sich alle Tests
    protected function setUp(): void
    {
        $file = App::getDataDir() . '/repository.yaml';
        $this->repositoryYaml = is_file($file) ? file_get_contents($file) : null;
        $this->repositoryData = RepositoryYaml::instance()->getData();
    }

    protected function tearDown(): void
    {
        $file = App::getDataDir() . '/repository.yaml';
        $this->repositoryYaml === null ? @unlink($file) : file_put_contents($file, $this->repositoryYaml);
        RepositoryYaml::instance()->setData($this->repositoryData);
    }

    public function testSaveCreatesTheAppFromItsName(): void
    {
        $app = AppService::save(['name' => 'Service App', 'image' => 'example/webapp', 'image_tag' => '1.2.3']);

        $this->assertSame('service_app', $app->slug);
        $this->assertSame('Service App', AppService::get('service_app')['name']);
        $this->assertSame($app->getAppDir(), AppService::path($app));
    }

    public function testSaveNeedsSlugOrName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Either slug or name is required');

        AppService::save(['image' => 'example/webapp']);
    }

    public function testUpdateMetadataOnlyTakesTheSwitches(): void
    {
        self::createApp('service_meta', ['config.yaml' => "name: Meta\nversion: 1.0.0\narch: [amd64]\n", 'Dockerfile' => "FROM example/webapp:1.2.3\n"]);

        $this->assertSame(['version_fixation' => true], AppService::updateMetadata('service_meta', ['version_fixation' => true]));
        $this->assertSame('1.2.3', AppService::get('service_meta')['version']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Metadata 'original_cmd' cannot be changed here");
        AppService::updateMetadata('service_meta', ['original_cmd' => 'id']);
    }

    public function testSetImageTagIncreasesTheVersion(): void
    {
        $app = self::createApp('service_tag', ['config.yaml' => "name: Tag\nversion: 1.0.0\narch: [amd64]\n", 'Dockerfile' => "FROM example/webapp:1.2.3\n"]);

        AppService::setImageTag('service_tag', '1.3.0');

        $this->assertSame('1.0.1', Yaml::parseFile($app->getAppDir() . '/config.yaml')['version']);
        $this->assertStringStartsWith("FROM example/webapp:1.3.0\n", file_get_contents($app->getAppDir() . '/Dockerfile'));
    }

    public function testTheConverterCannotBeDeleted(): void
    {
        $this->expectException(ActionNotAllowedException::class);

        AppService::delete(Converter::SLUG);
    }

    public function testDeleteRemovesTheApp(): void
    {
        $app = self::createApp('service_delete', ['config.yaml' => "name: Delete\narch: [amd64]\n"]);

        AppService::delete('service_delete');

        $this->assertDirectoryDoesNotExist($app->getAppDir());
    }

    public function testCheckUpdateListsNewerTags(): void
    {
        self::createApp('service_update', ['config.yaml' => "name: Update\narch: [amd64]\n", 'Dockerfile' => "FROM example/webapp:1.2.3\n"]);

        $result = AppService::checkUpdate('service_update', force: true);

        $this->assertSame('success', $result['status']);
        $this->assertSame('example/webapp:1.2.3', $result['image']);
        $this->assertSame(['fix' => '1.2.4', 'minor' => '1.3.0', 'major' => '2.0.0'], array_intersect_key($result, ['fix' => 1, 'minor' => 1, 'major' => 1]));
    }
}
