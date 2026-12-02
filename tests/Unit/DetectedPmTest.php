<?php

namespace Tests\Unit;

use App\App;
use App\Tools\Scripts;
use App\Tools\Webform;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AppTestCase;

/**
 * Paketmanager beim Speichern (Webform::detectedPm): ein bekannter Wert aus dem Formular wird übernommen,
 * ohne ihn zuerst der Cache des Erkennen-Knopfs, dann helper/detect_pm.sh – im Test schlägt das über den
 * crane-Stub immer fehl.
 */
class DetectedPmTest extends AppTestCase
{
    private const string IMAGE = 'example/unreadable';

    private static function detectionAttempts(string $image): int
    {
        $log = App::getDataDir() . '/.cache/app.log';
        return is_file($log) ? substr_count(file_get_contents($log), "Package manager detection failed for $image") : 0;
    }

    public function testKnownValueFromTheFormIsKeptWithoutAskingTheRegistry(): void
    {
        $image = self::IMAGE . ':keep';
        $before = self::detectionAttempts($image);

        $webform = new Webform(['image' => self::IMAGE, 'image_tag' => 'keep', 'detected_pm' => 'apk']);

        $this->assertSame('apk', $webform->detectedPm());
        $this->assertSame($before, self::detectionAttempts($image));
    }

    public static function placeholders(): array
    {
        return array_map(fn(string $value) => [$value], array_combine(Webform::PM_PLACEHOLDERS, Webform::PM_PLACEHOLDERS));
    }

    #[DataProvider('placeholders')]
    public function testPlaceholdersAreDetectedOncePerSave(string $placeholder): void
    {
        $image = self::IMAGE . ':' . md5($placeholder);
        $before = self::detectionAttempts($image);
        $webform = new Webform(['image' => self::IMAGE, 'image_tag' => md5($placeholder), 'detected_pm' => $placeholder]);

        $this->assertSame('unknown', $webform->detectedPm());
        $this->assertSame('unknown', $webform->detectedPm());
        $this->assertSame($before + 1, self::detectionAttempts($image), 'config.yaml and metadata.json share one detection');
    }

    public function testWithoutFormValueTheCacheOfTheDetectButtonIsUsed(): void
    {
        $image = self::IMAGE . ':cached';
        Scripts::setDetectPmCache([$image => 'apk'] + Scripts::getDetectPMCache());
        $before = self::detectionAttempts($image);

        $webform = new Webform(['image' => self::IMAGE, 'image_tag' => 'cached', 'detected_pm' => '']);

        $this->assertSame('apk', $webform->detectedPm());
        $this->assertSame($before, self::detectionAttempts($image), 'no registry request');
    }

    public function testFailedDetectionIsNotCached(): void
    {
        $image = self::IMAGE . ':not-cached';

        (new Webform(['image' => self::IMAGE, 'image_tag' => 'not-cached']))->detectedPm();

        $this->assertArrayNotHasKey($image, Scripts::getDetectPMCache());
    }

    public function testWithoutImageTheFormValueStays(): void
    {
        $this->assertNull((new Webform([]))->detectedPm());
        $this->assertSame('apt', (new Webform(['detected_pm' => 'apt']))->detectedPm());
    }

    public function testSavingWritesTheFormValueToConfigAndMetadata(): void
    {
        $app = self::createApp('pm_from_form');

        $app->update(['name' => 'PM From Form', 'image' => 'example/plain', 'detected_pm' => 'apt'])->save();

        $this->assertSame('apt', $app->config->environment['HAOS_CONVERTER_PM']);
        $this->assertSame('apt', $app->metadataJson->detected_pm);
    }

    public function testUnknownPackageManagerIsNotWrittenToTheEnvironment(): void
    {
        $app = self::createApp('pm_unknown');

        $app->update(['name' => 'PM Unknown', 'image' => 'example/plain', 'detected_pm' => ''])->save();

        $this->assertArrayNotHasKey('HAOS_CONVERTER_PM', $app->config->environment);
        $this->assertSame('unknown', $app->metadataJson->detected_pm);
    }
}
