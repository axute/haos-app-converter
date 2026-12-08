<?php

namespace Tests\Unit;

use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * Der AppArmor-Schalter im Formular: aus schreibt apparmor: false (Rating −1), an lässt den Key weg
 * (Standard von Home Assistant), ein eigenes Profil schreibt seinen Namen.
 */
class ApparmorSwitchTest extends AppTestCase
{
    private static int $counter = 0;

    private static function save(array $fields): array
    {
        $app = self::createApp('apparmor_switch_' . ++self::$counter);
        $app->update(['name' => 'AppArmor', 'image' => 'example/webapp', 'image_tag' => '1.2.3'] + $fields)->save();
        return [Yaml::parseFile($app->getAppDir() . '/config.yaml'), $app->getData()['security_rating']];
    }

    public function testSwitchedOffWritesFalseAndLowersTheRating(): void
    {
        [$config, $rating] = self::save(['apparmor' => false]);

        $this->assertFalse($config['apparmor']);
        $this->assertSame(6, $rating);
    }

    public function testSwitchedOnLeavesTheDefault(): void
    {
        [$config, $rating] = self::save(['apparmor' => true]);

        $this->assertArrayNotHasKey('apparmor', $config);
        $this->assertSame(7, $rating);
    }

    public function testWithoutTheFieldAppArmorStaysOn(): void
    {
        [$config] = self::save([]);

        $this->assertArrayNotHasKey('apparmor', $config);
    }

    /**
     * Der Supervisor kennt apparmor nur als true/false (vol.Boolean) – ein Profilname machte die App ungültig.
     * Das eigene Profil ist die apparmor.txt, gemerkt als apparmor_profile in metadata.json.
     */
    public function testCustomProfileKeepsApparmorBoolean(): void
    {
        [$config, $rating] = self::save(['apparmor' => true, 'apparmor_custom' => true]);

        $this->assertArrayNotHasKey('apparmor', $config);
        $this->assertSame(8, $rating);
    }

    public function testExistingSwitchedOffAppStaysOffWhenResaved(): void
    {
        $app = self::createApp('apparmor_switch_existing', ['config.yaml' => "name: Off\narch: [amd64]\napparmor: false\n"]);

        $app->save();

        $this->assertFalse(Yaml::parseFile($app->getAppDir() . '/config.yaml')['apparmor']);
    }
}
