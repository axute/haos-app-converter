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

    public static function shortForms(): array
    {
        return [
            'rw'                 => ['share:rw', ['type' => 'share', 'read_only' => false]],
            'ro'                 => ['share:ro', ['type' => 'share', 'read_only' => true]],
            'without mode'       => ['ssl', ['type' => 'ssl', 'read_only' => true]],
            'legacy config'      => ['config:rw', ['type' => 'homeassistant_config', 'read_only' => false, 'path' => '/config']],
            'surrounding spaces' => [' media:rw ', ['type' => 'media', 'read_only' => false]],
        ];
    }

    #[DataProvider('shortForms')]
    public function testOpeningAppWithShortFormMappingShowsEntry(string $shortForm, array $expected): void
    {
        $app = self::createApp('short_form_' . md5($shortForm), [
            'config.yaml' => "name: Short\nmap:\n  - '$shortForm'\n",
        ]);

        $this->assertSame([$expected], $app->getData()['map']);
    }

    public function testSavingShortFormPayloadStoresFullEntries(): void
    {
        $app = self::createApp('short_form_save');

        $app->update([
            'name'  => 'Short Save',
            'image' => 'example/plain',
            'map'   => ['share:rw', 'ssl'],
        ]);

        $this->assertSame([
            ['type' => 'share', 'read_only' => false],
            ['type' => 'ssl', 'read_only' => true],
        ], $app->config->map);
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
