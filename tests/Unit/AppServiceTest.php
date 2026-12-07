<?php

namespace Tests\Unit;

use App\App;
use App\Service\ActionNotAllowedException;
use App\Service\AppService;
use App\Tools\Converter;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;
use Tests\RestoresRepositoryYaml;

/**
 * AppService: gemeinsame Logik für die Oberfläche und den MCP-Server. Die HTTP-Tests prüfen dasselbe über die
 * Controller; hier steht, worauf sich die MCP-Werkzeuge verlassen.
 */
class AppServiceTest extends AppTestCase
{
    use RestoresRepositoryYaml;

    public function testSaveCreatesTheAppFromItsName(): void
    {
        $app = AppService::save(['name' => 'Service App', 'image' => 'example/webapp', 'image_tag' => '1.2.3']);

        $this->assertSame('service_app', $app->slug);
        $this->assertSame('Service App', AppService::get('service_app')['name']);
        $this->assertSame($app->getAppDir(), AppService::path($app));
    }

    public function testUpdateKeepsEverythingNotGiven(): void
    {
        $app = AppService::save([
            'name' => 'Update Me', 'image' => 'example/webapp', 'image_tag' => '1.2.3', 'version' => '1.0.0',
            'ports_data' => ['ports' => ['8080/tcp' => 8080], 'descriptions' => ['8080/tcp' => 'Web']],
            'env_vars'   => [['key' => 'TZ', 'value' => 'UTC', 'editable' => false], ['key' => 'LEVEL', 'value' => 'info', 'editable' => true]],
            'allow_user_env' => true,
            'map' => [['folder' => 'share', 'mode' => 'rw', 'path' => null]],
        ]);

        AppService::update($app->slug, [
            'environment'  => ['TZ' => 'Europe/Berlin', 'NEW' => '1'],
            'ports'        => ['8080/tcp' => 18080, '9000/tcp' => null],
            'ingress_port' => 8080,
            'privileged'   => ['NET_ADMIN'],
        ]);

        $config = Yaml::parseFile($app->getAppDir() . '/config.yaml');
        $this->assertSame(['TZ' => 'Europe/Berlin', 'NEW' => '1'], array_diff_key($config['environment'], ['HAOS_CONVERTER_BASHIO_VERSION' => 1]));
        $this->assertSame(['LEVEL' => 'info'], array_diff_key($config['options'], ['env_vars' => 1]), 'editable variables stay');
        $this->assertSame(['8080/tcp' => 18080, '9000/tcp' => null], $config['ports']);
        $this->assertSame(['8080/tcp' => 'Web'], $config['ports_description'], 'descriptions of kept ports stay');
        $this->assertTrue($config['ingress']);
        $this->assertSame(['NET_ADMIN'], $config['privileged']);
        $this->assertSame([['type' => 'share', 'read_only' => false]], $config['map'], 'unchanged');
        $this->assertSame('Update Me', $config['name']);

        AppService::update($app->slug, ['ingress_port' => null]);
        $this->assertArrayNotHasKey('ingress', Yaml::parseFile($app->getAppDir() . '/config.yaml'), 'null turns ingress off');
    }

    public function testUpdateRejectsUnknownSettings(): void
    {
        $app = AppService::save(['name' => 'Update Unknown', 'image' => 'example/webapp', 'image_tag' => '1.2.3']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown setting 'version'");
        AppService::update($app->slug, ['version' => '9.9.9']);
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
