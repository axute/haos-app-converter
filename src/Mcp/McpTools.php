<?php

namespace App\Mcp;

use App\App;
use App\File\App\Defaults\ConfigYaml;
use App\Service\AppForm;
use App\Service\AppService;
use App\Service\ImageService;
use App\Tools\Converter;
use Closure;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Builder;
use Mcp\Server\Exception\ToolCallException;
use Throwable;

/**
 * Werkzeuge des MCP-Servers. Sie rufen nur App\Service\* auf – dieselbe Logik und dieselben Prüfungen wie die
 * Oberfläche. Ergebnisse sind JSON-Objekte (structuredContent); fachliche Fehler kommen als Werkzeug-Fehler mit der
 * Meldung zurück, die auch die Oberfläche zeigt.
 */
final class McpTools
{
    /** Höchstens so viele Tags gibt get_image_tags zurück, wenn nichts anderes verlangt ist */
    public const int DEFAULT_TAG_LIMIT = 50;

    private const array SLUG = ['type' => 'string', 'description' => 'Slug of the app (folder name), as list_apps returns it'];
    private const array IMAGE = ['type' => 'string', 'description' => 'Docker image without tag, e.g. "nginx" or "ghcr.io/owner/app"'];
    private const array TAG = ['type' => 'string', 'description' => 'Image tag, e.g. "1.2.3" or "latest"'];

    public static function register(Builder $builder): void
    {
        $read = new ToolAnnotations(readOnlyHint: true, openWorldHint: false);
        $readRegistry = new ToolAnnotations(readOnlyHint: true, openWorldHint: true);

        $builder->addTool(
            self::listApps(...),
            name: 'list_apps',
            title: 'List apps',
            description: 'Lists the Home Assistant apps in the converter\'s repository with slug, name, version, image and tag.',
            annotations: $read,
            inputSchema: self::schema([]),
        );
        $builder->addTool(
            self::getApp(...),
            name: 'get_app',
            title: 'Get app',
            description: 'Returns the settings of one app: config.yaml values, environment, ports, folder mappings, metadata.',
            annotations: $read,
            inputSchema: self::schema(['slug' => self::SLUG], ['slug']),
        );
        $builder->addTool(
            self::getImageTags(...),
            name: 'get_image_tags',
            title: 'Get image tags',
            description: 'Lists the tags of a Docker image from its registry: latest first, then versions newest first.',
            annotations: $readRegistry,
            inputSchema: self::schema([
                'image' => self::IMAGE,
                'limit' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Maximum number of tags, default ' . self::DEFAULT_TAG_LIMIT],
            ], ['image']),
        );
        $builder->addTool(
            self::inspectImage(...),
            name: 'inspect_image',
            title: 'Inspect image',
            description: 'Shows what an app needs to know about a Docker image: supported architectures (aarch64, amd64), environment variables, exposed ports and, if already detected, the package manager.',
            annotations: $readRegistry,
            inputSchema: self::schema(['image' => self::IMAGE, 'tag' => self::TAG + ['default' => 'latest']], ['image']),
        );
        $builder->addTool(
            self::checkAppUpdate(...),
            name: 'check_app_update',
            title: 'Check app update',
            description: 'Looks for newer image tags of an app (fix, minor, major). Results are cached for 6 hours unless force is true.',
            annotations: $readRegistry,
            inputSchema: self::schema(['slug' => self::SLUG, 'force' => ['type' => 'boolean', 'description' => 'Ask the registry again instead of using the cache']], ['slug']),
        );

        $builder->addTool(
            self::createApp(...),
            name: 'create_app',
            title: 'Create app',
            description: 'Creates a Home Assistant app from a Docker image in the converter\'s repository. Use inspect_image first to see ports and environment variables. Fails if an app with the same slug exists.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: true),
            inputSchema: self::schema([
                'name'             => ['type' => 'string', 'description' => 'Name shown in Home Assistant; the slug is made from it'],
                'image'            => self::IMAGE,
                'image_tag'        => self::TAG + ['default' => 'latest'],
                'description'      => ['type' => 'string'],
                'ports'            => [
                    'type'                 => 'object',
                    'description'          => 'Container port with protocol → host port, e.g. {"8080/tcp": 8080}; null keeps the port closed until the user sets one',
                    'additionalProperties' => ['type' => ['integer', 'null']],
                ],
                'environment'      => ['type' => 'object', 'description' => 'Fixed environment variables, e.g. {"TZ": "Europe/Berlin"}', 'additionalProperties' => ['type' => 'string']],
                'ingress_port'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 65535, 'description' => 'Port of the web interface, shown inside Home Assistant (ingress)'],
                'version_fixation' => ['type' => 'boolean', 'description' => 'App version follows the image tag'],
            ], ['name', 'image']),
        );
        $builder->addTool(
            self::updateApp(...),
            name: 'update_app',
            title: 'Update app',
            description: 'Changes settings of an existing app; everything not given stays as it is. Saved the same way as the edit form of the converter. Use get_app to see the current settings and set_app_image_tag to update the image tag.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: true),
            inputSchema: self::schema([
                'slug'    => self::SLUG,
                'changes' => [
                    'type'                 => 'object',
                    'description'          => 'Only the settings to change',
                    'additionalProperties' => false,
                    'properties'           => [
                        'name'             => ['type' => 'string'],
                        'description'      => ['type' => 'string'],
                        'long_description' => ['type' => 'string', 'description' => 'README text (Markdown)'],
                        'url'              => ['type' => 'string'],
                        'image'            => self::IMAGE,
                        'startup_script'   => ['type' => 'string', 'description' => 'Shell script run before the image\'s command (turns on quirks mode)'],
                        'backup'           => ['type' => 'string', 'enum' => ['hot', 'cold']],
                        'tmpfs'            => ['type' => 'boolean'],
                        'hassio_role'      => ['type' => 'string', 'enum' => ['default', 'homeassistant', 'backup', 'manager', 'admin'], 'description' => 'Only with the feature hassio_api'],
                        'version_fixation' => ['type' => 'boolean'],
                        'timeout'          => ['type' => ['integer', 'null']],
                        'watchdog'         => ['type' => ['string', 'null'], 'description' => 'e.g. "http://[HOST]:[PORT:8080]/health" or "tcp://[HOST]:[PORT:8080]"'],
                        'ports'            => ['type' => 'object', 'description' => 'All ports: container port with protocol → host port or null, e.g. {"8080/tcp": 8080}', 'additionalProperties' => ['type' => ['integer', 'null']]],
                        'environment'      => ['type' => 'object', 'description' => 'All fixed environment variables; editable ones (app options) stay', 'additionalProperties' => ['type' => 'string']],
                        'ingress_port'     => ['type' => ['integer', 'null'], 'description' => 'Port of the web interface inside Home Assistant; null turns ingress off'],
                        'webui_port'       => ['type' => ['integer', 'null'], 'description' => 'Port for the "Open web UI" link when ingress is off'],
                        'map'              => [
                            'type'        => 'array',
                            'description' => 'All folder mappings',
                            'items'       => [
                                'type'       => 'object',
                                'properties' => [
                                    'type'      => ['type' => 'string', 'enum' => ConfigYaml::MAPPINGS],
                                    'read_only' => ['type' => 'boolean'],
                                    'path'      => ['type' => 'string', 'description' => 'Mount point in the container, default depends on the type'],
                                ],
                                'required'   => ['type'],
                            ],
                        ],
                        'features'         => [
                            'type'                 => 'object',
                            'description'          => 'Switches to turn on or off, e.g. {"host_network": true}',
                            'propertyNames'        => ['enum' => AppForm::FEATURE_FLAGS],
                            'additionalProperties' => ['type' => 'boolean'],
                        ],
                        'privileged'       => ['type' => 'array', 'description' => 'All Linux capabilities', 'items' => ['type' => 'string', 'enum' => AppForm::PRIVILEGES]],
                        'apparmor'         => ['type' => 'boolean', 'description' => 'AppArmor with the Home Assistant default profile'],
                        'apparmor_profile' => ['type' => 'boolean', 'description' => 'Own AppArmor profile generated by the converter (apparmor.txt) instead of the default one. Experimental'],
                    ],
                ],
            ], ['slug', 'changes']),
        );
        $builder->addTool(
            self::setAppImageTag(...),
            name: 'set_app_image_tag',
            title: 'Set app image tag',
            description: 'Switches an app to another image tag, e.g. an update found by check_app_update. The app version is increased, or follows the tag with version fixation.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: true),
            inputSchema: self::schema(['slug' => self::SLUG, 'tag' => self::TAG], ['slug', 'tag']),
        );
        $builder->addTool(
            self::setVersionFixation(...),
            name: 'set_version_fixation',
            title: 'Set version fixation',
            description: 'Turns version fixation of an app on or off. When on, the app version follows the image tag.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
            inputSchema: self::schema(['slug' => self::SLUG, 'enabled' => ['type' => 'boolean']], ['slug', 'enabled']),
        );
        $builder->addTool(
            self::deleteApp(...),
            name: 'delete_app',
            title: 'Delete app',
            description: 'Deletes an app and all its files from the converter\'s repository. Cannot be undone. The converter itself cannot be deleted.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: true, openWorldHint: false),
            inputSchema: self::schema(['slug' => self::SLUG], ['slug']),
        );
    }

    /**
     * Fachliche Fehler (ungültige Eingabe, App fehlt, nicht erlaubt) als Werkzeug-Fehler mit ihrer Meldung;
     * die Meldungen enthalten keine Serverpfade. Die Werkzeuge sind eigene Methoden, weil das SDK Namen, Typen und
     * Standardwerte der Parameter aus der Signatur liest.
     */
    private static function run(Closure $body): array
    {
        try {
            return $body();
        } catch (ToolCallException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ToolCallException($e->getMessage(), 0, $e);
        }
    }

    private static function listApps(): array
    {
        return self::run(static fn() => ['apps' => array_map(self::summary(...), AppService::list())]);
    }

    private static function getApp(string $slug): array
    {
        return self::run(static fn() => self::details(self::existing($slug)));
    }

    private static function checkAppUpdate(string $slug, bool $force = false): array
    {
        return self::run(static fn() => AppService::checkUpdate(self::existing($slug), $force));
    }

    private static function getImageTags(string $image, int $limit = self::DEFAULT_TAG_LIMIT): array
    {
        return self::run(static function () use ($image, $limit) {
            $tags = ImageService::tags($image);
            return ['image' => $image, 'tags' => array_slice($tags, 0, max(1, $limit)), 'total' => count($tags)];
        });
    }

    private static function inspectImage(string $image, string $tag = 'latest'): array
    {
        return self::run(static function () use ($image, $tag) {
            return [
                'image'           => $image,
                'tag'             => $tag,
                // Leer: das Image ist nicht lesbar oder hat keine Architektur, die Home Assistant unterstützt
                'architectures'   => ImageService::architectures($image, $tag),
                'environment'     => (object)ImageService::envVars($image, $tag),
                'ports'           => (object)ImageService::ports($image, $tag),
                // Nur aus dem Cache: die Erkennung lädt das Image und kann lange dauern
                'package_manager' => ImageService::cachedPackageManager($image, $tag),
            ];
        });
    }

    private static function createApp(string $name, string $image, string $image_tag = 'latest', string $description = '', ?array $ports = null, ?array $environment = null, ?int $ingress_port = null, bool $version_fixation = false): array
    {
        return self::run(static function () use ($name, $image, $image_tag, $description, $ports, $environment, $ingress_port, $version_fixation) {
            $slug = App::detectSlug(['name' => $name]);
            if ($slug !== null && AppService::exists($slug)) {
                throw new ToolCallException("App '$slug' already exists");
            }
            $data = [
                'name'             => $name,
                'description'      => $description,
                'image'            => $image,
                'image_tag'        => $image_tag,
                'version'          => '1.0.0',
                'version_fixation' => $version_fixation,
                'env_vars'         => array_map(
                    static fn($key, $value) => ['key' => (string)$key, 'value' => (string)$value, 'editable' => false],
                    array_keys($environment ?? []),
                    array_values($environment ?? []),
                ),
                'ports_data'       => ['ports' => $ports ?? [], 'descriptions' => []],
            ];
            if ($ingress_port !== null) {
                $data += ['ingress' => true, 'ingress_port' => $ingress_port, 'panel_title' => $name];
            }
            $app = AppService::save($data);
            return ['status' => 'created', 'slug' => $app->slug] + self::details($app->slug);
        });
    }

    private static function updateApp(string $slug, array $changes): array
    {
        return self::run(static function () use ($slug, $changes) {
            $app = AppService::update(self::existing($slug), $changes);
            return ['status' => 'updated', 'slug' => $app->slug] + self::details($app->slug);
        });
    }

    private static function setAppImageTag(string $slug, string $tag): array
    {
        return self::run(static function () use ($slug, $tag) {
            $app = AppService::setImageTag(self::existing($slug), $tag);
            return ['status' => 'updated', 'slug' => $app->slug, 'image_tag' => $tag, 'version' => $app->config->version];
        });
    }

    private static function setVersionFixation(string $slug, bool $enabled): array
    {
        return self::run(static function () use ($slug, $enabled) {
            AppService::updateMetadata(self::existing($slug), ['version_fixation' => $enabled]);
            return ['status' => 'updated', 'slug' => $slug, 'version_fixation' => $enabled, 'version' => AppService::get($slug)['version'] ?? null];
        });
    }

    private static function deleteApp(string $slug): array
    {
        return self::run(static function () use ($slug) {
            AppService::delete(self::existing($slug));
            return ['status' => 'deleted', 'slug' => $slug];
        });
    }

    private static function existing(string $slug): string
    {
        App::assertValidSlug($slug);
        if (!AppService::exists($slug)) {
            throw new ToolCallException("App '$slug' not found");
        }
        return $slug;
    }

    /**
     * @param array<string, mixed> $app Daten wie AppService::list() sie liefert
     */
    private static function summary(array $app): array
    {
        return [
            'slug'            => $app['slug'] ?? null,
            'name'            => $app['name'] ?? null,
            'description'     => $app['description'] ?? null,
            'version'         => $app['version'] ?? null,
            'image'           => $app['image'] ?? null,
            'image_tag'       => $app['image_tag'] ?? null,
            'security_rating' => $app['security_rating'] ?? null,
            'system'          => ($app['slug'] ?? null) === Converter::SLUG,
        ];
    }

    /**
     * App-Daten ohne Bilder (Icon als Base64) und interne Felder
     */
    private static function details(string $slug): array
    {
        $data = AppService::get($slug);
        unset($data['icon_file'], $data['filename']);
        return $data;
    }

    private static function schema(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties === [] ? new \stdClass() : $properties];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        return $schema;
    }
}
