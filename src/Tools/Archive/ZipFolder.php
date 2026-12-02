<?php

namespace App\Tools\Archive;

use App\Interfaces\ArchiveInterface;
use ZipArchive;

/**
 * Wrapper für ZipArchive, um ZipArchiveInterface zu implementieren.
 *
 * Dies ermöglicht das Testen von Code, der mit ZIP-Dateien arbeitet.
 */
class ZipFolder extends ZipArchive implements ArchiveInterface
{
    use ArchiveTrait;

    // Die meisten Methoden werden automatisch von ZipArchive geerbt.
    // Falls ZipArchive in Zukunft signifikante Änderungen hat, kann hier angepasst werden.

    private string $path = '';

    public function open(string $filename, ?int $flags = 0): bool|int
    {
        $opened = parent::open($filename, $flags ?? 0);
        if ($opened === true) {
            $this->path = $filename;
        }
        return $opened;
    }

    /**
     * ZipArchive schreibt Änderungen erst beim Schließen: schließen und dieselbe Datei wieder öffnen.
     */
    public function flush(): bool
    {
        if ($this->path === '') {
            return true;
        }
        return $this->close() && parent::open($this->path) === true;
    }

    public function getFromName(string $name, int $len = 0, ?int $flags = 0): string|false
    {
        return parent::getFromName($name, $len, $flags ?? 0);
    }

    public function locateName(string $name, ?int $flags = 0): int|false
    {
        return parent::locateName($name, $flags ?? 0);
    }

    public function statName(string $name, ?int $flags = 0): array|false
    {
        return parent::statName($name, $flags ?? 0);
    }

    public function getStream(string $name): mixed
    {
        return parent::getStream($name);
    }

    /**
     * Auch ohne eigenen Ordner-Eintrag: ZIPs aus dem Download (Archiver::zipApp) enthalten nur Dateien.
     */
    public function isDir(string $directory): bool
    {
        $prefix = rtrim($directory, '/') . '/';
        for ($i = 0; $i < $this->numFiles; $i++) {
            if (str_starts_with((string)$this->getNameIndex($i), $prefix)) {
                return true;
            }
        }
        return false;
    }
}
