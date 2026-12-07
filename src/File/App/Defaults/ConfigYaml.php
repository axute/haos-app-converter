<?php

namespace App\File\App\Defaults;

class ConfigYaml
{
    // Laut HA-Doku: auto (Standard), manual, manual_only
    public const array _BOOT_OPTIONS = [
        'auto',
        'manual',
        'manual_only'
    ];
    // Ältere Converter-Werte, die HA nicht kennt – "disabled" kommt "nie automatisch starten" am nächsten
    public const array BOOT_LEGACY_VALUES = [
        'disabled' => 'manual_only',
    ];
    public const array ARCH = [
        'aarch64',
        'amd64',
    ];
    public const string PANEL_ICON = 'mdi:link-variant';
    public const string STARTUP = 'application';
    public const string BOOT = 'auto';
    public const int INGRESS_PORT = 80;
    public const string PORT_PROTOCOL = 'tcp';
    public const string INGRESS_ENTRY = '/';
    public const false INGRESS_STREAM = false;
    public const bool PANEL_ADMIN = true;
    public const false TMPFS = false;
    public const string WEBUI_PROTOCOL = 'http';
    public const string MAP_TYPE = 'type';
    public const string MAP_READ_ONLY = 'read_only';
    public const string MAP_PATH = 'path';
    // Laut HA-Doku gibt es nur hot (Standard ohne Angabe) und cold – Backups lassen sich nicht abschalten.
    // "disabled" (ältere Converter-Versionen) und null lassen den Key weg, HA sichert dann hot
    const array _BACKUP_OPTIONS = [
        'hot',
        'cold',
    ];
    public const string BACKUP_LEGACY_DISABLED = 'disabled';
    public const array _POSSIBLE_FEATURE_FLAGS = [
        'host_network',
        'host_ipc',
        'host_dbus',
        'host_pid',
        'host_uts',
        'hassio_api',
        'homeassistant_api',
        'docker_api',
        'full_access',
        'audio',
        'video',
        'gpio',
        'usb',
        'uart',
        'udev',
        'devicetree',
        'kernel_modules',
        'stdin',
        'legacy',
        'auth_api',
        'realtime',
        'journald',
        'apparmor',
    ];
    // Umgebungsvariablen, die der Converter selbst setzt (run.sh liest sie) – nicht über die Liste im Formular
    public const string CONVERTER_ENV_PREFIX = 'HAOS_CONVERTER_';
    public const string ENV_MCP_PORT = 'HAOS_CONVERTER_MCP_PORT';
    public const string ENV_MCP_PATH = 'HAOS_CONVERTER_MCP_PATH';
    public const string ENV_MCP_TOKEN_VAR = 'HAOS_CONVERTER_MCP_TOKEN_VAR';
    // Dienst für die Supervisor-Discovery, über den Home Assistant einen MCP-Server einer App einbindet
    public const string DISCOVERY_MCP = 'mcp';
    // Rollen im Supervisor-API (Supervisor ROLE_ALL), siehe
    // https://contributors.home-assistant.io/apps/guides/security/ (Abschnitt "API roles").
    // Wirken nur mit hassio_api: true; manager/admin senken das Rating trotzdem immer
    public const array HASSIO_ROLES = [
        'default',
        'homeassistant',
        'backup',
        'manager',
        'admin',
    ];
    public const string HASSIO_ROLE = 'default';
    // Ignoriert der Supervisor (seit 2026.03.0 "advanced") und warnt beim Laden – beim Speichern weglassen.
    // https://contributors.home-assistant.io/apps/reference/configuration/ (Abschnitt "Deprecated keys")
    public const array IGNORED_KEYS = [
        'advanced',
    ];
    // Formularfelder, die ältere Converter-Versionen mit in die config.yaml geschrieben haben – kein Key von
    // Home Assistant; die Werte stehen in environment bzw. options. Beim Speichern weglassen.
    public const array CONVERTER_ONLY_KEYS = [
        'env_vars',
    ];
    // https://contributors.home-assistant.io/apps/reference/security-rating/
    public const int SECURITY_RATING_BASE = 5;
    public const int SECURITY_RATING_MIN = 1;
    public const int SECURITY_RATING_MAX = 8;
    public const array SECURITY_RATING_CRITICAL_PRIVILEGES = [
        'BPF',
        'CHECKPOINT_RESTORE',
        'DAC_READ_SEARCH',
        'NET_ADMIN',
        'NET_RAW',
        'PERFMON',
        'SYS_ADMIN',
        'SYS_MODULE',
        'SYS_PTRACE',
        'SYS_RAWIO',
    ];
    public const string WEBUI_PATH = '/';
    public const string VERSION = '1.0.0';
    // Altes "config" hängt die HA-Konfiguration unter /config ein – Ersatz ist homeassistant_config mit diesem Pfad
    public const string MAP_TYPE_LEGACY_CONFIG = 'config';
    public const string MAP_LEGACY_CONFIG_PATH = '/config';
    // Einhängepunkte im Container ohne eigenen "path", siehe
    // https://contributors.home-assistant.io/apps/reference/configuration/ (Abschnitt "Folders")
    public const array MAP_MOUNT_POINTS = [
        'homeassistant_config' => '/homeassistant',
        'addon_config'         => '/config',
        'app_config'           => '/config',
        'all_addon_configs'    => '/addon_configs',
        'all_app_configs'      => '/app_configs',
        'addons'               => '/addons',
        'local_apps'           => '/local_apps',
        'config'               => '/config',
        'ssl'                  => '/ssl',
        'share'                => '/share',
        'media'                => '/media',
        'backup'               => '/backup',
        'data'                 => '/data',
    ];
    // Seit Supervisor 2026.07.1 heißen drei Typen anders; ältere Supervisor lehnen die neuen Namen ab.
    // Die alten Namen funktionieren weiter (mit Warnung), hängen aber teils an anderer Stelle ein (MAP_MOUNT_POINTS)
    public const array MAP_TYPE_RENAMES = [
        'addon_config'      => 'app_config',
        'addons'            => 'local_apps',
        'all_addon_configs' => 'all_app_configs',
    ];
    // Welche Namen der Converter schreibt (Einstellung map_type_names)
    public const string MAP_TYPE_NAMES_LEGACY = 'legacy';
    public const string MAP_TYPE_NAMES_APP = 'app';
    public const array MAPPINGS = [
        'addon_config',
        'app_config',
        'addons',
        'local_apps',
        'all_addon_configs',
        'all_app_configs',
        'backup',
        'data',
        'homeassistant_config',
        'media',
        'ssl',
        'share',
    ];
}