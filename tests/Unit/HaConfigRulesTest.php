<?php

namespace Tests\Unit;

use App\App;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;

/**
 * Regeln aus https://contributors.home-assistant.io/apps/reference/configuration/ – eine App mit ungültiger
 * Konfiguration überspringt der Supervisor ("skipped, with a warning in the Supervisor logs").
 */
class HaConfigRulesTest extends AppTestCase
{
    private static int $counter = 0;

    private static function save(array $fields, ?App $app = null): App
    {
        $app ??= self::createApp('ha_rules_' . ++self::$counter);
        return $app->update(['name' => 'Rules', 'image' => 'example/plain'] + $fields)->save();
    }

    private static function configYaml(App $app): string
    {
        return file_get_contents($app->getAppDir() . '/config.yaml');
    }

    // boot: auto (Standard), manual, manual_only

    public static function bootValues(): array
    {
        return [
            'auto'                   => ['auto', 'auto'],
            'manual'                 => ['manual', 'manual'],
            'manual_only'            => ['manual_only', 'manual_only'],
            'legacy disabled'        => ['disabled', 'manual_only'],
        ];
    }

    #[DataProvider('bootValues')]
    public function testBootValues(string $boot, string $expected): void
    {
        $this->assertStringContainsString("boot: $expected\n", self::configYaml(self::save(['boot' => $boot])));
    }

    public function testExistingInvalidBootIsFixedOnFormSave(): void
    {
        // Das Formular schickt boot nicht mit – der vorhandene Wert wird übernommen
        $app = self::createApp('ha_rules_boot_form', ['config.yaml' => "name: Boot\nboot: disabled\narch: [amd64]\n"]);

        self::save([], $app);

        $this->assertSame('manual_only', $app->config->boot);
    }

    public function testExistingInvalidBootIsFixedOnSaveWithoutForm(): void
    {
        // z.B. Tag-Update über /apps/{slug}/convert/{tag}
        $app = self::createApp('ha_rules_boot_resave', ['config.yaml' => "name: Boot\nboot: disabled\narch: [amd64]\n"]);

        $app->save();

        $this->assertStringContainsString("boot: manual_only\n", self::configYaml($app));
    }

    public function testUnknownBootIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::save(['boot' => 'sometimes']);
    }

    // backup: hot (Standard ohne Angabe) oder cold – abschalten lässt es sich nicht

    public static function backupValues(): array
    {
        return [
            'hot'             => ['hot', "backup: hot\n"],
            'cold'            => ['cold', "backup: cold\n"],
            'legacy disabled' => ['disabled', null],
        ];
    }

    #[DataProvider('backupValues')]
    public function testBackupValues(string $backup, ?string $expectedLine): void
    {
        $yaml = self::configYaml(self::save(['backup' => $backup]));

        if ($expectedLine === null) {
            $this->assertStringNotContainsString('backup:', $yaml, 'without backup key Home Assistant uses hot');
        } else {
            $this->assertStringContainsString($expectedLine, $yaml);
        }
    }

    public function testExistingDisabledBackupIsRemovedOnSave(): void
    {
        $app = self::createApp('ha_rules_backup_resave', ['config.yaml' => "name: Backup\nbackup: disabled\narch: [amd64]\n"]);

        $app->save();

        $this->assertStringNotContainsString('backup:', self::configYaml($app));
    }

    public function testUnknownBackupIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::save(['backup' => 'warm']);
    }

    // map[].path: nicht leer, nicht "/", nicht doppelt

    public static function invalidPaths(): array
    {
        return [
            'root'                   => [[['folder' => 'share', 'path' => '/']], "path '/' is not allowed"],
            'duplicate'              => [[['folder' => 'share', 'path' => '/data2'], ['folder' => 'media', 'path' => '/data2']], "'share' and 'media' use the same path '/data2'"],
            'duplicate with slash'   => [[['folder' => 'share', 'path' => '/x/'], ['folder' => 'media', 'path' => '/x']], "use the same path '/x'"],
            'legacy config at /config twice' => [[['folder' => 'config'], ['folder' => 'ssl', 'path' => '/config']], "'homeassistant_config' and 'ssl' use the same path '/config'"],
        ];
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidMapPathsAreRejected(array $map, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        self::save(['map' => $map]);
    }

    public function testRejectedPathsLeaveTheAppUnchanged(): void
    {
        $app = self::createApp('ha_rules_unchanged', ['config.yaml' => "name: Unchanged\narch: [amd64]\nmap:\n  - type: share\n    read_only: true\n"]);
        $before = self::configYaml($app);

        try {
            self::save(['map' => [['folder' => 'share', 'path' => '/']]], $app);
        } catch (InvalidArgumentException) {
        }

        $this->assertSame($before, self::configYaml($app));
    }

    public function testValidPathsAreKept(): void
    {
        $app = self::save(['map' => [
            ['folder' => 'share', 'path' => ' /shared '],
            ['folder' => 'media', 'path' => ''],
            ['folder' => 'ssl', 'path' => '/certs'],
        ]]);

        $this->assertSame([
            ['type' => 'share', 'read_only' => true, 'path' => '/shared'],
            ['type' => 'media', 'read_only' => true],
            ['type' => 'ssl', 'read_only' => true, 'path' => '/certs'],
        ], $app->config->map);
    }
}
