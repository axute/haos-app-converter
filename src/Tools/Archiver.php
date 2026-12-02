<?php

namespace App\Tools;

use App\App;
use App\Tools\Archive\ZipFolder;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

class Archiver
{
    public static function zipApp(string $slug): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException("PHP ZipArchive extension is not installed.");
        }

        $app = App::get($slug);
        $appDir = $app->getAppDir();

        if (!is_dir($appDir)) {
            throw new RuntimeException("App directory not found: $appDir");
        }

        $tempDir = App::getDataDir() . '/.cache';
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0777, true);
        }

        $zipFile = $tempDir . '/' . $slug . '.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Could not create zip file: $zipFile");
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($appDir),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $name => $file) {
            // Skip directories (they are added automatically)
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen(realpath($appDir)) + 1);

                $zip->addFile($filePath, $relativePath);
            }
        }

        $zip->close();

        return $zipFile;
    }

    public static function unzip(string $zipFilePath, string $destinationDir): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException("PHP ZipArchive extension is not installed.");
        }

        $zip = new ZipArchive();
        if ($zip->open($zipFilePath) !== true) {
            throw new RuntimeException("Could not open zip file: $zipFilePath");
        }

        if (!is_dir($destinationDir)) {
            mkdir($destinationDir, 0777, true);
        }

        $zip->extractTo($destinationDir);
        $zip->close();
    }

    // Entpackt höchstens so viel: Upload-Limits (upload_max_filesize) gelten nur für das gepackte ZIP,
    // stark komprimierbarer Inhalt würde sonst das Datenverzeichnis füllen. Apps sind meist wenige KB bis MB groß
    public const int MAX_UNPACKED_BYTES = 50 * 1024 * 1024;
    public const int MAX_ENTRIES = 1000;

    public static function checkFiles(string $zipFilePath, int $maxUnpackedBytes = self::MAX_UNPACKED_BYTES, int $maxEntries = self::MAX_ENTRIES, string $slug = 'upload'): ?string
    {
        $zip = new ZipFolder();
        if ($zip->open($zipFilePath) !== true) {
            return "The file is not a valid zip archive";
        }
        $entries = $zip->numFiles;
        if ($entries > $maxEntries) {
            $zip->close();
            return "Too many files in the archive ($entries, at most $maxEntries)";
        }
        $unpackedBytes = 0;
        for ($i = 0; $i < $entries; $i++) {
            $unpackedBytes += $zip->statIndex($i)['size'] ?? 0;
        }
        if ($unpackedBytes > $maxUnpackedBytes) {
            $zip->close();
            return sprintf('The archive unpacks to %.1f MB, at most %d MB are allowed', $unpackedBytes / 1048576, intdiv($maxUnpackedBytes, 1048576));
        }
        $zip->close();
        return self::checkApp($zipFilePath, $slug);
    }

    /**
     * Liest die App direkt aus dem ZIP wie jede andere (config.json wird zu config.yaml, Dockerfile-Parser),
     * ohne zu entpacken. Änderungen, die das Lesen im ZIP macht, werden verworfen.
     */
    private static function checkApp(string $zipFilePath, string $slug): ?string
    {
        $archive = new ZipFolder();
        if ($archive->open($zipFilePath) !== true) {
            return "The file is not a valid zip archive";
        }
        try {
            $app = App::getByZip($slug, $archive);
            if ($app->config->isFile() === false) {
                return "No config.yaml or config.json found!";
            }
            if ($app->config->getData() === []) {
                return "Invalid config content";
            }
            $configImage = $app->config->image;
            if ($configImage !== null) {
                return $configImage !== '' ? null : "Docker Image name empty!";
            }
            if ($app->dockerfile->isFile() === false) {
                return "Dockerimage not found (no Dockerfile, not in config)!";
            }
            // Der Dockerfile-Parser fällt ohne FROM auf alpine zurück – hier zählt, ob es eine FROM-Zeile gibt
            if (preg_match('/^FROM\s+\S/m', (string)$app->dockerfile->loadFile()) !== 1) {
                return "Dockerfile has no FROM line";
            }
            return null;
        } finally {
            $archive->unchangeAll();
            $archive->close();
        }
    }
}
