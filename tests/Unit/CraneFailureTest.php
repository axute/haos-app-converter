<?php

namespace Tests\Unit;

use App\App;
use App\Tools\Crane;
use RuntimeException;
use Tests\AppTestCase;

/**
 * Verhalten, wenn crane fehlschlägt (Netzwerk, Registry, Rate-Limit). Im Test liefert der crane-Stub
 * für jedes Image ohne Eintrag in tests/fixtures/crane einen Fehler (Exit-Code 1).
 */
class CraneFailureTest extends AppTestCase
{
    private static function cache(string $type): array
    {
        $file = App::getDataDir() . '/.cache/crane.' . $type . '.json';
        return is_file($file) ? json_decode(file_get_contents($file), true) : [];
    }

    private static function addCacheEntry(string $type, string $key, array $value): void
    {
        $file = App::getDataDir() . '/.cache/crane.' . $type . '.json';
        file_put_contents($file, json_encode([$key => $value] + self::cache($type)));
    }

    public function testFailedCallsReturnEmptyResultsWithoutWarnings(): void
    {
        $crane = Crane::i('unreachable/app:1.0.0');

        $this->assertSame([], $crane->getTags());
        $this->assertSame([], $crane->getArchitectures());
        $this->assertSame([], $crane->getEnvVars());
        $this->assertSame([], $crane->getPorts());
        $this->assertSame(['fix' => null, 'minor' => null, 'major' => null], $crane->getPossibleUpdates());
    }

    public function testFailedCallsAreNotCached(): void
    {
        Crane::i('unreachable/cache:1.0.0')->getArchitectures();

        $this->assertArrayNotHasKey('unreachable/cache', self::cache('tags'));
        $this->assertArrayNotHasKey('unreachable/cache:1.0.0', self::cache('config'));
        $this->assertArrayNotHasKey('unreachable/cache:1.0.0', self::cache('manifest'));
    }

    public function testLaterSuccessIsUsed(): void
    {
        $this->assertSame([], Crane::i('unreachable/later:1.0.0')->getArchitectures());

        // crane ist wieder erreichbar und hat das Ergebnis geliefert
        self::addCacheEntry('manifest', 'unreachable/later:1.0.0', ['amd64']);

        $this->assertSame(['amd64'], Crane::i('unreachable/later:1.0.0')->getArchitectures());
    }

    public function testUnsupportedArchitectureIsARealResultAndCached(): void
    {
        $this->assertSame([], Crane::i('example/mainframe:1.0.0')->getArchitectures());
        $this->assertSame([], self::cache('manifest')['example/mainframe:1.0.0'] ?? 'missing');
    }

    public function testCreatingAppFailsWithMessageInsteadOfWritingEmptyArch(): void
    {
        $data = ['name' => 'Unreachable App', 'image' => 'unreachable/new:1.0.0'];

        try {
            App::detectOrCreate($data)->update($data)->save();
            $this->fail('Expected a RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("image 'unreachable/new:1.0.0'", $e->getMessage());
        }
        $this->assertFileDoesNotExist(App::getDataDir() . '/unreachable_app/config.yaml');
    }

    public function testCreatingAppWithUnsupportedArchitectureFails(): void
    {
        $data = ['name' => 'Mainframe App', 'image' => 'example/mainframe:1.0.0'];

        $this->expectException(RuntimeException::class);
        App::detectOrCreate($data)->update($data);
    }

    public function testUpdatingExistingAppKeepsArchWhenCraneFails(): void
    {
        $app = self::createApp('arch_kept', [
            'config.yaml' => "name: Kept\narch:\n  - amd64\n  - aarch64\n",
            'Dockerfile'  => "FROM example/plain:latest\n",
        ]);

        $app->update(['name' => 'Kept', 'image' => 'unreachable/update:2.0.0'])->save();

        $this->assertSame(['amd64', 'aarch64'], $app->config->arch);
        $this->assertStringContainsString("arch:\n  - amd64\n  - aarch64\n", file_get_contents($app->getAppDir() . '/config.yaml'));
    }
}
