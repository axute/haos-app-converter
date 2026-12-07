<?php

namespace App\Tools;

use Symfony\Component\Yaml\Yaml;

class Converter
{
    public const string NAME = 'HAOS App Converter';
    public const string DEFAULT_REPOSITORY_NAME = 'My HAOS App Repository';
    public const string PUBLIC_IMAGE_NAME = 'ghcr.io/axute/haos-app-converter';
    public const string SLUG = 'haos_app_converter';

    /**
     * HAOS_DEBUG=1 (oder true): Fehlerantworten enthalten Details wie Datei, Zeile und Stacktrace.
     */
    public static function isDebug(): bool
    {
        return in_array(getenv('HAOS_DEBUG'), ['1', 'true'], true);
    }

    public static function getTags(): array
    {
        return Crane::i(self::PUBLIC_IMAGE_NAME)->getTags();
    }

    public static function selfConvert(string $tag): array
    {
        $slug = self::SLUG;
//        $configFile = App::get($slug)->dockerfile->getFilePath();
        $currentVersion = '1.0.0';

//        if (file_exists($configFile)) {
//            $config = Yaml::parseFile($configFile);
//            $currentVersion = $config['version'] ?? '1.0.0';
//        }

        // Daten für die Generierung vorbereiten
        $data = [
            'name'             => 'HAOS App Converter',
            'image'            => self::PUBLIC_IMAGE_NAME,
            'image_tag'        => $tag,
            'description'      => 'Web-Converter zum Konvertieren von Docker-Images in Home Assistant Apps.',
            // README der App in Home Assistant (App-Seite, Reiter "Dokumentation")
            'long_description' => self::readme(),
            'version'          => $currentVersion,
            'url'              => 'https://github.com/axute/haos-app-converter',
            'ingress'          => true,
            'ingress_port'     => 80,
            'ingress_entry'    => '/',
            'timeout'          => 20,
            'watchdog'         => 'http://[HOST]:[PORT:80]/',
            'ingress_stream'   => false,
            'panel_icon'       => 'mdi:toy-brick',
            'panel_title'      => 'App Converter',
            'backup'           => 'hot',
            'self_convert'     => true,
            'version_fixation' => true,
            // MCP-Server des Converters: entrypoint.sh meldet /mcp mit Token beim Supervisor an
            'discovery'        => ['mcp'],
            'map'              => [
                [
                    'folder' => 'addons',
                    'mode'   => 'rw'
                ]
            ],
            'env_vars'         => [
                [
                    'key'   => 'CONVERTER_DATA_DIR',
                    'value' => '/addons'
                ]
            ]
        ];

        // Icon hinzufügen, falls vorhanden
        $iconPath = __DIR__ . '/../../icon.png';
        if (file_exists($iconPath)) {
            $iconData = file_get_contents($iconPath);
            $data['icon_file'] = 'data:image/png;base64,' . base64_encode($iconData);
        }
        return $data;
    }

    /**
     * README der Converter-App: was sie tut und wie man den MCP-Server einschaltet
     */
    public static function readme(): string
    {
        return <<<'MD'
            # HAOS App Converter

            Web converter for converting Docker images into Home Assistant apps.

            ## MCP server

            The converter offers its functions (list, inspect, create, update and delete apps) as an MCP server.

            1. Start the app. Home Assistant then shows **HAOS App Converter** under
               **Settings → Devices & services → Discovered**. Select **Add** and confirm.
            2. **Assist:** in **Settings → Voice assistants**, open the conversation agent's options and tick
               **HAOS App Converter** under **Control Home Assistant**.
            3. **AI apps (e.g. Claude):** copy the URL from **Settings → System → AI → Model Context Protocol** and add it
               to the app.

            To turn it off, disable the entry **HAOS App Converter** of the integration **Model Context Protocol Client**.

            Details: [docs/McpServer.md](https://github.com/axute/haos-app-converter/blob/main/docs/McpServer.md)
            MD;
    }

    public static function writeFileContent(string $filepath, string $content): false|int
    {
        if (is_dir(dirname($filepath)) === false) {
            mkdir(dirname($filepath), 0777, true);
        }
        return file_put_contents($filepath, $content);
    }
}