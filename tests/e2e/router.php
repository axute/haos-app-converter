<?php
/**
 * Router für den eingebauten PHP-Server der E2E-Tests (playwright.config.js):
 * Dateien aus public/ direkt ausliefern, alles andere an die Slim-App.
 */
$file = __DIR__ . '/../../public' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file($file)) {
    return false;
}
// Wie hinter Apache: src/View.php leitet basePath aus SCRIPT_NAME ab
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/../../public/index.php';
