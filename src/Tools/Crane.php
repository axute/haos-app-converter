<?php

namespace App\Tools;

use App\App;
use App\File\App\Defaults\Dockerfile;
use Exception;
use RuntimeException;
use Stringable;

class Crane implements Stringable
{
    public const string CONFIG = 'config';
    public const string TAGS = 'tags';
    public const string MANIFEST = 'manifest';
    // Wie lange Tags aus dem Cache als aktuell gelten, wenn ein Aufrufer ein Höchstalter wünscht (Formular)
    public const int TAGS_MAX_AGE = 6 * 3600;
    public ?string $tagUpdateFix = null;
    public ?string $tagUpdateMinor = null;
    public ?string $tagUpdateMajor = null;
    public ?string $entrypoint = null;
    public ?string $cmd = null;
    public string $image;
    public string $image_tag = 'latest';

    public function __construct(string $fullImage)
    {
        [$this->image, $tag] = ImageReference::split($fullImage);
        if ($tag !== null) {
            $this->image_tag = $tag;
        }
        $this->load();
    }
    public function isValid():bool {
        if(empty($this->image)) {
            return false;
        }
        if(str_contains($this->image, '{')) {
            return false;
        }
        return true;
    }

    public function load(bool $force = false): static
    {
        if($this->isValid())
        {
            $this->getTags($force);
            $this->getEntryPoint(force: $force);
            $this->getCmd(force: $force);
            $this->getPossibleUpdates($force);
        }
        return $this;
    }

    /**
     * @param int|null $maxAge Sekunden: ältere (oder ohne Zeitstempel gespeicherte) Tags werden neu geholt
     */
    public function getTags(bool $force = false, ?int $maxAge = null): array
    {
        if ($force === false && $maxAge !== null) {
            $fetchedAt = $this->getTagsFetchedAt();
            $force = $fetchedAt === null || time() - $fetchedAt > $maxAge;
        }
        $cacheEntry = $this->getCacheEntry(self::TAGS, $force);
        if ($cacheEntry !== null) {
            return $cacheEntry;
        }
        // crane ls verwenden
        $output = $this->run('ls ' . escapeshellarg($this->image));
        if ($output === null) {
            // Beim Auffrischen lieber die zuletzt bekannten Tags als gar keine (Registry kurz nicht erreichbar)
            return $force ? ($this->getCacheEntry(self::TAGS, false) ?? []) : [];
        }
        $tags = explode("\n", trim($output));
        $this->setTagsFetchedAt(time());
        // array_values: Lücken nach dem Filtern würden in JSON zu einem Objekt
        return $this->setCasheEntry(self::TAGS, array_values(array_filter($tags, function ($tag) {
            return !empty($tag) && !str_contains($tag, "error") && !str_contains($tag, "standard_init_linux");
        })));
    }

    /**
     * Wann die Tags dieses Images zuletzt von der Registry geholt wurden (eigene Datei, der Tag-Cache bleibt eine Liste).
     */
    private function getTagsFetchedAt(): ?int
    {
        $path = $this->getCacheFilePath('tags-fetched');
        if (!is_file($path)) {
            return null;
        }
        $fetched = json_decode(file_get_contents($path), true);
        return is_int($fetched[$this->image] ?? null) ? $fetched[$this->image] : null;
    }

    private function setTagsFetchedAt(int $time): void
    {
        $path = $this->getCacheFilePath('tags-fetched');
        $fetched = is_file($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];
        $fetched[$this->image] = $time;
        Converter::writeFileContent($path, json_encode($fetched, JSON_PRETTY_PRINT));
    }

    public function getEnvVars(bool $force = false): array
    {
        try {

            $config = $this->config($force);
        } catch (RuntimeException $e) {
            Logger::error($e->getMessage(), $e);
            return [];
        }
        if (array_key_exists('config', $config) === false || array_key_exists('Env', $config['config']) === false) {
            return [];
        }
        $envVars = [];
        foreach ($config['config']['Env'] as $keyValue) {
            [
                $key,
                $value
            ] = explode('=', $keyValue, 2);
            $envVars[$key] = $value;
        }
        ksort($envVars);
        unset($envVars['PATH']);
        return $envVars;
    }

    /**
     * get all exposed ports (<port:protocol>)
     * @param bool $force
     * @return array<string,string>
     */
    public function getPorts(bool $force = false): array
    {
        try {
            $config = $this->config($force);
        } catch (RuntimeException $e) {
            return [];
        }
        if (array_key_exists('config', $config) === false || array_key_exists('ExposedPorts', $config['config']) === false) {
            return [];
        }
        $ports = [];
        foreach (array_keys($config['config']['ExposedPorts']) as $portProtocol) {
            [
                $port,
                $protocol
            ] = explode('/', $portProtocol, 2);
            $ports[$port] = $protocol;
        }
        return $ports;
    }

    private function getCacheEntry(string $type, bool $force): null|string|array
    {
        if ($force === true) {
            return null;
        }
        $key = match ($type) {
            self::TAGS => $this->image,
            self::CONFIG, self::MANIFEST => $this->__toString(),
        };
        $cacheFilePath = $this->getCacheFilePath($type);
        if (is_file($cacheFilePath)) {
            $json = json_decode(file_get_contents($cacheFilePath), true);
            if (array_key_exists($key, $json)) {
                return $json[$key];
            }
        }
        return null;
    }

    public function __toString(): string
    {
        return $this->image . ':' . $this->image_tag;
    }

    private function getCacheFilePath(string $type): string
    {
        return App::getDataDir() . '/.cache/crane.' . $type . '.json';
    }

    protected function setCasheEntry(string $type, string|array $data): string|array
    {
        $key = match ($type) {
            self::TAGS => $this->image,
            self::CONFIG, self::MANIFEST => $this->__toString(),
        };
        $cacheFilePath = $this->getCacheFilePath($type);
        if (is_file($cacheFilePath)) {
            $json = json_decode(file_get_contents($cacheFilePath), true);
            $json[$key] = $data;
        } else {
            $json = [$key => $data];
        }
        Converter::writeFileContent($cacheFilePath, json_encode($json, JSON_PRETTY_PRINT));
        return $data;
    }

    /**
     * ENTRYPOINT bzw. CMD des Images als Argumentliste, wie Docker sie speichert ("sh", "-c", "a && b").
     * null, wenn nicht gesetzt oder die Image-Konfiguration nicht lesbar ist.
     */
    public function getEntrypointArgs(): ?array
    {
        return $this->getConfigArgs('Entrypoint');
    }

    public function getCmdArgs(): ?array
    {
        return $this->getConfigArgs('Cmd');
    }

    private function getConfigArgs(string $key): ?array
    {
        try {
            $args = $this->config(false)['config'][$key] ?? null;
        } catch (Exception) {
            return null;
        }
        return is_array($args) ? array_map('strval', array_values($args)) : null;
    }

    public function getEntryPoint(?string $default = null, bool $force = false)
    {
        if ($this->entrypoint !== null && $force === false) {
            return $this->entrypoint;
        }
        try {
            $imageConfig = $this->config($force);
            $entrypoint = $imageConfig['config']['Entrypoint'] ?? null;
            if (is_array($entrypoint)) {
                $entrypoint = implode(' ', $entrypoint);
            }
            // Nur den echten Wert merken – der Default gilt für diesen einen Aufruf
            $this->entrypoint = $entrypoint;
            return $this->entrypoint ?? $default;
        } catch (Exception) {
            $this->entrypoint = null;
            return $default;
        }
    }

    private function config(bool $force): array
    {
        $cacheEntry = $this->getCacheEntry(self::CONFIG, $force);
        if ($cacheEntry !== null) {
            return $cacheEntry;
        }
        $output = $this->run('config ' . escapeshellarg($this));
        if ($output === null) {
            throw new RuntimeException("crane config failed for $this");
        }
        $data = json_decode($output, true);
        if (!is_array($data)) {
            throw new RuntimeException("crane config returned no valid JSON for $this: " . json_last_error_msg());
        }
        return $this->setCasheEntry(self::CONFIG, $data);
    }

    public function getCmd(?string $default = null, bool $force = false)
    {
        if ($this->cmd !== null && $force === false) {
            return $this->cmd;
        }
        try {
            $imageConfig = $this->config($force);
            $cmd = $imageConfig['config']['Cmd'] ?? null;
            if (is_array($cmd)) {
                $cmd = implode(' ', $cmd);
            }
            $this->cmd = $cmd;
            return $this->cmd ?? $default;
        } catch (Exception) {
            $this->cmd = null;
            return $default;
        }
    }

    /**
     * Höchster neuerer Tag mit gleichem Schema (v-Präfix, Pre-Release, Build-Metadaten) je Kategorie:
     * fix = gleiche Major/Minor, minor = gleiche Major, major = höhere Major. Die Reihenfolge von crane ls spielt keine Rolle.
     */
    public function getPossibleUpdates(bool $force = false): array
    {
        if (($this->tagUpdateFix !== null || $this->tagUpdateMinor !== null || $this->tagUpdateMajor !== null) && $force === false) {
            return [
                'fix'   => $this->tagUpdateFix,
                'minor' => $this->tagUpdateMinor,
                'major' => $this->tagUpdateMajor
            ];
        }
        $best = ['fix' => null, 'minor' => null, 'major' => null];
        $currentVersion = Version::fromSemverTag($this->image_tag);
        if ($currentVersion !== null) {
            foreach ($this->getTags($force) as $foundTag) {
                if (self::sameSchema($foundTag, $this->image_tag) === false) {
                    continue;
                }
                $foundVersion = Version::fromSemverTag($foundTag);
                if ($foundVersion === null || $foundVersion->isNewerThan($currentVersion) === false) {
                    continue;
                }
                $type = match (true) {
                    $foundVersion->major !== $currentVersion->major => 'major',
                    $foundVersion->minor !== $currentVersion->minor => 'minor',
                    default                                         => 'fix',
                };
                if ($best[$type] === null || $foundVersion->isNewerThan($best[$type][1])) {
                    $best[$type] = [$foundTag, $foundVersion];
                }
            }
        }
        $this->tagUpdateFix = $best['fix'][0] ?? null;
        $this->tagUpdateMinor = $best['minor'][0] ?? null;
        $this->tagUpdateMajor = $best['major'][0] ?? null;
        return [
            'fix'   => $this->tagUpdateFix,
            'minor' => $this->tagUpdateMinor,
            'major' => $this->tagUpdateMajor
        ];
    }

    protected static function sameSchema(string $tag1, string $tag2): bool
    {
        $str_starts_with_V1 = str_starts_with($tag1, 'v');
        $str_starts_with_V2 = str_starts_with($tag2, 'v');
        if ($str_starts_with_V1 !== $str_starts_with_V2) {
            return false;
        }
        $version1 = Version::fromSemverTag($tag1);
        $version2 = Version::fromSemverTag($tag2);
        if ($version1 === null || $version2 === null) {
            return $version1 === $version2;
        }
        if ($version1->buildMetadata !== $version2->buildMetadata) {
            return false;
        }
        if ($version1->preRelease !== $version2->preRelease) {
            return false;
        }
        return true;
    }

    public static function i(string $fullImage): Crane
    {
        return new static($fullImage);
    }

    public function getArchitectures(bool $force = false): array
    {
        $cacheEntry = $this->getCacheEntry(self::MANIFEST, $force);
        if ($cacheEntry !== null) {
            // Ältere Cache-Einträge können noch armv7 & Co. enthalten
            return self::reworkArchitectures(array_values(array_intersect($cacheEntry, Dockerfile::ARCHITECTURES)));
        }
        $output = $this->run('manifest ' . escapeshellarg($this));
        $data = $output !== null ? json_decode($output, true) : null;
        $allowedArchitectures = Dockerfile::ARCHITECTURES;
        if (is_array($data) && array_key_exists('manifests', $data)) {
            $foundArchitectures = [];
            foreach ($data['manifests'] as $manifest) {
                $architecture = $manifest['platform']['architecture'] ?? null;
                $os = $manifest['platform']['os'] ?? null;
                $variant = $manifest['platform']['variant'] ?? null;
                if ($architecture === null || $os !== 'linux') {
                    continue;
                }
                if (in_array($architecture, $allowedArchitectures)) {
                    $foundArchitectures[] = $architecture;
                } else if (in_array($architecture . $variant, $allowedArchitectures)) {
                    $foundArchitectures[] = $architecture . $variant;
                }
            }
            if (count($foundArchitectures)) {
                return $this->setCasheEntry(self::MANIFEST, self::reworkArchitectures($foundArchitectures));
            }
        }

        try {
            $data = $this->config($force);
            if (array_key_exists('architecture', $data) && in_array($data['architecture'], $allowedArchitectures)) {
                return $this->setCasheEntry(self::MANIFEST, self::reworkArchitectures([$data['architecture']]));
            }
            // Image erreichbar, aber keine unterstützte Architektur – das ist ein echtes Ergebnis und darf in den Cache
            return $this->setCasheEntry(self::MANIFEST, []);
        } catch (RuntimeException) {
            // crane-Fehler (Netzwerk, Registry, Rate-Limit) nicht cachen, sonst bleibt das Image dauerhaft ohne Architektur
            return [];
        }
    }

    /**
     * Führt crane aus und liefert null, wenn crane fehlschlägt (Exit-Code ≠ 0) – Fehlerausgaben dürfen nie im Cache landen.
     */
    protected function run(string $arguments): ?string
    {
        exec('crane ' . $arguments . ' 2>&1', $lines, $exitCode);
        if ($exitCode !== 0) {
            Logger::log("crane $arguments failed with exit code $exitCode: " . implode(' ', $lines), 'ERROR');
            return null;
        }
        return implode("\n", $lines);
    }

    protected static function reworkArchitectures(array $architectures): array
    {
        if (in_array('arm64', $architectures, true)) {
            if (in_array('aarch64', $architectures, true) === false) {
                $architectures[] = 'aarch64';
            }
            $key = array_search('arm64', $architectures, true);
            unset($architectures[$key]);
            return array_values($architectures);
        }
        return $architectures;
    }

}