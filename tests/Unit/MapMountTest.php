<?php

namespace Tests\Unit;

use App\File\App\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;

/**
 * Ordner-Mappings (map) laut https://contributors.home-assistant.io/apps/reference/configuration/ (Abschnitt "Folders").
 */
class MapMountTest extends AppTestCase
{
    public static function mountPoints(): array
    {
        return [
            'homeassistant_config' => ['homeassistant_config', '/homeassistant'],
            'addon_config'         => ['addon_config', '/config'],
            'all_addon_configs'    => ['all_addon_configs', '/addon_configs'],
            'addons'               => ['addons', '/addons'],
            'legacy config'        => ['config', '/config'],
            'ssl'                  => ['ssl', '/ssl'],
            'share'                => ['share', '/share'],
            'media'                => ['media', '/media'],
            'backup'               => ['backup', '/backup'],
        ];
    }

    #[DataProvider('mountPoints')]
    public function testAppArmorAllowsDocumentedMountPoint(string $type, string $mountPoint): void
    {
        $app = self::createApp('apparmor_' . $type, [
            'config.yaml' => "name: AppArmor\nmap:\n  - type: $type\n    read_only: true\n",
        ]);

        $profile = (string)$app->appArmorTxt;

        $this->assertStringContainsString("  $mountPoint/ r,\n  $mountPoint/** r,", $profile);
    }

    public function testAppArmorUsesCustomPathAndWritePermission(): void
    {
        $app = self::createApp('apparmor_custom_path', [
            'config.yaml' => "name: AppArmor\nmap:\n  - type: homeassistant_config\n    read_only: false\n    path: /ha\n",
        ]);

        $profile = (string)$app->appArmorTxt;

        $this->assertStringContainsString("  /ha/ rwk,\n  /ha/** rwk,", $profile);
        $this->assertStringNotContainsString('/homeassistant', $profile);
    }

    public static function legacyEntries(): array
    {
        return [
            'without path' => [
                ['type' => 'config', 'read_only' => false],
                ['type' => 'homeassistant_config', 'read_only' => false, 'path' => '/config'],
            ],
            'keeps own path' => [
                ['type' => 'config', 'read_only' => true, 'path' => '/ha'],
                ['type' => 'homeassistant_config', 'read_only' => true, 'path' => '/ha'],
            ],
            'other types untouched' => [
                ['type' => 'share', 'read_only' => true],
                ['type' => 'share', 'read_only' => true],
            ],
        ];
    }

    #[DataProvider('legacyEntries')]
    public function testMigratesLegacyConfigEntry(array $entry, array $expected): void
    {
        $this->assertSame($expected, Config::migrateMapEntry($entry));
    }

    public function testWebUiShowsLegacyConfigAsHomeassistantConfigAtConfig(): void
    {
        $app = self::createApp('legacy_config_webui', [
            'config.yaml' => "name: Legacy\nmap:\n  - type: config\n    read_only: false\n",
        ]);

        $this->assertSame(
            [['type' => 'homeassistant_config', 'read_only' => false, 'path' => '/config']],
            $app->config->getForWebUi()['map']
        );
        // config.yaml bleibt bis zum nächsten Speichern über das Formular unverändert
        $this->assertSame([['type' => 'config', 'read_only' => false]], $app->config->map);
    }

    public function testFormPayloadWithLegacyConfigIsStoredAsHomeassistantConfig(): void
    {
        $app = self::createApp('legacy_config_form');

        $app->update([
            'name'  => 'Legacy Form',
            'image' => 'example/plain',
            'map'   => [
                ['folder' => 'config', 'mode' => 'rw', 'path' => null],
                ['folder' => 'ssl', 'mode' => 'ro', 'path' => null],
                ['folder' => 'share'],
            ],
        ]);

        $this->assertSame([
            ['type' => 'homeassistant_config', 'read_only' => false, 'path' => '/config'],
            ['type' => 'ssl', 'read_only' => true],
            // ohne mode/read_only: HA-Standard schreibgeschützt
            ['type' => 'share', 'read_only' => true],
        ], $app->config->map);
    }
}
