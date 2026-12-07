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

$dataDir = str_replace('\\', '/', sys_get_temp_dir()) . '/haos-converter-tests-' . getmypid();
if (is_dir($dataDir)) {
    Remover::recursiveRmdir($dataDir);
}
mkdir($dataDir . '/.cache', 0777, true);
foreach (glob(TEST_FIXTURES_DIR . '/crane/*.json') as $cacheFile) {
    copy($cacheFile, $dataDir . '/.cache/crane.' . basename($cacheFile));
}
define('TEST_DATA_DIR', $dataDir);

// Token für /mcp (sonst antwortet der MCP-Server mit 503); Tests schicken TEST_MCP_TOKEN als Bearer
const TEST_MCP_TOKEN = 'test-mcp-token';
file_put_contents($dataDir . '/.cache/mcp_token', TEST_MCP_TOKEN);
putenv('CONVERTER_MCP_TOKEN_FILE=' . $dataDir . '/.cache/mcp_token');

$stubDir = str_replace('\\', '/', __DIR__ . '/stubs');
putenv('CONVERTER_DATA_DIR=' . $dataDir);
putenv('CRANE=' . $stubDir . '/crane');
putenv('PATH=' . $stubDir . PATH_SEPARATOR . getenv('PATH'));

register_shutdown_function(static fn() => Remover::recursiveRmdir($dataDir));
