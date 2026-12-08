<?php

namespace App;

use App\File\App\AppArmorTxt;
use App\File\App\Config;
use App\File\App\ConfigJson;
use App\File\App\ConfigYaml;
use App\File\App\Dockerfile;
use App\File\App\IconPng;
use App\File\App\LogoPng;
use App\File\App\MetadataJson;
use App\File\App\OriginalCmd;
use App\File\App\OriginalEntrypoint;
use App\File\App\ReadmeMd;
use App\File\App\RunSh;
use App\File\App\StartSh;
use App\File\FileAbstract;
use App\Interfaces\ArchiveAwareInterface;
use App\Interfaces\ArchiveInterface;
use App\Tools\Archive\ArchiveAwareTrait;
use App\Tools\Archive\ZipFolder;
use App\Tools\Webform;
use Cocur\Slugify\Slugify;
use Exception;
use InvalidArgumentException;

class App implements ArchiveAwareInterface
{
    use ArchiveAwareTrait;

    // Zeichen, die Home Assistant in App-Slugs erlaubt (z.B. "stirling-pdf", "IT-Tools")
    public const string SLUG_PATTERN = '/^[A-Za-z0-9._-]+$/D';

    public readonly Dockerfile $dockerfile;
    public readonly Config $config;
    public readonly MetadataJson $metadataJson;
    public readonly IconPng $iconPng;
    public readonly LogoPng $logoPng;
    public readonly RunSh $runSh;
    public readonly StartSh $startSh;
    public readonly OriginalCmd $originalCmd;
    public readonly OriginalEntrypoint $originalEntrypoint;
    public readonly ReadmeMd $readmeMd;
    public readonly AppArmorTxt $appArmorTxt;

    private function __construct(public string $slug, ?ArchiveInterface $archive = null)
    {
        self::assertValidSlug($slug);
        if ($archive === null) {
            $archive = (new Repository())->getArchive();
        }
        $this->archive = $archive;
        $configJson = new ConfigJson($this);
        $configYaml = new ConfigYaml($this);
        if ($configYaml->isFile() === true && $configJson->isFile() === true) {
            $configJson->clearFile();
        } else if ($configJson->isFile() === true) {
            $configYaml->setData($configJson->getData())->saveFileContent();
            $configJson->clearFile();
        }
        $configYaml->slug = $this->slug;
        $this->config = $configYaml;
        $this->dockerfile = new Dockerfile($this);
        $this->iconPng = new IconPng($this);
        $this->logoPng = new LogoPng($this);
        $this->metadataJson = new MetadataJson($this);
        $this->originalCmd = new OriginalCmd($this);
        $this->originalEntrypoint = new OriginalEntrypoint($this);
        $this->readmeMd = new ReadmeMd($this);
        $this->appArmorTxt = new AppArmorTxt($this);
        $this->runSh = new RunSh($this);
        $this->startSh = new StartSh($this);

        // Frühere Converter-Versionen schrieben einen Profilnamen in "apparmor" – für den Supervisor ungültig, die App
        // verschwindet. Beim nächsten Speichern: eigenes Profil in metadata.json, "apparmor" fällt weg
        if (is_string($this->config->apparmor) && $this->config->apparmor !== '') {
            $this->metadataJson->apparmor_profile = true;
        }
    }
    public static function list(): array
    {
        $apps = [];
        $dataDir = self::getDataDir();
        if (is_dir($dataDir)) {
            $dirs = array_filter(glob($dataDir . '/*'), 'is_dir');
            foreach ($dirs as $dir) {
                $slug = basename($dir);
                // Wie Repository::list(): nur Ordner mit config.yaml sind Apps (Home Assistant sieht es genauso)
                if (self::isValidSlug($slug) === false) {
                    continue;
                }
                try {
                    $app = App::get($slug);
                    if ($app->config->isFile()) {
                        $apps[] = $app->getData();
                    }
                } catch (Exception) {
                    continue;
                }
            }
        }

        // Alphabetisch sortieren nach "name"
        usort($apps, function ($a, $b) {
            // "name" ist Pflicht für Home Assistant, kann in einer unfertigen config.yaml aber fehlen
            return strcasecmp($a['name'] ?? $a['slug'] ?? '', $b['name'] ?? $b['slug'] ?? '');
        });
        return $apps;
    }

    public static function getDataDir(): string
    {
        static $dir = null;
        if ($dir === null) {
            $dir = str_replace('\\', '/', getenv('CONVERTER_DATA_DIR') ?: __DIR__ . '/../data');
        }
        return $dir;
    }

    public static function isValidSlug(string $slug): bool
    {
        // "." und ".." würden aus dem Datenverzeichnis herausführen
        return $slug !== '.' && $slug !== '..' && preg_match(self::SLUG_PATTERN, $slug) === 1;
    }

    public static function assertValidSlug(string $slug): void
    {
        if (self::isValidSlug($slug) === false) {
            throw new InvalidArgumentException("Invalid slug '$slug'");
        }
    }

    public static function detectOrCreate(array $data): ?App
    {
        $slug = self::detectSlug($data);
        return $slug !== null ? self::get($slug) : null;
    }

    public static function detectSlug(array $data): ?string
    {
        if (array_key_exists('slug', $data) && !empty($data['slug'])) {
            return $data['slug'];
        }
        if (array_key_exists('name', $data) && !empty($data['name'])) {
            return (self::getSlugify())->slugify($data['name']);
        }
        return null;
    }

    public static function getSlugify(): Slugify
    {
        return new Slugify([
            'separator' => '_',
            'rulesets'  => [
                'default',
                'german'
            ]
        ]);
    }

    public static function get(string $slug)
    {
        static $instances = [];
        if (array_key_exists($slug, $instances) === false) {
            $instances[$slug] = new App($slug);
        }
        return $instances[$slug];
    }


    /**
     * App direkt in einer ZIP-Datei lesen und ändern, ohne sie zu entpacken. Die Dateien liegen im ZIP auf oberster
     * Ebene (wie bei Download und Upload), der Slug ist der Dateiname ohne .zip. save() schreibt ins ZIP zurück.
     */
    public static function getByZipFilePath(string $zipFilePath): ?App
    {
        $zipArchive = new ZipFolder();
        if ($zipArchive->open($zipFilePath) !== true) {
            return null;
        }
        return App::getByZip(pathinfo($zipFilePath, PATHINFO_FILENAME), $zipArchive);
    }

    public static function getByZip(string $slug, ArchiveInterface $zipArchiveWrapper): App
    {
        return new App($slug, $zipArchiveWrapper);
    }


    public function increaseVersion(): static
    {
        $currentVersion = $this->config->version;
        if($this->metadataJson->version_fixation === true) {
            return $this->mergeVersion();
        }
        if ($currentVersion === null) {
            // Ohne Version nichts hochzählen, aber z. B. den neuen Image-Tag aus convert trotzdem speichern
            return $this->save();
        }
        // Version hochzählen
        $parts = explode('.', $currentVersion);
        if (count($parts) === 3) {
            $parts[2]++;
            $this->config->version = implode('.', $parts);
        } else {
            $this->config->version = $currentVersion . '.1';
        }

        return $this->save();
    }

    public function mergeVersion(): static
    {
        $versionFixation = $this->metadataJson->version_fixation;
        if ($versionFixation !== true) {
            return $this;
        }
        $this->config->setVersionFromTag($this->dockerfile->image_tag);
        $this->save();
        return $this;
    }

    public function getAppDir(): string
    {
        return App::getDataDir() . '/' . $this->slug;
    }

    public function update(array $data): static
    {
        $webform = new Webform($data);
        array_map(fn(FileAbstract $app) => $app->updateFromWebUi($webform), $this->getFiles());
        return $this;
    }

    /**
     * @return array<FileAbstract>
     */
    protected function getFiles(): array
    {
        return [
            $this->config,
            $this->appArmorTxt,
            $this->dockerfile,
            $this->iconPng,
            $this->logoPng,
            $this->metadataJson,
            $this->originalCmd,
            $this->originalEntrypoint,
            $this->readmeMd,
            $this->runSh,
            $this->startSh
        ];
    }

    public function save(): static
    {
        array_map(fn(FileAbstract $file) => $file->saveFileContent(), $this->getFiles());
        // Bei einem ZIP landen die Änderungen erst damit in der Datei
        $this->archive->flush();
        return $this;
    }

    public function getData(): array
    {
        return self::merge(...array_map(fn(FileAbstract $file) => $file->getForWebUi(), $this->getFiles()));
    }

    protected static function merge(array $data, array ...$datas): array
    {
        foreach ($datas as $overwrite) {
            foreach ($overwrite as $key => $value) {
                $data[$key] = $value;
            }
        }
        return $data;
    }

    public function prepareFilename(string $filename): string
    {
        if ($this->getArchive()->isRepository()) {
            return $this->slug . '/' . $filename;
        }
        return $filename;
    }

}