<?php

namespace Tests\Unit;

use App\Repository;
use App\Tools\Archive\GithubRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\AppTestCase;
use Tests\GithubRepositoryFixture;

class GithubRepositoryTest extends AppTestCase
{
    use GithubRepositoryFixture;

    public static function urls(): array
    {
        return [
            'default branch'    => ['https://github.com/axute/hassio-addons-converted', 'https://github.com/axute/hassio-addons-converted/archive/HEAD.zip'],
            'trailing slash'    => ['https://github.com/axute/hassio-addons-converted/', 'https://github.com/axute/hassio-addons-converted/archive/HEAD.zip'],
            '.git suffix'       => ['https://github.com/axute/hassio-addons-converted.git', 'https://github.com/axute/hassio-addons-converted/archive/HEAD.zip'],
            'branch'            => ['https://github.com/axute/repo/tree/dev', 'https://github.com/axute/repo/archive/refs/heads/dev.zip'],
            'branch with slash' => ['https://github.com/axute/repo/tree/feature/import', 'https://github.com/axute/repo/archive/refs/heads/feature/import.zip'],
        ];
    }

    #[DataProvider('urls')]
    public function testBuildsZipUrl(string $url, string $zipUrl): void
    {
        $this->assertTrue(GithubRepository::isGithubUrl($url));
        $this->assertSame($zipUrl, GithubRepository::zipUrl($url));
    }

    public static function invalidUrls(): array
    {
        return [
            'http'         => ['http://github.com/axute/repo'],
            'other host'   => ['https://gitlab.com/axute/repo'],
            'look-alike'   => ['https://github.com.evil.example/axute/repo'],
            'local path'   => ['/etc/passwd'],
            'owner only'   => ['https://github.com/axute'],
            'blob url'     => ['https://github.com/axute/repo/blob/main/README.md'],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function testRejectsOtherUrls(string $url): void
    {
        $this->assertFalse(GithubRepository::isGithubUrl($url));
        $this->expectException(RuntimeException::class);
        GithubRepository::zipUrl($url);
    }

    public function testHidesTheRootFolderOfTheGithubZip(): void
    {
        self::fakeGithub(self::demoRepository());
        $archive = new GithubRepository();

        $this->assertTrue($archive->open('https://github.com/example/demo-apps'));
        $this->assertSame('https://github.com/example/demo-apps/archive/HEAD.zip', self::$requestedZipUrl);
        $this->assertSame('', $archive->getNameIndex(0), 'the root folder itself');
        $this->assertTrue($archive->isDir('alpha'));
        $this->assertSame("FROM example/webapp:1.2.3\n", $archive->getFromName('alpha/Dockerfile'));
    }

    public function testRepositoryListsTheAppsOfTheGithubRepository(): void
    {
        self::fakeGithub(self::demoRepository());
        $archive = new GithubRepository();
        $archive->open('https://github.com/example/demo-apps');
        $repository = new Repository($archive);

        $this->assertSame(['Alpha', 'Beta'], array_column($repository->list(), 'name'));
        $this->assertSame('Demo Apps', $repository->getName());
    }
}
