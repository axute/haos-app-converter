<?php

namespace Tests\Unit;

use App\Tools\Webform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class WebformTest extends TestCase
{
    public static function images(): array
    {
        return [
            'image with tag'           => [['image' => 'nginx:1.25'], 'nginx:1.25', '1.25'],
            'separate image_tag'       => [['image' => 'nginx', 'image_tag' => '1.25'], 'nginx:1.25', '1.25'],
            'tag in image wins'        => [['image' => 'nginx:1.25', 'image_tag' => '2.0'], 'nginx:1.25', '1.25'],
            'defaults to latest'       => [['image' => 'ghcr.io/user/app'], 'ghcr.io/user/app:latest', 'latest'],
            'registry with port'       => [['image' => 'registry:5000/app'], 'registry:5000/app:latest', 'latest'],
            'registry port and tag'    => [['image' => 'registry:5000/app:1.0'], 'registry:5000/app:1.0', '1.0'],
            'registry port image_tag'  => [['image' => 'registry:5000/app', 'image_tag' => '2.0'], 'registry:5000/app:2.0', '2.0'],
            'missing image'            => [[], null, null],
            'empty image'              => [['image' => ''], null, null],
        ];
    }

    #[DataProvider('images')]
    public function testExtractsImageAndTag(array $data, ?string $fullImage, ?string $tag): void
    {
        $webform = new Webform($data);

        $this->assertSame($fullImage, $webform->extractFullDockerImageName());
        $this->assertSame($tag, $webform->extractDockerImageTag());
    }

    public static function quirks(): array
    {
        return [
            'nothing'               => [[], false],
            'startup script'        => [['startup_script' => 'echo hi'], true],
            'empty startup script'  => [['startup_script' => ''], false],
            'allow user env'        => [['allow_user_env' => true], true],
            'allow user env truthy' => [['allow_user_env' => 1], false],
            'editable env var'      => [['env_vars' => [['key' => 'A', 'value' => '1', 'editable' => true]]], true],
            'static env var'        => [['env_vars' => [['key' => 'A', 'value' => '1', 'editable' => false]]], false],
            'editable without key'  => [['env_vars' => [['key' => '', 'value' => '1', 'editable' => true]]], false],
        ];
    }

    #[DataProvider('quirks')]
    public function testDetectsQuirksMode(array $data, bool $expected): void
    {
        $this->assertSame($expected, (new Webform($data))->isQuirks());
    }

    public function testIsNotEmpty(): void
    {
        $webform = new Webform([
            'string' => 'x',
            'empty'  => '',
            'array'  => ['x'],
            'none'   => [],
            'null'   => null,
            'false'  => false,
            'zero'   => 0,
        ]);

        // Ist-Verhalten: nur null bzw. ein fehlender Key gelten als leer –
        // '' und [] fallen durch die String-/Array-Prüfung auf `!== null` durch
        $this->assertTrue($webform->isNotEmpty('string'));
        $this->assertTrue($webform->isNotEmpty('empty'));
        $this->assertTrue($webform->isNotEmpty('array'));
        $this->assertTrue($webform->isNotEmpty('none'));
        $this->assertFalse($webform->isNotEmpty('null'));
        $this->assertTrue($webform->isNotEmpty('false'));
        $this->assertTrue($webform->isNotEmpty('zero'));
        $this->assertFalse($webform->isNotEmpty('missing'));
    }

    public function testSetIfDefinedUsesFormValueThenExistingValueThenDefault(): void
    {
        $target = new stdClass();
        $target->kept = 'existing';

        (new Webform(['given' => 'form', 'empty' => '']))
            ->setIfDefined($target, 'given', 'default')
            ->setIfDefined($target, 'empty', 'default')
            ->setIfDefined($target, 'kept', 'default')
            ->setIfDefined($target, 'missing', 'default')
            ->setIfDefined($target, 'lazy', fn() => 'from callable');

        $this->assertSame('form', $target->given);
        $this->assertSame('', $target->empty);
        $this->assertSame('existing', $target->kept);
        $this->assertSame('default', $target->missing);
        $this->assertSame('from callable', $target->lazy);
    }

    public function testSetIfNotEmpty(): void
    {
        $target = new stdClass();
        $target->empty = 'existing';
        $target->null = 'existing';
        $target->kept = 'existing';

        (new Webform(['given' => 'form', 'empty' => '', 'null' => null]))
            ->setIfNotEmpty($target, 'given', 'default')
            ->setIfNotEmpty($target, 'empty', 'default')
            ->setIfNotEmpty($target, 'null', 'default')
            ->setIfNotEmpty($target, 'kept', 'default')
            ->setIfNotEmpty($target, 'missing', 'default');

        $this->assertSame('form', $target->given);
        // Ist-Verhalten: '' gilt als „nicht leer“ (siehe testIsNotEmpty) und wird übernommen
        $this->assertSame('', $target->empty);
        // null im Formular: Key ist per __isset vorhanden → Default statt bisherigem Wert
        $this->assertSame('default', $target->null);
        $this->assertSame('existing', $target->kept);
        $this->assertSame('default', $target->missing);
    }

    public function testSetIfDefinedWritesToDifferentKeyOrCallable(): void
    {
        $target = new stdClass();
        $received = null;

        (new Webform(['form_key' => 'value', 'other' => 'x']))
            ->setIfDefined($target, 'form_key', null, 'objectKey')
            ->setIfDefined($target, 'other', null, null, function ($value) use (&$received) {
                $received = $value;
            });

        $this->assertSame('value', $target->objectKey);
        $this->assertSame('x', $received);
    }
}
