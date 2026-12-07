<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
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

        $app->update(['name' => 'Profile', 'image' => 'example/webapp', 'image_tag' => '1.2.3', 'apparmor_custom' => true, 'apparmor_name' => 'my_profile'])->save();

        $this->assertStringContainsString('profile my_profile ', file_get_contents($app->getAppDir() . '/apparmor.txt'));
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

    public function testCustomProfileIsKeptWhenSaving(): void
    {
        $app = self::createApp('apparmor_file_keep', [
            'config.yaml' => "name: Keep\nversion: 1.0.0\narch: [amd64]\napparmor: keep_profile\n",
            'Dockerfile'  => "FROM example/webapp:1.2.3\n",
        ]);

        $app->save();

        $this->assertStringContainsString('profile keep_profile ', file_get_contents($app->getAppDir() . '/apparmor.txt'));
    }
}
