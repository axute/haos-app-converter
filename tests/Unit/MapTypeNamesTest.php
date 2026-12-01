<?php

namespace Tests\Unit;

use App\App;
use App\File\App\Config;
use App\File\App\Defaults\ConfigYaml as Defaults;
use App\File\Repository\ConverterSettingsJson;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;

/**
 * Alte (addon_config, addons, all_addon_configs) und neue Typnamen (app_config, local_apps, all_app_configs, ab
 * Supervisor 2026.07.1). Einhängepunkte laut Supervisor: addons → /addons, local_apps → /local_apps,
 * all_addon_configs → /addon_configs, all_app_configs → /app_configs, addon_config/app_config → /config.
 */
class MapTypeNamesTest extends AppTestCase
{
    private static int $counter = 0;

    protected function tearDown(): void
    {
        ConverterSettingsJson::instance()->setMapTypeNames(Defaults::MAP_TYPE_NAMES_LEGACY);
    }

    public static function conversions(): array
    {
        $legacy = Defaults::MAP_TYPE_NAMES_LEGACY;
        $app = Defaults::MAP_TYPE_NAMES_APP;
        return [
            'legacy: addons stays'                     => [$legacy, ['type' => 'addons'], ['type' => 'addons']],
            'legacy: local_apps keeps /local_apps'     => [$legacy, ['type' => 'local_apps'], ['type' => 'addons', 'path' => '/local_apps']],
            'legacy: local_apps at /addons'            => [$legacy, ['type' => 'local_apps', 'path' => '/addons'], ['type' => 'addons']],
            'legacy: app_config'                       => [$legacy, ['type' => 'app_config'], ['type' => 'addon_config']],
            'legacy: all_app_configs keeps mount'      => [$legacy, ['type' => 'all_app_configs'], ['type' => 'all_addon_configs', 'path' => '/app_configs']],
            'app: addons keeps /addons'                => [$app, ['type' => 'addons'], ['type' => 'local_apps', 'path' => '/addons']],
            'app: addon_config'                        => [$app, ['type' => 'addon_config'], ['type' => 'app_config']],
            'app: all_addon_configs keeps mount'       => [$app, ['type' => 'all_addon_configs'], ['type' => 'all_app_configs', 'path' => '/addon_configs']],
            'app: local_apps stays'                    => [$app, ['type' => 'local_apps'], ['type' => 'local_apps']],
            'app: custom path stays'                   => [$app, ['type' => 'addons', 'path' => '/custom'], ['type' => 'local_apps', 'path' => '/custom']],
            'app: other types untouched'               => [$app, ['type' => 'share'], ['type' => 'share']],
        ];
    }

    #[DataProvider('conversions')]
    public function testConvertsTypeNamesWithoutMovingMountPoint(string $typeNames, array $entry, array $expected): void
    {
        $this->assertSame($expected, Config::applyMapTypeNames($entry, $typeNames));
    }

    private static function saveViaForm(array $map): App
    {
        $app = self::createApp('type_names_' . ++self::$counter);
        $app->update(['name' => 'Type Names', 'image' => 'example/plain', 'map' => $map]);
        return $app;
    }

    public function testNewNamesAreNoLongerDroppedWithLegacySetting(): void
    {
        $app = self::saveViaForm([
            ['folder' => 'app_config', 'mode' => 'rw'],
            ['folder' => 'local_apps', 'mode' => 'ro'],
            ['folder' => 'all_app_configs', 'mode' => 'ro'],
        ]);

        $this->assertSame([
            ['type' => 'addon_config', 'read_only' => false],
            ['type' => 'addons', 'read_only' => true, 'path' => '/local_apps'],
            ['type' => 'all_addon_configs', 'read_only' => true, 'path' => '/app_configs'],
        ], $app->config->map);
    }

    public function testAppSettingWritesNewNames(): void
    {
        ConverterSettingsJson::instance()->setMapTypeNames(Defaults::MAP_TYPE_NAMES_APP);

        $app = self::saveViaForm([
            ['folder' => 'addon_config', 'mode' => 'rw'],
            ['folder' => 'addons', 'mode' => 'ro'],
            ['folder' => 'all_addon_configs', 'mode' => 'ro', 'path' => '/all'],
            ['folder' => 'share', 'mode' => 'rw'],
        ]);

        $this->assertSame([
            ['type' => 'app_config', 'read_only' => false],
            ['type' => 'local_apps', 'read_only' => true, 'path' => '/addons'],
            ['type' => 'all_app_configs', 'read_only' => true, 'path' => '/all'],
            ['type' => 'share', 'read_only' => false],
        ], $app->config->map);
    }

    public function testFormShowsStoredNewNamesUnchanged(): void
    {
        $app = self::createApp('type_names_webui', [
            'config.yaml' => "name: New Names\nmap:\n  - type: local_apps\n    read_only: true\n  - app_config:rw\n",
        ]);

        $this->assertSame([
            ['type' => 'local_apps', 'read_only' => true],
            ['type' => 'app_config', 'read_only' => false],
        ], $app->getData()['map']);
    }

    public function testAppArmorUsesMountPointsOfNewNames(): void
    {
        $app = self::createApp('type_names_apparmor', [
            'config.yaml' => "name: New Names\napparmor: profile\nmap:\n  - type: local_apps\n  - type: all_app_configs\n  - type: app_config\n",
        ]);

        $profile = (string)$app->appArmorTxt;

        $this->assertStringContainsString("  /local_apps/ r,", $profile);
        $this->assertStringContainsString("  /app_configs/ r,", $profile);
        $this->assertStringContainsString("  /config/ r,", $profile);
    }

    public function testSettingDefaultsToLegacyAndIsStoredInConverterJson(): void
    {
        $settings = ConverterSettingsJson::instance();
        $this->assertSame(Defaults::MAP_TYPE_NAMES_LEGACY, $settings->getMapTypeNames());
        $this->assertSame(['map_type_names' => 'legacy'], $settings->getForWebUi());

        $settings->setMapTypeNames(Defaults::MAP_TYPE_NAMES_APP)->saveFileContent();

        $file = App::getDataDir() . '/.converter.json';
        $this->assertSame(['map_type_names' => 'app'], json_decode(file_get_contents($file), true));
        $repositoryYaml = App::getDataDir() . '/repository.yaml';
        if (is_file($repositoryYaml)) {
            $this->assertStringNotContainsString('map_type_names', file_get_contents($repositoryYaml));
        }
        unlink($file);
    }

    public function testInvalidSettingIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ConverterSettingsJson::instance()->setMapTypeNames('modern');
    }
}
