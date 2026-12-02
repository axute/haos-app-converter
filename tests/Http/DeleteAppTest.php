<?php

namespace Tests\Http;

use App\App;
use App\Http\Application;
use App\Tools\Converter;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\AppTestCase;

/**
 * App löschen (DELETE /apps/{slug}).
 */
class DeleteAppTest extends AppTestCase
{
    private static function delete(string $slug): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('DELETE', '/apps/' . rawurlencode($slug));
        return Application::create()->handle($request);
    }

    private static function json(ResponseInterface $response): array
    {
        return json_decode((string)$response->getBody(), true);
    }

    public function testDeletesTheAppDirectory(): void
    {
        $app = self::createApp('delete_me', ['config.yaml' => "name: Delete Me\narch: [amd64]\n", 'Dockerfile' => "FROM alpine\n"]);
        $other = self::createApp('keep_me', ['config.yaml' => "name: Keep Me\narch: [amd64]\n"]);

        $response = self::delete('delete_me');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('success', self::json($response)['status']);
        $this->assertDirectoryDoesNotExist($app->getAppDir());
        $this->assertDirectoryExists($other->getAppDir(), 'other apps stay');
    }

    public function testMissingAppIsReported(): void
    {
        $response = self::delete('does_not_exist');

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame("App 'does_not_exist' not found", self::json($response)['message']);
    }

    public function testInvalidSlugIsRejected(): void
    {
        $response = self::delete('bad slug');

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame("Invalid slug 'bad slug'", self::json($response)['message']);
        $this->assertDirectoryExists(App::getDataDir());
    }

    public function testConverterItselfCannotBeDeleted(): void
    {
        $app = self::createApp(Converter::SLUG, ['config.yaml' => "name: HAOS App Converter\narch: [amd64]\n"]);

        $response = self::delete(Converter::SLUG);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('System app cannot be deleted', self::json($response)['message']);
        $this->assertDirectoryExists($app->getAppDir());
    }
}
