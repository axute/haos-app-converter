<?php

/**
 * Test-Bootstrap
 *
 * - eigenes, temporäres Datenverzeichnis (App::getDataDir() merkt sich den Wert statisch,
 *   deshalb muss CONVERTER_DATA_DIR vor dem ersten Zugriff gesetzt sein)
 * - crane-Cache aus tests/fixtures/crane vorbelegen, damit keine Registry gefragt wird
 * - crane-Stub vorne in PATH bzw. als $CRANE für helper/detect_pm.sh, damit Cache-Misses
 *   sofort und reproduzierbar fehlschlagen statt Images herunterzuladen
 */

use App\Tools\Remover;

require_once __DIR__ . '/../vendor/autoload.php';

const TEST_FIXTURES_DIR = __DIR__ . '/fixtures';
const TEST_SNAPSHOTS_DIR = __DIR__ . '/__snapshots__';

$tempDir = str_replace('\\', '/', sys_get_temp_dir());
$dataDir = $tempDir . '/haos-converter-tests-' . getmypid();
// Reste früherer Läufe entfernen: RepositoryYaml speichert sich im Destruktor, und der läuft erst nach der
// Shutdown-Funktion unten – dadurch entsteht das gerade gelöschte Verzeichnis mit repository.yaml neu
foreach (glob($tempDir . '/haos-converter-tests-*', GLOB_ONLYDIR) as $previousRun) {
    Remover::recursiveRmdir($previousRun);
}
mkdir($dataDir . '/.cache', 0777, true);
foreach (glob(TEST_FIXTURES_DIR . '/crane/*.json') as $cacheFile) {
    copy($cacheFile, $dataDir . '/.cache/crane.' . basename($cacheFile));
}
define('TEST_DATA_DIR', $dataDir);

$stubDir = str_replace('\\', '/', __DIR__ . '/stubs');
putenv('CONVERTER_DATA_DIR=' . $dataDir);
putenv('CRANE=' . $stubDir . '/crane');
putenv('PATH=' . $stubDir . PATH_SEPARATOR . getenv('PATH'));

register_shutdown_function(static fn() => Remover::recursiveRmdir($dataDir));
