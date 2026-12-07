<?php

namespace App\Controllers;

use App\Service\ImageService;
use Exception;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class ImageController extends ControllerAbstract
{
    public static function getImageTags(Request $request, Response $response, string $image = ''): Response
    {
        if (empty($image)) {
            return self::success($response);
        }
        return self::success($response, ImageService::tags($image));
    }

    public static function getImageEnvVars(Request $request, Response $response, string $image = '', string $tag = ''): Response
    {
        try {
            return self::success($response, ImageService::envVars($image, $tag));
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function getImagePorts(Request $request, Response $response, string $image = '', string $tag = ''): Response
    {
        try {
            return self::success($response, ImageService::ports($image, $tag));
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function detectPackageManager(Request $request, Response $response, string $image = '', string $tag = ''): Response
    {
        if (empty($image)) {
            return self::success($response, ['pm' => 'unknown']);
        }
        // force=1 (Button "erneut erkennen") übergeht den Cache, z. B. für früher gespeicherte Fehlschläge
        $force = !empty($request->getQueryParams()['force']);
        return self::success($response, ImageService::packageManager($image, $tag, $force));
    }
}
