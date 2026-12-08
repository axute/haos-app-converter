<?php

namespace Tests\Unit;

use App\Service\AppForm;
use App\Service\AppService;
use Tests\AppTestCase;
use Tests\RestoresRepositoryYaml;
use Tests\SnapshotTrait;

/**
 * AppForm::fromApp() muss genau das liefern, was das echte Formular nach "Bearbeiten" ohne Änderung schickt.
 * Eingabe und Erwartung stammen aus den Snapshots, die jsdom-Test und PHP-Tests gemeinsam benutzen:
 * existing/dockhand.webui.txt (GET /apps/{slug}) → form/dockhand-edit.payload.json (Payload des Formulars).
 */
class AppFormTest extends AppTestCase
{
    use RestoresRepositoryYaml;
    use SnapshotTrait;

    public function testMatchesThePayloadOfTheRealForm(): void
    {
        $app = json_decode(file_get_contents(TEST_SNAPSHOTS_DIR . '/existing/dockhand.webui.txt'), true);
        $payload = json_decode(file_get_contents(TEST_SNAPSHOTS_DIR . '/form/dockhand-edit.payload.json'), true);

        $this->assertSame($payload, AppForm::fromApp('dockhand', $app, '0.17.5'));
    }

    public function testFieldsTheDockhandFixtureDoesNotHave(): void
    {
        $form = AppForm::fromApp('other', [
            'webui'             => 'https://[HOST]:[PORT:8443]/admin',
            'watchdog'          => 'tcp://[HOST]:[PORT:8080]',
            'ports'             => ['8080/tcp' => 18080, '53' => null],
            'ports_description' => ['8080/tcp' => ' Web '],
            'map'               => [['type' => 'share', 'read_only' => true], ['type' => 'unknown_type', 'read_only' => false, 'path' => '/x']],
            'privileged'        => ['NET_ADMIN', 'SYS_BOOT'],
            'apparmor'          => 'my_profile',
            'backup'            => 'cold',
            'ingress'           => true,
            'ingress_port'      => 8099,
            'mcp'               => ['enabled' => true, 'port' => 5678, 'path' => '/mcp', 'token_var' => 'TOKEN'],
        ]);

        $this->assertSame([8443, 'https', '/admin'], [$form['webui_port'], $form['webui_protocol'], $form['webui_path']]);
        $this->assertSame('tcp://[HOST]:[PORT:8080]', $form['watchdog']);
        $this->assertSame(['ports' => ['8080/tcp' => 18080, '53/tcp' => null], 'descriptions' => ['8080/tcp' => 'Web']], $form['ports_data']);
        $this->assertSame([
            ['folder' => 'share', 'mode' => 'ro', 'path' => null],
            // Einen unbekannten Typ zeigt die Auswahl als ersten Eintrag
            ['folder' => 'addon_config', 'mode' => 'rw', 'path' => '/x'],
        ], $form['map']);
        $this->assertSame(['NET_ADMIN'], $form['privileged'], 'only privileges the form offers');
        $this->assertSame([true, true], [$form['apparmor'], $form['apparmor_custom']], 'a profile name of older versions counts as own profile');
        $this->assertTrue(AppForm::fromApp('flag', ['apparmor_profile' => true])['apparmor_custom']);
        $this->assertFalse(AppForm::fromApp('off', ['apparmor_profile' => true, 'apparmor' => false])['apparmor_custom'], 'AppArmor off wins');
        $this->assertSame('cold', $form['backup']);
        $this->assertSame([true, 8099], [$form['ingress'], $form['ingress_port']]);
        $this->assertSame([true, 5678, '/mcp', 'TOKEN'], [$form['mcp_enabled'], $form['mcp_port'], $form['mcp_path'], $form['mcp_token_var']]);
    }

    public function testUnknownWatchdogAndMissingValues(): void
    {
        $form = AppForm::fromApp('empty', ['watchdog' => 'something else', 'apparmor' => false]);

        $this->assertNull($form['watchdog'], 'the form drops a watchdog it cannot parse');
        $this->assertSame(['latest', '/', 'hot', 'unknown', 'default'], [$form['image_tag'], $form['ingress_entry'], $form['backup'], $form['detected_pm'], $form['hassio_role']]);
        $this->assertFalse($form['apparmor']);
    }

    /**
     * Unverändert speichern ändert keine Datei. Beim ersten Mal ergänzt das Formular – wie in der Oberfläche –
     * Standardwerte, die beim Anlegen fehlten (backup, bashio_version); danach bleibt alles gleich.
     */
    public function testSavingTheFormDataKeepsTheApp(): void
    {
        $app = AppService::save([
            'name'        => 'Form Roundtrip',
            'image'       => 'example/webapp',
            'image_tag'   => '1.2.3',
            'version'     => '1.0.0',
            'ingress'     => true,
            'ingress_port' => 8080,
            'ports_data'  => ['ports' => ['8080/tcp' => 8080], 'descriptions' => ['8080/tcp' => 'Web']],
            'env_vars'    => [['key' => 'TZ', 'value' => 'UTC', 'editable' => false]],
            'map'         => [['folder' => 'share', 'mode' => 'rw', 'path' => null]],
            'watchdog'    => 'http://[HOST]:[PORT:8080]/health',
            'privileged'  => ['NET_ADMIN'],
        ]);
        AppService::save(AppForm::fromApp($app->slug, AppService::get($app->slug)));
        $before = self::dumpDirectory($app->getAppDir());

        AppService::save(AppForm::fromApp($app->slug, AppService::get($app->slug)));

        $this->assertSame($before, self::dumpDirectory($app->getAppDir()));
    }
}
