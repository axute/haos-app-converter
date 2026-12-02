<?php

namespace Tests\Http;

use App\Http\Application;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Tag-Auswahl im Formular (GET /image/{image}/tags), über die echte Slim-App.
 */
class ImageTagsTest extends TestCase
{
    public function testRouteReturnsSortedTags(): void
    {
        // Tags aus tests/fixtures/crane/tags.json
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/image/example/unordered/tags');
        $response = Application::create()->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            ['latest', 'v4.0.0', '3.0.0', '2.0.0', '1.10.0', '1.9.0', '1.3.0', '1.2.9-beta', '1.2.5', '1.2.3', 'main', 'sha256-9f86d081884c.sig'],
            json_decode((string)$response->getBody(), true)
        );
    }
}
