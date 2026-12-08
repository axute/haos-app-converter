<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * apparmor.txt gibt es nur mit eigenem Profil (apparmor: <name>). Liegt sie im App-Ordner, lädt der Supervisor
 * sie als Profil der App – ohne eigenes Profil soll das Standardprofil von Home Assistant gelten.
 */
class AppArmorFileTest extends AppTestCase
{
    private static int $counter = 0;

    public static function withoutCustomProfile(): array
    {
        return [
            'switch on (default)' => [[]],
            'switch off'          => [['apparmor' => false]],
        ];
    }

    #[DataProvider('withoutCustomProfile')]
    public function testNoFileWithoutCustomProfile(array $fields): void
    {
        $app = self::createApp('apparmor_file_' . ++self::$counter);

        $app->update(['name' => 'No Profile', 'image' => 'example/webapp', 'image_tag' => '1.2.3'] + $fields)->save();

        $this->assertFileDoesNotExist($app->getAppDir() . '/apparmor.txt');
    }

    public function testCustomProfileWritesTheFile(): void
    {
        $app = self::createApp('apparmor_file_custom');

        $app->update(['name' => 'Profile', 'image' => 'example/webapp', 'image_tag' => '1.2.3', 'apparmor_custom' => true])->save();

        // Den Namen ersetzt der Supervisor ohnehin durch den Slug der App
        $this->assertStringContainsString('profile apparmor_file_custom ', file_get_contents($app->getAppDir() . '/apparmor.txt'));
        $this->assertArrayNotHasKey('apparmor', Yaml::parseFile($app->getAppDir() . '/config.yaml'));
        $this->assertTrue(json_decode(file_get_contents($app->getAppDir() . '/metadata.json'), true)['apparmor_profile']);
    }

    /**
     * Converter-Versionen bis 2.1.1 schrieben die Datei bei jedem Speichern – auch ohne eigenes Profil.
     */
    public function testLeftoverFileIsRemovedWhenSaving(): void
    {
        $app = self::createApp('apparmor_file_leftover', [
            'config.yaml'  => "name: Leftover\nversion: 1.0.0\narch: [amd64]\n",
            'Dockerfile'   => "FROM example/webapp:1.2.3\n",
            'apparmor.txt' => "profile apparmor_file_leftover flags=(attach_disconnected) {\n}\n",
        ]);

        $app->save();

        $this->assertFileDoesNotExist($app->getAppDir() . '/apparmor.txt');
    }

    /**
     * Frühere Versionen schrieben "apparmor: <name>" – der Supervisor verwirft die App dann. Einmal speichern repariert
     * sie: eigenes Profil bleibt, "apparmor" fällt weg.
     */
    public function testProfileNameFromOlderVersionsIsRepairedWhenSaving(): void
    {
        $app = self::createApp('apparmor_file_keep', [
            'config.yaml' => "name: Keep\nversion: 1.0.0\narch: [amd64]\napparmor: keep_profile\n",
            'Dockerfile'  => "FROM example/webapp:1.2.3\n",
        ]);

        $app->save();

        $this->assertStringContainsString('profile apparmor_file_keep ', file_get_contents($app->getAppDir() . '/apparmor.txt'));
        $this->assertArrayNotHasKey('apparmor', Yaml::parseFile($app->getAppDir() . '/config.yaml'));
        $this->assertTrue(json_decode(file_get_contents($app->getAppDir() . '/metadata.json'), true)['apparmor_profile']);
    }

    public function testSwitchingTheProfileOffRemovesFileAndFlag(): void
    {
        $app = self::createApp('apparmor_file_off');
        $base = ['name' => 'Off', 'image' => 'example/webapp', 'image_tag' => '1.2.3'];
        $app->update($base + ['apparmor_custom' => true])->save();

        $app->update($base + ['apparmor_custom' => false])->save();

        $this->assertFileDoesNotExist($app->getAppDir() . '/apparmor.txt');
        $this->assertArrayNotHasKey('apparmor_profile', json_decode(file_get_contents($app->getAppDir() . '/metadata.json'), true));
    }

    /**
     * Grundprofil wie Dockers Standardprofil: Der Converter kennt die Pfade eines fremden Images nicht. Eine
     * Positivliste ließ schon den Start scheitern (auf HAOS: tini "exec /docker-entrypoint.sh failed: Permission denied").
     */
    public function testProfileAllowsTheImageAndDeniesSystemAccess(): void
    {
        $app = self::createApp('apparmor_file_rules');
        $app->update(['name' => 'Rules', 'image' => 'example/webapp', 'image_tag' => '1.2.3', 'apparmor_custom' => true])->save();
        $profile = file_get_contents($app->getAppDir() . '/apparmor.txt');

        foreach (['  file,', '  network,', '  signal,', '  deny mount,', '  deny @{PROC}/sysrq-trigger rwklx,', '  deny /sys/[^f]*/** wklx,'] as $rule) {
            $this->assertStringContainsString($rule . "\n", $profile);
        }
        $this->assertSame(1, preg_match_all('/^profile /m', $profile), 'exactly one top-level profile');
        $this->assertStringNotContainsString('peer=', $profile, 'the Supervisor renames only the profile line');
    }

    public function testGpioKeepsWriteAccessToSys(): void
    {
        $app = self::createApp('apparmor_file_gpio');
        $app->update(['name' => 'GPIO', 'image' => 'example/webapp', 'image_tag' => '1.2.3', 'apparmor_custom' => true, 'gpio' => true])->save();

        $this->assertStringNotContainsString('deny /sys/[^f]*/** wklx,', file_get_contents($app->getAppDir() . '/apparmor.txt'));
    }
}
