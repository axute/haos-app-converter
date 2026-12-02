<?php

namespace App\Tools\Archive;

use App\Interfaces\ArchiveInterface;
use App\Tools\Converter;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class DataFolder implements ArchiveInterface
{
    use ArchiveTrait;

    protected string $directory = '/tmp/';
    protected array $files = [];
    public int $numFiles = 0;

    public function open(string $filename, ?int $flags = 0): bool|int
    {
        if (is_dir($filename)) {
            $this->directory = $filename;
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($filename, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
            $files = [];
            foreach ($iterator as $file) {
                /** @var $file SplFileInfo */
                if ($file->isDir()) {
                    $files[] = $file->getPathname() . '/';
                } else {
                    $files[] = $file->getPathname();
                }
            }
            // Windows liefert Backslashes – Einträge immer relativ und mit "/" ablegen
            $basePath = rtrim(str_replace('\\', '/', $filename), '/') . '/';
            $this->files = array_values(array_map(fn($file) => str_replace($basePath, '', str_replace('\\', '/', $file)), $files));
            $this->numFiles = sizeof($this->files);
            return true;
        }
        return false;
    }

    public function close(): bool
    {
        return true;
    }

    // Schreibt direkt ins Verzeichnis, nichts zu tun
    public function flush(): bool
    {
        return true;
    }

    public function addFile(string $filepath, string $entryname = "", int $start = 0, int $length = 0, int $flags = 0): bool
    {
        if (is_file($filepath)) {
            $targetPath = $this->directory . '/' . (empty($entryname) ? $filepath : $entryname);
            Converter::writeFileContent($targetPath, file_get_contents($filepath));
            return true;
        }
        return false;
    }

    public function extractTo(string $pathto, array|string|null $files = null): bool
    {
        if (is_dir($pathto)) {
            return true;
        }
        return false;
    }

    public function getFromName(string $name, int $len = 0, ?int $flags = 0): string|false
    {
        $str = $this->directory . '/' . $name;
        if (is_file($str)) {
            return file_get_contents($str);
        }
        return false;
    }

    /**
     * Das Verzeichnis ist die Wahrheit: Die Liste aus open() kennt keine Dateien, die danach geschrieben wurden –
     * weder über dieses Objekt noch von außen. Neue Einträge kommen ans Ende, damit vorhandene Indizes gleich bleiben.
     */
    public function locateName(string $name, ?int $flags = 0): int|false
    {
        $path = $this->directory . '/' . $name;
        if (!(is_file($path) || (str_ends_with($name, '/') && is_dir($path)))) {
            return false;
        }
        return $this->index($name);
    }

    /** Index eines vorhandenen Eintrags, neue Einträge werden angehängt */
    private function index(string $name): int
    {
        $key = array_search($name, $this->files, true);
        if ($key === false) {
            $this->files[] = $name;
            $this->numFiles = count($this->files);
            $key = array_key_last($this->files);
        }
        return $key;
    }

    public function deleteName(string $name): bool
    {
        $targetFile = $this->directory . '/' . $name;
        if (is_file($targetFile)) {
            unlink($targetFile);
        }
        $key = array_search($name, $this->files, true);
        if ($key !== false) {
            // Ohne Lücke, sonst passen getNameIndex() und numFiles nicht mehr zusammen
            array_splice($this->files, $key, 1);
            $this->numFiles = count($this->files);
        }
        return true;
    }

    public function addFromString(string $name, string $content, int $flags = 0): bool
    {
        $targetFile = $this->directory . '/' . $name;
        Converter::writeFileContent($targetFile, $content);
        $this->index($name);
        return true;
    }

    public function addEmptyDir(string $dirname, int $flags = 0): bool
    {
        $targetDir = $this->directory . '/' . $dirname . '/';
        if (is_dir($targetDir)) {
            return true;
        }
        mkdir($targetDir, 0777, true);
        return true;
    }

    public function setPassword(string $password): bool
    {
        return true;
    }

    public function getStream(string $name): mixed
    {
        $targetFile = $this->directory . '/' . $name;
        if (is_file($targetFile)) {
            return fopen($targetFile, 'rb');
        }
        return false;
    }

    public function getNameIndex(int $index, int $flags = 0): string|false
    {
        if ($index >= count($this->files)) {
            return false;
        }
        return $this->files[$index];
    }

    public function statName(string $name, ?int $flags = 0): array|false
    {
        $targetFile = $this->directory . '/' . $name;
        if (is_file($targetFile)) {
            return stat($targetFile);
        }
        return false;
    }

    public function statIndex(int $index, int $flags = 0): array|false
    {
        if ($index >= count($this->files)) {
            return false;
        }
        return stat($this->directory . '/' . $this->files[$index]);
    }

    public function getStatusString(): string
    {
        return '';
    }

    public function getExternalAttributesName(string $name, int &$opsys, int &$attr, int $flags = 0): bool
    {
        return true;
    }

    public function setExternalAttributesName(string $name, int $opsys, int $attr, int $flags = 0): bool
    {
        return true;
    }

    public function isDir(string $directory): bool
    {
        return is_dir($this->directory . '/' . $directory);
    }
}