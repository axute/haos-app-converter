<?php

namespace App\Service;

use App\App;
use App\File\App\Defaults\Dockerfile;
use App\File\Repository\RepositoryYaml;
use App\Tools\Converter;
use App\Tools\Crane;
use App\Tools\Remover;
use InvalidArgumentException;
use RuntimeException;

/**
 * Was man mit Apps tun kann – gemeinsam für die Oberfläche (Controller) und den MCP-Server.
 * Fehler kommen als Exceptions mit Meldungen, die man zeigen darf (ohne Serverpfade).
 */
final class AppService
{
    /** Metadaten, die updateMetadata() ändern darf (Schalter in der App-Liste und im Formular) */
    public const array EDITABLE_METADATA = ['version_fixation', 'auto_update'];

    /** Wie lange das Ergebnis von checkUpdate() gilt, ohne force */
    public const int UPDATE_CHECK_MAX_AGE = 21600;

    /**
     * @return array<array<string, mixed>> Alle Apps im Datenverzeichnis, nach Name sortiert
     */
    public static function list(): array
    {
        return App::list();
    }

    /**
     * Gibt es die App (Ordner mit config.yaml)?
     */
    public static function exists(string $slug): bool
    {
        return App::isValidSlug($slug) && App::get($slug)->config->isFile();
    }

    /**
     * @return array<string, mixed> Die App, wie das Formular sie bekommt
     */
    public static function get(string $slug): array
    {
        return App::get($slug)->getData();
    }

    /**
     * App anlegen oder ändern (Daten wie aus dem Formular). Der Slug kommt aus "slug", sonst aus dem Namen.
     */
    public static function save(array $data): App
    {
        $app = App::detectOrCreate($data);
        if ($app === null) {
            throw new InvalidArgumentException('Either slug or name is required');
        }
        $app->update($data)->save();
        RepositoryYaml::instance()->ensureExists();
        return $app;
    }

    /** Einstellungen, die update() direkt ins Formular übernimmt */
    public const array UPDATABLE_FIELDS = [
        'name', 'description', 'long_description', 'url', 'image', 'image_tag', 'startup_script',
        'backup', 'tmpfs', 'hassio_role', 'version_fixation', 'timeout', 'watchdog',
    ];

    /**
     * Einstellungen einer App ändern, alles andere bleibt: aktuelle Formulardaten (AppForm) laden, die Änderungen
     * eintragen und wie die Oberfläche speichern. Neben UPDATABLE_FIELDS:
     * ports ({"8080/tcp": 8080}), environment (feste Variablen, ersetzt alle festen), ingress_port (null schaltet
     * Ingress aus), webui_port, map ([{type, read_only, path}]), features ({host_network: true, …}), privileged ([…]),
     * apparmor (true/false), apparmor_profile (eigenes Profil aus apparmor.txt).
     *
     * @param array<string, mixed> $changes
     */
    public static function update(string $slug, array $changes): App
    {
        if (!self::exists($slug)) {
            throw new InvalidArgumentException("App '$slug' not found");
        }
        $form = AppForm::fromApp($slug, self::get($slug));
        foreach ($changes as $key => $value) {
            match (true) {
                in_array($key, self::UPDATABLE_FIELDS, true) => $form[$key] = $value,
                $key === 'ports'        => $form['ports_data'] = [
                    'ports'        => (array)$value,
                    'descriptions' => array_intersect_key($form['ports_data']['descriptions'], (array)$value),
                ],
                $key === 'environment'  => $form['env_vars'] = [
                    ...array_map(
                        static fn($name, $val) => ['key' => (string)$name, 'value' => (string)$val, 'editable' => false],
                        array_keys((array)$value),
                        array_values((array)$value),
                    ),
                    // Änderbare Variablen (Optionen der App) bleiben
                    ...array_values(array_filter($form['env_vars'], static fn($env) => $env['editable'])),
                ],
                $key === 'ingress_port' => [$form['ingress'], $form['ingress_port']] = [$value !== null, $value],
                $key === 'webui_port'   => $form['webui_port'] = $value,
                $key === 'map'          => $form['map'] = array_map(static fn(array $entry) => [
                    'folder' => $entry['type'] ?? null,
                    'mode'   => ($entry['read_only'] ?? true) ? 'ro' : 'rw',
                    'path'   => $entry['path'] ?? null,
                ], (array)$value),
                $key === 'features'     => $form = self::applyFeatures($form, (array)$value),
                $key === 'privileged'   => $form['privileged'] = array_values((array)$value),
                $key === 'apparmor'     => [$form['apparmor'], $form['apparmor_custom']] = [(bool)$value, false],
                $key === 'apparmor_profile' => [$form['apparmor'], $form['apparmor_custom']] = $value ? [true, true] : [$form['apparmor'], false],
                default                 => throw new InvalidArgumentException("Unknown setting '$key'"),
            };
        }
        if (array_key_exists('image', $changes) && $changes['image'] !== self::get($slug)['image']) {
            // Wie das Formular bei einem anderen Image: Paketmanager neu bestimmen (Cache oder Registry)
            $form['detected_pm'] = '';
        }
        return self::save($form);
    }

    private static function applyFeatures(array $form, array $features): array
    {
        foreach ($features as $flag => $enabled) {
            if (!in_array($flag, AppForm::FEATURE_FLAGS, true)) {
                throw new InvalidArgumentException("Unknown feature '$flag'");
            }
            $form[$flag] = (bool)$enabled;
        }
        return $form;
    }

    /**
     * Schalter der App-Liste speichern; nur EDITABLE_METADATA mit true/false
     *
     * @param array<string, mixed> $data
     * @return array<string, bool> Was gespeichert wurde
     */
    public static function updateMetadata(string $slug, array $data): array
    {
        // Alles andere (z. B. original_cmd) entsteht beim Generieren
        foreach ($data as $key => $value) {
            if (!in_array($key, self::EDITABLE_METADATA, true)) {
                throw new InvalidArgumentException("Metadata '$key' cannot be changed here");
            }
            if (!is_bool($value)) {
                throw new InvalidArgumentException("Metadata '$key' must be true or false");
            }
        }
        $app = App::get($slug);
        foreach ($data as $key => $value) {
            $app->metadataJson->{$key} = $value;
        }
        $app->metadataJson->saveFileContent();
        $app->mergeVersion();
        return $data;
    }

    /**
     * Image-Tag einer App anheben (Update-Badges, "Export Converter"); die Version zählt hoch oder folgt dem Tag
     */
    public static function setImageTag(string $slug, string $tag): App
    {
        if ($slug === '') {
            throw new InvalidArgumentException('Slug should not be empty');
        }
        $app = $slug === Converter::SLUG
            // Der Converter wird bei jedem Export komplett neu beschrieben
            ? App::get($slug)->update(Converter::selfConvert($tag))
            : App::get($slug);
        $app->dockerfile->image_tag = $tag;
        $app->increaseVersion();
        return $app;
    }

    public static function delete(string $slug): void
    {
        if ($slug === Converter::SLUG) {
            throw new ActionNotAllowedException('System app cannot be deleted');
        }
        Remover::removeApp($slug);
    }

    /**
     * Neuere Image-Tags für eine App (Fix, Minor, Major) und die Architekturen des aktuellen Tags.
     * Ergebnis gilt UPDATE_CHECK_MAX_AGE, mit $force wird neu gefragt.
     *
     * @return array<string, mixed> status "success", oder "error" mit message, wenn das Dockerfile kein Image hat
     */
    public static function checkUpdate(string $slug, bool $force = false): array
    {
        $app = App::get($slug);
        $image = $app->dockerfile->image;
        $tag = $app->dockerfile->image_tag;
        if (empty($image)) {
            return ['status' => 'error', 'message' => 'Could not detect image in Dockerfile'];
        }

        $fullImage = $image . ':' . $tag;
        $cacheFile = App::getDataDir() . '/.cache/update_check_' . md5($fullImage) . '.json';
        if (!$force && file_exists($cacheFile) && (time() - filemtime($cacheFile) < self::UPDATE_CHECK_MAX_AGE)) {
            return json_decode(file_get_contents($cacheFile), true);
        }

        $crane = new Crane($fullImage);
        // Eigener Cache abgelaufen (oder force): Tags neu holen – der crane-Tag-Cache selbst läuft nie ab
        $result = [
            'status'      => 'success',
            'slug'        => $slug,
            'image'       => $fullImage,
            'current_tag' => $tag,
            ...$crane->getPossibleUpdates(true),
            'architectures' => array_map(
                static fn(string $arch) => ['name' => $arch, 'lts' => in_array($arch, Dockerfile::ARCHITECTURES_SUPPORTED_LONGTERM)],
                $crane->getArchitectures()
            ),
        ];

        Converter::writeFileContent($cacheFile, json_encode($result));
        return $result;
    }

    /**
     * Pfad der App im Datenverzeichnis, wie ihn die Oberfläche nach dem Speichern zeigt
     */
    public static function path(App $app): string
    {
        $path = realpath($app->getAppDir());
        if ($path === false) {
            throw new RuntimeException("App '{$app->slug}' not found");
        }
        return $path;
    }
}
