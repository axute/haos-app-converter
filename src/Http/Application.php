<?php

namespace App\Http;

use App\App;
use App\Controllers\AppController;
use App\Controllers\ConverterController;
use App\Controllers\FragmentController;
use App\Controllers\ImageController;
use App\Controllers\IndexController;
use App\Controllers\SettingsController;
use App\Mcp\McpServer;
use App\Tools\Converter;
use App\Tools\Logger;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App as SlimApp;
use Slim\Exception\HttpException;
use Slim\Factory\AppFactory;
use Slim\Handlers\Strategies\RequestResponseArgs;
use Slim\Routing\RouteCollectorProxy;
use Throwable;

/**
 * Erzeugt die Slim-App mit Middleware und allen Routen – ohne sie zu starten (public/index.php ruft run() auf,
 * Tests rufen handle() auf).
 */
class Application
{
    public static function create(): SlimApp
    {
        $app = AppFactory::create();

        $app->addRoutingMiddleware();
        // Zuletzt hinzugefügt = läuft zuerst: gesperrte Anfragen erreichen keine Route
        $app->add(new IngressOnlyMiddleware());
        $app->getRouteCollector()->setDefaultInvocationStrategy(new RequestResponseArgs());
        self::addErrorHandling($app);
        self::addRoutes($app);

        return $app;
    }

    /**
     * Nicht abgefangene Fehler: HTTP-Fehler (404, 405, …) mit ihrem Status, alles andere als 500 mit allgemeiner
     * Meldung. Details (Meldung, Datei, Stacktrace) landen im Log – in der Antwort nur mit HAOS_DEBUG=1.
     */
    private static function addErrorHandling(SlimApp $app): void
    {
        $debug = Converter::isDebug();
        $errorMiddleware = $app->addErrorMiddleware($debug, true, true);
        $errorMiddleware->setDefaultErrorHandler(function (ServerRequestInterface $request, Throwable $exception) use ($app, $debug): ResponseInterface {
            $route = "[{$request->getMethod()}]{$request->getUri()->getPath()}";
            if ($exception instanceof HttpException) {
                $status = $exception->getCode();
                $message = "$route: " . $exception->getMessage();
            } else {
                Logger::error("Slim Middleware Caught Exception: $route", $exception);
                $status = 500;
                $message = $debug
                    ? "$route: " . $exception::class . ': ' . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine()
                    : "$route: Internal server error, see the converter log for details";
            }
            $response = $app->getResponseFactory()->createResponse($status);
            $response->getBody()->write(json_encode([
                'status'  => 'error',
                'message' => $message,
            ]));
            return $response->withHeader('Content-Type', 'application/json');
        });
    }

    private static function addRoutes(SlimApp $app): void
    {
        // Hauptseite - Converter Interface
        $app->get('/', [
            IndexController::class,
            'index'
        ]);

        // htmx Fragmente
        $app->group('/fragments', function (RouteCollectorProxy $group) {
            $group->get('/app-list', FragmentController::appList(...));
            $group->get('/app-details/{slug}', FragmentController::appDetails(...));
            $group->get('/check-update/{slug}', FragmentController::checkUpdate(...));
            $group->get('/logs', FragmentController::logs(...));
        });

        $app->group('/apps', function (RouteCollectorProxy $group) {
            $group->get('/list', AppController::list(...));
            $group->get('/{slug}/icon.png', function ($request, $response, string $slug) {
                if (App::isValidSlug($slug) === false) {
                    return $response->withStatus(404);
                }
                $iconFile = App::getDataDir() . '/' . $slug . '/icon.png';
                if (file_exists($iconFile)) {
                    $response->getBody()->write(file_get_contents($iconFile));
                    return $response->withHeader('Content-Type', 'image/png');
                }
                return $response->withStatus(404);
            });
            $group->get('/{slug}', AppController::get(...));
            $group->delete('/{slug}', AppController::delete(...));
            $group->post('/generate', AppController::generate(...));
            $group->post('/upload', AppController::upload(...));
            $group->post('/import/preview', AppController::importPreview(...));
            $group->post('/import', AppController::import(...));
            $group->get('/{slug}/download', AppController::download(...));
            $group->get('/{slug}/convert/{tag}', AppController::convert(...));
            $group->post('/{slug}/metadata', AppController::updateMetadata(...));
        });

        $app->get('/logo.png', function ($request, $response) {
            $logoFile = __DIR__ . '/../../icon.png';
            if (file_exists($logoFile)) {
                $response->getBody()->write(file_get_contents($logoFile));
                return $response->withHeader('Content-Type', 'image/png');
            }
            return $response->withStatus(404);
        });

        $app->group('/converter', function (RouteCollectorProxy $group) {
            $group->get('/tags', ConverterController::getTags(...));
        });

        $app->group('/image', function (RouteCollectorProxy $group) {
            $group->get('/{image:.+}/tags', ImageController::getImageTags(...));
            $group->get('/{image:.+}/env-vars/{tag}', ImageController::getImageEnvVars(...));
            $group->get('/{image:.+}/ports/{tag}', ImageController::getImagePorts(...));
            $group->get('/{image:.+}/pm/{tag}', ImageController::detectPackageManager(...));
        });

        $app->get('/bashio-versions', AppController::getBashioVersions(...));

        // Repository Einstellungen
        $app->get('/settings', SettingsController::get(...));
        $app->post('/settings', SettingsController::update(...));

        // MCP-Server (Streamable HTTP): POST für JSON-RPC, GET/DELETE beantwortet das SDK selbst
        $app->map(['GET', 'POST', 'DELETE', 'OPTIONS'], '/mcp', fn(ServerRequestInterface $request) => McpServer::handle($request));
    }
}
