<?php

namespace Tests\Unit;

use App\App;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;

/**
 * hassio_role: Rolle im Supervisor-API (default, homeassistant, backup, manager, admin).
 * Wirkt in Home Assistant nur mit hassio_api: true, manager/admin senken das Rating aber auch ohne.
 * Siehe https://contributors.home-assistant.io/apps/guides/security/ (Abschnitt "API roles").
 */
class HassioRoleTest extends AppTestCase
{
    private static int $counter = 0;

    private static function save(array $fields, ?App $app = null): App
    {
        $app ??= self::createApp('hassio_role_' . ++self::$counter);
        return $app->update(['name' => 'Hassio Role', 'image' => 'example/webapp', 'image_tag' => '1.2.3'] + $fields)->save();
    }

    private static function configYaml(App $app): array
    {
        return Yaml::parseFile($app->getAppDir() . '/config.yaml');
    }

    public static function roles(): array
    {
        return [
            'homeassistant' => ['homeassistant', 7],
            'backup'        => ['backup', 7],
            'manager'       => ['manager', 6],
            'admin'         => ['admin', 5],
        ];
    }

    #[DataProvider('roles')]
    public function testRoleIsWrittenWithHassioApi(string $role, int $rating): void
    {
        $app = self::save(['hassio_api' => true, 'hassio_role' => $role]);

        $config = self::configYaml($app);
        $this->assertTrue($config['hassio_api']);
        $this->assertSame($role, $config['hassio_role']);
        $this->assertSame($role, $app->getData()['hassio_role']);
        $this->assertSame($rating, $app->getData()['security_rating']);
    }

    public function testDefaultRoleIsNotWritten(): void
    {
        $app = self::save(['hassio_api' => true, 'hassio_role' => 'default']);

        $this->assertArrayNotHasKey('hassio_role', self::configYaml($app));
        $this->assertTrue(self::configYaml($app)['hassio_api']);
    }

    public function testEmptyRoleRemovesStoredRole(): void
    {
        $app = self::save(['hassio_api' => true, 'hassio_role' => 'admin']);
        self::save(['hassio_api' => true, 'hassio_role' => ''], $app);

        $this->assertArrayNotHasKey('hassio_role', self::configYaml($app));
    }

    public function testRoleWithoutHassioApiIsNotWrittenAndDoesNotLowerRating(): void
    {
        $app = self::save(['hassio_api' => false, 'hassio_role' => 'admin']);

        $this->assertArrayNotHasKey('hassio_role', self::configYaml($app));
        $this->assertArrayNotHasKey('hassio_role', $app->getData());
        $this->assertSame(7, $app->getData()['security_rating']);
    }

    public function testDisablingHassioApiDropsStoredRole(): void
    {
        $app = self::save(['hassio_api' => true, 'hassio_role' => 'manager']);
        self::save(['hassio_api' => false, 'hassio_role' => 'manager'], $app);

        $this->assertArrayNotHasKey('hassio_role', self::configYaml($app));
    }

    public function testStoredRoleIsKeptWhenFieldIsNotSent(): void
    {
        $app = self::createApp('hassio_role_existing', ['config.yaml' => "name: Existing\narch: [amd64]\nhassio_api: true\nhassio_role: backup\n"]);

        self::save(['hassio_api' => true], $app);

        $this->assertSame('backup', self::configYaml($app)['hassio_role']);
    }

    public function testUnknownRoleIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid hassio_role: 'root'");

        self::save(['hassio_api' => true, 'hassio_role' => 'root']);
    }
}
