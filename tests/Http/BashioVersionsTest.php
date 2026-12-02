<?php

namespace Tests\Http;

use App\App;
use App\Http\Application;
use App\Tools\Bashio;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * bashio-Versionen für die Auswahl im Formular (GET /bashio-versions): aus dem Cache, sonst von GitHub.
 * Bashio::$fetcher ersetzt die Abfrage bei GitHub.
 */
class BashioVersionsTest extends TestCase
{
    private const string RELEASES = '[{"tag_name": "v0.17.5"}, {"tag_name": "v0.17.0"}, {"tag_name": "0.16.3"}, {"name": "no tag"}]';

    private int $fetched = 0;

    private static function cacheFile(): string
    {
        return App::getDataDir() . '/.cache/bashio_versions.json';
    }

    protected function setUp(): void
    {
        @unlink(self::cacheFile());
    }

    protected function tearDown(): void
    {
        Bashio::$fetcher = null;
        @unlink(self::cacheFile());
    }

    /** GitHub antwortet mit $json (false = nicht erreichbar) */
    private function github(string|false $json): void
    {
        Bashio::$fetcher = function (string $url) use ($json): string|false {
            $this->assertSame(Bashio::REPOSITORY_RELEASES, $url);
            $this->fetched++;
            return $json;
        };
    }

    private static function versions(): array
    {
        $response = Application::create()->handle((new ServerRequestFactory())->createServerRequest('GET', '/bashio-versions'));
        self::assertSame(200, $response->getStatusCode());
        return json_decode((string)$response->getBody(), true);
    }

    private static function cache(array $versions, int $age): void
    {
        file_put_contents(self::cacheFile(), json_encode($versions));
        touch(self::cacheFile(), time() - $age);
        clearstatcache();
    }

    public function testFetchesFromGithubAndCaches(): void
    {
        $this->github(self::RELEASES);

        $this->assertSame(['0.17.5', '0.17.0', '0.16.3'], self::versions());
        $this->assertSame(['0.17.5', '0.17.0', '0.16.3'], json_decode(file_get_contents(self::cacheFile()), true));

        $this->assertSame(['0.17.5', '0.17.0', '0.16.3'], self::versions());
        $this->assertSame(1, $this->fetched, 'second call is answered from the cache');
    }

    public function testFreshCacheIsUsedWithoutAskingGithub(): void
    {
        $this->github(self::RELEASES);
        self::cache(['0.15.0'], 3600);

        $this->assertSame(['0.15.0'], self::versions());
        $this->assertSame(0, $this->fetched);
    }

    public function testOldCacheIsRefreshed(): void
    {
        $this->github(self::RELEASES);
        self::cache(['0.15.0'], Bashio::CACHE_MAX_AGE + 60);

        $this->assertSame(['0.17.5', '0.17.0', '0.16.3'], self::versions());
    }

    public static function githubFailures(): array
    {
        return [
            'not reachable' => [false],
            'rate limit'    => ['{"message": "API rate limit exceeded"}'],
            'no json'       => ['<html>error</html>'],
        ];
    }

    #[DataProvider('githubFailures')]
    public function testOldCacheIsKeptWhenGithubFails(string|false $answer): void
    {
        $this->github($answer);
        self::cache(['0.15.0', '0.14.3'], Bashio::CACHE_MAX_AGE + 60);

        $this->assertSame(['0.15.0', '0.14.3'], self::versions());
        $this->assertSame(['0.15.0', '0.14.3'], json_decode(file_get_contents(self::cacheFile()), true), 'cache stays');
    }

    #[DataProvider('githubFailures')]
    public function testDefaultVersionWithoutCacheAndGithub(string|false $answer): void
    {
        $this->github($answer);

        $this->assertSame([Bashio::DEFAULT_VERSION], self::versions());
        $this->assertFileDoesNotExist(self::cacheFile(), 'failures are not cached');
    }
}
