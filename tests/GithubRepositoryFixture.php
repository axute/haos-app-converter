<?php

namespace Tests;

use App\Tools\Archive\GithubRepository;
use ZipArchive;

/**
 * Baut ein ZIP wie GitHubs "Download ZIP" (Wurzelordner "<repo>-<branch>/") und liefert es statt eines echten
 * Downloads aus, damit die Tests ohne Netz laufen.
 */
trait GithubRepositoryFixture
{
    /** Zuletzt angefragte ZIP-Adresse */
    protected static ?string $requestedZipUrl = null;

    protected static function fakeGithub(array $files, string $root = 'demo-apps-main'): void
    {
        $path = TEST_DATA_DIR . '/github-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addEmptyDir($root);
        $dirs = [];
        foreach ($files as $name => $content) {
            // GitHub legt für jeden Ordner einen eigenen Eintrag an
            for ($dir = dirname($name); $dir !== '.'; $dir = dirname($dir)) {
                $dirs[$dir] = true;
            }
        }
        foreach (array_keys($dirs) as $dir) {
            $zip->addEmptyDir("$root/$dir");
        }
        foreach ($files as $name => $content) {
            $zip->addFromString("$root/$name", $content);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        GithubRepository::$downloader = static function (string $zipUrl) use ($bytes): string {
            self::$requestedZipUrl = $zipUrl;
            return $bytes;
        };
    }

    protected static function demoRepository(): array
    {
        return [
            'repository.yaml'      => "name: Demo Apps\nurl: https://github.com/example/demo-apps\n",
            'README.md'            => "# Demo\n",
            '.github/workflows/ci.yml' => "on: push\n",
            'alpha/config.yaml'    => "name: Alpha\nversion: 1.0.0\nslug: alpha\ndescription: First app\narch: [amd64]\n",
            'alpha/Dockerfile'     => "FROM example/webapp:1.2.3\n",
            'alpha/translations/en.yaml' => "configuration: {}\n",
            'beta/config.yaml'     => "name: Beta\nversion: 2.0.0\nslug: beta\narch: [amd64]\n",
            'beta/Dockerfile'      => "FROM example/plain:latest\n",
        ];
    }

    protected function tearDown(): void
    {
        GithubRepository::$downloader = null;
        self::$requestedZipUrl = null;
        parent::tearDown();
    }
}
