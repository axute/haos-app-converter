<?php

namespace Tests\Unit;

use App\App;
use Tests\AppTestCase;

/**
 * Leere Formularfelder ('' bzw. []) wie sie das Formular schickt: kein Icon gewählt, Paketmanager nicht erkannt,
 * bashio-Versionen nicht geladen. Sie müssen auf den Standard zurückfallen statt als Wert übernommen zu werden.
 */
class EmptyFormFieldsTest extends AppTestCase
{
    private const string ICON = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private static int $counter = 0;

    private static function save(array $fields, ?App $app = null): App
    {
        $app ??= self::createApp('empty_fields_' . ++self::$counter);
        return $app->update(['name' => 'Empty Fields', 'image' => 'example/webapp', 'image_tag' => '1.2.3'] + $fields)->save();
    }

    public function testAppWithoutIconGetsNoEmptyIconFiles(): void
    {
        $app = self::save(['icon_file' => '']);

        $this->assertFileDoesNotExist($app->getAppDir() . '/icon.png');
        $this->assertFileDoesNotExist($app->getAppDir() . '/logo.png');
        $this->assertNull($app->getData()['icon_file']);
    }

    public function testIconIsWrittenAndKept(): void
    {
        $app = self::save(['icon_file' => self::ICON]);
        $png = base64_decode(substr(self::ICON, strpos(self::ICON, ',') + 1));
        $this->assertSame($png, file_get_contents($app->getAppDir() . '/icon.png'));

        // Bearbeiten ohne Änderung schickt das Icon wieder mit
        self::save(['icon_file' => $app->getData()['icon_file']], $app);
        $this->assertSame($png, file_get_contents($app->getAppDir() . '/icon.png'));
        $this->assertSame($png, file_get_contents($app->getAppDir() . '/logo.png'));
    }

    public function testRemovedIconDeletesFilesInsteadOfEmptyingThem(): void
    {
        $app = self::createApp('empty_fields_remove_icon', ['icon.png' => 'old', 'logo.png' => 'old']);

        self::save(['icon_file' => ''], $app);

        $this->assertFileDoesNotExist($app->getAppDir() . '/icon.png');
        $this->assertFileDoesNotExist($app->getAppDir() . '/logo.png');
    }

    public function testEmptyBashioVersionFallsBackToDefault(): void
    {
        $app = self::save(['bashio_version' => '']);

        $this->assertSame('0.17.5', $app->config->environment['HAOS_CONVERTER_BASHIO_VERSION']);
    }

    public function testEmptyPackageManagerAddsNoVariable(): void
    {
        $app = self::save(['detected_pm' => '']);

        $this->assertArrayNotHasKey('HAOS_CONVERTER_PM', $app->config->environment);
        $this->assertSame('apk', self::save(['detected_pm' => 'apk'])->config->environment['HAOS_CONVERTER_PM']);
    }

    public function testEmptyBootAndBackupFallBackToDefaults(): void
    {
        $app = self::save(['boot' => '', 'backup' => '']);

        $this->assertSame('auto', $app->config->boot);
        $this->assertNull($app->config->backup);
    }

    public function testEmptyStartupScriptWritesNoStartSh(): void
    {
        $app = self::save(['startup_script' => '']);

        $this->assertFileDoesNotExist($app->getAppDir() . '/start.sh');
        $this->assertSame('', $app->getData()['startup_script']);
    }

    public function testEmptyListsStillClearMappingsAndPorts(): void
    {
        $app = self::createApp('empty_fields_lists', [
            'config.yaml' => "name: Lists\nmap:\n  - type: share\n    read_only: true\nports:\n  80/tcp: 8080\n",
        ]);

        self::save(['map' => [], 'ports_data' => ['ports' => []]], $app);

        $this->assertNull($app->config->map);
        $this->assertNull($app->config->ports);
    }
}
