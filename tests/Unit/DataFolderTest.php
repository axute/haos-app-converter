<?php

namespace Tests\Unit;

use App\Tools\Archive\DataFolder;
use PHPUnit\Framework\TestCase;

/**
 * DataFolder: das Datenverzeichnis hinter derselben Schnittstelle wie ein ZIP. Die Dateiliste entsteht in open(),
 * locateName() muss aber auch später geschriebene Dateien finden – sonst meldet App::…->isFile() false.
 */
class DataFolderTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = TEST_DATA_DIR . '/datafolder-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/app', 0777, true);
        file_put_contents($this->dir . '/app/config.yaml', "name: App\n");
    }

    private function open(): DataFolder
    {
        $folder = new DataFolder();
        $this->assertTrue($folder->open($this->dir));
        return $folder;
    }

    public function testFindsEntriesFromOpen(): void
    {
        $folder = $this->open();

        $this->assertSame(2, $folder->numFiles);
        $this->assertNotFalse($folder->locateName('app/config.yaml'));
        $this->assertNotFalse($folder->locateName('app/'));
        $this->assertFalse($folder->locateName('app/Dockerfile'));
    }

    public function testFindsFilesWrittenAfterOpen(): void
    {
        $folder = $this->open();

        $folder->addFromString('app/Dockerfile', "FROM alpine\n");
        file_put_contents($this->dir . '/app/README.md', 'written by someone else');

        $this->assertNotFalse($folder->locateName('app/Dockerfile'));
        $this->assertNotFalse($folder->locateName('app/README.md'));
        $this->assertSame(4, $folder->numFiles);
        $this->assertSame('app/Dockerfile', $folder->getNameIndex($folder->locateName('app/Dockerfile')));
    }

    public function testDeletedFilesAreGoneWithoutGapsInTheIndex(): void
    {
        $folder = $this->open();
        $folder->addFromString('app/Dockerfile', "FROM alpine\n");

        $folder->deleteName('app/config.yaml');

        $this->assertFalse($folder->locateName('app/config.yaml'));
        $this->assertFileDoesNotExist($this->dir . '/app/config.yaml');
        $names = [];
        for ($i = 0; $i < $folder->numFiles; $i++) {
            $names[] = $folder->getNameIndex($i);
        }
        $this->assertSame(['app/', 'app/Dockerfile'], $names);
    }

    public function testFilesRemovedFromOutsideAreNotFound(): void
    {
        $folder = $this->open();

        unlink($this->dir . '/app/config.yaml');

        $this->assertFalse($folder->locateName('app/config.yaml'));
    }
}
