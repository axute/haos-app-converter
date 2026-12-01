<?php

namespace Tests\Unit;

use App\App;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SlugTest extends TestCase
{
    public static function validSlugs(): array
    {
        return [
            ['dockhand'],
            ['traefik_3'],
            ['stirling-pdf'],
            ['IT-Tools'],
            ['app.v2'],
            ['...'],
        ];
    }

    #[DataProvider('validSlugs')]
    public function testAcceptsHomeAssistantSlugs(string $slug): void
    {
        $this->assertTrue(App::isValidSlug($slug));
    }

    public static function invalidSlugs(): array
    {
        return [
            'empty'           => [''],
            'current dir'     => ['.'],
            'parent dir'      => ['..'],
            'traversal'       => ['../x'],
            'backslash'       => ['..\\x'],
            'nested'          => ['a/b'],
            'space'           => ['my app'],
            'umlaut'          => ['größe'],
            'null byte'       => ["app\0"],
            'trailing newline' => ["app\n"],
        ];
    }

    #[DataProvider('invalidSlugs')]
    public function testRejectsUnsafeSlugs(string $slug): void
    {
        $this->assertFalse(App::isValidSlug($slug));
    }

    public function testGetThrowsForInvalidSlug(): void
    {
        $this->expectException(InvalidArgumentException::class);
        App::get('..');
    }

    public static function slugSources(): array
    {
        return [
            'explicit slug wins'       => [['slug' => 'given-slug', 'name' => 'Other Name'], 'given-slug'],
            'slug from name'           => [['name' => 'My Cool App'], 'my_cool_app'],
            'german rules'             => [['name' => 'Größe Übersicht'], 'groesse_uebersicht'],
            'special chars collapse'   => [['name' => 'App -- (Beta) 2!'], 'app_beta_2'],
            'empty slug falls back'    => [['slug' => '', 'name' => 'Fallback'], 'fallback'],
            'nothing'                  => [[], null],
            'empty name'               => [['name' => ''], null],
        ];
    }

    #[DataProvider('slugSources')]
    public function testDetectsSlug(array $data, ?string $expected): void
    {
        $this->assertSame($expected, App::detectSlug($data));
    }
}
