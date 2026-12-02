<?php

namespace Tests\Http;

use App\Http\Application;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Die Tag-Auswahl im Formular (GET /image/{image}/tags) holt Tags neu, wenn sie älter als Crane::TAGS_MAX_AGE sind.
 */
class ImageTagsRefreshTest extends TestCase
{
    private string|false $path = false;

    protected function setUp(): void
    {
        $this->path = getenv('PATH');
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->path);
    }

    /** crane-Stub, der für "ls" die angegebenen Tags liefert */
    private function craneListing(array $tags): void
    {
        $dir = TEST_DATA_DIR . '/stub-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/crane", "#!/bin/sh\nif [ \"\$1\" = ls ]; then printf '" . implode('\n', $tags) . "\\n'; exit 0; fi\nexit 1\n");
        chmod("$dir/crane", 0755);
        putenv('PATH=' . $dir . PATH_SEPARATOR . $this->path);
    }

    private static function tags(): array
    {
        $response = Application::create()->handle((new ServerRequestFactory())->createServerRequest('GET', '/image/example/stale-tags/tags'));
        self::assertSame(200, $response->getStatusCode());
        return json_decode((string)$response->getBody(), true);
    }

    public function testRefreshesTagsWithoutTimestampAndKeepsFreshOnes(): void
    {
        // Im Cache (tests/fixtures/crane/tags.json) nur 1.0.0, ohne Zeitpunkt des Abrufs: gilt als veraltet
        $this->craneListing(['1.0.0', '1.1.0']);
        $this->assertSame(['1.1.0', '1.0.0'], self::tags());

        // Gerade erst geholt: kein neuer Abruf, obwohl die Registry inzwischen mehr hätte
        $this->craneListing(['1.0.0', '1.1.0', '2.0.0']);
        $this->assertSame(['1.1.0', '1.0.0'], self::tags());
    }
}
