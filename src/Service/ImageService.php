<?php

namespace App\Service;

use App\Tools\Crane;
use App\Tools\Scripts;

/**
 * Was man über ein Image wissen will – gemeinsam für die Oberfläche (Controller) und den MCP-Server.
 * Ist das Image nicht lesbar, kommen leere Listen bzw. "unknown" zurück statt eines Fehlers.
 */
final class ImageService
{
    /**
     * @return string[] Tags für die Auswahl, sortiert wie sortTags(); ohne bekannte Tags nur "latest"
     */
    public static function tags(string $image): array
    {
        // Ältere Tags als TAGS_MAX_AGE neu holen, sonst zeigt die Auswahl nie neue Versionen
        $tags = Crane::i($image)->getTags(maxAge: Crane::TAGS_MAX_AGE);
        return $tags === [] ? ['latest'] : self::sortTags($tags);
    }

    /**
     * @return array<string, string> Umgebungsvariablen des Images (ohne PATH), nach Name sortiert
     */
    public static function envVars(string $image, string $tag = ''): array
    {
        return Crane::i(self::reference($image, $tag))->getEnvVars();
    }

    /**
     * @return array<string, string> Freigegebene Ports des Images: Port => Protokoll
     */
    public static function ports(string $image, string $tag = ''): array
    {
        return Crane::i(self::reference($image, $tag))->getPorts();
    }

    /**
     * @return string[] Architekturen des Images, die Home Assistant unterstützt (aarch64, amd64)
     */
    public static function architectures(string $image, string $tag = ''): array
    {
        return Crane::i(self::reference($image, $tag))->getArchitectures();
    }

    /**
     * Paketmanager aus dem Cache des Erkennen-Knopfs, ohne die Registry zu fragen; null, wenn unbekannt
     */
    public static function cachedPackageManager(string $image, string $tag = ''): ?string
    {
        return Scripts::getDetectPMCache()[self::reference($image, $tag)] ?? null;
    }

    /**
     * Paketmanager des Images; "unknown", wenn es nicht lesbar war (dann nicht im Cache)
     *
     * @return array{pm: string, cached?: true}
     */
    public static function packageManager(string $image, string $tag = '', bool $force = false): array
    {
        $pm = Scripts::detectPMCached(self::reference($image, $tag), $force, $fromCache);
        if ($pm === null) {
            return ['pm' => 'unknown'];
        }
        return $fromCache ? ['pm' => $pm, 'cached' => true] : ['pm' => $pm];
    }

    /**
     * Reihenfolge für die Tag-Auswahl: latest, dann Versionen (neueste zuerst, "1.2.3" vor "1.2.3-alpine"),
     * dann Datums-Snapshots wie "20261128" (neueste zuerst – sonst stünden sie als riesige Versionsnummer
     * vor "3.24", obwohl sie z. B. bei alpine nur Stände von edge sind), dann benannte Tags wie main oder edge
     * alphabetisch, zuletzt Signatur-/Hash-Tags (sha256-…).
     */
    public static function sortTags(array $tags): array
    {
        $group = static fn(string $tag): int => match (true) {
            $tag === 'latest'                => 0,
            self::isDateTag($tag)            => 2,
            self::tagVersion($tag) !== null  => 1,
            str_starts_with($tag, 'sha256-') => 4,
            default                          => 3,
        };
        usort($tags, static function (string $a, string $b) use ($group): int {
            $order = $group($a) <=> $group($b);
            if ($order !== 0) {
                return $order;
            }
            if ($group($a) === 1) {
                $order = version_compare(self::tagVersion($b), self::tagVersion($a));
                if ($order !== 0) {
                    return $order;
                }
            }
            if ($group($a) === 2) {
                // Gleich lange Ziffernfolgen: der Textvergleich ist der Datumsvergleich
                $order = strcmp($b, $a);
                if ($order !== 0) {
                    return $order;
                }
            }
            return strcasecmp($a, $b);
        });
        return array_values($tags);
    }

    /**
     * Datum als Tag: YYYYMMDD am Anfang, ohne Punkte ("20261128", "20261128-amd64").
     * Kalenderversionen mit Punkt wie "2024.10" sind Versionen.
     */
    private static function isDateTag(string $tag): bool
    {
        return preg_match('/^(19|20)\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])(?![\d.])/', $tag) === 1;
    }

    /**
     * Versionsnummer am Anfang eines Tags ("v1.2.3-alpine" → "1.2.3", "2024.10" → "2024.10"), sonst null.
     */
    private static function tagVersion(string $tag): ?string
    {
        return preg_match('/^v?(\d+(?:\.\d+)*)/', $tag, $matches) === 1 ? $matches[1] : null;
    }

    private static function reference(string $image, string $tag): string
    {
        return $image . ($tag !== '' ? ':' . $tag : '');
    }
}
