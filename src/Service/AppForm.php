<?php

namespace App\Service;

use App\File\App\Defaults\ConfigYaml;
use App\Tools\Bashio;

/**
 * Formulardaten einer App: genau das, was das Formular nach "Bearbeiten" ohne Änderung an /apps/generate schickt
 * (public/js/modules/form.js, editApp() und handleConverterSubmit()). Damit ändert update_app eine App auf demselben
 * Weg wie die Oberfläche. tests/Unit/AppFormTest.php vergleicht mit dem Payload des echten Formulars.
 */
final class AppForm
{
    /** Schalter im Formular (featureFlags in form.js) */
    public const array FEATURE_FLAGS = [
        'host_network', 'host_ipc', 'host_dbus', 'host_pid', 'host_uts',
        'hassio_api', 'homeassistant_api', 'docker_api', 'full_access',
        'audio', 'video', 'gpio', 'usb', 'uart', 'udev',
        'devicetree', 'kernel_modules', 'stdin', 'legacy', 'auth_api',
        'realtime', 'journald',
    ];

    /** Privilegien mit Häkchen im Formular – andere lässt das Formular beim Speichern weg */
    public const array PRIVILEGES = [
        'BPF', 'CHECKPOINT_RESTORE', 'DAC_READ_SEARCH', 'IPC_LOCK', 'NET_ADMIN', 'NET_RAW', 'PERFMON',
        'SYS_ADMIN', 'SYS_MODULE', 'SYS_NICE', 'SYS_PTRACE', 'SYS_RAWIO', 'SYS_RESOURCE', 'SYS_TIME',
    ];

    private const string DEFAULT_PANEL_ICON = 'mdi:link-variant';

    /**
     * @param array<string, mixed> $app Daten wie AppService::get() (GET /apps/{slug}) sie liefert
     * @return array<string, mixed>
     */
    public static function fromApp(string $slug, array $app, string $defaultBashioVersion = Bashio::DEFAULT_VERSION): array
    {
        [$webuiPort, $webuiProtocol, $webuiPath] = self::webui($app['webui'] ?? null);
        $apparmor = $app['apparmor'] ?? null;
        $customProfile = $apparmor !== false && (($app['apparmor_profile'] ?? false) === true || (is_string($apparmor) && $apparmor !== ''));
        $mcp = $app['mcp'] ?? [];

        $data = [
            'slug'             => $slug,
            'name'             => $app['name'] ?? '',
            'description'      => $app['description'] ?? '',
            'long_description' => $app['long_description'] ?? '',
            'icon_file'        => $app['icon_file'] ?? '',
            'image'            => $app['image'] ?? '',
            'image_tag'        => ($app['image_tag'] ?? '') ?: 'latest',
            'version'          => $app['version'] ?? '',
            'ingress'          => ($app['ingress'] ?? false) === true,
            'ingress_port'     => self::intOrNull($app['ingress_port'] ?? null),
            'ingress_entry'    => ($app['ingress_entry'] ?? '') ?: '/',
            'ingress_stream'   => (bool)($app['ingress_stream'] ?? false),
            'panel_icon'       => ($app['panel_icon'] ?? '') ?: self::DEFAULT_PANEL_ICON,
            'panel_title'      => $app['panel_title'] ?? '',
            'panel_admin'      => ($app['panel_admin'] ?? null) !== false,
            'webui_port'       => $webuiPort,
            'webui_protocol'   => $webuiProtocol,
            'webui_path'       => $webuiPath,
            // Ohne backup-Key sichert Home Assistant "hot"
            'backup'           => ($app['backup'] ?? null) === 'cold' ? 'cold' : 'hot',
            'tmpfs'            => (bool)($app['tmpfs'] ?? false),
            'detected_pm'      => ($app['detected_pm'] ?? '') ?: 'unknown',
            'quirks'           => (bool)($app['quirks'] ?? false),
            'allow_user_env'   => (bool)($app['allow_user_env'] ?? false),
            'version_fixation' => (bool)($app['version_fixation'] ?? false),
            'bashio_version'   => ($app['bashio_version'] ?? '') ?: $defaultBashioVersion,
            'url'              => $app['url'] ?? '',
            'ports_data'       => self::ports($app['ports'] ?? [], $app['ports_description'] ?? []),
            'map'              => self::map($app['map'] ?? []),
            'env_vars'         => self::envVars($app['env_vars'] ?? []),
            'startup_script'   => $app['startup_script'] ?? '',
            'privileged'       => array_values(array_filter(self::PRIVILEGES, static fn($cap) => in_array($cap, (array)($app['privileged'] ?? []), true))),
            'timeout'          => self::intOrNull($app['timeout'] ?? null),
            'watchdog'         => self::watchdog($app['watchdog'] ?? null),
        ];
        foreach (self::FEATURE_FLAGS as $flag) {
            $data[$flag] = (bool)($app[$flag] ?? false);
        }
        // hassio_role sitzt im Formular zwischen den Schaltern
        $data = self::insertAfter($data, 'hassio_api', ['hassio_role' => ($app['hassio_role'] ?? '') ?: 'default']);
        return $data + [
            // Ohne apparmor-Key ist AppArmor an; aus nur bei false, ein eigener Profilname zählt als an
            'apparmor'        => $apparmor !== false,
            'apparmor_custom' => $customProfile,
            'mcp_enabled'     => ($mcp['enabled'] ?? false) === true,
            'mcp_port'        => self::intOrNull($mcp['port'] ?? null),
            'mcp_path'        => $mcp['path'] ?? '',
            'mcp_token_var'   => $mcp['token_var'] ?? '',
        ];
    }

    /**
     * "http://[HOST]:[PORT:3000]/admin" → [3000, 'http', '/admin']; ohne Web-UI [null, 'http', '/']
     *
     * @return array{?int, string, string}
     */
    private static function webui(?string $webui): array
    {
        if (!is_string($webui) || $webui === '') {
            return [null, 'http', '/'];
        }
        if (preg_match('/^(\w+):\/\/\[HOST]:\[PORT:(\d+)](.*)$/', $webui, $m) === 1) {
            return [(int)$m[2], $m[1], $m[3] !== '' ? $m[3] : '/'];
        }
        return [preg_match('/\[PORT:(\d+)]/', $webui, $m) === 1 ? (int)$m[1] : null, 'http', '/'];
    }

    /**
     * Wie das Formular den Watchdog zerlegt und wieder zusammensetzt; was es nicht versteht, fällt weg
     */
    private static function watchdog(?string $watchdog): ?string
    {
        if (!is_string($watchdog) || $watchdog === '') {
            return null;
        }
        if (preg_match('/^tcp:\/\/\[HOST]:\[PORT:(\d+)]$/', $watchdog, $m) === 1) {
            return "tcp://[HOST]:[PORT:{$m[1]}]";
        }
        if (preg_match('/^(\w+):\/\/\[HOST]:\[PORT:(\d+)](.*)$/', $watchdog, $m) === 1) {
            $path = $m[3] === '' ? '/' : (str_starts_with($m[3], '/') ? $m[3] : '/' . $m[3]);
            return "{$m[1]}://[HOST]:[PORT:{$m[2]}]$path";
        }
        return null;
    }

    /**
     * @return array{ports: array<string, ?int>, descriptions: array<string, string>}
     */
    private static function ports(mixed $ports, mixed $descriptions): array
    {
        $result = ['ports' => [], 'descriptions' => []];
        foreach (is_array($ports) ? $ports : [] as $key => $host) {
            [$container, $protocol] = array_pad(explode('/', (string)$key, 2), 2, '');
            if ($container === '') {
                continue;
            }
            $key = $container . '/' . ($protocol !== '' ? $protocol : 'tcp');
            $result['ports'][$key] = $host ? (int)$host : null;
            $description = trim((string)(is_array($descriptions) ? ($descriptions[$key] ?? '') : ''));
            if ($description !== '') {
                $result['descriptions'][$key] = $description;
            }
        }
        return $result;
    }

    /**
     * {type, read_only, path} → {folder, mode, path}; einen Typ, den die Auswahl nicht kennt, zeigt sie als ersten
     */
    private static function map(mixed $entries): array
    {
        $result = [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $folder = $entry['type'] ?? $entry['folder'] ?? null;
            $mode = $entry['mode'] ?? (($entry['read_only'] ?? true) ? 'ro' : 'rw');
            $path = trim((string)($entry['path'] ?? ''));
            $result[] = [
                'folder' => in_array($folder, ConfigYaml::MAPPINGS, true) ? $folder : ConfigYaml::MAPPINGS[0],
                'mode'   => in_array($mode, ['rw', 'ro'], true) ? $mode : 'rw',
                'path'   => $path !== '' ? $path : null,
            ];
        }
        return $result;
    }

    private static function envVars(mixed $envVars): array
    {
        $result = [];
        foreach (is_array($envVars) ? $envVars : [] as $envVar) {
            $key = trim((string)($envVar['key'] ?? ''));
            if ($key !== '') {
                $result[] = ['key' => $key, 'value' => (string)($envVar['value'] ?? ''), 'editable' => ($envVar['editable'] ?? false) === true];
            }
        }
        return $result;
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int)$value : null;
    }

    private static function insertAfter(array $data, string $after, array $insert): array
    {
        $position = array_search($after, array_keys($data), true);
        return array_slice($data, 0, $position + 1, true) + $insert + array_slice($data, $position + 1, null, true);
    }
}
