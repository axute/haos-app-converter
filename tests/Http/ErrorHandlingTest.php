<?php

namespace Tests\Http;

use App\App;
use App\Http\Application;
use Error;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\App as SlimApp;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Antworten bei nicht abgefangenen Fehlern: keine internen Details (Dateipfade, Klassen, Stacktrace) nach außen,
 * außer mit HAOS_DEBUG=1. Fachliche Meldungen der Controller bleiben sichtbar.
 */
class ErrorHandlingTest extends TestCase
{
    private const string SECRET = 'called in /var/www/html/src/Secret.php on line 42';

    protected function tearDown(): void
    {
        putenv('HAOS_DEBUG');
    }

    private static function appWithFailingRoute(): SlimApp
    {
        $app = Application::create();
        $app->get('/test/fail', function () {
            throw new Error('Argument #1 must be of type array, string given, ' . self::SECRET);
        });
        return $app;
    }

    private static function request(SlimApp $app, string $method, string $path): ResponseInterface
    {
        return $app->handle((new ServerRequestFactory())->createServerRequest($method, $path));
    }

    private static function json(ResponseInterface $response): array
    {
        return json_decode((string)$response->getBody(), true);
    }

    public function testInternalErrorHidesDetails(): void
    {
        $response = self::request(self::appWithFailingRoute(), 'GET', '/test/fail');
        $body = self::json($response);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame('error', $body['status']);
        $this->assertSame('[GET]/test/fail: Internal server error, see the converter log for details', $body['message']);
        $this->assertStringNotContainsString('/var/www', (string)$response->getBody());
        $this->assertStringNotContainsString('Error', $body['message']);
    }

    public function testInternalErrorDetailsAreLogged(): void
    {
        self::request(self::appWithFailingRoute(), 'GET', '/test/fail');

        $log = file_get_contents(App::getDataDir() . '/.cache/app.log');
        $this->assertStringContainsString('Slim Middleware Caught Exception: [GET]/test/fail', $log);
        $this->assertStringContainsString(self::SECRET, $log);
        $this->assertStringContainsString('Stacktrace', $log);
    }

    public function testDebugModeShowsDetails(): void
    {
        putenv('HAOS_DEBUG=1');

        $body = self::json(self::request(self::appWithFailingRoute(), 'GET', '/test/fail'));

        $this->assertStringContainsString('Error: Argument #1 must be of type array', $body['message']);
        $this->assertStringContainsString(self::SECRET, $body['message']);
        $this->assertStringContainsString('ErrorHandlingTest.php:', $body['message']);
    }

    public function testUnknownRouteIs404(): void
    {
        $response = self::request(Application::create(), 'GET', '/does-not-exist');

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('[GET]/does-not-exist: Not found.', self::json($response)['message']);
    }

    public function testWrongMethodIs405(): void
    {
        $response = self::request(Application::create(), 'PUT', '/settings');

        $this->assertSame(405, $response->getStatusCode());
        $this->assertSame('[PUT]/settings: Method not allowed. Must be one of: GET, POST', self::json($response)['message']);
    }

    public function testControllerMessagesStayVisible(): void
    {
        // Fachliche Fehler fangen die Controller selbst ab – die Meldung braucht die Oberfläche
        $response = self::request(Application::create(), 'GET', '/apps/%2E%2E');

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame("Invalid slug '..'", self::json($response)['message']);
    }

    public function testInvalidMapPathIsShownToTheUser(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/apps/generate')
            ->withHeader('Content-Type', 'application/json');
        $request->getBody()->write(json_encode([
            'name'  => 'Root Path',
            'image' => 'example/plain',
            'map'   => [['folder' => 'share', 'mode' => 'rw', 'path' => '/']],
        ]));

        $response = Application::create()->handle($request);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame("Folder mapping 'share': path '/' is not allowed", self::json($response)['message']);
        $this->assertFileDoesNotExist(App::getDataDir() . '/root_path/config.yaml');
    }

    public function testRegularRouteStillWorks(): void
    {
        $response = self::request(Application::create(), 'GET', '/settings');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertArrayHasKey('map_type_names', self::json($response));
    }

    public function testLogoAndAppIconRoutesFindTheirFiles(): void
    {
        // Beide Routen bauen Pfade selbst – seit dem Umzug aus public/index.php relativ zu src/Http
        $logo = self::request(Application::create(), 'GET', '/logo.png');
        $this->assertSame(200, $logo->getStatusCode());
        $this->assertSame(file_get_contents(__DIR__ . '/../../icon.png'), (string)$logo->getBody());

        $dir = App::getDataDir() . '/icon_route';
        mkdir($dir);
        file_put_contents($dir . '/icon.png', 'png-bytes');
        $icon = self::request(Application::create(), 'GET', '/apps/icon_route/icon.png');
        $this->assertSame(200, $icon->getStatusCode());
        $this->assertSame('png-bytes', (string)$icon->getBody());
    }
}
