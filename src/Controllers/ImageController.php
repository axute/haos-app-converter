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
     * dann benannte Tags wie main oder edge alphabetisch, zuletzt Signatur-/Hash-Tags (sha256-…).
     */
    public static function sortTags(array $tags): array
    {
        $group = static fn(string $tag): int => match (true) {
            $tag === 'latest'                => 0,
            self::tagVersion($tag) !== null  => 1,
            str_starts_with($tag, 'sha256-') => 3,
            default                          => 2,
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
            return strcasecmp($a, $b);
        });
        return array_values($tags);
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
        $cache = Scripts::getDetectPMCache();
        // force=1 (Button "erneut erkennen") übergeht den Cache, z. B. für früher gespeicherte Fehlschläge
        $force = !empty($request->getQueryParams()['force']);

        if (!$force && isset($cache[$fullImage])) {
            return self::success($response, [
                'pm'     => $cache[$fullImage],
                'cached' => true
            ]);
        }

        $pm = Scripts::detectPM($fullImage);
        if ($pm === null) {
            // Image nicht lesbar: "unknown" anzeigen, aber nicht merken, damit der nächste Versuch neu erkennt
            return self::success($response, ['pm' => 'unknown']);
        }
        $cache[$fullImage] = $pm;
        Scripts::setDetectPmCache($cache);
        return self::success($response, ['pm' => $pm]);
    }
}