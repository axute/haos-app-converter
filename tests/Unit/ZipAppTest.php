<?php

namespace Tests\Unit;

use App\App;
use App\Tools\Archive\ZipFolder;
use App\Tools\Archiver;
use Symfony\Component\Yaml\Yaml;
use Tests\AppTestCase;
use ZipArchive;

/**
 * Eine App direkt im ZIP lesen und ändern, ohne zu entpacken (App::getByZipFilePath).
 */
class ZipAppTest extends AppTestCase
{
    private static function zip(string $name, array $files): string
    {
        $dir = TEST_DATA_DIR . '/zips-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $path = "$dir/$name.zip";
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $file => $content) {
            $zip->addFromString($file, $content);
        }
        $zip->close();
        return $path;
    }

    private static function readFromZip(string $path, string $file): string|false
    {
        $zip = new ZipArchive();
        $zip->open($path);
        $content = $zip->getFromName($file);
        $zip->close();
        return $content;
    }

    public function testChangesAreSavedIntoTheZip(): void
    {
        $path = self::zip('zipped_app', [
            'config.yaml' => "name: Zipped\nversion: 1.0.0\narch: [amd64]\ndescription: Before\n",
            'Dockerfile'  => "FROM example/webapp:1.2.3\n",
        ]);

        $app = App::getByZipFilePath($path);
        $this->assertSame('zipped_app', $app->slug);
        $this->assertSame('Zipped', $app->config->name);

        $app->config->description = 'Changed in the zip';
        $app->dockerfile->image_tag = '1.3.0';
        $app->save();

        $this->assertSame('Changed in the zip', Yaml::parse(self::readFromZip($path, 'config.yaml'))['description']);
        $this->assertSame("FROM example/webapp:1.3.0\n", self::readFromZip($path, 'Dockerfile'));
        $this->assertDirectoryDoesNotExist(App::getDataDir() . '/zipped_app', 'nothing is unpacked');

        // Nach dem Speichern bleibt das Archiv benutzbar
        $app->config->version = '1.0.1';
        $app->save();
        $this->assertSame('1.0.1', Yaml::parse(self::readFromZip($path, 'config.yaml'))['version']);
    }

    public function testEditsAZipFromTheDownload(): void
    {
        self::createApp('download_edit', ['config.yaml' => "name: Downloaded\nversion: 2.0.0\narch: [amd64]\n", 'Dockerfile' => "FROM example/plain:latest\n"]);
        $path = Archiver::zipApp('download_edit');

        $app = App::getByZipFilePath($path);
        $this->assertSame('Downloaded', $app->getData()['name']);
        $app->config->name = 'Edited';
        $app->save();

        $this->assertSame('Edited', Yaml::parse(self::readFromZip($path, 'config.yaml'))['name']);
        unlink($path);
    }

    public function testMissingZipGivesNull(): void
    {
        $this->assertNull(App::getByZipFilePath(TEST_DATA_DIR . '/does-not-exist.zip'));
    }

    public function testRepositoryZipWithoutFolderEntriesListsItsApps(): void
    {
        // Wie ein gepacktes Datenverzeichnis: nur Dateien, keine eigenen Ordner-Einträge
        $path = self::zip('repo', ['alpha/config.yaml' => "name: Alpha\narch: [amd64]\n", 'beta/config.yaml' => "name: Beta\narch: [amd64]\n"]);
        $archive = new ZipFolder();
        $archive->open($path);

        $this->assertTrue($archive->isDir('alpha'));
        $this->assertFalse($archive->isDir('gamma'));
    }
}
