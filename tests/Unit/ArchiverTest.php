<?php

namespace Tests\Unit;

use App\Tools\Archiver;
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
}
