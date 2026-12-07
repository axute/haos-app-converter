<?php

namespace App\Controllers;

use App\Tools\Crane;
use App\Tools\Scripts;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class ImageController extends ControllerAbstract
{

    public static function getImageTags(Request $request, Response $response, string $image = ''): Response
    {

        if (empty($image)) {
            return self::success($response);
        }
        // Ältere Tags als TAGS_MAX_AGE neu holen, sonst zeigt die Auswahl nie neue Versionen
        $tags = Crane::i($image)->getTags(maxAge: Crane::TAGS_MAX_AGE);

        if (empty($tags)) {
            return self::success($response, ['latest']);
        }

        return self::success($response, self::sortTags($tags));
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

    public static function getImageEnvVars(Request $request, Response $response, string $image = '', string $tag = ''): Response
    {
        $fullImage = $image . ($tag ? ':' . $tag : '');
        try {
            $envVars = Crane::i($fullImage)->getEnvVars();
            return self::success($response, $envVars);
        } catch (\Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function getImagePorts(Request $request, Response $response, string $image = '', string $tag = ''): Response
    {
        $fullImage = $image . ($tag ? ':' . $tag : '');
        try {
            $ports = Crane::i($fullImage)->getPorts();
            return self::success($response, $ports);
        } catch (\Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function detectPackageManager(Request $request, Response $response, string $image = '', string $tag = ''): Response
    {

        if (empty($image)) {
            return self::success($response, ['pm' => 'unknown']);
        }

        $fullImage = $image . ($tag ? ':' . $tag : '');
        // force=1 (Button "erneut erkennen") übergeht den Cache, z. B. für früher gespeicherte Fehlschläge
        $force = !empty($request->getQueryParams()['force']);

        $pm = Scripts::detectPMCached($fullImage, $force, $fromCache);
        if ($pm === null) {
            // Image nicht lesbar: "unknown" anzeigen; nicht gemerkt, damit der nächste Versuch neu erkennt
            return self::success($response, ['pm' => 'unknown']);
        }
        if ($fromCache) {
            return self::success($response, ['pm' => $pm, 'cached' => true]);
        }
        return self::success($response, ['pm' => $pm]);
    }
}