<?php

namespace App\File\App\Defaults;

class ConfigYaml
{
    public const array _BOOT_OPTIONS = [
        'auto',
        'manual',
        'disabled'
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
    const array _BACKUP_OPTIONS = [
        'hot',
        'cold',
        'disabled',
        null
    ];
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
        'advanced',
        'realtime',
        'journald',
        'apparmor',
        'discovery'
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