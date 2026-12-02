<?php

namespace App\Tools;

use App\App;

class Scripts
{
    const string CACHE_DIR = '.cache';
    const string PM_CACHE_JSON = 'pm_cache.json';

    /**
     * Paketmanager des Images (apk, apt, …, "none" oder "unknown", wenn keiner gefunden wurde).
     * null, wenn das Image nicht gelesen werden konnte – das Ergebnis darf dann nicht in den Cache.
     */
    public static function detectPM(string $image): ?string
    {
        $helperScript = __DIR__ . '/../../helper/detect_pm.sh';
        exec('bash ' . escapeshellarg($helperScript) . ' ' . escapeshellarg($image) . ' 2>/dev/null', $lines, $exitCode);
        $pm = trim(implode("\n", $lines));
        if ($exitCode !== 0 || $pm === '') {
            Logger::log("Package manager detection failed for $image (exit code $exitCode)", 'ERROR');
            return null;
        }
        return $pm;
    }

    public static function getDetectPMCache(): array
    {
        $cacheFile = self::getCacheDir() . '/' . self::PM_CACHE_JSON;
        if (file_exists($cacheFile)) {
            return json_decode(file_get_contents($cacheFile), true) ?: [];
        }
        return [];
    }

    public static function getCacheDir(): string
    {
        // Caching
        $cacheDir = App::getDataDir() . '/' . self::CACHE_DIR;
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0777, true);
        }
        return $cacheDir;
    }

    public static function setDetectPmCache(array $cache): bool
    {
        $cacheFile = self::getCacheDir() . '/' . self::PM_CACHE_JSON;
        return file_put_contents($cacheFile, json_encode($cache, JSON_PRETTY_PRINT)) !== false;
    }
}