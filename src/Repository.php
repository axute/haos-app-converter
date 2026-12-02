<?php

namespace App;

use App\Interfaces\ArchiveAwareInterface;
use App\Interfaces\ArchiveInterface;
use App\Tools\Archive\ArchiveAwareTrait;
use App\Tools\Archive\DataFolder;
use App\Tools\Archiver;
use App\Tools\Logger;
use App\Tools\Remover;
use Exception;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

class Repository implements ArchiveAwareInterface
{
    use ArchiveAwareTrait;
    public function __construct(?ArchiveInterface $archive = null)
    {
        if($archive === null) {
            $this->archive = new DataFolder();
            if(!is_dir(App::getDataDir())) {
                mkdir(App::getDataDir(), 0777, true);
            }
            $this->archive->open(App::getDataDir());
        } else {
            $this->archive = $archive;
        }
        $this->archive->setRepository(true);
    }

    public function list(): array
    {
        $apps = [];
        for($i = 0; $i< $this->archive->numFiles; $i++ ) {
            $filename = $this->archive->getNameIndex($i);
            // "" ist der Wurzelordner eines Repo-ZIPs
            if($filename === false || trim($filename, '/') === '') {
                continue;
            }
            if($this->archive->isDir($filename)) {
                if(stripos(trim($filename,'/'),'/') === false) {
                    $slug = basename(trim($filename,'/'));
                    if (App::isValidSlug($slug) === false) {
                        continue;
                    }
                    try {
                        $app = App::getByZip($slug, $this->archive);
                        if($app->config->isFile()) {
                            $apps[] = $app->getData();
                        }

                    } catch (Exception $e) {
                        Logger::error($e->getMessage(), $e);
                        continue;
                    }
                }
            }
        }

        // Alphabetisch sortieren nach "name"
        usort($apps, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });
        return $apps;
    }

    /**
     * Name aus der repository.yaml des Archivs, falls vorhanden.
     */
    public function getName(): ?string
    {
        $yaml = $this->archive->getFromName('repository.yaml');
        if ($yaml === false) {
            return null;
        }
        $name = Yaml::parse($yaml)['name'] ?? null;
        return is_string($name) ? $name : null;
    }

    /**
     * Apps im Archiv für die Import-Auswahl. Gibt es den Slug im Datenverzeichnis schon: "exists", dessen Version
     * ("local_version") und ob die lokale Version neuer ist ("local_newer") – Ersetzen wäre dann ein Rückschritt.
     */
    public function preview(): array
    {
        return array_map(static function (array $app): array {
            $exists = is_dir(App::getDataDir() . '/' . $app['slug']);
            $version = $app['version'] ?? null;
            $localVersion = $exists ? App::get($app['slug'])->config->version : null;
            return [
                'slug'          => $app['slug'],
                'name'          => $app['name'] ?? $app['slug'],
                'description'   => $app['description'] ?? '',
                'version'       => $version,
                'image'         => trim(($app['image'] ?? '') . ':' . ($app['image_tag'] ?? ''), ':'),
                'exists'        => $exists,
                'local_version' => $localVersion,
                'local_newer'   => is_string($localVersion) && is_string($version) && version_compare($localVersion, $version, '>'),
            ];
        }, $this->list());
    }

    /**
     * Kopiert die Dateien einer App aus dem Archiv ins Datenverzeichnis. Erst in ein Zwischenverzeichnis,
     * dann wird das Ziel ersetzt – bricht der Import ab, bleibt eine vorhandene App unverändert.
     */
    public function importApp(string $slug, bool $replace = false): void
    {
        App::assertValidSlug($slug);
        if ($this->archive->isDir($slug) === false) {
            throw new RuntimeException("App '$slug' not found in the repository");
        }
        $target = App::getDataDir() . '/' . $slug;
        if (is_dir($target) && $replace === false) {
            throw new RuntimeException("App '$slug' already exists");
        }

        $prefix = $slug . '/';
        $files = [];
        $bytes = 0;
        for ($i = 0; $i < $this->archive->numFiles; $i++) {
            $name = $this->archive->getNameIndex($i);
            if ($name === false || !str_starts_with($name, $prefix) || str_ends_with($name, '/')) {
                continue;
            }
            $relative = substr($name, strlen($prefix));
            if (in_array('..', explode('/', $relative), true)) {
                continue;
            }
            $files[] = $relative;
            $bytes += $this->archive->statIndex($i)['size'] ?? 0;
        }
        if (!in_array('config.yaml', $files, true) && !in_array('config.json', $files, true)) {
            throw new RuntimeException("App '$slug' has no config.yaml");
        }
        if (count($files) > Archiver::MAX_ENTRIES || $bytes > Archiver::MAX_UNPACKED_BYTES) {
            throw new RuntimeException(sprintf("App '%s' is too large (%d files, %.1f MB)", $slug, count($files), $bytes / 1048576));
        }

        $staging = App::getDataDir() . '/.cache/import-' . bin2hex(random_bytes(4));
        try {
            foreach ($files as $relative) {
                $content = $this->archive->getFromName($prefix . $relative);
                if ($content === false) {
                    throw new RuntimeException("Could not read '$prefix$relative' from the repository");
                }
                $path = $staging . '/' . $relative;
                if (!is_dir(dirname($path))) {
                    mkdir(dirname($path), 0777, true);
                }
                file_put_contents($path, $content);
            }
            if (is_dir($target)) {
                Remover::recursiveRmdir($target);
            }
            rename($staging, $target);
        } finally {
            if (is_dir($staging)) {
                Remover::recursiveRmdir($staging);
            }
        }
    }

    public function getArchive(): ArchiveInterface
    {
        return $this->archive;
    }

    public function prepareFilename(string $filename): string
    {
        return $filename;
    }
}
