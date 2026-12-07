<?php

namespace App\Controllers;

use App\File\Repository\RepositoryYaml;
use App\Service\AppService;
use App\Tools\Logger;
use Exception;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class FragmentController extends ControllerAbstract
{

    public static function appList(Request $request, Response $response): Response
    {
        return self::render($response, 'fragments/app-list', [
            'apps'       => AppService::list(),
            'repository' => RepositoryYaml::instance()->getData()
        ]);
    }

    public static function appDetails(Request $request, Response $response, string $slug): Response
    {
        return self::render($response, 'fragments/app-details', [
            'app'  => AppService::get($slug),
            'slug' => $slug
        ]);
    }

    public static function checkUpdate(Request $request, Response $response, string $slug): Response
    {
        try {
            $updateData = AppService::checkUpdate($slug, !empty($request->getQueryParams()['force']));
        } catch (Exception $e) {
            $updateData = ['status' => 'error', 'message' => $e->getMessage()];
        }

        return self::render($response, 'fragments/update-status', [
            'update' => $updateData,
            'slug'   => $slug
        ]);
    }

    public static function logs(Request $request, Response $response): Response
    {
        return self::render($response, 'fragments/logs', [
            'logs' => Logger::getTail(1000)
        ]);
    }
}
