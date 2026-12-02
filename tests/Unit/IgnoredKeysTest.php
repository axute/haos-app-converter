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
}
