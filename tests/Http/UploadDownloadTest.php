<?php

namespace Tests\Http;

use App\App;
use App\Http\Application;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\UploadedFile;
use Tests\AppTestCase;
use ZipArchive;

/**
 * App als ZIP hochladen (POST /apps/upload) und herunterladen (GET /apps/{slug}/download).
 */
class UploadDownloadTest extends AppTestCase
{
    private static function upload(string $clientFilename, ?string $zipPath, int $error = UPLOAD_ERR_OK): ResponseInterface
    {
        $file = new UploadedFile($zipPath ?? (new StreamFactory())->createStream(''), $clientFilename, 'application/zip', $zipPath ? filesize($zipPath) : 0, $error);
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/apps/upload')->withUploadedFiles(['app_zip' => $file]);
        return Application::create()->handle($request);
    }

    private static function message(ResponseInterface $response): string
    {
        return json_decode((string)$response->getBody(), true)['message'] ?? '';
    }

    public function testUploadCreatesApp(): void
    {
        $zipPath = TEST_DATA_DIR . '/upload-ok.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('config.yaml', "name: Uploaded\nversion: 1.0.0\narch: [amd64]\nimage: example/webapp:1.2.3\n");
        $zip->close();

        $response = self::upload('uploaded_app.zip', $zipPath);

        $this->assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $this->assertFileExists(App::getDataDir() . '/uploaded_app/config.yaml');
    }

    public function testTooLargeUploadExplainsTheLimit(): void
    {
        $response = self::upload('too_large.zip', null, UPLOAD_ERR_INI_SIZE);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('The file is larger than the server allows (upload_max_filesize = ' . ini_get('upload_max_filesize') . ')', self::message($response));
    }

    public function testArchiveWithTooManyFilesIsRejected(): void
    {
        $zipPath = TEST_DATA_DIR . '/upload-many.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('config.yaml', "name: Many\nimage: example/webapp\n");
        for ($i = 0; $i < 1000; $i++) {
            $zip->addFromString("files/$i.txt", 'x');
        }
        $zip->close();

        $response = self::upload('many_app.zip', $zipPath);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('Too many files in the archive (1001, at most 1000)', self::message($response));
        $this->assertDirectoryDoesNotExist(App::getDataDir() . '/many_app');
    }

    public function testDownloadLeavesNoZipBehind(): void
    {
        self::createApp('download_app', ['config.yaml' => "name: Download\narch: [amd64]\n"]);

        $request = (new ServerRequestFactory())->createServerRequest('GET', '/apps/download_app/download');
        $response = Application::create()->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/zip', $response->getHeaderLine('Content-Type'));
        $this->assertStringStartsWith("PK", (string)$response->getBody());
        $this->assertFileDoesNotExist(App::getDataDir() . '/.cache/download_app.zip');
    }

    public function testDownloadOfMissingAppIsReportedWithoutServerPath(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/apps/missing_app/download');
        $response = Application::create()->handle($request);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame("App 'missing_app' not found", self::message($response));
    }
}
