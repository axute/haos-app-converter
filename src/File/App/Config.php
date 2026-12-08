<?php

namespace App\File\App;

use App\App;
use App\File\App\Defaults\ConfigYaml as Defaults;
use App\File\FileAbstract;
use App\File\Repository\ConverterSettingsJson;
use App\File\Traits\DataTrait;
use App\Tools\Bashio;
use App\Tools\Crane;
use App\Tools\Version;
use App\Tools\Webform;
use InvalidArgumentException;
use RuntimeException;

/**
 * @property array $arch
 * @property ?string $backup
 * @property string $boot
 * @property ?array $environment
 * @property array|bool|null $discovery Liste von Diensten; true schrieben frühere Converter-Versionen
 * @property string $description
 * @property ?bool $ingress
 * @property ?string $ingress_entry
 * @property ?int $ingress_port
 * @property ?bool $ingress_stream
 * @property ?array $map
 * @property string $name
 * @property ?array $options
 * @property ?bool $panel_admin
 * @property ?string $panel_title
 * @property ?string $panel_icon
 * @property ?array $ports
 * @property ?array $ports_description
 * @property ?array $privileged
 * @property ?array $schema
 * @property string $slug
 * @property string $startup
 * @property ?int $timeout
 * @property ?bool $tmpfs
 * @property ?string $url
 * @property string $version
 * @property ?string $watchdog
 * @property ?string $webui
 * FeatureFlags
 * @property ?bool $host_network
 * @property ?bool $host_ipc
 * @property ?bool $host_dbus
 * @property ?bool $host_pid
 * @property ?bool $host_uts
 * @property ?bool $hassio_api
 * @property ?bool $homeassistant_api
 * @property ?bool $docker_api
 * @property ?bool $full_access
 * @property ?bool $audio
 * @property ?bool $video
 * @property ?bool $gpio
 * @property ?bool $usb
 * @property ?bool $uart
 * @property ?bool $udev
 * @property ?bool $devicetree
 * @property ?bool $kernel_modules
 * @property ?bool $stdin
 * @property ?bool $legacy
 * @property ?bool $auth_api
 * @property ?bool $realtime
 * @property ?bool $journald
 * @property string|bool|null $apparmor
 * @property ?string $hassio_role
 */
abstract class Config extends FileAbstract
{
    use DataTrait;

    public function removeIngress(): static
    {
        unset($this->ingress, $this->ingress_entry, $this->ingress_port, $this->ingress_stream);
        unset($this->panel_admin, $this->panel_icon, $this->panel_title);
        return $this;
    }

    public function setVersionFromTag(string $image_tag): static
    {
        $semver = Version::fromSemverTag($image_tag);
        if ($semver !== null) {
            $this->version = (string)$semver;
            return $this->saveFileContent();
        }
        return $this;
    }

    public function addOption(string $key, mixed $value, mixed $schema): static
    {
        $options = $this->options ?? [];
        $schemas = $this->schema ?? [];
        $options[$key] = $value;
        $schemas[$key] = $schema;
        $this->options = $options;
        $this->schema = $schemas;
        return $this;
    }

    public function setupIngress(int $port = Defaults::INGRESS_PORT, bool $stream = Defaults::INGRESS_STREAM, ?string $title = null, ?string $icon = null, string $ingressEntry = Defaults::INGRESS_ENTRY, bool $panelAdmin = Defaults::PANEL_ADMIN): static
    {
        $this->ingress = true;
        $this->ingress_port = $port;
        $this->ingress_stream = $stream;
        $this->ingress_entry = $ingressEntry;
        $this->panel_title = $title ?? $this->name;
        $this->panel_icon = $icon ?? Defaults::PANEL_ICON;
        $this->panel_admin = $panelAdmin;
        return $this;
    }

    public function addPort(int $portContainer, int|null $portHost, string $protocol = Defaults::PORT_PROTOCOL, ?string $description = null): static
    {
        $ports = $this->ports ?? [];
        $ports[$portContainer . '/' . $protocol] = $portHost;
        $this->ports = $ports;
        if (!empty($description)) {
            $ports_description = $this->ports_description ?? [];
            $ports_description[$portContainer . '/' . $protocol] = $description;
            $this->ports_description = $ports_description;
        }

        return $this;
    }

    public function addEnvironment(string $key, mixed $value): static
    {
        $this->environment = $this->environment ?? [];
        $environment = $this->environment;
        $environment[$key] = $value;
        $this->environment = $environment;
        return $this;
    }

    public function setBoot(string $boot): static
    {
        $boot = Defaults::BOOT_LEGACY_VALUES[$boot] ?? $boot;
        if (!in_array($boot, Defaults::_BOOT_OPTIONS, true)) {
            throw new InvalidArgumentException('Invalid boot mode: ' . var_export($boot, true));
        }
        $this->boot = $boot;
        return $this;
    }

    public function updateFromWebui(Webform $webform): static
    {
        $image = $webform->extractFullDockerImageName();
        $architectures = self::supportedArchitectures(Crane::i($image)->getArchitectures());
        if ($architectures !== []) {
            $this->arch = $architectures;
        } else if (empty($this->arch)) {
            // Ohne arch bietet Home Assistant die App nicht an – lieber abbrechen als still eine leere Liste schreiben
            throw new RuntimeException("Could not determine a supported architecture for image '$image'. Check the image name and try again (details in the log).");
        }
        $webform->setIfDefined($this, 'name', '');
        $webform->setIfDefined($this, 'description', '');
        $webform->setIfDefined($this, 'version', Defaults::VERSION);
        if ($webform->isNotEmpty('version_fixation') && $webform->version_fixation === true) {
            $semverTag = Version::fromSemverTag($webform->extractDockerImageTag());
            if ($semverTag !== null) {
                $this->version = (string)$semverTag;
            }
        }
        $webform->setIfDefined($this, 'url');
        $webform->setIfDefined($this, 'privileged');
        $webform->setIfDefined($this, 'tmpfs', Defaults::TMPFS);
        $webform->setIfDefined($this, 'timeout');
        $webform->setIfDefined($this, 'watchdog');
        $webform->setIfNotEmpty($this, 'boot', Defaults::BOOT, null, $this->setBoot(...));
        $this->startup = Defaults::STARTUP;
        $this->environment = [];
        $this->options = [];
        $this->addEnvironment('HAOS_CONVERTER_BASHIO_VERSION', $webform->isNotEmpty('bashio_version') ? $webform->bashio_version : Bashio::DEFAULT_VERSION);
        // Nur ein bekannter Paketmanager: run.sh kann mit "unknown" nichts installieren
        $detectedPm = $webform->detectedPm();
        if (!in_array($detectedPm ?? '', Webform::PM_PLACEHOLDERS, true)) {
            $this->addEnvironment('HAOS_CONVERTER_PM', $detectedPm);
        }
        $mcp = $webform->mcpSettings();
        if ($mcp !== null) {
            $this->addEnvironment(Defaults::ENV_MCP_PORT, (string)$mcp['port']);
            $this->addEnvironment(Defaults::ENV_MCP_PATH, $mcp['path']);
            if ($mcp['token_var'] !== null) {
                $this->addEnvironment(Defaults::ENV_MCP_TOKEN_VAR, $mcp['token_var']);
            }
        }
        // Schalter "MCP server", oder der Dienst kommt direkt mit (z. B. "Export Converter": der Converter meldet
        // seinen MCP-Server selbst in entrypoint.sh an, ohne run.sh und Quirks-Modus)
        $this->setDiscoveryService(Defaults::DISCOVERY_MCP, $mcp !== null || in_array(Defaults::DISCOVERY_MCP, (array)($webform->discovery ?? []), true));
        $webform->setIfNotEmpty($this, 'backup', null, null, $this->setBackup(...));
        $webform->setIfNotEmpty($this, 'hassio_role', null, null, $this->setHassioRole(...));
        $webform->setIfNotEmpty($this, 'map', [], null, $this->setMapEntries(...));
        $webform->setIfNotEmpty($this, 'ports_data', [], null, function ($data) {
            $this->setPortEntries($data['ports'] ?? []);
            if (!empty($data['descriptions'])) {
                $this->ports_description = $data['descriptions'];
            }
        });

        if ($webform->ingress === true) {
            $this->setupIngress(
                port: $webform->ingress_port ?? 80,
                stream: $webform->ingress_stream ?? false,
                title: $webform->panel_title ?? $this->name,
                icon: $webform->panel_icon ?? Defaults::PANEL_ICON,
                ingressEntry: $webform->ingress_entry ?? Defaults::INGRESS_ENTRY,
                panelAdmin: $webform->panel_admin ?? true,
            );
            unset($this->webui);
        } else {
            // Schalter aus (oder Web-UI statt Ingress): Ingress entfernen – sonst bliebe es aus der alten config.yaml
            if ($webform->ingress === false || $webform->webui_port || (is_string($webform->webui) && $webform->webui !== '')) {
                $this->removeIngress();
            }
            if ($webform->webui_port) {
                $this->generateWebui(
                    port: $webform->webui_port,
                    path: $webform->webui_path ?? Defaults::WEBUI_PATH,
                    protocol: $webform->webui_scheme ?? Defaults::WEBUI_PROTOCOL,
                );
            } else if (is_string($webform->webui) && $webform->webui !== '') {
                $this->webui = $webform->webui;
            }
        }
        $allow_user_env = $webform->allow_user_env ?? false;
        if ($webform->env_vars || $allow_user_env) {
            foreach ($webform->env_vars ?? [] as $envVar) {
                // HAOS_CONVERTER_* setzt der Converter selbst (Paketmanager, bashio, MCP) – nicht über die Liste
                if (!empty($envVar['key']) && !str_starts_with($envVar['key'], Defaults::CONVERTER_ENV_PREFIX)) {
                    $editable = $envVar['editable'] ?? false;
                    if ($allow_user_env && $editable) {
                        $this->addOption(
                            key: $envVar['key'],
                            value: $envVar['value'] ?? null,
                            schema: 'str?'
                        );
                    } else {
                        $this->addEnvironment($envVar['key'], $envVar['value'] ?? '');
                    }
                }
            }
            if ($allow_user_env) {
                $this->addOption('env_vars', [], ['str']);
            }
        }
        // apparmor ist in Home Assistant nur true/false (Supervisor: vol.Boolean). Ein eigenes Profil ist allein die
        // apparmor.txt im App-Ordner (AppArmorTxt); ob eins gewünscht ist, steht in metadata.json (apparmor_profile)
        if ($webform->apparmor_custom === true) {
            $this->apparmor = null;
        } else {
            // Standard-Checkbox; ohne Angabe gilt wie in Home Assistant true
            $webform->setIfDefined($this, 'apparmor', true);
        }

        foreach (Defaults::_POSSIBLE_FEATURE_FLAGS as $featureFlag) {
            if ($featureFlag === 'apparmor') continue; // bereits oben behandelt
            $webform->setIfDefined($this, $featureFlag);
        }
        return $this->saveFileContent();
    }

    /**
     * Eigenes AppArmor-Profil gewünscht? Steht in metadata.json (apparmor_profile); ein Profilname in "apparmor" stammt
     * aus früheren Converter-Versionen und zählt ebenfalls.
     */
    public function hasCustomAppArmorProfile(): bool
    {
        if ($this->apparmor === false) {
            return false;
        }
        if (is_string($this->apparmor) && $this->apparmor !== '') {
            return true;
        }
        $app = $this->getArchive();
        return $app instanceof App && isset($app->metadataJson) && $app->metadataJson->apparmor_profile === true;
    }

    /**
     * discovery ist in Home Assistant eine Liste von Diensten. Andere Dienste einer App bleiben stehen; ein altes
     * "discovery: true" früherer Converter-Versionen ist ungültig und fällt weg.
     */
    public function setDiscoveryService(string $service, bool $enabled): static
    {
        $services = is_array($this->discovery) ? array_values(array_filter($this->discovery, 'is_string')) : [];
        $services = array_values(array_diff($services, [$service]));
        if ($enabled) {
            $services[] = $service;
        }
        sort($services);
        $this->discovery = $services === [] ? null : $services;
        return $this;
    }

    /**
     * MCP-Einstellungen aus den Umgebungsvariablen, so wie das Formular sie braucht
     *
     * @return array{enabled: bool, port: ?int, path: ?string, token_var: ?string}
     */
    public function getMcpSettings(): array
    {
        $environment = $this->environment ?? [];
        $port = $environment[Defaults::ENV_MCP_PORT] ?? null;
        return [
            'enabled'   => $port !== null && in_array(Defaults::DISCOVERY_MCP, (array)($this->discovery ?? []), true),
            'port'      => $port !== null ? (int)$port : null,
            'path'      => $environment[Defaults::ENV_MCP_PATH] ?? null,
            'token_var' => $environment[Defaults::ENV_MCP_TOKEN_VAR] ?? null,
        ];
    }

    public function addMap(string $type, bool $readOnly, ?string $path = null): static
    {
        $this->map = $this->map ?? [];
        $map = $this->map;
        $entry = [
            Defaults::MAP_TYPE      => $type,
            Defaults::MAP_READ_ONLY => $readOnly,
        ];
        if ($path) $entry[Defaults::MAP_PATH] = $path;
        $map[] = $entry;
        $this->map = $map;
        return $this;
    }

    public function setBackup(?string $backup): static
    {
        if ($backup === null || $backup === Defaults::BACKUP_LEGACY_DISABLED) {
            $this->backup = null;
            return $this;
        }
        if (!in_array($backup, Defaults::_BACKUP_OPTIONS, true)) {
            throw new InvalidArgumentException('Invalid backup mode: ' . var_export($backup, true));
        }
        $this->backup = $backup;
        return $this;
    }

    /**
     * null und "default" lassen den Key weg (HA nimmt dann "default"), unbekannte Rollen würden HA die App überspringen lassen.
     */
    public function setHassioRole(?string $role): static
    {
        if ($role === null || $role === Defaults::HASSIO_ROLE) {
            $this->hassio_role = null;
            return $this;
        }
        if (!in_array($role, Defaults::HASSIO_ROLES, true)) {
            throw new InvalidArgumentException('Invalid hassio_role: ' . var_export($role, true));
        }
        $this->hassio_role = $role;
        return $this;
    }

    /**
     * Nur aarch64 und amd64 (arm64 heißt in Home Assistant aarch64); veraltete wie armv7 fallen weg.
     */
    public static function supportedArchitectures(array $architectures): array
    {
        $architectures = array_map(static fn($arch) => $arch === 'arm64' ? 'aarch64' : $arch, $architectures);
        return array_values(array_unique(array_intersect($architectures, Defaults::ARCH)));
    }

    public function jsonSerialize(): array
    {
        // Bestehende Apps: veraltete Architekturen beim Speichern entfernen. Bliebe keine übrig, bleibt arch wie es ist –
        // eine leere Liste wäre schlechter (HA böte die App dann gar nicht an)
        if (is_array($this->arch) && self::supportedArchitectures($this->arch) !== []) {
            $this->arch = self::supportedArchitectures($this->arch);
        }


        if (empty($this->url)) {
            unset($this->url);
        }
        if (empty($this->backup) || $this->backup === Defaults::BACKUP_LEGACY_DISABLED) {
            unset($this->backup);
        }
        if (is_string($this->boot) && isset(Defaults::BOOT_LEGACY_VALUES[$this->boot])) {
            $this->boot = Defaults::BOOT_LEGACY_VALUES[$this->boot];
        }
        if ((int)$this->timeout <= 0) {
            unset($this->timeout);
        }
        if (empty($this->watchdog)) {
            unset($this->watchdog);
        }
        if (empty($this->environment) || $this->environment === []) {
            unset($this->environment);
        }
        if (empty($this->webui)) {
            unset($this->webui);
        }
        if (empty($this->ingress) || $this->ingress === false) {
            unset(
                $this->ingress,
                $this->ingress_port,
                $this->ingress_stream,
                $this->ingress_entry,
                $this->panel_icon,
                $this->panel_admin,
                $this->panel_title
            );
        }
        if (empty($this->ports) || $this->ports === []) {
            unset($this->ports, $this->ports_description);
        }
        if (empty($this->map) || $this->map === []) {
            unset($this->map);
        }
        if (empty($this->options) || $this->options === []) {
            unset($this->options, $this->schema);
        }
        if (empty($this->privileged) || $this->privileged === []) {
            unset($this->privileged);
        }
        if ($this->tmpfs !== true) {
            unset($this->tmpfs);
        }
        // Ohne hassio_api gibt die Rolle keinen Zugriff, manager/admin senken aber das Rating – also weglassen
        if (empty($this->hassio_role) || $this->hassio_role === Defaults::HASSIO_ROLE || $this->hassio_api !== true) {
            unset($this->hassio_role);
        }
        foreach ([...Defaults::IGNORED_KEYS, ...Defaults::CONVERTER_ONLY_KEYS] as $key) {
            unset($this->{$key});
        }
        // Auch ohne Formular (z. B. beim Neuspeichern): nur eine Liste ist gültig
        if (isset($this->discovery) && !is_array($this->discovery)) {
            unset($this->discovery);
        }
        // apparmor: true ist der Standard von Home Assistant und wird weggelassen. false muss stehen bleiben,
        // sonst wäre AppArmor trotz ausgeschaltetem Schalter an
        // Nur false bleibt stehen. Ein Profilname (frühere Converter-Versionen) macht die config.yaml für den Supervisor
        // ungültig – das eigene Profil steht in metadata.json
        if ($this->apparmor !== false) {
            unset($this->apparmor);
        }
        foreach (Defaults::_POSSIBLE_FEATURE_FLAGS as $featureFlag) {
            if ($featureFlag === 'apparmor') {
                continue;
            }
            if (empty($this->{$featureFlag})) {
                unset($this->{$featureFlag});
            }
        }
        $data = $this->getData();
        ksort($data);
        return $data;
    }

    public function getForWebUi(): array
    {
        $data = $this->jsonSerialize();
        if (isset($data['map'])) {
            // Das Formular kennt weder die Kurzform noch "config" – als {type, read_only, path} anzeigen
            $data['map'] = $this->getMapEntries();
        }
        $envVars = [];
        foreach ($this->environment ?? [] as $key => $value) {
            // Setzt der Converter selbst (eigene Felder im Formular)
            if (str_starts_with((string)$key, Defaults::CONVERTER_ENV_PREFIX)) {
                continue;
            }
            $envVars[] = [
                'key'      => $key,
                'value'    => $value,
                'editable' => false
            ];
        }
        foreach ($this->options ?? [] as $key => $value) {
            if ($key === 'env_vars') continue;
            $envVars[] = [
                'key'      => $key,
                'value'    => $value,
                'editable' => true
            ];
        }
        $data['env_vars'] = $envVars;
        $data['mcp'] = $this->getMcpSettings();
        return $data;
    }


    /**
     * Sicherheitsbewertung wie der Supervisor (rating_security), siehe
     * https://contributors.home-assistant.io/apps/reference/security-rating/ – Skala 1 bis 8, Start bei 5.
     */
    public function getSecurityRating(): int
    {
        // docker_api oder full_access: immer 1, egal was sonst gesetzt ist
        if ($this->docker_api === true || $this->full_access === true) {
            return Defaults::SECURITY_RATING_MIN;
        }
        $rating = Defaults::SECURITY_RATING_BASE;

        // Eigenes AppArmor-Profil +1 (zählt in HA erst nach der Installation), apparmor: false -1
        if ($this->apparmor === false) {
            $rating -= 1;
        } else if ($this->hasCustomAppArmorProfile()) {
            $rating += 1;
        }

        // Nur einer der drei Boni zählt, in dieser Reihenfolge
        $exposed = $this->host_network === true || $this->hasMappedHostPort();
        if ($this->ingress === true) {
            $rating += 2;
        } else if (!$exposed) {
            $rating += 2;
        } else if ($this->auth_api === true) {
            $rating += 1;
        }

        // Kritische Capabilities oder kernel_modules: einmal -1
        if (array_intersect($this->privileged ?? [], Defaults::SECURITY_RATING_CRITICAL_PRIVILEGES) !== [] || $this->kernel_modules === true) {
            $rating -= 1;
        }

        $rating -= match ($this->hassio_role) {
            'manager' => 1,
            'admin'   => 2,
            default   => 0,
        };
        if ($this->host_network === true) {
            $rating -= 1;
        }
        if ($this->host_pid === true) {
            $rating -= 2;
        }
        if ($this->host_uts === true && in_array('SYS_ADMIN', $this->privileged ?? [], true)) {
            $rating -= 1;
        }

        return max(Defaults::SECURITY_RATING_MIN, min(Defaults::SECURITY_RATING_MAX, $rating));
    }

    /**
     * Ein Port zählt als gemappt, wenn ein Host-Port gesetzt ist – null bedeutet "standardmäßig aus".
     */
    private function hasMappedHostPort(): bool
    {
        foreach ($this->ports ?? [] as $hostPort) {
            if ($hostPort !== null) {
                return true;
            }
        }
        return false;
    }

    public function generateWebui(int|null $port, string $path = Defaults::WEBUI_PATH, string $protocol = Defaults::WEBUI_PROTOCOL): static
    {
        if ($port === null) {
            $this->webui = null;
            return $this;
        }
        if (in_array($protocol, [
                'http',
                'https'
            ]) === false) {
            throw new InvalidArgumentException('Invalid protocol: ' . var_export($protocol, true));
        }
        $this->webui = $protocol . '://[HOST]:[PORT:' . $port . ']' . $path;
        return $this;
    }

    protected function setMapEntries(array $mapEntries): static
    {
        $this->map = null;
        $typeNames = ConverterSettingsJson::instance()->getMapTypeNames();
        foreach ($mapEntries as $map) {
            $map = is_string($map) ? self::normalizeMapEntry($map) : ['type' => $map['folder'] ?? $map['type'] ?? null] + $map;
            $map = self::migrateMapEntry($map);
            if (in_array($map['type'], Defaults::MAPPINGS) === false) {
                continue;
            }
            $map = self::applyMapTypeNames($map, $typeNames);
            $type = $map['type'];
            $readOnly = array_key_exists('mode', $map) ? $map['mode'] === 'ro' : ($map['read_only'] ?? true);
            $this->addMap(
                type: $type,
                readOnly: $readOnly,
                path: is_string($map['path'] ?? null) ? trim($map['path']) : null
            );
        }
        self::assertValidMapPaths($this->map ?? []);
        return $this;
    }

    /**
     * Laut HA-Doku darf "path" nicht leer sein, nicht "/" und nicht doppelt vorkommen – sonst überspringt
     * der Supervisor die ganze App. Leere Pfade lässt addMap() bereits weg.
     */
    public static function assertValidMapPaths(array $mapEntries): void
    {
        $seen = [];
        foreach ($mapEntries as $map) {
            if (!isset($map[Defaults::MAP_PATH])) {
                continue;
            }
            $path = rtrim($map[Defaults::MAP_PATH], '/');
            if ($path === '') {
                throw new InvalidArgumentException("Folder mapping '{$map[Defaults::MAP_TYPE]}': path '/' is not allowed");
            }
            if (isset($seen[$path])) {
                throw new InvalidArgumentException("Folder mappings '{$seen[$path]}' and '{$map[Defaults::MAP_TYPE]}' use the same path '$path'");
            }
            $seen[$path] = $map[Defaults::MAP_TYPE];
        }
    }

    protected function setPortEntries(array $portEntries): static
    {
        $this->ports = null;
        $this->ports_description = null;
        foreach ($portEntries as $key => $host) {
            $parts = explode('/', $key);
            $portContainer = (int)$parts[0];
            $protocol = $parts[1] ?? Defaults::PORT_PROTOCOL;

            $this->addPort(
                portContainer: $portContainer,
                portHost: $host !== null ? (int)$host : null,
                protocol: $protocol
            );
        }
        return $this;
    }

    /**
     * Mappings der config.yaml einheitlich als {type, read_only[, path]} – Kurzform und "config" umgestellt.
     *
     * @return array<array{type: string, read_only: bool, path?: string}>
     */
    public function getMapEntries(): array
    {
        return array_map(
            fn(array|string $map) => self::migrateMapEntry(self::normalizeMapEntry($map)),
            array_values($this->map ?? [])
        );
    }

    /**
     * Alte Kurzform ("share:rw", "ssl") in {type, read_only} übersetzen; ohne Modus gilt der HA-Standard read-only.
     */
    public static function normalizeMapEntry(array|string $map): array
    {
        if (is_array($map)) {
            return $map;
        }
        [$type, $mode] = array_pad(explode(':', trim($map), 2), 2, 'ro');
        return [
            Defaults::MAP_TYPE      => $type,
            Defaults::MAP_READ_ONLY => $mode !== 'rw',
        ];
    }

    /**
     * Typnamen auf die alte (addon_config, addons, …) oder neue Schreibweise (app_config, local_apps, …) umstellen.
     * Der Einhängepunkt im Container bleibt gleich: weicht er vom Standard des neuen Namens ab, wird "path" gesetzt.
     */
    public static function applyMapTypeNames(array $map, string $typeNames): array
    {
        $renames = $typeNames === Defaults::MAP_TYPE_NAMES_APP ? Defaults::MAP_TYPE_RENAMES : array_flip(Defaults::MAP_TYPE_RENAMES);
        $type = $map['type'] ?? null;
        if (!isset($renames[$type])) {
            return $map;
        }
        $mountPoint = empty($map['path']) ? Defaults::MAP_MOUNT_POINTS[$type] : $map['path'];
        $map['type'] = $renames[$type];
        if ($mountPoint === Defaults::MAP_MOUNT_POINTS[$map['type']]) {
            unset($map['path']);
        } else {
            $map['path'] = $mountPoint;
        }
        return $map;
    }

    /**
     * Altes "config"-Mapping auf homeassistant_config umstellen, ohne den Einhängepunkt /config zu ändern.
     */
    public static function migrateMapEntry(array $map): array
    {
        if (($map['type'] ?? null) !== Defaults::MAP_TYPE_LEGACY_CONFIG) {
            return $map;
        }
        $map['type'] = 'homeassistant_config';
        if (empty($map['path'])) {
            $map['path'] = Defaults::MAP_LEGACY_CONFIG_PATH;
        }
        return $map;
    }
}