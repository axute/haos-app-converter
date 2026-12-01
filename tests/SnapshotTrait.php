<?php

namespace Tests;

/**
 * Vergleicht Text mit einer gespeicherten Referenz unter tests/__snapshots__.
 *
 * Fehlt die Referenz (oder ist UPDATE_SNAPSHOTS=1 gesetzt), wird sie geschrieben und der Test
 * am Ende als unvollständig markiert – der nächste Lauf vergleicht dann gegen die neue Referenz.
 */
trait SnapshotTrait
{
    private array $writtenSnapshots = [];

    protected function assertMatchesSnapshot(string $name, string $actual): void
    {
        $file = TEST_SNAPSHOTS_DIR . '/' . $name . '.txt';
        $actual = self::normalizeLineEndings($actual);

        if (!is_file($file) || getenv('UPDATE_SNAPSHOTS') === '1') {
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0777, true);
            }
            file_put_contents($file, $actual);
            $this->writtenSnapshots[] = $name;
            $this->addToAssertionCount(1);
            return;
        }

        $this->assertSame(self::normalizeLineEndings(file_get_contents($file)), $actual, "Snapshot '$name' differs");
    }

    protected function assertPostConditions(): void
    {
        if ($this->writtenSnapshots !== []) {
            $this->markTestIncomplete('Snapshots written, run the tests again to compare: ' . implode(', ', $this->writtenSnapshots));
        }
    }

    /**
     * Alle Dateien eines App-Verzeichnisses als ein lesbarer Text; Binärdateien als Hash.
     */
    protected static function dumpDirectory(string $dir): string
    {
        $files = array_filter(scandir($dir), static fn(string $file) => is_file($dir . '/' . $file));
        sort($files);
        $out = [];
        foreach ($files as $file) {
            $content = file_get_contents($dir . '/' . $file);
            if (str_ends_with($file, '.png')) {
                $content = 'binary, md5: ' . md5($content);
            }
            $out[] = "===== $file =====\n" . rtrim(self::normalizeLineEndings($content), "\n");
        }
        return implode("\n\n", $out) . "\n";
    }

    protected static function toJson(mixed $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    private static function normalizeLineEndings(string $text): string
    {
        return str_replace("\r\n", "\n", $text);
    }
}
