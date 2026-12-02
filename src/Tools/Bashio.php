<?php

namespace App\Tools;

use App\App;
use Closure;

class Bashio
{
    const string REPOSITORY_RELEASES = 'https://api.github.com/repos/hassio-addons/bashio/releases';

    /** Version, die eine App ohne Auswahl bekommt (HAOS_CONVERTER_BASHIO_VERSION) */
    const string DEFAULT_VERSION = '0.17.5';

    const int CACHE_MAX_AGE = 86400;

    /** Antwort der GitHub-API abrufen; Tests setzen hier eine eigene Funktion ein, statt ins Netz zu gehen */
    public static ?Closure $fetcher = null;

    /**
     * Veröffentlichte bashio-Versionen, neueste zuerst (Reihenfolge der GitHub-API).
     *
     * Der Cache gilt einen Tag. Ist GitHub nicht erreichbar, bleibt der alte Cache in Gebrauch,
     * ohne Cache die Standardversion.
     */
    public static function getVersions(): array
    {
        $cacheFile = App::getDataDir() . '/.cache/bashio_versions.json';
        $cached = is_file($cacheFile) ? json_decode((string)file_get_contents($cacheFile), true) : null;
        $cached = is_array($cached) ? array_values(array_filter($cached, 'is_string')) : [];

        if ($cached !== [] && time() - filemtime($cacheFile) < self::CACHE_MAX_AGE) {
            return $cached;
        }

        $versions = self::fetch();
        if ($versions !== []) {
            Converter::writeFileContent($cacheFile, json_encode($versions));
            return $versions;
        }
        return $cached !== [] ? $cached : [self::DEFAULT_VERSION];
    }

    /**
     * @return string[] Versionen ohne "v", leer bei Fehlern
     */
    private static function fetch(): array
    {
        if (self::$fetcher !== null) {
            $json = (self::$fetcher)(self::REPOSITORY_RELEASES);
        } else {
            $context = stream_context_create([
                'http' => [
                    'method'  => 'GET',
                    'header'  => "User-Agent: PHP\r\n",
                    'timeout' => 5,
                ],
            ]);
            $json = @file_get_contents(self::REPOSITORY_RELEASES, false, $context);
        }
        $releases = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($releases) || !array_is_list($releases)) {
            // z. B. {"message": "API rate limit exceeded"}
            Logger::log('Could not read the bashio releases from GitHub', 'WARNING');
            return [];
        }
        $versions = [];
        foreach ($releases as $release) {
            if (is_string($release['tag_name'] ?? null)) {
                $versions[] = ltrim($release['tag_name'], 'v');
            }
        }
        return $versions;
    }
}
