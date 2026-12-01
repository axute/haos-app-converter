<?php

namespace Tests\Snapshot;

use App\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;
use Tests\SnapshotTrait;

/**
 * Hält fest, welche Dateien der Converter aus einer Formular-Eingabe erzeugt
 * (gleicher Ablauf wie POST /apps/generate: App::detectOrCreate()->update()->save()).
 */
class GenerateAppTest extends AppTestCase
{
    use SnapshotTrait;

    private const string ICON_1PX = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public static function scenarios(): array
    {
        return [
            'minimal' => [[
                'name'        => 'Minimal App',
                'description' => 'Only the required fields',
                'image'       => 'example/webapp',
                'image_tag'   => '1.2.3',
            ]],
            'ingress' => [[
                'name'           => 'Ingress App',
                'description'    => 'Shown in the side panel',
                'image'          => 'example/webapp:1.2.3',
                'url'            => 'https://example.com',
                'ingress'        => true,
                'ingress_port'   => 8080,
                'ingress_entry'  => '/ui/',
                'ingress_stream' => true,
                'panel_title'    => 'Web App',
                'panel_icon'     => 'mdi:web',
                'panel_admin'    => false,
                'backup'         => 'hot',
                'timeout'        => 30,
                'watchdog'       => 'http://[HOST]:[PORT:8080]/health',
                'map'            => [
                    ['folder' => 'share', 'mode' => 'rw'],
                    ['folder' => 'ssl', 'mode' => 'ro'],
                    ['folder' => 'homeassistant_config', 'mode' => 'ro', 'path' => '/ha'],
                    ['folder' => 'not_a_mapping', 'mode' => 'rw'],
                ],
                'icon_file'      => self::ICON_1PX,
            ]],
            'webui-and-ports' => [[
                'name'         => 'Webui App',
                'description'  => 'Opened via web UI link',
                'image'        => 'example/webapp:1.2.3',
                'webui_port'   => 8080,
                'webui_path'   => '/admin',
                'webui_scheme' => 'https',
                'ports_data'   => [
                    'ports'        => ['8080/tcp' => 18080, '5353/udp' => null],
                    'descriptions' => ['8080/tcp' => 'Web interface'],
                ],
                'tmpfs'        => true,
                'privileged'   => ['NET_ADMIN'],
                'host_network' => true,
                'usb'          => true,
                'boot'         => 'manual',
                'backup'       => 'disabled',
            ]],
            'quirks' => [[
                'name'             => 'Quirks App',
                'description'      => 'Startup script and editable env vars',
                'image'            => 'example/webapp:1.2.3',
                'startup_script'   => "#!/bin/sh\necho 'starting'",
                'allow_user_env'   => true,
                'bashio_version'   => '0.16.2',
                'env_vars'         => [
                    ['key' => 'STATIC_VAR', 'value' => 'fixed', 'editable' => false],
                    ['key' => 'EDITABLE_VAR', 'value' => 'change me', 'editable' => true],
                    ['key' => '', 'value' => 'ignored', 'editable' => false],
                ],
                'long_description' => "# Quirks App\n\nLong description.",
                'webui'            => 'http://[HOST]:[PORT:8080]/',
                'gpio'             => true,
                'map'              => [['folder' => 'media', 'mode' => 'rw']],
            ]],
            'env-without-user-env' => [[
                'name'        => 'Env App',
                'description' => 'Editable flag without allow_user_env',
                'image'       => 'example/webapp:1.2.3',
                'env_vars'    => [
                    ['key' => 'EDITABLE_VAR', 'value' => 'x', 'editable' => true],
                ],
            ]],
            'version-fixation-and-apparmor' => [[
                'name'             => 'Fixed Version',
                'description'      => 'Version follows the image tag',
                'image'            => 'fnsys/dockhand:v1.0.17',
                'version'          => '0.0.1',
                'version_fixation' => true,
                'auto_update'      => true,
                'apparmor_custom'  => true,
                'apparmor_name'    => 'my_profile',
                'audio'            => true,
                'kernel_modules'   => true,
            ]],
            'apparmor-custom-without-name' => [[
                'name'            => 'Apparmor Fallback',
                'description'     => 'Profile name falls back to the slug',
                'image'           => 'example/plain',
                'apparmor_custom' => true,
                'apparmor_name'   => '',
                'hassio_role'     => 'manager',
            ]],
        ];
    }

    #[DataProvider('scenarios')]
    public function testGeneratesApp(array $data): void
    {
        $app = App::detectOrCreate($data)->update($data)->save();

        $this->assertMatchesSnapshot('generate/' . $this->dataName() . '.files', self::dumpDirectory($app->getAppDir()));
        $this->assertMatchesSnapshot('generate/' . $this->dataName() . '.webui', self::toJson($app->getData()));
    }
}
