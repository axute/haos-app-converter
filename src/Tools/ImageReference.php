<?php

namespace App\Tools;

class ImageReference
{
    /**
     * Zerlegt eine Image-Referenz in Name und Tag.
     *
     * Der Tag steht nach dem letzten ":" – aber nur, wenn danach kein "/" mehr folgt. So bleibt der Port
     * einer Registry ("registry:5000/app") Teil des Namens.
     *
     * @return array{0: string, 1: ?string} [Name, Tag oder null]
     */
    public static function split(string $reference): array
    {
        $colon = strrpos($reference, ':');
        $slash = strrpos($reference, '/');
        if ($colon === false || ($slash !== false && $colon < $slash)) {
            return [$reference, null];
        }
        return [substr($reference, 0, $colon), substr($reference, $colon + 1)];
    }
}
