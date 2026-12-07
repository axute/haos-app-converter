<?php

namespace Tests\Unit;

use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * Keys, die der Supervisor ignoriert und beim Laden mit einer Warnung meldet ("Deprecated keys" in
 * https://contributors.home-assistant.io/apps/reference/configuration/). Der Converter schreibt sie nicht mehr.
 */
class IgnoredKeysTest extends AppTestCase
{
    public function testAdvancedIsDroppedWhenSaving(): void
    {
        $app = self::createApp('ignored_advanced', ['config.yaml' => "name: Advanced\narch: [amd64]\nadvanced: true\nhassio_api: true\n"]);

        $app->update(['name' => 'Advanced', 'image' => 'example/webapp', 'image_tag' => '1.2.3', 'hassio_api' => true])->save();

        $config = Yaml::parseFile($app->getAppDir() . '/config.yaml');
        $this->assertArrayNotHasKey('advanced', $config);
        $this->assertArrayNotHasKey('advanced', $app->getData());
        $this->assertTrue($config['hassio_api'], 'other flags stay');
    }

    public function testAdvancedFromFormIsNotWritten(): void
    {
        $app = self::createApp('ignored_advanced_form');

        $app->update(['name' => 'Advanced', 'image' => 'example/webapp', 'image_tag' => '1.2.3', 'advanced' => true])->save();

        $this->assertArrayNotHasKey('advanced', Yaml::parseFile($app->getAppDir() . '/config.yaml'));
    }

    /**
     * Ältere Converter-Versionen schrieben das Formularfeld env_vars mit in die config.yaml (so noch in
     * haos_app_converter von axute/hassio-addons-converted). Die Werte stehen in environment und options.
     */
    public function testEnvVarsFromOlderVersionsAreDroppedWhenSaving(): void
    {
        $app = self::createApp('ignored_env_vars', ['config.yaml' => <<<YAML
            name: Env Vars
            arch: [amd64]
            env_vars:
              - key: CONVERTER_DATA_DIR
                value: /addons
                editable: false
            environment:
              CONVERTER_DATA_DIR: /addons
            YAML]);

        $app->save();

        $config = Yaml::parseFile($app->getAppDir() . '/config.yaml');
        $this->assertArrayNotHasKey('env_vars', $config);
        $this->assertSame(['CONVERTER_DATA_DIR' => '/addons'], $config['environment']);
        $this->assertSame([['key' => 'CONVERTER_DATA_DIR', 'value' => '/addons', 'editable' => false]], $app->getData()['env_vars'], 'the form still gets them');
    }
}
