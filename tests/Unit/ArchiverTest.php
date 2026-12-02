<?php

namespace Tests\Unit;

use App\Tools\Archiver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Prüfung hochgeladener App-ZIPs vor dem Entpacken (Archiver::checkFiles).
 */
class ArchiverTest extends TestCase
{
    private static function zip(array $files): string
    {
        $path = TEST_DATA_DIR . '/archiver-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return $path;
    }

    public function testValidAppPasses(): void
    {
        $this->assertNull(Archiver::checkFiles(self::zip(['config.yaml' => "name: Ok\nimage: example/webapp\n"])));
    }

    public function testRejectsArchiveThatUnpacksTooLarge(): void
    {
        // 2 MB Nullen packen sich auf wenige KB – entscheidend ist die entpackte Größe
        $path = self::zip(['config.yaml' => "name: Big\nimage: example/webapp\n", 'data.bin' => str_repeat("\0", 2 * 1024 * 1024)]);
        $this->assertLessThan(100 * 1024, filesize($path));

        $this->assertSame('The archive unpacks to 2.0 MB, at most 1 MB are allowed', Archiver::checkFiles($path, maxUnpackedBytes: 1024 * 1024));
    }

    public function testRejectsTooManyEntries(): void
    {
        $files = ['config.yaml' => "name: Many\nimage: example/webapp\n"];
        for ($i = 0; $i < 5; $i++) {
            $files["file$i.txt"] = 'x';
        }

        $this->assertSame('Too many files in the archive (6, at most 5)', Archiver::checkFiles(self::zip($files), maxEntries: 5));
    }

    public function testConfigJsonIsAcceptedAndTheZipStaysUnchanged(): void
    {
        $path = self::zip(['config.json' => json_encode(['name' => 'Json App', 'image' => 'example/webapp']), 'Dockerfile' => "FROM example/webapp:1.2.3\n"]);
        $before = md5_file($path);

        $this->assertNull(Archiver::checkFiles($path));
        $this->assertSame($before, md5_file($path), 'reading converts config.json in memory only');
    }

    public function testDockerfileMayHaveLinesBeforeFrom(): void
    {
        $this->assertNull(Archiver::checkFiles(self::zip([
            'config.yaml' => "name: Arg\narch: [amd64]\n",
            'Dockerfile'  => "# syntax=docker/dockerfile:1\nARG BUILD_FROM\nFROM example/webapp:1.2.3\n",
        ])));
    }

    public static function invalidApps(): array
    {
        return [
            'no config'          => [['Dockerfile' => "FROM alpine\n"], 'No config.yaml or config.json found!'],
            'empty image'        => [['config.yaml' => "name: X\nimage: ''\n"], 'Docker Image name empty!'],
            'no image at all'    => [['config.yaml' => "name: X\n"], 'Dockerimage not found (no Dockerfile, not in config)!'],
            'Dockerfile w/o FROM'=> [['config.yaml' => "name: X\n", 'Dockerfile' => "RUN echo hi\n"], 'Dockerfile has no FROM line'],
        ];
    }

    #[DataProvider('invalidApps')]
    public function testRejectsInvalidApps(array $files, string $message): void
    {
        $this->assertSame($message, Archiver::checkFiles(self::zip($files)));
    }

    public function testRejectsFilesThatAreNoZip(): void
    {
        $path = TEST_DATA_DIR . '/not-a-zip.zip';
        file_put_contents($path, 'plain text');

        $this->assertSame('The file is not a valid zip archive', Archiver::checkFiles($path));
    }
}
