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

    /**
     * Argumente für /bin/sh: jedes in einfachen Anführungszeichen, ' als '\''. run.sh baut daraus mit
     * eval "set -- …" genau diese Argumente wieder auf (Leerzeichen, &&, * bleiben erhalten).
     */
    public static function shellQuote(array $args): string
    {
        return implode(' ', array_map(static fn($arg): string => "'" . str_replace("'", "'\\''", (string)$arg) . "'", $args));
    }

    /**
     * Gegenstück zu shellQuote(): die Argumente aus "'a' 'b c'", oder null, wenn der Text nicht in dieser Form ist
     * (z. B. das ältere Format, nur mit Leerzeichen verbunden).
     */
    public static function shellUnquote(string $quoted): ?array
    {
        $args = [];
        $length = strlen($quoted);
        $i = 0;
        while ($i < $length) {
            if ($quoted[$i] === ' ' || $quoted[$i] === "\n") {
                $i++;
                continue;
            }
            if ($quoted[$i] !== "'") {
                return null;
            }
            // Ein Argument: '…', bei einem ' im Text als '…'\''…' fortgesetzt
            $arg = '';
            while (true) {
                $end = strpos($quoted, "'", $i + 1);
                if ($end === false) {
                    return null;
                }
                $arg .= substr($quoted, $i + 1, $end - $i - 1);
                $i = $end + 1;
                if (substr($quoted, $i, 3) !== "\\''") {
                    break;
                }
                $arg .= "'";
                $i += 2;
            }
            if ($i < $length && $quoted[$i] !== ' ' && $quoted[$i] !== "\n") {
                return null;
            }
            $args[] = $arg;
        }
        return $args;
    }

    /**
     * detectPM() mit Cache (pm_cache.json, ein Eintrag pro image:tag) – für den Erkennen-Knopf und das Speichern.
     * Nur erfolgreiche Erkennungen kommen in den Cache; $force übergeht ihn (z. B. für früher gespeicherte Fehlschläge).
     *
     * @param bool|null $fromCache wird true, wenn das Ergebnis aus dem Cache kommt
     */
    public static function detectPMCached(string $image, bool $force = false, ?bool &$fromCache = null): ?string
    {
        $cache = self::getDetectPMCache();
        $fromCache = !$force && isset($cache[$image]);
        if ($fromCache) {
            return $cache[$image];
        }
        $pm = self::detectPM($image);
        if ($pm !== null) {
            // Neu einlesen: zwischendurch kann eine andere Anfrage den Cache geschrieben haben
            self::setDetectPmCache([$image => $pm] + self::getDetectPMCache());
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