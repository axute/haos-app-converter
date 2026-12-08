<?php

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;

class ConfigTest extends AppTestCase
{
    private static int $counter = 0;

    private static function newConfig()
    {
        return self::createApp('config_' . ++self::$counter)->config;
    }

    /**
     * Regeln aus https://contributors.home-assistant.io/apps/reference/security-rating/ – Skala 1 bis 8, Start bei 5.
     * Ohne Ingress, Host-Netzwerk und gemappten Port gibt es +2 ("no exposure").
     */
    public static function securityRatings(): array
    {
        $mappedPort = ['ports' => ['80/tcp' => 8080]];
        return [
            'no exposure'                      => [[], 7],
            'port off by default (null)'       => [['ports' => ['80/tcp' => null]], 7],
            'mapped port'                      => [$mappedPort, 5],
            'ingress'                          => [['ingress' => true], 7],
            'ingress with mapped port'         => [['ingress' => true] + $mappedPort, 7],
            'auth_api with mapped port'        => [['auth_api' => true] + $mappedPort, 6],
            'auth_api without exposure'        => [['auth_api' => true], 7],
            'ingress beats auth_api'           => [['ingress' => true, 'auth_api' => true] + $mappedPort, 7],
            'host_network: no bonus and -1'    => [['host_network' => true], 4],
            'custom apparmor profile'          => [['apparmor' => 'my_profile'] + $mappedPort, 6],
            'apparmor disabled'                => [['apparmor' => false] + $mappedPort, 4],
            'apparmor enabled'                 => [['apparmor' => true] + $mappedPort, 5],
            'privileged SYS_ADMIN'             => [['privileged' => ['SYS_ADMIN']] + $mappedPort, 4],
            'privileged NET_RAW'               => [['privileged' => ['NET_RAW']] + $mappedPort, 4],
            'privileged counted once'          => [['privileged' => ['SYS_ADMIN', 'NET_ADMIN', 'BPF']] + $mappedPort, 4],
            'harmless privileges'              => [['privileged' => ['SYS_TIME', 'MKNOD', 'IPC_LOCK']] + $mappedPort, 5],
            'kernel_modules'                   => [['kernel_modules' => true] + $mappedPort, 4],
            'privileged and kernel_modules'    => [['privileged' => ['SYS_ADMIN'], 'kernel_modules' => true] + $mappedPort, 4],
            'hassio_role manager'              => [['hassio_role' => 'manager'] + $mappedPort, 4],
            'hassio_role admin'                => [['hassio_role' => 'admin'] + $mappedPort, 3],
            'host_pid'                         => [['host_pid' => true] + $mappedPort, 3],
            'host_uts with SYS_ADMIN'          => [['host_uts' => true, 'privileged' => ['SYS_ADMIN']] + $mappedPort, 3],
            'host_uts alone'                   => [['host_uts' => true] + $mappedPort, 5],
            'full_access'                      => [['ingress' => true, 'apparmor' => 'p', 'full_access' => true], 1],
            'docker_api'                       => [['ingress' => true, 'apparmor' => 'p', 'docker_api' => true], 1],
            // Beispiele aus der Doku: "5 + 2 + 1 = 8" und "5 + 2 + 1 - 1 - 1 = 6"
            'doc: ingress and apparmor'        => [['ingress' => true, 'apparmor' => 'p'], 8],
            'doc: plus host_network NET_ADMIN' => [['ingress' => true, 'apparmor' => 'p', 'host_network' => true, 'privileged' => ['NET_ADMIN']], 6],
            // "The result is kept between 1 and 8."
            'clamped at 1'                     => [['apparmor' => false, 'privileged' => ['SYS_ADMIN'], 'hassio_role' => 'admin', 'host_network' => true, 'host_pid' => true, 'host_uts' => true], 1],
        ];
    }

    #[DataProvider('securityRatings')]
    public function testSecurityRating(array $settings, int $expected): void
    {
        $config = self::newConfig();
        foreach ($settings as $key => $value) {
            $config->{$key} = $value;
        }

        $this->assertSame($expected, $config->getSecurityRating());
    }

    public function testGenerateWebui(): void
    {
        $config = self::newConfig();

        $config->generateWebui(3000);
        $this->assertSame('http://[HOST]:[PORT:3000]/', $config->webui);

        $config->generateWebui(8443, '/admin', 'https');
        $this->assertSame('https://[HOST]:[PORT:8443]/admin', $config->webui);

        $config->generateWebui(null);
        $this->assertNull($config->webui);
    }

    public function testGenerateWebuiRejectsUnknownProtocol(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::newConfig()->generateWebui(80, '/', 'ftp');
    }

    public function testBootAndBackupValidation(): void
    {
        $config = self::newConfig();

        $config->setBoot('manual');
        $this->assertSame('manual', $config->boot);

        $config->setBackup('cold');
        $this->assertSame('cold', $config->backup);
        $config->setBackup('disabled');
        $this->assertNull($config->backup);

        $this->expectException(InvalidArgumentException::class);
        $config->setBoot('sometimes');
    }

    public function testInvalidBackupThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::newConfig()->setBackup('warm');
    }

    public function testSetupAndRemoveIngress(): void
    {
        $config = self::newConfig();
        $config->name = 'My App';

        $config->setupIngress();
        $this->assertTrue($config->ingress);
        $this->assertSame(80, $config->ingress_port);
        $this->assertFalse($config->ingress_stream);
        $this->assertSame('/', $config->ingress_entry);
        $this->assertSame('My App', $config->panel_title);
        $this->assertSame('mdi:link-variant', $config->panel_icon);
        $this->assertTrue($config->panel_admin);

        $config->removeIngress();
        foreach (['ingress', 'ingress_port', 'ingress_stream', 'ingress_entry', 'panel_title', 'panel_icon', 'panel_admin'] as $key) {
            $this->assertFalse(isset($config->{$key}), "$key should be removed");
        }
    }

    public function testPortsOptionsAndEnvironment(): void
    {
        $config = self::newConfig();

        $config->addPort(8080, 80, description: 'Web');
        $config->addPort(5353, null, 'udp');
        $config->addOption('LEVEL', 'info', 'str?');
        $config->addEnvironment('TZ', 'UTC');

        $this->assertSame(['8080/tcp' => 80, '5353/udp' => null], $config->ports);
        $this->assertSame(['8080/tcp' => 'Web'], $config->ports_description);
        $this->assertSame(['LEVEL' => 'info'], $config->options);
        $this->assertSame(['LEVEL' => 'str?'], $config->schema);
        $this->assertSame(['TZ' => 'UTC'], $config->environment);
    }

    public function testJsonSerializeDropsEmptyAndFalseValues(): void
    {
        $config = self::newConfig();
        $config->setData([
            'name'        => 'App',
            'url'         => '',
            'timeout'     => 0,
            'environment' => [],
            'ingress'     => false,
            'ingress_port' => 80,
            'tmpfs'       => false,
            'usb'         => false,
            'gpio'        => true,
            'apparmor'    => false,
            'ports'       => [],
            'ports_description' => ['80/tcp' => 'x'],
        ]);

        // apparmor: false schaltet AppArmor ab und muss deshalb stehen bleiben (ohne Angabe ist es in HA an)
        $this->assertSame(['apparmor' => false, 'gpio' => true, 'name' => 'App'], $config->jsonSerialize());
    }

    public function testOnlyApparmorFalseIsWritten(): void
    {
        $config = self::newConfig();
        $config->setData(['name' => 'App', 'apparmor' => true]);
        $this->assertArrayNotHasKey('apparmor', $config->jsonSerialize());

        // Ein Profilname (frühere Converter-Versionen) ist für den Supervisor ungültig
        $config = self::newConfig();
        $config->setData(['name' => 'App', 'apparmor' => 'my_profile']);
        $this->assertArrayNotHasKey('apparmor', $config->jsonSerialize());
    }

    public function testSetVersionFromTag(): void
    {
        $config = self::newConfig();
        $config->version = '1.0.0';

        $config->setVersionFromTag('latest');
        $this->assertSame('1.0.0', $config->version);

        $config->setVersionFromTag('v2.3.4');
        $this->assertSame('2.3.4', $config->version);
    }

    /**
     * Ingress-Schalter im Formular aus, ohne Web-UI: Ingress muss aus der config.yaml verschwinden
     */
    public function testIngressSwitchedOffWithoutWebui(): void
    {
        $app = self::createApp('config_ingress_off');
        $base = ['name' => 'Ingress', 'image' => 'example/webapp', 'image_tag' => '1.2.3'];
        $app->update($base + ['ingress' => true, 'ingress_port' => 8080])->save();
        $this->assertTrue($app->config->ingress);

        $app->update($base + ['ingress' => false])->save();

        $config = \Symfony\Component\Yaml\Yaml::parseFile($app->getAppDir() . '/config.yaml');
        foreach (['ingress', 'ingress_port', 'ingress_entry', 'panel_title', 'panel_icon'] as $key) {
            $this->assertArrayNotHasKey($key, $config);
        }
    }
}
