<?php

namespace App\Tools\Archive;

use App\Interfaces\ArchiveInterface;
use RuntimeException;
use ZipArchive;

/**
 * Ein Home-Assistant-App-Repository auf GitHub als Archiv: lädt das ZIP des Repos und blendet dessen
 * Wurzelordner ("<repo>-<branch>/") aus, sodass Pfade wie im Datenverzeichnis aussehen ("<slug>/config.yaml").
 *
 * open() nimmt eine GitHub-URL (https://github.com/<owner>/<repo>, optional mit .git oder /tree/<branch>)
 * oder den Pfad zu einem bereits geladenen ZIP im selben Format.
 */
class GithubRepository extends ZipArchive implements ArchiveInterface
{
    use ArchiveTrait;

    // Repos mit App-Quellen sind klein; das Limit schützt vor versehentlich riesigen Repos
    public const int MAX_DOWNLOAD_BYTES = 50 * 1024 * 1024;
    public const int TIMEOUT_SECONDS = 30;
    private const string URL_PATTERN = '#^https://github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?(?:/tree/([^?\#]+?))?/?$#';

    /** Ersetzt den Download (Tests ohne Netz): fn(string $zipUrl): string */
    public static ?\Closure $downloader = null;

    protected string $tempZip = '';
    protected string $basePath = '';

    public function __destruct()
    {
        if ($this->tempZip !== '' && file_exists($this->tempZip)) {
            @unlink($this->tempZip);
        }
    }

    public static function isGithubUrl(string $url): bool
    {
        return preg_match(self::URL_PATTERN, $url) === 1;
    }

    /**
     * ZIP-Adresse des Repos: Standard-Branch über HEAD.zip, sonst der Branch aus /tree/<branch>.
     */
    public static function zipUrl(string $url): string
    {
        if (preg_match(self::URL_PATTERN, $url, $matches) !== 1) {
            throw new RuntimeException("Not a GitHub repository URL: '$url' (expected https://github.com/<owner>/<repo>)");
        }
        $ref = isset($matches[3]) && $matches[3] !== '' ? 'refs/heads/' . $matches[3] : 'HEAD';
        return "https://github.com/$matches[1]/$matches[2]/archive/$ref.zip";
    }

    public function open(string $filename, ?int $flags = 0): bool|int
    {
        if (str_starts_with($filename, 'https://')) {
            $content = $this->download(self::zipUrl($filename));
            $this->tempZip = tempnam(sys_get_temp_dir(), 'ghrepo_');
            file_put_contents($this->tempZip, $content);
            $filename = $this->tempZip;
        }

        $opened = parent::open($filename, $flags ?? 0);
        if ($opened === true) {
            // GitHub-ZIPs haben immer genau einen Wurzelordner: "<repo>-<branch>/"
            $firstEntry = parent::getNameIndex(0);
            if ($firstEntry !== false && str_contains($firstEntry, '/')) {
                $this->basePath = explode('/', $firstEntry)[0] . '/';
            }
        }
        return $opened;
    }

    /**
     * Lädt das ZIP mit Timeout und Größenlimit.
     */
    protected function download(string $zipUrl): string
    {
        if (self::$downloader !== null) {
            return (self::$downloader)($zipUrl);
        }
        $context = stream_context_create(['http' => [
            'timeout'         => self::TIMEOUT_SECONDS,
            'follow_location' => 1,
            'user_agent'      => 'haos-app-converter',
        ]]);
        $stream = @fopen($zipUrl, 'rb', false, $context);
        if ($stream === false) {
            throw new RuntimeException("Could not download $zipUrl (repository or branch not found?)");
        }
        $content = stream_get_contents($stream, self::MAX_DOWNLOAD_BYTES + 1);
        fclose($stream);
        if ($content === false || $content === '') {
            throw new RuntimeException("Could not download $zipUrl");
        }
        if (strlen($content) > self::MAX_DOWNLOAD_BYTES) {
            throw new RuntimeException(sprintf('The repository archive is larger than %d MB', intdiv(self::MAX_DOWNLOAD_BYTES, 1048576)));
        }
        return $content;
    }

    // Nur eine temporäre Kopie des Repos: Änderungen werden absichtlich nicht gespeichert
    public function flush(): bool
    {
        return true;
    }

    protected function prepareFilename(string $filename): string
    {
        return $this->basePath . ltrim($filename, '/');
    }

    /**
     * Name ohne Wurzelordner; der Wurzelordner selbst ergibt "".
     */
    public function getNameIndex(int $index, int $flags = 0): string|false
    {
        $name = parent::getNameIndex($index, $flags);
        if ($name === false || $this->basePath === '' || !str_starts_with($name, $this->basePath)) {
            return $name;
        }
        return substr($name, strlen($this->basePath));
    }

    public function getFromName(string $name, int $len = 0, ?int $flags = 0): string|false
    {
        return parent::getFromName($this->prepareFilename($name), $len, $flags ?? 0);
    }

    public function locateName(string $name, ?int $flags = 0): int|false
    {
        return parent::locateName($this->prepareFilename($name), $flags ?? 0);
    }

    public function deleteName(string $name): bool
    {
        return parent::deleteName($this->prepareFilename($name));
    }

    public function addFromString(string $name, string $content, int $flags = 0): bool
    {
        return parent::addFromString($this->prepareFilename($name), $content, $flags);
    }

    public function addEmptyDir(string $dirname, int $flags = 0): bool
    {
        return parent::addEmptyDir($this->prepareFilename($dirname), $flags);
    }

    public function getStream(string $name): mixed
    {
        return parent::getStream($this->prepareFilename($name));
    }

    public function statName(string $name, ?int $flags = 0): array|false
    {
        return parent::statName($this->prepareFilename($name), $flags ?? 0);
    }

    public function isDir(string $directory): bool
    {
        return $this->locateName(rtrim($directory, '/') . '/') !== false;
    }

    public function extractTo(string $pathto, array|string|null $files = null): bool
    {
        // Wenn bestimmte Dateien extrahiert werden sollen, müssen wir deren Namen anpassen
        if ($files !== null) {
            if (is_array($files)) {
                $files = array_map(fn($f) => $this->prepareFilename($f), $files);
            } else {
                $files = $this->prepareFilename($files);
            }
        }
        return parent::extractTo($pathto, $files);
    }
}
