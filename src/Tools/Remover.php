<?php

namespace App\Tools;

use App\App;

class Remover
{
    public static function removeApp(string $slug): void
    {
        // System app cannot be deleted
        if ($slug === Converter::SLUG) {
            throw new \RuntimeException('System app cannot be deleted');
        }

        $appDir =  App::get($slug)->getAppDir();

        if (!is_dir($appDir)) {
            // Ohne Serverpfad: die Meldung geht an die Oberfläche
            throw new \RuntimeException("App '$slug' not found");
        }

        // Nur direkte Unterordner des Datenverzeichnisses dürfen gelöscht werden
        $realAppDir = realpath($appDir);
        $realDataDir = realpath(App::getDataDir());
        if ($realAppDir === false || $realDataDir === false || dirname($realAppDir) !== $realDataDir) {
            throw new \RuntimeException("Refusing to delete app '$slug': it is not inside the data directory");
        }

        // Verzeichnis rekursiv löschen
        self::recursiveRmdir($appDir);
    }
    public static function recursiveRmdir($dir): void
    {
        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    if (is_dir($dir . DIRECTORY_SEPARATOR . $object) && !is_link($dir . "/" . $object)) {
                        self::recursiveRmdir($dir . DIRECTORY_SEPARATOR . $object);
                    } else {
                        unlink($dir . DIRECTORY_SEPARATOR . $object);
                    }
                }
            }
            rmdir($dir);
        }
    }
}