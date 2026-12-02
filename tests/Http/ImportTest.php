<?php

namespace Tests\Http;

use App\App;
use App\Http\Application;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\AppTestCase;
use Tests\GithubRepositoryFixture;

/**
 * Apps aus einem GitHub-Repo importieren (POST /apps/import/preview und POST /apps/import).
 */
class ImportTest extends AppTestCase
{
    use GithubRepositoryFixture;

    private const string URL = 'https://github.com/example/demo-apps';

    private static function post(string $path, array $body): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', $path)
            ->withHeader('Content-Type', 'application/json');
        $request->getBody()->write(json_encode($body));
        return Application::create()->handle($request);
    }

    private static function json(ResponseInterface $response): array
    {
        return json_decode((string)$response->getBody(), true);
    }

    public function testPreviewListsAppsAndMarksExistingOnes(): void
    {
        self::fakeGithub(self::demoRepository());
        self::createApp('beta', ['config.yaml' => "name: Local Beta\nversion: 3.0.0\narch: [amd64]\n"]);

        $response = self::post('/apps/import/preview', ['url' => self::URL]);
        $data = self::json($response);

        $this->assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $this->assertSame('Demo Apps', $data['repository']);
        $this->assertSame([
            ['slug' => 'alpha', 'name' => 'Alpha', 'description' => 'First app', 'version' => '1.0.0', 'image' => 'example/webapp:1.2.3', 'exists' => false, 'local_version' => null, 'local_newer' => false],
            // Lokal 3.0.0, im Repo 2.0.0: Ersetzen wäre ein Rückschritt
            ['slug' => 'beta', 'name' => 'Beta', 'description' => '', 'version' => '2.0.0', 'image' => 'example/plain:latest', 'exists' => true, 'local_version' => '3.0.0', 'local_newer' => true],
        ], $data['apps']);
    }

    public function testImportCopiesAllFilesOfTheApp(): void
    {
        self::fakeGithub(self::demoRepository());
        $dir = App::getDataDir() . '/alpha';
        $this->assertDirectoryDoesNotExist($dir);

        $data = self::json(self::post('/apps/import', ['url' => self::URL, 'slugs' => ['alpha']]));

        $this->assertSame(['alpha'], $data['imported']);
        $this->assertSame([], $data['skipped']);
        $this->assertSame("FROM example/webapp:1.2.3\n", file_get_contents("$dir/Dockerfile"));
        $this->assertFileExists("$dir/config.yaml");
        $this->assertFileExists("$dir/translations/en.yaml");
        $this->assertDirectoryDoesNotExist(App::getDataDir() . '/.github');
    }

    public function testExistingAppIsSkippedUnlessReplaceIsSet(): void
    {
        self::fakeGithub(self::demoRepository());
        $app = self::createApp('beta', ['config.yaml' => "name: Local Beta\narch: [amd64]\n", 'local-only.txt' => 'x']);

        $data = self::json(self::post('/apps/import', ['url' => self::URL, 'slugs' => ['beta']]));
        $this->assertSame([], $data['imported']);
        $this->assertSame([['slug' => 'beta', 'message' => "App 'beta' already exists"]], $data['skipped']);
        $this->assertStringContainsString('Local Beta', file_get_contents($app->getAppDir() . '/config.yaml'));

        $data = self::json(self::post('/apps/import', ['url' => self::URL, 'slugs' => ['beta'], 'replace' => true]));
        $this->assertSame(['beta'], $data['imported']);
        $this->assertStringContainsString('name: Beta', file_get_contents($app->getAppDir() . '/config.yaml'));
        $this->assertFileDoesNotExist($app->getAppDir() . '/local-only.txt', 'the app is replaced, not merged');
    }

    public function testUnknownSlugIsReported(): void
    {
        self::fakeGithub(self::demoRepository());

        $data = self::json(self::post('/apps/import', ['url' => self::URL, 'slugs' => ['gamma', '../alpha']]));

        $this->assertSame([], $data['imported']);
        $this->assertSame(["App 'gamma' not found in the repository", "Invalid slug '../alpha'"], array_column($data['skipped'], 'message'));
    }

    public function testOnlyGithubUrlsAreAccepted(): void
    {
        // Ein lokaler Pfad würde sonst eine ZIP-Datei auf dem Server öffnen
        foreach (['/tmp/repo.zip', 'https://example.com/repo.zip', ''] as $url) {
            $response = self::post('/apps/import/preview', ['url' => $url]);
            $this->assertSame(400, $response->getStatusCode());
            $this->assertSame('Please enter a GitHub repository URL like https://github.com/<owner>/<repo>', self::json($response)['message']);
        }
    }
}
